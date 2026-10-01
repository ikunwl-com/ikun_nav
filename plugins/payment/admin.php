<?php
/**
 * 支付中心（payment）插件 - 后台管理页
 * ------------------------------------------------------------------
 * 由 /admin/plugin.php?p=payment 分发进入（分发器已校验插件启用并输出后台外壳）。
 *
 * 三个 Tab（顶部按钮切换，各自独立成页，避免全堆在一页里）：
 *   settings  支付设置 —— 选渠道（支付宝官方 / 易支付 / 第三方注册渠道）+ 填密钥 + 金额限制
 *   orders    订单记录 —— 全站所有插件下的支付单（可按业务方 / 状态筛选）
 *   migrate   旧数据迁移 —— 把已下线的 multiuser 插件的支付设置与订单搬过来
 *
 * 表单 POST 到本页自身（action=payment_save / payment_migrate），
 * 保存与迁移逻辑完全归属插件，程序核心不含插件逻辑。
 */

if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Direct access denied');
}

// 迁移助手（只在后台加载，前台请求不引入）
require_once __DIR__ . '/migrate.php';

// ========== 当前 Tab：settings 支付设置 / orders 订单记录 / migrate 旧数据迁移 ==========
$payTab = (string)($_GET['tab'] ?? 'settings');
if (!in_array($payTab, ['settings', 'orders', 'migrate'], true)) {
    $payTab = 'settings';
}

// ========== POST：保存设置 / 执行迁移 ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        redirect(adminUrl('plugin.php?p=payment&tab=' . $payTab . '&err=' . urlencode('CSRF验证失败，请刷新页面重试')));
    }

    // ---- 旧数据迁移（结果回跳到迁移页，PRG 防重复提交）----
    if (($_POST['action'] ?? '') === 'payment_migrate') {
        $r = PaymentMigrator::run();
        if (empty($r['ok'])) {
            redirect(adminUrl('plugin.php?p=payment&tab=migrate&err=' . urlencode((string)$r['msg'])));
        }
        Logger::log('admin_setting', '支付中心：执行旧数据迁移 admin=' . ($_SESSION['admin_username'] ?? '?')
            . ' 设置=' . count($r['copied']) . ' 项 订单新增=' . (int)$r['inserted']);
        redirect(adminUrl('plugin.php?p=payment&tab=migrate&ok=' . urlencode('迁移完成：' . (string)$r['msg'])));
    }

    // ---- 保存支付设置 ----
    if (($_POST['action'] ?? '') === 'payment_save') {
        $provider = (string)($_POST['provider'] ?? 'none');
        if ($provider !== 'none' && PaymentProviders::get($provider) === null) {
            $provider = 'none';
        }
        Plugin::setConfig('payment', 'provider', $provider);
        Plugin::setConfig('payment', 'min', (string)max(0.01, (float)($_POST['min'] ?? 0.01)));
        Plugin::setConfig('payment', 'max', (string)max(0.01, (float)($_POST['max'] ?? 5000)));
        Plugin::setConfig('payment', 'return_url', Payment::safeReturnUrl((string)($_POST['return_url'] ?? '')));

        // 各渠道密钥（输入框/文本域，trim 保存）
        $keys = [
            'alipay_app_id', 'alipay_gateway', 'alipay_private_key', 'alipay_public_key', 'alipay_app_cert', 'alipay_root_cert',
            'epay_api', 'epay_pid', 'epay_key',
        ];
        foreach ($keys as $k) {
            if (array_key_exists($k, $_POST)) {
                Plugin::setConfig('payment', $k, trim((string)$_POST[$k]));
            }
        }
        // 第三方渠道经 payment_providers 注册时，可能在设置页追加了自定义字段：
        // 约定字段名前缀 pay_extra_，这里原样落库，供其 own 代码读取。
        foreach ($_POST as $k => $v) {
            if (is_string($k) && strpos($k, 'pay_extra_') === 0 && is_string($v)) {
                Plugin::setConfig('payment', substr($k, strlen('pay_extra_')), trim($v));
            }
        }
        Logger::log('admin_setting', '修改支付设置 provider=' . $provider . ' admin=' . ($_SESSION['admin_username'] ?? '?'));
        redirect(adminUrl('plugin.php?p=payment&tab=settings&ok=' . urlencode('支付设置已保存')));
    }
}

