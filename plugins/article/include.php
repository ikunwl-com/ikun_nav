<?php
/**
 * 文章发布插件
 * 开启后前台显示"发文章"入口，后台管理文章列表，前台渲染文章页
 *
 * 数据库表：{prefix}articles
 * 配置项：
 *   plugin_article_per_page  - 每页显示文章数（默认10）
 *   plugin_article_uc_enable - 用户中心对接开关（默认1，需 multiuser 插件）
 *   plugin_article_uc_mode   - 用户投稿模式：review=待审核（默认）/ direct=直接发布
 */

if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Forbidden');
}

/**
 * 附件管理服务（Vditor 图片上传后的关联与清理）
 */
class AttachmentService
{
    /** 附件关联表是否就绪（缓存，避免同一请求重复查询；不写类型：兼容 PHP 7.3，类型化属性是 7.4+ 语法） */
    private $tableReady = null;

    /**
     * 附件关联表是否存在
     * 该表由 vditor 插件声明，可能尚未启用或已被卸载；
     * 表缺失时所有附件操作应静默跳过，避免文章增删改整体报错。
     */
    private function tableReady(): bool
    {
        if ($this->tableReady !== null) {
            return $this->tableReady;
        }
        try {
            $full = Database::table('article_attachments');
            $row = Database::queryOne(
                "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?",
                [$full]
            );
            $this->tableReady = (bool)$row;
        } catch (Throwable $e) {
            $this->tableReady = false;
        }
        return $this->tableReady;
    }

    /**
     * 提取内容中的图片 URL（Vditor 上传的图片路径格式 /uploads/vditor/xxx.ext）
     * 仅匹配本地上传目录的安全文件名（字母数字 _- 与图片扩展名），
     * 从正则层面排除 ../ 等路径穿越字符。
     */
    public function extractImageUrls(string $content): array
    {
        $urls = [];
        if (preg_match_all('#/uploads/vditor/[A-Za-z0-9_\-]+(?:\.[A-Za-z0-9_\-]+)*\.(?:png|jpe?g|gif|webp|svg|avif|bmp|ico)#i', $content, $matches)) {
            $urls = array_unique($matches[0]);
        }
        return $urls;
    }

    /**
     * 获取文章已关联的附件路径
     */
    public function getByArticleId(int $articleId): array
    {
        if (!$this->tableReady()) {
            return [];
        }
        $tbl = Database::table('article_attachments');
        return Database::query(
            "SELECT id, file_path, file_type, file_size, created_at FROM {$tbl} WHERE article_id = ?",
            [$articleId]
        );
    }

    /**
     * 将图片与文章关联（新建文章时调用）
     */
    public function syncAttachments(int $articleId, string $content): void
    {
        $urls = $this->extractImageUrls($content);
        if (empty($urls)) return;

        if (!$this->tableReady()) {
            return; // 表不存在时跳过，避免 INSERT 报错拖垮文章保存
        }

        $tbl = Database::table('article_attachments');
        $existing = array_column($this->getByArticleId($articleId), 'file_path');

        foreach ($urls as $url) {
            if (!in_array($url, $existing, true)) {
                $filePath = dirname(__DIR__, 2) . $url;
                $fileSize = file_exists($filePath) ? filesize($filePath) : 0;
                $fileType = pathinfo($url, PATHINFO_EXTENSION);
                Database::execute(
                    "INSERT INTO {$tbl} (article_id, file_path, file_type, file_size) VALUES (?, ?, ?, ?)",
                    [$articleId, $url, $fileType, $fileSize]
                );
            }
        }
    }

    /**
     * 清理文章不再使用的附件（更新时调用）
     */
    public function cleanupUnused(int $articleId, string $newContent): void
    {
        $currentUrls = $this->extractImageUrls($newContent);
        $attachments = $this->getByArticleId($articleId);

        $tbl = Database::table('article_attachments');
        foreach ($attachments as $att) {
            if (!in_array($att['file_path'], $currentUrls, true)) {
                // 删除物理文件
                $this->deleteFile($att['file_path']);
                // 删除数据库记录
                Database::execute("DELETE FROM {$tbl} WHERE id = ?", [$att['id']]);
            }
        }
    }

    /**
     * 删除文章所有关联附件（删除文章时调用）
     */
    public function deleteAllByArticle(int $articleId): void
    {
        $attachments = $this->getByArticleId($articleId);
        if (empty($attachments)) return;

        $tbl = Database::table('article_attachments');
        foreach ($attachments as $att) {
            $this->deleteFile($att['file_path']);
            Database::execute("DELETE FROM {$tbl} WHERE id = ?", [$att['id']]);
        }
    }

    /**
     * 删除单个物理文件（仅限站点 uploads 目录内，防路径穿越）
     */
    private function deleteFile(string $relativePath): void
    {
        $basePath = dirname(__DIR__, 2);
        $uploadReal = realpath($basePath . DIRECTORY_SEPARATOR . 'uploads');
        $fullReal = realpath($basePath . DIRECTORY_SEPARATOR . ltrim($relativePath, '/\\'));
        if ($uploadReal === false || $fullReal === false) {
            return;
        }
        // 目标必须真实落在 uploads 目录内才允许删除
        if (strpos($fullReal, $uploadReal . DIRECTORY_SEPARATOR) !== 0) {
            return;
        }
        if (is_file($fullReal)) {
            @unlink($fullReal);
        }
    }
}

/**
 * 文章模型
 */
class ArticleModel
{
    private AttachmentService $attachmentService;

    public function __construct()
    {
        $this->attachmentService = new AttachmentService();
    }

    /**
     * 获取文章列表（分页，可按分类名过滤）
     */
    public function getList(int $page = 1, int $perPage = 10, string $status = 'published', string $category = ''): array
    {
        $tbl = Database::table('articles');
        $offset = max(0, ($page - 1) * $perPage);
        $sql = "SELECT id, title, slug, excerpt, author, category, tags, status, views, created_at, updated_at
                FROM {$tbl}";
        $params = [];
        $where = [];
        if ($status !== 'all') {
            $where[] = "status = ?";
            $params[] = $status;
        }
        $category = trim($category);
        if ($category !== '') {
            $where[] = "category = ?";
            $params[] = $category;
        }
        if ($where) {
            $sql .= " WHERE " . implode(' AND ', $where);
        }
        $sql .= " ORDER BY created_at DESC LIMIT {$perPage} OFFSET {$offset}";
        return Database::query($sql, $params);
    }

    /**
     * 获取单篇文章（按 ID）
     */
    public function getById(int $id): ?array
    {
        $tbl = Database::table('articles');
        return Database::queryOne("SELECT * FROM {$tbl} WHERE id = ?", [$id]);
    }

    /**
     * 获取单篇文章（按 slug）
     */
    public function getBySlug(string $slug): ?array
    {
        $tbl = Database::table('articles');
        return Database::queryOne("SELECT * FROM {$tbl} WHERE slug = ? AND status = 'published'", [$slug]);
    }

    /**
     * 统计文章数（可按分类名过滤）
     */
    public function count(string $status = 'published', string $category = ''): int
    {
        $tbl = Database::table('articles');
        $sql = "SELECT COUNT(*) as cnt FROM {$tbl}";
        $params = [];
        $where = [];
        if ($status !== 'all') {
            $where[] = "status = ?";
            $params[] = $status;
        }
        $category = trim($category);
        if ($category !== '') {
            $where[] = "category = ?";
            $params[] = $category;
        }
        if ($where) {
            $sql .= " WHERE " . implode(' AND ', $where);
        }
        $row = Database::queryOne($sql, $params);
        return (int)($row['cnt'] ?? 0);
    }

