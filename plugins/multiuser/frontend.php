<?php
/**
 * 多用户系统插件 - 前台控制器与页面（完全位于插件目录内）
 *
 * 注意：本文件不允许直接通过 URL 访问（直接访问时未走 bootstrap，APP_VERSION 未定义会被下面拦截）。
 * 它由插件内部入口 public/index.php 在完成 bootstrap + 插件启用校验后 require 进来，运行于完整核心环境。
 *
 * 页面 / 动作（全部收口到 public/index.php?action=xxx，URL 由 mu_url() 统一生成）：
 *   GET  login     登录页
 *   POST login     处理登录
 *   GET  register  注册页
 *   POST register  处理注册
 *   POST logout    退出登录
 *   GET  center    个人中心（我的站点，需登录）
 *   GET  profile   账号设置（需登录）
 *   POST profile   修改资料
 *   POST password  修改密码
 *   POST delete_site 删除自己的某条站点
 */

if (!defined('APP_VERSION') || !class_exists('Database') || !class_exists('Plugin')) {
    die('Forbidden');
}

// 兜底：确保模型与钩子函数已定义（正常引导阶段 Plugin::init() 已加载 include.php）
require_once __DIR__ . '/include.php';

// 插件未启用直接 404（双保险，public/index.php 已校验一次）
if (!Plugin::isEnabled('multiuser')) {
    http_response_code(404);
    exit('多用户功能未开启');
}

$muModel = new MultiUserModel();
$muAction = isset($_GET['action']) ? Security::cleanString($_GET['action'], 30) : 'login';
$muIp = Security::getClientIP();

/** 仅允许回跳到本站相对路径，防开放重定向 */
function mu_safe_redirect(?string $to): string
{
    $to = (string)$to;
    if ($to !== '' && $to[0] === '/' && strpos($to, '//') !== 0 && strpos($to, '\\') !== 0) {
        return $to;
    }
    return mu_url('center');
}

