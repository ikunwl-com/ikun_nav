<?php
/**
 * 模块：短信服务（sms）—— 腾讯云短信 / 阿里云短信
 * ------------------------------------------------------------------
 * 纯 PHP 实现（openssl + curl），无需 SDK / Composer：
 *   - 腾讯云短信：云 API 3.0（TC3-HMAC-SHA256 签名，sms.tencentcloudapi.com）
 *   - 阿里云短信：旧版 RPC API（HMAC-SHA1 签名，dysmsapi.aliyuncs.com）
 *
 * 使用方式：后台选择服务商并填入 key，保存即生效；
 * 通过 mu_send_code 过滤器自动接管 MuCode 的手机验证码发送（bind_phone 等场景）。
 * 也提供 MuSms::send() 供其他模块/插件直接调用。
 *
 * 配置键（plugin_multiuser_ 前缀，存 settings 表）：
 *   sms_provider            none|tencent|aliyun（none=不发送，走 dev 回显）
 *   tencent_secret_id / tencent_secret_key / tencent_sms_appid
 *   tencent_sms_region      默认 ap-guangzhou
 *   tencent_sms_sign        签名内容（如「懒人导航」）
 *   tencent_sms_tpl         模板ID，模板正文含 {1} 占位（验证码）
 *   aliyun_sms_ak / aliyun_sms_sk        AccessKeyId / Secret
 *   aliyun_sms_sign                       签名
 *   aliyun_sms_tpl                        模板 CODE（SMS_xxxxxxxx），正文含 ${code}
 */

if (!defined('APP_VERSION')) die('Forbidden');

// =====================================================================
//                          短信发送服务
// =====================================================================
class MuSms
{
    /** 当前服务商：none|tencent|aliyun */
    public static function provider(): string
    {
        $p = mu_config('sms_provider', 'none');
        return in_array($p, ['tencent', 'aliyun'], true) ? $p : 'none';
    }

    /** 是否已配置好可用（选了服务商且必填项齐全） */
    public static function ready(): bool
    {
        if (self::provider() === 'none') {
            return false;
        }
        foreach (self::requiredKeys() as $k) {
            if (mu_config($k, '') === '') {
                return false;
            }
        }
        return true;
    }

    /** @return string[] 当前服务商的必填配置键 */
    public static function requiredKeys(): array
    {
        if (self::provider() === 'tencent') {
            return ['tencent_secret_id', 'tencent_secret_key', 'tencent_sms_appid', 'tencent_sms_sign', 'tencent_sms_tpl'];
        }
        if (self::provider() === 'aliyun') {
            return ['aliyun_sms_ak', 'aliyun_sms_sk', 'aliyun_sms_sign', 'aliyun_sms_tpl'];
        }
        return [];
    }

    /** 缺失的配置项中文名（用于后台提示） */
    public static function missingText(): string
    {
        $labels = [
            'tencent_secret_id'  => '腾讯云 SecretId',
            'tencent_secret_key' => '腾讯云 SecretKey',
            'tencent_sms_appid'  => '腾讯云 SdkAppId',
            'tencent_sms_sign'   => '腾讯云短信签名',
            'tencent_sms_tpl'    => '腾讯云模板ID',
            'aliyun_sms_ak'      => '阿里云 AccessKeyId',
            'aliyun_sms_sk'      => '阿里云 AccessKeySecret',
            'aliyun_sms_sign'    => '阿里云短信签名',
            'aliyun_sms_tpl'     => '阿里云模板CODE',
        ];
        $miss = [];
        foreach (self::requiredKeys() as $k) {
            if (mu_config($k, '') === '') {
                $miss[] = $labels[$k] ?? $k;
            }
        }
        return $miss ? ('缺少：' . implode('、', $miss)) : '';
    }

