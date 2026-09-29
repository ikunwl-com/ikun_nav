<?php
/**
 * 多用户系统「用户基座」插件 - 主文件（启用时由 Plugin::init() 加载）
 *
 * 分层：
 *   MultiUserModel  数据与业务（users / user_meta / sites.mu_user_id），并在关键流程埋生命周期钩子
 *   MultiUser       对外稳定门面（扩展插件只依赖它，不直接 SQL、不碰 session 键名）
 *   全局函数         mu_url/mu_config/mu_current_user/mu_is_logged_in（向后兼容与模板便捷使用）
 *
 * 对扩展插件开放的契约见 docs/EXTEND.md（钩子清单、meta 规范、能力层、插槽、自保模板）。
 *
 * 设计原则：不修改 core/、不向根目录写文件；前台入口在插件内 public/index.php。
 */

if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Forbidden');
}

/** 基座版本（对外契约版本，扩展可用 MultiUser::version() / API_VERSION 判断兼容性） */
if (!defined('MU_VERSION')) {
    define('MU_VERSION', '1.5.0');
    define('MU_API_VERSION', 1);
}

/** 插件自包含前台入口 URL（全部文件都在插件目录内） */
if (!defined('MU_ENTRY_URL')) {
    define('MU_ENTRY_URL', '/plugins/multiuser/public/index.php');
}

/**
 * 统一生成前台入口 URL，避免把入口路径散落到各文件（以后调整入口只改这里）
 *
 * 已注册伪静态路由的 action（登录/注册/个人中心/账号设置/各模块主页）经核心
 * Rewrite 生成，三种 URL 模式自动适配（动态 /?route=xxx、伪静态 /user/login/、
 * index.php 式）；其余动作（模块子动作、POST 端点）仍走插件自带入口，保证向后兼容。
 */
function mu_url(string $action = '', array $params = []): string
{
    if ($action !== '') {
        $map = mu_rewrite_action_map();
        if (isset($map[$action]) && class_exists('Rewrite')) {
            return Rewrite::url($map[$action], $params);
        }
        $params = array_merge(['action' => $action], $params);
    }
    return MU_ENTRY_URL . ($params ? '?' . http_build_query($params) : '');
}

/**
 * 可伪静态化的 action → 路由 key 映射（基座固定页 + 已启用模块主页）
 * 模块注册进 MuModules 后自动出现在这里，无需逐个配置
 */
function mu_rewrite_action_map(): array
{
    $map = [
        'login'     => 'mu_login',
        'register'  => 'mu_register',
        'center'    => 'mu_center',
        'profile'   => 'mu_profile',
        'user_home' => 'mu_user_home',
    ];
    if (class_exists('MuModules')) {
        foreach (MuModules::all() as $m) {
            $map[$m->key] = 'mu_mod_' . $m->key;
        }
    }
    return $map;
}

/** 读取本插件配置（带默认值） */
function mu_config(string $key, string $default = ''): string
{
    $val = Plugin::config('multiuser', $key, null);
    return $val === null ? $default : (string)$val;
}

// =====================================================================
//                          数据与业务模型
// =====================================================================
class MultiUserModel
{
    /** 前台用户在 $_SESSION 中的键 */
    public const SESS_UID      = 'mu_user_id';
    public const SESS_USERNAME = 'mu_username';

    /** user_meta 中非标量值的存储前缀（读取时据此 json 解码） */
    private const META_JSON_PREFIX = '@JSON@';

    // ----------------------- 注册 / 登录 -----------------------

    /**
     * 注册新用户
     * @return array{ok:bool,msg:string,id:int}
     */
    public function register(string $username, string $password, string $email, string $nickname, string $ip): array
    {
        $username = Security::cleanString($username, 50);
        $email    = Security::cleanString($email, 100);
        $nickname = Security::cleanString($nickname, 50);

        if (!Security::validateUsername($username)) {
            return ['ok' => false, 'msg' => '用户名需为 3-20 位字母、数字或下划线', 'id' => 0];
        }
        $pwCheck = Security::validatePassword($password);
        if (!$pwCheck['valid']) {
            return ['ok' => false, 'msg' => implode('；', $pwCheck['errors']), 'id' => 0];
        }
        if ($email !== '') {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return ['ok' => false, 'msg' => '邮箱格式不正确', 'id' => 0];
            }
        } elseif (mu_config('require_email', '0') === '1') {
            return ['ok' => false, 'msg' => '请填写邮箱', 'id' => 0];
        }
        if ($this->getByUsername($username)) {
            return ['ok' => false, 'msg' => '用户名已被占用', 'id' => 0];
        }
        if ($email !== '' && $this->getByEmail($email)) {
            return ['ok' => false, 'msg' => '该邮箱已被注册', 'id' => 0];
        }

        // —— 扩展拦截点：邀请码 / 验证码 / 人工审核 / 注册协议等（filter，可阻断） ——
        $guard = Plugin::filter('mu_before_register', ['allow' => true, 'errors' => []], [[
            'input' => ['username' => $username, 'email' => $email, 'nickname' => $nickname],
            'ip'    => $ip,
            'post'  => $_POST,
        ]]);
        if (empty($guard['allow'])) {
            $errors = $guard['errors'] ?? [];
            $msg = is_array($errors) && $errors ? (string)reset($errors) : '当前不允许注册';
            return ['ok' => false, 'msg' => $msg, 'id' => 0];
        }

        if ($nickname === '') {
            $nickname = $username;
        }

        $tbl  = Database::table('multiuser_users');
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $id = Database::insert(
            "INSERT INTO {$tbl} (username, password_hash, email, nickname, status, register_ip)
             VALUES (?, ?, ?, ?, 1, ?)",
            [$username, $hash, $email, $nickname, $ip]
        );

