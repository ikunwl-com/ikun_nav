<?php
/**
 * 核心 API 端点注册表
 *
 * 约定（与日志频道一致：谁的东西谁声明）：
 *   - 核心端点在 ApiRoutes::coreRoutes() 声明
 *   - 插件端点由插件通过 api_routes 过滤器注册（见 plugins/<插件>/api_endpoints.php）
 *   - api/index.php 只负责分发，不再出现端点字面量
 *
 * 每项格式：'端点' => [HTTP方法, 处理函数名, 是否豁免CSRF, 是否支持内部HMAC签名]
 * 第三、四项省略即：需要 CSRF、不支持内部签名（默认安全）。
 */
class ApiRoutes
{
    /**
     * 核心端点（不含 open/*，那部分由 OpenApi::coreRoutes() 管理）
     *
     * @return array<string, array{0:string,1:string,2?:bool,3?:bool}>
     */
    public static function coreRoutes(): array
    {
        return [
            'sites'       => ['GET',  'api_sites'],
            'featured'    => ['GET',  'api_featured'],
            'site'        => ['GET',  'api_site_detail'],
            'search'      => ['GET',  'api_search'],
            'submit'      => ['POST', 'api_submit'],
            'click'       => ['POST', 'api_click',        true],
            'fetch-tdk'   => ['POST', 'api_fetch_tdk',   false, true],
            'update-meta' => ['POST', 'api_update_meta'],
            'rate'        => ['POST', 'api_rate',         true],
            'feedback'    => ['POST', 'api_feedback',     true],
            'go-event'    => ['GET',  'api_go_event'],
            'badge'       => ['GET',  'api_badge'],
        ];
    }
}
