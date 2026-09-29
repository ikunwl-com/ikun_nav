<?php
/**
 * 模块基础设施：MuModule 基类 + MuModules 管理器 + 通用辅助（验证码/分页）
 * 由 include.php 在类与门面定义之后 require；本文件再逐个加载 modules/ 下功能模块。
 *
 * 对用户而言 multiuser 是“一个全自带插件”；对内每个功能是一个模块文件，互不耦合、可在后台单独开关。
 * 模块统一通过本框架挂到基座插槽（个人中心菜单 / 页面 / POST / 后台），无需各自再处理路由。
 */

if (!defined('APP_VERSION')) {
    die('Forbidden');
}

// =====================================================================
//                            模块基类
// =====================================================================
abstract class MuModule
{
    public $key = '';        // 模块唯一标识（也是默认 action）
    public $title = '';      // 显示名（前台菜单 / 页面标题）
    public $icon = 'ti ti-point';
    public $adminTitle = ''; // 后台管理 Tab 标题（空则用 $title）
    public $adminSwitch = ''; // 后台「功能模块开关」里的名字（空则用 $title）

    /** 是否启用（后台配置 mod_{key}） */
    public function enabled(): bool
    {
        return mu_config('mod_' . $this->key, '1') === '1';
    }

    /** 后台模块开关显示名（后台列表由注册表驱动，名字各自声明，不再在页面里硬编码） */
    public function switchLabel(): string
    {
        if ($this->adminSwitch !== '') {
            return $this->adminSwitch;
        }
        return $this->title !== '' ? $this->title : $this->key;
    }

    /** 个人中心菜单项；返回 null 则不进菜单 */
    public function menu(): ?array
    {
        return ['key' => $this->key, 'title' => $this->title, 'url' => mu_url($this->key), 'icon' => $this->icon];
    }

    /**
     * 渲染模块页面（返回 HTML 片段，会被统一外壳 mu_layout 包裹；调用时已确保登录）
     * @param array $user 当前用户
     * @param array $get  $_GET
     * @param string $sub action 去掉 "key_" 后的子动作
     */
    public function render(array $user, array $get, string $sub = ''): string
    {
        return '';
    }

    /**
     * 处理模块 POST（已过 CSRF / 登录校验）。返回 true 表示已认领（通常内部已 redirect）
     */
    public function post(array $user, string $sub, array $post): bool
    {
        return false;
    }

    /**
     * 旧 action 名的兼容别名：[完整 action => 本模块子动作]
     * 历史上把子动作的前缀写成了别的名字（如 site_claim_apply，而模块 key 是 site_manage），
     * 前缀对不上会导致 MuModules::resolve() 解析不到模块、POST 被静默丢弃
     * （表现为「提交后跳回个人中心、无任何提示、也没落库」）。
     * 改名后把旧名登记到这里，老页面里缓存着的表单仍能提交成功。
     */
    public function postAliases(): array
    {
        return [];
    }

    /** 后台管理区块 HTML（已废弃直接调用：由 adminTabs() 统一收编，保留兼容） */
    public function adminRender(): string
    {
        return '';
    }

    /**
     * 后台管理 Tab 列表：一个模块可占多个 Tab（如支付 = 设置 + 订单）
     * 默认：adminRender() 非空时占一个 Tab。返回 [['key','title','html'], ...]
     */
    public function adminTabs(): array
    {
        $html = $this->adminRender();
        if ($html === '') {
            return [];
        }
        return [[
            'key'   => $this->key,
            'title' => $this->adminTitle !== '' ? $this->adminTitle : $this->title,
            'html'  => $html,
        ]];
    }

    /** 后台 POST 认领（$action 为完整动作名）；返回 true 表示已处理 */
    public function adminPost(string $action, array $post): bool
    {
        return false;
    }

    /** 模块启动：注册本模块需要的核心/基座钩子（只在启用时由管理器调用一次） */
    public function boot(): void
    {
    }

    // —— 工具 ——
    protected function table(string $name): string
    {
        return Database::table($name);
    }

    /** 读本模块配置（键 mod_{key}_{k}） */
    protected function option(string $k, string $d = ''): string
    {
        return mu_config('mod_' . $this->key . '_' . $k, $d);
    }