    /**
     * 某个用户中心用户自己的文章列表（分页，按提交时间倒序）
     * 仅用于用户中心「文章管理」；user_id=0（管理员创建）的文章不属于任何用户。
     */
    public function getListByUser(int $userId, int $page = 1, int $perPage = 10): array
    {
        $userId = max(0, $userId);
        if ($userId <= 0) {
            return [];
        }
        $tbl = Database::table('articles');
        $offset = max(0, ($page - 1) * $perPage);
        return Database::query(
            "SELECT id, title, category, status, views, created_at
             FROM {$tbl} WHERE user_id = ?
             ORDER BY created_at DESC LIMIT {$perPage} OFFSET {$offset}",
            [$userId]
        );
    }

    /** 某个用户中心用户的文章总数 */
    public function countByUser(int $userId): int
    {
        $userId = max(0, $userId);
        if ($userId <= 0) {
            return 0;
        }
        $tbl = Database::table('articles');
        $row = Database::queryOne("SELECT COUNT(*) AS cnt FROM {$tbl} WHERE user_id = ?", [$userId]);
        return (int)($row['cnt'] ?? 0);
    }

    /**
     * 按分类统计已发布文章数（分类名 => 数量）
     * 供前台列表页分类筛选标签展示计数
     */
    public function countByCategory(string $status = 'published'): array
    {
        $tbl = Database::table('articles');
        $sql = "SELECT category, COUNT(*) AS cnt FROM {$tbl}";
        $params = [];
        $where = [];
        if ($status !== 'all') {
            $where[] = "status = ?";
            $params[] = $status;
        }
        $where[] = "category <> ''";
        if ($where) {
            $sql .= " WHERE " . implode(' AND ', $where);
        }
        $sql .= " GROUP BY category ORDER BY cnt DESC";
        $rows = Database::query($sql, $params);
        $result = [];
        foreach ($rows as $row) {
            $result[(string)$row['category']] = (int)$row['cnt'];
        }
        return $result;
    }

    /**
     * 创建文章（创建后同步关联附件）
     */
    public function create(array $data): int
    {
        $tbl = Database::table('articles');
        $slug = $data['slug'] ?? '';
        if (empty($slug)) {
            $slug = $this->generateSlug($data['title'] ?? 'article');
        }
        $sql = "INSERT INTO {$tbl} (title, slug, content, excerpt, author, category, tags, status, user_id, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())";
        $articleId = Database::insert($sql, [
            Security::cleanString($data['title'] ?? '', 200),
            Security::cleanString($slug, 200),
            $data['content'] ?? '',
            Security::cleanString($data['excerpt'] ?? '', 500),
            Security::cleanString($data['author'] ?? '', 100),
            Security::cleanString($data['category'] ?? '', 100),
            Security::cleanString($data['tags'] ?? '', 500),
            Security::enum($data['status'] ?? 'draft', ['published', 'draft', 'pending'], 'draft'),
            max(0, (int)($data['user_id'] ?? 0)),
        ]);

        // 创建后同步附件关联
        if ($articleId > 0 && !empty($data['content'])) {
            $this->attachmentService->syncAttachments($articleId, $data['content']);
        }

        return $articleId;
    }

    /**
     * 更新文章（更新时清理不再使用的附件，同步新增附件）
     */
    public function update(int $id, array $data): bool
    {
        $tbl = Database::table('articles');
        $sets = [];
        $params = [];
        $fields = ['title', 'slug', 'content', 'excerpt', 'author', 'category', 'tags', 'status'];
        foreach ($fields as $field) {
            if (isset($data[$field])) {
                $sets[] = "{$field} = ?";
                if ($field === 'content') {
                    $params[] = $data[$field];
                } elseif ($field === 'status') {
                    $params[] = Security::enum($data[$field], ['published', 'draft', 'pending'], 'draft');
                } else {
                    $params[] = Security::cleanString($data[$field], $field === 'content' ? 0 : 500);
                }
            }
        }
        if (empty($sets)) {
            return false;
        }
        $sets[] = "updated_at = NOW()";
        $params[] = $id;
        $ok = Database::execute("UPDATE {$tbl} SET " . implode(', ', $sets) . " WHERE id = ?", $params) > 0;

        // 更新后同步附件：清理不再使用的，关联新增的
        if ($ok && isset($data['content'])) {
            $this->attachmentService->cleanupUnused($id, $data['content']);
            $this->attachmentService->syncAttachments($id, $data['content']);
        }

        return $ok;
    }

    /**
     * 删除文章（级联删除所有关联附件）
     */
    public function delete(int $id): bool
    {
        // 先删除关联附件
        $this->attachmentService->deleteAllByArticle($id);

        // 再删除文章
        $tbl = Database::table('articles');
        return Database::execute("DELETE FROM {$tbl} WHERE id = ?", [$id]) > 0;
    }

    /**
     * 增加浏览量
     */
    public function incrementViews(int $id): void
    {
        $tbl = Database::table('articles');
        Database::execute("UPDATE {$tbl} SET views = views + 1 WHERE id = ?", [$id]);
    }

    /**
     * 「最新文章 / 最热文章」模块的默认模板（站长可在后台「模块内容」里改）
     *
     * 有意与核心模块的站点列表保持同一套 class，样式由 ModuleModel::printStyle() 统一输出。
     */
    public const MODULE_TEMPLATE = '{if $items}
<div class="nav-module">
  {if $title}<div class="nav-module-title">{$title}</div>{/if}
  <div class="nav-module-body">
    <div class="nav-module-articles">
      {loop $items as $v}<a class="nav-module-article" href="{$v.url|url}">{$v.name}</a>
      {/loop}
    </div>
  </div>
</div>
{/if}';

