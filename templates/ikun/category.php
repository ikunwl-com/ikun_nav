<?php
/**
 * 主题模板 - 分类页
 * 变量由 Route.php 注入
 */
Theme::partial('header');
require_once __DIR__ . '/inc.php';
$ikSparks = isset($sparks) && is_array($sparks) ? $sparks : [];
$ikSorts = ['newest' => '最新收录', 'views' => '按浏览', 'clicks' => '按点击'];
?>
<div class="k-page">
<main class="k-main">
  <nav class="k-crumb" aria-label="面包屑"><a href="<?= Theme::url('home') ?>">首页</a><span>/</span><span><?= Theme::e($category['name']) ?></span></nav>

  <section class="k-box k-chead" style="<?= ik_cc_style((int)$category['id']) ?>">
    <span class="k-chead-i"><i class="ti ti-<?= Theme::eAttr($category['icon'] ?: 'folder') ?>"></i></span>
    <div>
      <h1><?= Theme::e($category['name']) ?></h1>
      <p><?= Theme::e($category['seo_desc'] ?: '共收录 ' . (int)$total . ' 个站点') ?></p>
    </div>
    <div class="k-nums"><div><b><?= (int)$total ?></b><span>收录</span></div><div><b><?= (int)$totalPages ?: 1 ?></b><span>页</span></div></div>
  </section>

  <section class="k-box k-bar">
    <span class="k-lb">排序</span>
    <nav class="k-seg">
      <?php foreach ($ikSorts as $k => $t): ?>
      <a href="<?= Theme::url('category', ['slug' => $slug, 'sort' => $k]) ?>" class="<?= $sort === $k ? 'on' : '' ?>"<?= $sort === $k ? ' aria-current="true"' : '' ?>><?= $t ?></a>
      <?php endforeach; ?>
    </nav>
  </section>

  <?php Plugin::hook('site_list_before'); ?>

  <?php if (!empty($sites)): ?>
  <div class="k-grid"><?= ik_cards($sites, $ikSparks) ?></div>
  <?php if ($totalPages > 1): ?>
  <nav class="k-pager" aria-label="分页"><?= renderPagination($page, $totalPages, Theme::url('category_page', ['slug' => $slug, 'page' => '%d', 'sort' => $sort])) ?></nav>
  <?php endif; ?>
  <?php else: ?>
  <section class="k-box k-empty">
    <div class="k-glyph">0</div>
    <h3>这个分类还没有站点</h3>
    <p>看看别的分类，或者把你知道的好网站推荐给我们。</p>
    <div class="k-row">
      <a class="k-btn s" href="<?= Theme::url('home') ?>">回到首页</a>
      <?php if (setting('enable_submit', '1') === '1'): ?><a class="k-btn p" href="<?= Theme::url('submit') ?>">投稿收录</a><?php endif; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php Plugin::hook('site_list_after'); ?>
</main>
<?php Theme::partial('rail'); ?>
</div>

<?php Theme::partial('footer'); ?>
