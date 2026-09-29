<?php
/**
 * 支付渠道 SDK（纯 PHP，无第三方依赖）
 * ------------------------------------------------------------------
 *   MuAlipayPay   支付宝（电脑网站支付 page.pay / 手机网站支付 wap.pay，RSA2）
 *   MuEpayPay     易支付（彩虹易支付协议，MD5 签名）
 *
 * 所有配置从插件配置（settings 表 plugin_multiuser_*）读取，
 * 后台填好 key 保存即生效；金额单位统一为「元」。
 */

if (!defined('APP_VERSION')) die('Forbidden');

// =====================================================================
//                          工具：密钥规范化
// =====================================================================
class MuPayKey
{
    /** 裸 base64 私钥 → PEM（自动尝试 PKCS8 / PKCS1 标签） */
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
//                          支付宝（RSA2）
// =====================================================================
class MuAlipayPay
{
    public static function gateway(): string
    {
        $g = mu_config('alipay_gateway', '');
        return $g !== '' ? rtrim($g, '/') : 'https://openapi.alipay.com/gateway.do';
    }

    public static function ready(): bool
    {
        return mu_config('alipay_app_id', '') !== ''
            && mu_config('alipay_private_key', '') !== ''
            && mu_config('alipay_public_key', '') !== '';
    }

    /**
     * RSA2 签名：待签名串按 key ASCII 排序 k=v&k=v（值不编码）。
     *
     * 【关键修复】必须保留 sign_type！支付宝网关的验签串包含 sign_type
     * （见网关 invalid-signature 报错里给出的「网关生成的验签字符串」，
     * 末尾为 &sign_type=RSA2&timestamp=...&version=1.0），所以商户侧
     * 签名串也必须包含 sign_type，仅排除 sign 本身。
     * 这与用户已验证可用的「消了个消」游戏 alipay_pay.php::buildSignContent()
     * 行为一致（它只排除 sign，不排查 sign_type）。
     * 旧实现误把 sign_type 也 unset 掉，导致签名串与网关不符 → invalid-signature。
     */
    public static function sign(array $params): string
    {
        unset($params['sign']); // 仅排除 sign；sign_type 必须参与签名（与支付宝网关验签规则一致）
        ksort($params);
        $str = '';
        foreach ($params as $k => $v) {
            $str .= $k . '=' . $v . '&';
        }
        $str = rtrim($str, '&');
        $key = MuPayKey::privateKey(mu_config('alipay_private_key', ''));
        openssl_sign($str, $signature, $key, OPENSSL_ALGO_SHA256);
        return base64_encode($signature);
    }

    /**
     * 验签（支付宝异步通知 / 同步回跳参数）。
     *
     * 异步通知的验签规则：用全部参数（排除 sign 与 sign_type）重建验签串，
     * 这与「消了个消」游戏 alipay_notify.php 的 buildSignContent() 行为一致
     * （它先 unset sign/sign_type，再按 k=v 拼接）。同时去掉参数值里的不可见
     * 字符，规避网关/浏览器带来的换行空格污染。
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
            // 严格对齐支付宝官方验签规则：除 sign/sign_type 外全部参与，空值跳过，值原样不做任何清理
            if ($v === '' || $v === null) {
                continue;
            }
            $str .= $k . '=' . $v . '&';
        }
        $str = rtrim($str, '&');
        // 公钥模式用配置的「支付宝公钥」；证书模式配了根证书时，从根证书提取平台公钥
        $pubKey = mu_config('alipay_public_key', '');
        if ($pubKey === '' && self::certReady()) {
            $pubKey = self::rootCertPublicKey();
        }
        if ($pubKey === '') {
            return false;
        }
        $pub = MuPayKey::publicKey($pubKey);
        $algo = strtoupper($signType) === 'RSA' ? OPENSSL_ALGO_SHA1 : OPENSSL_ALGO_SHA256;
        return openssl_verify($str, base64_decode($sign), $pub, $algo) === 1;
    }

    /** 从支付宝根证书提取平台公钥（证书模式回调解密/验签用） */
    private static function rootCertPublicKey(): string
    {
        $cert = mu_config('alipay_root_cert', '');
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
        return mu_config('alipay_app_cert', '') !== ''
            && mu_config('alipay_root_cert', '') !== '';
    }

