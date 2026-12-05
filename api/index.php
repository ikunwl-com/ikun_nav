<?php
/**
 * API 路由入口
 * 所有 /api/* 请求通过此文件分发
 */

require_once __DIR__ . '/../core/bootstrap.php';
require_once __DIR__ . '/../core/BlacklistModel.php';
require_once __DIR__ . '/../core/ApiKeyModel.php';
require_once __DIR__ . '/../core/ApiRoutes.php';
// 注：虫洞模型（WormholeModel）、友链收录模型（AutoLinkModel）已迁入各自插件目录，
// 插件启用时随 include.php 自动加载，核心不再直接依赖插件代码。


// 错误处理：bootstrap 已根据 APP_DEBUG 设置了通用处理器，这里覆盖为 JSON 格式输出
if (APP_DEBUG) {
    ini_set('display_errors', '0');
    set_error_handler(function ($errno, $errstr, $errfile, $errline) {
        // 尊重 @ 屏蔽：否则 @file_get_contents 之类的预期失败也会让整个接口 500
        if (!(error_reporting() & $errno)) return false;
        // 弃用提示只记日志：升级 PHP 后（如 8.5 的 curl_close）不该把接口打成 500
        if ($errno === E_DEPRECATED || $errno === E_USER_DEPRECATED) {
            error_log("API Deprecated: $errstr in $errfile:$errline");
            return true;
        }
        error_log("API Error [$errno]: $errstr in $errfile:$errline");
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => $errstr,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    });
    set_exception_handler(function ($e) {
        error_log('API Exception: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage(),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    });
} else {
    set_error_handler(function ($errno, $errstr, $errfile, $errline) {
        // 尊重 @ 屏蔽：否则 @file_get_contents 之类的预期失败也会让整个接口 500
        if (!(error_reporting() & $errno)) return false;
        // 弃用提示只记日志，不中断接口
        if ($errno === E_DEPRECATED || $errno === E_USER_DEPRECATED) {
            error_log("API Deprecated: $errstr in $errfile:$errline");
            return true;
        }
        error_log("API Error [$errno]: $errstr in $errfile:$errline");
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => '服务器内部错误']);
        exit;
    });
    set_exception_handler(function ($e) {
        error_log('API Exception: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => '服务器内部错误']);
        exit;
    });
}

// ========== 全局 CORS：限制为同源或白名单 ==========
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$host = $_SERVER['HTTP_HOST'] ?? '';
if ($origin) {
    $originHost = parse_url($origin, PHP_URL_HOST) ?? '';
    if ($originHost && (strcasecmp($originHost, $host) === 0 || !Security::isInternalHost($originHost))) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
    }
}
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token, X-API-Key, X-RateLimit-Limit, X-RateLimit-Remaining, X-RateLimit-Reset');
header('Access-Control-Expose-Headers: X-RateLimit-Limit, X-RateLimit-Remaining, X-RateLimit-Reset');

$method   = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

// 预检请求直接返回
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$endpoint = $_GET['endpoint'] ?? '';

// 路由表：endpoint => [允许方法, handler函数名, 是否豁免CSRF]
// 核心端点由 core/ApiRoutes.php 声明，插件端点由 api_routes 过滤器注册，
// 本文件不再出现任何端点字面量。
$routes = ApiRoutes::coreRoutes();

// 插件端点由插件自己注册（api_routes 过滤器），核心不写死插件端点。
// 例：wormhole 插件注册 wormhole / wormhole.js / wormhole-teleport / wormhole-join；
//     auto-link 插件注册 auto-link。插件未启用时其端点自动不存在。
$routes = Plugin::filter('api_routes', $routes);

// ===== 开放 API（需要 API Key 鉴权） =====
// 核心 open/* 接口与「已启用插件」声明的接口统一由 OpenApi 注册表（core/OpenApi.php）管理：
// 插件开启后其接口自动注册，无需修改本文件；关闭后自动失效。
$routes = array_merge($routes, OpenApi::coreRoutes());

// 仅对 open/* 请求补充加载已启用插件的接口（避免普通请求加载插件 api.php）
if (OpenApi::isOpen($endpoint)) {
    $routes = array_merge($routes, OpenApi::pluginRoutes());
}

// 插件守卫：端点依赖某个插件时，由该插件自己声明（api_plugin_guards 过滤器），
// 核心不维护「端点 => 插件」硬编码映射。未在表中的端点即无插件依赖。
$pluginGuardedEndpoints = Plugin::filter('api_plugin_guards', []);

if (isset($pluginGuardedEndpoints[$endpoint])) {
    $requiredPlugin = $pluginGuardedEndpoints[$endpoint];
    if (!Plugin::isEnabled($requiredPlugin)) {
        Security::jsonOutput(['success' => false, 'message' => '该功能对应的插件未启用'], 403);
    }
}

if (!isset($routes[$endpoint])) {
    // 端点属于某个插件但该插件未启用时给出明确提示（而非笼统的“接口不存在”）
    $pluginDef = OpenApi::findPluginDef($endpoint);
    if ($pluginDef) {
        Security::jsonOutput([
            'success' => false,
            'code'    => 40301,
            'message' => '接口所属插件「' . ($pluginDef['plugin_title'] ?? $pluginDef['plugin']) . '」未启用，请在后台插件管理中启用后使用',
        ], 403);
    }
    Security::jsonOutput(['success' => false, 'message' => '接口不存在'], 404);
}

$route = $routes[$endpoint];
[$allowedMethod, $handler] = $route;

if ($method !== $allowedMethod) {
    Security::jsonOutput(['success' => false, 'message' => '请求方法不允许'], 405);
}

// POST 接口 CSRF 校验（click/rate/feedback 除外，这些是公开 API）
// 是否豁免由端点在路由表中声明（第三项 = true），此处不再写死端点名。
// update-meta 需要 CSRF 校验以防止站点元数据被篡改
// open/* 开放接口使用 API Key 鉴权，豁免 CSRF（由下方 API Key 校验保护）
if ($method === 'POST' && !OpenApi::isOpen($endpoint) && !($route[2] ?? false)) {
    // 内部调用：以 HMAC 签名替代 CSRF（仅路由表声明 internal_sign 的端点可用）
    if (($route[3] ?? false) && !empty($_GET['internal'])) {
        // 内部调用：使用 HMAC 签名验证而非简单 GET 参数
        $sign = $_SERVER['HTTP_X_INTERNAL_SIGN'] ?? '';
        $csrfToken = $_SESSION['csrf_token'] ?? '';
        $expected = hash_hmac('sha256', 'internal-fetch-tdk', $csrfToken);
        if (!hash_equals($expected, $sign)) {
            Security::jsonOutput(['success' => false, 'message' => '内部调用验证失败'], 403);
        }
    } else {
        $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '';
        if (!Security::verifyCSRFToken($csrfToken)) {
            Security::jsonOutput(['success' => false, 'message' => 'CSRF 校验失败'], 403);
        }
    }
}

// ========== API Key 鉴权（开放接口 open/*，含核心接口与已启用插件接口） ==========
if (OpenApi::isOpen($endpoint)) {
    $apiKeyModel = new ApiKeyModel();

    // 从 Header、GET 参数或 POST JSON 中获取 API Key
    $apiKey = $_SERVER['HTTP_X_API_KEY'] ?? $_GET['api_key'] ?? '';
    if ($apiKey === '' && $method === 'POST') {
        $apiKey = api_json_input()['api_key'] ?? '';
    }

    if (empty($apiKey)) {
        header('X-RateLimit-Limit: 0');
        header('X-RateLimit-Remaining: 0');
        Security::jsonOutput([
            'success' => false,
            'code' => 40101,
            'message' => '缺少 API Key，请在请求头 X-API-Key 或参数 api_key 中提供',
        ], 401);
    }

    // 验证 API Key 有效性
    if (!$apiKeyModel->validate($apiKey)) {
        header('X-RateLimit-Limit: 0');
        header('X-RateLimit-Remaining: 0');
        Security::jsonOutput([
            'success' => false,
            'code' => 40102,
            'message' => 'API Key 无效或已过期',
        ], 401);
    }

    // 检查调用频率限制
    if (!$apiKeyModel->checkRateLimit($apiKey)) {
        $remaining = $apiKeyModel->getRateLimitRemaining($apiKey);
        $minRemaining = $remaining['minute']['remaining'] ?? 0;
        $minLimit = $remaining['minute']['limit'] ?? 0;
        header('X-RateLimit-Limit: ' . $minLimit);
        header('X-RateLimit-Remaining: 0');
        header('Retry-After: 60');
        Security::jsonOutput([
            'success' => false,
            'code' => 42901,
            'message' => '调用频率超出限制，请稍后再试',
            'rate_limit' => $remaining,
        ], 429);
    }

    // 记录调用
    $apiKeyModel->recordCall($apiKey);

    // 返回限流信息到响应头
    $remaining = $apiKeyModel->getRateLimitRemaining($apiKey);
    header('X-RateLimit-Limit: ' . ($remaining['minute']['limit'] ?? 0));
    header('X-RateLimit-Remaining: ' . ($remaining['minute']['remaining'] ?? 0));
    header('X-RateLimit-Reset: ' . (time() + 60 - date('s')));
}

// 执行 handler
$handler();

// ==================== API Handlers ====================

/**
 * GET /api/sites?category={slug}&page=1&sort=br
 */
function api_sites(): void
{
    $catSlug = Security::cleanString($_GET['category'] ?? '');
    $page    = max(1, (int)($_GET['page'] ?? 1));
    $sort    = Security::cleanString($_GET['sort'] ?? 'br');

    $catModel  = new CategoryModel();
    $siteModel = new SiteModel();

    if ($catSlug === 'all') {
        $sites = $siteModel->getAllPublished($page, 24, $sort);
        $total = $siteModel->countAll(['status' => 'published']);
        $category = ['name' => '全部分类', 'seo_desc' => ''];
    } else {
        $category = $catModel->getBySlug($catSlug);
        if (!$category) {
            Security::jsonOutput(['success' => false, 'message' => '分类不存在'], 404);
        }
        // 推荐优先，不足补最新收录
        $sites = $siteModel->getCategorySites((int)$category['id'], 24, 'newest');
        $total = $siteModel->countByCategory((int)$category['id']);
    }

    // 浏览量统计
    $viewIds = array_column($sites, 'id');
    $siteModel->incrementViewsBatch($viewIds);

    $items = array_map('formatSite', $sites);

    Security::jsonOutput([
        'success'    => true,
        'data'       => $items,
        'total'      => $total,
        'page'       => $page,
        'totalPages' => (int)ceil($total / 24),
        'category'   => [
            'name'     => $category['name'] ?? '',
            'seo_desc' => $category['seo_desc'] ?? '',
        ],
    ]);
}

/**
 * GET /api/featured
 */
function api_featured(): void
{
    $siteModel = new SiteModel();
    $items     = $siteModel->getGlobalFeatured(12);
    $viewIds   = array_column($items, 'id');
    $siteModel->incrementViewsBatch($viewIds);

    Security::jsonOutput([
        'success' => true,
        'data'    => array_map('formatSite', $items),
    ]);
}

/**
 * GET /api/site?id=123
 */
function api_site_detail(): void
{
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        Security::jsonOutput(['success' => false, 'message' => 'ID 不能为空'], 400);
    }

    $siteModel = new SiteModel();
    $site      = $siteModel->getSite($id);

    if (!$site || $site['status'] !== 'published') {
        Security::jsonOutput(['success' => false, 'message' => '站点不存在'], 404);
    }

    $catModel  = new CategoryModel();
    $category  = $catModel->getById((int)$site['category_id']);

    $related = $siteModel->getRelatedSites((int)$site['category_id'], $id, 6);

    // 获取评分统计
    $ratingStats = $siteModel->getRatingStats($id);

    Security::jsonOutput([
        'success'  => true,
        'data'     => array_merge(formatSite($site), [
            'category_name' => $category['name'] ?? '',
            'category_slug' => $category['slug'] ?? '',
            'description' => $site['description'] ?? '',
            'related'     => array_map('formatSite', $related),
            'rating_avg'  => $ratingStats['avg'],
            'rating_count'=> $ratingStats['count'],
        ]),
    ]);
}