    /**
     * 取模块用的文章条目，规范化成模板能直接用的形状
     *
     * 由模块类型定义的 items 回调调用（见本文件末尾的 module_types 注册）。
     *
     * @param string $sort  newest=按发布时间 / hot=按浏览量
     * @param int    $limit 条数
     * @return array 每项 name / url / icon / desc / count / extra
     */
    public static function collectForModule(string $sort, int $limit): array
    {
        $limit = max(1, min(50, $limit));

        try {
            $tbl   = Database::table('articles');
            $order = $sort === 'hot' ? 'views DESC, created_at DESC' : 'created_at DESC';
            $rows  = Database::query(
                "SELECT id, title, author, category, views, created_at FROM {$tbl}
                 WHERE status = 'published' ORDER BY {$order} LIMIT ?",
                [$limit]
            );
        } catch (Throwable $e) {
            // 表还没建好（例如刚启用插件、schema 尚未执行）时静默返回空，
            // 让模块渲染成「无内容」而不是把整页打挂
            return [];
        }

        if (!is_array($rows)) {
            return [];
        }

        $out = [];
        foreach ($rows as $a) {
            if (!is_array($a)) {
                continue;
            }
            $id = (int)($a['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $out[] = [
                'name'  => (string)($a['title'] ?? ''),
                'url'   => Rewrite::url('article', ['id' => $id]),
                'icon'  => '',
                'desc'  => (string)($a['created_at'] ?? ''),
                'count' => (int)($a['views'] ?? 0),
                'extra' => $a,
            ];
        }
        return $out;
    }

    /**
     * 模块的内置兜底渲染
     * 只在模板丢失或渲染异常时才会走到（核心 renderBuiltin 的兜底分发）。
     */
    public static function renderModuleList(string $sort, int $limit, string $title): void
    {
        $items = self::collectForModule($sort, $limit);
        if (empty($items)) {
            return;
        }

        ModuleModel::printStyle();
        echo '<div class="nav-module">';
        if ($title !== '') {
            echo '<div class="nav-module-title">' . Security::e($title) . '</div>';
        }
        echo '<div class="nav-module-body"><div class="nav-module-articles">';
        foreach ($items as $it) {
            echo '<a class="nav-module-article" href="' . Security::eAttr($it['url']) . '">'
               . Security::e($it['name']) . '</a>';
        }
        echo '</div></div></div>';
    }

    // ========== 「文章分类列表」模块类型 ==========
    //
    // 与核心「导航分类列表」(category_list) 对称：都是「分类分组 + 每个分类下挂最新内容」，
    // 区别只在数据源 —— 核心那份读站点分类、挂收录站点；这份读文章分类、挂最新文章。
    // 类型归本插件所有，插件停用即消失（Plugin::setEnabled() 会自动停用用它建过的模块）。

    /** 每个分类默认展示的文章条数 / 上限（与核心导航分类列表保持一致） */
    private const DEFAULT_PER_CATEGORY = 6;
    private const MAX_PER_CATEGORY = 20;

    /**
     * 「文章分类列表」的默认模板（站长可在后台「模块内容」里改）
     *
     * 复用核心 ModuleModel::printStyle() 输出的 .nav-module-catgroups 一套 class，
     * 所以外观与「导航分类列表」一致；内层循环换成 $v.articles。
     */
    public const CATEGORY_TEMPLATE = '{if $items}
<div class="nav-module">
  {if $title}<div class="nav-module-title">{$title}</div>{/if}
  <div class="nav-module-body">
    <div class="nav-module-catgroups">
      {loop $items as $v}<div class="nav-module-catgroup">
        <a class="nav-module-cat-list" href="{$v.url|url}">{$v.icon|raw}<span>{$v.name}</span>{if $v.count}<em class="nav-module-count">{$v.count}</em>{/if}</a>
        {if $v.articles}<div class="nav-module-cat-sites">{loop $v.articles as $s}<a class="nav-module-cat-site" href="{$s.url|url}">{$s.name}</a>{/loop}</div>{/if}
      </div>
      {/loop}
    </div>
  </div>
</div>
{/if}';

    /**
     * 文章分类清单（带每个分类下的文章数），按文章数倒序
     * @return array [ ['name' => string, 'count' => int], ... ]
     */
    public static function articleCategories(): array
    {
        try {
            $tbl  = Database::table('articles');
            $rows = Database::query(
                "SELECT category, COUNT(*) AS cnt FROM {$tbl}
                 WHERE status = 'published' AND category <> ''
                 GROUP BY category ORDER BY cnt DESC, category ASC"
            );
        } catch (Throwable $e) {
            // 表还没建好（例如刚启用插件、schema 尚未执行）时静默返回空
            return [];
        }
        if (!is_array($rows)) {
            return [];
        }

        $out = [];
        foreach ($rows as $r) {
            if (!is_array($r)) {
                continue;
            }
            $name = trim((string)($r['category'] ?? ''));
            if ($name === '') {
                continue;
            }
            $out[] = ['name' => $name, 'count' => (int)($r['cnt'] ?? 0)];
        }
        return $out;
    }

    /** 某个分类下的最新文章（按发布时间倒序） */
    public static function articlesOfCategory(string $category, int $limit): array
    {
        $limit = max(1, min(50, $limit));
        try {
            $tbl  = Database::table('articles');
            $rows = Database::query(
                "SELECT id, title, author, category, views, created_at FROM {$tbl}
                 WHERE status = 'published' AND category = ?
                 ORDER BY created_at DESC LIMIT ?",
                [$category, $limit]
            );
        } catch (Throwable $e) {
            return [];
        }
        if (!is_array($rows)) {
            return [];
        }

        $out = [];
        foreach ($rows as $a) {
            if (!is_array($a)) {
                continue;
            }
            $id = (int)($a['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $out[] = [
                'name'  => (string)($a['title'] ?? ''),
                'url'   => Rewrite::url('article', ['id' => $id]),
                'icon'  => '',
                'desc'  => (string)($a['created_at'] ?? ''),
                'count' => (int)($a['views'] ?? 0),
                'extra' => $a,
            ];
        }
        return $out;
    }

    /** 文章分类 → 分类页链接（文章列表页按 ?cat= 筛选，与前台筛选栏一致） */
    public static function categoryUrl(string $name): string
    {
        $base = Rewrite::url('article_list');
        $sep  = strpos($base, '?') === false ? '?' : '&';
        return $base . $sep . 'cat=' . urlencode($name);
    }

    /**
     * 组装「文章分类列表」模块的 $items
     * 每项：name / url / icon / desc / count / articles / extra
     */
    public static function collectCategoryGroups(array $cfg, int $limit): array
    {
        $cats = self::articleCategories();
        if (empty($cats)) {
            return [];
        }

        // 分类范围：勾了就只留勾中的，一个没勾 = 全部
        $picked = $cfg['category_names'] ?? [];
        if (is_array($picked) && !empty($picked)) {
            $allow = [];
            foreach ($picked as $n) {
                $n = trim((string)$n);
                if ($n !== '') {
                    $allow[$n] = true;
                }
            }
            if (!empty($allow)) {
                $cats = array_values(array_filter($cats, function ($c) use ($allow) {
                    return isset($allow[$c['name']]);
                }));
            }
        }

        $cats = array_slice($cats, 0, max(1, $limit));

        // 配置里存了 per_category 就用它（0 = 只当分类入口，不查文章）
        $per = array_key_exists('per_category', $cfg)
            ? (int)$cfg['per_category']
            : self::DEFAULT_PER_CATEGORY;

        $out = [];
        foreach ($cats as $c) {
            $out[] = [
                'name'     => $c['name'],
                'url'      => self::categoryUrl($c['name']),
                'icon'     => '',
                'desc'     => '',
                'count'    => $c['count'],
                'articles' => $per > 0 ? self::articlesOfCategory($c['name'], $per) : [],
                'extra'    => $c,
            ];
        }
        return $out;
    }

    /** 后台表单：勾选要显示哪些文章分类 */
    public static function renderCategoryPick(array $cfg): void
    {
        if (class_exists('ModuleModel')) {
            ModuleModel::printCategoryFormStyle();
        }

        $cats   = self::articleCategories();
        $picked = $cfg['category_names'] ?? [];
        if (!is_array($picked)) {
            $picked = [];
        }

        echo '<div class="form-group">';
        echo '<label>显示哪些文章分类</label>';

        if (empty($cats)) {
            echo '<div class="form-help">还没有可显示的分类（先到「内容 → 文章管理」里给文章填写分类）。</div>';
            echo '</div>';
            return;
        }

        echo '<div class="cat-pick">';
        foreach ($cats as $c) {
            $name = $c['name'];
            $chk  = in_array($name, $picked, true) ? ' checked' : '';
            echo '<label class="cat-pick-item">'
               . '<input type="checkbox" name="article_category_names[]" value="' . Security::eAttr($name) . '"' . $chk . '>'
               . '<span class="cat-pick-name">' . Security::e($name) . '</span>'
               . '<em class="cat-pick-count">' . (int)$c['count'] . '</em>'
               . '</label>';
        }
        echo '</div>';
        echo '<div class="form-help">一个都不勾选 = 显示全部文章分类；勾选后只显示勾中的那些（顺序按文章数倒序）。</div>';
        echo '</div>';
    }

    /** 后台表单：每个分类下展示多少篇文章 */
    public static function renderCategoryPerField(array $cfg): void
    {
        if (class_exists('ModuleModel')) {
            ModuleModel::printCategoryFormStyle();
        }

        $per = array_key_exists('per_category', $cfg) ? (int)$cfg['per_category'] : self::DEFAULT_PER_CATEGORY;
        $options = [
            0  => '不展示文章（只当分类入口）',
            3  => '每类 3 篇',
            6  => '每类 6 篇',
            9  => '每类 9 篇',
            12 => '每类 12 篇',
        ];
        if (!isset($options[$per])) {
            $per = self::DEFAULT_PER_CATEGORY;
        }

        echo '<div class="form-group">';
        echo '<label for="article_per_category">每个分类下展示的文章</label>';
        echo '<select class="form-select" name="article_per_category" id="article_per_category">';
        foreach ($options as $val => $text) {
            echo '<option value="' . (int)$val . '"' . ((int)$val === $per ? ' selected' : '') . '>'
               . Security::e($text) . '</option>';
        }
        echo '</select>';
        echo '<div class="form-help">取该分类下<b>最新发布</b>的文章，与该分类页列表一致。</div>';
        echo '</div>';
    }

    /**
     * 收集「文章分类列表」模块的表单配置
     *
     * ⚠️ 字段名故意与核心导航分类（category_ids / per_category）不同：
     *    后台各类型的自定义表单是用 display:none 隐藏的，隐藏的 input 照样会随表单提交，
     *    重名会互相覆盖（PHP 只保留最后一个同名键）。
     */
    public static function collectCategoryConfig(array $post): array
    {
        $raw = $post['article_category_names'] ?? [];
        if (!is_array($raw)) {
            $raw = [$raw];
        }
        $names = [];
        foreach ($raw as $n) {
            $n = trim((string)$n);
            if ($n !== '' && !in_array($n, $names, true)) {
                $names[] = $n;
            }
        }

        $per = (int)($post['article_per_category'] ?? self::DEFAULT_PER_CATEGORY);
        $per = max(0, min(self::MAX_PER_CATEGORY, $per));

        return ['category_names' => $names, 'per_category' => $per];
    }

    /** 兜底渲染：模板缺失或渲染异常时才会走到 */
    public static function renderCategoryList(array $cfg, int $limit, string $title): void
    {
        $groups = self::collectCategoryGroups($cfg, $limit);
        if (empty($groups)) {
            return;
        }

        ModuleModel::printStyle();
        echo '<div class="nav-module">';
        if ($title !== '') {
            echo '<div class="nav-module-title">' . Security::e($title) . '</div>';
        }
        echo '<div class="nav-module-body"><div class="nav-module-catgroups">';
        foreach ($groups as $g) {
            echo '<div class="nav-module-catgroup">';
            echo '<a class="nav-module-cat-list" href="' . Security::eAttr($g['url']) . '">'
               . '<span>' . Security::e($g['name']) . '</span>'
               . '<em class="nav-module-count">' . (int)$g['count'] . '</em>'
               . '</a>';
            if (!empty($g['articles'])) {
                echo '<div class="nav-module-cat-sites">';
                foreach ($g['articles'] as $a) {
                    echo '<a class="nav-module-cat-site" href="' . Security::eAttr($a['url']) . '">'
                       . Security::e($a['name']) . '</a>';
                }
                echo '</div>';
            }
            echo '</div>';
        }
        echo '</div></div></div>';
    }

    /**
     * 生成 slug
     */
    private function generateSlug(string $title): string
    {
        $slug = strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '-', $title));
        $slug = preg_replace('/-+/', '-', trim($slug, '-'));
        if (empty($slug)) {
            $slug = 'article-' . time();
        }
        // 确保唯一
        $tbl = Database::table('articles');
        $base = $slug;
        $i = 1;
        while (Database::queryOne("SELECT id FROM {$tbl} WHERE slug = ?", [$slug])) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }

    // ========== 用户中心对接（multiuser 用户基座） ==========
    //
    // 按 plugins/multiuser/docs/EXTEND.md 的插槽契约实现：全部走运行时过滤器，
    // 与插件加载顺序无关；multiuser 未启用时这些过滤器根本不会触发，互不影响。
    // 渲染复用基座的 mu-* class，页面由基座 mu_layout() 统一套外壳。

    /** 对接是否开放：multiuser 在且站长没在设置页关闭 */
    public static function ucEnabled(): bool
    {
        return class_exists('MultiUser')
            && Plugin::config('article', 'uc_enable', '1') === '1';
    }

    /** 投稿模式：true = 直接发布（站长在设置页切换）；默认 false = 提交后待审核 */
    public static function ucDirectPublish(): bool
    {
        return Plugin::config('article', 'uc_mode', 'review') === 'direct';
    }

    /** 用户投稿可选的分类名列表（与后台发表表单同一来源：设置页勾选的分类；一个没勾 = 全部开放） */
    public static function ucAllowedCategories(): array
    {
        try {
            $navCategories = (new CategoryModel())->getAll();
        } catch (Throwable $e) {
            return [];
        }
        $idsStr = Plugin::config('article', 'category_ids', '');
        $ids = [];
        if ($idsStr) {
            foreach (explode(',', $idsStr) as $cid) {
                $cid = (int)trim($cid);
                if ($cid > 0) {
                    $ids[] = $cid;
                }
            }
        }
        $out = [];
        foreach ($navCategories as $cat) {
            if (empty($ids) || in_array((int)$cat['id'], $ids, true)) {
                $name = trim((string)($cat['name'] ?? ''));
                if ($name !== '') {
                    $out[] = $name;
                }
            }
        }
        return $out;
    }

    /** 用户中心通用：一次性提示（?ok= / ?err=，与基座 mu_flash 同源同款） */
    public static function ucFlashHtml(): string
    {
        if (isset($_GET['ok'])) {
            return '<div class="mu-msg mu-msg-ok"><i class="ti ti-circle-check"></i>'
                 . Security::e(Security::cleanString($_GET['ok'], 200)) . '</div>';
        }
        if (isset($_GET['err'])) {
            return '<div class="mu-msg mu-msg-err"><i class="ti ti-alert-circle"></i>'
                 . Security::e(Security::cleanString($_GET['err'], 200)) . '</div>';
        }
        return '';
    }

    /** 用户中心通用：状态徽章（published/pending/draft） */
    public static function ucStatusBadge(string $status): string
    {
        $map = [
            'published' => ['已发布', 'mu-b-published'],
            'pending'   => ['待审核', 'mu-b-pending'],
            'draft'     => ['草稿',   'mu-b-rejected'],
        ];
        [$text, $cls] = $map[$status] ?? [$status, 'mu-b-offline'];
        return '<span class="mu-badge ' . $cls . '">' . Security::e($text) . '</span>';
    }

