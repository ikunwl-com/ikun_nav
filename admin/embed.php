<?php
/**
 * admin-native 统一外壳的「配置页」整页承载器（手写皮肤）
 *
 * 承载三类「服务端整页渲染」页面：
 *   1. 插件配置页  /admin/plugin.php?p=X   →  embed.php?p=X
 *   2. 主题设置页  /admin/theme.php?name=X →  embed.php?name=X
 *   3. 扩展设置聚合页（插件经 admin_settings_tabs 钩子注入）→ embed.php?settings=1
 * 它们依赖旧式后台样式（.card/.btn/.data-table 等），由 assets/admin/css/embed.css
 * 以皮肤令牌整体重绘为当前绿色设计系统，表单 POST 后 redirect() 到写死的 /admin/...。
 *
 * 与旧版差异（本次改造）：
 *   - 不再作为 iframe 内容被嵌；侧栏「扩展功能」直接整页跳转到本页。
 *   - 本页复用 admin-native 统一外壳（nativeSidebar / nativeTopbar + app.css），
 *     与手写页风格一致；旧组件样式经 css/embed.css 桥接为绿色主题。
 *   - 登录失效直接跳登录页（带 redirect 回跳），不再依赖父窗口。
 *
 * core/、admin/、plugins/、templates/ 均不改动。
 */
require_once __DIR__ . '/bootstrap.php';

pearRequireLoginPage();

// 承载的插件/主题 admin.php 依赖 admin/bootstrap.php 的 adminAlert() 与 $currentPage 全局。
// 上面已确保登录态，这里再次引入不会触发跳转；只复用其函数/变量，不调用 adminHeader/adminFooter
// （外壳由本文件的 nativeSidebar/nativeTopbar 统一提供）。
$currentPage = '';                 // 侧边栏高亮标识占位（旧页面可能引用）
require_once __DIR__ . '/../admin/bootstrap.php';

$siteName  = setting('site_name') ?: '懒人导航';
$adminUser = $_SESSION['admin_username'] ?? 'admin';
$csrfToken = $_SESSION['csrf_token'] ?? '';

$settingsMode = !empty($_GET['settings']);

// ====== 统一改写 302 Location：兼容旧 /admin/ 输入并指回当前外壳 ======
header_register_callback(function () {
    foreach (headers_list() as $h) {
        if (stripos($h, 'Location:') !== 0) continue;
        $url = trim(substr($h, strlen('Location:')));
        $new = $url;
        if (preg_match('#^/admin/(plugin|theme)\.php#', $url)) {
            $new = preg_replace('#^/admin/(plugin|theme)\.php#', PEAR_BASE . '/embed.php', $url);
        } elseif (preg_match('#^/admin/settings\.php(\?.*)?$#', $url, $m)) {
            $qs = isset($m[1]) ? substr($m[1], 1) : '';
            $new = PEAR_BASE . '/embed.php?settings=1' . ($qs !== '' ? '&' . $qs : '');
        }
        if ($new !== $url) {
            header_remove('Location');
            header('Location: ' . $new);
        }
    }
});

// ====== settings 模式 POST：直接委托原生 admin/settings.php 处理（逻辑零复制）======
if ($settingsMode && strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    require __DIR__ . '/../admin/settings.php';
    exit;
}

// ====== 模式判定 ======
$embedType  = '';
$embedName  = '';
$embedFile  = '';
$pageTitle  = '';
$embedError = '';
$activeTab  = '';
$frameKey   = (string)($_GET['frame'] ?? '');

// settings 模式下，可配置 tab 完全由插件注册的 admin_settings_nav 钩子决定（v1/v2 自适应，
// 不再硬编码插件名表）。先试探性捕获一次 nav 输出，解析出真实存在的 tab id 列表。
$registeredTabs = [];
if ($settingsMode && Plugin::hasHook('admin_settings_nav')) {
    ob_start();
    Plugin::hook('admin_settings_nav', ['__probe__']);
    $navProbe = (string)ob_get_clean();
    if (preg_match_all('/#tab-([a-z0-9\-_]+)/i', $navProbe, $mm)) {
        $registeredTabs = array_values(array_unique($mm[1]));
    }
}

