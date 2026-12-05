<?php
/**
 * 主题模板 - 搜索页
 * 变量由 Route.php 注入
 */
require_once __DIR__ . '/inc.php';

if (!function_exists('highlightSearch')) {
    /** 搜索结果高亮：先转义再高亮，防止 XSS */
    function highlightSearch(string $text, string $keyword): string {
        $escaped = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        if ($keyword === '') {
            return $escaped;
        }
        $kw = preg_quote(htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8'), '/');
        return preg_replace('/(' . $kw . ')/iu', '<mark>$1</mark>', $escaped);
    }
}

Theme::partial('header');
$ikSparks = !empty($sites) ? (new SiteModel())->getDailyViewsBatch(array_column($sites, 'id'), 7) : [];
?>
<div class="k-page">
<main class="k-main">
  <section class="k-box k-search">
    <div class="k-groups" id="ikGroups" role="tablist"></div>
    <div class="k-engs" id="ikEngines"></div>
    <form class="k-sbox" action="<?= Theme::url('search') ?>" method="GET" onsubmit="event.preventDefault(); triggerSearch();">
      <input type="search" name="q" id="searchInput" value="<?= Theme::eAttr($keyword) ?>" placeholder="搜索站点名称、标签或网址" aria-label="搜索" autocomplete="off">
      <button type="submit">搜 索</button>
    </form>
  </section>

  <?php if (!empty($sites)): ?>
  <section class="k-box k-sq">
    <h1>「<em><?= Theme::e($keyword) ?></em>」的站内结果</h1>
    <p>共 <?= (int)$total ?> 个站点<?= $totalPages > 1 ? ' · 第 ' . (int)$page . ' / ' . (int)$totalPages . ' 页' : '' ?></p>
  </section>
  <div class="k-grid">
    <?php foreach ($sites as $s) {
        echo ik_card($s, $ikSparks, false, highlightSearch((string)$s['name'], $keyword), highlightSearch((string)($s['description'] ?: getDisplayDomain($s['url'])), $keyword));
    } ?>
  </div>
  <?php if ($totalPages > 1): ?>
  <?php $searchBase = Theme::url('search'); ?>
  <nav class="k-pager" aria-label="分页"><?= renderPagination($page, $totalPages, $searchBase . (strpos($searchBase, '?') === false ? '?' : '&') . 'q=' . urlencode($keyword) . '&page=%d') ?></nav>
  <?php endif; ?>
  <?php elseif ($keyword !== ''): ?>
  <section class="k-box k-empty">
    <div class="k-glyph">0 / <?= (int)$siteStats['published'] ?></div>
    <h3>站内没找到「<?= Theme::e($keyword) ?>」</h3>
    <p>换个更短的关键词，或者直接用外部引擎搜。这个站还没被收录的话，欢迎站长来投稿。</p>
    <div class="k-row">
      <a class="k-btn p" href="https://www.baidu.com/s?wd=<?= urlencode($keyword) ?>" target="_blank" rel="noopener">去百度搜「<?= Theme::e($keyword) ?>」</a>
      <a class="k-btn s" href="https://www.bing.com/search?q=<?= urlencode($keyword) ?>" target="_blank" rel="noopener">去 Bing 搜</a>
      <?php if (setting('enable_submit', '1') === '1'): ?><a class="k-btn s" href="<?= Theme::url('submit') ?>">投稿收录</a><?php endif; ?>
    </div>
  </section>
  <?php else: ?>
  <section class="k-box k-empty">
    <div class="k-glyph"><?= (int)$siteStats['published'] ?></div>
    <h3>输入关键词开始搜索</h3>
    <p>支持搜索站点名称、标签和描述；切到上面的外部引擎可以直接搜全网。</p>
  </section>
  <?php endif; ?>
</main>
<?php Theme::partial('rail'); ?>
</div>

<?php Theme::partial('footer'); ?>
