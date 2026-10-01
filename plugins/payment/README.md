# 支付中心（payment）插件

全站统一的收款通道。**本插件只管收钱**：建单、跳收银台、验签、标记已支付、广播结果。
「收钱之后干什么」（加币、发货、开通会员、开权限）由下单的业务插件在自己的 `payment_paid` 钩子里完成，两边不耦合。

- 内置渠道：支付宝官方（RSA2，电脑/手机网站支付）、易支付（彩虹协议，支付宝/微信/QQ 钱包）
- 第三方渠道：经 `payment_providers` 过滤器注册，无需改本插件代码
- 订单表：`{prefix}payment_order`（全站共用一张，用 `biz_type` / `biz_id` 区分是谁的单）

---

## 一、站长配置（后台 → 扩展功能 → 支付中心）

1. 插件管理里启用「支付中心」
2. 支付设置里选渠道（支付宝 / 易支付），填好密钥保存
3. 把页面底部显示的「异步通知地址」确认能被公网访问（支付宝/易支付要能回调到）

配置键（settings 表，`plugin_payment_*`）：

| 键 | 说明 |
|---|---|
| `provider` | `none` / `alipay` / `epay` / 第三方注册 key |
| `min` `max` | 单笔金额上下限（元） |
| `return_url` | 兜底回跳地址（业务插件没给时用；仅允许站内地址） |
| `alipay_app_id` `alipay_gateway` `alipay_private_key` `alipay_public_key` | 支付宝公钥模式四件套 |
| `alipay_app_cert` `alipay_root_cert` | 支付宝证书模式才填 |
| `epay_api` `epay_pid` `epay_key` | 易支付三项 |

日志频道 `payment`（后台「日志设置」可单独开关）：建单 / 收到通知 / 支付成功。

---

## 二、业务插件怎么卖东西（对接示例）

### 1. 下单并跳收银台

```php
// 你的插件里，用户点「立即购买」时
if (!class_exists('Payment') || !Payment::enabled()) {
    // 支付插件未启用/未配置：直接提示，别硬下单
    return ['ok' => false, 'msg' => '站内支付暂未开通'];
}

$r = Payment::createOrder([
    'biz_type'   => 'shop',                 // 建议用你的插件名，后台筛选与回调都靠它
    'biz_id'     => (string)$myOrderId,     // 你自己的单据号，回调时原样带回
    'user_id'    => $uid,                   // 可省：默认取当前登录用户，无登录态为 0（游客）
    'title'      => 'VIP 会员 30 天',
    'amount'     => 9.90,                   // 元
    'channel'    => 'alipay',               // 可省：默认取当前渠道第一个支付方式
    'return_url' => '/ucenter/orders/',     // 支付完成后回跳（站内地址）
    'meta'       => ['sku' => 'vip30'],     // 附加数据，回调原样带回
]);
if (!$r['ok']) {
    return $r; // 金额超限 / 支付方式无效 / 渠道未配置
}

// 两种方式把用户送去付款，任选其一：
redirect(Payment::payUrl($r['order']));          // A. 跳插件自带的发起支付入口（推荐，游客也能用）

$pay = Payment::buildPay($r['order']);           // B. 自己渲染：$pay['type']='redirect' 用 $pay['url']；
                                                 //    'html' 则直接 echo $pay['html']（自动提交表单）
```

### 2. 收钱后发货（关键：在钩子里完成）

```php
Plugin::registerHook('payment_paid', function ($p) {
    if (($p['biz_type'] ?? '') !== 'shop') {
        return;                       // 不是你的单，别动
    }
    $myOrderId = (int)($p['biz_id'] ?? 0);
    $sku       = (string)($p['meta']['sku'] ?? '');

    // 这里做你自己的事：加币 / 开通会员 / 标记订单已付款 / 发货
    MyShop::markPaid($myOrderId, $p['trade_no']);

    Logger::log('shop', "订单 {$myOrderId} 已支付：{$p['order_no']} 金额 {$p['amount']}");
});
```

**幂等**：`payment_paid` 对同一订单只会触发一次（`markPaid` 用 `WHERE status='pending'` 做幂等更新），
重复通知、同步回跳都不会重复发货。

### 3. 查单 / 轮询

```php
$order = Payment::orderByNo($no);                     // 按订单号
$order = Payment::orderByBiz('shop', (string)$id);    // 按业务方单据号
$list  = Payment::userOrders($uid, 20, 'shop');       // 某用户的订单（做「我的订单」页）
```

前端想等支付结果，轮询订单自带的查询链接即可（返回 JSON）：

```php
$queryUrl = Payment::queryUrl($order);  // ?c=query&no=...&t=... → {status:'paid'|'pending', paid:true, ...}
```

### 4. 其它

```php
Payment::channels();                 // 当前渠道可用的支付方式 ['alipay'=>'支付宝', ...]
Payment::closeOrder($no, '用户取消'); // 关闭未支付订单
Payment::meta($order);               // 取回建单时塞的 meta（数组）
```

---

## 三、回调入口

`/plugins/payment/public/callback.php`

