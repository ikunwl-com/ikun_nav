<?php
/**
 * 多用户系统插件 - 后台管理页（Tab 切换卡 + 用户管理一体化）
 * 由 /admin/plugin.php?p=multiuser 分发加载；外层已完成管理员登录校验、
 * adminHeader()/adminFooter() 布局输出与 CSRF Session 初始化，本文件只输出内容。
 *
 * 页面结构（Tab，URL ?tab=xxx 记忆当前页）：
 *   概览          统计 + 前台入口 + 服务状态速览
 *   基础设置      注册/限流/验证码通道/站点归属/模块开关（开关列表由模块注册表驱动）
 *   用户管理      搜索 / 列表 / 启禁用 / 重置密码 / 删除 + 会员身份列与行内授予
 *   会员等级       （vip 模块）等级定价 / 购买方式
 *   会员权限       （vip 模块）权限矩阵 + 认领计费
 *   会员积分       （points 模块）积分规则与手动调整
 *   积分等级       （level 模块）Lv1-Lv9 称号 / 门槛 / 徽章
 *   虚拟币调整     （wallet 模块）
 *   认领审核       （site_manage 模块）
 *   实名审核       （verify 模块）
 *   短信服务       （sms 模块）
 *   实名认证       （realname 模块）
 *   支付设置       （pay 模块）
 *   充值订单       （pay 模块）
 *   扩展插件       （mu_admin_sections 钩子，外部插件输出；无内容时隐藏）
 */

if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Forbidden');
}

// 兜底加载模型与辅助函数（引导阶段通常已由 Plugin::init 加载）
require_once __DIR__ . '/include.php';

$selfUrl   = '/admin/plugin.php?p=multiuser';
$muModel   = new MultiUserModel();

