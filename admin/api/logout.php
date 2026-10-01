<?php
/**
 * 注销登录接口（JSON）
 */
require_once __DIR__ . '/../bootstrap.php';

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    pearJson(['success' => false, 'message' => '请求方法不允许'], 405);
}

pearVerifyCsrf();

Logger::log('admin_auth', '[Pear] 注销登录 admin_id=' . (int)($_SESSION['admin_id'] ?? 0));

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();

pearJson(['success' => true, 'message' => '注销成功', 'redirect' => PEAR_BASE . '/login.php']);
