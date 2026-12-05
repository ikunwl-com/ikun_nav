<?php
/**
 * 站点业务逻辑层
 * 处理站点 CRUD、分类内容渲染、推荐管理等核心业务
 */

class SiteModel
{
    /**
     * 获取全局推荐站点（首页热门推荐）
     * 从 site_features 表读取推荐，按权重降序取前 N 条
     */
    public function getGlobalFeatured(int $limit = 6): array
    {
        $tblSites = Database::table('sites');
        $tblFeat  = Database::table('site_features');
        $tblCats  = Database::table('categories');

        $sql = "SELECT s.*, c.slug AS category_slug
                FROM {$tblFeat} sf
                INNER JOIN {$tblSites} s ON s.id = sf.site_id
                LEFT JOIN {$tblCats} c ON s.category_id = c.id
                WHERE s.status = 'published'
                  AND sf.is_excluded = 0
                ORDER BY sf.feature_order ASC, (s.br_pc + s.br_mobile) DESC
                LIMIT ?";
        return Database::query($sql, [$limit]);
    }

    /**
     * 获取分类下展示站点（推荐优先 + 不足补位 + 超过截断）
     * @param int $categoryId 分类 ID
     * @param int $limit 展示上限
     * @param string $fillSort 补位排序方式：newest/views/br
     * @return array 站点列表
     */
    public function getCategorySites(int $categoryId, int $limit = 12, string $fillSort = 'newest'): array
    {
        $tblSites = Database::table('sites');
        $tblFeat  = Database::table('site_features');

        // 1. 获取该分类的推荐站点
        $sql = "SELECT s.*, c.slug AS category_slug FROM {$tblSites} s
                INNER JOIN {$tblFeat} sf ON s.id = sf.site_id
                LEFT JOIN " . Database::table('categories') . " c ON s.category_id = c.id
                WHERE sf.category_id = ? AND s.status = 'published'
                ORDER BY sf.feature_order ASC";
        $featured = Database::query($sql, [$categoryId]);

        // 2. 不足补位
        $needed = $limit - count($featured);
        if ($needed > 0) {
            $featuredIds = array_column($featured, 'id');
            $placeholders = $featuredIds ? implode(',', array_fill(0, count($featuredIds), '?')) : '0';

            switch ($fillSort) {
                case 'views': $orderColumn = 'views'; break;
                case 'br':    $orderColumn = '(br_pc + br_mobile)'; break;
                default:      $orderColumn = 'created_at'; break;
            }

            $sql = "SELECT s.*, c.slug AS category_slug FROM {$tblSites} s
                    LEFT JOIN " . Database::table('categories') . " c ON s.category_id = c.id
                    WHERE s.category_id = ? AND s.status = 'published'
                    AND s.id NOT IN ({$placeholders})
                    ORDER BY {$orderColumn} DESC
                    LIMIT ?";

            $params = array_merge([$categoryId], $featuredIds, [$needed]);
            $fill = Database::query($sql, $params);
            $featured = array_merge($featured, $fill);
        }

        // 3. 超过截断
        return array_slice($featured, 0, $limit);
    }

    /**
     * 获取分类下展示站点（纯排序，不按推荐置顶）
     */
    public function getSitesByCategory(int $categoryId, int $page = 1, int $perPage = 24, string $sort = 'newest'): array
    {
        $tbl = Database::table('sites');
        $offset = ($page - 1) * $perPage;

        // 根据 sort 参数确定排序字段
        switch ($sort) {
            case 'br':
                $orderColumn = 's.is_featured DESC, (COALESCE(s.br_pc, 0) + COALESCE(s.br_mobile, 0)) DESC, s.created_at DESC';
                break;
            case 'views':
                $orderColumn = 's.views DESC, s.created_at DESC';
                break;
            case 'clicks':
                $orderColumn = 's.clicks DESC, s.created_at DESC';
                break;
            case 'time':
                $orderColumn = 's.created_at DESC';
                break;
            case 'newest':
            default:
                $orderColumn = 's.created_at DESC';
                $sort = 'newest';
                break;
        }

        $sql = "SELECT s.*, c.slug AS category_slug FROM {$tbl} s
                LEFT JOIN " . Database::table('categories') . " c ON s.category_id = c.id
                WHERE s.category_id = ? AND s.status = 'published'
                ORDER BY {$orderColumn}
                LIMIT " . (int)$perPage . " OFFSET " . (int)$offset;
        return Database::query($sql, [$categoryId]);
    }

    /**
     * 获取站点总数（按分类）
     */
    public function countByCategory(int $categoryId): int
    {
        $tbl = Database::table('sites');
        return (int)Database::scalar(
            "SELECT COUNT(*) FROM {$tbl} WHERE category_id = ? AND status = 'published'",
            [$categoryId]
        );
    }

    /**
     * 获取所有已发布站点（分页）
     */
    public function getAllPublished(int $page = 1, int $perPage = 20, string $sort = 'created_at'): array
    {
        $tbl = Database::table('sites');
        $offset = ($page - 1) * $perPage;

        switch ($sort) {
            case 'views':  $orderColumn = 'views DESC'; break;
            case 'clicks': $orderColumn = 'clicks DESC'; break;
            case 'name':   $orderColumn = 'name ASC'; break;
            default:       $orderColumn = 'created_at DESC'; break;
        }

        $limit  = (int)$perPage;
        $offset = (int)$offset;
        $sql = "SELECT * FROM {$tbl}
                WHERE status = 'published'
                ORDER BY {$orderColumn}
                LIMIT {$limit} OFFSET {$offset}";
        return Database::query($sql, []);
    }

    // 「获取所有已发布且未加入虫洞的站点」原在这里实现，条件里引用了 wormhole_status
    // 字段；全项目零调用（2026-09-20 核实），且虫洞字段已交还 wormhole 插件维护，
    // 故整个方法删除。将来若真要用，应由虫洞插件自己实现。

    /**
     * 增加浏览量
     */
    /**
     * 增加浏览量（点入：用户浏览详情页）
     * 同步更新 views（兼容旧统计）、clicks_in（排行榜用）和日统计表
     */
    public function incrementViews(int $id): void
    {
        $tbl = Database::table('sites');
        Database::execute("UPDATE {$tbl} SET views = COALESCE(views, 0) + 1, clicks_in = COALESCE(clicks_in, 0) + 1 WHERE id = ?", [$id]);
        // 同时写入日统计表
        $this->recordDailyStats($id, 'views');
    }

    /**
     * 增加点击量（点出：用户点击"访问网站"按钮跳转到目标站）
     * 同步更新 clicks（兼容旧统计）、clicks_out（排行榜用）和日统计表
     */
    public function incrementClicks(int $id): void
    {
        $tbl = Database::table('sites');
        Database::execute("UPDATE {$tbl} SET clicks = COALESCE(clicks, 0) + 1, clicks_out = COALESCE(clicks_out, 0) + 1 WHERE id = ?", [$id]);
        // 同时写入日统计表
        $this->recordDailyStats($id, 'clicks');
    }