// ========== 提示消息 ==========
$payMsg = '';
$payMsgType = 'success';
if (isset($_GET['ok'])) {
    $payMsg = Security::cleanString($_GET['ok']);
} elseif (isset($_GET['err'])) {
    $payMsg = Security::cleanString($_GET['err']);
    $payMsgType = 'error';
}

// ========== 数据准备 ==========
Payment::ensureTable();
$payProvider  = Payment::provider();
$payReady     = Payment::enabled();
$payMissing   = Payment::missingText();
$payStats     = Payment::stats();
$payProviders = PaymentProviders::options();
$payMig       = PaymentMigrator::status();

$payFilterBiz    = isset($_GET['biz']) ? Security::cleanString($_GET['biz'], 32) : '';
$payFilterStatus = isset($_GET['st']) ? Security::cleanString($_GET['st'], 20) : '';
$payOrders = Payment::adminOrders(20, $payFilterBiz, $payFilterStatus);
$payBizTypes = Database::query(
    "SELECT biz_type, COUNT(*) AS cnt FROM " . Database::table('payment_order') . " GROUP BY biz_type ORDER BY cnt DESC"
);
$payStatusMap = ['pending' => ['待支付', '#d97706'], 'paid' => ['已支付', '#059669'], 'closed' => ['已关闭', '#6b7280']];

$payCfg = static function (string $key, string $default = ''): string {
    return (string)Plugin::config('payment', $key, $default);
};

/** Tab 按钮：三页平级，各自独立成页 */
$payTabs = [
    'settings' => ['支付设置', 'ti ti-settings'],
    'orders'   => ['订单记录', 'ti ti-list'],
    'migrate'  => ['旧数据迁移', 'ti ti-transfer'],
];
?>
<?php if ($payMsg): ?>
    <?php adminAlert($payMsg, $payMsgType); ?>
<?php endif; ?>

<div class="card" style="margin-bottom:16px">
  <div class="card-header">
    <span class="card-title"><i class="ti ti-credit-card"></i> 支付中心</span>
    <span style="color:#999;font-size:12px;margin-left:10px">
      累计 <?= (int)$payStats['total'] ?> 笔 · 成功 <?= (int)$payStats['paid_cnt'] ?> 笔 · 收款 <?= number_format((float)$payStats['paid_sum'], 2) ?> 元
    </span>
    <span style="margin-left:auto;display:inline-flex;gap:6px">
      <?php foreach ($payTabs as $tabKey => $tabDef): ?>
        <?php
        // 迁移按钮上带一个小圆点：还有旧数据没搬完时提示一下
        $dot = '';
        if ($tabKey === 'migrate' && $payMig['has_old'] && (int)$payMig['pending_orders'] > 0) {
            $dot = '<span style="display:inline-block;width:6px;height:6px;border-radius:50%;background:#f59e0b;vertical-align:middle;margin-right:5px"></span>';
        }
        ?>
        <a class="btn btn-sm <?= $payTab === $tabKey ? 'btn-primary' : '' ?>"
           href="<?= Security::eAttr(adminUrl('plugin.php?p=payment&tab=' . $tabKey)) ?>"><?= $dot ?><?= Security::e($tabDef[0]) ?></a>
      <?php endforeach; ?>
    </span>
  </div>
  <div style="padding:14px 20px;color:#6b7280;font-size:13px;line-height:1.8;border-bottom:1px solid #f0f0f0">
    本站统一的收款通道。这里只管「收钱」—— 其它插件（会员、商城、投稿付费等）调用
    <code>Payment::createOrder()</code> 下单并跳本插件的收银台，支付成功后本插件触发
    <code>payment_paid</code> 钩子，由下单的插件自己完成发货 / 入账 / 开通权限。
  </div>
</div>