// ========== POST：统一按 action 分发 ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        redirect($selfUrl . '&err=' . urlencode('CSRF 校验失败'));
    }
    $action = $_POST['action'] ?? '';
    $kw     = Security::cleanString($_POST['kw'] ?? ($_GET['kw'] ?? ''), 50);
    $page   = max(1, (int)($_POST['page'] ?? 1));
    $back   = $selfUrl . '&kw=' . urlencode($kw) . '&page=' . $page;

    try {
        switch ($action) {

            case 'save_settings':
                Plugin::setConfig('multiuser', 'enable_register',  isset($_POST['enable_register'])  ? '1' : '0');
                Plugin::setConfig('multiuser', 'require_email',    isset($_POST['require_email'])    ? '1' : '0');
                Plugin::setConfig('multiuser', 'user_delete_site', isset($_POST['user_delete_site']) ? '1' : '0');
                Plugin::setConfig('multiuser', 'bind_submit',      isset($_POST['bind_submit'])      ? '1' : '0');
                Plugin::setConfig('multiuser', 'register_limit', (string)max(1, (int)($_POST['register_limit'] ?? 5)));
                Plugin::setConfig('multiuser', 'login_limit',    (string)max(1, (int)($_POST['login_limit'] ?? 10)));
                Plugin::setConfig('multiuser', 'fail_lock',      (string)max(3, (int)($_POST['fail_lock'] ?? 5)));
                // 自带模块开关：遍历模块注册表（含已停用的），与页面上渲染的开关一一对应
                if (class_exists('MuModules')) {
                    foreach (MuModules::declared() as $muModKey => $muModObj) {
                        Plugin::setConfig('multiuser', 'mod_' . $muModKey, isset($_POST['mod_' . $muModKey]) ? '1' : '0');
                    }
                }
                // 验证码通道：auto（邮箱走 notify 插件 SMTP）/ dev（页面回显测试）
                Plugin::setConfig('multiuser', 'code_channel', ($_POST['code_channel'] ?? 'auto') === 'dev' ? 'dev' : 'auto');
                // 前台账户入口：是否自动注入 + 悬浮方位
                Plugin::setConfig('multiuser', 'auto_widget', isset($_POST['auto_widget']) ? '1' : '0');
                $pos = in_array($_POST['widget_pos'] ?? 'tr', ['tr','tl','br','bl'], true) ? $_POST['widget_pos'] : 'tr';
                Plugin::setConfig('multiuser', 'widget_pos', $pos);
                Logger::log('admin_setting', '修改多用户插件设置 admin=' . ($_SESSION['admin_username'] ?? '?') . ' IP=' . Security::getClientIP());
                redirect($selfUrl . '&tab=basic&ok=' . urlencode('设置已保存'));
                // no break

            case 'toggle':
                $uid = (int)($_POST['uid'] ?? 0);
                $to  = (int)($_POST['to'] ?? 1) === 1 ? 1 : 0;
                $muModel->setStatus($uid, $to);
                Logger::log('multiuser', "[后台" . ($to ? '启用' : '禁用') . "用户] ID={$uid} admin=" . ($_SESSION['admin_username'] ?? '?'));
                redirect($back . '&tab=users&ok=' . urlencode($to ? '已启用' : '已禁用'));
                // no break

            case 'reset_password':
                $uid = (int)($_POST['uid'] ?? 0);
                $newPw = (string)($_POST['new_password'] ?? '');
                $r = $muModel->adminResetPassword($uid, $newPw);
                redirect($back . '&tab=users&' . ($r['ok'] ? 'ok' : 'err') . '=' . urlencode($r['msg']));
                // no break

            case 'delete':
                $uid = (int)($_POST['uid'] ?? 0);
                if ($uid <= 0) redirect($back . '&tab=users&err=' . urlencode('参数错误'));
                $muModel->deleteUser($uid);
                redirect($back . '&tab=users&ok=' . urlencode('用户已删除，其名下站点已变为无主（未删除站点）'));
                // no break

            default:
                // —— 1) 自带功能模块后台动作：遍历认领（模块自行判断 action 名，命中一般已 redirect） ——
                if (class_exists('MuModules')) {
                    foreach (MuModules::all() as $muModule) {
                        if ($muModule->adminPost($action, $_POST)) {
                            redirect($back); // 兜底回到列表
                        }
                    }
                }
                // —— 2) 外部对接插件后台动作认领：过滤器 mu_admin_action_{action}（如会员/订单审核） ——
                $extAdmin = Plugin::filter('mu_admin_action_' . $action, ['handled' => false], [[
                    'post' => $_POST, 'kw' => $kw, 'page' => $page,
                ]]);
                if (!empty($extAdmin['handled'])) {
                    redirect($back); // 扩展一般已自行 redirect，这里兜底回到列表
                }
                redirect($selfUrl . '&err=' . urlencode('未知操作'));
        }
    } catch (Throwable $e) {
        Logger::log('plugin_error', 'multiuser 后台操作失败: ' . $e->getMessage());
        redirect($back . '&err=' . urlencode('操作失败：' . $e->getMessage()));
    }
}

// =====================================================================
//                          GET：数据准备
// =====================================================================
$msg = '';
$msgType = 'success';
if (isset($_GET['ok'])) {
    $msg = Security::cleanString($_GET['ok'], 200);
} elseif (isset($_GET['err'])) {
    $msg = Security::cleanString($_GET['err'], 200);
    $msgType = 'error';
}

$kw      = Security::cleanString($_GET['kw'] ?? '', 50);
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;
$users   = $muModel->listUsers($page, $perPage, $kw);
$total   = $muModel->countUsers($kw);
$totalPages = (int)ceil($total / $perPage);
$stats   = $muModel->stats();

// 设置值
$cfg = [
    'enable_register'  => mu_config('enable_register', '1'),
    'require_email'    => mu_config('require_email', '0'),
    'user_delete_site' => mu_config('user_delete_site', '1'),
    'bind_submit'      => mu_config('bind_submit', '1'),
    'register_limit'   => mu_config('register_limit', '5'),
    'login_limit'      => mu_config('login_limit', '10'),
    'fail_lock'        => mu_config('fail_lock', '5'),
];

// ===== Tab 集合：固定三 Tab + 模块 Tab（每个设置一块）+ 扩展 Tab =====
$muTabs = [
    ['key' => 'overview', 'title' => '概览'],
    ['key' => 'basic',    'title' => '基础设置'],
    ['key' => 'users',    'title' => '用户管理'],
];
$muModuleTabData = []; // [key => html]，待校验激活 Tab 后再拼 pane
if (class_exists('MuModules')) {
    foreach (MuModules::all() as $muModule) {
        foreach ($muModule->adminTabs() as $muTab) {
            $muTabs[] = ['key' => $muTab['key'], 'title' => $muTab['title']];
            $muModuleTabData[$muTab['key']] = $muTab['html'];
        }
    }
}

