<?php
/**
 * 友链自动收录插件 - 内部 API 端点
 *
 * 由 plugins/auto-link/include.php 通过 api_routes 过滤器注册到核心 API 路由，
 * 仅插件启用时生效。核心 api/index.php 不再包含友链收录业务代码。
 */

if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Forbidden');
}

/**
 * GET /api/?endpoint=auto-link
 * 前台首页 JS 异步调用，检测 Referer 并自动收录友链站点
 * 返回 1x1 透明 GIF（类似 pixel tracking），避免 CORS 问题
 */
function api_auto_link(): void
{
    // 返回透明 GIF 图片（pixel tracking 模式）
    header('Content-Type: image/gif');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');

    // 输出 1x1 透明 GIF
    echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');

    // 如果功能未开启，直接返回
    if (Plugin::config('auto-link', 'enable', '0') !== '1') {
        return;
    }

    // 连接数据库后可能抛异常，静默处理
    try {
        $autoLink = new AutoLinkModel();
        // 传入通过 URL 参数携带的原始来路（前台首页 JS 已预筛选）
        $refererOverride = $_GET['ref'] ?? '';
        $result = $autoLink->process($refererOverride);

        // 仅记录有意义的日志（跳过 no_referer / self / search_engine）
        $skipLog = ['no_referer', 'self', 'search_engine', 'disabled'];
        if (!in_array($result['action'], $skipLog, true)) {
            Logger::log('autolink', "[{$result['action']}] {$result['message']} IP=" . Security::getClientIP());
        }
    } catch (Throwable $e) {
        Logger::log('autolink', '自动收录异常：' . $e->getMessage());
    }
}

// ===== 端点注册：插件启用后随 include.php 加载本文件自动生效 =====
Plugin::addFilter('api_routes', function (array $routes): array {
    $routes['auto-link'] = ['GET', 'api_auto_link'];
    return $routes;
});
