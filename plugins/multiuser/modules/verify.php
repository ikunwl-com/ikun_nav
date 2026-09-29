<?php
/**
 * 模块：认证与绑定（verify）—— 邮箱验证 / 手机绑定 / 实名认证
 * 页面 action=verify&tab=email|phone|realname
 * 验证码统一走 MuCode（默认 dev 通道回显，真实 SMTP/短信由 mu_send_code 过滤器接管）
 * 实名：提交后 realname_status=1 待审，后台通过=2 / 驳回=3；用户页证件号脱敏显示
 */

if (!defined('APP_VERSION')) die('Forbidden');

class MuVerifyModule extends MuModule
{
    public $key = 'verify';
    public $title = '认证与绑定';
    public $icon = 'ti ti-shield-lock';
    public $adminSwitch = '邮箱 / 手机 / 实名认证';
    public $adminTitle = '实名审核';

    /** 证件号脱敏 */
    public static function maskIdno(string $s): string
    {
        $len = strlen($s);
        if ($len <= 10) return $s;
        return substr($s, 0, 6) . str_repeat('*', $len - 10) . substr($s, -4);
    }

    public function render(array $user, array $get, string $sub = ''): string
    {
        $tab = (string)($get['tab'] ?? 'email');
        if (!in_array($tab, ['email', 'phone', 'realname'], true)) {
            $tab = 'email';
        }
        $realStatus = ['未认证', '审核中', '已认证', '已驳回'];
        ob_start();
        ?>
        <div class="mu-card">
          <div class="mu-tabs" style="margin-bottom:16px">
            <a href="<?= mu_url('verify', ['tab'=>'email']) ?>" class="<?= $tab==='email'?'active':'' ?>">邮箱验证</a>
            <a href="<?= mu_url('verify', ['tab'=>'phone']) ?>" class="<?= $tab==='phone'?'active':'' ?>">手机绑定</a>
            <a href="<?= mu_url('verify', ['tab'=>'realname']) ?>" class="<?= $tab==='realname'?'active':'' ?>">实名认证</a>
          </div>

          <?php if ($tab === 'email'): ?>
            <p class="mu-sub">当前邮箱：<?= $user['email']!=='' ? Security::e($user['email']) : '未填写' ?>
              （<?= (int)$user['email_verified']===1 ? '<span style="color:#059669">已验证</span>' : '<span style="color:#ef4444">未验证</span>' ?>）</p>
            <form method="POST" action="<?= mu_url('verify_bind_email') ?>" style="max-width:460px">
              <?= Security::csrfField() ?>
              <div class="mu-field"><label>邮箱地址</label>
                <input type="email" name="email" value="<?= Security::eAttr($user['email']) ?>" required></div>
              <div class="mu-field"><label>邮箱验证码</label>
                <div style="display:flex;gap:8px">
                  <input name="code" placeholder="6位验证码" required style="flex:1">
                  <!-- formnovalidate：发码按钮跳过整表单 required 校验，否则验证码框未填会被浏览器拦截、验证码发不出去 -->
                  <button type="submit" formnovalidate formaction="<?= mu_url('verify_send_code') ?>" formmethod="POST"
                          name="scene" value="bind_email" class="mu-btn mu-btn-sm mu-btn-ghost" style="width:auto;white-space:nowrap">发送验证码</button>
                </div>
              </div>
              <button class="mu-btn mu-btn-sm" style="width:auto">绑定并验证邮箱</button>
            </form>

          <?php elseif ($tab === 'phone'): ?>
            <p class="mu-sub">当前手机：<?= $user['phone']!=='' ? Security::e(self::maskIdno($user['phone'])) : '未绑定' ?>
              （<?= (int)$user['phone_verified']===1 ? '<span style="color:#059669">已绑定</span>' : '<span style="color:#ef4444">未绑定</span>' ?>）</p>
            <form method="POST" action="<?= mu_url('verify_bind_phone') ?>" style="max-width:460px">
              <?= Security::csrfField() ?>
              <div class="mu-field"><label>手机号</label>
                <input name="phone" value="<?= Security::eAttr($user['phone']) ?>" placeholder="11位手机号" required></div>
              <div class="mu-field"><label>短信验证码</label>
                <div style="display:flex;gap:8px">
                  <input name="code" placeholder="6位验证码" required style="flex:1">
                  <button type="submit" formnovalidate formaction="<?= mu_url('verify_send_code') ?>" formmethod="POST"
                          name="scene" value="bind_phone" class="mu-btn mu-btn-sm mu-btn-ghost" style="width:auto;white-space:nowrap">发送验证码</button>
                </div>
              </div>
              <button class="mu-btn mu-btn-sm" style="width:auto">绑定手机</button>
            </form>

          <?php else: ?>
            <?php $rs = (int)$user['realname_status']; ?>
            <?php if ($rs === 2): ?>
              <div class="mu-msg mu-msg-ok"><i class="ti ti-circle-check"></i>已完成实名认证（<?= Security::e(self::maskIdno($user['realname_idno'])) ?>）</div>
            <?php else: ?>
              <?php if ($rs === 1): ?><div class="mu-msg mu-msg-info">实名信息审核中，请耐心等待</div><?php endif; ?>
              <?php if ($rs === 3): ?><div class="mu-msg mu-msg-err">上次认证被驳回，请核对后重新提交</div><?php endif; ?>
              <form method="POST" action="<?= mu_url('verify_realname') ?>" style="max-width:460px">
                <?= Security::csrfField() ?>
                <div class="mu-field"><label>真实姓名</label>
                  <input name="realname_name" value="<?= Security::eAttr($user['realname_name']) ?>" required></div>
                <div class="mu-field"><label>身份证号</label>
                  <input name="realname_idno" value="<?= Security::eAttr($user['realname_idno']) ?>" required></div>
                <p class="mu-sub">信息仅用于身份核验，平台不会公开<?= class_exists('MuRealname') && MuRealname::enabled() ? '；提交后系统将自动核验，结果即时生效' : '' ?></p>
                <button class="mu-btn mu-btn-sm" style="width:auto"><?= $rs===1?'重新提交':'提交实名认证' ?></button>
              </form>
            <?php endif; ?>
          <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    public function post(array $user, string $sub, array $post): bool
    {
        $uid = (int)$user['id'];
        $usersT = Database::table('multiuser_users');

        if ($sub === 'send_code') {
            $scene = ($post['scene'] ?? '') === 'bind_phone' ? 'bind_phone' : 'bind_email';
            $tab = $scene === 'bind_phone' ? 'phone' : 'email';
            $target = Security::cleanString($post[$scene === 'bind_phone' ? 'phone' : 'email'] ?? '', 100);
            if ($scene === 'bind_email' && !filter_var($target, FILTER_VALIDATE_EMAIL)) {
                redirect(mu_url('verify', ['tab'=>$tab,'err'=>'邮箱格式不正确']));
            }
            if ($scene === 'bind_phone' && !preg_match('/^1[3-9]\d{9}$/', $target)) {
                redirect(mu_url('verify', ['tab'=>$tab,'err'=>'手机号格式不正确']));
            }
            $r = MuCode::send($target, $scene);
            $qs = ['tab'=>$tab];
            if ($r['ok']) {
                // dev_code 非空表示未走真实通道、临时回显；为空表示已通过 notify/SMTP 真实发出
                $qs['ok'] = $r['dev_code'] !== '' ? ($r['msg'] . '：' . $r['dev_code']) : $r['msg'];
            } else { $qs['err'] = $r['msg']; }
            redirect(mu_url('verify', $qs));
            return true;
        }

        if ($sub === 'bind_email') {
            $email = Security::cleanString($post['email'] ?? '', 100);
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) redirect(mu_url('verify', ['tab'=>'email','err'=>'邮箱格式不正确']));
            // 查重：防止多个账号绑定同一邮箱
            $other = Database::queryOne(
                "SELECT id FROM {$usersT} WHERE email = ? AND id <> ?",
                [$email, $uid]
            );
            if ($other) redirect(mu_url('verify', ['tab'=>'email','err'=>'该邮箱已被其他账号绑定']));
            $v = MuCode::verify($email, 'bind_email', trim($post['code'] ?? ''));
            if (!$v['ok']) redirect(mu_url('verify', ['tab'=>'email','err'=>$v['msg']]));
            Database::execute("UPDATE {$usersT} SET email=?, email_verified=1 WHERE id=?", [$email, $uid]);
            MultiUser::setMeta($uid, '_last_action', 'bind_email');
            redirect(mu_url('verify', ['tab'=>'email','ok'=>'邮箱绑定并验证成功']));
            return true;
        }

        if ($sub === 'bind_phone') {
            $phone = trim($post['phone'] ?? '');
            if (!preg_match('/^1[3-9]\d{9}$/', $phone)) redirect(mu_url('verify', ['tab'=>'phone','err'=>'手机号格式不正确']));
            // 查重：防止多个账号绑定同一手机号
            $other = Database::queryOne(
                "SELECT id FROM {$usersT} WHERE phone = ? AND id <> ?",
                [$phone, $uid]
            );
            if ($other) redirect(mu_url('verify', ['tab'=>'phone','err'=>'该手机号已被其他账号绑定']));
            $v = MuCode::verify($phone, 'bind_phone', trim($post['code'] ?? ''));
            if (!$v['ok']) redirect(mu_url('verify', ['tab'=>'phone','err'=>$v['msg']]));
            Database::execute("UPDATE {$usersT} SET phone=?, phone_verified=1 WHERE id=?", [$phone, $uid]);
            redirect(mu_url('verify', ['tab'=>'phone','ok'=>'手机绑定成功']));
            return true;
        }

        if ($sub === 'realname') {
            if ((int)$user['realname_status'] === 2) redirect(mu_url('verify', ['tab'=>'realname','err'=>'已认证，无需重复提交']));
            $name = Security::cleanString($post['realname_name'] ?? '', 50);
            $idno = strtoupper(trim($post['realname_idno'] ?? ''));
            if ($name === '' || !preg_match('/^[0-9X]{15,18}$/', $idno)) {
                redirect(mu_url('verify', ['tab'=>'realname','err'=>'请填写正确的姓名和证件号']));
            }
            Database::execute("UPDATE {$usersT} SET realname_name=?, realname_idno=?, realname_status=1 WHERE id=?", [$name,$idno,$uid]);
            Plugin::hook('mu_realname_submitted', [['user_id'=>$uid,'name'=>$name]]);

            // —— 自动核验（配置了实名接口时实时判定；异常自动转人工兜底） ——
            if (class_exists('MuRealname') && MuRealname::enabled()) {
                $check = MuRealname::verify($name, $idno);
                MultiUser::setMeta($uid, 'realname_check', [
                    'provider' => MuRealname::provider(),
                    'status'   => $check['status'],
                    'msg'      => $check['msg'],
                    'raw'      => mb_substr((string)$check['raw'], 0, 500),
                    'time'     => date('Y-m-d H:i:s'),
                ]);
                if ((int)$check['status'] === 2) {
                    Database::execute("UPDATE {$usersT} SET realname_status=2 WHERE id=?", [$uid]);
                    Plugin::hook('mu_realname_verified', [['user_id'=>$uid,'name'=>$name,'mode'=>'auto']]);
                    Logger::log('multiuser', "[实名自动通过] 用户ID={$uid} 姓名={$name}");
                    redirect(mu_url('verify', ['tab'=>'realname','ok'=>'实名认证已通过']));
                }
                if ((int)$check['status'] === 3) {
                    Database::execute("UPDATE {$usersT} SET realname_status=3 WHERE id=?", [$uid]);
                    Logger::log('multiuser', "[实名自动驳回] 用户ID={$uid} 姓名={$name} 原因={$check['msg']}");
                    redirect(mu_url('verify', ['tab'=>'realname','err'=>$check['msg']]));
                }
                // status=1：接口异常，保持人工审核
                redirect(mu_url('verify', ['tab'=>'realname','ok'=>$check['msg']]));
            }
            redirect(mu_url('verify', ['tab'=>'realname','ok'=>'已提交，等待管理员审核']));
            return true;
        }
        return false;
    }

