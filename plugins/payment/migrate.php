<?php
/**
 * 支付中心（payment）插件 - 旧数据迁移
 * ------------------------------------------------------------------
 * 只做一件事：把已下线的 multiuser 插件的「支付设置」与「订单/充值记录」
 * 搬到本插件（表 payment_order、配置 plugin_payment_*）。
 *
 * 三条原则：
 *   1. **只搬收钱相关的**。旧插件的虚拟币汇率 / 充值套餐 / 演示开关属旧业务概念，
 *      新插件没有对应物，不搬（留着也不影响）。
 *   2. **旧数据一律不动**。只读旧表/旧配置，不删不改 —— 随时可以回退到旧数据。
 *   3. **幂等**。订单按 order_no 去重（表上有唯一键，走 INSERT IGNORE），
 *      设置只覆盖非空旧值 —— 重复点按钮不会重复入账、也不会把新配置写成空。
 *
 * 检测不到旧数据（既没有 plugin_multiuser_* 支付配置，也没有旧订单表）时，
 * 整个迁移入口在后台显示为「无需迁移」，不会出现可点的按钮。
 *
 * 由 admin.php 按需 require（前台请求不加载本文件）。
 */

if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Forbidden');
}

class PaymentMigrator
{
    /** 旧订单表候选（2026-09-20 前叫通用名 pay_order，之后改为 multiuser_pay_order） */
    private const OLD_ORDER_TABLES = ['multiuser_pay_order', 'pay_order'];

    /**
     * 旧配置键 => 新配置键
     * 只映射「收钱」需要的；旧插件的 pay_rate / pay_packages / pay_custom / pay_demo 不在此列。
     */
    public static function settingMap(): array
    {
        return [
            'plugin_multiuser_pay_provider'        => 'plugin_payment_provider',
            'plugin_multiuser_pay_min'             => 'plugin_payment_min',
            'plugin_multiuser_pay_max'             => 'plugin_payment_max',
            'plugin_multiuser_alipay_app_id'       => 'plugin_payment_alipay_app_id',
            'plugin_multiuser_alipay_gateway'      => 'plugin_payment_alipay_gateway',
            'plugin_multiuser_alipay_private_key'  => 'plugin_payment_alipay_private_key',
            'plugin_multiuser_alipay_public_key'   => 'plugin_payment_alipay_public_key',
            'plugin_multiuser_alipay_app_cert'     => 'plugin_payment_alipay_app_cert',
            'plugin_multiuser_alipay_root_cert'    => 'plugin_payment_alipay_root_cert',
            'plugin_multiuser_epay_api'            => 'plugin_payment_epay_api',
            'plugin_multiuser_epay_pid'            => 'plugin_payment_epay_pid',
            'plugin_multiuser_epay_key'            => 'plugin_payment_epay_key',
        ];
    }

    // ------------------------------------------------------------ 检测

    private static function tableExists(string $table): bool
    {
        $row = Database::queryOne(
            "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?",
            [Database::table($table)]
        );
        return (bool)$row;
    }

    /** 旧订单表名（不存在返回空串，优先取改名后的 multiuser_pay_order） */
    public static function oldOrderTable(): string
    {
        foreach (self::OLD_ORDER_TABLES as $t) {
            if (self::tableExists($t)) {
                return $t;
            }
        }
        return '';
    }

    /** 旧配置里实际存在的项：['旧键' => '值'] */
    public static function oldSettings(): array
    {
        $found = [];
        try {
            // 这里不用 `\_` 转义（SQL 模式 NO_BACKSLASH_ESCAPES 下会变成字面反斜杠、反而匹配不到），
            // 下划线当通配符无所谓 —— 命中结果一律由下面的白名单 map 过滤，只认精确的键名。
            $rows = Database::query(
                "SELECT setting_key, setting_value FROM " . Database::table('settings') . " WHERE setting_key LIKE ?",
                ['plugin_multiuser_%']
            );
            $map = self::settingMap();
            foreach ($rows as $r) {
                $k = (string)($r['setting_key'] ?? '');
                if (isset($map[$k])) {
                    $found[$k] = (string)($r['setting_value'] ?? '');
                }
            }
        } catch (Throwable $e) {
            Logger::log('plugin_error', 'payment 迁移：读取旧配置失败 - ' . $e->getMessage());
        }
        return $found;
    }

