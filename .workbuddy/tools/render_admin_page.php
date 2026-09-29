<?php
/**
 * CLI 渲染后台多用户管理页（伪造管理员会话），验证改名后的表在后台读写正常
 * 用法：php render_admin_page.php
 */
$site = getenv('NAV_SITE') ?: 'E:/phpStudy/WWW';
chdir($site);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI']    = '/admin/plugin.php?p=multiuser';
$_SERVER['SCRIPT_NAME']    = '/admin/plugin.php';
$_GET['p'] = 'multiuser';

require_once $site . '/core/bootstrap.php';

// 伪造管理员登录（CLI 下没有真实会话）
$_SESSION['admin_id']       = 1;
$_SESSION['admin_username'] = 'cli-test';
$_SESSION['login_time']     = time();
$_SESSION['last_activity']  = time(); // 否则 isSessionExpired() 判超时 → 跳登录页
$_SESSION['csrf_token']     = $_SESSION['csrf_token'] ?? bin2hex(random_bytes(16));

ob_start();
// 页面若中途 exit（如 redirect 未登录跳转），由 shutdown 兜底把已产出的内容吐出来
register_shutdown_function(function () {
    $buf = ob_get_contents();
    if (trim($buf) === '') {
        echo "⚠️ 页面提前结束（可能未通过登录校验被 redirect），缓冲区为空\n";
        echo "session admin_id = " . (isset($_SESSION['admin_id']) ? var_export($_SESSION['admin_id'], true) : '未设置') . "\n";
        echo "multiuser enabled = " . (Plugin::isEnabled('multiuser') ? 'yes' : 'no') . "\n";
        foreach (headers_list() as $h) {
            if (stripos($h, 'Location') === 0) echo "header: $h\n";
        }
    }
});
try {
    require $site . '/admin/plugin.php';
} catch (Throwable $e) {
    ob_end_clean();
    echo "❌ 渲染异常：" . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
    exit(1);
}
$html = ob_get_clean();

echo "渲染字节数: " . strlen($html) . "\n";

$checks = [
    '页面非空'        => strlen($html) > 500,
    '无 DB 报错'      => stripos($html, "doesn't exist") === false && stripos($html, 'SQL syntax') === false,
    '无 Fatal'        => stripos($html, 'Fatal error') === false,
    '无旧表名残留'    => stripos($html, 'nav_users') === false && stripos($html, 'nav_vip_tier') === false,
    '有用户管理区块'  => stripos($html, '用户') !== false,
];
foreach ($checks as $k => $ok) {
    echo ($ok ? "  ✅ " : "  ❌ ") . $k . "\n";
}

// 页面里出现的新表名（后台会展示“用户表：nav_multiuser_users”之类的信息）
if (preg_match_all('/nav_multiuser_[a-z_]+/', $html, $m)) {
    echo "\n页面中出现的新表名: " . implode(', ', array_unique($m[0])) . "\n";
}
if (preg_match_all('/nav_(users|vip_tier|level_title|pay_order|checkin|favorite|follow|friend|points_log|coin_log|user_meta|verify_code|site_claim)\b/', $html, $m2)) {
    echo "⚠️ 页面中出现旧表名: " . implode(', ', array_unique($m2[0])) . "\n";
}

exit(in_array(false, $checks, true) ? 1 : 0);
