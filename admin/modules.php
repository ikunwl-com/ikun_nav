<?php
/**
 * 模块管理（核心自带功能）
 *
 * 站长在此增删改「模块」，每个模块有一个唯一标识（ident），
 * 主题在模板里按需调用即可显示：
 *   <?php module('hot_sites'); ?>
 *
 * 模块类型以平铺卡片形式展示（含插件注册的类型，标注来源插件），需要哪个勾哪个。
 * 模块不会自动插入主题任何位置——放哪儿由主题决定。
 * 主题若自带默认模块，在主题目录放 modules.json，切换主题时会自动导入。
 *
 * 数据表：{prefix}modules，读写走 core/ModuleModel.php
 */

require_once __DIR__ . '/bootstrap.php';
$currentPage = 'modules';

$moduleModel = new ModuleModel();
$typeDefs    = ModuleModel::typeDefs();          // 全部类型（含插件注册）
$typeGroups  = ModuleModel::typeGroups();        // 按来源分组（后台平铺选择用）
$limitTypes  = ModuleModel::typesWithLimit();

// ========== 消息提示（GET ok/err） ==========
$msg = '';
$msgType = 'success';
if (isset($_GET['ok'])) {
    $msg = Security::cleanString($_GET['ok']);
} elseif (isset($_GET['err'])) {
    $msg = Security::cleanString($_GET['err']);
    $msgType = 'error';
}
// 新建成功后高亮展示调用代码（?created=标识，批量创建时用逗号分隔）
$createdIdents = [];
if (!empty($_GET['created'])) {
    foreach (explode(',', (string)$_GET['created']) as $ci) {
        $ci = strtolower((string)preg_replace('/[^a-z0-9_]/', '', $ci));
        if ($ci !== '' && ModuleModel::isValidIdent($ci)) {
            $createdIdents[] = $ci;
        }
    }
    $createdIdents = array_slice(array_values(array_unique($createdIdents)), 0, 20);
}

/** 模块调用代码（后台展示用，纯文本） */
function moduleCallCode(string $ident): string
{
    return "<?php module('" . $ident . "'); ?>";
}

/**
 * 从 POST 构建模块配置 JSON
 * - 插件注册的类型：优先交给它自己的 collect 回调
 * - 内置类型：由核心按类型收集
 */
function buildModuleConfig(string $type, array $post): string
{
    $def = ModuleModel::typeDef($type);
    $cfg = [];

    // 插件自定义配置收集
    if ($def && is_callable($def['collect'])) {
        $custom = ($def['collect'])($post);
        if (is_array($custom)) {
            $cfg = $custom;
        }
    }

    // 数量：类型声明了 limit 就统一由核心处理
    if (in_array($type, ModuleModel::typesWithLimit(), true)) {
        $cfg['limit'] = max(1, min(50, (int)($post['limit'] ?? 10)));
    }

    // 内置导航栏链接
    if ($type === 'nav') {
        $names = $post['links_name'] ?? [];
        $urls  = $post['links_url'] ?? [];
        $links = [];
        if (is_array($names) && is_array($urls)) {
            foreach ($names as $i => $n) {
                $name = Security::cleanString((string)$n, 50);
                $url  = Security::cleanString((string)($urls[$i] ?? ''), 500);
                if ($name !== '' && $url !== '') {
                    $links[] = ['name' => $name, 'url' => $url];
                }
            }
        }
        $cfg['links'] = $links;
    }

    // 内置自定义 HTML
    if ($type === 'html') {
        $cfg['html'] = Security::normalizeHtml((string)($post['html'] ?? ''), 20000);
    }

    // 模块代码（HTML 模板）
    // 与「类型默认模板」完全一致时留空存放 —— 这样以后程序升级默认模板能自动跟上；
    // 只有站长真改过才把自定义代码存进配置。
    if (array_key_exists('template', $post)) {
        $tpl = trim((string)$post['template']);
        if ($tpl !== '' && $tpl !== trim(ModuleModel::defaultTemplate($type))) {
            $cfg['template'] = $tpl;
        }
    }

    return json_encode($cfg, JSON_UNESCAPED_UNICODE) ?: '{}';
}

