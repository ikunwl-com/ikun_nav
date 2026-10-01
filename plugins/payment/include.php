<?php
/**
 * 支付中心（payment）插件 - 主文件（启用时由 Plugin::init() 加载）
 * ------------------------------------------------------------------
 * 定位：本插件只管「收钱」—— 建单、跳收银台、验签、标记已支付、广播结果。
 *      「收钱之后干什么」（加币、发货、开通会员、开权限）由下单的业务插件
 *       在自己的 payment_paid 钩子里完成，两边不耦合。
 *
 * 对外 API（其它插件 / 主题直接调用，无需关心渠道细节）：
 *   Payment::enabled()                渠道是否已配置完整可用
 *   Payment::channels()               当前可用支付方式 ['alipay'=>'支付宝', ...]
 *   Payment::createOrder(array $data) 建单，返回订单行（含 order_no / token / pay_url）
 *   Payment::buildPay(array $order)   构建收银台跳转（redirect 或自动提交表单 html）
 *   Payment::orderByNo(string $no)    按订单号查单（业务插件查自己订单状态）
 *   Payment::payUrl(array $order)     发起支付链接（带 token，游客也能用）
 *   Payment::queryUrl(array $order)   订单状态 JSON 查询链接（供前端轮询）
 *   Payment::closeOrder($no, $reason) 关闭未支付订单
 *
 * 钩子：
 *   payment_paid           支付成功（幂等，只触发一次）
 *   payment_order_created  订单创建完成
 *   payment_providers      过滤器：追加第三方支付渠道（见 README.md）
 *
 * 回调入口：/plugins/payment/public/callback.php
 *   ?c=notify&ch=渠道   渠道异步通知（服务器对服务器，靠验签）
 *   ?c=return           同步回跳（用户浏览器）
 *   ?c=start&no=&t=     发起支付（跳收银台）
 *   ?c=query&no=&t=     订单状态 JSON（供前端轮询）
 *
 * 配置键（plugin_payment_*，后台「支付中心」页填写）：
 *   provider / min / max / return_url
 *   alipay_app_id / alipay_gateway / alipay_private_key / alipay_public_key
 *   alipay_app_cert / alipay_root_cert（证书模式才填）
 *   epay_api / epay_pid / epay_key
 */

if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Forbidden');
}

/** 插件版本（对外契约版本，业务插件可用 Payment::version() 判断兼容性） */
if (!defined('PAYMENT_VERSION')) {
    define('PAYMENT_VERSION', '1.0.0');
}

/** 回调入口的站内相对路径（统一收口，改入口只改这里） */
if (!defined('PAYMENT_CALLBACK')) {
    define('PAYMENT_CALLBACK', '/plugins/payment/public/callback.php');
}

/** 读取本插件配置（带默认值） */
function payment_config(string $key, string $default = ''): string
{
    $val = Plugin::config('payment', $key, null);
    return $val === null ? $default : (string)$val;
}

// =====================================================================
//                     支付渠道注册表（可扩展）
// ---------------------------------------------------------------------
//  内置渠道：alipay（支付宝官方 RSA2）、epay（易支付/彩虹协议）
//  第三方渠道：插件经 payment_providers 过滤器追加，结构一致即可，
//              不必改动本文件（见 README.md「接入第三方渠道」）。
// =====================================================================
class PaymentProviders
{
    private static $providers = [];

    /**
     * 注册一个支付渠道
     * @param string $key   渠道标识（存进订单 provider 字段）
     * @param array  $def    [
     *     'label'    => 渠道名,
     *     'channels' => ['alipay'=>'支付宝', 'wxpay'=>'微信'],  该渠道支持的支付方式
     *     'ready'    => callable(): bool            配置是否完整
     *     'missing'  => string                      配置缺失提示文案
     *     'pay'      => callable(array $order): array{ok,msg,type,url,html}
     *     'verify'   => callable(array $params): array{ok,msg,order_no,trade_no,buyer,amount}
     * ]
     */
    public static function register(string $key, array $def): void
    {
        self::$providers[$key] = array_merge([
            'label'    => $key,
            'channels' => [],
            'ready'    => null,
            'missing'  => '',
            'pay'      => null,
            'verify'   => null,
        ], $def);
    }

    /** 全部渠道（内置 + 插件经 payment_providers 追加） */
    public static function all(): array
    {
        $all = self::$providers;
        $extra = Plugin::filter('payment_providers', [], [['providers' => $all]]);
        if (is_array($extra)) {
            foreach ($extra as $k => $def) {
                if (!is_array($def)) {
                    continue;
                }
                $key = (string)$k;
                if ($key === '') {
                    continue;
                }
                $all[$key] = array_merge([
                    'label'    => $key,
                    'channels' => [],
                    'ready'    => null,
                    'missing'  => '',
                    'pay'      => null,
                    'verify'   => null,
                ], $def);
            }
        }
        return $all;
    }

    public static function get(string $key): ?array
    {
        if ($key === '') {
            return null;
        }
        $all = self::all();
        return isset($all[$key]) && is_array($all[$key]) ? $all[$key] : null;
    }

    /** 后台渠道下拉用：['key' => '标签', ...] */
    public static function options(): array
    {
        $out = [];
        foreach (self::all() as $key => $def) {
            $out[$key] = (string)($def['label'] ?? $key);
        }
        return $out;
    }
}

