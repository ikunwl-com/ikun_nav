<?php
/**
 * 友链来访自动收录插件 - 主文件
 * 检测 Referer 来源，验证对方是否挂了本站友链，通过后自动收录
 *
 * 此插件从现有 footer.php 中的自动收录代码和 AutoLinkModel 拆分而来。
 *
 * 配置项（plugin_ 前缀统一，Plugin::config('auto-link', ...) 读写）：
 *   plugin_auto-link_enable           - 是否开启
 *   plugin_auto-link_need_review      - 收录后是否需要审核
 *   plugin_auto-link_default_category - 默认收录分类
 *   plugin_auto-link_banned_words     - 违禁词黑名单
 *   （旧版无前缀 autolink_* 键由升级脚本迁移）
 *
 * 前台钩子：
 *   after_footer - 异步检测 Referer 并触发收录
 */

if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Forbidden');
}

// ========== 插件自治：AutoLinkModel 由 core/ 迁入本插件目录 ==========
// 核心不再持有插件专属模型，类仅在插件启用时随 include.php 加载
require_once __DIR__ . '/AutoLinkModel.php';
// 内部 API 端点（api/?endpoint=auto-link）同样迁入插件，由本文件注册到核心路由
require_once __DIR__ . '/api_endpoints.php';

// ========== 日志频道：autolink 由本插件声明，核心不写死 ==========
Plugin::addFilter('log_channels', function (array $groups): array {
    $groups['友链自动收录'] = [
        'autolink' => '自动收录全流程（抓取 / 回链 / TDK / 收录 / 拦截原因）',
    ];
    return $groups;
});

// ========== 前台钩子：异步检测 Referer ==========
Plugin::registerHook('after_footer', function () {
    // 读取插件配置（plugin_auto-link_enable）
    if (Plugin::config('auto-link', 'enable', '0') !== '1') {
        return;
    }
    // 站点详情页 = 收录证书落地页：访客点徽章/友链进来，这次访问记到被访问的站头上，
    // 不再按“来路”去收录挂徽章的第三方站——否则首页抢到第一位的会是来路域名而不是这个站
    $pageSiteId = (int)($GLOBALS['navSiteId'] ?? 0);
    if ($pageSiteId > 0) {
        (new AutoLinkModel())->recordPageVisit($pageSiteId);
        return;
    }

    // 首页等普通页面：先同步处理“已收录站回访”——只写一个时间戳、不抓外网，页面渲染时立即生效，
    // 不再依赖前端 2 秒后的图片请求（访客提前跳走、浏览器拦图片都会漏记）；新站才交给异步 JS
    $autoLink = new AutoLinkModel();
    if ($autoLink->recordRefererVisit()) {
        return;
    }
    ?>
<!-- 友链自动收录插件：异步检测 Referer，不影响页面加载 -->
<script>
(function(){
    var referer = '<?php
        $autoLinkReferer = '';
        if (!empty($_SERVER['HTTP_REFERER'])) {
            $refDomain = Security::extractDomain($_SERVER['HTTP_REFERER']);
            $selfHost  = preg_replace('/^www\./i', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
            $sePattern = '/(baidu\.com|google\.com|bing\.com|sogou\.com|so\.com|yahoo\.com|yandex\.com|duckduckgo\.com|baiducontent\.com)$/i';
            if (strcasecmp($refDomain, $selfHost) !== 0 && !preg_match($sePattern, $refDomain)) {
                $autoLinkReferer = $_SERVER['HTTP_REFERER'];
            }
        }
        echo rawurlencode($autoLinkReferer);
    ?>';
    if (!referer) return;
    setTimeout(function(){
        try {
            var img = new Image();
            img.src = '/api/?endpoint=auto-link&ref=' + referer + '&_t=' + Date.now();
        } catch(e) {}
    }, 2000);
})();
</script>
<?php
});