/**
 * GET /api/search?q=xxx&page=1
 */
function api_search(): void
{
    $keyword = Security::cleanString($_GET['q'] ?? '');
    $page    = max(1, (int)($_GET['page'] ?? 1));

    $siteModel = new SiteModel();
    $perPage   = 24;

    $sites = $siteModel->searchPaged($keyword, $page, $perPage);
    $total = $siteModel->searchCount($keyword);

    // 浏览量统计
    $viewIds = array_column($sites, 'id');
    $siteModel->incrementViewsBatch($viewIds);

    Security::jsonOutput([
        'success'    => true,
        'data'       => array_map('formatSite', $sites),
        'total'      => $total,
        'page'       => $page,
        'totalPages' => (int)ceil($total / $perPage),
        'keyword'    => $keyword,
    ]);
}

/**
 * POST /api/submit - 提交站点
 */
function api_submit(): void
{
    $settings = (new SettingsModel())->loadAll();
    // 提交开关：核心设置项 enable_submit（后台「基础设置 → 收录设置」）
    $enableSubmit = setting('enable_submit', '1') === '1';
    if (!$enableSubmit) {
        Security::jsonOutput(['success' => false, 'message' => '当前暂停提交'], 403);
    }

    $ip = Security::getClientIP();
    // 提交频率限制：填写 X = 每个IP每 X 分钟最多提交 1 次（间隔分钟），0=不限制
    $intervalMin = (int)setting('submit_rate_limit', 5);
    if ($intervalMin > 0 && !Security::rateLimit("submit:{$ip}", 1, $intervalMin * 60)) {
        Security::jsonOutput(['success' => false, 'message' => '提交过于频繁，请稍后再试'], 429);
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) {
        $input = $_POST;
    }
    $name = Security::cleanString($input['name'] ?? '', 100);
    $subtitle = Security::cleanString($input['subtitle'] ?? '', 200);
    $url  = Security::safeUrl($input['url'] ?? '');
    $cat  = (int)($input['category_id'] ?? 0);
    $tags = Security::cleanTags($input['tags'] ?? '');
    $description = Security::cleanString($input['description'] ?? '', 200);
    $email = Security::cleanString($input['email'] ?? '', 100);
    $br_pc     = (int)($input['br_pc'] ?? 0);
    $br_mobile = (int)($input['br_mobile'] ?? 0);
    $br_360    = (int)($input['br_360'] ?? 0);
    $br_shenma = (int)($input['br_shenma'] ?? 0);

    // 统一标题策略：副标题未单独填写且名称里混写了分隔符（如 "XX导航 - 专业资源站"）时自动拆分
    if ($subtitle === '') {
        $split = splitSiteTitle($name);
        $name = $split['name'];
        $subtitle = $split['subtitle'];
    }

    if (empty($name) || empty($url)) {
        Security::jsonOutput(['success' => false, 'message' => '名称和网址不能为空'], 400);
    }
    if ($cat <= 0 && setting('submit_require_category', '1') !== '1') {
        $cat = (int)setting('submit_default_category', '0');
    }
    if ($cat <= 0) {
        Security::jsonOutput(['success' => false, 'message' => '请选择分类'], 400);
    }

    $catModel = new CategoryModel();
    if (!$catModel->getById($cat)) {
        Security::jsonOutput(['success' => false, 'message' => '分类不存在'], 400);
    }

    // 收录分类白名单（核心设置 submit_category_ids）：提交页的下拉框已按它过滤选项，
    // 但后端必须再兜一次 —— 否则绕过页面直接调接口，就能把站点塞进未开放的分类。
    $allowedCatsStr = trim((string)setting('submit_category_ids', ''));
    if ($allowedCatsStr !== '') {
        $allowedCats = [];
        foreach (explode(',', $allowedCatsStr) as $cid) {
            $cid = (int)trim($cid);
            if ($cid > 0) {
                $allowedCats[] = $cid;
            }
        }
        if (!empty($allowedCats) && !in_array($cat, $allowedCats, true)) {
            Security::jsonOutput(['success' => false, 'message' => '该分类未开放提交，请重新选择'], 400);
        }
    }

    // 提交前置闸门：插件可一票否决（如会员/权限类插件要求“某等级以上才能提交站点”）
    // uid 恒为 0：用户中心（multiuser）已于 2026-10-01 下线，核心里不再有登录用户
    $submitGate = Plugin::filter('site_submit_allow', ['allow' => true, 'reason' => ''], [[
        'uid'         => 0,
        'ip'          => $ip,
        'category_id' => $cat,
    ]]);
    if (empty($submitGate['allow'])) {
        Security::jsonOutput([
            'success' => false,
            'message' => (string)($submitGate['reason'] !== '' ? $submitGate['reason'] : '您当前没有提交站点的权限'),
        ], 403);
    }

    // 黑名单闸门：核心安全能力，IP 与域名任一命中即拒绝（含父域匹配）
    // 以前「提交收录」这条链路漏了这一步 —— 黑名单只在虫洞/友链自动收录里生效。
    $blScreen = BlacklistModel::screenRequest($ip, $url);
    if (!empty($blScreen['blocked'])) {
        Logger::log('security_blacklist', "提交收录被黑名单拦截 IP={$ip} url={$url} 原因={$blScreen['reason']}");
        Security::jsonOutput(['success' => false, 'message' => $blScreen['message']], 403);
    }

    $siteModel = new SiteModel();

    // ========== 重复收录闸门 ==========
    // 以前这条链路没有查重（只有 auto-link 插件自带），同一个域名可以反复提交进库。
    // 现在按域名判重（www 互认、忽略协议/端口/末尾斜杠），开关 submit_dedup
    // （后台「基础设置 → 收录设置」，默认开启）。
    if (setting('submit_dedup', '1') === '1') {
        $dup = $siteModel->findDuplicateSite($url);
        if ($dup !== null) {
            $dupName = trim((string)($dup['name'] ?? ''));
            $message = !empty($dup['same_url'])
                ? '该网址已提交过，请勿重复提交'
                : '该域名已收录' . ($dupName !== '' ? "（{$dupName}）" : '') . '，请勿重复提交';
            Logger::log('site_submit', "重复提交被拦截 IP={$ip} url={$url} 命中站点ID=" . (int)$dup['id']);
            Security::jsonOutput([
                'success'      => false,
                'message'      => $message,
                'duplicate_id' => (int)$dup['id'],
            ], 409);
        }
    }

    // 审核开关：核心设置项 need_review（后台「基础设置 → 收录设置」）
    $needReview = setting('need_review', '1') === '1';
    $status = $needReview ? 'pending' : 'published';

    $id = $siteModel->create([
        'name'         => $name,
        'subtitle'     => $subtitle,
        'url'          => $url,
        'category_id'  => $cat,
        'description'  => $description,
        'tags'         => json_encode($tags, JSON_UNESCAPED_UNICODE),
        'title'        => $name,
        'keywords'     => implode(',', $tags),
        'status'       => $status,
        'source'       => 'manual',
        'submit_ip'    => $ip,
        'submit_email' => $email,
        'br_pc'        => $br_pc,
        'br_mobile'    => $br_mobile,
        'br_360'       => $br_360,
        'br_shenma'    => $br_shenma,
    ]);

    // 通知钩子：站点提交后触发（邮箱通知等插件可监听）
    Plugin::hook('site_submitted', [['id' => $id, 'name' => $name, 'url' => $url, 'category_id' => $cat, 'status' => $status, 'ip' => $ip, 'email' => $email]]);

    Security::jsonOutput([
        'success' => true,
        'message' => $status === 'pending' ? '提交成功，等待审核' : '提交成功',
        'id'      => $id,
    ]);
}

