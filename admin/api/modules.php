<?php
/**
 * 模块管理接口（JSON）
 *
 * 行为对齐原 pages_php/modules.php，业务逻辑零改动，仅把「服务端整页」拆成
 * JSON 接口 + SPA 片段。core/ 不动，复用 ModuleModel / FriendlinkModel / Security。
 *
 *  GET  ?action=meta    类型选择器数据（typeGroups + 各类型默认模板/变量 + limit 类型）
 *  GET  ?action=list    模块列表（含 typeLabel / 是否可用 / 是否改过代码 / 主题信息）
 *  GET  ?action=get&id  单模块编辑态（config + 生效模板 + 变量 + 友链数据）
 *  GET  ?action=cats    分类类模块的分类勾选数据（category_list 表单）
 *  POST action=save     新增/编辑（buildModuleConfig 与原版一致；支持批量）
 *  POST action=delete   删除
 *  POST action=toggle   启停
 *  POST action=preview  用当前表单数据实时渲染模块，返回 HTML 字符串给 iframe.srcdoc
 *  POST action=import_theme  从当前主题导入 modules.json
 */
require_once __DIR__ . '/../bootstrap.php';
pearRequireLoginApi();

$moduleModel = new ModuleModel();
$typeDefs    = ModuleModel::typeDefs();
$limitTypes  = ModuleModel::typesWithLimit();
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

/**
 * 从 POST 构建模块配置 JSON —— 与 pages_php/modules.php 的 buildModuleConfig 完全一致。
 */
function nativeBuildModuleConfig(string $type, array $post): string
{
    $def = ModuleModel::typeDef($type);
    $cfg = [];

    if ($def && is_callable($def['collect'])) {
        $custom = ($def['collect'])($post);
        if (is_array($custom)) { $cfg = $custom; }
    }
    if (in_array($type, ModuleModel::typesWithLimit(), true)) {
        $cfg['limit'] = max(1, min(50, (int)($post['limit'] ?? 10)));
    }
    if ($type === 'nav') {
        $names = $post['links_name'] ?? [];
        $urls  = $post['links_url'] ?? [];
        $links = [];
        if (is_array($names) && is_array($urls)) {
            foreach ($names as $i => $n) {
                $name = Security::cleanString((string)$n, 50);
                $url  = Security::cleanString((string)($urls[$i] ?? ''), 500);
                if ($name !== '' && $url !== '') { $links[] = ['name' => $name, 'url' => $url]; }
            }
        }
        $cfg['links'] = $links;
    }
    if ($type === 'html') {
        $cfg['html'] = Security::normalizeHtml((string)($post['html'] ?? ''), 20000);
    }
    if (array_key_exists('template', $post)) {
        $tpl = trim((string)$post['template']);
        if ($tpl !== '' && $tpl !== trim(ModuleModel::defaultTemplate($type))) {
            $cfg['template'] = $tpl;
        }
    }
    return json_encode($cfg, JSON_UNESCAPED_UNICODE) ?: '{}';
}

/** 序列化一个类型定义为前端可用的纯数据 */
function nativeTypeDef(string $key, array $d): array
{
    return [
        'key'      => $key,
        'label'    => $d['label'],
        'icon'     => $d['icon'],
        'limit'    => (bool)$d['limit'],
        'source'   => $d['source'],
        'desc'     => $d['desc'],
        'hasForm'  => is_callable($d['render_form'] ?? null),
        'default'  => (string)($d['template'] ?? ''),
        'vars'     => ModuleModel::typeVariables($key),
        // 内置可编辑的类型（前端直接渲染表单）：nav / html / category_list / friendlink
        'builtin'  => in_array($key, ['nav', 'html', 'category_list', 'friendlink'], true),
    ];
}

