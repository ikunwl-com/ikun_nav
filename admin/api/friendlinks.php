<?php
/**
 * 友情链接管理接口（JSON）
 *
 * 行为对齐原 admin/pages_php/friendlinks.php，复用 FriendlinkModel / Security / helper。
 *
 * GET  ?action=list          列表 + displayModules
 * GET  ?action=get&id=       单条详情
 * POST action=save           新增/编辑（校验 name/url，auto-https）
 * POST action=delete         删除
 * POST action=toggle         切换显示/隐藏
 */
require_once __DIR__ . '/../bootstrap.php';
pearRequireLoginApi();

$model = new FriendlinkModel();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

// ===================== GET =====================
if ($method === 'GET') {
    $action = $_GET['action'] ?? 'list';

    if ($action === 'get') {
        $id = Security::int($_GET['id'] ?? 0);
        $row = $model->getById($id);
        if (!$row) {
            pearJson(['success' => false, 'message' => '友链不存在']);
        }
        pearJson(['success' => true, 'data' => $row]);
    }

    // action=list
    $rows = $model->getAllLinks();
    $list = [];
    foreach ($rows as $l) {
        $list[] = [
            'id'         => (int)$l['id'],
            'name'       => $l['name'],
            'url'        => $l['url'],
            'css_class'  => $l['css_class'] ?? '',
            'icon'       => $l['icon'] ?? '',
            'sort_order' => (int)($l['sort_order'] ?? 0),
            'status'     => (int)($l['status'] ?? 1),
        ];
    }

    $displayModules = [];
    try {
        foreach ((new ModuleModel())->getAll() as $m) {
            if (($m['type'] ?? '') === 'friendlink') {
                $displayModules[] = [
                    'id'    => (int)$m['id'],
                    'ident' => $m['ident'] ?? '',
                    'name'  => $m['name'] ?? '',
                ];
            }
        }
    } catch (\Throwable $e) {
        $displayModules = [];
    }

    pearJson(['success' => true, 'data' => $list, 'displayModules' => $displayModules]);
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
        $id        = Security::int($_POST['id'] ?? 0);
        $name      = Security::cleanString($_POST['name'] ?? '', 100);
        $url       = Security::cleanString($_POST['url'] ?? '', 500);

        if ($name === '' || $url === '') {
            pearJson(['success' => false, 'message' => '友链名称与链接都不能为空']);
        }
        if (!preg_match('#^(https?:)?/#i', $url)) {
            $url = 'https://' . $url;
        }

        $data = [
            'name'       => $name,
            'url'        => $url,
            'icon'       => Security::cleanString($_POST['icon'] ?? '', 500),
            'css_class'  => Security::cleanString($_POST['css_class'] ?? '', 200),
            'sort_order' => Security::int($_POST['sort_order'] ?? 0),
            'status'     => isset($_POST['status']) ? 1 : 0,
        ];

        try {
            if ($id > 0) {
                $model->update($id, $data);
                Logger::log('admin_setting', "更新友链 admin_id={$adminId} IP={$ip} id={$id} name={$name}");
                pearJson(['success' => true, 'message' => '友链已更新']);
            }
            $newId = $model->create($data);
            Logger::log('admin_setting', "新增友链 admin_id={$adminId} IP={$ip} id={$newId} name={$name}");
            pearJson(['success' => true, 'message' => '友链已添加', 'id' => $newId]);
        } catch (\Exception $e) {
            pearJson(['success' => false, 'message' => '保存失败: ' . $e->getMessage()]);
        }

    case 'delete':
        $id = Security::int($_POST['id'] ?? 0);
        if ($id > 0 && $model->delete($id)) {
            Logger::log('admin_setting', "删除友链 admin_id={$adminId} IP={$ip} id={$id}");
            pearJson(['success' => true, 'message' => '友链已删除']);
        }
        pearJson(['success' => false, 'message' => '删除失败']);

    case 'toggle':
        $id = Security::int($_POST['id'] ?? 0);
        $status = (int)($_POST['status'] ?? 0) === 1 ? 1 : 0;
        if ($id > 0 && $model->setStatus($id, $status)) {
            Logger::log('admin_setting', "友链状态变更 admin_id={$adminId} IP={$ip} id={$id} status={$status}");
            pearJson(['success' => true, 'message' => $status === 1 ? '友链已显示' : '友链已隐藏']);
        }
        pearJson(['success' => false, 'message' => '操作失败']);

    default:
        pearJson(['success' => false, 'message' => '未知操作'], 400);
}