// ========== POST 处理 ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ---- 模块代码实时预览（AJAX：后台提交整张表单，返回渲染后的完整 HTML 给 iframe） ----
    if (($_POST['action'] ?? '') === 'preview') {
        if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
            header('Content-Type: text/html; charset=utf-8');
            echo '<p style="font-family:sans-serif;color:#c92a2a;padding:14px;">CSRF 校验失败，请刷新页面后重试。</p>';
            exit;
        }
        $picked = $_POST['type'] ?? [];
        if (!is_array($picked)) { $picked = [$picked]; }
        $ptype = '';
        foreach ($picked as $t) {
            if (is_string($t) && isset($typeDefs[$t])) { $ptype = $t; break; }
        }

        ob_start();
        if ($ptype !== '') {
            $pcfg = json_decode(buildModuleConfig($ptype, $_POST), true);
            $pcfg = is_array($pcfg) ? $pcfg : [];
            // 预览严格用当前代码框里的内容，不做「与默认相同则留空」的归一化
            $pcfg['template'] = (string)($_POST['template'] ?? '');
            ModuleModel::renderModule([
                'ident'  => (string)($_POST['ident'] ?? 'preview'),
                'name'   => (string)($_POST['name'] ?? ''),
                'type'   => $ptype,
                'config' => json_encode($pcfg, JSON_UNESCAPED_UNICODE),
            ]);
        }
        $previewBody = (string)ob_get_clean();

        // 渲染结果为空时不再给任何提示文案，直接显示当前生效的代码，方便照着改。
        // 代码优先取代码框里的内容；代码框为空（走类型默认模板）时显示默认模板。
        $pTpl = (string)($_POST['template'] ?? '');
        if (trim($pTpl) === '' && $ptype !== '') {
            $pTpl = ModuleModel::defaultTemplate($ptype);
        }

        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8">'
           . '<meta name="viewport" content="width=device-width,initial-scale=1">'
           . '<style>html,body{margin:0;padding:14px;background:#f5f6f8;'
           . 'font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Microsoft YaHei",sans-serif;color:#212529;}'
           . '.pv-code{margin:0;padding:14px;background:#fff;border:1px solid #e9ecef;border-radius:8px;'
           . 'font-family:Consolas,Menlo,monospace;font-size:12.5px;line-height:1.7;'
           . 'white-space:pre-wrap;word-break:break-word;color:#212529;}</style>'
           . '</head><body>';
        echo trim($previewBody) !== ''
            ? $previewBody
            : '<pre class="pv-code">' . Security::e($pTpl) . '</pre>';
        echo '</body></html>';
        exit;
    }

    if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        redirect('/admin/modules.php?err=' . urlencode('CSRF验证失败'));
    }

    $action  = $_POST['action'] ?? '';
    $adminId = $_SESSION['admin_id'] ?? '?';
    $ip      = Security::getClientIP();

    // ---- 模块内嵌的友情链接管理（数据与后台「友情链接」页共用同一张核心表） ----
    if ($action === 'fl_save' || $action === 'fl_delete') {
        $rid = (int)($_POST['return_id'] ?? 0);
        $back = '/admin/modules.php?action=new&';
        if ($rid > 0) { $back = '/admin/modules.php?action=edit&id=' . $rid . '&'; }

        $flModel = new FriendlinkModel();
        if ($action === 'fl_delete') {
            $flId = (int)($_POST['fl_id'] ?? 0);
            if ($flId > 0 && $flModel->delete($flId)) {
                Logger::log('admin_setting', "删除友情链接 admin_id={$adminId} IP={$ip} id={$flId}");
                redirect($back . 'ok=' . urlencode('友情链接已删除'));
            }
            redirect($back . 'err=' . urlencode('删除失败'));
        }

        $flId = (int)($_POST['fl_id'] ?? 0);
        $data = [
            'name'       => Security::cleanString($_POST['fl_name'] ?? '', 100),
            'url'        => Security::cleanString($_POST['fl_url'] ?? '', 500),
            'css_class'  => Security::cleanString($_POST['fl_css_class'] ?? '', 200),
            'icon'       => Security::cleanString($_POST['fl_icon'] ?? '', 500),
            'sort_order' => (int)($_POST['fl_sort_order'] ?? 0),
            'status'     => isset($_POST['fl_status']) ? 1 : 0,
        ];
        if ($data['name'] === '' || $data['url'] === '') {
            redirect($back . 'err=' . urlencode('友情链接的名称和链接都必须填写'));
        }
        // 与后台「友情链接」页保持一致：没写协议时自动补 https://
        if (!preg_match('#^(https?:)?/#i', $data['url'])) {
            $data['url'] = 'https://' . $data['url'];
        }
        try {
            if ($flId > 0) {
                $flModel->update($flId, $data);
                Logger::log('admin_setting', "更新友情链接 admin_id={$adminId} IP={$ip} id={$flId} name={$data['name']}");
                redirect($back . 'ok=' . urlencode('友情链接已更新'));
            }
            $flModel->create($data);
            Logger::log('admin_setting', "新增友情链接 admin_id={$adminId} IP={$ip} name={$data['name']}");
            redirect($back . 'ok=' . urlencode('友情链接已添加'));
        } catch (\Exception $e) {
            redirect($back . 'err=' . urlencode('保存失败: ' . $e->getMessage()));
        }
    }

    if ($action === 'save') {
        $id        = (int)($_POST['id'] ?? 0);
        $name      = Security::cleanString($_POST['name'] ?? '', 100);
        $sortOrder = (int)($_POST['sort_order'] ?? 0);
        $status    = isset($_POST['status']) ? 1 : 0;

        // 类型：单选（radio）。这里仍按数组处理并兼容多值，
        // 万一将来有别的入口一次提交多个类型，下面 $batch 分支照旧能批量建。
        $picked = $_POST['type'] ?? [];
        if (!is_array($picked)) { $picked = [$picked]; }
        $picked = array_values(array_unique(array_filter($picked, function ($t) use ($typeDefs) {
            return is_string($t) && isset($typeDefs[$t]);
        })));
        if ($id > 0) {
            $picked = !empty($picked) ? [reset($picked)] : [];
        }
        if (empty($picked)) {
            redirect('/admin/modules.php?err=' . urlencode('请至少勾选一个模块类型'));
        }
        $batch = count($picked) > 1;

        // ===== 编辑：单模块更新 =====
        if ($id > 0) {
            $type   = $picked[0];
            $config = buildModuleConfig($type, $_POST);
            if ($name === '') { $name = ModuleModel::typeLabel($type); }

            // 标识：留空自动生成；非法或重复则报错
            $ident = strtolower(trim((string)($_POST['ident'] ?? '')));
            if ($ident === '') { $ident = ModuleModel::suggestIdent($name, $type); }
            if (!ModuleModel::isValidIdent($ident)) {
                redirect('/admin/modules.php?err=' . urlencode('模块标识不合法：只能用字母开头的小写字母、数字、下划线（2-50 位）'));
            }
            if (ModuleModel::identExists($ident, $id)) {
                redirect('/admin/modules.php?err=' . urlencode("模块标识「{$ident}」已被占用，请换一个"));
            }

            // 来源：编辑时保留原来源
            $old = $moduleModel->getById($id);
            $source = (string)($old['source'] ?? '');

            try {
                $moduleModel->update($id, [
                    'ident'      => $ident,
                    'name'       => $name,
                    'type'       => $type,
                    'config'     => $config,
                    'sort_order' => $sortOrder,
                    'status'     => $status,
                    'source'     => $source,
                ]);
                Logger::log('admin_setting', "更新模块 admin_id={$adminId} IP={$ip} id={$id} ident={$ident} name={$name} type={$type}");
                redirect('/admin/modules.php?ok=' . urlencode('模块已更新') . '&created=' . urlencode($ident));
            } catch (\Exception $e) {
                redirect('/admin/modules.php?err=' . urlencode('保存失败: ' . $e->getMessage()));
            }
        }

        // ===== 新建：可批量（多类型各建一个默认配置的模块） =====
        $manualIdent = strtolower(trim((string)($_POST['ident'] ?? '')));
        if (!$batch && $manualIdent !== '') {
            if (!ModuleModel::isValidIdent($manualIdent)) {
                redirect('/admin/modules.php?err=' . urlencode('模块标识不合法：只能用字母开头的小写字母、数字、下划线（2-50 位）'));
            }
            if (ModuleModel::identExists($manualIdent)) {
                redirect('/admin/modules.php?err=' . urlencode("模块标识「{$manualIdent}」已被占用，请换一个"));
            }
        }

        $createdIdents = [];
        $failedLabels  = [];
        $order = $sortOrder;
        foreach ($picked as $type) {
            $config = buildModuleConfig($type, $_POST);
            // 多选批量创建时，标题与标识按各类型自动生成（避免多个模块同名同标识）
            $mName  = ($batch || $name === '') ? ModuleModel::typeLabel($type) : $name;
            $ident  = (!$batch && $manualIdent !== '') ? $manualIdent : ModuleModel::suggestIdent($mName, $type);
            try {
                $moduleModel->create([
                    'ident'      => $ident,
                    'name'       => $mName,
                    'type'       => $type,
                    'config'     => $config,
                    'sort_order' => $order,
                    'status'     => $status,
                    'source'     => '',
                ]);
                Logger::log('admin_setting', "新增模块 admin_id={$adminId} IP={$ip} ident={$ident} name={$mName} type={$type}");
                $createdIdents[] = $ident;
                $order++;
            } catch (\Exception $e) {
                $failedLabels[] = ModuleModel::typeLabel($type);
            }
        }

        if (empty($createdIdents)) {
            redirect('/admin/modules.php?err=' . urlencode('模块创建失败' . (!empty($failedLabels) ? '：' . implode('、', $failedLabels) : '')));
        }
        $okMsg = $batch
            ? '已创建 ' . count($createdIdents) . ' 个模块，复制下方调用代码放到主题模板即可显示'
            : '模块已添加，复制下面的调用代码放到主题模板即可显示';
        if (!empty($failedLabels)) {
            $okMsg .= '（' . implode('、', $failedLabels) . ' 创建失败）';
        }
        redirect('/admin/modules.php?ok=' . urlencode($okMsg) . '&created=' . urlencode(implode(',', $createdIdents)));
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && $moduleModel->delete($id)) {
            Logger::log('admin_setting', "删除模块 admin_id={$adminId} IP={$ip} id={$id}");
            redirect('/admin/modules.php?ok=' . urlencode('模块已删除'));
        }
        redirect('/admin/modules.php?err=' . urlencode('删除失败'));
    }

    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $status = (int)($_POST['status'] ?? 0) === 1 ? 1 : 0;
        if ($id > 0 && $moduleModel->setStatus($id, $status)) {
            Logger::log('admin_setting', "模块状态变更 admin_id={$adminId} IP={$ip} id={$id} status={$status}");
            redirect('/admin/modules.php?ok=' . urlencode($status === 1 ? '模块已启用' : '模块已禁用'));
        }
        redirect('/admin/modules.php?err=' . urlencode('操作失败'));
    }

    // 手动从当前主题导入模块（切换主题时也会自动导入）
    if ($action === 'import_theme') {
        $themeName = Theme::current();
        try {
            $result = ModuleModel::importFromTheme($themeName);
            Logger::log('admin_setting', "从主题导入模块 admin_id={$adminId} IP={$ip} theme={$themeName} imported={$result['imported']} skipped={$result['skipped']}");
            if ($result['imported'] > 0) {
                redirect('/admin/modules.php?ok=' . urlencode("已从主题「{$themeName}」导入 {$result['imported']} 个模块"));
            }
            if (!empty($result['errors'])) {
                redirect('/admin/modules.php?err=' . urlencode('导入出现问题：' . implode('；', array_slice($result['errors'], 0, 3))));
            }
            if (($result['total'] ?? 0) > 0) {
                redirect('/admin/modules.php?ok=' . urlencode("主题「{$themeName}」的模块已全部存在，无需导入"));
            }
            redirect('/admin/modules.php?err=' . urlencode("当前主题「{$themeName}」没有自带的 modules.json，无可导入模块"));
        } catch (\Exception $e) {
            redirect('/admin/modules.php?err=' . urlencode('导入失败: ' . $e->getMessage()));
        }
    }
}

