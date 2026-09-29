<?php
/**
 * 模块：社交关系（social）—— 关注/粉丝 + 好友
 * 页面 action=social&tab=following|fans|friends|requests
 * follow 表：单向关注；friend 表：双向好友（uid_low/high 规范化 + 申请状态）
 */

if (!defined('APP_VERSION')) die('Forbidden');

class MuSocialModule extends MuModule
{
    public $key = 'social';
    public $title = '关注与好友';
    public $icon = 'ti ti-users-group';
    public $adminSwitch = '关注 / 粉丝 / 好友';

    private function isFollowing(int $fan, int $star): bool
    {
        return (bool)Database::scalar(
            "SELECT COUNT(*) FROM " . Database::table('multiuser_follow') . " WHERE fan_uid=? AND star_uid=?", [$fan, $star]
        );
    }
    private function followCount(int $uid): int
    {
        return (int)Database::scalar("SELECT COUNT(*) FROM " . Database::table('multiuser_follow') . " WHERE fan_uid=?", [$uid]);
    }
    private function fansCount(int $uid): int
    {
        return (int)Database::scalar("SELECT COUNT(*) FROM " . Database::table('multiuser_follow') . " WHERE star_uid=?", [$uid]);
    }
    private function friendCount(int $uid): int
    {
        return (int)Database::scalar(
            "SELECT COUNT(*) FROM " . Database::table('multiuser_friend') . " WHERE (uid_low=? OR uid_high=?) AND status='accepted'", [$uid, $uid]
        );
    }

    /** 用户小块（头像首字母 + 昵称 + 用户名 + 右侧操作位 $actionHtml）；昵称可点击进入其主页 */
    private function userCard(array $u, string $actionHtml = ''): string
    {
        $name = $u['nickname'] !== '' ? $u['nickname'] : $u['username'];
        $initial = mb_substr($name, 0, 1);
        $homeUrl = mu_url('user_home', ['id' => (int)$u['id']]);
        ob_start();
        ?>
        <div style="display:flex;align-items:center;gap:12px;padding:10px 0;border-bottom:1px solid #f3f4f6">
            <span class="mu-avatar" style="width:38px;height:38px;border-radius:50%;background:linear-gradient(135deg,#667eea,#764ba2);color:#fff;display:inline-flex;align-items:center;justify-content:center;font-weight:700"><?= Security::e($initial) ?></span>
            <div style="flex:1">
                <div style="font-weight:600"><a href="<?= Security::eAttr($homeUrl) ?>" style="color:inherit;text-decoration:none"><?= Security::e($name) ?></a></div>
                <div style="color:#aaa;font-size:12px">@<?= Security::e($u['username']) ?></div>
            </div>
            <div style="display:flex;gap:6px"><?= $actionHtml ?></div>
        </div>
        <?php
        return ob_get_clean();
    }