if ($settingsMode) {
    $embedType = 'settings';
    $pageTitle = '扩展设置';
    if ($frameKey === '') $frameKey = 'ext-settings';
    if (empty($registeredTabs)) {
        // v2 内置插件（广告/友链收录/邮箱通知等）已改走各自的插件配置页（见侧栏「扩展功能」逐项），
        // 不再向此处注入聚合 Tab。此处仅在第三方插件注册 admin_settings_nav 时才有内容。
        $embedError = '当前没有需要在此聚合配置的扩展项。各插件的独立设置请前往左侧「扩展功能」分组中对应的配置页；'
                    . '若已启用向此处注入面板的第三方插件，其设置项将自动显示在此。';
    } else {
        $reqTab = (string)($_GET['tab'] ?? '');
        if ($reqTab !== '' && in_array($reqTab, $registeredTabs, true)) {
            $activeTab = $reqTab;
        } else {
            $activeTab = $registeredTabs[0];
        }
    }
} elseif (!empty($_GET['p'])) {
    $embedType = 'plugin';
    $embedName = $_GET['p'];
    if ($frameKey === '') $frameKey = 'plug-' . $embedName;
    if (!preg_match('/^[a-z0-9\-]+$/', $embedName)) {
        $embedError = '无效的插件名称';
    } elseif (!Plugin::isEnabled($embedName)) {
        $embedError = '插件未启用或不存在，请先在「插件管理」中启用';
    } else {
        $embedFile  = __DIR__ . '/../plugins/' . $embedName . '/admin.php';
        $realPath   = realpath($embedFile);
        $pluginsDir = realpath(__DIR__ . '/../plugins');
        if (!$realPath || !$pluginsDir || strpos($realPath, $pluginsDir) !== 0) {
            $embedError = '插件路径非法';
            $embedFile  = '';
        } elseif (!is_file($embedFile)) {
            $embedError = '该插件没有后台管理页面';
            $embedFile  = '';
        } else {
            $info      = Plugin::getInfo($embedName);
            $pageTitle = $info['title'] ?? '插件配置';
        }
    }
} elseif (!empty($_GET['name'])) {
    $embedType = 'theme';
    $embedName = $_GET['name'];
    if ($frameKey === '') $frameKey = 'theme-' . $embedName;
    if (!preg_match('/^[a-zA-Z0-9\-_]+$/', $embedName)) {
        $embedError = '无效的主题名称';
    } elseif (Theme::current() !== $embedName || !Theme::exists($embedName)) {
        $embedError = '该主题未在使用中，请先切换到该主题后再进行设置';
    } else {
        $embedFile  = __DIR__ . '/../templates/' . $embedName . '/admin.php';
        $realPath     = realpath($embedFile);
        $templatesDir = realpath(__DIR__ . '/../templates');
        if (!$realPath || !$templatesDir || strpos($realPath, $templatesDir) !== 0) {
            $embedError = '主题路径非法';
            $embedFile  = '';
        } elseif (!is_file($embedFile)) {
            $embedError = '该主题没有后台设置页';
            $embedFile  = '';
        } else {
            $info      = Theme::getInfo($embedName);
            $pageTitle = ($info['title'] ?? $embedName) . ' · 主题设置';
        }
    }
} else {
    $embedError = '缺少参数：请用 ?p=插件名、?name=主题名 或 ?settings=1 访问';
}