    /**
     * 发送短信验证码
     * @return array{ok:bool,msg:string}
     */
    public static function send(string $phone, string $code): array
    {
        $phone = trim($phone);
        if (!preg_match('/^1[3-9]\d{9}$/', $phone)) {
            return ['ok' => false, 'msg' => '手机号格式不正确'];
        }
        if (!self::ready()) {
            return ['ok' => false, 'msg' => '短信服务未配置（' . self::missingText() . '）'];
        }
        try {
            if (self::provider() === 'tencent') {
                return self::sendTencent($phone, $code);
            }
            return self::sendAliyun($phone, $code);
        } catch (Throwable $e) {
            Logger::log('plugin_error', 'multiuser 短信发送异常: ' . $e->getMessage());
            return ['ok' => false, 'msg' => '短信发送异常，请稍后再试'];
        }
    }

    // ---------------- 腾讯云短信（云 API 3.0 / TC3 签名） ----------------

    private static function sendTencent(string $phone, string $code): array
    {
        $host    = 'sms.tencentcloudapi.com';
        $service = 'sms';
        $region  = mu_config('tencent_sms_region', 'ap-guangzhou');
        if ($region === '') {
            $region = 'ap-guangzhou';
        }
        $action    = 'SendSms';
        $version   = '2021-01-11';
        $timestamp = time();
        $date      = gmdate('Y-m-d', $timestamp);

        $body = json_encode([
            'PhoneNumberSet'   => ['+86' . $phone],
            'SmsSdkAppId'      => mu_config('tencent_sms_appid', ''),
            'SignName'         => mu_config('tencent_sms_sign', ''),
            'TemplateId'       => mu_config('tencent_sms_tpl', ''),
            'TemplateParamSet' => [$code],
        ], JSON_UNESCAPED_UNICODE);

        // 1) 拼接规范请求串
        $canonicalHeaders = "content-type:application/json; charset=utf-8\nhost:{$host}\n";
        $signedHeaders = 'content-type;host';
        $canonicalRequest = "POST\n/\n\n{$canonicalHeaders}\n{$signedHeaders}\n" . hash('sha256', $body);

        // 2) 拼接签名字符串
        $stringToSign = "TC3-HMAC-SHA256\n{$timestamp}\n{$date}/{$service}/tc3_request\n" . hash('sha256', $canonicalRequest);

        // 3) 计算签名
        $secretKey  = mu_config('tencent_secret_key', '');
        $secretDate    = hash_hmac('sha256', $date, 'TC3' . $secretKey, true);
        $secretService = hash_hmac('sha256', $service, $secretDate, true);
        $secretSigning = hash_hmac('sha256', 'tc3_request', $secretService, true);
        $signature     = hash_hmac('sha256', $stringToSign, $secretSigning);

        $credential = mu_config('tencent_secret_id', '') . "/{$date}/{$service}/tc3_request";
        $authorization = "TC3-HMAC-SHA256 Credential={$credential}, SignedHeaders={$signedHeaders}, Signature={$signature}";

        $headers = [
            'Authorization: ' . $authorization,
            'Content-Type: application/json; charset=utf-8',
            'Host: ' . $host,
            'X-TC-Action: ' . $action,
            'X-TC-Timestamp: ' . $timestamp,
            'X-TC-Version: ' . $version,
            'X-TC-Region: ' . $region,
        ];

        $res = MuHttp::request('POST', "https://{$host}/", $headers, $body);
        if (!$res['ok']) {
            return ['ok' => false, 'msg' => '短信接口请求失败：' . $res['error']];
        }
        $json = json_decode($res['body'], true);
        if (!is_array($json)) {
            return ['ok' => false, 'msg' => '短信接口返回异常'];
        }
        $resp = $json['Response'] ?? [];
        if (!empty($resp['Error'])) {
            $msg = ($resp['Error']['Code'] ?? '') . ' ' . ($resp['Error']['Message'] ?? '');
            Logger::log('plugin_error', 'multiuser 腾讯云短信失败: ' . $msg);
            return ['ok' => false, 'msg' => '短信发送失败（服务商返回错误）'];
        }
        $status = $resp['SendStatusSet'][0] ?? [];
        if (($status['Code'] ?? '') === 'Ok') {
            Logger::log('multiuser', '[短信已发送] 腾讯云 phone=' . substr($phone, 0, 3) . '****' . substr($phone, -4));
            return ['ok' => true, 'msg' => '短信已发送'];
        }
        $msg = ($status['Code'] ?? 'Unknown') . ' ' . ($status['Message'] ?? '');
        Logger::log('plugin_error', 'multiuser 腾讯云短信发送失败: ' . $msg);
        // 常见错误给用户可读提示
        $code = (string)($status['Code'] ?? '');
        if (strpos($code, 'LimitExceeded') !== false || strpos($msg, '频率') !== false) {
            return ['ok' => false, 'msg' => '发送过于频繁，请稍后再试'];
        }
        if (strpos($code, 'SignatureIncorrectOrUnapproved') !== false) {
            return ['ok' => false, 'msg' => '短信签名未审批或配置错误，请联系管理员'];
        }
        return ['ok' => false, 'msg' => '短信发送失败，请联系管理员检查配置'];
    }