        Logger::log('multiuser', "[注册成功] 用户={$username}(ID:{$id}) IP={$ip}");
        // —— 扩展事件：注册完成（可用于发欢迎积分、初始化资料等） ——
        Plugin::hook('mu_after_register', [[
            'user_id'  => (int)$id,
            'username' => $username,
            'email'    => $email,
            'ip'       => $ip,
        ]]);
        return ['ok' => true, 'msg' => '注册成功', 'id' => $id];
    }

    /**
     * 登录校验（含禁用、失败计数、临时锁定、扩展风控拦截）
     * @return array{ok:bool,msg:string,user:?array}
     */
    public function verifyLogin(string $username, string $password, string $ip): array
    {
        $username = Security::cleanString($username, 50);
        $user = $this->getByUsername($username);

        if (!$user) {
            $this->emitLoginFailed($username, $ip, 'user_not_found');
            return ['ok' => false, 'msg' => '用户名或密码错误', 'user' => null];
        }
        if ((int)$user['status'] !== 1) {
            $this->emitLoginFailed($username, $ip, 'disabled');
            Logger::log('multiuser', "[登录拒绝-已禁用] 用户={$username} IP={$ip}");
            return ['ok' => false, 'msg' => '该账号已被禁用，请联系管理员', 'user' => null];
        }
        if (!empty($user['locked_until']) && strtotime($user['locked_until']) > time()) {
            $this->emitLoginFailed($username, $ip, 'locked');
            $left = ceil((strtotime($user['locked_until']) - time()) / 60);
            return ['ok' => false, 'msg' => "失败次数过多，账号已临时锁定，请 {$left} 分钟后再试", 'user' => null];
        }

        if (!password_verify($password, $user['password_hash'])) {
            $fail = (int)$user['login_fail'] + 1;
            $lockThreshold = max(3, (int)mu_config('fail_lock', '5'));
            $locked = null;
            if ($fail >= $lockThreshold) {
                $locked = date('Y-m-d H:i:s', time() + 15 * 60);
                $fail = 0;
            }
            Database::execute(
                "UPDATE " . Database::table('multiuser_users') . " SET login_fail = ?, locked_until = ? WHERE id = ?",
                [$fail, $locked, (int)$user['id']]
            );
            $this->emitLoginFailed($username, $ip, 'bad_password');
            return ['ok' => false, 'msg' => '用户名或密码错误', 'user' => null];
        }

        // —— 扩展拦截点：异地登录 / 二次验证 / 风控冻结等（filter，可阻断） ——
        $guard = Plugin::filter('mu_before_login', ['allow' => true, 'errors' => []], [[
            'user' => $user,
            'ip'   => $ip,
        ]]);
        if (empty($guard['allow'])) {
            $errors = $guard['errors'] ?? [];
            $msg = is_array($errors) && $errors ? (string)reset($errors) : '当前不允许登录';
            $this->emitLoginFailed($username, $ip, 'blocked_by_extension');
            return ['ok' => false, 'msg' => $msg, 'user' => null];
        }

        Database::execute(
            "UPDATE " . Database::table('multiuser_users') . " SET login_fail = 0, locked_until = NULL, last_login_at = NOW(), last_login_ip = ? WHERE id = ?",
            [$ip, (int)$user['id']]
        );
        $user['login_fail'] = 0;
        $user['locked_until'] = null;
        Logger::log('multiuser', "[登录成功] 用户={$username}(ID:{$user['id']}) IP={$ip}");
        return ['ok' => true, 'msg' => '登录成功', 'user' => $user];
    }

    /** 建立前台登录会话（防 Session Fixation），并触发 mu_after_login */
    public function loginSession(array $user): void
    {
        Security::regenerateSession();
        $_SESSION[self::SESS_UID]      = (int)$user['id'];
        $_SESSION[self::SESS_USERNAME] = $user['username'];
        Plugin::hook('mu_after_login', [['user' => $user]]);
    }

    /** 退出前台登录（只清前台用户键，不影响后台管理员会话），触发 mu_after_logout */
    public function logoutSession(): void
    {
        $uid = (int)($_SESSION[self::SESS_UID] ?? 0);
        unset($_SESSION[self::SESS_UID], $_SESSION[self::SESS_USERNAME]);
        Plugin::hook('mu_after_logout', [['user_id' => $uid]]);
    }

    private function emitLoginFailed(string $username, string $ip, string $reason): void
    {
        Plugin::hook('mu_login_failed', [['username' => $username, 'ip' => $ip, 'reason' => $reason]]);
    }

    // ----------------------- 基础查询 -----------------------

    public function getById(int $id): ?array
    {
        if ($id <= 0) return null;
        return Database::queryOne("SELECT * FROM " . Database::table('multiuser_users') . " WHERE id = ?", [$id]);
    }

    public function getByUsername(string $username): ?array
    {
        if ($username === '') return null;
        return Database::queryOne("SELECT * FROM " . Database::table('multiuser_users') . " WHERE username = ?", [$username]);
    }

    public function getByEmail(string $email): ?array
    {
        if ($email === '') return null;
        return Database::queryOne("SELECT * FROM " . Database::table('multiuser_users') . " WHERE email = ?", [$email]);
    }

    // ----------------------- 资料 / 密码 -----------------------

    public function updateProfile(int $uid, string $nickname, string $email): array
    {
        $nickname = Security::cleanString($nickname, 50);
        $email    = Security::cleanString($email, 100);
        if ($nickname === '') {
            return ['ok' => false, 'msg' => '昵称不能为空'];
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'msg' => '邮箱格式不正确'];
        }
        if ($email !== '') {
            $other = Database::queryOne(
                "SELECT id FROM " . Database::table('multiuser_users') . " WHERE email = ? AND id <> ?",
                [$email, $uid]
            );
            if ($other) {
                return ['ok' => false, 'msg' => '该邮箱已被其他账号占用'];
            }
        }
        Database::execute(
            "UPDATE " . Database::table('multiuser_users') . " SET nickname = ?, email = ? WHERE id = ?",
            [$nickname, $email, $uid]
        );
        Plugin::hook('mu_profile_updated', [['user_id' => $uid, 'data' => ['nickname' => $nickname, 'email' => $email]]]);
        return ['ok' => true, 'msg' => '资料已更新'];
    }

    public function changePassword(int $uid, string $oldPassword, string $newPassword): array
    {
        $user = $this->getById($uid);
        if (!$user) {
            return ['ok' => false, 'msg' => '用户不存在'];
        }
        if (!password_verify($oldPassword, $user['password_hash'])) {
            return ['ok' => false, 'msg' => '原密码不正确'];
        }
        $pwCheck = Security::validatePassword($newPassword);
        if (!$pwCheck['valid']) {
            return ['ok' => false, 'msg' => implode('；', $pwCheck['errors'])];
        }
        $hash = password_hash($newPassword, PASSWORD_BCRYPT);
        Database::execute(
            "UPDATE " . Database::table('multiuser_users') . " SET password_hash = ? WHERE id = ?",
            [$hash, $uid]
        );
        Logger::log('multiuser', "[用户改密] ID={$uid} 用户={$user['username']}");
        Plugin::hook('mu_password_changed', [['user_id' => $uid]]);
        return ['ok' => true, 'msg' => '密码修改成功'];
    }

    // ===================== user_meta 扩展资料 API =====================

    /** 编码：标量原样存，数组/对象以 JSON 前缀存储 */
    private function encodeMeta($value): string
    {
        if (is_scalar($value) || $value === null) {
            return (string)$value;
        }
        return self::META_JSON_PREFIX . json_encode($value, JSON_UNESCAPED_UNICODE);
    }

    /** 解码：带 JSON 前缀的还原，其余原样返回 */
    private function decodeMeta(?string $raw)
    {
        if ($raw === null) return null;
        if (strpos($raw, self::META_JSON_PREFIX) === 0) {
            return json_decode(substr($raw, strlen(self::META_JSON_PREFIX)), true);
        }
        return $raw;
    }

    /** 读取单个扩展属性（不存在返回 $default） */
    public function getMeta(int $uid, string $key, $default = null)
    {
        if ($uid <= 0 || $key === '') return $default;
        $row = Database::queryOne(
            "SELECT meta_value FROM " . Database::table('multiuser_user_meta') . " WHERE user_id = ? AND meta_key = ?",
            [$uid, $key]
        );
        return $row ? $this->decodeMeta($row['meta_value']) : $default;
    }

    /** 写入单个扩展属性（存在则更新，依赖 user_id+meta_key 唯一键） */
    public function setMeta(int $uid, string $key, $value): void
    {
        if ($uid <= 0 || $key === '') return;
        Database::execute(
            "INSERT INTO " . Database::table('multiuser_user_meta') . " (user_id, meta_key, meta_value) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE meta_value = VALUES(meta_value)",
            [$uid, $key, $this->encodeMeta($value)]
        );
    }

    /** 批量写入 */
    public function setMetas(int $uid, array $kv): void
    {
        foreach ($kv as $k => $v) {
            $this->setMeta($uid, (string)$k, $v);
        }
    }

    /** 读取某用户全部扩展属性 [meta_key => value] */
    public function getAllMeta(int $uid): array
    {
        $out = [];
        if ($uid <= 0) return $out;
        $rows = Database::query(
            "SELECT meta_key, meta_value FROM " . Database::table('multiuser_user_meta') . " WHERE user_id = ?",
            [$uid]
        );
        foreach ($rows as $r) {
            $out[$r['meta_key']] = $this->decodeMeta($r['meta_value']);
        }
        return $out;
    }

    /** 删除扩展属性；$key 为 null 时清空该用户全部 meta（谨慎） */
    public function deleteMeta(int $uid, ?string $key = null): void
    {
        if ($uid <= 0) return;
        $t = Database::table('multiuser_user_meta');
        if ($key === null) {
            Database::execute("DELETE FROM {$t} WHERE user_id = ?", [$uid]);
        } else {
            Database::execute("DELETE FROM {$t} WHERE user_id = ? AND meta_key = ?", [$uid, $key]);
        }
    }

    // ===================== 后台管理 =====================

    public function listUsers(int $page, int $perPage, string $keyword = ''): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;
        $u = Database::table('multiuser_users');
        $s = Database::table('sites');

        $where = '';
        $params = [];
        if ($keyword !== '') {
            $where = " WHERE u.username LIKE ? OR u.nickname LIKE ? OR u.email LIKE ? ";
            $like = '%' . $keyword . '%';
            $params = [$like, $like, $like];
        }
        $sql = "SELECT u.*, (SELECT COUNT(*) FROM {$s} s WHERE s.mu_user_id = u.id) AS site_count
                FROM {$u} u {$where}
                ORDER BY u.id DESC LIMIT {$perPage} OFFSET {$offset}";
        return Database::query($sql, $params);
    }

    public function countUsers(string $keyword = ''): int
    {
        $u = Database::table('multiuser_users');
        if ($keyword === '') {
            return (int)Database::scalar("SELECT COUNT(*) FROM {$u}");
        }
        $like = '%' . $keyword . '%';
        return (int)Database::scalar(
            "SELECT COUNT(*) FROM {$u} WHERE username LIKE ? OR nickname LIKE ? OR email LIKE ?",
            [$like, $like, $like]
        );
    }

    public function setStatus(int $uid, int $status): void
    {
        $to = $status === 1 ? 1 : 0;
        Database::execute("UPDATE " . Database::table('multiuser_users') . " SET status = ? WHERE id = ?", [$to, $uid]);
        Plugin::hook('mu_status_changed', [['user_id' => $uid, 'status' => $to]]);
    }

    public function adminResetPassword(int $uid, string $newPassword): array
    {
        $pwCheck = Security::validatePassword($newPassword);
        if (!$pwCheck['valid']) {
            return ['ok' => false, 'msg' => implode('；', $pwCheck['errors'])];
        }
        $hash = password_hash($newPassword, PASSWORD_BCRYPT);
        Database::execute(
            "UPDATE " . Database::table('multiuser_users') . " SET password_hash = ?, login_fail = 0, locked_until = NULL WHERE id = ?",
            [$hash, $uid]
        );
        Logger::log('multiuser', "[后台重置密码] 用户ID={$uid} 操作管理员=" . ($_SESSION['admin_username'] ?? '?'));
        return ['ok' => true, 'msg' => '密码已重置'];
    }

    /** 删除用户：站点不物理删除，只把归属置 0 */
    public function deleteUser(int $uid): void
    {
        Database::execute("DELETE FROM " . Database::table('multiuser_users') . " WHERE id = ?", [$uid]);
        Database::execute(
            "UPDATE " . Database::table('sites') . " SET mu_user_id = 0 WHERE mu_user_id = ?",
            [$uid]
        );
        // 通知扩展清理各自数据（订单/认证/会员等）
        Plugin::hook('mu_user_deleted', [['user_id' => $uid]]);
        Logger::log('multiuser', "[后台删除用户] 用户ID={$uid}，其站点归属已置0 操作管理员=" . ($_SESSION['admin_username'] ?? '?'));
    }

    public function stats(): array
    {
        $u = Database::table('multiuser_users');
        return [
            'total'    => (int)Database::scalar("SELECT COUNT(*) FROM {$u}"),
            'active'   => (int)Database::scalar("SELECT COUNT(*) FROM {$u} WHERE status = 1"),
            'disabled' => (int)Database::scalar("SELECT COUNT(*) FROM {$u} WHERE status = 0"),
            'today'    => (int)Database::scalar("SELECT COUNT(*) FROM {$u} WHERE DATE(created_at) = CURDATE()"),
        ];
    }

    // ===================== 用户与站点归属 =====================

    public function sitesOfUser(int $uid, int $page, int $perPage): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $offset = ($page - 1) * $perPage;
        $s = Database::table('sites');
        $c = Database::table('categories');
        return Database::query(
            "SELECT s.*, c.name AS category_name
             FROM {$s} s LEFT JOIN {$c} c ON c.id = s.category_id
             WHERE s.mu_user_id = ?
             ORDER BY s.id DESC LIMIT {$perPage} OFFSET {$offset}",
            [$uid]
        );
    }

    public function countSitesOfUser(int $uid): int
    {
        return (int)Database::scalar(
            "SELECT COUNT(*) FROM " . Database::table('sites') . " WHERE mu_user_id = ?",
            [$uid]
        );
    }

    public function userSiteStatusCounts(int $uid): array
    {
        $rows = Database::query(
            "SELECT status, COUNT(*) AS cnt FROM " . Database::table('sites') . " WHERE mu_user_id = ? GROUP BY status",
            [$uid]
        );
        $out = ['published' => 0, 'pending' => 0, 'rejected' => 0, 'offline' => 0];
        foreach ($rows as $r) {
            $out[$r['status']] = (int)$r['cnt'];
        }
        return $out;
    }

    public function bindSiteToUser(int $siteId, int $uid): void
    {
        if ($siteId <= 0 || $uid <= 0) return;
        Database::execute(
            "UPDATE " . Database::table('sites') . " SET mu_user_id = ? WHERE id = ? AND mu_user_id = 0",
            [$uid, $siteId]
        );
    }

    public function deleteOwnSite(int $siteId, int $uid): bool
    {
        $row = Database::queryOne(
            "SELECT id FROM " . Database::table('sites') . " WHERE id = ? AND mu_user_id = ?",
            [$siteId, $uid]
        );
        if (!$row) {
            return false;
        }
        if (class_exists('SiteModel')) {
            (new SiteModel())->delete($siteId);
        } else {
            Database::execute("DELETE FROM " . Database::table('sites') . " WHERE id = ?", [$siteId]);
        }
        Logger::log('multiuser', "[用户删除自己站点] site={$siteId} 用户ID={$uid}");
        return true;
    }
}

