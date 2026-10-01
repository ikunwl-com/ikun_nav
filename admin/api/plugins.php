<?php
/**
 * 插件管理接口（JSON）
 *
 * 行为对齐原 admin/plugins.php，复用 Plugin::scan / getInfo / setEnabled / uninstall / loadSchema。
 *
 * GET   ?action=list           插件列表（启用在前），含数据库影响摘要
 * POST  action=plugin_enable   启用插件
 * POST  action=plugin_disable  停用插件（保留数据）
 * POST  action=plugin_uninstall 卸载插件（停用 + 删表 + 清配置，需 confirm=yes）
 */
require_once __DIR__ . '/../bootstrap.php';
pearRequireLoginApi();

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

// ===================== GET =====================
if ($method === 'GET') {
    $allPlugins = Plugin::scan();

    // 启用在前，同组按名称排序
    uasort($allPlugins, function ($a, $b) {
        $ae = $a['enabled'] ?? false;
        $be = $b['enabled'] ?? false;
        if ($ae !== $be) return $ae ? -1 : 1;
        return strcmp($a['name'] ?? '', $b['name'] ?? '');
    });

    $list = [];
    foreach ($allPlugins as $name => $info) {
        $schema = Plugin::loadSchema($name);
        $schemaTables = array_keys($schema['tables'] ?? []);
        $allTables = array_unique(array_merge($info['tables'] ?? [], $schemaTables));

        $dbItems = [];
        foreach ($allTables as $tbl) {
            $dbItems[] = (string)$tbl;
        }
        foreach (($schema['columns'] ?? []) as $targetTable => $columns) {
            $colCount = count($columns);
            if ($colCount > 0) {
                $dbItems[] = $targetTable . '(' . $colCount . '字段)';
            }
        }
        $configCount = count($schema['config'] ?? []);
        if ($configCount > 0) {
            $dbItems[] = 'settings(' . $configCount . '配置)';
        }

        $list[] = [
            'name'        => $name,
            'title'       => $info['title'] ?? $name,
            'description' => $info['description'] ?? '',
            'version'     => $info['version'] ?? '1.0',
            'author'      => $info['author'] ?? '',
            'enabled'     => (bool)($info['enabled'] ?? false),
            'builtin'     => (bool)($info['builtin'] ?? false),
            'hooks'       => array_values($info['hooks'] ?? []),
            'hasTables'   => !empty($info['tables'] ?? []),
            'dbItems'     => $dbItems,
            'hasAdmin'    => file_exists(($info['dir'] ?? '') . '/admin.php'),
            'hasSettings' => !empty($info['enabled']) && !empty($info['config_file']),
        ];
    }
    pearJson(['success' => true, 'data' => $list]);
}

// ===================== POST =====================
if ($method !== 'POST') {
    pearJson(['success' => false, 'message' => '请求方法不允许'], 405);
}

pearVerifyCsrf();
$action = $_POST['action'] ?? '';
$adminId = (int)($_SESSION['admin_id'] ?? 0);
$ip = Security::getClientIP();
$pluginName = Security::cleanString($_POST['plugin_name'] ?? '', 50);

switch ($action) {
    case 'plugin_enable':
        $info = Plugin::getInfo($pluginName);
        if ($info === null) {
            pearJson(['success' => false, 'message' => '插件不存在']);
        }
        Plugin::setEnabled($pluginName, true);
        Plugin::clearCache();
        Logger::log('admin_setting', "[Pear] 启动插件 admin_id={$adminId} IP={$ip} plugin={$pluginName}");
        pearJson(['success' => true, 'message' => "插件「{$info['title']}」已启动"]);

    case 'plugin_disable':
        $info = Plugin::getInfo($pluginName);
        if ($info === null) {
            pearJson(['success' => false, 'message' => '插件不存在']);
        }
        Plugin::setEnabled($pluginName, false);
        Plugin::clearCache();
        Logger::log('admin_setting', "[Pear] 停用插件 admin_id={$adminId} IP={$ip} plugin={$pluginName}");
        pearJson(['success' => true, 'message' => "插件「{$info['title']}」已停用（数据保留）"]);

    case 'plugin_uninstall':
        $confirm = $_POST['confirm'] ?? '';
        if ($pluginName === '' || $confirm !== 'yes') {
            pearJson(['success' => false, 'message' => '卸载请求参数不完整']);
        }
        $info = Plugin::getInfo($pluginName);
        if ($info === null) {
            pearJson(['success' => false, 'message' => '插件不存在']);
        }
        $tables = $info['tables'] ?? [];
        $tableHint = !empty($tables) ? '（含数据表：' . implode(', ', $tables) . '）' : '';
        $result = Plugin::uninstall($pluginName);
        Plugin::clearCache();
        $dropped = $result['dropped_tables'] ?? [];
        $droppedCols = $result['dropped_columns'] ?? [];
        $cleared = $result['cleared_keys'] ?? 0;
        Logger::log('admin_setting', "[Pear] 卸载插件 admin_id={$adminId} IP={$ip} plugin={$pluginName} tables=" . implode(',', $dropped) . " columns=" . implode(',', $droppedCols) . " cleared={$cleared}");
        pearJson([
            'success' => true,
            'message' => "插件 {$pluginName} 已卸载{$tableHint}，删除数据表 " . count($dropped) . " 张，删除字段 " . count($droppedCols) . " 个，清除配置 {$cleared} 项",
        ]);

    default:
        pearJson(['success' => false, 'message' => '未知操作'], 400);
}
