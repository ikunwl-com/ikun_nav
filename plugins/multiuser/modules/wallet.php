<?php
/**
 * 模块：虚拟币钱包（wallet）
 * - users.coin 余额、coin_log 流水（与积分分离：币是“资产”，可充值/消费）
 * - 对外能力：MuModules::get('wallet')->change($uid,$delta,$type,$remark)
 * - 本模块只内置“演示充值”（不接真实支付）；真实支付可通过 mu_wallet_pay 过滤器或后续支付插件接入
 */

if (!defined('APP_VERSION')) die('Forbidden');

class MuWalletModule extends MuModule
{
    public $key = 'wallet';
    public $title = '我的钱包';
    public $icon = 'ti ti-wallet';
    public $adminSwitch = '虚拟币钱包';
    public $adminTitle = '虚拟币调整';

    public static function typeText(string $t): string
    {
        $map = ['recharge' => '充值', 'consume' => '消费', 'reward' => '奖励', 'admin' => '管理员调整', 'other' => '其他'];
        return $map[$t] ?? $t;
    }

    /** 币变动（扣减不足返回 false） */
    public function change(int $uid, int $delta, string $type = 'other', string $remark = ''): bool
    {
        if ($uid <= 0 || $delta === 0) return false;
        $u = Database::queryOne("SELECT coin FROM " . Database::table('multiuser_users') . " WHERE id = ?", [$uid]);
        if (!$u) return false;
        $newBal = (int)$u['coin'] + $delta;
        if ($newBal < 0) return false;
        Database::execute("UPDATE " . Database::table('multiuser_users') . " SET coin = ? WHERE id = ?", [$newBal, $uid]);
        Database::execute(
            "INSERT INTO " . Database::table('multiuser_coin_log') . " (user_id, change_num, balance, type, remark) VALUES (?,?,?,?,?)",
            [$uid, $delta, $newBal, $type, $remark]
        );
        Plugin::hook('mu_coin_changed', [['user_id' => $uid, 'delta' => $delta, 'balance' => $newBal, 'type' => $type]]);
        return true;
    }