// ===================== GET =====================
if ($method === 'GET') {
    $action = $_GET['action'] ?? 'list';

    if ($action === 'meta') {
        $groups = [];
        foreach (ModuleModel::typeGroups() as $g) {
            $types = [];
            foreach ($g['types'] as $tk => $td) { $types[] = nativeTypeDef($tk, $td); }
            $groups[] = ['source' => $g['source'], 'label' => $g['label'], 'types' => $types];
        }
        $theme = Theme::current();
        pearJson([
            'success'         => true,
            'groups'          => $groups,
            'limitTypes'      => array_values($limitTypes),
            'defaultType'     => 'latest_sites',
            'currentTheme'    => $theme,
            'themeHasModules' => is_file(ModuleModel::themeModulesFile($theme)),
        ]);
    }

    if ($action === 'cats') {
        $cats = [];
        try { $cats = (new CategoryModel())->getSidebarCategories(); } catch (\Throwable $e) { $cats = []; }
        $out = [];
        foreach ($cats as $c) {
            $out[] = ['id' => (int)($c['id'] ?? 0), 'name' => (string)($c['name'] ?? ''), 'site_count' => (int)($c['site_count'] ?? 0)];
        }
        pearJson(['success' => true, 'data' => $out]);
    }

    if ($action === 'get') {
        $id = (int)($_GET['id'] ?? 0);
        $m = $moduleModel->getById($id);
        if (!$m) { pearJson(['success' => false, 'message' => '模块不存在']); }
        $cfg   = ModuleModel::config($m);
        $type  = (string)($m['type'] ?? '');
        $def   = ModuleModel::typeDef($type);
        $tpl   = (string)($cfg['template'] ?? '');
        $isCustom = trim($tpl) !== '';
        $default = ModuleModel::defaultTemplate($type);
        if (!$isCustom) { $tpl = $default; }
        $data = [
            'id'          => (int)$m['id'],
            'ident'       => (string)($m['ident'] ?? ''),
            'name'        => (string)($m['name'] ?? ''),
            'type'        => $type,
            'typeLabel'   => ModuleModel::typeLabel($type),
            'typeOk'      => $def !== null,
            'limit'       => (int)($cfg['limit'] ?? 10),
            'links'       => is_array($cfg['links'] ?? null) ? $cfg['links'] : [],
            'html'        => (string)($cfg['html'] ?? ''),
            'category_ids'=> array_values(array_map('intval', is_array($cfg['category_ids'] ?? null) ? $cfg['category_ids'] : [])),
            'per_category'=> array_key_exists('per_category', $cfg) ? (int)$cfg['per_category'] : 6,
            'template'    => $tpl,
            'defaultTemplate' => $default,
            'isCustomTpl' => $isCustom,
            'sort_order'  => (int)($m['sort_order'] ?? 0),
            'status'      => (int)($m['status'] ?? 1),
            'source'      => (string)($m['source'] ?? ''),
            'vars'        => ModuleModel::typeVariables($type),
            'hasForm'     => $def ? is_callable($def['render_form'] ?? null) : false,
        ];
        // friendlink 类型：附带友链数据供内嵌管理
        if ($type === 'friendlink') {
            $fl = [];
            try { $fl = (new FriendlinkModel())->getAllLinks(); } catch (\Throwable $e) { $fl = []; }
            $data['friendlinks'] = array_map(function ($x) {
                return [
                    'id' => (int)($x['id'] ?? 0), 'name' => (string)($x['name'] ?? ''),
                    'url' => (string)($x['url'] ?? ''), 'icon' => (string)($x['icon'] ?? ''),
                    'css_class' => (string)($x['css_class'] ?? ''), 'sort_order' => (int)($x['sort_order'] ?? 0),
                    'status' => (int)($x['status'] ?? 0),
                ];
            }, $fl);
        }
        pearJson(['success' => true, 'data' => $data]);
    }

    // action=list
    $theme = Theme::current();
    $rows = [];
    foreach ($moduleModel->getAll() as $m) {
        $mType = (string)($m['type'] ?? '');
        $rows[] = [
            'id'         => (int)$m['id'],
            'ident'      => (string)($m['ident'] ?? ''),
            'name'       => (string)($m['name'] ?? ''),
            'type'       => $mType,
            'typeLabel'  => ModuleModel::typeLabel($mType),
            'typeOk'     => isset($typeDefs[$mType]),
            'typeIcon'   => isset($typeDefs[$mType]) ? $typeDefs[$mType]['icon'] : 'ti-alert-triangle',
            'custom'     => trim((string)(ModuleModel::config($m)['template'] ?? '')) !== '',
            'sort_order' => (int)($m['sort_order'] ?? 0),
            'status'     => (int)($m['status'] ?? 1),
            'source'     => (string)($m['source'] ?? ''),
        ];
    }
    pearJson([
        'success'         => true,
        'data'            => $rows,
        'currentTheme'    => $theme,
        'themeHasModules' => is_file(ModuleModel::themeModulesFile($theme)),
    ]);
}

