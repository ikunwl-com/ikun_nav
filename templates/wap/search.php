<?php
/**
 * wap 主题 - 搜索页
 * 变量由 Route.php 注入：$keyword $sites $page $total $totalPages $perPage
 */
require_once __DIR__ . '/inc.php';

if (!function_exists('m_highlight')) {
    /** 先转义再高亮，关键词里的尖括号不会变成 HTML */
    function m_highlight($text, $keyword)
    {
        $escaped = htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
        if ($keyword === '') {
            return $escaped;
        }
        $kw  = preg_quote(htmlspecialchars((string)$keyword, ENT_QUOTES, 'UTF-8'), '/');
        $out = preg_replace('/(' . $kw . ')/iu', '<mark>$1</mark>', $escaped);
        return $out === null ? $escaped : $out;
    }
}

Theme::partial('header');

$mKw    = (string)($keyword ?? '');
$mStart = ((int)$page - 1) * (int)$perPage + 1;
?>
<form class="m-search" action="<?= Theme::url('search') ?>" method="get" role="search">
  <input type="search" name="q" value="<?= Theme::eAttr($mKw) ?>" placeholder="搜站名、标签或网址" autocomplete="off" aria-label="搜索站点">
  <button type="submit">搜一下</button>
</form>

<?php if (!empty($sites)): ?>
<h2 class="m-h">
  「<?= Theme::e($mKw) ?>」<span class="k">共 <?= (int)$total ?> 个站点</span>
  <?php if ((int)$totalPages > 1): ?><span class="k right"><?= (int)$page ?>/<?= (int)$totalPages ?> 页</span><?php endif; ?>
</h2>
<div class="m-list">
  <?php $mNo = $mStart; foreach ($sites as $mS): ?>
  <?= m_item($mS, $mNo++, m_highlight($mS['name'], $mKw)) ?>
  <?php endforeach; ?>
</div>
<?php
$mSearchBase = Theme::url('search');
$mPagerBase  = $mSearchBase . (strpos($mSearchBase, '?') === false ? '?' : '&') . 'q=' . urlencode($mKw) . '&page=%d';
echo m_pager($page, $totalPages, $mPagerBase);
?>

<?php elseif ($mKw !== ''): ?>
<section class="m-empty">
  <div class="g">0</div>
  <h3>站内没有「<?= Theme::e($mKw) ?>」</h3>
  <p>换个更短的关键词试试；这个站还没被收录的话，欢迎站长来投稿。</p>
  <div class="m-btns">
    <a class="m-btn sec" href="https://www.baidu.com/s?wd=<?= urlencode($mKw) ?>" target="_blank" rel="noopener">百度搜</a>
    <a class="m-btn sec" href="https://www.bing.com/search?q=<?= urlencode($mKw) ?>" target="_blank" rel="noopener">Bing 搜</a>
    <?php if (setting('enable_submit', '1') === '1'): ?><a class="m-btn sec" href="<?= Theme::url('submit') ?>">提交收录</a><?php endif; ?>
  </div>
</section>

<?php else: ?>
<section class="m-empty">
  <div class="g">?</div>
  <h3>输入关键词开始搜索</h3>
  <p>站内搜的是站点名称、描述、标签和网址，当前共有 <?= (int)($siteStats['published'] ?? 0) ?> 个站点可搜。</p>
</section>
<?php endif; ?>

<?php Theme::partial('footer'); ?>
