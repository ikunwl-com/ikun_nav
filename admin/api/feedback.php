<?php
/**
 * 反馈管理接口（JSON）
 *
 * GET  ?action=stats           统计卡片数据
 * GET  ?action=list            NAV.table 远程列表（分页 + 筛选）
 * GET  ?action=detail&id=      单条详情
 * POST action=status           标记状态（id + status）
 * POST action=delete           删除单条（id）
 * POST action=batch            批量操作（ids[] + status，status 可为 delete）
 */
require_once __DIR__ . '/../bootstrap.php';
pearRequireLoginApi();

$siteModel = new SiteModel();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

// ===================== GET =====================
if ($method === 'GET') {
    $action = $_GET['action'] ?? 'list';

    if ($action === 'stats') {
        pearJson(['success' => true, 'data' => $siteModel->getFeedbackStats()]);
    }

    if ($action === 'detail') {
        $id = Security::int($_GET['id'] ?? 0);
        $row = $siteModel->getFeedbackById($id);
        if (!$row) {
            pearJson(['success' => false, 'message' => '反馈不存在']);
        }
        $history = [];
        if ((int)$row['site_id'] > 0) {
            $history = $siteModel->getFeedbackBySite((int)$row['site_id'], 20);
        }
        pearJson([
            'success'      => true,
            'data'         => $row,
            'history'      => $history,
            'typeLabels'   => SiteModel::FEEDBACK_TYPES,
            'statusLabels' => SiteModel::FEEDBACK_STATUS,
        ]);
    }

    // action=list（NAV.table 远程模式）
    $page    = max(1, (int)($_GET['page'] ?? 1));
    $limit   = max(1, min(100, (int)($_GET['limit'] ?? 20)));
    $filters = [
        'status' => Security::enum($_GET['status'] ?? '', array_keys(SiteModel::FEEDBACK_STATUS), ''),
        'type'   => Security::enum($_GET['type'] ?? '', array_keys(SiteModel::FEEDBACK_TYPES), ''),
        'site'   => Security::cleanString($_GET['site'] ?? '', 100),
    ];

    $total = $siteModel->getFeedbackCount($filters);
    $rows  = $siteModel->getFeedbackList($filters, $page, $limit);

    pearJson([
        'code'         => 0,
        'success'      => true,
        'data'         => $rows,
        'count'        => $total,
        'total'        => $total,
        'pages'        => max(1, (int)ceil($total / $limit)),
        'typeLabels'   => SiteModel::FEEDBACK_TYPES,
        'statusLabels' => SiteModel::FEEDBACK_STATUS,
    ]);
}

// ===================== POST =====================
if ($method !== 'POST') {
    pearJson(['success' => false, 'message' => '请求方法不允许'], 405);
}

pearVerifyCsrf();
$action = $_POST['action'] ?? '';

switch ($action) {
    case 'status':
        $id = Security::int($_POST['id'] ?? 0);
        $st = Security::enum($_POST['status'] ?? '', array_keys(SiteModel::FEEDBACK_STATUS), '');
        if ($id <= 0 || $st === '') {
            pearJson(['success' => false, 'message' => '参数错误']);
        }
        $siteModel->updateFeedbackStatus([$id], $st);
        $label = SiteModel::FEEDBACK_STATUS[$st] ?? $st;
        pearJson(['success' => true, 'message' => '已标记为「' . $label . '」']);

    case 'delete':
        $id = Security::int($_POST['id'] ?? 0);
        if ($id <= 0) {
            pearJson(['success' => false, 'message' => '参数错误']);
        }
        $siteModel->deleteFeedback([$id]);
        pearJson(['success' => true, 'message' => '反馈已删除']);

    case 'batch':
        $ids = $_POST['ids'] ?? [];
        if (!is_array($ids)) {
            $ids = [];
        }
        $batchAct = (string)($_POST['status'] ?? '');
        if (empty($ids) || $batchAct === '') {
            pearJson(['success' => false, 'message' => '请先选择要操作的反馈']);
        }
        if ($batchAct === 'delete') {
            $siteModel->deleteFeedback($ids);
            pearJson(['success' => true, 'message' => '批量删除完成']);
        }
        $st = Security::enum($batchAct, array_keys(SiteModel::FEEDBACK_STATUS), '');
        if ($st === '') {
            pearJson(['success' => false, 'message' => '无效的目标状态']);
        }
        $siteModel->updateFeedbackStatus($ids, $st);
        $label = SiteModel::FEEDBACK_STATUS[$st] ?? $st;
        pearJson(['success' => true, 'message' => '批量已标记为「' . $label . '」']);

    default:
        pearJson(['success' => false, 'message' => '未知操作'], 400);
}
