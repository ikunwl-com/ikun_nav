<?php
/**
 * 支付中心（payment 插件）— 统一回调入口（自包含，回调不依赖登录态 / CSRF）
 * ------------------------------------------------------------------
 *   GET/POST ?c=notify&ch=alipay|epay   渠道异步通知（服务器对服务器，靠验签）
 *   GET/POST ?c=return&ch=...           同步回跳（用户浏览器）
 *   GET      ?c=start&no=订单号&t=令牌  发起支付（跳收银台）
 *   GET      ?c=query&no=订单号&t=令牌  订单状态 JSON（供业务插件前端轮询）
 *
 * 安全说明：
 *   - notify 不依赖 Session/CSRF，安全性来自各渠道验签（RSA2 / MD5）
 *   - 金额核对在 Payment::handleNotify 内完成（通知金额 ≠ 订单金额 → 拒绝入账并关单）
 *   - start / query 靠订单 token（或「当前登录用户 = 下单人」）鉴权，防止订单号被遍历
 */

require_once __DIR__ . '/../../../core/bootstrap.php';

if (!Plugin::isEnabled('payment')) {
    http_response_code(404);
    exit('支付功能未开启');
}

// 加载插件主体（Payment 门面 + 渠道 SDK），运行于完整核心环境
require_once __DIR__ . '/../include.php';

/**
 * 回调参数规范化
 * ------------------------------------------------------------------
 * 本入口回调地址自带查询串（?c=notify&ch=epay / ?c=return&ch=epay），
 * 实测部分易支付站点在回传参数时有两类不规范的 URL 拼接：
 *
 * 1) 误用 "?" 追加：/callback.php?c=return&ch=epay?out_trade_no=xxx&...
 *    PHP 按 "&" 解析后 $_GET['ch'] = "epay?out_trade_no=xxx"（被污染），
 *    out_trade_no 被吞进 ch 里、不是独立参数。
 *
 * 2) 把地址里的 "&" 错误转义成 "&amp;"（302 Location 里字面含 &amp;）：
 *    /callback.php?c=return&amp;ch=epay&pid=1002&...
 *    PHP 解析后参数键变成 "amp;ch"、"amp;pid" 这类脏键：ch 参数丢失，
 *    且 "amp;ch=epay" 会混入验签参数集 → 签名不符 → 永不入账。
 *
 * 下面两段分别还原：脏键 amp;xxx → xxx；被吞进 c/ch 的参数还原回 $_GET。
 */
$payFixAmpKeys = static function (array $src): array {
    $out = [];
    foreach ($src as $k => $v) {
        if (is_string($k) && strpos($k, 'amp;') === 0) {
            $real = substr($k, 4);                       // 脏键 "amp;ch" → 真实参数名 "ch"
            if ($real !== '' && !array_key_exists($real, $src)) {
                $out[$real] = $v;
            }
        } else {
            $out[$k] = $v;
        }
    }
    return $out;
};
$_GET  = $payFixAmpKeys($_GET);
$_POST = $payFixAmpKeys($_POST);
foreach (['c', 'ch'] as $payKey) {
    $val = isset($_GET[$payKey]) ? (string)$_GET[$payKey] : '';
    if ($val === '' || strpos($val, '?') === false) {
        continue;
    }
    $real  = (string)strstr($val, '?', true);            // 真实路由值，如 "epay"
    $extra = substr($val, strlen($real) + 1);            // 被吞进来的参数串
    if ($extra !== '') {
        parse_str($extra, $parsed);
        if (is_array($parsed) && $parsed) {
            $_GET = array_merge($parsed, $_GET);
        }
    }
    $_GET[$payKey] = $real;
}

$c  = isset($_GET['c']) ? Security::cleanString($_GET['c'], 20) : '';
$ch = isset($_GET['ch']) ? Security::cleanString($_GET['ch'], 32) : '';
$no = isset($_GET['no']) ? Security::cleanString($_GET['no'], 40) : '';
$tk = isset($_GET['t']) ? Security::cleanString($_GET['t'], 64) : '';

/**
 * 结果页（本入口是独立端点、没有站点外壳，自己给一页极简结果）
 */
$payResultPage = static function (string $title, string $message, bool $ok, string $backUrl = ''): void {
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=utf-8');
    }
    $color = $ok ? '#059669' : '#d97706';
    $icon  = $ok ? '✓' : '!';
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
       . '<meta name="robots" content="noindex,nofollow"><title>'
       . Security::e($title) . '</title></head><body style="margin:0;font-family:-apple-system,BlinkMacSystemFont,'
       . '"Segoe UI",sans-serif;background:#f5f7fa;display:flex;align-items:center;justify-content:center;min-height:100vh">'
       . '<div style="background:#fff;border-radius:14px;box-shadow:0 6px 24px rgba(0,0,0,.08);padding:36px 28px;max-width:420px;width:90%;text-align:center">'
       . '<div style="width:56px;height:56px;border-radius:50%;margin:0 auto 16px;background:' . $color
       . ';color:#fff;font-size:30px;line-height:56px">' . $icon . '</div>'
       . '<div style="font-size:18px;font-weight:600;color:#1f2937;margin-bottom:8px">' . Security::e($title) . '</div>'
       . '<div style="font-size:14px;color:#6b7280;line-height:1.8">' . Security::e($message) . '</div>'
       . '<div style="margin-top:22px"><a href="' . Security::eAttr($backUrl !== '' ? $backUrl : '/') . '" '
       . 'style="display:inline-block;padding:9px 20px;border-radius:8px;background:#667eea;color:#fff;text-decoration:none;font-size:14px">返回</a></div>'
       . '</div></body></html>';
    exit;
};

