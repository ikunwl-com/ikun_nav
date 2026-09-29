<?php
/**
 * 提交网站收录插件 - 后台管理页（设置 + 管理一体化）
 *
 * 由 /admin/plugin.php?p=submit 分发进入（分发器已校验插件启用并输出后台头尾）。
 *
 * 统一约定（内置插件）：插件设置与管理全部放在本文件；
 * include.php 只负责函数/类定义与前台钩子注册，不再有 main.php 设置 Tab。
 * 表单 POST 到本页自身（action=save_settings），保存逻辑完全归属插件，程序核心不含插件逻辑。
 */

if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Direct access denied');
}

// ========== 消息提示（GET ok/err 或 POST 处理结果） ==========
$msg = '';
$msgType = 'success';
if (isset($_GET['ok'])) {
    $msg = Security::cleanString($_GET['ok']);
} elseif (isset($_GET['err'])) {
    $msg = Security::cleanString($_GET['err']);
    $msgType = 'error';
}

// ========== POST：保存提交收录设置 ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        redirect('/admin/plugin.php?p=submit&err=' . urlencode('CSRF验证失败'));
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'save_settings') {
        try {
            // 统一写入插件配置键（plugin_submit_*，读取端一致）
            Plugin::setConfig('submit', 'enable_submit',      isset($_POST['plugin_submit_enable']) ? '1' : '0');
            Plugin::setConfig('submit', 'need_review',        isset($_POST['plugin_submit_need_review']) ? '1' : '0');
            Plugin::setConfig('submit', 'show_weight',        isset($_POST['plugin_submit_show_weight']) ? '1' : '0');
            Plugin::setConfig('submit', 'default_category',   (string)max(0, Security::int($_POST['plugin_submit_default_category'] ?? 0)));
            Plugin::setConfig('submit', 'require_category',   isset($_POST['plugin_submit_require_category']) ? '1' : '0');
            Plugin::setConfig('submit', 'rate_limit',         (string)max(0, Security::int($_POST['plugin_submit_rate_limit'] ?? 5)));
            Plugin::setConfig('submit', 'tdk_rate_limit',     (string)max(0, Security::int($_POST['plugin_submit_tdk_rate_limit'] ?? 10)));
            Plugin::setConfig('submit', 'rules',              Security::normalizeHtml($_POST['plugin_submit_rules'] ?? '', 20000));

            // 收录分类白名单（逗号分隔的ID）
            $categoryIds = [];
            if (!empty($_POST['plugin_submit_category_ids']) && is_array($_POST['plugin_submit_category_ids'])) {
                foreach ($_POST['plugin_submit_category_ids'] as $cid) {
                    $cid = (int)$cid;
                    if ($cid > 0) $categoryIds[] = $cid;
                }
            }
            Plugin::setConfig('submit', 'category_ids', implode(',', $categoryIds));

            if (class_exists('Logger')) {
                Logger::log('admin_setting', "修改提交收录设置 admin_id=" . (isset($_SESSION['admin_id']) ? $_SESSION['admin_id'] : '?') . " IP=" . Security::getClientIP());
            }
            redirect('/admin/plugin.php?p=submit&ok=' . urlencode('提交收录设置已保存'));
        } catch (\Exception $e) {
            redirect('/admin/plugin.php?p=submit&err=' . urlencode('保存失败: ' . $e->getMessage()));
        }
    }
}

// ========== GET：渲染管理页（设置表单） ==========
$rules = Plugin::config('submit', 'rules', '');
$needReview = Plugin::config('submit', 'need_review', '1') === '1';
$enableSubmit = Plugin::config('submit', 'enable_submit', '1') === '1';
$showWeight = Plugin::config('submit', 'show_weight', '1') === '1';
$intervalMin = (int) Plugin::config('submit', 'rate_limit', 5);
$tdkRateLimit = (int) Plugin::config('submit', 'tdk_rate_limit', 10);
$defaultCategory = (int) Plugin::config('submit', 'default_category', 0);
$requireCategory = Plugin::config('submit', 'require_category', '1') === '1';

// 获取当前设置的收录分类ID列表
$categoryIdsStr = Plugin::config('submit', 'category_ids', '');
$categoryIds = [];
if ($categoryIdsStr) {
    foreach (explode(',', $categoryIdsStr) as $cid) {
        $cid = (int)trim($cid);
        if ($cid > 0) $categoryIds[] = $cid;
    }
}

// 获取导航分类列表
$catModel = new CategoryModel();
$navCategories = $catModel->getAll();

