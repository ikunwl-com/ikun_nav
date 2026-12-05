<?php
/**
 * 执行安装：建表 + 导入默认数据 + 生成配置文件
 */

// 安全：仅在安装上下文中执行
if (!defined('INSTALL_CONTEXT')) {
    define('INSTALL_CONTEXT', true);
}

if (session_status() !== PHP_SESSION_ACTIVE) session_start();

// 安装锁检查：已安装则拒绝执行
$lockFile = __DIR__ . '/../install.lock';
if (file_exists($lockFile)) {
    http_response_code(403);
    die('系统已安装，拒绝重复安装');
}

// CSRF 验证
$csrfToken = $_POST['csrf_token'] ?? '';
if (empty($csrfToken) || !hash_equals($_SESSION['install_csrf'] ?? '', $csrfToken)) {
    die('CSRF 校验失败');
}

// 获取并清洗输入
$dbHost   = trim($_POST['db_host'] ?? '127.0.0.1');
$dbPort   = (int)($_POST['db_port'] ?? 3306);
$dbName   = trim($_POST['db_name'] ?? '');
$dbUser   = trim($_POST['db_user'] ?? '');
$dbPass   = $_POST['db_pass'] ?? '';
$dbPrefix = trim($_POST['db_prefix'] ?? 'nav_');

$adminUser  = trim($_POST['admin_user'] ?? '');
$adminPass  = $_POST['admin_pass'] ?? '';
$adminEmail = trim($_POST['admin_email'] ?? '');

// 输入验证
$errors = [];

if (empty($dbName)) $errors[] = '数据库名不能为空';
if (!preg_match('/^[a-zA-Z0-9_]+$/', $dbName)) $errors[] = '数据库名只能包含字母、数字和下划线';
if (empty($dbUser)) $errors[] = '数据库用户名不能为空';
if (!preg_match('/^[a-zA-Z0-9_]+$/', $dbPrefix)) $errors[] = '表前缀只能包含字母、数字和下划线';
if (!preg_match('/^[a-zA-Z0-9_]{3,20}$/', $adminUser)) $errors[] = '管理员用户名需 3-20 位字母数字下划线';
if (strlen($adminPass) < 8) $errors[] = '管理员密码至少 8 位';
if (!preg_match('/[a-zA-Z]/', $adminPass) || !preg_match('/[0-9]/', $adminPass)) $errors[] = '管理员密码需包含字母和数字';
if ($adminEmail && !filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) $errors[] = '邮箱格式不正确';

if (!empty($errors)) {
    $msg = implode('; ', $errors);
    echo "<div style='text-align:center;padding:60px;font-family:sans-serif;'>";
    echo "<h2 style='color:#ef4444'>安装失败</h2>";
    echo "<p style='color:#888'>$msg</p>";
    echo "<a href='?step=2' style='color:#667eea'>&#8592; 返回修正</a>";
    echo "</div>";
    exit;
}