    public function render(array $user, array $get, string $sub = ''): string
    {
        $uid = (int)$user['id'];
        $coin = (int)$user['coin'];
        $page = max(1, (int)($get['page'] ?? 1));
        $perPage = 15;
        $offset = ($page - 1) * $perPage;
        $logs = Database::query(
            "SELECT * FROM " . Database::table('multiuser_coin_log') . " WHERE user_id = ? ORDER BY id DESC LIMIT {$perPage} OFFSET {$offset}",
            [$uid]
        );
        $total = (int)Database::scalar("SELECT COUNT(*) FROM " . Database::table('multiuser_coin_log') . " WHERE user_id = ?", [$uid]);

        ob_start();
        ?>
        <div class="mu-grid">
            <div class="mu-stat"><div class="n" style="color:#f59e0b"><?= $coin ?></div><div class="l">虚拟币余额</div></div>
        </div>
        <?php
        // —— 充值卡：真实支付（配置好渠道）优先；否则按开关显示演示充值 ——
        $payEnabled = class_exists('MuPay') && MuPay::enabled();
        if ($payEnabled):
            $channels = MuPay::channels();
            $packages = MuPay::packages();
            $rate = MuPay::rate();
            $allowCustom = mu_config('pay_custom', '1') === '1';
        ?>
        <div class="mu-card">
          <h2 style="font-size:17px;margin:0 0 6px">充值</h2>
          <p class="mu-sub">当前汇率：1 元 = <?= rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.') ?> 币，支付成功自动到账</p>
          <form method="POST" action="<?= mu_url('wallet_recharge') ?>">
            <?= Security::csrfField() ?>
            <div class="mu-field"><label>充值金额（元）</label>
              <div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:10px">
                <?php foreach ($packages as $pkg): ?>
                  <label style="position:relative">
                    <input type="radio" name="amount" value="<?= $pkg ?>" class="mu-pkg-radio" <?= $pkg === ($packages[0] ?? null) ? 'checked' : '' ?>>
                    <span class="mu-pkg">
                      <?= number_format($pkg, $pkg == (int)$pkg ? 0 : 2) ?> 元<br><span class="mu-pkg-coin"><?= (int)floor($pkg * $rate) ?> 币</span>
                    </span>
                  </label>
                <?php endforeach; ?>
              </div>
              <?php if ($allowCustom): ?>
              <input type="number" name="custom_amount" min="<?= (float)mu_config('pay_min', '1') ?>" max="<?= (float)mu_config('pay_max', '1000') ?>"
                     step="0.01" placeholder="或输入自定义金额（<?= (float)mu_config('pay_min', '1') ?> - <?= (float)mu_config('pay_max', '1000') ?> 元）"
                     style="width:100%;padding:11px 13px;border:1px solid #e2e4ea;border-radius:10px;font-size:14px">
              <?php endif; ?>
            </div>
            <?php if (count($channels) > 1): ?>
            <div class="mu-field"><label>支付方式</label>
              <div style="display:flex;gap:14px;flex-wrap:wrap">
                <?php $i = 0; foreach ($channels as $chKey => $chTitle): $i++; ?>
                <label style="display:inline-flex;align-items:center;gap:6px;font-size:14px">
                  <input type="radio" name="channel" value="<?= Security::eAttr($chKey) ?>" <?= $i === 1 ? 'checked' : '' ?>>
                  <?= Security::e($chTitle) ?>
                </label>
                <?php endforeach; ?>
              </div>
            </div>
            <?php else: ?>
              <input type="hidden" name="channel" value="<?= Security::eAttr((string)array_key_first($channels)) ?>">
            <?php endif; ?>
            <button type="submit" class="mu-btn mu-btn-sm"><i class="ti ti-credit-card"></i>立即充值</button>
          </form>
          <?php /* 套餐选中态由 CSS 的 .mu-pkg-radio:checked + .mu-pkg 处理，不需要 JS 改边框色 */ ?>
        </div>
        <?php
            // 最近充值订单
            $orders = MuPay::recentOrders($uid, 5);
            if ($orders):
                $stMap = ['pending' => ['待支付', '#d97706'], 'paid' => ['已支付', '#059669'], 'closed' => ['已关闭', '#6b7280']];
        ?>
        <div class="mu-card">
          <h2 style="font-size:17px;margin:0 0 14px">最近充值订单</h2>
          <div style="overflow-x:auto">
          <table class="mu-table">
            <thead><tr><th>订单号</th><th>金额</th><th>币</th><th>状态</th><th>时间</th></tr></thead>
            <tbody>
            <?php foreach ($orders as $o): [$st,$sc] = $stMap[$o['status']] ?? [$o['status'],'#999']; ?>
              <tr>
                <td><code><?= Security::e($o['order_no']) ?></code></td>
                <td>￥<?= number_format((float)$o['amount'], 2) ?></td>
                <td><?= (int)$o['coin'] ?></td>
                <td style="color:<?= $sc ?>"><?= $st ?></td>
                <td style="color:#999;white-space:nowrap"><?= Security::e(date('m-d H:i', strtotime($o['created_at']))) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
          </div>
        </div>
        <?php endif; ?>
        <?php elseif (mu_config('pay_demo', '1') === '1'): ?>
        <div class="mu-card">
          <h2 style="font-size:17px;margin:0 0 6px">充值（演示）</h2>
          <p class="mu-sub">当前为演示充值，不产生真实支付；管理员在后台「支付」配置好渠道后此处自动变为真实充值</p>
          <div style="display:flex;gap:10px;flex-wrap:wrap">
            <?php foreach ([100, 500, 1000, 5000] as $pkg): ?>
              <form method="POST" action="<?= mu_url('wallet_recharge') ?>" style="margin:0">
                <?= Security::csrfField() ?>
                <input type="hidden" name="amount" value="<?= $pkg ?>">
                <button type="submit" class="mu-btn mu-btn-sm" style="min-width:110px">充值 <?= $pkg ?> 币</button>
              </form>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>

        <div class="mu-card">
          <h2 style="font-size:17px;margin:0 0 14px">收支明细</h2>
          <?php if (empty($logs)): ?>
            <div class="mu-empty"><i class="ti ti-wallet" style="font-size:36px"></i><p>暂无收支记录</p></div>
          <?php else: ?>
          <div style="overflow-x:auto">
          <table class="mu-table">
            <thead><tr><th>变动</th><th>余额</th><th>类型</th><th>备注</th><th>时间</th></tr></thead>
            <tbody>
            <?php foreach ($logs as $l): ?>
              <tr>
                <td style="font-weight:700;color:<?= $l['change_num'] >= 0 ? '#059669' : '#ef4444' ?>">
                    <?= $l['change_num'] >= 0 ? '+' : '' ?><?= (int)$l['change_num'] ?>
                </td>
                <td><?= (int)$l['balance'] ?></td>
                <td><?= Security::e(self::typeText($l['type'])) ?></td>
                <td><?= Security::e($l['remark']) ?></td>
                <td style="color:#999;white-space:nowrap"><?= Security::e(date('Y-m-d H:i', strtotime($l['created_at']))) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
          </div>
          <?= $this->pager($total, $page, $perPage, mu_url('wallet')) ?>
          <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    public function post(array $user, string $sub, array $post): bool
    {
        if ($sub === 'recharge') {
            // —— 真实支付充值（配置好渠道后自动启用） ——
            if (class_exists('MuPay') && MuPay::enabled()) {
                $amount = (float)($post['custom_amount'] ?? 0);
                if ($amount <= 0) {
                    $amount = (float)($post['amount'] ?? 0);
                }
                if ($amount <= 0) {
                    redirect(mu_url('wallet', ['err' => '请选择或输入充值金额']));
                }
                $channel = Security::cleanString($post['channel'] ?? '', 20);
                $res = MuPay::createOrder((int)$user['id'], $amount, $channel);
                if (!$res['ok'] || !$res['order']) {
                    redirect(mu_url('wallet', ['err' => $res['msg']]));
                }
                $pay = MuPay::buildPay($res['order']);
                if (!$pay['ok']) {
                    redirect(mu_url('wallet', ['err' => $pay['msg']]));
                }
                if ($pay['type'] === 'redirect') {
                    redirect($pay['url']);
                }
                // html：自动提交表单页（支付宝）
                mu_layout('正在跳转支付', '<div class="mu-card" style="text-align:center;max-width:460px;margin:40px auto">
                    <div class="mu-spin" style="width:26px;height:26px;border:3px solid #e5e7eb;border-top-color:#667eea;border-radius:50%;margin:0 auto 14px;animation:muRot 1s linear infinite"></div>
                    <h2 style="margin:0 0 6px">正在前往支付…</h2>
                    <p class="mu-sub" style="color:#999;font-size:13px">订单号 ' . Security::e($res['order']['order_no']) . '，金额 ￥' . number_format((float)$res['order']['amount'], 2) . '</p>
                    <style>@keyframes muRot{to{transform:rotate(360deg)}}</style>
                    ' . $pay['html'] . '
                    <div style="margin-top:14px"><a href="' . mu_url('wallet') . '" style="color:#888;font-size:13px">取消并返回钱包</a></div>
                </div>');
                exit;
            }

            // —— 演示充值（未配置支付渠道时） ——
            if (mu_config('pay_demo', '1') !== '1') {
                redirect(mu_url('wallet', ['err' => '管理员未开放充值']));
            }
            $amount = (int)($post['amount'] ?? 0);
            // 仅允许白名单套餐，防篡改
            if (!in_array($amount, [100, 500, 1000, 5000], true)) {
                redirect(mu_url('wallet', ['err' => '充值套餐无效']));
            }
            $this->change((int)$user['id'], $amount, 'recharge', '演示充值 ' . $amount . ' 币');
            redirect(mu_url('wallet', ['ok' => '充值成功（演示）']));
            return true;
        }
        return false;
    }

    public function adminRender(): string
    {
        ob_start();
        ?>
        <div class="card" style="margin-bottom:16px">
          <div class="card-header"><span class="card-title">虚拟币调整</span></div>
          <div style="padding:20px">
            <form method="POST" action="/admin/plugin.php?p=multiuser" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap">
              <?= Security::csrfField() ?>
              <input type="hidden" name="action" value="wallet_adjust">
              <div class="form-group" style="margin:0">
                <label>用户ID</label><input type="number" name="uid" class="form-input" required style="width:120px">
              </div>
              <div class="form-group" style="margin:0">
                <label>增减币数</label><input type="number" name="delta" class="form-input" required style="width:120px">
              </div>
              <div class="form-group" style="margin:0">
                <label>备注</label><input type="text" name="remark" class="form-input" value="管理员调整" style="width:180px">
              </div>
              <button class="btn">执行调整</button>
            </form>
          </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public function adminPost(string $action, array $post): bool
    {
        if ($action === 'wallet_adjust') {
            $uid = (int)($post['uid'] ?? 0);
            $delta = (int)($post['delta'] ?? 0);
            $remark = Security::cleanString($post['remark'] ?? '管理员调整', 100);
            $ok = $this->change($uid, $delta, 'admin', $remark);
            redirect('/admin/plugin.php?p=multiuser&tab=wallet&' . ($ok ? 'ok' : 'err') . '='
                . urlencode($ok ? '虚拟币已调整' : '调整失败：用户不存在或余额不足'));
            return true;
        }
        return false;
    }
}

MuModules::register(new MuWalletModule());
