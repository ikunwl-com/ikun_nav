<?php
/**
 * 模块：积分（points）
 * - users.points 余额、points_log 流水
 * - 对外能力：MuModules::get('points')->change($uid,$delta,$type,$remark)
 * - 注册/每日登录自动送分（监听基座生命周期钩子）；签到模块也会调用 change 发奖励
 *
 * 注意：身份等级不再由积分计算。会员身份（普通/黄金/钻石/至尊…）由 vip.php 模块的
 * vip_tier 表管理，存在 users.vip_tier_id；users.level 为历史遗留列，已废弃不再写入。
 */

if (!defined('APP_VERSION')) die('Forbidden');

class MuPointsModule extends MuModule
{
    public $key = 'points';
    public $title = '我的积分';
    public $icon = 'ti ti-coin';
    public $adminTitle = '会员积分';
    public $adminSwitch = '会员积分';   // 后台模块开关名（只管积分余额与流水，等级见 level 模块）

    /** 类型中文 */
    public static function typeText(string $t): string
    {
        $map = [
            'register' => '注册奖励', 'login' => '登录奖励', 'checkin' => '签到奖励',
            'consume' => '积分消耗', 'admin' => '管理员调整', 'reward' => '活动奖励', 'other' => '其他',
        ];
        return $map[$t] ?? $t;
    }

    /**
     * 积分变动（核心 API，供其它模块调用）
     * @return bool 成功与否（扣减后为负则失败）
     */
    public function change(int $uid, int $delta, string $type = 'other', string $remark = ''): bool
    {
        if ($uid <= 0 || $delta === 0) return false;
        $u = Database::queryOne("SELECT points FROM " . Database::table('multiuser_users') . " WHERE id = ?", [$uid]);
        if (!$u) return false;
        $newBal = (int)$u['points'] + $delta;
        if ($newBal < 0) return false;

        Database::execute("UPDATE " . Database::table('multiuser_users') . " SET points = ? WHERE id = ?", [$newBal, $uid]);
        Database::execute(
            "INSERT INTO " . Database::table('multiuser_points_log') . " (user_id, change_num, balance, type, remark) VALUES (?,?,?,?,?)",
            [$uid, $delta, $newBal, $type, $remark]
        );
        Plugin::hook('mu_points_changed', [['user_id' => $uid, 'delta' => $delta, 'balance' => $newBal, 'type' => $type]]);
        return true;
    }

    public function boot(): void
    {
        // 注册送积分
        Plugin::registerHook('mu_after_register', function ($p) {
            $give = (int)mu_config('points_register', '20');
            if ($give !== 0 && !empty($p['user_id'])) {
                $this->change((int)$p['user_id'], $give, 'register', '注册奖励');
            }
        });
        // 每日首次登录送积分
        Plugin::registerHook('mu_after_login', function ($p) {
            $uid = (int)($p['user']['id'] ?? 0);
            $give = (int)mu_config('points_login', '2');
            if ($uid && $give !== 0) {
                $exists = Database::scalar(
                    "SELECT COUNT(*) FROM " . Database::table('multiuser_points_log') . " WHERE user_id = ? AND type='login' AND DATE(created_at)=CURDATE()",
                    [$uid]
                );
                if (!$exists) $this->change($uid, $give, 'login', '每日登录奖励');
            }
        });
    }