// =====================================================================
//            对外稳定门面 MultiUser —— 扩展插件只依赖本类
//   约定：扩展不直接 SQL users/user_meta、不直接读 $_SESSION 登录键，
//         只调用这里的方法，基座内部重构不影响扩展。
// =====================================================================
class MultiUser
{
    private static $model = null;     // MultiUserModel 单例（避免类型属性以兼容 PHP7.3 语法检查）
    private static $currentCache = null;
    private static $currentLoaded = false;

    /** 模型单例 */
    public static function model(): MultiUserModel
    {
        if (self::$model === null) {
            self::$model = new MultiUserModel();
        }
        return self::$model;
    }

    public static function version(): string
    {
        return MU_VERSION;
    }

    public static function isEnabled(): bool
    {
        return Plugin::isEnabled('multiuser');
    }

    /** 前台入口 URL（= mu_url） */
    public static function url(string $action = '', array $params = []): string
    {
        return mu_url($action, $params);
    }

    // ---------------- 登录态 ----------------

    public static function id(): int
    {
        return (int)($_SESSION[MultiUserModel::SESS_UID] ?? 0);
    }

    public static function isLoggedIn(): bool
    {
        return self::id() > 0;
    }

    /**
     * 当前登录用户；被删除/禁用立即失效并清会话。
     * @param string|null $key 传字段名只取该字段（如 current('nickname')）
     */
    public static function current(?string $key = null)
    {
        if (!self::$currentLoaded) {
            self::$currentLoaded = true;
            $uid = self::id();
            self::$currentCache = $uid > 0 ? self::model()->getById($uid) : null;
            if (!self::$currentCache || (int)self::$currentCache['status'] !== 1) {
                unset($_SESSION[MultiUserModel::SESS_UID], $_SESSION[MultiUserModel::SESS_USERNAME]);
                self::$currentCache = null;
            }
        }
        if (self::$currentCache === null) return null;
        return $key === null ? self::$currentCache : (self::$currentCache[$key] ?? null);
    }

