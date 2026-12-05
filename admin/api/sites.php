<?php
/**
 * 站点管理接口（JSON）
 *
 * 行为对齐原 admin/sites.php，复用 SiteModel / Security，
 * 仅把「服务端渲染 + 表单重定向」改为「JSON + 前端 Layui table」。
 *
 * GET  ?action=list  列表（Layui table 约定格式 {code,msg,count,data}）
 * GET  ?action=get&id=  单条详情
 * POST action=save    新增/编辑
 * POST action=delete  删除
 * POST action=status  快速改状态
 * POST action=feature 切换推荐
 */
require_once __DIR__ . '/../bootstrap.php';
pearRequireLoginApi();

$siteModel = new SiteModel();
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
        $tags = [];
        if (!empty($site['tags'])) {
            $decoded = json_decode($site['tags'], true);
            if (is_array($decoded)) {
                $tags = $decoded;
            }
        }
        $site['tags_array'] = $tags;
        pearJson(['success' => true, 'data' => $site]);
    }

    // action=list（默认）
    $page    = max(1, Security::int($_GET['page'] ?? 1, 1));
    $limit   = Security::int($_GET['limit'] ?? 20, 20);
    $limit   = max(1, min(100, $limit));
    $keyword = Security::cleanString($_GET['keyword'] ?? '', 100);
    $catId   = Security::int($_GET['category_id'] ?? 0);
    $status  = Security::enum($_GET['status'] ?? '', ['published', 'pending', 'rejected', 'offline']);

    $filters = [];
    if ($keyword !== '') {
        $filters['keyword'] = $keyword;
    }
    if ($catId > 0) {
        $filters['category_id'] = $catId;
    }
    if ($status !== '') {
        $filters['status'] = $status;
    }

    $rows  = $siteModel->getAllSites($page, $limit, $filters);
    $total = $siteModel->countAll($filters);

    $catModel = new CategoryModel();
    $catNames = [];
    foreach ($catModel->getAll() as $c) {
        $catNames[(int)$c['id']] = $c['name'];
    }

    $data = [];
    foreach ($rows as $r) {
        $data[] = [
            'id'           => (int)$r['id'],
            'name'         => $r['name'],
            'url'          => $r['url'],
            'category_id'  => (int)$r['category_id'],
            'category_name'=> $catNames[(int)$r['category_id']] ?? '-',
            'description'  => $r['description'] ?? '',
            'is_featured'  => (int)($r['is_featured'] ?? 0),
            'status'       => $r['status'],
            'views'        => (int)($r['views'] ?? 0),
            'clicks'       => (int)($r['clicks'] ?? 0),
            'br_pc'        => (int)($r['br_pc'] ?? 0),
            'created_at'   => $r['created_at'] ?? '',
        ];
    }

    // Layui table 数据接口约定
    pearJson(['code' => 0, 'msg' => '', 'count' => $total, 'data' => $data]);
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
    case 'save':
        $id          = Security::int($_POST['id'] ?? 0);
        $name        = Security::cleanString($_POST['name'] ?? '', 100);
        $url         = Security::cleanString($_POST['url'] ?? '', 500);
        $categoryId  = Security::int($_POST['category_id'] ?? 0);
        $description = Security::cleanString($_POST['description'] ?? '', 200);
        $tagsRaw     = $_POST['tags'] ?? '';
        $status      = Security::enum($_POST['status'] ?? 'pending', ['pending', 'published', 'rejected', 'offline']);
        $featured    = Security::int($_POST['is_featured'] ?? 0) ? 1 : 0;
        $brPc        = max(0, min(10, Security::int($_POST['br_pc'] ?? 0)));
        $brMobile    = max(0, min(10, Security::int($_POST['br_mobile'] ?? 0)));
        $br360       = max(0, min(10, Security::int($_POST['br_360'] ?? 0)));
        $brShenma    = max(0, min(10, Security::int($_POST['br_shenma'] ?? 0)));

        [$urlValid, $cleanUrl] = Security::validateUrl($url);
        if (!$urlValid) {
            pearJson(['success' => false, 'message' => '站点 URL 格式不正确']);
        }
        if (empty($name) || $categoryId <= 0) {
            pearJson(['success' => false, 'message' => '站点名称与分类为必填项']);
        }

        // tags 前端以逗号分隔字符串提交，cleanTags 内部会切分/去重/限长
        $tags = Security::cleanTags($tagsRaw);
        $data = [
            'name'        => $name,
            'url'         => $cleanUrl,
            'category_id' => $categoryId,
            'description' => $description,
            'tags'        => json_encode($tags, JSON_UNESCAPED_UNICODE),
            'status'      => $status,
            'source'      => 'admin',
            'is_featured' => $featured,
            'br_pc'       => $brPc,
            'br_mobile'   => $brMobile,
            'br_360'      => $br360,
            'br_shenma'   => $brShenma,
        ];

        if ($id > 0) {
            $old = Database::queryOne("SELECT * FROM " . table('sites') . " WHERE id = ?", [$id]);
            if (!$old) {
                pearJson(['success' => false, 'message' => '站点不存在']);
            }
            $siteModel->update($id, $data);
            if (($old['status'] ?? '') === 'pending' && $status === 'published') {
                Plugin::hook('site_approved', [['id' => $id, 'submit_email' => $old['submit_email'] ?? '']]);
            } elseif (($old['status'] ?? '') === 'pending' && $status === 'rejected') {
                Plugin::hook('site_rejected', [['id' => $id, 'submit_email' => $old['submit_email'] ?? '']]);
            }
            Logger::log('admin_site', "[Pear] 编辑站点 admin_id={$adminId} IP={$ip} site_id={$id} name={$name}");
            pearJson(['success' => true, 'message' => '保存成功']);
        }

        $newId = $siteModel->create($data);
        Logger::log('admin_site', "[Pear] 创建站点 admin_id={$adminId} IP={$ip} site_id={$newId} name={$name}");
        pearJson(['success' => true, 'message' => '创建成功', 'id' => $newId]);

    case 'delete':
        $id = Security::int($_POST['id'] ?? 0);
        if ($id <= 0) {
            pearJson(['success' => false, 'message' => '参数错误']);
        }
        $siteModel->delete($id);
        Logger::log('admin_site', "[Pear] 删除站点 admin_id={$adminId} IP={$ip} site_id={$id}");
        pearJson(['success' => true, 'message' => '删除成功']);

    case 'status':
        $id     = Security::int($_POST['id'] ?? 0);
        $status = Security::enum($_POST['status'] ?? '', ['pending', 'published', 'rejected', 'offline']);
        if ($id <= 0 || $status === '') {
            pearJson(['success' => false, 'message' => '参数错误']);
        }
        $old = Database::queryOne("SELECT * FROM " . table('sites') . " WHERE id = ?", [$id]);
        if (!$old) {
            pearJson(['success' => false, 'message' => '站点不存在']);
        }
        $siteModel->update($id, ['status' => $status]);
        if (($old['status'] ?? '') === 'pending' && $status === 'published') {
            Plugin::hook('site_approved', [['id' => $id, 'submit_email' => $old['submit_email'] ?? '']]);
        } elseif (($old['status'] ?? '') === 'pending' && $status === 'rejected') {
            Plugin::hook('site_rejected', [['id' => $id, 'submit_email' => $old['submit_email'] ?? '']]);
        }
        Logger::log('admin_site', "[Pear] 改状态 admin_id={$adminId} site_id={$id} status={$status}");
        pearJson(['success' => true, 'message' => '状态已更新']);

    case 'feature':
        $id = Security::int($_POST['id'] ?? 0);
        if ($id <= 0) {
            pearJson(['success' => false, 'message' => '参数错误']);
        }
        $current = (int)Database::scalar("SELECT is_featured FROM " . table('sites') . " WHERE id = ?", [$id]);
        $siteModel->update($id, ['is_featured' => $current ? 0 : 1]);
        Logger::log('admin_site', "[Pear] 切换推荐 admin_id={$adminId} site_id={$id} -> " . ($current ? 0 : 1));
        pearJson(['success' => true, 'message' => $current ? '已取消推荐' : '已设为推荐']);

    case 'batch':
        $rawIds = array_slice((array)($_POST['ids'] ?? []), 0, 500);
        $ids = array_values(array_unique(array_filter(array_map('intval', $rawIds), function ($id) {
            return $id > 0;
        })));
        $batchAction = Security::enum($_POST['batch_action'] ?? '', ['publish', 'offline', 'delete', 'set_featured', 'unset_featured']);
        if (!$ids || $batchAction === '') {
            pearJson(['success' => false, 'message' => '请选择站点和批量操作']);
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $before = Database::query("SELECT * FROM " . table('sites') . " WHERE id IN ({$placeholders})", $ids);
        if (!$before) {
            pearJson(['success' => false, 'message' => '所选站点不存在']);
        }
        $ids = array_map(function ($site) { return (int)$site['id']; }, $before);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $count = count($ids);
        if ($batchAction === 'delete') {
            foreach ($ids as $siteId) {
                $siteModel->delete($siteId);
            }
        } else {
            $updates = [
                'publish' => ['status', 'published'],
                'offline' => ['status', 'offline'],
                'set_featured' => ['is_featured', 1],
                'unset_featured' => ['is_featured', 0],
            ];
            [$column, $value] = $updates[$batchAction];
            Database::execute("UPDATE " . table('sites') . " SET {$column}=? WHERE id IN ({$placeholders})", array_merge([$value], $ids));
            SiteModel::clearRankingCache();
            if ($batchAction === 'publish') {
                foreach ($before as $site) {
                    if (($site['status'] ?? '') === 'pending') {
                        Plugin::hook('site_approved', [['id' => (int)$site['id'], 'submit_email' => $site['submit_email'] ?? '']]);
                    }
                }
            }
        }
        Logger::log('admin_site', "[Pear] 批量操作 admin_id={$adminId} IP={$ip} action={$batchAction} count={$count}");
        pearJson(['success' => true, 'message' => '批量操作完成，共 ' . $count . ' 条']);

    default:
        pearJson(['success' => false, 'message' => '未知操作'], 400);
}