    /** 应用公钥证书序列号（证书模式加签必需） */
    public static function appCertSn(): string
    {
        $cert = mu_config('alipay_app_cert', '');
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
        $cert = mu_config('alipay_root_cert', '');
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

    /** issuer 数组拼成 key=value&...（与支付宝官方算法一致，不排序，按 openssl 返回顺序） */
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
     * @return array{ok:bool,msg:string,html:string} html 为自动提交表单页
     */
    public static function pay(array $order): array
    {
        if (!self::ready()) {
            return ['ok' => false, 'msg' => '支付宝配置不完整（AppId / 应用私钥 / 支付宝公钥）', 'html' => ''];
        }
        $isMobile = preg_match('/mobile|android|iphone|ipad|ipod/i', $_SERVER['HTTP_USER_AGENT'] ?? '') === 1;
        $method = $isMobile ? 'alipay.trade.wap.pay' : 'alipay.trade.page.pay';
        $productCode = $isMobile ? 'QUICK_WAP_WAY' : 'FAST_INSTANT_TRADE_PAY';

        $biz = [
            'out_trade_no' => $order['order_no'],
            'total_amount' => sprintf('%.2f', (float)$order['amount']),
            'subject'      => '余额充值 ' . sprintf('%.2f', (float)$order['amount']) . ' 元',
            'product_code' => $productCode,
        ];

        // 清理配置值中的不可见字符/反引号/多余空格（与「消了个消」游戏 alipay_pay.php
        // 顶部对 config 的处理一致），保证「签名用的字符串」与「表单实际提交的值」逐字节相同。
        $clean = static function ($v): string {
            return is_string($v) ? trim(str_replace(["\r", "\n", "\t", '`', "\x00"], '', $v)) : (string)$v;
        };

        $params = [
            'app_id'      => $clean(mu_config('alipay_app_id', '')),
            'method'      => $method,
            'format'      => 'JSON',
            'charset'     => 'utf-8',
            'sign_type'   => 'RSA2',
            'timestamp'   => date('Y-m-d H:i:s'),
            'version'     => '1.0',
            'notify_url'  => $clean(MuPay::notifyUrl('alipay')),
            'return_url'  => $clean(MuPay::returnUrl('alipay')),
            'biz_content' => json_encode($biz, JSON_UNESCAPED_UNICODE),
        ];
        // 证书模式（公钥证书加签）：请求需附带应用证书序列号与支付宝根证书序列号，
        // 否则支付宝找不到对应证书、报 invalid-signature。公钥模式不传这两个字段。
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
        // 支付宝硬性要求：charset 必须出现在网关 URL 的查询串里（仅放表单字段里会导致网关
        // 拿不到字符集、验签报 invalid-signature）。官方 SDK 同样把 charset 拼到 action 上。
        $action = $gateway . (strpos($gateway, '?') === false ? '?charset=utf-8' : '&charset=utf-8');
        $html = '<form id="muAlipayForm" method="POST" action="' . Security::eAttr($action) . '">';
        foreach ($params as $k => $v) {
            $html .= '<input type="hidden" name="' . Security::eAttr($k) . '" value="' . Security::eAttr($v) . '">';
        }
        $html .= '</form><script>document.getElementById("muAlipayForm").submit();</script>';
        return ['ok' => true, 'msg' => 'ok', 'html' => $html];
    }

    /** 校验异步通知并返回标准化结果 */
    public static function verifyNotify(array $params): array
    {
        if (!self::verify($params)) {
            return ['ok' => false, 'msg' => '验签失败'];
        }
        if (!in_array(($params['trade_status'] ?? ''), ['TRADE_SUCCESS', 'TRADE_FINISHED'], true)) {
            return ['ok' => false, 'msg' => 'trade_status=' . ($params['trade_status'] ?? '?')];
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
//                     易支付（彩虹易支付协议，MD5）
// =====================================================================
class MuEpayPay
{
    public static function ready(): bool
    {
        return mu_config('epay_api', '') !== ''
            && mu_config('epay_pid', '') !== ''
            && mu_config('epay_key', '') !== '';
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
        return md5($str . mu_config('epay_key', ''));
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

    /**
     * 构建支付跳转 URL（type: alipay|wxpay|qqpay）
     * @return array{ok:bool,msg:string,url:string}
     */
    public static function pay(array $order, string $type): array
    {
        if (!self::ready()) {
            return ['ok' => false, 'msg' => '易支付配置不完整（网关地址 / 商户ID / 密钥）', 'url' => ''];
        }
        $params = [
            'pid'          => mu_config('epay_pid', ''),
            'type'         => $type,
            'out_trade_no' => $order['order_no'],
            'notify_url'   => MuPay::notifyUrl('epay'),
            'return_url'   => MuPay::returnUrl('epay'),
            'name'         => '余额充值',
            'money'        => sprintf('%.2f', (float)$order['amount']),
        ];
        $params['sign'] = self::sign($params);
        $params['sign_type'] = 'MD5';
        $url = mu_config('epay_api', '');
        if (stripos($url, 'http') !== 0) {
            $url = 'https://' . $url;
        }
        $url = rtrim($url, '/');
        // 易支付收银台入口是 /submit.php；很多站长把网关地址填成纯域名，
        // 不补上 submit.php 会跳到网关首页而非收银台，表现为「点击充值没进支付页」
        if (!preg_match('#/submit\.php$#i', $url)) {
            $url .= '/submit.php';
        }
        $sep = strpos($url, '?') === false ? '?' : '&';
        return ['ok' => true, 'msg' => 'ok', 'url' => $url . $sep . http_build_query($params)];
    }

    /**
     * 校验回调（GET/POST 合并参数）。
     * 彩虹易支付异步通知的支付成功字段是 trade_status=TRADE_SUCCESS / TRADE_FINISHED，
     * （与支付宝类似）；status=1 是码支付协议的格式，这里两者都兼容。
     */
    public static function verifyNotify(array $params): array
    {
        if (!self::verify($params)) {
            return ['ok' => false, 'msg' => '验签失败'];
        }
        $tradeStatus = (string)($params['trade_status'] ?? '');
        $status = (string)($params['status'] ?? '');
        if ($tradeStatus !== 'TRADE_SUCCESS' && $tradeStatus !== 'TRADE_FINISHED' && $status !== '1') {
            $got = $tradeStatus !== '' ? $tradeStatus : ($status !== '' ? $status : '?');
            return ['ok' => false, 'msg' => 'trade_status=' . $got];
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

