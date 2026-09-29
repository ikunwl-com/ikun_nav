<?php
/**
 * 单元测试：install/upgrade_v2.php 的 migratePluginTables()
 *
 * 不改动真实的 13 张业务表，而是从升级脚本里**抽取真实函数源码** eval，
 * 再用自建的 nav_t_old_* / nav_t_new_* 测试表模拟三种场景：
 *   A 旧在 新不在  -> 应 RENAME，status=fixed，数据行数一致
 *   B 旧在 新也在  -> 应 status=error，且绝不删任何表
 *   C 旧不在      -> 应 status=ok 跳过
 */
// 源码目录没有 config.php（运行时文件），所以指向演示站跑（两者代码已同步）
$site = getenv('NAV_SITE') ?: 'E:/phpStudy/WWW';

require_once $site . '/core/bootstrap.php';

// ---- 从升级脚本抽取真实的 migratePluginTables 函数源码 ----
$up = $site . '/install/upgrade_v2.php';
$src = file_get_contents($up);
$p = strpos($src, 'function migratePluginTables');
if ($p === false) {
    exit("未找到函数 migratePluginTables\n");
}
$start = strpos($src, '{', $p);
$depth = 0;
$end   = null;
for ($i = $start, $n = strlen($src); $i < $n; $i++) {
    if ($src[$i] === '{') { $depth++; }
    elseif ($src[$i] === '}') { $depth--; if ($depth === 0) { $end = $i; break; } }
}
if ($end === null) {
    exit("函数体解析失败\n");
}
// eval 的代码没有自己的文件上下文，__DIR__ 会解析成本脚本所在目录 —— 替换成真实站点根目录
$fnSrc = substr($src, $p, $end - $p + 1);
$fnSrc = str_replace('dirname(__DIR__)', var_export($site, true), $fnSrc);
eval($fnSrc);
echo "已从 upgrade_v2.php 载入 migratePluginTables()\n\n";

$prefix = DB_PREFIX;
$mk = "CREATE TABLE IF NOT EXISTS `%s` (id INT PRIMARY KEY AUTO_INCREMENT, v VARCHAR(20))";

// ---- 准备测试表 ----
Database::execute("DROP TABLE IF EXISTS `{$prefix}multiuser_t_old_a`");
Database::execute("DROP TABLE IF EXISTS `{$prefix}multiuser_t_new_a`");
Database::execute("DROP TABLE IF EXISTS `{$prefix}multiuser_t_old_b`");
Database::execute("DROP TABLE IF EXISTS `{$prefix}multiuser_t_new_b`");

Database::execute(sprintf($mk, "{$prefix}multiuser_t_old_a"));
Database::execute("INSERT INTO `{$prefix}multiuser_t_old_a` (v) VALUES ('a1'),('a2')");
Database::execute(sprintf($mk, "{$prefix}multiuser_t_old_b"));
Database::execute("INSERT INTO `{$prefix}multiuser_t_old_b` (v) VALUES ('b1')");
Database::execute(sprintf($mk, "{$prefix}multiuser_t_new_b"));
Database::execute("INSERT INTO `{$prefix}multiuser_t_new_b` (v) VALUES ('x1'),('x2'),('x3')");

// 新名必须以 multiuser_ 开头：迁移段的「代码版本守卫」靠这个前缀识别插件目录
// （否则它会认为插件代码没更新而整段跳过）
$renames = [
    'multiuser_t_old_a' => 'multiuser_t_new_a', // A：旧在 新不在
    'multiuser_t_old_b' => 'multiuser_t_new_b', // B：旧在 新也在
    'multiuser_t_old_c' => 'multiuser_t_new_c', // C：旧不在
];

$items = migratePluginTables($prefix, $renames);

$has = function (string $t) use ($prefix): bool {
    return (bool)Database::queryOne(
        "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?",
        [$prefix . $t]
    );
};
$cnt = function (string $t) use ($prefix): int {
    return (int)Database::scalar("SELECT COUNT(*) FROM `{$prefix}{$t}`");
};

$pass = 0; $fail = 0;
$check = function (string $name, bool $ok, string $extra = '') use (&$pass, &$fail) {
    if ($ok) { $pass++; echo "  ✅ {$name} {$extra}\n"; }
    else     { $fail++; echo "  ❌ {$name} {$extra}\n"; }
};

foreach ($items as $it) {
    echo "[{$it['status']}] {$it['name']} — {$it['detail']}\n";
}

echo "\n--- 断言 ---\n";
// A
$check('A-旧表已消失', !$has('multiuser_t_old_a'));
$check('A-新表已建立', $has('multiuser_t_new_a'));
$check('A-数据保留 2 行', $has('multiuser_t_new_a') && $cnt('multiuser_t_new_a') === 2, '(实际 ' . ($has('multiuser_t_new_a') ? $cnt('multiuser_t_new_a') : 'N/A') . ' 行)');
$check('A-状态为 fixed', ($items[0]['status'] ?? '') === 'fixed', '(实际 ' . ($items[0]['status'] ?? '?') . ')');
// B
$check('B-旧表仍在（未被删）', $has('multiuser_t_old_b'));
$check('B-新表仍在', $has('multiuser_t_new_b'));
$check('B-新表数据未被覆盖（3 行）', $cnt('multiuser_t_new_b') === 3, '(实际 ' . $cnt('multiuser_t_new_b') . ' 行)');
$check('B-状态为 error', ($items[1]['status'] ?? '') === 'error', '(实际 ' . ($items[1]['status'] ?? '?') . ')');
// C
$check('C-状态为 ok', ($items[2]['status'] ?? '') === 'ok', '(实际 ' . ($items[2]['status'] ?? '?') . ')');
$check('C-未凭空建表', !$has('multiuser_t_new_c'));
// 总检
$last = end($items);
$check('总检报告残留（B 场景导致）', $last['status'] === 'error' && strpos($last['detail'], 'multiuser_t_old_b') !== false);

echo "\n--- 幂等性：再跑一次 ---\n";
$items2 = migratePluginTables($prefix, $renames);
$check('二次运行不报错、不再改名', ($items2[0]['status'] ?? '') === 'ok', '(实际 ' . ($items2[0]['status'] ?? '?') . ')');
$check('二次运行后新表仍是 2 行', $cnt('multiuser_t_new_a') === 2);

// ---- 清理 ----
foreach (['multiuser_t_old_a', 'multiuser_t_new_a', 'multiuser_t_old_b', 'multiuser_t_new_b', 'multiuser_t_old_c', 'multiuser_t_new_c'] as $t) {
    Database::execute("DROP TABLE IF EXISTS `{$prefix}{$t}`");
}
echo "\n测试表已清理\n";
echo "结果：通过 {$pass} / 失败 {$fail}\n";
exit($fail === 0 ? 0 : 1);