/**
 * POST /api/click?id=123
 * 记录点击（跳过CSRF）
 */
function api_click(): void
{
    $ip = Security::getClientIP();
    if (!Security::rateLimit("click:{$ip}", 60, 60)) {
        Security::jsonOutput(['success' => false, 'message' => '请求过于频繁'], 429);
    }

    $id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
    if ($id <= 0) {
        Security::jsonOutput(['success' => false, 'message' => 'ID 不能为空'], 400);
    }

    $siteModel = new SiteModel();
    $siteModel->incrementClicks($id);

    Security::jsonOutput(['success' => true]);
}

/**
 * POST /api/fetch-tdk - 后端获取 TDK 和权重
 * 前端通过此接口代理
 */
function api_fetch_tdk(): void
{
    $ip = Security::getClientIP();

    // 频率限制
    if (!Security::rateLimit("fetchtdk:{$ip}", 10, 60)) {
        Security::jsonOutput(['success' => false, 'message' => '请求过于频繁，请稍后再试'], 429);
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) {
        $input = $_POST;
    }

    $url = Security::cleanString($input['url'] ?? '');
    if (empty($url)) {
        Security::jsonOutput(['success' => false, 'message' => 'URL 不能为空'], 400);
    }

    if (!preg_match('/^https?:\/\//i', $url)) {
        $url = 'https://' . $url;
    }

    // 本地抓取 TDK + 5118 权重
    $tdk  = fetchLocalTDK($url);
    $meta = fetchMetaData($url);

    // 统一标题策略：主/副标题拆好返回，前端分别填充表单
    $titleSplit = splitSiteTitle($tdk['title'] ?? '');

    Security::jsonOutput([
        'success'     => true,
        'title'       => $tdk['title']       ?? '',
        'description' => $tdk['description'] ?? '',
        'keywords'    => $tdk['keywords']    ?? '',
        'icon'        => '',
        'main_title'  => $titleSplit['name'],
        'subtitle'    => $titleSplit['subtitle'],
        'br_pc'       => $meta['br_pc']      ?? 0,
        'br_mobile'   => $meta['br_mobile']  ?? 0,
        'br_360'      => $meta['br_360']     ?? 0,
        'br_shenma'   => $meta['br_shenma']  ?? 0,
    ]);
}

/**
 * POST /api/?endpoint=update-meta - 前台一键更新站点 TDK + 权重
 * 需要 CSRF 校验
 */
function api_update_meta(): void
{
    $ip = Security::getClientIP();
    if (!Security::rateLimit("updatemeta:{$ip}", 5, 60)) {
        Security::jsonOutput(['success' => false, 'message' => '请求过于频繁'], 429);
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) {
        $input = $_POST;
    }

    $siteId = (int)($input['site_id'] ?? 0);
    $url    = Security::cleanString($input['url'] ?? '');

    if ($siteId <= 0) {
        Security::jsonOutput(['success' => false, 'message' => '站点ID不能为空'], 400);
    }
    if (empty($url)) {
        Security::jsonOutput(['success' => false, 'message' => 'URL不能为空'], 400);
    }

    $siteModel = new SiteModel();
    $site = $siteModel->getSite($siteId);
    if (!$site) {
        Security::jsonOutput(['success' => false, 'message' => '站点不存在'], 404);
    }

    // ========== 安全：只刷新「站点自己登记的网址」 ==========
    // 前端按钮传的本来就是当前站点的 url（templates/default/js/site.js），
    // 但接口不能照单全收：否则任何人都能用 site_id=A + url=B（B 是他自己控制的站点）
    // 让服务器去抓 B 的 TDK，再写回站点 A —— 等于可以任意篡改全站标题/描述/标签/权重。
    // 所以一律以库里登记的网址为准，传入的 url 域名对不上就直接拒绝。
    $targetUrl = trim((string)($site['url'] ?? ''));
    if ($targetUrl === '') {
        Security::jsonOutput(['success' => false, 'message' => '该站点未登记网址'], 400);
    }
    if (!preg_match('/^https?:\/\//i', $targetUrl)) {
        $targetUrl = 'https://' . $targetUrl;
    }
    if (SiteModel::normalizeDomain($url) !== SiteModel::normalizeDomain($targetUrl)) {
        Logger::log('site_submit', "update-meta 网址与站点不匹配，已拒绝 IP={$ip} site_id={$siteId} 传入url={$url} 站点url={$targetUrl}");
        Security::jsonOutput(['success' => false, 'message' => '网址与站点不匹配，只能刷新该站点自己登记的网址'], 400);
    }

    // SSRF 防护（以库里的网址为准）
    $host = parse_url($targetUrl, PHP_URL_HOST) ?: '';
    if (empty($host) || Security::isInternalHost($host)) {
        Security::jsonOutput(['success' => false, 'message' => '不允许的URL'], 400);
    }

    // 复用统一的 fetchMetaData 获取 TDK + 权重
    $meta = fetchMetaData($targetUrl);

    $updateData = [];

    // 更新 title（从目标站抓取，统一拆分为 主标题(name) + 副标题(subtitle)）
    if (!empty($meta['title'])) {
        $split = splitSiteTitle($meta['title']);
        if (!empty($split['name'])) {
            $updateData['name'] = Security::cleanString($split['name'], 100);
            // 同步刷新副标题（站点标题变为无副标题时同样清空旧值）
            $updateData['subtitle'] = Security::cleanString($split['subtitle'], 200);
        }
    }

    // 更新 description
    if (!empty($meta['description'])) {
        $updateData['description'] = Security::cleanString($meta['description'], 200);
    }

    // 更新 keywords（同步到 tags JSON 数组）
    if (!empty($meta['keywords'])) {
        $keywords = array_slice(
            array_filter(array_map('trim', explode(',', $meta['keywords']))),
            0,
            10
        );
        $updateData['tags'] = json_encode($keywords, JSON_UNESCAPED_UNICODE);
    }

    // 更新权重字段
    $brFields = ['br_pc', 'br_mobile', 'br_360', 'br_shenma'];
    foreach ($brFields as $field) {
        if (isset($meta[$field])) {
            $updateData[$field] = max(0, min(10, (int)$meta[$field]));
        }
    }

    if (!empty($updateData)) {
        $siteModel->update($siteId, $updateData);
    }

    // 返回更新后的完整数据
    $site = $siteModel->getSite($siteId);
    Security::jsonOutput([
        'success' => true,
        'message' => '数据已更新',
        'tdk_updated' => !empty($meta['title']) || !empty($meta['description']),
        'rank_updated' => isset($meta['br_pc']),
        'data' => [
            'title'       => $site['name'] ?? '',
            'subtitle'    => $site['subtitle'] ?? '',
            'description' => $site['description'] ?? '',
            'keywords'    => tagsToKeywords(parseTags($site['tags'] ?? '[]')),
            'br_pc'       => (int)$site['br_pc'],
            'br_mobile'   => (int)$site['br_mobile'],
            'br_360'      => (int)$site['br_360'],
            'br_shenma'   => (int)$site['br_shenma'],
        ]
    ]);
}

/**
 * GET /api/?endpoint=go-event&type=out|close&id=123&url=...
 * go.php 跳转页行为事件日志：用户点击「前往网站」(out) / 「关闭本页」(close)
 * 仅写入 go_jump 日志频道用于分析，不重复计入站点点击统计（点击数由前端 /api/click 负责）
 */
function api_go_event(): void
{
    $type = Security::cleanString($_GET['type'] ?? '', 10);
    $id   = (int)($_GET['id'] ?? 0);
    $url  = Security::cleanString($_GET['url'] ?? '', 150);

    // 参数不合法直接静默返回，不产生日志
    if ($id <= 0 || !in_array($type, ['out', 'close'], true)) {
        http_response_code(204);
        exit;
    }

    $actionName = $type === 'out' ? '出站' : '关闭';
    $urlPart    = $url !== '' ? '，目标=' . $url : '';
    Logger::log('go_jump', "[{$actionName}] id={$id}{$urlPart}，来源IP=" . Security::getClientIP());

    http_response_code(204);
    exit;
}

// ==================== 评分 & 反馈 API ====================

/**
 * GET /api/badge?id=123&style=light|dark - 收录证书徽章（SVG），供站长以 <img> 嵌入自己的网站
 */