    /**
     * 用户中心「发表 / 编辑文章」表单（两页共用）
     *
     * textarea 固定 id="article-content"，并触发 article_editor_before/after 钩子 ——
     * vditor 等编辑器插件无需任何改动即可在用户中心自动挂载（与后台同一挂载点）。
     */
    public static function ucArticleForm(array $user, ?array $article, string $postAction): string
    {
        $isEdit = $article !== null;
        $categories = self::ucAllowedCategories();
        $selectedCat = (string)($article['category'] ?? '');
        ob_start();
        ?>
<div class="mu-card">
  <h2><i class="ti ti-pencil"></i> <?= $isEdit ? '编辑文章' : '发表文章' ?></h2>
  <p class="mu-sub">
    <?= $isEdit
        ? '修改保存后仍保持原状态（待审核），由管理员重新处理'
        : (self::ucDirectPublish() ? '提交后立即发布展示' : '提交后进入待审核，管理员审核通过后展示') ?>
  </p>
  <form method="POST" action="<?= Security::eAttr(MultiUser::url($postAction)) ?>">
    <?= Security::csrfField() ?>
    <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= (int)$article['id'] ?>"><?php endif; ?>
    <div class="mu-field">
      <label>标题 <span style="color:#ef4444">*</span></label>
      <input type="text" name="title" maxlength="200" required value="<?= Security::eAttr($article['title'] ?? '') ?>" placeholder="文章标题">
    </div>
    <div class="mu-field">
      <label>分类</label>
      <select name="category">
        <option value="">不选择分类</option>
        <?php foreach ($categories as $name): ?>
        <option value="<?= Security::eAttr($name) ?>" <?= $selectedCat === $name ? 'selected' : '' ?>><?= Security::e($name) ?></option>
        <?php endforeach; ?>
      </select>
      <?php if (empty($categories)): ?>
      <div style="font-size:12px;color:#d97706;margin-top:5px;">站点尚未开放任何分类，文章将以「无分类」提交</div>
      <?php endif; ?>
    </div>
    <div class="mu-field">
      <label>标签（逗号分隔，选填）</label>
      <input type="text" name="tags" maxlength="500" value="<?= Security::eAttr($article['tags'] ?? '') ?>" placeholder="如：教程,工具">
    </div>
    <div class="mu-field">
      <label>摘要（选填）</label>
      <textarea name="excerpt" rows="3" maxlength="500" placeholder="显示在文章列表里的简介"><?= Security::e($article['excerpt'] ?? '') ?></textarea>
    </div>
    <div class="mu-field">
      <label>内容 <span style="color:#ef4444">*</span>（支持 HTML；启用编辑器插件时自动替换为富文本）</label>
      <?php Plugin::hook('article_editor_before'); ?>
      <textarea id="article-content" name="content" rows="15" required style="font-family:monospace;"><?= Security::eTextarea($article['content'] ?? '') ?></textarea>
      <?php Plugin::hook('article_editor_after'); ?>
    </div>
    <button type="submit" class="mu-btn"><i class="ti ti-device-floppy"></i> <?= $isEdit ? '保存修改' : '提交文章' ?></button>
  </form>
</div>
        <?php
        return ob_get_clean();
    }

    /**
     * 用户中心投稿数据校验与清洗（发表 / 编辑共用）
     * 内容走 Security::normalizeHtml 白名单清洗，与后台保存同一约定（只清洗、不再解码）。
     * @return array ['data' => array 供 create/update 使用, 'error' => string 错误信息（空串 = 通过）]
     */
    public static function ucSubmitData(array $post, array $user): array
    {
        $title = trim((string)($post['title'] ?? ''));
        $content = (string)($post['content'] ?? '');
        if ($title === '') {
            return ['data' => [], 'error' => '标题不能为空'];
        }
        if (trim(strip_tags($content)) === '') {
            return ['data' => [], 'error' => '内容不能为空'];
        }
        // 分类必须来自允许列表，防止塞入任意值
        $category = trim((string)($post['category'] ?? ''));
        if ($category !== '' && !in_array($category, self::ucAllowedCategories(), true)) {
            $category = '';
        }
        $display = ($user['nickname'] ?? '') !== '' ? (string)$user['nickname'] : (string)($user['username'] ?? '');
        return ['data' => [
            'title'    => $title,
            'content'  => Security::normalizeHtml($content, 0),
            'excerpt'  => (string)($post['excerpt'] ?? ''),
            'author'   => $display,
            'category' => $category,
            'tags'     => (string)($post['tags'] ?? ''),
        ], 'error' => ''];
    }
}