    /** 简单分页 HTML；$baseUrl 已含 action，函数补 &page=n */
    protected function pager(int $total, int $page, int $perPage, string $baseUrl): string
    {
        $pages = (int)ceil($total / $perPage);
        if ($pages <= 1) return '';
        $h = '<div class="mu-pager">';
        for ($i = 1; $i <= $pages; $i++) {
            if ($i === $page) {
                $h .= '<span class="cur">' . $i . '</span>';
            } else {
                $sep = strpos($baseUrl, '?') === false ? '?' : '&';
                $h .= '<a href="' . Security::eAttr($baseUrl . $sep . 'page=' . $i) . '">' . $i . '</a>';
            }
        }
        return $h . '</div>';
    }
}

// =====================================================================
//                          模块管理器（单例）
// =====================================================================
class MuModules
{
    private static $items = [];
    /** 已声明模块（含被后台关掉的）——只给后台开关列表用，见 declared() */
    private static $declared = [];
    private static $booted = false;

    public static function register(MuModule $m): void
    {
        // 不论启用与否都进 declared：否则后台关掉某模块后，它就从开关列表里消失，再也开不回来
        self::$declared[$m->key] = $m;
        if ($m->enabled()) {
            self::$items[$m->key] = $m;
        }
    }

    /** @return MuModule[] 当前启用的模块 */
    public static function all(): array
    {
        return self::$items;
    }

    /** @return MuModule[] 全部已声明模块（含已停用），后台「功能模块开关」用 */
    public static function declared(): array
    {
        return self::$declared;
    }

    public static function get(string $key): ?MuModule
    {
        return self::$items[$key] ?? null;
    }

    public static function bootAll(): void
    {
        if (self::$booted) return;
        self::$booted = true;
        foreach (self::$items as $m) {
            try {
                $m->boot();
            } catch (Throwable $e) {
                Logger::log('plugin_error', 'multiuser 模块启动失败 ' . $m->key . ': ' . $e->getMessage());
            }
        }
    }

    /** 个人中心菜单（保持注册顺序） */
    public static function menus(): array
    {
        $out = [];
        foreach (self::$items as $m) {
            $menu = $m->menu();
            if ($menu) $out[] = $menu;
        }
        return $out;
    }

    /**
     * 把 action 解析到 [模块, 子动作]
     * action === key            -> [$m, '']
     * action 以 "key_" 开头      -> [$m, 余下部分]；长 key 优先，避免前缀歧义
     */
    public static function resolve(string $action): array
    {
        $keys = array_keys(self::$items);
        usort($keys, function ($a, $b) { return strlen($b) <=> strlen($a); });
        foreach ($keys as $key) {
            if ($action === $key) {
                return [self::$items[$key], ''];
            }
            if (strpos($action, $key . '_') === 0) {
                return [self::$items[$key], substr($action, strlen($key) + 1)];
            }
        }
        return [null, ''];
    }
}