// ===================== POST =====================
if ($method !== 'POST') {
    pearJson(['success' => false, 'message' => '请求方法不允许'], 405);
}

$action = $_POST['action'] ?? '';

// ---- 实时预览（与其它写操作不同：它不改数据，但仍需 CSRF；返回 HTML 字符串） ----
if ($action === 'preview') {
    pearVerifyCsrf();
    $type = (string)($_POST['type'] ?? '');
    if (!isset($typeDefs[$type])) { $type = ''; }
    $previewHtml = '';
    $pTpl = (string)($_POST['template'] ?? '');
    ob_start();
    if ($type !== '') {
        $pcfg = json_decode(nativeBuildModuleConfig($type, $_POST), true);
        $pcfg = is_array($pcfg) ? $pcfg : [];
        $pcfg['template'] = $pTpl; // 预览严格用当前代码框内容
        ModuleModel::renderModule([
            'ident'  => (string)($_POST['ident'] ?? 'preview'),
            'name'   => (string)($_POST['name'] ?? ''),
            'type'   => $type,
            'config' => json_encode($pcfg, JSON_UNESCAPED_UNICODE),
        ]);
    }
    $previewBody = (string)ob_get_clean();

    if (trim($previewBody) === '' && $type !== '' && trim($pTpl) === '') {
        $pTpl = ModuleModel::defaultTemplate($type);
    }
    if (trim($previewBody) !== '') {
        $previewHtml = $previewBody;
    } else {
        // 渲染结果为空 → 回显当前/默认代码（转义）
        $previewHtml = '<pre style="margin:0;padding:14px;background:#fff;border:1px solid #e9ecef;border-radius:8px;'
            . 'font-family:Consolas,Menlo,monospace;font-size:12.5px;line-height:1.7;white-space:pre-wrap;'
            . 'word-break:break-word;color:#212529;">' . Security::e($pTpl) . '</pre>';
    }
    // 包一层独立文档给 iframe.srcdoc
    $doc = '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<style>html,body{margin:0;padding:14px;background:#f5f6f8;'
        . 'font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Microsoft YaHei",sans-serif;color:#212529;}</style>'
        . '</head><body>' . $previewHtml . '</body></html>';
    pearJson(['success' => true, 'html' => $doc]);
}

pearVerifyCsrf();
$adminId = (int)($_SESSION['admin_id'] ?? 0);
$ip = Security::getClientIP();

