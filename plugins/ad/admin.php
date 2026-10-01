<?php
/**
 * 广告管理插件 - 后台管理页（设置 + 管理一体化）
 *
 * 由 /admin/plugin.php?p=ad 分发进入（分发器已校验插件启用并输出后台头尾）。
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

$adPositions = [
    'site_list_before' => '首页列表前',
    'site_list_after'  => '首页列表后',
    'sidebar_top'      => '侧边栏顶部',
    'sidebar_bottom'   => '侧边栏底部',
    'before_content'   => '详情内容前',
    'after_content'    => '详情内容后',
];

// ========== POST：保存广告设置 ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        redirect(adminUrl('plugin.php?p=ad&err=' . urlencode('CSRF验证失败')));
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'save_settings') {
        try {
            foreach (array_keys($adPositions) as $pos) {
                Plugin::setConfig('ad', $pos, Security::normalizeHtml($_POST['plugin_ad_' . $pos] ?? '', 10000));
                Plugin::setConfig('ad', $pos . '_selector', Security::cleanString($_POST['plugin_ad_' . $pos . '_selector'] ?? '', 200));
            }
            if (class_exists('Logger')) {
                Logger::log('admin_setting', "修改广告位设置 admin_id=" . (isset($_SESSION['admin_id']) ? $_SESSION['admin_id'] : '?') . " IP=" . Security::getClientIP());
            }
            redirect(adminUrl('plugin.php?p=ad&ok=' . urlencode('广告设置已保存')));
        } catch (\Exception $e) {
            redirect(adminUrl('plugin.php?p=ad&err=' . urlencode('保存失败: ' . $e->getMessage())));
        }
    }
}

// ========== GET：渲染管理页（设置表单） ==========
if ($msg) { adminAlert($msg, $msgType); }
?>
<div class="card">
  <div class="card-header"><span class="card-title"><i class="ti ti-ad-2"></i> 广告位管理</span></div>
  <div style="padding:20px;">
    <p style="margin:0 0 16px 0;font-size:14px;color:#555;line-height:1.7;">
      共 <?= count($adPositions) ?> 个广告位，每个广告位填写 HTML 代码，留空则不显示。支持 HTML 和内联样式。
    </p>

    <form method="POST" action="<?= Security::eAttr(adminUrl('plugin.php?p=ad')) ?>">
      <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
      <input type="hidden" name="action" value="save_settings">

      <?php foreach ($adPositions as $key => $label): ?>
      <div class="form-group">
        <label><?= Security::e($label) ?> <code style="font-size:11px;color:#999;"><?= Security::e($key) ?></code></label>
        <textarea name="plugin_ad_<?= Security::eAttr($key) ?>" class="form-textarea font-mono-sm" rows="3" placeholder="在此填写 HTML 广告代码"><?= Security::eTextarea(Plugin::config('ad', $key, '')) ?></textarea>
        <input type="text" name="plugin_ad_<?= Security::eAttr($key) ?>_selector" class="form-input" value="<?= Security::eAttr(Plugin::config('ad', $key . '_selector', '')) ?>" placeholder="可选：CSS 选择器，如 .nav">
        <div class="form-help">填写后广告会插入该选择器匹配到的第一个元素内；留空使用原有广告位。</div>
      </div>
      <?php endforeach; ?>

      <div class="text-right">
        <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy"></i> 保存广告设置</button>
      </div>
    </form>
  </div>
</div>
