<?php
/**
 * 分类管理接口（JSON）
 *
 * 行为对齐原 admin/categories.php，复用 CategoryModel / Security / helper。
 *
 * GET  ?action=list      列表（含站点数）。兼容旧用法：站点表单把它当下拉数据源，
 *                        因此默认 GET 即返回列表，字段在原有基础上扩充（向后兼容）。
 * GET  ?action=get&id=   单条详情
 * POST action=save       新增/编辑（校验 slug 唯一、图标格式）
 * POST action=delete     删除（分类下有站点则拒绝）
 * POST action=sort       批量保存排序
 */
require_once __DIR__ . '/../bootstrap.php';
pearRequireLoginApi();

$catModel = new CategoryModel();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

// ===================== GET =====================
if ($method === 'GET') {
    $action = $_GET['action'] ?? 'list';

    if ($action === 'get') {
        $id = Security::int($_GET['id'] ?? 0);
        $cat = $catModel->getById($id);
        if (!$cat) {
            pearJson(['success' => false, 'message' => '分类不存在']);
        }
        pearJson(['success' => true, 'data' => $cat]);
    }

    // action=list（默认）
    $rows = $catModel->getAll();
    $list = [];
    foreach ($rows as $c) {
        $list[] = [
            'id'         => (int)$c['id'],
            'name'       => $c['name'],
            'slug'       => $c['slug'],
            'icon'       => $c['icon'] ?? 'category',
            'sort_order' => (int)($c['sort_order'] ?? 0),
            'is_show'    => (int)($c['is_show'] ?? 1),
            'seo_desc'   => $c['seo_desc'] ?? '',
            'siteCount'  => (int)($c['site_count'] ?? 0),
            'site_count' => (int)($c['site_count'] ?? 0),
        ];
    }
    pearJson(['success' => true, 'data' => $list]);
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
        $name        = Security::cleanString($_POST['name'] ?? '', 50);
        $slug        = Security::validateSlug($_POST['slug'] ?? '');
        $icon        = Security::cleanString($_POST['icon'] ?? '', 50);
        $description = Security::cleanString($_POST['description'] ?? '', 200);
        $sortOrder   = Security::int($_POST['sort_order'] ?? 0);
        $status      = Security::enum($_POST['status'] ?? 'active', ['active', 'hidden']);

        if (empty($name) || empty($slug)) {
            pearJson(['success' => false, 'message' => '请填写分类名称与 Slug']);
        }
        // slug 唯一性
        $existing = $catModel->getBySlug($slug);
        if ($existing && (int)$existing['id'] !== $id) {
            pearJson(['success' => false, 'message' => 'Slug 已被使用，请更换']);
        }
        // 图标只允许 tabler 名称（小写字母/数字/连字符）
        if ($icon && !preg_match('/^[a-z0-9\-]+$/', $icon)) {
            $icon = 'world';
        }

        $data = [
            'name'       => $name,
            'slug'       => $slug,
            'icon'       => $icon ?: 'world',
            'seo_desc'   => $description,
            'sort_order' => $sortOrder,
            'is_show'    => $status === 'active' ? 1 : 0,
        ];

        if ($id > 0) {
            $catModel->update($id, $data);
            Logger::log('admin_category', "[Pear] 编辑分类 admin_id={$adminId} IP={$ip} cat_id={$id} name={$name} slug={$slug}");
            pearJson(['success' => true, 'message' => '分类更新成功']);
        }
        $newId = $catModel->create($data);
        Logger::log('admin_category', "[Pear] 创建分类 admin_id={$adminId} IP={$ip} cat_id={$newId} name={$name} slug={$slug}");
        pearJson(['success' => true, 'message' => '分类添加成功', 'id' => $newId]);

    case 'delete':
        $id = Security::int($_POST['id'] ?? 0);
        if ($id <= 0) {
            pearJson(['success' => false, 'message' => '参数错误']);
        }
        // 分类下有站点则拒绝删除
        $count = (int)Database::scalar("SELECT COUNT(*) FROM " . table('sites') . " WHERE category_id = ?", [$id]);
        if ($count > 0) {
            pearJson(['success' => false, 'message' => "该分类下还有 {$count} 个站点，无法删除"]);
        }
        $catModel->delete($id);
        Logger::log('admin_category', "[Pear] 删除分类 admin_id={$adminId} IP={$ip} cat_id={$id}");
        pearJson(['success' => true, 'message' => '分类已删除']);

    case 'sort':
        // sort_orders[id] = order
        $orders = $_POST['sort_orders'] ?? [];
        if (!is_array($orders)) {
            $orders = [];
        }
        if (count($orders) > 200) {
            $orders = array_slice($orders, 0, 200, true);
        }
        $n = 0;
        foreach ($orders as $catId => $order) {
            $catId = (int)$catId;
            $order = (int)$order;
            if ($catId > 0) {
                Database::execute("UPDATE " . table('categories') . " SET sort_order = ? WHERE id = ?", [$order, $catId]);
                $n++;
            }
        }
        Logger::log('admin_category', "[Pear] 保存排序 admin_id={$adminId} IP={$ip} 更新了{$n}个分类");
        pearJson(['success' => true, 'message' => '排序已保存']);

    default:
        pearJson(['success' => false, 'message' => '未知操作'], 400);
}
