<?php
/**
 * wap 主题 - 主题设置页
 * 入口：后台 → 主题管理 → 当前主题 → 设置（templates/{主题名}/admin.php 存在时自动出现）
 *
 * 配置落库为 settings 表的 theme_wap_* 键，读写都走 Theme::config() / Theme::setConfig()。
 * 前台消费位置：show_domain → inc.php；custom_css → header.php；custom_footer_code → footer.php
 */

if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Direct access denied');
}

$mThemeName  = Theme::current();
$mThemeInfo  = Theme::getInfo($mThemeName);
$mThemeTitle = $mThemeInfo['title'] ?? $mThemeName;

// ========== POST 保存 ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        redirect(adminUrl('theme.php?name=' . urlencode($mThemeName) . '&err=' . urlencode('CSRF 校验失败，请刷新页面重试')));
    }

    Theme::setConfig(array(
        'show_domain'        => !empty($_POST['show_domain']) ? '1' : '0',
        'show_modules'       => !empty($_POST['show_modules']) ? '1' : '0',
        'custom_css'         => Security::cleanString($_POST['custom_css'] ?? '', 50000),
        'custom_footer_code' => Security::cleanString($_POST['custom_footer_code'] ?? '', 50000),
    ));

    if (class_exists('Logger')) {
        Logger::log('admin_setting', "修改主题设置 theme={$mThemeName} admin_id=" . ($_SESSION['admin_id'] ?? '?') . ' IP=' . Security::getClientIP());
    }
    redirect(adminUrl('theme.php?name=' . urlencode($mThemeName) . '&ok=' . urlencode('主题设置已保存')));
}

// ========== GET 提示（PRG 跳转后） ==========
$mMsg = '';
$mMsgType = 'success';
if (isset($_GET['ok'])) {
    $mMsg = Security::cleanString($_GET['ok']);
} elseif (isset($_GET['err'])) {
    $mMsg = Security::cleanString($_GET['err']);
    $mMsgType = 'error';
}

$mShowDomain = Theme::config('show_domain', '1') === '1';
$mShowModules = Theme::config('show_modules', '0') === '1';
$mCustomCss  = (string)Theme::config('custom_css', '');
$mFooterCode = (string)Theme::config('custom_footer_code', '');
?>
<div class="card">
  <div class="card-header"><span class="card-title"><?= Security::e($mThemeTitle) ?> · 主题设置</span></div>

  <?php if ($mMsg !== '') { adminAlert($mMsg, $mMsgType); } ?>

  <div class="alert" style="background:#f6f7f9;border:1px solid #e3e6ea;padding:12px;border-radius:6px;margin:0 16px 16px;">
    <p style="margin:0;font-size:13px;color:#495057;line-height:1.8">
      这个主题按老手机站的版式做：480px 白底窄栏、深蓝标题栏、带序号的文字链接列表、方框按钮。
      夜间配色跟随访客手机系统，不提供切换按钮。
    </p>
  </div>

  <form method="POST">
    <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">

    <div class="form-group" style="padding:0 16px;">
      <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:normal;">
        <input type="checkbox" name="show_domain" value="1"<?= $mShowDomain ? ' checked' : '' ?>>
        <span>列表里显示站点域名</span>
      </label>
      <div class="form-help">开着是「站名 …… 域名 ›」，关掉只剩站名，手机窄屏更清爽。</div>
    </div>

    <div class="form-group" style="padding:0 16px;">
      <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:normal;">
        <input type="checkbox" name="show_modules" value="1"<?= $mShowModules ? ' checked' : '' ?>>
        <span>首页底部显示后台「模块管理」里的模块</span>
      </label>
      <div class="form-help">
        默认<strong>不显示</strong>。模块管理里的东西多是给宽屏主题排的（底部导航条、广告位等），
        塞进手机窄栏会跟顶部导航重复、把页面拖得很长。确实要放广告位之类的，再勾上。
      </div>
    </div>

    <div class="form-group" style="padding:0 16px;">
      <label>自定义 CSS</label>
      <textarea name="custom_css" class="form-input" rows="8" style="font-family:Consolas,Menlo,monospace;font-size:12px;" placeholder="/* 例：把标题栏换成墨绿 */&#10;:root { --primary: #2f6b4f; --primary-d: #255740; }"><?= Security::eTextarea($mCustomCss) ?></textarea>
      <div class="form-help">输出到 &lt;head&gt;。全站颜色都是 CSS 变量：--primary / --link / --hot / --line / --bar2 / --card，改这几个就能整体换肤。</div>
    </div>

    <div class="form-group" style="padding:0 16px;">
      <label>页脚统计代码 / 自定义 HTML</label>
      <textarea name="custom_footer_code" class="form-input" rows="6" style="font-family:Consolas,Menlo,monospace;font-size:12px;" placeholder="&lt;!-- 例：百度统计 --&gt;&#10;&lt;script&gt;...&lt;/script&gt;"><?= Security::eTextarea($mFooterCode) ?></textarea>
      <div class="form-help">输出到 &lt;/body&gt; 之前，允许 script；会自动过滤 on* 事件属性和 javascript: / data: 协议。</div>
    </div>

    <div class="text-right" style="padding:0 16px 16px;">
      <a href="<?= Security::eAttr(adminUrl('themes.php')) ?>" class="btn btn-secondary" style="margin-right:8px;">返回主题管理</a>
      <button type="submit" class="btn btn-primary">保存设置</button>
    </div>
  </form>
</div>
