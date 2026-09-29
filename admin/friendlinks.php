<?php
/**
 * 友情链接管理（核心自带功能）
 *
 * 说明：友情链接自 v2 起并入核心程序自带功能，不再是插件。
 * 这里负责友链的增删改查（数据表 friendlinks，读写走 core/FriendlinkModel.php）；
 * 前台展示由「模块管理」里的 friendlink 类型模块负责，主题调用 module('标识') 显示。
 */

require_once __DIR__ . '/bootstrap.php';
$currentPage = 'friendlinks';

$model = new FriendlinkModel();

// ========== 消息提示 ==========
$msg = '';
$msgType = 'success';
if (isset($_GET['ok'])) {
    $msg = Security::cleanString($_GET['ok']);
} elseif (isset($_GET['err'])) {
    $msg = Security::cleanString($_GET['err']);
    $msgType = 'error';
}

// ========== POST 处理 ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        redirect('/admin/friendlinks.php?err=' . urlencode('CSRF验证失败'));
    }

    $action  = $_POST['action'] ?? '';
    $adminId = $_SESSION['admin_id'] ?? '?';
    $ip      = Security::getClientIP();

    if ($action === 'save') {
        $id   = (int)($_POST['id'] ?? 0);
        $name = Security::cleanString($_POST['name'] ?? '', 100);
        $url  = Security::cleanString($_POST['url'] ?? '', 500);

        if ($name === '' || $url === '') {
            redirect('/admin/friendlinks.php?err=' . urlencode('友链名称与链接都不能为空'));
        }
        if (!preg_match('#^(https?:)?/#i', $url)) {
            $url = 'https://' . $url;
        }

        $data = [
            'name'       => $name,
            'url'        => $url,
            'icon'       => Security::cleanString($_POST['icon'] ?? '', 500),
            'css_class'  => Security::cleanString($_POST['css_class'] ?? '', 200),
            'sort_order' => (int)($_POST['sort_order'] ?? 0),
            'status'     => isset($_POST['status']) ? 1 : 0,
        ];

        try {
            if ($id > 0) {
                $model->update($id, $data);
                Logger::log('admin_setting', "更新友链 admin_id={$adminId} IP={$ip} id={$id} name={$name}");
                redirect('/admin/friendlinks.php?ok=' . urlencode('友链已更新'));
            }
            $newId = $model->create($data);
            Logger::log('admin_setting', "新增友链 admin_id={$adminId} IP={$ip} id={$newId} name={$name}");
            redirect('/admin/friendlinks.php?ok=' . urlencode('友链已添加'));
        } catch (\Exception $e) {
            redirect('/admin/friendlinks.php?err=' . urlencode('保存失败: ' . $e->getMessage()));
        }
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && $model->delete($id)) {
            Logger::log('admin_setting', "删除友链 admin_id={$adminId} IP={$ip} id={$id}");
            redirect('/admin/friendlinks.php?ok=' . urlencode('友链已删除'));
        }
        redirect('/admin/friendlinks.php?err=' . urlencode('删除失败'));
    }

    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $status = (int)($_POST['status'] ?? 0) === 1 ? 1 : 0;
        if ($id > 0 && $model->setStatus($id, $status)) {
            Logger::log('admin_setting', "友链状态变更 admin_id={$adminId} IP={$ip} id={$id} status={$status}");
            redirect('/admin/friendlinks.php?ok=' . urlencode($status === 1 ? '友链已显示' : '友链已隐藏'));
        }
        redirect('/admin/friendlinks.php?err=' . urlencode('操作失败'));
    }
}

// ========== GET：编辑态 / 列表态 ==========
$action  = $_GET['action'] ?? 'list';
$editing = null;
if ($action === 'edit') {
    $editing = $model->getById((int)($_GET['id'] ?? 0));
    if (!$editing) {
        redirect('/admin/friendlinks.php?err=' . urlencode('友链不存在'));
    }
}

// 已配置的友链展示模块（提示站长前台通过哪个标识调用）
$displayModules = [];
try {
    foreach ((new ModuleModel())->getAll() as $m) {
        if (($m['type'] ?? '') === 'friendlink') {
            $displayModules[] = $m;
        }
    }
} catch (\Throwable $e) {
    $displayModules = [];
}

adminHeader('友情链接');
if ($msg) { adminAlert($msg, $msgType); }

if ($action === 'new' || $action === 'edit'):
    $cur = $editing ?: ['name' => '', 'url' => '', 'icon' => '', 'css_class' => '', 'sort_order' => 0, 'status' => 1];
