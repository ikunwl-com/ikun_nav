<?php
/**
 * wapdh 主题 - 分类页
 * 变量由 Route.php 注入
 */
Theme::partial('header');
require_once __DIR__ . '/inc.php';

$wSorts = array('newest' => '最新', 'views' => '浏览', 'clicks' => '点击');
?>
<main id="wMain">
  <nav class="w-crumb" aria-label="面包屑"><a href="<?= Theme::url('home') ?>">首页</a><span>/</span><?= Theme::e($category['name']) ?></nav>

  <section class="w-ph">
    <h1><?= Theme::e($category['name']) ?><span class="w-k"><?= (int)$total ?> 站</span></h1>
    <p><?= Theme::e($category['seo_desc'] ?: '这个分类下共收录 ' . (int)$total . ' 个站点，按需挑一个点进去。') ?></p>
  </section>

  <div class="w-bar">
    <b>排序</b>
    <?php foreach ($wSorts as $wK => $wT): ?>
    <a class="<?= $sort === $wK ? 'cur' : '' ?>" href="<?= Theme::url('category', array('slug' => $slug, 'sort' => $wK)) ?>"<?= $sort === $wK ? ' aria-current="true"' : '' ?>><?= $wT ?></a>
    <?php endforeach; ?>
    <span class="w-gap"></span>
    <?php if ((int)$totalPages > 1): ?><span>第 <?= (int)$page ?> / <?= (int)$totalPages ?> 页</span><?php endif; ?>
  </div>

  <?php Plugin::hook('site_list_before'); ?>

  <?php if (!empty($sites)): ?>
  <div class="w-list<?= w_show_domain() ? '' : ' no-dom' ?>"><?= w_items($sites) ?></div>
  <?= w_pager($page, $totalPages, Theme::url('category_page', array('slug' => $slug, 'page' => '%d', 'sort' => $sort))) ?>
  <?php else: ?>
  <section class="w-empty">
    <div class="w-glyph">0</div>
    <h3>这个分类还没有站点</h3>
    <p>看看别的分类，或者把你熟悉的网站推荐过来。</p>
    <div class="w-row">
      <a class="w-btn" href="<?= Theme::url('home') ?>">回到首页</a>
      <?php if (setting('enable_submit', '1') === '1'): ?><a class="w-btn s" href="<?= Theme::url('submit') ?>">提交收录</a><?php endif; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php Plugin::hook('site_list_after'); ?>
</main>

<?php Theme::partial('footer'); ?>
