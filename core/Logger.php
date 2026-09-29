<?php
/**
 * 统一日志工具
 * 所有日志写入 data/logs/YYYYMMDD/{channel}.log
 *
 * ===== 日志开关配置（在后台 settings 表中设置）=====
 *
 * 频道归属：核心频道见本文件 Logger::coreChannels()；插件频道由插件自己通过
 * log_channels 过滤器注册（虫洞、友链收录、多用户、应用中心等），核心不写死插件频道。
 *
 * 后台入口：基础设置 → 基础信息 → 日志设置（全局总开关 + 频道独立开关）
 *
 * 全局总开关：
 *   log_global = 1/0（设为 0 则关闭所有日志；关闭时不改动各频道开关值）
 *
 * ---- 虫洞联盟频道 ----
 *   log_wormhole_join    = 1/0  虫洞上报/加入联盟
 *   log_wormhole_check   = 1/0  虫洞每日检测
 *   log_wormhole_model   = 1/0  虫洞模型操作
 *   log_wormhole_display = 1/0  联盟成员列表展示
 *
 * ---- 友链自动收录频道 ----
 *   log_autolink = 1/0  自动收录全流程
 *
 * ---- 安全风控频道 ----
 *   log_security_ratelimit = 1/0  频率限制拦截
 *   log_security_csrf      = 1/0  CSRF校验失败
 *   log_security_referer   = 1/0  Referer校验失败
 *
 * ---- 跳转与API频道 ----
 *   log_go_jump  = 1/0  go.php 跳转请求
 *   log_api_5118 = 1/0  5118权重API调用
 *   log_api_tdk  = 1/0  TDK抓取API
 *   log_open_api = 1/0  开放API（open/*）调用审计
 *
 * ---- 后台管理审计频道 ----
 *   log_admin_auth      = 1/0  后台登录/登出/改密
 *   log_admin_site      = 1/0  站点增删改审
 *   log_admin_category  = 1/0  分类增删改排序
 *   log_admin_feature   = 1/0  推荐位设置
 *   log_admin_blacklist = 1/0  黑名单管理
 *   log_admin_setting   = 1/0  系统设置修改
 *   log_admin_wormhole  = 1/0  虫洞管理操作
 *   log_admin_api_key   = 1/0  API Key 管理
 *
 * ---- 系统与数据库频道 ----
 *   log_database_error    = 1/0  SQL执行失败（含具体SQL+参数）
 *   log_plugin_error      = 1/0  插件运行错误
 *   log_plugin_info       = 1/0  插件安装/启用信息
 *   log_plugin_uninstall  = 1/0  插件卸载记录
 *   log_search_fallback   = 1/0  搜索回退（FULLTEXT不可用）
 *
 * 除以上内置频道外，任意自定义频道均可写入（如 Logger::log('my_channel', ...)），
 * 未配置开关的频道默认开启。插件如需让频道出现在后台开关列表，注册 log_channels
 * 过滤器即可（见 data/docs/log-guide.md「插件如何接入日志」）。
 *
 * ===== 用法示例 =====
 *   Logger::log('wormhole_join', '[加入] 域名已加入联盟：xxx');
 *   Logger::log('go_jump', "[跳转] id={$siteId}，目标={$url}");
 *   Logger::log('admin_site', "[编辑] 管理员={$adminId}，站点ID={$siteId}，结果=成功");
 *   Logger::log('database_error', "[SQL失败] {$e->getMessage()} | SQL={$sql}");
 *
 * ===== 日志文件位置 =====
 *   data/logs/YYYYMMDD/{channel}.log
 */
class Logger {
    private static string $baseDir = __DIR__ . '/../data/logs';

    /**
     * 是否正在解析日志开关（重入保护标记）
     * 用于切断 Logger → setting() → SettingsModel → Database → Logger 的无限递归，
     * 详见 isEnabled() 的注释。
     */
    private static bool $resolvingSwitch = false;

    /**
     * 写单条日志（自动按日期分目录）
     * @param string $channel 日志频道，如 wormhole_join / go_jump / admin_site
     * @param string $msg     日志内容（建议中文，便于阅读）
     */
    public static function log(string $channel, string $msg): void {
        if (!self::isEnabled($channel)) return;

        $dir = self::$baseDir . '/' . date('Ymd');
        if (!self::ensureDir($dir)) return;

        $file = $dir . '/' . $channel . '.log';
        $line = '[' . date('H:i:s') . '] ' . $msg . PHP_EOL;
        // 文件若是别人（root）先建的，先尝试把属主对齐到 web 用户，否则这次追加会失败
        if (is_file($file) && !is_writable($file)) {
            self::alignOwner($file);
        }
        @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
        // root 刚建出来的文件同样交给 web 用户，否则白天 www 追加不了（日志静默丢失）
        self::alignOwner($file);
    }