    // ---------------- 阿里云短信（旧版 RPC / HMAC-SHA1 签名） ----------------

    /** RFC3986 编码（阿里云 POP 规范） */
    private static function pctEncode(string $s): string
    {
        return rawurlencode($s);
    }

    private static function sendAliyun(string $phone, string $code): array
    {
        $params = [
            'AccessKeyId'      => mu_config('aliyun_sms_ak', ''),
            'Action'           => 'SendSms',
            'Format'           => 'JSON',
            'PhoneNumbers'     => $phone,
            'RegionId'         => 'cn-hangzhou',
            'SignName'         => mu_config('aliyun_sms_sign', ''),
            'SignatureMethod'  => 'HMAC-SHA1',
            'SignatureNonce'   => md5(uniqid((string)mt_rand(), true)),
            'SignatureVersion' => '1.0',
            'TemplateCode'     => mu_config('aliyun_sms_tpl', ''),
            'TemplateParam'    => json_encode(['code' => $code], JSON_UNESCAPED_UNICODE),
            'Timestamp'        => gmdate('Y-m-d\TH:i:s\Z'),
            'Version'          => '2017-05-25',
        ];
        ksort($params);
        $qs = '';
        foreach ($params as $k => $v) {
            $qs .= '&' . self::pctEncode($k) . '=' . self::pctEncode((string)$v);
        }
        $qs = substr($qs, 1);
        $stringToSign = 'GET&%2F&' . self::pctEncode($qs);
        $sign = base64_encode(hash_hmac('sha1', $stringToSign, mu_config('aliyun_sms_sk', '') . '&', true));

        $url = 'https://dysmsapi.aliyuncs.com/?' . $qs . '&Signature=' . self::pctEncode($sign);
        $res = MuHttp::request('GET', $url);
        if (!$res['ok']) {
            return ['ok' => false, 'msg' => '短信接口请求失败：' . $res['error']];
        }
        $json = json_decode($res['body'], true);
        if (!is_array($json)) {
            return ['ok' => false, 'msg' => '短信接口返回异常'];
        }
        if (strtoupper((string)($json['Code'] ?? '')) === 'OK') {
            Logger::log('multiuser', '[短信已发送] 阿里云 phone=' . substr($phone, 0, 3) . '****' . substr($phone, -4));
            return ['ok' => true, 'msg' => '短信已发送'];
        }
        $codeStr = (string)($json['Code'] ?? 'Unknown');
        $msg = $codeStr . ' ' . (string)($json['Message'] ?? '');
        Logger::log('plugin_error', 'multiuser 阿里云短信失败: ' . $msg);
        if (strpos($codeStr, 'isv.BUSINESS_LIMIT_CONTROL') !== false) {
            return ['ok' => false, 'msg' => '发送过于频繁，请稍后再试'];
        }
        if (strpos($codeStr, 'isv.SMS_SIGNATURE_ILLEGAL') !== false) {
            return ['ok' => false, 'msg' => '短信签名配置错误，请联系管理员'];
        }
        return ['ok' => false, 'msg' => '短信发送失败，请联系管理员检查配置'];
    }
}

