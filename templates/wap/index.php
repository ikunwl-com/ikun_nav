<?php
/**
 * wap 主题 - 首页
 * 版式：搜索 → 分类导航 → 站长推荐 → 自动收录 → 各分类列表
 * 变量由 Route.php 注入
 */
Theme::partial('header');
require_once __DIR__ . '/inc.php';

$mSiteModel = new SiteModel();
$mSiteName  = $settings['site_name'] ?? '懒人导航';
$mFeatured  = isset($featuredSites) && is_array($featuredSites) ? $featuredSites : array();
$mRanking   = isset($ranking) && is_array($ranking) ? $ranking : array();
$mToday     = date('Y-m-d');

$mBlocks = array();
foreach (($activeCats ?? array()) as $mI => $mCat) {
    $mRows = ($mI === 0 && !empty($currentSites))
        ? $currentSites
        : $mSiteModel->getCategorySites((int)$mCat['id'], (int)$perCategory, 'newest');
    if (!empty($mRows)) {
        $mBlocks[] = array($mCat, array_slice($mRows, 0, 8));
    }
}

// 自动收录：只列来访收录（来源 auto/wormhole），二次友链来访的排第一位，其余按收录时间倒序
// 老库还没升出 sites.source / last_visit_at 字段时，方法内部自动退化
$mNewest   = isset($mRanking['newest']) && is_array($mRanking['newest']) ? $mRanking['newest'] : array();
$mTimeline = method_exists($mSiteModel, 'getNewestAutoFirst')
    ? $mSiteModel->getNewestAutoFirst(15)
    : array_slice($mNewest, 0, 15);
$mTodayIn  = 0;
// 今日数量按区块里实际展示的条目算（含今天被回访的站，与格子显示的日期一致）
foreach ($mTimeline as $mR) {
    $mT = (string)($mR['published_at'] ?? '');
    if ($mT === '') $mT = (string)($mR['created_at'] ?? '');
    $mV = (string)($mR['last_visit_at'] ?? '');
    if ($mV !== '' && ($mT === '' || $mV > $mT)) $mT = $mV;
    if (substr($mT, 0, 10) === $mToday) {
        $mTodayIn++;
    }
}

$mTotalSites = (int)($siteStats['published'] ?? 0);

// 文章插件启用且有已发布文章时，分类网格末尾补一格「文章专栏」
$mArticleTotal = 0;
if (class_exists('ArticleModel')) {
    try {
        $mArticleTotal = (int)(new ArticleModel())->count('published');
    } catch (Throwable $e) {
        $mArticleTotal = 0;
    }
}
$mCatCells = count($categories) + ($mArticleTotal > 0 ? 1 : 0);
?>
<form class="m-search" action="<?= Theme::url('search') ?>" method="get" role="search">
  <input type="search" name="q" placeholder="搜站名、标签或网址" autocomplete="off" aria-label="搜索站点">
  <button type="submit">搜一下</button>
</form>
<?php
/*
 * 搜索框后的扩展位。
 * 导航条里已经有「投稿」，而核心会在这个钩子里再输出一个「提交站点」按钮
 * （class="submit-btn"，见 core/bootstrap.php），在 wap 里就重复了 ——
 * 这里只剔除核心那一个，插件注入的其他内容照常输出。
 */
ob_start();
Plugin::hook('search_bar_after');
$mSearchExtra = (string)ob_get_clean();
$mSearchExtra = preg_replace('#<a\b[^>]*class="[^"]*\bsubmit-btn\b[^"]*"[^>]*>.*?</a>#is', '', $mSearchExtra);
if (trim($mSearchExtra) !== '') {
    echo '<div class="m-hook">' . $mSearchExtra . '</div>';
}
?>

<?php Plugin::hook('site_list_before'); ?>