if ($msg) { adminAlert($msg, $msgType); }
?>
<div class="card">
  <div class="card-header"><span class="card-title"><i class="ti ti-plus"></i> 提交收录设置</span></div>
  <div style="padding:20px;">
    <form method="POST" action="/admin/plugin.php?p=submit">
      <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
      <input type="hidden" name="action" value="save_settings">

      <div class="form-group">
        <label class="flex-center-gap-10">
          <input type="checkbox" name="plugin_submit_enable" value="1" <?= $enableSubmit ? 'checked' : '' ?> class="wh-18">
          <span>允许用户提交站点</span>
        </label>
      </div>

      <div class="form-group">
        <label class="flex-center-gap-10">
          <input type="checkbox" name="plugin_submit_need_review" value="1" <?= $needReview ? 'checked' : '' ?> class="wh-18">
          <span>提交后需要审核</span>
        </label>
        <div class="form-help">开启后用户提交的站点需要管理员审核通过才会显示；关闭则直接发布</div>
      </div>

      <div class="form-group">
        <label class="flex-center-gap-10">
          <input type="checkbox" name="plugin_submit_show_weight" value="1" <?= $showWeight ? 'checked' : '' ?> class="wh-18">
          <span>前台显示站点权重</span>
        </label>
      </div>

      <!-- 收录分类设置 -->
      <div class="form-group">
        <label>收录分类</label>
        <div class="form-help" style="margin-bottom:12px;">
          勾选哪些导航分类用于收录站点。前台提交表单、后台管理将只显示这些分类。
        </div>
        <div class="category-checkbox-group" style="display:grid;grid-template-columns:repeat(auto-fill, minmax(180px, 1fr));gap:10px;margin-top:8px;">
          <?php foreach ($navCategories as $cat): ?>
          <label class="category-checkbox-item" style="display:flex;align-items:center;gap:8px;padding:10px 12px;background:#f8f9fa;border:1px solid #e9ecef;border-radius:8px;cursor:pointer;transition:all .2s;">
            <input type="checkbox" name="plugin_submit_category_ids[]" value="<?= (int)$cat['id'] ?>" <?= in_array((int)$cat['id'], $categoryIds) ? 'checked' : '' ?> style="width:16px;height:16px;cursor:pointer;">
            <span style="flex:1;"><?= Security::e($cat['name']) ?></span>
            <span style="color:#999;font-size:12px;">(<?= (int)$cat['site_count'] ?>)</span>
          </label>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="form-group">
        <label>默认提交分类</label>
        <select class="form-input" name="plugin_submit_default_category">
          <option value="0" <?= $defaultCategory === 0 ? 'selected' : '' ?>>不指定（用户自由选择）</option>
          <?php foreach ($navCategories as $cat): ?>
          <?php if (empty($categoryIds) || in_array((int)$cat['id'], $categoryIds)): ?>
          <option value="<?= (int)$cat['id'] ?>" <?= $defaultCategory === (int)$cat['id'] ? 'selected' : '' ?>>
            <?= Security::e($cat['name']) ?>（<?= (int)$cat['site_count'] ?> 站）
          </option>
          <?php endif; ?>
          <?php endforeach; ?>
        </select>
        <div class="form-help">在已勾选的收录分类中设置默认分类，前台提交表单自动选中</div>
      </div>

      <div class="form-group">
        <label class="flex-center-gap-10">
          <input type="checkbox" name="plugin_submit_require_category" value="1" <?= $requireCategory ? 'checked' : '' ?> class="wh-18">
          <span>强制要求选择分类</span>
        </label>
        <div class="form-help">开启后用户提交站点必须选择分类，关闭则分类为可选</div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label>提交站点频率限制（每X分钟1次）</label>
          <input type="number" class="form-input" name="plugin_submit_rate_limit" value="<?= $intervalMin ?>" min="0" max="1440">
          <div class="form-help">每个IP每 X 分钟最多提交 1 次：填 1 = 每1分钟1次，填 10 = 每10分钟1次，0=不限制</div>
        </div>
        <div class="form-group">
          <label>TDK获取频率限制（次/分钟）</label>
          <input type="number" class="form-input" name="plugin_submit_tdk_rate_limit" value="<?= $tdkRateLimit ?>" min="0" max="200">
          <div class="form-help">每个IP每分钟最多获取TDK次数，0=不限制</div>
        </div>
      </div>

      <div class="form-group">
        <label>收录规则（支持 HTML）</label>
        <textarea name="plugin_submit_rules" class="form-textarea font-mono-sm" rows="10" placeholder="在此填写提交页的收录规则，直接写 HTML 标签即可，例如 &lt;ol&gt;&lt;li&gt;...&lt;/li&gt;&lt;/ol&gt;"><?= Security::eTextarea($rules) ?></textarea>
        <div class="form-help">
          显示在提交页表单上方。可直接使用 &lt;ol&gt;、&lt;ul&gt;、&lt;a&gt; 等 HTML 标签，留空则显示默认规则。<br>
          这里填写的是<b>原始 HTML 源码</b>，保存后<b>原样保留</b>（写什么，文本框里就是什么）。<br>
          想让某个标签在前台<b>当文字显示</b>（例如展示友链代码），把尖括号写成实体即可 ——
          写成 &amp;lt;a href=&amp;quot;/&amp;quot;&amp;gt;友链&amp;lt;/a&amp;gt;，前台就会显示这行代码本身，而不是渲染成一个链接。
        </div>
      </div>

      <div class="text-right">
        <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy"></i> 保存设置</button>
      </div>
    </form>
  </div>
</div>
