<?php
/**
 * wapdh 主题 - 首页
 * 版式：抬头 → 搜索 → 分类索引 → 推荐 → 最新 → 排行 → 各分类目录
 * 变量由 Route.php 注入
 */
Theme::partial('header');
require_once __DIR__ . '/inc.php';

$wSiteModel = new SiteModel();
$wSiteName  = $settings['site_name'] ?? '懒人导航';
$wFeatured  = isset($featuredSites) && is_array($featuredSites) ? $featuredSites : array();
$wRanking   = isset($ranking) && is_array($ranking) ? $ranking : array();
$wToday     = date('Y-m-d');

// 各分类的条目：第一类直接用 Route 给的 currentSites，其余现查
$wBlocks = array();
foreach (($activeCats ?? array()) as $wI => $wCat) {
    $wRows = ($wI === 0 && !empty($currentSites))
        ? $currentSites
        : $wSiteModel->getCategorySites((int)$wCat['id'], (int)$perCategory, 'newest');
    if (!empty($wRows)) {
        $wBlocks[] = array($wCat, $wRows);
    }
}

// 今日收录：按 published_at（老数据回退 created_at），没有今天的就退回最近几条
$wNewest  = isset($wRanking['newest']) && is_array($wRanking['newest']) ? $wRanking['newest'] : array();
$wTodayIn = array();
foreach ($wNewest as $wR) {
    $wT = (string)($wR['published_at'] ?? '');
    if ($wT === '') $wT = (string)($wR['created_at'] ?? '');
    if (substr($wT, 0, 10) === $wToday) $wTodayIn[] = $wR;
}
$wTimeline = !empty($wTodayIn) ? $wTodayIn : array_slice($wNewest, 0, 8);

// 排行：按浏览
$wHot = array();
foreach ((isset($wRanking['hottest']) ? $wRanking['hottest'] : array()) as $wR) {
    if ((int)($wR['views'] ?? 0) > 0) $wHot[] = $wR;
    if (count($wHot) >= 8) break;
}
?>
<main id="wMain">
  <section class="w-hero">
    <h1><?= Theme::e($wSiteName) ?></h1>
    <?php if (!empty($settings['site_slogan'])): ?>
    <p class="w-lead"><?= Theme::e($settings['site_slogan']) ?></p>
    <?php endif; ?>
    <p class="w-meta">
      收录 <b><?= number_format((int)($siteStats['published'] ?? 0)) ?></b> 站
      <span>·</span> 分类 <b><?= count($categories) ?></b>
      <?php if (!empty($wTodayIn)): ?><span>·</span> 今日新增 <b><?= count($wTodayIn) ?></b><?php endif; ?>
      <span>·</span> 总浏览 <b><?= Theme::e(formatNumber((int)($siteStats['total_views'] ?? 0))) ?></b>
    </p>
    <form class="w-search" action="<?= Theme::url('search') ?>" method="get" role="search">
      <label for="wSearchInput">搜索</label>
      <input type="search" name="q" id="wSearchInput" placeholder="站名、标签或网址" autocomplete="off" aria-label="搜索站点">
      <button type="submit">回车 / 查</button>
    </form>
    <?php /* 搜索框后的扩展位：核心和插件经此钩子注入按钮，主题不写死 */ ?>
    <?php Plugin::hook('search_bar_after'); ?>
  </section>

  <?php if (!empty($categories)): ?>
  <nav class="w-idx" aria-label="分类索引">
    <b>分类</b>
    <?php foreach ($categories as $wCat): ?>
    <a href="<?= Theme::url('category', array('slug' => $wCat['slug'])) ?>"><?= Theme::e($wCat['name']) ?><sup><?= (int)$wCat['site_count'] ?></sup></a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>

  <?php Plugin::hook('site_list_before'); ?>

  <?php if (!empty($wFeatured)): ?>
  <section class="w-sec" id="picks">
    <h2 class="w-h2">站长推荐<span class="w-k"><?= count($wFeatured) ?></span><i class="w-ln"></i></h2>
    <div class="w-picks">
      <?php foreach ($wFeatured as $wS) echo w_pick($wS); ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if (!empty($wTimeline)): ?>
  <section class="w-sec" id="latest">
    <h2 class="w-h2"><?= !empty($wTodayIn) ? '今日收录' : '最近收录' ?><span class="w-k"><?= count($wTimeline) ?></span><i class="w-ln"></i></h2>
    <div class="w-tl">
      <?php foreach ($wTimeline as $wS):
          $wT = (string)($wS['published_at'] ?? '');
          if ($wT === '') $wT = (string)($wS['created_at'] ?? '');
      ?>
      <a href="<?= Theme::eAttr(w_url($wS)) ?>">
        <time datetime="<?= Theme::eAttr($wT) ?>"><?= Theme::e(w_date($wT) ?: '--') ?></time>
        <b><?= Theme::e($wS['name'] ?? '') ?></b>
        <small><?= Theme::e(w_no($wS['id'] ?? 0)) ?></small>
      </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if (!empty($wHot)): ?>
  <section class="w-sec" id="rank">
    <h2 class="w-h2">浏览排行<span class="w-k">TOP <?= count($wHot) ?></span><i class="w-ln"></i></h2>
    <div class="w-rank">
      <?php foreach ($wHot as $wI => $wS): ?>
      <a class="w-r" href="<?= Theme::eAttr(w_url($wS)) ?>">
        <i><?= sprintf('%02d', $wI + 1) ?></i>
        <b><?= Theme::e($wS['name'] ?? '') ?></b>
        <small><?= Theme::e(formatNumber((int)($wS['views'] ?? 0))) ?></small>
      </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php foreach ($wBlocks as $wB): list($wCat, $wRows) = $wB; ?>
  <section class="w-sec" id="cat-<?= Theme::eAttr($wCat['slug']) ?>">
    <h2 class="w-h2">
      <?= Theme::e($wCat['name']) ?><span class="w-k"><?= (int)$wCat['site_count'] ?></span><i class="w-ln"></i>
      <?php $wRest = (int)$wCat['site_count'] - count($wRows); ?>
      <a class="w-more" href="<?= Theme::url('category', array('slug' => $wCat['slug'])) ?>"><?= $wRest > 0 ? '还有 ' . $wRest . ' 站 →' : '全部 →' ?></a>
    </h2>
    <div class="w-list<?= w_show_domain() ? '' : ' no-dom' ?>"><?= w_items($wRows) ?></div>
  </section>
  <?php endforeach; ?>

  <?php if (empty($wBlocks)): ?>
  <section class="w-sec w-empty">
    <div class="w-glyph">0</div>
    <h3>还没有收录站点</h3>
    <p>后台添加分类和站点后，这里会按分类列出。</p>
  </section>
  <?php endif; ?>

  <?php if (class_exists('ModuleModel')): ?>
  <div class="w-plug"><?php modules_all(); ?></div>
  <?php endif; ?>

  <?php Plugin::hook('site_list_after'); ?>
</main>

<?php Theme::partial('footer'); ?>
