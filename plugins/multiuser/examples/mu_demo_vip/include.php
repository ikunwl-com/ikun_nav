<?php
/**
 * 【示例扩展】会员（VIP）对接 multiuser 用户基座 —— 仅作开发范例
 * ------------------------------------------------------------------
 * 它演示一个对接插件能用到的全部扩展点，且不修改 multiuser / core：
 *   1) mu_after_register        注册后自动送 7 天体验会员（写 user_meta）
 *   2) mu_center_tabs           用户中心加「我的会员」Tab
 *   3) mu_render_page_demo_vip  认领 ?action=demo_vip 整页
 *   4) mu_handle_post_demo_vip_save  认领该页开通/续费 POST
 *   5) mu_center_overview       概览插一张会员卡
 *   6) mu_profile_sections      设置页插一块
 *   7) mu_user_can              参与能力决策（演示“会员才能提交站点”）
 *   8) mu_account_menu          右上角下拉加菜单
 *   9) 后台：表头加列 / 行内显示 / 行操作赠送 / 认领后台动作 / 管理说明卡
 *
 * 启用方式：把整个 mu_demo_vip 文件夹复制到 plugins/ 目录，后台启用。
 */

if (!defined('APP_VERSION')) {
    die('Forbidden');
}

/** 本扩展自己的 meta 键（统一前缀，避免撞名） */
const MU_DEMO_KEY_STATUS = 'demo_vip_status';   // none / trial / active
const MU_DEMO_KEY_EXPIRE = 'demo_vip_expire';   // Y-m-d 到期日

/** 取某用户会员信息（演示封装） */
function mu_demo_info(int $uid): array
{
    if (!class_exists('MultiUser')) {
        return ['status' => 'none', 'expire' => '', 'valid' => false];
    }
    $status = (string)MultiUser::meta($uid, MU_DEMO_KEY_STATUS, 'none');
    $expire = (string)MultiUser::meta($uid, MU_DEMO_KEY_EXPIRE, '');
    $valid  = $status !== 'none' && $expire !== '' && strtotime($expire) >= strtotime(date('Y-m-d'));
    return ['status' => $status, 'expire' => $expire, 'valid' => $valid];
}

// =====================================================================
// 1) 注册成功：送 7 天体验会员
// =====================================================================
Plugin::registerHook('mu_after_register', function ($p) {
    if (!class_exists('MultiUser') || empty($p['user_id'])) return;
    $uid = (int)$p['user_id'];
    MultiUser::setMeta($uid, MU_DEMO_KEY_STATUS, 'trial');
    MultiUser::setMeta($uid, MU_DEMO_KEY_EXPIRE, date('Y-m-d', strtotime('+7 days')));
}, 10);

// =====================================================================
// 2) 用户中心加 Tab
// =====================================================================
Plugin::addFilter('mu_center_tabs', function ($tabs, $ctx) {
    if (!class_exists('MultiUser')) return $tabs;
    $tabs[] = ['key' => 'demo_vip', 'title' => '我的会员', 'url' => MultiUser::url('demo_vip')];
    return $tabs;
}, 20);

// 8) 右上角账户下拉加菜单
Plugin::addFilter('mu_account_menu', function ($items, $ctx) {
    if (!class_exists('MultiUser')) return $items;
    $items[] = ['html' => '<a href="' . MultiUser::url('demo_vip') . '"><i class="ti ti-crown"></i>我的会员</a>'];
    return $items;
}, 20);

// =====================================================================
// 3) 认领前台整页 ?action=demo_vip
// =====================================================================
Plugin::addFilter('mu_render_page_demo_vip', function ($slot, $ctx) {
    if (!class_exists('MultiUser')) return $slot;
    $user = $ctx['user'] ?? null;
    if (!$user) { // 需要登录
        header('Location: ' . MultiUser::url('login', ['redirect' => MultiUser::url('demo_vip')]));
        exit;
    }
    $uid  = (int)$user['id'];
    $info = mu_demo_info($uid);

    $statusText = ['none' => '非会员', 'trial' => '体验会员', 'active' => '正式会员'];
    ob_start();
    ?>
    <div class="mu-card">
      <h2><i class="ti ti-crown" style="color:#f59e0b"></i> 我的会员（示例扩展）</h2>
      <p class="mu-sub">本页由 mu_demo_vip 扩展通过 mu_render_page_demo_vip 插槽渲染，基座不感知其存在</p>
      <p>当前状态：<strong><?= Security::e($statusText[$info['status']] ?? $info['status']) ?></strong>
         ；到期日：<strong><?= Security::e($info['expire'] ?: '—') ?></strong>
         ；是否有效：<strong><?= $info['valid'] ? '是' : '否' ?></strong></p>

      <form method="POST" action="<?= MultiUser::url('demo_vip_save') ?>" style="margin-top:12px">
        <?= Security::csrfField() ?>
        <button type="submit" class="mu-btn mu-btn-sm">续费 30 天（演示，不产生支付）</button>
      </form>
    </div>
    <?php
    $slot['handled'] = true;
    $slot['title']   = '我的会员';
    $slot['html']    = ob_get_clean();
    return $slot;
}, 10);

