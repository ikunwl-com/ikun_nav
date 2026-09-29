<?php
/**
 * 模块：实名认证服务（realname）—— 人工审核 / 阿里云市场自动核验
 * ------------------------------------------------------------------
 * 两种模式（后台选择）：
 *   manual（默认）   用户提交后进入人工审核（原有流程不变）
 *   aliyun_market    阿里云云市场「身份证二要素实名认证」类 API，
 *                    只需填 AppCode（购买接口后在云市场控制台获得），
 *                    API 地址可按所购接口文档修改（默认身份证二要素接口）。
 *
 * 自动核验结果：
 *   一致   → realname_status=2（已认证，即时生效）
 *   不一致 → realname_status=3（驳回，提示重新提交）
 *   接口异常（欠费/网络/格式不对）→ 保持 status=1 转人工审核兜底，绝不误杀
 *
 * 兼容云市场常见返回格式（不同供应商略有差异）：
 *   {"code":200,"success":true,"data":{"result":0/1,"desc":"一致"}}
 *   {"status":"01","msg":"匹配"}（result/status: 01|1|2 一致，03|2 不一致等）
 *   {"error_code":0,...}
 * 核验原始返回会记录到用户 meta（realname_check）与日志，便于对不上时排查调整。
 *
 * 配置键：
 *   realname_provider   manual|aliyun_market
 *   realname_appcode    云市场 AppCode
 *   realname_api_url    接口地址（默认 https://idcard.market.alicloudapi.com/idCard）
 */

if (!defined('APP_VERSION')) die('Forbidden');

class MuRealname
{
    /** 当前模式 */
    public static function provider(): string
    {
        $p = mu_config('realname_provider', 'manual');
        return $p === 'aliyun_market' ? $p : 'manual';
    }

    public static function enabled(): bool
    {
        return self::provider() !== 'manual'
            && mu_config('realname_appcode', '') !== ''
            && mu_config('realname_api_url', self::defaultApiUrl()) !== '';
    }

    public static function defaultApiUrl(): string
    {
        return 'https://idcard.market.alicloudapi.com/idCard';
    }

    /**
     * 自动核验（仅在 enabled 时有意义；否则返回 manual）
     * @return array{status:int,msg:string,raw:string}  status: 2=通过 3=驳回 1=转人工
     */
    public static function verify(string $name, string $idno): array
    {
        if (!self::enabled()) {
            return ['status' => 1, 'msg' => '自动核验未启用，转人工审核', 'raw' => ''];
        }
        $url = mu_config('realname_api_url', self::defaultApiUrl());
        $sep = strpos($url, '?') === false ? '?' : '&';
        $query = $url . $sep . http_build_query(['name' => $name, 'idNo' => $idno]);
        $res = MuHttp::get($query, [
            'Authorization: APPCODE ' . mu_config('realname_appcode', ''),
        ]);
        $raw = $res['body'];
        if (!$res['ok'] || $res['status'] !== 200) {
            Logger::log('plugin_error', 'multiuser 实名核验接口异常 status=' . $res['status'] . ' err=' . $res['error'] . ' body=' . mb_substr($raw, 0, 300));
            return ['status' => 1, 'msg' => '核验接口暂时不可用，已转人工审核', 'raw' => $raw];
        }
        $json = json_decode($raw, true);
        if (!is_array($json)) {
            Logger::log('plugin_error', 'multiuser 实名核验返回非JSON: ' . mb_substr($raw, 0, 300));
            return ['status' => 1, 'msg' => '核验接口返回异常，已转人工审核', 'raw' => $raw];
        }
        return self::judge($json, $raw);
    }

    /** 按常见云市场返回格式判定 */
    private static function judge(array $j, string $raw): array
    {
        // —— 明确「一致」的形态 ——
        // 1) success===true 且 error_code/code 为成功值
        if (isset($j['success']) && $j['success'] === true) {
            $code = (int)($j['error_code'] ?? ($j['code'] ?? 0));
            if ($code === 0 || $code === 200) {
                return ['status' => 2, 'msg' => '实名认证通过', 'raw' => $raw];
            }
        }
        // 2) 阿里云市场标准错误结构 error_code===0 表示成功
        if ((int)($j['error_code'] ?? -1) === 0 && !isset($j['success'])) {
            return ['status' => 2, 'msg' => '实名认证通过', 'raw' => $raw];
        }
        // 3) code===200 / 2000000 / 'OK'
        $code = $j['code'] ?? null;
        if ($code === 200 || $code === '200' || $code === 2000000 || $code === 'OK' || $code === 'ok') {
            $data = is_array($j['data'] ?? null) ? $j['data'] : [];
            $result = $data['result'] ?? ($j['result'] ?? null);
            $desc = (string)($data['desc'] ?? ($j['msg'] ?? ($j['message'] ?? '')));
            if ($result === null) {
                return ['status' => 2, 'msg' => '实名认证通过', 'raw' => $raw];
            }
            if (in_array($result, [0, 1, '0', '1', '01', '2', '02'], true)) {
                // 多数接口 result=0/1 一致；个别供应商 01=一致
                return ['status' => 2, 'msg' => '实名认证通过', 'raw' => $raw];
            }
            if (in_array($result, [3, '3', '03', '04'], true) || strpos($desc, '不一致') !== false) {
                return ['status' => 3, 'msg' => '姓名与身份证号不一致，请核对后重新提交', 'raw' => $raw];
            }
            return ['status' => 2, 'msg' => '实名认证通过', 'raw' => $raw];
        }
        // 4) status 字段型（'01'/'02'/'1'/'2'）
        if (isset($j['status'])) {
            $st = (string)$j['status'];
            $msg = (string)($j['msg'] ?? ($j['message'] ?? ''));
            if (in_array($st, ['01', '1', '2'], true) && strpos($msg, '不一致') === false) {
                return ['status' => 2, 'msg' => '实名认证通过', 'raw' => $raw];
            }
            if (in_array($st, ['02', '03', '3'], true) || strpos($msg, '不一致') !== false) {
                return ['status' => 3, 'msg' => '姓名与身份证号不一致，请核对后重新提交', 'raw' => $raw];
            }
        }

        // —— 明确「不一致 / 认证失败」形态 ——
        if (isset($j['success']) && $j['success'] === false) {
            $desc = (string)($j['message'] ?? ($j['msg'] ?? ($j['reason'] ?? '')));
            if (strpos($desc, '不一致') !== false) {
                return ['status' => 3, 'msg' => '姓名与身份证号不一致，请核对后重新提交', 'raw' => $raw];
            }
        }
        // 计费/权限类错误（欠费、套餐用尽）→ 转人工，不误杀用户
        $codeStr = (string)($j['code'] ?? '');
        $desc = (string)($j['message'] ?? ($j['msg'] ?? ''));
        if (strpos($desc, '余额') !== false || strpos($desc, '套餐') !== false
            || strpos($desc, 'Forbidden') !== false || strpos($desc, '流量') !== false) {
            Logger::log('plugin_error', 'multiuser 实名核验接口欠费/受限: ' . mb_substr($raw, 0, 300));
            return ['status' => 1, 'msg' => '核验服务暂时不可用，已转人工审核', 'raw' => $raw];
        }
        // 其余未知格式：记录原始返回，转人工兜底（防止格式变化误判）
        Logger::log('plugin_error', 'multiuser 实名核验返回格式未识别，转人工: ' . mb_substr($raw, 0, 300));
        return ['status' => 1, 'msg' => '核验结果暂时无法判定，已转人工审核', 'raw' => $raw];
    }
}

