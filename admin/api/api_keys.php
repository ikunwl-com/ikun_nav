<?php
/**
 * API 密钥管理接口（JSON）
 *
 * 行为对齐原 admin/api_keys.php，复用 ApiKeyModel。
 * 列表接口返回 Layui table 约定格式 {code,msg,count,data}。
 *
 * GET   ?action=list&page=&limit=  分页列表
 * POST  action=create   创建（返回完整 api_key 供一次性复制）
 * POST  action=update   更新
 * POST  action=delete   删除
 * POST  action=cleanup  清理过期限流记录
 */
require_once __DIR__ . '/../bootstrap.php';
require_once dirname(__DIR__, 2) . '/core/ApiKeyModel.php';
pearRequireLoginApi();

$apiKeyModel = new ApiKeyModel();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

// ===================== GET =====================
if ($method === 'GET') {
    $page = max(1, Security::int($_GET['page'] ?? 1));
    $pageSize = Security::int($_GET['limit'] ?? 20);
    if ($pageSize < 1 || $pageSize > 100) $pageSize = 20;

    $rows = $apiKeyModel->getAll($page, $pageSize);
    $total = $apiKeyModel->countAll();

    $list = [];
    foreach ($rows as $item) {
        $list[] = [
            'id'                    => (int)$item['id'],
            'name'                  => $item['name'],
            'api_key'               => $item['api_key'],
            'api_key_short'         => substr($item['api_key'], 0, 16) . '...',
            'status'                => (int)$item['status'],
            'rate_limit_per_minute' => (int)$item['rate_limit_per_minute'],
            'rate_limit_per_hour'   => (int)$item['rate_limit_per_hour'],
            'rate_limit_per_day'    => (int)$item['rate_limit_per_day'],
            'call_count'            => (int)($item['call_count'] ?? 0),
            'last_call_at'          => $item['last_call_at'] ? date('Y-m-d H:i', strtotime($item['last_call_at'])) : '',
            'created_at'            => $item['created_at'] ? date('Y-m-d H:i', strtotime($item['created_at'])) : '',
        ];
    }
    pearJson(['code' => 0, 'msg' => '', 'count' => $total, 'data' => $list]);
}

// ===================== POST =====================
if ($method !== 'POST') {
    pearJson(['success' => false, 'message' => '请求方法不允许'], 405);
}

pearVerifyCsrf();
$action = $_POST['action'] ?? '';
$adminId = (int)($_SESSION['admin_id'] ?? 0);

switch ($action) {
    case 'create':
        $name = Security::cleanString($_POST['name'] ?? '', 100);
        if ($name === '') {
            pearJson(['success' => false, 'message' => '请填写密钥名称']);
        }
        $rateMin = max(1, min(10000, Security::int($_POST['rate_limit_per_minute'] ?? 60)));
        $rateHour = max(1, min(100000, Security::int($_POST['rate_limit_per_hour'] ?? 1000)));
        $rateDay = max(1, min(1000000, Security::int($_POST['rate_limit_per_day'] ?? 10000)));

        $id = $apiKeyModel->create([
            'name'                  => $name,
            'rate_limit_per_minute' => $rateMin,
            'rate_limit_per_hour'   => $rateHour,
            'rate_limit_per_day'    => $rateDay,
            'created_by'            => $adminId,
        ]);
        if (!$id) {
            pearJson(['success' => false, 'message' => '创建失败']);
        }
        Logger::log('admin_api_key', "[Pear] 创建API Key id={$id} name={$name} admin_id={$adminId}");
        // 一次性回传完整 Key，方便前端复制
        $row = Database::queryOne("SELECT api_key FROM " . table('api_keys') . " WHERE id = ?", [$id]);
        pearJson(['success' => true, 'message' => 'API Key 创建成功', 'id' => $id, 'api_key' => $row['api_key'] ?? '']);

    case 'update':
        $id = Security::int($_POST['id'] ?? 0);
        $name = Security::cleanString($_POST['name'] ?? '', 100);
        if ($id <= 0 || $name === '') {
            pearJson(['success' => false, 'message' => '参数错误']);
        }
        $status = isset($_POST['status']) ? 1 : 0;
        $rateMin = max(1, min(10000, Security::int($_POST['rate_limit_per_minute'] ?? 60)));
        $rateHour = max(1, min(100000, Security::int($_POST['rate_limit_per_hour'] ?? 1000)));
        $rateDay = max(1, min(1000000, Security::int($_POST['rate_limit_per_day'] ?? 10000)));

        $ok = $apiKeyModel->update($id, [
            'name'                  => $name,
            'status'                => $status,
            'rate_limit_per_minute' => $rateMin,
            'rate_limit_per_hour'   => $rateHour,
            'rate_limit_per_day'    => $rateDay,
        ]);
        if (!$ok) {
            pearJson(['success' => false, 'message' => '更新失败']);
        }
        Logger::log('admin_api_key', "[Pear] 更新API Key id={$id} name={$name} admin_id={$adminId}");
        pearJson(['success' => true, 'message' => '更新成功']);

    case 'delete':
        $id = Security::int($_POST['id'] ?? 0);
        if ($id <= 0) {
            pearJson(['success' => false, 'message' => '参数错误']);
        }
        if (!$apiKeyModel->delete($id)) {
            pearJson(['success' => false, 'message' => '删除失败']);
        }
        Logger::log('admin_api_key', "[Pear] 删除API Key id={$id} admin_id={$adminId}");
        pearJson(['success' => true, 'message' => '删除成功']);

    case 'cleanup':
        $count = $apiKeyModel->cleanOldRateLimits();
        Logger::log('admin_api_key', "[Pear] 清理过期限流记录 count={$count} admin_id={$adminId}");
        pearJson(['success' => true, 'message' => "清理完成，移除 {$count} 条记录"]);

    default:
        pearJson(['success' => false, 'message' => '未知操作'], 400);
}