?>
<div class="card">
  <div class="card-header">
    <span class="card-title"><i class="ti ti-link"></i> <?= $editing ? '编辑友链' : '新增友链' ?></span>
    <a href="/admin/friendlinks.php" class="btn btn-sm btn-secondary"><i class="ti ti-arrow-left"></i> 返回列表</a>
  </div>
  <div style="padding:20px;">
    <form method="POST" action="/admin/friendlinks.php">
      <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">

      <div class="form-row">
        <div class="form-group flex-1">
          <label>友链名称</label>
          <input type="text" class="form-input" name="name" maxlength="100" required
                 value="<?= Security::eAttr($cur['name'] ?? '') ?>" placeholder="如：某某导航">
        </div>
        <div class="form-group flex-1">
          <label>友链链接</label>
          <input type="text" class="form-input" name="url" maxlength="500" required
                 value="<?= Security::eAttr($cur['url'] ?? '') ?>" placeholder="如：https://example.com">
          <div class="form-help">不写协议时自动补 https://</div>
        </div>
      </div>

      <div class="form-row">
        <div class="form-group flex-1">
          <label>图标 <span class="text-xs-dim-2">（可选）</span></label>
          <input type="text" class="form-input" name="icon" maxlength="500"
                 value="<?= Security::eAttr($cur['icon'] ?? '') ?>" placeholder="图片URL 或 Tabler 图标名（如 ti-home）">
          <div class="form-help">填图标名（如 <code>ti-home</code>）或图片地址；留空则不显示图标</div>
        </div>
        <div class="form-group" style="width:160px;">
          <label>排序</label>
          <input type="number" class="form-input" name="sort_order" value="<?= (int)($cur['sort_order'] ?? 0) ?>">
          <div class="form-help">越小越靠前</div>
        </div>
      </div>

      <div class="form-group">
        <label>自定义 CSS 类名 <span class="text-xs-dim-2">（可选，兼容旧主题）</span></label>
        <input type="text" class="form-input" name="css_class" maxlength="200"
               value="<?= Security::eAttr($cur['css_class'] ?? '') ?>" placeholder="填写则输出到该友链的 class 属性，不填则不输出">
      </div>

      <div class="form-group">
        <label class="flex-center-gap-10">
          <input type="checkbox" name="status" value="1" class="wh-18" <?= (!$editing || (int)$cur['status'] === 1) ? 'checked' : '' ?>>
          <span>显示该友链</span>
        </label>
      </div>

      <div class="text-right">
        <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy"></i> 保存友链</button>
      </div>
    </form>
  </div>
</div>

<?php else:
    $links = $model->getAllLinks();
?>
<div class="card">
  <div class="card-header">
    <span class="card-title"><i class="ti ti-link"></i> 友情链接（共 <?= count($links) ?> 条）</span>
    <a href="/admin/friendlinks.php?action=new" class="btn btn-sm btn-primary"><i class="ti ti-plus"></i> 新增友链</a>
  </div>
  <div style="padding:20px;">

    <?php if (empty($displayModules)): ?>
    <div class="alert" style="background:#fff8e6;border:1px solid #ffe0a3;padding:12px 14px;border-radius:6px;margin-bottom:16px;">
      <strong><i class="ti ti-alert-triangle"></i> 还没有展示友链的模块</strong>
      <div style="margin-top:6px;font-size:13px;line-height:1.8;">
        友链只是在后台存着，前台要显示需要建一个「友情链接」模块：到
        <a href="/admin/modules.php?action=new">模块管理 → 新增模块</a>，类型选「友情链接」，
        然后把生成的调用代码 <code>&lt;?php module('标识'); ?&gt;</code> 放到主题模板里。
      </div>
    </div>
    <?php else: ?>
    <div class="form-help" style="margin-bottom:14px;">
      前台展示该列表的模块：
      <?php foreach ($displayModules as $d): ?>
        <code><?= Security::e("<?php module('" . ($d['ident'] ?? '') . "'); ?>") ?></code>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if (empty($links)): ?>
    <div style="text-align:center;padding:40px 0;color:#868e96;">
      <i class="ti ti-link" style="font-size:40px;"></i>
      <p>还没有友链，点击右上角「新增友链」添加第一条</p>
    </div>
    <?php else: ?>
      <div style="overflow-x:auto;">
      <table class="table" style="width:100%;">
        <thead>
          <tr>
            <th style="width:60px;">排序</th>
            <th>名称</th>
            <th>链接</th>
            <th style="width:80px;">图标</th>
            <th style="width:80px;">状态</th>
            <th style="width:150px;">操作</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($links as $l): ?>
          <tr>
            <td><?= (int)$l['sort_order'] ?></td>
            <td><?= Security::e($l['name'] ?? '') ?></td>
            <td>
              <a href="<?= Security::eAttr($l['url'] ?? '') ?>" target="_blank" rel="noopener">
                <?= Security::e(mb_strimwidth((string)($l['url'] ?? ''), 0, 60, '…')) ?>
              </a>
            </td>
            <td><?= trim((string)($l['icon'] ?? '')) !== '' ? '<i class="ti ti-check text-success"></i>' : '<span class="text-muted">—</span>' ?></td>
            <td>
              <?php if ((int)$l['status'] === 1): ?>
              <span class="text-success"><i class="ti ti-circle-check"></i> 显示</span>
              <?php else: ?>
              <span class="text-muted"><i class="ti ti-circle-minus"></i> 隐藏</span>
              <?php endif; ?>
            </td>
            <td class="actions">
              <a href="/admin/friendlinks.php?action=edit&id=<?= (int)$l['id'] ?>" class="btn btn-sm btn-secondary"><i class="ti ti-pencil"></i></a>
              <form method="POST" action="/admin/friendlinks.php" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
                <input type="hidden" name="action" value="toggle">
                <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
                <input type="hidden" name="status" value="<?= (int)$l['status'] === 1 ? 0 : 1 ?>">
                <button type="submit" class="btn btn-sm btn-secondary" title="<?= (int)$l['status'] === 1 ? '隐藏' : '显示' ?>">
                  <i class="ti ti-eye<?= (int)$l['status'] === 1 ? '-off' : '' ?>"></i>
                </button>
              </form>
              <form method="POST" action="/admin/friendlinks.php" style="display:inline;" onsubmit="return confirm('确定删除该友链？');">
                <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
                <button type="submit" class="btn btn-sm btn-secondary"><i class="ti ti-trash"></i></button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>

    <div class="form-help" style="margin-top:16px;">
      友情链接是核心自带功能（数据表 <code>friendlinks</code>），不再依赖插件；前台展示由模块系统负责。
    </div>
  </div>
</div>
<?php
endif;
adminFooter();
