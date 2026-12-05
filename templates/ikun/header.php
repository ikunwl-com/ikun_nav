<?php
// header partial 被多页面复用，确保关键变量有默认值
require_once __DIR__ . '/inc.php';
$fallbackSiteName = $settings['site_name'] ?? '懒人导航';
if (!isset($seoTitle)) $seoTitle = $fallbackSiteName;
if (!isset($seoDesc)) $seoDesc = '';
if (!isset($seoKeywords)) $seoKeywords = '';
if (!isset($categories) || !is_array($categories)) $categories = [];
$ikPage = ik_page(get_defined_vars());
$ikCurCatId = 0;
if ($ikPage === 'category') $ikCurCatId = (int)$category['id'];
if ($ikPage === 'site') $ikCurCatId = (int)($site['category_id'] ?? 0);
$ikSubmitOn = setting('enable_submit', '1') === '1';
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
<link rel="stylesheet" href="/assets/css/tabler-icons.css">
<meta name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#161e1d" media="(prefers-color-scheme: dark)">
<script>
(function(){
  var t = null;
  try { t = localStorage.getItem('ik-theme'); } catch (e) {}
  if (t !== 'light' && t !== 'dark') t = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  document.documentElement.setAttribute('data-theme', t);
})();
</script>
<link rel="stylesheet" href="<?= Theme::asset('css/common.css') ?>">
<link rel="stylesheet" href="<?= Theme::asset('css/ikun.css') ?>">
<?php
// 主题自定义 CSS（后台：主题管理 → 当前主题 → 设置 → 自定义CSS）
$themeCustomCss = Theme::config('custom_css', '');
if ($themeCustomCss !== '') {
    // 转义 </style 防止提前闭合样式块，其余内容原样输出
    echo '<style>' . str_ireplace('</style', '<\\/style', $themeCustomCss) . '</style>' . "\n";
}
?>
</head>
<body class="css-ready k-body" data-page="<?= $ikPage ?>">
<?php Plugin::hook('after_header'); ?>
<aside class="k-side" id="ikSide" aria-label="分类导航">
  <a class="k-logo" href="<?= Theme::url('home') ?>"><b>懒</b><span><?= Theme::e($fallbackSiteName) ?></span></a>
  <nav class="k-side-nav">
    <h6>分类导航</h6>
    <?php foreach ($categories as $cat): ?>
    <a class="k-side-c<?= (int)$cat['id'] === $ikCurCatId ? ' on' : '' ?>" style="<?= ik_cc_style((int)$cat['id']) ?>" href="<?= Theme::url('category', ['slug' => $cat['slug']]) ?>">
      <i class="ti ti-<?= Theme::eAttr($cat['icon'] ?: 'folder') ?>"></i>
      <span><?= Theme::e($cat['name']) ?></span>
      <small><?= (int)$cat['site_count'] ?></small>
    </a>
    <?php endforeach; ?>
  </nav>
  <?php if ($ikSubmitOn): ?>
  <a class="k-side-cta" href="<?= Theme::url('submit') ?>"><i class="ti ti-plus"></i> 申请收录</a>
  <?php endif; ?>
</aside>
<div class="k-backdrop" id="ikBackdrop"></div>
<header class="k-top">
  <button type="button" class="k-n k-ico k-menu" data-drawer aria-label="打开分类"><i class="ti ti-menu-2"></i></button>
  <a class="k-n k-hide-m<?= $ikPage === 'home' ? ' cur' : '' ?>" href="<?= Theme::url('home') ?>">首页</a>
  <a class="k-n k-hide-m<?= $ikPage === 'search' ? ' cur' : '' ?>" href="<?= Theme::url('search') ?>">搜索</a>
  <span class="k-sp"></span>
  <button type="button" class="k-n k-ico" id="ikThemeToggle" title="切换浅色/暗色" aria-label="切换浅色/暗色"><i class="ti ti-moon"></i><i class="ti ti-sun"></i></button>
  <?php if ($ikSubmitOn): ?>
  <a class="k-n k-submit<?= $ikPage === 'submit' ? ' cur' : '' ?>" href="<?= Theme::url('submit') ?>"><i class="ti ti-plus"></i><span>投稿收录</span></a>
  <?php endif; ?>
</header>
<div class="k-wrap">
