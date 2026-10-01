<?php
/**
 * admin-native 后台引导（手写皮肤，无第三方前端框架）
 *
 * 复用懒人导航 core 的模型层与安全层，后台为「自研极简前端 + PHP 返回 JSON」。
 * 与 admin/、admin-pear/ 并存，互不影响。
 *
 * 说明：为最大化复用 admin-pear 已验证的 JSON 接口（api/*.php 原样拷贝），
 * 引导函数沿用 pearJson / pearRequireLoginApi 等名称，仅基路径指向本目录。
 */
require_once __DIR__ . '/../core/bootstrap.php';

// 未安装跳转安装向导
if (!isInstalled()) {
    redirect('/install/');
}

// 开启会话
Security::initSession();

/** 后台基路径：按当前脚本目录识别，兼容 /admin/、/admin-native/ 等部署目录。 */
if (!defined('PEAR_BASE')) {
    $scriptPath = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $basePath = rtrim(str_replace('\\', '/', dirname($scriptPath)), '/');
    if (substr($basePath, -4) === '/api') $basePath = dirname($basePath);
    define('PEAR_BASE', ($basePath !== '' && $basePath !== '.') ? $basePath : '/admin');
}

/**
 * API 登录校验：未登录 / 过期时返回 401 JSON（供 ajax 调用）
 */
function pearRequireLoginApi(): void
{
    if (!isset($_SESSION['admin_id'])) {
        pearJson(['code' => 401, 'success' => false, 'message' => '未登录或登录已过期'], 401);
    }
    $timeout = (int)setting('session_timeout', 3600);
    if (Security::isSessionExpired($timeout)) {
        session_destroy();
        pearJson(['code' => 401, 'success' => false, 'message' => '登录已过期，请重新登录'], 401);
    }
}

/**
 * 页面级登录校验：未登录时重定向到登录页（供 HTML 外壳调用）
 */
function pearRequireLoginPage(): void
{
    if (!isset($_SESSION['admin_id'])) {
        $current = $_SERVER['REQUEST_URI'] ?? (PEAR_BASE . '/');
        if (strpos($current, 'login.php') === false) {
            $_SESSION['redirect_after_login'] = $current;
        }
        redirect(PEAR_BASE . '/login.php');
    }
    $timeout = (int)setting('session_timeout', 3600);
    if (Security::isSessionExpired($timeout)) {
        session_destroy();
        redirect(PEAR_BASE . '/login.php?msg=timeout');
    }
    if (empty($_SESSION['csrf_token'])) {
        Security::generateCSRFToken();
    }
}

/**
 * 统一 JSON 输出，自动附加最新 CSRF Token。
 *
 * Security::verifyCSRFToken() 校验成功后会轮换 token（滑动窗口只保留上一个），
 * 因此每个响应都回传当前 token，前端据此滚动更新，避免连续 POST 断链。
 */
function pearJson($data, int $status = 200): void
{
    if (is_array($data)) {
        $data['csrf_token'] = Security::generateCSRFToken();
    }
    Security::jsonOutput($data, $status);
}

/**
 * 校验写操作的 CSRF Token，失败直接返回 403 JSON。
 */
function pearVerifyCsrf(): void
{
    $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!Security::verifyCSRFToken($token)) {
        pearJson(['code' => 403, 'success' => false, 'message' => '表单验证失败，请刷新页面重试'], 403);
    }
}

/** 兼容旧后台插件的提示输出，供 embed.php 承载的 admin.php 使用。 */
if (!function_exists('adminAlert')) {
    function adminAlert(string $message, string $type = 'success'): void
    {
        $allowed = ['success', 'error', 'warning', 'info'];
        $type = in_array($type, $allowed, true) ? $type : 'info';
        echo '<div class="n-alert n-alert-' . $type . '">' . Security::e($message) . '</div>';
    }
}

/**
 * 静态片段版本号：pages/*.html 为静态文件会被浏览器启发式缓存，
 * 用文件 mtime 生成 ?v= 追加到 URL，文件一变 URL 就变，强制刷新缓存。
 */
function nativePageUrl(string $file): string
{
    $path = __DIR__ . '/pages/' . $file;
    $v    = @filemtime($path);
    return PEAR_BASE . '/pages/' . $file . ($v ? '?v=' . $v : '');
}

/**
 * 归一化的扁平菜单项，供侧栏渲染（index.php 与 embed.php 共用，保证风格一致）：
 *   ['group','key','title','icon','href','spa'=>bool,'url'=>?,'js'=>?]
 * spa=true 表示 SPA 内片段页（hash 路由，href="#/key"，url 指向 pages/*.html）；
 * spa=false 表示整页跳转的配置页（href 指向 embed.php）。
 */
