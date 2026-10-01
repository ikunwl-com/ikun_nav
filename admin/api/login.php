<?php
/**
 * 登录接口（JSON）
 *
 * 复用懒人导航原有安全逻辑：CSRF 校验、验证码、频率限制、
 * AuthModel::verify、regenerateSession、登录日志。
 * 与原 admin/login.php 行为一致，仅输出格式改为 JSON。
 */
require_once __DIR__ . '/../bootstrap.php';

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    pearJson(['success' => false, 'message' => '请求方法不允许'], 405);
}

$ip = Security::getClientIP();

// CSRF 校验
if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
    pearJson(['success' => false, 'message' => '表单验证失败，请刷新页面重试']);
}

$username = Security::cleanString($_POST['username'] ?? '', 50);
$password = $_POST['password'] ?? '';
$captcha  = Security::cleanString($_POST['captcha'] ?? '', 10);

$captchaEnabled = setting('enable_captcha', '0') === '1';
if ($captchaEnabled && (empty($captcha) || strtolower($captcha) !== strtolower($_SESSION['admin_captcha'] ?? ''))) {
    Logger::log('admin_auth', "[Pear] 登录失败 IP={$ip} 原因=验证码不正确");
    pearJson(['success' => false, 'message' => '验证码不正确', 'refreshCaptcha' => $captchaEnabled]);
}

if (empty($username) || empty($password)) {
    pearJson(['success' => false, 'message' => '请输入用户名和密码']);
}

// 频率限制：5 分钟最多 5 次
if (!Security::rateLimit('admin_login_' . $ip, 5, 300)) {
    Logger::log('admin_auth', "[Pear] 登录失败 IP={$ip} username={$username} 原因=频率限制");
    pearJson(['success' => false, 'message' => '登录尝试过于频繁，请 5 分钟后再试']);
}

$authModel = new AuthModel();
$admin = $authModel->verify($username, $password);

if (!$admin) {
    Logger::log('admin_auth', "[Pear] 登录失败 IP={$ip} username={$username} 原因=用户名或密码错误");
    pearJson(['success' => false, 'message' => '用户名或密码错误', 'refreshCaptcha' => $captchaEnabled]);
}

// 登录成功
Security::regenerateSession();
$_SESSION['admin_id']         = (int)$admin['id'];
$_SESSION['admin_username']   = $admin['username'];
$_SESSION['admin_login_time'] = time();

$authModel->logLogin((int)$admin['id'], $ip);
unset($_SESSION['admin_captcha']);

$redirect = $_SESSION['redirect_after_login'] ?? '';
// 目录形式 URL（以 / 结尾）在内置服务器等环境下不会自动解析到 index.php，
// 空值或目录形式统一指向绝对的 index.php，避免相对路径依赖当前页、或落到前台路由。
if ($redirect === '' || substr($redirect, -1) === '/') {
    $redirect = PEAR_BASE . '/index.php';
}
unset($_SESSION['redirect_after_login']);

pearJson([
    'success'  => true,
    'message'  => '登录成功',
    'redirect' => $redirect,
]);
