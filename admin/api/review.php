<?php
/**
 * 提交审核接口（JSON）
 *
 * 行为对齐原 admin/review.php，复用 SiteModel / Plugin 钩子 / helper。
 *
 * GET  ?action=list      待审核列表（分页，Layui table 约定格式）
 * GET  ?action=get&id=   单条详情（含 submit_email / tags_array，供编辑后通过）
 * POST action=approve    通过（触发 site_approved 钩子）
 * POST action=reject     拒绝（触发 site_rejected 钩子）
 * POST action=delete     删除
 * POST action=edit_approve 编辑并通过
 * POST action=batch      批量 approve/reject/delete（ids[]）
 */
require_once __DIR__ . '/../bootstrap.php';
pearRequireLoginApi();

$siteModel = new SiteModel();
$catModel  = new CategoryModel();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

// ===================== GET =====================
if ($method === 'GET') {
    $action = $_GET['action'] ?? 'list';

    if ($action === 'get') {
        $id = Security::int($_GET['id'] ?? 0);
        $site = $siteModel->getSite($id);
        if (!$site) {
            pearJson(['success' => false, 'message' => '站点不存在']);
        }
        $site['tags_array'] = parseTags($site['tags'] ?? '[]');
        $site['submit_email'] = $site['submit_email'] ?? '';
        pearJson(['success' => true, 'data' => $site]);
    }

    // action=list（默认）
    $page  = max(1, Security::int($_GET['page'] ?? 1, 1));
    $limit = Security::int($_GET['limit'] ?? 15, 15);
    $limit = max(1, min(100, $limit));
    $offset = ($page - 1) * $limit;

    $total = (int)Database::scalar("SELECT COUNT(*) FROM " . table('sites') . " WHERE status='pending'");
    $rows = Database::query(
        "SELECT s.*, c.name AS cat_name FROM " . table('sites') . " s
         LEFT JOIN " . table('categories') . " c ON s.category_id=c.id
         WHERE s.status='pending'
         ORDER BY s.created_at DESC LIMIT {$limit} OFFSET {$offset}"
    );

    $data = [];
    foreach ($rows as $s) {
        $data[] = [
            'id'           => (int)$s['id'],
            'name'         => $s['name'],
            'url'          => $s['url'],
            'domain'       => getDisplayDomain($s['url']),
            'description'  => $s['description'] ?? '',
            'category_id'  => (int)$s['category_id'],
            'cat_name'     => $s['cat_name'] ?? '-',
            'tags'         => parseTags($s['tags'] ?? '[]'),
            'br_pc'        => (int)($s['br_pc'] ?? 0),
            'br_mobile'    => (int)($s['br_mobile'] ?? 0),
            'submit_email' => $s['submit_email'] ?? '',
            'created_at'   => $s['created_at'] ?? '',
            'created_date' => formatDate($s['created_at'] ?? '', 'Y-m-d H:i'),
        ];
    }

    pearJson(['code' => 0, 'msg' => '', 'count' => $total, 'data' => $data]);
}

// ===================== POST =====================
if ($method !== 'POST') {
    pearJson(['success' => false, 'message' => '请求方法不允许'], 405);
}

pearVerifyCsrf();
$action = $_POST['action'] ?? '';
$adminId = (int)($_SESSION['admin_id'] ?? 0);

/** 取站点的 submit_email（钩子用）。用 SELECT * 容错：submit_email 列可能由插件升级脚本添加，标准表未必存在 */
function submitEmailOf(int $id): string {
    $row = Database::queryOne("SELECT * FROM " . table('sites') . " WHERE id=?", [$id]);
    return $row['submit_email'] ?? '';
}

// 旧库还没跑 upgrade_v2.php 时没有 published_at 列，审核照常可用，只是不记收录时间
$pubSet = SiteModel::hasPublishedAt() ? ', published_at=COALESCE(published_at, NOW())' : '';

