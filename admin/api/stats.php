<?php
/**
 * 仪表盘统计接口（JSON）
 *
 * 数据来源与原 admin/index.php 一致：
 * SiteModel::getStats / CategoryModel::count / 近 7 天提交趋势 / 最近站点 / 点击排行。
 */
require_once __DIR__ . '/../bootstrap.php';
pearRequireLoginApi();

$siteModel = new SiteModel();
$catModel  = new CategoryModel();

$stats  = $siteModel->getStats();
$trend  = Database::query(
    "SELECT DATE(created_at) AS d, COUNT(*) AS c FROM " . table('sites') .
    " WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) GROUP BY DATE(created_at) ORDER BY d"
);
$recent = Database::query(
    "SELECT id, name, url, status, created_at FROM " . table('sites') .
    " ORDER BY created_at DESC LIMIT 8"
);
$topClick = $siteModel->getTopClicked(8);

// 趋势补全为连续 7 天（无数据的日期补 0），便于前端图表直接渲染
$trendMap = [];
foreach ($trend as $row) {
    $trendMap[$row['d']] = (int)$row['c'];
}
$trendSeries = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-{$i} day"));
    $trendSeries[] = ['date' => $date, 'count' => $trendMap[$date] ?? 0];
}

$fmtTop = [];
foreach ($topClick as $s) {
    $fmtTop[] = ['id' => (int)$s['id'], 'name' => $s['name'], 'clicks' => (int)($s['clicks'] ?? 0)];
}

pearJson([
    'success' => true,
    'data'    => [
        'total'         => (int)($stats['total'] ?? 0),
        'published'     => (int)($stats['published'] ?? 0),
        'pending'       => (int)($stats['pending'] ?? 0),
        'featured'      => (int)($stats['featured'] ?? 0),
        'totalViews'    => (int)($stats['total_views'] ?? 0),
        'totalClicks'   => (int)($stats['total_clicks'] ?? 0),
        'totalCategories' => $catModel->count(),
        'trend'         => $trendSeries,
        'recentSites'   => $recent,
        'topClick'      => $fmtTop,
        'system'        => [
            'php_version' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
            'pdo_drivers' => PDO::getAvailableDrivers(),
            'app_version' => defined('APP_VERSION') ? APP_VERSION : '1.0',
            'installed_at' => date('Y-m-d H:i:s', @filemtime(__DIR__ . '/../../install.lock') ?: @filemtime(__DIR__ . '/../../config/install.lock') ?: 0),
        ],
    ],
]);
