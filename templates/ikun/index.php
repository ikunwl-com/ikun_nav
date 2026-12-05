<?php
/**
 * 主题模板 - 首页
 * 变量由 Route.php 注入
 */
Theme::partial('header');
require_once __DIR__ . '/inc.php';

$ikSiteModel = new SiteModel();
$ikSparks = isset($sparks) && is_array($sparks) ? $sparks : [];
$ikChanges = isset($rankChanges) && is_array($rankChanges) ? $rankChanges : [];
$ikFeaturedIds = array_map('intval', array_column($featuredSites ?? [], 'id'));

// 多分类区块：Route 只给了第一个分类，这里按后台「首页分类数 / 每类条数」补齐
$ikBlocks = [];
foreach ($activeCats ?? [] as $i => $cat) {
    $rows = ($i === 0 && !empty($currentSites)) ? $currentSites : $ikSiteModel->getCategorySites((int)$cat['id'], (int)$perCategory, 'newest');
    if (!empty($rows)) $ikBlocks[] = [$cat, $rows];
}
$ikMissing = [];
foreach ($ikBlocks as $b) {
    foreach ($b[1] as $r) {
        if (!isset($ikSparks[(int)$r['id']])) $ikMissing[] = (int)$r['id'];
    }
}
if (!empty($ikMissing)) $ikSparks += $ikSiteModel->getDailyViewsBatch(array_unique($ikMissing), 7);