<?php if ($payTab === 'settings'): ?>
<div class="card" style="margin-bottom:16px">
  <div class="card-header"><span class="card-title">支付渠道配置</span>
    <span style="color:<?= $payReady ? '#059669' : '#d97706' ?>;font-size:12px;margin-left:10px">
      <?= $payReady ? '✓ 渠道配置完整，可正常收款' : ($payProvider === 'none' ? '未启用：当前不能收款（其它插件的收银台会提示未开通支付）' : '✗ ' . Security::e($payMissing)) ?>
    </span>
  </div>
  <div style="padding:20px">
    <form method="POST" action="<?= Security::eAttr(adminUrl('plugin.php?p=payment&tab=settings')) ?>">
      <?= Security::csrfField() ?>
      <input type="hidden" name="action" value="payment_save">

      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
        <div class="form-group"><label>支付渠道</label>
          <select class="form-input" name="provider">
            <option value="none" <?= $payProvider === 'none' ? 'selected' : '' ?>>不启用</option>
            <?php foreach ($payProviders as $key => $label): ?>
            <option value="<?= Security::eAttr($key) ?>" <?= $payProvider === $key ? 'selected' : '' ?>><?= Security::e($label) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="form-help">切换渠道后无需改代码，填好密钥保存即生效。</div>
        </div>
        <div class="form-group"><label>单笔金额下限（元）</label>
          <input class="form-input" type="number" step="0.01" min="0.01" name="min" value="<?= Security::eAttr($payCfg('min', '0.01')) ?>"></div>
        <div class="form-group"><label>单笔金额上限（元）</label>
          <input class="form-input" type="number" step="0.01" min="0.01" name="max" value="<?= Security::eAttr($payCfg('max', '5000')) ?>"></div>
        <div class="form-group"><label>兜底回跳地址（可选）</label>
          <input class="form-input" name="return_url" value="<?= Security::eAttr($payCfg('return_url', '')) ?>" placeholder="如 /ucenter/orders/">
          <div class="form-help">业务插件没给回跳地址时用它；留空则停留在支付结果页。仅允许站内地址。</div>
        </div>
      </div>

      <div style="border-top:1px dashed #e5e7eb;margin:16px 0;padding-top:14px">
        <div style="font-weight:600;margin-bottom:4px">支付宝（开放平台 → 网页/移动应用）</div>
        <div style="color:#999;font-size:12px;margin-bottom:10px">
          需开通「电脑网站支付」与「手机网站支付」；应用私钥 / 支付宝公钥填 PEM 或裸 base64 均可。<br>
          <strong style="color:#495057">公钥模式（最常见）：只需 AppID、网关地址、应用私钥、支付宝公钥 4 项</strong>；
          下面两个证书框仅「公钥证书」加签模式才需要，留空不影响。
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px">
          <div class="form-group"><label>AppID</label>
            <input class="form-input" name="alipay_app_id" value="<?= Security::eAttr($payCfg('alipay_app_id')) ?>" placeholder="2021003xxxxxxxx"></div>
          <div class="form-group"><label>网关地址</label>
            <input class="form-input" name="alipay_gateway" value="<?= Security::eAttr($payCfg('alipay_gateway', 'https://openapi.alipay.com/gateway.do')) ?>" placeholder="沙箱：https://openapi-sandbox.dl.alipaydev.com/gateway.do"></div>
          <div class="form-group" style="grid-column:1/-1"><label>应用私钥（开发者私钥，RSA2）</label>
            <textarea class="form-input" name="alipay_private_key" rows="4" style="font-family:monospace;font-size:12px" placeholder="-----BEGIN PRIVATE KEY----- 或裸 base64"><?= Security::e($payCfg('alipay_private_key')) ?></textarea></div>
          <div class="form-group" style="grid-column:1/-1"><label>支付宝公钥（不是应用公钥！）</label>
            <textarea class="form-input" name="alipay_public_key" rows="4" style="font-family:monospace;font-size:12px" placeholder="-----BEGIN PUBLIC KEY----- 或裸 base64"><?= Security::e($payCfg('alipay_public_key')) ?></textarea></div>
          <div class="form-group" style="grid-column:1/-1"><label>应用公钥证书（证书模式才填）</label>
            <textarea class="form-input" name="alipay_app_cert" rows="4" style="font-family:monospace;font-size:12px"><?= Security::e($payCfg('alipay_app_cert')) ?></textarea></div>
          <div class="form-group" style="grid-column:1/-1"><label>支付宝根证书（证书模式才填）</label>
            <textarea class="form-input" name="alipay_root_cert" rows="4" style="font-family:monospace;font-size:12px"><?= Security::e($payCfg('alipay_root_cert')) ?></textarea></div>
        </div>
      </div>

      <div style="border-top:1px dashed #e5e7eb;margin:16px 0;padding-top:14px">
        <div style="font-weight:600;margin-bottom:4px">易支付（彩虹易支付协议，任意兼容站点）</div>
        <div style="color:#999;font-size:12px;margin-bottom:10px">只需三项：商户ID、商户密钥、接口地址（易支付商户后台「商户信息」页可查）</div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px">
          <div class="form-group"><label>商户ID（PID）</label>
            <input class="form-input" name="epay_pid" value="<?= Security::eAttr($payCfg('epay_pid')) ?>" placeholder="如 1001"></div>
          <div class="form-group"><label>商户密钥（KEY）</label>
            <input class="form-input" type="password" name="epay_key" value="<?= Security::eAttr($payCfg('epay_key')) ?>" placeholder="商户后台查看"></div>
          <div class="form-group"><label>接口地址</label>
            <input class="form-input" name="epay_api" value="<?= Security::eAttr($payCfg('epay_api')) ?>" placeholder="如 https://pay.xxx.com 或 https://pay.xxx.com/submit.php"></div>
        </div>
      </div>

      <?php
      // 第三方渠道可在 payment_providers 之外，再用 payment_admin_fields 追加自己的配置框
      $extraFields = Plugin::filter('payment_admin_fields', '', [['provider' => $payProvider]]);
      echo is_string($extraFields) ? $extraFields : '';
      ?>

      <div class="text-right"><button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy"></i> 保存支付设置</button></div>
    </form>

    <div style="color:#999;font-size:12px;margin-top:14px;line-height:1.9;border-top:1px solid #f0f0f0;padding-top:12px">
      异步通知地址（按当前渠道自动生成）：
      <code><?= Security::e(Payment::notifyUrl($payProvider !== 'none' ? $payProvider : 'alipay')) ?></code><br>
      同步回跳地址：<code><?= Security::e(Payment::returnUrl($payProvider !== 'none' ? $payProvider : 'alipay')) ?></code><br>
      服务器需公网可访问；通知到达后自动验签 → 核对金额 → 标记已支付 → 触发 <code>payment_paid</code> 钩子。
    </div>
  </div>