// =====================================================================
//                          密钥规范化工具
// =====================================================================
class PayKey
{
    /** 裸 base64 私钥 → PEM（自动尝试 PKCS8 / PKCS1） */
    public static function privateKey(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '' || strpos($raw, '-----BEGIN') === 0) {
            return $raw;
        }
        $body = preg_replace('/\s+/', '', $raw);
        $pem = "-----BEGIN PRIVATE KEY-----\n" . chunk_split($body, 64, "\n") . "-----END PRIVATE KEY-----";
        if (@openssl_pkey_get_private($pem) !== false) {
            return $pem;
        }
        return "-----BEGIN RSA PRIVATE KEY-----\n" . chunk_split($body, 64, "\n") . "-----END RSA PRIVATE KEY-----";
    }

    /** 裸 base64 公钥 → PEM */
    public static function publicKey(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '' || strpos($raw, '-----BEGIN') === 0) {
            return $raw;
        }
        $body = preg_replace('/\s+/', '', $raw);
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split($body, 64, "\n") . "-----END PUBLIC KEY-----";
    }
}

// =====================================================================
//                      支付宝官方（RSA2）
// =====================================================================
class PayAlipay
{
    public static function gateway(): string
    {
        $g = payment_config('alipay_gateway', '');
        return $g !== '' ? rtrim($g, '/') : 'https://openapi.alipay.com/gateway.do';
    }

    public static function ready(): bool
    {
        return payment_config('alipay_app_id', '') !== ''
            && payment_config('alipay_private_key', '') !== ''
            && payment_config('alipay_public_key', '') !== '';
    }

    /**
     * RSA2 签名：待签名串按 key ASCII 排序 k=v&k=v（值不编码）。
     *
     * 【关键】必须保留 sign_type！支付宝网关生成的验签串包含 sign_type
     * （网关报 invalid-signature 时给出的「网关生成的验签字符串」末尾即为
     * &sign_type=RSA2&timestamp=...&version=1.0），所以商户侧签名串也必须包含，
     * 只排除 sign 本身。旧实现误把 sign_type 也 unset，导致签名串与网关不符。
     */
    public static function sign(array $params): string
    {
        unset($params['sign']);
        ksort($params);
        $str = '';
        foreach ($params as $k => $v) {
            $str .= $k . '=' . $v . '&';
        }
        $str = rtrim($str, '&');
        $key = PayKey::privateKey(payment_config('alipay_private_key', ''));
        openssl_sign($str, $signature, $key, OPENSSL_ALGO_SHA256);
        return base64_encode($signature);
    }

    /**
     * 验签（异步通知 / 同步回跳参数）：排除 sign 与 sign_type，其余按 k=v 重建验签串。
     * 空值跳过，值原样不做清理 —— 与支付宝官方验签规则严格对齐。
     */
    public static function verify(array $params): bool
    {
        $sign = (string)($params['sign'] ?? '');
        $signType = (string)($params['sign_type'] ?? 'RSA2');
        if ($sign === '') {
            return false;
        }
        unset($params['sign'], $params['sign_type']);
        ksort($params);
        $str = '';
        foreach ($params as $k => $v) {
            if ($v === '' || $v === null) {
                continue;
            }
            $str .= $k . '=' . $v . '&';
        }
        $str = rtrim($str, '&');
        $pubKey = payment_config('alipay_public_key', '');
        if ($pubKey === '' && self::certReady()) {
            $pubKey = self::rootCertPublicKey();
        }
        if ($pubKey === '') {
            return false;
        }
        $pub = PayKey::publicKey($pubKey);
        $algo = strtoupper($signType) === 'RSA' ? OPENSSL_ALGO_SHA1 : OPENSSL_ALGO_SHA256;
        return openssl_verify($str, base64_decode($sign), $pub, $algo) === 1;
    }

    /** 从支付宝根证书提取平台公钥（证书模式验签用） */
    private static function rootCertPublicKey(): string
    {
        $cert = payment_config('alipay_root_cert', '');
        if ($cert === '') {
            return '';
        }
        $res = @openssl_pkey_get_public($cert);
        if ($res === false) {
            return '';
        }
        $details = @openssl_pkey_get_details($res);
        return is_array($details) && !empty($details['key']) ? (string)$details['key'] : '';
    }

    /** 是否配置了证书模式（应用公钥证书 + 支付宝根证书均填写） */
    public static function certReady(): bool
    {
        return payment_config('alipay_app_cert', '') !== ''
            && payment_config('alipay_root_cert', '') !== '';
    }

    /** 应用公钥证书序列号（证书模式加签必需） */
    public static function appCertSn(): string
    {
        $cert = payment_config('alipay_app_cert', '');
        if ($cert === '') {
            return '';
        }
        $ssl = @openssl_x509_parse($cert);
        if ($ssl === false || !isset($ssl['issuer'], $ssl['serialNumber'])) {
            return '';
        }
        return md5(self::certIssuerStr($ssl['issuer']) . $ssl['serialNumber']);
    }

    /** 支付宝根证书序列号（证书模式加签必需） */
    public static function rootCertSn(): string
    {
        $cert = payment_config('alipay_root_cert', '');
        if ($cert === '') {
            return '';
        }
        $arr = explode("\n", $cert);
        $certs = [];
        $last = 0;
        for ($i = 0; $i < count($arr); $i++) {
            if (strpos($arr[$i], '-----BEGIN CERTIFICATE-----') !== false) {
                $last = $i;
            }
            if (strpos($arr[$i], '-----END CERTIFICATE-----') !== false) {
                $certs[] = implode("\n", array_slice($arr, $last, $i - $last + 1));
            }
        }
        if (empty($certs)) {
            return '';
        }
        $ssl = @openssl_x509_parse($certs[0]);
        if ($ssl === false || !isset($ssl['issuer'], $ssl['serialNumber'])) {
            return '';
        }
        return md5(self::certIssuerStr($ssl['issuer']) . $ssl['serialNumber']);
    }