function api_badge(): void
{
    $id    = Security::int($_GET['id'] ?? 0);
    $style = Security::enum($_GET['style'] ?? 'light', ['light', 'dark'], 'light');
    $site  = $id > 0 ? (new SiteModel())->getSite($id) : null;
    if (!$site || ($site['status'] ?? '') !== 'published') {
        http_response_code(404);
        header('Content-Type: image/svg+xml; charset=utf-8');
        header('Cache-Control: public, max-age=300');
        echo '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>';
        exit;
    }

    // SVG 里没法测量文字，按 13px 字号估宽并宁宽勿窄：中日韩字符和全角标点按全宽 13px，
    // ✓ 等其他非 ASCII 符号 10px，ASCII 按 8px（等宽粗体数字约 7.8px，比例字体里 W/M 更宽）
    $textWidth = function (string $s, int $ascii): int {
        $w = 0;
        foreach (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
            if (strlen($ch) === 1) {
                $w += $ascii;
            } elseif (preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}\x{3000}-\x{303F}\x{FF00}-\x{FFEF}]/u', $ch)) {
                $w += 13;
            } else {
                $w += 10;
            }
        }
        return $w;
    };
    // 站名按显示宽度截断（约 12 个汉字或 19 个字母），否则长站名会把徽章撑得过宽
    $siteName = (string)(setting('site_name') ?: '懒人导航');
    if ($textWidth($siteName, 8) > 156) {
        $cut = '';
        foreach (preg_split('//u', $siteName, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
            if ($textWidth($cut . $ch, 8) > 146) break;
            $cut .= $ch;
        }
        $siteName = rtrim($cut) . '…';
    }
    $left  = '✓ ' . $siteName . '已收录';
    $right = sprintf('No.%06d', $id);
    $pad = 12;
    $lw = $textWidth($left, 8) + $pad * 2;
    $rw = $textWidth($right, 8) + $pad * 2;
    $w  = $lw + $rw;
    $c = $style === 'dark'
        ? ['l' => '#1f2937', 'r' => '#0b7a6e', 'lt' => '#f9fafb', 'rt' => '#ffffff', 's' => 'rgba(255,255,255,.18)']
        : ['l' => '#0b7a6e', 'r' => '#f3f4f6', 'lt' => '#ffffff', 'rt' => '#111827', 's' => '#0b7a6e'];
    $e = function (string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8'); };

    // 内容只随站点名与发布状态变化，ETag 让嵌入方的浏览器走 304
    $etag = '"' . md5('v3' . $left . $right . $style) . '"';
    header('Content-Type: image/svg+xml; charset=utf-8');
    header('Cache-Control: public, max-age=86400');
    header('ETag: ' . $etag);
    header('X-Content-Type-Options: nosniff');
    if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
        http_response_code(304);
        exit;
    }

    echo '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="28" role="img" aria-label="' . $e($left . ' ' . $right) . '">'
        . '<title>' . $e($left . ' ' . $right) . '</title>'
        . '<clipPath id="r"><rect width="' . $w . '" height="28" rx="6"/></clipPath>'
        . '<g clip-path="url(#r)"><rect width="' . $lw . '" height="28" fill="' . $c['l'] . '"/>'
        . '<rect x="' . $lw . '" width="' . $rw . '" height="28" fill="' . $c['r'] . '"/></g>'
        // 描边：浅色版右半段是浅灰底，挂在白色页脚上会和背景融成一片，看起来像缺了一截
        . '<rect x="0.5" y="0.5" width="' . ($w - 1) . '" height="27" rx="5.5" fill="none" stroke="' . $c['s'] . '"/>'
        . '<g font-family="-apple-system,Segoe UI,PingFang SC,Microsoft YaHei,sans-serif" font-size="13" text-anchor="middle">'
        . '<text x="' . ($lw / 2) . '" y="18.5" fill="' . $c['lt'] . '">' . $e($left) . '</text>'
        . '<text x="' . ($lw + $rw / 2) . '" y="18.5" fill="' . $c['rt'] . '" font-family="Consolas,Menlo,monospace" font-weight="600">' . $e($right) . '</text>'
        . '</g></svg>';
    exit;
}

/**
 * POST /api/rate - 提交站点评分（1-5星）
 */
function api_rate(): void
{
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) {
        $input = $_POST;
    }

    // 主题的 site.js 发的是 id，并按 Route::api 的 {code,msg,data} 格式读结果；两种参数名和两种响应字段都给
    $siteId = (int)($input['site_id'] ?? $input['id'] ?? 0);
    $rating = (int)($input['rating'] ?? 0);
    $ip     = Security::getClientIP();

    if ($siteId <= 0) {
        Security::jsonOutput(['success' => false, 'code' => 1, 'message' => '站点ID不能为空', 'msg' => '站点ID不能为空'], 400);
    }
    if ($rating < 1 || $rating > 5) {
        Security::jsonOutput(['success' => false, 'code' => 1, 'message' => '评分需在 1~5 星之间', 'msg' => '评分需在 1~5 星之间'], 400);
    }

    $siteModel = new SiteModel();
    $result = $siteModel->submitRating($siteId, $rating, $ip);
    $result['code'] = empty($result['success']) ? 1 : 0;
    $result['msg']  = $result['message'] ?? '';
    if (!empty($result['success'])) {
        $stats = $siteModel->getRatingStats($siteId);
        $result['data'] = ['avg_rating' => $stats['avg'] ?? 0, 'total_ratings' => $stats['count'] ?? 0];
    }
    Security::jsonOutput($result);
}

/**
 * POST /api/feedback - 提交站点反馈
 */
function api_feedback(): void
{
    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) {
        $input = $_POST;
    }

    $siteId  = (int)($input['site_id'] ?? 0);
    $type    = Security::cleanString($input['type'] ?? 'other');
    $content = trim($input['content'] ?? '');
    $email   = Security::cleanString($input['email'] ?? '');
    $ip      = Security::getClientIP();

    if ($siteId <= 0) {
        Security::jsonOutput(['success' => false, 'message' => '站点ID不能为空'], 400);
    }
    if (empty($content)) {
        Security::jsonOutput(['success' => false, 'message' => '反馈内容不能为空'], 400);
    }

    $siteModel = new SiteModel();
    $ok = $siteModel->submitFeedback($siteId, $type, $content, $email, $ip);

    if ($ok) {
        // 通知钩子：反馈提交后触发（邮箱通知等插件可监听）
        Plugin::hook('feedback_submitted', [['site_id' => $siteId, 'type' => $type, 'content' => $content, 'email' => $email, 'ip' => $ip]]);
        Security::jsonOutput(['success' => true, 'message' => '反馈提交成功，我们会尽快处理']);
    } else {
        Security::jsonOutput(['success' => false, 'message' => '反馈提交失败'], 500);
    }
}

// ==================== 本地 TDK 抓取 ====================

/**
 * 本地抓取站点 TDK（标题/描述/关键词）
 * 直接请求目标站点 HTML，解析 <title> 和 meta 标签
 */
function fetchLocalTDK(string $url): array
{
    $result = ['title' => '', 'description' => '', 'keywords' => ''];

    // SSRF 防护
    $host = parse_url($url, PHP_URL_HOST) ?: '';
    if (empty($host) || Security::isInternalHost($host)) {
        return $result;
    }

    // 尝试 http 和 https 两种协议
    $urlsToTry = [];
    if (preg_match('/^https?:\/\//i', $url)) {
        $urlsToTry[] = $url;
        // 如果原始是 https，也尝试 http（某些站点 http 更快）
        if (strpos($url, 'https://') === 0) {
            $urlsToTry[] = str_replace('https://', 'http://', $url);
        }
    } else {
        $urlsToTry[] = 'https://' . $url;
        $urlsToTry[] = 'http://' . $url;
    }

    $html = '';
    $lastError = '';
    
    foreach ($urlsToTry as $tryUrl) {
        // 重试 2 次
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $html = '';
            
            if (function_exists('curl_init')) {
                $ch = curl_init();
                curl_setopt_array($ch, [
                    CURLOPT_URL            => $tryUrl,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT        => 5,
                    CURLOPT_CONNECTTIMEOUT => 3,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                    CURLOPT_HTTPHEADER     => ['Accept: text/html,application/xhtml+xml'],
                    CURLOPT_ENCODING       => '', // 自动解压 gzip/deflate
                ]);
                $html = curl_exec($ch);
                $curlErr = curl_errno($ch);
                $curlErrMsg = curl_error($ch);
                
                if (!$html && $curlErr) {
                    $lastError = "curl:{$curlErr} {$curlErrMsg}";
                }
            } elseif (function_exists('file_get_contents')) {
                $ctx = stream_context_create([
                    'http' => [
                        'timeout' => 5,
                        'header'  => "User-Agent: Mozilla/5.0\r\nAccept: text/html\r\n",
                        'follow_location' => 0,
                        'max_redirects' => 0,
                    ],
                    'ssl'  => ['verify_peer' => true, 'verify_peer_name' => true],
                ]);
                $html = @file_get_contents($tryUrl, false, $ctx);
            }
            
            if (!empty($html)) {
                break 2; // 抓取成功，跳出所有循环
            }
            
            // 第一次失败，等 0.5 秒重试
            if ($attempt === 1) {
                usleep(500000);
            }
        }
    }

    if (empty($html)) {
        Logger::log('wormhole_join', "TDK 抓取为空（{$url}），最后错误：{$lastError}");
        return $result;
    }

    // 记录 HTML 长度和前 200 字符摘要
    $headText = mb_substr(strip_tags($html), 0, 200);
    Logger::log('wormhole_join', "TDK 抓取成功（{$url}），HTML 长度 " . strlen($html));

    // 编码转换
    $charset = '';
    if (preg_match('/<meta[^>]+charset=["\']?([^"\'>\s]+)/i', $html, $m)) {
        $charset = strtoupper(trim($m[1]));
    } elseif (preg_match('/<meta[^>]+content=["\'][^"\']*charset=([^"\'>\s]+)/i', $html, $m)) {
        $charset = strtoupper(trim($m[1]));
    }
    if ($charset && $charset !== 'UTF-8') {
        $html = @mb_convert_encoding($html, 'UTF-8', $charset);
    }

    // 解析 title
    if (preg_match('/<title>(.*?)<\/title>/is', $html, $m)) {
        $result['title'] = trim(strip_tags($m[1]));
    }

    // 解析 meta description
    if (preg_match('/<meta[^>]+\s*name=["\']description["\'][^>]*content=["\']([^"\']*)/is', $html, $m)
        || preg_match('/<meta[^>]+\s*content=["\']([^"\']*)["\'][^>]*name=["\']description["\']/is', $html, $m)
        || preg_match('/<meta[^>]+\s*property=["\']og:description["\'][^>]*content=["\']([^"\']*)/is', $html, $m)) {
        $result['description'] = trim($m[1]);
    }

    // 解析 meta keywords
    if (preg_match('/<meta[^>]+\s*name=["\']keywords["\'][^>]*content=["\']([^"\']*)/is', $html, $m)
        || preg_match('/<meta[^>]+\s*content=["\']([^"\']*)["\'][^>]*name=["\']keywords["\']/is', $html, $m)) {
        $result['keywords'] = trim($m[1]);
    }

    return $result;
}