</div>
<?php endif; ?>

<?php if ($payTab === 'migrate'): ?>
<?php
$pendingColor = (int)$payMig['pending_orders'] > 0 ? '#d97706' : '#059669';
$migCards = [
    ['旧支付设置', count($payMig['settings']) . ' 项', 'plugin_multiuser_* 里的渠道与密钥', '#374151'],
    ['旧订单记录', (int)$payMig['old_orders'] . ' 笔', $payMig['order_table'] !== '' ? '表 ' . $payMig['order_table'] : '未检测到旧表', '#374151'],
    ['已迁移', (int)$payMig['migrated_orders'] . ' 笔', '在新插件的订单表里', '#059669'],
    ['待迁移', (int)$payMig['pending_orders'] . ' 笔', '按订单号去重', $pendingColor],
];
?>
<div class="card" style="margin-bottom:16px">
  <div class="card-header">
    <span class="card-title"><i class="ti ti-transfer"></i> 旧数据迁移</span>
    <span style="margin-left:auto">
      <a class="btn btn-sm" href="<?= Security::eAttr(adminUrl('plugin.php?p=payment&tab=settings')) ?>">返回支付设置</a>
    </span>
  </div>

  <?php if (!$payMig['has_old']): ?>
  <div style="padding:52px 24px;text-align:center">
    <div style="font-size:15px;color:#374151;margin-bottom:8px">未检测到旧多用户插件的支付数据</div>
    <div style="font-size:12.5px;color:#9ca3af;line-height:1.9">
      settings 表里没有 <code>plugin_multiuser_*</code> 支付配置，也没有 <code>multiuser_pay_order</code> / <code>pay_order</code> 表
      —— <strong>无需迁移</strong>。
    </div>
  </div>
  <?php else: ?>
  <div style="padding:22px 24px">
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px">
      <?php foreach ($migCards as $c): ?>
      <div style="border:1px solid #eef0f2;border-radius:10px;padding:14px 16px;background:#fafbfc">
        <div style="font-size:12.5px;color:#8b93a1"><?= Security::e($c[0]) ?></div>
        <div style="font-size:22px;font-weight:500;color:<?= $c[3] ?>;margin-top:6px;line-height:1.2"><?= Security::e($c[1]) ?></div>
        <div style="font-size:12px;color:#9ca3af;margin-top:4px"><?= Security::e($c[2]) ?></div>
      </div>
      <?php endforeach; ?>
    </div>

    <div style="background:#f8fafc;border:1px solid #eef0f2;border-radius:10px;padding:14px 18px;margin-top:18px;font-size:12.5px;color:#6b7280;line-height:2">
      · <strong>只搬收钱相关的</strong>：支付渠道与各类密钥、单笔金额上下限、订单/充值记录。<br>
      · 旧插件的虚拟币汇率、充值套餐、演示充值开关属旧业务概念，本插件没有对应项，<strong>不搬</strong>。<br>
      · <strong>旧表与旧配置原样保留</strong>（只读不改），迁移后不影响回退；订单按订单号去重，<strong>可重复执行</strong>。
    </div>

    <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin-top:20px">
      <form method="POST" action="<?= Security::eAttr(adminUrl('plugin.php?p=payment&tab=migrate')) ?>" style="margin:0"
            onsubmit="return confirm('把旧多用户插件的支付设置与订单记录搬到支付中心？\n\n只读取旧数据，不改不删；订单按订单号去重，可重复执行。')">
        <?= Security::csrfField() ?>
        <input type="hidden" name="action" value="payment_migrate">
        <button type="submit" class="btn btn-primary" style="padding:9px 22px"><i class="ti ti-transfer"></i> 迁移支付设置与订单</button>
      </form>
      <?php if ((int)$payMig['pending_orders'] === 0 && (int)$payMig['migrated_orders'] > 0): ?>
        <span style="color:#059669;font-size:12.5px">✓ 旧订单已全部迁移</span>
      <?php endif; ?>
      <?php if ($payMig['migrated_at'] !== ''): ?>
        <span style="color:#9ca3af;font-size:12px">上次迁移：<?= Security::e($payMig['migrated_at']) ?></span>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($payTab === 'orders'): ?>
