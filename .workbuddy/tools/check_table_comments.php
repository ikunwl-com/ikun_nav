<?php
/**
 * 巡检：比对「期望的表备注」与「库里实际的表备注」
 *
 * 期望值来源：
 *   1. install/upgrade_v2.php 的 $expectedSchema（核心表）
 *   2. plugins/{插件}/schema.php 的 tables（插件自建表）
 * 用法：php check_table_comments.php
 */
$site = getenv('NAV_SITE') ?: 'E:/phpStudy/WWW';
require_once $site . '/core/bootstrap.php';

$prefix = DB_PREFIX;

// ---------- 1. 解析 upgrade_v2.php 的 $expectedSchema ----------
$src = file_get_contents($site . '/install/upgrade_v2.php');
$expect = [];

// 表定义形如：
//     'sites' => [
//         'comment' => '站点主表',
$lines = explode("\n", $src);
$inSchema = false;
for ($i = 0; $i < count($lines); $i++) {
    $l = $lines[$i];
    if (strpos($l, '$expectedSchema = [') !== false) { $inSchema = true; continue; }
    if (!$inSchema) { continue; }
    // 顶层表名：4 空格缩进 + 'name' => [
    if (preg_match('/^    \'([a-z_]+)\' => \[$/', $l, $m)) {
        $tbl = $m[1];
        // 往后找 8 空格缩进的 comment
        for ($j = $i + 1; $j < min($i + 6, count($lines)); $j++) {
            if (preg_match('/^        \'comment\' => \'((?:[^\']|\'\')*)\',$/', $lines[$j], $cm)) {
                $expect[$tbl] = str_replace("''", "'", $cm[1]);
                break;
            }
            if (preg_match('/^    \'/', $lines[$j])) { break; }
        }
        if (!isset($expect[$tbl])) { $expect[$tbl] = '(无定义)'; }
    }
}

// ---------- 2. 解析插件 schema.php 的表 ----------
foreach (glob($site . '/plugins/*/schema.php') as $sf) {
    $plugin = basename(dirname($sf));
    if (!Plugin::isEnabled($plugin)) { continue; }
    $schema = include $sf;
    foreach (($schema['tables'] ?? []) as $tbl => $sql) {
        if (preg_match("/COMMENT='([^']*)'\\s*;?\\s*\"?\$/", $sql, $m)) {
            $expect[$tbl] = $m[1];
        } else {
            $expect[$tbl] = '(CREATE 里没写 COMMENT)';
        }
    }
}

// ---------- 3. 与库里比对 ----------
$rows = Database::query(
    "SELECT TABLE_NAME, TABLE_COMMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()"
);
$actual = [];
foreach ($rows as $r) {
    $name = (string)$r['TABLE_NAME'];
    if (strpos($name, $prefix) === 0) {
        $actual[substr($name, strlen($prefix))] = (string)$r['TABLE_COMMENT'];
    }
}

$missing = $wrong = $ok = 0;
echo str_pad('表名', 26) . str_pad('库里实际', 22) . "期望\n";
echo str_repeat('-', 78) . "\n";
foreach ($expect as $tbl => $want) {
    if (!isset($actual[$tbl])) { continue; } // 表还没建，不归这里管
    $have = $actual[$tbl];
    if ($have === $want) { $ok++; continue; }
    if ($have === '') { $missing++; $flag = '缺失'; } else { $wrong++; $flag = '不一致'; }
    echo str_pad($tbl, 26) . str_pad($have === '' ? '(空)' : $have, 22) . "{$want}   ← {$flag}\n";
}
echo str_repeat('-', 78) . "\n";
echo "一致 {$ok} 个；缺备注 {$missing} 个；内容不一致 {$wrong} 个\n";

// 库里还有备注、但 schema 里没定义的（孤儿表）
foreach ($actual as $tbl => $have) {
    if (!isset($expect[$tbl]) && $have !== '') {
        echo "（未在 schema 中定义但库里有备注）{$tbl} = {$have}\n";
    }
}