/**
 * 获取站点元数据（TDK + 权重）
 * 供 update-meta 和自动加入共用
 */
function fetchMetaData(string $url): array
{
    $result = [
        'title'       => '',
        'description' => '',
        'keywords'    => '',
        'br_pc'       => 0,
        'br_mobile'   => 0,
        'br_360'      => 0,
        'br_shenma'   => 0,
    ];

    $apiKey = setting('api_key_5118', '');

    // 本地抓取 TDK
    $tdk = fetchLocalTDK($url);
    $result['title']       = $tdk['title']       ?? '';
    $result['description'] = $tdk['description'] ?? '';
    $result['keywords']    = $tdk['keywords']    ?? '';

    // 获取权重（与 api/rank.php 一致的调用方式）
    $domain = Security::extractDomain($url);
    $rankApiUrl = 'https://apis.5118.com/weight';
    $rankPostData = 'url=' . urlencode($domain);
    $rankResponse = null;
    if (function_exists('curl_init')) {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $rankApiUrl,
            CURLOPT_CUSTOMREQUEST  => 'POST',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_POSTFIELDS     => $rankPostData,
            CURLOPT_HTTPHEADER     => [
                'Authorization:' . $apiKey,
                'Content-Type:application/x-www-form-urlencoded; charset=UTF-8',
            ],
        ]);
        $rankResponse = curl_exec($ch);
    } elseif (function_exists('file_get_contents')) {
        $ctx = stream_context_create([
            'http' => [
                'method'  => 'POST',
                'timeout' => 8,
                'header'  => "Authorization: {$apiKey}\r\nContent-Type: application/x-www-form-urlencoded; charset=UTF-8\r\n",
                'content' => $rankPostData,
            ],
            'ssl'  => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $rankResponse = @file_get_contents($rankApiUrl, false, $ctx);
    }

    if ($rankResponse) {
        $rankRaw = json_decode($rankResponse, true);
        if (isset($rankRaw['errcode']) && (string)$rankRaw['errcode'] === '0' && !empty($rankRaw['data']['result'])) {
            $rankMap = [];
            $weightMap = [
                'BaiduPCWeight'     => 'br_pc',
                'BaiduMobileWeight' => 'br_mobile',
                'HaoSouWeight'      => 'br_360',
                'SMWeight'          => 'br_shenma',
            ];
            foreach ($rankRaw['data']['result'] as $r) {
                $type  = $r['type'] ?? '';
                $value = (int)($r['weight'] ?? 0);
                if (isset($weightMap[$type])) {
                    $rankMap[$weightMap[$type]] = $value;
                }
            }
            $result['br_pc']     = $rankMap['br_pc']     ?? 0;
            $result['br_mobile'] = $rankMap['br_mobile'] ?? 0;
            $result['br_360']    = $rankMap['br_360']    ?? 0;
            $result['br_shenma'] = $rankMap['br_shenma'] ?? 0;
        }
    }

    return $result;
}

// ==================== 辅助函数 ====================
// 注意：parseTags / getMaxBr / getDisplayDomain / renderSiteIcon /
// getWeightBadgeClass / formatNumber 已在 core/helpers.php 中统一定义，
// 此处不再重复声明，避免 "Cannot redeclare function" 致命错误。
// api/index.php 通过 require bootstrap.php 已加载上述函数。

/**
 * 格式化站点数据用于 API 输出
 */
function formatSite(array $site): array
{
    $tags = parseTags($site['tags'] ?? '[]');
    $maxBr = getMaxBr($site);

    return [
        'id'         => (int)$site['id'],
        'name'       => $site['name'],
        'subtitle'   => $site['subtitle'] ?? '',
        'url'        => $site['url'],
        'domain'     => getDisplayDomain($site['url']),
        'category_id' => (int)$site['category_id'],
        'category_slug' => $site['category_slug'] ?? '',
        'title'      => $site['name'] ?? '',
        'description'=> $site['description'] ?? '',
        'keywords'   => tagsToKeywords(parseTags($site['tags'] ?? '[]')),
        'br_pc'      => (int)($site['br_pc'] ?? 0),
        'br_mobile'  => (int)($site['br_mobile'] ?? 0),
        'br_360'     => (int)($site['br_360'] ?? 0),
        'br_shenma'  => (int)($site['br_shenma'] ?? 0),
        'max_br'     => $maxBr,
        'views'      => (int)($site['views'] ?? 0),
        'clicks'     => (int)($site['clicks'] ?? 0),
        'tags'       => $tags,
        'status'     => $site['status'] ?? 'published',
    ];
}

// ==================== 开放 API Handlers（需要 API Key） ====================

/**
 * GET /api/open/sites?category=all&page=1&limit=20&sort=views
 * 开放接口：获取站点列表
 */
function api_open_sites(): void
{
    $catSlug = Security::cleanString($_GET['category'] ?? 'all');
    $page    = max(1, min(100, (int)($_GET['page'] ?? 1)));
    $limit   = max(1, min(100, (int)($_GET['limit'] ?? 20)));
    $sort    = Security::cleanString($_GET['sort'] ?? 'newest');

    // 允许的排序字段
    $allowedSorts = ['views', 'clicks', 'br', 'newest', 'name'];
    if (!in_array($sort, $allowedSorts, true)) {
        $sort = 'newest';
    }

    $catModel  = new CategoryModel();
    $siteModel = new SiteModel();
    $tbl = Database::table('sites');
    $catTbl = Database::table('categories');
    $offset = ($page - 1) * $limit;

    // 排序映射
    $orderBy = [
        'views'     => 's.views DESC, s.created_at DESC',
        'clicks'    => 's.clicks DESC, s.created_at DESC',
        'br'        => '(COALESCE(s.br_pc, 0) + COALESCE(s.br_mobile, 0)) DESC, s.created_at DESC',
        'name'      => 's.name ASC',
        'newest'    => 's.created_at DESC',
    ][$sort] ?? 's.created_at DESC';

    $where = "WHERE s.status = 'published'";
    $params = [];

    if ($catSlug === 'all') {
        $category = ['id' => 0, 'name' => '全部分类', 'slug' => 'all'];
        $total = (int)Database::scalar("SELECT COUNT(*) FROM {$tbl} WHERE status = 'published'");
    } else {
        $category = $catModel->getBySlug($catSlug);
        if (!$category) {
            Security::jsonOutput([
                'success' => false,
                'code' => 40401,
                'message' => '分类不存在',
            ], 404);
        }
        $where .= " AND s.category_id = ?";
        $params[] = $category['id'];
        $total = $siteModel->countByCategory($category['id']);
    }

    $sql = "SELECT s.*, c.slug AS category_slug
            FROM {$tbl} s
            LEFT JOIN {$catTbl} c ON s.category_id = c.id
            {$where}
            ORDER BY {$orderBy}
            LIMIT {$limit} OFFSET {$offset}";

    $sites = Database::query($sql, $params);
    $data = array_map('formatSite', $sites);

    Security::jsonOutput([
        'success' => true,
        'code' => 0,
        'message' => 'ok',
        'data' => [
            'list' => $data,
            'total' => (int)$total,
            'page' => $page,
            'limit' => $limit,
            'total_pages' => (int)ceil($total / $limit),
            'category' => [
                'id' => (int)($category['id'] ?? 0),
                'name' => $category['name'] ?? '',
                'slug' => $category['slug'] ?? $catSlug,
            ],
            'sort' => $sort,
        ],
    ]);
}

/**
 * GET /api/open/site?id={site_id}
 * 开放接口：获取站点详情
 */
function api_open_site_detail(): void
{
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) {
        Security::jsonOutput([
            'success' => false,
            'code' => 40001,
            'message' => '缺少站点ID参数',
        ], 400);
    }

    $siteModel = new SiteModel();
    $site = $siteModel->getSite($id);

    if (!$site || $site['status'] !== 'published') {
        Security::jsonOutput([
            'success' => false,
            'code' => 40401,
            'message' => '站点不存在或未发布',
        ], 404);
    }

    Security::jsonOutput([
        'success' => true,
        'code' => 0,
        'message' => 'ok',
        'data' => formatSite($site),
    ]);
}

/**
 * GET /api/open/rank?type=views&limit=20
 * 开放接口：获取排行榜
 */
