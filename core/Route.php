<?php
/**
 * 统一路由分发器
 * 单入口 index.php 的核心逻辑
 */
class Route
{
    /** 分发请求 */
    public static function dispatch(): void
    {
        $route = Rewrite::parseRequest();

        if (!$route) {
            self::error(404, '页面不存在');
            return;
        }

        $page = $route['page'] ?? 'home';

        switch ($page) {
            case 'home':
                self::home();
                break;
            case 'category':
                self::category($route);
                break;
            case 'site':
                self::site($route);
                break;
            case 'search':
                self::search($route);
                break;
            case 'submit':
                self::submit($route);
                break;
            case 'sitemap':
                self::sitemap($route);
                break;
            case 'robots':
                self::robots();
                break;
            case 'api':
                self::api($route);
                break;
            default:
                // 未匹配核心页面：交给插件认领（插件经 rewrite_routes 注册的自定义页面，
                // 在此注册 route_dispatch 过滤器接管渲染；无人认领才 404）
                // 注意：$route 必须包一层数组传入（Plugin::filter 第 3 参数是"附加参数数组"，
                // 直接传 $route 会被展开成多个独立参数，回调拿到的 $route 就不是数组了）
                $handled = Plugin::filter('route_dispatch', null, [$route]);
                if ($handled === null || $handled === false || $handled === 0) {
                    self::error(404, '页面不存在');
                }
        }
    }

    /** API 接口 */
    private static function api(array $route): void
    {
        $action = $route['action'] ?? '';

        header('Content-Type: application/json; charset=utf-8');

        switch ($action) {
            case 'rate':
                $id = (int)($_POST['id'] ?? 0);
                $rating = (int)($_POST['rating'] ?? 0);
                $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

                if (!$id || $rating < 1 || $rating > 5) {
                    echo json_encode(['code' => 1, 'msg' => '参数错误']);
                    return;
                }

                $siteModel = new SiteModel();
                $site = $siteModel->getSite($id);
                if (!$site) {
                    echo json_encode(['code' => 1, 'msg' => '站点不存在']);
                    return;
                }

                $result = $siteModel->submitRating($id, $rating, $ip);
                if (empty($result['success'])) {
                    echo json_encode(['code' => 1, 'msg' => $result['message'] ?? '评分失败'], JSON_UNESCAPED_UNICODE);
                    return;
                }
                $stats = $siteModel->getRatingStats($id);
                echo json_encode([
                    'code' => 0,
                    'msg' => '评分成功',
                    'data' => [
                        'avg_rating' => $stats['avg'] ?? 0,
                        'total_ratings' => $stats['count'] ?? 0
                    ]
                ]);
                return;

            default:
                // 转发到 api/index.php 统一处理（update-meta, feedback, click, fetch-tdk 等）
                $_GET['endpoint'] = $action;
                require __DIR__ . '/../api/index.php';
                exit;
        }
    }

    /** 首页 */
    private static function home(): void
    {
        $catModel   = new CategoryModel();
        $siteModel  = new SiteModel();
        $settingsModel = new SettingsModel();

        // 先加载全部设置
        $settings = $settingsModel->loadAll();

        $featuredCount  = (int)($settings['home_featured_count'] ?? '6');
        $catCount       = (int)($settings['home_category_count'] ?? '11');
        $perCategory    = (int)($settings['home_per_category'] ?? '12');

        $categories     = $catModel->getSidebarCategories();
        $activeCats     = array_slice($categories, 0, $catCount);
        $featuredSites  = $siteModel->getGlobalFeatured($featuredCount);

        $siteStats      = $siteModel->getStats();
        $showWeight  = (int)($settings['show_weight'] ?? '1');
        $ranking        = $siteModel->getRanking(15);

        // 首页TDK：优先用后台SEO设置，未设置时自动生成
        $seoTitle    = $settings['seo_title'] ?? '';
        $seoDesc     = $settings['seo_description'] ?? '';
        $seoKeywords = $settings['seo_keywords'] ?? '';
        if (empty($seoTitle)) {
            $seoTitle = implode(' - ', array_filter([$settings['site_name'] ?? '', $settings['site_slogan'] ?? ''], 'strlen'));
        }
        if (empty($seoDesc)) {
            $catNames = array_column($activeCats, 'name');
            $seoDesc  = '精选' . implode('、', $catNames) . '等分类的优质站点';
        }
        if (empty($seoKeywords)) {
            $catNames = array_column($activeCats, 'name');
            $seoKeywords = '导航,' . implode(',', $catNames);
        }

        $currentCat  = null;
        $currentSites = [];
        if (!empty($activeCats)) {
            $currentCat = $activeCats[0];
            // 使用 getCategorySites：推荐优先，不足用最新站点补位
            $currentSites = $siteModel->getCategorySites(
                (int)$currentCat['id'], $perCategory, 'newest'
            );
        }

        // 日/周/月榜按近期点入排；名次变化和 7 日点入折线供主题按需使用
        $periodRanking = [
            'day'   => $siteModel->getPeriodRanking(1, 10),
            'week'  => $siteModel->getPeriodRanking(7, 10),
            'month' => $siteModel->getPeriodRanking(30, 10),
        ];
        $rankChanges = $siteModel->getRankChanges(array_merge($ranking, $periodRanking));
        $sparkIds = array_column($currentSites, 'id');
        foreach (array_merge([$featuredSites], array_values($ranking), array_values($periodRanking)) as $rows) {
            $sparkIds = array_merge($sparkIds, array_column((array)$rows, 'id'));
        }
        $sparks = $siteModel->getDailyViewsBatch(array_unique($sparkIds), 7);

        // 首页只展示数据，浏览量由用户点击进入详情页时统计
        $data = compact(
            'categories', 'activeCats', 'featuredSites',
            'seoTitle', 'seoDesc', 'seoKeywords',
            'siteStats', 'showWeight', 'perCategory',
            'currentCat', 'currentSites', 'settings', 'ranking',
            'periodRanking', 'rankChanges', 'sparks'
        );
        Theme::render('index', $data);
    }