// ========== GET：编辑态 / 列表态 ==========
$action = $_GET['action'] ?? 'list';
$editing = null;
if ($action === 'edit') {
    $editing = $moduleModel->getById((int)($_GET['id'] ?? 0));
    if (!$editing) {
        redirect('/admin/modules.php?err=' . urlencode('模块不存在'));
    }
}

adminHeader('模块管理');
if ($msg) { adminAlert($msg, $msgType); }

if ($action === 'new' || $action === 'edit'):
    $editCfg  = $editing ? ModuleModel::config($editing) : [];
    $curType  = (string)($editing['type'] ?? '');
    if ($curType === '' || !isset($typeDefs[$curType])) {
        // 新建默认选「最新收录」；编辑时若原类型已失效则保持原值（下面单独渲染卡片）
        $curType = ($editing && $curType !== '') ? $curType : 'latest_sites';
    }
    $curIdent = (string)($editing['ident'] ?? '');
    $curLimit = (int)($editCfg['limit'] ?? 10);
    $curLinks = is_array($editCfg['links'] ?? null) ? $editCfg['links'] : [];
    if (empty($curLinks)) { $curLinks = [['name' => '', 'url' => '']]; }
    $curHtml  = (string)($editCfg['html'] ?? '');
    $currentTypeMissing = !isset($typeDefs[$curType]);

    // 模块代码（HTML 模板）：站长改过就用改过的，否则显示该类型的默认模板
    $curDefaultTpl = ModuleModel::defaultTemplate($curType);
    $curTemplate   = (string)($editCfg['template'] ?? '');
    $isCustomTpl   = trim($curTemplate) !== '';
    if (!$isCustomTpl) { $curTemplate = $curDefaultTpl; }

    // 供前端切换类型时使用：每个类型的默认模板 + 可用变量
    $tplData = [];
    foreach ($typeDefs as $tk => $td) {
        $tplData[$tk] = [
            'default' => (string)($td['template'] ?? ''),
            'vars'    => ModuleModel::typeVariables($tk),
        ];
    }

    // 友链内嵌管理（与后台「友情链接」页共用同一份数据）
    $flLinks = [];
    try {
        $flLinks = (new FriendlinkModel())->getAllLinks();
    } catch (\Throwable $e) {
        $flLinks = [];
    }
