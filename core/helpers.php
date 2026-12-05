<?php
/**
 * 懒人导航 - 前台通用辅助函数
 */

// 站点标题的主/副标题分隔符。空格只在挨着中文等非 ASCII 字符时才算，连字符两侧必须有空格，
// 否则 "Stack Overflow"、"Wi-Fi Map" 这类英文站名会被拆成半个单词
const TITLE_SEPARATOR_RE = '/\s+[\-ー–—]+\s+|\s*[|｜,，、]+\s*|(?<=[^\x00-\x7F])\s+|\s+(?=[^\x00-\x7F])/u';
// 标题首尾的空白和分隔符（如 "- 某导航"）
const TITLE_EDGE_RE = '/^[\s\-ー–—|｜,，、]+|[\s\-ー–—|｜,，、]+$/u';

/**
 * 获取数据库连接
 */
function getDatabase() {
    return Database::getInstance();
}

/**
 * 检查是否已安装（配置存在且数据库可连接）
 * 优化：复用 Database 单例连接，避免每次新建 PDO 连接
 */
function isInstalled() {
    // 检查数据库配置是否存在
    if (!defined('DB_HOST') || !defined('DB_NAME') || !defined('DB_USER')) {
        return false;
    }

    // 复用 Database 单例连接（连接失败会抛异常，捕获后返回 false）
    try {
        Database::getInstance();
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * 获取配置值（从数据库，共享 SettingsModel 缓存）
 * 确保 setMany 写入后立即可见，无需手动清理缓存
 */
function getConfig($key, $default = null) {
    // 优先使用 SettingsModel 的单例缓存（包含完整的 defaults 合并逻辑）
    $settingsModel = new SettingsModel();
    return $settingsModel->get($key, $default);
}

/**
 * 判断调试模式
 */
function isDebug() {
    if (defined('APP_DEBUG')) {
        return APP_DEBUG === true;
    }
    // 注意：debug_mode 在库里存的是 '1'/'0'（见 admin/settings.php 的保存段与
    // core/bootstrap.php 的 APP_DEBUG 判定），旧代码比较的是字符串 'true'，
    // 导致这个函数永远返回 false —— 这里按实际存储值判断。
    return getConfig('debug_mode', '0') === '1';
}

/**
 * URL重定向
 */
function redirect($url) {
    // 页面已经产生输出时，header() 会失败并报
    // "Cannot modify header information - headers already sent"，跳转随之失效。
    // 典型场景：后台插件/主题分发器先渲染了页头，被分发的 admin.php 才处理 POST 并跳转。
    // 只要输出还在缓冲区里、尚未真正发给浏览器，就把缓冲丢弃，Location 仍然发得出去。
    if (!headers_sent()) {
        // 逐层丢弃缓冲；带上限防止遇到不可清除的缓冲层时打转
        $guard = 20;
        while (ob_get_level() > 0 && $guard-- > 0) {
            if (!@ob_end_clean()) {
                break;
            }
        }
        header('Location: ' . $url);
        exit;
    }

    // 兜底：输出确实已经发出去了（没有缓冲可清），改用 JS + meta refresh 跳转，
    // 保证用户照样能到目标页，而不是停在一个渲染了一半的页面上。
    $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    $jsUrl   = json_encode($url, JSON_UNESCAPED_SLASHES);
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8">'
       . '<meta http-equiv="refresh" content="0;url=' . $safeUrl . '">'
       . '</head><body><script>location.href=' . $jsUrl . ';</script>'
       . '<p style="font-family:sans-serif;font-size:14px">正在跳转… <a href="' . $safeUrl . '">点击继续</a></p>'
       . '</body></html>';
    exit;
}

/**
 * 获取配置值（别名，简化前台调用）
 */
function setting(string $key, $default = null) {
    return getConfig($key, $default);
}

/**
 * 获取后台 URL，兼容自定义后台部署目录。
 */
if (!function_exists('adminUrl')) {
    function adminUrl(string $path = ''): string {
        $base = defined('PEAR_BASE') ? rtrim((string)PEAR_BASE, '/') : 'admin';
        return $path === '' ? $base : $base . '/' . ltrim($path, '/');
    }
}

/**
 * 获取站点URL（用于外部链接）
 *
 * 基准地址统一走 getSiteBaseUrl()，详见该函数的取值说明。
 */
function getSiteUrl(string $path = ''): string {
    $base = getSiteBaseUrl();
    return $path !== '' ? $base . '/' . ltrim($path, '/') : $base;
}

/**
 * 站点基准地址（不含末尾斜杠）
 *
 * 历史写法是直接读 config.php 里的 SITE_URL，由此带来两个问题：
 *   1. 后台「基本设置 → 站点 URL」填写后不生效（值只写进库，没人读）；
 *   2. config.php 残留着安装时的 127.0.0.1，线上页面、虫洞嵌入代码、sitemap
 *      会整片变成回环地址，站长拷走的代码直接不可用。
 * 现在按「后台设置 → config 常量 → 当前请求」依次取第一个非本地地址；
 * 全是本地地址（本地开发 / 局域网）时才用当前请求地址，最后才退回第一个候选。
 */
function getSiteBaseUrl(): string {
    static $resolved = null;
    if ($resolved !== null) {
        return $resolved;
    }

    $candidates = [];

    // 1) 后台基本设置里手填的站点 URL：站长显式配置，优先级最高
    if (function_exists('setting') && class_exists('SettingsModel')) {
        try {
            $candidates[] = (string)setting('site_url', '');
        } catch (Throwable $e) {
            // 未安装 / 数据库不可用：忽略这一项，走后面的兜底
        }
    }

    // 2) config.php 的 SITE_URL（安装时写入）
    if (defined('SITE_URL')) {
        $candidates[] = (string)SITE_URL;
    }

    // 3) 当前请求推导。不能复用 getCurrentSiteUrl()，那个函数会先返回 SITE_URL，
    //    永远拿不到真实请求域名，回环地址也就没法被兜底替换。
    $requestUrl = normalizeSiteBaseUrl(getRequestSiteUrl());

    $normalized = [];
    foreach ($candidates as $candidate) {
        $url = normalizeSiteBaseUrl($candidate);
        if ($url !== '') {
            $normalized[] = $url;
        }
    }
    if ($requestUrl !== '') {
        $normalized[] = $requestUrl;
    }

    // 优先取非本地地址，避免线上页面里出现 127.0.0.1 / localhost
    foreach ($normalized as $url) {
        if (!isLocalSiteHost($url)) {
            return $resolved = $url;
        }
    }

    // 全是本地地址（本地开发 / 局域网访问）：用浏览器实际访问的那个地址最不容易出错
    if ($requestUrl !== '') {
        return $resolved = $requestUrl;
    }

    return $resolved = ($normalized[0] ?? 'http://localhost');
}

/**
 * 规范化基准地址：补协议、去末尾斜杠，非法值返回空串
 */
function normalizeSiteBaseUrl(string $url): string {
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    if (strpos($url, '//') === 0) {
        $url = 'https:' . $url;                 // 协议相对写法 //example.com
    } elseif (!preg_match('#^https?://#i', $url)) {
        $url = 'https://' . ltrim($url, '/');   // 只填了域名
    }
    $url = rtrim($url, '/');
    $host = parse_url($url, PHP_URL_HOST);
    if (!is_string($host) || $host === '') {
        return '';
    }
    return $url;
}

/**
 * 判断基准地址是否指向本机（回环 / 私有网段 / 保留地址）
 */
function isLocalSiteHost(string $url): bool {
    $host = strtolower((string)parse_url($url, PHP_URL_HOST));
    if ($host === '') {
        return true;
    }
    if ($host === 'localhost' || $host === '::1' || $host === '[::1]' || substr($host, -6) === '.local') {
        return true;
    }
    if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        // 私有/保留地址合不进来时返回 false，取反即「是本地地址」
        return !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }
    return false;
}

/**
 * 从当前请求推导站点 URL（不读 SITE_URL，纯看请求头）
 */
function getRequestSiteUrl(): string {
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off');
    $host  = (string)($_SERVER['HTTP_HOST'] ?? '');

    // 反代 / CDN 后面：TLS 常在 Nginx 终止，$_SERVER['HTTPS'] 为空
    if (defined('TRUST_PROXY') && TRUST_PROXY) {
        $proto = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        if ($proto === 'https') {
            $https = true;
        } elseif ($proto === 'http') {
            $https = false;
        }
        $forwardedHost = (string)($_SERVER['HTTP_X_FORWARDED_HOST'] ?? '');
        if ($forwardedHost !== '') {
            $host = trim(explode(',', $forwardedHost)[0]);
        }
    }

    if ($host === '') {
        return '';
    }
    return ($https ? 'https' : 'http') . '://' . $host;
}

/**
 * 获取当前站点URL（保留旧语义：优先 SITE_URL 常量）
 * 注意：需要「真实可访问地址」时应使用 getSiteUrl()
 */
function getCurrentSiteUrl(): string {
    if (defined('SITE_URL')) {
        return rtrim(SITE_URL, '/');
    }
    return getRequestSiteUrl() ?: 'http://localhost';
}

/**
 * 从URL提取域名
 */
function getDisplayDomain(string $url): string {
    $parsed = parse_url($url);
    return $parsed['host'] ?? $url;
}

/**
 * 解析URL中的域名
 */
function parseDomain(string $url): string {
    return getDisplayDomain($url);
}

/**
 * 获取分类URL（根据伪静态模式与后台 URL 格式配置）
 * 统一走 Rewrite::url，尊重 url_format_category 等格式设置
 */
function getCategoryUrl(string $slug): string {
    if ($slug === '') {
        return '#';
    }
    return Rewrite::url('category', ['slug' => $slug]);
}

/**
 * 标准化URL
 */
function normalizeSiteUrl(string $url): string {
    if (empty($url)) return '#';
    if (!preg_match('/^https?:\/\//i', $url)) {
        return 'https://' . $url;
    }
    return $url;
}

/**
 * 获取权重徽章CSS类
 */
function getWeightBadgeClass(int $br): string {
    if ($br >= 7) return 'weight-9';
    if ($br >= 6) return 'weight-7';
    if ($br >= 5) return 'weight-5';
    if ($br >= 4) return 'weight-4';
    if ($br >= 3) return 'weight-3';
    if ($br >= 2) return 'weight-2';
    if ($br >= 1) return 'weight-1';
    return 'weight-0';
}

/**
 * 获取权重颜色
 */
function getBrColor(int $br): string {
    if ($br >= 7) return '#dc2626';
    if ($br >= 5) return '#2563eb';
    if ($br >= 3) return '#16a34a';
    if ($br >= 1) return '#d97706';
    return '#9ca3af';
}

/**
 * 渲染站点图标
 */
function renderSiteIcon(string $name, int $size = 36): string {
    $firstChar = mb_substr($name, 0, 1);
    $color = getSiteColor($name);
    return '<div class="site-icon" style="width:' . $size . 'px;height:' . $size . 'px;background:' . $color . '15;color:' . $color . '">' . htmlspecialchars($firstChar) . '</div>';
}

/**
 * 获取站点颜色
 */
function getSiteColor(string $name): string {
    $colors = ['#667eea', '#f093fb', '#f5576c', '#4facfe', '#43e97b', '#fa709a', '#fee140', '#30cfd0', '#a8edea', '#ff9a9e'];
    $hash = 0;
    for ($i = 0; $i < mb_strlen($name); $i++) {
        $hash = mb_ord(mb_substr($name, $i, 1)) + (($hash << 5) - $hash);
    }
    return $colors[abs($hash) % count($colors)];
}

/**
 * 渲染分页
 */
function renderPagination(int $current, int $total, string $urlTemplate): string {
    if ($total <= 1) return '';
    
    // 统一占位符：同时支持 {%page%}（Rewrite 生成）和 %d（传统用法）
    $urlTemplate = str_replace('{%page%}', '%d', $urlTemplate);
    
    $html = '<div class="pagination">';
    
    // 上一页
    if ($current > 1) {
        $prevUrl = str_replace('%d', $current - 1, $urlTemplate);
        $html .= '<a href="' . htmlspecialchars($prevUrl) . '" class="page-item">&laquo;</a>';
    }
    
    // 页码
    $range = 2;
    $start = max(1, $current - $range);
    $end = min($total, $current + $range);
    
    if ($start > 1) {
        $html .= '<a href="' . htmlspecialchars(str_replace('%d', 1, $urlTemplate)) . '" class="page-item">1</a>';
        if ($start > 2) $html .= '<span class="page-ellipsis">...</span>';
    }
    
    for ($i = $start; $i <= $end; $i++) {
        $url = str_replace('%d', $i, $urlTemplate);
        $active = $i === $current ? ' active' : '';
        $html .= '<a href="' . htmlspecialchars($url) . '" class="page-item' . $active . '">' . $i . '</a>';
    }
    
    if ($end < $total) {
        if ($end < $total - 1) $html .= '<span class="page-ellipsis">...</span>';
        $html .= '<a href="' . htmlspecialchars(str_replace('%d', $total, $urlTemplate)) . '" class="page-item">' . $total . '</a>';
    }
    
    // 下一页
    if ($current < $total) {
        $nextUrl = str_replace('%d', $current + 1, $urlTemplate);
        $html .= '<a href="' . htmlspecialchars($nextUrl) . '" class="page-item">&raquo;</a>';
    }
    
    $html .= '</div>';
    return $html;
}

/**
 * 渲染站点卡片列表
 */
function renderSiteCards(array $sites, int $showWeight = 1): string {
    $html = '';
    foreach ($sites as $site) {
        $maxBr = getMaxBr($site);
        $tags = parseTags($site['tags'] ?? '[]');
        $domain = getDisplayDomain($site['url']);
        $color = getSiteColor($site['name']);
        $firstChar = mb_substr($site['name'], 0, 1);
        
        $html .= '<a href="' . Theme::url('site', ['id' => (int)$site['id'], 'slug' => $site['category_slug'] ?? '']) . '" class="card">';
        $html .= '<div class="card-header">';
        $html .= '<div class="site-icon" style="width:36px;height:36px;background:' . $color . '15;color:' . $color . '">' . htmlspecialchars($firstChar) . '</div>';
        $html .= '<div class="card-title-wrap">';
        $html .= '<span class="card-title">' . Theme::e($site['name']) . '</span>';
        $html .= '</div>';
        if (!empty($showWeight) && $maxBr > 0) {
            $html .= '<span class="weight-badge ' . getWeightBadgeClass($maxBr) . '">BR ' . $maxBr . '</span>';
        }
        $html .= '</div>';
        $html .= '<div class="card-url">' . Theme::e($domain) . '</div>';
        $html .= '<div class="card-desc">' . Theme::e($site['description'] ?? '') . '</div>';
        $html .= '<div class="card-footer">';
        if (!empty($tags)) {
            $html .= '<div class="card-tags">';
            foreach (array_slice($tags, 0, 2) as $tag) {
                $html .= '<span class="tag">' . Theme::e($tag) . '</span>';
            }
            $html .= '</div>';
        }
        $html .= '<span class="card-views"><i class="ti ti-eye"></i>' . formatNumber((int)$site['views']) . '</span>';
        $html .= '</div></a>';
    }
    return $html;
}

/**
 * 格式化数字（1000 -> 1k, 1000000 -> 1M）
 */
function formatNumber(int $num): string {
    if ($num >= 1000000) {
        return round($num / 1000000, 1) . 'M';
    }
    if ($num >= 1000) {
        return round($num / 1000, 1) . 'k';
    }
    return (string)$num;
}

/**
 * 格式化日期
 */
function formatDate(string $date, string $format = 'Y-m-d'): string {
    if (empty($date) || $date === '0000-00-00 00:00:00') return '-';
    $ts = strtotime($date);
    return $ts ? date($format, $ts) : '-';
}

/**
 * 解析标签字段（JSON 字符串 -> 数组）
 * 兼容已是数组或空值的输入
 */
function parseTags($tags): array {
    if (is_array($tags)) {
        return $tags;
    }
    if (empty($tags)) {
        return [];
    }
    $decoded = json_decode($tags, true);
    return is_array($decoded) ? $decoded : [];
}

/**
 * 将标签数组转为SEO关键词字符串
 */
function tagsToKeywords(array $tags): string {
    return implode(',', $tags);
}

/**
 * 获取带前缀的表名
 */
function table(string $name): string {
    $prefix = defined('DB_PREFIX') ? DB_PREFIX : 'nav_';
    return $prefix . $name;
}

/**
 * 获取站点最高权重
 */
function getMaxBr(array $site): int {
    $brs = [
        (int)($site['br_pc'] ?? 0),
        (int)($site['br_mobile'] ?? 0),
        (int)($site['br_360'] ?? 0),
        (int)($site['br_shenma'] ?? 0),
    ];
    return max($brs);
}

/**
 * 拆分站点标题为主标题 + 副标题（全站统一的标题策略）
 * 规则：
 *  - 按常见分隔符（见 TITLE_SEPARATOR_RE：中文旁的空格、两侧带空格的 -、|、｜、,、，、、）拆成前后两段；
 *  - 有分隔符：较短的一段作为主标题(name)，较长的一段作为副标题(subtitle)，
 *    同时兼容 "主标题 - 副标题" 与 "副标题 - 主标题" 两种写法；
 *  - 无分隔符（或拆分后只有一段有效内容，如 "- XX导航"）：整段作为主标题，副标题为空；
 *  - 两段等长时取前段为主标题；
 *  - name 超 $nameMax（默认100）截断，subtitle 超 $subMax（默认200）截断。
 * @return array{name:string, subtitle:string}
 */
function splitSiteTitle(string $rawTitle, int $nameMax = 100, int $subMax = 200): array
{
    $title = preg_replace(TITLE_EDGE_RE, '', $rawTitle);
    if ($title === '') {
        return ['name' => '', 'subtitle' => ''];
    }

    $parts = preg_split(TITLE_SEPARATOR_RE, $title, 2);
    if (count($parts) < 2) {
        return ['name' => mb_substr($title, 0, $nameMax), 'subtitle' => ''];
    }

    $p1 = trim($parts[0]);
    $p2 = trim($parts[1] ?? '');
    // 首尾分隔符导致某一段为空，不拆分
    if ($p1 === '' || $p2 === '') {
        $single = $p1 !== '' ? $p1 : $p2;
        return ['name' => mb_substr($single, 0, $nameMax), 'subtitle' => ''];
    }

    // 短段 → 主标题，长段 → 副标题；等长取前段
    if (mb_strlen($p1) <= mb_strlen($p2)) {
        return [
            'name'     => mb_substr($p1, 0, $nameMax),
            'subtitle' => mb_substr($p2, 0, $subMax),
        ];
    }
    return [
        'name'     => mb_substr($p2, 0, $nameMax),
        'subtitle' => mb_substr($p1, 0, $subMax),
    ];
}

/**
 * 从网站标题中智能提取主标题
 * 支持 "主标题 - 副标题" 和 "副标题 - 主标题" 两种格式
 * 主标题通常在 6 个中文字符以内
 * @return string 提取后的主标题，最多 6 个中文字符
 */
function extractMainTitle(string $title): string {
    $title = preg_replace(TITLE_EDGE_RE, '', $title);
    if (empty($title)) {
        return '';
    }
    // 按常见分隔符分割为最多 2 部分
    $parts = preg_split(TITLE_SEPARATOR_RE, $title, 2);
    if (count($parts) < 2) {
        // 无分隔符：6 字上限是按中文定的，纯英文站名截 6 个字母会变成 "Exampl"
        return preg_match('/[^\x00-\x7F]/', $title) ? mb_substr($title, 0, 6) : mb_substr($title, 0, 30);
    }
    $part1 = trim($parts[0]);
    $part2 = trim($parts[1] ?? '');
    $len1 = mb_strlen($part1);
    $len2 = mb_strlen($part2);
    if ($len1 <= 6) {
        return $part1;
    }
    if ($len2 <= 6) {
        return $part2;
    }
    // 两部分都超过 6 字，截取第一部分前 6 字
    return mb_substr($part1, 0, 6);
}

/**
 * 渲染一个模块（主题模板调用入口）
 *
 * 模块在后台「模块管理」创建并设置唯一标识（ident），主题在需要的位置调用即可：
 *   <?php module('hot_sites'); ?>   // 输出「最热收录」模块
 * 模块不存在或已禁用时静默不输出（不报错、不占位）。
 *
 * 等价写法：ModuleModel::render('hot_sites');
 */
function module(string $ident): void {
    if (class_exists('ModuleModel')) {
        ModuleModel::render($ident);
    }
}

/**
 * 渲染全部启用模块（按后台排序）
 * 适合主题做「通用侧栏」这类不需要逐个挑模块的场景。
 */
function modules_all(): void {
    if (class_exists('ModuleModel')) {
        ModuleModel::renderAll();
    }
}