    /**
     * 记录站点日统计（浏览量/点击量）
     * 使用 INSERT ... ON DUPLICATE KEY UPDATE 实现按天累加
     * @param int $siteId 站点ID
     * @param string $type 统计类型：views | clicks
     * @param int $count 增加数量（默认1）
     */
    public function recordDailyStats(int $siteId, string $type, int $count = 1): void
    {
        $tbl = Database::table('site_daily_stats');
        $today = date('Y-m-d');

        if ($type === 'views') {
            $sql = "INSERT INTO {$tbl} (site_id, stat_date, views, clicks)
                    VALUES (?, ?, ?, 0)
                    ON DUPLICATE KEY UPDATE views = views + ?";
        } else {
            $sql = "INSERT INTO {$tbl} (site_id, stat_date, views, clicks)
                    VALUES (?, ?, 0, ?)
                    ON DUPLICATE KEY UPDATE clicks = clicks + ?";
        }

        Database::execute($sql, [$siteId, $today, $count, $count]);

        // 每天只清理一次（用文件标记记录上次清理日期，避免每次写入都执行 DELETE）
        $this->cleanupDailyStatsIfNeeded(30);
    }

    /**
     * 每天只执行一次清理（基于文件标记，避免高频 DELETE）
     * 保留 30 天数据：详情页趋势、卡片 7 日点入、日/周/月榜都从这里取
     */
    private function cleanupDailyStatsIfNeeded(int $keepDays = 7): void
    {
        $flagFile = sys_get_temp_dir() . '/nav_stats_cleanup_' . md5(__DIR__) . '.txt';
        $today = date('Y-m-d');
        $lastCleanup = @file_get_contents($flagFile);
        if ($lastCleanup === $today) {
            return; // 今天已经清理过
        }
        $this->cleanupDailyStats($keepDays);
        @file_put_contents($flagFile, $today, LOCK_EX);
    }

    /**
     * 清理过期的日统计数据
     * @param int $keepDays 保留天数（默认90天）
     */
    public function cleanupDailyStats(int $keepDays = 90): void
    {
        $tbl = Database::table('site_daily_stats');
        $cutoff = date('Y-m-d', strtotime("-{$keepDays} days"));
        Database::execute("DELETE FROM {$tbl} WHERE stat_date < ?", [$cutoff]);
    }

    /**
     * 获取站点最近 N 天的日统计数据（用于趋势图）
     * @param int $siteId 站点ID
     * @param int $days 天数（默认7天）
     * @return array 按日期升序排列的数组 [['date'=>'08-01','views'=>5,'clicks'=>2], ...]
     */
    public function getDailyStats(int $siteId, int $days = 7): array
    {
        $tbl = Database::table('site_daily_stats');
        $startDate = date('Y-m-d', strtotime("-{$days} days"));

        // 查询最近 N 天的真实数据
        $rows = Database::query(
            "SELECT stat_date, views, clicks FROM {$tbl}
             WHERE site_id = ? AND stat_date >= ?
             ORDER BY stat_date ASC",
            [$siteId, $startDate]
        );

        // 构建日期映射
        $dataMap = [];
        foreach ($rows as $row) {
            $dateKey = date('n-j', strtotime($row['stat_date']));
            $dataMap[$dateKey] = [
                'views'  => (int)$row['views'],
                'clicks' => (int)$row['clicks'],
            ];
        }

        // 补全缺失日期（返回0）
        $result = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = date('n-j', strtotime("-{$i} days"));
            $result[] = [
                'date'   => $d,
                'views'  => $dataMap[$d]['views'] ?? 0,
                'clicks' => $dataMap[$d]['clicks'] ?? 0,
            ];
        }

