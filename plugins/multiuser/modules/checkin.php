<?php
/**
 * 模块：每日签到（checkin）
 * - checkin 表按 (用户,日期) 唯一；记录连续天数，奖励积分调用 points 模块发放
 * - 连续每满 7 天额外奖励 2 倍基础分
 * - **不占用户中心菜单/独立页面**：签到区块直接显示在「个人中心 → 概览」里
 *   （挂 mu_center_overview 插槽），签到按钮仍 POST 到 checkin_do，签完回概览。
 */

if (!defined('APP_VERSION')) die('Forbidden');

class MuCheckinModule extends MuModule
{
    public $key = 'checkin';
    public $title = '每日签到';
    public $icon = 'ti ti-calendar-check';
    public $adminSwitch = '每日签到';

    /** 不占用户中心菜单：签到改在概览页显示 */
    public function menu(): ?array
    {
        return null;
    }

    /** 启动：把签到区块插到「个人中心 → 概览」里（统计卡之后） */
    public function boot(): void
    {
        Plugin::registerHook('mu_center_overview', function ($ctx) {
            $u = $ctx['user'] ?? null;
            if (is_array($u) && !empty($u['id'])) {
                echo $this->blockHtml($u);
            }
        }, 20);
    }

    /** 今日是否已签到 */
    public function checkedToday(int $uid): bool
    {
        return (bool)Database::scalar(
            "SELECT COUNT(*) FROM " . Database::table('multiuser_checkin') . " WHERE user_id=? AND check_date=CURDATE()",
            [$uid]
        );
    }

    /** 执行签到，返回 [ok,msg,reward,continuous] */
    public function doCheckin(int $uid): array
    {
        if ($this->checkedToday($uid)) {
            return ['ok' => false, 'msg' => '今天已经签到过啦', 'reward' => 0, 'continuous' => 0];
        }
        // 连续天数：昨天有记录则 +1，否则归 1
        $y = Database::queryOne(
            "SELECT continuous FROM " . Database::table('multiuser_checkin') . " WHERE user_id=? AND check_date=DATE_SUB(CURDATE(), INTERVAL 1 DAY)",
            [$uid]
        );
        $continuous = $y ? (int)$y['continuous'] + 1 : 1;

        $base = (int)mu_config('points_checkin', '5');
        $reward = $base + ($continuous % 7 === 0 ? $base * 2 : 0);

        Database::execute(
            "INSERT INTO " . Database::table('multiuser_checkin') . " (user_id, check_date, continuous, reward) VALUES (?, CURDATE(), ?, ?)",
            [$uid, $continuous, $reward]
        );
        $points = MuModules::get('points');
        if ($points) $points->change($uid, $reward, 'checkin', "每日签到（连续 {$continuous} 天）");

        Plugin::hook('mu_checked_in', [['user_id' => $uid, 'continuous' => $continuous, 'reward' => $reward]]);
        return ['ok' => true, 'msg' => "签到成功，连续 {$continuous} 天", 'reward' => $reward, 'continuous' => $continuous];
    }

    /**
     * 签到区块（概览页与独立页共用同一份 HTML）
     * 作为 mu_center_overview 插槽的内容显示在「个人中心 → 概览」，不再单独占页面。
     * 样式：一行紧凑卡片（图标 + 连续/累计/奖励 + 签到按钮），不做月历。
     */
    public function blockHtml(array $user): string
    {
        $uid = (int)$user['id'];
        $checked = $this->checkedToday($uid);

        // 连续天数：昨天没签且今天也没签 → 展示为已中断（0）
        $last = Database::queryOne(
            "SELECT * FROM " . Database::table('multiuser_checkin') . " WHERE user_id=? ORDER BY id DESC LIMIT 1", [$uid]
        );
        $continuous = 0;
        if ($last && ($checked || $last['check_date'] === date('Y-m-d', strtotime('-1 day')))) {
            $continuous = (int)$last['continuous'];
        }
        $totalDays = (int)Database::scalar(
            "SELECT COUNT(*) FROM " . Database::table('multiuser_checkin') . " WHERE user_id=?", [$uid]
        );
        $base = (int)mu_config('points_checkin', '5');

        ob_start();
        ?>
        <div class="mu-card">
          <div class="mu-row-between" style="gap:12px">
            <div style="display:flex;align-items:center;gap:12px;min-width:0">
              <div style="width:44px;height:44px;border-radius:12px;flex:none;color:#fff;
                          background:linear-gradient(135deg,var(--mu-primary,#667eea),var(--mu-primary-dark,#764ba2));
                          display:flex;align-items:center;justify-content:center;font-size:22px">
                <i class="ti ti-calendar-check"></i>
              </div>
              <div style="min-width:0">
                <div style="font-size:15px;font-weight:600">每日签到</div>
                <div style="font-size:12.5px;color:#999;margin-top:3px;line-height:1.6">
                  连续 <b style="color:var(--mu-primary,#667eea)"><?= $continuous ?></b> 天
                  · 累计 <b style="color:var(--mu-primary,#667eea)"><?= $totalDays ?></b> 天
                  · 每日 +<?= $base ?> 积分<?= $base > 0 ? '（连续满 7 天 3 倍）' : '' ?>
                </div>
              </div>
            </div>
            <?php if (!$checked): ?>
              <form method="POST" action="<?= mu_url('checkin_do') ?>" style="margin:0">
                  <?= Security::csrfField() ?>
                  <button class="mu-btn mu-btn-sm" style="width:auto"><i class="ti ti-calendar-check"></i>立即签到</button>
              </form>
            <?php else: ?>
              <span class="mu-badge mu-b-published" style="display:inline-flex;align-items:center;gap:5px">
                <i class="ti ti-circle-check"></i>今日已签到
              </span>
            <?php endif; ?>
          </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /** 兼容直接访问 ?action=checkin（老书签）：显示同一份区块 */
    public function render(array $user, array $get, string $sub = ''): string
    {
        return $this->blockHtml($user);
    }

    public function post(array $user, string $sub, array $post): bool
    {
        $r = $this->doCheckin((int)$user['id']);
        // 签到没有独立页面了，签完回「个人中心 → 概览」，在那里的签到区块上看结果
        redirect(mu_url('center', [$r['ok'] ? 'ok' : 'err' => $r['msg']]));
        return true;
    }
}

MuModules::register(new MuCheckinModule());