function extractMenuItems(): array
{
    $base = PEAR_BASE;
    $out  = [];

    // SPA 页面：key => [title, icon, file, js?]
    $spaPages = [
        ['导航管理', 'console',     '仪表盘',   'dashboard', 'console.html'],
        ['导航管理', 'sites',       '站点管理', 'globe',     'sites.html'],
        ['导航管理', 'categories',  '分类管理', 'folder',    'categories.html'],
        ['导航管理', 'modules',     '模块管理', 'blocks',    'modules.html'],
        ['导航管理', 'feedback',    '用户反馈', 'mail',      'feedback.html'],
        ['导航管理', 'friendlinks', '友情链接', 'link',      'friendlinks.html'],
        ['导航管理', 'review',      '提交审核', 'form',      'review.html'],
        ['导航管理', 'featured',    '推荐管理', 'star',      'featured.html'],
        ['导航管理', 'analytics',   '数据统计', 'chart',     'analytics.html'],
        ['系统管理', 'settings',    '基础设置', 'settings',  'settings.html'],
        ['系统管理', 'logs',        '操作日志', 'list',      'logs.html'],
        ['系统管理', 'themes',      '主题管理', 'theme',     'themes.html'],
        ['系统管理', 'plugins',     '插件管理', 'plugin',    'plugins.html'],
        ['系统管理', 'appcenter',   '应用中心', 'rocket',    'appcenter.html'],
        ['系统管理', 'apikeys',     'API 密钥', 'key',       'api_keys.html'],
        ['系统管理', 'update',      '程序更新', 'refresh',   'update.html'],
    ];
    foreach ($spaPages as $p) {
        [$group, $key, $title, $icon, $file] = $p;
        $exists = is_file(__DIR__ . '/pages/' . $file);
        $out[] = [
            'group' => $group, 'key' => $key, 'title' => $title, 'icon' => $icon,
            'href'  => '#/' . $key, 'spa' => true,
            'url'   => $exists ? nativePageUrl($file) : null,
        ];
    }

    // ===== 扩展功能（整页跳转 embed.php，原生壳承载） =====
    // 「扩展设置」入口：插件经 admin_settings_tabs 钩子注入的聚合设置面板，
    // 整页跳转 embed.php?settings=1（有注册钩子的插件启用时才显示）。
    if (Plugin::hasHook('admin_settings_tabs')) {
        $out[] = ['group' => '扩展功能', 'key' => 'ext-settings', 'title' => '扩展设置',
            'icon' => 'settings', 'href' => $base . '/embed.php?settings=1&frame=ext-settings',
            'spa' => false, 'url' => null];
    }
    $allPlugins = Plugin::scan();
    uasort($allPlugins, function ($a, $b) {
        $ae = !empty($a['enabled']);
        $be = !empty($b['enabled']);
        if ($ae !== $be) return $ae ? -1 : 1;
        return strcmp($a['name'] ?? '', $b['name'] ?? '');
    });
    foreach ($allPlugins as $pName => $pInfo) {
        if (empty($pInfo['enabled'])) continue;
        // v2 已将 appcenter 插件并入核心（pages/appcenter.html SPA 页），仅当核心版页面存在时才去重
        if ($pName === 'appcenter' && is_file(__DIR__ . '/pages/appcenter.html')) continue;
        $dir = $pInfo['dir'] ?? '';
        if ($dir === '' || !is_file($dir . '/admin.php')) continue;
        $out[] = ['group' => '扩展功能', 'key' => 'plug-' . $pName, 'title' => $pInfo['title'] ?? $pInfo['name'] ?? $pName,
            'icon' => 'plugin', 'href' => $base . '/embed.php?p=' . rawurlencode($pName) . '&frame=plug-' . rawurlencode($pName),
            'spa' => false, 'url' => null];
    }
    $curTheme = Theme::current();
    if ($curTheme !== '' && Theme::hasSettingsPage($curTheme)) {
        $tInfo = Theme::getInfo($curTheme);
        $out[] = ['group' => '扩展功能', 'key' => 'theme-' . $curTheme, 'title' => ($tInfo['title'] ?? $curTheme) . '设置',
            'icon' => 'theme', 'href' => $base . '/embed.php?name=' . rawurlencode($curTheme) . '&frame=theme-' . rawurlencode($curTheme),
            'spa' => false, 'url' => null];
    }
    return $out;
}

