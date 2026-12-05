<?php
/**
 * admin-native 后台外壳（手写皮肤 · 经典内容切换，无多标签/无框架）
 *
 * 服务端渲染侧边菜单与顶栏；内容区由 js/app.js 的 router 以 fetch 片段方式切换，
 * 所有数据操作走 api/*.php JSON 接口（CSRF 随响应滚动）。
 *
 * 「扩展功能」组（插件 / 主题 / 扩展设置）不再用 iframe，点击侧栏直接整页跳转到
 * 统一外壳的 embed.php —— 该页与本页共用 nativeSidebar()/nativeTopbar()，风格一致。
 */
require_once __DIR__ . '/bootstrap.php';

pearRequireLoginPage();

$siteName    = setting('site_name') ?: '懒人导航';
$adminUser   = $_SESSION['admin_username'] ?? 'admin';
$csrfToken   = $_SESSION['csrf_token'] ?? '';

// 路由表：仅 SPA 片段页（hash 切换）。配置页走整页跳转，不进入路由表。
$routes = [];
foreach (extractMenuItems() as $it) {
    if (!$it['spa']) continue;
    $key = $it['key'];
    if ($it['url'] === null) {
        $routes[$key] = ['page' => $key, 'title' => $it['title'], 'icon' => $it['icon'], 'placeholder' => true];
    } else {
        $routes[$key] = ['page' => $key, 'title' => $it['title'], 'icon' => $it['icon'], 'url' => $it['url']];
    }
}
$defaultRoute = isset($routes['console']) ? 'console' : array_key_first($routes);
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title><?= Security::e($siteName) ?> · 管理后台</title>
<link rel="stylesheet" href="/assets/admin/css/app.css?v=<?php $c=__DIR__.'/../assets/admin/css/app.css'; echo @filemtime($c) ?: time(); ?>">
<script>if (window.self != window.top) { top.location.reload(); }</script>
</head>
<body>
<div class="n-shell">
    <?= nativeSidebar($siteName, null) ?>

    <div class="n-main">
        <?= nativeTopbar('', $adminUser, true) ?>
        <main class="n-body" id="n-content"></main>
    </div>
</div>

<script>
window.NAV_CFG = {
    base: <?= json_encode(PEAR_BASE) ?>,
    apiBase: <?= json_encode(PEAR_BASE . '/api') ?>,
    csrfToken: <?= json_encode($csrfToken) ?>,
    user: <?= json_encode($adminUser) ?>,
    siteName: <?= json_encode($siteName) ?>
};
window.NAV_ROUTES = <?= json_encode($routes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
window.NAV_DEFAULT_ROUTE = <?= json_encode($defaultRoute) ?>;
</script>
<script src="/assets/admin/js/app.js?v=<?php $c=__DIR__.'/../assets/admin/js/app.js'; echo @filemtime($c) ?: time(); ?>"></script>
<script>
(function () {
    var routes = window.NAV_ROUTES || {};
    var rt = NAV.router({ pages: routes });

    function currentRoute() {
        var h = (location.hash || '').replace(/^#\//, '');
        // 支持 #/sites?edit=123 形式的跨页深链（如「用户反馈」跳站点编辑）
        var qi = h.indexOf('?');
        window.NAV_ROUTE_QUERY = qi >= 0 ? h.slice(qi + 1) : '';
        if (qi >= 0) h = h.slice(0, qi);
        return routes[h] ? h : null;
    }
    function navigate() {
        var r = currentRoute() || window.NAV_DEFAULT_ROUTE;
        if (!routes[r]) return;
        var q = window.NAV_ROUTE_QUERY;
        rt.go(r, false);
        var want = '#/' + r + (q ? '?' + q : '');
        if (location.hash !== want) history.replaceState(null, '', want);
    }
    // 用 data-route 绑定 SPA 菜单点击（配置项无 data-route，浏览器默认整页跳转）
    document.querySelectorAll('.n-mi[data-route]').forEach(function (m) {
        m.addEventListener('click', function (e) {
            e.preventDefault();
            var r = m.getAttribute('data-route');
            if (location.hash === '#/' + r) { rt.go(r, false); }
            else { location.hash = '#/' + r; }
        });
    });
    window.addEventListener('hashchange', navigate);

    // 移动端抽屉
    document.getElementById('n-burger').addEventListener('click', NAV.openDrawer);
    document.getElementById('n-mask').addEventListener('click', NAV.closeDrawer);

    // 退出登录
    document.getElementById('n-logout').addEventListener('click', function () {
        NAV.confirm({ title: '退出登录', message: '确定退出当前账号？', okText: '退出', danger: true }, function () {
            NAV.post(NAV.apiBase + '/logout.php', {}).then(function (res) {
                location.href = (res && res.redirect) ? res.redirect : NAV.base + '/login.php';
            }).catch(function () {
                location.href = NAV.base + '/login.php';
            });
        });
    });

    navigate();
})();
</script>
</body>
</html>
