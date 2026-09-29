<?php
/**
 * CLI 跑一次真实的 install/upgrade_v2.php（伪造管理员会话 + POST），
 * 用于验证「表备注同步」等新增检测段是否生效。
 * 用法：php run_upgrade.php
 */
$site = getenv('NAV_SITE') ?: 'E:/phpStudy/WWW';
chdir($site);

$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI']    = '/install/upgrade_v2.php';
$_SERVER['SCRIPT_NAME']    = '/install/upgrade_v2.php';
$_SERVER['HTTP_HOST']      = '127.0.0.1';
$_SERVER['REMOTE_ADDR']    = '127.0.0.1';

$token = 'cli-token-' . md5('x');

require_once $site . '/core/bootstrap.php';
Security::initSession();
$_SESSION['admin_id']       = 1;
$_SESSION['admin_username'] = 'cli';
$_SESSION['login_time']     = time();
$_SESSION['last_activity']  = time();
$_SESSION['csrf_token']     = $token;

$_POST['check_db']    = '1';
$_POST['check_files'] = '';        // 不跑文件检测，避免误删本地文件
$_POST['csrf_token']  = $token;

ob_start();
require $site . '/install/upgrade_v2.php';
$html = ob_get_clean();

// 从结果页里抽「表备注同步」那几行
if (preg_match_all('/表备注同步/u', $html, $m)) {
    echo "结果页出现「表备注同步」" . count($m[0]) . " 次\n";
}
// 打印所有含关键字的行（去掉标签）
$text = strip_tags(str_replace(['<br>', '</div>', '</li>'], "\n", $html));
$text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
foreach (explode("\n", $text) as $line) {
    $line = trim($line);
    if ($line === '') continue;
    if (strpos($line, '表备注') !== false || strpos($line, '表命名统一') !== false
        || strpos($line, '修复') !== false || strpos($line, '错误') !== false) {
        echo $line . "\n";
    }
}
echo "\n（结果页共 " . strlen($html) . " 字节）\n";
