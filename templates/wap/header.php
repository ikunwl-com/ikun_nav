<?php
/**
 * wap 主题 - 页头
 * 结构：深蓝标题栏（左「首页」/ 中间当前页名 / 右「搜索」）+ 浅灰导航条
 * partial 复用，先把可能缺的变量补齐，避免 Notice
 */
require_once __DIR__ . '/inc.php';

$mSiteName = $settings['site_name'] ?? '懒人导航';
if (!isset($seoTitle) || $seoTitle === '') $seoTitle = $mSiteName;
if (!isset($seoDesc)) $seoDesc = '';
if (!isset($seoKeywords)) $seoKeywords = '';
if (!isset($categories) || !is_array($categories)) $categories = [];

$mPage     = m_page(get_defined_vars());
$mSubmitOn = setting('enable_submit', '1') === '1';

// 标题栏中间写当前页名，像手机站的页面标题
$mBarTitle = $mSiteName;
if ($mPage === 'site' && !empty($site['name'])) {
    $mBarTitle = (string)$site['name'];
} elseif ($mPage === 'category' && !empty($category['name'])) {
    $mBarTitle = (string)$category['name'];
} elseif ($mPage === 'search') {
    $mBarTitle = '搜索';
} elseif ($mPage === 'submit') {
    $mBarTitle = '提交收录';
} elseif ($mPage === 'article_list') {
    $mBarTitle = '文章专栏';
} elseif ($mPage === 'article' && !empty($article['title'])) {
    // 标题栏只有 40px 高，长标题截断，完整标题在正文里
    $mBarTitle = mb_strlen((string)$article['title'], 'UTF-8') > 16
        ? mb_substr((string)$article['title'], 0, 16, 'UTF-8') . '…'
        : (string)$article['title'];
}
// 标题栏右上角：默认「搜索」；已经在搜索页就换成「投稿」，避免同一个词出现两次
$mBarRightText = '搜索';
$mBarRightUrl  = Theme::url('search');
if ($mPage === 'search' && $mSubmitOn) {
    $mBarRightText = '投稿';
    $mBarRightUrl  = Theme::url('submit');
}
?>
<?php Plugin::hook('before_header'); ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="format-detection" content="telephone=no">
<meta name="csrf-token" content="<?= Security::eAttr(Security::generateCSRFToken()) ?>">
<title><?= Theme::e($seoTitle) ?></title>
<?php if (!empty($seoDesc)): ?>
<meta name="description" content="<?= Theme::eAttr($seoDesc) ?>">
<?php endif; ?>
<?php if (!empty($seoKeywords)): ?>
<meta name="keywords" content="<?= Theme::eAttr($seoKeywords) ?>">
<?php endif; ?>
<meta name="theme-color" content="#2b5f8f">
<link rel="stylesheet" href="<?= Theme::asset('css/wap.css') ?>">
<?php
$mCustomCss = Theme::config('custom_css', '');
if ($mCustomCss !== '') {
    echo '<style>' . str_ireplace('</style', '<\\/style', $mCustomCss) . '</style>' . "\n";
}
?>
</head>
<body>
<?php Plugin::hook('after_header'); ?>

<div class="m-page">

<header class="m-bar">
  <a href="<?= Theme::url('home') ?>">首页</a>
  <h1><?= Theme::e($mBarTitle) ?></h1>
  <a href="<?= Theme::eAttr($mBarRightUrl) ?>"><?= Theme::e($mBarRightText) ?></a>
</header>

<nav class="m-nav" aria-label="导航">
  <a class="<?= $mPage === 'home' ? 'cur' : '' ?>" href="<?= Theme::url('home') ?>">首页</a>
  <a href="<?= Theme::url('home') ?>#cats">分类</a>
  <a href="<?= Theme::url('home') ?>#auto">收录</a>
  <?php if ($mSubmitOn): ?>
  <a class="<?= $mPage === 'submit' ? 'cur' : '' ?>" href="<?= Theme::url('submit') ?>">投稿</a>
  <?php else: ?>
  <a class="<?= $mPage === 'search' ? 'cur' : '' ?>" href="<?= Theme::url('search') ?>">搜索</a>
  <?php endif; ?>
</nav>

<main class="m-main">