// =====================================================================
//                    模块（后台配置卡 + 接管验证码发送）
// =====================================================================
class MuSmsModule extends MuModule
{
    public $key = 'sms';
    public $title = '短信服务';
    public $adminSwitch = '短信服务（腾讯云 / 阿里云）';

    /** 不进个人中心菜单（纯服务模块） */
    public function menu(): ?array
    {
        return null;
    }

    public function boot(): void
    {
        // 接管 MuCode 的手机验证码发送（邮箱仍走 notify SMTP / dev 回显）
        Plugin::addFilter('mu_send_code', function ($result, $ctx) {
            $target = (string)($ctx['target'] ?? '');
            $scene  = (string)($ctx['scene'] ?? '');
            $code   = (string)($ctx['code'] ?? '');
            $isPhone = preg_match('/^1[3-9]\d{9}$/', $target) === 1;
            if (!$isPhone || MuSms::provider() === 'none') {
                return $result; // 不干预：邮箱场景交回默认逻辑
            }
            if (!MuSms::ready()) {
                // 选了服务商但没配完 key：不吞掉，交回默认逻辑并记录，便于发现配置遗漏
                Logger::log('plugin_error', 'multiuser 短信已选择服务商但配置不全（' . MuSms::missingText() . '），本次未真实发送');
                return $result;
            }
            $r = MuSms::send($target, $code);
            if ($r['ok']) {
                return ['handled' => true, 'ok' => true, 'msg' => '短信验证码已发送至 ' . $target];
            }
            // 发送失败也标记 handled=true 阻止明文回显，把失败原因透传给上层（MuCode 会以 ok=false 透出）
            return ['handled' => true, 'ok' => false, 'msg' => $r['msg'], 'error' => $r['msg']];
        }, 5);
    }