// ---- 友链内嵌管理（与 friendlinks 接口同表，保留 action=fl_save/fl_delete 语义） ----
if ($action === 'fl_save' || $action === 'fl_delete') {
    $flModel = new FriendlinkModel();
    if ($action === 'fl_delete') {
        $flId = (int)($_POST['fl_id'] ?? 0);
        if ($flId > 0 && $flModel->delete($flId)) {
            Logger::log('admin_setting', "删除友情链接 admin_id={$adminId} IP={$ip} id={$flId}");
            pearJson(['success' => true, 'message' => '友情链接已删除']);
        }
        pearJson(['success' => false, 'message' => '删除失败']);
    }
    $flId = (int)($_POST['fl_id'] ?? 0);
    $data = [
        'name'      => Security::cleanString($_POST['fl_name'] ?? '', 100),
        'url'       => Security::cleanString($_POST['fl_url'] ?? '', 500),
        'css_class' => Security::cleanString($_POST['fl_css_class'] ?? '', 200),
        'icon'      => Security::cleanString($_POST['fl_icon'] ?? '', 500),
        'sort_order' => (int)($_POST['fl_sort_order'] ?? 0),
        'status'    => isset($_POST['fl_status']) ? 1 : 0,
    ];
    if ($data['name'] === '' || $data['url'] === '') {
        pearJson(['success' => false, 'message' => '友情链接的名称和链接都必须填写']);
    }
    if (!preg_match('#^(https?:)?/#i', $data['url'])) { $data['url'] = 'https://' . $data['url']; }
    try {
        if ($flId > 0) {
            $flModel->update($flId, $data);
            Logger::log('admin_setting', "更新友情链接 admin_id={$adminId} IP={$ip} id={$flId} name={$data['name']}");
            pearJson(['success' => true, 'message' => '友情链接已更新', 'id' => $flId]);
        }
        $newId = $flModel->create($data);
        Logger::log('admin_setting', "新增友情链接 admin_id={$adminId} IP={$ip} name={$data['name']}");
        pearJson(['success' => true, 'message' => '友情链接已添加', 'id' => $newId]);
    } catch (\Exception $e) {
        pearJson(['success' => false, 'message' => '保存失败: ' . $e->getMessage()]);
    }
}

if ($action === 'save') {
    $id        = (int)($_POST['id'] ?? 0);
    $name      = Security::cleanString($_POST['name'] ?? '', 100);
    $sortOrder = (int)($_POST['sort_order'] ?? 0);
    $status    = isset($_POST['status']) ? 1 : 0;

    $picked = $_POST['type'] ?? [];
    if (!is_array($picked)) { $picked = [$picked]; }
    $picked = array_values(array_unique(array_filter($picked, function ($t) use ($typeDefs) {
        return is_string($t) && isset($typeDefs[$t]);
    })));
    if ($id > 0) { $picked = !empty($picked) ? [reset($picked)] : []; }
    if (empty($picked)) {
        pearJson(['success' => false, 'message' => '请至少勾选一个模块类型']);
    }
    $batch = count($picked) > 1;

    // ===== 编辑：单模块更新 =====
    if ($id > 0) {
        $type   = $picked[0];
        $config = nativeBuildModuleConfig($type, $_POST);
        $ident  = strtolower(trim((string)($_POST['ident'] ?? '')));
        if (!ModuleModel::isValidIdent($ident)) {
            pearJson(['success' => false, 'message' => '模块标识不合法：只能用字母开头的小写字母、数字、下划线（2-50 位）']);
        }
        if (ModuleModel::identExists($ident, $id)) {
            pearJson(['success' => false, 'message' => "模块标识「{$ident}」已被占用，请换一个"]);
        }
        $old = $moduleModel->getById($id);
        $source = (string)($old['source'] ?? '');
        try {
            $moduleModel->update($id, [
                'ident' => $ident, 'name' => $name, 'type' => $type, 'config' => $config,
                'sort_order' => $sortOrder, 'status' => $status, 'source' => $source,
            ]);
            Logger::log('admin_setting', "更新模块 admin_id={$adminId} IP={$ip} id={$id} ident={$ident} name={$name} type={$type}");
            pearJson(['success' => true, 'message' => '模块已更新', 'created' => [$ident]]);
        } catch (\Exception $e) {
            pearJson(['success' => false, 'message' => '保存失败: ' . $e->getMessage()]);
        }
    }

    // ===== 新建：可批量 =====
    $manualIdent = strtolower(trim((string)($_POST['ident'] ?? '')));
    if (!$batch && $manualIdent !== '') {
        if (!ModuleModel::isValidIdent($manualIdent)) {
            pearJson(['success' => false, 'message' => '模块标识不合法：只能用字母开头的小写字母、数字、下划线（2-50 位）']);
        }
        if (ModuleModel::identExists($manualIdent)) {
            pearJson(['success' => false, 'message' => "模块标识「{$manualIdent}」已被占用，请换一个"]);
        }
    }

    $createdIdents = [];
    $failedLabels  = [];
    $order = $sortOrder;
    foreach ($picked as $type) {
        $config = nativeBuildModuleConfig($type, $_POST);
        $mName  = ($batch || $name === '') ? ModuleModel::typeLabel($type) : $name;
        $ident  = (!$batch && $manualIdent !== '') ? $manualIdent : ModuleModel::suggestIdent($mName, $type);
        try {
            $moduleModel->create([
                'ident' => $ident, 'name' => $mName, 'type' => $type, 'config' => $config,
                'sort_order' => $order, 'status' => $status, 'source' => '',
            ]);
            Logger::log('admin_setting', "新增模块 admin_id={$adminId} IP={$ip} ident={$ident} name={$mName} type={$type}");
            $createdIdents[] = $ident;
            $order++;
        } catch (\Exception $e) {
            $failedLabels[] = ModuleModel::typeLabel($type);
        }
    }
    if (empty($createdIdents)) {
        pearJson(['success' => false, 'message' => '模块创建失败' . (!empty($failedLabels) ? '：' . implode('、', $failedLabels) : '')]);
    }
    $okMsg = $batch
        ? '已创建 ' . count($createdIdents) . ' 个模块，复制调用代码放到主题模板即可显示'
        : '模块已添加，复制调用代码放到主题模板即可显示';
    if (!empty($failedLabels)) { $okMsg .= '（' . implode('、', $failedLabels) . ' 创建失败）'; }
    pearJson(['success' => true, 'message' => $okMsg, 'created' => $createdIdents]);
}

