<?php
/**
 * wap 主题 - 分类页
 * 变量由 Route.php 注入：$category $slug $sort $page $total $totalPages $perPage $sites
 */
Theme::partial('header');
require_once __DIR__ . '/inc.php';

$mSorts = array('newest' => '最新', 'views' => '浏览', 'clicks' => '点击');
$mStart = ((int)$page - 1) * (int)$perPage + 1;
?>
<nav class="m-crumb" aria-label="面包屑">
  <a href="<?= Theme::url('home') ?>">首页</a><em>&rsaquo;</em>分类<em>&rsaquo;</em><?= Theme::e($category['name']) ?>
</nav>

<div class="m-h">
  <?= Theme::e($category['name']) ?><span class="k"><?= (int)$total ?> 站</span>
  <?php if ((int)$totalPages > 1): ?><span class="k right"><?= (int)$page ?>/<?= (int)$totalPages ?> 页</span><?php endif; ?>
</div>

<div class="m-sorts">
  <b>排序</b>
  <?php foreach ($mSorts as $mK => $mT): ?>
  <a class="<?= $sort === $mK ? 'cur' : '' ?>" href="<?= Theme::url('category', array('slug' => $slug, 'sort' => $mK)) ?>"<?= $sort === $mK ? ' aria-current="true"' : '' ?>><?= $mT ?></a>
  <?php endforeach; ?>
</div>

<?php Plugin::hook('site_list_before'); ?>

<?php if (!empty($sites)): ?>
<div class="m-list"><?= m_items($sites, $mStart) ?></div>
<?= m_pager($page, $totalPages, Theme::url('category_page', array('slug' => $slug, 'page' => '%d', 'sort' => $sort))) ?>
<?php else: ?>
<section class="m-empty">
  <div class="g">0</div>
  <h3>这个分类还没有站点</h3>
  <p>看看别的分类，或者把你熟悉的网站推荐过来。</p>
  <div class="m-btns">
    <a class="m-btn sec" href="<?= Theme::url('home') ?>">回到首页</a>
    <?php if (setting('enable_submit', '1') === '1'): ?><a class="m-btn sec" href="<?= Theme::url('submit') ?>">提交收录</a><?php endif; ?>
  </div>
</section>
<?php endif; ?>

<?php if (!empty($category['seo_desc'])): ?>
<div class="m-note"><?= Theme::e($category['seo_desc']) ?></div>
<?php endif; ?>

<?php Plugin::hook('site_list_after'); ?>

<?php Theme::partial('footer'); ?>