<div class="card" style="margin-bottom:16px">
  <div class="card-header"><span class="card-title">支付订单</span>
    <span style="color:#999;font-size:12px;margin-left:10px">最近 20 笔（全部业务方共用一张表）</span>
  </div>
  <div style="padding:14px 20px">
    <form method="GET" action="<?= Security::eAttr(adminUrl('plugin.php')) ?>" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
      <input type="hidden" name="p" value="payment">
      <input type="hidden" name="tab" value="orders">
      <div class="form-group" style="margin:0">
        <label>业务方</label>
        <select class="form-input" name="biz" style="min-width:160px">
          <option value="">全部</option>
          <?php foreach ($payBizTypes as $bt): ?>
          <option value="<?= Security::eAttr($bt['biz_type']) ?>" <?= $payFilterBiz === $bt['biz_type'] ? 'selected' : '' ?>>
            <?= Security::e($bt['biz_type']) ?>（<?= (int)$bt['cnt'] ?>）
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group" style="margin:0">
        <label>状态</label>
        <select class="form-input" name="st" style="min-width:120px">
          <option value="">全部</option>
          <?php foreach ($payStatusMap as $sk => $sv): ?>
          <option value="<?= Security::eAttr($sk) ?>" <?= $payFilterStatus === $sk ? 'selected' : '' ?>><?= Security::e($sv[0]) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button type="submit" class="btn btn-sm">筛选</button>
    </form>
  </div>
  <div style="padding:0 20px 20px">
    <?php if (!$payOrders): ?>
      <div style="color:#aaa;padding:10px 0">暂无订单</div>
    <?php else: ?>
    <div style="overflow-x:auto">
    <table class="data-table" style="width:100%">
      <thead><tr><th>订单号</th><th>业务方</th><th>用户</th><th>标题</th><th>金额(元)</th><th>渠道</th><th>状态</th><th>交易号</th><th>下单时间</th><th>支付时间</th></tr></thead>
      <tbody>
      <?php foreach ($payOrders as $o):
        [$stText, $stColor] = $payStatusMap[$o['status']] ?? [$o['status'], '#999'];
      ?>
        <tr>
          <td><code><?= Security::e($o['order_no']) ?></code></td>
          <td><?= Security::e($o['biz_type']) ?><?= $o['biz_id'] !== '' ? '<div style="color:#999;font-size:12px">' . Security::e($o['biz_id']) . '</div>' : '' ?></td>
          <td><?= (int)$o['user_id'] > 0 ? '#' . (int)$o['user_id'] : '<span style="color:#999">游客</span>' ?></td>
          <td><?= Security::e($o['title']) ?></td>
          <td><?= number_format((float)$o['amount'], 2) ?></td>
          <td><?= Security::e($o['provider'] . '/' . $o['channel']) ?></td>
          <td style="color:<?= $stColor ?>"><?= $stText ?></td>
          <td style="max-width:150px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?= Security::eAttr($o['trade_no']) ?>"><?= Security::e($o['trade_no'] ?: '-') ?></td>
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
<?php endif; ?>