    public function render(array $user, array $get, string $sub = ''): string
    {
        $uid = (int)$user['id'];
        $tab = (string)($get['tab'] ?? 'following');
        if (!in_array($tab, ['following', 'fans', 'friends', 'requests'], true)) {
            $tab = 'following';
        }
        $followT = Database::table('multiuser_follow');
        $friendT = Database::table('multiuser_friend');
        $usersT  = Database::table('multiuser_users');

        ob_start();
        ?>
        <div class="mu-grid">
            <div class="mu-stat"><div class="n"><?= $this->followCount($uid) ?></div><div class="l">关注</div></div>
            <div class="mu-stat"><div class="n"><?= $this->fansCount($uid) ?></div><div class="l">粉丝</div></div>
            <div class="mu-stat"><div class="n"><?= $this->friendCount($uid) ?></div><div class="l">好友</div></div>
        </div>

        <div class="mu-card">
          <div class="mu-tabs" style="margin-bottom:8px">
            <a href="<?= mu_url('social', ['tab' => 'following']) ?>" class="<?= $tab==='following'?'active':'' ?>">我的关注</a>
            <a href="<?= mu_url('social', ['tab' => 'fans']) ?>" class="<?= $tab==='fans'?'active':'' ?>">我的粉丝</a>
            <a href="<?= mu_url('social', ['tab' => 'friends']) ?>" class="<?= $tab==='friends'?'active':'' ?>">好友</a>
            <a href="<?= mu_url('social', ['tab' => 'requests']) ?>" class="<?= $tab==='requests'?'active':'' ?>">好友申请</a>
          </div>

          <?php if ($tab === 'following'):
              $list = Database::query(
                  "SELECT u.id,u.username,u.nickname,u.avatar FROM {$followT} f JOIN {$usersT} u ON u.id=f.star_uid WHERE f.fan_uid=? ORDER BY f.id DESC", [$uid]);
              if (!$list) echo '<div class="mu-empty">还没有关注任何人</div>';
              foreach ($list as $u):
                  $act = '<form method="POST" action="'.mu_url('social_unfollow').'" style="margin:0">'.Security::csrfField()
                       . '<input type="hidden" name="tab" value="following"><input type="hidden" name="uid" value="'.(int)$u['id'].'"><button class="mu-btn mu-btn-sm mu-btn-ghost">取关</button></form>';
                  echo $this->userCard($u, $act);
              endforeach;
          ?>
          <?php elseif ($tab === 'fans'):
              $list = Database::query(
                  "SELECT u.id,u.username,u.nickname,u.avatar FROM {$followT} f JOIN {$usersT} u ON u.id=f.fan_uid WHERE f.star_uid=? ORDER BY f.id DESC", [$uid]);
              if (!$list) echo '<div class="mu-empty">还没有粉丝</div>';
              foreach ($list as $u):
                  if ($this->isFollowing($uid, (int)$u['id'])) {
                      $act = '<span style="color:#aaa;font-size:13px">已互相关注</span>';
                  } else {
                      $act = '<form method="POST" action="'.mu_url('social_follow').'" style="margin:0">'.Security::csrfField()
                           . '<input type="hidden" name="tab" value="fans"><input type="hidden" name="uid" value="'.(int)$u['id'].'"><button class="mu-btn mu-btn-sm">回关</button></form>';
                  }
                  echo $this->userCard($u, $act);
              endforeach;
          ?>
          <?php elseif ($tab === 'friends'): ?>
            <form method="POST" action="<?= mu_url('social_friend_add') ?>" style="display:flex;gap:8px;margin:10px 0">
                <?= Security::csrfField() ?>
                <input type="hidden" name="tab" value="friends">
                <input class="mu-field-input" name="username" placeholder="输入对方用户名发起好友申请" style="flex:1;padding:9px 12px;border:1px solid #e2e4ea;border-radius:10px" required>
                <button class="mu-btn mu-btn-sm" style="width:auto">加好友</button>
            </form>
            <?php
              $list = Database::query(
                  "SELECT u.id,u.username,u.nickname,u.avatar FROM {$friendT} fr JOIN {$usersT} u ON u.id = IF(fr.uid_low=?, fr.uid_high, fr.uid_low)
                   WHERE (fr.uid_low=? OR fr.uid_high=?) AND fr.status='accepted' ORDER BY fr.updated_at DESC", [$uid,$uid,$uid]);
              if (!$list) echo '<div class="mu-empty">还没有好友，按用户名添加吧</div>';
              foreach ($list as $u):
                  $act = '<form method="POST" action="'.mu_url('social_friend_del').'" style="margin:0" onsubmit="return confirm(\'删除好友？\')">'.Security::csrfField()
                       . '<input type="hidden" name="tab" value="friends"><input type="hidden" name="uid" value="'.(int)$u['id'].'"><button class="mu-btn mu-btn-sm mu-btn-ghost">删除</button></form>';
                  echo $this->userCard($u, $act);
              endforeach;
            ?>
          <?php else: // requests ?>
            <?php
              $incoming = Database::query(
                  "SELECT fr.id AS fid, fr.from_uid, u.username,u.nickname,u.avatar FROM {$friendT} fr JOIN {$usersT} u ON u.id=fr.from_uid
                   WHERE (fr.uid_low=? OR fr.uid_high=?) AND fr.status='pending' AND fr.from_uid<>? ORDER BY fr.id DESC", [$uid,$uid,$uid]);
              if (!$incoming) echo '<div class="mu-empty">没有待处理的好友申请</div>';
              foreach ($incoming as $u):
                  $act = '<form method="POST" action="'.mu_url('social_friend_accept').'" style="margin:0;display:inline">'.Security::csrfField()
                       . '<input type="hidden" name="tab" value="requests"><input type="hidden" name="fid" value="'.(int)$u['fid'].'"><button class="mu-btn mu-btn-sm">同意</button></form>'
                       . '<form method="POST" action="'.mu_url('social_friend_reject').'" style="margin:0;display:inline">'.Security::csrfField()
                       . '<input type="hidden" name="tab" value="requests"><input type="hidden" name="fid" value="'.(int)$u['fid'].'"><button class="mu-btn mu-btn-sm mu-btn-ghost">拒绝</button></form>';
                  echo $this->userCard($u, $act);
              endforeach;
            ?>
          <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    public function post(array $user, string $sub, array $post): bool
    {
        $uid = (int)$user['id'];
        $followT = Database::table('multiuser_follow');
        $friendT = Database::table('multiuser_friend');

        // 来源页回跳：用户主页等外部页面的关注/加好友按钮带 back 参数（仅接受本站相对路径）
        $backParam = (string)($post['back'] ?? '');
        $hasBack = ($backParam !== '' && $backParam[0] === '/'
                    && strpos($backParam, '//') !== 0 && strpos($backParam, '\\') === false);
        $back = $hasBack ? $backParam : mu_url('social', ['tab' => $post['tab'] ?? 'following']);
        $backMsg = function (string $type, string $text) use ($back): string {
            return $back . (strpos($back, '?') === false ? '?' : '&') . $type . '=' . urlencode($text);
        };

        switch ($sub) {
            case 'follow':
            case 'unfollow':
                $target = (int)($post['uid'] ?? 0);
                if ($target === $uid) { redirect($back); }
                if ($sub === 'follow') {
                    Database::execute("INSERT IGNORE INTO {$followT} (fan_uid,star_uid) VALUES (?,?)", [$uid, $target]);
                } else {
                    Database::execute("DELETE FROM {$followT} WHERE fan_uid=? AND star_uid=?", [$uid, $target]);
                }
                redirect($back);
                return true;

            case 'friend_add':
                $name = Security::cleanString($post['username'] ?? '', 50);
                $tu = Database::queryOne("SELECT id FROM " . Database::table('multiuser_users') . " WHERE username=?", [$name]);
                if (!$tu) { redirect($backMsg('err', '用户不存在')); }
                $target = (int)$tu['id'];
                if ($target === $uid) { redirect($backMsg('err', '不能添加自己')); }
                $low = min($uid, $target); $high = max($uid, $target);
                $exist = Database::queryOne("SELECT * FROM {$friendT} WHERE uid_low=? AND uid_high=?", [$low, $high]);
                if ($exist) {
                    if ($exist['status'] === 'accepted') {
                        redirect($backMsg('err', '你们已经是好友'));
                    }
                    // 对方之前向我申请过 → 我再加直接通过
                    if ((int)$exist['from_uid'] === $target) {
                        Database::execute("UPDATE {$friendT} SET status='accepted' WHERE id=?", [(int)$exist['id']]);
                        redirect($backMsg('ok', '已添加好友'));
                    }
                    redirect($backMsg('err', '申请已发出，等待对方同意'));
                }
                Database::execute("INSERT INTO {$friendT} (uid_low,uid_high,from_uid,status) VALUES (?,?,?,'pending')",
                    [$low, $high, $uid]);
                redirect($backMsg('ok', '好友申请已发出，等待对方同意'));
                // no break

            case 'friend_accept':
                $fid = (int)($post['fid'] ?? 0);
                Database::execute("UPDATE {$friendT} SET status='accepted' WHERE id=? AND from_uid<>? AND status='pending'", [$fid, $uid]);
                redirect($backMsg('ok', '已同意好友申请'));
                // no break

            case 'friend_reject':
                $fid = (int)($post['fid'] ?? 0);
                Database::execute("DELETE FROM {$friendT} WHERE id=? AND from_uid<>?", [$fid, $uid]);
                redirect($backMsg('ok', '已拒绝'));
                // no break

            case 'friend_del':
                $target = (int)($post['uid'] ?? 0);
                $low = min($uid, $target); $high = max($uid, $target);
                Database::execute("DELETE FROM {$friendT} WHERE uid_low=? AND uid_high=?", [$low, $high]);
                redirect($backMsg('ok', '已删除好友'));
        }
        return false;
    }
}

MuModules::register(new MuSocialModule());