    /**
     * 批量写多条日志（同频道，减少 IO 次数）
     * @param string $channel 日志频道
     * @param array  $messages 日志内容数组
     */
    public static function logs(string $channel, array $messages): void {
        if (!self::isEnabled($channel)) return;

        $dir = self::$baseDir . '/' . date('Ymd');
        if (!self::ensureDir($dir)) return;

        $file = $dir . '/' . $channel . '.log';
        $lines = '';
        foreach ($messages as $msg) {
            $lines .= '[' . date('H:i:s') . '] ' . $msg . PHP_EOL;
        }
        if (is_file($file) && !is_writable($file)) {
            self::alignOwner($file);
        }
        @file_put_contents($file, $lines, FILE_APPEND | LOCK_EX);
        self::alignOwner($file);
    }

    /**
     * 判断某个频道的日志是否开启
     * 优先级：全局开关 > 频道独立开关
     *
     * 重入保护（重要）：
     * 日志开关本身存在 settings 表里，读它要经过
     *   setting() → SettingsModel::loadAll() → Database::query()
     * 而 Database 查询失败时又会反过来调用 Logger::log('database_error')，
     * 于是形成无限递归：
     *   Logger → setting() → SettingsModel → Database → Logger → …
     * 典型触发场景是 settings 表缺失/损坏，或建表顺序异常（插件表先于核心表建好）。
     * 一旦递归就直到内存耗尽，站点直接 500，且真正的报错信息一个都留不下来。
     *
     * 因此解析开关期间用一个静态标记放行：只允许「把这条错误日志写出去」继续执行，
     * 不再回头查库，递归深度被限制在 1 层，必然终止。
     */
    public static function isEnabled(string $channel): bool {
        // 正在解析开关中：直接放行，切断递归
        if (self::$resolvingSwitch) {
            return true;
        }

        // 配置层还没就绪（如安装阶段 setting() 尚未定义），不做开关判断，按开启处理
        if (!function_exists('setting')) {
            return true;
        }

        self::$resolvingSwitch = true;
        try {
            // 全局总开关：log_global = 0 时关闭所有
            if (setting('log_global', '1') === '0') {
                return false;
            }

            // 频道独立开关：log_{channel} = 1/0
            return setting('log_' . $channel, '1') === '1';
        } finally {
            // 无论正常返回还是 setting() 抛异常，都必须复位，否则后续日志会被永久放行
            self::$resolvingSwitch = false;
        }
    }

    /**
     * 获取某天的日志文件完整路径
     * @param string $channel 日志频道
     * @param string|null $date 日期（YYYYMMDD），默认今天
     * @return string 文件路径
     */
    public static function getLogFile(string $channel, ?string $date = null): string {
        $date = $date ?? date('Ymd');
        return self::$baseDir . '/' . $date . '/' . $channel . '.log';
    }

    /**
     * 核心（非插件）日志频道分组
     *
     * 只声明 core/、admin/、api/、go.php 等核心代码使用的频道。
     * 插件自己的频道一律由插件通过 log_channels 过滤器注册，
     * 核心不写死任何插件频道（见 data/docs/log-guide.md「插件如何接入日志」）。
     *
     * @return array<string, array<string, string>> 分组名 => [频道 => 说明]
     */
    public static function coreChannels(): array {
        return [
            '安全风控' => [
                'security_ratelimit' => '频率限制拦截',
                'security_csrf'      => 'CSRF 校验失败',
                'security_referer'   => 'Referer 校验失败',
                'security_blacklist' => '黑名单拦截（提交收录 / 自动收录 / 自动加入）',
            ],
            '站点收录' => [
                'site_submit' => '前台提交站点 / 重复域名拦截',
            ],
            '跳转与 API' => [
                'go_jump'  => '跳转请求（go.php）',
                'api_5118' => '5118 权重 API 调用',
                'api_tdk'  => 'TDK 抓取 API',
                'open_api' => '开放 API（open/*）调用审计',
            ],
            '后台管理审计' => [
                'admin_auth'     => '后台登录 / 登出 / 改密',
                'admin_site'     => '站点增删改审',
                'admin_category' => '分类增删改排序',
                'admin_feature'  => '推荐位设置',
                'admin_setting'   => '系统设置修改',
                'admin_api_key'   => 'API Key 管理',
                'admin_blacklist' => '后台黑名单管理（核心安全能力）',
            ],
            '应用中心' => [
                'appcenter' => '应用中心安装 / 升级 / 下载',
            ],
            '系统与数据库' => [
                'database_error'   => 'SQL 执行失败',
                'plugin_error'     => '插件运行错误',
                'plugin_info'      => '插件安装 / 启用信息',
                'plugin_uninstall' => '插件卸载记录',
                'search_fallback'  => '搜索回退（FULLTEXT 不可用）',
                'upgrade_tool'     => '安装 / 升级工具',
            ],
        ];
    }

