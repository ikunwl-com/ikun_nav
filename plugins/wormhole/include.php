<?php
/**
 * 虫洞联盟插件 - 主文件
 * 提供侧边栏入口、联盟统计显示
 *
 * 配置项：
 *   plugin_wormhole_rate_limit - 虫洞联盟自动加入频率限制（次/小时，默认1）
 *
 * 前台钩子：
 *   sidebar_bottom  - 侧边栏底部显示虫洞入口（含联盟站点数量）
 * 后台钩子：
 *   admin_sidebar   - 在后台侧边栏注入"虫洞联盟"管理导航
 */

if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Direct access denied');
}

// ========== 插件自治：模型 / 端点 / 检测脚本全部收归本插件 ==========
require_once __DIR__ . '/WormholeModel.php';
require_once __DIR__ . '/api_endpoints.php';

// ========== 钩子注册：仅在插件启用时注册 ==========
if (Plugin::isEnabled('wormhole')) {
    // 路由注册：伪静态 / 动态模式 / 后台格式设置三处自动生效
    // key 与核心保持一致（wormhole），已保存的 url_format_wormhole 设置无缝兼容
    Plugin::addFilter('rewrite_routes', function ($routes) {
        $routes['wormhole'] = [
            'format' => 'wormhole/',
            'page'   => 'wormhole',
            'label'  => '虫洞联盟页',
            'group'  => '虫洞联盟',
        ];
        return $routes;
    });

    // 自己认领渲染：以前这活儿由 core/Route.php 的 case 'wormhole' + Route::wormhole()
    // 代劳（写死虫洞名字），2026-09-20 改为插件自认领——插件一停用，路由消失、页面 404，
    // 核心里不再有任何一处出现 wormhole 这个词。
    Plugin::addFilter('route_dispatch', function ($handled, $route) {
        if ($handled) {
            return $handled;
        }
        if (($route['page'] ?? '') !== 'wormhole') {
            return null;
        }
        // 虫洞联盟前台是根目录独立页面（wormhole/index.php，自带完整 HTML/CSS/JS），
        // 不使用主题模板；这里只做入口转发。
        // 注：这个 URL 已经写进联盟成员的友链代码里（/wormhole/teleport.php?ref=），
        // 不能挪动目录位置，否则所有成员的友链全部失效。
        $entryFile = dirname(__DIR__, 2) . '/wormhole/index.php';
        if (is_file($entryFile)) {
            require $entryFile;
            return true;
        }
        Route::abort(404, '虫洞联盟页面不存在');
        return true;
    });

    // 自己贡献 sitemap URL：以前由 core/SitemapModel.php 判断本插件是否启用来决定是否收录，
    // 现在由插件自己说了算——插件停用，这条 URL 自动从 sitemap 里消失。
    Plugin::addFilter('sitemap_urls', function (array $urls): array {
        if (Plugin::config('wormhole', 'enable', '0') !== '1') {
            return $urls;
        }
        $urls[] = [
            'loc'        => SitemapModel::absoluteUrl(Rewrite::url('wormhole')),
            'lastmod'    => date('Y-m-d'),
            'changefreq' => 'weekly',
            'priority'   => 0.6,
        ];
        return $urls;
    });

    // 日志频道：虫洞相关频道由本插件声明，核心不写死（后台「基础设置 → 日志设置」自动出现）
    Plugin::addFilter('log_channels', function (array $groups): array {
        $groups['虫洞联盟'] = [
            'wormhole_join'    => '虫洞上报 / 加入联盟',
            'wormhole_check'   => '虫洞每日检测',
            'wormhole_model'   => '虫洞模型操作',
            'wormhole_display' => '联盟成员列表展示',
            'admin_wormhole'   => '后台联盟管理操作',
            // 注：admin_blacklist 已于 2026-09-19 收归核心（黑名单是核心安全能力，
            // 频道由 core/Logger.php 声明，插件不再重复登记）
        ];
        return $groups;
    });

    // 后台侧边栏钩子：注入虫洞联盟管理入口
    Plugin::registerHook('admin_sidebar', function () {
        $cls = ($GLOBALS['currentPage'] ?? '') === 'wormhole' ? 'active' : '';
        echo '<a href="' . Security::eAttr(adminUrl('plugin.php?p=wormhole')) . '" class="nav-item ' . $cls . '"><i class="ti ti-world-question"></i><span>虫洞联盟</span></a>';
    });

    // 底部导航：以前写死在 templates/default/footer.php 里判断是否启用本插件，
    // 2026-09-20 改为钩子注入（主题侧只留一个通用的 footer_nav 调用点）。
    Plugin::registerHook('footer_nav', function () {
        echo '<span class="sep">|</span>';
        echo '<a href="' . Theme::eAttr(Rewrite::url('wormhole')) . '" target="_blank" class="primary" title="探索全联盟站点">🌀 虫洞联盟</a>';
    });

    // 前台入口：配置选择器时在 before_footer 输出并移动到目标元素。
    Plugin::registerHook('sidebar_bottom', 'plugin_wormhole_sidebar', 10);
    Plugin::registerHook('before_footer', function () {
        if (trim((string)Plugin::config('wormhole', 'mount_selector', '')) === '') return;
        plugin_wormhole_sidebar(true);
    });
}

/** 输出虫洞联盟入口；选择器模式使用脚本挂载到主题指定元素。 */
function plugin_wormhole_sidebar(bool $selectorMode = false): void
{
    if (!$selectorMode && trim((string)Plugin::config('wormhole', 'mount_selector', '')) !== '') return;
    $wormholeModel = new WormholeModel();
    $stats = $wormholeModel->getStats();
    $memberCount = (int)($stats['total_count'] ?? 0);
    $wormholeUrl = Rewrite::url('wormhole');
    $link = '<a href="' . Theme::eAttr($wormholeUrl) . '" class="sidebar-item wormhole-link" title="点击探索全联盟随机站点"><i class="ti ti-world"></i><span>🌀 虫洞联盟</span><span class="wormhole-tag">' . ($memberCount > 0 ? $memberCount . '站' : '传送') . '</span></a>';
    $selector = trim((string)Plugin::config('wormhole', 'mount_selector', ''));
    if ($selectorMode && $selector !== '') {
        echo '<span class="plugin-mount-source plugin-wormhole-entry" hidden>' . $link . '</span>';
        echo '<script>(function(){var s=' . json_encode($selector, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';try{var t=document.querySelector(s),e=document.querySelector(".plugin-wormhole-entry");if(t&&e){t.appendChild(e.firstElementChild);e.remove();}}catch(x){}})();</script>';
    } else {
        echo '<div class="wormhole-entry">' . $link . '</div>';
    }

}
