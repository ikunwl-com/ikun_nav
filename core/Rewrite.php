<?php
/**
 * 伪静态系统 - URL 解析、生成、规则管理
 * 支持三种模式：dynamic（动态）/ rewrite（伪静态）/ index（index.php式）
 *
 * 插件可扩展路由：插件在 include.php 中注册 rewrite_routes 过滤器即可拥有
 * 自己的伪静态 URL（解析、生成、后台伪静态设置表单项三处自动生效）：
 *   Plugin::addFilter('rewrite_routes', function ($routes) {
 *       $routes['mykey'] = [
 *           'format' => 'myplugin/{%id%}/',   // 支持 {%slug%}/{%id%}/{%page%}/{%q%} 占位符
 *           'page'   => 'myplugin_detail',    // 路由参数 page 标识（Route 分发依据）
 *           'label'  => '我的插件页',          // 后台伪静态设置表单显示名
 *           'placeholders' => '{%id%} = ID',  // 表单提示（可选）
 *           'group'  => '我的插件名',          // 后台设置页的分组标题（可选，同组路由折叠在一个标题下）
 *       ];
 *       return $routes;
 *   });
 * 页面渲染则注册 route_dispatch 过滤器认领（见 core/Route.php）。
 */
class Rewrite
{
    /**
     * 核心自带路由总表 —— 核心路由的【唯一维护点】
     *
     * 2026-09-20 之前，同一个核心路由要写在三个地方（默认 URL 格式 $defaults、
     * 核心 key 白名单 CORE_KEYS、后台表单项 getUrlItems），加一个路由要改三处，
     * 漏一处就出现「后台能设但前台不认」这类半残路由。现在三处全部从这张表派生。
     *
     * 字段说明：
     *   format       默认 URL 格式，支持 {%slug%} / {%id%} / {%page%} / {%q%} 占位符
     *   page         路由参数 page 标识（Route 分发依据）
     *   label        后台「伪静态设置」表单里显示的名字
     *   placeholders 后台表单的占位符提示（可留空）
     *
     * 核心要新增一个页面路由时，改这里 + buildRouteParams() + parseDynamic()
     * 三处即可（后两处是参数组装逻辑，无法表格化，已在各自注释里标注）。
     *
     * 注：插件路由不写在这里。插件写在自己目录的 include.php 里（rewrite_routes 过滤器），
     * 停用即消失，核心不需要为任何插件兜底。
     */
    private const CORE_ROUTES = [
        'home' => [
            'format'       => '/',
            'page'         => 'home',
            'label'        => '首页',
            'placeholders' => '',
        ],
        'category' => [
            'format'       => 'category/{%slug%}/',
            'page'         => 'category',
            'label'        => '分类页',
            'placeholders' => '{%slug%} = 分类识别名',
        ],
        'category_page' => [
            'format'       => 'category/{%slug%}/page-{%page%}/',
            'page'         => 'category',
            'label'        => '分类分页',
            'placeholders' => '{%slug%} = 分类识别名, {%page%} = 页码',
        ],
        'site' => [
            'format'       => 'site/{%id%}/',
            'page'         => 'site',
            'label'        => '站点详情页',
            'placeholders' => '{%id%} = 站点ID',
        ],
        'search' => [
            'format'       => 'search/',
            'page'         => 'search',
            'label'        => '搜索页',
            'placeholders' => '',
        ],
        // submit（提交收录页）原由 plugins/submit 注册，2026-09-20 收归核心自带功能：
        // 配置项在后台「基础设置 → 收录设置」，插件停用/删除后路由依然生效
        'submit' => [
            'format'       => 'submit/',
            'page'         => 'submit',
            'label'        => '提交收录页',
            'placeholders' => '',
        ],
    ];

    /** 核心路由 key 列表（由总表派生，插件不允许覆盖这些 key） */
    private static function coreKeys(): array
    {
        return array_keys(self::CORE_ROUTES);
    }

    /** 某个核心路由的默认 URL 格式（总表里没有就退回首页格式） */
    private static function defaultFormat(string $key): string
    {
        return self::CORE_ROUTES[$key]['format'] ?? '/';
    }

    /**
     * 核心自带路由表（只读副本，供调试与文档核对用）
     * 插件想知道「哪些 key 不能占用」可以读它；修改它不会影响核心行为。
     */
    public static function getCoreRoutes(): array
    {
        return self::CORE_ROUTES;
    }