    /** 已告警过的目录，避免同一问题刷爆 error_log */
    private static array $warned = [];

    /**
     * 确保当天日志目录存在且当前进程可写
     *
     * 三个坑在这里处理掉：
     * 1. mkdir() 传入的 $mode 会被 umask 削减（umask 077 时会建出 0700），
     *    所以建完显式 chmod 一次，保证权限稳定为 0755
     * 2. **属主对齐（自愈）**：计划任务常常以 root 身份先建当天的目录，
     *    root:root 0755 之后白天 PHP-FPM（www）就写不进去 → 当天日志全部静默丢失。
     *    现在只要 root 这一侧走到这里，就把目录（以及写出的文件）**chown 给 data/ 的属主**，
     *    也就是 web 用户 —— 不必再依赖"把 crontab 执行用户改成 www"这件运维事。
     *    （chown 只有 root 能做；www 自己建的目录本来就对，会直接跳过，零开销。）
     * 3. 目录已存在但当前进程不可写时不做静默失败，而是告警一次，**并把属主名字写进告警**，
     *    这样看一眼 error_log 就知道是谁建的、该 chown 给谁。
     */
    private static function ensureDir(string $dir): bool {
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0755, true) && !is_dir($dir)) {
                self::warnOnce($dir, '创建失败');
                return false;
            }
            @chmod($dir, 0755);
        }

        // 首次运行时 data/logs 本身也由这里创建，同样补一次权限
        if (is_dir(self::$baseDir)) {
            @chmod(self::$baseDir, 0755);
        }

        self::alignOwner($dir);

        if (!is_writable($dir)) {
            self::warnOnce($dir, '不可写（属主 ' . self::ownerName($dir) . ' 与当前 PHP 用户不一致）');
            return false;
        }
        return true;
    }

    /** 已对齐过属主的路径（同一请求内不重复 stat / chown） */
    private static array $aligned = [];

    /**
     * 目标属主 —— 也就是「web 用户」
     * 取 data/logs 或 data/ 的属主（正常情况下都是 www），root 建的目录要 chown 成它
     * @return array{0:int,1:int} [uid, gid]，取不到时返回 [0, 0]
     */
    private static function targetOwner(): array {
        foreach ([self::$baseDir, dirname(self::$baseDir)] as $d) {
            if (is_dir($d)) {
                $uid = @fileowner($d);
                $gid = @filegroup($d);
                if ($uid !== false && $uid > 0) {
                    return [(int)$uid, ($gid === false ? 0 : (int)$gid)];
                }
            }
        }
        // 兜底：data/logs 与 data/ 都被 root 建过（整站文件是 root 上传时会这样），
        // 这时从目录本身推不出 web 用户。当前进程是 root 的话，按常见 web 用户名猜一个。
        // 只对得上才用，猜不到就返回 [0,0] 交给调用方跳过（不做无谓的 chown）。
        if (self::isRoot()) {
            foreach (['www', 'www-data', 'nginx', 'apache', 'nobody'] as $name) {
                $uid = self::uidOfName($name);
                if ($uid > 0) {
                    return [$uid, self::gidOfName($name)];
                }
            }
        }
        return [0, 0];
    }

    /** 当前进程是否 root（chown 只有 root 能成功） */
    private static function isRoot(): bool {
        return function_exists('posix_geteuid') && (int)posix_geteuid() === 0;
    }

    /** 用户名 → uid（不存在或 posix 不可用返回 0） */
    private static function uidOfName(string $name): int {
        if (!function_exists('posix_getpwnam')) {
            return 0;
        }
        $pw = @posix_getpwnam($name);
        return (is_array($pw) && isset($pw['uid'])) ? (int)$pw['uid'] : 0;
    }

    /** 用户名 → gid（不存在或 posix 不可用返回 0） */
    private static function gidOfName(string $name): int {
        if (!function_exists('posix_getpwnam')) {
            return 0;
        }
        $pw = @posix_getpwnam($name);
        return (is_array($pw) && isset($pw['gid'])) ? (int)$pw['gid'] : 0;
    }

    /**
     * 把路径的属主/属组对齐到 data 目录的属主（web 用户）
     * chown 只有 root 能成功；其它用户调用会静默失败（无害，因为本来就对）
     */
    private static function alignOwner(string $path): void {
        if (isset(self::$aligned[$path])) {
            return;
        }
        self::$aligned[$path] = true;
        [$uid, $gid] = self::targetOwner();
        if ($uid <= 0) {
            return;
        }
        if (@fileowner($path) === $uid) {
            return;   // 已经对了（www 自己建的）→ 不做事
        }
        if (function_exists('chown')) {
            @chown($path, $uid);
        }
        if ($gid > 0 && function_exists('chgrp')) {
            @chgrp($path, $gid);
        }
    }

    /**
     * 修复 data/logs 下**所有**目录与文件的属主/权限（供 CLI 以 root 身份调用，如虫洞计划任务）
     * web 用户调用时只能改自己名下的文件（chown 会失败），但也不会报错。
     * @return int 处理的文件数
     */
    public static function repairLogPermissions(): int {
        if (!is_dir(self::$baseDir)) {
            return 0;
        }
        @chmod(self::$baseDir, 0755);
        $count = 0;
        foreach ((array)glob(self::$baseDir . '/*', GLOB_ONLYDIR) as $dir) {
            self::alignOwner($dir);
            @chmod($dir, 0755);
            foreach ((array)glob($dir . '/*') as $f) {
                self::alignOwner($f);
                @chmod($f, 0644);
                $count++;
            }
        }
        self::$aligned = [];   // 清掉缓存，便于同请求内后续写入重新判定
        return $count;
    }

    /**
     * 日志目录属主/权限诊断（给 CLI 与升级脚本看，不写日志）
     *
     * 运维里最难判断的一件事是"到底该 chown 给谁"，这里把答案算出来：
     *   - target_user / target_uid：推断出的 web 用户（取自 data/logs、data/ 的属主，
     *     都是 root 时按常见 web 用户名猜）
     *   - current_user：当前进程用户（计划任务常是 root）
     *   - can_chown：当前进程有没有资格 chown（只有 root 能改别人名下的文件）
     *   - bad：属主不对或不可写的目录清单（空数组 = 一切正常）
     *
     * @return array{base:string,base_owner:string,target_user:string,target_uid:int,
     *               current_user:string,can_chown:bool,bad:array<int,array<string,string>>}
     */
    public static function logPermissionReport(): array {
        [$uid, $gid] = self::targetOwner();
        $report = [
            'base'         => self::$baseDir,
            'base_owner'   => is_dir(self::$baseDir) ? self::ownerName(self::$baseDir) : '（目录不存在）',
            'target_user'  => $uid > 0 ? self::nameOfUid($uid) : '',
            'target_uid'   => $uid,
            'current_user' => self::currentUserName(),
            'can_chown'    => self::isRoot() && $uid > 0 && function_exists('chown'),
            'bad'          => [],
        ];
        if (!is_dir(self::$baseDir)) {
            return $report;
        }
        foreach ((array)glob(self::$baseDir . '/*', GLOB_ONLYDIR) as $dir) {
            $o = @fileowner($dir);
            // 目标用户能不能写：属主一致且 u+w，或属组一致且 g+w，或 other+w
            $mode = @fileperms($dir);
            $writable = false;
            if ($mode !== false && $o !== false) {
                $writable = ($o === $uid && ($mode & 0x0080))
                         || (($mode & 0x0010) && @filegroup($dir) === $gid && $gid > 0)
                         || (bool)($mode & 0x0002);
            }
            if (!$writable) {
                $report['bad'][] = [
                    'path'  => basename($dir),
                    'owner' => self::ownerName($dir),
                    'mode'  => $mode === false ? '?' : substr(sprintf('%o', $mode), -4),
                ];
            }
        }
        return $report;
    }

    /** uid → 用户名（posix 不可用时退回 #uid） */
    private static function nameOfUid(int $uid): string {
        if (function_exists('posix_getpwuid')) {
            $pw = @posix_getpwuid($uid);
            if (is_array($pw) && isset($pw['name'])) {
                return (string)$pw['name'];
            }
        }
        return '#' . $uid;
    }

    /** 当前进程用户名 */
    private static function currentUserName(): string {
        if (function_exists('posix_getpwuid') && function_exists('posix_geteuid')) {
            $pw = @posix_getpwuid(posix_geteuid());
            if (is_array($pw) && isset($pw['name'])) {
                return (string)$pw['name'];
            }
        }
        return function_exists('get_current_user') ? (string)get_current_user() : '?';
    }

    /** 取路径属主名（用于告警文案；posix 不可用时退回 uid） */
    private static function ownerName(string $path): string {
        $uid = @fileowner($path);
        if ($uid === false) {
            return '未知';
        }
        if (function_exists('posix_getpwuid')) {
            $pw = posix_getpwuid($uid);
            if (is_array($pw) && isset($pw['name'])) {
                return (string)$pw['name'];
            }
        }
        return '#' . $uid;
    }

    private static function warnOnce(string $dir, string $reason): void {
        if (isset(self::$warned[$dir])) return;
        self::$warned[$dir] = true;
        $user = function_exists('posix_getpwuid')
            ? (posix_getpwuid(posix_geteuid())['name'] ?? '?')
            : get_current_user();
        @error_log('[Logger] 日志目录' . $reason . '：' . $dir . '（当前进程用户：' . $user . '）');
    }
}