function api_open_rank(): void
{
    $type  = Security::cleanString($_GET['type'] ?? 'views');
    $limit = max(1, min(100, (int)($_GET['limit'] ?? 20)));

    // 允许的排行榜类型
    $allowedTypes = ['views', 'clicks', 'br_pc', 'br_mobile', 'newest'];
    if (!in_array($type, $allowedTypes, true)) {
        $type = 'views';
    }

    $siteModel = new SiteModel();
    $tbl = Database::table('sites');

    $orderBy = [
        'views'     => 'views DESC',
        'clicks'    => 'clicks DESC',
        'br_pc'     => 'br_pc DESC, br_mobile DESC',
        'br_mobile' => 'br_mobile DESC, br_pc DESC',
        'newest'    => 'created_at DESC',
    ][$type] ?? 'views DESC';

    $sql = "SELECT s.*, c.slug as category_slug
            FROM {$tbl} s
            LEFT JOIN " . Database::table('categories') . " c ON s.category_id = c.id
            WHERE s.status = 'published'
            ORDER BY {$orderBy}
            LIMIT ?";

    $sites = Database::query($sql, [$limit]);
    $data = array_map('formatSite', $sites);

    Security::jsonOutput([
        'success' => true,
        'code' => 0,
        'message' => 'ok',
        'data' => [
            'type' => $type,
            'list' => $data,
            'count' => count($data),
        ],
    ]);
}

/**
 * GET /api/open/categories
 * 开放接口：获取分类列表
 */
function api_open_categories(): void
{
    $catModel = new CategoryModel();
    // 默认返回前台展示分类；all=1 返回全部分类（含隐藏），便于管理端使用
    $all = (($_GET['all'] ?? '') === '1' || (($_GET['all'] ?? '') === 'true'));
    $categories = $all ? $catModel->getAll() : $catModel->getSidebarCategories();

    $data = array_map(function ($cat) {
        return [
            'id' => (int)$cat['id'],
            'name' => $cat['name'],
            'slug' => $cat['slug'],
            'icon' => $cat['icon'] ?? 'category',
            'sort_order' => (int)$cat['sort_order'],
            'show_count' => (int)($cat['show_count'] ?? 12),
            'is_show' => (bool)($cat['is_show'] ?? 1),
            'seo_title' => $cat['seo_title'] ?? '',
            'seo_desc' => $cat['seo_desc'] ?? '',
        ];
    }, $categories);

    Security::jsonOutput([
        'success' => true,
        'code' => 0,
        'message' => 'ok',
        'data' => [
            'list' => $data,
            'total' => count($data),
        ],
    ]);
}

/**
 * GET /api/open/search?q=keyword&page=1&limit=20
 * 开放接口：搜索站点
 */
function api_open_search(): void
{
    $keyword = Security::cleanString($_GET['q'] ?? '');
    $page    = max(1, min(100, (int)($_GET['page'] ?? 1)));
    $limit   = max(1, min(100, (int)($_GET['limit'] ?? 20)));

    if (empty($keyword)) {
        Security::jsonOutput([
            'success' => false,
            'code' => 40001,
            'message' => '缺少搜索关键词',
        ], 400);
    }

    $siteModel = new SiteModel();
    $sites = $siteModel->searchPaged($keyword, $page, $limit);
    $total = $siteModel->searchCount($keyword);

    $data = array_map('formatSite', $sites);

    Security::jsonOutput([
        'success' => true,
        'code' => 0,
        'message' => 'ok',
        'data' => [
            'keyword' => $keyword,
            'list' => $data,
            'total' => (int)$total,
            'page' => $page,
            'limit' => $limit,
            'total_pages' => (int)ceil($total / $limit),
        ],
    ]);
}

/**
 * GET /api/open/stats
 * 开放接口：获取站点统计信息
 */
function api_open_stats(): void
{
    $siteModel = new SiteModel();
    $catModel  = new CategoryModel();

    $tbl = Database::table('sites');
    $catTbl = Database::table('categories');

    // 基础统计
    $stats = Database::queryOne("SELECT
        COUNT(*) as total_sites,
        SUM(status = 'published') as published_sites,
        SUM(status = 'pending') as pending_sites,
        SUM(views) as total_views,
        SUM(clicks) as total_clicks,
        AVG(br_pc) as avg_br_pc,
        AVG(br_mobile) as avg_br_mobile
        FROM {$tbl}");

    // 分类数量
    $catCount = Database::scalar("SELECT COUNT(*) FROM {$catTbl} WHERE is_show = 1");

    // 最近7天新增站点
    $recentSites = Database::scalar(
        "SELECT COUNT(*) FROM {$tbl} WHERE status = 'published' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)"
    );

    Security::jsonOutput([
        'success' => true,
        'code' => 0,
        'message' => 'ok',
        'data' => [
            'total_sites' => (int)($stats['total_sites'] ?? 0),
            'published_sites' => (int)($stats['published_sites'] ?? 0),
            'pending_sites' => (int)($stats['pending_sites'] ?? 0),
            'total_views' => (int)($stats['total_views'] ?? 0),
            'total_clicks' => (int)($stats['total_clicks'] ?? 0),
            'avg_br_pc' => round((float)($stats['avg_br_pc'] ?? 0), 2),
            'avg_br_mobile' => round((float)($stats['avg_br_mobile'] ?? 0), 2),
            'category_count' => (int)$catCount,
            'recent_7days_sites' => (int)$recentSites,
            'updated_at' => date('Y-m-d H:i:s'),
        ],
    ]);
}

// ==================== 开放 API 公共工具 ====================

/**
 * 读取 API 请求体（JSON 优先，兼容表单提交），带缓存避免重复解析
 */
function api_json_input(): array
{
    static $input = null;
    if ($input === null) {
        $raw     = file_get_contents('php://input');
        $decoded = $raw ? json_decode($raw, true) : null;
        $input   = is_array($decoded) ? $decoded : $_POST;
    }
    return $input;
}

/**
 * 标签入参统一转 JSON 数组字符串
 * 兼容：数组 / 逗号分隔字符串 / JSON 数组字符串
 */
function api_tags_to_json($tags): string
{
    $arr = [];
    if (is_array($tags)) {
        $arr = $tags;
    } elseif (is_string($tags) && $tags !== '') {
        $trimmed = trim($tags);
        if ($trimmed !== '' && $trimmed[0] === '[') {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                $arr = $decoded;
            }
        } else {
            $arr = explode(',', $trimmed);
        }
    }
    return json_encode(Security::cleanTags($arr), JSON_UNESCAPED_UNICODE);
}

/**
 * 权重字段清洗（0~10）
 */
function api_open_br_fields(array $input): array
{
    $out = [];
    foreach (['br_pc', 'br_mobile', 'br_360', 'br_shenma'] as $f) {
        $out[$f] = max(0, min(10, Security::int($input[$f] ?? 0)));
    }
    return $out;
}

/**
 * 开放接口写入日志（open_api 频道，后台日志设置中可开关）
 */
function api_open_log(string $message): void
{
    Logger::log('open_api', $message . ' IP=' . Security::getClientIP());
}

// ==================== 新增开放 API Handlers ====================

/**
 * GET /api/open/site/check?url=https://example.com
 * 查询一个网址是否已被收录及其审核状态
 */
function api_open_site_check(): void
{
    $url = Security::cleanString($_GET['url'] ?? '');
    if ($url === '') {
        Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => '缺少 url 参数'], 400);
    }
    if (!preg_match('/^https?:\/\//i', $url)) {
        $url = 'https://' . $url;
    }
    $host = parse_url($url, PHP_URL_HOST) ?? '';
    if (empty($host) || Security::isInternalHost($host)) {
        Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => '不允许的 URL'], 400);
    }

    // 同时匹配 www 与非 www 变体
    $rawHost  = strtolower(preg_replace('/:\d+$/', '', $host));
    $variants = [$rawHost];
    if (preg_match('/^www\./i', $rawHost)) {
        $variants[] = substr($rawHost, 4);
    } else {
        $variants[] = 'www.' . $rawHost;
    }

    $clauses = [];
    $params  = [];
    foreach ($variants as $v) {
        $clauses[] = 'url LIKE ?';
        $params[]  = '%//' . $v . '%';
    }

    $tbl  = Database::table('sites');
    $site = Database::queryOne(
        "SELECT id, name, url, category_id, description, status, views, clicks, created_at
         FROM {$tbl}
         WHERE (" . implode(' OR ', $clauses) . ")
           AND status IN ('published', 'pending')
         ORDER BY (status = 'published') DESC, id DESC
         LIMIT 1",
        $params
    );

    if (!$site) {
        Security::jsonOutput([
            'success' => true,
            'code'    => 0,
            'message' => 'ok',
            'data'    => ['found' => false, 'status' => null, 'status_text' => '未收录'],
        ]);
    }

    Security::jsonOutput([
        'success' => true,
        'code'    => 0,
        'message' => 'ok',
        'data'    => [
            'found'       => true,
            'id'          => (int)$site['id'],
            'name'        => $site['name'],
            'url'         => $site['url'],
            'domain'      => getDisplayDomain($site['url']),
            'category_id' => (int)$site['category_id'],
            'description' => $site['description'] ?? '',
            'views'       => (int)$site['views'],
            'clicks'      => (int)$site['clicks'],
            'status'      => $site['status'],
            'status_text' => $site['status'] === 'published' ? '已收录' : '待审核',
            'created_at'  => $site['created_at'],
        ],
    ]);
}

/**
 * GET /api/open/site/related?id=1&limit=6
 * 获取与指定站点同分类的相关站点
 */
