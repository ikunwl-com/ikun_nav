<?php
/**
 * 模块：支付服务（pay）—— 虚拟币充值收款
 * ------------------------------------------------------------------
 * 支持渠道（后台选择其一，填好 key 即用）：
 *   alipay   支付宝官方（电脑网站支付 + 手机网站支付，RSA2，需 AppId/应用私钥/支付宝公钥）
 *   epay     易支付（彩虹易支付协议，需 网关地址/商户ID/密钥；支持支付宝/微信通道）
 *
 * 订单表 pay_order：order_no 唯一，状态 pending → paid（幂等：仅 pending 可变 paid）
 * 支付成功统一走 MuPay::markPaid()：改状态 + 钱包入账（coin_log 流水）+ 触发 mu_pay_paid 钩子
 * 异步通知入口：/plugins/multiuser/public/pay.php?c=notify&ch=渠道
 *
 * 配置键（plugin_multiuser_ 前缀）：
 *   pay_provider  none|alipay|epay
 *   pay_rate      1 元 = N 币（默认 10）
 *   pay_packages  套餐（元，逗号分隔，默认 10,50,100,500）
 *   pay_min / pay_max        自定义金额下限/上限（元）
 *   pay_custom    允许自定义金额 1/0
 *   pay_demo      未接支付渠道时是否保留演示充值 1/0（默认 1）
 *   alipay_app_id / alipay_gateway / alipay_private_key / alipay_public_key
 *   epay_api / epay_pid / epay_key
 */

if (!defined('APP_VERSION')) die('Forbidden');

require_once __DIR__ . '/paysdk.php';

// =====================================================================
//                          支付服务门面
// =====================================================================
class MuPay
{
    /** @var bool 本次请求是否已确认订单表存在（老版本升级自愈：启用时未重建 schema 也能自动补表） */
    private static $tableReady = false;