    /** 分类页 */
    private static function category(array $route): void
    {
        $slug    = $route['slug'] ?? '';
        $page    = max(1, (int)($route['cpage'] ?? 1));
        $sort    = $route['sort'] ?? 'newest';

        $catModel  = new CategoryModel();
        $siteModel = new SiteModel();
        $settings  = (new SettingsModel())->loadAll();

        $category = $catModel->getBySlug($slug);
        if (!$category) {
            self::error(404, '分类不存在');
            return;
        }

        // 使用后台设置的每页显示数量
        $perPage = (int)($settings['default_per_page'] ?? 12);
        $perPage = max(6, min(60, $perPage));
        $sites   = $siteModel->getSitesByCategory((int)$category['id'], $page, $perPage, $sort);
        $total   = $siteModel->countByCategory((int)$category['id']);
        $totalPages = (int)ceil($total / max(1, $perPage));

        $showWeight  = (int)($settings['show_weight'] ?? '1');
        $categories  = $catModel->getSidebarCategories();
        $sparks      = $siteModel->getDailyViewsBatch(array_column($sites, 'id'), 7);

        // TDK：优先用分类设置的SEO字段
        $siteName    = $settings['site_name'] ?? '';
        $seoTitle    = $category['seo_title'] ?: $category['name'] . ' - ' . $siteName;
        $seoDesc     = $category['seo_desc']  ?: '收录' . $total . '个优质' . $category['name'] . '，找' . $category['name'] . '就来' . $siteName;
        $seoKeywords = $category['name'] . ',' . $category['slug'] . ',导航,' . $siteName;

        $data = compact(
            'category', 'sites', 'slug', 'page', 'sort',
            'total', 'totalPages', 'perPage',
            'seoTitle', 'seoDesc', 'seoKeywords',
            'showWeight', 'categories', 'settings', 'sparks'
        );
        Theme::render('category', $data);
    }

    /** 站点详情 */
    private static function site(array $route): void
    {
        $id = $route['id'] ?? 0;

        $siteModel = new SiteModel();
        $site = $siteModel->getSite((int)$id);

        if (!$site || $site['status'] !== 'published') {
            self::error(404, '站点不存在或未上线');
            return;
        }

        $siteModel->incrementViews((int)$id);

        // 当前是站点详情页（收录证书/友链的落地页）：告诉插件被访问的是哪个站，
        // 点徽章进来的访客记到这个站头上，首页「自动收录」按最近来访排第一
        $GLOBALS['navSiteId'] = (int)$id;


        $catModel   = new CategoryModel();
        $category   = $catModel->getById((int)$site['category_id']);
        $settings   = (new SettingsModel())->loadAll();
        $perPage    = max(4, min(24, (int)($settings['default_per_page'] ?? 12)));
        $related    = $siteModel->getRelatedSites((int)$site['category_id'], (int)$id, $perPage);
        $categories = $catModel->getSidebarCategories();
        $showWeight = (int)($settings['show_weight'] ?? 1);

        // 获取评分统计
        $ratingStats = $siteModel->getRatingStats((int)$id);

        // 获取最近7天日统计（趋势图数据）
        $trendData = $siteModel->getDailyStats((int)$id, 7);

        // 站点页TDK（SEO标题=站点名称，SEO关键词=标签）
        $siteName = $settings['site_name'] ?? '';
        $siteTags = parseTags($site['tags'] ?? '[]');
        $tagsStr  = tagsToKeywords($siteTags);
        $seoTitle = $site['name'] . ' - ' . ($category['name'] ?? '导航') . ' | ' . $siteName;
        $seoDesc  = $site['description'] ?: $site['name'] . '是' . ($category['name'] ?? '') . '分类下的优质站点';
        $seoKeywords = $tagsStr;

        $data = compact('site', 'category', 'related', 'categories', 'settings', 'showWeight', 'seoTitle', 'seoDesc', 'seoKeywords', 'ratingStats', 'trendData');
        Theme::render('site', $data);
    }