function api_open_related(): void
{
    $id    = (int)($_GET['id'] ?? 0);
    $limit = max(1, min(12, (int)($_GET['limit'] ?? 6)));
    if ($id <= 0) {
        Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => '缺少站点ID参数'], 400);
    }

    $siteModel = new SiteModel();
    $site      = $siteModel->getSite($id);
    if (!$site || $site['status'] !== 'published') {
        Security::jsonOutput(['success' => false, 'code' => 40401, 'message' => '站点不存在或未发布'], 404);
    }

    $related = $siteModel->getRelatedSites((int)$site['category_id'], $id, $limit);
    Security::jsonOutput([
        'success' => true,
        'code'    => 0,
        'message' => 'ok',
        'data'    => [
            'site_id' => $id,
            'list'    => array_map('formatSite', $related),
            'count'   => count($related),
        ],
    ]);
}

/**
 * GET /api/open/featured?limit=12
 * 获取全局推荐站点
 */
function api_open_featured(): void
{
    $limit = max(1, min(50, (int)($_GET['limit'] ?? 12)));
    $siteModel = new SiteModel();
    $items = $siteModel->getGlobalFeatured($limit);
    $ids   = array_column($items, 'id');
    $siteModel->incrementViewsBatch($ids);

    Security::jsonOutput([
        'success' => true,
        'code'    => 0,
        'message' => 'ok',
        'data'    => [
            'list'  => array_map('formatSite', $items),
            'count' => count($items),
        ],
    ]);
}

/**
 * GET /api/open/plugins
 * 获取插件列表与启用状态（供客户端判断插件接口是否可用）
 */
function api_open_plugins(): void
{
    $list = [];
    foreach (Plugin::scan() as $name => $info) {
        $list[] = [
            'name'         => $name,
            'title'        => $info['title'] ?? $name,
            'version'      => $info['version'] ?? '',
            'author'       => $info['author'] ?? '',
            'description'  => $info['description'] ?? '',
            'enabled'      => (bool)($info['enabled'] ?? false),
            'builtin'      => (bool)($info['builtin'] ?? true),
            'has_open_api' => is_file(Plugin::getDir($name) . '/api.php'),
        ];
    }

    Security::jsonOutput([
        'success' => true,
        'code'    => 0,
        'message' => 'ok',
        'data'    => ['list' => $list, 'total' => count($list)],
    ]);
}

/**
 * GET /api/open/friendlinks
 * 友情链接列表（核心自带功能，数据表 friendlinks）
 */
function api_open_friendlinks(): void
{
    $limit  = Security::int($_GET['limit'] ?? 50);
    $limit  = max(1, min(200, $limit ?: 50));
    $status = Security::enum($_GET['status'] ?? 'active', ['active', 'all'], 'active');

    $model = new FriendlinkModel();
    $rows = $status === 'all' ? $model->getAllLinks() : $model->getActiveLinks($limit);

    $list = [];
    foreach ($rows as $r) {
        $list[] = [
            'id'         => (int)($r['id'] ?? 0),
            'name'       => (string)($r['name'] ?? ''),
            'url'        => (string)($r['url'] ?? ''),
            'icon'       => (string)($r['icon'] ?? ''),
            'css_class'  => (string)($r['css_class'] ?? ''),
            'sort_order' => (int)($r['sort_order'] ?? 0),
            'status'     => (int)($r['status'] ?? 1),
        ];
    }

    Security::jsonOutput([
        'success' => true,
        'code'    => 0,
        'message' => 'ok',
        'data'    => ['list' => $list, 'count' => count($list)],
    ]);
}

/**
 * 友链接口的字段清理（create / update 共用）
 */
function api_open_friendlink_fields(array $input): array
{
    $url = Security::cleanString($input['url'] ?? '', 500);
    if ($url !== '' && !preg_match('#^(https?:)?/#i', $url)) {
        $url = 'https://' . $url;
    }
    return [
        'name'       => Security::cleanString($input['name'] ?? '', 100),
        'url'        => $url,
        'icon'       => Security::cleanString($input['icon'] ?? '', 500),
        'css_class'  => Security::cleanString($input['css_class'] ?? '', 200),
        'sort_order' => Security::int($input['sort_order'] ?? 0),
        'status'     => isset($input['status']) ? ((int)$input['status'] === 1 ? 1 : 0) : 1,
    ];
}

/**
 * POST /api/open/friendlink/create
 */
function api_open_friendlink_create(): void
{
    $input = api_json_input();
    $data  = api_open_friendlink_fields($input);

    if ($data['name'] === '' || $data['url'] === '') {
        Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => 'name 与 url 不能为空'], 400);
    }

    $model = new FriendlinkModel();
    $id = $model->create($data);

    Security::jsonOutput([
        'success' => true,
        'code'    => 0,
        'message' => '友链已创建',
        'data'    => ['id' => $id],
    ]);
}

/**
 * POST /api/open/friendlink/update
 */
function api_open_friendlink_update(): void
{
    $input = api_json_input();
    $id    = Security::int($input['id'] ?? 0);
    if ($id <= 0) {
        Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => 'id 不能为空'], 400);
    }

    $model = new FriendlinkModel();
    $old = $model->getById($id);
    if (!$old) {
        Security::jsonOutput(['success' => false, 'code' => 40401, 'message' => '友链不存在'], 404);
    }

    // 未传的字段沿用原值，避免必须传全量
    $data = api_open_friendlink_fields($input);
    foreach (['name', 'url', 'icon', 'css_class'] as $k) {
        if (!array_key_exists($k, $input)) {
            $data[$k] = (string)($old[$k] ?? '');
        }
    }
    if (!array_key_exists('sort_order', $input)) {
        $data['sort_order'] = (int)($old['sort_order'] ?? 0);
    }
    if (!array_key_exists('status', $input)) {
        $data['status'] = (int)($old['status'] ?? 1);
    }
    if ($data['name'] === '' || $data['url'] === '') {
        Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => 'name 与 url 不能为空'], 400);
    }

    $model->update($id, $data);

    Security::jsonOutput(['success' => true, 'code' => 0, 'message' => '友链已更新', 'data' => ['id' => $id]]);
}

/**
 * POST /api/open/friendlink/delete
 */
function api_open_friendlink_delete(): void
{
    $input = api_json_input();
    $id    = Security::int($input['id'] ?? 0);
    if ($id <= 0) {
        Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => 'id 不能为空'], 400);
    }

    $model = new FriendlinkModel();
    if (!$model->getById($id)) {
        Security::jsonOutput(['success' => false, 'code' => 40401, 'message' => '友链不存在'], 404);
    }
    $model->delete($id);

    Security::jsonOutput(['success' => true, 'code' => 0, 'message' => '友链已删除', 'data' => ['id' => $id]]);
}

/**
 * POST /api/open/submit - 发布 / 提交站点（API Key 受信凭证，默认直接发布）
 */
function api_open_submit(): void
{
    $input  = api_json_input();
    $name   = Security::cleanString($input['name'] ?? '', 100);
    $url    = Security::safeUrl($input['url'] ?? '');
    $cat    = Security::int($input['category_id'] ?? 0);
    $tags   = api_tags_to_json($input['tags'] ?? '');
    $desc   = Security::cleanString($input['description'] ?? '', 200);
    $email  = Security::cleanString($input['email'] ?? '', 100);
    $status = Security::enum($input['status'] ?? '', ['published', 'pending'], 'published');
    $brs    = api_open_br_fields($input);

    if (empty($name) || empty($url)) {
        Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => '名称和网址不能为空'], 400);
    }
    if ($cat <= 0) {
        Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => '请选择分类'], 400);
    }
    $catModel = new CategoryModel();
    if (!$catModel->getById($cat)) {
        Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => '分类不存在'], 400);
    }

    // 黑名单闸门（与前台提交同一套规则：全局 IP 屏蔽 + IP 黑名单 + 域名黑名单含父域）
    $ip = Security::getClientIP();
    $blScreen = BlacklistModel::screenRequest($ip, $url);
    if (!empty($blScreen['blocked'])) {
        api_open_log("[开放API-发布] 被黑名单拦截 IP={$ip} url={$url} 原因={$blScreen['reason']}");
        Security::jsonOutput(['success' => false, 'code' => 40301, 'message' => $blScreen['message']], 403);
    }

    $siteModel = new SiteModel();

    // 重复收录闸门：与前台提交同一套规则、同一个开关（submit_dedup，默认开启）
    if (setting('submit_dedup', '1') === '1') {
        $dup = $siteModel->findDuplicateSite($url);
        if ($dup !== null) {
            api_open_log("[开放API-发布] 重复被拦截 url={$url} 命中站点ID=" . (int)$dup['id']);
            Security::jsonOutput([
                'success'      => false,
                'code'         => 40901,
                'message'      => !empty($dup['same_url'])
                    ? '该网址已存在，请勿重复发布'
                    : '该域名已收录（站点ID=' . (int)$dup['id'] . '），请勿重复发布',
                'duplicate_id' => (int)$dup['id'],
            ], 409);
        }
    }

    $id = $siteModel->create([
        'name'        => $name,
        'url'         => $url,
        'category_id' => $cat,
        'description' => $desc,
        'tags'        => $tags,
        'status'      => $status,
        'source'      => 'api',
        'submit_ip'   => Security::getClientIP(),
        'submit_email'=> $email,
        'br_pc'       => $brs['br_pc'],
        'br_mobile'   => $brs['br_mobile'],
        'br_360'      => $brs['br_360'],
        'br_shenma'   => $brs['br_shenma'],
    ]);

    Plugin::hook('site_submitted', [['id' => $id, 'name' => $name, 'url' => $url, 'category_id' => $cat, 'status' => $status, 'ip' => Security::getClientIP(), 'email' => $email]]);
    api_open_log("[开放API-发布] 站点ID={$id} 名称={$name} 状态={$status}");

    Security::jsonOutput([
        'success' => true,
        'code'    => 0,
        'message' => $status === 'pending' ? '提交成功，等待审核' : '发布成功',
        'id'      => $id,
        'status'  => $status,
    ]);
}