    /** issuer 数组拼成 key=value&...（与官方算法一致，不排序，按 openssl 返回顺序） */
    private static function certIssuerStr(array $issuer): string
    {
        $parts = [];
        foreach ($issuer as $k => $v) {
            $parts[] = $k . '=' . $v;
        }
        return implode('&', $parts);
    }

    /**
     * 构建支付跳转（PC → 电脑网站支付；手机 UA → 手机网站支付）
     * @return array{ok:bool,msg:string,type:string,url:string,html:string}
     */
    public static function pay(array $order): array
    {
        if (!self::ready()) {
            return ['ok' => false, 'msg' => '支付宝配置不完整（AppId / 应用私钥 / 支付宝公钥）', 'type' => '', 'url' => '', 'html' => ''];
        }
        $isMobile = preg_match('/mobile|android|iphone|ipad|ipod/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')) === 1;
        $method = $isMobile ? 'alipay.trade.wap.pay' : 'alipay.trade.page.pay';
        $productCode = $isMobile ? 'QUICK_WAP_WAY' : 'FAST_INSTANT_TRADE_PAY';

        $amount = sprintf('%.2f', (float)$order['amount']);
        $subject = trim((string)($order['title'] ?? ''));
        if ($subject === '') {
            $subject = '商品购买';
        }
        $subject = mb_substr($subject, 0, 100);

        $biz = [
            'out_trade_no' => (string)$order['order_no'],
            'total_amount' => $amount,
            'subject'      => $subject,
            'product_code' => $productCode,
        ];

        // 清理配置值里的不可见字符/反引号，保证「签名用的字符串」与「表单实际提交的值」
        // 逐字节相同（换行/空格污染会直接导致 invalid-signature）。
        $clean = static function ($v): string {
            return is_string($v) ? trim(str_replace(["\r", "\n", "\t", '`', "\x00"], '', $v)) : (string)$v;
        };

        $params = [
            'app_id'      => $clean(payment_config('alipay_app_id', '')),
            'method'      => $method,
            'format'      => 'JSON',
            'charset'     => 'utf-8',
            'sign_type'   => 'RSA2',
            'timestamp'   => date('Y-m-d H:i:s'),
            'version'     => '1.0',
            'notify_url'  => $clean(Payment::notifyUrl('alipay')),
            'return_url'  => $clean(Payment::returnUrl('alipay')),
            'biz_content' => json_encode($biz, JSON_UNESCAPED_UNICODE),
        ];
        // 证书模式：请求需带应用证书序列号与支付宝根证书序列号，否则网关找不到证书报错
        if (self::certReady()) {
            $appSn = self::appCertSn();
            $rootSn = self::rootCertSn();
            if ($appSn !== '' && $rootSn !== '') {
                $params['app_cert_sn'] = $appSn;
                $params['alipay_root_cert_sn'] = $rootSn;
            }
        }
        $params['sign'] = self::sign($params);

        $gateway = self::gateway();
        // 支付宝要求 charset 出现在网关 URL 查询串里（只放表单字段会导致网关验签失败）
        $action = $gateway . (strpos($gateway, '?') === false ? '?charset=utf-8' : '&charset=utf-8');
        $html = '<form id="payAlipayForm" method="POST" action="' . Security::eAttr($action) . '">';
        foreach ($params as $k => $v) {
            $html .= '<input type="hidden" name="' . Security::eAttr($k) . '" value="' . Security::eAttr($v) . '">';
        }
        $html .= '</form><script>document.getElementById("payAlipayForm").submit();</script>';
        return ['ok' => true, 'msg' => 'ok', 'type' => 'html', 'url' => '', 'html' => $html];
    }

    /**
     * 异步通知参数：必须从原始请求体手动解析。
     * PHP 会把外部变量名里的 "." 转成 "_"，而支付宝通知含 fund_bill_list[0].amount
     * 这类带点键名，键名被改写后重建的验签串与支付宝不一致 → 永远验签失败
     * （表现：支付成功、同步回跳正常，但通知不入账）。
     */
    public static function notifyParams(): array
    {
        $rawBody = (string)file_get_contents('php://input');
        $out = [];
        foreach (explode('&', $rawBody) as $pair) {
            if ($pair === '') {
                continue;
            }
            $pos = strpos($pair, '=');
            if ($pos === false) {
                $out[urldecode($pair)] = '';
            } else {
                $out[urldecode(substr($pair, 0, $pos))] = urldecode(substr($pair, $pos + 1));
            }
        }
        return $out !== [] ? $out : $_POST;
    }

    /** 校验异步通知并返回标准化结果 */
    public static function verifyNotify(array $params): array
    {
        if (!self::verify($params)) {
            return ['ok' => false, 'msg' => '验签失败', 'order_no' => '', 'trade_no' => '', 'buyer' => '', 'amount' => 0];
        }
        if (!in_array((string)($params['trade_status'] ?? ''), ['TRADE_SUCCESS', 'TRADE_FINISHED'], true)) {
            return ['ok' => false, 'msg' => 'trade_status=' . (string)($params['trade_status'] ?? '?'),
                    'order_no' => '', 'trade_no' => '', 'buyer' => '', 'amount' => 0];
        }
        return [
            'ok'       => true,
            'msg'      => '',
            'order_no' => (string)($params['out_trade_no'] ?? ''),
            'trade_no' => (string)($params['trade_no'] ?? ''),
            'buyer'    => (string)($params['buyer_logon_id'] ?? ($params['buyer_id'] ?? '')),
            'amount'   => (float)($params['total_amount'] ?? 0),
        ];
    }
}