/** 统一页面外壳 */
function mu_layout(string $title, string $bodyHtml): void
{
    $siteName = setting('site_name') ?: '懒人导航';
    $csrfMeta = Security::generateCSRFToken();
    ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="csrf-token" content="<?= Security::eAttr($csrfMeta) ?>">
<meta name="robots" content="noindex,nofollow">
<title><?= Security::e($title) ?> - <?= Security::e($siteName) ?></title>
<link rel="stylesheet" href="/assets/css/tabler-icons.css">
<!-- 不再加载主题的 common.css（58KB）：用户中心只用 .mu-* 自带的样式，
     既不依赖主题、也避免切主题后这里 404；页面外壳的样式全部在下面的 <style> 里 -->
<style>
:root{--mu-primary:#667eea;--mu-primary-dark:#764ba2}
*{box-sizing:border-box}
body{margin:0;background:#f6f7fb;color:#333;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif}
.mu-topbar{background:#fff;border-bottom:1px solid #eee;position:sticky;top:0;z-index:110;box-shadow:0 1px 8px rgba(0,0,0,.03)}
.mu-topbar-inner{max-width:1080px;margin:0 auto;padding:12px 20px;display:flex;align-items:center;justify-content:space-between;gap:10px}
.mu-brand{font-weight:700;font-size:18px;color:var(--mu-primary);text-decoration:none;display:inline-flex;align-items:center;gap:8px;white-space:nowrap}
.mu-nav{display:flex;align-items:center;gap:10px}
.mu-nav-link{color:#666;text-decoration:none;font-size:14px}
.mu-nav-link:hover{color:var(--mu-primary)}
.mu-nav-btn{display:inline-flex;align-items:center;justify-content:center;gap:5px;min-height:40px;padding:8px 16px;border-radius:999px;
    font-size:13px;text-decoration:none;color:#fff;background:linear-gradient(135deg,var(--mu-primary),var(--mu-primary-dark))}
.mu-nav-btn:hover{opacity:.92;color:#fff}
.mu-nav-btn-ghost{background:#f1f2f7;color:#555}
.mu-nav-btn-ghost:hover{color:var(--mu-primary)}
.mu-tb-acct{position:relative}
.mu-tb-btn{display:inline-flex;align-items:center;gap:8px;min-height:40px;padding:4px 12px 4px 5px;border:1px solid #e5e7eb;border-radius:999px;
    background:#fff;cursor:pointer;color:#374151;font-size:14px;font-family:inherit}
.mu-tb-btn:hover{border-color:var(--mu-primary)}
.mu-tb-btn .ti-chevron-down{transition:transform .2s}
.mu-tb-acct.open .mu-tb-btn{border-color:var(--mu-primary)}
.mu-tb-acct.open .mu-tb-btn .ti-chevron-down{transform:rotate(180deg)}
.mu-tb-avatar{width:32px;height:32px;border-radius:50%;object-fit:cover;flex:none;
    background:linear-gradient(135deg,var(--mu-primary),var(--mu-primary-dark));color:#fff;
    display:inline-flex;align-items:center;justify-content:center;font-size:13px;font-weight:700}
/* 头像：图片加载期间显示骨架（最多 6 次循环，避免失败时无限动画），加载完淡入，失败回落首字母 */
.mu-av{position:relative;display:inline-flex;align-items:center;justify-content:center;flex:none;overflow:hidden;border-radius:50%;
    background:linear-gradient(135deg,var(--mu-primary),var(--mu-primary-dark));color:#fff;font-weight:700}
.mu-av::after{content:'';position:absolute;inset:0;z-index:2;border-radius:50%;background:#e9ecf5;
    background-image:linear-gradient(90deg,#e9ecf5 25%,#f7f8fc 37%,#e9ecf5 63%);background-size:400% 100%;
    animation:muSkeleton 1.1s linear 6}
.mu-av-ok::after,.mu-av-fail::after,.mu-av-letter::after{display:none}
.mu-av img{position:absolute;inset:0;z-index:3;width:100%;height:100%;object-fit:cover;opacity:0;transition:opacity .25s}
.mu-av-ok img{opacity:1}
.mu-av-fail img{display:none}
@keyframes muSkeleton{0%{background-position:100% 0}100%{background-position:0 0}}
@media(prefers-reduced-motion:reduce){.mu-av::after{animation:none}}
.mu-tb-name{max-width:130px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
/* 下拉：最多占一屏、内部可滚动（导航项多时手机上也能全部点到，不会溢出屏幕） */
.mu-tb-menu{display:none;position:absolute;top:calc(100% + 8px);right:0;min-width:min(240px,84vw);max-height:calc(100vh - 110px);
    overflow-y:auto;overscroll-behavior:contain;-webkit-overflow-scrolling:touch;
    background:#fff;border:1px solid #eee;border-radius:14px;box-shadow:0 12px 32px rgba(0,0,0,.14);padding:6px;z-index:120}
.mu-tb-acct.open .mu-tb-menu{display:block}
.mu-tb-menu a,.mu-tb-menu button{display:flex;align-items:center;gap:9px;width:100%;min-height:40px;text-align:left;padding:9px 12px;border:0;
    background:transparent;border-radius:9px;color:#374151;font-size:14px;text-decoration:none;cursor:pointer;font-family:inherit}
.mu-tb-menu a:hover,.mu-tb-menu button:hover{background:#f3f4f6;color:var(--mu-primary)}
.mu-tb-menu a.active{background:#eef0ff;color:var(--mu-primary);font-weight:600}
.mu-tb-head{padding:10px 12px 8px;border-bottom:1px solid #f3f4f6;margin-bottom:4px;display:flex;flex-direction:column;gap:5px}
.mu-tb-head b{font-size:14px;color:#222;overflow-wrap:anywhere}
.mu-tb-head span{font-size:12px;color:#999;display:flex;align-items:center;gap:6px;flex-wrap:wrap;overflow-wrap:anywhere}
.mu-tb-sep{height:1px;background:#f0f0f0;margin:5px 0}
.mu-tb-mask{display:none}
/* 手机端：下拉改成底部弹层（单手可及、大热区），带遮罩 + 上滑动画 + 刘海/小白条安全区 */
@media(max-width:640px){
  .mu-tb-acct.open .mu-tb-mask{display:block;position:fixed;inset:0;background:rgba(15,23,42,.42);z-index:119;
      animation:muMaskIn .18s ease-out}
  .mu-tb-menu{position:fixed;left:0;right:0;bottom:0;top:auto;min-width:0;max-height:76vh;
      border-radius:18px 18px 0 0;border-bottom:0;padding:0 8px calc(10px + env(safe-area-inset-bottom));
      box-shadow:0 -10px 34px rgba(0,0,0,.22);animation:muSheetUp .22s cubic-bezier(.22,.8,.3,1)}
  .mu-tb-menu::before{content:'';display:block;width:40px;height:4px;border-radius:99px;background:#e5e7eb;margin:8px auto 6px}
  .mu-tb-menu a,.mu-tb-menu button{font-size:15px;padding:11px 12px;min-height:46px}
}
@keyframes muMaskIn{from{opacity:0}to{opacity:1}}
@keyframes muSheetUp{from{transform:translateY(18px);opacity:.5}to{transform:none;opacity:1}}
@media(prefers-reduced-motion:reduce){.mu-tb-menu,.mu-tb-acct.open .mu-tb-mask{animation:none}}
.mu-profile-head{display:flex;align-items:center;gap:18px;flex-wrap:wrap}
.mu-avatar-lg{width:68px;height:68px;border-radius:50%;object-fit:cover;flex:none;
    background:linear-gradient(135deg,var(--mu-primary),var(--mu-primary-dark));color:#fff;
    display:inline-flex;align-items:center;justify-content:center;font-size:28px;font-weight:700}
.mu-avatar-lg.mu-av::after{border-radius:50%}
.mu-avatar-xl{width:76px;height:76px;font-size:30px}
.mu-info-list{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px 18px;margin-top:14px;font-size:13px;color:#666}
.mu-info-list div{overflow-wrap:anywhere}
.mu-info-list div span{color:#999;margin-right:6px}
/* 通用小件（这几个 class 之前只有 HTML 没样式，按 mu_class_check.py 的检查补上） */
.mu-av-i{position:relative;z-index:1}                 /* 头像首字母：压在骨架之下、图片之上 */
.mu-b-vip{display:inline-flex;align-items:center;gap:4px;white-space:nowrap;padding:2px 9px;border-radius:999px;font-size:12px;line-height:1.7}
.mu-spin{width:26px;height:26px;border:3px solid #e5e7eb;border-top-color:var(--mu-primary,#667eea);
    border-radius:50%;margin:0 auto 14px;animation:muRot 1s linear infinite}
@keyframes muRot{to{transform:rotate(360deg)}}
@media(prefers-reduced-motion:reduce){.mu-spin{animation:none}}
/* 充值套餐选择（wallet 模块）：纯 CSS 高亮选中项，不再依赖内联 JS 改边框色 */
.mu-pkg-radio{display:none}
.mu-pkg{display:inline-block;min-width:96px;text-align:center;padding:10px 14px;border:1px solid #e2e4ea;
    border-radius:10px;cursor:pointer;font-size:14px;transition:border-color .2s,background .2s}
.mu-pkg:hover{border-color:#c7cbe0}
.mu-pkg-radio:checked+.mu-pkg{border-color:var(--mu-primary,#667eea);background:#f5f7ff;font-weight:600}
.mu-pkg-coin{color:#f59e0b;font-size:12px;font-weight:400}
.mu-vip-up{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;
    margin-top:14px;padding:14px 16px;border-radius:12px;background:linear-gradient(135deg,#fff7ed,#fef2f2);border:1px solid #fde68a}
/* 会员等级卡（「我的会员」页的等级与升级区）—— 之前只有 HTML 没有样式，会渲染成裸 div，这里补齐 */
.mu-vip-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(228px,1fr));gap:14px}
.mu-vip-card{display:flex;flex-direction:column;gap:10px;background:#fff;border:1px solid #eef0f6;border-radius:16px;
    padding:18px;transition:border-color .2s,box-shadow .2s}
.mu-vip-card:hover{border-color:#dfe3ee;box-shadow:0 6px 20px rgba(0,0,0,.05)}
.mu-vip-card.mu-vip-cur{border-color:var(--mu-primary,#667eea);box-shadow:0 0 0 3px rgba(102,126,234,.12)}
.mu-vip-name{display:flex;align-items:center;gap:8px;min-height:28px}
.mu-vip-price{font-size:15px;font-weight:700;color:#374151;line-height:1.5}
.mu-vip-perks{font-size:12.5px;color:#8b93a5;line-height:1.9;margin-top:2px;padding-top:10px;border-top:1px dashed #f0f2f7}
.mu-vip-state{font-size:12.5px;color:#9ca3af;display:flex;align-items:center;gap:5px}
.mu-vip-card>*:last-child{margin-top:auto}   /* 状态/按钮统一压到底部，卡片高度不齐时也整齐 */
@media(max-width:640px){.mu-vip-grid{grid-template-columns:1fr}}
@media(max-width:640px){
  .mu-tb-name{display:none}
  /* iOS 上输入框字号 <16px 会触发自动放大页面，移动端统一提到 16px */
  .mu-field input,.mu-field select,.mu-field textarea,.mu-field-input{font-size:16px}
  /* 手机上统计卡排两列（原来 180px 最小宽在 360px 屏只能排一列，信息一屏放不下） */
  .mu-grid{grid-template-columns:repeat(2,1fr);gap:10px}
  .mu-stat{padding:14px}
  .mu-stat .n{font-size:22px}
  .mu-topbar-inner{padding:10px 14px}
  .mu-wrap{padding:0 14px}
}
.mu-wrap{max-width:1080px;margin:28px auto;padding:0 20px;padding-bottom:calc(28px + env(safe-area-inset-bottom))}
.mu-card{background:#fff;border:1px solid #eee;border-radius:16px;box-shadow:0 4px 20px rgba(0,0,0,.04);padding:28px;margin-bottom:20px}
.mu-auth{max-width:440px;margin:40px auto}
.mu-card h2{margin:0 0 4px;font-size:20px}
.mu-card .mu-sub{color:#999;font-size:13px;margin:0 0 22px}
.mu-field{margin-bottom:16px}
.mu-field label{display:block;font-size:13px;color:#555;margin-bottom:6px;font-weight:500}
.mu-field input,.mu-field select,.mu-field textarea,.mu-field-input{width:100%;padding:11px 13px;border:1px solid #e2e4ea;border-radius:10px;font-size:14px;outline:none;transition:border-color .2s,box-shadow .2s;background:#fff;color:#333;font-family:inherit;box-sizing:border-box}
.mu-field textarea{resize:vertical;line-height:1.6}
.mu-field input:focus,.mu-field select:focus,.mu-field textarea:focus,.mu-field-input:focus{border-color:var(--mu-primary);box-shadow:0 0 0 3px rgba(102,126,234,.12)}
.mu-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;width:100%;padding:12px;border:0;border-radius:10px;
    background:linear-gradient(135deg,var(--mu-primary),var(--mu-primary-dark));color:#fff;font-size:15px;font-weight:600;cursor:pointer;transition:opacity .2s}
.mu-btn:hover{opacity:.92}
.mu-btn-sm{width:auto;padding:9px 16px;font-size:13px;border-radius:9px;min-height:40px}
.mu-btn-ghost{background:#f3f4f6;color:#555}
.mu-btn-danger{background:#ef4444}
.mu-msg{padding:11px 14px;border-radius:10px;font-size:14px;margin-bottom:18px;display:flex;gap:8px;align-items:center}
.mu-msg-ok{background:#ecfdf5;color:#059669;border:1px solid #a7f3d0}
.mu-msg-err{background:#fef2f2;color:#dc2626;border:1px solid #fecaca}
.mu-msg-info{background:#eff6ff;color:#2563eb;border:1px solid #bfdbfe}
.mu-foot-link{text-align:center;margin-top:18px;font-size:14px;color:#888}
.mu-foot-link a{color:var(--mu-primary);text-decoration:none}
.mu-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px;margin-bottom:20px}
.mu-card-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(400px,1fr));gap:20px;align-items:start}
.mu-card-grid .mu-card{margin-bottom:0}
@media(max-width:520px){.mu-card-grid{grid-template-columns:1fr}}
.mu-stat{background:#fff;border:1px solid #eee;border-radius:14px;padding:18px}
.mu-stat .n{font-size:26px;font-weight:700;color:var(--mu-primary)}
.mu-stat .l{font-size:13px;color:#999;margin-top:4px}
.mu-table{width:100%;border-collapse:collapse;font-size:14px}
.mu-table-scroll{overflow-x:auto;-webkit-overflow-scrolling:touch}
.mu-table th,.mu-table td{padding:12px 10px;border-bottom:1px solid #f0f0f0;text-align:left;vertical-align:middle}
.mu-table th{color:#888;font-weight:500;font-size:13px;background:#fafafa}
.mu-badge{display:inline-block;padding:2px 9px;border-radius:999px;font-size:12px}
.mu-b-published{background:#ecfdf5;color:#059669}
.mu-b-pending{background:#fffbeb;color:#d97706}
.mu-b-rejected,.mu-b-offline{background:#f3f4f6;color:#6b7280}
.mu-pager{margin-top:18px;display:flex;gap:6px;justify-content:center}
.mu-pager a,.mu-pager span{padding:6px 12px;border:1px solid #eee;border-radius:8px;text-decoration:none;color:#555;font-size:13px}
.mu-pager .cur{background:var(--mu-primary);color:#fff;border-color:var(--mu-primary)}
.mu-empty{text-align:center;color:#aaa;padding:40px 0}
.mu-inline{display:inline}
.mu-row-between{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
.mu-tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:18px}
.mu-tabs a{padding:9px 16px;border-radius:999px;background:#fff;border:1px solid #eee;color:#666;text-decoration:none;font-size:14px;min-height:40px;display:inline-flex;align-items:center}
.mu-tabs a.active{background:linear-gradient(135deg,var(--mu-primary),var(--mu-primary-dark));color:#fff;border-color:transparent}
.mu-tabs a:hover{border-color:var(--mu-primary);color:var(--mu-primary)}
.mu-tabs a.active:hover{color:#fff}
@media(max-width:640px){.mu-card{padding:20px}.mu-table th:nth-child(3),.mu-table td:nth-child(3){display:none}}
</style>
</head>
<body>
<div class="mu-topbar">
  <div class="mu-topbar-inner">
    <a class="mu-brand" href="/"><i class="ti ti-compass"></i><?= Security::e($siteName) ?></a>
    <?= mu_topnav_html() ?>
  </div>
</div>
<div class="mu-wrap">
<?= $bodyHtml ?>
</div>
<script>
(function(){
  var w=document.getElementById('muTbAcct'), b=document.getElementById('muTbBtn'), m=document.getElementById('muTbMask');
  if(!w||!b) return;
  function setOpen(open){
    w.classList.toggle('open', open);
    b.setAttribute('aria-expanded', open ? 'true' : 'false');
    // 手机端弹层打开时锁住背景滚动（否则手指滑动会穿到页面上）
    if (window.matchMedia('(max-width:640px)').matches) {
      document.body.style.overflow = open ? 'hidden' : '';
    } else {
      document.body.style.overflow = '';
    }
  }
  b.addEventListener('click',function(e){ e.stopPropagation(); setOpen(!w.classList.contains('open')); });
  if (m) m.addEventListener('click', function(){ setOpen(false); });
  document.addEventListener('click',function(e){ if(!w.contains(e.target)) setOpen(false); });
  document.addEventListener('keydown',function(e){ if(e.key==='Escape') setOpen(false); });
  // 屏幕从手机切到桌面时，清掉弹层残留的滚动锁
  window.addEventListener('resize', function(){
    if (!window.matchMedia('(max-width:640px)').matches && !w.classList.contains('open')) {
      document.body.style.overflow = '';
    }
  });
})();
</script>
</body>
</html>
<?php
}

/**
 * 头像 HTML：有头像地址出图（骨架 + 淡入 + 失败回落首字母），否则直接出首字母圆牌。
 * @param string $cls     尺寸类（mu-tb-avatar / mu-avatar-lg / 自定义）
 * @param string $loading eager（首屏）/ lazy（列表里）
 */
function mu_avatar_html(array $user, string $cls, string $loading = 'lazy'): string
{
    $name    = ($user['nickname'] ?? '') !== '' ? (string)$user['nickname'] : (string)($user['username'] ?? '');
    $initial = $name !== '' ? mb_substr($name, 0, 1) : '?';
    $url     = (string)($user['avatar'] ?? '');
    $cls     = Security::eAttr('mu-av ' . $cls);
    $letter  = '<span class="mu-av-i">' . Security::e($initial) . '</span>';

    if ($url !== '' && filter_var($url, FILTER_VALIDATE_URL)) {
        return '<span class="' . $cls . '">' . $letter
             . '<img src="' . Security::eAttr($url) . '" alt="' . Security::eAttr($name) . '"'
             . ' loading="' . Security::eAttr($loading) . '" decoding="async"'
             . ' onload="this.parentNode.classList.add(\'mu-av-ok\')"'
             . ' onerror="this.parentNode.classList.add(\'mu-av-fail\')"></span>';
    }
    // 没设头像：直接显示首字母圆牌（去掉骨架）
    return '<span class="' . $cls . ' mu-av-letter">' . $letter . '</span>';
}

/**
 * 顶栏右侧导航
 * 未登录：返回首页 + 登录 / 注册；已登录：头像 + 昵称，点击展开下拉（手机端为底部弹层）。
 */
function mu_topnav_html(): string
{
    if (!mu_is_logged_in()) {
        $h = '<nav class="mu-nav"><a class="mu-nav-link" href="/">返回首页</a>';
        $h .= '<a class="mu-nav-btn" href="' . Security::eAttr(mu_url('login')) . '"><i class="ti ti-login"></i>登录</a>';
        if (mu_config('enable_register', '1') === '1') {
            $h .= '<a class="mu-nav-btn mu-nav-btn-ghost" href="' . Security::eAttr(mu_url('register')) . '">注册</a>';
        }
        return $h . '</nav>';
    }
    $me = mu_current_user();
    if (!$me) {
        return '<nav class="mu-nav"><a class="mu-nav-link" href="/">返回首页</a>'
             . '<a class="mu-nav-btn" href="' . Security::eAttr(mu_url('login')) . '">登录</a></nav>';
    }
    $name = $me['nickname'] !== '' ? $me['nickname'] : $me['username'];
    // 会员身份 + 积分等级称号 + 插件追加（mu_user_badges 过滤器）
    $badges = mu_user_badges($me);
    $avatar = mu_avatar_html($me, 'mu-tb-avatar', 'eager'); // 首屏：不懒加载，用骨架遮住加载过程

    $h  = '<div class="mu-tb-acct" id="muTbAcct">';
    $h .= '<div class="mu-tb-mask" id="muTbMask"></div>';
    $h .= '<button type="button" class="mu-tb-btn" id="muTbBtn" aria-haspopup="true" aria-expanded="false">'
        . $avatar . '<span class="mu-tb-name">' . Security::e($name) . '</span>'
        . '<i class="ti ti-chevron-down" style="font-size:13px;color:#9ca3af"></i></button>';
    $h .= '<div class="mu-tb-menu">';
    $h .= '<div class="mu-tb-head"><b>' . Security::e($name) . '</b>'
        . '<span>@' . Security::e($me['username']) . $badges . '</span></div>';
    // 当前 action（伪静态模式下 include.php 的 route_dispatch 也会写回 $_GET['action']）
    $navCur = Security::cleanString($_GET['action'] ?? '', 30);
    foreach (mu_nav_items($me) as $it) {
        $h .= mu_nav_item_html($it, $navCur !== '' && ($it['key'] ?? '') === $navCur);
    }
    $h .= '<a href="' . Security::eAttr(mu_url('user_home', ['id' => (int)$me['id']]))
        . '"><i class="ti ti-home"></i>我的主页</a>';
    foreach ((array)Plugin::filter('mu_account_menu', [], [['user' => $me]]) as $item) {
        $h .= is_array($item) ? ($item['html'] ?? '') : (string)$item;
    }
    $h .= '<div class="mu-tb-sep"></div>';
    $h .= '<a href="/"><i class="ti ti-compass"></i>返回首页</a>';
    $h .= '<form method="POST" action="' . Security::eAttr(mu_url('logout')) . '" style="margin:0"'
        . ' onsubmit="return confirm(\'确定退出登录？\')">' . Security::csrfField()
        . '<button type="submit"><i class="ti ti-logout"></i>退出登录</button></form>';
    return $h . '</div></div>';
}

/** 读取 GET 过来的一次性提示 */
function mu_flash(): array
{
    if (isset($_GET['ok']))  return ['type' => 'ok',  'text' => Security::cleanString($_GET['ok'], 200)];
    if (isset($_GET['err'])) return ['type' => 'err', 'text' => Security::cleanString($_GET['err'], 200)];
    return ['type' => '', 'text' => ''];
}

// =====================================================================
//                          POST 动作处理（PRG）
// =====================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!Security::verifyCSRFToken($token)) {
        redirect(mu_url($muAction, ['err' => '安全校验失败，请刷新页面重试']));
    }

    switch ($muAction) {

        // ---------------- 登录 ----------------
        case 'login':
            $loginLimit = max(1, (int)mu_config('login_limit', '10'));
            if (!Security::rateLimit("mu_login:{$muIp}", $loginLimit, 600)) {
                redirect(mu_url('login', ['err' => '尝试过于频繁，请 10 分钟后再试']));
            }
            $res = $muModel->verifyLogin($_POST['username'] ?? '', $_POST['password'] ?? '', $muIp);
            if (!$res['ok']) {
                redirect(mu_url('login', ['err' => $res['msg']]));
            }
            $muModel->loginSession($res['user']);
            $back = mu_safe_redirect($_POST['redirect'] ?? ($_GET['redirect'] ?? ''));
            redirect($back);
            // no break

        // ---------------- 注册 ----------------
        case 'register':
            if (mu_config('enable_register', '1') !== '1') {
                redirect(mu_url('register', ['err' => '站点已关闭注册']));
            }
            $regLimit = max(1, (int)mu_config('register_limit', '5'));
            if (!Security::rateLimit("mu_register:{$muIp}", $regLimit, 3600)) {
                redirect(mu_url('register', ['err' => '该网络环境注册过于频繁，请稍后再试']));
            }
            $password = (string)($_POST['password'] ?? '');
            if ($password !== (string)($_POST['password2'] ?? '')) {
                redirect(mu_url('register', ['err' => '两次输入的密码不一致']));
            }
            $res = $muModel->register(
                $_POST['username'] ?? '',
                $password,
                $_POST['email'] ?? '',
                $_POST['nickname'] ?? '',
                $muIp
            );
            if (!$res['ok']) {
                redirect(mu_url('register', ['err' => $res['msg']]));
            }
            // 注册成功后自动登录，进入个人中心
            $newUser = $muModel->getById($res['id']);
            if ($newUser) {
                $muModel->loginSession($newUser);
            }
            redirect(mu_url('center', ['ok' => '注册成功，欢迎加入']));
            // no break

        // ---------------- 退出 ----------------
        case 'logout':
            $muModel->logoutSession();
            redirect('/?ok=1');
            // no break

        // ---------------- 修改资料 ----------------
        case 'profile':
            $me = mu_current_user();
            if (!$me) redirect(mu_url('login'));
            $res = $muModel->updateProfile((int)$me['id'], $_POST['nickname'] ?? '', $_POST['email'] ?? '');
            redirect(mu_url('profile', [$res['ok'] ? 'ok' : 'err' => $res['msg']]));
            // no break

        // ---------------- 修改密码 ----------------
        case 'password':
            $me = mu_current_user();
            if (!$me) redirect(mu_url('login'));
            $res = $muModel->changePassword((int)$me['id'], $_POST['old_password'] ?? '', $_POST['new_password'] ?? '');
            redirect(mu_url('profile', [$res['ok'] ? 'ok' : 'err' => $res['msg']]));
            // no break

        // ---------------- 删除自己的站点 ----------------
        case 'delete_site':
            $me = mu_current_user();
            if (!$me) redirect(mu_url('login'));
            if (mu_config('user_delete_site', '1') !== '1') {
                redirect(mu_url('center', ['err' => '当前未开放自行删除站点']));
            }
            $siteId = (int)($_POST['site_id'] ?? 0);
            $ok = $muModel->deleteOwnSite($siteId, (int)$me['id']);
            redirect(mu_url('center', [$ok ? 'ok' : 'err' => $ok ? '站点已删除' : '操作失败：站点不存在或不属于您']));
            // no break

        default:
            // —— 1) 自带功能模块优先认领（MuModules 按 action 解析到模块与子动作） ——
            if (class_exists('MuModules')) {
                list($muModule, $muSubAction) = MuModules::resolve($muAction);
                // 模块声明的旧 action 名别名（改名前写死在老页面里的表单仍能提交成功）
                if (!$muModule) {
                    foreach (MuModules::all() as $muMod) {
                        $muAlias = $muMod->postAliases();
                        if (isset($muAlias[$muAction])) {
                            $muModule    = $muMod;
                            $muSubAction = $muAlias[$muAction];
                            break;
                        }
                    }
                }
                if ($muModule) {
                    $me = mu_current_user();
                    if (!$me) redirect(mu_url('login'));
                    $handled = $muModule->post($me, $muSubAction, $_POST);
                    if ($handled) redirect(mu_url('center')); // 模块通常已自行 redirect，此为兜底
                }
            }
            // —— 2) 外部对接插件认领：过滤器 mu_handle_post_{action} ——
            // 对接插件处理自己的 POST（如保存会员信息），处理完一般自行 redirect；返回 handled=true 表示已认领
            $extPost = Plugin::filter('mu_handle_post_' . $muAction, ['handled' => false], [[
                'post' => $_POST, 'get' => $_GET, 'user' => mu_current_user(), 'action' => $muAction,
            ]]);
            if (empty($extPost['handled'])) {
                // 无人认领：**不要静默跳登录** —— 已登录用户会被登录页再弹回个人中心，
                // 表现就是「点了提交什么都没发生」（真事故：认领表单的 action 与模块 key 前缀不一致）。
                if (mu_is_logged_in()) {
                    redirect(mu_url('center', ['err' => '该操作没有对应的处理程序（' . $muAction . '），请刷新页面后重试；若一直如此请联系管理员']));
                }
                redirect(mu_url('login'));
            }
            redirect(mu_url('center'));
    }
}

// =====================================================================
//                            GET 页面渲染
// =====================================================================
$flash = mu_flash();
$flashHtml = '';
if ($flash['text'] !== '') {
    $cls = $flash['type'] === 'ok' ? 'mu-msg-ok' : 'mu-msg-err';
    $icon = $flash['type'] === 'ok' ? 'ti-circle-check' : 'ti-alert-circle';
    $flashHtml = '<div class="mu-msg ' . $cls . '"><i class="ti ' . $icon . '"></i>'
        . Security::e($flash['text']) . '</div>';
}

// =====================================================================
//                  GET 页面：内置页 + 扩展页认领
// =====================================================================
// 内置页面白名单；其余 action 交给对接插件认领渲染（过滤器 mu_render_page_{action}）
// 扩展返回 ['handled'=>true,'title'=>'页名','html'=>'HTML片段']，基座负责统一外壳与登录态
$muBuiltinPages = ['login', 'register', 'center', 'profile', 'user_home'];
if (!in_array($muAction, $muBuiltinPages, true)) {
    // —— 1) 自带功能模块认领：MuModules 按 action 解析，模块 render 返回片段，基座统一套外壳 ——
    if (class_exists('MuModules')) {
        list($muModule, $muSubAction) = MuModules::resolve($muAction);
        if ($muModule) {
            $me = mu_current_user();
            if (!$me) {
                redirect(mu_url('login', ['redirect' => mu_url($muAction)]));
            }
            // 导航已统一收口到顶栏右上角「头像 + 昵称」下拉，页面内不再重复渲染 Tab 条
            $modHtml = $muModule->render($me, $_GET, $muSubAction);
            mu_layout($muModule->title !== '' ? $muModule->title : '个人中心', $flashHtml . $modHtml);
            exit;
        }
    }
    // —— 2) 外部对接插件认领：过滤器 mu_render_page_{action} ——
    // 扩展返回 ['handled'=>true,'title'=>'页名','html'=>'HTML片段']，基座负责统一外壳与登录态
    $slot = Plugin::filter('mu_render_page_' . $muAction, [
        'handled' => false, 'title' => '个人中心', 'html' => '',
    ], [['user' => mu_current_user(), 'get' => $_GET, 'action' => $muAction]]);
    if (!empty($slot['handled']) && !empty($slot['html'])) {
        mu_layout($slot['title'] ?? '个人中心', $slot['html']);
        exit;
    }
    // 无人认领：回到个人中心，并明确告知（不要静默，否则站长只会觉得"点了没反应"）
    redirect(mu_url('center', ['err' => '页面不存在或已下线（' . $muAction . '）']));
}

switch ($muAction) {

// ----------------------------- 登录页 -----------------------------
case 'login':
    if (mu_is_logged_in()) {
        redirect(mu_url('center'));
    }
    $redirectTo = Security::cleanString($_GET['redirect'] ?? '', 200);
    ob_start();
    ?>
    <div class="mu-auth">
      <div class="mu-card">
        <h2>登录账号</h2>
        <p class="mu-sub">登录后可管理您提交的站点与账号资料</p>
        <?= $flashHtml ?>
        <form method="POST" action="<?= mu_url('login') ?>">
            <?= Security::csrfField() ?>
            <input type="hidden" name="redirect" value="<?= Security::eAttr($redirectTo) ?>">
            <div class="mu-field">
                <label>用户名</label>
                <input type="text" name="username" required autocomplete="username" maxlength="20" placeholder="3-20 位字母/数字/下划线">
            </div>
            <div class="mu-field">
                <label>密码</label>
                <input type="password" name="password" required autocomplete="current-password" placeholder="请输入密码">
            </div>
            <button type="submit" class="mu-btn"><i class="ti ti-login"></i>登 录</button>
        </form>
        <?php if (mu_config('enable_register', '1') === '1'): ?>
        <div class="mu-foot-link">还没有账号？<a href="<?= mu_url('register') ?>">立即注册</a></div>
        <?php endif; ?>
      </div>
    </div>
    <?php
    mu_layout('登录', ob_get_clean());
    break;

// ----------------------------- 注册页 -----------------------------
case 'register':
    if (mu_is_logged_in()) {
        redirect(mu_url('center'));
    }
    if (mu_config('enable_register', '1') !== '1') {
        ob_start();
        echo '<div class="mu-auth"><div class="mu-card" style="text-align:center">';
        echo '<h2>注册已关闭</h2><p class="mu-sub">管理员暂未开放新用户注册</p>';
        echo '<a class="mu-btn mu-btn-sm" href="/">返回首页</a></div></div>';
        mu_layout('注册', ob_get_clean());
        break;
    }
    $requireEmail = mu_config('require_email', '0') === '1';
    ob_start();
    ?>
    <div class="mu-auth">
      <div class="mu-card">
        <h2>注册账号</h2>
        <p class="mu-sub">创建账号以提交并管理您的网站</p>
        <?= $flashHtml ?>
        <form method="POST" action="<?= mu_url('register') ?>">
            <?= Security::csrfField() ?>
            <div class="mu-field">
                <label>用户名 <span style="color:#bbb">3-20 位字母/数字/下划线</span></label>
                <input type="text" name="username" required maxlength="20" pattern="[a-zA-Z0-9_]{3,20}">
            </div>
            <div class="mu-field">
                <label>昵称 <span style="color:#bbb">选填，默认同用户名</span></label>
                <input type="text" name="nickname" maxlength="50">
            </div>
            <div class="mu-field">
                <label>邮箱 <?php if ($requireEmail) echo '<span style="color:#ef4444">*必填</span>'; else echo '<span style="color:#bbb">选填，用于找回/通知</span>'; ?></label>
                <input type="email" name="email" maxlength="100" <?= $requireEmail ? 'required' : '' ?>>
            </div>
            <div class="mu-field">
                <label>密码 <span style="color:#bbb">至少 8 位，含字母和数字</span></label>
                <input type="password" name="password" required minlength="8" autocomplete="new-password">
            </div>
            <div class="mu-field">
                <label>确认密码</label>
                <input type="password" name="password2" required minlength="8" autocomplete="new-password">
            </div>
            <button type="submit" class="mu-btn"><i class="ti ti-user-plus"></i>注 册</button>
        </form>
        <div class="mu-foot-link">已有账号？<a href="<?= mu_url('login') ?>">直接登录</a></div>
      </div>
    </div>
    <?php
    mu_layout('注册', ob_get_clean());
    break;

// ----------------------------- 个人中心 -----------------------------
case 'center':
default:
    $me = mu_current_user();
    if (!$me) {
        redirect(mu_url('login', ['redirect' => mu_url('center')]));
    }
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = 10;
    $sites = $muModel->sitesOfUser((int)$me['id'], $page, $perPage);
    $total = $muModel->countSitesOfUser((int)$me['id']);
    $statusCounts = $muModel->userSiteStatusCounts((int)$me['id']);
    $totalPages = (int)ceil($total / $perPage);

    $statusMap = [
        'published' => ['已发布', 'mu-b-published'],
        'pending'   => ['待审核', 'mu-b-pending'],
        'rejected'  => ['已拒绝', 'mu-b-rejected'],
        'offline'   => ['已下线', 'mu-b-offline'],
    ];
    $canDelete = mu_config('user_delete_site', '1') === '1';
    $display = $me['nickname'] !== '' ? $me['nickname'] : $me['username'];
    $uid     = (int)$me['id'];

    // —— 概览统计（按已开启模块动态组装；未开启的模块不显示对应卡片） ——
    $muCount = function (string $table, string $where, array $params): int {
        try {
            return (int)Database::scalar(
                "SELECT COUNT(*) FROM " . Database::table($table) . " WHERE " . $where, $params);
        } catch (Throwable $e) {
            return 0;
        }
    };
    // 概览统计只保留「站点 + 社交」维度：
    // 会员积分 / 虚拟币 / 收藏 / 签到 已按站长要求移除（会员积分、会员余额改在下面「个人信息」里以文字显示）
    $stats = [
        ['n' => (int)$total,                                'l' => '站点总数'],
        ['n' => (int)($statusCounts['published'] ?? 0),     'l' => '已发布'],
        ['n' => (int)($statusCounts['pending'] ?? 0),       'l' => '待审核'],
        ['n' => (int)($statusCounts['rejected'] ?? 0),      'l' => '未通过'],
    ];
    $hasMod = function (string $key): bool {
        return class_exists('MuModules') && MuModules::get($key) !== null;
    };
    if ($hasMod('social')) {
        $stats[] = ['n' => $muCount('follow', 'fan_uid = ?',  [$uid]), 'l' => '关注', 'url' => mu_url('social')];
        $stats[] = ['n' => $muCount('follow', 'star_uid = ?', [$uid]), 'l' => '粉丝', 'url' => mu_url('social')];
    }

    // —— 会员身份卡（vip 模块开启时显示当前身份与下一档升级提示） ——
    $vipTier = null; $vipNext = null;
    if (class_exists('MuVip') && MuVip::enabled()) {
        $vipTier = MuVip::tierOf($me);
        foreach (MuVip::tiers() as $t) {
            if ((int)$t['sort_order'] > (int)$vipTier['sort_order']) {
                $vipNext = $t;
                break;
            }
        }
    }
    // —— 积分等级称号（level 模块，纯展示） ——
    $lvInfo  = class_exists('MuLevel') && MuLevel::enabled() ? MuLevel::progress((int)$me['points']) : null;
    $lvBadge = $lvInfo ? MuLevel::badgeHtml($lvInfo['row']) : '';

    ob_start();
    ?>
    <?= $flashHtml ?>
    <div class="mu-card">
      <div class="mu-profile-head">
        <?= mu_avatar_html($me, 'mu-avatar-lg', 'eager') ?>
        <div style="flex:1;min-width:220px">
          <h2 style="margin:0;display:flex;align-items:center;gap:10px;flex-wrap:wrap">
            <?= Security::e($display) ?>
            <?= mu_user_badges($me) ?>
          </h2>
          <p class="mu-sub" style="margin:6px 0 0">
            @<?= Security::e($me['username']) ?> · UID <?= $uid ?>
          </p>
          <?php if ((string)($me['bio'] ?? '') !== ''): ?>
            <p style="color:#666;font-size:13px;margin:8px 0 0;line-height:1.7"><?= Security::e((string)$me['bio']) ?></p>
          <?php endif; ?>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
          <a class="mu-btn mu-btn-sm mu-btn-ghost" href="<?= mu_url('profile') ?>" style="text-decoration:none"><i class="ti ti-settings"></i>编辑资料</a>
          <a class="mu-btn mu-btn-sm mu-btn-ghost" href="<?= Security::eAttr(mu_url('user_home', ['id' => $uid])) ?>" style="text-decoration:none"><i class="ti ti-home"></i>我的主页</a>
        </div>
      </div>

      <div class="mu-info-list">
        <div><span>注册时间</span><?= Security::e(date('Y-m-d', strtotime($me['created_at']))) ?></div>
        <div><span>最近登录</span><?= Security::e(!empty($me['last_login_at']) ? date('Y-m-d H:i', strtotime($me['last_login_at'])) : '—') ?></div>
        <div><span>绑定邮箱</span><?= Security::e($me['email'] !== '' ? $me['email'] : '未绑定') ?></div>
        <div><span>绑定手机</span><?= Security::e((string)($me['phone'] ?? '') !== '' ? $me['phone'] : '未绑定') ?></div>
        <div><span>账号状态</span><?= (int)$me['status'] === 1 ? '正常' : '已禁用' ?></div>
        <?php if ($hasMod('points')): ?>
        <div><span>会员积分</span><?= (int)$me['points'] ?></div>
        <?php endif; ?>
        <?php if ($lvInfo && $lvInfo['row']): ?>
        <div><span>积分等级</span><?= $lvBadge ?></div>
        <?php endif; ?>
        <?php if ($hasMod('wallet')): ?>
        <div><span>会员余额</span><?= (int)$me['coin'] ?> <span style="color:#bbb;font-size:12px">虚拟币</span></div>
        <?php endif; ?>
        <?php if ($vipTier): ?><div><span>会员身份</span><?= Security::e((string)$vipTier['name']) ?></div><?php endif; ?>
      </div>

      <?php if ($vipTier && $vipNext):
          $nextCoin = (int)$vipNext['price_coin'];
          $nextCny  = (float)$vipNext['price_cny'];
          $priceArr = [];
          if ($nextCoin > 0) $priceArr[] = $nextCoin . ' 虚拟币';
          if ($nextCny > 0)  $priceArr[] = '￥' . number_format($nextCny, 2);
      ?>
      <div class="mu-vip-up">
        <div>
          <b style="font-size:14px">升级到「<?= Security::e((string)$vipNext['name']) ?>」</b>
          <div style="font-size:13px;color:#92400e;margin-top:4px">
            <?= $priceArr ? '仅需 ' . Security::e(implode(' 或 ', $priceArr)) : '请联系管理员开通' ?>
          </div>
        </div>
        <a class="mu-btn mu-btn-sm" href="<?= Security::eAttr(mu_url('vip')) ?>" style="text-decoration:none;width:auto"><i class="ti ti-crown"></i>立即升级</a>
      </div>
      <?php elseif ($vipTier && (string)$vipTier['perks'] !== ''): ?>
      <div style="margin-top:14px;font-size:13px;color:#666;white-space:pre-line"><?= Security::e((string)$vipTier['perks']) ?></div>
      <?php endif; ?>
    </div>

    <div class="mu-grid">
      <?php foreach ($stats as $st): ?>
        <?php if (!empty($st['url'])): ?>
        <a class="mu-stat" href="<?= Security::eAttr($st['url']) ?>" style="text-decoration:none;display:block">
          <div class="n"><?= (int)$st['n'] ?></div><div class="l"><?= Security::e($st['l']) ?></div>
        </a>
        <?php else: ?>
        <div class="mu-stat"><div class="n"><?= (int)$st['n'] ?></div><div class="l"><?= Security::e($st['l']) ?></div></div>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>
    <?php
    // 概览扩展区：对接插件可输出会员卡、积分卡、认证状态卡等（动作型钩子，直接 echo HTML）
    Plugin::hook('mu_center_overview', [['user' => $me]]);
    ?>

    <div class="mu-card">
      <div class="mu-row-between" style="margin-bottom:12px">
        <h2 style="margin:0;font-size:17px">我提交的站点</h2>
        <?php
        // 提交权限：受会员权限矩阵控制（未开启 vip 模块时不限制）
        $canSubmit = true; $submitWhy = '';
        if (class_exists('MuVip') && MuVip::enabled()) {
            $subChk = MuVip::capCheckUser($me, 'site.submit');
            if (!$subChk['allow']) {
                $canSubmit = false;
                $submitWhy = (string)$subChk['reason'];
            }
        }
        ?>
        <?php if ($canSubmit && setting('enable_submit', '1') === '1'): ?>
        <a class="mu-btn mu-btn-sm" href="<?= Rewrite::url('submit') ?>" style="text-decoration:none"><i class="ti ti-plus"></i>提交新站点</a>
        <?php elseif (!$canSubmit): ?>
        <a class="mu-btn mu-btn-sm mu-btn-ghost" href="<?= Security::eAttr(mu_url('vip')) ?>" style="text-decoration:none"
           title="<?= Security::eAttr($submitWhy) ?>"><i class="ti ti-crown"></i>升级后提交站点</a>
        <?php endif; ?>
      </div>
      <?php if (!$canSubmit): ?>
      <div class="mu-msg mu-msg-info"><i class="ti ti-lock"></i><?= Security::e($submitWhy) ?></div>
      <?php endif; ?>
      <?php if (empty($sites)): ?>
        <div class="mu-empty"><i class="ti ti-inbox" style="font-size:36px"></i><p>还没有提交过站点</p></div>
      <?php else: ?>
      <div class="mu-table-scroll">
      <table class="mu-table">
        <thead><tr><th>ID</th><th>站点</th><th>分类</th><th>浏览</th><th>状态</th><th>提交时间</th><th>操作</th></tr></thead>
        <tbody>
        <?php foreach ($sites as $s):
            [$stText, $stCls] = $statusMap[$s['status']] ?? [$s['status'], 'mu-b-offline'];
            $siteUrl = class_exists('Theme')
                ? Theme::url('site', ['id' => (int)$s['id'], 'slug' => ''])
                : '/?page=site&id=' . (int)$s['id'];
        ?>
          <tr>
            <td><?= (int)$s['id'] ?></td>
            <td>
              <strong><?= Security::e($s['name']) ?></strong>
              <div style="color:#aaa;font-size:12px"><?= Security::e(parseDomain($s['url'])) ?></div>
            </td>
            <td><?= Security::e($s['category_name'] ?? '-') ?></td>
            <td><?= (int)$s['views'] ?></td>
            <td><span class="mu-badge <?= $stCls ?>"><?= $stText ?></span></td>
            <td style="white-space:nowrap;color:#999"><?= Security::e(date('Y-m-d', strtotime($s['created_at']))) ?></td>
            <td style="white-space:nowrap">
              <?php if ($s['status'] === 'published'): ?>
              <a class="mu-btn mu-btn-sm mu-btn-ghost" href="<?= Security::eAttr($siteUrl) ?>" target="_blank" style="text-decoration:none">查看</a>
              <?php endif; ?>
              <?php if ($canDelete): ?>
              <form class="mu-inline" method="POST" action="<?= mu_url('delete_site') ?>"
                    onsubmit="return confirm('确定删除该站点？删除后不可恢复')">
                <?= Security::csrfField() ?>
                <input type="hidden" name="site_id" value="<?= (int)$s['id'] ?>">
                <button type="submit" class="mu-btn mu-btn-sm mu-btn-danger">删除</button>
              </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
      <?php if ($totalPages > 1): ?>
      <div class="mu-pager">
        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
          <?php if ($i === $page): ?>
            <span class="cur"><?= $i ?></span>
          <?php else: ?>
            <a href="<?= mu_url('center', ['page' => $i]) ?>"><?= $i ?></a>
          <?php endif; ?>
        <?php endfor; ?>
      </div>
      <?php endif; ?>
      <?php endif; ?>
    </div>
    <?php
    // 概览底部扩展区（站点列表之后）
    Plugin::hook('mu_center_after_sites', [['user' => $me]]);
    mu_layout('个人中心', ob_get_clean());
    break;

// ----------------------------- 用户主页（公开页） -----------------------------
case 'user_home':
    $homeUid  = (int)($_GET['id'] ?? 0);
    $homeUser = $homeUid > 0 ? $muModel->getById($homeUid) : null;
    $homeName = '';
    if ($homeUser) {
        $homeName = $homeUser['nickname'] !== '' ? $homeUser['nickname'] : $homeUser['username'];
    }
    if (!$homeUser || (int)$homeUser['status'] !== 1) {
        ob_start();
        ?>
        <?= $flashHtml ?>
        <div class="mu-card" style="text-align:center;padding:60px 20px">
          <i class="ti ti-user-question" style="font-size:48px;color:#ddd"></i>
          <h2 style="margin:14px 0 6px">用户不存在</h2>
          <p class="mu-sub" style="margin:0 0 20px">该用户不存在或账号已被禁用</p>
          <a class="mu-btn mu-btn-sm mu-btn-ghost" href="/" style="text-decoration:none;width:auto">返回首页</a>
        </div>
        <?php
        mu_layout('用户主页', ob_get_clean());
        break;
    }

    $me       = mu_current_user();
    $isSelf   = $me && (int)$me['id'] === $homeUid;
    $socialOn = class_exists('MuModules') && MuModules::get('social') !== null;

    // —— 统计 ——
    $homeFollow = $homeFans = $homeFriends = 0;
    $followT = $friendT = '';
    if ($socialOn) {
        $followT     = Database::table('multiuser_follow');
        $friendT     = Database::table('multiuser_friend');
        $homeFollow  = (int)Database::scalar("SELECT COUNT(*) FROM {$followT} WHERE fan_uid=?", [$homeUid]);
        $homeFans    = (int)Database::scalar("SELECT COUNT(*) FROM {$followT} WHERE star_uid=?", [$homeUid]);
        $homeFriends = (int)Database::scalar("SELECT COUNT(*) FROM {$friendT} WHERE (uid_low=? OR uid_high=?) AND status='accepted'", [$homeUid, $homeUid]);
    }
    $homeSiteCount = (int)Database::scalar(
        "SELECT COUNT(*) FROM " . Database::table('sites') . " WHERE mu_user_id=? AND status='published'", [$homeUid]);

    // —— 与当前访问者的关系（用于按钮状态） ——
    $iFollow = false; $isFriend = false; $myRequest = false; $theirRequestFid = 0;
    if ($socialOn && $me && !$isSelf) {
        $iFollow = (bool)Database::scalar(
            "SELECT COUNT(*) FROM {$followT} WHERE fan_uid=? AND star_uid=?", [(int)$me['id'], $homeUid]);
        $low  = min((int)$me['id'], $homeUid);
        $high = max((int)$me['id'], $homeUid);
        $fr   = Database::queryOne("SELECT * FROM {$friendT} WHERE uid_low=? AND uid_high=?", [$low, $high]);
        if ($fr) {
            if ($fr['status'] === 'accepted') {
                $isFriend = true;
            } elseif ((int)$fr['from_uid'] === (int)$me['id']) {
                $myRequest = true;
            } else {
                $theirRequestFid = (int)$fr['id'];
            }
        }
    }

    $homeUrl = mu_url('user_home', ['id' => $homeUid]);
    ob_start();
    ?>
    <?= $flashHtml ?>
    <div class="mu-card" style="display:flex;gap:22px;align-items:center;flex-wrap:wrap">
      <?= mu_avatar_html($homeUser, 'mu-avatar-lg mu-avatar-xl') ?>
      <div style="flex:1;min-width:220px">
        <h2 style="margin:0;display:flex;align-items:center;gap:10px;flex-wrap:wrap">
          <?= Security::e($homeName) ?>
          <span class="mu-badge mu-b-published">@<?= Security::e($homeUser['username']) ?></span>
          <?= mu_user_badges($homeUser) ?>
          <?php if ($isSelf): ?><span class="mu-badge mu-b-offline">这是你自己</span><?php endif; ?>
        </h2>
        <?php if ((string)($homeUser['bio'] ?? '') !== ''): ?>
          <p style="color:#666;font-size:14px;margin:8px 0 0;line-height:1.7"><?= Security::e($homeUser['bio']) ?></p>
        <?php endif; ?>
        <p style="color:#bbb;font-size:12px;margin-top:10px">
          注册于 <?= Security::e(date('Y-m-d', strtotime($homeUser['created_at']))) ?>
          · 已发布站点 <?= $homeSiteCount ?> 个
          <?php if ($socialOn): ?>· 关注 <?= $homeFollow ?> · 粉丝 <?= $homeFans ?> · 好友 <?= $homeFriends ?><?php endif; ?>
        </p>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
        <?php if (!$me): ?>
          <a class="mu-btn mu-btn-sm" href="<?= mu_url('login', ['redirect' => $homeUrl]) ?>" style="text-decoration:none;width:auto">登录后关注</a>
        <?php elseif ($isSelf): ?>
          <a class="mu-btn mu-btn-sm mu-btn-ghost" href="<?= mu_url('profile') ?>" style="text-decoration:none;width:auto"><i class="ti ti-settings"></i>编辑资料</a>
        <?php elseif ($socialOn): ?>
          <?php if ($iFollow): ?>
            <form method="POST" action="<?= mu_url('social_unfollow') ?>" style="margin:0">
              <?= Security::csrfField() ?>
              <input type="hidden" name="uid" value="<?= $homeUid ?>">
              <input type="hidden" name="back" value="<?= Security::eAttr($homeUrl) ?>">
              <button class="mu-btn mu-btn-sm mu-btn-ghost">已关注，取消</button>
            </form>
          <?php else: ?>
            <form method="POST" action="<?= mu_url('social_follow') ?>" style="margin:0">
              <?= Security::csrfField() ?>
              <input type="hidden" name="uid" value="<?= $homeUid ?>">
              <input type="hidden" name="back" value="<?= Security::eAttr($homeUrl) ?>">
              <button class="mu-btn mu-btn-sm"><i class="ti ti-plus"></i>关注</button>
            </form>
          <?php endif; ?>
          <?php if ($isFriend): ?>
            <span class="mu-badge mu-b-published">已互为好友</span>
          <?php elseif ($myRequest): ?>
            <span class="mu-badge mu-b-pending">好友申请等待对方处理</span>
          <?php elseif ($theirRequestFid > 0): ?>
            <form method="POST" action="<?= mu_url('social_friend_accept') ?>" style="margin:0">
              <?= Security::csrfField() ?>
              <input type="hidden" name="fid" value="<?= $theirRequestFid ?>">
              <input type="hidden" name="back" value="<?= Security::eAttr($homeUrl) ?>">
              <button class="mu-btn mu-btn-sm"><i class="ti ti-check"></i>同意好友申请</button>
            </form>
          <?php else: ?>
            <form method="POST" action="<?= mu_url('social_friend_add') ?>" style="margin:0">
              <?= Security::csrfField() ?>
              <input type="hidden" name="username" value="<?= Security::eAttr($homeUser['username']) ?>">
              <input type="hidden" name="back" value="<?= Security::eAttr($homeUrl) ?>">
              <button class="mu-btn mu-btn-sm mu-btn-ghost"><i class="ti ti-user-plus"></i>加好友</button>
            </form>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($socialOn): ?>
    <div class="mu-grid">
      <div class="mu-stat"><div class="n"><?= $homeFollow ?></div><div class="l">关注</div></div>
      <div class="mu-stat"><div class="n"><?= $homeFans ?></div><div class="l">粉丝</div></div>
      <div class="mu-stat"><div class="n"><?= $homeFriends ?></div><div class="l">好友</div></div>
      <div class="mu-stat"><div class="n"><?= $homeSiteCount ?></div><div class="l">已发布站点</div></div>
    </div>
    <?php else: ?>
    <div class="mu-grid">
      <div class="mu-stat"><div class="n"><?= $homeSiteCount ?></div><div class="l">已发布站点</div></div>
    </div>
    <?php endif; ?>

    <div class="mu-card">
      <div class="mu-row-between" style="margin-bottom:12px">
        <h2 style="margin:0;font-size:17px">TA 提交的站点</h2>
      </div>
      <?php
      $sitesT = Database::table('sites');
      $catsT  = Database::table('categories');
      $homeSites = Database::query(
          "SELECT s.*, c.name AS category_name FROM {$sitesT} s LEFT JOIN {$catsT} c ON c.id = s.category_id
           WHERE s.mu_user_id = ? AND s.status = 'published' ORDER BY s.id DESC LIMIT 20", [$homeUid]);
      ?>
      <?php if (empty($homeSites)): ?>
        <div class="mu-empty"><i class="ti ti-inbox" style="font-size:36px"></i><p>还没有公开的站点</p></div>
      <?php else: ?>
      <div class="mu-table-scroll">
      <table class="mu-table">
        <thead><tr><th>站点</th><th>分类</th><th>浏览</th><th>收录时间</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($homeSites as $s):
            $siteUrl = class_exists('Theme')
                ? Theme::url('site', ['id' => (int)$s['id'], 'slug' => ''])
                : '/?page=site&id=' . (int)$s['id'];
        ?>
          <tr>
            <td>
              <strong><?= Security::e($s['name']) ?></strong>
              <div style="color:#aaa;font-size:12px"><?= Security::e(parseDomain($s['url'])) ?></div>
            </td>
            <td><?= Security::e($s['category_name'] ?? '-') ?></td>
            <td><?= (int)$s['views'] ?></td>
            <td style="white-space:nowrap;color:#999"><?= Security::e(date('Y-m-d', strtotime($s['created_at']))) ?></td>
            <td><a class="mu-btn mu-btn-sm mu-btn-ghost" href="<?= Security::eAttr($siteUrl) ?>" target="_blank" style="text-decoration:none">查看</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
      <?php endif; ?>
    </div>
    <?php
    // 用户主页扩展区：对接插件可输出勋章、等级卡、动态等
    Plugin::hook('mu_user_home_sections', [['user' => $homeUser, 'viewer' => $me]]);
    mu_layout($homeName . ' 的主页', ob_get_clean());
    break;

// ----------------------------- 账号设置 -----------------------------
case 'profile':
    $me = mu_current_user();
    if (!$me) {
        redirect(mu_url('login', ['redirect' => mu_url('profile')]));
    }
    ob_start();
    ?>
    <?= $flashHtml ?>
    <div class="mu-card-grid">
    <div class="mu-card">
      <h2>基本资料</h2>
      <p class="mu-sub">更新您的展示昵称与邮箱</p>
      <form method="POST" action="<?= mu_url('profile') ?>">
        <?= Security::csrfField() ?>
        <div class="mu-field">
          <label>用户名（不可修改）</label>
          <input type="text" value="<?= Security::eAttr($me['username']) ?>" disabled>
        </div>
        <div class="mu-field">
          <label>昵称</label>
          <input type="text" name="nickname" maxlength="50" value="<?= Security::eAttr($me['nickname']) ?>" required>
        </div>
        <div class="mu-field">
          <label>邮箱</label>
          <input type="email" name="email" maxlength="100" value="<?= Security::eAttr($me['email']) ?>">
        </div>
        <button type="submit" class="mu-btn mu-btn-sm">保存资料</button>
      </form>
    </div>

    <div class="mu-card">
      <h2>修改密码</h2>
      <p class="mu-sub">新密码至少 8 位，需同时包含字母和数字</p>
      <form method="POST" action="<?= mu_url('password') ?>">
        <?= Security::csrfField() ?>
        <div class="mu-field">
          <label>原密码</label>
          <input type="password" name="old_password" required autocomplete="current-password">
        </div>
        <div class="mu-field">
          <label>新密码</label>
          <input type="password" name="new_password" required minlength="8" autocomplete="new-password">
        </div>
        <button type="submit" class="mu-btn mu-btn-sm">修改密码</button>
      </form>
    </div>
    <?php
    // 设置页扩展区：对接插件可加“绑定手机 / 实名认证 / 第三方账号”等设置卡
    Plugin::hook('mu_profile_sections', [['user' => $me]]);
    ?>
    </div>
    <?php
    mu_layout('账号设置', ob_get_clean());
    break;
}
