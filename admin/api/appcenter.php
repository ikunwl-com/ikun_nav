<?php
/**
 * 应用中心 JSON 接口（admin-native SPA 版）
 *
 * 行为完全对齐 pages_php/appcenter_api.php，但复用 bootstrap 的登录 / CSRF / pearJson 守卫，
 * 使 CSRF Token 随每次响应轮换（旧版 appcenter_api.php 不轮换）。
 *
 * GET  ?action=meta        初始配置（表单回填 + 预设列表 + 当前服务器信息）
 * POST action=list         读取本地缓存目录
 * POST action=refresh      强制拉取服务器目录
 * POST action=install      安装 / 升级指定应用
 * POST action=save_config  保存服务器设置
 */
require_once __DIR__ . '/../bootstrap.php';
pearRequireLoginApi();

@set_time_limit(300);
@ini_set('memory_limit', '512M');

// 致命错误兜底：保证返回 JSON（不暴露服务器路径）
ob_start();
register_shutdown_function(function () {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        ob_end_clean();
        pearJson(['success' => false, 'message' => '服务器内部错误，请查看日志获取详情']);
    }
});

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

// ===================== GET =====================
if ($method === 'GET') {
    $action = $_GET['action'] ?? 'meta';
    if ($action === 'meta') {
        pearJson([
            'success'        => true,
            'preset'         => AppCenter::preset(),
            'custom_url'     => AppCenter::custom_url(),
            'auto_enable'    => AppCenter::auto_enable(),
            'tls_loose'      => AppCenter::tls_loose(),
            'download_hosts' => implode(',', AppCenter::download_hosts()),
            'presets'        => array_values(AppCenter::preset_urls()),
            'server'         => AppCenter::server_info(),
        ]);
    }
    pearJson(['success' => false, 'message' => '未知操作'], 400);
}

// ===================== POST =====================
if ($method !== 'POST') {
    pearJson(['success' => false, 'message' => '请求方法不允许'], 405);
}

pearVerifyCsrf();
$action = $_POST['action'] ?? '';

switch ($action) {
    // ----- 读取目录（本地缓存） -----
    case 'list':
        $rows = AppCenter::rows();
        $result = array_merge([
            'success'     => true,
            'message'     => '',
            'rows'        => $rows['rows'],
            'fetched_at'  => $rows['fetched_at'],
            'source'      => $rows['source'],
            'auto_enable' => AppCenter::auto_enable(),
            'app_version' => (defined('APP_VERSION') ? APP_VERSION : '1.0.0'),
        ], AppCenter::server_info());
        break;

    // ----- 刷新目录（强制拉取服务器） -----
    case 'refresh':
        $fetch = AppCenter::fetch_catalog();
        $rows  = AppCenter::rows();
        $result = array_merge([
            'success'     => $fetch['success'],
            'message'     => $fetch['message'],
            'rows'        => $rows['rows'],
            'fetched_at'  => $rows['fetched_at'],
            'source'      => $rows['source'],
            'auto_enable' => AppCenter::auto_enable(),
            'app_version' => (defined('APP_VERSION') ? APP_VERSION : '1.0.0'),
        ], AppCenter::server_info());
        break;

    // ----- 安装 / 升级 -----
    case 'install':
        $itemId = strtolower(Security::cleanString((string)($_POST['item_id'] ?? ''), 50));
        if (!AppCenter::id_ok($itemId)) {
            $result = ['success' => false, 'message' => '应用标识非法'];
            break;
        }
        $result = AppCenter::install($itemId);
        break;

    // ----- 保存设置 -----
    case 'save_config':
        $preset     = Security::cleanString((string)($_POST['preset'] ?? ''), 20);
        $customUrl  = Security::cleanString((string)($_POST['custom_url'] ?? ''), 500);
        $dlHosts    = Security::cleanString((string)($_POST['download_hosts'] ?? ''), 1000);
        $autoEnable = ($_POST['auto_enable'] ?? '') === '1';
        $tlsLoose   = ($_POST['tls_loose'] ?? '') === '1';

        // 预设 key 白名单
        if (!in_array($preset, ['official', 'third'], true)) {
            $result = ['success' => false, 'message' => '预设服务器参数非法'];
            break;
        }
        // 自定义地址校验
        if ($customUrl !== '') {
            [$ok, $reason] = AppCenter::check_server($customUrl);
            if (!$ok) {
                $result = ['success' => false, 'message' => '自定义地址不合法：' . $reason];
                break;
            }
            $customUrl = $reason; // 规整后的地址
        }
        // 下载白名单校验
        $badHosts = [];
        foreach (preg_split('/[\s,]+/', $dlHosts) ?: [] as $h) {
            $h = strtolower(trim($h));
            if ($h === '') continue;
            if (Security::isInternalHost($h) || !preg_match('/^[a-z0-9.\-]+$/i', $h)) {
                $badHosts[] = $h;
            }
        }
        if (!empty($badHosts)) {
            $result = ['success' => false, 'message' => '下载白名单包含非法或内网域名：' . implode(', ', $badHosts)];
            break;
        }
        // 规范化白名单
        $hostList = [];
        foreach (preg_split('/[\s,]+/', $dlHosts) ?: [] as $h) {
            $h = strtolower(trim($h));
            if ($h !== '') $hostList[] = $h;
        }
        $hostList = array_unique($hostList);

        AppCenter::setCfg('preset', $preset);
        AppCenter::setCfg('custom_url', $customUrl);
        AppCenter::setCfg('server_url', '');
        AppCenter::setCfg('download_hosts', implode(',', $hostList));
        AppCenter::setCfg('auto_enable', $autoEnable ? '1' : '0');
        AppCenter::setCfg('tls_loose', $tlsLoose ? '1' : '0');

        // 丢弃旧目录缓存
        $cacheFile = AppCenter::cache_file();
        if (is_file($cacheFile)) {
            @unlink($cacheFile);
        }

        $admin = isset($_SESSION['admin_id']) ? $_SESSION['admin_id'] : '?';
        AppCenter::log('保存应用中心设置 admin=' . $admin
            . ' preset=' . $preset
            . ' custom=' . ($customUrl !== '' ? $customUrl : '-')
            . ' auto_enable=' . ($autoEnable ? '1' : '0')
            . ' tls_loose=' . ($tlsLoose ? '1' : '0'));

        $result = array_merge([
            'success'     => true,
            'message'     => '设置已保存：当前生效 ' . AppCenter::server_label() . '，正在拉取目录…',
            'auto_enable' => $autoEnable,
        ], AppCenter::server_info());
        break;

    default:
        $result = ['success' => false, 'message' => '未知操作'];
}

ob_end_clean();
pearJson($result);