        return $result;
    }

    /**
     * 批量增加浏览量（用于首页/分类页展示统计，避免 N+1）
     * 同步更新 views 和 clicks_in
     */
    public function incrementViewsBatch(array $ids): void
    {
        $ids = array_unique(array_map('intval', $ids));
        $ids = array_filter($ids, function($v){ return $v > 0; });
        if (empty($ids)) return;

        $tbl = Database::table('sites');
        // 使用 CASE WHEN 批量更新 views 和 clicks_in，避免 N+1
        $viewCases = [];
        $inCases   = [];
        foreach ($ids as $id) {
            $viewCases[] = "WHEN {$id} THEN COALESCE(views, 0) + 1";
            $inCases[]   = "WHEN {$id} THEN COALESCE(clicks_in, 0) + 1";
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "UPDATE {$tbl} SET views = CASE id " . implode(' ', $viewCases) . " ELSE views END, clicks_in = CASE id " . implode(' ', $inCases) . " ELSE clicks_in END WHERE id IN ({$placeholders})";
        Database::execute($sql, array_values($ids));
    }

    /**
     * 搜索站点（前台）
     * 优先使用 FULLTEXT 索引（MATCH AGAINST），不可用时回退到 LIKE
     * 支持多字段匹配：name、description、url、tags
     * @param string $keyword 关键词
     * @param int $page 页码
     * @param int $perPage 每页数量
     * @return array 站点列表
     */
    public function searchPaged(string $keyword, int $page = 1, int $perPage = 12): array
    {
        $tblSites = Database::table('sites');
        $tblCats  = Database::table('categories');
        $offset   = ($page - 1) * $perPage;
        $limit    = (int)$perPage;
        $offset   = (int)$offset;

        // 尝试 FULLTEXT 搜索
        if (self::supportsFulltext()) {
            try {
                $sql = "SELECT s.*, c.slug AS category_slug,
                            MATCH(s.name, s.description, s.url, s.tags) AGAINST (? IN BOOLEAN MODE) AS relevance_score
                        FROM {$tblSites} s
                        LEFT JOIN {$tblCats} c ON s.category_id = c.id
                        WHERE s.status = 'published'
                          AND MATCH(s.name, s.description, s.url, s.tags) AGAINST (? IN BOOLEAN MODE)
                        ORDER BY relevance_score DESC, s.created_at DESC
                        LIMIT {$limit} OFFSET {$offset}";
                // BOOLEAN MODE 关键词需要处理：空格转 +，保留短语
                $ftKeyword = $this->prepareFulltextKeyword($keyword);
                return Database::query($sql, [$ftKeyword, $ftKeyword]);
            } catch (PDOException $e) {
                // FULLTEXT 不可用，标记并回退到 LIKE
                self::$fulltextSupported = false;
                Logger::log('search_fallback', "[搜索回退LIKE] FULLTEXT不可用: {$e->getMessage()}");
            }
        }

        // LIKE 回退方案
        $kw = '%' . $keyword . '%';
        $sql = "SELECT s.*, c.slug AS category_slug,
                    (CASE
                        WHEN s.name LIKE ? THEN 6
                        WHEN s.tags LIKE ? THEN 3
                        WHEN s.description LIKE ? THEN 2
                        WHEN s.url LIKE ? THEN 1
                        ELSE 0
                    END) AS relevance_score
                FROM {$tblSites} s
                LEFT JOIN {$tblCats} c ON s.category_id = c.id
                WHERE s.status = 'published'
                  AND (s.name LIKE ? OR s.description LIKE ?
                       OR s.url LIKE ? OR s.tags LIKE ?)
                ORDER BY relevance_score DESC, s.created_at DESC
                LIMIT {$limit} OFFSET {$offset}";

        $params = array_fill(0, 8, $kw);
        return Database::query($sql, $params);
    }

    /**
     * 搜索站点总数（前台）
     * 优先 FULLTEXT，回退 LIKE
     */
    public function searchCount(string $keyword): int
    {
        $tbl = Database::table('sites');

        if (self::supportsFulltext()) {
            try {
                $ftKeyword = $this->prepareFulltextKeyword($keyword);
                return (int)Database::scalar(
                    "SELECT COUNT(*) FROM {$tbl}
                     WHERE status = 'published'
                       AND MATCH(name, description, url, tags) AGAINST (? IN BOOLEAN MODE)",
                    [$ftKeyword]
                );
            } catch (PDOException $e) {
                self::$fulltextSupported = false;
            }
        }

        $kw  = '%' . $keyword . '%';
        return (int)Database::scalar(
            "SELECT COUNT(*) FROM {$tbl}
             WHERE status = 'published'
               AND (name LIKE ? OR description LIKE ?
                    OR url LIKE ? OR tags LIKE ?)",
            array_fill(0, 4, $kw)
        );
    }

    /**
     * 检测是否支持 FULLTEXT 索引（静态缓存检测结果）
     */
    private static ?bool $fulltextSupported = null;

    private static function supportsFulltext(): bool
    {
        if (self::$fulltextSupported !== null) {
            return self::$fulltextSupported;
        }
        // 尝试一条轻量查询检测 ft_search 索引是否存在
        try {
            $tbl = Database::table('sites');
            $row = Database::queryOne(
                "SELECT COUNT(*) AS cnt FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = ?
                   AND INDEX_NAME = 'ft_search'",
                [$tbl]
            );
            self::$fulltextSupported = !empty($row['cnt']);
        } catch (Throwable $e) {
            self::$fulltextSupported = false;
        }
        return self::$fulltextSupported;
    }

    /**
     * 准备 FULLTEXT BOOLEAN MODE 关键词
     * - 空格分隔的词转为 +word（必须包含）
     * - 保留引号短语
     */
    private function prepareFulltextKeyword(string $keyword): string
    {
        $keyword = trim($keyword);
        if ($keyword === '') {
            return '';
        }
        // 如果包含引号，视为短语，直接返回
        if (strpos($keyword, '"') !== false) {
            return $keyword;
        }
        // 空格分隔的词，每个词前加 +
        $words = preg_split('/\s+/u', $keyword);
        $words = array_filter($words, function($w) { return $w !== ''; });
        return implode(' ', array_map(function($w) {
            // 避免特殊字符导致语法错误
            $w = preg_replace('/[+\-<>~*()"]/', '', $w);
            return $w ? '+' . $w . '*' : '';
        }, $words));
    }

    /**
     * 获取同分类推荐（站点详情页底部）
     */
    public function getRelatedSites(int $categoryId, int $excludeId, int $limit = 3): array
    {
        $tblSites = Database::table('sites');
        $tblCats = Database::table('categories');
        $sql = "SELECT s.*, c.slug AS category_slug
                FROM {$tblSites} s
                LEFT JOIN {$tblCats} c ON s.category_id = c.id
                WHERE s.category_id = ? AND s.status = 'published' AND s.id != ?
                ORDER BY (s.br_pc + s.br_mobile) DESC
                LIMIT ?";
        return Database::query($sql, [$categoryId, $excludeId, $limit]);
    }

    /**
     * 获取单个站点详情
     */
    public function getSite(int $id): ?array
    {
        $tblSites = Database::table('sites');
        $tblCats  = Database::table('categories');
        $sql = "SELECT s.*, c.slug AS category_alias, c.name AS category_name
                FROM {$tblSites} s
                LEFT JOIN {$tblCats} c ON s.category_id = c.id
                WHERE s.id = ? LIMIT 1";
        $rows = Database::query($sql, [$id]);
        return $rows[0] ?? null;
    }

    /**
     * 获取全部站点（后台管理）
     */
    public function getAllSites(int $page = 1, int $perPage = 20, array $filters = []): array
    {
        $tbl = Database::table('sites');
        $offset = ($page - 1) * $perPage;

        $where = [];
        $params = [];

        if (!empty($filters['category_id'])) {
            $where[] = 'category_id = ?';
            $params[] = $filters['category_id'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['keyword'])) {
            $where[] = '(name LIKE ? OR url LIKE ?)';
            $kw = '%' . $filters['keyword'] . '%';
            $params[] = $kw;
            $params[] = $kw;
        }
        if (isset($filters['featured'])) {
            $where[] = 'is_featured = ?';
            $params[] = $filters['featured'];
        }

        $whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $limit  = (int)$perPage;
        $offset = (int)$offset;
        $sql = "SELECT * FROM {$tbl} {$whereClause} ORDER BY created_at DESC LIMIT {$limit} OFFSET {$offset}";

        return Database::query($sql, $params);
    }

    /**
     * 统计站点总数（后台）
     */
    public function countAll(array $filters = []): int
    {
        $tbl = Database::table('sites');
        $where = [];
        $params = [];

        if (!empty($filters['category_id'])) {
            $where[] = 'category_id = ?';
            $params[] = $filters['category_id'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'status = ?';
            $params[] = $filters['status'];
        }
        if (!empty($filters['keyword'])) {
            $where[] = '(name LIKE ? OR url LIKE ?)';
            $kw = '%' . $filters['keyword'] . '%';
            $params[] = $kw;
            $params[] = $kw;
        }

        $whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        return (int)Database::scalar("SELECT COUNT(*) FROM {$tbl} {$whereClause}", $params);
    }

    // ========== 重复收录检测（域名级） ==========
    // 背景：提交链路（api/index.php 的 api_submit / api_open_submit）与后台「站点管理」
    // 原先都没有查重，同一个域名可以反复进库；只有 plugins/auto-link 插件自带查重
    // （AutoLinkModel::findExistingSite），核心这条链路一直漏着。
    // 这里把域名级查重收进核心，供前台提交 / 开放 API / 后台新增三处共用，规则统一。

    /**
     * 提取可比较的域名：小写、去协议、去 www、去端口、去末尾点
     * 例：https://WWW.Example.com:8080/path/ → example.com
     */
    public static function normalizeDomain(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        // parse_url 要拿到 host 必须有协议头，缺失时补一个（不影响域名结果）
        if (!preg_match('/^https?:\/\//i', $url)) {
            $url = 'http://' . ltrim($url, '/');
        }
        $host = parse_url($url, PHP_URL_HOST);
        if (!is_string($host) || $host === '') {
            return '';
        }
        $host = strtolower(trim($host));
        $host = preg_replace('/^www\./', '', $host);
        return rtrim($host, '.');
    }

    /**
     * 提取可比较的完整网址：域名归一化 + 保留路径（去末尾斜杠、忽略查询串与锚点）
     */
    public static function normalizeUrl(string $url): string
    {
        $domain = self::normalizeDomain($url);
        if ($domain === '') {
            return '';
        }
        $path = '';
        if (preg_match('/^https?:\/\//i', trim($url))) {
            $p = parse_url(trim($url), PHP_URL_PATH);
            $path = is_string($p) ? rtrim($p, '/') : '';
        }
        return $domain . $path;
    }

    /**
     * 查找与给定网址「同域名」的已收录站点（published / pending 才算占位）
     *
     * @param string $url       待查网址
     * @param int    $excludeId 排除的站点 ID（编辑已有站点时传自身 ID，避免自己撞自己）
     * @return array|null 命中时返回 ['id','name','url','status','same_url'=>bool]，
     *                    same_url 为 true 表示连路径都一致（完全的重复提交）
     */
    public function findDuplicateSite(string $url, int $excludeId = 0): ?array
    {
        $domain = self::normalizeDomain($url);
        if ($domain === '') {
            return null;
        }

        $tbl = Database::table('sites');
        // 库里的 url 带协议、路径、端口，用 SQL 现场剥出 host 再比对：
        // SUBSTRING_INDEX(url,'://',-1) 去掉协议 → 按 '/' 取首段 → 按 ':' 去掉端口 → TRIM 去掉 www.
        $sql = "SELECT id, name, url, status FROM {$tbl}
                WHERE status IN ('published', 'pending')
                  AND id <> ?
                  AND LOWER(TRIM(LEADING 'www.' FROM
                        SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(url, '://', -1), '/', 1), ':', 1)
                      )) = ?
                LIMIT 1";

        $row = Database::queryOne($sql, [$excludeId, $domain]);
        if (!$row) {
            return null;
        }
        // 区分「完全同一个网址」与「同域名不同栏目」，前端好给不同的提示文案
        $row['same_url'] = (self::normalizeUrl($url) === self::normalizeUrl((string)$row['url']));
        return $row;
    }

    /**
     * 创建站点
     * 优先复用已删除的空缺 ID，没有空缺时再自增
     */
    /**
     * 可写入的站点字段清单（增删字段只改这里一处）
     * 两段 INSERT（复用空缺 ID / 自增插入）都从它生成 SQL。
     *
     * 2026-09-20 踩过的坑：这里原先是两段手写 SQL，字段要改两遍。
     * `submit_email`（前台提交者邮箱）两处都漏了 —— 前台明明采集了邮箱、
     * api/index.php 也把 submit_email 传了进来，却被 create() 静默丢掉，
     * 表现是「后台提交审核 → 待审核列表的联系邮箱永远是空」。
     */
    private const CREATE_FIELDS = [
        'name', 'url', 'category_id', 'description',
        'br_pc', 'br_mobile', 'br_360', 'br_shenma', 'tags',
        'is_featured', 'sort_order', 'status', 'submit_ip',
        'submit_email', 'subtitle',
    ];

    /** CREATE_FIELDS 的默认值（未提供的字段用它兜底） */
    private const CREATE_DEFAULTS = [
        'description'  => '',
        'br_pc'        => 0,
        'br_mobile'    => 0,
        'br_360'       => 0,
        'br_shenma'    => 0,
        'tags'         => '[]',
        'is_featured'  => 0,
        'sort_order'   => 0,
        'status'       => 'published',
        'submit_ip'    => '',
        'submit_email' => '',
        'subtitle'     => '',
        'source'       => '',
    ];

    public function create(array $data): int
    {
        $tbl = Database::table('sites');
        $tblDel = Database::table('deleted_ids');

        // source（收录来源）是后加字段：老库没跑升级时不能出现在 INSERT 里，否则报 Unknown column
        $fields = self::CREATE_FIELDS;
        if (self::hasSource()) {
            $fields[] = 'source';
        }

        $cols   = implode(', ', $fields);
        $marks  = implode(', ', array_fill(0, count($fields), '?'));
        $values = [];
        foreach ($fields as $field) {
            $values[] = $data[$field] ?? (self::CREATE_DEFAULTS[$field] ?? null);
        }

        // 1) 优先从回收队列取最小的空缺 ID
        $gapId = (int)Database::scalar(
            "SELECT id FROM {$tblDel} ORDER BY id ASC LIMIT 1"
        );

        if ($gapId > 0) {
            // 从队列移除，复用这个 ID
            Database::execute("DELETE FROM {$tblDel} WHERE id = ?", [$gapId]);
            Database::execute(
                "INSERT INTO {$tbl} (id, {$cols}) VALUES (?, {$marks})",
                array_merge([$gapId], $values)
            );
            $newId = $gapId;
        } else {
            // 2) 没有可复用的空缺 ID，正常自增插入
            $newId = Database::insert(
                "INSERT INTO {$tbl} ({$cols}) VALUES ({$marks})",
                $values
            );
        }
        if (self::hasPublishedAt()) {
            Database::execute("UPDATE {$tbl} SET published_at = NOW() WHERE id = ? AND status = 'published'", [$newId]);
        }
        self::clearRankingCache();
        return $newId;
    }

    /**
     * 更新站点
     */
    public function update(int $id, array $data): int
    {
        $tbl = Database::table('sites');
        $fields = [];
        $params = [];

        $allowedFields = ['name', 'url', 'category_id', 'description',
            'br_pc', 'br_mobile', 'br_360', 'br_shenma', 'tags',
            'is_featured', 'sort_order', 'status', 'subtitle'];

        foreach ($allowedFields as $field) {
            if (array_key_exists($field, $data)) {
                $fields[] = "{$field} = ?";
                $params[] = $data[$field];
            }
        }

        if (empty($fields)) {
            return 0;
        }
        // 首次上线才记收录时间，下线后再上线保留原值
        if (($data['status'] ?? '') === 'published' && self::hasPublishedAt()) {
            $fields[] = 'published_at = COALESCE(published_at, NOW())';
        }

        $params[] = $id;
        $setClause = implode(', ', $fields);
        $result = Database::execute("UPDATE {$tbl} SET {$setClause} WHERE id = ?", $params);
        self::clearRankingCache();
        return $result;
    }

    /**
     * 删除站点（并记录空缺ID到回收队列）
     */
    public function delete(int $id): int
    {
        $tbl = Database::table('sites');
        $tblFeat = Database::table('site_features');
        $tblDel = Database::table('deleted_ids');

        // 先删除关联数据
        Database::execute("DELETE FROM {$tblFeat} WHERE site_id = ?", [$id]);
        
        // 记录空缺 ID 到回收队列（忽略重复）
        Database::execute("INSERT IGNORE INTO {$tblDel} (id) VALUES (?)", [$id]);

        // 删除站点
        $result = Database::execute("DELETE FROM {$tbl} WHERE id = ?", [$id]);
        self::clearRankingCache();
        return $result;
    }

    /**
     * 获取待审核站点
     */
    public function getPendingSites(int $limit = 20): array
    {
        $tbl = Database::table('sites');
        return Database::query(
            "SELECT * FROM {$tbl} WHERE status = 'pending' ORDER BY created_at DESC LIMIT ?",
            [$limit]
        );
    }

    /**
     * 获取统计数据（合并为单条查询，减少数据库往返）
     */
    public function getStats(): array
    {
        $tbl = Database::table('sites');
        $tblFeat = Database::table('site_features');

        // 单条查询获取总数、已发布、待审核、总浏览、总点击
        $sql = "SELECT
                    COUNT(*) AS total,
                    SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) AS published,
                    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending,
                    COALESCE(SUM(views), 0) AS total_views,
                    COALESCE(SUM(clicks), 0) AS total_clicks
                FROM {$tbl}";
        $row = Database::queryOne($sql) ?? [];

        // 推荐数单独查询（涉及 JOIN）
        $featured = (int)Database::scalar(
            "SELECT COUNT(*) FROM {$tblFeat} sf INNER JOIN {$tbl} s ON s.id = sf.site_id WHERE s.status = 'published'"
        );

        return [
            'total'        => (int)($row['total'] ?? 0),
            'published'    => (int)($row['published'] ?? 0),
            'pending'      => (int)($row['pending'] ?? 0),
            'total_views'  => (int)($row['total_views'] ?? 0),
            'total_clicks' => (int)($row['total_clicks'] ?? 0),
            'featured'     => $featured,
        ];
    }

    /**
     * 获取点击排行
     */
    public function getTopClicked(int $limit = 10): array
    {
        $tbl = Database::table('sites');
        return Database::query(
            "SELECT * FROM {$tbl} WHERE status = 'published' ORDER BY clicks DESC LIMIT ?",
            [$limit]
        );
    }

    // ==================== 评分系统 ====================

    /**
     * 提交评分（1-5星）
     * 同一IP对同一站点只能评分一次
     * @return array ['success'=>bool, 'message'=>string, 'avg'=>float, 'count'=>int]
     */
    public function submitRating(int $siteId, int $rating, string $ip): array
    {
        if ($rating < 1 || $rating > 5) {
            return ['success' => false, 'message' => '评分需在 1~5 星之间'];
        }

        $tbl = Database::table('site_ratings');
        $siteTbl = Database::table('sites');

        // 检查站点是否存在且已发布
        $exists = Database::scalar(
            "SELECT COUNT(*) FROM {$siteTbl} WHERE id = ? AND status = 'published'",
            [$siteId]
        );
        if (!$exists) {
            return ['success' => false, 'message' => '站点不存在或未上线'];
        }

        // 同一IP只能评一次
        $already = Database::scalar(
            "SELECT COUNT(*) FROM {$tbl} WHERE site_id = ? AND ip = ?",
            [$siteId, $ip]
        );
        if ($already) {
            return ['success' => false, 'message' => '您已评分过该站点'];
        }

        Database::execute(
            "INSERT INTO {$tbl} (site_id, rating, ip) VALUES (?, ?, ?)",
            [$siteId, $rating, $ip]
        );

        $stats = $this->getRatingStats($siteId);
        return array_merge(['success' => true, 'message' => '评分成功'], $stats);
    }

    /**
     * 获取站点评分统计
     * @return array ['avg'=>float, 'count'=>int]
     */
    public function getRatingStats(int $siteId): array
    {
        $tbl = Database::table('site_ratings');
        $avg = Database::scalar(
            "SELECT COALESCE(AVG(rating), 0) FROM {$tbl} WHERE site_id = ?",
            [$siteId]
        );
        $count = Database::scalar(
            "SELECT COUNT(*) FROM {$tbl} WHERE site_id = ?",
            [$siteId]
        );
        return ['avg' => round((float)$avg, 1), 'count' => (int)$count];
    }

    // ==================== 反馈系统 ====================

    /**
     * 提交站点反馈
     * @param int $siteId 站点ID
     * @param string $type 反馈类型：url_change/broken/error/other
     * @param string $content 反馈内容
     * @param string $email 提交者邮箱（可选）
     * @param string $ip 提交者IP
     * @return bool
     */
    public function submitFeedback(int $siteId, string $type, string $content, string $email, string $ip): bool
    {
        $tbl = Database::table('site_feedback');
        $validTypes = ['url_change', 'broken', 'error', 'other'];
        if (!in_array($type, $validTypes, true)) {
            $type = 'other';
        }
        if (empty($content)) {
            return false;
        }

        return Database::execute(
            "INSERT INTO {$tbl} (site_id, type, content, email, ip) VALUES (?, ?, ?, ?, ?)",
            [$siteId, $type, $content, $email, $ip]
        ) > 0;
    }

    /**
     * 获取站点的反馈列表
     * @return array 反馈列表
     */
    public function getFeedbackBySite(int $siteId, int $limit = 10): array
    {
        $tbl = Database::table('site_feedback');
        return Database::query(
            "SELECT * FROM {$tbl} WHERE site_id = ? ORDER BY created_at DESC LIMIT ?",
            [$siteId, $limit]
        );
    }

    /**
     * 获取全部待处理反馈（后台用）
     */
    public function getPendingFeedback(int $page = 1, int $perPage = 20): array
    {
        $tbl = Database::table('site_feedback');
        $perPage = max(1, (int)$perPage);
        $offset  = ($page - 1) * $perPage;
        $limit   = (int)$perPage;
        $offset  = (int)$offset;
        return Database::query(
            "SELECT f.*, s.name AS site_name FROM {$tbl} f
             LEFT JOIN " . Database::table('sites') . " s ON f.site_id = s.id
             WHERE f.status = 'pending'
             ORDER BY f.created_at DESC
             LIMIT {$limit} OFFSET {$offset}",
            []
        );
    }

    /** 反馈类型 => 中文标签（后台与前台共用，新增类型只改这里） */
    public const FEEDBACK_TYPES = [
        'url_change' => '网址变更',
        'broken'     => '链接失效',
        'error'      => '内容错误',
        'other'      => '其他',
    ];

    /** 反馈状态 => 中文标签 */
    public const FEEDBACK_STATUS = [
        'pending'  => '待处理',
        'resolved' => '已处理',
        'ignored'  => '已忽略',
    ];

    /** 合法的反馈状态（写操作只接受这三个，避免 SQL 里出现任意值） */
    private const FEEDBACK_STATUS_KEYS = ['pending', 'resolved', 'ignored'];

    /**
     * 把筛选条件编译成 WHERE 子句 + 参数（列表与计数共用，保证两边条件永远一致）
     * @return array [string $where, array $params]
     */
    private function buildFeedbackFilter(array $filters): array
    {
        $where  = '';
        $params = [];
        $conds  = [];

        $status = (string)($filters['status'] ?? '');
        if ($status !== '' && in_array($status, self::FEEDBACK_STATUS_KEYS, true)) {
            $conds[]  = 'f.status = ?';
            $params[] = $status;
        }

        $type = (string)($filters['type'] ?? '');
        if ($type !== '' && isset(self::FEEDBACK_TYPES[$type])) {
            $conds[]  = 'f.type = ?';
            $params[] = $type;
        }

        // 站点搜索：站名模糊匹配，或站点 ID 精确匹配（填数字时按 ID 查更准）
        $kw = trim((string)($filters['site'] ?? ''));
        if ($kw !== '') {
            if (preg_match('/^\d+$/', $kw)) {
                $conds[]  = 'f.site_id = ?';
                $params[] = (int)$kw;
            } else {
                $conds[]  = '(s.name LIKE ? OR f.content LIKE ?)';
                $params[] = '%' . $kw . '%';
                $params[] = '%' . $kw . '%';
            }
        }

        if ($conds) {
            $where = 'WHERE ' . implode(' AND ', $conds);
        }
        return [$where, $params];
    }

    /**
     * 后台反馈列表（支持 status / type / 站点关键词 筛选 + 分页）
     * @param array $filters ['status'=>'', 'type'=>'', 'site'=>'']
     * @return array 每行带 site_name（站点已删除时为 null）
     */
    public function getFeedbackList(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        [$where, $params] = $this->buildFeedbackFilter($filters);
        $perPage = max(1, min(100, (int)$perPage));
        $offset  = (int)((max(1, (int)$page) - 1) * $perPage);
        $tbl     = Database::table('site_feedback');

        return Database::query(
            "SELECT f.*, s.name AS site_name FROM {$tbl} f
             LEFT JOIN " . Database::table('sites') . " s ON f.site_id = s.id
             {$where}
             ORDER BY f.created_at DESC
             LIMIT {$perPage} OFFSET {$offset}",
            $params
        );
    }

    /** 反馈总数（与 getFeedbackList 同筛选条件，用于分页） */
    public function getFeedbackCount(array $filters = []): int
    {
        [$where, $params] = $this->buildFeedbackFilter($filters);
        $tbl = Database::table('site_feedback');
        return (int)Database::scalar(
            "SELECT COUNT(*) FROM {$tbl} f
             LEFT JOIN " . Database::table('sites') . " s ON f.site_id = s.id
             {$where}",
            $params
        );
    }

    /**
     * 反馈统计（后台统计卡用）
     * @return array ['total'=>int, 'pending'=>int, 'resolved'=>int, 'ignored'=>int, 'by_type'=>['broken'=>3, ...]]
     */
    public function getFeedbackStats(): array
    {
        $tbl   = Database::table('site_feedback');
        $stats = [
            'total'    => 0,
            'pending'  => 0,
            'resolved' => 0,
            'ignored'  => 0,
            'by_type'  => array_fill_keys(array_keys(self::FEEDBACK_TYPES), 0),
        ];

        $rows = Database::query("SELECT status, COUNT(*) AS cnt FROM {$tbl} GROUP BY status");
        foreach ($rows as $r) {
            $key = (string)$r['status'];
            $cnt = (int)$r['cnt'];
            $stats['total'] += $cnt;
            if (isset($stats[$key])) {
                $stats[$key] = $cnt;
            }
        }

        $rows = Database::query("SELECT type, COUNT(*) AS cnt FROM {$tbl} GROUP BY type");
        foreach ($rows as $r) {
            $key = (string)$r['type'];
            if (isset($stats['by_type'][$key])) {
                $stats['by_type'][$key] = (int)$r['cnt'];
            }
        }
        return $stats;
    }

    /**
     * 批量修改反馈状态
     * @param array $ids 反馈 ID 数组（非正整数会被过滤掉）
     * @param string $status pending / resolved / ignored
     * @return int 受影响行数
     */
    public function updateFeedbackStatus(array $ids, string $status): int
    {
        $ids = self::filterIds($ids);
        if (empty($ids) || !in_array($status, self::FEEDBACK_STATUS_KEYS, true)) {
            return 0;
        }
        $tbl         = Database::table('site_feedback');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        return Database::execute(
            "UPDATE {$tbl} SET status = ? WHERE id IN ({$placeholders})",
            array_merge([$status], $ids)
        );
    }

    /**
     * 批量删除反馈
     * @return int 受影响行数
     */
    public function deleteFeedback(array $ids): int
    {
        $ids = self::filterIds($ids);
        if (empty($ids)) {
            return 0;
        }
        $tbl          = Database::table('site_feedback');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        return Database::execute(
            "DELETE FROM {$tbl} WHERE id IN ({$placeholders})",
            $ids
        );
    }

    /** 把可能的脏 ID 数组清成正整数数组（批量操作的公共前置处理） */
    private static function filterIds(array $ids): array
    {
        $clean = [];
        foreach ($ids as $v) {
            $v = (int)$v;
            if ($v > 0) {
                $clean[] = $v;
            }
        }
        return array_values(array_unique($clean));
    }

    /** 获取单条反馈（后台详情用），带站点名；不存在返回 null */
    public function getFeedbackById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $tbl = Database::table('site_feedback');
        $row = Database::queryOne(
            "SELECT f.*, s.name AS site_name FROM {$tbl} f
             LEFT JOIN " . Database::table('sites') . " s ON f.site_id = s.id
             WHERE f.id = ?",
            [$id]
        );
        return $row ?: null;
    }

    /**
     * 获取首页排行榜数据（带文件缓存，TTL 5分钟）
     * 后台增删改站点时调用 clearRankingCache() 主动清缓存
     * @param int $limit 每个榜单显示数量
     * @return array ['newest'=>[], 'hottest'=>[], 'mostClicksIn'=>[], 'mostClicksOut'=>[], 'latestClicksIn'=>[], 'latestClicksOut'=>[]]
     */
    public function getRanking(int $limit = 15): array
    {
        $cacheFile = sys_get_temp_dir() . '/nav_ranking_' . $limit . '_' . md5(__DIR__) . '.json';
        $ttl = 300; // 5分钟软过期

        // 尝试读取缓存
        if (file_exists($cacheFile)) {
            $content = @file_get_contents($cacheFile);
            if ($content) {
                $cached = json_decode($content, true);
                if ($cached && isset($cached['_expire']) && $cached['_expire'] > time()) {
                    unset($cached['_expire']);
                    return $cached;
                }
            }
        }

        // 缓存未命中，查询数据库
        $tblSites = Database::table('sites');
        $tblCats  = Database::table('categories');
        $newestOrder = self::hasPublishedAt() ? 'COALESCE(s.published_at, s.created_at)' : 's.created_at';

        $newest = Database::query(
            "SELECT s.*, c.slug AS category_slug FROM {$tblSites} s
             LEFT JOIN {$tblCats} c ON s.category_id = c.id
             WHERE s.status = 'published'
             ORDER BY {$newestOrder} DESC LIMIT ?",
            [$limit]
        );

        $hottest = Database::query(
            "SELECT s.*, c.slug AS category_slug FROM {$tblSites} s
             LEFT JOIN {$tblCats} c ON s.category_id = c.id
             WHERE s.status = 'published'
             ORDER BY s.views DESC, s.created_at DESC LIMIT ?",
            [$limit]
        );

        $mostClicksOut = Database::query(
            "SELECT s.*, c.slug AS category_slug FROM {$tblSites} s
             LEFT JOIN {$tblCats} c ON s.category_id = c.id
             WHERE s.status = 'published'
             ORDER BY s.clicks_out DESC, s.created_at DESC LIMIT ?",
            [$limit]
        );

        $mostClicksIn = Database::query(
            "SELECT s.*, c.slug AS category_slug FROM {$tblSites} s
             LEFT JOIN {$tblCats} c ON s.category_id = c.id
             WHERE s.status = 'published'
             ORDER BY s.clicks_in DESC, s.created_at DESC LIMIT ?",
            [$limit]
        );

        // 最新点入 / 最新点出：按「最近一次产生该行为」的日期倒序
        // 数据源为 site_daily_stats（保留最近若干天），因此这里反映的是「近期活跃」的站点
        $tblStats = Database::table('site_daily_stats');

        $latestClicksIn = Database::query(
            "SELECT s.*, c.slug AS category_slug FROM {$tblSites} s
             LEFT JOIN {$tblCats} c ON s.category_id = c.id
             JOIN (SELECT site_id, MAX(stat_date) AS last_date FROM {$tblStats}
                   WHERE views > 0 GROUP BY site_id) d ON d.site_id = s.id
             WHERE s.status = 'published'
             ORDER BY d.last_date DESC, s.id DESC LIMIT ?",
            [$limit]
        );

        $latestClicksOut = Database::query(
            "SELECT s.*, c.slug AS category_slug FROM {$tblSites} s
             LEFT JOIN {$tblCats} c ON s.category_id = c.id
             JOIN (SELECT site_id, MAX(stat_date) AS last_date FROM {$tblStats}
                   WHERE clicks > 0 GROUP BY site_id) d ON d.site_id = s.id
             WHERE s.status = 'published'
             ORDER BY d.last_date DESC, s.id DESC LIMIT ?",
            [$limit]
        );

        $result = compact('newest', 'hottest', 'mostClicksIn', 'mostClicksOut', 'latestClicksIn', 'latestClicksOut');

        // 写入缓存
        $cacheData = $result;
        $cacheData['_expire'] = time() + $ttl;
        @file_put_contents($cacheFile, json_encode($cacheData, JSON_UNESCAPED_UNICODE), LOCK_EX);

        return $result;
    }

    /**
     * 清除排行榜缓存（站点增删改时调用）
     */
    public static function clearRankingCache(): void
    {
        $pattern = sys_get_temp_dir() . '/nav_ranking_*_*.json';
        foreach (glob($pattern) as $file) {
            @unlink($file);
        }
    }

    /**
     * sites 表是否已有 published_at 列
     *
     * 旧站覆盖新代码后、跑 install/upgrade_v2.php 之前还没有这一列，直接引用会让前台整页 500；
     * 按请求缓存，升级后下一个请求自动生效。
     */
    public static function hasPublishedAt(): bool
    {
        static $has = null;
        if ($has === null) {
            $has = (bool)Database::queryOne("SHOW COLUMNS FROM " . Database::table('sites') . " LIKE 'published_at'");
        }
        return $has;
    }

    /**
     * 视为「自动收录」的来源标记（友链来访 referer 检测 / 虫洞联盟自动创建）
     *
     * 首页「自动收录」区块里，没被友链/徽章来访过的站只列这两类；
     * 被来访过的站不受来源限制（手动投稿的站也可能被友链带进来）。
     */
    private const AUTO_SOURCES = ['auto', 'wormhole'];

    /**
     * sites 表是否已有 source 列（收录来源：manual/auto/wormhole/admin/api）
     *
     * 与 hasPublishedAt 同理：老库没跑 install/upgrade_v2.php 前不能直接引用，
     * 否则 INSERT/ORDER BY 里带上这一列会整页 500。按请求缓存，升级后下一个请求自动生效。
     */
    public static function hasSource(): bool
    {
        static $has = null;
        if ($has === null) {
            $has = (bool)Database::queryOne("SHOW COLUMNS FROM " . Database::table('sites') . " LIKE 'source'");
        }
        return $has;
    }

    /**
     * sites 表是否已有 last_visit_at 列（最近一次友链来访时间）
     *
     * 同 hasSource：老库没跑 install/upgrade_v2.php 前不能引用这一列，按请求缓存。
     */
    public static function hasLastVisitAt(): bool
    {
        static $has = null;
        if ($has === null) {
            $has = (bool)Database::queryOne("SHOW COLUMNS FROM " . Database::table('sites') . " LIKE 'last_visit_at'");
        }
        return $has;
    }

    /**
     * 记一次友链来访（只对已发布站点生效）
     *
     * 已收录站点二次从友链点进来时调用，首页「自动收录」据此按「最近来访」排序：
     * 谁最后进来谁排第一，下一次别人进来就换位，不是永久置顶。
     * 有 sites.last_visit_at 列时直接写库；老库没跑升级时暂存 settings，免升级也能生效。
     */
    public function touchVisit(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }
        if (!self::hasLastVisitAt()) {
            return $this->rememberVisit($id);
        }
        try {
            Database::execute(
                "UPDATE " . Database::table('sites') . " SET last_visit_at = NOW() WHERE id = ? AND status = 'published'",
                [$id]
            );
        } catch (Throwable $e) {
            // 来访时间只是首页排序的辅助字段，SQL 失败已由 Database 记日志
            return false;
        }
        self::clearRankingCache();
        return true;
    }

    /** 老库没有 last_visit_at 列时，来访时间暂存到设置项里（id => Y-m-d H:i:s） */
    private const VISIT_MAP_KEY = 'autolink_last_visits';
    private const VISIT_MAP_MAX = 200;

    /**
     * 读取暂存的来访记录（仅在老库、没有 last_visit_at 列时使用）
     * @return array [site_id => 'Y-m-d H:i:s']
     */
    public function getVisitMap(): array
    {
        try {
            $raw = (string)(new SettingsModel())->get(self::VISIT_MAP_KEY, '');
            $map = $raw !== '' ? json_decode($raw, true) : [];
            return is_array($map) ? $map : [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /** 暂存一条来访记录（仅在老库、没有 last_visit_at 列时使用） */
    private function rememberVisit(int $id): bool
    {
        try {
            $published = Database::queryOne(
                "SELECT 1 FROM " . Database::table('sites') . " WHERE id = ? AND status = 'published' LIMIT 1",
                [$id]
            );
            if (!$published) {
                return false;
            }
            $map = $this->getVisitMap();
            $map[(string)$id] = date('Y-m-d H:i:s');
            if (count($map) > self::VISIT_MAP_MAX) {
                arsort($map);
                $map = array_slice($map, 0, self::VISIT_MAP_MAX, true);
            }
            (new SettingsModel())->set(self::VISIT_MAP_KEY, (string)json_encode($map, JSON_UNESCAPED_UNICODE));
            self::clearRankingCache();
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * 首页「自动收录」列表：来访的站排前面，没被来访过的补来访收录（auto / wormhole）
     *
     * 排序：最近来访时间倒序（谁最新进来谁第一）→ 其余按收录时间倒序。
     * 被友链/徽章来访过的站一律参与排序，不限来源（手动投稿、后台添加的站被友链带流量时也算），
     * 否则会出现“同一个来路，自动收录的站好使、手动加的站不好使”。
     * 有 last_visit_at 列时交给 SQL 排；老库没升级则读 settings 暂存记录，在 PHP 里排。
     */
    public function getNewestAutoFirst(int $limit = 15): array
    {
        $limit = max(1, min(100, $limit));

        $tblSites    = Database::table('sites');
        $tblCats     = Database::table('categories');
        $newestOrder = self::hasPublishedAt() ? 'COALESCE(s.published_at, s.created_at)' : 's.created_at';

        // 没被来访过的站只列来访收录；被来访过的不限来源
        $sourceCond = '';
        if (self::hasSource()) {
            $sourceCond = "s.source IN ('" . implode("', '", self::AUTO_SOURCES) . "')";
        }

        $base = "SELECT s.*, c.slug AS category_slug FROM {$tblSites} s
             LEFT JOIN {$tblCats} c ON s.category_id = c.id
             WHERE s.status = 'published'";

        if (self::hasLastVisitAt()) {
            $cond = $sourceCond !== ''
                ? "({$sourceCond} OR s.last_visit_at IS NOT NULL)"
                : 's.last_visit_at IS NOT NULL';
            return Database::query(
                "{$base} AND {$cond}
                 ORDER BY s.last_visit_at IS NULL, s.last_visit_at DESC, {$newestOrder} DESC LIMIT ?",
                [$limit]
            );
        }

        // 老库：来访记录暂存在 settings 里
        $map          = $this->getVisitMap();
        $sourceSuffix = $sourceCond !== '' ? " AND {$sourceCond}" : '';

        if (empty($map)) {
            return Database::query("{$base}{$sourceSuffix} ORDER BY {$newestOrder} DESC LIMIT ?", [$limit]);
        }

        $visitIds = [];
        foreach (array_keys($map) as $sid) {
            $sid = (int)$sid;
            if ($sid > 0) {
                $visitIds[] = $sid;
            }
        }
        $visitIds = array_slice($visitIds, 0, self::VISIT_MAP_MAX);

        $visited = [];
        if (!empty($visitIds)) {
            $marks   = implode(',', array_fill(0, count($visitIds), '?'));
            // 来访过的站不限来源
            $visited = Database::query("{$base} AND s.id IN ({$marks})", $visitIds);
        }

        $visitedIds = [];
        foreach ($visited as $i => $row) {
            $visitedIds[] = (int)$row['id'];
            $visited[$i]['last_visit_at'] = (string)($map[(string)$row['id']] ?? '');
        }
        usort($visited, function ($a, $b) {
            return strcmp((string)$b['last_visit_at'], (string)$a['last_visit_at']);
        });

        $restLimit = max(0, $limit - count($visited));
        $rest      = [];
        if ($restLimit > 0) {
            $sql    = "{$base}{$sourceSuffix} ORDER BY {$newestOrder} DESC LIMIT ?";
            $params = [$restLimit];
            if (!empty($visitedIds)) {
                $marks  = implode(',', array_fill(0, count($visitedIds), '?'));
                $sql    = "{$base}{$sourceSuffix} AND s.id NOT IN ({$marks}) ORDER BY {$newestOrder} DESC LIMIT ?";
                $params = array_merge($visitedIds, [$restLimit]);
            }
            $rest = Database::query($sql, $params);
        }

        return array_merge(array_slice($visited, 0, $limit), $rest);
    }

    /**
     * 批量取一组站点最近 N 天每天的点入（site_daily_stats.views），一条 SQL 搞定，供卡片迷你折线用
     * @return array [site_id => [最早一天, ..., 今天]]，没有数据的日子补 0
     */
    public function getDailyViewsBatch(array $ids, int $days = 7): array
    {
        $ids = self::filterIds($ids);
        if (empty($ids)) {
            return [];
        }
        $days = max(1, min(30, $days));
        $dates = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $dates[] = date('Y-m-d', strtotime("-{$i} days"));
        }
        $result = [];
        foreach ($ids as $id) {
            $result[$id] = array_fill_keys($dates, 0);
        }
        $tbl = Database::table('site_daily_stats');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows = Database::query(
            "SELECT site_id, stat_date, views FROM {$tbl}
             WHERE site_id IN ({$placeholders}) AND stat_date >= ?",
            array_merge($ids, [$dates[0]])
        );
        foreach ($rows as $r) {
            $sid = (int)$r['site_id'];
            if (isset($result[$sid][$r['stat_date']])) {
                $result[$sid][$r['stat_date']] = (int)$r['views'];
            }
        }
        return array_map('array_values', $result);
    }

    /**
     * 按近 N 天点入总数排的榜单（日榜 1、周榜 7、月榜 30），结果带 period_views
     */
    public function getPeriodRanking(int $days, int $limit = 10): array
    {
        $days = max(1, min(30, $days));
        $tblSites = Database::table('sites');
        $tblCats  = Database::table('categories');
        $tblStats = Database::table('site_daily_stats');
        return Database::query(
            "SELECT s.*, c.slug AS category_slug, d.period_views FROM {$tblSites} s
             LEFT JOIN {$tblCats} c ON s.category_id = c.id
             JOIN (SELECT site_id, SUM(views) AS period_views FROM {$tblStats}
                   WHERE stat_date >= ? GROUP BY site_id) d ON d.site_id = s.id
             WHERE s.status = 'published' AND d.period_views > 0
             ORDER BY d.period_views DESC, s.id ASC LIMIT ?",
            [date('Y-m-d', strtotime('-' . ($days - 1) . ' days')), $limit]
        );
    }

    /**
     * 各榜单相对「昨天最后一次看到的名次」的变化
     *
     * settings 里存两份快照：ranking_cur（今天最新的名次）和 ranking_prev（上一个自然日结束时的名次）。
     * 跨天后第一次调用时 cur 滚动成 prev，所以不需要计划任务。
     *
     * @param array $lists [榜单key => 站点行数组（按名次排好）]
     * @return array [榜单key => [site_id => 名次变化（正数=上升）| 'new'（昨天不在榜）]]，没有昨天快照时为空
     */
    public function getRankChanges(array $lists): array
    {
        $current = [];
        foreach ($lists as $key => $rows) {
            $current[$key] = array_map('intval', array_column((array)$rows, 'id'));
        }

        $settings = new SettingsModel();
        $today = date('Y-m-d');
        $cur  = json_decode((string)$settings->get('ranking_cur', ''), true);
        $prev = json_decode((string)$settings->get('ranking_prev', ''), true);

        if (is_array($cur) && ($cur['date'] ?? '') !== $today) {
            $prev = $cur;
            $settings->set('ranking_prev', json_encode($prev));
        }
        if (!is_array($cur) || ($cur['date'] ?? '') !== $today || ($cur['lists'] ?? null) !== $current) {
            $settings->set('ranking_cur', json_encode(['date' => $today, 'lists' => $current]));
        }

        $changes = [];
        if (!is_array($prev) || empty($prev['lists'])) {
            return $changes;
        }
        foreach ($current as $key => $ids) {
            $old = array_flip($prev['lists'][$key] ?? []);
            foreach ($ids as $rank => $id) {
                $changes[$key][$id] = isset($old[$id]) ? $old[$id] - $rank : 'new';
            }
        }
        return $changes;
    }
}