/**
 * 统一侧边栏外壳渲染（index.php 与 embed.php 共用，确保「主题/插件配置页」与手写页风格一致）。
 * $activeKey：当前高亮项的 key（SPA 传当前 route；配置页传 frame 标识）。SPA 外壳传 null，
 * 由前端 hash 路由自行高亮。
 */
function nativeSidebar(string $siteName, ?string $activeKey = null): string
{
    $items  = extractMenuItems();
    $groups = [];
    foreach ($items as $it) {
        $groups[$it['group']][] = $it;
    }

    // 当前高亮项所在的分组：插件 / 主题配置页（embed.php）的高亮项在「扩展功能」组，
    // 必须让**那一组**默认展开 —— 否则打开插件配置时，侧边栏里代表当前页的那一项是收起来的。
    // 服务端先标对（JS 未执行时也不会整列收起），前端 initMenuGroups() 再按同一规则确认一次。
    $activeGroup = '';
    if ($activeKey !== null && $activeKey !== '') {
        foreach ($items as $it) {
            if ($it['key'] === $activeKey) {
                $activeGroup = $it['group'];
                break;
            }
        }
    }
    $html  = '<aside class="n-side" id="n-side">'
           . '<a class="n-side-brand" href="' . PEAR_BASE . '/index.php">'
           . '<span class="n-brand-dot">导</span><span>' . Security::e($siteName) . '</span></a>'
           . '<nav class="n-side-menu">';
    foreach ($groups as $gtitle => $list) {
        $groupKey = 'nav-group-' . substr(md5($gtitle), 0, 8);
        // 没有高亮项时（SPA 外壳，路由在 hash 里，服务端算不出来）展开**第一组**，
        // 之后由前端按 hash 路由自行切换。始终保证恰好有一组带 data-open，
        // 避免 JS 没跑起来时侧边栏整列收起。
        $firstGroup = array_keys($groups)[0] ?? '';
        $groupOpen = ($activeGroup !== '') ? ($gtitle === $activeGroup) : ($gtitle === $firstGroup);
        // data-open 是服务端给出的「这一组该展开」的权威标记（CSS 认它，JS 只是跟随）
        $html .= '<section class="n-mg"' . ($groupOpen ? ' data-open="1"' : '') . ' data-nav-group="' . Security::eAttr($groupKey) . '">';
        $html .= '<button type="button" class="n-mg-title" aria-expanded="' . ($groupOpen ? 'true' : 'false') . '"><span>' . Security::e($gtitle) . '</span><span class="n-mg-arrow" aria-hidden="true">⌄</span></button>';
        $html .= '<div class="n-mg-items">';
        foreach ($list as $it) {
            $key = $it['key'];
            $isOn = ($activeKey !== null && $activeKey === $key);
            $cls = 'n-mi' . ($isOn ? ' on' : '');
            $href = $it['href'];
            $dataAtt = $it['spa'] ? ' data-route="' . Security::eAttr($key) . '"' : '';
            $badge = $key === 'update' ? '<span class="n-side-dot" aria-label="发现新版本"' . (empty($_SESSION['has_new_version']) ? ' hidden' : '') . '></span>' : '';
            $html .= '<a class="' . $cls . '" href="' . Security::eAttr($href) . '"' . $dataAtt . '><i class="n-mic" data-icon="' . Security::eAttr($it['icon']) . '"></i><span>' . Security::e($it['title']) . '</span>' . $badge . '</a>';
        }
        $html .= '</div></section>';
    }
    $html .= '</nav></aside><span class="n-mask" id="n-mask"></span>';
    return $html;
}

/**
 * 统一顶栏外壳渲染（含返回前台、用户名、退出）。
 * $title：当前页标题文本。
 */
function nativeTopbar(string $title, string $adminUser, bool $titleDynamic = false): string
{
    $titleAttr = $titleDynamic ? ' id="n-head-title"' : '';
    return '<header class="n-head">'
         . '<button class="n-burger" id="n-burger" aria-label="菜单"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg></button>'
         . '<span class="n-head-title"' . $titleAttr . '>' . Security::e($title) . '</span>'
         . '<div class="n-head-right">'
         . '<a href="/" target="_blank" class="n-btn n-btn-text n-btn-sm" rel="noopener">前台首页</a>'
         . '<span class="n-avatar" title="' . Security::eAttr($adminUser) . '">' . Security::e(mb_substr($adminUser, 0, 1)) . '</span>'
         . '<span class="n-hide-xs" style="font-size:12.5px">' . Security::e($adminUser) . '</span>'
         . '<button class="n-btn n-btn-text n-btn-sm" id="n-logout" title="退出登录"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h4M16 8l4 4-4 4M20 12H10"/></svg></button>'
         . '</div></header>';
}