// 1. 测试数据库连接
try {
    $dsn = "mysql:host={$dbHost};port={$dbPort};charset=utf8mb4";
    $pdo = new PDO($dsn, $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    // 尝试创建数据库
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `{$dbName}`");
} catch (PDOException $e) {
    $errMsg = $e->getMessage();
    echo "<div style='text-align:center;padding:60px;font-family:sans-serif;'>";
    echo "<h2 style='color:#ef4444'>数据库连接失败</h2>";
    echo "<p style='color:#888'>" . htmlspecialchars($errMsg, ENT_QUOTES, 'UTF-8') . "</p>";
    echo "<a href='?step=2' style='color:#667eea'>&#8592; 返回修正</a>";
    echo "</div>";
    exit;
}

// 2. 建表
$tables = getTableSQL($dbPrefix);

try {
    foreach ($tables as $sql) {
        $pdo->exec($sql);
    }
} catch (PDOException $e) {
    echo "<div style='text-align:center;padding:60px;font-family:sans-serif;'>";
    echo "<h2 style='color:#ef4444'>建表失败</h2>";
    echo "<p style='color:#888'>" . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "</p>";
    echo "</div>";
    exit;
}

// 3. 导入默认分类数据
$defaultCategories = [
    ['ai', 'AI工具', 'robot', 1],
    ['video', '视频站', 'device-tv', 2],
    ['music', '音乐站', 'music', 3],
    ['novel', '小说站', 'book', 4],
    ['comic', '漫画站', 'books', 5],
    ['anime', '动漫站', 'device-tv-old', 6],
    ['game', '游戏站', 'device-gamepad-2', 7],
    ['wallpaper', '壁纸站', 'photo', 8],
    ['tool', '工具站', 'tool', 9],
    ['cloud', '云服务', 'cloud', 10],
    ['blog', '博客站', 'rss', 11],
    ['forum', '论坛站', 'message-circle', 12],
];

$catTbl = $dbPrefix . 'categories';
$catStmt = $pdo->prepare("INSERT IGNORE INTO `{$catTbl}` (slug, name, icon, sort_order, show_count, is_show, fill_sort) VALUES (?, ?, ?, ?, 12, 1, 'newest')");
foreach ($defaultCategories as $cat) {
    $catStmt->execute($cat);
}

// 4. 导入默认设置（仅核心设置，插件配置在各插件启用时写入）
$settingsTbl = $dbPrefix . 'settings';
$defaultSettings = [
    'site_name'           => '懒人导航',
    'site_slogan'         => '精选优质站点，一个页面搞定日常上网需求',
    'site_logo'           => '',
    'site_footer'         => '',
    'home_featured_count' => '6',
    'home_category_count' => '11',
    'home_per_category'   => '12',
    'seo_title'           => '',
    'seo_keywords'        => '',
    'seo_description'     => '',
    'enable_submit'       => '1',
    'need_review'         => '1',
    'show_weight'         => '1',
    // 收录设置（核心自带功能：提交收录页、频率限制、收录规则等）
    'submit_default_category' => '0',
    'submit_require_category' => '1',
    'submit_category_ids'     => '',
    'submit_rate_limit'       => '5',
    'submit_tdk_rate_limit'   => '10',
    'submit_dedup'            => '1',
    'submit_rules'            => '',
    'admin_email'         => $adminEmail,
    'api_key_5118'        => '',
    'site_url'            => '',
    'debug_mode'          => '0',
    'default_per_page'    => '12',
    // 主题默认配置（伪静态 URL 格式由核心 Rewrite 类提供默认值，站长可在后台「伪静态设置」中覆盖）
    'current_theme'       => 'default',
    // 安全设置
    'session_timeout'          => '3600',
    'enable_captcha'           => '0',
    // 插件不需要预写 enabled 配置：
    // Plugin::isEnabled() 默认返回 false（SettingsModel::get 返回 '0'）
    // 插件启用时由 Plugin::ensureSchema 自动安装表、字段和配置
    // 新增插件只需放入 plugins/ 目录，无需修改安装脚本
];

// 重复安装到同一库时：已有分类/设置保留原值，管理员改用这次填的密码，而不是唯一键冲突致命错误
$settingStmt = $pdo->prepare("INSERT IGNORE INTO `{$settingsTbl}` (setting_key, setting_value) VALUES (?, ?)");
foreach ($defaultSettings as $k => $v) {
    $settingStmt->execute([$k, $v]);
}

// 5. 创建管理员账号
$adminTbl = $dbPrefix . 'admins';
$passHash = password_hash($adminPass, PASSWORD_BCRYPT);

$adminStmt = $pdo->prepare("INSERT INTO `{$adminTbl}` (username, password_hash, email, status) VALUES (?, ?, ?, 1)
    ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), email = VALUES(email), status = 1");
$adminStmt->execute([$adminUser, $passHash, $adminEmail]);

// 5.1 创建默认模块（核心模块系统）
// 程序装好即自带「导航栏」「友情链接」两个模块，主题调用 module('main_nav') / module('friend_links') 展示；
// 站长可在后台「模块管理」继续增删改，或由主题的 modules.json 额外导入
$moduleTbl = $dbPrefix . 'modules';
$defaultModules = [
    [
        'ident' => 'main_nav', 'name' => '导航栏', 'type' => 'nav', 'sort_order' => 1,
        'config' => ['links' => [
            ['name' => '首页', 'url' => '/'],
            ['name' => '提交网站', 'url' => '/submit/'],
        ]],
    ],
    [
        'ident' => 'friend_links', 'name' => '友情链接', 'type' => 'friendlink', 'sort_order' => 2,
        'config' => ['limit' => 50],
    ],
];
try {
    // INSERT IGNORE：重复安装时按 ident 唯一键幂等跳过，不打断安装流程
    $moduleStmt = $pdo->prepare(
        "INSERT IGNORE INTO `{$moduleTbl}` (ident, name, type, config, sort_order, status, source)
         VALUES (?, ?, ?, ?, ?, 1, '')"
    );
    foreach ($defaultModules as $mod) {
        $moduleStmt->execute([
            $mod['ident'],
            $mod['name'],
            $mod['type'],
            json_encode($mod['config'], JSON_UNESCAPED_UNICODE),
            $mod['sort_order'],
        ]);
    }
} catch (\Throwable $e) {
    // 默认模块写入失败不应阻断安装（模块表由后续步骤或升级脚本保证存在）
}

// 6. 生成配置文件（根目录）
// 计算网站URL
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$parsedHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
$siteUrl = $protocol . '://' . $parsedHost;

$configContent = generateConfigFile($dbHost, $dbPort, $dbName, $dbUser, $dbPass, $dbPrefix, $siteUrl);

$configPath = __DIR__ . '/../config.php';
file_put_contents($configPath, $configContent);

// 7. 生成 .htaccess 保护配置文件（兼容旧config目录）
$configDir = __DIR__ . '/../config';
if (!is_dir($configDir)) {
    mkdir($configDir, 0755, true);
}
$htaccessPath = $configDir . '/.htaccess';
if (!file_exists($htaccessPath)) {
    file_put_contents($htaccessPath, "Order deny,allow\nDeny from all\n<Files ~ \"\\.php$\">\nOrder deny,allow\nDeny from all\n</Files>");
}

// 8. 生成安装锁（默认放在根目录）
file_put_contents($lockFile, date('Y-m-d H:i:s'));

// 9. 清除安装 session
unset($_SESSION['install_csrf']);
$_SESSION['install_just_done'] = true;

// 跳转到成功页面
header('Location: ?step=3');
exit;

/**
 * 生成配置文件内容
 */
function generateConfigFile(string $host, int $port, string $name, string $user, string $pass, string $prefix, string $siteUrl): string
{
    // 转义密码中的特殊字符（用于 PHP 单引号字符串）
    $pass = str_replace('\\', '\\\\', $pass);
    $pass = str_replace("'", "\\'", $pass);
    $time = date('Y-m-d H:i:s');

    return <<<PHP
<?php
/**
 * 懒人导航 - 主配置文件
 * 安装后请检查各项配置是否正确
 */

// 网站URL（末尾不带斜杠）
define('SITE_URL', '{$siteUrl}');

// 数据库配置
define('DB_HOST', '{$host}');
define('DB_PORT', {$port});
define('DB_NAME', '{$name}');
define('DB_USER', '{$user}');
define('DB_PASS', '{$pass}');
define('DB_PREFIX', '{$prefix}');

// 调试模式：config.php默认为false，后台可控制。
// 如需强制开启调试（后台也进不去时），手动取消下面注释：
// define('APP_DEBUG', true);

// 其他配置
define('TRUST_PROXY', false); // 是否信任代理头（CDN/负载均衡后设为 true）

// 程序更新
define('UPDATE_SERVER', 'https://site.ikunwl.com/ikun_nav.php');
PHP;
}

/**
 * 获取建表 SQL
 */
function getTableSQL(string $prefix): array
{
    return [
        // 站点表
        "CREATE TABLE IF NOT EXISTS `{$prefix}sites` (
            id INT PRIMARY KEY AUTO_INCREMENT,
            name VARCHAR(100) NOT NULL COMMENT '站点名称(主标题)',
            subtitle VARCHAR(200) NOT NULL DEFAULT '' COMMENT '副标题',
            url VARCHAR(500) NOT NULL COMMENT '站点网址',
            category_id INT NOT NULL COMMENT '所属分类ID',
            description TEXT COMMENT '站点描述',
            br_pc INT DEFAULT 0 COMMENT '百度PC权重',
            br_mobile INT DEFAULT 0 COMMENT '百度移动权重',
            br_360 INT DEFAULT 0 COMMENT '360权重',
            br_shenma INT DEFAULT 0 COMMENT '神马权重',
            tags JSON COMMENT '标签数组',
            is_featured TINYINT DEFAULT 0 COMMENT '是否推荐',
            sort_order INT DEFAULT 0 COMMENT '排序权重',
            views INT DEFAULT 0 COMMENT '浏览量',
            clicks INT DEFAULT 0 COMMENT '点击量（兼容旧统计）',
            clicks_in INT DEFAULT 0 COMMENT '点入统计（排行榜用）',
            clicks_out INT DEFAULT 0 COMMENT '点出统计（排行榜用）',
            status ENUM('published','pending','rejected','offline') DEFAULT 'pending' COMMENT '状态',
            source VARCHAR(20) NOT NULL DEFAULT '' COMMENT '收录来源(manual=手动投稿/auto=友链来访/wormhole=虫洞联盟/admin=后台添加/api=开放接口)',
            submit_ip VARCHAR(50) DEFAULT '' COMMENT '提交者IP',
            submit_email VARCHAR(100) NOT NULL DEFAULT '' COMMENT '提交者邮箱（审核结果通知用）',
            -- 注：虫洞联盟的 wormhole_* 字段不在这里建了 —— 2026-09-20 起随插件走，
            -- 由 plugins/wormhole/schema.php 声明、插件启用时自动添加（见该文件头部说明）。
            published_at TIMESTAMP NULL DEFAULT NULL COMMENT '收录时间(首次审核通过)',
            last_visit_at TIMESTAMP NULL DEFAULT NULL COMMENT '最近一次友链来访时间(首页自动收录按此排序)',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_category (category_id),
            INDEX idx_status (status),
            INDEX idx_featured (is_featured),
            INDEX idx_views (views),
            INDEX idx_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='站点主表';",

        // 分类表
        "CREATE TABLE IF NOT EXISTS `{$prefix}categories` (
            id INT PRIMARY KEY AUTO_INCREMENT,
            name VARCHAR(50) NOT NULL COMMENT '分类名称',
            slug VARCHAR(50) NOT NULL UNIQUE COMMENT 'URL标识',
            icon VARCHAR(50) DEFAULT 'category' COMMENT '图标',
            sort_order INT DEFAULT 0 COMMENT '排序',
            show_count INT DEFAULT 12 COMMENT '首页展示数量上限',
            is_show TINYINT DEFAULT 1 COMMENT '是否显示在侧边栏',
            seo_title VARCHAR(200) DEFAULT '' COMMENT 'SEO标题',
            seo_desc TEXT COMMENT '分类描述',
            fill_sort ENUM('newest','views','br') DEFAULT 'newest' COMMENT '补位排序方式'
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='分类表';",

        // 推荐关系表
        "CREATE TABLE IF NOT EXISTS `{$prefix}site_features` (
            id INT PRIMARY KEY AUTO_INCREMENT,
            site_id INT NOT NULL COMMENT '站点ID',
            category_id INT NOT NULL COMMENT '分类ID',
            feature_order INT DEFAULT 0 COMMENT '推荐排序',
            is_excluded TINYINT DEFAULT 0 COMMENT '是否排除',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uk_site_cat (site_id, category_id),
            INDEX idx_category (category_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='推荐关系表';",

        // 设置表
        "CREATE TABLE IF NOT EXISTS `{$prefix}settings` (
            setting_key VARCHAR(100) PRIMARY KEY,
            setting_value TEXT,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='系统配置表';",

        // 管理员表
        "CREATE TABLE IF NOT EXISTS `{$prefix}admins` (
            id INT PRIMARY KEY AUTO_INCREMENT,
            username VARCHAR(50) NOT NULL UNIQUE COMMENT '用户名',
            password_hash VARCHAR(255) NOT NULL COMMENT '密码哈希',
            email VARCHAR(100) DEFAULT '' COMMENT '邮箱',
            status TINYINT DEFAULT 1 COMMENT '状态(1=正常,0=禁用)',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='管理员账号表';",

        // 站点评分表
        "CREATE TABLE IF NOT EXISTS `{$prefix}site_ratings` (
            id INT PRIMARY KEY AUTO_INCREMENT,
            site_id INT NOT NULL COMMENT '站点ID',
            rating TINYINT NOT NULL COMMENT '评分1-5',
            ip VARCHAR(50) DEFAULT '' COMMENT '评分者IP',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uk_site_ip (site_id, ip),
            INDEX idx_site (site_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='用户评分记录表';",

        // 已删除站点ID回收队列（用于创建时优先复用空缺ID）
        "CREATE TABLE IF NOT EXISTS `{$prefix}deleted_ids` (
            id INT PRIMARY KEY,
            deleted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='已删除站点ID回收队列';",

        // 站点反馈表
        "CREATE TABLE IF NOT EXISTS `{$prefix}site_feedback` (
            id INT PRIMARY KEY AUTO_INCREMENT,
            site_id INT NOT NULL COMMENT '站点ID',
            type ENUM('url_change','broken','error','other') DEFAULT 'other' COMMENT '反馈类型',
            content TEXT NOT NULL COMMENT '反馈内容',
            email VARCHAR(100) DEFAULT '' COMMENT '提交者邮箱',
            ip VARCHAR(50) DEFAULT '' COMMENT '提交者IP',
            status ENUM('pending','resolved','ignored') DEFAULT 'pending' COMMENT '处理状态',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_site (site_id),
            INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='站点问题反馈表';",

        // 黑名单表（核心安全能力：拦截自动收录 / 自动加入联盟的 IP 与域名；
        // 由核心 BlacklistModel 读写，wormhole / auto-link 等插件直接调用）
        "CREATE TABLE IF NOT EXISTS `{$prefix}blacklist` (
            id INT PRIMARY KEY AUTO_INCREMENT,
            type ENUM('ip','domain') NOT NULL COMMENT '屏蔽类型',
            value VARCHAR(200) NOT NULL COMMENT '屏蔽值（IP或域名）',
            remark VARCHAR(200) DEFAULT '' COMMENT '备注说明',
            created_by INT DEFAULT 0 COMMENT '创建者管理员ID',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            status TINYINT DEFAULT 1 COMMENT '状态(1=启用,0=禁用)',
            UNIQUE KEY uk_type_value (type, value),
            INDEX idx_type (type),
            INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='黑名单表';",

        // 友情链接表（核心自带功能：后台「友情链接」管理，前台由模块系统的 friendlink 类型模块展示）
        "CREATE TABLE IF NOT EXISTS `{$prefix}friendlinks` (
            id INT PRIMARY KEY AUTO_INCREMENT,
            name VARCHAR(100) NOT NULL COMMENT '友链名称',
            url VARCHAR(500) NOT NULL COMMENT '友链链接',
            css_class VARCHAR(200) DEFAULT '' COMMENT '自定义CSS类名(填写则输出,不填则不输出)',
            icon VARCHAR(500) DEFAULT '' COMMENT '图标URL或Tabler图标类名(填写则显示,不填则不显示)',
            sort_order INT DEFAULT 0 COMMENT '排序(越小越靠前)',
            status TINYINT DEFAULT 1 COMMENT '状态(1=显示,0=隐藏)',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_status (status),
            INDEX idx_sort (sort_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='友情链接表';",

        // 模块表（核心模块系统：导航栏/友情链接/最新收录/最热收录/最新文章/最热文章/站长推荐/自定义HTML 等，
        // 由核心 ModuleModel 读写，站长在后台自定义后由主题按 ident 调用显示；
        // 主题自带 modules.json 时，切换主题会自动把其中模块导入本表）
        "CREATE TABLE IF NOT EXISTS `{$prefix}modules` (
            id INT PRIMARY KEY AUTO_INCREMENT,
            ident VARCHAR(50) NOT NULL DEFAULT '' COMMENT '模块标识（主题调用用，唯一）',
            name VARCHAR(100) NOT NULL DEFAULT '' COMMENT '模块标题',
            type VARCHAR(30) NOT NULL DEFAULT 'html' COMMENT '模块类型',
            config TEXT COMMENT '模块配置（JSON）',
            sort_order INT DEFAULT 0 COMMENT '排序（越小越靠前）',
            status TINYINT DEFAULT 1 COMMENT '状态(1=启用,0=禁用)',
            source VARCHAR(50) NOT NULL DEFAULT '' COMMENT '来源（主题名，空=站长手动创建）',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uk_ident (ident),
            INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='模块表';",

        // 站点日统计表（趋势图数据源）
        "CREATE TABLE IF NOT EXISTS `{$prefix}site_daily_stats` (
            id INT PRIMARY KEY AUTO_INCREMENT,
            site_id INT NOT NULL COMMENT '站点ID',
            stat_date DATE NOT NULL COMMENT '统计日期',
            views INT DEFAULT 0 COMMENT '当天浏览量',
            clicks INT DEFAULT 0 COMMENT '当天点击量',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uk_site_date (site_id, stat_date),
            INDEX idx_site_id (site_id),
            INDEX idx_stat_date (stat_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='站点日统计表(趋势图数据源)';",

        // 开放 API 密钥表（字段与 install/upgrade_v2.php 的 api_keys 保持一致）
        "CREATE TABLE IF NOT EXISTS `{$prefix}api_keys` (
            id INT PRIMARY KEY AUTO_INCREMENT COMMENT '主键自增',
            api_key VARCHAR(64) NOT NULL DEFAULT '' COMMENT 'API Key',
            api_secret VARCHAR(128) NULL DEFAULT '' COMMENT 'API Secret(用于签名验证)',
            name VARCHAR(100) NOT NULL DEFAULT '' COMMENT '密钥名称/备注',
            status TINYINT NOT NULL DEFAULT 1 COMMENT '状态(1=启用,0=禁用)',
            rate_limit_per_minute INT NOT NULL DEFAULT 60 COMMENT '每分钟调用限制',
            rate_limit_per_hour INT NOT NULL DEFAULT 1000 COMMENT '每小时调用限制',
            rate_limit_per_day INT NOT NULL DEFAULT 10000 COMMENT '每天调用限制',
            call_count BIGINT NOT NULL DEFAULT 0 COMMENT '总调用次数',
            last_call_at TIMESTAMP NULL DEFAULT NULL COMMENT '上次调用时间',
            expires_at TIMESTAMP NULL DEFAULT NULL COMMENT '过期时间(NULL=永不过期)',
            created_by INT NOT NULL DEFAULT 0 COMMENT '创建者管理员ID',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
            UNIQUE KEY uk_api_key (api_key),
            INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='API开放接口密钥表';",

        // 开放 API 限流表（字段与 install/upgrade_v2.php 的 api_rate_limit 保持一致）
        "CREATE TABLE IF NOT EXISTS `{$prefix}api_rate_limit` (
            id BIGINT PRIMARY KEY AUTO_INCREMENT COMMENT '主键自增',
            api_key VARCHAR(64) NOT NULL DEFAULT '' COMMENT 'API Key(或IP)',
            period ENUM('minute','hour','day') NOT NULL COMMENT '统计周期',
            period_key VARCHAR(20) NOT NULL DEFAULT '' COMMENT '周期键值(如202401011200)',
            call_count INT NOT NULL DEFAULT 0 COMMENT '调用次数',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
            UNIQUE KEY uk_key_period (api_key, period, period_key),
            INDEX idx_api_key (api_key),
            INDEX idx_period_key (period_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='API调用限流记录表';",

        // 文章表（由 article 插件启用时创建，不在核心安装时创建）
    ];
}