switch ($c) {

    // ---------------- 渠道异步通知（无登录态，靠验签） ----------------
    case 'notify':
        Logger::log('payment', 'payment 收到支付通知 ch=' . ($ch !== '' ? $ch : '(空)')
            . ' ip=' . Security::getClientIP() . ' ua=' . mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120));
        // ch 为空不直接拒绝：Payment::handleNotify 内会用订单号反查订单自身渠道兜底
        $reply = Payment::handleNotify($ch);
        header('Content-Type: text/plain; charset=utf-8');
        echo $reply;
        exit;

    // ---------------- 同步回跳（用户浏览器） ----------------
    case 'return':
        $params = array_merge($_GET, $_POST);
        // 剔除入口自身路由参数（c/ch/no/t 不参与渠道签名）
        unset($params['c'], $params['ch'], $params['no'], $params['t']);
        // 渠道参数未必可靠（部分站点回跳不带 ch，或 ch 被 URL 拼接污染），
        // 因此优先用订单号反查订单自身的渠道，ch 仅作兜底。
        $orderNo = (string)($params['out_trade_no'] ?? '');
        $order   = $orderNo !== '' ? Payment::orderByNo($orderNo) : null;
        $provider = $order ? (string)$order['provider'] : $ch;
        $paid = $order && (string)$order['status'] === 'paid';
        // 同步回跳只负责给用户提示：真实入账以异步通知为准。
        // 但支付宝同步回跳若 RSA2 验签通过，即证明是官方返回的真实结果，可直接入账兜底
        // （markPaid 幂等，已支付订单不会重复回调）。
        if ($order && !$paid && $provider === 'alipay' && Payment::verifyReturn($params, 'alipay')) {
            $r = Payment::markPaid(
                (string)$order['order_no'],
                (string)($params['trade_no'] ?? ''),
                (string)($params['buyer_logon_id'] ?? ($params['buyer_id'] ?? '')),
                (string)json_encode($params, JSON_UNESCAPED_UNICODE)
            );
            if (!empty($r['ok'])) {
                $paid = true;
            }
        }
        if (!$order) {
            $payResultPage('订单未找到', '未找到对应订单，如已付款请联系站长并提供订单号。', false);
        }
        $finish = Payment::finishUrl($order);
        if ($finish !== '') {
            $sep = strpos($finish, '?') === false ? '?' : '&';
            redirect($finish . $sep . http_build_query([$paid ? 'ok' : 'err' => $paid ? '支付成功' : '支付未完成，如已付款请稍候查看']));
            exit;
        }
        $payResultPage(
            $paid ? '支付成功' : '支付未完成',
            $paid ? '订单 ' . $order['order_no'] . ' 已支付，金额 ' . number_format((float)$order['amount'], 2) . ' 元。'
                  : '订单 ' . $order['order_no'] . ' 尚未收到支付成功通知，如已付款请稍候刷新查看。',
            $paid
        );
        exit;

    // ---------------- 发起支付（跳收银台） ----------------
    case 'start':
        $order = Payment::orderByNo($no);
        if (!$order || !Payment::canAccess($order, $tk)) {
            http_response_code(404);
            $payResultPage('订单不可用', '订单不存在或访问凭证无效。', false);
        }
        if ((string)$order['status'] === 'paid') {
            $finish = Payment::finishUrl($order);
            $payResultPage('订单已支付', '该订单已完成支付，无需重复付款。', true, $finish);
        }
        if ((string)$order['status'] !== 'pending') {
            $payResultPage('订单已关闭', '该订单已关闭，请重新下单。', false);
        }
        $r = Payment::buildPay($order);
        if (empty($r['ok'])) {
            Logger::log('plugin_error', 'payment 发起支付失败 order=' . $no . ' msg=' . $r['msg']);
            $payResultPage('无法发起支付', $r['msg'] !== '' ? $r['msg'] : '支付渠道配置不完整，请联系站长。', false);
        }
        if ($r['type'] === 'redirect' && $r['url'] !== '') {
            redirect($r['url']);
            exit;
        }
        // html 型（支付宝自动提交表单）
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8">'
           . '<meta name="viewport" content="width=device-width,initial-scale=1">'
           . '<meta name="robots" content="noindex,nofollow"><title>正在跳转支付…</title></head>'
           . '<body style="margin:0;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',sans-serif;'
           . 'display:flex;align-items:center;justify-content:center;min-height:100vh;background:#f5f7fa;color:#6b7280">'
           . '<div style="text-align:center"><div style="margin-bottom:10px">正在跳转支付，请稍候…</div>'
           . '<div style="font-size:13px;color:#9ca3af">订单 ' . Security::e($order['order_no']) . ' · '
           . number_format((float)$order['amount'], 2) . ' 元</div></div>'
           . $r['html'] . '</body></html>';
        exit;

    // ---------------- 订单状态查询（JSON，供前端轮询） ----------------
    case 'query':
        $order = Payment::orderByNo($no);
        if (!$order || !Payment::canAccess($order, $tk)) {
            Security::jsonOutput(['code' => 404, 'success' => false, 'message' => '订单不存在'], 404);
        }
        Security::jsonOutput([
            'code'     => 0,
            'success'  => true,
            'order_no' => (string)$order['order_no'],
            'status'   => (string)$order['status'],
            'paid'     => (string)$order['status'] === 'paid',
            'amount'   => (float)$order['amount'],
            'title'    => (string)$order['title'],
            'biz_type' => (string)$order['biz_type'],
            'biz_id'   => (string)$order['biz_id'],
            'paid_at'  => (string)($order['paid_at'] ?? ''),
        ]);
        exit;

    default:
        http_response_code(404);
        exit('Not found');
}
