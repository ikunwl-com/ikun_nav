<?php
/**
 * 文章列表页模板
 * 支持按分类筛选（服务端过滤 + 分页），行式布局：[分类] 标题 …… 时间
 * 变量由 Route.php 注入：$articles $page $total $totalPages $perPage
 *                            $categories $settings $categoryCounts $categoryName
 */
Theme::partial('header');

$categoryName = $categoryName ?? '';
$categoryCounts = $categoryCounts ?? [];

// 后台配置的文章分类ID列表（决定分类筛选栏展示哪些分类）
$articleCatIdsStr = Plugin::config('article', 'category_ids', '');
$articleCatIds = [];
if ($articleCatIdsStr) {
    foreach (explode(',', $articleCatIdsStr) as $cid) {
        $cid = (int)trim($cid);
        if ($cid > 0) $articleCatIds[] = $cid;
    }
}

// 分类筛选栏：仅展示「已配置为文章分类」且有文章的导航分类
$navCategories = (new CategoryModel())->getAll();
$filterCategories = [];
foreach ($navCategories as $navCat) {
    // 若配置了文章分类，只保留配置内的；未配置则全部展示
    if (!empty($articleCatIds) && !in_array((int)$navCat['id'], $articleCatIds, true)) {
        continue;
    }
    $name = trim((string)($navCat['name'] ?? ''));
    if ($name === '' || !isset($categoryCounts[$name])) {
        continue;
    }
    $filterCategories[] = [
        'name'  => $name,
        'count' => $categoryCounts[$name],
    ];
}

// URL 工具：拼分类筛选链接（兼容动态/伪静态）
$baseListUrl = Rewrite::url('article_list');
$sep = strpos($baseListUrl, '?') !== false ? '&' : '?';
$catFilterUrl = function (string $cat = '') use ($baseListUrl, $sep) {
    if ($cat === '') return $baseListUrl;
    return $baseListUrl . $sep . 'cat=' . urlencode($cat);
};
?>

<div class="page-hero-header">
    <div class="container">
        <div class="page-hero-left">
            <div class="page-hero-icon">
                <i class="ti ti-article"></i>
            </div>
            <div class="page-hero-info">
                <h1><?= $categoryName ? Security::e($categoryName) : '文章专栏' ?></h1>
                <p class="page-hero-desc"><?= $categoryName ? '该分类共 ' . (int)$total . ' 篇文章' : '分享优质内容与行业见解，共 ' . (int)$total . ' 篇文章' ?></p>
            </div>
        </div>
    </div>
</div>

<div class="container">
    <div class="breadcrumb-bar">
        <nav class="breadcrumb">
            <a href="/">首页</a>
            <span class="separator">/</span>
            <a href="<?= Theme::eAttr($baseListUrl) ?>">文章专栏</a>
            <?php if ($categoryName): ?>
            <span class="separator">/</span>
            <span class="current"><?= Security::e($categoryName) ?></span>
            <?php endif; ?>
        </nav>
    </div>

    <!-- 分类筛选 -->
    <?php if (!empty($filterCategories)): ?>
    <div class="article-category-filter">
        <a href="<?= Theme::eAttr($catFilterUrl('')) ?>" class="filter-tag <?= $categoryName === '' ? 'active' : '' ?>">
            <i class="ti ti-apps"></i> 全部
        </a>
        <?php foreach ($filterCategories as $fc): ?>
        <a href="<?= Theme::eAttr($catFilterUrl($fc['name'])) ?>"
           class="filter-tag <?= $categoryName === $fc['name'] ? 'active' : '' ?>">
            <i class="ti ti-folder"></i> <?= Security::e($fc['name']) ?> <span class="filter-count"><?= (int)$fc['count'] ?></span>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- 文章列表（行式） -->
    <div class="article-list">
        <?php if (!empty($articles)): ?>
            <?php foreach ($articles as $article): ?>
            <a class="article-row" href="<?= Theme::eAttr(Rewrite::url('article', ['id' => (int)$article['id']])) ?>">
                <span class="article-row-main">
                    <?php if (!empty($article['category'])): ?>
                    <span class="article-row-cat"><?= Security::e($article['category']) ?></span>
                    <?php endif; ?>
                    <span class="article-row-title"><?= Theme::e($article['title']) ?></span>
                </span>
                <span class="article-row-date">
                    <i class="ti ti-calendar"></i> <?= formatDate($article['created_at']) ?>
                </span>
            </a>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="empty-state">
                <i class="ti ti-article"></i>
                <p class="empty-title"><?= $categoryName ? '该分类下暂无文章' : '暂无文章' ?></p>
            </div>
        <?php endif; ?>
    </div>

    <!-- 分页（始终生效，筛选分类时保留 cat 参数） -->
    <?php if ($totalPages > 1): ?>
    <?php
    $paginationUrl = $baseListUrl . $sep;
    if ($categoryName !== '') {
        $paginationUrl .= 'cat=' . urlencode($categoryName) . '&';
    }
    $paginationUrl .= 'page=%d';
    echo renderPagination($page, $totalPages, $paginationUrl);
    ?>
    <?php endif; ?>
</div>

<?php Theme::partial('footer'); ?>