// settings 模式 GET：读取 PRG 回跳携带的消息
$settingsMsg = '';
$settingsMsgType = 'success';
if ($settingsMode && $embedError === '') {
    if (isset($_GET['ok'])) {
        $settingsMsg = Security::cleanString($_GET['ok']);
    } elseif (isset($_GET['err'])) {
        $settingsMsg = Security::cleanString($_GET['err']);
        $settingsMsgType = 'error';
    } elseif (isset($_GET['msg']) && $_GET['msg'] === 'csrf') {
        $settingsMsg = 'CSRF验证失败，请重试';
        $settingsMsgType = 'error';
    }
}

// 正文输出缓冲 + 自链接改写
ob_start();

// 静态资源位于后台目录的同级 assets/，兼容子目录部署（如 /project/admin）。
$assetBase = rtrim(str_replace('\\', '/', dirname(PEAR_BASE)), '/') . '/assets';
$cssVer    = @filemtime(__DIR__ . '/../assets/admin/css/app.css');
$embedCssV = @filemtime(__DIR__ . '/../assets/admin/css/embed.css');
$appJsV    = @filemtime(__DIR__ . '/../assets/admin/js/app.js');
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title><?= Security::e($pageTitle ?: '配置') ?> - <?= Security::e($siteName) ?></title>
<link rel="stylesheet" href="<?= $assetBase ?>/css/tabler-icons.css">
<link rel="stylesheet" href="<?= $assetBase ?>/admin/css/app.css?v=<?= (int)$cssVer ?>">
<link rel="stylesheet" href="<?= $assetBase ?>/admin/css/embed.css?v=<?= (int)$embedCssV ?>">
</head>
<body>
<div class="n-shell">
    <?= nativeSidebar($siteName, $frameKey) ?>
    <div class="n-main">
        <?= nativeTopbar($pageTitle ?: '配置', $adminUser) ?>
        <main class="n-body">
            <div class="embed-body">
                <input type="hidden" id="csrfToken" value="<?= Security::eAttr($csrfToken) ?>">
<?php
if ($embedError !== '') {
    echo '<div class="n-card"><div class="n-card-bd" style="text-align:center;padding:56px 16px;color:var(--n-text-3)">'
       . Security::e($embedError) . '<div style="margin-top:16px"><a class="n-btn n-btn-primary n-btn-sm" href="'
       . PEAR_BASE . '/index.php#/plugins">返回后台</a></div></div></div>';
} elseif ($settingsMode) {
    if ($settingsMsg !== '') {
        adminAlert($settingsMsg, $settingsMsgType);
    }
    echo '<div class="settings-tabs">';
    Plugin::hook('admin_settings_nav', [$activeTab]);
    echo '</div>';
    Plugin::hook('admin_settings_tabs', [$activeTab]);
} elseif ($embedFile !== '') {
    require $embedFile;
}
?>
            </div>
        </main>
    </div>