    /** 幂等确保 pay_order 表存在（CREATE TABLE IF NOT EXISTS，老站升级后首次调用自动补建） */
    public static function ensureTable(): void
    {
        if (self::$tableReady) {
            return;
        }
        try {
            $full = Database::table('multiuser_pay_order');
            $exists = Database::queryOne(
                "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?",
                [$full]
            );
            if (!$exists) {
                $prefix = defined('DB_PREFIX') ? DB_PREFIX : 'nav_';
                $sql = "CREATE TABLE IF NOT EXISTS `{prefix}multiuser_pay_order` (
                    id BIGINT PRIMARY KEY AUTO_INCREMENT,
                    order_no VARCHAR(40) NOT NULL COMMENT '商户订单号',
                    user_id INT NOT NULL COMMENT '充值用户',
                    provider VARCHAR(20) NOT NULL DEFAULT '' COMMENT 'alipay/epay',
                    channel VARCHAR(20) NOT NULL DEFAULT '' COMMENT '支付方式:alipay/wxpay',
                    amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT '支付金额(元)',
                    coin INT NOT NULL DEFAULT 0 COMMENT '应到账币数',
                    status VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT 'pending/paid/closed',
                    order_type VARCHAR(20) NOT NULL DEFAULT 'recharge' COMMENT '订单类型:recharge充值/vip会员升级',
                    tier_id INT NOT NULL DEFAULT 0 COMMENT 'vip订单的目标等级ID',
                    trade_no VARCHAR(64) NOT NULL DEFAULT '' COMMENT '渠道交易号',
                    buyer VARCHAR(64) NOT NULL DEFAULT '' COMMENT '买家账号',
                    notify_raw TEXT NULL COMMENT '异步通知原文',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    paid_at TIMESTAMP NULL COMMENT '支付完成时间',
                    UNIQUE KEY uk_order_no (order_no),
                    INDEX idx_user (user_id),
                    INDEX idx_status (status),
                    INDEX idx_created (created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='充值订单(multiuser支付)'";
                Database::execute(str_replace('{prefix}', $prefix, $sql));
                Logger::log('plugin_info', 'multiuser 支付模块自动补建表 pay_order（老版本升级自愈）');
            } else {
                // 老表补列（v1.7 起支持会员升级订单）
                foreach ([
                    'order_type' => "VARCHAR(20) NOT NULL DEFAULT 'recharge' COMMENT '订单类型:recharge充值/vip会员升级'",
                    'tier_id'    => "INT NOT NULL DEFAULT 0 COMMENT 'vip订单的目标等级ID'",
                ] as $col => $def) {
                    $has = Database::queryOne(
                        "SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?",
                        [$full, $col]
                    );
                    if (!$has) {
                        Database::execute("ALTER TABLE `{$full}` ADD COLUMN `{$col}` {$def}");
                        Logger::log('plugin_info', "multiuser pay_order 自动补列 {$col}（会员升级订单支持）");
                    }
                }
            }
            self::$tableReady = true;
        } catch (Throwable $e) {
            Logger::log('plugin_error', 'multiuser pay_order 表自检失败: ' . $e->getMessage());
            self::$tableReady = true; // 失败不反复重试，避免放大故障
        }
    }

    public static function provider(): string
    {
        $p = mu_config('pay_provider', 'none');
        return in_array($p, ['alipay', 'epay'], true) ? $p : 'none';
    }

    /** 当前渠道是否配置完整可用 */
    public static function ready(): bool
    {
        switch (self::provider()) {
            case 'alipay':  return MuAlipayPay::ready();
            case 'epay':    return MuEpayPay::ready();
        }
        return false;
    }

    public static function enabled(): bool
    {
        return self::provider() !== 'none' && self::ready();
    }

    /** 未配置完整的提示 */
    public static function missingText(): string
    {
        switch (self::provider()) {
            case 'alipay':  return MuAlipayPay::ready() ? '' : '支付宝：需填 AppId、应用私钥、支付宝公钥';
            case 'epay':    return MuEpayPay::ready() ? '' : '易支付：需填 网关地址、商户ID、商户密钥';
        }
        return '';
    }

    /** 当前渠道可用的支付方式（充值页单选） */
    public static function channels(): array
    {
        switch (self::provider()) {
            case 'alipay':  return ['alipay' => '支付宝'];
            case 'epay':    return ['alipay' => '支付宝', 'wxpay' => '微信'];
        }
        return [];
    }

    /** 1 元兑换的币数 */
    public static function rate(): float
    {
        $r = (float)mu_config('pay_rate', '10');
        return $r > 0 ? $r : 10.0;
    }

    /** 充值套餐（元） */
    public static function packages(): array
    {
        $raw = mu_config('pay_packages', '10,50,100,500');
        $out = [];
        foreach (explode(',', $raw) as $v) {
            $v = round((float)trim($v), 2);
            if ($v > 0) {
                $out[] = $v;
            }
        }
        return $out ? array_values(array_unique($out)) : [10, 50, 100, 500];
    }

    public static function notifyUrl(string $channel): string
    {
        return getCurrentSiteUrl() . '/plugins/multiuser/public/pay.php?c=notify&ch=' . urlencode($channel);
    }

    public static function returnUrl(string $channel): string
    {
        return getCurrentSiteUrl() . '/plugins/multiuser/public/pay.php?c=return&ch=' . urlencode($channel);
    }

    /** 生成唯一订单号 */
    public static function makeOrderNo(): string
    {
        return 'MU' . date('ymdHis') . str_pad((string)mt_rand(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /**
     * 创建充值订单（金额元）
     * @return array{ok:bool,msg:string,order:?array}
     */
    public static function createOrder(int $uid, float $amount, string $channel): array
    {
        self::ensureTable();
        $amount = round($amount, 2);
        $min = (float)mu_config('pay_min', '1');
        $max = (float)mu_config('pay_max', '1000');
        if ($amount < $min || $amount > $max) {
            return ['ok' => false, 'msg' => "单笔充值金额需在 {$min} - {$max} 元之间", 'order' => null];
        }
        if (!isset(self::channels()[$channel])) {
            return ['ok' => false, 'msg' => '支付方式无效', 'order' => null];
        }
        $coin = (int)floor($amount * self::rate());
        if ($coin <= 0) {
            return ['ok' => false, 'msg' => '兑换币数计算异常', 'order' => null];
        }
        $orderNo = self::makeOrderNo();
        $id = Database::insert(
            "INSERT INTO " . Database::table('multiuser_pay_order') . "
             (order_no, user_id, provider, channel, amount, coin, status) VALUES (?,?,?,?,?,?,'pending')",
            [$orderNo, $uid, self::provider(), $channel, sprintf('%.2f', $amount), $coin]
        );
        if ($id <= 0) {
            return ['ok' => false, 'msg' => '订单创建失败', 'order' => null];
        }
        return ['ok' => true, 'msg' => 'ok', 'order' => self::orderByNo($orderNo)];
    }

    /**
     * 创建会员升级订单（order_type=vip，支付成功回调自动授予身份，不入币）
     * @return array{ok:bool,msg:string,order:?array}
     */
    public static function createVipOrder(int $uid, float $amount, string $channel, int $tierId): array
    {
        self::ensureTable();
        $amount = round($amount, 2);
        if ($amount <= 0 || $tierId <= 0) {
            return ['ok' => false, 'msg' => '订单参数无效', 'order' => null];
        }
        if (!isset(self::channels()[$channel])) {
            return ['ok' => false, 'msg' => '支付方式无效', 'order' => null];
        }
        $orderNo = self::makeOrderNo();
        $id = Database::insert(
            "INSERT INTO " . Database::table('multiuser_pay_order') . "
             (order_no, user_id, provider, channel, amount, coin, status, order_type, tier_id) VALUES (?,?,?,?,?,?, 'pending','vip',?)",
            [$orderNo, $uid, self::provider(), $channel, sprintf('%.2f', $amount), 0, $tierId]
        );
        if ($id <= 0) {
            return ['ok' => false, 'msg' => '订单创建失败', 'order' => null];
        }
        return ['ok' => true, 'msg' => 'ok', 'order' => self::orderByNo($orderNo)];
    }

    public static function orderByNo(string $no): ?array
    {
        if ($no === '') return null;
        return Database::queryOne(
            "SELECT * FROM " . Database::table('multiuser_pay_order') . " WHERE order_no = ?",
            [$no]
        );
    }

    /** 用户最近订单（钱包页展示） */
    public static function recentOrders(int $uid, int $limit = 5): array
    {
        self::ensureTable();
        return Database::query(
            "SELECT * FROM " . Database::table('multiuser_pay_order') . " WHERE user_id = ? ORDER BY id DESC LIMIT " . max(1, min(20, $limit)),
            [$uid]
        );
    }

    /**
     * 订单标记已支付（幂等）+ 钱包入账
     * @return array{ok:bool,msg:string,credited:bool}
     */
    public static function markPaid(string $orderNo, string $tradeNo, string $buyer, string $raw): array
    {
        $order = self::orderByNo($orderNo);
        if (!$order) {
            return ['ok' => false, 'msg' => '订单不存在', 'credited' => false];
        }
        if ($order['status'] === 'paid') {
            return ['ok' => true, 'msg' => '订单已处理', 'credited' => false];
        }
        if ($order['status'] !== 'pending') {
            return ['ok' => false, 'msg' => '订单状态异常(' . $order['status'] . ')', 'credited' => false];
        }
        $affected = Database::execute(
            "UPDATE " . Database::table('multiuser_pay_order') . "
             SET status='paid', trade_no=?, buyer=?, paid_at=NOW(), notify_raw=?
             WHERE order_no=? AND status='pending'",
            [$tradeNo, $buyer, mb_substr($raw, 0, 4000), $orderNo]
        );
        if ($affected <= 0) {
            // 并发重复通知：另一请求已完成
            return ['ok' => true, 'msg' => '订单已被并发处理', 'credited' => false];
        }
        // 入账分流：充值单 → 钱包入币；会员单 → 直接授予身份
        $orderType = (string)($order['order_type'] ?? 'recharge');
        if ($orderType === 'vip') {
            $fulfilled = self::fulfillVip($order);
            Logger::log('multiuser', "[支付成功] 会员升级 订单={$orderNo} 用户ID={$order['user_id']} 金额={$order['amount']} 等级ID={$order['tier_id']} 授予=" . ($fulfilled ? '成功' : '失败') . " 渠道={$order['provider']}/{$order['channel']} 交易号={$tradeNo}");
            Plugin::hook('mu_pay_paid', [[
                'order_no' => $orderNo,
                'user_id'  => (int)$order['user_id'],
                'amount'   => (float)$order['amount'],
                'coin'     => 0,
                'provider' => (string)$order['provider'],
                'channel'  => (string)$order['channel'],
                'trade_no' => $tradeNo,
                'order_type' => 'vip',
                'tier_id'  => (int)$order['tier_id'],
            ]]);
            return ['ok' => true, 'msg' => 'ok', 'credited' => $fulfilled];
        }
        $credited = self::creditCoin($order);
        Logger::log('multiuser', "[支付成功] 订单={$orderNo} 用户ID={$order['user_id']} 金额={$order['amount']} 入账币={$order['coin']} 渠道={$order['provider']}/{$order['channel']} 交易号={$tradeNo}");
        Plugin::hook('mu_pay_paid', [[
            'order_no' => $orderNo,
            'user_id'  => (int)$order['user_id'],
            'amount'   => (float)$order['amount'],
            'coin'     => (int)$order['coin'],
            'provider' => (string)$order['provider'],
            'channel'  => (string)$order['channel'],
            'trade_no' => $tradeNo,
            'order_type' => 'recharge',
        ]]);
        return ['ok' => true, 'msg' => 'ok', 'credited' => $credited];
    }

    /** 会员升级单支付成功后的授予（幂等：UPDATE 天然幂等） */
    private static function fulfillVip(array $order): bool
    {
        $tierId = (int)($order['tier_id'] ?? 0);
        if ($tierId <= 0) {
            return false;
        }
        try {
            Database::execute(
                "UPDATE " . Database::table('multiuser_users') . " SET vip_tier_id = ? WHERE id = ?",
                [$tierId, (int)$order['user_id']]
            );
            Plugin::hook('mu_vip_changed', [['user_id' => (int)$order['user_id'], 'tier_id' => $tierId]]);
            return true;
        } catch (Throwable $e) {
            Logger::log('plugin_error', 'multiuser 会员升级授予失败: ' . $e->getMessage());
            return false;
        }
    }

    /** 钱包入账（优先走 wallet 模块的 change()，保证流水一致） */
    private static function creditCoin(array $order): bool
    {
        $wallet = MuModules::get('wallet');
        if ($wallet instanceof MuWalletModule) {
            return $wallet->change(
                (int)$order['user_id'],
                (int)$order['coin'],
                'recharge',
                '充值 ' . sprintf('%.2f', (float)$order['amount']) . ' 元（' . $order['order_no'] . '）'
            );
        }
        // 兜底：钱包模块被停用时直接更新余额与流水，保证不丢单
        $u = Database::queryOne("SELECT coin FROM " . Database::table('multiuser_users') . " WHERE id = ?", [(int)$order['user_id']]);
        if (!$u) {
            return false;
        }
        $newBal = (int)$u['coin'] + (int)$order['coin'];
        Database::execute("UPDATE " . Database::table('multiuser_users') . " SET coin = ? WHERE id = ?", [$newBal, (int)$order['user_id']]);
        Database::execute(
            "INSERT INTO " . Database::table('multiuser_coin_log') . " (user_id, change_num, balance, type, remark) VALUES (?,?,?,?,?)",
            [(int)$order['user_id'], (int)$order['coin'], $newBal, 'recharge', '充值入账（' . $order['order_no'] . '）']
        );
        return true;
    }

    /**
     * 处理渠道异步通知（验签 + 金额核对 + 幂等入账）
     * @return string 应答给渠道的文本
     */
    public static function handleNotify(string $channel): string
    {
        self::ensureTable();
        $params = array_merge($_GET, $_POST);
        // 剔除本入口自身的路由参数，避免混入验签参数集（c/ch 不参与渠道签名）
        unset($params['c'], $params['ch']);
        // 兜底：渠道参数不可靠时（部分渠道回传 URL 拼接会把 ch 污染成 "epay?out_trade_no=xxx"），
        // 用订单号反查订单自身渠道，避免直接 return 'fail' 导致「付了钱却永不入账」
        if (!in_array($channel, ['alipay', 'epay'], true)) {
            $no = (string)($params['out_trade_no'] ?? '');
            if ($no !== '') {
                $o = self::orderByNo($no);
                if ($o && in_array((string)$o['provider'], ['alipay', 'epay'], true)) {
                    $channel = (string)$o['provider'];
                }
            }
        }
        $raw = json_encode($params, JSON_UNESCAPED_UNICODE);
        switch ($channel) {
            case 'alipay':
                // 关键：不能用 $_POST 验签！PHP 会把外部变量名中的 "." 转换成 "_"，
                // 而支付宝异步通知参数含 fund_bill_list[0].amount 这类带点键名，
                // 键名被改后重建的验签串与支付宝服务端不一致 → 永远验签失败
                //（表现：支付成功、同步回跳正常，但通知不入账）。
                // 这里从原始请求体手动解析，完整保留原始键名。
                $rawBody = (string)file_get_contents('php://input');
                $rawParams = [];
                foreach (explode('&', $rawBody) as $muPair) {
                    if ($muPair === '') {
                        continue;
                    }
                    $muPos = strpos($muPair, '=');
                    if ($muPos === false) {
                        $rawParams[urldecode($muPair)] = '';
                    } else {
                        $rawParams[urldecode(substr($muPair, 0, $muPos))] = urldecode(substr($muPair, $muPos + 1));
                    }
                }
                $r = MuAlipayPay::verifyNotify($rawParams !== [] ? $rawParams : $_POST);
                $okText = 'success';
                $failText = 'fail';
                break;
            case 'epay':
                $r = MuEpayPay::verifyNotify($params);
                $okText = 'success';
                $failText = 'fail';
                break;
            default:
                return 'fail';
        }

        if (!$r['ok']) {
            Logger::log('plugin_error', "multiuser 支付通知校验失败 ch={$channel} msg={$r['msg']} raw=" . mb_substr($raw, 0, 500));
            return $failText;
        }

        // 金额核对（防篡改：通知金额必须与订单一致，容差 0.01 元）
        $order = self::orderByNo($r['order_no']);
        if (!$order) {
            Logger::log('plugin_error', "multiuser 支付通知订单不存在 ch={$channel} order_no={$r['order_no']}");
        } elseif (abs((float)$order['amount'] - (float)$r['amount']) > 0.01) {
            // 金额不符：不入账、关单并告警，返回 success 阻止重发
            Logger::log('plugin_error', "multiuser 支付通知金额不符！订单={$r['order_no']} 应付={$order['amount']} 实付={$r['amount']} 已拒绝入账");
            Database::execute(
                "UPDATE " . Database::table('multiuser_pay_order') . " SET status='closed', notify_raw=? WHERE order_no=? AND status='pending'",
                [mb_substr($raw, 0, 4000), $r['order_no']]
            );
            return $okText;
        }

        self::markPaid($r['order_no'], $r['trade_no'], $r['buyer'], $raw);
        return $okText;
    }

    /**
     * 构建支付动作
     * @return array{ok:bool,msg:string,type:string,url:string,html:string}
     *   type: redirect（跳转网关）/ html（自动提交表单页）
     */
    public static function buildPay(array $order): array
    {
        switch (self::provider()) {
            case 'alipay':
                $r = MuAlipayPay::pay($order);
                return ['ok' => $r['ok'], 'msg' => $r['msg'], 'type' => 'html', 'url' => '', 'html' => $r['html']];
            case 'epay':
                $r = MuEpayPay::pay($order, (string)$order['channel']);
                return ['ok' => $r['ok'], 'msg' => $r['msg'], 'type' => 'redirect', 'url' => $r['url'], 'html' => ''];
        }
        return ['ok' => false, 'msg' => '未选择支付渠道', 'type' => '', 'url' => '', 'html' => ''];
    }
}

// =====================================================================
//                     后台配置模块（配置卡）
// =====================================================================
class MuPayModule extends MuModule
{
    public $key = 'pay';
    public $title = '支付服务';
    public $adminSwitch = '支付充值（支付宝 / 微信 / 易支付 / 码支付）';
    public $adminTitle = '支付设置';

    /** 不进个人中心菜单（充值入口在钱包页） */
    public function menu(): ?array
    {
        return null;
    }

    public function settingsCard(): string
    {
        MuPay::ensureTable();
        $provider = MuPay::provider();
        $miss = MuPay::missingText();
        $statusText = [
            'none'    => '未启用：钱包页为演示充值（可关闭）',
            'alipay'  => MuAlipayPay::ready() ? '✓ 支付宝配置完整' : '✗ 支付宝配置不完整',
            'epay'    => MuEpayPay::ready() ? '✓ 易支付配置完整' : '✗ 易支付配置不完整',
        ];
        // 最近订单统计
        $orderTotal = (int)Database::scalar("SELECT COUNT(*) FROM " . Database::table('multiuser_pay_order'));
        $paidSum = (float)(Database::scalar("SELECT COALESCE(SUM(amount),0) FROM " . Database::table('multiuser_pay_order') . " WHERE status='paid'") ?: 0);
        ob_start();
        ?>
        <div class="card" style="margin-bottom:16px">
          <div class="card-header"><span class="card-title">支付（虚拟币充值收款）</span>
            <span style="color:#999;font-size:12px;margin-left:10px">累计订单 <?= $orderTotal ?> 笔 · 成功收款 <?= number_format($paidSum, 2) ?> 元</span>
          </div>
          <div style="padding:20px">
            <form method="POST" action="/admin/plugin.php?p=multiuser">
              <?= Security::csrfField() ?>
              <input type="hidden" name="action" value="pay_save">

              <div style="display:flex;gap:16px;flex-wrap:wrap;align-items:flex-end">
                <div class="form-group" style="margin:0">
                  <label>支付渠道</label>
                  <select class="form-input" name="pay_provider" style="width:260px">
                    <option value="none" <?= $provider === 'none' ? 'selected' : '' ?>>不启用（演示充值）</option>
                    <option value="alipay" <?= $provider === 'alipay' ? 'selected' : '' ?>>支付宝（官方）</option>
                    <option value="epay" <?= $provider === 'epay' ? 'selected' : '' ?>>易支付（彩虹协议）</option>
                  </select>
                </div>
                <div style="color:<?= strpos((string)$statusText[$provider], '✓') === 0 ? '#059669' : '#d97706' ?>;font-size:13px;padding-bottom:8px">
                  <?= Security::e($statusText[$provider]) ?>
                </div>
              </div>

              <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin-top:16px">
                <div class="form-group"><label>1 元兑换币数</label>
                  <input class="form-input" type="number" step="0.1" min="0.1" name="pay_rate" value="<?= Security::eAttr(mu_config('pay_rate', '10')) ?>"></div>
                <div class="form-group"><label>充值套餐（元，逗号分隔）</label>
                  <input class="form-input" name="pay_packages" value="<?= Security::eAttr(mu_config('pay_packages', '10,50,100,500')) ?>"></div>
                <div class="form-group"><label>自定义金额下限（元）</label>
                  <input class="form-input" type="number" step="0.1" name="pay_min" value="<?= Security::eAttr(mu_config('pay_min', '1')) ?>"></div>
                <div class="form-group"><label>自定义金额上限（元）</label>
                  <input class="form-input" type="number" step="0.1" name="pay_max" value="<?= Security::eAttr(mu_config('pay_max', '1000')) ?>"></div>
              </div>
              <div style="display:flex;gap:20px;flex-wrap:wrap;margin:10px 0 4px">
                <label style="display:flex;align-items:center;gap:8px;font-weight:400">
                  <input type="checkbox" name="pay_custom" value="1" <?= mu_config('pay_custom', '1') === '1' ? 'checked' : '' ?>>允许自定义金额充值
                </label>
                <label style="display:flex;align-items:center;gap:8px;font-weight:400">
                  <input type="checkbox" name="pay_demo" value="1" <?= mu_config('pay_demo', '1') === '1' ? 'checked' : '' ?>>未接支付渠道时保留演示充值（接好渠道后自动隐藏）
                </label>
              </div>

              <div style="border-top:1px dashed #e5e7eb;margin:14px 0;padding-top:14px">
                <div style="font-weight:600;margin-bottom:4px">支付宝（开放平台 → 网页/移动应用）</div>
                <div style="color:#999;font-size:12px;margin-bottom:10px">需开通「电脑网站支付」与「手机网站支付」产品；应用私钥/支付宝公钥填 PEM 或裸 base64 均可。<br>
                  <strong style="color:#495057">公钥模式（最常见）：只需填 AppID、网关地址、应用私钥、支付宝公钥 这 4 项</strong>；下方两个证书框仅「公钥证书」加签模式才需要，留空不影响。</div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px">
                  <div class="form-group"><label>AppID</label>
                    <input class="form-input" name="alipay_app_id" value="<?= Security::eAttr(mu_config('alipay_app_id', '')) ?>" placeholder="2021003xxxxxxxx"></div>
                  <div class="form-group"><label>网关地址</label>
                    <input class="form-input" name="alipay_gateway" value="<?= Security::eAttr(mu_config('alipay_gateway', 'https://openapi.alipay.com/gateway.do')) ?>" placeholder="沙箱：https://openapi-sandbox.dl.alipaydev.com/gateway.do"></div>
                  <div class="form-group" style="grid-column:1/-1"><label>应用私钥（开发者私钥，RSA2）</label>
                    <textarea class="form-input" name="alipay_private_key" rows="4" style="font-family:monospace;font-size:12px" placeholder="-----BEGIN PRIVATE KEY----- 或裸 base64"><?= Security::e(mu_config('alipay_private_key', '')) ?></textarea></div>
                  <div class="form-group" style="grid-column:1/-1"><label>支付宝公钥（不是应用公钥！）</label>
                    <textarea class="form-input" name="alipay_public_key" rows="4" style="font-family:monospace;font-size:12px" placeholder="-----BEGIN PUBLIC KEY----- 或裸 base64"><?= Security::e(mu_config('alipay_public_key', '')) ?></textarea></div>
                  <div class="form-group" style="grid-column:1/-1"><label>应用公钥证书（证书模式才填）</label>
                    <textarea class="form-input" name="alipay_app_cert" rows="4" style="font-family:monospace;font-size:12px" placeholder="-----BEGIN CERTIFICATE----- 应用公钥证书（上传公钥后开放平台下载的 .crt） -----"><?= Security::e(mu_config('alipay_app_cert', '')) ?></textarea></div>
                  <div class="form-group" style="grid-column:1/-1"><label>支付宝根证书（证书模式才填）</label>
                    <textarea class="form-input" name="alipay_root_cert" rows="4" style="font-family:monospace;font-size:12px" placeholder="-----BEGIN CERTIFICATE----- 支付宝根证书 alipayRootCert.crt -----"><?= Security::e(mu_config('alipay_root_cert', '')) ?></textarea></div>
                </div>
              </div>

              <div style="border-top:1px dashed #e5e7eb;margin:14px 0;padding-top:14px">
                <div style="font-weight:600;margin-bottom:4px">易支付（彩虹易支付协议，任意兼容站点）</div>
                <div style="color:#999;font-size:12px;margin-bottom:10px">只需三项：商户ID、商户密钥、接口地址（在易支付商户后台「商户信息」页可查）</div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px">
                  <div class="form-group"><label>商户ID（PID）</label>
                    <input class="form-input" name="epay_pid" value="<?= Security::eAttr(mu_config('epay_pid', '')) ?>" placeholder="如 1001"></div>
                  <div class="form-group"><label>商户密钥（KEY）</label>
                    <input class="form-input" type="password" name="epay_key" value="<?= Security::eAttr(mu_config('epay_key', '')) ?>" placeholder="商户后台查看"></div>
                  <div class="form-group"><label>接口地址</label>
                    <input class="form-input" name="epay_api" value="<?= Security::eAttr(mu_config('epay_api', '')) ?>" placeholder="如 https://pay.xxx.com/submit.php"></div>
                </div>
              </div>

              <div class="text-right"><button type="submit" class="btn btn-primary">保存支付设置</button></div>
            </form>
            <?php if ($miss): ?>
            <div style="color:#d97706;font-size:13px;margin-top:10px">⚠ 已选择渠道但<?= Security::e($miss) ?>，填齐后保存即生效</div>
            <?php endif; ?>
            <div style="color:#999;font-size:12px;margin-top:10px;line-height:1.9">
              异步通知地址（按当前所选渠道自动生成）：<code><?= Security::e(MuPay::notifyUrl(MuPay::provider() !== 'none' ? MuPay::provider() : 'alipay')) ?></code><br>
              服务器需公网可访问；支付成功自动验签入账并写入 coin_log 流水。切换渠道后无需改代码，保存即生效。
            </div>
          </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /** 后台订单列表卡（最近 10 笔） */
    public static function adminOrdersCard(): string
    {
        MuPay::ensureTable();
        $orders = Database::query(
            "SELECT o.*, u.username FROM " . Database::table('multiuser_pay_order') . " o
             LEFT JOIN " . Database::table('multiuser_users') . " u ON u.id = o.user_id
             ORDER BY o.id DESC LIMIT 10"
        );
        $statusMap = ['pending' => ['待支付', '#d97706'], 'paid' => ['已支付', '#059669'], 'closed' => ['已关闭', '#6b7280']];
        ob_start();
        ?>
        <div class="card" style="margin-bottom:16px">
          <div class="card-header"><span class="card-title">最近充值订单</span></div>
          <div style="padding:16px 20px">
            <?php if (!$orders): ?>
            <div style="color:#aaa;padding:10px 0">暂无订单</div>
            <?php else: ?>
            <div style="overflow-x:auto">
            <table class="data-table" style="width:100%">
              <thead><tr><th>订单号</th><th>用户</th><th>渠道</th><th>金额(元)</th><th>入账(币)</th><th>状态</th><th>交易号</th><th>创建时间</th><th>支付时间</th></tr></thead>
              <tbody>
              <?php foreach ($orders as $o):
                [$st, $stColor] = $statusMap[$o['status']] ?? [$o['status'], '#999'];
              ?>
                <tr>
                  <td><code><?= Security::e($o['order_no']) ?></code></td>
                  <td><?= Security::e($o['username'] ?? ('#' . (int)$o['user_id'])) ?></td>
                  <td><?= Security::e($o['provider'] . '/' . $o['channel']) ?></td>
                  <td><?= number_format((float)$o['amount'], 2) ?></td>
                  <td><?= (int)$o['coin'] ?></td>
                  <td style="color:<?= $stColor ?>"><?= $st ?></td>
                  <td style="max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?= Security::eAttr($o['trade_no']) ?>"><?= Security::e($o['trade_no'] ?: '-') ?></td>
                  <td style="white-space:nowrap;color:#999"><?= Security::e(date('m-d H:i', strtotime($o['created_at']))) ?></td>
                  <td style="white-space:nowrap;color:#999"><?= $o['paid_at'] ? Security::e(date('m-d H:i', strtotime($o['paid_at']))) : '-' ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
            </div>
            <?php endif; ?>
          </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public function adminRender(): string
    {
        return $this->settingsCard();
    }

    /** 支付占两个后台 Tab：设置 + 订单 */
    public function adminTabs(): array
    {
        return [
            ['key' => 'pay', 'title' => $this->adminTitle, 'html' => $this->settingsCard()],
            ['key' => 'pay_orders', 'title' => '充值订单', 'html' => self::adminOrdersCard()],
        ];
    }

    public function adminPost(string $action, array $post): bool
    {
        if ($action !== 'pay_save') {
            return false;
        }
        $provider = (string)($post['pay_provider'] ?? 'none');
        if (!in_array($provider, ['none', 'alipay', 'epay'], true)) {
            $provider = 'none';
        }
        Plugin::setConfig('multiuser', 'pay_provider', $provider);
        Plugin::setConfig('multiuser', 'pay_rate', (string)max(0.1, (float)($post['pay_rate'] ?? 10)));
        Plugin::setConfig('multiuser', 'pay_min', (string)max(0.01, (float)($post['pay_min'] ?? 1)));
        Plugin::setConfig('multiuser', 'pay_max', (string)max(0.01, (float)($post['pay_max'] ?? 1000)));
        Plugin::setConfig('multiuser', 'pay_custom', isset($post['pay_custom']) ? '1' : '0');
        Plugin::setConfig('multiuser', 'pay_demo', isset($post['pay_demo']) ? '1' : '0');

        // 套餐清洗：仅保留正数
        $pkgs = [];
        foreach (explode(',', (string)($post['pay_packages'] ?? '')) as $v) {
            $v = round((float)trim($v), 2);
            if ($v > 0) $pkgs[] = $v;
        }
        Plugin::setConfig('multiuser', 'pay_packages', $pkgs ? implode(',', array_values(array_unique($pkgs))) : '10,50,100,500');

        // 各渠道密钥（文本域/输入框，trim 保存）
        $keys = [
            'alipay_app_id', 'alipay_gateway', 'alipay_private_key', 'alipay_public_key', 'alipay_app_cert', 'alipay_root_cert',
            'epay_api', 'epay_pid', 'epay_key',
        ];
        foreach ($keys as $k) {
            if (array_key_exists($k, $post)) {
                Plugin::setConfig('multiuser', $k, trim((string)$post[$k]));
            }
        }
        Logger::log('admin_setting', '修改支付设置 provider=' . $provider . ' admin=' . ($_SESSION['admin_username'] ?? '?'));
        redirect('/admin/plugin.php?p=multiuser&tab=pay&ok=' . urlencode('支付设置已保存'));
        return true;
    }
}

// 后台区块输出配置卡 + 订单卡（复用 mu_admin_sections 钩子由 _bootstrap 统一挂接）
MuModules::register(new MuPayModule());
