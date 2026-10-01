<?php
/**
 * 友链自动收录插件 - 后台管理页（设置 + 管理一体化）
 *
 * 由 /admin/plugin.php?p=auto-link 分发进入（分发器已校验插件启用并输出后台头尾）。
 *
 * 统一约定（内置插件）：插件设置与管理全部放在本文件；
 * include.php 只负责函数/类定义与前台钩子注册，不再有 main.php 设置 Tab。
 * 表单 POST 到本页自身（action=save_settings），保存逻辑完全归属插件，程序核心不含插件逻辑。
 *
 * 注：配置键统一使用 plugin_auto-link_* 前缀（Plugin::config/setConfig），
 * 旧版无前缀 autolink_* 键由升级脚本迁移；卸载时由 schema.php 声明键清理。
 */

if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Forbidden');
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

// ========== POST：保存友链收录设置 ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        redirect(adminUrl('plugin.php?p=auto-link&err=' . urlencode('CSRF验证失败')));
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'save_settings') {
        try {
            Plugin::setConfig('auto-link', 'enable',            isset($_POST['autolink_enable']) ? '1' : '0');
            Plugin::setConfig('auto-link', 'need_review',       isset($_POST['autolink_need_review']) ? '1' : '0');
            Plugin::setConfig('auto-link', 'default_category',  (string)(int)($_POST['autolink_default_category'] ?? 0));
            Plugin::setConfig('auto-link', 'banned_words',      Security::cleanString($_POST['autolink_banned_words'] ?? '', 5000));
            if (class_exists('Logger')) {
                Logger::log('admin_setting', "修改友链收录设置 admin_id=" . (isset($_SESSION['admin_id']) ? $_SESSION['admin_id'] : '?') . " IP=" . Security::getClientIP());
            }
            redirect(adminUrl('plugin.php?p=auto-link&ok=' . urlencode('友链收录设置已保存')));
        } catch (\Exception $e) {
            redirect(adminUrl('plugin.php?p=auto-link&err=' . urlencode('保存失败: ' . $e->getMessage())));
        }
    }
}

// ========== GET：渲染管理页（设置表单） ==========
$autolinkEnabled = Plugin::config('auto-link', 'enable', '0') === '1';
$autolinkNeedReview = Plugin::config('auto-link', 'need_review', '1') === '1';
$autolinkDefaultCat = (int)Plugin::config('auto-link', 'default_category', '0');
$autolinkBannedWords = Plugin::config('auto-link', 'banned_words', '');
$catModel = new CategoryModel();
$allCategories = $catModel->getAll();

if ($msg) { adminAlert($msg, $msgType); }
?>
<div class="card">
  <div class="card-header"><span class="card-title"><i class="ti ti-link"></i> 友链自动收录</span></div>
  <div style="padding:20px;">
    <div class="alert" style="background:#f0f7ff;border:1px solid #b3d9ff;padding:12px;border-radius:6px;margin-bottom:16px">
      <h4 style="margin:0 0 8px 0;font-size:14px"><i class="ti ti-info-circle"></i> 友链自动收录说明</h4>
      <ul style="margin:0;padding-left:20px;font-size:13px;color:#495057;line-height:1.8">
        <li>当用户从<strong>挂了本站友链</strong>的外站点击进入时，自动检测来路并收录对方站点</li>
        <li>系统会<strong>抓取对方首页</strong>验证是否确实包含指向本站的链接，未挂友链不收录</li>
        <li>对方 TDK（标题/描述/关键词）中包含<strong>违禁词</strong>时不收录</li>
        <li>已收录（published）或待审核（pending）状态的站点<strong>不会重复收录</strong></li>
        <li>收录后自动获取对方 TDK 和搜索引擎权重</li>
        <li>前台首页通过 JS 异步触发，<strong>不影响页面加载速度</strong></li>
      </ul>
    </div>

    <form method="POST" action="<?= Security::eAttr(adminUrl('plugin.php?p=auto-link')) ?>">
      <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
      <input type="hidden" name="action" value="save_settings">

      <div class="form-group">
        <label>
          <input type="checkbox" name="autolink_enable" value="1" <?= $autolinkEnabled ? 'checked' : '' ?> class="wh-18">
          开启友链自动收录
        </label>
        <div class="form-help">开启后，前台首页会异步检测来路，自动收录挂了本站友链的网站</div>
      </div>

      <div class="form-group">
        <label>
          <input type="checkbox" name="autolink_need_review" value="1" <?= $autolinkNeedReview ? 'checked' : '' ?> class="wh-18">
          收录后需要审核
        </label>
        <div class="form-help">开启后自动收录的站点状态为"待审核"，需在后台审核后发布；关闭则直接发布</div>
      </div>

      <div class="form-group">
        <label>默认收录分类</label>
        <select name="autolink_default_category" class="form-input">
          <option value="0">-- 自动匹配（取第一个可见分类）--</option>
          <?php foreach ($allCategories as $cat): ?>
            <option value="<?= (int)$cat['id'] ?>" <?= $autolinkDefaultCat === (int)$cat['id'] ? 'selected' : '' ?>>
              <?= Security::e($cat['name']) ?>（<?= Security::e($cat['slug']) ?>）
            </option>
          <?php endforeach; ?>
        </select>
        <div class="form-help">自动收录的站点默认放入此分类，审核时可再调整</div>
      </div>

      <div class="form-group">
        <label>违禁词黑名单</label>
        <textarea name="autolink_banned_words" class="form-input" rows="6" placeholder="每行一个违禁词，或用逗号分隔&#10;例如：&#10;赌博&#10;色情&#10;博彩"><?= Security::e($autolinkBannedWords) ?></textarea>
        <div class="form-help">对方网站的标题/描述/关键词中包含这些词时不收录。每行一个或用逗号分隔</div>
      </div>

      <button type="submit" class="btn btn-primary">
        <i class="ti ti-device-floppy"></i> 保存设置
      </button>
    </form>
  </div>
</div>