if ($action === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0 && $moduleModel->delete($id)) {
        Logger::log('admin_setting', "删除模块 admin_id={$adminId} IP={$ip} id={$id}");
        pearJson(['success' => true, 'message' => '模块已删除']);
    }
    pearJson(['success' => false, 'message' => '删除失败']);
}

if ($action === 'toggle') {
    $id = (int)($_POST['id'] ?? 0);
    $status = (int)($_POST['status'] ?? 0) === 1 ? 1 : 0;
    if ($id > 0 && $moduleModel->setStatus($id, $status)) {
        Logger::log('admin_setting', "模块状态变更 admin_id={$adminId} IP={$ip} id={$id} status={$status}");
        pearJson(['success' => true, 'message' => $status === 1 ? '模块已启用' : '模块已禁用']);
    }
    pearJson(['success' => false, 'message' => '操作失败']);
}

if ($action === 'import_theme') {
    $themeName = Theme::current();
    try {
        $result = ModuleModel::importFromTheme($themeName);
        Logger::log('admin_setting', "从主题导入模块 admin_id={$adminId} IP={$ip} theme={$themeName} imported={$result['imported']} skipped={$result['skipped']}");
        if ($result['imported'] > 0) {
            pearJson(['success' => true, 'message' => "已从主题「{$themeName}」导入 {$result['imported']} 个模块"]);
        }
        if (!empty($result['errors'])) {
            pearJson(['success' => false, 'message' => '导入出现问题：' . implode('；', array_slice($result['errors'], 0, 3))]);
        }
        if (($result['total'] ?? 0) > 0) {
            pearJson(['success' => true, 'message' => "主题「{$themeName}」的模块已全部存在，无需导入"]);
        }
        pearJson(['success' => false, 'message' => "当前主题「{$themeName}」没有自带的 modules.json，无可导入模块"]);
    } catch (\Exception $e) {
        pearJson(['success' => false, 'message' => '导入失败: ' . $e->getMessage()]);
    }
}

pearJson(['success' => false, 'message' => '未知操作'], 400);