// ========== 钩子注册：仅在插件启用时注册 ==========
if (Plugin::isEnabled('article')) {
    // 路由注册：伪静态 / 动态模式 / 后台格式设置三处自动生效
    // key 与核心保持一致（article_list / article），已保存的 url_format_* 设置无缝兼容
    Plugin::addFilter('rewrite_routes', function ($routes) {
        $routes['article_list'] = [
            'format' => 'articles/',
            'page'   => 'article_list',
            'label'  => '文章列表页',
            'group'  => '文章发布',
        ];
        $routes['article'] = [
            'format'       => 'article/{%id%}/',
            'page'         => 'article',
            'label'        => '文章详情页',
            'placeholders' => '{%id%} = 文章ID',
            'group'        => '文章发布',
        ];
        return $routes;
    });

    // 自己认领渲染：以前这活儿由 core/Route.php 的 case 'article_list' / 'article'
    // 加 Route::articleList() / articleDetail() 代劳（写死文章功能，还依赖本文件里
    // 定义的 ArticleModel 类）。2026-09-20 改为插件自认领——插件一停用，路由消失、
    // 页面 404，核心里不再有任何一处出现 article 这个词。
    Plugin::addFilter('route_dispatch', function ($handled, $route) {
        if ($handled) {
            return $handled;
        }
        switch ((string)($route['page'] ?? '')) {
            case 'article_list':
                articlePluginRenderList();
                return true;
            case 'article':
                articlePluginRenderDetail((int)($route['id'] ?? 0));
                return true;
        }
        return null;
    });

    // 自己贡献 sitemap URL：以前由 core/SitemapModel.php 判断本插件是否启用、并 new 了
    // 定义在本文件里的 ArticleModel 来取文章列表。现在全部收回插件自己管。
    Plugin::addFilter('sitemap_urls', function (array $urls): array {
        $articleModel = new ArticleModel();
        $articles     = $articleModel->getList(1, 10000);

        // 文章列表页
        $urls[] = [
            'loc'        => SitemapModel::absoluteUrl(Rewrite::url('article_list')),
            'lastmod'    => date('Y-m-d'),
            'changefreq' => 'daily',
            'priority'   => 0.6,
        ];

        // 文章详情页
        foreach ($articles as $art) {
            $lastmod = $art['updated_at'] ?: $art['created_at'];
            $urls[] = [
                'loc'        => SitemapModel::absoluteUrl(Rewrite::url('article', ['id' => (int)$art['id']])),
                'lastmod'    => date('Y-m-d', strtotime($lastmod)),
                'changefreq' => 'weekly',
                'priority'   => 0.6,
            ];
        }
        return $urls;
    });

    // ========== 模块类型注册：最新文章 / 最热文章 ==========
    //
    // 这两个模块类型归本插件所有 —— include.php 只在插件启用时加载，所以插件一停用，
    // 这两个类型就不再注册，效果是：
    //   · 后台「模块管理」的类型平铺区里不再出现它们（插件停用即消失）；
    //   · 用这两个类型建过的模块会被 Plugin::setEnabled() 自动停用并保留（类型不可用）；
    //   · 前台 ModuleModel::collectItems() 拿到未注册的类型一律返回空 → 模块不输出，
    //     即使站长给该模块存过自定义模板也不会漏出内容。
    Plugin::addFilter('module_types', function ($types) {
        if (!is_array($types)) {
            return $types;
        }

        // 两个类型只有名字/图标/排序方式不同，其余共用
        $variants = [
            'latest_articles' => [
                'label' => '最新文章',
                'icon'  => 'ti-article',
                'desc'  => '最新发布的文章',
                'sort'  => 'newest',
            ],
            'hot_articles' => [
                'label' => '最热文章',
                'icon'  => 'ti-trending-up',
                'desc'  => '浏览量最高的文章',
                'sort'  => 'hot',
            ],
        ];

        foreach ($variants as $key => $v) {
            $types[$key] = [
                'label'    => $v['label'],
                'icon'     => $v['icon'],
                'limit'    => true,        // 显示「显示数量」输入框
                'source'   => 'article',   // 归属本插件（后台据此分组并标「插件」）
                'desc'     => $v['desc'],
                'template' => ArticleModel::MODULE_TEMPLATE,
                // 数据来源：产出的数组就是模板里的 $items
                'items'    => function (array $cfg, int $limit) use ($v) {
                    return ArticleModel::collectForModule((string)$v['sort'], $limit);
                },
                // 兜底渲染：模板缺失或渲染异常时才会用到
                'render'   => function (array $module, array $cfg, string $title) use ($v) {
                    ArticleModel::renderModuleList((string)$v['sort'], (int)($cfg['limit'] ?? 10), $title);
                },
            ];
        }

        // 「文章分类列表」：与核心「导航分类列表」对称，只是数据源换成文章分类
        $types['article_categories'] = [
            'label'       => '文章分类列表',
            'icon'        => 'ti-category-2',
            'limit'       => true,        // 显示「显示数量」输入框（这里 = 显示几个分类）
            'source'      => 'article',   // 归属本插件（后台据此分组并标「插件」）
            'desc'        => '按文章分类分组，每个分类下展示其最新文章',
            'template'    => ArticleModel::CATEGORY_TEMPLATE,
            'render_form' => function (array $cfg, array $module = []) {
                ArticleModel::renderCategoryPick($cfg);
                ArticleModel::renderCategoryPerField($cfg);
            },
            'collect'     => function (array $post) {
                return ArticleModel::collectCategoryConfig($post);
            },
            // 数据来源：产出的数组就是模板里的 $items
            'items'       => function (array $cfg, int $limit) {
                return ArticleModel::collectCategoryGroups($cfg, $limit);
            },
            // 兜底渲染：模板缺失或渲染异常时才会用到
            'render'      => function (array $module, array $cfg, string $title) {
                ArticleModel::renderCategoryList($cfg, (int)($cfg['limit'] ?? 10), $title);
            },
        ];

        return $types;
    });

    // 模板变量提示：本插件三个类型在后台「编辑模块」里可插入的变量清单。
    // 以前这张表写死在 core/ModuleModel.php 里（里面有 latest_articles / hot_articles /
    // article_categories 三个键），2026-09-20 起由插件自己经 module_type_hints 追加。
    Plugin::addFilter('module_type_hints', function (array $hints): array {
        $articleVars = [
            ['code' => '{$v.extra.created_at|date}', 'tip' => '发布时间'],
            ['code' => '{$v.extra.views}',           'tip' => '浏览量'],
            ['code' => '{$v.extra.author}',          'tip' => '作者'],
            ['code' => '{$v.extra.category}',        'tip' => '文章分类'],
        ];
        $hints['latest_articles']    = $articleVars;
        $hints['hot_articles']       = $articleVars;
        $hints['article_categories'] = [
            ['code' => '{$v.extra.count}', 'tip' => '该分类下的文章数'],
            ['code' => '{$v.extra.name}',  'tip' => '分类名（原始值，未转义）'],
            ['code' => '{loop $v.articles as $s}{$s.name}{/loop}', 'tip' => '该分类下的文章（嵌套循环）'],
            ['code' => '{$s.name}',        'tip' => '┬ 嵌套里的文章标题'],
            ['code' => '{$s.url|url}',     'tip' => '└ 嵌套里的文章链接'],
        ];
        return $hints;
    });

    // 模块样式：本插件渲染出来的 .nav-module-articles / .nav-module-article 两个类名
    // 原先写死在 core/ModuleModel.php 的基础样式里 —— 那是核心不该知道的插件专属 class。
    // 2026-09-20 起改由插件自己经 module_styles 过滤器带过来：插件一停用，
    // 这两个类名和它们的样式一起消失，核心里不留任何痕迹。
    // 用法：返回一段纯 CSS 文本，核心会拼在基础样式后面一起输出（整个页面只输出一次）。
    Plugin::addFilter('module_styles', function ($css) {
        return $css . '.nav-module-articles{display:flex;flex-direction:column;gap:6px;}'
            . '.nav-module-article{display:flex;justify-content:flex-start;gap:10px;color:#343a40;text-decoration:none;padding:4px 6px;border-radius:6px;overflow:hidden;}'
            . '.nav-module-article:hover{background:#f8f9fa;color:#3b82f6;}';
    });

    // 后台侧边栏钩子：注入文章管理入口
    Plugin::registerHook('admin_sidebar', function () {
        $cls = ($GLOBALS['currentPage'] ?? '') === 'article' ? 'active' : '';
        echo '<a href="' . Security::eAttr(adminUrl('plugin.php?p=article')) . '" class="nav-item ' . $cls . '"><i class="ti ti-file-text"></i><span>文章管理</span></a>';
    });

    // ========== 用户中心对接（multiuser 用户基座，契约见 plugins/multiuser/docs/EXTEND.md） ==========
    //
    // 全部走运行时过滤器，与插件加载顺序无关；multiuser 未启用时这些过滤器不会触发，互不影响。
    //   · mu_center_tabs                  —— 用户中心加「发表文章 / 文章管理」Tab
    //   · mu_render_page_article_publish  —— 发表文章页（?action=article_publish）
    //   · mu_render_page_article_manage   —— 文章管理页（只看自己的投稿，分页）
    //   · mu_render_page_article_edit     —— 编辑自己的文章（已发布的不可改）
    //   · mu_handle_post_article_*        —— 对应的 POST（基座已统一校验 CSRF，这里直接处理）
    // 权限闸门：MultiUser::canBool(uid, 'article.submit')（默认登录即可，其他插件可用
    // mu_user_can 过滤器一票否决，如「实名认证后才能投稿」）。
    // 用户只能编辑/删除自己的「待审核」文章；已发布内容归站点，需站长在后台处理。
    // 站长可在「文章插件 → 设置」关闭对接或切换投稿模式（待审核 / 直接发布）。

    /** 用户中心页头通用块（仅一次性提示；导航已统一收口到用户中心顶栏右上角头像下拉） */
    $articleUcHead = static function (array $user, string $activeKey): string {
        return ArticleModel::ucFlashHtml();
    };

    /** 无权限时的占位卡 */
    $articleUcDenied = static function (): string {
        return '<div class="mu-card"><div class="mu-empty"><i class="ti ti-lock" style="font-size:36px"></i>'
             . '<p>当前账号没有发表文章的权限</p></div></div>';
    };

    // 用户中心加两个 Tab（未登录 / 未开放 / 无权限时不出现）
    Plugin::addFilter('mu_center_tabs', function ($tabs, $ctx) {
        if (!class_exists('MultiUser') || !ArticleModel::ucEnabled()) {
            return $tabs;
        }
        $user = $ctx['user'] ?? null;
        if (!$user || !MultiUser::canBool((int)$user['id'], 'article.submit')) {
            return $tabs;
        }
        $tabs[] = ['key' => 'article_publish', 'title' => '发表文章', 'url' => MultiUser::url('article_publish')];
        $tabs[] = ['key' => 'article_manage',  'title' => '文章管理', 'url' => MultiUser::url('article_manage')];
        return $tabs;
    }, 20);

    // —— 发表文章页 ——
    Plugin::addFilter('mu_render_page_article_publish', function ($slot, $ctx) use ($articleUcHead, $articleUcDenied) {
        if (!class_exists('MultiUser')) {
            return $slot;
        }
        $user = $ctx['user'] ?? null;
        if (!$user) {
            redirect(MultiUser::url('login', ['redirect' => MultiUser::url('article_publish')]));
        }
        $slot['handled'] = true;
        $slot['title']   = '发表文章';
        if (!ArticleModel::ucEnabled() || !MultiUser::canBool((int)$user['id'], 'article.submit')) {
            $slot['html'] = $articleUcDenied();
            return $slot;
        }
        $slot['html'] = $articleUcHead($user, 'article_publish')
            . ArticleModel::ucArticleForm($user, null, 'article_publish');
        return $slot;
    }, 20);

    // —— 文章管理页（仅自己的投稿） ——
    Plugin::addFilter('mu_render_page_article_manage', function ($slot, $ctx) use ($articleUcHead, $articleUcDenied) {
        if (!class_exists('MultiUser')) {
            return $slot;
        }
        $user = $ctx['user'] ?? null;
        if (!$user) {
            redirect(MultiUser::url('login', ['redirect' => MultiUser::url('article_manage')]));
        }
        $slot['handled'] = true;
        $slot['title']   = '文章管理';
        if (!ArticleModel::ucEnabled() || !MultiUser::canBool((int)$user['id'], 'article.submit')) {
            $slot['html'] = $articleUcDenied();
            return $slot;
        }

        $uid       = (int)$user['id'];
        $model     = new ArticleModel();
        $page      = max(1, Security::int($ctx['get']['page'] ?? 1, 1));
        $perPage   = 10;
        $articles  = $model->getListByUser($uid, $page, $perPage);
        $total     = $model->countByUser($uid);
        $totalPages = (int)ceil($total / $perPage);

        ob_start();
        ?>
        <?= $articleUcHead($user, 'article_manage') ?>
        <div class="mu-card">
          <div class="mu-row-between" style="margin-bottom:12px">
            <h2 style="margin:0;font-size:17px"><i class="ti ti-file-text"></i> 我的文章（共 <?= $total ?> 篇）</h2>
            <a class="mu-btn mu-btn-sm" href="<?= Security::eAttr(MultiUser::url('article_publish')) ?>" style="text-decoration:none"><i class="ti ti-plus"></i>写文章</a>
          </div>
          <?php if (empty($articles)): ?>
          <div class="mu-empty"><i class="ti ti-notes" style="font-size:36px"></i><p>还没有投稿，点右上角「写文章」开始第一篇</p></div>
          <?php else: ?>
          <div style="overflow-x:auto">
          <table class="mu-table">
            <thead><tr><th>标题</th><th>分类</th><th>状态</th><th>浏览</th><th>提交时间</th><th>操作</th></tr></thead>
            <tbody>
            <?php foreach ($articles as $art): ?>
              <tr>
                <td><strong><?= Security::e($art['title']) ?></strong></td>
                <td><?= Security::e(($art['category'] ?? '') !== '' ? $art['category'] : '-') ?></td>
                <td><?= ArticleModel::ucStatusBadge((string)($art['status'] ?? '')) ?></td>
                <td><?= (int)$art['views'] ?></td>
                <td style="white-space:nowrap;color:#999"><?= Security::e(date('Y-m-d', strtotime($art['created_at']))) ?></td>
                <td style="white-space:nowrap">
                  <?php if (($art['status'] ?? '') === 'published'): ?>
                  <a class="mu-btn mu-btn-sm mu-btn-ghost" href="<?= Security::eAttr(Rewrite::url('article', ['id' => (int)$art['id']])) ?>" target="_blank" style="text-decoration:none">查看</a>
                  <?php else: ?>
                  <a class="mu-btn mu-btn-sm mu-btn-ghost" href="<?= Security::eAttr(MultiUser::url('article_edit', ['id' => (int)$art['id']])) ?>" style="text-decoration:none">编辑</a>
                  <form class="mu-inline" method="POST" action="<?= Security::eAttr(MultiUser::url('article_manage')) ?>"
                        onsubmit="return confirm('确定删除该文章？删除后不可恢复')">
                    <?= Security::csrfField() ?>
                    <input type="hidden" name="op" value="delete">
                    <input type="hidden" name="article_id" value="<?= (int)$art['id'] ?>">
                    <button type="submit" class="mu-btn mu-btn-sm mu-btn-danger">删除</button>
                  </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
          </div>
          <?php if ($totalPages > 1): ?>
          <div class="mu-pager">
            <?php if ($page > 1): ?><a href="<?= Security::eAttr(MultiUser::url('article_manage', ['page' => $page - 1])) ?>">上一页</a><?php endif; ?>
            <span class="cur"><?= $page ?> / <?= $totalPages ?></span>
            <?php if ($page < $totalPages): ?><a href="<?= Security::eAttr(MultiUser::url('article_manage', ['page' => $page + 1])) ?>">下一页</a><?php endif; ?>
          </div>
          <?php endif; ?>
          <p style="font-size:12px;color:#aaa;margin:14px 0 0">待审核的文章可随时编辑或删除；已发布的内容归站点管理，如需修改请联系管理员。</p>
          <?php endif; ?>
        </div>
        <?php
        $slot['html'] = ob_get_clean();
        return $slot;
    }, 20);

    // —— 编辑自己的文章（已发布不可改；只能改自己的） ——
    Plugin::addFilter('mu_render_page_article_edit', function ($slot, $ctx) use ($articleUcHead, $articleUcDenied) {
        if (!class_exists('MultiUser')) {
            return $slot;
        }
        $user = $ctx['user'] ?? null;
        if (!$user) {
            redirect(MultiUser::url('login'));
        }
        $slot['handled'] = true;
        $slot['title']   = '编辑文章';
        if (!ArticleModel::ucEnabled() || !MultiUser::canBool((int)$user['id'], 'article.submit')) {
            $slot['html'] = $articleUcDenied();
            return $slot;
        }
        $article = (new ArticleModel())->getById(Security::int($ctx['get']['id'] ?? 0, 0));
        if (!$article || (int)$article['user_id'] !== (int)$user['id']) {
            redirect(MultiUser::url('article_manage', ['err' => '文章不存在或不属于您']));
        }
        if (($article['status'] ?? '') === 'published') {
            redirect(MultiUser::url('article_manage', ['err' => '已发布的内容不支持在线修改，请联系管理员']));
        }
        $slot['html'] = $articleUcHead($user, 'article_manage')
            . ArticleModel::ucArticleForm($user, $article, 'article_edit');
        return $slot;
    }, 20);

    // —— POST：发表（基座已统一校验 CSRF；本插件再加频次限制） ——
    Plugin::addFilter('mu_handle_post_article_publish', function ($result, $ctx) {
        if (!class_exists('MultiUser')) {
            return $result;
        }
        $user = $ctx['user'] ?? null;
        if (!$user) {
            redirect(MultiUser::url('login'));
        }
        if (!ArticleModel::ucEnabled() || !MultiUser::canBool((int)$user['id'], 'article.submit')) {
            redirect(MultiUser::url('article_publish', ['err' => '当前账号没有发表文章的权限']));
        }
        if (!Security::rateLimit('article_uc_publish:' . (int)$user['id'], 10, 3600)) {
            redirect(MultiUser::url('article_publish', ['err' => '提交过于频繁，请一小时后再试']));
        }
        $check = ArticleModel::ucSubmitData($ctx['post'] ?? [], $user);
        if ($check['error'] !== '') {
            redirect(MultiUser::url('article_publish', ['err' => $check['error']]));
        }
        $status = ArticleModel::ucDirectPublish() ? 'published' : 'pending';
        $id = (new ArticleModel())->create(array_merge($check['data'], ['status' => $status, 'user_id' => (int)$user['id']]));
        if ($id > 0) {
            redirect(MultiUser::url('article_manage', ['ok' => $status === 'pending' ? '文章已提交，等待管理员审核' : '文章已发布']));
        }
        redirect(MultiUser::url('article_publish', ['err' => '提交失败，请稍后再试']));
    }, 20);

    // —— POST：编辑（归属 + 状态校验；状态不随用户修改变化） ——
    Plugin::addFilter('mu_handle_post_article_edit', function ($result, $ctx) {
        if (!class_exists('MultiUser')) {
            return $result;
        }
        $user = $ctx['user'] ?? null;
        if (!$user) {
            redirect(MultiUser::url('login'));
        }
        if (!ArticleModel::ucEnabled() || !MultiUser::canBool((int)$user['id'], 'article.submit')) {
            redirect(MultiUser::url('article_manage', ['err' => '当前账号没有发表文章的权限']));
        }
        $model = new ArticleModel();
        $article = $model->getById(Security::int($ctx['post']['id'] ?? 0, 0));
        if (!$article || (int)$article['user_id'] !== (int)$user['id']) {
            redirect(MultiUser::url('article_manage', ['err' => '文章不存在或不属于您']));
        }
        if (($article['status'] ?? '') === 'published') {
            redirect(MultiUser::url('article_manage', ['err' => '已发布的内容不支持在线修改，请联系管理员']));
        }
        $check = ArticleModel::ucSubmitData($ctx['post'] ?? [], $user);
        if ($check['error'] !== '') {
            redirect(MultiUser::url('article_edit', ['id' => (int)$article['id'], 'err' => $check['error']]));
        }
        $model->update((int)$article['id'], $check['data']);
        redirect(MultiUser::url('article_manage', ['ok' => '文章已更新']));
    }, 20);

    // —— POST：管理页删除（仅自己的待审核文章） ——
    Plugin::addFilter('mu_handle_post_article_manage', function ($result, $ctx) {
        if (!class_exists('MultiUser')) {
            return $result;
        }
        $user = $ctx['user'] ?? null;
        if (!$user) {
            redirect(MultiUser::url('login'));
        }
        if (!ArticleModel::ucEnabled()) {
            return $result; // 未开放 → 交回基座处理
        }
        $post = is_array($ctx['post'] ?? null) ? $ctx['post'] : [];
        if (($post['op'] ?? '') !== 'delete') {
            redirect(MultiUser::url('article_manage'));
        }
        $model = new ArticleModel();
        $article = $model->getById(Security::int($post['article_id'] ?? 0, 0));
        if (!$article || (int)$article['user_id'] !== (int)$user['id']) {
            redirect(MultiUser::url('article_manage', ['err' => '文章不存在或不属于您']));
        }
        if (($article['status'] ?? '') !== 'pending') {
            redirect(MultiUser::url('article_manage', ['err' => '仅待审核的文章可以自行删除，已发布内容请联系管理员']));
        }
        $ok = $model->delete((int)$article['id']);
        redirect(MultiUser::url('article_manage', [$ok ? 'ok' : 'err' => ($ok ? '文章已删除' : '删除失败，请稍后再试')]));
    }, 20);

    // 前台入口：配置选择器时由脚本移动到目标元素，否则沿用主题侧边栏钩子。
    $articleEntry = static function (): string {
        $articleUrl = Rewrite::url('article_list');
        $articleModel = new ArticleModel();
        $articleCount = $articleModel->count('published');
        $btnClass = Plugin::config('article', 'btn_class', 'sidebar-item');
        $html = '<a href="' . Theme::eAttr($articleUrl) . '" class="' . Security::eAttr($btnClass) . '">'
              . '<i class="ti ti-article"></i><span>文章专栏</span><span class="count">' . $articleCount . '</span></a>';
        $selector = trim((string)Plugin::config('article', 'mount_selector', ''));
        if ($selector === '') return $html;
        return '<span class="plugin-mount-source plugin-article-entry" hidden>' . $html . '</span>'
             . '<script>(function(){var s=' . json_encode($selector, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';try{var t=document.querySelector(s),e=document.querySelector(".plugin-article-entry");if(t&&e){t.appendChild(e.firstElementChild);e.remove();}}catch(x){}})();</script>';
    };
    Plugin::registerHook('sidebar_bottom', function () use ($articleEntry) {
        if (trim((string)Plugin::config('article', 'mount_selector', '')) === '') echo $articleEntry();
    });
    Plugin::registerHook('before_footer', function () use ($articleEntry) {
        if (trim((string)Plugin::config('article', 'mount_selector', '')) !== '') echo $articleEntry();
    });

    // 前台注入自定义 CSS
    Plugin::registerHook('before_footer', function () {
        $customCss = Plugin::config('article', 'custom_css', '');
        if (!empty($customCss)) {
            echo '<style>/* 文章插件自定义 CSS */' . "\n" . $customCss . "\n</style>\n";
        }
    });
}

// =====================================================================
//   文章前台渲染（原 core/Route.php 的 articleList / articleDetail）
//   2026-09-20 随「插件自认领路由」一并搬到这里，由上面的 route_dispatch 调用。
//   模板仍在主题里（templates/default/article_list.php、article_detail.php），
//   站长换主题时可以自由覆写——这点和搬进来之前完全一致。
// =====================================================================

/** 文章列表页 */
function articlePluginRenderList(): void
{
    // 分页参数：列表页的分页统一走查询串 ?page=N（伪静态 /articles/?page=2、
    // 动态 ?route=article_list&page=2），与改造前读到的值完全一致
    $page = max(1, Security::int($_GET['page'] ?? 1));
    // 每页条数取插件设置（plugin_article_per_page，默认 10）
    $perPage = (int)Plugin::config('article', 'per_page', '10');
    $perPage = max(1, min(100, $perPage));

    // 分类名筛选（与文章存储的分类名精确匹配）
    $categoryName = Security::cleanString($_GET['cat'] ?? '', 100);

    $articleModel   = new ArticleModel();
    $articles       = $articleModel->getList($page, $perPage, 'published', $categoryName);
    $total          = $articleModel->count('published', $categoryName);
    $totalPages     = (int)ceil($total / max(1, $perPage));
    // 各分类文章数（分类筛选栏计数，仅统计已配置的文章分类）
    $categoryCounts = $articleModel->countByCategory('published');

    $catModel      = new CategoryModel();
    $settingsModel = new SettingsModel();
    $categories    = $catModel->getSidebarCategories();
    $settings      = $settingsModel->loadAll();

    $siteName    = $settings['site_name'] ?? '懒人导航';
    $seoTitle    = $categoryName ? $categoryName . ' - 文章 - ' . $siteName : '文章 - ' . $siteName;
    $seoDesc     = $categoryName ? $categoryName . ' 分类下的文章' : '最新文章资讯';
    $seoKeywords = $categoryName ? $categoryName . ',文章' : '文章,资讯';

    // 模板由本插件自带（plugins/article/templates/），站长想改外观就在主题里放
    // templates/{主题}/plugins/article/article_list.php 覆写
    Theme::renderPlugin('article', 'article_list', compact(
        'articles', 'page', 'total', 'totalPages', 'perPage', 'categories',
        'settings', 'seoTitle', 'seoDesc', 'seoKeywords', 'categoryCounts', 'categoryName'
    ));
}

/** 文章详情页 */
function articlePluginRenderDetail(int $id): void
{
    if ($id <= 0) {
        Route::abort(404, '文章不存在');
        return;
    }

    $articleModel = new ArticleModel();
    $article      = $articleModel->getById($id);

    if (!$article || $article['status'] !== 'published') {
        Route::abort(404, '文章不存在或未发布');
        return;
    }

    $articleModel->incrementViews($id);

    $catModel      = new CategoryModel();
    $settingsModel = new SettingsModel();
    $categories    = $catModel->getSidebarCategories();
    $settings      = $settingsModel->loadAll();

    $seoTitle    = ($article['title'] ?? '文章') . ' - ' . ($settings['site_name'] ?? '懒人导航');
    $seoDesc     = mb_strimwidth(strip_tags($article['content'] ?? ''), 0, 150, '...');
    $seoKeywords = $article['tags'] ?? '';

    Theme::renderPlugin('article', 'article_detail', compact('article', 'categories', 'settings', 'seoTitle', 'seoDesc', 'seoKeywords'));
}
