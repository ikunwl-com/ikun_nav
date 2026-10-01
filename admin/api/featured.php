<?php
/**
 * 推荐管理接口（JSON）
 *
 * 行为对齐原 admin/featured.php，复用 FeatureModel。
 * 按分类维护「当前推荐」与「可选站点」两个列表。
 *
 * GET  ?action=list&category_id=  某分类的推荐列表 + 可选站点列表
 * POST action=add                 添加推荐（site_id, category_id）
 * POST action=remove              取消推荐
 * POST action=reorder             保存推荐排序（orders[siteId]=order）
 */
require_once __DIR__ . '/../bootstrap.php';
pearRequireLoginApi();

$featureModel = new FeatureModel();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

// ===================== GET =====================
if ($method === 'GET') {
    $categoryId = Security::int($_GET['category_id'] ?? 0);
    if ($categoryId <= 0) {
        pearJson(['success' => false, 'message' => '缺少分类参数']);
    }

    // 当前推荐（仅已发布）
    $featuredRows = Database::query(
        "SELECT s.*, sf.feature_order FROM " . table('sites') . " s
         INNER JOIN " . table('site_features') . " sf ON s.id = sf.site_id
         WHERE sf.category_id = ? AND s.status = 'published'
         ORDER BY sf.feature_order ASC",
        [$categoryId]
    );
    // 可选站点（已发布且未推荐）
    $availableRows = Database::query(
        "SELECT s.* FROM " . table('sites') . " s
         WHERE s.category_id = ? AND s.status = 'published'
           AND s.id NOT IN (SELECT site_id FROM " . table('site_features') . " WHERE category_id = ?)
         ORDER BY s.br_pc DESC, s.br_mobile DESC",
        [$categoryId, $categoryId]
    );

    $fmt = function ($s) {
        $name = $s['name'] ?? '';
        return [
            'id'            => (int)$s['id'],
            'name'          => $name,
            'url'           => $s['url'] ?? '',
            'domain'        => getDisplayDomain($s['url'] ?? ''),
            'firstChar'     => mb_substr($name, 0, 1, 'UTF-8') ?: '?',
            'color'         => getSiteColor($name),
            'br_pc'         => (int)($s['br_pc'] ?? 0),
            'feature_order' => (int)($s['feature_order'] ?? 0),
        ];
    };

    pearJson([
        'success'   => true,
        'featured'  => array_map($fmt, $featuredRows),
        'available' => array_map($fmt, $availableRows),
    ]);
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
    case 'add':
        $siteId = Security::int($_POST['site_id'] ?? 0);
        $categoryId = Security::int($_POST['category_id'] ?? 0);
        if ($siteId <= 0 || $categoryId <= 0) {
            pearJson(['success' => false, 'message' => '参数错误']);
        }
        // 幂等：已存在则忽略（site_features 有唯一键 uk_site_cat）
        $exists = Database::scalar(
            "SELECT id FROM " . table('site_features') . " WHERE site_id=? AND category_id=?",
            [$siteId, $categoryId]
        );
        if (!$exists) {
            $featureModel->add($siteId, $categoryId);
            Logger::log('admin_feature', "[Pear] 设置推荐 admin_id={$adminId} IP={$ip} site_id={$siteId} cat_id={$categoryId}");
        }
        pearJson(['success' => true, 'message' => '推荐添加成功']);

    case 'remove':
        $siteId = Security::int($_POST['site_id'] ?? 0);
        $categoryId = Security::int($_POST['category_id'] ?? 0);
        if ($siteId <= 0 || $categoryId <= 0) {
            pearJson(['success' => false, 'message' => '参数错误']);
        }
        $featureModel->remove($siteId, $categoryId);
        Logger::log('admin_feature', "[Pear] 取消推荐 admin_id={$adminId} IP={$ip} site_id={$siteId} cat_id={$categoryId}");
        pearJson(['success' => true, 'message' => '已取消推荐']);

    case 'reorder':
        $categoryId = Security::int($_POST['category_id'] ?? 0);
        $orders = $_POST['orders'] ?? [];
        if (!is_array($orders) || $categoryId <= 0) {
            pearJson(['success' => false, 'message' => '参数错误']);
        }
        $n = 0;
        foreach ($orders as $siteId => $order) {
            Database::execute(
                "UPDATE " . table('site_features') . " SET feature_order = ? WHERE site_id = ? AND category_id = ?",
                [(int)$order, (int)$siteId, $categoryId]
            );
            $n++;
        }
        Logger::log('admin_feature', "[Pear] 保存推荐排序 admin_id={$adminId} IP={$ip} cat_id={$categoryId} 更新了{$n}条");
        pearJson(['success' => true, 'message' => '排序已保存']);

    default:
        pearJson(['success' => false, 'message' => '未知操作'], 400);
}
