<?php
/**
 * 数据统计接口（JSON）
 *
 * 行为对齐原 admin/stats.php：总体统计、分类分布、权重分布、
 * 热门 Top10（点击/浏览）、近 30 天提交趋势。复用 SiteModel::getStats / getTopClicked。
 */
require_once __DIR__ . '/../bootstrap.php';
pearRequireLoginApi();

$siteModel = new SiteModel();

// 总体统计
$stats = $siteModel->getStats();

// 分类分布（仅侧边栏显示的分类）
$catDistribution = Database::query(
    "SELECT c.name, c.icon, c.slug, COUNT(s.id) AS count, SUM(s.views) AS views, SUM(s.clicks) AS clicks
     FROM " . table('categories') . " c
     LEFT JOIN " . table('sites') . " s ON c.id = s.category_id AND s.status='published'
     WHERE c.is_show=1
     GROUP BY c.id, c.name, c.icon, c.slug
     ORDER BY count DESC"
);

// 权重分布（百度PC）
$weight = Database::queryOne(
    "SELECT
       SUM(CASE WHEN br_pc >= 8 THEN 1 ELSE 0 END) AS pc_high,
       SUM(CASE WHEN br_pc >= 4 AND br_pc < 8 THEN 1 ELSE 0 END) AS pc_mid,
       SUM(CASE WHEN br_pc > 0 AND br_pc < 4 THEN 1 ELSE 0 END) AS pc_low,
       SUM(CASE WHEN br_pc = 0 THEN 1 ELSE 0 END) AS pc_zero
     FROM " . table('sites') . " WHERE status='published'"
) ?? [];

// 热门 Top10
$topClicked = $siteModel->getTopClicked(10);
$topViewed = Database::query(
    "SELECT id, name, url, views, clicks FROM " . table('sites') . " WHERE status='published' ORDER BY views DESC LIMIT 10"
);

// 近 30 天提交趋势
$monthlyTrend = Database::query(
    "SELECT DATE(created_at) AS d, COUNT(*) AS count FROM " . table('sites') .
    " WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY) GROUP BY DATE(created_at) ORDER BY d"
);

// ---- 组装输出 ----
$totalPublished = (int)($stats['published'] ?? 0);

$catList = [];
foreach ($catDistribution as $c) {
    $count = (int)$c['count'];
    $views = (int)$c['views'];
    $clicks = (int)$c['clicks'];
    $catList[] = [
        'name'  => $c['name'],
        'icon'  => $c['icon'],
        'count' => $count,
        'pct'   => $totalPublished > 0 ? round($count / $totalPublished * 100, 1) : 0,
        'views' => $views,
        'clicks'=> $clicks,
        'ctr'   => $views > 0 ? round($clicks / $views * 100, 1) : 0,
    ];
}

$fmtTop = function ($rows) {
    $out = [];
    foreach ($rows as $s) {
        $out[] = [
            'id'     => (int)$s['id'],
            'name'   => $s['name'],
            'views'  => (int)($s['views'] ?? 0),
            'clicks' => (int)($s['clicks'] ?? 0),
        ];
    }
    return $out;
};

// 30 天趋势补全为连续序列
$trendMap = [];
foreach ($monthlyTrend as $t) {
    $trendMap[$t['d']] = (int)$t['count'];
}
$trendSeries = [];
for ($i = 29; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-{$i} day"));
    $trendSeries[] = ['date' => $date, 'count' => $trendMap[$date] ?? 0];
}

$totalViews = (int)($stats['total_views'] ?? 0);
$totalClicks = (int)($stats['total_clicks'] ?? 0);

pearJson([
    'success' => true,
    'data' => [
        'total'       => (int)($stats['total'] ?? 0),
        'published'   => $totalPublished,
        'pending'     => (int)($stats['pending'] ?? 0),
        'featured'    => (int)($stats['featured'] ?? 0),
        'totalViews'  => $totalViews,
        'totalViewsText'  => formatNumber($totalViews),
        'totalClicks' => $totalClicks,
        'totalClicksText' => formatNumber($totalClicks),
        'ctr'         => $totalViews > 0 ? round($totalClicks / $totalViews * 100, 1) : 0,
        'weight'      => [
            'high' => (int)($weight['pc_high'] ?? 0),
            'mid'  => (int)($weight['pc_mid'] ?? 0),
            'low'  => (int)($weight['pc_low'] ?? 0),
            'zero' => (int)($weight['pc_zero'] ?? 0),
        ],
        'catDistribution' => $catList,
        'topClicked' => $fmtTop($topClicked),
        'topViewed'  => $fmtTop($topViewed),
        'monthlyTrend' => $trendSeries,
    ],
]);
