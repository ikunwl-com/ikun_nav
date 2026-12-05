<?php
/**
 * admin-native 登录页（手写皮肤）
 *
 * 服务端仅注入 CSRF Token、站点名、验证码开关；实际登录由 api/login.php 以 JSON 完成。
 */
require_once __DIR__ . '/bootstrap.php';

if (!isInstalled()) {
    redirect('/install/');
}

if (isset($_SESSION['admin_id']) && !Security::isSessionExpired((int)setting('session_timeout', 3600))) {
    redirect(PEAR_BASE . '/index.php');
}

$siteName       = setting('site_name') ?: '懒人导航';
$captchaEnabled = setting('enable_captcha', '0') === '1';
$csrfToken      = Security::generateCSRFToken();
$timeout        = isset($_GET['msg']) && $_GET['msg'] === 'timeout';

if ($captchaEnabled) {
    $code = '';
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    for ($i = 0; $i < 4; $i++) {
        $code .= $chars[random_int(0, strlen($chars) - 1)];
    }
    $_SESSION['admin_captcha'] = $code;
}
$cssVer = @filemtime(__DIR__ . '/../assets/admin/css/app.css') ?: time();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title>登录 - <?= Security::e($siteName) ?> 管理后台</title>
<link rel="stylesheet" href="/assets/admin/css/app.css?v=<?= $cssVer ?>">
<script>if (window.self != window.top) { top.location.reload(); }</script>
</head>
<body>
<div class="n-login">
    <div class="n-login-card">
        <div class="n-login-logo">
            <span class="n-brand-dot" style="width:34px;height:34px;border-radius:9px;background:var(--n-primary);color:#fff;display:inline-flex;align-items:center;justify-content:center;font-size:16px;font-weight:700">导</span>
            <b><?= Security::e($siteName) ?></b>
        </div>
        <div class="n-login-sub">网址导航管理后台</div>
        <?php if ($timeout): ?><div class="n-login-msg show">登录已过期，请重新登录</div><?php endif; ?>
        <div class="n-login-msg" id="loginMsg"></div>
        <form id="loginForm" autocomplete="off" onsubmit="return false">
            <div class="n-field">
                <label class="n-label" for="f-user">账户</label>
                <input class="n-input" id="f-user" name="username" placeholder="请输入管理员账户" maxlength="50" autocomplete="username">
            </div>
            <div class="n-field">
                <label class="n-label" for="f-pass">密码</label>
                <input class="n-input" type="password" id="f-pass" name="password" placeholder="请输入登录密码" autocomplete="current-password">
            </div>
            <?php if ($captchaEnabled): ?>
            <div class="n-field">
                <label class="n-label" for="f-cap">验证码</label>
                <div class="n-captcha-row">
                    <input class="n-input" id="f-cap" name="captcha" placeholder="4 位验证码" maxlength="4" autocomplete="off">
                    <img class="n-captcha-img" id="captchaImg" src="<?= PEAR_BASE ?>/captcha.php" alt="验证码" title="点击刷新">
                </div>
            </div>
            <?php endif; ?>
            <button class="n-btn n-btn-primary n-btn-lg n-btn-block" id="btnLogin" type="submit" style="margin-top:6px">登 录</button>
        </form>
        <div class="n-login-foot"><a href="/">← 返回前台首页</a></div>
    </div>
</div>

<script>
(function () {
    var cfg = {
        csrfToken: <?= json_encode($csrfToken) ?>,
        captchaEnabled: <?= $captchaEnabled ? 'true' : 'false' ?>,
        loginApi: <?= json_encode(PEAR_BASE . '/api/login.php') ?>,
        captchaUrl: <?= json_encode(PEAR_BASE . '/captcha.php') ?>
    };
    var form = document.getElementById('loginForm');
    var btn = document.getElementById('btnLogin');
    var msg = document.getElementById('loginMsg');
    var cap = document.getElementById('captchaImg');

    function showErr(t) {
        msg.textContent = t;
        msg.classList.add('show');
    }
    function refreshCaptcha() {
        if (cap) cap.src = cfg.captchaUrl + '?t=' + Date.now();
    }
    if (cap) cap.onclick = refreshCaptcha;

    form.addEventListener('submit', function () {
        var data = {
            username: form.username.value.trim(),
            password: form.password.value,
            csrf_token: cfg.csrfToken
        };
        if (cfg.captchaEnabled) data.captcha = form.captcha.value.trim();
        if (!data.username || !data.password) { showErr('请输入用户名和密码'); return; }
        btn.disabled = true;
        btn.textContent = '登录中…';
        var body = new URLSearchParams(data).toString();
        fetch(cfg.loginApi, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=utf-8' },
            body: body
        }).then(function (r) { return r.json(); }).then(function (res) {
            if (res && res.csrf_token) cfg.csrfToken = res.csrf_token;
            if (res && res.success) {
                location.href = res.redirect || '<?= PEAR_BASE ?>/index.php';
                return;
            }
            showErr((res && res.message) || '登录失败，请重试');
            if (res && res.refreshCaptcha) refreshCaptcha();
            btn.disabled = false;
            btn.textContent = '登 录';
        }).catch(function () {
            showErr('网络异常，请稍后重试');
            btn.disabled = false;
            btn.textContent = '登 录';
        });
    });
    form.username.focus();
})();
</script>
</body>
</html>