<?php if (!empty($categories)): ?>
<section id="cats">
  <h2 class="m-h">站点分类<span class="k">共 <?= $mTotalSites ?> 站 / <?= count($categories) ?> 类</span></h2>
  <div class="m-cats">
    <?php foreach ($categories as $mCat): ?><?= m_cat_cell($mCat) ?><?php endforeach; ?>
    <?php if ($mArticleTotal > 0): ?>
    <a class="m-cat" href="<?= Theme::eAttr(Rewrite::url('article_list')) ?>">
      <span class="n">文章专栏</span><span class="c"><?= $mArticleTotal ?> 篇</span>
    </a>
    <?php endif; ?>
    <?php /* 补位：让末行的格线是完整的，空位保持白底（不补会露出网格容器底色） */ ?>
    <?php for ($mFill = (3 - $mCatCells % 3) % 3; $mFill > 0; $mFill--): ?><span class="m-cat fill" aria-hidden="true"></span><?php endfor; ?>
  </div>
</section>
<?php endif; ?>

<?php if (!empty($mFeatured)): ?>
<section>
  <h2 class="m-h">站长推荐<span class="k"><?= count($mFeatured) ?> 个</span></h2>
  <div class="m-grid m-feat">
    <?php foreach ($mFeatured as $mS): ?><?= m_pick($mS) ?><?php endforeach; ?>
    <?php /* 补位：末行不满三格时补空格子，让格线是完整的一条 */ ?>
    <?php for ($mFill = (3 - count($mFeatured) % 3) % 3; $mFill > 0; $mFill--): ?><span class="m-cell fill" aria-hidden="true"></span><?php endfor; ?>
  </div>
</section>
<?php endif; ?>

<?php if (!empty($mTimeline)): ?>
<section id="auto">
  <h2 class="m-h">自动收录<span class="k"><?= $mTodayIn > 0 ? '今日 +' . (int)$mTodayIn . ' 条' : '最近 ' . count($mTimeline) . ' 条' ?></span></h2>
  <div class="m-grid m-auto">
    <?php foreach ($mTimeline as $mS): ?><?php $mSrc = (string)($mS['source'] ?? ''); ?><?= m_auto_cell($mS, $mSrc === 'auto' ? '友链' : ($mSrc === 'wormhole' ? '虫洞' : '')) ?><?php endforeach; ?>
    <?php /* 补位：末行不满三格时补空格子，让格线是完整的一条（同分类网格的做法） */ ?>
    <?php for ($mFill = (3 - count($mTimeline) % 3) % 3; $mFill > 0; $mFill--): ?><span class="m-cell fill" aria-hidden="true"></span><?php endfor; ?>
  </div>
</section>
<?php endif; ?>

<?php foreach ($mBlocks as $mB): list($mCat, $mRows) = $mB; ?>
<section id="cat-<?= Theme::eAttr($mCat['slug']) ?>">
  <?php $mRest = (int)$mCat['site_count'] - count($mRows); ?>
  <h2 class="m-h">
    <?= Theme::e($mCat['name']) ?><span class="k"><?= (int)$mCat['site_count'] ?> 站</span>
    <a class="more" href="<?= Theme::url('category', array('slug' => $mCat['slug'])) ?>"><?= $mRest > 0 ? '还有 ' . $mRest . ' &rsaquo;' : '全部 &rsaquo;' ?></a>
  </h2>
  <div class="m-list<?= m_show_domain() ? '' : ' no-dom' ?>"><?= m_items($mRows) ?></div>
</section>
<?php endforeach; ?>

<?php if (empty($mBlocks)): ?>
<section class="m-empty">
  <div class="g">0</div>
  <h3>还没有收录站点</h3>
  <p>后台添加分类和站点后，这里会按分类列出。</p>
</section>
<?php endif; ?>

<?php
/*
 * 后台「模块管理」里的模块默认不在 wap 输出。
 * 这些模块通常是给宽屏主题排的（底部导航条、广告位之类），放进 480px 窄栏里
 * 既和顶部导航重复、又破坏版式；站长真要用，在「主题设置」里打开开关即可。
 */
if (class_exists('ModuleModel') && Theme::config('show_modules', '0') === '1'):
?>
<div class="m-plug"><?php modules_all(); ?></div>
<?php endif; ?>

<?php Plugin::hook('site_list_after'); ?>

<?php Theme::partial('footer'); ?>
