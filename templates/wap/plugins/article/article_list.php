<?php
/**
 * wap 主题 - 文章列表页（覆盖 plugins/article/templates/article_list.php）
 * 版式：面包屑 → 分类筛选条 → 标题+日期行式列表 → 文字分页
 * 变量由 plugins/article/include.php 的 articlePluginRenderList() 注入
 */
require_once __DIR__ . '/../../inc.php';

Theme::partial('header');

$categoryName   = $categoryName ?? '';
$categoryCounts = $categoryCounts ?? array();
$baseListUrl    = Rewrite::url('article_list');
$sep            = strpos($baseListUrl, '?') !== false ? '&' : '?';

// 分类筛选：只列后台配置为文章分类、且确实有文章的分类
$articleCatIds = array();
$mCatIdsStr = Plugin::config('article', 'category_ids', '');
if ($mCatIdsStr) {
    foreach (explode(',', (string)$mCatIdsStr) as $mCid) {
        $mCid = (int)trim($mCid);
        if ($mCid > 0) $articleCatIds[] = $mCid;
    }
}
$mFilters = array();
foreach ((new CategoryModel())->getAll() as $mNav) {
    if (!empty($articleCatIds) && !in_array((int)$mNav['id'], $articleCatIds, true)) continue;
    $mName = trim((string)($mNav['name'] ?? ''));
    if ($mName === '' || !isset($categoryCounts[$mName])) continue;
    $mFilters[] = array('name' => $mName, 'count' => (int)$categoryCounts[$mName]);
}
$mCatUrl = function (string $c = '') use ($baseListUrl, $sep) {
    return $c === '' ? $baseListUrl : $baseListUrl . $sep . 'cat=' . urlencode($c);
};
?>

<nav class="m-crumb" aria-label="面包屑">
  <a href="<?= Theme::url('home') ?>">首页</a><em>/</em>
  <a href="<?= Theme::eAttr($baseListUrl) ?>">文章专栏</a>
  <?php if ($categoryName !== ''): ?><em>/</em><?= Theme::e($categoryName) ?><?php endif; ?>
</nav>

<h2 class="m-h"><?= $categoryName !== '' ? Theme::e($categoryName) : '文章专栏' ?><span class="k">共 <?= (int)$total ?> 篇</span></h2>

<?php if (count($mFilters) > 1): ?>
<div class="m-sorts">
  <b>分类</b>
  <a class="<?= $categoryName === '' ? 'cur' : '' ?>" href="<?= Theme::eAttr($baseListUrl) ?>">全部</a>
  <?php foreach ($mFilters as $mF): ?>
  <a class="<?= $categoryName === $mF['name'] ? 'cur' : '' ?>" href="<?= Theme::eAttr($mCatUrl($mF['name'])) ?>"><?= Theme::e($mF['name']) ?></a>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (!empty($articles)): ?>
<div class="m-list">
  <?php foreach ($articles as $mArt): ?>
  <?php
  $mMeta = array();
  if (!empty($mArt['category'])) $mMeta[] = (string)$mArt['category'];
  $mMeta[] = formatDate((string)($mArt['created_at'] ?? ''));
  if ((int)($mArt['views'] ?? 0) > 0) $mMeta[] = formatNumber((int)$mArt['views']) . ' 阅读';
  ?>
  <a class="m-row two art" href="<?= Theme::eAttr(Rewrite::url('article', array('id' => (int)$mArt['id']))) ?>">
    <span class="m-t"><b><?= Theme::e($mArt['title'] ?? '') ?></b><small><?= Theme::e(implode(' · ', $mMeta)) ?></small></span>
    <i class="m-ar">&rsaquo;</i>
  </a>
  <?php endforeach; ?>
</div>

<?php
$mPageUrl = $baseListUrl . $sep;
if ($categoryName !== '') {
    $mPageUrl .= 'cat=' . urlencode($categoryName) . '&';
}
$mPageUrl .= 'page=%d';
echo m_pager($page, $totalPages, $mPageUrl);
?>

<?php else: ?>
<section class="m-empty">
  <div class="g">0</div>
  <h3><?= $categoryName !== '' ? '该分类下还没有文章' : '还没有文章' ?></h3>
  <p>文章发布后会出现在这里。</p>
  <div class="m-btns">
    <a class="m-btn sec" href="<?= Theme::url('home') ?>">回到首页</a>
    <a class="m-btn sec" href="<?= Theme::eAttr($baseListUrl) ?>">刷新看看</a>
  </div>
</section>
<?php endif; ?>

<?php Theme::partial('footer'); ?>
