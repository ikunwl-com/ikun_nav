<?php
/**
 * wapdh 主题 - 页头
 * partial 被所有页面复用，先把可能缺的变量补齐，避免 Notice
 */
require_once __DIR__ . '/inc.php';

$wSiteName = $settings['site_name'] ?? '懒人导航';
if (!isset($seoTitle) || $seoTitle === '') $seoTitle = $wSiteName;
if (!isset($seoDesc)) $seoDesc = '';
if (!isset($seoKeywords)) $seoKeywords = '';
if (!isset($categories) || !is_array($categories)) $categories = [];

$wPage     = w_page(get_defined_vars());
$wSubmitOn = setting('enable_submit', '1') === '1';
$wScheme   = Theme::config('default_scheme', 'auto');
if (!in_array($wScheme, array('auto', 'light', 'dark'), true)) {
    $wScheme = 'auto';
}
?>
<?php Plugin::hook('before_header'); ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="<?= Security::eAttr(Security::generateCSRFToken()) ?>">
<title><?= Theme::e($seoTitle) ?></title>
<?php if (!empty($seoDesc)): ?>
<meta name="description" content="<?= Theme::eAttr($seoDesc) ?>">
<?php endif; ?>
<?php if (!empty($seoKeywords)): ?>
<meta name="keywords" content="<?= Theme::eAttr($seoKeywords) ?>">
<?php endif; ?>
<meta name="theme-color" content="#fbfaf7" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#131312" media="(prefers-color-scheme: dark)">
<script>
/* 明暗在首像素前定下来，避免刷新时闪白 */
(function () {
  var t = null;
  try { t = localStorage.getItem('wapdh-theme'); } catch (e) {}
  if (t !== 'light' && t !== 'dark') {
    t = '<?= $wScheme ?>' === 'auto'
      ? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')
      : '<?= $wScheme ?>';
  }
  document.documentElement.setAttribute('data-theme', t);
  var c = t === 'dark' ? '#131312' : '#fbfaf7';
  var metas = document.querySelectorAll('meta[name="theme-color"]');
  for (var i = 0; i < metas.length; i++) metas[i].setAttribute('content', c);
})();
</script>
<link rel="stylesheet" href="<?= Theme::asset('css/wapdh.css') ?>">
<?php
// 主题自定义 CSS：后台「主题管理 → 当前主题 → 设置」
$wCustomCss = Theme::config('custom_css', '');
if ($wCustomCss !== '') {
    echo '<style>' . str_ireplace('</style', '<\\/style', $wCustomCss) . '</style>' . "\n";
}
?>
</head>
<body class="w-body" data-page="<?= Theme::eAttr($wPage) ?>">
<?php Plugin::hook('after_header'); ?>
<a class="w-skip" href="#wMain">跳到正文</a>

<header class="w-top">
  <div class="w-wrap w-top-in">
    <a class="w-brand" href="<?= Theme::url('home') ?>"><?= Theme::e($wSiteName) ?></a>
    <nav class="w-nav" aria-label="站点导航">
      <a class="<?= $wPage === 'home' ? 'cur' : '' ?>" href="<?= Theme::url('home') ?>">首页</a>
      <a class="<?= $wPage === 'search' ? 'cur' : '' ?>" href="<?= Theme::url('search') ?>">搜索</a>
      <?php if ($wSubmitOn): ?>
      <a class="<?= $wPage === 'submit' ? 'cur' : '' ?>" href="<?= Theme::url('submit') ?>">投稿</a>
      <?php endif; ?>
      <button type="button" class="w-tg" id="wThemeToggle" title="切换明暗" aria-label="切换明暗">暗</button>
    </nav>
  </div>
</header>

<div class="w-wrap">