    public static function get(int $uid): ?array
    {
        return self::model()->getById($uid);
    }

    public static function findByUsername(string $username): ?array
    {
        return self::model()->getByUsername($username);
    }

    // ---------------- user_meta ----------------

    public static function meta(int $uid, string $key, $default = null)
    {
        return self::model()->getMeta($uid, $key, $default);
    }

    public static function setMeta(int $uid, string $key, $value): void
    {
        self::model()->setMeta($uid, $key, $value);
    }

    public static function allMeta(int $uid): array
    {
        return self::model()->getAllMeta($uid);
    }

    public static function deleteMeta(int $uid, ?string $key = null): void
    {
        self::model()->deleteMeta($uid, $key);
    }

    // ---------------- 能力 / 权限层 ----------------
    // 扩展用 Plugin::addFilter('mu_user_can', function ($decision, $ctx) { ... }) 参与决策，
    // 返回 ['allow'=>false,'reason'=>'...'] 即可一票否决；不干预时原样返回 $decision。

    /**
     * 判断用户是否具备某能力
     * @return array{allow:bool,reason:string,cap:string,uid:int}
     */
    public static function can(int $uid, string $cap, array $ctx = []): array
    {
        $decision = ['allow' => true, 'reason' => '', 'cap' => $cap, 'uid' => $uid];
        $ctx = array_merge(['uid' => $uid, 'cap' => $cap], $ctx);
        $result = Plugin::filter('mu_user_can', $decision, [$ctx]);
        if (!is_array($result)) {
            $result = $decision;
        }
        $result['allow'] = !empty($result['allow']);
        $result['cap']   = $cap;
        $result['uid']   = $uid;
        return $result;
    }

