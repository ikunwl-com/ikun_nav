<?php
/**
 * 模块：扩展资料（profile_ext）—— 头像URL / 性别 / 简介
 * 不单独占个人中心菜单，而是通过 mu_profile_sections 插槽嵌入“账号设置”页，
 * 保存走自己的 POST（profile_ext_save），与基座资料保存互不干扰。
 */

if (!defined('APP_VERSION')) die('Forbidden');

class MuProfileExtModule extends MuModule
{
    public $key = 'profile_ext';
    public $title = '扩展资料';
    public $icon = 'ti ti-id';
    public $adminSwitch = '扩展资料（头像 / 性别 / 简介）';

    /** 不进个人中心菜单 */
    public function menu(): ?array
    {
        return null;
    }

    public function boot(): void
    {
        // 账号设置页追加“扩展资料”表单
        Plugin::registerHook('mu_profile_sections', function ($user) {
            $gender = (int)($user['gender'] ?? 0);
            ?>
            <div class="mu-card">
              <h2 style="margin:0 0 14px;font-size:16px">扩展资料</h2>
              <form method="POST" action="<?= mu_url('profile_ext_save') ?>">
                <?= Security::csrfField() ?>
                <div class="mu-field"><label>头像图片 URL（留空则显示昵称首字母）</label>
                  <input name="avatar" maxlength="255" value="<?= Security::eAttr($user['avatar'] ?? '') ?>" placeholder="https://...">
                </div>
                <div class="mu-field"><label>性别</label>
                  <select name="gender" class="mu-field-input" style="width:100%;padding:11px 13px;border:1px solid #e2e4ea;border-radius:10px">
                    <option value="0" <?= $gender===0?'selected':'' ?>>保密</option>
                    <option value="1" <?= $gender===1?'selected':'' ?>>男</option>
                    <option value="2" <?= $gender===2?'selected':'' ?>>女</option>
                  </select>
                </div>
                <div class="mu-field"><label>个人简介</label>
                  <textarea name="bio" rows="3" maxlength="255"
                    style="width:100%;padding:11px 13px;border:1px solid #e2e4ea;border-radius:10px"><?= Security::e($user['bio'] ?? '') ?></textarea>
                </div>
                <button class="mu-btn mu-btn-sm" style="width:auto">保存扩展资料</button>
              </form>
            </div>
            <?php
        });
    }

    public function post(array $user, string $sub, array $post): bool
    {
        if ($sub !== 'save') return false;
        $avatar = Security::cleanString($post['avatar'] ?? '', 255);
        if ($avatar !== '' && !filter_var($avatar, FILTER_VALIDATE_URL)) {
            redirect(mu_url('profile', ['err' => '头像必须是合法 URL']));
        }
        $gender = (int)($post['gender'] ?? 0);
        if (!in_array($gender, [0,1,2], true)) $gender = 0;
        $bio = Security::cleanString($post['bio'] ?? '', 255);
        Database::execute(
            "UPDATE " . Database::table('multiuser_users') . " SET avatar=?, gender=?, bio=? WHERE id=?",
            [$avatar, $gender, $bio, (int)$user['id']]
        );
        redirect(mu_url('profile', ['ok' => '扩展资料已保存']));
        return true;
    }
}

MuModules::register(new MuProfileExtModule());