    public function render(array $user, array $get, string $sub = ''): string
    {
        $uid = (int)$user['id'];
        $points = (int)$user['points'];
        $tierBadge = '';
        if (class_exists('MuVip')) {
            $tier = MuVip::tierOf($user);
            if ($tier) $tierBadge = MuVip::badgeHtml($tier);
        }
        // 积分等级称号（level 模块，纯展示）
        $lvInfo = (class_exists('MuLevel') && MuLevel::enabled()) ? MuLevel::progress($points) : null;

        $page = max(1, (int)($get['page'] ?? 1));
        $perPage = 15;
        $offset = ($page - 1) * $perPage;
        $logs = Database::query(
            "SELECT * FROM " . Database::table('multiuser_points_log') . " WHERE user_id = ? ORDER BY id DESC LIMIT {$perPage} OFFSET {$offset}",
            [$uid]
        );
        $total = (int)Database::scalar(
            "SELECT COUNT(*) FROM " . Database::table('multiuser_points_log') . " WHERE user_id = ?", [$uid]
        );

        ob_start();
        ?>
        <div class="mu-grid">
            <div class="mu-stat"><div class="n"><?= $points ?></div><div class="l">会员积分</div></div>
            <?php if ($lvInfo && $lvInfo['row']): ?>
            <div class="mu-stat">
                <div class="n" style="line-height:1.5"><?= MuLevel::badgeHtml($lvInfo['row']) ?></div>
                <div class="l">积分等级</div>
            </div>
            <div class="mu-stat">
                <?php if ($lvInfo['is_max']): ?>
                <div class="n" style="font-size:16px;line-height:1.6">已达最高等级</div>
                <div class="l">继续保持活跃吧</div>
                <?php else: ?>
                <div class="l" style="margin-bottom:8px">距 <b>Lv<?= (int)$lvInfo['next']['level'] ?> <?= Security::e((string)$lvInfo['next']['title']) ?></b> 还差 <?= (int)$lvInfo['need'] ?> 分</div>
                <div style="height:8px;background:#eef0f6;border-radius:99px;overflow:hidden">
                    <div style="height:100%;width:<?= (int)$lvInfo['percent'] ?>%;background:linear-gradient(135deg,#667eea,#764ba2)"></div>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <div class="mu-stat">
                <div class="n" style="line-height:1.5"><?= $tierBadge ?: '<span style="font-size:15px">普通用户</span>' ?></div>
                <div class="l">会员身份（<a href="<?= Security::eAttr(MultiUser::url('vip')) ?>" style="color:#667eea">权益与升级 →</a>）</div>
            </div>
        </div>

        <div class="mu-card">
            <h2 style="font-size:17px;margin:0 0 14px">积分明细</h2>
            <?php if (empty($logs)): ?>
                <div class="mu-empty"><i class="ti ti-coin" style="font-size:36px"></i><p>暂无积分记录</p></div>
            <?php else: ?>
            <div style="overflow-x:auto">
            <table class="mu-table">
                <thead><tr><th>变动</th><th>变动后余额</th><th>类型</th><th>备注</th><th>时间</th></tr></thead>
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
            <?= $this->pager($total, $page, $perPage, mu_url('points')) ?>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    public function adminRender(): string
    {
        ob_start();
        ?>
        <div class="card" style="margin-bottom:16px">
          <div class="card-header"><span class="card-title">会员积分</span></div>
          <div style="padding:20px">
            <form method="POST" action="/admin/plugin.php?p=multiuser" style="margin-bottom:16px">
              <?= Security::csrfField() ?>
              <input type="hidden" name="action" value="points_save">
              <div style="display:flex;gap:16px;flex-wrap:wrap">
                <div class="form-group" style="margin:0">
                  <label>注册赠送积分</label>
                  <input type="number" class="form-input" name="points_register" value="<?= (int)mu_config('points_register','20') ?>" style="width:130px">
                </div>
                <div class="form-group" style="margin:0">
                  <label>每日登录赠送</label>
                  <input type="number" class="form-input" name="points_login" value="<?= (int)mu_config('points_login','2') ?>" style="width:130px">
                </div>
                <div class="form-group" style="margin:0">
                  <label>签到基础分</label>
                  <input type="number" class="form-input" name="points_checkin" value="<?= (int)mu_config('points_checkin','5') ?>" style="width:130px">
                </div>
                <div class="form-group" style="margin:0;flex:1;min-width:240px">
                  <label style="color:#999">等级相关设置在哪</label>
                  <div class="form-help" style="margin-top:6px">
                    会员身份（黄金 / 钻石 / 至尊，决定权限）→「会员等级」标签；<br>
                    积分等级称号（Lv1-Lv9，纯展示徽章）→「积分等级」标签。
                  </div>
                </div>
              </div>
              <div class="text-right" style="margin-top:12px"><button class="btn btn-primary">保存积分规则</button></div>
            </form>

            <form method="POST" action="/admin/plugin.php?p=multiuser">
              <?= Security::csrfField() ?>
              <input type="hidden" name="action" value="points_adjust">
              <div style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap">
                <div class="form-group" style="margin:0">
                  <label>调整用户积分（用户ID）</label>
                  <input type="number" class="form-input" name="uid" required style="width:120px">
                </div>
                <div class="form-group" style="margin:0">
                  <label>增减（正数加/负数扣）</label>
                  <input type="number" class="form-input" name="delta" required style="width:120px">
                </div>
                <div class="form-group" style="margin:0">
                  <label>备注</label>
                  <input type="text" class="form-input" name="remark" value="管理员调整" style="width:180px">
                </div>
                <button class="btn">执行调整</button>
              </div>
            </form>
          </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public function adminPost(string $action, array $post): bool
    {
        if ($action === 'points_save') {
            Plugin::setConfig('multiuser', 'points_register', (string)(int)($post['points_register'] ?? 20));
            Plugin::setConfig('multiuser', 'points_login', (string)(int)($post['points_login'] ?? 2));
            Plugin::setConfig('multiuser', 'points_checkin', (string)(int)($post['points_checkin'] ?? 5));
            redirect('/admin/plugin.php?p=multiuser&tab=points&ok=' . urlencode('积分规则已保存'));
            return true;
        }
        if ($action === 'points_adjust') {
            $uid = (int)($post['uid'] ?? 0);
            $delta = (int)($post['delta'] ?? 0);
            $remark = Security::cleanString($post['remark'] ?? '管理员调整', 100);
            $ok = $this->change($uid, $delta, 'admin', $remark);
            redirect('/admin/plugin.php?p=multiuser&tab=points&' . ($ok ? 'ok' : 'err') . '='
                . urlencode($ok ? '积分已调整' : '调整失败：用户不存在或积分不足'));
            return true;
        }
        return false;
    }
}

MuModules::register(new MuPointsModule());
