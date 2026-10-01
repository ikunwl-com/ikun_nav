<?php
/**
 * 程序更新接口（JSON）
 *
 * 行为对齐原 admin/update_api.php，复用 Updater。
 * 更新操作可能很慢且会触发文件读写告警，这里统一缓冲输出，
 * 保证响应体始终是纯净 JSON。
 *
 * GET   ?action=status            当前版本 + 备份列表
 * POST  action=check              检测新版本
 * POST  action=download           下载更新包（服务端重新校验下载地址）
 * POST  action=install            安装（自动备份）
 * POST  action=rollback           回滚到指定备份
 * POST  action=delete_backup      删除备份
 */
error_reporting(E_ALL);
ini_set('display_errors', '0');
ob_start();
@set_time_limit(300);
@ini_set('memory_limit', '512M');

require_once __DIR__ . '/../bootstrap.php';

// 致命错误兜底，避免空白响应
register_shutdown_function(function () {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        if (ob_get_level()) ob_end_clean();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => '服务器内部错误，请查看日志获取详情'], JSON_UNESCAPED_UNICODE);
        error_log('Update API fatal: ' . $error['message'] . ' in ' . ($error['file'] ?? '?') . ':' . ($error['line'] ?? '?'));
        exit;
    }
});

/** 输出 JSON（先清空缓冲区里可能混入的告警文本） */
function updJson($data, int $status = 200): void
{
    if (is_array($data)) {
        $data['csrf_token'] = Security::generateCSRFToken();
    }
    while (ob_get_level() > 0) { ob_end_clean(); }
    Security::jsonOutput($data, $status);
}

// 覆盖 bootstrap 的输出函数在本文件内的行为：登录/CSRF 失败也要走纯净输出
pearRequireLoginApi();

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

// ===================== GET =====================
if ($method === 'GET') {
    $backups = [];
    try {
        foreach (Updater::listBackups() as $b) {
            $backups[] = [
                'dir'     => $b['dir'],
                'version' => $b['version'],
                'time'    => $b['time'],
                'size'    => formatNumber((int)$b['size']),
            ];
        }
    } catch (Throwable $e) {
        $backups = [];
    }
    updJson([
        'success'        => true,
        'currentVersion' => Updater::currentVersion(),
        'backups'        => $backups,
    ]);
}

// ===================== POST =====================
if ($method !== 'POST') {
    updJson(['success' => false, 'message' => '请求方法不允许'], 405);
}

pearVerifyCsrf();
$action = $_POST['action'] ?? '';

switch ($action) {
    case 'check':
        $result = Updater::check();
        $_SESSION['has_new_version'] = !empty($result['has_update']);
        $_SESSION['update_check_time'] = time();
        $_SESSION['checked_version'] = Updater::currentVersion();
        if (isset($result['error'])) {
            updJson(['success' => false, 'message' => $result['error']]);
        }
        updJson([
            'success'      => true,
            'has_update'   => (bool)$result['has_update'],
            'version'      => $result['version'],
            'changelog'    => $result['changelog'] ?? '',
            'currentVersion' => Updater::currentVersion(),
        ]);

    case 'download':
        // 安全：不接受用户提供的 URL，仅取更新服务器 check() 结果中的地址
        $checkResult = Updater::check();
        if (isset($checkResult['error'])) {
            updJson(['success' => false, 'message' => '检查更新失败: ' . $checkResult['error']]);
        }
        $url = $checkResult['download_url'] ?? '';
        if ($url === '') {
            updJson(['success' => false, 'message' => '更新服务器未提供下载地址']);
        }
        if (!preg_match('/^https?:\/\//i', $url)) {
            updJson(['success' => false, 'message' => '非法下载地址']);
        }
        $serverHost = parse_url(Updater::serverUrl(), PHP_URL_HOST);
        $dlHost = parse_url($url, PHP_URL_HOST);
        if ($serverHost && $dlHost && strcasecmp($serverHost, $dlHost) !== 0) {
            updJson(['success' => false, 'message' => '下载地址与更新服务器不匹配']);
        }
        $version = $checkResult['version'] ?? 'unknown';
        if ($version === Updater::currentVersion()) {
            $version = 'latest-' . date('Ymd');
        }
        $file = Updater::download($url, $version);
        if ($file === false || (is_array($file) && isset($file['error']))) {
            $err = (is_array($file) && isset($file['error'])) ? $file['error'] : '未知错误';
            updJson(['success' => false, 'message' => '下载更新包失败: ' . $err]);
        }
        updJson(['success' => true, 'message' => '下载完成', 'file' => basename($file), 'version' => $version]);

    case 'install':
        $fileName = basename($_POST['file'] ?? '');
        $expectedVersion = $_POST['version'] ?? '';
        if ($fileName === '') {
            updJson(['success' => false, 'message' => '未指定更新包']);
        }
        if (!preg_match('/^update-[a-zA-Z0-9._-]+\.(zip|zba)$/', $fileName)) {
            updJson(['success' => false, 'message' => '非法更新包文件名']);
        }
        $packageFile = Updater::cacheDir() . '/' . $fileName;
        if (!file_exists($packageFile)) {
            updJson(['success' => false, 'message' => '更新包不存在']);
        }
        $backupDir = Updater::backup();
        if ($backupDir === false) {
            updJson(['success' => false, 'message' => '备份失败，安装已中止']);
        }
        Updater::cleanOldBackups(5);
        $result = Updater::install($packageFile);
        if (!empty($expectedVersion)) {
            $result['new_version'] = $expectedVersion;
            Updater::updateBootstrapVersion($expectedVersion);
        }
        $result['success'] = (bool)($result['success'] ?? false);
        updJson($result);

    case 'rollback':
        $backupName = basename($_POST['backup'] ?? '');
        if ($backupName === '') {
            updJson(['success' => false, 'message' => '未指定备份']);
        }
        $backupDir = Updater::backupDir() . '/' . $backupName;
        if (!is_dir($backupDir)) {
            updJson(['success' => false, 'message' => '备份目录不存在']);
        }
        updJson(Updater::rollback($backupDir));

    case 'delete_backup':
        $backupName = basename($_POST['backup'] ?? '');
        if ($backupName === '') {
            updJson(['success' => false, 'message' => '未指定备份']);
        }
        $backupDir = Updater::backupDir() . '/' . $backupName;
        if (!is_dir($backupDir)) {
            updJson(['success' => false, 'message' => '备份目录不存在']);
        }
        Updater::rmDir($backupDir);
        updJson(is_dir($backupDir)
            ? ['success' => false, 'message' => '删除失败，目录仍保留']
            : ['success' => true, 'message' => '备份已删除']);

    default:
        updJson(['success' => false, 'message' => '未知操作'], 400);
}
