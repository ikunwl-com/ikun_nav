<?php
/**
 * 多用户系统（multiuser 插件）— 支付统一入口（自包含，无 CSRF/登录要求的回调端点）
 * ------------------------------------------------------------------
 * 用法（均在本文件，无需额外路由）：
 *   GET/POST ?c=notify&ch=alipay|epay  渠道异步通知（服务器对服务器）
 *   GET     ?c=return&ch=...           支付宝/易支付同步回跳
 *
 * 安全说明：
 *   - notify 不依赖 Session/CSRF，安全性来自各渠道验签（RSA2 / MD5 签名）
 *   - 金额核对在 MuPay::handleNotify 内完成（通知金额 ≠ 订单金额 → 拒绝入账并关单）
 */

require_once __DIR__ . '/../../../core/bootstrap.php';

if (!Plugin::isEnabled('multiuser')) {
    http_response_code(404);
    exit('多用户功能未开启');
}

// 加载插件主体（模型、门面、modules/ 含支付模块），运行于完整核心环境
require_once __DIR__ . '/../include.php';

if (!class_exists('MuPay')) {
    http_response_code(404);
    exit('支付模块未启用');
}

/**
 * 回调参数规范化
 * ------------------------------------------------------------------
 * 本入口的回调地址自带查询串（?c=notify&ch=epay / ?c=return&ch=epay），
 * 实测部分易支付站点在回传参数时有两类不规范的 URL 拼接：
 *
 * 1) 误用 "?" 追加：/pay.php?c=return&ch=epay?out_trade_no=xxx&...
 *    PHP 按 "&" 解析后 $_GET['ch'] = "epay?out_trade_no=xxx"（被污染），
 *    out_trade_no 被吞进 ch 里、不是独立参数。
 *
 * 2) 把地址里的 "&" 错误转义成 "&amp;"（302 Location 里字面含 &amp;）：
 *    /pay.php?c=return&amp;ch=epay&pid=1002&...
 *    PHP 按 "&" 解析后参数键变成 "amp;ch"、"amp;pid" 这类脏键：
 *    ch 参数丢失，且 "amp;ch=epay" 会混入验签参数集，
 *    导致 MD5 签名与易支付不符 → 验签失败 → 永不入账。
 *
 * 下面两段分别还原：脏键 amp;xxx → xxx；被吞进 c/ch 的参数还原回 $_GET。
 */
$muFixAmpKeys = static function (array $src): array {
    $out = [];
    foreach ($src as $muKey => $muVal) {
        if (is_string($muKey) && strpos($muKey, 'amp;') === 0) {
            $muReal = substr($muKey, 4);                    // 脏键 "amp;ch" → 真实参数名 "ch"
            if ($muReal !== '' && !array_key_exists($muReal, $src)) {
                $out[$muReal] = $muVal;
            }
        } else {
            $out[$muKey] = $muVal;
        }
    }
    return $out;
};
$_GET = $muFixAmpKeys($_GET);
$_POST = $muFixAmpKeys($_POST);
foreach (['c', 'ch'] as $muKey) {
    $muVal = isset($_GET[$muKey]) ? (string)$_GET[$muKey] : '';
    if ($muVal === '' || strpos($muVal, '?') === false) {
        continue;
    }
    $muReal = (string)strstr($muVal, '?', true);          // 真实的路由值，如 "epay"
    $muExtra = substr($muVal, strlen($muReal) + 1);        // 被吞进来的参数，如 "out_trade_no=xxx&..."
    if ($muExtra !== '') {
        parse_str($muExtra, $muParsed);
        if (is_array($muParsed) && $muParsed) {
            $_GET = array_merge($muParsed, $_GET);          // 还原被吞掉的参数
        }
    }
    $_GET[$muKey] = $muReal;
}
$c = isset($_GET['c']) ? Security::cleanString($_GET['c'], 20) : '';
$ch = isset($_GET['ch']) ? Security::cleanString($_GET['ch'], 20) : '';

switch ($c) {

    // ---------------- 渠道异步通知（无登录态，靠验签） ----------------
    case 'notify':
        // ch 为空不直接拒绝：handleNotify 内会用订单号反查订单自身渠道兜底
        if ($ch !== '' && !in_array($ch, ['alipay', 'epay'], true)) {
            Logger::log('plugin_error', 'multiuser 通知渠道无效 ch=' . $ch . ' ip=' . Security::getClientIP()
                . ' raw=' . mb_substr((string)json_encode($_GET, JSON_UNESCAPED_UNICODE), 0, 300));
            http_response_code(400);
            exit('bad channel');
        }
        Logger::log('multiuser', 'multiuser 收到支付通知 ch=' . ($ch !== '' ? $ch : '(空)')
            . ' ip=' . Security::getClientIP() . ' ua=' . mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120));
        // 渠道校验 + 金额核对 + 幂等入账，输出各渠道期望的应答
        $reply = MuPay::handleNotify($ch);
        header('Content-Type: text/plain; charset=utf-8');
        echo $reply;
        exit;

    // ---------------- 同步回跳（用户浏览器，校验后跳回钱包页） ----------------
    case 'return':
        $params = array_merge($_GET, $_POST);
        // 剔除入口自身路由参数（c/ch 不参与渠道签名）
        unset($params['c'], $params['ch']);
        // 渠道参数未必可靠（部分站点回跳不带 ch，或 ch 被 URL 拼接污染），
        // 因此优先用订单号反查订单自身的渠道，ch 仅作兜底。
        $orderNo = (string)($params['out_trade_no'] ?? '');
        $order = $orderNo !== '' ? MuPay::orderByNo($orderNo) : null;
        $provider = $order ? (string)$order['provider'] : $ch;
        $paid = $order && $order['status'] === 'paid';
        // 同步回跳只负责给用户一个提示：真实入账始终以异步通知为准。
        // 所以哪怕校验不确定，也不应报错吓人，只给「以账户余额为准」的中性提示。
        $ok = true;
        $msg = '支付完成，到账稍有延迟请稍候（以账户余额为准）';
        switch ($provider) {
            case 'alipay':
                if (class_exists('MuAlipayPay') && MuAlipayPay::verify($params)) {
                    $msg = $paid ? '支付成功，已到账' : '支付完成，到账稍有延迟请稍候';
                    // 异步通知不可达时的兜底：同步回跳的 RSA2 验签通过，即证明这是支付宝官方
                    // 返回的真实支付结果（非伪造），此时直接入账；markPaid 幂等，已支付订单不会重复加币。
                    if (!$paid && $order) {
                        $muPaid = MuPay::markPaid(
                            $order['order_no'],
                            (string)($params['trade_no'] ?? ''),
                            (string)($params['buyer_logon_id'] ?? ($params['buyer_id'] ?? '')),
                            (string)json_encode($params, JSON_UNESCAPED_UNICODE)
                        );
                        if ($muPaid['ok']) {
                            $paid = true;
                            $msg = '支付成功，已到账';
                        }
                    }
                }
                break;
            case 'epay':
                if (class_exists('MuEpayPay')) {
                    if (MuEpayPay::verify($params)) {
                        $msg = $paid ? '支付成功，已到账' : '支付完成，到账稍有延迟请稍候';
                    } else {
                        Logger::log('plugin_error', 'multiuser 同步回跳验签未通过 ch=epay raw=' . mb_substr((string)json_encode($params, JSON_UNESCAPED_UNICODE), 0, 500));
                    }
                }
                break;
            default:
                break;
        }
        redirect(mu_url('wallet', [$ok ? 'ok' : 'err' => $msg]));
        exit;

    default:
        http_response_code(404);
        exit('Not found');
}