// =====================================================================
//                      通用 HTTP 客户端（短信/实名/支付网关）
//   优先 curl，退化到 file_get_contents；统一超时与错误返回。
//   不依赖任何第三方库，纯 PHP 实现。
// =====================================================================
class MuHttp
{
    /**
     * 发起 HTTP 请求
     * @return array{ok:bool,status:int,body:string,error:string,headers:array}
     */
    public static function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 15): array
    {
        $method = strtoupper($method);
        $ret = ['ok' => false, 'status' => 0, 'body' => '', 'error' => '', 'headers' => []];

        if (function_exists('curl_init')) {
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL            => $url,
                CURLOPT_CUSTOMREQUEST  => $method,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CONNECTTIMEOUT => $timeout,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HEADER         => false,
            ]);
            if ($headers) {
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            }
            if ($body !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            }
            $resp = curl_exec($ch);
            $errno = curl_errno($ch);
            $error = curl_error($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($errno) {
                $ret['error'] = 'curl(' . $errno . '): ' . $error;
                return $ret;
            }
            $ret['ok'] = true;
            $ret['status'] = $status;
            $ret['body'] = (string)$resp;
            return $ret;
        }

        // file_get_contents 兜底
        $opts = ['http' => [
            'method'        => $method,
            'timeout'       => $timeout,
            'ignore_errors' => true,
            'header'        => implode("\r\n", $headers),
        ]];
        if ($body !== null) {
            $opts['http']['content'] = $body;
        }
        $ctx = stream_context_create($opts);
        $resp = @file_get_contents($url, false, $ctx);
        if ($resp === false) {
            $ret['error'] = 'http request failed';
            return $ret;
        }
        $ret['ok'] = true;
        $ret['status'] = isset($http_response_header) ? (int)substr($http_response_header[0] ?? '', 9, 3) : 200;
        $ret['body'] = (string)$resp;
        return $ret;
    }

    public static function get(string $url, array $headers = [], int $timeout = 15): array
    {
        return self::request('GET', $url, $headers, null, $timeout);
    }

    public static function post(string $url, array $headers = [], ?string $body = null, int $timeout = 15): array
    {
        return self::request('POST', $url, $headers, $body, $timeout);
    }

    /** POST JSON */
    public static function postJson(string $url, $data, array $headers = [], int $timeout = 15): array
    {
        $json = is_string($data) ? $data : json_encode($data, JSON_UNESCAPED_UNICODE);
        $headers[] = 'Content-Type: application/json';
        $headers[] = 'Content-Length: ' . strlen($json);
        return self::request('POST', $url, $headers, $json, $timeout);
    }

    /** 读取原始响应头（需要 headers 时用 request + 此辅助解析不适用，单独取最后一次请求头） */
    public static function lastHeader(array $rawHeaders, string $name): string
    {
        $name = strtolower($name);
        foreach ($rawHeaders as $h) {
            if (stripos($h, $name . ':') === 0) {
                return trim(substr($h, strlen($name) + 1));
            }
        }
        return '';
    }
}

// =====================================================================
//                       通用验证码（邮箱 / 手机）
//  默认 dev 通道：生成验证码、写日志并把明文回传页面（仅测试）；
//  真实 SMTP / 短信可通过过滤器 mu_send_code 接管（返回 handled=true）。
//  过滤器返回：['handled'=>true] 已接管；可带 ok=false + error=失败原因，
//  失败时 MuCode 返回 ok=false 并把原因透出页面（不回显验证码明文）。
// =====================================================================
class MuCode
{
    public static function send(string $target, string $scene): array
    {
        $target = trim($target);
        if ($target === '') return ['ok' => false, 'msg' => '请填写邮箱/手机号', 'dev_code' => ''];

        $tbl = Database::table('multiuser_verify_code');
        $last = Database::queryOne(
            "SELECT created_at FROM {$tbl} WHERE target = ? AND scene = ? ORDER BY id DESC LIMIT 1",
            [$target, $scene]
        );
        if ($last && time() - strtotime($last['created_at']) < 60) {
            return ['ok' => false, 'msg' => '发送过于频繁，请 60 秒后再试', 'dev_code' => ''];
        }

        $code = (string)random_int(100000, 999999);
        Database::execute("DELETE FROM {$tbl} WHERE target = ? AND scene = ?", [$target, $scene]);
        Database::execute(
            "INSERT INTO {$tbl} (target, scene, code, expire_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))",
            [$target, $scene, $code]
        );

        // 通道策略：auto（默认，邮箱自动走 notify 插件 SMTP）/ dev（强制页面回显，便于测试）
        $channel = mu_config('code_channel', 'auto');
        $ctx = ['target' => $target, 'scene' => $scene, 'code' => $code, 'channel' => $channel];

        // 1) 外部过滤器最高优先接管（如短信插件、自定义发信）
        //    返回 ['handled'=>true, 'ok'=>true/false, 'msg'=>..., 'error'=>...]
        $sent = Plugin::filter('mu_send_code', ['handled' => false, 'ok' => true, 'msg' => '', 'error' => ''], [$ctx]);
        if (!empty($sent['handled'])) {
            if (!empty($sent['error']) || empty($sent['ok'])) {
                // 通道接管但发送失败：把原因透出，且绝不回显验证码明文
                return ['ok' => false, 'msg' => (string)($sent['error'] !== '' ? $sent['error'] : ($sent['msg'] ?? '验证码发送失败')), 'dev_code' => ''];
            }
            return ['ok' => true, 'msg' => (string)($sent['msg'] ?: '验证码已发送'), 'dev_code' => ''];
        }
        $handled = false;
        $devCode = '';
        $msg = '验证码已发送';

        // 2) 邮箱场景：自动对接 notify「邮箱通知」插件的 SMTP（运行时检测，规避加载顺序/未启用）
        if (!$handled && $channel !== 'dev') {
            $isEmail = filter_var($target, FILTER_VALIDATE_EMAIL) !== false;
            if ($isEmail && Plugin::isEnabled('notify') && function_exists('notify_send')) {
                if (self::sendViaNotify($target, $scene, $code)) {
                    $handled = true;
                    $msg = '验证码已发送至邮箱 ' . $target;
                } else {
                    Logger::log('multiuser', "[验证码] notify SMTP 发送失败，回退显示 scene={$scene} target={$target}");
                }
            }
        }

        // 3) 没有真实通道成功发送：写日志；dev 模式或 auto 兜底时把明文回传页面，保证流程可走通
        if (!$handled) {
            Logger::log('multiuser', "[验证码] scene={$scene} target={$target} code={$code} channel={$channel}");
            $devCode = $code;
            $msg = $channel === 'dev' ? '测试模式，验证码已生成' : '真实发送通道未就绪（请启用并配置 notify 邮箱插件），已临时显示验证码';
        }
        return ['ok' => true, 'msg' => $msg, 'dev_code' => $devCode];
    }