?>
<style>
/* 模块类型平铺选择 */
.mt-picker { margin-bottom: 20px; }
.mt-group { margin-bottom: 16px; }
.mt-group-title { font-size: 13px; font-weight: 600; color: #495057; margin-bottom: 8px; display: flex; align-items: center; gap: 6px; }
.mt-badge { font-size: 11px; font-weight: 400; color: #7c3aed; background: #ede9fe; padding: 1px 6px; border-radius: 3px; }
.mt-group-count { margin-left: auto; font-size: 12px; font-weight: 400; color: #adb5bd; }
.mt-items { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 10px; }
/* 卡片内部用 grid 排三列（勾选框 / 图标 / 标题），描述独占第二行。
   早期版本用绝对定位放勾选框和图标，图标右边缘（52px）会压到文字起始位（38px），
   于是出现"图标和标题重叠"，所以这里统一改成 grid 流式布局。 */
.mt-item { display: grid; grid-template-columns: 18px 22px 1fr; column-gap: 7px; row-gap: 5px;
  align-items: center; padding: 11px 13px; border: 1px solid #e9ecef; border-radius: 10px;
  background: #fff; cursor: pointer; transition: .15s; min-height: 60px; }
.mt-item:hover { border-color: #c7d2fe; background: #fafbff; }
.mt-item input[type="radio"], .mt-item input[type="checkbox"] { justify-self: start; width: 16px; height: 16px; margin: 0; cursor: pointer; accent-color: #4f46e5; }
.mt-item .mt-ico { font-size: 18px; line-height: 1; text-align: center; color: #868e96; }
.mt-item-label { min-width: 0; font-size: 14px; font-weight: 600; color: #212529; line-height: 1.35;
  overflow-wrap: anywhere; }
.mt-item-desc { grid-column: 1 / -1; align-self: start; font-style: normal; font-size: 12px; color: #868e96; line-height: 1.5; }
.mt-item.on { border-color: #4f46e5; background: #f5f7ff; box-shadow: 0 0 0 2px rgba(79,70,229,.10); }
.mt-item.on .mt-ico { color: #4f46e5; }
.mt-item.on .mt-item-label { color: #4f46e5; }
.mt-plugin-form { display: none; }
.mt-plugin-form.on { display: block; }
@media (max-width: 640px) { .mt-items { grid-template-columns: 1fr; } }

/* 模块内容：代码 / 预览 双视图 */
.tpl-tabs { display: flex; gap: 6px; margin-bottom: 10px; }
.tpl-tab { display: inline-flex; align-items: center; gap: 5px; padding: 7px 14px; font-size: 13px;
  color: #495057; background: #f1f3f5; border: 1px solid #e9ecef; border-radius: 8px; cursor: pointer; }
.tpl-tab:hover { border-color: #c7d2fe; }
.tpl-tab.active { background: #4f46e5; border-color: #4f46e5; color: #fff; }
.tpl-pane { border: 1px solid #e9ecef; border-radius: 10px; padding: 12px; background: #fbfbfc; }
.tpl-bar { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; margin-top: 10px; }
.tpl-tip { font-size: 12px; color: #868e96; }
.tpl-chip { display: inline-block; margin: 0 4px 4px 0; padding: 2px 8px; font-family: Consolas, Monaco, monospace;
  font-size: 12px; color: #495057; background: #fff; border: 1px solid #dee2e6; border-radius: 12px; cursor: pointer; }
.tpl-chip:hover { border-color: #4f46e5; color: #4f46e5; }
.tpl-reset { margin-left: auto; }
.tpl-preview-head { display: flex; align-items: center; gap: 10px; margin-bottom: 10px; }
.tpl-preview { width: 100%; height: 380px; border: 1px solid #e9ecef; border-radius: 8px; background: #f5f6f8; }
@media (max-width: 640px) { .tpl-preview { height: 300px; } .tpl-reset { margin-left: 0; } }

/* 友链内嵌管理 */
.fl-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.fl-table th { text-align: left; padding: 8px 10px; color: #868e96; font-weight: 500; border-bottom: 1px solid #e9ecef; }
.fl-table td { padding: 8px 10px; border-bottom: 1px solid #f1f3f5; }
.fl-edit-row td { background: #f8f9fa; }
.fl-inline { display: flex; gap: 8px; flex-wrap: wrap; align-items: flex-end; }
.fl-inline .form-group { margin-bottom: 0; }
</style>

<div class="card">
  <div class="card-header">
    <span class="card-title"><i class="ti ti-layout-grid"></i> <?= $editing ? '编辑模块' : '新增模块' ?></span>
    <a href="/admin/modules.php" class="btn btn-sm btn-secondary"><i class="ti ti-arrow-left"></i> 返回列表</a>
  </div>
  <div style="padding:20px;">
    <?php if ($editing): ?>
    <div style="background:#f8f9fa;border:1px solid #e9ecef;border-radius:8px;padding:12px 14px;margin-bottom:18px;">
      <div style="font-size:13px;color:#495057;margin-bottom:6px;">该模块的调用代码（放到主题模板需要显示的位置）：</div>
      <div class="call-code-row" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
        <code class="call-code" style="background:#fff;border:1px solid #dee2e6;border-radius:6px;padding:8px 10px;font-size:13px;color:#c2255c;font-family:'Consolas','Monaco',monospace;"><?= Security::e(moduleCallCode($curIdent)) ?></code>
        <button type="button" class="btn btn-sm btn-secondary" onclick="copyCallCode(this)"><i class="ti ti-copy"></i> 复制代码</button>
      </div>
    </div>
    <?php endif; ?>

    <form method="POST" action="/admin/modules.php" id="moduleForm">
      <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">

      <div class="form-group">
        <label>模块类型 <span class="text-xs-dim-2">（平铺展示全部类型，点选一个；一个模块对应一种类型）</span></label>
        <div class="mt-picker" id="typePicker">
          <?php foreach ($typeGroups as $group): ?>
            <div class="mt-group">
              <div class="mt-group-title">
                <i class="ti <?= $group['source'] === '' ? 'ti-cube' : 'ti-plug' ?>"></i>
                <?= Security::e($group['label']) ?>
                <?php if ($group['source'] !== ''): ?><span class="mt-badge">插件</span><?php endif; ?>
                <span class="mt-group-count"><?= count($group['types']) ?> 个</span>
              </div>
              <div class="mt-items">
                <?php foreach ($group['types'] as $tKey => $tDef): ?>
                <label class="mt-item" data-type="<?= Security::eAttr($tKey) ?>">
                  <input type="radio" name="type" value="<?= Security::eAttr($tKey) ?>"
                         <?= ($editing && $curType === $tKey) ? 'checked' : '' ?> onchange="onTypeChange()">
                  <i class="ti <?= Security::eAttr($tDef['icon']) ?> mt-ico"></i>
                  <span class="mt-item-label"><?= Security::e($tDef['label']) ?></span>
                  <?php if ($tDef['desc'] !== ''): ?>
                  <em class="mt-item-desc"><?= Security::e($tDef['desc']) ?></em>
                  <?php endif; ?>
                </label>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endforeach; ?>

          <?php if ($currentTypeMissing): ?>
            <div class="mt-group">
              <div class="mt-group-title"><i class="ti ti-alert-triangle" style="color:#e8590c;"></i> 原类型已不可用</div>
              <div class="mt-items">
                <label class="mt-item on" data-type="<?= Security::eAttr($curType) ?>">
                  <input type="radio" name="type" value="<?= Security::eAttr($curType) ?>" checked onchange="onTypeChange()">
                  <i class="ti ti-alert-triangle mt-ico"></i>
                  <span class="mt-item-label"><?= Security::e(ModuleModel::typeLabel($curType)) ?></span>
                  <em class="mt-item-desc">提供该类型的插件当前未启用或已被删除，重新启用插件才会生效；也可改选其它类型</em>
                </label>
              </div>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <div class="form-row">
        <div class="form-group flex-1">
          <label>模块标题</label>
          <input type="text" class="form-input" name="name" id="moduleName" maxlength="100"
                 value="<?= Security::eAttr($editing['name'] ?? '') ?>" placeholder="留空则使用类型名称"
                 oninput="syncIdent()">
          <div class="form-help">显示在模块顶部的标题，留空则使用「模块类型」名称</div>
        </div>
        <div class="form-group flex-1">
          <label>模块标识 <span class="text-xs-dim-2">（主题调用用，唯一）</span></label>
          <input type="text" class="form-input font-mono" name="ident" id="moduleIdent" maxlength="50"
                 value="<?= Security::eAttr($curIdent) ?>" placeholder="如 hot_sites" oninput="markIdentTouched()">
          <div class="form-help">只允许字母开头的小写字母、数字、下划线；留空会自动根据标题生成。主题用 <code>module('标识')</code> 调用</div>
        </div>
      </div>

      <div class="form-row">
        <div class="form-group" style="width:160px;">
          <label>排序</label>
          <input type="number" class="form-input" name="sort_order" value="<?= (int)($editing['sort_order'] ?? 0) ?>">
          <div class="form-help">越小越靠前</div>
        </div>
        <div class="form-group flex-1">
          <label class="flex-center-gap-10" style="margin-top:26px;">
            <input type="checkbox" name="status" value="1" class="wh-18" <?= (!$editing || (int)$editing['status'] === 1) ? 'checked' : '' ?>>
            <span>启用该模块</span>
          </label>
        </div>
      </div>

      <!-- 数量配置（声明了 limit 的类型） -->
      <div class="form-group mt-type-block" id="row-limit">
        <label>显示数量</label>
        <input type="number" class="form-input" name="limit" min="1" max="50" style="max-width:160px;" value="<?= $curLimit ?>">
        <div class="form-help">该模块最多显示的条目数量（1-50）</div>
      </div>

      <!-- 导航栏链接配置 -->
      <div class="form-group mt-type-block" id="row-links">
        <label>导航链接</label>
        <div id="linkRows">
          <?php foreach ($curLinks as $lk): ?>
          <div class="form-row mb-8 link-row" style="align-items:center;">
            <div class="form-group flex-1">
              <input type="text" class="form-input" name="links_name[]" maxlength="50" placeholder="名称"
                     value="<?= Security::eAttr($lk['name'] ?? '') ?>">
            </div>
            <div class="form-group flex-1">
              <input type="text" class="form-input" name="links_url[]" maxlength="500" placeholder="链接，如 /submit/ 或 https://..."
                     value="<?= Security::eAttr($lk['url'] ?? '') ?>">
            </div>
            <button type="button" class="btn btn-sm btn-secondary" onclick="removeLinkRow(this)"><i class="ti ti-x"></i></button>
          </div>
          <?php endforeach; ?>
        </div>
        <button type="button" class="btn btn-sm btn-secondary" onclick="addLinkRow()"><i class="ti ti-plus"></i> 添加一行</button>
        <div class="form-help">名称与链接都填写才会显示该链接</div>
      </div>

      <!-- 自定义 HTML 配置 -->
      <div class="form-group mt-type-block" id="row-html">
        <label>自定义 HTML</label>
        <textarea class="form-textarea font-mono-sm" name="html" rows="6" placeholder="可放入公告、广告位、统计代码等 HTML 片段"><?= Security::eTextarea($curHtml) ?></textarea>
        <div class="form-help">填的是 HTML 源码，保存后原样保留（输出时做安全过滤：自动剔除危险标签与脚本）。
          想让标签在前台当文字显示，就把尖括号写成实体，如 &amp;lt;div&amp;gt;。</div>
      </div>

      <!-- 插件注册类型的自定义表单（插件通过 module_types 的 render_form 提供） -->
      <?php foreach ($typeDefs as $tKey => $tDef): ?>
        <?php if (is_callable($tDef['render_form'])): ?>
        <div class="mt-type-block mt-plugin-form" data-for="<?= Security::eAttr($tKey) ?>">
          <?php
          try {
              ($tDef['render_form'])($editCfg, $editing ?: []);
          } catch (\Throwable $e) {
              echo '<div class="form-help" style="color:#e03131;">该类型的表单加载失败：' . Security::e($e->getMessage()) . '</div>';
          }
          ?>
        </div>
        <?php endif; ?>
      <?php endforeach; ?>

      <!-- 模块内容：HTML 代码 / 编译后预览 双视图 -->
      <div class="form-group" id="row-template">
        <label>模块内容
          <span class="text-xs-dim-2">（这段代码决定模块长什么样，可以直接改；改完切到「预览」看编译后的效果）</span>
        </label>

        <div class="tpl-tabs">
          <button type="button" class="tpl-tab active" data-pane="code" onclick="switchTplTab('code')">
            <i class="ti ti-code"></i> HTML 代码
          </button>
          <button type="button" class="tpl-tab" data-pane="preview" onclick="switchTplTab('preview')">
            <i class="ti ti-eye"></i> 预览
          </button>
        </div>

        <div class="tpl-pane" id="tplPaneCode">
          <textarea class="form-textarea font-mono-sm" name="template" id="tplCode" rows="14"
                    spellcheck="false" oninput="onTplInput()"><?= Security::e($curTemplate) ?></textarea>
          <div class="tpl-bar">
            <span class="tpl-tip">可用变量（点一下插到光标处）：</span>
            <span id="tplVars"></span>
            <button type="button" class="btn btn-sm btn-secondary tpl-reset" onclick="resetTpl()">
              <i class="ti ti-arrow-back-up"></i> 恢复默认模板
            </button>
          </div>
          <div class="form-help" style="margin-top:8px;">
            语法：<code>{$title}</code> 输出变量、<code>{loop $items as $v}…{/loop}</code> 循环、
            <code>{if $items}…{else}…{/if}</code> 判断、<code>{$v_index}</code> 循环序号；
            默认自动 HTML 转义，要输出 HTML（如图标）写 <code>|raw</code>，放 href 里写 <code>|url</code>。
            <br>循环可以嵌套，循环源支持点号取子数组 —— 分类类模块用
            <code>{loop $v.sites as $s}…{/loop}</code> 输出该分类下的站点。
            <br>留着默认内容不动（或改回一模一样）就按默认模板处理，以后程序升级能自动跟上。
          </div>
        </div>

        <div class="tpl-pane" id="tplPanePreview" style="display:none;">
          <div class="tpl-preview-head">
            <button type="button" class="btn btn-sm btn-secondary" onclick="refreshPreview()">
              <i class="ti ti-refresh"></i> 刷新预览
            </button>
            <span class="tpl-tip" id="tplPreviewTip">用当前代码框里的内容和已保存的数据实时渲染</span>
          </div>
          <iframe id="tplPreview" class="tpl-preview" sandbox="" title="模块预览"></iframe>
        </div>
      </div>

      <div class="text-right">
        <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy"></i> 保存模块</button>
      </div>
    </form>
  </div>
</div>

<!-- 友链内容内嵌管理：勾选「友情链接」类型时显示，数据与后台「友情链接」页共用同一份 -->
<div class="card" id="friendlinkBox" style="display:none;">
  <div class="card-header">
    <span class="card-title"><i class="ti ti-link"></i> 友情链接内容</span>
    <a href="/admin/friendlinks.php" class="btn btn-sm btn-secondary"><i class="ti ti-external-link"></i> 打开独立管理页</a>
  </div>
  <div style="padding:20px;">
    <div class="form-help" style="margin-bottom:14px;">
      这里新增 / 编辑 / 删除的就是前台要显示的友链内容。所有友链模块共用这一份数据，
      与后台「友情链接」页看到的完全一样，在哪边改都同步。
    </div>

    <?php if (empty($flLinks)): ?>
    <div style="text-align:center;padding:24px 0;color:#868e96;">
      <i class="ti ti-link" style="font-size:32px;"></i>
      <p style="margin:8px 0 0;">还没有友情链接，用下面的表单添加第一条</p>
    </div>
    <?php else: ?>
    <div style="overflow-x:auto;">
      <table class="fl-table">
        <thead>
          <tr>
            <th style="width:60px;">排序</th>
            <th style="width:150px;">名称</th>
            <th style="min-width:200px;">链接</th>
            <th style="width:90px;">状态</th>
            <th style="width:130px;">操作</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($flLinks as $fl):
              $flId = (int)($fl['id'] ?? 0);
              $flRid = (int)($editing['id'] ?? 0);
          ?>
          <tr>
            <td><?= (int)($fl['sort_order'] ?? 0) ?></td>
            <td><?= Security::e($fl['name'] ?? '') ?></td>
            <td style="word-break:break-all;color:#6b7280;"><?= Security::e($fl['url'] ?? '') ?></td>
            <td>
              <?php if ((int)($fl['status'] ?? 0) === 1): ?>
              <span class="text-success"><i class="ti ti-circle-check"></i> 显示</span>
              <?php else: ?>
              <span class="text-muted"><i class="ti ti-circle-minus"></i> 隐藏</span>
              <?php endif; ?>
            </td>
            <td>
              <button type="button" class="btn btn-sm btn-secondary" onclick="toggleFlEdit(<?= $flId ?>)" title="编辑">
                <i class="ti ti-pencil"></i>
              </button>
              <form method="POST" action="/admin/modules.php" style="display:inline;"
                    onsubmit="return confirm('确定删除这条友情链接？');">
                <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
                <input type="hidden" name="action" value="fl_delete">
                <input type="hidden" name="fl_id" value="<?= $flId ?>">
                <input type="hidden" name="return_id" value="<?= $flRid ?>">
                <button type="submit" class="btn btn-sm btn-secondary" title="删除"><i class="ti ti-trash"></i></button>
              </form>
            </td>
          </tr>
          <tr class="fl-edit-row" id="flEdit<?= $flId ?>" style="display:none;">
            <td colspan="5">
              <form method="POST" action="/admin/modules.php">
                <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
                <input type="hidden" name="action" value="fl_save">
                <input type="hidden" name="fl_id" value="<?= $flId ?>">
                <input type="hidden" name="return_id" value="<?= $flRid ?>">
                <div class="fl-inline">
                  <div class="form-group" style="width:150px;">
                    <label>名称</label>
                    <input type="text" class="form-input" name="fl_name" maxlength="100" value="<?= Security::eAttr($fl['name'] ?? '') ?>">
                  </div>
                  <div class="form-group flex-1" style="min-width:200px;">
                    <label>链接</label>
                    <input type="text" class="form-input" name="fl_url" maxlength="500" value="<?= Security::eAttr($fl['url'] ?? '') ?>">
                  </div>
                  <div class="form-group" style="width:140px;">
                    <label>图标</label>
                    <input type="text" class="form-input" name="fl_icon" maxlength="500" placeholder="ti-link 或图片地址" value="<?= Security::eAttr($fl['icon'] ?? '') ?>">
                  </div>
                  <div class="form-group" style="width:130px;">
                    <label>CSS 类</label>
                    <input type="text" class="form-input" name="fl_css_class" maxlength="200" value="<?= Security::eAttr($fl['css_class'] ?? '') ?>">
                  </div>
                  <div class="form-group" style="width:80px;">
                    <label>排序</label>
                    <input type="number" class="form-input" name="fl_sort_order" value="<?= (int)($fl['sort_order'] ?? 0) ?>">
                  </div>
                  <div class="form-group" style="width:80px;">
                    <label class="flex-center-gap-10" style="margin-top:26px;">
                      <input type="checkbox" name="fl_status" value="1" class="wh-18" <?= (int)($fl['status'] ?? 0) === 1 ? 'checked' : '' ?>>
                      <span>显示</span>
                    </label>
                  </div>
                  <button type="submit" class="btn btn-sm btn-primary"><i class="ti ti-device-floppy"></i> 保存</button>
                </div>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>

    <div style="margin-top:18px;border-top:1px dashed #e9ecef;padding-top:16px;">
      <div style="font-size:13px;font-weight:600;color:#495057;margin-bottom:10px;">
        <i class="ti ti-plus"></i> 新增友情链接
      </div>
      <form method="POST" action="/admin/modules.php">
        <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
        <input type="hidden" name="action" value="fl_save">
        <input type="hidden" name="fl_id" value="0">
        <input type="hidden" name="return_id" value="<?= (int)($editing['id'] ?? 0) ?>">
        <div class="fl-inline">
          <div class="form-group" style="width:160px;">
            <label>名称</label>
            <input type="text" class="form-input" name="fl_name" maxlength="100" placeholder="如 百度">
          </div>
          <div class="form-group flex-1" style="min-width:200px;">
            <label>链接</label>
            <input type="text" class="form-input" name="fl_url" maxlength="500" placeholder="https://...">
          </div>
          <div class="form-group" style="width:150px;">
            <label>图标 <span class="text-xs-dim-2">（选填）</span></label>
            <input type="text" class="form-input" name="fl_icon" maxlength="500" placeholder="ti-link 或图片地址">
          </div>
          <div class="form-group" style="width:90px;">
            <label>排序</label>
            <input type="number" class="form-input" name="fl_sort_order" value="0">
          </div>
          <div class="form-group" style="width:80px;">
            <label class="flex-center-gap-10" style="margin-top:26px;">
              <input type="checkbox" name="fl_status" value="1" class="wh-18" checked>
              <span>显示</span>
            </label>
          </div>
          <button type="submit" class="btn btn-sm btn-primary"><i class="ti ti-plus"></i> 添加</button>
        </div>
      </form>
    </div>

    <div class="form-help" style="margin-top:10px;">
      改完友链后，回到上面的「预览」点一下刷新，就能看到最新效果。
    </div>
  </div>
</div>

<script>
var identTouched = <?= $curIdent !== '' ? 'true' : 'false' ?>;
var limitTypes  = <?= json_encode(array_values($limitTypes), JSON_UNESCAPED_UNICODE) ?>;
/* 模块代码相关：各类型默认模板 + 可用变量；tplTouched 表示站长是否手改过代码 */
var TPL_DATA = <?= json_encode($tplData, JSON_UNESCAPED_UNICODE) ?: '{}' ?>;
var tplLastDefault = <?= json_encode($curDefaultTpl, JSON_UNESCAPED_UNICODE) ?: '""' ?>;
var tplTouched = <?= $isCustomTpl ? 'true' : 'false' ?>;

/** 当前选中的类型（单选，最多一个） */
function checkedTypes() {
  return Array.prototype.map.call(
    document.querySelectorAll('#typePicker input[name="type"]:checked'),
    function (el) { return el.value; }
  );
}

/** 主类型（唯一选中的），用于生成标识 */
function currentType() {
  var t = checkedTypes();
  return t.length ? t[0] : '';
}

/** 两个数组是否有交集 */
function hasAny(list, arr) {
  for (var i = 0; i < list.length; i++) {
    if (arr.indexOf(list[i]) !== -1) return true;
  }
  return false;
}

/** 类型切换：高亮卡片 + 按当前类型显隐配置区块 */
function onTypeChange() {
  // 单选由 radio 原生保证（同名 radio 自动互斥），这里只负责更新界面
  var types = checkedTypes();

  document.getElementById('row-limit').style.display = hasAny(types, limitTypes) ? '' : 'none';
  document.getElementById('row-links').style.display = (types.indexOf('nav') !== -1) ? '' : 'none';
  document.getElementById('row-html').style.display  = (types.indexOf('html') !== -1) ? '' : 'none';

  document.querySelectorAll('.mt-plugin-form').forEach(function (blk) {
    blk.classList.toggle('on', types.indexOf(blk.getAttribute('data-for')) !== -1);
  });

  document.querySelectorAll('#typePicker .mt-item').forEach(function (item) {
    var rb = item.querySelector('input[name="type"]');
    item.classList.toggle('on', !!(rb && rb.checked));
  });

  // 模块代码：换了类型且站长没动过代码 → 自动换成新类型的默认模板
  var tplEl = document.getElementById('tplCode');
  if (tplEl) {
    var tplInfo = TPL_DATA[currentType()];
    if (tplInfo && (!tplTouched || tplEl.value === tplLastDefault)) {
      tplEl.value = tplInfo['default'] || '';
      tplLastDefault = tplEl.value;
      tplTouched = false;
    }
    renderTplChips();
  }

  // 友链内容管理：只有勾了「友情链接」类型才显示
  var flBox = document.getElementById('friendlinkBox');
  if (flBox) flBox.style.display = (types.indexOf('friendlink') !== -1) ? '' : 'none';

  syncIdent();
}

/** 用户手动改过标识后，不再自动覆盖 */
function markIdentTouched() { identTouched = true; }

/** 根据标题自动生成标识（仅在用户未手动填写时） */
function syncIdent() {
  if (identTouched) return;
  var nameEl  = document.getElementById('moduleName');
  var identEl = document.getElementById('moduleIdent');
  if (!nameEl || !identEl) return;
  var base = (nameEl.value || currentType() || '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
  if (base === '') { identEl.value = ''; return; }
  if (!/^[a-z]/.test(base)) base = 'm_' + base;
  identEl.value = base.substring(0, 40);
}

function addLinkRow() {
  var box = document.getElementById('linkRows');
  var row = document.createElement('div');
  row.className = 'form-row mb-8 link-row';
  row.style.alignItems = 'center';
  row.innerHTML = '<div class="form-group flex-1"><input type="text" class="form-input" name="links_name[]" maxlength="50" placeholder="名称"></div>'
    + '<div class="form-group flex-1"><input type="text" class="form-input" name="links_url[]" maxlength="500" placeholder="链接，如 /submit/ 或 https://..."></div>'
    + '<button type="button" class="btn btn-sm btn-secondary" onclick="removeLinkRow(this)"><i class="ti ti-x"></i></button>';
  box.appendChild(row);
}

function removeLinkRow(btn) {
  var rows = document.querySelectorAll('#linkRows .link-row');
  if (rows.length <= 1) {
    btn.parentNode.querySelectorAll('input').forEach(function(i) { i.value = ''; });
    return;
  }
  btn.parentNode.remove();
}

/* ===== 模块代码：可用变量提示 / 插入 / 恢复默认 / 预览 ===== */

function renderTplChips() {
  var box = document.getElementById('tplVars');
  if (!box) return;
  box.innerHTML = '';
  var info = TPL_DATA[currentType()];
  if (!info || !info.vars) return;
  info.vars.forEach(function (v) {
    var chip = document.createElement('span');
    chip.className = 'tpl-chip';
    chip.textContent = v.code;
    chip.title = (v.tip || '') + '（点击插入到光标处）';
    chip.onclick = function () { insertTpl(v.code); };
    box.appendChild(chip);
  });
}

function insertTpl(text) {
  var ta = document.getElementById('tplCode');
  if (!ta) return;
  var s = ta.selectionStart, e = ta.selectionEnd;
  ta.value = ta.value.slice(0, s) + text + ta.value.slice(e);
  ta.focus();
  ta.selectionStart = ta.selectionEnd = s + text.length;
  tplTouched = true;
}

function onTplInput() { tplTouched = true; }

function resetTpl() {
  var info = TPL_DATA[currentType()];
  var ta = document.getElementById('tplCode');
  if (!info || !ta) return;
  if (!confirm('恢复成该类型的默认模板？代码框里当前的改动会丢失。')) return;
  ta.value = info['default'] || '';
  tplLastDefault = ta.value;
  tplTouched = false;
}

function switchTplTab(which) {
  document.querySelectorAll('.tpl-tab').forEach(function (b) {
    b.classList.toggle('active', b.getAttribute('data-pane') === which);
  });
  var code = document.getElementById('tplPaneCode');
  var prev = document.getElementById('tplPanePreview');
  if (code) code.style.display = (which === 'code') ? '' : 'none';
  if (prev) prev.style.display = (which === 'preview') ? '' : 'none';
  if (which === 'preview') refreshPreview();
}

function refreshPreview() {
  var iframe = document.getElementById('tplPreview');
  var form   = document.getElementById('moduleForm');
  var tip    = document.getElementById('tplPreviewTip');
  if (!iframe || !form) return;
  if (tip) tip.textContent = '正在渲染…';
  var fd = new FormData(form);
  fd.set('action', 'preview');
  fetch('/admin/modules.php', { method: 'POST', body: fd, credentials: 'same-origin' })
    .then(function (r) { return r.text(); })
    .then(function (html) {
      iframe.srcdoc = html;
      if (tip) tip.textContent = '用当前代码框里的内容和已保存的数据实时渲染';
    })
    .catch(function () {
      if (tip) tip.textContent = '预览失败：请检查网络或重新登录后台';
    });
}

/* ===== 友链内嵌管理：展开 / 收起某一条的编辑表单 ===== */
function toggleFlEdit(id) {
  var row = document.getElementById('flEdit' + id);
  if (!row) return;
  row.style.display = (row.style.display === 'table-row') ? 'none' : 'table-row';
}

function copyCallCode(btn) {
  var row = (btn && btn.closest) ? btn.closest('.call-code-row') : null;
  var el = row ? row.querySelector('.call-code') : document.querySelector('.call-code');
  if (!el) return;
  copyText(el.innerText || el.textContent, btn);
}

function copyText(text, btn) {
  var done = function() {
    var orig = btn.innerHTML;
    btn.innerHTML = '<i class="ti ti-check"></i> 已复制';
    setTimeout(function() { btn.innerHTML = orig; }, 2000);
  };
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(text).then(done);
  } else {
    var ta = document.createElement('textarea');
    ta.value = text;
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); } catch (e) {}
    document.body.removeChild(ta);
    done();
  }
}

onTypeChange();
</script>

<?php else:
    $all = $moduleModel->getAll();
    $currentTheme = Theme::current();
    $themeHasModules = is_file(ModuleModel::themeModulesFile($currentTheme));
?>
<?php if (!empty($createdIdents)): ?>
<div class="card" style="border:1px solid #b197fc;background:#f8f5ff;">
  <div class="card-header" style="border-bottom:1px solid #e5dbff;">
    <span class="card-title">
      <i class="ti ti-code"></i>
      <?= count($createdIdents) > 1 ? '已创建 ' . count($createdIdents) . ' 个模块，把对应代码放到主题模板里即可显示' : '模块已就绪，把下面这行代码放到主题模板里即可显示' ?>
    </span>
  </div>
  <div style="padding:18px 20px;">
    <?php foreach ($createdIdents as $ci): ?>
    <div class="call-code-row" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px;">
      <code class="call-code" style="background:#fff;border:1px solid #d0bfff;border-radius:6px;padding:10px 12px;font-size:14px;color:#c2255c;font-family:'Consolas','Monaco',monospace;"><?= Security::e(moduleCallCode($ci)) ?></code>
      <button type="button" class="btn btn-sm btn-primary" onclick="copyCallCode(this)"><i class="ti ti-copy"></i> 复制代码</button>
    </div>
    <?php endforeach; ?>
    <a href="/admin/modules.php" class="btn btn-sm btn-secondary">知道了</a>
    <div class="form-help" style="margin-top:10px;">
      例：想放在首页侧边栏，就在 <code>templates/你的主题/index.php</code> 的侧边栏位置写这一行。
      模块未启用或标识不存在时不会输出任何内容，可以放心放置。
    </div>
  </div>
</div>
<?php endif; ?>

<style>
/* 模块列表（紧凑列表式：一行一个模块，不再用高卡片） */
.mod-list { display: flex; flex-direction: column; gap: 10px; }
.mod-row { display: flex; align-items: center; gap: 14px; padding: 12px 16px; background: #fff;
  border: 1px solid #e9ecef; border-radius: 10px; transition: .15s; flex-wrap: wrap; }
.mod-row:hover { border-color: #c7d2fe; box-shadow: 0 2px 10px rgba(79,70,229,.06); }
.mod-row.is-off { background: #fbfbfc; }
.mod-row.is-off .mod-name { color: #adb5bd; }
.mod-row.is-off .mod-ico { background: #f1f3f5; color: #b6bcc4; }

.mod-ico { flex: 0 0 auto; width: 36px; height: 36px; display: inline-flex; align-items: center;
  justify-content: center; font-size: 18px; color: #4f46e5; background: #eef0ff; border-radius: 9px; }
.mod-info { flex: 1 1 240px; min-width: 0; }
.mod-name { font-size: 14px; font-weight: 600; color: #212529; line-height: 1.45;
  display: flex; align-items: center; gap: 8px; flex-wrap: wrap; overflow-wrap: anywhere; }
.mod-meta { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; margin-top: 5px;
  font-size: 12px; color: #868e96; line-height: 1.6; }
.mod-meta code { font-size: 11.5px; color: #495057; background: #f1f3f5; border-radius: 4px; padding: 1px 6px; }
.mod-tag { font-size: 11px; color: #495057; background: #f1f3f5; border-radius: 4px; padding: 2px 7px; }
.mod-tag-accent { color: #7c3aed; background: #ede9fe; }
.mod-tag-warn { color: #e8590c; background: #fff4e6; }
.mod-warn-text { color: #e8590c; }

.mod-pill { display: inline-flex; align-items: center; gap: 4px; font-size: 11px; font-weight: 500;
  padding: 2px 9px; border-radius: 999px; white-space: nowrap; }
.mod-pill.on { color: #0f7b3f; background: #e6f7ee; }
.mod-pill.off { color: #868e96; background: #f1f3f5; }

.mod-callcell { flex: 1 1 260px; min-width: 0; display: flex; align-items: center; gap: 6px; }
.mod-callcell .call-code { flex: 1 1 auto; min-width: 0; font-size: 12px; color: #c2255c;
  background: #f8f9fa; border: 1px solid #e9ecef; border-radius: 6px; padding: 6px 9px;
  overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.mod-call-empty { font-size: 12px; color: #e8590c; }

.mod-actions { flex: 0 0 auto; display: flex; align-items: center; gap: 6px; }
.mod-actions form { display: inline; }

@media (max-width: 860px) {
  .mod-row { gap: 10px; }
  .mod-info { flex-basis: calc(100% - 46px); }
  .mod-callcell { flex-basis: 100%; }
  .mod-actions { flex-basis: 100%; justify-content: flex-end; }
}
</style>

<div class="card">
  <div class="card-header">
    <span class="card-title"><i class="ti ti-layout-grid"></i> 模块列表</span>
    <div class="flex-center-gap-10">
      <?php if ($themeHasModules): ?>
      <form method="POST" action="/admin/modules.php" style="display:inline;">
        <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
        <input type="hidden" name="action" value="import_theme">
        <button type="submit" class="btn btn-sm btn-secondary"><i class="ti ti-download"></i> 导入当前主题的模块</button>
      </form>
      <?php endif; ?>
      <a href="/admin/modules.php?action=new" class="btn btn-sm btn-primary"><i class="ti ti-plus"></i> 新增模块</a>
    </div>
  </div>
  <div style="padding:20px;">
    <div class="form-help" style="margin-bottom:14px;">
      模块是核心自带的展示能力：在这里创建好模块，拿到<strong>调用代码</strong>，放到主题模板需要显示的位置即可。
      模块不会自动插进主题，所以换主题、升级主题都不会和你的配置打架。
      <br>点模块的<strong>编辑</strong>可以改它的 <strong>HTML 代码</strong>（有「代码 / 预览」两个视图，预览就是编译后的真实效果），改坏了能一键恢复默认。
      <?php if ($themeHasModules): ?>
      <br>当前主题「<?= Security::e($currentTheme) ?>」自带模块声明，切换主题时会自动导入（已存在的标识会跳过，不会覆盖你的修改）。
      <?php endif; ?>
    </div>

    <?php if (empty($all)): ?>
    <div style="text-align:center;padding:40px 0;color:#868e96;">
      <i class="ti ti-layout-grid" style="font-size:40px;"></i>
      <p>还没有任何模块，点击右上角「新增模块」创建第一个</p>
    </div>
    <?php else: ?>
      <div class="mod-list">
        <?php foreach ($all as $m):
            $mIdent  = (string)($m['ident'] ?? '');
            $mType   = (string)($m['type'] ?? '');
            $typeOk  = isset($typeDefs[$mType]);
            $mOn     = (int)$m['status'] === 1;
            $mCustom = trim((string)(ModuleModel::config($m)['template'] ?? '')) !== '';
            $mIco    = $typeOk ? (string)($typeDefs[$mType]['icon'] ?? 'ti-cube') : 'ti-alert-triangle';
        ?>
        <div class="mod-row<?= $mOn ? '' : ' is-off' ?>">
          <i class="ti <?= Security::eAttr($mIco) ?> mod-ico"></i>

          <div class="mod-info">
            <div class="mod-name">
              <span title="<?= Security::eAttr($m['name'] ?? '') ?>"><?= Security::e($m['name'] ?? '') ?></span>
              <span class="mod-pill <?= $mOn ? 'on' : 'off' ?>"><i class="ti <?= $mOn ? 'ti-circle-check' : 'ti-circle-minus' ?>"></i><?= $mOn ? '启用' : '禁用' ?></span>
            </div>
            <div class="mod-meta">
              <?php if ($mIdent !== ''): ?><code><?= Security::e($mIdent) ?></code><?php else: ?><span class="mod-warn-text">未设置标识</span><?php endif; ?>
              <span class="mod-tag"><?= Security::e(ModuleModel::typeLabel($mType)) ?></span>
              <?php if (!$typeOk): ?>
              <span class="mod-tag mod-tag-warn">类型不可用（插件未启用）</span>
              <?php elseif ($mCustom): ?>
              <span class="mod-tag mod-tag-accent">已改代码</span>
              <?php endif; ?>
              <span>排序 <?= (int)$m['sort_order'] ?></span>
              <?php if ((string)($m['source'] ?? '') !== ''): ?><span>来自主题 <?= Security::e($m['source']) ?></span><?php endif; ?>
            </div>
          </div>

          <div class="mod-callcell call-code-row">
            <?php if ($mIdent !== ''): ?>
            <code class="call-code"><?= Security::e(moduleCallCode($mIdent)) ?></code>
            <button type="button" class="btn btn-sm btn-secondary" onclick="copyCallCode(this)" title="复制调用代码"><i class="ti ti-copy"></i></button>
            <?php else: ?>
            <span class="mod-call-empty">设置「模块标识」后才会生成调用代码</span>
            <?php endif; ?>
          </div>

          <div class="mod-actions">
            <a href="/admin/modules.php?action=edit&id=<?= (int)$m['id'] ?>" class="btn btn-sm btn-secondary"><i class="ti ti-pencil"></i> 编辑</a>
            <?php if ($mType === 'friendlink'): ?>
            <a href="/admin/friendlinks.php" class="btn btn-sm btn-secondary" title="批量管理友情链接内容"><i class="ti ti-link"></i> 友链内容</a>
            <?php endif; ?>
            <form method="POST" action="/admin/modules.php">
              <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
              <input type="hidden" name="action" value="toggle">
              <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
              <input type="hidden" name="status" value="<?= $mOn ? 0 : 1 ?>">
              <button type="submit" class="btn btn-sm btn-secondary" title="<?= $mOn ? '禁用后前台不再输出' : '重新启用' ?>">
                <i class="ti ti-power"></i> <?= $mOn ? '停用' : '启用' ?>
              </button>
            </form>
            <form method="POST" action="/admin/modules.php" onsubmit="return confirm('确定删除该模块？');">
              <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
              <button type="submit" class="btn btn-sm btn-secondary" title="删除模块"><i class="ti ti-trash"></i></button>
            </form>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <div class="alert" style="background:#f8f9fa;border:1px solid #e9ecef;padding:12px 14px;border-radius:6px;margin-top:16px;">
      <h4 style="margin:0 0 8px 0;font-size:14px;"><i class="ti ti-help-circle"></i> 主题开发者：让主题自带默认模块</h4>
      <ul style="margin:0;padding-left:20px;font-size:13px;color:#495057;line-height:1.9;">
        <li>在主题目录放一个 <code>modules.json</code>，站长切换该主题时会自动把里面的模块导入到本页。</li>
        <li>导入按 <code>ident</code> 判断：数据库里已有同名标识就跳过，<strong>不会覆盖站长改过的配置</strong>。</li>
        <li>主题模板里直接写 <code>&lt;?php module('标识'); ?&gt;</code> 即可输出对应模块。</li>
        <li>示例文件：<code>templates/default/modules.json.example</code>（详见开发文档主题开发章节）。</li>
      </ul>
    </div>

    <div class="alert" style="background:#f8f9fa;border:1px solid #e9ecef;padding:12px 14px;border-radius:6px;margin-top:12px;">
      <h4 style="margin:0 0 8px 0;font-size:14px;"><i class="ti ti-plug"></i> 插件开发者：注册自己的模块类型</h4>
      <ul style="margin:0;padding-left:20px;font-size:13px;color:#495057;line-height:1.9;">
        <li>在插件 include.php 用 <code>Plugin::addFilter('module_types', ...)</code> 追加类型，带上 <code>label / source / render</code>；</li>
        <li>注册后本页类型平铺区会自动出现该类型并标注来源插件，站长勾选即可，调用方式与内置类型完全一致；</li>
        <li>需要配置项可再加 <code>render_form</code>（输出表单）与 <code>collect</code>（收集 POST 成 config 数组）。</li>
      </ul>
    </div>
  </div>
</div>

<script>
function copyCallCode(btn) {
  var row = (btn && btn.closest) ? btn.closest('.call-code-row') : null;
  var el = row ? row.querySelector('.call-code') : document.querySelector('.call-code');
  if (!el) return;
  copyText(el.innerText || el.textContent, btn);
}
function copyText(text, btn) {
  var done = function() {
    var orig = btn.innerHTML;
    btn.innerHTML = '<i class="ti ti-check"></i> 已复制';
    setTimeout(function() { btn.innerHTML = orig; }, 2000);
  };
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(text).then(done);
  } else {
    var ta = document.createElement('textarea');
    ta.value = text;
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); } catch (e) {}
    document.body.removeChild(ta);
    done();
  }
}
</script>
<?php
endif;
adminFooter();