</div>
<?php if ($settingsMode && $embedError === ''): ?>
<script>
// 复刻原 admin/settings.php 的三个纯 UI 辅助函数（注入面板 onclick 依赖）
function switchTab(tabId, el) {
    document.querySelectorAll('.tab-panel').forEach(function (p) { p.classList.remove('active'); });
    var target = document.getElementById('tab-' + tabId);
    if (target) target.classList.add('active');
    document.querySelectorAll('.settings-tab').forEach(function (t) { t.classList.remove('active'); });
    if (el) el.classList.add('active');
    if (history.replaceState) history.replaceState(null, null, '#tab-' + tabId);
    var alertEl = document.getElementById('auto-alert');
    if (alertEl) { alertEl.style.opacity = '0'; setTimeout(function () { alertEl.style.display = 'none'; }, 500); }
}
function copyCode(id, btn) {
    var code = document.getElementById(id);
    if (!code) return;
    var text = code.innerText || code.textContent;
    function done() { var o = btn.innerHTML; btn.innerHTML = '<i class="ti ti-check"></i> 已复制'; setTimeout(function () { btn.innerHTML = o; }, 2000); }
    if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(text).then(done); }
    else { var ta = document.createElement('textarea'); ta.value = text; document.body.appendChild(ta); ta.select(); try { document.execCommand('copy'); } catch (e) {} document.body.removeChild(ta); done(); }
}
function toggleRewriteFields(el) {
    var fields = document.getElementById('rewrite-url-fields');
    var rules = document.getElementById('rewrite-server-rules');
    if (!fields) return;
    if (el.value === 'dynamic') { fields.style.display = 'none'; if (rules) rules.style.display = 'none'; }
    else { fields.style.display = ''; if (rules) rules.style.display = ''; }
}
(function () {
    var mode = document.querySelector('input[name="rewrite_mode"]:checked');
    if (mode) toggleRewriteFields(mode);
    document.querySelectorAll('.settings-tabs a.settings-tab').forEach(function (a) {
        a.addEventListener('click', function (e) {
            e.preventDefault();
            switchTab(a.getAttribute('href').replace('#tab-', ''), a);
            window.scrollTo(0, 0);
        });
    });
})();
</script>
<?php endif; ?>
<script>
window.NAV_CFG = {
    base: <?= json_encode(PEAR_BASE) ?>,
    apiBase: <?= json_encode(PEAR_BASE . '/api') ?>,
    csrfToken: <?= json_encode($csrfToken) ?>,
    user: <?= json_encode($adminUser) ?>,
    siteName: <?= json_encode($siteName) ?>
};
</script>
<script src="<?= $assetBase ?>/admin/js/app.js?v=<?= (int)$appJsV ?>"></script>
<script>
(function () {
    // 统一外壳交互：抽屉、退出登录（与 index.php 行为一致）
    var burger = document.getElementById('n-burger');
    var mask   = document.getElementById('n-mask');
    if (burger) burger.addEventListener('click', NAV.openDrawer);
    if (mask)   mask.addEventListener('click', NAV.closeDrawer);
    var lo = document.getElementById('n-logout');
    if (lo) lo.addEventListener('click', function () {
        NAV.confirm({ title: '退出登录', message: '确定退出当前账号？', okText: '退出', danger: true }, function () {
            NAV.post(NAV.apiBase + '/logout.php', {}).then(function (res) {
                location.href = (res && res.redirect) ? res.redirect : NAV.base + '/login.php';
            }).catch(function () { location.href = NAV.base + '/login.php'; });
        });
    });

    // 侧栏中指向 SPA 的链接（#/xxx）在本页是跨页 → 交回 index.php
    document.querySelectorAll('.n-mi[data-route]').forEach(function (a) {
        a.addEventListener('click', function (e) {
            e.preventDefault();
            location.href = '<?= PEAR_BASE ?>/index.php' + a.getAttribute('href');
        });
    });

    // 指向原始后台其它页面的链接 → 改指手写皮肤对应入口，避免离开本风格
    document.addEventListener('click', function (e) {
        var a = e.target && e.target.closest ? e.target.closest('a[href^="/admin/"]') : null;
        if (!a) return;
        var href = a.getAttribute('href');
        if (href.indexOf('<?= PEAR_BASE ?>/embed.php') === 0) return;
        var m;
        if ((m = href.match(/^\/admin\/(plugin|theme)\.php/))) {
            e.preventDefault();
            location.href = '<?= PEAR_BASE ?>/embed.php' + href.slice('/admin'.length);
        } else if ((m = href.match(/^\/admin\/(\w+\.php)/))) {
            a.setAttribute('href', '<?= PEAR_BASE ?>/index.php');
        }
    }, true);

    // 原生表单 submit 时刷新 CSRF 隐藏域已由 PRG 整页回跳保证，无需 postMessage
})();
</script>
</body>
</html>
<?php
$html = ob_get_clean();
$html = preg_replace_callback('#/admin/(plugin|theme)\.php#', function ($m) {
    return PEAR_BASE . '/embed.php';
}, $html);
if ($settingsMode) {
    $html = preg_replace_callback('#/admin/settings\.php#', function () {
        return PEAR_BASE . '/embed.php?settings=1';
    }, $html);
}
echo $html;