// 今日收录：按 published_at（老数据回退 created_at）
$ikToday = [];
$ikTodayDate = date('Y-m-d');
foreach ($ranking['newest'] ?? [] as $r) {
    $t = $r['published_at'] ?? '';
    if ($t === '' || $t === null) $t = $r['created_at'] ?? '';
    if (substr((string)$t, 0, 10) === $ikTodayDate) $ikToday[] = [$r, (string)$t];
}
$ikTimeline = $ikToday;
if (empty($ikTimeline)) {
    foreach (array_slice($ranking['newest'] ?? [], 0, 6) as $r) {
        $ikTimeline[] = [$r, (string)(($r['published_at'] ?? '') ?: ($r['created_at'] ?? ''))];
    }
}
?>
<div class="k-page">
<main class="k-main">
  <section class="k-box k-search">
    <div class="k-groups" id="ikGroups" role="tablist"></div>
    <div class="k-engs" id="ikEngines"></div>
    <div class="k-sbox">
      <input type="search" id="searchInput" placeholder="搜索站点名称、标签或网址" aria-label="搜索" autocomplete="off">
      <button type="button" onclick="triggerSearch()">搜 索</button>
    </div>
    <?php /* 搜索栏之后的扩展位：「提交站点」按钮等由核心和各插件经此钩子注入，不要写死 */ ?>
    <?php Plugin::hook('search_bar_after'); ?>
    <div class="k-recent" id="ikRecent" hidden>
      <span class="k-recent-h">最近访问</span>
      <div class="k-recent-list" id="ikRecentList"></div>
      <button type="button" id="ikRecentClear">清空</button>
    </div>
  </section>

  <?php if (!empty($ikTimeline)): ?>
  <section class="k-box k-tl">
    <div class="k-tl-h">
      <h2><?= !empty($ikToday) ? '今日收录' : '最近收录' ?></h2>
      <span class="k-live"><?= !empty($ikToday) ? '今天已收录 ' . count($ikToday) . ' 站' : '今天还没有新收录' ?></span>
    </div>
    <ol>
      <?php foreach ($ikTimeline as $item): list($r, $t) = $item; ?>
      <li><a href="<?= Theme::eAttr(ik_site_url($r)) ?>" style="<?= ik_cc_style((int)$r['category_id']) ?>">
        <time datetime="<?= Theme::eAttr($t) ?>"><?= !empty($ikToday) ? Theme::e(substr($t, 11, 5)) : Theme::e(substr($t, 5, 5)) ?></time>
        <i class="k-dot"></i><span><?= Theme::e($r['name']) ?></span><small><?= Theme::e(ik_no((int)$r['id'])) ?></small>
      </a></li>
      <?php endforeach; ?>
    </ol>
  </section>
  <?php endif; ?>

  <?php Plugin::hook('site_list_before'); ?>

  <?php if (!empty($featuredSites)): ?>
  <section>
    <div class="k-sec-h"><h2><i class="k-sec-i">荐</i>站长推荐</h2></div>
    <div class="k-grid"><?php foreach ($featuredSites as $s) echo ik_card($s, $ikSparks, true); ?></div>
  </section>
  <?php endif; ?>

  <section>
    <div class="k-sec-h"><h2><i class="k-sec-i">榜</i>收录排行</h2></div>
    <div class="k-boards">
      <?php
      // [标题, 取值字段, 空状态说明]；取值为 0 的站点不上榜，全为 0 时显示说明
      $ikBoards = [
        'newest'        => ['最新收录', '', '还没有收录站点'],
        'hottest'       => ['最热站点', 'views', '还没有浏览记录'],
        'mostClicksIn'  => ['最多点入', 'clicks_in', '还没有从外站点进来的访客，站长挂上友链后这里会有数据'],
        'mostClicksOut' => ['最多点出', 'clicks_out', '还没有访客从本站点出去'],
      ];
      foreach ($ikBoards as $k => $bd):
        list($t, $field, $emptyText) = $bd;
        $rows = [];
        foreach ($ranking[$k] ?? [] as $r) {
          if ($field === '' || (int)($r[$field] ?? 0) > 0) $rows[] = $r;
          if (count($rows) >= 6) break;
        }
      ?>
      <section class="k-box k-board">
        <h3><?= $t ?></h3>
        <?php if (empty($rows)): ?>
        <p class="k-board-empty"><?= $emptyText ?></p>
        <?php else: foreach ($rows as $i => $s): ?>
        <a href="<?= Theme::eAttr(ik_site_url($s)) ?>">
          <i class="k-rn<?= $i < 3 ? ' m' . ($i + 1) : '' ?>"><?= $i + 1 ?></i>
          <span><?= Theme::e($s['name']) ?></span>
          <?= $k === 'newest' ? '' : ik_mv(isset($ikChanges[$k]) ? ($ikChanges[$k][(int)$s['id']] ?? null) : null) ?>
          <small><?= $field === '' ? Theme::e(ik_no((int)$s['id'])) : formatNumber((int)$s[$field]) ?></small>
        </a>
        <?php endforeach; endif; ?>
      </section>
      <?php endforeach; ?>
    </div>
  </section>

  <?php foreach ($ikBlocks as $b): list($cat, $rows) = $b; ?>
  <section id="cat-<?= Theme::eAttr($cat['slug']) ?>" style="<?= ik_cc_style((int)$cat['id']) ?>">
    <div class="k-sec-h">
      <h2><i class="k-sec-i cc ti ti-<?= Theme::eAttr($cat['icon'] ?: 'folder') ?>"></i><?= Theme::e($cat['name']) ?></h2>
      <span class="k-sp"></span>
      <?php $ikRest = (int)$cat['site_count'] - count($rows); ?>
      <a class="k-more" href="<?= Theme::url('category', ['slug' => $cat['slug']]) ?>"><?= $ikRest > 0 ? '还有 ' . $ikRest . ' 个 →' : '进入分类 →' ?></a>
    </div>
    <div class="k-grid"><?= ik_cards($rows, $ikSparks, $ikFeaturedIds) ?></div>
  </section>
  <?php endforeach; ?>

  <?php if (empty($ikBlocks)): ?>
  <section class="k-box k-empty"><h3>还没有收录站点</h3><p>后台添加分类和站点后，这里会按分类展示。</p></section>
  <?php endif; ?>

  <div class="k-modules"><?php modules_all(); ?></div>
  <?php Plugin::hook('site_list_after'); ?>
</main>
<?php Theme::partial('rail'); ?>
</div>

<?php Theme::partial('footer'); ?>