    /** can() 的布尔版 */
    public static function canBool(int $uid, string $cap, array $ctx = []): bool
    {
        return self::can($uid, $cap, $ctx)['allow'];
    }

    // ---------------- 事件便捷封装（统一触发方式） ----------------

    /** 触发动作型钩子（通知，无返回值），payload 作为回调第一个参数 */
    public static function emit(string $hook, array $payload = []): void
    {
        Plugin::hook($hook, [$payload]);
    }

    /** 触发过滤型钩子（链式），$ctx 作为回调第二个参数 */
    public static function apply(string $filter, $default, array $ctx = [])
    {
        return Plugin::filter($filter, $default, [$ctx]);
    }
}

// =====================================================================
//                     全局兼容 / 模板便捷函数
// =====================================================================

function mu_is_logged_in(): bool
{
    return MultiUser::isLoggedIn();
}

function mu_current_user(): ?array
{
    return MultiUser::current();
}

// =====================================================================
//                          基座对核心的钩子注册
// =====================================================================
if (Plugin::isEnabled('multiuser')) {

    /**
     * 用户中心全部导航项（顶栏下拉 / 站点头部组件共用一份来源）
     * 组成：基座两项（概览、账号设置）+ 各自带模块菜单 + 对接插件经 mu_center_tabs 追加项。
     * @return array [['key','title','url','icon'], ...]
     */
    function mu_nav_items(array $user): array
    {
        $items = [
            ['key' => 'center',  'title' => '概览',     'url' => mu_url('center'),  'icon' => 'ti ti-layout-dashboard'],
            ['key' => 'profile', 'title' => '账号设置', 'url' => mu_url('profile'), 'icon' => 'ti ti-settings'],
        ];
        $items = Plugin::filter('mu_center_tabs', $items, [['user' => $user]]);
        $out   = [];
        $seen  = [];
        $seenUrl = [];
        foreach ((array)$items as $t) {
            if (!is_array($t)) {
                continue;
            }
            $key = (string)($t['key'] ?? '');
            $url = (string)($t['url'] ?? '');
            if ($url === '') {
                continue;
            }
            if ($key !== '') {
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = 1;
            }
            if (isset($seenUrl[$url])) {
                continue; // 同一目标只出现一次（模块与插件可能重复挂载）
            }
            $seenUrl[$url] = 1;
            $icon = trim((string)($t['icon'] ?? ''));
            if ($icon === '' && $key !== '' && class_exists('MuModules')) {
                $mod = MuModules::get($key);
                if ($mod) {
                    $icon = $mod->icon;
                }
            }
            if ($icon === '') {
                $icon = 'ti ti-point';
            }
            $out[] = [
                'key'   => $key,
                'title' => (string)(($t['title'] ?? '') !== '' ? $t['title'] : $key),
                'url'   => $url,
                'icon'  => $icon,
                // 可选：角标文案（如未读消息数），插件在 mu_center_tabs 里带上即可
                'badge' => (string)($t['badge'] ?? ''),
            ];
        }
        return $out;
    }

    /**
     * 渲染一个导航项 <a>（下拉/菜单共用一份标记，插件只管往 mu_center_tabs 里塞数据）
     * @param bool $active 是否高亮为当前页
     */
    function mu_nav_item_html(array $item, bool $active = false): string
    {
        $badge = (string)($item['badge'] ?? '');
        $badgeHtml = '';
        if ($badge !== '') {
            $badgeHtml = '<span style="margin-left:auto;background:#ef4444;color:#fff;border-radius:999px;'
                       . 'font-size:11px;line-height:1.7;padding:0 7px;font-weight:600">'
                       . Security::e($badge) . '</span>';
        }
        return '<a href="' . Security::eAttr((string)($item['url'] ?? '#')) . '"'
             . ($active ? ' class="active"' : '') . '>'
             . '<i class="' . Security::eAttr((string)($item['icon'] ?? 'ti ti-point')) . '"></i>'
             . Security::e((string)($item['title'] ?? '')) . $badgeHtml . '</a>';
    }

    /**
     * 用户名旁边的一串徽章：会员身份（vip）+ 积分等级称号（level）+ 插件追加
     *
     * 扩展点 `mu_user_badges`：过滤器，回调收到 `['user'=>…]`，返回要追加的徽章 HTML
     * （如"已实名""官方认证"），会拼在会员/等级徽章后面。**返回值按可信 HTML 处理**，
     * 自己转义好用户数据。
     *
     * 徽章都自带内联样式，所以在用户中心、站点头部组件、后台表格里都能直接显示。
     */
    function mu_user_badges(array $user): string
    {
        $html  = mu_vip_badge($user) . mu_level_badge($user);
        $extra = Plugin::filter('mu_user_badges', '', [['user' => $user]]);
        return $html . (is_string($extra) ? $extra : '');
    }

    /**
     * 会员身份徽章 HTML（vip 模块开启时返回带等级色的徽章，否则空串）
     */
    function mu_vip_badge(array $user): string
    {
        if (!class_exists('MuVip') || !MuVip::enabled()) {
            return '';
        }
        $tier = MuVip::tierOf($user);
        return $tier ? MuVip::badgeHtml($tier) : '';
    }

    /**
     * 积分等级「称号」徽章 HTML（level 模块开启时按用户积分算出称号，纯展示、不参与权限）
     */
    function mu_level_badge(array $user): string
    {
        if (!class_exists('MuLevel') || !MuLevel::enabled()) {
            return '';
        }
        return MuLevel::badgeHtml(MuLevel::titleOf((int)($user['points'] ?? 0)));
    }

    /**
     * 输出前台账户入口（未登录=登录/注册，已登录=用户下拉）。
     * - 主题可在任意位置直接调用：<?php mu_account_widget(); ?>（内联，自动贴合导航栏）
     * - 开启“自动注入”后，after_header 会以 fixed 定位在四角之一调用本函数
     * @param bool   $fixed 是否固定悬浮（自动注入模式）
     * @param string $pos   固定方位 tr/tl/br/bl
     */
    function mu_account_widget($fixed = false, $pos = 'tr')
    {
        static $muCssDone = false;
        if (!$muCssDone) {
            $muCssDone = true;
            ?>
        <style>
        .mu-account-widget{display:inline-flex;align-items:center;gap:8px;font-size:14px;font-family:inherit}
        .mu-acct{position:fixed;z-index:9999;font-size:14px;font-family:inherit}
        .mu-acct a,.mu-account-widget a{text-decoration:none}
        .mu-acct-pos-tr{top:14px;right:16px}
        .mu-acct-pos-tl{top:14px;left:16px}
        .mu-acct-pos-br{bottom:14px;right:16px}
        .mu-acct-pos-bl{bottom:14px;left:16px}
        .mu-acct .mu-pill,.mu-account-widget .mu-pill{display:inline-flex;align-items:center;gap:8px;background:rgba(255,255,255,.92);backdrop-filter:blur(6px);
            border:1px solid #e5e7eb;border-radius:999px;padding:6px 12px;box-shadow:0 2px 10px rgba(0,0,0,.08);color:#374151}
        .mu-acct .mu-pill:hover,.mu-account-widget .mu-pill:hover{border-color:#667eea;color:#667eea}
        .mu-acct .mu-avatar,.mu-account-widget .mu-avatar{width:24px;height:24px;border-radius:50%;background:linear-gradient(135deg,#667eea,#764ba2);
            color:#fff;display:inline-flex;align-items:center;justify-content:center;font-size:12px;font-weight:700}
        .mu-acct details,.mu-account-widget details{position:relative;display:inline-block}
        .mu-acct summary,.mu-account-widget summary{list-style:none;cursor:pointer;display:inline-flex;align-items:center;gap:8px;margin:0;
            background:rgba(255,255,255,.92);border:1px solid #e5e7eb;border-radius:999px;padding:6px 12px;
            box-shadow:0 2px 10px rgba(0,0,0,.08);color:#374151}
        .mu-acct summary::-webkit-details-marker,.mu-account-widget summary::-webkit-details-marker{display:none}
        .mu-acct details[open] summary,.mu-account-widget details[open] summary{border-color:#667eea}
        .mu-acct .mu-menu,.mu-account-widget .mu-menu{position:absolute;top:calc(100% + 6px);min-width:min(200px,80vw);background:#fff;border:1px solid #eee;
            border-radius:12px;box-shadow:0 8px 24px rgba(0,0,0,.12);padding:6px;overflow-y:auto;overscroll-behavior:contain;
            -webkit-overflow-scrolling:touch;max-height:calc(100vh - 90px);z-index:10000}
        .mu-acct-pos-tr .mu-menu,.mu-acct-pos-br .mu-menu{right:0}
        .mu-acct-pos-tl .mu-menu,.mu-acct-pos-bl .mu-menu,.mu-account-widget .mu-menu{left:0;right:auto}
        .mu-acct .mu-menu a,.mu-acct .mu-menu button,
        .mu-account-widget .mu-menu a,.mu-account-widget .mu-menu button{display:flex;align-items:center;gap:8px;width:100%;min-height:40px;text-align:left;
            padding:9px 12px;border-radius:8px;border:0;background:transparent;color:#374151;font-size:14px;cursor:pointer}
        .mu-acct .mu-menu a:hover,.mu-acct .mu-menu button:hover,
        .mu-account-widget .mu-menu a:hover,.mu-account-widget .mu-menu button:hover{background:#f3f4f6;color:#667eea}
        .mu-acct .mu-divider,.mu-account-widget .mu-divider{height:1px;background:#f0f0f0;margin:4px 0}
        @media (max-width:640px){.mu-acct-pos-tr,.mu-acct-pos-tl{top:10px}.mu-acct-pos-tr{right:10px}.mu-acct-pos-tl{left:10px}.mu-uname{display:none}
            .mu-account-widget .mu-lv,.mu-acct .mu-lv,
            .mu-account-widget summary .mu-badge,.mu-acct summary .mu-badge{display:none !important}
            /* 手机端：下拉改成底部弹层（单手可及），遮罩挡住页面、菜单限高可滚 */
            .mu-acct .mu-menu,.mu-account-widget .mu-menu{position:fixed;left:0;right:0;bottom:0;top:auto;min-width:0;max-height:76vh;
                border-radius:18px 18px 0 0;padding:0 8px calc(10px + env(safe-area-inset-bottom));box-shadow:0 -10px 34px rgba(0,0,0,.22);
                animation:muSheetUp .22s cubic-bezier(.22,.8,.3,1)}
            .mu-acct .mu-menu::before,.mu-account-widget .mu-menu::before{content:'';display:block;width:40px;height:4px;border-radius:99px;background:#e5e7eb;margin:8px auto 6px}
            .mu-acct .mu-menu a,.mu-acct .mu-menu button,
            .mu-account-widget .mu-menu a,.mu-account-widget .mu-menu button{min-height:46px;font-size:15px}
            .mu-sheet-on .mu-sheet-mask{display:block;position:fixed;inset:0;background:rgba(15,23,42,.42);z-index:9999;animation:muMaskIn .18s ease-out}}
        .mu-sheet-mask{display:none}
        @keyframes muSheetUp{from{transform:translateY(18px);opacity:.5}to{transform:none;opacity:1}}
        @keyframes muMaskIn{from{opacity:0}to{opacity:1}}
        @media (prefers-reduced-motion:reduce){.mu-acct .mu-menu,.mu-account-widget .mu-menu,.mu-sheet-on .mu-sheet-mask{animation:none}}
        </style>
        <?php
        }
        $user = mu_current_user();
        $pos = in_array($pos, ['tr', 'tl', 'br', 'bl'], true) ? $pos : 'tr';
        $wrapClass = $fixed ? 'mu-acct mu-acct-pos-' . $pos : 'mu-account-widget';
        ?>
        <div class="<?= Security::eAttr($wrapClass) ?>" id="muAcct">
        <div class="mu-sheet-mask" id="muSheetMask"></div>
        <?php if (!$user): ?>
            <span class="mu-pill">
                <i class="ti ti-user-circle"></i>
                <a href="<?= mu_url('login') ?>">登录</a>
                <span style="color:#d1d5db">|</span>
                <a href="<?= mu_url('register') ?>">注册</a>
            </span>
        <?php else:
            $display = $user['nickname'] !== '' ? $user['nickname'] : $user['username'];
            $initial = mb_substr($display, 0, 1);
            $menuItems = Plugin::filter('mu_account_menu', [], [['user' => $user]]);
            // 会员身份 + 积分等级称号 + 插件追加徽章（纯展示装饰）
            $badges = mu_user_badges($user);
            // 全部功能导航（概览/账号设置已单列，这里只补模块与插件项）
            $navItems = [];
            foreach (mu_nav_items($user) as $it) {
                if ($it['key'] === 'center' || $it['key'] === 'profile') {
                    continue;
                }
                $navItems[] = $it;
            }
            ?>
            <details id="muAcctDetails">
                <summary>
                    <span class="mu-avatar"><?= Security::e($initial) ?></span>
                    <span class="mu-uname"><?= Security::e($display) ?></span>
                    <?= $badges ?>
                    <i class="ti ti-chevron-down" style="font-size:14px;color:#9ca3af"></i>
                </summary>
                <div class="mu-menu">
                    <a href="<?= mu_url('center') ?>"><i class="ti ti-user"></i>个人中心</a>
                    <a href="<?= mu_url('profile') ?>"><i class="ti ti-settings"></i>账号设置</a>
                    <a href="<?= mu_url('user_home', ['id' => (int)$user['id']]) ?>"><i class="ti ti-home"></i>我的主页</a>
                    <?php if ($navItems): ?><div class="mu-divider"></div><?php endif; ?>
                    <?php foreach ($navItems as $it) echo mu_nav_item_html($it); ?>
                    <?php
                    foreach ((array)$menuItems as $item) {
                        echo is_array($item) ? ($item['html'] ?? '') : (string)$item;
                    }
                    ?>
                    <div class="mu-divider"></div>
                    <form method="POST" action="<?= mu_url('logout') ?>" style="margin:0"
                          onsubmit="return confirm('确定退出登录？')">
                        <?= Security::csrfField() ?>
                        <button type="submit"><i class="ti ti-logout"></i>退出登录</button>
                    </form>
                </div>
            </details>
            <script>
            (function(){
                var wrap=document.getElementById('muAcct'), d=document.getElementById('muAcctDetails'), mask=document.getElementById('muSheetMask');
                if(!wrap||!d) return;
                // 手机端弹层：同步状态 + 锁背景滚动
                function syncSheet(){
                    var on=!!d.open;
                    wrap.classList.toggle('mu-sheet-on', on);
                    document.body.style.overflow = (on && window.matchMedia('(max-width:640px)').matches) ? 'hidden' : '';
                }
                d.addEventListener('toggle', syncSheet);
                if(mask) mask.addEventListener('click', function(){ d.open=false; });
                document.addEventListener('click', function(e){
                    if(d.open && !wrap.contains(e.target)){ d.open=false; }
                });
                window.addEventListener('resize', function(){
                    if(!window.matchMedia('(max-width:640px)').matches && !d.open) document.body.style.overflow='';
                });
            })();
            </script>
        <?php endif; ?>
        </div>
        <?php
    }

    Plugin::addFilter('log_channels', function (array $groups): array {
        $groups['多用户插件'] = [
            'multiuser' => '注册 / 登录 / 支付 / 短信 / 实名',
        ];
        return $groups;
    });

    /**
     * 前台自动注入账户入口（after_header 钩子）。
     * 默认不自动插入；后台开启后按所选方位（左上/右上/左下/右下）悬浮显示。
     * 不开启时，主题可自行在需要的位置调用 mu_account_widget()。
     */
    Plugin::registerHook('after_header', function () {
        if (mu_config('auto_widget', '0') !== '1') {
            return;
        }
        mu_account_widget(true, mu_config('widget_pos', 'tr'));
    }, 10);

    /** 前台提交站点成功后，自动归属到当前登录用户 */
    Plugin::registerHook('site_submitted', function ($payload) {
        if (mu_config('bind_submit', '1') !== '1') {
            return;
        }
        $uid = MultiUser::id();
        $siteId = (int)($payload['id'] ?? 0);
        if ($uid > 0 && $siteId > 0) {
            MultiUser::model()->bindSiteToUser($siteId, $uid);
        }
    }, 10);

    /** 后台左侧导航：多用户管理 */
    Plugin::registerHook('admin_sidebar', function () {
        $cls = ($GLOBALS['currentPage'] ?? '') === 'multiuser' ? 'active' : '';
        echo '<a href="/admin/plugin.php?p=multiuser" class="nav-item ' . $cls . '">'
           . '<i class="ti ti-users"></i><span>多用户管理</span></a>';
    }, 10);
}

// =====================================================================
//   加载自带功能模块（积分/钱包/签到/社交/收藏/站点管理/认证/扩展资料）
//   对内模块化、对外仍是一个插件；模块统一经 MuModules 挂到基座插槽。
//   全部文件都在本插件目录 modules/ 内，不向根目录写任何文件。
// =====================================================================
if (Plugin::isEnabled('multiuser') && is_file(__DIR__ . '/modules/_bootstrap.php')) {
    require_once __DIR__ . '/modules/_bootstrap.php';
    if (class_exists('MuModules')) {
        MuModules::bootAll();
    }
}

// =====================================================================
//   接入核心可扩展路由（动态 / 伪静态 / index.php 三种模式自动适配）
//   - rewrite_routes 注册 URL 格式（后台伪静态设置里可自定义，插件停用即消失）
//   - route_dispatch  认领 multiuser_* 页面并转交 frontend.php 渲染
//   - 旧入口 public/index.php?action=xxx 继续可用（子动作 / POST 端点仍走旧入口）
// =====================================================================
if (Plugin::isEnabled('multiuser')) {
    Plugin::addFilter('rewrite_routes', function ($routes) {
        $defs = [
            'mu_login'     => ['format' => 'user/login/',      'action' => 'login',     'label' => '用户登录页'],
            'mu_register'  => ['format' => 'user/register/',   'action' => 'register',  'label' => '用户注册页'],
            'mu_center'    => ['format' => 'ucenter/',         'action' => 'center',    'label' => '个人中心'],
            'mu_profile'   => ['format' => 'ucenter/profile/', 'action' => 'profile',   'label' => '账号设置'],
            'mu_user_home' => ['format' => 'user/{%id%}/',     'action' => 'user_home', 'label' => '用户主页',
                               'placeholders' => '{%id%} = 用户ID'],
        ];
        foreach (MuModules::all() as $m) {
            $defs['mu_mod_' . $m->key] = [
                'format' => 'ucenter/' . $m->key . '/',
                'action' => $m->key,
                'label'  => '用户 - ' . $m->title,
            ];
        }
        foreach ($defs as $key => $d) {
            $routes[$key] = [
                'format' => $d['format'],
                'page'   => 'multiuser_' . $d['action'],
                'label'  => $d['label'],
                'group'  => '多用户系统',
            ];
        }
        return $routes;
    });

    Plugin::addFilter('route_dispatch', function ($handled, $route) {
        if ($handled) {
            return $handled;
        }
        $page = (string)($route['page'] ?? '');
        if (strpos($page, 'multiuser_') !== 0) {
            return null;
        }
        $action = substr($page, 10); // 去掉 multiuser_ 前缀
        // 仅允许已注册伪静态映射的 action，防止伪造 page 名打到任意 action
        if (!array_key_exists($action, mu_rewrite_action_map())) {
            return null;
        }
        $_GET['action'] = $action;
        // URL 占位符捕获的参数（如 /user/5/ 的 id）并入 $_GET，页面统一从 $_GET 读
        foreach ($route as $k => $v) {
            if ($k !== 'page' && $k !== 'action' && is_string($v) && !isset($_GET[$k])) {
                $_GET[$k] = $v;
            }
        }
        $frontend = __DIR__ . '/frontend.php';
        if (is_file($frontend)) {
            require $frontend;
            return true;
        }
        return null;
    });
}