    public function adminRender(): string
    {
        $list = Database::query(
            "SELECT id,username,nickname,realname_name,realname_idno,created_at FROM " . Database::table('multiuser_users')
            . " WHERE realname_status=1 ORDER BY updated_at DESC LIMIT 50"
        );
        ob_start();
        ?>
        <div class="card" style="margin-bottom:16px">
          <div class="card-header"><span class="card-title">实名认证审核（<?= count($list) ?> 条待审）</span></div>
          <div style="padding:16px 20px">
            <?php if (!$list): ?><div style="color:#aaa;padding:14px 0">暂无待审核实名</div><?php else: ?>
            <div style="overflow-x:auto">
            <table class="data-table" style="width:100%">
              <thead><tr><th>用户</th><th>姓名</th><th>证件号</th><th>提交时间</th><th style="width:160px">操作</th></tr></thead>
              <tbody>
              <?php foreach ($list as $u): ?>
                <tr>
                  <td><?= Security::e($u['username']) ?>(#<?= (int)$u['id'] ?>)</td>
                  <td><?= Security::e($u['realname_name']) ?></td>
                  <td><code><?= Security::e($u['realname_idno']) ?></code></td>
                  <td><?= Security::e($u['created_at']) ?></td>
                  <td style="white-space:nowrap">
                    <form method="POST" action="/admin/plugin.php?p=multiuser" style="display:inline">
                      <?= Security::csrfField() ?><input type="hidden" name="action" value="verify_realname_approve">
                      <input type="hidden" name="uid" value="<?= (int)$u['id'] ?>">
                      <button class="btn btn-primary" style="padding:4px 10px">通过</button>
                    </form>
                    <form method="POST" action="/admin/plugin.php?p=multiuser" style="display:inline">
                      <?= Security::csrfField() ?><input type="hidden" name="action" value="verify_realname_reject">
                      <input type="hidden" name="uid" value="<?= (int)$u['id'] ?>">
                      <button class="btn" style="padding:4px 10px">驳回</button>
                    </form>
                  </td>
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

    public function adminPost(string $action, array $post): bool
    {
        if ($action === 'verify_realname_approve' || $action === 'verify_realname_reject') {
            $uid = (int)($post['uid'] ?? 0);
            $status = $action === 'verify_realname_approve' ? 2 : 3;
            Database::execute("UPDATE " . Database::table('multiuser_users') . " SET realname_status=? WHERE id=? AND realname_status=1", [$status,$uid]);
            redirect('/admin/plugin.php?p=multiuser&tab=verify&' . ($status===2?'ok':'ok') . '='
                . urlencode($status===2 ? '已通过实名认证' : '已驳回实名认证'));
            return true;
        }
        return false;
    }
}

MuModules::register(new MuVerifyModule());
