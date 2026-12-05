<?php
/**
 * wap 主题 - 文章详情页（覆盖 plugins/article/templates/article_detail.php）
 * 版式：面包屑 → 标题 / 作者 · 日期 · 阅读 → 摘要 → 正文 → 返回列表
 */
require_once __DIR__ . '/../../inc.php';

Theme::partial('header');

$mArtTitle  = (string)($article['title'] ?? '');
$mArtMeta   = array();
if (!empty($article['author']))  $mArtMeta[] = '作者：' . $article['author'];
if (!empty($article['category'])) $mArtMeta[] = (string)$article['category'];
$mArtMeta[] = formatDate((string)($article['created_at'] ?? ''));
if ((int)($article['views'] ?? 0) > 0) $mArtMeta[] = formatNumber((int)$article['views']) . ' 阅读';

$mArtBody = Security::cleanHtml($article['content'] ?? '');
// 图片自动 ALT 插件启用时补 alt（与核心模板保持一致的行为）
if (function_exists('auto_alt_fill_images')) {
    $mArtBody = auto_alt_fill_images($mArtBody, $mArtTitle);
}
$mArtListUrl = Rewrite::url('article_list');
?>

<nav class="m-crumb" aria-label="面包屑">
  <a href="<?= Theme::url('home') ?>">首页</a><em>/</em>
  <a href="<?= Theme::eAttr($mArtListUrl) ?>">文章专栏</a>
</nav>

<article class="m-art">
  <h1 class="m-art-t"><?= Theme::e($mArtTitle) ?></h1>
  <div class="m-art-meta"><?= Theme::e(implode(' · ', $mArtMeta)) ?></div>

  <?php if (!empty($article['excerpt'])): ?>
  <div class="m-art-ex"><?= Theme::e($article['excerpt']) ?></div>
  <?php endif; ?>

  <div class="m-art-body"><?= $mArtBody ?></div>

  <?php if (!empty($article['tags'])): ?>
  <div class="m-art-tags">
    <b>标签</b>
    <?php foreach (array_slice(explode(',', (string)$article['tags']), 0, 8) as $mTag): ?>
    <?php if (trim($mTag) !== ''): ?><span><?= Theme::e(trim($mTag)) ?></span><?php endif; ?>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</article>

<div class="m-btns">
  <a class="m-btn sec" style="flex:1 1 100%" href="<?= Theme::eAttr($mArtListUrl) ?>">返回文章列表</a>
</div>

<?php Theme::partial('footer'); ?>
