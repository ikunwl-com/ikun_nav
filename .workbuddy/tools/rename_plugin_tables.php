<?php
/**
 * 一次性脚本：把 multiuser 插件的 13 张表改名统一为 multiuser_* 前缀
 *
 * step1（已执行）：schema.php / plugin.json 的声明处
 * step2（本脚本默认）：调用点 Database::table('旧名') + 内联建表 SQL 的 `{prefix}旧名`
 *
 * 用法：php rename_plugin_tables.php step2
 */
define('STEP', $argv[1] ?? 'step2');

$old = ['users', 'user_meta', 'points_log', 'coin_log', 'checkin', 'follow', 'friend', 'favorite',
        'site_claim', 'verify_code', 'pay_order', 'vip_tier', 'level_title'];

$root        = dirname(__DIR__, 2) . '/plugins/multiuser';
$schemaFile  = $root . '/schema.php';
$jsonFile    = $root . '/plugin.json';

// ---------- STEP 1：schema.php / plugin.json ----------
if (STEP === 'step1') {
    $s = file_get_contents($schemaFile);
    $orig = $s;
    $cnt = 0;
    $s = preg_replace_callback(
        '/^(\s*)\'([a-z_]+)\' => "CREATE TABLE IF NOT EXISTS `\{prefix\}([a-z_]+)` \(/m',
        function ($m) use (&$cnt) {
            $cnt++;
            return $m[1] . "'multiuser_{$m[2]}' => \"CREATE TABLE IF NOT EXISTS `{prefix}multiuser_{$m[3]}` (";
        },
        $s
    );
    echo "schema.php tables 键+SQL 替换: {$cnt} 处\n";

    $cnt2 = 0;
    foreach (['users', 'pay_order'] as $t) {
        $s2 = preg_replace('/^(\s*)\'' . $t . '\' => \[\s*$/m', '$1\'multiuser_' . $t . '\' => [', $s);
        if ($s2 !== $s) { $cnt2++; $s = $s2; }
    }
    echo "schema.php columns 键替换: {$cnt2} 处\n";
    if ($s !== $orig) { file_put_contents($schemaFile, $s); echo "已写入 schema.php\n"; }

    $j = file_get_contents($jsonFile);
    $origJ = $j;
    $j = preg_replace_callback(
        '/"tables":\s*\[([^\]]*)\]/',
        function ($m) {
            $items = array_map('trim', explode(',', $m[1]));
            $items = array_map(function ($x) { return '"multiuser_' . trim($x, '"') . '"'; }, $items);
            return '"tables": [' . implode(', ', $items) . ']';
        },
        $j
    );
    if ($j !== $origJ) { file_put_contents($jsonFile, $j); echo "已写入 plugin.json\n"; }
    echo "step1 done\n";
    exit;
}

// ---------- STEP 2：调用点 ----------
if (STEP !== 'step2') {
    echo "未知步骤\n";
    exit(1);
}

// 受保护的表名：绝不能加前缀（核心表 / 其他插件表）
$protected = ['sites', 'categories', 'modules', 'settings', 'articles', 'article_attachments',
              'site_feedback', 'site_ratings', 'site_features', 'site_daily_stats', 'friendlinks',
              'blacklist', 'notify_logs', 'deleted_ids', 'admins', 'api_keys', 'api_rate_limit'];

$files = [];
$rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($rii as $f) {
    if ($f->isFile() && $f->getExtension() === 'php' && $f->getPathname() !== $schemaFile) {
        $files[] = $f->getPathname();
    }
}
sort($files);

$total = 0;
$skipped = [];
foreach ($files as $file) {
    $src  = file_get_contents($file);
    $orig = $src;

    // 2a. Database::table('旧名') / Database::table("旧名")
    $src = preg_replace_callback(
        '/Database::table\(\s*([\'"])([a-zA-Z0-9_]+)\1\s*\)/',
        function ($m) use ($old, $protected, &$skipped) {
            $name = $m[2];
            if (!in_array($name, $old, true)) {
                return $m[0];
            }
            if (in_array($name, $protected, true)) {
                $skipped[] = $name;
                return $m[0];
            }
            return "Database::table({$m[1]}multiuser_{$name}{$m[1]})";
        },
        $src
    );

    // 2b. 内联建表 SQL 里的 `{prefix}旧名`（pay.php 自愈补建）
    $src = preg_replace_callback(
        '/`\{prefix\}([a-z_]+)`/',
        function ($m) use ($old) {
            return in_array($m[1], $old, true) ? "`{prefix}multiuser_{$m[1]}`" : $m[0];
        },
        $src
    );

    if ($src !== $orig) {
        file_put_contents($file, $src);
        $after = preg_match_all('/Database::table\(\s*[\'"]multiuser_[a-zA-Z0-9_]+[\'"]\s*\)/', $src, $mm2);
        $total += $after;
        echo str_pad(basename($file), 22) . " 更新（新名调用 {$after} 处）\n";
    }
}
echo "---- 合计新名调用点: {$total} 处 ----\n";
if ($skipped) {
    echo "受保护跳过: " . implode(',', array_unique($skipped)) . "\n";
}
echo "step2 done\n";