    public function adminRender(): string
    {
        $provider = MuSms::provider();
        $miss = MuSms::missingText();
        ob_start();
        ?>
        <div class="card" style="margin-bottom:16px">
          <div class="card-header"><span class="card-title">短信服务（手机验证码）</span></div>
          <div style="padding:20px">
            <form method="POST" action="/admin/plugin.php?p=multiuser">
              <?= Security::csrfField() ?>
              <input type="hidden" name="action" value="sms_save">
              <div class="form-group" style="max-width:360px">
                <label>短信服务商</label>
                <select class="form-input" name="sms_provider">
                  <option value="none" <?= $provider === 'none' ? 'selected' : '' ?>>不启用（验证码页面回显，仅测试）</option>
                  <option value="tencent" <?= $provider === 'tencent' ? 'selected' : '' ?>>腾讯云短信</option>
                  <option value="aliyun" <?= $provider === 'aliyun' ? 'selected' : '' ?>>阿里云短信</option>
                </select>
                <div style="color:#999;font-size:12px;margin-top:4px">
                  申请到 key 后在此选择服务商并填写，保存即生效；手机绑定验证码将真实下发
                  <?php if ($provider !== 'none' && $miss): ?>
                    <br><span style="color:#d97706">⚠ 当前未配置完整：<?= Security::e($miss) ?></span>
                  <?php elseif ($provider !== 'none'): ?>
                    <br><span style="color:#059669">✓ 配置完整，手机验证码将真实发送</span>
                  <?php endif; ?>
                </div>
              </div>

              <div style="border-top:1px dashed #e5e7eb;margin:14px 0;padding-top:14px">
                <div style="font-weight:600;margin-bottom:10px">腾讯云短信（访问管理 CAM 获取 SecretId/Key；短信控制台获取 SdkAppId、签名、模板）</div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px">
                  <div class="form-group"><label>SecretId</label>
                    <input class="form-input" name="tencent_secret_id" value="<?= Security::eAttr(mu_config('tencent_secret_id', '')) ?>" placeholder="AKIDxxxxxxxx"></div>
                  <div class="form-group"><label>SecretKey</label>
                    <input class="form-input" type="password" name="tencent_secret_key" value="<?= Security::eAttr(mu_config('tencent_secret_key', '')) ?>" placeholder="仅保存到数据库，不外显"></div>
                  <div class="form-group"><label>SdkAppId</label>
                    <input class="form-input" name="tencent_sms_appid" value="<?= Security::eAttr(mu_config('tencent_sms_appid', '')) ?>" placeholder="如 1400688888"></div>
                  <div class="form-group"><label>地域 Region</label>
                    <input class="form-input" name="tencent_sms_region" value="<?= Security::eAttr(mu_config('tencent_sms_region', 'ap-guangzhou')) ?>" placeholder="ap-guangzhou"></div>
                  <div class="form-group"><label>签名内容</label>
                    <input class="form-input" name="tencent_sms_sign" value="<?= Security::eAttr(mu_config('tencent_sms_sign', '')) ?>" placeholder="如 懒人导航"></div>
                  <div class="form-group"><label>模板ID（正文含 {1} 验证码占位）</label>
                    <input class="form-input" name="tencent_sms_tpl" value="<?= Security::eAttr(mu_config('tencent_sms_tpl', '')) ?>" placeholder="如 1948888"></div>
                </div>
              </div>

              <div style="border-top:1px dashed #e5e7eb;margin:14px 0;padding-top:14px">
                <div style="font-weight:600;margin-bottom:10px">阿里云短信（RAM AccessKey；短信控制台申请签名与模板）</div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px">
                  <div class="form-group"><label>AccessKeyId</label>
                    <input class="form-input" name="aliyun_sms_ak" value="<?= Security::eAttr(mu_config('aliyun_sms_ak', '')) ?>" placeholder="LTAI5txxxxxx"></div>
                  <div class="form-group"><label>AccessKeySecret</label>
                    <input class="form-input" type="password" name="aliyun_sms_sk" value="<?= Security::eAttr(mu_config('aliyun_sms_sk', '')) ?>" placeholder="仅保存到数据库，不外显"></div>
                  <div class="form-group"><label>签名名称</label>
                    <input class="form-input" name="aliyun_sms_sign" value="<?= Security::eAttr(mu_config('aliyun_sms_sign', '')) ?>" placeholder="如 懒人导航"></div>
                  <div class="form-group"><label>模板CODE（正文含 ${code}）</label>
                    <input class="form-input" name="aliyun_sms_tpl" value="<?= Security::eAttr(mu_config('aliyun_sms_tpl', '')) ?>" placeholder="如 SMS_460888888"></div>
                </div>
              </div>
              <div class="text-right"><button type="submit" class="btn btn-primary">保存短信设置</button></div>
            </form>
          </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public function adminPost(string $action, array $post): bool
    {
        if ($action !== 'sms_save') {
            return false;
        }
        $provider = (string)($post['sms_provider'] ?? 'none');
        if (!in_array($provider, ['none', 'tencent', 'aliyun'], true)) {
            $provider = 'none';
        }
        Plugin::setConfig('multiuser', 'sms_provider', $provider);
        $keys = [
            'tencent_secret_id', 'tencent_secret_key', 'tencent_sms_appid',
            'tencent_sms_region', 'tencent_sms_sign', 'tencent_sms_tpl',
            'aliyun_sms_ak', 'aliyun_sms_sk', 'aliyun_sms_sign', 'aliyun_sms_tpl',
        ];
        foreach ($keys as $k) {
            if (array_key_exists($k, $post)) {
                Plugin::setConfig('multiuser', $k, trim((string)$post[$k]));
            }
        }
        Logger::log('admin_setting', '修改短信服务设置 admin=' . ($_SESSION['admin_username'] ?? '?'));
        redirect('/admin/plugin.php?p=multiuser&tab=sms&ok=' . urlencode('短信设置已保存'));
        return true;
    }
}

MuModules::register(new MuSmsModule());