    /**
     * 通过 notify 邮箱通知插件（SMTP）向指定邮箱发送验证码
     * 仅在运行时检测到 notify 已启用且函数存在时调用；任何异常都返回 false 交上层回退
     */
    private static function sendViaNotify(string $email, string $scene, string $code): bool
    {
        $siteName = function_exists('setting') ? setting('site_name', '懒人导航') : '懒人导航';
        $sceneTitle = $scene === 'bind_email' ? '邮箱绑定验证' : '邮箱验证码';
        $subject = '【' . $siteName . '】' . $sceneTitle;
        $content = '<p>您好：</p>'
            . '<p>您正在进行「' . htmlspecialchars($sceneTitle, ENT_QUOTES) . '」，本次验证码为：</p>'
            . '<p style="font-size:26px;font-weight:700;letter-spacing:6px;color:#667eea;margin:12px 0">' . $code . '</p>'
            . '<p>验证码 10 分钟内有效，请勿向他人泄露；如非本人操作，可忽略本邮件。</p>';
        $body = function_exists('notify_email_template') ? notify_email_template($sceneTitle, $content) : $content;
        try {
            return (bool)notify_send('mu_' . $scene, $subject, $body, [$email]);
        } catch (Throwable $e) {
            Logger::log('plugin_error', 'multiuser 调用 notify 发信异常: ' . $e->getMessage());
            return false;
        }
    }

    public static function verify(string $target, string $scene, string $code): array
    {
        if ($code === '') return ['ok' => false, 'msg' => '请输入验证码'];
        $tbl = Database::table('multiuser_verify_code');
        $row = Database::queryOne(
            "SELECT * FROM {$tbl} WHERE target = ? AND scene = ? ORDER BY id DESC LIMIT 1",
            [$target, $scene]
        );
        if (!$row) return ['ok' => false, 'msg' => '请先获取验证码'];
        if (strtotime($row['expire_at']) < time()) return ['ok' => false, 'msg' => '验证码已过期，请重新获取'];
        if (!hash_equals((string)$row['code'], (string)$code)) return ['ok' => false, 'msg' => '验证码不正确'];
        Database::execute("DELETE FROM {$tbl} WHERE target = ? AND scene = ?", [$target, $scene]);
        return ['ok' => true, 'msg' => 'ok'];
    }
}

// =====================================================================
//               加载各功能模块（每个文件末尾自行 MuModules::register）
// =====================================================================
$muModuleFiles = ['vip', 'points', 'level', 'wallet', 'checkin', 'social', 'favorite', 'site_manage', 'verify', 'profile_ext', 'sms', 'realname', 'pay'];
foreach ($muModuleFiles as $muModFile) {
    $muModPath = __DIR__ . '/' . $muModFile . '.php';
    if (is_file($muModPath)) {
        require_once $muModPath;
    }
}