    /**
     * 迁移现状（后台展示 + 决定是否给出迁移按钮）
     * @return array{
     *   has_old:bool, settings:array, order_table:string, old_orders:int,
     *   migrated_orders:int, pending_orders:int, migrated_at:string
     * }
     */
    public static function status(): array
    {
        $settings = self::oldSettings();
        $oldTable = self::oldOrderTable();
        $oldOrders = 0;
        if ($oldTable !== '') {
            try {
                $oldOrders = (int)Database::scalar("SELECT COUNT(*) FROM " . Database::table($oldTable));
            } catch (Throwable $e) {
                Logger::log('plugin_error', 'payment 迁移：统计旧订单失败 - ' . $e->getMessage());
            }
        }

        // 已迁移的订单：biz_type 固定写 'multiuser'（旧插件只服务虚拟币充值/会员升级两类业务）
        Payment::ensureTable();
        $migrated = 0;
        try {
            $migrated = (int)Database::scalar(
                "SELECT COUNT(*) FROM " . Database::table('payment_order') . " WHERE biz_type = ?",
                ['multiuser']
            );
        } catch (Throwable $e) {
            Logger::log('plugin_error', 'payment 迁移：统计已迁移订单失败 - ' . $e->getMessage());
        }

        return [
            'has_old'         => ($settings !== [] || $oldTable !== ''),
            'settings'        => $settings,
            'order_table'     => $oldTable,
            'old_orders'      => $oldOrders,
            'migrated_orders' => $migrated,
            'pending_orders'  => max(0, $oldOrders - $migrated),
            'migrated_at'     => payment_config('migrated_at', ''),
        ];
    }

    // ------------------------------------------------------------ 迁移

    /**
     * 迁移支付设置：只覆盖「旧值非空」的项。
     * provider 的 'none' 视为未配置（旧插件没开支付），不覆盖新配置。
     */
    public static function migrateSettings(): array
    {
        $old = self::oldSettings();
        if ($old === []) {
            return ['ok' => true, 'copied' => [], 'msg' => '未检测到旧支付设置，跳过'];
        }
        $map = self::settingMap();
        $copied = [];
        foreach ($old as $oldKey => $value) {
            $newKey = $map[$oldKey] ?? '';
            if ($newKey === '') {
                continue;
            }
            $value = trim($value);
            if ($value === '') {
                continue;
            }
            if ($oldKey === 'plugin_multiuser_pay_provider' && $value === 'none') {
                continue; // 旧插件未启用支付渠道 → 别把新插件的渠道关掉
            }
            Plugin::setConfig('payment', substr($newKey, strlen('plugin_payment_')), $value);
            $copied[] = $newKey;
        }
        Logger::log('payment', '[迁移] 旧支付设置迁移完成，共 ' . count($copied) . ' 项：' . implode(', ', $copied));
        return ['ok' => true, 'copied' => $copied, 'msg' => '已迁移 ' . count($copied) . ' 项设置'];
    }

    /** 旧表某列是否存在（老版本可能没有 order_type / tier_id） */
    private static function columnExists(string $table, string $column): bool
    {
        $row = Database::queryOne(
            "SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?",
            [Database::table($table), $column]
        );
        return (bool)$row;
    }

