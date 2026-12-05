<?php
/**
 * 主题管理接口（JSON）
 *
 * 行为对齐原 admin/themes.php，复用 Theme::scan / current / set / hasSettingsPage。
 *
 * GET   ?action=list        主题列表 + 当前主题
 * POST  action=switch_theme 切换主题（current_theme=主题目录名）
 */
require_once __DIR__ . '/../bootstrap.php';
pearRequireLoginApi();

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

// ===================== GET =====================
if ($method === 'GET') {
    $themes = Theme::scan();
    $current = Theme::current();
    $root = dirname(__DIR__, 2); // 站点根目录

    $list = [];
    foreach ($themes as $name => $info) {
        $shot = $info['screenshot'] ?? '';
        $list[] = [
            'name'        => $name,
            'title'       => $info['title'] ?? $name,
            'description' => $info['description'] ?? '',
            'author'      => $info['author'] ?? '未知',
            'version'     => $info['version'] ?? '1.0',
            'screenshot'  => ($shot && file_exists($root . '/' . $shot)) ? ('/' . ltrim($shot, '/')) : '',
            'hasSettings' => Theme::hasSettingsPage($name),
            'isCurrent'   => ($name === $current),
        ];
    }
    pearJson(['success' => true, 'current' => $current, 'data' => $list]);
}

// ===================== POST =====================
if ($method !== 'POST') {
    pearJson(['success' => false, 'message' => '请求方法不允许'], 405);
}

pearVerifyCsrf();
$action = $_POST['action'] ?? '';
$adminId = (int)($_SESSION['admin_id'] ?? 0);
$ip = Security::getClientIP();

switch ($action) {
    case 'switch_theme':
        $themeName = Security::cleanString($_POST['current_theme'] ?? '', 50);
        if ($themeName === '' || !Theme::exists($themeName)) {
            pearJson(['success' => false, 'message' => '主题切换失败：主题不存在']);
        }
        if (Theme::set($themeName)) {
            Logger::log('admin_setting', "[Pear] 切换主题 admin_id={$adminId} IP={$ip} theme={$themeName}");
            pearJson(['success' => true, 'message' => '主题已切换']);
        }
        pearJson(['success' => false, 'message' => '主题切换失败']);

    case 'theme_uninstall':
        $themeName = Security::cleanString($_POST['theme_name'] ?? '', 50);
        $confirm = $_POST['confirm'] ?? '';
        if ($themeName === '' || $confirm !== 'yes') {
            pearJson(['success' => false, 'message' => '卸载请求参数不完整']);
        }
        $result = Theme::uninstall($themeName);
        if ($result['success']) {
            Logger::log('admin_setting', "[Pear] 卸载主题 admin_id={$adminId} IP={$ip} theme={$themeName} cleared={$result['cleared_config']}");
        }
        pearJson($result);

    default:
        pearJson(['success' => false, 'message' => '未知操作'], 400);
}