// 扩展插件输出（mu_admin_sections 钩子）：有内容才加 Tab
$muExtHtml = '';
if (Plugin::hasHook('mu_admin_sections')) {
    ob_start();
    Plugin::hook('mu_admin_sections', [['kw' => $kw]]);
    $muExtHtml = (string)ob_get_clean();
    if (trim($muExtHtml) !== '') {
        $muTabs[] = ['key' => 'ext', 'title' => '扩展插件'];
    } else {
        $muExtHtml = '';
    }
}

// 当前激活 Tab（URL ?tab=；无效值回退概览）
$muValidTabs = [];
foreach ($muTabs as $muTab) {
    $muValidTabs[$muTab['key']] = 1;
}
$muActiveTab = Security::cleanString($_GET['tab'] ?? 'overview', 30);
if (!isset($muValidTabs[$muActiveTab])) {
    $muActiveTab = 'overview';
}

// 拼装模块与扩展 Tab 面板（含激活态）
$muModulePanes = '';
foreach ($muModuleTabData as $muTabKey => $muTabHtml) {
    $muModulePanes .= '<div class="mu-ad-pane' . ($muTabKey === $muActiveTab ? ' active' : '') . '" id="pane-'
        . Security::eAttr($muTabKey) . '">' . $muTabHtml . '</div>';
}

if ($msg) { adminAlert($msg, $msgType); }
?>

<style>
.mu-ad-tabs{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:18px;background:#fff;border:1px solid #e5e7eb;
  border-radius:14px;padding:8px;box-shadow:0 2px 10px rgba(0,0,0,.03);position:sticky;top:0;z-index:50}
.mu-ad-tab{display:inline-block;padding:8px 16px;border-radius:9px;color:#555;text-decoration:none;font-size:14px;cursor:pointer;
  border:0;background:transparent;font-weight:500;transition:all .15s}