// =====================================================================
//                  易支付（彩虹易支付协议，MD5）
// =====================================================================
class PayEpay
{
    public static function ready(): bool
    {
        return payment_config('epay_api', '') !== ''
            && payment_config('epay_pid', '') !== ''
            && payment_config('epay_key', '') !== '';
    }

    /** 签名：参数按 ASCII 排序、空值不参与、k=v&k=v 拼接后直接 + 商户密钥 取 md5 */
    public static function sign(array $params): string
    {
        unset($params['sign'], $params['sign_type']);
        ksort($params);
        $str = '';
        foreach ($params as $k => $v) {
            if ($v === '' || $v === null) {
                continue;
            }
            $str .= $k . '=' . $v . '&';
        }
        $str = rtrim($str, '&');
        return md5($str . payment_config('epay_key', ''));
    }

    /** 验证回调签名 */
    public static function verify(array $params): bool
    {
        $sign = (string)($params['sign'] ?? '');
        if ($sign === '') {
            return false;
        }
        return hash_equals(self::sign($params), $sign);
    }

    /** 易支付收银台地址（自动补 /submit.php，站长常只填域名） */
    public static function gateway(): string
    {
        $url = trim(payment_config('epay_api', ''));
        if (stripos($url, 'http') !== 0) {
            $url = 'https://' . $url;
        }
        $url = rtrim($url, '/');
        if (!preg_match('#/submit\.php$#i', $url)) {
            $url .= '/submit.php';
        }
        return $url;
    }

    /**
     * 构建支付跳转 URL
     * @return array{ok:bool,msg:string,type:string,url:string,html:string}
     */
    public static function pay(array $order): array
    {
        if (!self::ready()) {
            return ['ok' => false, 'msg' => '易支付配置不完整（接口地址 / 商户ID / 商户密钥）', 'type' => '', 'url' => '', 'html' => ''];
        }
        $subject = trim((string)($order['title'] ?? ''));
        if ($subject === '') {
            $subject = '商品购买';
        }
        $params = [
            'pid'          => payment_config('epay_pid', ''),
            'type'         => (string)($order['channel'] ?? 'alipay'),
            'out_trade_no' => (string)$order['order_no'],
            'notify_url'   => Payment::notifyUrl('epay'),
            'return_url'   => Payment::returnUrl('epay'),
            'name'         => mb_substr($subject, 0, 60),
            'money'        => sprintf('%.2f', (float)$order['amount']),
        ];
        $params['sign'] = self::sign($params);
        $params['sign_type'] = 'MD5';
        $url = self::gateway();
        $sep = strpos($url, '?') === false ? '?' : '&';
        return ['ok' => true, 'msg' => 'ok', 'type' => 'redirect', 'url' => $url . $sep . http_build_query($params), 'html' => ''];
    }

    /**
     * 校验回调（GET/POST 合并参数）。
     * 彩虹易支付异步通知成功字段为 trade_status=TRADE_SUCCESS / TRADE_FINISHED；
     * status=1 是码支付协议格式，两者都兼容。
     */
    public static function verifyNotify(array $params): array
    {
        if (!self::verify($params)) {
            return ['ok' => false, 'msg' => '验签失败', 'order_no' => '', 'trade_no' => '', 'buyer' => '', 'amount' => 0];
        }
        $tradeStatus = (string)($params['trade_status'] ?? '');
        $status = (string)($params['status'] ?? '');
        if ($tradeStatus !== 'TRADE_SUCCESS' && $tradeStatus !== 'TRADE_FINISHED' && $status !== '1') {
            $got = $tradeStatus !== '' ? $tradeStatus : ($status !== '' ? $status : '?');
            return ['ok' => false, 'msg' => 'trade_status=' . $got, 'order_no' => '', 'trade_no' => '', 'buyer' => '', 'amount' => 0];
        }
        return [
            'ok'       => true,
            'msg'      => '',
            'order_no' => (string)($params['out_trade_no'] ?? ''),
            'trade_no' => (string)($params['trade_no'] ?? ''),
            'buyer'    => (string)($params['buyer'] ?? ''),
            'amount'   => (float)($params['money'] ?? 0),
        ];
    }
}

// =====================================================================
//                        支付门面（对外唯一入口）
// =====================================================================
class Payment
{
    /** @var bool 本次请求是否已确认订单表存在 */
    private static $tableReady = false;

    public static function version(): string
    {
        return PAYMENT_VERSION;
    }

    public static function cfg(string $key, string $default = ''): string
    {
        return payment_config($key, $default);
    }