    /**
     * 迁移订单：逐行映射到新表字段，按 order_no 去重（INSERT IGNORE）。
     *
     * 字段映射：
     *   order_no  → order_no（原样保留，便于对账）
     *   （固定值）→ biz_type = 'multiuser'，biz_id = 原 order_type（recharge / vip）
     *   amount    → 新表用参数化写入，避免 FORMAT() 之类的 MySQL 版本差异
     *   order_type/tier_id/coin → 存进 meta（JSON），保留原始业务含义
     */
    public static function migrateOrders(): array
    {
        $oldTable = self::oldOrderTable();
        if ($oldTable === '') {
            return ['ok' => true, 'inserted' => 0, 'skipped' => 0, 'msg' => '未检测到旧订单表，跳过'];
        }
        Payment::ensureTable();
        $oldFull = Database::table($oldTable);
        $newFull = Database::table('payment_order');

        $hasType = self::columnExists($oldTable, 'order_type');
        $hasTier = self::columnExists($oldTable, 'tier_id');

        try {
            $rows = Database::query("SELECT * FROM `{$oldFull}` ORDER BY id ASC");
        } catch (Throwable $e) {
            Logger::log('plugin_error', 'payment 迁移：读取旧订单失败 - ' . $e->getMessage());
            return ['ok' => false, 'inserted' => 0, 'skipped' => 0, 'msg' => '读取旧订单失败：' . $e->getMessage()];
        }

        $inserted = 0;
        $skipped = 0;
        $allowedStatus = ['pending', 'paid', 'closed'];
        foreach ($rows as $r) {
            $orderNo = (string)($r['order_no'] ?? '');
            if ($orderNo === '') {
                $skipped++;
                continue;
            }
            $type = $hasType ? (string)($r['order_type'] ?? '') : '';
            if ($type === '') {
                $type = 'recharge';
            }
            $tierId = $hasTier ? (int)($r['tier_id'] ?? 0) : 0;
            $amount = (float)($r['amount'] ?? 0);
            $title = ($type === 'vip')
                ? '会员升级（原等级ID ' . $tierId . '）'
                : '虚拟币充值 ' . number_format($amount, 2) . ' 元';
            $status = (string)($r['status'] ?? 'pending');
            if (!in_array($status, $allowedStatus, true)) {
                $status = 'pending';
            }
            $meta = (string)json_encode([
                'migrated_from' => $oldTable,
                'order_type'    => $type,
                'coin'          => (int)($r['coin'] ?? 0),
                'tier_id'       => $tierId,
            ], JSON_UNESCAPED_UNICODE);

            $createdAt = (string)($r['created_at'] ?? '');
            if ($createdAt === '') {
                $createdAt = date('Y-m-d H:i:s');
            }
            $paidAt = !empty($r['paid_at']) ? (string)$r['paid_at'] : null;

            $affected = Database::execute(
                "INSERT IGNORE INTO `{$newFull}`
                 (order_no, biz_type, biz_id, user_id, title, amount, provider, channel, status,
                  trade_no, buyer, return_url, meta, token, client_ip, notify_raw, created_at, paid_at)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                [
                    $orderNo,
                    'multiuser',
                    $type,
                    (int)($r['user_id'] ?? 0),
                    mb_substr($title, 0, 150),
                    sprintf('%.2f', $amount),
                    (string)($r['provider'] ?? ''),
                    (string)($r['channel'] ?? ''),
                    $status,
                    (string)($r['trade_no'] ?? ''),
                    (string)($r['buyer'] ?? ''),
                    '',
                    $meta,
                    '',
                    '',
                    isset($r['notify_raw']) ? (string)$r['notify_raw'] : '',
                    $createdAt,
                    $paidAt,
                ]
            );
            if ($affected > 0) {
                $inserted++;
            } else {
                $skipped++; // 已存在（order_no 唯一键命中），幂等跳过
            }
        }

        Logger::log('payment', "[迁移] 旧订单迁移完成：新增 {$inserted} 笔，跳过（已存在）{$skipped} 笔，来源表 {$oldTable}");
        return [
            'ok'       => true,
            'inserted' => $inserted,
            'skipped'  => $skipped,
            'msg'      => "订单：新增 {$inserted} 笔，跳过已存在 {$skipped} 笔",
        ];
    }

    /** 一键迁移（设置 + 订单），返回汇总结果 */
    public static function run(): array
    {
        $status = self::status();
        if (!$status['has_old']) {
            return ['ok' => false, 'msg' => '未检测到旧多用户插件的支付数据，无需迁移'];
        }
        $s = self::migrateSettings();
        $o = self::migrateOrders();
        Plugin::setConfig('payment', 'migrated_at', date('Y-m-d H:i:s'));
        $ok = !empty($s['ok']) && !empty($o['ok']);
        return [
            'ok'      => $ok,
            'copied'  => $s['copied'] ?? [],
            'inserted'=> $o['inserted'] ?? 0,
            'skipped' => $o['skipped'] ?? 0,
            'msg'     => '支付设置 ' . count($s['copied'] ?? []) . ' 项；' . $o['msg'],
        ];
    }
}