    /** 搜索页 */
    private static function search(array $route): void
    {
        $keyword = $route['q'] ?? '';
        $page    = max(1, (int)($route['cpage'] ?? 1));

        $siteModel = new SiteModel();
        $catModel  = new CategoryModel();

        $perPage = (int)setting('default_per_page', 12);
        $perPage = max(6, min(60, $perPage));
        $sites   = [];
        $total   = 0;

        if ($keyword) {
            $sites = $siteModel->searchPaged($keyword, $page, $perPage);
            $total = $siteModel->searchCount($keyword);
        }

        $totalPages = (int)ceil($total / max(1, $perPage));
        $categories = $catModel->getSidebarCategories();
        $settings   = (new SettingsModel())->loadAll();

        $seoTitle    = $keyword ? $keyword . ' - 搜索结果 - ' . ($settings['site_name'] ?? '') : '搜索 - ' . ($settings['site_name'] ?? '');
        $seoDesc     = $keyword ? '搜索 "' . $keyword . '" 的结果' : '搜索站点';
        $seoKeywords = $keyword;

        $siteStats  = $siteModel->getStats();
        $showWeight = (int)($settings['show_weight'] ?? '1');

        $data = compact('keyword', 'sites', 'page', 'total', 'totalPages', 'perPage', 'categories', 'settings', 'seoTitle', 'seoDesc', 'seoKeywords', 'siteStats', 'showWeight');
        Theme::render('search', $data);
    }

    /** 提交页（核心自带功能：2026-09-20 起不再依赖 submit 插件，开关在后台「基础设置 → 收录设置」） */
    private static function submit(array $route): void
    {
        $catModel   = new CategoryModel();
        $categories = $catModel->getSidebarCategories();
        $siteModel = new SiteModel();
        $siteStats = $siteModel->getStats();
        $settingsModel = new SettingsModel();
        $settings   = $settingsModel->loadAll();
        // 友链代码里要写本站地址；后台没填 site_url 时主题拿到的是空串，生成 href=""
        if (trim((string)($settings['site_url'] ?? '')) === '') {
            $settings['site_url'] = getSiteUrl('/');
        }

        // 提交开关 / 审核开关：核心设置项（enable_submit、need_review）
        $enable     = setting('enable_submit', '1') === '1';
        $needReview = setting('need_review', '1') === '1';

        $seoTitle    = '提交收录 - ' . ($settings['site_name'] ?? '');
        $seoDesc     = '提交您喜欢的网站到' . ($settings['site_name'] ?? '') . '，与更多用户分享优质资源';
        $seoKeywords = '提交网站,网站收录,站长提交';

        $data = compact('categories', 'siteStats', 'settings', 'enable', 'needReview', 'seoTitle', 'seoDesc', 'seoKeywords');
        Theme::render('submit', $data);
    }

    /** 网站地图 (sitemap.xml) */
    private static function sitemap(array $route): void
    {
        // sitemap.xml / robots.txt 生成是核心 SEO 引擎（core/SitemapModel.php）能力；
        // 后台管理入口为「基础设置 → 网站地图」标签页（/admin/settings.php?tab=sitemap），
        // 引擎不随任何开关变化，避免损害站点 SEO
        $sitemap = new SitemapModel();
        $shard = $route['shard'] ?? 0;

        header('Content-Type: application/xml; charset=utf-8');

        if ($shard > 0) {
            // 分片 sitemap
            $result = $sitemap->getShardContent($shard);
            if ($result['found']) {
                echo $result['xml'];
            } else {
                http_response_code(404);
                echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"></urlset>' . "\n";
            }
        } else {
            // 主 sitemap（自动判断是否为 index）
            $result = $sitemap->getContent();
            echo $result['xml'];
        }
    }

    /** robots.txt */
    private static function robots(): void
    {
        $sitemap = new SitemapModel();
        header('Content-Type: text/plain; charset=utf-8');
        echo $sitemap->generateRobotsTxt();
    }

    /** 错误页 */
    /**
     * 输出错误页并结束请求
     *
     * 这是唯一的对外出口：核心内部用 self::error()，插件在接管 route_dispatch 后
     * 需要回 404 / 403 时调用 Route::abort()。以前插件拿不到这个能力（error() 是 private），
     * 只能手写 http_response_code + Theme::render，容易和核心表现不一致。
     */
    public static function abort(int $code, string $message): void
    {
        http_response_code($code);
        $settings = (new SettingsModel())->loadAll();
        Theme::render('error', compact('code', 'message', 'settings'));
    }

    private static function error(int $code, string $message): void
    {
        self::abort($code, $message);
    }
}