/**
 * POST /api/open/site/update - 编辑站点（部分更新）
 */
function api_open_site_update(): void
{
    $input = api_json_input();
    $id    = Security::int($input['id'] ?? 0);
    if ($id <= 0) {
        Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => '缺少站点ID参数'], 400);
    }

    $siteModel = new SiteModel();
    $site = $siteModel->getSite($id);
    if (!$site) {
        Security::jsonOutput(['success' => false, 'code' => 40401, 'message' => '站点不存在'], 404);
    }

    $data = [];
    if (array_key_exists('name', $input)) {
        $name = Security::cleanString($input['name'] ?? '', 100);
        if ($name === '') {
            Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => '名称不能为空'], 400);
        }
        $data['name'] = $name;
    }
    if (array_key_exists('url', $input)) {
        $url = Security::safeUrl($input['url'] ?? '');
        if ($url === '') {
            Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => '网址不能为空'], 400);
        }
        $data['url'] = $url;
    }
    if (array_key_exists('category_id', $input)) {
        $cat = Security::int($input['category_id'] ?? 0);
        if ($cat <= 0 || !(new CategoryModel())->getById($cat)) {
            Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => '分类不存在'], 400);
        }
        $data['category_id'] = $cat;
    }
    if (array_key_exists('description', $input)) {
        $data['description'] = Security::cleanString($input['description'] ?? '', 200);
    }
    if (array_key_exists('tags', $input)) {
        $data['tags'] = api_tags_to_json($input['tags']);
    }
    if (array_key_exists('status', $input)) {
        $data['status'] = Security::enum($input['status'] ?? '', ['published', 'pending'], '');
        if ($data['status'] === '') {
            Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => 'status 仅支持 published / pending'], 400);
        }
    }
    if (array_key_exists('is_featured', $input)) {
        $data['is_featured'] = (int)$input['is_featured'] === 1 ? 1 : 0;
    }
    if (array_key_exists('sort_order', $input)) {
        $data['sort_order'] = max(0, Security::int($input['sort_order'] ?? 0));
    }
    foreach (['br_pc', 'br_mobile', 'br_360', 'br_shenma'] as $bf) {
        if (array_key_exists($bf, $input)) {
            $data[$bf] = max(0, min(10, Security::int($input[$bf] ?? 0)));
        }
    }

    if (empty($data)) {
        Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => '没有可更新的字段'], 400);
    }

    $siteModel->update($id, $data);
    api_open_log("[开放API-编辑] 站点ID={$id} 更新字段=" . implode(',', array_keys($data)));

    Security::jsonOutput([
        'success' => true,
        'code'    => 0,
        'message' => '更新成功',
        'id'      => $id,
        'updated' => array_keys($data),
    ]);
}

/**
 * POST /api/open/site/delete - 删除站点
 */
function api_open_site_delete(): void
{
    $input = api_json_input();
    $id    = Security::int($input['id'] ?? 0);
    if ($id <= 0) {
        Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => '缺少站点ID参数'], 400);
    }

    $siteModel = new SiteModel();
    if (!$siteModel->getSite($id)) {
        Security::jsonOutput(['success' => false, 'code' => 40401, 'message' => '站点不存在'], 404);
    }

    $siteModel->delete($id);
    api_open_log("[开放API-删除] 站点ID={$id}");

    Security::jsonOutput([
        'success' => true,
        'code'    => 0,
        'message' => '删除成功',
        'id'      => $id,
    ]);
}

/**
 * POST /api/open/category/create - 新增分类
 */
function api_open_category_create(): void
{
    $input = api_json_input();
    $name  = Security::cleanString($input['name'] ?? '', 50);
    $slug  = Security::validateSlug($input['slug'] ?? '');
    if ($name === '' || $slug === '') {
        Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => '名称和 slug 不能为空（slug 仅含小写字母、数字、中划线）'], 400);
    }

    $catModel = new CategoryModel();
    if ($catModel->getBySlug($slug)) {
        Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => 'slug 已存在，请更换'], 400);
    }

    $icon = Security::cleanString($input['icon'] ?? '', 50);
    if ($icon !== '' && !preg_match('/^[a-z0-9\-]+$/', $icon)) {
        $icon = '';
    }

    $id = $catModel->create([
        'name'        => $name,
        'slug'        => $slug,
        'icon'        => $icon !== '' ? $icon : 'category',
        'sort_order'  => max(0, Security::int($input['sort_order'] ?? 0)),
        'show_count'  => max(1, min(50, Security::int($input['show_count'] ?? 12))),
        'is_show'     => isset($input['is_show']) ? ((int)$input['is_show'] === 1 ? 1 : 0) : 1,
        'seo_title'   => Security::cleanString($input['seo_title'] ?? '', 200),
        'seo_desc'    => Security::cleanString($input['seo_desc'] ?? '', 200),
        'fill_sort'   => Security::enum($input['fill_sort'] ?? '', ['newest', 'views', 'br'], 'newest'),
    ]);
    api_open_log("[开放API-新增分类] 分类ID={$id} 名称={$name} slug={$slug}");

    Security::jsonOutput([
        'success' => true,
        'code'    => 0,
        'message' => '分类创建成功',
        'id'      => $id,
    ]);
}

/**
 * POST /api/open/category/update - 编辑分类（部分更新）
 */
function api_open_category_update(): void
{
    $input = api_json_input();
    $id    = Security::int($input['id'] ?? 0);
    if ($id <= 0) {
        Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => '缺少分类ID参数'], 400);
    }

    $catModel = new CategoryModel();
    if (!$catModel->getById($id)) {
        Security::jsonOutput(['success' => false, 'code' => 40401, 'message' => '分类不存在'], 404);
    }

    $data = [];
    if (array_key_exists('name', $input)) {
        $name = Security::cleanString($input['name'] ?? '', 50);
        if ($name === '') {
            Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => '名称不能为空'], 400);
        }
        $data['name'] = $name;
    }
    if (array_key_exists('slug', $input)) {
        $slug = Security::validateSlug($input['slug'] ?? '');
        if ($slug === '') {
            Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => 'slug 仅含小写字母、数字、中划线'], 400);
        }
        $existing = $catModel->getBySlug($slug);
        if ($existing && (int)$existing['id'] !== $id) {
            Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => 'slug 已存在，请更换'], 400);
        }
        $data['slug'] = $slug;
    }
    if (array_key_exists('icon', $input)) {
        $icon = Security::cleanString($input['icon'] ?? '', 50);
        if ($icon !== '' && !preg_match('/^[a-z0-9\-]+$/', $icon)) {
            $icon = '';
        }
        $data['icon'] = $icon !== '' ? $icon : 'category';
    }
    if (array_key_exists('sort_order', $input)) {
        $data['sort_order'] = max(0, Security::int($input['sort_order'] ?? 0));
    }
    if (array_key_exists('show_count', $input)) {
        $data['show_count'] = max(1, min(50, Security::int($input['show_count'] ?? 12)));
    }
    if (array_key_exists('is_show', $input)) {
        $data['is_show'] = (int)$input['is_show'] === 1 ? 1 : 0;
    }
    if (array_key_exists('seo_title', $input)) {
        $data['seo_title'] = Security::cleanString($input['seo_title'] ?? '', 200);
    }
    if (array_key_exists('seo_desc', $input)) {
        $data['seo_desc'] = Security::cleanString($input['seo_desc'] ?? '', 200);
    }
    if (array_key_exists('fill_sort', $input)) {
        $data['fill_sort'] = Security::enum($input['fill_sort'] ?? '', ['newest', 'views', 'br'], 'newest');
    }

    if (empty($data)) {
        Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => '没有可更新的字段'], 400);
    }

    $catModel->update($id, $data);
    api_open_log("[开放API-编辑分类] 分类ID={$id} 更新字段=" . implode(',', array_keys($data)));

    Security::jsonOutput([
        'success' => true,
        'code'    => 0,
        'message' => '更新成功',
        'id'      => $id,
        'updated' => array_keys($data),
    ]);
}

/**
 * POST /api/open/category/delete - 删除分类（分类下仍有站点时拒绝）
 */
function api_open_category_delete(): void
{
    $input = api_json_input();
    $id    = Security::int($input['id'] ?? 0);
    if ($id <= 0) {
        Security::jsonOutput(['success' => false, 'code' => 40001, 'message' => '缺少分类ID参数'], 400);
    }

    $catModel = new CategoryModel();
    if (!$catModel->getById($id)) {
        Security::jsonOutput(['success' => false, 'code' => 40401, 'message' => '分类不存在'], 404);
    }

    $count = (int)Database::scalar(
        "SELECT COUNT(*) FROM " . Database::table('sites') . " WHERE category_id = ?",
        [$id]
    );
    if ($count > 0) {
        Security::jsonOutput([
            'success' => false,
            'code'    => 40901,
            'message' => "分类下仍有 {$count} 个站点，无法删除，请先迁移或删除站点",
        ], 409);
    }

    $catModel->delete($id);
    api_open_log("[开放API-删除分类] 分类ID={$id}");

    Security::jsonOutput([
        'success' => true,
        'code'    => 0,
        'message' => '删除成功',
        'id'      => $id,
    ]);
}