| 参数 | 用途 |
|---|---|
| `?c=notify&ch=渠道` | 渠道异步通知（服务器对服务器，靠验签，无登录态） |
| `?c=return&ch=渠道` | 同步回跳（用户浏览器） |
| `?c=start&no=订单号&t=令牌` | 发起支付，跳收银台 |
| `?c=query&no=订单号&t=令牌` | 订单状态 JSON（供前端轮询） |

安全设计：

- `notify` 不依赖 Session/CSRF，安全性来自渠道验签（RSA2 / MD5）
- 通知金额与订单金额不符 → 拒绝入账并关单、写错误日志（防篡改）
- `start` / `query` 靠订单 `token`（或「当前登录用户 = 下单人」）鉴权，订单号不会被遍历
- 回跳地址 `return_url` 只放行站内相对路径与本站绝对地址（防开放重定向、防伪协议）

支付宝的一个历史坑已在代码里规避：异步通知**不能**用 `$_POST` 验签（PHP 会把参数名里的 `.` 转成 `_`，
重建的验签串与支付宝不一致 → 永远验签失败）。`PayAlipay::notifyParams()` 从原始请求体解析。

---

## 四、接入第三方支付渠道

不用改本插件。在你的插件里注册一个渠道即可（后台「支付渠道」下拉会自动出现）：

```php
Plugin::addFilter('payment_providers', function (array $providers) {
    $providers['mypay'] = [
        'label'    => '我的支付',
        'channels' => ['alipay' => '支付宝', 'wxpay' => '微信'],
        'ready'    => function () { return mypay_configured(); },
        'missing'  => '我的支付：需填 AppKey 与密钥',
        // 返回 ['ok'=>bool,'msg'=>string,'type'=>'redirect'|'html','url'=>string,'html'=>string]
        'pay'      => function (array $order) { return MyPay::pay($order); },
        // 返回 ['ok'=>bool,'msg'=>string,'order_no'=>string,'trade_no'=>string,'buyer'=>string,'amount'=>float]
        'verify'   => function (array $params) { return MyPay::verifyNotify($params); },
    ];
    return $providers;
});
```

额外配置框可挂 `payment_admin_fields` 过滤器，字段名用 `pay_extra_{配置key}` 前缀，提交后会自动落到 `plugin_payment_{配置key}`。

---

## 五、从旧 multiuser 支付模块迁移（后台一键）

旧的多用户插件内置支付（表 `multiuser_pay_order`，只服务虚拟币充值与会员升级）已随 multiuser 一起下线。
新插件**自带迁移入口**：后台「支付中心」页顶部第二个按钮 **旧数据迁移**（与「支付设置」「订单记录」平级的独立页面），
进去点「迁移支付设置与订单」即可。旧数据未搬完时该按钮上会带一个橙色小圆点。

规则：

- **检测不到就不显示按钮**：settings 表里没有 `plugin_multiuser_*` 支付配置、也没有
  `multiuser_pay_order`（或更早的 `pay_order`）表时，该卡片只显示「无需迁移」。
- **只搬收钱相关的**：支付渠道与各类密钥、单笔金额上下限、订单/充值记录。
  旧插件的 `pay_rate`（币汇率）、`pay_packages`（充值套餐）、`pay_demo` 属旧业务概念，新插件没有对应项，不搬。
- **只读旧数据，不改不删**：旧表与旧配置原样保留，随时可回退。
- **幂等**：设置只覆盖「旧值非空」的项（旧渠道为 `none` 时跳过，不覆盖新配置）；
  订单按 `order_no` 去重（`INSERT IGNORE`），重复点按钮不会重复入账。

订单字段映射：

| 旧（multiuser_pay_order） | 新（payment_order） |
|---|---|
| `order_no` | `order_no`（原样保留，便于对账） |
| `order_type`（recharge/vip） | `biz_type` 固定 `multiuser`，`biz_id` = 原 `order_type` |
| `amount` / `provider` / `channel` / `status` / `trade_no` / `buyer` / `notify_raw` / `created_at` / `paid_at` | 同名直搬 |
| `coin` / `order_type` / `tier_id` | 收进 `meta`（JSON），保留原始业务含义 |
| `title`（旧表没有） | 充值单填「虚拟币充值 X 元」，会员单填「会员升级（原等级ID N）」 |

其它差异：

| 旧（multiuser pay） | 新（payment） |
|---|---|
| 订单表只记充值/会员，入币逻辑写死在支付模块里 | 订单表通用，入账/发货交给业务插件的 `payment_paid` 钩子 |
| 订单字段 `order_type` / `tier_id` | 改为 `biz_type` / `biz_id` + `meta`（JSON），任何业务都能塞自己的数据 |
| 回调入口 `/plugins/multiuser/public/pay.php` | `/plugins/payment/public/callback.php` |
| 钩子 `mu_pay_paid` | 钩子 `payment_paid` |

> 迁移实现见 `plugins/payment/migrate.php`；接线自检脚本 `.workbuddy/tools/check_payment.py`
> （校验 INSERT 列名/占位符/传参个数、映射键是否在 schema 声明、去重幂等）。