    /** 插件注册路由缓存 [key => ['format','page','label','placeholders']] */
    private static ?array $pluginRoutes = null;

    /** 收集插件路由期间的防递归标记 */
    private static bool $collectingPluginRoutes = false;

    /**
     * 收集插件注册的路由（rewrite_routes 过滤器，结果缓存）
     * 仅启用插件的 include.php 会被 Plugin::init() 加载，
     * 因此停用插件的路由自动从解析/生成/后台表单中消失。
     */
    public static function getPluginRoutes(): array
    {
        if (self::$pluginRoutes !== null) {
            return self::$pluginRoutes;
        }
        if (self::$collectingPluginRoutes || !class_exists('Plugin')) {
            return [];
        }
        self::$collectingPluginRoutes = true;
        $routes = Plugin::filter('rewrite_routes', []);
        self::$collectingPluginRoutes = false;

        $valid = [];
        if (is_array($routes)) {
            foreach ($routes as $key => $r) {
                if (!is_array($r) || empty($r['format']) || empty($r['page'])) {
                    continue;
                }
                $key = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$key);
                // 不允许覆盖核心固定路由 key；不允许空格式（会劫持首页）
                if ($key === '' || in_array($key, self::coreKeys(), true)
                    || trim((string)$r['format'], '/') === '') {
                    continue;
                }
                $page = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$r['page']);
                if ($page === '') {
                    continue;
                }
                $valid[$key] = [
                    'format'       => substr((string)$r['format'], 0, 200),
                    'page'         => $page,
                    'label'        => (string)($r['label'] ?? $key),
                    'placeholders' => (string)($r['placeholders'] ?? ''),
                    'group'        => (string)($r['group'] ?? ''),
                ];
            }
        }
        self::$pluginRoutes = $valid;
        return $valid;
    }

    /** 获取配置（核心固定路由 + 已启用插件注册路由 + 后台保存的格式覆盖） */
    public static function getConfig(): array
    {
        $cfg = ['mode' => 'dynamic'];
        foreach (self::CORE_ROUTES as $key => $r) {
            $cfg[$key] = $r['format'];
        }
        foreach (self::getPluginRoutes() as $key => $r) {
            $cfg[$key] = $r['format'];
        }

        $settings = new SettingsModel();
        $mode = $settings->get('rewrite_mode', 'dynamic');
        if (in_array($mode, ['dynamic', 'rewrite', 'index'], true)) {
            $cfg['mode'] = $mode;
        }
        foreach (array_keys($cfg) as $key) {
            if ($key === 'mode') {
                continue;
            }
            $val = $settings->get('url_format_' . $key);
            // 历史版本可能把空格式保存成 "\/"。除首页外它会劫持所有链接，
            // 这里视为无效配置并使用路由声明的默认格式。
            if ($val && ($key === 'home' || trim((string)$val, '/') !== '')) {
                $cfg[$key] = $val;
            }
        }
        return $cfg;
    }

    /** 保存配置（仅保存当前活跃路由的格式项，插件停用后其历史设置保留待恢复） */
    public static function saveConfig(array $data): void
    {
        $settings = new SettingsModel();
        $settings->set('rewrite_mode', $data['mode'] ?? 'dynamic');
        $keys = array_merge(self::coreKeys(), array_keys(self::getPluginRoutes()));
        foreach ($keys as $key) {
            if (isset($data[$key])) {
                $settings->set('url_format_' . $key, $data[$key]);
            }
        }
    }

    /** 解析当前请求 → 路由参数 */
    public static function parseRequest(): ?array
    {
        $config = self::getConfig();
        $mode   = $config['mode'];
        $uri    = $_SERVER['REQUEST_URI'] ?? '/';
        $path   = parse_url($uri, PHP_URL_PATH) ?? '/';

        // PHP 内置服务器使用路由脚本时，SCRIPT_NAME 会被设置为请求的 URL
        // 此时应该使用 SCRIPT_FILENAME 来判断是否是路由脚本
        $scriptName = $_SERVER['SCRIPT_NAME'] ?? '/';
        $scriptFilename = $_SERVER['SCRIPT_FILENAME'] ?? '';
        $isRouterScript = (php_sapi_name() === 'cli-server' && 
                           basename($scriptFilename) === 'index.php' && 
                           $scriptName !== '/index.php');
        
        // 减去项目基础路径（支持子目录部署）
        if (!$isRouterScript) {
            $scriptPath = parse_url($scriptName, PHP_URL_PATH) ?? '/';
            $basePath   = rtrim(dirname($scriptPath), '/\\');
            if ($basePath !== '' && $basePath !== '/' && strpos($path, $basePath) === 0) {
                $path = substr($path, strlen($basePath));
            }
        }

        // index.php 模式：去掉 /index.php 前缀
        if ($mode === 'index' && strpos($path, '/index.php') === 0) {
            $path = substr($path, 10);
        }

        $path = trim($path, '/');

        if ($mode === 'dynamic') {
            return self::parseDynamic();
        }
        return self::parsePath($path, $config);
    }

    /** 动态模式：从 $_GET 解析 */
    private static function parseDynamic(): ?array
    {
        // sitemap.xml / robots.txt 在动态模式下也通过 PATH 判断
        $uri  = $_SERVER['REQUEST_URI'] ?? '/';
        $path = trim(parse_url($uri, PHP_URL_PATH) ?? '/', '/');
        if ($path === 'sitemap.xml') {
            return ['page' => 'sitemap'];
        }
        if ($path === 'robots.txt') {
            return ['page' => 'robots'];
        }
        if (preg_match('/^sitemap-(\d+)\.xml$/', $path, $m)) {
            return ['page' => 'sitemap', 'shard' => (int)$m[1]];
        }

        // GET 表单提交时浏览器会丢掉 action 里的 ?route=search，只剩 q
        $route = $_GET['route'] ?? (isset($_GET['q']) ? 'search' : 'home');
        switch ($route) {
            case 'home':
            case '':
                return ['page' => 'home'];
            case 'category':
                $slug = Security::validateSlug($_GET['slug'] ?? '');
                if (empty($slug)) {
                    return null;
                }
                return [
                    'page'  => 'category',
                    'slug'  => $slug,
                    'cpage' => max(1, Security::int($_GET['page'] ?? 1)),
                    'sort'  => Security::enum($_GET['sort'] ?? 'newest', ['br', 'newest', 'views', 'clicks', 'time'], 'newest'),
                ];
            case 'site':
                $id = Security::int($_GET['id'] ?? 0);
                if ($id <= 0) {
                    return null;
                }
                return ['page' => 'site', 'id' => $id];
            case 'search':
                return [
                    'page'  => 'search',
                    'q'     => Security::cleanString($_GET['q'] ?? '', 100),
                    'cpage' => max(1, Security::int($_GET['page'] ?? 1)),
                ];
            case 'submit':
                return ['page' => 'submit'];
            default:
                // 动态模式下 ?route={路由key} 或 ?route={page名} 访问
                // 查表顺序：插件注册路由 → 核心总表（核心漏写 switch case 时的兜底）
                $routeKey = (string)$route;
                foreach (self::getPluginRoutes() as $key => $r) {
                    if ($routeKey === $key || $routeKey === $r['page']) {
                        return self::buildGetParams($r['format'], $r['page']);
                    }
                }
                foreach (self::CORE_ROUTES as $key => $r) {
                    if ($routeKey === $key || $routeKey === $r['page']) {
                        return self::buildGetParams($r['format'], $r['page']);
                    }
                }
                return null;
        }
    }

    /**
     * 动态模式下按 URL 格式的占位符从 $_GET 组装参数
     * {%page%} 特殊处理：页码改以 cpage 交付，避免把路由标识 page 覆盖成数字
     */
    private static function buildGetParams(string $format, string $page): array
    {
        $params = ['page' => $page];
        if (preg_match_all('/\{%([a-zA-Z]+)%\}/', $format, $pm)) {
            foreach ($pm[1] as $ph) {
                if ($ph === 'page') {
                    $params['cpage'] = max(1, Security::int($_GET[$ph] ?? 1));
                } else {
                    $params[$ph] = $_GET[$ph] ?? '';
                }
            }
        }
        return $params;
    }

    /** 伪静态 / index.php 模式：从 PATH 解析 */
    private static function parsePath(string $path, array $config): ?array
    {
        // API 接口路由
        if (strpos($path, 'api/') === 0) {
            $action = substr($path, 4);
            return ['page' => 'api', 'action' => $action];
        }

        // sitemap.xml / robots.txt 固定路由
        if ($path === 'sitemap.xml') {
            return ['page' => 'sitemap'];
        }
        if ($path === 'robots.txt') {
            return ['page' => 'robots'];
        }
        // sitemap 分片：sitemap-1.xml, sitemap-2.xml ...
        if (preg_match('/^sitemap-(\d+)\.xml$/', $path, $m)) {
            return ['page' => 'sitemap', 'shard' => (int)$m[1]];
        }

        // === 步骤1：固定路径（无变量占位符，核心 + 已启用插件注册），最高优先级 ===
        $fixed = [];
        foreach ($config as $type => $fmt) {
            if ($type === 'mode' || $type === 'home' || !is_string($fmt)) {
                continue;
            }
            if (strpos($fmt, '{%') === false) {
                $fixed[$type] = $fmt;
            }
        }
        // 长格式优先，避免短格式误吞长格式
        uasort($fixed, function ($a, $b) { return strlen($b) - strlen($a); });
        foreach ($fixed as $type => $fmt) {
            if (preg_match(self::fmtToRegex($fmt), $path, $m)) {
                $route = self::buildRouteParams($type, $m);
                if ($route !== null) {
                    return $route;
                }
            }
        }

        // === 步骤2：带变量的路径，按长度降序（分页 > 单页） ===
        $rules = [];
        foreach ($config as $type => $fmt) {
            if ($type === 'mode' || $type === 'home' || !is_string($fmt)) {
                continue;
            }
            if (strpos($fmt, '{%') !== false) {
                $rules[$type] = $fmt;
            }
        }
        uasort($rules, function ($a, $b) { return strlen($b) - strlen($a); });

        foreach ($rules as $type => $fmt) {
            if (preg_match(self::fmtToRegex($fmt), $path, $m)) {
                $route = self::buildRouteParams($type, $m);
                if ($route !== null) {
                    return $route;
                }
            }
        }

        // 首页
        if ($path === '' || $path === '/') {
            return ['page' => 'home'];
        }
        return null;
    }

    /**
     * 匹配成功后按路由类型组装路由参数
     * 核心页面维持原有语义；插件注册路由返回插件声明的 page + 命名占位符参数
     *
     * 维护提示：核心新增路由时这里要加对应 case（参数怎么取值无法用表格表达）。
     * 万一漏了，方法末尾还有一层「按 CORE_ROUTES 兜底」，至少不会 404，
     * 只是拿不到清洗过的参数 —— 所以漏改不会致命，但还是要改。
     */
    private static function buildRouteParams(string $type, array $m): ?array
    {
        $params = [];
        foreach ($m as $k => $v) {
            if (is_string($k)) {
                $params[$k] = $v;
            }
        }
        switch ($type) {
            case 'home':
                return ['page' => 'home'];
            case 'submit':
                return ['page' => 'submit'];
            case 'search':
                return [
                    'page'  => 'search',
                    'q'     => Security::cleanString($params['q'] ?? ($_GET['q'] ?? ''), 100),
                    'cpage' => max(1, Security::int($_GET['page'] ?? ($params['page'] ?? 1))),
                ];
            case 'site':
                return ['page' => 'site', 'id' => $params['id'] ?? 0];
            case 'category':
            case 'category_page':
                $params['sort'] = Security::enum($_GET['sort'] ?? 'newest', ['br', 'newest', 'views', 'clicks', 'time'], 'newest');
                if ($type === 'category_page') {
                    $params['cpage'] = (int)($params['page'] ?? 1);
                    unset($params['page']);
                }
                return array_merge(['page' => 'category'], $params);
        }
        // 插件注册路由：page 为插件声明值，占位符捕获参数一并透传。
        // 注意 {%page%}：它是唯一会和「路由标识 page」同名的占位符。以前直接 array_merge，
        // 捕获到的页码会把 page 覆盖成数字，插件页面直接丢失路由标识（/myplugin/page-3/
        // 解出 {"page":"3"} 而不是 {"page":"myplugin_list"}）。
        // 这里沿用核心自己的办法 —— 页码让位，改以 cpage 交给插件（与分类分页同约定）。
        $pluginRoutes = self::getPluginRoutes();
        if (isset($pluginRoutes[$type])) {
            if (array_key_exists('page', $params)) {
                $params['cpage'] = max(1, Security::int($params['page']));
                unset($params['page']);
            }
            $params['page'] = $pluginRoutes[$type]['page'];
            return $params;
        }
        // 兜底：核心路由表里登记过、但上面没写 case 的（新增路由时漏改这里的情况）
        // 至少保证页面能被正确分发，不会因为漏改直接 404。
        if (isset(self::CORE_ROUTES[$type])) {
            if (array_key_exists('page', $params)) {
                $params['cpage'] = max(1, Security::int($params['page']));
                unset($params['page']);
            }
            $params['page'] = self::CORE_ROUTES[$type]['page'];
            return $params;
        }
        return null;
    }

    /** URL 格式 → 正则 */
    public static function fmtToRegex(string $fmt): string
    {
        $fmt = trim($fmt, '/');

        // 按占位符拆分字符串，保留分隔符
        // 匹配模式：{%slug%}、{%id%}、{%page%}、{%q%}
        $parts = preg_split('/(\{%[a-zA-Z]+%\})/', $fmt, -1, PREG_SPLIT_DELIM_CAPTURE);

        $result = '';
        foreach ($parts as $part) {
            switch ($part) {
                case '{%slug%}':
                    $result .= '(?P<slug>[a-zA-Z0-9_\-]+)';
                    break;
                case '{%id%}':
                    $result .= '(?P<id>[0-9]+)';
                    break;
                case '{%page%}':
                    $result .= '(?P<page>[0-9]+)';
                    break;
                case '{%q%}':
                    $result .= '(?P<q>[^/]+)';
                    break;
                default:
                    $result .= preg_quote($part, '/');
            }
        }

        return '/^' . $result . '$/';
    }

    /** 生成 URL（模板中调用） */
    public static function url(string $type, array $params = []): string
    {
        $config = self::getConfig();
        $mode   = $config['mode'] ?? 'dynamic';

        // 分页超过 1 时使用分页格式
        $cpage = $params['page'] ?? 1;
        if ($type === 'category' && $cpage > 1) {
            $type = 'category_page';
            $params['page'] = $cpage;
        }

        if ($mode === 'dynamic') {
            return self::buildDynamicUrl($type, $params);
        }
        return self::buildRewriteUrl($type, $params, $config);
    }

    /** 动态模式 URL */
    private static function buildDynamicUrl(string $type, array $params): string
    {
        $route = str_replace('_page', '', $type);
        $query = ['route' => $route];
        foreach ($params as $k => $v) {
            if ($k === 'page') {
                $query['page'] = $v;
            } else {
                $query[$k] = $v;
            }
        }
        // 分页模板传 page=%d 作占位符，http_build_query 会把它编码成 %25d，renderPagination 就替换不到了
        return str_replace('page=%25d', 'page=%d', '/index.php?' . http_build_query($query));
    }

    /** 伪静态 / index.php 模式 URL */
    private static function buildRewriteUrl(string $type, array $params, array $config): string
    {
        $fmt = $config[$type] ?? self::defaultFormat($type);
        $url = $fmt;
        $queryParams = [];
        foreach ($params as $k => $v) {
            $placeholder = '{%' . $k . '%}';
            if (strpos($url, $placeholder) !== false) {
                $url = str_replace($placeholder, (string)$v, $url);
            } else {
                $queryParams[$k] = $v;
            }
        }
        // 清理模板中未使用的占位符
        $url = preg_replace('/{%[^%]+%}/', '', $url);
        // 移除连续斜杠
        $url = preg_replace('#/+#', '/', $url);
        // 核心路由：只有分页和排序参数才追加为查询字符串（伪静态下 slug 等不应作为查询参数）
        // 插件注册路由：额外参数全部透传（tab/err/ok/redirect 等 是插件页面的功能参数）
        $pluginRoutes = self::getPluginRoutes();
        $isPluginRoute = isset($pluginRoutes[$type]);
        $allowedQuery = [];
        foreach ($queryParams as $qk => $qv) {
            if ($isPluginRoute || in_array($qk, ['page', 'sort'], true)) {
                $allowedQuery[$qk] = $qv;
            }
        }
        if (!empty($allowedQuery)) {
            $url .= '?' . http_build_query($allowedQuery);
        }
        return '/' . ltrim($url, '/');
    }

    /** 生成 Apache .htaccess */
    public static function generateHtaccess(): string
    {
        $mode = self::getConfig()['mode'] ?? 'dynamic';
        if ($mode === 'dynamic') {
            return "# 动态模式：前台 URL 带参数，无需伪静态重写\n";
        }

        $rules = "# 懒人导航 - 自动生成的伪静态规则\n";
        $rules .= "RewriteEngine On\n";
        $rules .= "RewriteBase /\n\n";
        $rules .= "# 安全：禁止访问敏感目录\n";
        $rules .= "RewriteRule ^core/ - [F,L]\n";
        $rules .= "RewriteRule ^config/ - [F,L]\n";
        $rules .= "RewriteRule ^install/ - [F,L]\n";
        $rules .= "RewriteRule ^\.git/ - [F,L]\n";
        $rules .= "\n# 拒绝直接访问模板 PHP 文件（安全）\n";
        $rules .= "RewriteRule ^templates/.*\\.php$ - [F,L]\n";
        $rules .= "\n# 存在的文件/目录直接访问\n";
        $rules .= "RewriteCond %{REQUEST_FILENAME} -f [OR]\n";
        $rules .= "RewriteCond %{REQUEST_FILENAME} -d\n";
        $rules .= "RewriteRule ^ - [L]\n\n";

        if ($mode === 'index') {
            $rules .= "# index.php 模式：URL 已包含 index.php，无需额外重写\n";
        } else {
            $rules .= "# 伪静态模式：所有前台请求 → index.php\n";
            $rules .= "RewriteCond %{REQUEST_URI} !^/admin/\n";
            $rules .= "RewriteCond %{REQUEST_URI} !^/api/\n";
            $rules .= "RewriteCond %{REQUEST_URI} !^/assets/\n";
            $rules .= "RewriteCond %{REQUEST_URI} !^/install/\n";
            $rules .= "RewriteRule ^(.*)$ /index.php [QSA,L]\n";
        }

        $rules .= "\n# 安全头\n";
        $rules .= "<IfModule mod_headers.c>\n";
        $rules .= "  Header set X-Content-Type-Options \"nosniff\"\n";
        $rules .= "  Header set X-Frame-Options \"SAMEORIGIN\"\n";
        $rules .= "  Header set Referrer-Policy \"strict-origin-when-cross-origin\"\n";
        $rules .= "</IfModule>\n\n";
        $rules .= "# 禁止目录列表\n";
        $rules .= "Options -Indexes\n";

        return $rules;
    }

    /** 生成 Nginx 规则 */
    public static function generateNginx(): string
    {
        $mode = self::getConfig()['mode'] ?? 'dynamic';
        if ($mode === 'dynamic') {
            return "# 动态模式：前台 URL 带参数，无需伪静态重写\n";
        }

        $rules = "# 懒人导航 - Nginx 伪静态规则\n";
        $rules .= "# 拒绝访问敏感目录\n";
        $rules .= "location ~ ^/(core|config|install|\.git)/ {\n";
        $rules .= "  deny all;\n";
        $rules .= "}\n\n";
        $rules .= "# 拒绝直接访问模板 PHP 文件（安全）\n";
        $rules .= "location ~ ^/templates/.*\\.php$ {\n";
        $rules .= "  deny all;\n";
        $rules .= "}\n\n";
        $rules .= "location / {\n";

        if ($mode === 'index') {
            $rules .= "  # index.php 模式：URL 已包含 index.php，无需额外重写\n";
            $rules .= "  try_files \$uri \$uri/ =404;\n";
        } else {
            $rules .= "  # 伪静态模式：存在的文件直接访问，否则 → index.php\n";
            $rules .= "  try_files \$uri \$uri/ /index.php\$is_args\$args;\n";
        }

        $rules .= "}\n";

        return $rules;
    }

    /**
     * 获取所有 URL 格式项（用于后台表单）
     * 核心固定路由 + 已启用插件注册的路由（插件停用后对应输入框自动隐藏）
     */
    public static function getUrlItems(): array
    {
        // 核心项全部由 CORE_ROUTES 总表派生，新增核心路由不必再动这里
        $items = [];
        foreach (self::CORE_ROUTES as $key => $r) {
            $items[$key] = [
                'label'        => $r['label'],
                'placeholders' => $r['placeholders'],
                'default'      => $r['format'],
            ];
        }
        foreach (self::getPluginRoutes() as $key => $r) {
            $items[$key] = [
                'label'        => $r['label'],
                'placeholders' => $r['placeholders'],
                'default'      => $r['format'],
                'plugin'       => true,
            ];
        }
        return $items;
    }

    /** 保存 .htaccess 到项目根目录 */
    public static function writeHtaccess(): void
    {
        $file = dirname(__DIR__) . '/.htaccess';
        file_put_contents($file, self::generateHtaccess(), LOCK_EX);
    }
}