// =====================================================================
// 4) 认领该页 POST：mu_handle_post_demo_vip_save
// =====================================================================
Plugin::addFilter('mu_handle_post_demo_vip_save', function ($result, $ctx) {
    if (!class_exists('MultiUser')) return $result;
    if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        header('Location: ' . MultiUser::url('demo_vip'));
        exit;
    }
    $user = $ctx['user'] ?? null;
    if ($user) {
        $uid  = (int)$user['id'];
        $info = mu_demo_info($uid);
        // 未到期则在原到期日基础上续，否则从今天起算
        $base = $info['valid'] ? $info['expire'] : date('Y-m-d');
        MultiUser::setMeta($uid, MU_DEMO_KEY_STATUS, 'active');
        MultiUser::setMeta($uid, MU_DEMO_KEY_EXPIRE, date('Y-m-d', strtotime($base . ' +30 days')));
    }
    header('Location: ' . MultiUser::url('demo_vip'));
    exit;
}, 10);

// =====================================================================
// 5) 概览页插一张会员卡
// =====================================================================
Plugin::registerHook('mu_center_overview', function ($ctx) {
    if (!class_exists('MultiUser') || empty($ctx['user'])) return;
    $info = mu_demo_info((int)$ctx['user']['id']);
    ?>
    <div class="mu-stat" style="border-left:3px solid #f59e0b">
      <div class="n" style="color:#f59e0b"><?= $info['valid'] ? '会员有效' : '非会员' ?></div>
      <div class="l">示例扩展 · 到期 <?= Security::e($info['expire'] ?: '—') ?></div>
    </div>
    <?php
}, 10);

// 6) 设置页插一块
Plugin::registerHook('mu_profile_sections', function ($ctx) {
    if (!class_exists('MultiUser') || empty($ctx['user'])) return;
    ?>
    <div class="mu-card" style="max-width:560px">
      <h2>会员（示例扩展区块）</h2>
      <p class="mu-sub">由 mu_profile_sections 插槽输出</p>
      <a class="mu-btn mu-btn-sm" href="<?= MultiUser::url('demo_vip') ?>" style="text-decoration:none">查看我的会员</a>
    </div>
    <?php
}, 10);

// =====================================================================
// 7) 能力层：演示“会员才能提交站点”（默认不拦，仅当本扩展开关打开时拦截）
//    真实业务里把下面条件换成你的判定即可
// =====================================================================
Plugin::addFilter('mu_user_can', function ($decision, $ctx) {
    if (!class_exists('MultiUser')) return $decision;
    if (($ctx['cap'] ?? '') === 'site.submit') {
        // 仅做演示：读取用户自己的开关 meta demo_require_vip=1 时才要求会员
        $require = MultiUser::meta($ctx['uid'], 'demo_require_vip', '0') === '1';
        if ($require && !mu_demo_info((int)$ctx['uid'])['valid']) {
            return ['allow' => false, 'reason' => '开通会员后才能提交站点（示例规则）'];
        }
    }
    return $decision;
}, 20);

// =====================================================================
// 9) 后台扩展：用户列表加“会员”列
// =====================================================================
Plugin::registerHook('mu_admin_user_table_head', function () {
    echo '<th>会员(示例)</th>';
}, 10);
Plugin::registerHook('mu_admin_user_table_row', function ($ctx) {
    if (!class_exists('MultiUser') || empty($ctx['user'])) return;
    $info = mu_demo_info((int)$ctx['user']['id']);
    echo '<td>' . ($info['valid'] ? Security::e($info['expire']) : '<span style="color:#bbb">—</span>') . '</td>';
}, 10);

// 行操作：给该用户赠送 30 天
Plugin::registerHook('mu_admin_user_row_actions', function ($ctx) {
    if (!class_exists('MultiUser') || empty($ctx['user'])) return;
    $u = $ctx['user'];
    ?>
    <form method="POST" action="/admin/plugin.php?p=multiuser" style="display:inline">
        <?= Security::csrfField() ?>
        <input type="hidden" name="action" value="demo_vip_grant">
        <input type="hidden" name="uid" value="<?= (int)$u['id'] ?>">
        <button type="submit" class="btn" title="示例：赠送30天会员">送会员</button>
    </form>
    <?php
}, 10);

// 认领后台动作 mu_admin_action_demo_vip_grant
Plugin::addFilter('mu_admin_action_demo_vip_grant', function ($result, $ctx) {
    if (!class_exists('MultiUser')) return $result;
    if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        return $result;
    }
    $uid = (int)($_POST['uid'] ?? 0);
    if ($uid > 0) {
        $info = mu_demo_info($uid);
        $base = $info['valid'] ? $info['expire'] : date('Y-m-d');
        MultiUser::setMeta($uid, MU_DEMO_KEY_STATUS, 'active');
        MultiUser::setMeta($uid, MU_DEMO_KEY_EXPIRE, date('Y-m-d', strtotime($base . ' +30 days')));
        header('Location: /admin/plugin.php?p=multiuser&ok=' . urlencode('已赠送 30 天会员（示例）'));
        exit;
    }
    return $result;
}, 10);

// 后台顶部加一张说明卡
Plugin::registerHook('mu_admin_sections', function ($ctx) {
    ?>
    <div class="card" style="margin-bottom:16px">
      <div style="padding:14px 20px;color:#888;font-size:13px">
        <i class="ti ti-info-circle"></i>
        当前已加载示例扩展 <strong>mu_demo_vip</strong>：用户列表“会员”列、行内“送会员”按钮均由其通过后台插槽输出。
      </div>
    </div>
    <?php
}, 10);
