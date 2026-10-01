<?php
/**
 * 操作日志查看接口（JSON）
 *
 * 只读查看核心日志文件（data/logs/YYYYMMDD/{channel}.log）。
 * 日志按天分目录，支持按日期 + 频道过滤，支持关键字搜索。
 * 权限：与管理接口一致（pearRequireLoginApi），只读、无任何写操作。
 *
 * GET ?action=channels          频道分组（来自 Logger::coreChannels()）+ 可用日期列表
 * GET ?action=list              日志列表
 *      &date=20260930           日期（YYYYMMDD，默认今天）
 *      &channel=admin_auth      频道（空 = 全部频道）
 *      &keyword=xxx             行内关键字过滤
 *      &page=1&limit=50         分页
 */

require_once __DIR__ . '/../bootstrap.php';

pearRequireLoginApi();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// ===================== POST（写操作，需 CSRF） =====================
if ($method === 'POST') {
    pearVerifyCsrf();
    $action = $_POST['action'] ?? '';

    // 删除某天的日志（date 必填）；可指定 channel 只删该频道文件
    if ($action === 'delete') {
        $date = preg_replace('/[^0-9]/', '', (string)($_POST['date'] ?? ''));
        if (!preg_match('/^\d{8}$/', $date)) {
            pearJson(['success' => false, 'message' => '日期格式错误'], 400);
        }
        $channel = preg_replace('/[^a-z0-9_\-]/', '', strtolower((string)($_POST['channel'] ?? '')));
        $base    = navlog_baseDir();
        $dayDir  = $base . '/' . $date;
        if (!is_dir($dayDir)) {
            pearJson(['success' => false, 'message' => '该日期无日志目录'], 404);
        }
        // 禁止删除今天的日志目录（今天的还在持续写入）
        if ($channel === '' && $date === date('Ymd')) {
            pearJson(['success' => false, 'message' => '今天的日志仍在写入，不能整日删除；可按频道删除单个文件'], 400);
        }
        $removed = 0;
        if ($channel !== '') {
            // 只删单个频道文件
            $f = $dayDir . '/' . $channel . '.log';
            if (is_file($f) && @unlink($f)) $removed = 1;
        } else {
            // 删除整天目录
            foreach (scandir($dayDir) ?: [] as $f) {
                if (substr($f, -4) === '.log' && @unlink($dayDir . '/' . $f)) $removed++;
            }
            // 目录空了才移除目录本身（rmdir 对非空目录会安全失败）
            if ($removed > 0) @rmdir($dayDir);
        }
        Logger::log('admin_setting', "[Pear] 删除日志 date={$date} channel={$channel} 文数={$removed} admin_id=" . ($_SESSION['admin_id'] ?? '未知'));
        pearJson(['success' => true, 'message' => '已删除 ' . $removed . ' 个日志文件', 'removed' => $removed]);
    }

    pearJson(['success' => false, 'message' => '未知操作'], 400);
}

if ($method !== 'GET') {
    pearJson(['success' => false, 'message' => '仅支持 GET'], 405);
}

/**
 * 解析日志目录：data/logs/YYYYMMDD
 * 通过 Logger::getLogFile() 推导 baseDir，避免自己拼路径。
 */
function navlog_baseDir(): string
{
    static $dir = null;
    if ($dir === null) {
        $f = Logger::getLogFile('navlog_probe');
        $dir = dirname(dirname($f)); // .../data/logs/YYYYMMDD/channel.log -> .../data/logs
    }
    return $dir;
}

/** 可用日期列表（降序，最多 60 天） */
function navlog_dates(): array
{
    $base = navlog_baseDir();
    $out = [];
    if (is_dir($base)) {
        foreach (scandir($base) ?: [] as $d) {
            if (preg_match('/^\d{8}$/', $d) && is_dir($base . '/' . $d)) $out[] = $d;
        }
    }
    rsort($out);
    return array_slice($out, 0, 60);
}

// ===================== GET ?action=channels =====================
if (($_GET['action'] ?? '') === 'channels') {
    $dates = navlog_dates();
    pearJson([
        'success' => true,
        'data'    => [
            'groups' => Logger::coreChannels(),
            'dates'  => $dates,
            'today'  => date('Ymd'),
            'logGlobal' => function_exists('setting') ? setting('log_global', '1') === '1' : true,
        ],
    ]);
}

// ===================== GET ?action=list =====================
$channel = preg_replace('/[^a-z0-9_\-]/', '', strtolower((string)($_GET['channel'] ?? '')));
$date    = preg_replace('/[^0-9]/', '', (string)($_GET['date'] ?? '')) ?: date('Ymd');
if (!preg_match('/^\d{8}$/', $date)) $date = date('Ymd');
$keyword = trim((string)($_GET['keyword'] ?? ''));
$page    = max(1, Security::int($_GET['page'] ?? 1));
$limit   = max(1, min(200, Security::int($_GET['limit'] ?? 50)));

$base = navlog_baseDir();
$dayDir = $base . '/' . $date;

// 频道列表：指定频道则只读该频道，否则读当天目录下全部 .log
$files = [];
if ($channel !== '') {
    $files[$channel] = $dayDir . '/' . $channel . '.log';
} else {
    foreach (scandir($dayDir) ?: [] as $f) {
        if (substr($f, -4) === '.log') {
            $ch = substr($f, 0, -4);
            $files[$ch] = $dayDir . '/' . $f;
        }
    }
    ksort($files);
}

if (!is_dir($dayDir) || !$files) {
    pearJson([
        'success' => true,
        'data'    => ['items' => [], 'total' => 0, 'page' => $page, 'pages' => 1,
                      'date' => $date, 'dates' => navlog_dates(),
                      'groups' => Logger::coreChannels(), 'today' => date('Ymd')],
    ]);
}

// 读取全部行 → [{channel, time, msg}]
$items = [];
foreach ($files as $ch => $path) {
    if (!is_file($path) || !is_readable($path)) continue;
    $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!$lines) continue;
    // 新日志在文件尾部，倒序使最新在前
    $lines = array_reverse($lines);
    foreach ($lines as $ln) {
        // 行格式：[HH:MM:SS] 消息
        $time = '';
        $msg  = $ln;
        if (preg_match('/^\[(\d{2}:\d{2}:\d{2})\]\s?(.*)$/', $ln, $m)) {
            $time = $m[1];
            $msg  = $m[2];
        }
        if ($keyword !== '' && mb_stripos($msg, $keyword) === false) continue;
        $items[] = ['channel' => $ch, 'time' => $time, 'msg' => $msg];
    }
}

// 时间倒序（同秒按频道名稳定排序）
usort($items, function ($a, $b) {
    if ($a['time'] !== $b['time']) return strcmp($b['time'], $a['time']);
    return strcmp($a['channel'], $b['channel']);
});

$total = count($items);
$pages = max(1, (int)ceil($total / $limit));
$page  = min($page, $pages);
$items = array_slice($items, ($page - 1) * $limit, $limit);

pearJson([
    'success' => true,
    'data'    => [
        'items'  => $items,
        'total'  => $total,
        'page'   => $page,
        'pages'  => $pages,
        'date'   => $date,
        'dates'  => navlog_dates(),
        'groups' => Logger::coreChannels(),
        'today'  => date('Ymd'),
    ],
]);