switch ($action) {
    case 'approve':
        $id = Security::int($_POST['id'] ?? 0);
        if ($id <= 0) pearJson(['success' => false, 'message' => '参数错误']);
        $email = submitEmailOf($id);
        Database::execute("UPDATE " . table('sites') . " SET status='published'{$pubSet} WHERE id=?", [$id]);
        Plugin::hook('site_approved', [['id' => $id, 'submit_email' => $email]]);
        Logger::log('admin_site', "[Pear] 审核通过 admin_id={$adminId} site_id={$id}");
        pearJson(['success' => true, 'message' => '审核通过，站点已发布']);

    case 'reject':
        $id = Security::int($_POST['id'] ?? 0);
        if ($id <= 0) pearJson(['success' => false, 'message' => '参数错误']);
        $email = submitEmailOf($id);
        Database::execute("UPDATE " . table('sites') . " SET status='rejected' WHERE id=?", [$id]);
        Plugin::hook('site_rejected', [['id' => $id, 'submit_email' => $email]]);
        Logger::log('admin_site', "[Pear] 审核拒绝 admin_id={$adminId} site_id={$id}");
        pearJson(['success' => true, 'message' => '已拒绝该站点']);

    case 'delete':
        $id = Security::int($_POST['id'] ?? 0);
        if ($id <= 0) pearJson(['success' => false, 'message' => '参数错误']);
        $siteModel->delete($id);
        Logger::log('admin_site', "[Pear] 审核删除 admin_id={$adminId} site_id={$id}");
        pearJson(['success' => true, 'message' => '站点已删除']);

    case 'edit_approve':
        $id          = Security::int($_POST['id'] ?? 0);
        $name        = Security::cleanString($_POST['name'] ?? '', 100);
        $url         = Security::cleanString($_POST['url'] ?? '', 500);
        $categoryId  = Security::int($_POST['category_id'] ?? 0);
        $description = Security::cleanString($_POST['description'] ?? '', 200);
        if ($id <= 0 || empty($name) || empty($url) || $categoryId <= 0) {
            pearJson(['success' => false, 'message' => '名称、网址、分类均为必填']);
        }
        [$urlValid, $cleanUrl] = Security::validateUrl($url);
        if (!$urlValid) {
            pearJson(['success' => false, 'message' => '站点 URL 格式不正确']);
        }
        $tags = Security::cleanTags($_POST['tags'] ?? '');
        $email = submitEmailOf($id);
        Database::execute(
            "UPDATE " . table('sites') . " SET name=?, url=?, category_id=?, description=?, tags=?, status='published'{$pubSet} WHERE id=?",
            [$name, $cleanUrl, $categoryId, $description, json_encode($tags, JSON_UNESCAPED_UNICODE), $id]
        );
        Plugin::hook('site_approved', [['id' => $id, 'submit_email' => $email]]);
        Logger::log('admin_site', "[Pear] 编辑并通过 admin_id={$adminId} site_id={$id}");
        pearJson(['success' => true, 'message' => '已保存并通过审核']);

    case 'batch':
        $ids = $_POST['ids'] ?? [];
        $batchAction = Security::enum($_POST['batch_action'] ?? '', ['approve', 'reject', 'delete']);
        $idList = array_filter(array_map('intval', (array)$ids), function ($v) { return $v > 0; });
        if (count($idList) > 500) {
            $idList = array_slice($idList, 0, 500);
        }
        if (empty($idList) || $batchAction === '') {
            pearJson(['success' => false, 'message' => '请选择要操作的站点']);
        }
        $placeholders = implode(',', array_fill(0, count($idList), '?'));
        $affected = 0;
        if ($batchAction === 'approve') {
            Database::execute("UPDATE " . table('sites') . " SET status='published'{$pubSet} WHERE id IN ($placeholders)", $idList);
            foreach ($idList as $bid) {
                Plugin::hook('site_approved', [['id' => $bid, 'submit_email' => submitEmailOf($bid)]]);
            }
            $affected = count($idList);
        } elseif ($batchAction === 'reject') {
            Database::execute("UPDATE " . table('sites') . " SET status='rejected' WHERE id IN ($placeholders)", $idList);
            foreach ($idList as $bid) {
                Plugin::hook('site_rejected', [['id' => $bid, 'submit_email' => submitEmailOf($bid)]]);
            }
            $affected = count($idList);
        } else { // delete
            foreach ($idList as $bid) {
                $siteModel->delete($bid);
            }
            $affected = count($idList);
        }
        Logger::log('admin_site', "[Pear] 批量审核 admin_id={$adminId} action={$batchAction} count={$affected}");
        pearJson(['success' => true, 'message' => '批量操作完成，共 ' . $affected . ' 条']);

    default:
        pearJson(['success' => false, 'message' => '未知操作'], 400);
}