.mu-ad-tab:hover{color:#667eea;background:#f6f7fb}
.mu-ad-tab.active{background:linear-gradient(135deg,#667eea,#764ba2);color:#fff}
.mu-ad-pane{display:none}
.mu-ad-pane.active{display:block}
.mu-ad-sec{font-weight:600;margin:18px 0 12px;padding-left:10px;border-left:3px solid #667eea}
</style>

<!-- ======================= Tab 导航 ======================= -->
<!-- 用真实链接（而非前端 JS 切换）：点击即向服务器发起请求，
     各 Tab 内容由服务端重新查询渲染，切过去就是最新数据，无需手动刷新；
     同时天然支持中键新窗口打开、浏览器前进/后退。 -->
<div class="mu-ad-tabs" id="muAdTabs">
  <?php
  // 切换 Tab 时保留搜索条件与分页，但清掉一次性的 ok/err 提示，避免切卡后旧提示重复出现
  $muKeepQ = [];
  foreach (['kw', 'page'] as $muKq) {
      if (isset($_GET[$muKq]) && (string)$_GET[$muKq] !== '') {
          $muKeepQ[$muKq] = (string)$_GET[$muKq];
      }
  }
  foreach ($muTabs as $muTab):
      $muHref = $selfUrl . '&tab=' . rawurlencode($muTab['key'])
              . ($muKeepQ ? '&' . http_build_query($muKeepQ) : '');
  ?>
    <a class="mu-ad-tab<?= $muTab['key'] === $muActiveTab ? ' active' : '' ?>"
       href="<?= Security::eAttr($muHref) ?>"><?= Security::e($muTab['title']) ?></a>
  <?php endforeach; ?>
</div>

<!-- ======================= 概览 ======================= -->
<div class="mu-ad-pane<?= $muActiveTab === 'overview' ? ' active' : '' ?>" id="pane-overview">
  <div class="card" style="margin-bottom:16px">
    <div style="padding:18px 20px;display:flex;gap:28px;flex-wrap:wrap">
      <div><div style="font-size:24px;font-weight:700;color:#667eea"><?= (int)$stats['total'] ?></div><div style="color:#999;font-size:13px">注册用户</div></div>
      <div><div style="font-size:24px;font-weight:700;color:#059669"><?= (int)$stats['active'] ?></div><div style="color:#999;font-size:13px">正常</div></div>
      <div><div style="font-size:24px;font-weight:700;color:#ef4444"><?= (int)$stats['disabled'] ?></div><div style="color:#999;font-size:13px">已禁用</div></div>
      <div><div style="font-size:24px;font-weight:700;color:#d97706"><?= (int)$stats['today'] ?></div><div style="color:#999;font-size:13px">今日新增</div></div>
      <div style="margin-left:auto;align-self:center;color:#888;font-size:13px;line-height:1.9">
        前台入口：<code>/plugins/multiuser/public/index.php</code><br>
        支付回调：<code>/plugins/multiuser/public/pay.php</code><br>
        用户表：<code><?= Security::e(Database::table('multiuser_users')) ?></code>
      </div>
    </div>
  </div>

  <div class="card" style="margin-bottom:16px">
    <div class="card-header"><span class="card-title">前台页面链接</span></div>
    <div style="padding:14px 20px">
      <?php
      // 当前 URL 模式：dynamic / rewrite / index
      $muUrlMode = 'dynamic';
      $muModeName = '动态模式';
      if (class_exists('Rewrite')) {
          $muUrlMode = Rewrite::getConfig()['mode'] ?? 'dynamic';
          $muModeName = ['dynamic' => '动态模式', 'rewrite' => '伪静态模式', 'index' => 'index.php 模式'][$muUrlMode] ?? $muUrlMode;
      }
      // 页面清单：基座固定页 + 用户主页示例 + 各启用模块主页
      $muLinkRows = [
          ['用户登录页', 'login', []],
          ['用户注册页', 'register', []],
          ['个人中心',   'center', []],
          ['账号设置',   'profile', []],
          ['用户主页',   'user_home', ['id' => 1]],
      ];
      if (class_exists('MuModules')) {
          foreach (MuModules::all() as $muLinkMod) {
              $muLinkRows[] = [$muLinkMod->title . '（' . $muLinkMod->key . '）', $muLinkMod->key, []];
          }
      }
      ?>
      <div style="color:#888;font-size:13px;margin-bottom:10px">
        当前 URL 模式：<strong style="color:#667eea"><?= Security::e($muModeName) ?></strong>
        <?php if ($muUrlMode !== 'dynamic'): ?>
          · 已启用伪静态，每行同时列出<strong>当前访问链接</strong>与<strong>原始入口</strong>（原始入口永久有效，可随时访问）
        <?php else: ?>
          · 动态模式下当前链接即原始形式；在「伪静态设置」插件中切换模式后此处会显示美化链接
        <?php endif; ?>
      </div>
      <div style="overflow-x:auto">
        <table style="width:100%;border-collapse:collapse;font-size:13px">
          <thead><tr style="background:#fafafa">
            <th style="width:140px;padding:9px 10px;text-align:left;color:#888;font-weight:500;border-bottom:1px solid #eee">页面</th>
            <th style="padding:9px 10px;text-align:left;color:#888;font-weight:500;border-bottom:1px solid #eee">当前访问链接<?= $muUrlMode !== 'dynamic' ? '（伪静态）' : '' ?></th>
            <th style="width:34%;padding:9px 10px;text-align:left;color:#888;font-weight:500;border-bottom:1px solid #eee">原始入口</th>
          </tr></thead>
          <tbody>
          <?php foreach ($muLinkRows as [$muLinkTitle, $muLinkKey, $muLinkParams]): ?>
            <?php
            $muLinkCurrent = function_exists('mu_url') ? mu_url($muLinkKey, $muLinkParams) : '';
            $muLinkOrigin  = MU_ENTRY_URL . '?action=' . $muLinkKey;
            if (!empty($muLinkParams)) {
                $muLinkOrigin .= '&' . http_build_query($muLinkParams);
            }
            $muLinkSame = $muLinkCurrent === $muLinkOrigin;
            ?>
            <tr>
              <td style="white-space:nowrap;padding:9px 10px;border-bottom:1px solid #f3f4f6"><?= Security::e($muLinkTitle) ?></td>
              <td style="padding:9px 10px;border-bottom:1px solid #f3f4f6">
                <a href="<?= Security::eAttr($muLinkCurrent) ?>" target="_blank" style="color:#667eea;font-family:monospace;font-size:12px;word-break:break-all"><?= Security::e($muLinkCurrent) ?></a>
              </td>
              <td style="padding:9px 10px;border-bottom:1px solid #f3f4f6">
                <?php if ($muLinkSame): ?>
                  <span style="color:#bbb;font-size:12px">— 与左侧一致</span>
                <?php else: ?>
                  <a href="<?= Security::eAttr($muLinkOrigin) ?>" target="_blank" style="color:#999;font-family:monospace;font-size:12px;word-break:break-all"><?= Security::e($muLinkOrigin) ?></a>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div style="color:#aaa;font-size:12px;margin-top:8px">用户主页链接中的 ID 仅为示例（id=1），替换为任意用户 ID 即可访问其主页；各模块页面的子功能链接由页面内生成。</div>
    </div>
  </div>

  <div class="card">
    <div class="card-header"><span class="card-title">服务状态速览</span></div>
    <div style="padding:16px 20px;display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:12px;font-size:14px">
      <?php
      $muStatusRows = [];
      $muStatusRows[] = Plugin::isEnabled('notify')
          ? ['邮箱验证码', '✓ notify 插件已启用（SMTP 发信）', '#059669']
          : ['邮箱验证码', '未启用 notify 邮箱插件（页面回显验证码）', '#d97706'];
      if (class_exists('MuSms')) {
          if (MuSms::provider() === 'none') {
              $muStatusRows[] = ['手机短信', '未配置（「短信服务」Tab 选服务商填 key）', '#d97706'];
          } elseif (MuSms::ready()) {
              $muStatusRows[] = ['手机短信', '✓ 已配置（' . (MuSms::provider() === 'tencent' ? '腾讯云' : '阿里云') . '）', '#059669'];
          } else {
              $muStatusRows[] = ['手机短信', '✗ 已选服务商但配置不全：' . MuSms::missingText(), '#ef4444'];
          }
      }
      if (class_exists('MuRealname')) {
          $muStatusRows[] = MuRealname::enabled()
              ? ['实名认证', '✓ 自动核验已启用（阿里云市场）', '#059669']
              : ['实名认证', '人工审核模式（可在「实名认证」Tab 开启自动核验）', '#d97706'];
      }
      if (class_exists('MuPay')) {
          if (MuPay::provider() === 'none') {
              $muStatusRows[] = ['支付充值', '未启用（「支付设置」Tab 选渠道填 key）', '#d97706'];
          } elseif (MuPay::ready()) {
              $payNames = ['alipay' => '支付宝官方', 'epay' => '易支付'];
              $muStatusRows[] = ['支付充值', '✓ ' . ($payNames[MuPay::provider()] ?? MuPay::provider()) . ' 已配置', '#059669'];
          } else {
              $muStatusRows[] = ['支付充值', '✗ 已选渠道但配置不全：' . MuPay::missingText(), '#ef4444'];
          }
      }
      foreach ($muStatusRows as [$muSrLabel, $muSrText, $muSrColor]):
      ?>
      <div style="display:flex;gap:10px;align-items:flex-start;padding:10px 12px;background:#fafbfd;border-radius:10px">
        <span style="font-weight:600;min-width:64px;flex-shrink:0"><?= Security::e($muSrLabel) ?></span>
        <span style="color:<?= $muSrColor ?>;font-size:13px;line-height:1.6"><?= Security::e($muSrText) ?></span>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<!-- ======================= 基础设置 ======================= -->
<div class="mu-ad-pane<?= $muActiveTab === 'basic' ? ' active' : '' ?>" id="pane-basic">
  <div class="card">
    <div class="card-header"><span class="card-title">基础设置</span></div>
    <div style="padding:20px">
      <form method="POST" action="<?= $selfUrl ?>">
        <?= Security::csrfField() ?>
        <input type="hidden" name="action" value="save_settings">

        <div class="mu-ad-sec" style="margin-top:0">前台账户入口（登录 / 注册按钮显示方式）</div>
        <label style="display:flex;align-items:center;gap:8px;margin-bottom:12px">
          <input type="checkbox" name="auto_widget" value="1" <?= mu_config('auto_widget','0') === '1' ? 'checked' : '' ?>>
          自动注入账户入口（关闭后前台不自动显示，由你的主题在指定位置放置）
        </label>
        <div style="display:flex;gap:20px;flex-wrap:wrap;margin:0 0 12px">
          <div class="form-group" style="margin:0">
            <label>自动注入时悬浮位置</label>
            <?php $wp = mu_config('widget_pos', 'tr'); ?>
            <select class="form-input" name="widget_pos" style="width:220px">
              <option value="tr" <?= $wp==='tr'?'selected':'' ?>>右上角</option>
              <option value="tl" <?= $wp==='tl'?'selected':'' ?>>左上角</option>
              <option value="br" <?= $wp==='br'?'selected':'' ?>>右下角</option>
              <option value="bl" <?= $wp==='bl'?'selected':'' ?>>左下角</option>
            </select>
          </div>
        </div>
        <div style="background:#f8f9fc;border:1px solid #e6e8f0;border-radius:10px;padding:12px 14px;margin-bottom:18px;font-size:13px;color:#555;line-height:1.9">
          <?php if (mu_config('auto_widget','0') === '1'): ?>
            <strong>当前＝自动注入：</strong>前台每个页面会在所选角落悬浮显示「登录/注册」（或已登录用户头像下拉）。<br>
            若想把它放进主题导航栏（而不是悬浮），取消上方勾选，按下面代码在主题里手动放置即可。
          <?php else: ?>
            <strong>当前＝不自动注入：</strong>前台不会自动出现登录/注册按钮。<br>
            在你的主题模板（例如 <code>templates/default/header.php</code> 导航栏想放按钮的位置）插入这一行，即可显示账户入口：
            <div style="margin:8px 0;background:#fff;border:1px solid #e6e8f0;border-radius:8px;padding:10px;font-family:Consolas,monospace;white-space:pre-wrap">&lt;?php if (function_exists('mu_account_widget')) mu_account_widget(); ?&gt;</div>
            它会按登录状态自动输出「登录/注册」或用户头像下拉菜单；要固定悬浮到四角时再回来开启上方自动注入。
          <?php endif; ?>
        </div>

        <div class="mu-ad-sec">注册与登录</div>
        <label style="display:flex;align-items:center;gap:8px;margin-bottom:12px">
          <input type="checkbox" name="enable_register" value="1" <?= $cfg['enable_register'] === '1' ? 'checked' : '' ?>>
          开放前台注册（关闭后注册页仅提示“注册已关闭”，已注册用户仍可登录）
        </label>
        <label style="display:flex;align-items:center;gap:8px;margin-bottom:12px">
          <input type="checkbox" name="require_email" value="1" <?= $cfg['require_email'] === '1' ? 'checked' : '' ?>>
          注册时必填邮箱
        </label>
        <div style="display:flex;gap:20px;flex-wrap:wrap;margin:16px 0">
          <div class="form-group" style="margin:0">
            <label>同一 IP 每小时最多注册数</label>
            <input type="number" class="form-input" name="register_limit" value="<?= (int)$cfg['register_limit'] ?>" min="1" max="100" style="width:160px">
          </div>
          <div class="form-group" style="margin:0">
            <label>同一 IP 每 10 分钟最多登录尝试</label>
            <input type="number" class="form-input" name="login_limit" value="<?= (int)$cfg['login_limit'] ?>" min="1" max="100" style="width:160px">
          </div>
          <div class="form-group" style="margin:0">
            <label>连续登录失败 N 次锁定 15 分钟</label>
            <input type="number" class="form-input" name="fail_lock" value="<?= (int)$cfg['fail_lock'] ?>" min="3" max="20" style="width:160px">
          </div>
          <div class="form-group" style="margin:0">
            <label>验证码发送通道</label>
            <select class="form-input" name="code_channel" style="width:260px">
              <option value="auto" <?= mu_config('code_channel','auto')!=='dev'?'selected':'' ?>>自动：邮箱走 notify 插件 SMTP（推荐）</option>
              <option value="dev" <?= mu_config('code_channel','auto')==='dev'?'selected':'' ?>>测试模式（页面直接回显验证码）</option>
            </select>
            <div style="color:#999;font-size:12px;margin-top:4px;max-width:280px">
              <?php if (Plugin::isEnabled('notify')): ?>
                已检测到 <strong>notify 邮箱插件</strong>启用，邮箱验证码将经其配置的 SMTP 发送
              <?php else: ?>
                尚未启用 notify 邮箱插件：auto 模式会临时在页面回显验证码；启用并在 notify 配置好 SMTP 后即真实发信
              <?php endif; ?>；手机短信在「短信服务」Tab 选择服务商并填 key
            </div>
          </div>
        </div>

        <div class="mu-ad-sec">站点归属</div>
        <label style="display:flex;align-items:center;gap:8px;margin-bottom:12px">
          <input type="checkbox" name="bind_submit" value="1" <?= $cfg['bind_submit'] === '1' ? 'checked' : '' ?>>
          自动归属：登录用户在前台提交的站点自动记到其名下（个人中心可见/可管理）
        </label>
        <label style="display:flex;align-items:center;gap:8px;margin-bottom:12px">
          <input type="checkbox" name="user_delete_site" value="1" <?= $cfg['user_delete_site'] === '1' ? 'checked' : '' ?>>
          允许用户在个人中心删除自己提交的站点（关闭则只能查看）
        </label>

        <div class="mu-ad-sec">功能模块开关（取消勾选即停用该模块，前台菜单与页面同步隐藏）</div>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:8px">
          <?php
          // 开关列表由模块注册表驱动（MuModules::declared() 含已停用的模块，名字各自用 $adminSwitch 声明）：
          // 后台不再维护硬编码清单，新增模块自动出现；关掉的模块也仍在列表里，随时能开回来。
          if (class_exists('MuModules')):
            foreach (MuModules::declared() as $mk => $muMod): ?>
            <label style="display:flex;align-items:center;gap:8px;font-weight:400">
              <input type="checkbox" name="mod_<?= Security::eAttr($mk) ?>" value="1" <?= mu_config('mod_'.$mk,'1')==='1'?'checked':'' ?>>
              <?= Security::e($muMod->switchLabel()) ?>
            </label>
          <?php endforeach;
          endif; ?>
        </div>

        <div class="text-right" style="margin-top:18px">
          <button type="submit" class="btn btn-primary">保存设置</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php
// ======================= 模块 Tab（每个设置一块） =======================
echo $muModulePanes;

// ======================= 扩展插件 =======================
if ($muExtHtml !== '') {
    echo '<div class="mu-ad-pane' . ($muActiveTab === 'ext' ? ' active' : '') . '" id="pane-ext">' . $muExtHtml . '</div>';
}
?>

<!-- ======================= 用户管理 ======================= -->
<div class="mu-ad-pane<?= $muActiveTab === 'users' ? ' active' : '' ?>" id="pane-users">
  <div class="card">
    <div class="card-header">
      <span class="card-title">用户列表（共 <?= (int)$total ?> 人）</span>
    </div>
    <div style="padding:16px 20px">
      <form method="GET" action="/admin/plugin.php" style="display:flex;gap:8px;margin-bottom:14px">
        <input type="hidden" name="p" value="multiuser">
        <input type="hidden" name="tab" value="users">
        <input type="text" class="form-input" name="kw" value="<?= Security::eAttr($kw) ?>" placeholder="搜索用户名 / 昵称 / 邮箱" style="max-width:280px">
        <button type="submit" class="btn">搜索</button>
        <?php if ($kw !== ''): ?>
        <a class="btn" href="<?= $selfUrl ?>&tab=users">清空</a>
        <?php endif; ?>
      </form>

      <div style="overflow-x:auto">
      <table class="data-table" style="width:100%">
        <thead>
          <tr>
            <th>ID</th><th>用户名</th><th>昵称</th><th>邮箱</th><th>状态</th>
            <th>站点数</th><th>注册时间</th><th>最近登录</th>
            <?php Plugin::hook('mu_admin_user_table_head'); /* 扩展追加 <th>，如会员等级/认证状态 */ ?>
            <th style="width:230px">操作</th>
          </tr>
        </thead>
        <tbody>
        <?php if (empty($users)): ?>
          <tr><td colspan="9" style="text-align:center;color:#aaa;padding:30px">暂无用户</td></tr>
        <?php else: foreach ($users as $u):
          $isNormal = (int)$u['status'] === 1;
        ?>
          <tr>
            <td><?= (int)$u['id'] ?></td>
            <td><strong><?= Security::e($u['username']) ?></strong></td>
            <td><?= Security::e($u['nickname']) ?></td>
            <td><?= Security::e($u['email'] ?: '-') ?></td>
            <td>
              <?php if ($isNormal): ?>
                <span style="color:#059669">● 正常</span>
              <?php else: ?>
                <span style="color:#ef4444">● 禁用</span>
              <?php endif; ?>
            </td>
            <td><?= (int)($u['site_count'] ?? 0) ?></td>
            <td style="white-space:nowrap"><?= Security::e(date('Y-m-d H:i', strtotime($u['created_at']))) ?></td>
            <td style="white-space:nowrap">
              <?= !empty($u['last_login_at']) ? Security::e(date('Y-m-d H:i', strtotime($u['last_login_at']))) : '<span style="color:#bbb">从未</span>' ?>
            </td>
            <?php Plugin::hook('mu_admin_user_table_row', [['user' => $u]]); /* 扩展追加与表头对应的 <td> */ ?>
            <td style="white-space:nowrap">
              <!-- 启用/禁用 -->
              <form method="POST" action="<?= $selfUrl ?>&tab=users" style="display:inline">
                <?= Security::csrfField() ?>
                <input type="hidden" name="action" value="toggle">
                <input type="hidden" name="uid" value="<?= (int)$u['id'] ?>">
                <input type="hidden" name="to" value="<?= $isNormal ? '0' : '1' ?>">
                <input type="hidden" name="kw" value="<?= Security::eAttr($kw) ?>">
                <input type="hidden" name="page" value="<?= $page ?>">
                <button type="submit" class="btn"><?= $isNormal ? '禁用' : '启用' ?></button>
              </form>

              <!-- 重置密码 -->
              <form method="POST" action="<?= $selfUrl ?>&tab=users" style="display:inline"
                    onsubmit="var p=prompt('请为用户「<?= Security::eAttr($u['username']) ?>」设置新密码（至少8位，含字母和数字）：'); if(!p) return false; this.new_password.value=p; return true;">
                <?= Security::csrfField() ?>
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" name="uid" value="<?= (int)$u['id'] ?>">
                <input type="hidden" name="new_password" value="">
                <input type="hidden" name="kw" value="<?= Security::eAttr($kw) ?>">
                <input type="hidden" name="page" value="<?= $page ?>">
                <button type="submit" class="btn">重置密码</button>
              </form>

              <!-- 删除 -->
              <form method="POST" action="<?= $selfUrl ?>&tab=users" style="display:inline"
                    onsubmit="return confirm('确定删除用户「<?= Security::eAttr($u['username']) ?>」？\n该用户名下站点不会被删除，只会变为无主数据。');">
                <?= Security::csrfField() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="uid" value="<?= (int)$u['id'] ?>">
                <input type="hidden" name="kw" value="<?= Security::eAttr($kw) ?>">
                <input type="hidden" name="page" value="<?= $page ?>">
                <button type="submit" class="btn btn-danger" style="background:#ef4444;color:#fff;border-color:#ef4444">删除</button>
              </form>
              <?php Plugin::hook('mu_admin_user_row_actions', [['user' => $u]]); /* 扩展追加行内操作按钮 */ ?>
            </td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
      </div>
      <?php
      // 简单分页
      if ($totalPages > 1):
          $muPager = '<div class="text-right" style="margin-top:12px">';
          $muBase = $selfUrl . '&tab=users&kw=' . urlencode($kw);
          if ($page > 1) {
              $muPager .= '<a class="btn" href="' . $muBase . '&page=' . ($page - 1) . '">上一页</a> ';
          }
          $muPager .= '<span style="color:#888;margin:0 8px">第 ' . $page . ' / ' . $totalPages . ' 页</span>';
          if ($page < $totalPages) {
              $muPager .= '<a class="btn" href="' . $muBase . '&page=' . ($page + 1) . '">下一页</a>';
          }
          $muPager .= '</div>';
          echo $muPager;
      endif;
      ?>
    </div>
  </div>
</div>