class MuRealnameModule extends MuModule
{
    public $key = 'realname';
    public $title = '实名认证服务';
    public $adminSwitch = '实名自动核验（阿里云市场）';
    public $adminTitle = '实名认证';

    /** 不进个人中心菜单（增强 verify 模块流程） */
    public function menu(): ?array
    {
        return null;
    }

    public function adminRender(): string
    {
        $provider = MuRealname::provider();
        ob_start();
        ?>
        <div class="card" style="margin-bottom:16px">
          <div class="card-header"><span class="card-title">实名认证（身份核验）</span></div>
          <div style="padding:20px">
            <form method="POST" action="/admin/plugin.php?p=multiuser">
              <?= Security::csrfField() ?>
              <input type="hidden" name="action" value="realname_save">
              <div class="form-group" style="max-width:420px">
                <label>核验方式</label>
                <select class="form-input" name="realname_provider">
                  <option value="manual" <?= $provider === 'manual' ? 'selected' : '' ?>>人工审核（默认：用户提交后后台人工通过/驳回）</option>
                  <option value="aliyun_market" <?= $provider === 'aliyun_market' ? 'selected' : '' ?>>阿里云市场自动核验（身份证二要素，填 AppCode 即用）</option>
                </select>
                <div style="color:#999;font-size:12px;margin-top:4px">
                  选择自动核验后，用户提交实名信息时实时调用接口：一致立即认证通过，不一致立即驳回，接口异常自动转人工审核兜底
                </div>
              </div>
              <div style="border-top:1px dashed #e5e7eb;margin:14px 0;padding-top:14px">
                <div style="font-weight:600;margin-bottom:10px">阿里云市场接口（购买「身份证实名认证/二要素」类接口后填写）</div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:12px">
                  <div class="form-group"><label>AppCode</label>
                    <input class="form-input" name="realname_appcode" value="<?= Security::eAttr(mu_config('realname_appcode', '')) ?>" placeholder="云市场控制台 → 已购买接口 → AppCode"></div>
                  <div class="form-group"><label>接口地址</label>
                    <input class="form-input" name="realname_api_url" value="<?= Security::eAttr(mu_config('realname_api_url', MuRealname::defaultApiUrl())) ?>" placeholder="默认身份证二要素接口，可换为你购买的接口地址"></div>
                </div>
                <div style="color:#999;font-size:12px">
                  接口需支持 <code>GET ?name=姓名&idNo=身份证号</code> 且请求头 <code>Authorization: APPCODE xxx</code>（云市场标准）；
                  兼容多数供应商返回格式，核验原始返回会记录到日志（data/logs/…/plugin_error.log），便于对照文档微调。
                </div>
              </div>
              <div class="text-right"><button type="submit" class="btn btn-primary">保存实名设置</button></div>
            </form>
          </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public function adminPost(string $action, array $post): bool
    {
        if ($action !== 'realname_save') {
            return false;
        }
        $provider = ($post['realname_provider'] ?? 'manual') === 'aliyun_market' ? 'aliyun_market' : 'manual';
        Plugin::setConfig('multiuser', 'realname_provider', $provider);
        foreach (['realname_appcode', 'realname_api_url'] as $k) {
            if (array_key_exists($k, $post)) {
                Plugin::setConfig('multiuser', $k, trim((string)$post[$k]));
            }
        }
        Logger::log('admin_setting', '修改实名认证设置 admin=' . ($_SESSION['admin_username'] ?? '?'));
        redirect('/admin/plugin.php?p=multiuser&tab=realname&ok=' . urlencode('实名认证设置已保存'));
        return true;
    }
}

MuModules::register(new MuRealnameModule());