    /** 幂等确保订单表存在（老站升级未重建 schema 时自动补建） */
    public static function ensureTable(): void
    {
        if (self::$tableReady) {
            return;
        }
        try {
            $full = Database::table('payment_order');
            $exists = Database::queryOne(
                "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?",
                [$full]
            );
            if (!$exists) {
                // 运行时建表：表名必须用 Database::table() 的真实表名，不能写 {prefix} 占位符
                $sql = "CREATE TABLE IF NOT EXISTS `{$full}` (
                    id BIGINT PRIMARY KEY AUTO_INCREMENT,
                    order_no VARCHAR(40) NOT NULL COMMENT '商户订单号',
                    biz_type VARCHAR(32) NOT NULL DEFAULT 'general' COMMENT '业务方标识',
                    biz_id VARCHAR(64) NOT NULL DEFAULT '' COMMENT '业务方单据号',
                    user_id INT NOT NULL DEFAULT 0 COMMENT '下单用户ID(0=游客)',
                    title VARCHAR(150) NOT NULL DEFAULT '' COMMENT '商品/订单标题',
                    amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT '支付金额(元)',
                    provider VARCHAR(20) NOT NULL DEFAULT '' COMMENT '支付渠道',
                    channel VARCHAR(20) NOT NULL DEFAULT '' COMMENT '支付方式',
                    status VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT 'pending/paid/closed',
                    trade_no VARCHAR(64) NOT NULL DEFAULT '' COMMENT '渠道交易号',
                    buyer VARCHAR(64) NOT NULL DEFAULT '' COMMENT '买家账号',
                    return_url VARCHAR(255) NOT NULL DEFAULT '' COMMENT '支付完成回跳地址',
                    meta TEXT NULL COMMENT '业务方附加数据(JSON)',
                    token VARCHAR(32) NOT NULL DEFAULT '' COMMENT '订单令牌',
                    client_ip VARCHAR(50) NOT NULL DEFAULT '' COMMENT '下单IP',
                    notify_raw TEXT NULL COMMENT '异步通知原文',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    paid_at TIMESTAMP NULL,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY uk_pay_order_no (order_no),
                    INDEX idx_pay_user (user_id),
                    INDEX idx_pay_status (status),
                    INDEX idx_pay_biz (biz_type, biz_id),
                    INDEX idx_pay_created (created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='统一支付订单(payment插件)'";
                Database::execute($sql);
                Logger::log('plugin_info', 'payment 插件自动补建表 payment_order（老版本升级自愈）');
            }
            self::$tableReady = true;
        } catch (Throwable $e) {
            Logger::log('plugin_error', 'payment 订单表自检失败: ' . $e->getMessage());
            self::$tableReady = true; // 失败不反复重试，避免放大故障
        }
    }

    // ---------------- 渠道状态 ----------------

    public static function provider(): string
    {
        $p = self::cfg('provider', 'none');
        return PaymentProviders::get($p) !== null ? $p : 'none';
    }

    /** 当前渠道配置是否完整 */
    public static function ready(): bool
    {
        $def = PaymentProviders::get(self::provider());
        if ($def === null) {
            return false;
        }
        if (is_callable($def['ready'])) {
            return (bool)call_user_func($def['ready']);
        }
        return false;
    }

    /** 是否已选渠道且配置完整（可真实收款） */
    public static function enabled(): bool
    {
        return self::provider() !== 'none' && self::ready();
    }

    /** 配置缺失提示（已选渠道但未填全时给管理员看） */
    public static function missingText(): string
    {
        $def = PaymentProviders::get(self::provider());
        if ($def === null) {
            return '';
        }
        return (string)($def['missing'] ?? '');
    }

    /** 当前渠道支持的支付方式 ['key'=>'名称'] */
    public static function channels(): array
    {
        $def = PaymentProviders::get(self::provider());
        if ($def === null) {
            return [];
        }
        $channels = $def['channels'] ?? [];
        return is_array($channels) ? $channels : [];
    }

    // ---------------- URL ----------------

    public static function callbackUrl(string $action, array $params = []): string
    {
        return PAYMENT_CALLBACK . ($params ? '?' . http_build_query(array_merge(['c' => $action], $params)) : '?c=' . rawurlencode($action));
    }

    public static function notifyUrl(string $channel): string
    {
        return getCurrentSiteUrl() . PAYMENT_CALLBACK . '?c=notify&ch=' . rawurlencode($channel);
    }

    public static function returnUrl(string $channel): string
    {
        return getCurrentSiteUrl() . PAYMENT_CALLBACK . '?c=return&ch=' . rawurlencode($channel);
    }

    /** 发起支付（跳收银台）；带 token，游客也能用 */
    public static function payUrl(array $order): string
    {
        return getCurrentSiteUrl() . self::callbackUrl('start', [
            'no' => (string)($order['order_no'] ?? ''),
            't'  => (string)($order['token'] ?? ''),
        ]);
    }

    /** 订单状态 JSON 查询（供业务插件前端轮询支付结果） */
    public static function queryUrl(array $order): string
    {
        return getCurrentSiteUrl() . self::callbackUrl('query', [
            'no' => (string)($order['order_no'] ?? ''),
            't'  => (string)($order['token'] ?? ''),
        ]);
    }

    // ---------------- 建单 / 查单 ----------------

    public static function makeOrderNo(): string
    {
        return 'PA' . date('ymdHis') . str_pad((string)mt_rand(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    private static function makeToken(): string
    {
        try {
            return bin2hex(random_bytes(8));
        } catch (Throwable $e) {
            return md5(uniqid('pay', true) . mt_rand());
        }
    }

    /**
     * 创建支付订单
     *
     * @param array $data [
     *   'biz_type'   => 'shop',             业务方标识（建议用插件名），默认 general
     *   'biz_id'     => '订单号',            业务方单据号
     *   'user_id'    => 123,                下单用户；不传则取当前登录用户（无登录态为 0）
     *   'title'      => 'VIP 会员 30 天',    收银台展示标题
     *   'amount'     => 9.90,               金额（元）
     *   'channel'    => 'alipay',           支付方式；不传取当前渠道第一个
     *   'return_url' => '/ucenter/order/',  支付完成后回跳（站内相对路径或本站绝对地址）
     *   'meta'       => ['sku' => 'vip30'], 附加数据，回调原样带回
     * ]
     * @return array{ok:bool,msg:string,order:?array}
     */
    public static function createOrder(array $data): array
    {
        self::ensureTable();
        if (!self::enabled()) {
            return ['ok' => false, 'msg' => '支付渠道未配置或未启用，无法收款', 'order' => null];
        }
        $amount = round((float)($data['amount'] ?? 0), 2);
        $min = (float)self::cfg('min', '0.01');
        $max = (float)self::cfg('max', '5000');
        if ($amount <= 0) {
            return ['ok' => false, 'msg' => '支付金额必须大于 0', 'order' => null];
        }
        if ($amount < $min || $amount > $max) {
            return ['ok' => false, 'msg' => "单笔金额需在 {$min} - {$max} 元之间", 'order' => null];
        }

        $channels = self::channels();
        $channel = (string)($data['channel'] ?? '');
        if ($channel === '') {
            $keys = array_keys($channels);
            $channel = $keys[0] ?? '';
        }
        if (!isset($channels[$channel])) {
            return ['ok' => false, 'msg' => '支付方式无效', 'order' => null];
        }

        $userId = isset($data['user_id']) ? (int)$data['user_id'] : (class_exists('MultiUser') ? (int)MultiUser::id() : 0);
        $bizType = trim((string)($data['biz_type'] ?? ''));
        if ($bizType === '') {
            $bizType = 'general';
        }
        $title = trim((string)($data['title'] ?? ''));
        if ($title === '') {
            $title = '商品购买';
        }
        $metaRaw = '';
        if (isset($data['meta'])) {
            $metaRaw = is_array($data['meta']) ? (string)json_encode($data['meta'], JSON_UNESCAPED_UNICODE) : (string)$data['meta'];
        }

        $orderNo = self::makeOrderNo();
        $token   = self::makeToken();
        $id = Database::insert(
            "INSERT INTO " . Database::table('payment_order') . "
             (order_no, biz_type, biz_id, user_id, title, amount, provider, channel, status, return_url, meta, token, client_ip)
             VALUES (?,?,?,?,?,?,?,?,'pending',?,?,?,?)",
            [
                $orderNo,
                mb_substr($bizType, 0, 32),
                mb_substr((string)($data['biz_id'] ?? ''), 0, 64),
                $userId,
                mb_substr($title, 0, 150),
                sprintf('%.2f', $amount),
                self::provider(),
                $channel,
                self::safeReturnUrl((string)($data['return_url'] ?? '')),
                $metaRaw,
                $token,
                Security::getClientIP(),
            ]
        );
        if ($id <= 0) {
            return ['ok' => false, 'msg' => '订单创建失败', 'order' => null];
        }
        $order = self::orderByNo($orderNo);
        if ($order === null) {
            return ['ok' => false, 'msg' => '订单创建后读取失败', 'order' => null];
        }
        Logger::log('payment', "[建单] 订单={$orderNo} 业务={$bizType}/{$order['biz_id']} 用户={$userId} 金额=" . sprintf('%.2f', $amount) . " 渠道=" . self::provider() . "/{$channel}");
        Plugin::hook('payment_order_created', [[
            'order_no' => $orderNo,
            'order'    => $order,
        ]]);
        return ['ok' => true, 'msg' => 'ok', 'order' => $order];
    }

    public static function orderByNo(string $no): ?array
    {
        if ($no === '') {
            return null;
        }
        self::ensureTable();
        return Database::queryOne(
            "SELECT * FROM " . Database::table('payment_order') . " WHERE order_no = ?",
            [$no]
        );
    }

    /** 业务方按 biz_type + biz_id 查自己的单（返回最近一条） */
    public static function orderByBiz(string $bizType, string $bizId): ?array
    {
        if ($bizType === '' || $bizId === '') {
            return null;
        }
        self::ensureTable();
        return Database::queryOne(
            "SELECT * FROM " . Database::table('payment_order') . " WHERE biz_type = ? AND biz_id = ? ORDER BY id DESC",
            [$bizType, $bizId]
        );
    }

    /** 某用户的订单列表（业务插件做「我的订单」页） */
    public static function userOrders(int $uid, int $limit = 20, string $bizType = ''): array
    {
        self::ensureTable();
        $limit = max(1, min(100, $limit));
        if ($bizType !== '') {
            return Database::query(
                "SELECT * FROM " . Database::table('payment_order') . " WHERE user_id = ? AND biz_type = ? ORDER BY id DESC LIMIT {$limit}",
                [$uid, $bizType]
            );
        }
        return Database::query(
            "SELECT * FROM " . Database::table('payment_order') . " WHERE user_id = ? ORDER BY id DESC LIMIT {$limit}",
            [$uid]
        );
    }

    /** 后台订单列表 */
    public static function adminOrders(int $limit = 20, string $bizType = '', string $status = ''): array
    {
        self::ensureTable();
        $limit = max(1, min(200, $limit));
        $where = [];
        $params = [];
        if ($bizType !== '') {
            $where[] = 'biz_type = ?';
            $params[] = $bizType;
        }
        if ($status !== '') {
            $where[] = 'status = ?';
            $params[] = $status;
        }
        $sql = "SELECT * FROM " . Database::table('payment_order')
             . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . " ORDER BY id DESC LIMIT {$limit}";
        return Database::query($sql, $params);
    }

    /** 后台统计：订单数 / 成功金额 */
    public static function stats(): array
    {
        self::ensureTable();
        $t = Database::table('payment_order');
        return [
            'total'    => (int)Database::scalar("SELECT COUNT(*) FROM {$t}") ,
            'paid_cnt' => (int)Database::scalar("SELECT COUNT(*) FROM {$t} WHERE status='paid'"),
            'paid_sum' => (float)(Database::scalar("SELECT COALESCE(SUM(amount),0) FROM {$t} WHERE status='paid'") ?: 0),
        ];
    }

    /** meta 字段解码（JSON 失败时返回空数组） */
    public static function meta(array $order): array
    {
        $raw = (string)($order['meta'] ?? '');
        if ($raw === '') {
            return [];
        }
        $arr = json_decode($raw, true);
        return is_array($arr) ? $arr : [];
    }

    // ---------------- 状态流转 ----------------

    /**
     * 订单标记已支付（幂等）并广播 payment_paid
     * @return array{ok:bool,msg:string,changed:bool}
     */
    public static function markPaid(string $orderNo, string $tradeNo, string $buyer, string $raw): array
    {
        $order = self::orderByNo($orderNo);
        if (!$order) {
            return ['ok' => false, 'msg' => '订单不存在', 'changed' => false];
        }
        if ((string)$order['status'] === 'paid') {
            return ['ok' => true, 'msg' => '订单已处理', 'changed' => false];
        }
        if ((string)$order['status'] !== 'pending') {
            return ['ok' => false, 'msg' => '订单状态异常(' . $order['status'] . ')', 'changed' => false];
        }
        $affected = Database::execute(
            "UPDATE " . Database::table('payment_order') . "
             SET status='paid', trade_no=?, buyer=?, paid_at=NOW(), notify_raw=?
             WHERE order_no=? AND status='pending'",
            [$tradeNo, $buyer, mb_substr($raw, 0, 4000), $orderNo]
        );
        if ($affected <= 0) {
            // 并发重复通知：另一请求已完成
            return ['ok' => true, 'msg' => '订单已被并发处理', 'changed' => false];
        }
        $fresh = self::orderByNo($orderNo) ?: $order;
        Logger::log('payment', "[支付成功] 订单={$orderNo} 业务={$order['biz_type']}/{$order['biz_id']} 用户={$order['user_id']} 金额={$order['amount']} 渠道={$order['provider']}/{$order['channel']} 交易号={$tradeNo}");
        Plugin::hook('payment_paid', [[
            'order_no' => $orderNo,
            'order'    => $fresh,
            'user_id'  => (int)$order['user_id'],
            'amount'   => (float)$order['amount'],
            'biz_type' => (string)$order['biz_type'],
            'biz_id'   => (string)$order['biz_id'],
            'title'    => (string)$order['title'],
            'provider' => (string)$order['provider'],
            'channel'  => (string)$order['channel'],
            'trade_no' => $tradeNo,
            'buyer'    => $buyer,
            'meta'     => self::meta($order),
            'paid_at'  => (string)($fresh['paid_at'] ?? ''),
        ]]);
        return ['ok' => true, 'msg' => 'ok', 'changed' => true];
    }

    /** 关闭未支付订单（业务方取消订单 / 超时） */
    public static function closeOrder(string $orderNo, string $reason = ''): bool
    {
        $affected = Database::execute(
            "UPDATE " . Database::table('payment_order') . " SET status='closed', notify_raw=? WHERE order_no=? AND status='pending'",
            [mb_substr($reason, 0, 500), $orderNo]
        );
        return $affected > 0;
    }

    // ---------------- 收银台 / 通知 ----------------

    /**
     * 构建支付动作
     * @return array{ok:bool,msg:string,type:string,url:string,html:string}
     *   type: redirect（跳转网关）/ html（自动提交表单页）
     */
    public static function buildPay(array $order): array
    {
        $fail = ['ok' => false, 'msg' => '未选择支付渠道', 'type' => '', 'url' => '', 'html' => ''];
        $def = PaymentProviders::get((string)($order['provider'] ?? ''));
        if ($def === null || !is_callable($def['pay'])) {
            return $fail;
        }
        $r = call_user_func($def['pay'], $order);
        if (!is_array($r)) {
            return $fail;
        }
        return [
            'ok'   => !empty($r['ok']),
            'msg'  => (string)($r['msg'] ?? ''),
            'type' => (string)($r['type'] ?? ''),
            'url'  => (string)($r['url'] ?? ''),
            'html' => (string)($r['html'] ?? ''),
        ];
    }

    /**
     * 处理渠道异步通知：验签 → 金额核对 → 幂等入账
     * @return string 应答给渠道的文本（success / fail）
     */
    public static function handleNotify(string $channel): string
    {
        self::ensureTable();
        $params = array_merge($_GET, $_POST);
        // 剔除本入口自身的路由参数（c/ch 不参与渠道签名）
        unset($params['c'], $params['ch']);

        // 渠道参数不可靠时（部分易支付站点回传 URL 拼接会把 ch 污染成 "epay?out_trade_no=xxx"），
        // 用订单号反查订单自身渠道兜底，避免直接 fail 导致「付了钱却永不入账」。
        $def = PaymentProviders::get($channel);
        if ($def === null) {
            $no = (string)($params['out_trade_no'] ?? '');
            if ($no !== '') {
                $o = self::orderByNo($no);
                if ($o) {
                    $def = PaymentProviders::get((string)$o['provider']);
                    if ($def !== null) {
                        $channel = (string)$o['provider'];
                    }
                }
            }
        }
        if ($def === null || !is_callable($def['verify'])) {
            Logger::log('plugin_error', 'payment 通知渠道无效 ch=' . $channel . ' ip=' . Security::getClientIP());
            return 'fail';
        }

        $raw = (string)json_encode($params, JSON_UNESCAPED_UNICODE);
        // 支付宝：不能用 $_POST 验签（键名里的 "." 会被 PHP 转成 "_"），必须用原始请求体
        $checkParams = ($channel === 'alipay' && class_exists('PayAlipay')) ? PayAlipay::notifyParams() : $params;
        $r = call_user_func($def['verify'], $checkParams);
        if (!is_array($r) || empty($r['ok'])) {
            Logger::log('plugin_error', 'payment 支付通知校验失败 ch=' . $channel . ' msg=' . (string)($r['msg'] ?? '') . ' raw=' . mb_substr($raw, 0, 500));
            return 'fail';
        }

        // 金额核对（防篡改：通知金额必须与订单一致，容差 0.01 元）
        $order = self::orderByNo((string)($r['order_no'] ?? ''));
        if (!$order) {
            Logger::log('plugin_error', 'payment 支付通知订单不存在 ch=' . $channel . ' order_no=' . (string)($r['order_no'] ?? ''));
            return 'fail';
        }
        if (abs((float)$order['amount'] - (float)($r['amount'] ?? 0)) > 0.01) {
            // 金额不符：不入账、关单并告警；返回 success 阻止渠道重发
            Logger::log('plugin_error', 'payment 支付通知金额不符！订单=' . $order['order_no'] . ' 应付=' . $order['amount'] . ' 实付=' . (string)($r['amount'] ?? '') . ' 已拒绝入账');
            self::closeOrder($order['order_no'], '通知金额与订单不符：' . (string)($r['amount'] ?? ''));
            return 'success';
        }

        self::markPaid($order['order_no'], (string)($r['trade_no'] ?? ''), (string)($r['buyer'] ?? ''), $raw);
        return 'success';
    }

    /**
     * 同步回跳验签（返回 true 表示确为该渠道的真实回跳）
     */
    public static function verifyReturn(array $params, string $provider): bool
    {
        $def = PaymentProviders::get($provider);
        if ($def === null || !is_callable($def['verify'])) {
            return false;
        }
        $r = call_user_func($def['verify'], $params);
        return is_array($r) && !empty($r['ok']);
    }

    /**
     * 订单访问凭证校验：token 匹配，或当前登录用户就是下单人
     */
    public static function canAccess(array $order, string $token): bool
    {
        if (!$order) {
            return false;
        }
        if ($token !== '' && hash_equals((string)($order['token'] ?? ''), $token)) {
            return true;
        }
        $uid = (int)($order['user_id'] ?? 0);
        if ($uid > 0 && class_exists('MultiUser') && (int)MultiUser::id() === $uid) {
            return true;
        }
        return false;
    }

    /**
     * 回跳地址安全化：只放行站内相对路径与本站绝对地址，
     * 挡掉伪协议（javascript: / data:）、协议相对地址（//evil.com）与换行注入。
     */
    public static function safeReturnUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        $url = str_replace(["\r", "\n", "\0", "\t"], '', $url);
        if (strpos($url, '//') === 0) {
            return ''; // 协议相对地址 → 可能跳外站
        }
        if (preg_match('#^([a-zA-Z][a-zA-Z0-9+.-]*):#', $url, $m)) {
            $scheme = strtolower($m[1]);
            if ($scheme !== 'http' && $scheme !== 'https') {
                return '';
            }
            $host = (string)parse_url($url, PHP_URL_HOST);
            $self = (string)($_SERVER['HTTP_HOST'] ?? '');
            if ($self === '') {
                $self = (string)parse_url(getCurrentSiteUrl(), PHP_URL_HOST);
            }
            if ($host === '' || strtolower($host) !== strtolower($self)) {
                return ''; // 外站地址 → 拒绝（防开放重定向）
            }
        }
        return $url;
    }

    /** 支付完成后的落地地址：订单自带 return_url → 配置兜底 → 空（由入口渲染结果页） */
    public static function finishUrl(array $order): string
    {
        $url = self::safeReturnUrl((string)($order['return_url'] ?? ''));
        if ($url !== '') {
            return $url;
        }
        return self::safeReturnUrl(self::cfg('return_url', ''));
    }
}

// =====================================================================
//                     注册内置支付渠道
// =====================================================================
PaymentProviders::register('alipay', [
    'label'    => '支付宝（官方 RSA2）',
    'channels' => ['alipay' => '支付宝'],
    'ready'    => ['PayAlipay', 'ready'],
    'missing'  => '支付宝：需填 AppId、应用私钥、支付宝公钥',
    'pay'      => ['PayAlipay', 'pay'],
    'verify'   => ['PayAlipay', 'verifyNotify'],
]);

PaymentProviders::register('epay', [
    'label'    => '易支付（彩虹协议）',
    'channels' => ['alipay' => '支付宝', 'wxpay' => '微信', 'qqpay' => 'QQ钱包'],
    'ready'    => ['PayEpay', 'ready'],
    'missing'  => '易支付：需填 接口地址、商户ID、商户密钥',
    'pay'      => ['PayEpay', 'pay'],
    'verify'   => ['PayEpay', 'verifyNotify'],
]);

// =====================================================================
//                        对核心的钩子注册
// =====================================================================

/** 日志频道：后台「日志设置」里可单独开关 */
Plugin::addFilter('log_channels', function (array $groups): array {
    $groups['支付插件'] = [
        'payment' => '建单 / 支付通知 / 支付成功回调',
    ];
    return $groups;
});
