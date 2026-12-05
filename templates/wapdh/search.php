<?php
/**
 * wapdh 主题 - 搜索页
 * 变量由 Route.php 注入
 */
require_once __DIR__ . '/inc.php';

if (!function_exists('w_highlight')) {
    /** 先转义再高亮，避免关键词里的尖括号变成 HTML */
    function w_highlight($text, $keyword)
    {
        $escaped = htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
        if ($keyword === '') {
            return $escaped;
        }
        $kw = preg_quote(htmlspecialchars((string)$keyword, ENT_QUOTES, 'UTF-8'), '/');
        $out = preg_replace('/(' . $kw . ')/iu', '<mark>$1</mark>', $escaped);
        return $out === null ? $escaped : $out;
    }
}

Theme::partial('header');
$wKw = (string)($keyword ?? '');
?>
<main id="wMain">
  <section class="w-ph">
    <h1>搜索<?php if ($wKw !== ''): ?><span class="w-k"><?= (int)$total ?> 条结果</span><?php endif; ?></h1>
    <p>站内搜的是站点名称、描述、标签和网址。想搜全网，把关键词贴到下面再用外部引擎。</p>
    <form class="w-search" action="<?= Theme::url('search') ?>" method="get" role="search">
      <label for="wSearchInput">关键词</label>
      <input type="search" name="q" id="wSearchInput" value="<?= Theme::eAttr($wKw) ?>" placeholder="站名、标签或网址" autocomplete="off" aria-label="搜索站点">
      <button type="submit">回车 / 查</button>
    </form>
  </section>

  <?php if (!empty($sites)): ?>
  <div class="w-bar">
    <b>结果</b>
    <span>「<?= Theme::e($wKw) ?>」共 <?= (int)$total ?> 个站点</span>
    <span class="w-gap"></span>
    <?php if ((int)$totalPages > 1): ?><span>第 <?= (int)$page ?> / <?= (int)$totalPages ?> 页</span><?php endif; ?>
  </div>
  <div class="w-list<?= w_show_domain() ? '' : ' no-dom' ?>">
    <?php foreach ($sites as $wS) {
        echo w_item($wS, w_highlight((string)$wS['name'], $wKw));
    } ?>
  </div>
  <?php
  $wSearchBase = Theme::url('search');
  $wPagerBase  = $wSearchBase . (strpos($wSearchBase, '?') === false ? '?' : '&') . 'q=' . urlencode($wKw) . '&page=%d';
  echo w_pager($page, $totalPages, $wPagerBase);
  ?>
  <?php elseif ($wKw !== ''): ?>
  <section class="w-empty">
    <div class="w-glyph"><?= (int)($siteStats['published'] ?? 0) ?> / 0</div>
    <h3>站内没有「<?= Theme::e($wKw) ?>」</h3>
    <p>换个更短的关键词试试；这个站还没被收录的话，欢迎站长来投稿。</p>
    <div class="w-row">
      <a class="w-btn" href="https://www.baidu.com/s?wd=<?= urlencode($wKw) ?>" target="_blank" rel="noopener">用百度搜</a>
      <a class="w-btn s" href="https://www.bing.com/search?q=<?= urlencode($wKw) ?>" target="_blank" rel="noopener">用 Bing 搜</a>
      <?php if (setting('enable_submit', '1') === '1'): ?><a class="w-btn s" href="<?= Theme::url('submit') ?>">提交收录</a><?php endif; ?>
    </div>
  </section>
  <?php else: ?>
  <section class="w-empty">
    <div class="w-glyph"><?= (int)($siteStats['published'] ?? 0) ?></div>
    <h3>输入关键词开始搜索</h3>
    <p>当前站内共有 <?= (int)($siteStats['published'] ?? 0) ?> 个站点可搜。</p>
  </section>
  <?php endif; ?>
</main>

<?php Theme::partial('footer'); ?>
