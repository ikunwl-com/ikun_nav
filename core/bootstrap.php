<?php
/**
 * 应用引导文件
 */

// 程序版本（用于在线更新检测）
if (!defined('APP_VERSION')) {
    define('APP_VERSION', '1.6.1002');
}

// 编码
mb_internal_encoding('UTF-8');

// 启动 Session（必须在任何输出之前）
// 安全：在 session_start 之前设置 cookie 安全参数（secure/httponly/samesite）和自定义 session_name
if (session_status() === PHP_SESSION_NONE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_name('NAVSESSID');
    session_start();
}

// ========== 首次安装检测（必须在加载 config.php 之前）==========
// config.php 不存在说明尚未安装，直接跳转安装页面
$configFile = __DIR__ . '/../config.php';
$script = $_SERVER['SCRIPT_NAME'] ?? '';

if (!file_exists($configFile)) {
    // 如果已经在安装页面，不重复跳转
    if (strpos($script, '/install/') === false) {
        header('Location: /install/');
        exit;
    }
    // 在安装页面时，不加载后续依赖 config.php 的逻辑
    // 但仍注册自动加载器，以便安装脚本使用核心类
    spl_autoload_register(function (string $class) {
        $file = __DIR__ . '/' . $class . '.php';
        if (file_exists($file)) {
            require_once $file;
        }
    });
    if (file_exists(__DIR__ . '/helpers.php')) {
        require_once __DIR__ . '/helpers.php';
    }
    // 安装模式下默认关闭错误屏蔽，方便排查
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
    ini_set('display_errors', '1');
    return; // 提前返回，跳过后续需要 config.php 的逻辑
}

// ========== 正常启动流程 ==========

// 加载主配置文件
require_once $configFile;

// 辅助函数
require_once __DIR__ . '/helpers.php';

// 核心类自动加载
spl_autoload_register(function (string $class) {
    $file = __DIR__ . '/' . $class . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

// 统一日志工具（必须放在自动加载之后）
require_once __DIR__ . '/Logger.php';

// ========== 调试模式（必须先于插件初始化确定）==========
// 插件加载失败、钩子执行异常都要经 Logger 记录，而 error_reporting / display_errors
// 决定这些报错是"被安静记进日志"还是"直接吐到页面上"。所以先把调试开关定下来，
// 再去加载插件，避免插件阶段的错误落在"还没设置好的"错误级别上。
// config.php 未定义 APP_DEBUG 时，从数据库读取或默认关闭。
if (!defined('APP_DEBUG')) {
    // 尝试从数据库读取调试模式设置
    try {
        require_once __DIR__ . '/Database.php';
        $tbl = Database::table('settings');
        $row = Database::queryOne("SELECT setting_value FROM {$tbl} WHERE setting_key = 'debug_mode'");
        define('APP_DEBUG', $row && ($row['setting_value'] ?? '') === '1');
    } catch (Throwable $e) {
        define('APP_DEBUG', false);
    }
}

if (APP_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
    // 弃用提示（如 PHP 8.5 起 curl_close()/imagedestroy()）只记日志，不吐到页面上：
    // 这类提示不影响功能，但会污染 HTML 与接口 JSON，导致前端解析失败。
    set_error_handler(function ($errno, $errstr, $errfile, $errline) {
        if ($errno === E_DEPRECATED || $errno === E_USER_DEPRECATED) {
            error_log("Deprecated: $errstr in $errfile:$errline");
            return true;
        }
        return false; // 其余错误仍交回 PHP 内置处理器，按 display_errors 输出
    });
} else {
    error_reporting(0);
    ini_set('display_errors', '0');
}

// ========== 可用性守卫（必须先于插件初始化）==========
// config.php 存在只说明"填过数据库信息"，并不代表库真的连得上：
// 换库、库被删、表还没建好都算。旧版把 Plugin::init() 放在这个判断之前，
// 于是插件扫描一读 settings 表就抛错，用户看到的是白屏 500 而拿不到安装引导。
// 这里先探一次，连不上就老实回安装页；在安装页内则直接返回，
// 不加载插件（安装流程与插件系统不该互相抢数据库）。
if (!isInstalled()) {
    if (strpos($script, '/install/') === false) {
        header('Location: /install/');
        exit;
    }
    return; // 在安装页面：跳过插件初始化，交给安装脚本继续
}

// ========== 初始化插件系统（放在最后）==========
// 走到这里数据库已验证可用、调试开关已生效，插件自身的加载错误才能被正确
// 记录到日志，而不是把整个站点打崩。
Plugin::init();

// ========== 核心自带功能的前台注入点（寄生在钩子上，不写进主题模板）==========
// 「提交站点」按钮原由 submit 插件挂 search_bar_after 注入，2026-09-20 该功能收归核心。
// 核心自己也走同一个钩子（Plugin::registerHook 就是个静态登记表，插件能调核心也能调），
// 好处：任何主题只要在搜索栏后调用 Plugin::hook('search_bar_after') 就能拿到这个按钮，
// 换肤、第三方主题都不必各写一遍；开关仍在「基础设置 → 收录设置」。
Plugin::registerHook('search_bar_after', function (): void {
    if (setting('enable_submit', '1') !== '1') {
        return;
    }
    $url = Rewrite::url('submit');
    echo '<a href="' . Security::eAttr($url) . '" class="submit-btn">'
       . '<i class="ti ti-plus"></i> 提交站点</a>';
}, 10);

// 模块系统（core/ModuleModel.php）不自动插入主题任何位置：
// 站长在后台「模块管理」创建模块并设置唯一标识，主题在模板中按需调用即可，
// 即在模板里用 PHP 标签包住 module('hot_sites') 这样的调用。
// 这样模块的摆放位置由主题决定，主题升级/换肤不会与站长配置互相打架。
// 【注意】本文件任何注释里都不要出现 PHP 结束标记，否则会提前退出 PHP 模式、
// 把后续源码当 HTML 输出到页面上（完整调用示例见 data/docs/theme-dev.md）。
