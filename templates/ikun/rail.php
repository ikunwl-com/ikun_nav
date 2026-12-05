<?php
/**
 * 右栏：申请收录、收录统计、日/周/月点入榜、热门文章、友链模块、侧栏广告位
 * 首页由 Route 传 $periodRanking / $rankChanges / $sparks；其他页面在这里补查
 */
require_once __DIR__ . '/inc.php';
$ikSiteModel = new SiteModel();
if (!isset($siteStats)) $siteStats = $ikSiteModel->getStats();
if (!isset($periodRanking)) {
    $periodRanking = [
        'day'   => $ikSiteModel->getPeriodRanking(1, 8),
        'week'  => $ikSiteModel->getPeriodRanking(7, 8),
        'month' => $ikSiteModel->getPeriodRanking(30, 8),
    ];
}
$ikChanges = isset($rankChanges) && is_array($rankChanges) ? $rankChanges : [];
$ikSiteUrl = trim((string)($settings['site_url'] ?? '')) !== '' ? $settings['site_url'] : getSiteUrl('/');
$ikSiteName = $settings['site_name'] ?? '懒人导航';
$ikHotArticles = class_exists('ArticleModel') ? ArticleModel::collectForModule('hot', 5) : [];
?>
<aside class="k-rail">
  <?php if (setting('enable_submit', '1') === '1'): ?>
  <section class="k-box k-w k-apply">
    <h3>申请收录<span class="k-ok"><?= setting('need_review', '1') === '1' ? '人工审核' : '提交即上架' ?></span></h3>
    <ol><li>在你的网站挂上本站友链</li><li>提交网址，自动抓取标题和描述</li><li>审核通过后上架，获得收录编号</li></ol>
    <code class="k-fcode" id="ikLinkCode">&lt;a href="<?= Theme::e($ikSiteUrl) ?>" target="_blank"&gt;<?= Theme::e($ikSiteName) ?>&lt;/a&gt;</code>
    <div class="k-apply-b"><a class="k-btn p" href="<?= Theme::url('submit') ?>"><i class="ti ti-plus"></i> 提交网址</a><button type="button" class="k-btn s" data-copy="#ikLinkCode">复制友链</button></div>
  </section>
  <?php endif; ?>

  <section class="k-box k-w">
    <h3>收录统计</h3>
    <div class="k-stats">
      <div><b><?= number_format((int)$siteStats['published']) ?></b><span>收录网址</span></div>
      <div><b><?= number_format((int)$siteStats['pending']) ?></b><span>待审核</span></div>
      <div><b><?= formatNumber((int)$siteStats['total_views']) ?></b><span>总浏览</span></div>
      <div><b><?= number_format((int)$siteStats['featured']) ?></b><span>站长推荐</span></div>
    </div>
  </section>

  <?php Plugin::hook('sidebar_top'); ?>

  <section class="k-box k-w" data-tabs>
    <h3>点入榜
      <span class="k-mini" role="tablist">
        <?php foreach (['day' => '日', 'week' => '周', 'month' => '月'] as $k => $t): ?>
        <button type="button" role="tab" data-tab="<?= $k ?>" class="<?= $k === 'week' ? 'on' : '' ?>" aria-selected="<?= $k === 'week' ? 'true' : 'false' ?>"><?= $t ?></button>
        <?php endforeach; ?>
      </span>
    </h3>
    <?php foreach (['day', 'week', 'month'] as $k): $rows = $periodRanking[$k] ?? []; ?>
    <div class="k-rk" data-panel="<?= $k ?>"<?= $k === 'week' ? '' : ' hidden' ?>>
      <?php if (empty($rows)): ?>
      <p class="k-none">这段时间还没有点入数据</p>
      <?php else: foreach ($rows as $i => $s): ?>
      <a href="<?= Theme::eAttr(ik_site_url($s)) ?>">
        <i class="k-rn<?= $i < 3 ? ' m' . ($i + 1) : '' ?>"><?= $i + 1 ?></i>
        <span><?= Theme::e($s['name']) ?></span>
        <?= ik_mv(isset($ikChanges[$k]) ? ($ikChanges[$k][(int)$s['id']] ?? null) : null) ?>
        <small><?= formatNumber((int)$s['period_views']) ?></small>
      </a>
      <?php endforeach; endif; ?>
    </div>
    <?php endforeach; ?>
  </section>

  <?php if (!empty($ikHotArticles)): ?>
  <section class="k-box k-w">
    <h3>热门文章</h3>
    <div class="k-arts">
      <?php foreach ($ikHotArticles as $a): ?>
      <a href="<?= Theme::eAttr($a['url'] ?? '#') ?>"><?= Theme::e($a['name'] ?? '') ?></a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php module('friendlink'); ?>
  <?php Plugin::hook('sidebar_bottom'); ?>
</aside>
