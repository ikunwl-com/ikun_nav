<?php
/**
 * wapdh 主题 - 主题设置页
 * 入口：后台 → 主题管理 → 当前主题 → 设置（templates/{主题名}/admin.php 存在时自动出现）
 *
 * 配置存取走 Theme::config() / Theme::setConfig()，实际落在 settings 表 theme_wapdh_* 键上。
 * 前台消费位置：default_scheme / show_domain → header.php、inc.php；custom_css → header.php；
 * custom_footer_code → footer.php
 */

if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Direct access denied');
}

$wThemeName  = Theme::current();
$wThemeInfo  = Theme::getInfo($wThemeName);
$wThemeTitle = $wThemeInfo['title'] ?? $wThemeName;

// ========== POST 保存 ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        redirect(adminUrl('theme.php?name=' . urlencode($wThemeName) . '&err=' . urlencode('CSRF 校验失败，请刷新页面重试')));
    }

    $wScheme = (string)($_POST['default_scheme'] ?? 'auto');
    if (!in_array($wScheme, array('auto', 'light', 'dark'), true)) {
        $wScheme = 'auto';
    }

    Theme::setConfig(array(
        'default_scheme'     => $wScheme,
        'show_domain'        => !empty($_POST['show_domain']) ? '1' : '0',
        'custom_css'         => Security::cleanString($_POST['custom_css'] ?? '', 50000),
        'custom_footer_code' => Security::cleanString($_POST['custom_footer_code'] ?? '', 50000),
    ));

    if (class_exists('Logger')) {
        Logger::log('admin_setting', "修改主题设置 theme={$wThemeName} admin_id=" . ($_SESSION['admin_id'] ?? '?') . ' IP=' . Security::getClientIP());
    }
    redirect(adminUrl('theme.php?name=' . urlencode($wThemeName) . '&ok=' . urlencode('主题设置已保存')));
}

// ========== GET 提示（PRG 跳转后） ==========
$wMsg = '';
$wMsgType = 'success';
if (isset($_GET['ok'])) {
    $wMsg = Security::cleanString($_GET['ok']);
} elseif (isset($_GET['err'])) {
    $wMsg = Security::cleanString($_GET['err']);
    $wMsgType = 'error';
}

$wScheme      = (string)Theme::config('default_scheme', 'auto');
if (!in_array($wScheme, array('auto', 'light', 'dark'), true)) $wScheme = 'auto';
$wShowDomain  = Theme::config('show_domain', '1') === '1';
$wCustomCss   = (string)Theme::config('custom_css', '');
$wFooterCode  = (string)Theme::config('custom_footer_code', '');
?>
<div class="card">
  <div class="card-header"><span class="card-title"><?= Security::e($wThemeTitle) ?> · 主题设置</span></div>

  <?php if ($wMsg !== '') { adminAlert($wMsg, $wMsgType); } ?>

  <div class="alert" style="background:#f6f7f9;border:1px solid #e3e6ea;padding:12px;border-radius:6px;margin:0 16px 16px;">
    <p style="margin:0;font-size:13px;color:#495057;line-height:1.8">
      这个主题只输出文字：没有图标、图片和卡片，所有信息靠排版和留白区分。下面三项影响前台观感，保存后立即生效。
    </p>
  </div>

  <form method="POST">
    <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">

    <div class="form-group" style="padding:0 16px;">
      <label>默认配色</label>
      <select name="default_scheme" class="form-input" style="max-width:260px;">
        <option value="auto"<?= $wScheme === 'auto' ? ' selected' : '' ?>>跟随系统（推荐）</option>
        <option value="light"<?= $wScheme === 'light' ? ' selected' : '' ?>>固定纸色（浅色）</option>
        <option value="dark"<?= $wScheme === 'dark' ? ' selected' : '' ?>>固定墨色（暗色）</option>
      </select>
      <div class="form-help">访客点顶栏右上角的「暗 / 亮」手动切换后，以他自己的选择为准，下次访问仍然记得。</div>
    </div>

    <div class="form-group" style="padding:0 16px;">
      <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:normal;">
        <input type="checkbox" name="show_domain" value="1"<?= $wShowDomain ? ' checked' : '' ?>>
        <span>列表里显示站点域名</span>
      </label>
      <div class="form-help">关掉之后每个条目只剩站名，页面更干净；开着能一眼看出链接指向哪个域名。</div>
    </div>

    <div class="form-group" style="padding:0 16px;">
      <label>自定义 CSS</label>
      <textarea name="custom_css" class="form-input" rows="8" style="font-family:Consolas,Menlo,monospace;font-size:12px;" placeholder="/* 例：把强调色换成墨绿 */&#10;:root { --accent: #2f6b4f; }"><?= Security::eTextarea($wCustomCss) ?></textarea>
      <div class="form-help">输出到页面 &lt;head&gt;。主题的所有颜色都是 CSS 变量（--bg / --fg / --muted / --line / --accent），改变量即可整体换色。</div>
    </div>

    <div class="form-group" style="padding:0 16px;">
      <label>页脚统计代码 / 自定义 HTML</label>
      <textarea name="custom_footer_code" class="form-input" rows="6" style="font-family:Consolas,Menlo,monospace;font-size:12px;" placeholder="&lt;!-- 例：百度统计 --&gt;&#10;&lt;script&gt;...&lt;/script&gt;"><?= Security::eTextarea($wFooterCode) ?></textarea>
      <div class="form-help">输出到 &lt;/body&gt; 之前，允许 script；会自动过滤 on* 事件属性和 javascript: / data: 协议。</div>
    </div>

    <div class="text-right" style="padding:0 16px 16px;">
      <a href="<?= Security::eAttr(adminUrl('themes.php')) ?>" class="btn btn-secondary" style="margin-right:8px;">返回主题管理</a>
      <button type="submit" class="btn btn-primary">保存设置</button>
    </div>
  </form>
</div>