// =====================================================================
//         老站兼容：自建表命名统一（旧通用名 → multiuser_*）自检兜底
// =====================================================================
/**
 * 2026-09-20 起 multiuser 的 13 张自建表统一加 multiuser_ 前缀（避免和其它插件撞名）。
 *
 * 正常迁移路径是站长访问 /install/upgrade_v2.php（那里的 migratePluginTables 带严格计数核对）。
 * 但如果有人更新完代码却没访问升级页：库里还是旧表名，而代码已经按新名读 —— 前台直接报错。
 * 这里做一次轻量自检兜底，把这个空档补上：
 *   - 快路径：主表已是新名（全新安装 / 已迁移）→ 打标记，之后每次请求零查询。
 *   - 慢路径：新表不存在 且 旧表存在 → RENAME TABLE（原子操作，数据/索引/自增原样保留）。
 *   - 旧表不存在、或新表已存在 → 一律不动。脚本绝不 DROP 任何表。
 */
function mu_migrate_legacy_tables(): void
{
    // 标记位：已确认迁移完成的站点直接跳过
    if (function_exists('mu_config') && mu_config('tbl_renamed', '0') === '1') {
        return;
    }

    $renames = [
        'users'       => 'multiuser_users',
        'user_meta'   => 'multiuser_user_meta',
        'points_log'  => 'multiuser_points_log',
        'coin_log'    => 'multiuser_coin_log',
        'checkin'     => 'multiuser_checkin',
        'follow'      => 'multiuser_follow',
        'friend'      => 'multiuser_friend',
        'favorite'    => 'multiuser_favorite',
        'site_claim'  => 'multiuser_site_claim',
        'verify_code' => 'multiuser_verify_code',
        'pay_order'   => 'multiuser_pay_order',
        'vip_tier'    => 'multiuser_vip_tier',
        'level_title' => 'multiuser_level_title',
    ];

    $exists = function (string $full): bool {
        return (bool)Database::queryOne(
            "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?",
            [$full]
        );
    };

    try {
        // 快路径：主表已是新名 → 全新安装或已迁移，打标记收工
        if ($exists(Database::table('multiuser_users'))) {
            Plugin::setConfig('multiuser', 'tbl_renamed', '1');
            return;
        }

        $done = 0;
        foreach ($renames as $old => $new) {
            $oldFull = Database::table($old);
            $newFull = Database::table($new);
            if (!$exists($oldFull) || $exists($newFull)) {
                continue;
            }
            Database::execute("RENAME TABLE `{$oldFull}` TO `{$newFull}`");
            $done++;
        }
        if ($done > 0) {
            Logger::log('plugin_info', "multiuser 自建表命名统一自检：改名 {$done} 张表（旧通用名 → multiuser_* 前缀）");
        }
        Plugin::setConfig('multiuser', 'tbl_renamed', '1');
    } catch (Throwable $e) {
        // 自检失败不能拖垮页面：只记日志，后续查询若真缺表会由各模块自己的 ensureTable 兜住
        Logger::log('plugin_error', 'multiuser 表名自检失败: ' . $e->getMessage());
    }
}

// =====================================================================
//               模块统一对接到基座插槽（只在这里对接一次）
// =====================================================================
if (Plugin::isEnabled('multiuser')) {

    // 老站兼容：自建表命名统一自检（全新站点会在第一次请求后置位标记，之后零开销）
    mu_migrate_legacy_tables();

    // 个人中心菜单：基座 [概览/账号设置] 之后，按模块顺序追加
    Plugin::addFilter('mu_center_tabs', function ($tabs, $ctx) {
        foreach (MuModules::menus() as $m) {
            $tabs[] = $m;
        }
        return $tabs;
    }, 50);

    // 后台「多用户管理」页：模块自身的卡片由 admin.php 经 adminTabs() 分 Tab 渲染；
    // mu_admin_sections 钩子保留给外部对接插件输出自己的管理卡（admin.php 会把钩子内容收进「扩展」Tab）
}
