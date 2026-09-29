<?php
/**
 * 懒人导航 V2 数据库结构检测与修复脚本
 *
 * 功能：
 * 1. 每次访问先显示确认页面，让用户选择检测项目
 * 2. 数据库检测：核心表/字段/索引 + 已启用插件的表/字段 + 清理已卸载/已删除插件与主题的残留配置项
 * 3. HTML 转义修复：把历史版本写进库的 HTML 实体（&lt;ol&gt;）还原为原始标签，修复前台只显示源码
 * 4. 核心目录清理：admin/ 与 core/ 按「预期文件清单」白名单比对，残留旧文件直接删除
 * 5. 本地文件检测：扫描冗余文件、临时文件、垃圾文件、调试测试文件
 * 6. 逐行展示检测结果，通过打勾，有问题显示详情
 * 7. 最后显示汇总统计
 *
 * 使用方式：浏览器访问 /install/upgrade_v2.php
 * 安全：仅限已登录管理员执行
 */

require_once __DIR__ . '/../core/bootstrap.php';

// 未安装则跳转
if (!isInstalled()) {
    header('Location: /install/');
    exit;
}

// 校验管理员登录状态
$needLogin = !isset($_SESSION['admin_id']) || empty($_SESSION['admin_id']);

// CSRF 防护
Security::initSession();
if (empty($_SESSION['csrf_token'])) {
    Security::generateCSRFToken();
}

// POST 请求需要 CSRF 校验
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = $_POST['csrf_token'] ?? '';
    if (!Security::verifyCSRFToken($csrfToken)) {
        die('CSRF 校验失败，请刷新页面重试');
    }
}

$prefix = DB_PREFIX;

// ========== 定义期望的完整数据库结构 ==========
$expectedSchema = [

    // 1. sites 站点主表
    'sites' => [
        'comment' => '站点主表',
        'fields' => [
            'id' => ['type' => 'INT', 'null' => 'NO', 'key' => 'PRI', 'extra' => 'auto_increment', 'comment' => '主键自增'],
            'name' => ['type' => 'VARCHAR(100)', 'null' => 'NO', 'default' => "''", 'comment' => '站点名称(主标题)'],
            'subtitle' => ['type' => 'VARCHAR(200)', 'null' => 'NO', 'default' => "''", 'comment' => '副标题'],
            'url' => ['type' => 'VARCHAR(500)', 'null' => 'NO', 'default' => "''", 'comment' => '站点网址'],
            'category_id' => ['type' => 'INT', 'null' => 'NO', 'default' => '0', 'comment' => '所属分类ID'],
            'description' => ['type' => 'TEXT', 'null' => 'YES', 'default' => 'NULL', 'comment' => '站点描述'],
            'br_pc' => ['type' => 'INT', 'null' => 'YES', 'default' => '0', 'comment' => '百度PC权重'],
            'br_mobile' => ['type' => 'INT', 'null' => 'YES', 'default' => '0', 'comment' => '百度移动权重'],
            'br_360' => ['type' => 'INT', 'null' => 'YES', 'default' => '0', 'comment' => '360权重'],
            'br_shenma' => ['type' => 'INT', 'null' => 'YES', 'default' => '0', 'comment' => '神马权重'],
            'tags' => ['type' => 'JSON', 'null' => 'YES', 'default' => 'NULL', 'comment' => '标签数组'],
            'is_featured' => ['type' => 'TINYINT', 'null' => 'YES', 'default' => '0', 'comment' => '是否全局推荐'],
            'sort_order' => ['type' => 'INT', 'null' => 'YES', 'default' => '0', 'comment' => '排序权重'],
            'views' => ['type' => 'INT', 'null' => 'YES', 'default' => '0', 'comment' => '浏览量'],
            'clicks' => ['type' => 'INT', 'null' => 'YES', 'default' => '0', 'comment' => '点击量(兼容旧统计)'],
            'clicks_in' => ['type' => 'INT', 'null' => 'YES', 'default' => '0', 'comment' => '点入统计(排行榜用)'],
            'clicks_out' => ['type' => 'INT', 'null' => 'YES', 'default' => '0', 'comment' => '点出统计(排行榜用)'],
            'status' => ['type' => "ENUM('published','pending','rejected','offline')", 'null' => 'YES', 'default' => "'pending'", 'comment' => '状态'],
            'submit_ip' => ['type' => 'VARCHAR(50)', 'null' => 'YES', 'default' => "''", 'comment' => '提交者IP'],
            'submit_email' => ['type' => 'VARCHAR(100)', 'null' => 'NO', 'default' => "''", 'comment' => '提交者邮箱(审核结果通知用)'],
            // 注：虫洞联盟的 wormhole_* 字段 2026-09-20 起随插件走，由 plugins/wormhole/schema.php
            // 声明、插件启用时自动添加，核心不再维护（这里删掉不会丢数据：本脚本的列清理是
            // 白名单模式，只删 $abandonedFields 里明确声明的字段）。
            'created_at' => ['type' => 'TIMESTAMP', 'null' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'comment' => '创建时间'],
            'updated_at' => ['type' => 'TIMESTAMP', 'null' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'extra' => 'on update CURRENT_TIMESTAMP', 'comment' => '更新时间'],
        ],
        'indexes' => [
            ['name' => 'idx_category', 'columns' => ['category_id']],
            ['name' => 'idx_status', 'columns' => ['status']],
            ['name' => 'idx_featured', 'columns' => ['is_featured']],
            ['name' => 'idx_views', 'columns' => ['views']],
            ['name' => 'idx_created', 'columns' => ['created_at']],
            // 注：idx_wormhole_status / idx_wormhole_quality 两个索引已随字段移交 wormhole 插件，
            // 由插件启用时自行补建（见 plugins/wormhole/include.php）。
        ],
    ],

    // 11. api_keys API密钥表
    'api_keys' => [
        'comment' => 'API开放接口密钥表',
        'fields' => [
            'id' => ['type' => 'INT', 'null' => 'NO', 'key' => 'PRI', 'extra' => 'auto_increment', 'comment' => '主键自增'],
            'api_key' => ['type' => 'VARCHAR(64)', 'null' => 'NO', 'key' => 'UNI', 'default' => "''", 'comment' => 'API Key'],
            'api_secret' => ['type' => 'VARCHAR(128)', 'null' => 'YES', 'default' => "''", 'comment' => 'API Secret(用于签名验证)'],
            'name' => ['type' => 'VARCHAR(100)', 'null' => 'NO', 'default' => "''", 'comment' => '密钥名称/备注'],
            'status' => ['type' => 'TINYINT', 'null' => 'NO', 'default' => '1', 'comment' => '状态(1=启用,0=禁用)'],
            'rate_limit_per_minute' => ['type' => 'INT', 'null' => 'NO', 'default' => '60', 'comment' => '每分钟调用限制'],
            'rate_limit_per_hour' => ['type' => 'INT', 'null' => 'NO', 'default' => '1000', 'comment' => '每小时调用限制'],
            'rate_limit_per_day' => ['type' => 'INT', 'null' => 'NO', 'default' => '10000', 'comment' => '每天调用限制'],
            'call_count' => ['type' => 'BIGINT', 'null' => 'NO', 'default' => '0', 'comment' => '总调用次数'],
            'last_call_at' => ['type' => 'TIMESTAMP', 'null' => 'YES', 'default' => 'NULL', 'comment' => '上次调用时间'],
            'expires_at' => ['type' => 'TIMESTAMP', 'null' => 'YES', 'default' => 'NULL', 'comment' => '过期时间(NULL=永不过期)'],
            'created_by' => ['type' => 'INT', 'null' => 'NO', 'default' => '0', 'comment' => '创建者管理员ID'],
            'created_at' => ['type' => 'TIMESTAMP', 'null' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'comment' => '创建时间'],
            'updated_at' => ['type' => 'TIMESTAMP', 'null' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'extra' => 'on update CURRENT_TIMESTAMP', 'comment' => '更新时间'],
        ],
        'indexes' => [
            ['name' => 'uk_api_key', 'columns' => ['api_key'], 'unique' => true],
            ['name' => 'idx_status', 'columns' => ['status']],
        ],
    ],

    // 12. api_rate_limit API调用限流表
    'api_rate_limit' => [
        'comment' => 'API调用限流记录表',
        'fields' => [
            'id' => ['type' => 'BIGINT', 'null' => 'NO', 'key' => 'PRI', 'extra' => 'auto_increment', 'comment' => '主键自增'],
            'api_key' => ['type' => 'VARCHAR(64)', 'null' => 'NO', 'default' => "''", 'comment' => 'API Key(或IP)'],
            'period' => ['type' => "ENUM('minute','hour','day')", 'null' => 'NO', 'comment' => '统计周期'],
            'period_key' => ['type' => 'VARCHAR(20)', 'null' => 'NO', 'default' => "''", 'comment' => '周期键值(如202401011200)'],
            'call_count' => ['type' => 'INT', 'null' => 'NO', 'default' => '0', 'comment' => '调用次数'],
            'created_at' => ['type' => 'TIMESTAMP', 'null' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'comment' => '创建时间'],
            'updated_at' => ['type' => 'TIMESTAMP', 'null' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'extra' => 'on update CURRENT_TIMESTAMP', 'comment' => '更新时间'],
        ],
        'indexes' => [
            ['name' => 'uk_key_period', 'columns' => ['api_key', 'period', 'period_key'], 'unique' => true],
            ['name' => 'idx_api_key', 'columns' => ['api_key']],
            ['name' => 'idx_period_key', 'columns' => ['period_key']],
        ],
    ],

    // 2. categories 分类表
    'categories' => [
        'comment' => '分类表',
        'fields' => [
            'id' => ['type' => 'INT', 'null' => 'NO', 'key' => 'PRI', 'extra' => 'auto_increment', 'comment' => '主键自增'],
            'name' => ['type' => 'VARCHAR(50)', 'null' => 'NO', 'default' => "''", 'comment' => '分类名称'],
            'slug' => ['type' => 'VARCHAR(50)', 'null' => 'NO', 'key' => 'UNI', 'default' => "''", 'comment' => 'URL标识'],
            'icon' => ['type' => 'VARCHAR(50)', 'null' => 'YES', 'default' => "'category'", 'comment' => '图标'],
            'sort_order' => ['type' => 'INT', 'null' => 'YES', 'default' => '0', 'comment' => '排序'],
            'show_count' => ['type' => 'INT', 'null' => 'YES', 'default' => '12', 'comment' => '首页展示数量上限'],
            'is_show' => ['type' => 'TINYINT', 'null' => 'YES', 'default' => '1', 'comment' => '是否显示在侧边栏'],
            'seo_title' => ['type' => 'VARCHAR(200)', 'null' => 'YES', 'default' => "''", 'comment' => 'SEO标题'],
            'seo_desc' => ['type' => 'TEXT', 'null' => 'YES', 'default' => 'NULL', 'comment' => '分类描述/SEO描述'],
            'fill_sort' => ['type' => "ENUM('newest','views','br')", 'null' => 'YES', 'default' => "'newest'", 'comment' => '补位排序方式'],
        ],
        'indexes' => [],
    ],

    // 3. site_features 推荐关系表
    'site_features' => [
        'comment' => '推荐关系表',
        'fields' => [
            'id' => ['type' => 'INT', 'null' => 'NO', 'key' => 'PRI', 'extra' => 'auto_increment', 'comment' => '主键自增'],
            'site_id' => ['type' => 'INT', 'null' => 'NO', 'default' => '0', 'comment' => '站点ID'],
            'category_id' => ['type' => 'INT', 'null' => 'NO', 'default' => '0', 'comment' => '分类ID(0=全局推荐)'],
            'feature_order' => ['type' => 'INT', 'null' => 'YES', 'default' => '0', 'comment' => '推荐排序'],
            'is_excluded' => ['type' => 'TINYINT', 'null' => 'YES', 'default' => '0', 'comment' => '是否排除'],
            'created_at' => ['type' => 'TIMESTAMP', 'null' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'comment' => '创建时间'],
        ],
        'indexes' => [
            ['name' => 'uk_site_cat', 'columns' => ['site_id', 'category_id'], 'unique' => true],
            ['name' => 'idx_category', 'columns' => ['category_id']],
        ],
    ],

    // 4. settings 设置表
    'settings' => [
        'comment' => '系统配置表',
        'fields' => [
            'setting_key' => ['type' => 'VARCHAR(100)', 'null' => 'NO', 'key' => 'PRI', 'default' => "''", 'comment' => '配置键名'],
            'setting_value' => ['type' => 'TEXT', 'null' => 'YES', 'default' => 'NULL', 'comment' => '配置值'],
            'updated_at' => ['type' => 'TIMESTAMP', 'null' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'extra' => 'on update CURRENT_TIMESTAMP', 'comment' => '更新时间'],
        ],
        'indexes' => [],
    ],

    // 5. admins 管理员表
    'admins' => [
        'comment' => '管理员账号表',
        'fields' => [
            'id' => ['type' => 'INT', 'null' => 'NO', 'key' => 'PRI', 'extra' => 'auto_increment', 'comment' => '主键自增'],
            'username' => ['type' => 'VARCHAR(50)', 'null' => 'NO', 'key' => 'UNI', 'default' => "''", 'comment' => '用户名'],
            'password_hash' => ['type' => 'VARCHAR(255)', 'null' => 'NO', 'default' => "''", 'comment' => '密码哈希'],
            'email' => ['type' => 'VARCHAR(100)', 'null' => 'YES', 'default' => "''", 'comment' => '邮箱'],
            'status' => ['type' => 'TINYINT', 'null' => 'YES', 'default' => '1', 'comment' => '状态(1=正常,0=禁用)'],
            'created_at' => ['type' => 'TIMESTAMP', 'null' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'comment' => '创建时间'],
            'updated_at' => ['type' => 'TIMESTAMP', 'null' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'extra' => 'on update CURRENT_TIMESTAMP', 'comment' => '更新时间'],
        ],
        'indexes' => [],
    ],

    // 6. site_ratings 评分表
    'site_ratings' => [
        'comment' => '用户评分记录表',
        'fields' => [
            'id' => ['type' => 'INT', 'null' => 'NO', 'key' => 'PRI', 'extra' => 'auto_increment', 'comment' => '主键自增'],
            'site_id' => ['type' => 'INT', 'null' => 'NO', 'default' => '0', 'comment' => '站点ID'],
            'rating' => ['type' => 'TINYINT', 'null' => 'NO', 'default' => '0', 'comment' => '评分1-5'],
            'ip' => ['type' => 'VARCHAR(50)', 'null' => 'YES', 'default' => "''", 'comment' => '评分者IP'],
            'created_at' => ['type' => 'TIMESTAMP', 'null' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'comment' => '评分时间'],
        ],
        'indexes' => [
            ['name' => 'uk_site_ip', 'columns' => ['site_id', 'ip'], 'unique' => true],
            ['name' => 'idx_site', 'columns' => ['site_id']],
        ],
    ],

    // 7. deleted_ids ID回收队列
    'deleted_ids' => [
        'comment' => '已删除站点ID回收队列',
        'fields' => [
            'id' => ['type' => 'INT', 'null' => 'NO', 'key' => 'PRI', 'comment' => '被删除的站点ID'],
            'deleted_at' => ['type' => 'TIMESTAMP', 'null' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'comment' => '删除时间'],
        ],
        'indexes' => [],
    ],

    // 8. site_feedback 站点反馈表
    'site_feedback' => [
        'comment' => '站点问题反馈表',
        'fields' => [
            'id' => ['type' => 'INT', 'null' => 'NO', 'key' => 'PRI', 'extra' => 'auto_increment', 'comment' => '主键自增'],
            'site_id' => ['type' => 'INT', 'null' => 'NO', 'default' => '0', 'comment' => '站点ID'],
            'type' => ['type' => "ENUM('url_change','broken','error','other')", 'null' => 'YES', 'default' => "'other'", 'comment' => '反馈类型'],
            'content' => ['type' => 'TEXT', 'null' => 'NO', 'comment' => '反馈内容'],
            'email' => ['type' => 'VARCHAR(100)', 'null' => 'YES', 'default' => "''", 'comment' => '提交者邮箱'],
            'ip' => ['type' => 'VARCHAR(50)', 'null' => 'YES', 'default' => "''", 'comment' => '提交者IP'],
            'status' => ['type' => "ENUM('pending','resolved','ignored')", 'null' => 'YES', 'default' => "'pending'", 'comment' => '处理状态'],
            'created_at' => ['type' => 'TIMESTAMP', 'null' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'comment' => '提交时间'],
        ],
        'indexes' => [
            ['name' => 'idx_site', 'columns' => ['site_id']],
            ['name' => 'idx_status', 'columns' => ['status']],
        ],
    ],

    // 9. site_daily_stats 站点日统计表
    'site_daily_stats' => [
        'comment' => '站点日统计表(趋势图数据源)',
        'fields' => [
            'id' => ['type' => 'INT', 'null' => 'NO', 'key' => 'PRI', 'extra' => 'auto_increment', 'comment' => '主键自增'],
            'site_id' => ['type' => 'INT', 'null' => 'NO', 'default' => '0', 'comment' => '站点ID'],
            'stat_date' => ['type' => 'DATE', 'null' => 'NO', 'default' => "'1970-01-01'", 'comment' => '统计日期'],
            'views' => ['type' => 'INT', 'null' => 'YES', 'default' => '0', 'comment' => '当天浏览量'],
            'clicks' => ['type' => 'INT', 'null' => 'YES', 'default' => '0', 'comment' => '当天点击量'],
            'created_at' => ['type' => 'TIMESTAMP', 'null' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'comment' => '创建时间'],
            'updated_at' => ['type' => 'TIMESTAMP', 'null' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'extra' => 'on update CURRENT_TIMESTAMP', 'comment' => '更新时间'],
        ],
        'indexes' => [
            ['name' => 'uk_site_date', 'columns' => ['site_id', 'stat_date'], 'unique' => true],
            ['name' => 'idx_site_id', 'columns' => ['site_id']],
            ['name' => 'idx_stat_date', 'columns' => ['stat_date']],
        ],
    ],

    // 10. friendlinks 友情链接表（核心自带功能：后台「友情链接」管理，前台由 friendlink 模块展示）
    'friendlinks' => [
        'comment' => '友情链接表',
        'fields' => [
            'id' => ['type' => 'INT', 'null' => 'NO', 'key' => 'PRI', 'extra' => 'auto_increment', 'comment' => '主键自增'],
            'name' => ['type' => 'VARCHAR(100)', 'null' => 'NO', 'comment' => '友链名称'],
            'url' => ['type' => 'VARCHAR(500)', 'null' => 'NO', 'comment' => '友链链接'],
            'css_class' => ['type' => 'VARCHAR(200)', 'null' => 'YES', 'default' => "''", 'comment' => '自定义CSS类名(填写则输出,不填则不输出)'],
            'icon' => ['type' => 'VARCHAR(500)', 'null' => 'YES', 'default' => "''", 'comment' => '图标URL或Tabler图标类名(填写则显示,不填则不显示)'],
            'sort_order' => ['type' => 'INT', 'null' => 'YES', 'default' => '0', 'comment' => '排序(越小越靠前)'],
            'status' => ['type' => 'TINYINT', 'null' => 'YES', 'default' => '1', 'comment' => '状态(1=显示,0=隐藏)'],
            'created_at' => ['type' => 'TIMESTAMP', 'null' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'comment' => '创建时间'],
        ],
        'indexes' => [
            ['name' => 'idx_status', 'columns' => ['status']],
            ['name' => 'idx_sort', 'columns' => ['sort_order']],
        ],
    ],

    // 11. blacklist 黑名单表（核心安全能力：wormhole / auto-link 等插件直接调用）
    'blacklist' => [
        'comment' => '黑名单表',
        'fields' => [
            'id' => ['type' => 'INT', 'null' => 'NO', 'key' => 'PRI', 'extra' => 'auto_increment', 'comment' => '主键自增'],
            'type' => ['type' => "ENUM('ip','domain')", 'null' => 'NO', 'comment' => '屏蔽类型'],
            'value' => ['type' => 'VARCHAR(200)', 'null' => 'NO', 'comment' => '屏蔽值（IP或域名）'],
            'remark' => ['type' => 'VARCHAR(200)', 'null' => 'YES', 'default' => "''", 'comment' => '备注说明'],
            'created_by' => ['type' => 'INT', 'null' => 'YES', 'default' => '0', 'comment' => '创建者管理员ID'],
            'created_at' => ['type' => 'TIMESTAMP', 'null' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'comment' => '创建时间'],
            'status' => ['type' => 'TINYINT', 'null' => 'YES', 'default' => '1', 'comment' => '状态(1=启用,0=禁用)'],
        ],
        'indexes' => [
            ['name' => 'uk_type_value', 'columns' => ['type', 'value'], 'unique' => true],
            ['name' => 'idx_type', 'columns' => ['type']],
            ['name' => 'idx_status', 'columns' => ['status']],
        ],
    ],

    // 12. modules 模块表（核心模块系统：站长创建后由主题按 ident 调用显示）
    'modules' => [
        'comment' => '模块表',
        'fields' => [
            'id' => ['type' => 'INT', 'null' => 'NO', 'key' => 'PRI', 'extra' => 'auto_increment', 'comment' => '主键自增'],
            'ident' => ['type' => 'VARCHAR(50)', 'null' => 'NO', 'default' => "''", 'comment' => '模块标识（主题调用用，唯一）'],
            'name' => ['type' => 'VARCHAR(100)', 'null' => 'NO', 'default' => "''", 'comment' => '模块标题'],
            'type' => ['type' => 'VARCHAR(30)', 'null' => 'NO', 'default' => "'html'", 'comment' => '模块类型'],
            'config' => ['type' => 'TEXT', 'null' => 'YES', 'default' => 'NULL', 'comment' => '模块配置（JSON）'],
            'sort_order' => ['type' => 'INT', 'null' => 'YES', 'default' => '0', 'comment' => '排序（越小越靠前）'],
            'status' => ['type' => 'TINYINT', 'null' => 'YES', 'default' => '1', 'comment' => '状态(1=启用,0=禁用)'],
            'source' => ['type' => 'VARCHAR(50)', 'null' => 'NO', 'default' => "''", 'comment' => '来源（主题名，空=站长手动创建）'],
            'created_at' => ['type' => 'TIMESTAMP', 'null' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'comment' => '创建时间'],
            'updated_at' => ['type' => 'TIMESTAMP', 'null' => 'NO', 'default' => 'CURRENT_TIMESTAMP', 'extra' => 'on update CURRENT_TIMESTAMP', 'comment' => '更新时间'],
        ],
        'indexes' => [
            ['name' => 'uk_ident', 'columns' => ['ident'], 'unique' => true],
            ['name' => 'idx_status', 'columns' => ['status']],
        ],
    ],
];

// 废弃的表（检测到会删除）
$abandonedTables = ['admin_logs'];

// 「名字里带字面量 {prefix}」的错表 —— 必须删掉。
// 成因：插件代码里直接 Database::execute("CREATE TABLE ... `{prefix}xxx`") 时占位符不会被替换
// （只有 Plugin::ensureSchema / 本升级脚本的 schema 分发才会 str_replace），
// 于是建出一张名字真的叫 `{prefix}xxx` 的表，而真实表仍然不存在 → 插件静默退化。
// 2026-09-19 由站长在库里发现：{prefix}vip_tier、{prefix}level_title。
// 这里按「名字前缀是字面量 {prefix}」把它们清掉（正常表名不可能以 { 开头）。
$literalPrefixTables = ['{prefix}vip_tier', '{prefix}level_title'];

// 插件自建表命名统一：旧名 → 新名（新名 = 前缀 + 插件key + 表名）
// 2026-09-20 起规范为「前缀_插件key[_表名]」，避免不同插件的自建表撞名（如两个插件都想叫 users）。
// multiuser 是唯一有历史包袱的插件：它早期用了通用名，这里一次性改名。
// ⚠️ 只登记「确实存在于线上老库」的旧名；改完代码后旧名应在全项目 grep 为 0 命中。
$pluginTableRenames = [
    'users'       => 'multiuser_users',
    'user_meta'   => 'multiuser_user_meta',
    'points_log'  => 'multiuser_points_log',
    'coin_log'    => 'multiuser_coin_log',
    'checkin'     => 'multiuser_checkin',
    'follow'      => 'multiuser_follow',
    'friend'      => 'multiuser_friend',
    'favorite'    => 'multiuser_favorite',
    'site_claim'  => 'multiuser_site_claim',
    'verify_code' => 'multiuser_verify_code',
    'pay_order'   => 'multiuser_pay_order',
    'vip_tier'    => 'multiuser_vip_tier',
    'level_title' => 'multiuser_level_title',
];

// 废弃的字段（只删除这些已知废弃字段，不删除任何其他字段）
// 修复前版本会删除"不在 expectedSchema 中"的所有字段，这会导致用户自定义插件字段被误删
// 现在改为白名单模式：只有明确声明为废弃的字段才会被删除
// modules.position：模块系统已改为「标识调用制」，位置由主题决定，该字段不再使用
$abandonedFields = [
    'modules' => ['position'],
];

// 期望的根目录文件
$expectedRootFiles = ['config.php', 'index.php', 'go.php', 'ikun_nav.php', 'install.lock', '.gitignore', 'README.md'];

// 期望的根目录子目录
$expectedRootDirs = ['admin', 'api', 'assets', 'core', 'data', 'install', 'plugins', 'templates', 'wormhole', '.git', '.dumate', 'node_modules'];

// 垃圾文件扩展名
$junkExtensions = ['bak', 'tmp', 'swp', 'old', 'orig', 'log'];

// 垃圾系统文件名
$junkFileNames = ['.DS_Store', 'Thumbs.db', 'desktop.ini', 'ehthumbs.db'];

// ========== 核心目录（admin/ 与 core/）旧文件清理 ==========
// 这两个目录是程序自身代码目录，不含站长数据（数据在 data/、插件在 plugins/、主题在 templates/）。
// 程序迭代会不断删改这里的文件，老站升级后残留的旧文件既可能报错，也可能绕过新的权限校验，
// 所以升级时按「预期文件清单」白名单比对，清单之外的**直接删除**（不再只给建议）。
//
// ⚠️ 维护约定：以后在 admin/ 或 core/ 下新增、改名、删除文件时，必须同步更新下面这份清单。
$expectedCoreDirFiles = [
    'admin' => [
        'api_keys.php', 'bootstrap.php', 'captcha.php', 'categories.php', 'featured.php',
        'feedback.php',
        'friendlinks.php', 'index.php', 'login.php', 'logout.php', 'modules.php',
        'plugin.php', 'plugins.php', 'review.php', 'settings.php', 'sites.php',
        'stats.php', 'theme.php', 'themes.php', 'update.php', 'update_api.php',
        'appcenter.php', 'appcenter_api.php',
    ],
    'core' => [
        'ApiKeyModel.php', 'ApiRoutes.php', 'AuthModel.php', 'BlacklistModel.php',
        'CategoryModel.php', 'Database.php', 'FeatureModel.php', 'FriendlinkModel.php',
        'Logger.php', 'ModuleModel.php', 'OpenApi.php', 'Plugin.php', 'Rewrite.php',
        'Route.php', 'Security.php', 'SettingsModel.php', 'SiteModel.php',
        'SitemapModel.php', 'Template.php', 'Theme.php', 'Updater.php',
        'AppCenter.php',
        'bootstrap.php', 'helpers.php',
    ],
];

// 已知废弃的后台文件（会被上面的白名单一并删掉，这里只是留一句「为什么删」的说明）
$deprecatedAdminFiles = [
    'admin/wormhole.php' => '虫洞联盟管理已迁移到 plugins/wormhole/admin.php',
    'admin/blacklist.php' => '黑名单管理已并入「基础设置 → 黑名单」标签页（核心安全能力）',
    'admin/rewrite.php' => '伪静态设置已并入「基础设置 → 伪静态设置」标签页',
    'admin/sitemap.php' => '网站地图已并入「基础设置 → 网站地图」标签页',
];

// 废弃的内置插件目录（功能已并入核心程序自带功能，检测到直接删除整个目录）
$obsoletePlugins = [
    'rewrite' => '伪静态设置已并入核心自带功能（后台 → 基础设置 → 伪静态设置）',
    'sitemap' => '网站地图已并入核心自带功能（后台 → 基础设置 → 网站地图）',
    'friendlink' => '友情链接已并入核心自带功能（后台 → 友情链接，前台由 friendlink 模块展示）',
    'appcenter' => '应用中心已并入核心自带功能（后台 → 应用中心，实现在 core/AppCenter.php + admin/appcenter.php）',
    'submit' => '提交收录已并入核心自带功能（后台 → 基础设置 → 收录设置；配置键由 plugin_submit_* 迁为 enable_submit / submit_* 等核心键）',
];

// ========== 辅助函数：生成建表 SQL ==========
function buildCreateTableSQL(string $tableName, array $schema): string {
    $lines = [];
    $primaryKey = '';

    foreach ($schema['fields'] as $field => $def) {
        $line = "`{$field}` {$def['type']}";

        if ($def['null'] === 'NO') {
            $line .= ' NOT NULL';
        } else {
            $line .= ' NULL';
        }

        if (isset($def['default'])) {
            $default = $def['default'];
            if ($default === 'NULL' || $default === 'CURRENT_TIMESTAMP' || str_starts_with($default, "'")) {
                $line .= " DEFAULT {$default}";
            } elseif ($default !== '' && $default !== 'auto_increment') {
                $line .= " DEFAULT {$default}";
            }
        }

        if (!empty($def['extra']) && $def['extra'] === 'auto_increment') {
            $line .= ' AUTO_INCREMENT';
        }
        if (!empty($def['extra']) && str_contains($def['extra'], 'on update CURRENT_TIMESTAMP')) {
            $line .= ' ON UPDATE CURRENT_TIMESTAMP';
        }

        if (!empty($def['comment'])) {
            $line .= " COMMENT '" . addslashes($def['comment']) . "'";
        }

        $lines[] = $line;

        if (!empty($def['key']) && $def['key'] === 'PRI') {
            $primaryKey = $field;
        }
    }

    if ($primaryKey) {
        $lines[] = "PRIMARY KEY (`{$primaryKey}`)";
    }

    if (!empty($schema['indexes'])) {
        foreach ($schema['indexes'] as $idx) {
            $unique = !empty($idx['unique']) ? 'UNIQUE' : '';
            $cols = implode(',', array_map(function($c) { return "`{$c}`"; }, $idx['columns']));
            $lines[] = "{$unique} KEY `{$idx['name']}` ({$cols})";
        }
    }

    $comment = isset($schema['comment']) ? " COMMENT='" . addslashes($schema['comment']) . "'" : '';

    return "CREATE TABLE IF NOT EXISTS `{$tableName}` (
        " . implode(",\n        ", $lines) . "
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci{$comment};";
}

// ========== 辅助函数：生成添加字段 SQL ==========
function buildAddColumnSQL(string $tableName, string $field, array $def, string $afterField): string {
    $line = "ALTER TABLE `{$tableName}` ADD COLUMN `{$field}` {$def['type']}";

    if ($def['null'] === 'NO') {
        $line .= ' NOT NULL';
    } else {
        $line .= ' NULL';
    }

    if (isset($def['default'])) {
        $default = $def['default'];
        if ($default === 'NULL' || $default === 'CURRENT_TIMESTAMP' || str_starts_with($default, "'")) {
            $line .= " DEFAULT {$default}";
        } elseif ($default !== '' && $default !== 'auto_increment') {
            $line .= " DEFAULT {$default}";
        }
    }

    if (!empty($def['extra']) && $def['extra'] === 'auto_increment') {
        $line .= ' AUTO_INCREMENT';
    }
    if (!empty($def['extra']) && str_contains($def['extra'], 'on update CURRENT_TIMESTAMP')) {
        $line .= ' ON UPDATE CURRENT_TIMESTAMP';
    }

    if (!empty($def['comment'])) {
        $line .= " COMMENT '" . addslashes($def['comment']) . "'";
    }

    if ($afterField) {
        $line .= " AFTER `{$afterField}`";
    } else {
        $line .= " FIRST";
    }

    return $line;
}

// ========== 检测函数：环境检查 ==========
function checkEnvironment(): array {
    $items = [];
    $projectRoot = dirname(__DIR__);

    // 1. config.php
    $configExists = file_exists($projectRoot . '/config.php');
    $items[] = [
        'category' => '环境检查',
        'name' => 'config.php 配置文件',
        'status' => $configExists ? 'ok' : 'error',
        'detail' => $configExists ? '' : '配置文件不存在，系统可能未安装',
    ];

    // 2. install.lock
    $lockExists = file_exists($projectRoot . '/install.lock');
    $items[] = [
        'category' => '环境检查',
        'name' => 'install.lock 安装锁',
        'status' => $lockExists ? 'ok' : 'warning',
        'detail' => $lockExists ? '' : '安装锁不存在（不影响运行，但建议创建以防止重复安装）',
    ];

    // 3. 数据库连接
    try {
        $pdo = Database::getInstance();
        $pdo->query("SELECT 1");
        $items[] = [
            'category' => '环境检查',
            'name' => '数据库连接',
            'status' => 'ok',
            'detail' => '',
        ];
    } catch (Throwable $e) {
        $items[] = [
            'category' => '环境检查',
            'name' => '数据库连接',
            'status' => 'error',
            'detail' => $e->getMessage(),
        ];
    }

    // 4. PHP 版本
    $phpVersion = PHP_VERSION;
    $minVersion = '7.4.0';
    $phpOk = version_compare($phpVersion, $minVersion, '>=');
    $items[] = [
        'category' => '环境检查',
        'name' => 'PHP 版本',
        'status' => $phpOk ? 'ok' : 'error',
        'detail' => $phpOk ? "当前版本 {$phpVersion}" : "当前版本 {$phpVersion}，要求 >= {$minVersion}",
    ];

    return $items;
}

// ========== 检测函数：废弃表清理 ==========
function checkAbandonedTables(array $abandonedTables, string $prefix): array {
    $items = [];

    foreach ($abandonedTables as $table) {
        $fullName = $prefix . $table;
        try {
            $exists = (bool) Database::queryOne(
                "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?",
                [$fullName]
            );
            if ($exists) {
                Database::execute("DROP TABLE IF EXISTS `{$fullName}`");
                $items[] = [
                    'category' => '废弃表清理',
                    'name' => $fullName,
                    'status' => 'fixed',
                    'detail' => '已删除废弃表',
                ];
            } else {
                $items[] = [
                    'category' => '废弃表清理',
                    'name' => $fullName,
                    'status' => 'ok',
                    'detail' => '表不存在，无需清理',
                ];
            }
        } catch (Throwable $e) {
            $items[] = [
                'category' => '废弃表清理',
                'name' => $fullName,
                'status' => 'error',
                'detail' => $e->getMessage(),
            ];
        }
    }

    return $items;
}

// ========== 检测函数：名字里带字面量 {prefix} 的错表清理 ==========
/**
 * 插件代码直接 Database::execute("CREATE TABLE `{prefix}xxx`") 时占位符不会被替换，
 * 会建出一张名字真的以「{prefix}」开头的表（真实表仍然不存在，插件静默退化）。
 * 这些表一定是误建的：正常表名不会以 { 开头。
 */
function checkLiteralPrefixTables(array $tables): array {
    $items = [];
    foreach ($tables as $table) {
        try {
            $exists = (bool) Database::queryOne(
                "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?",
                [$table]
            );
            if ($exists) {
                Database::execute("DROP TABLE IF EXISTS `{$table}`");
                Logger::log('upgrade_tool', "清理误建表（名字含字面量 {prefix}）：{$table}");
                $items[] = [
                    'category' => '误建表清理',
                    'name' => $table,
                    'status' => 'fixed',
                    'detail' => '已删除（建表时 {prefix} 占位符未被替换产生的错表，真实表不受影响）',
                ];
            } else {
                $items[] = [
                    'category' => '误建表清理',
                    'name' => $table,
                    'status' => 'ok',
                    'detail' => '不存在，无需清理',
                ];
            }
        } catch (Throwable $e) {
            $items[] = [
                'category' => '误建表清理',
                'name' => $table,
                'status' => 'error',
                'detail' => $e->getMessage(),
            ];
        }
    }
    return $items;
}

// ========== 检测函数：插件自建表命名统一（前缀_插件key[_表名]） ==========
/**
 * 把插件早期「通用名」的自建表改名为带插件 key 的名字，避免插件之间撞名。
 *
 * 铁律（宁可停下报错，也绝不冒险删数据）：
 *   1. 守卫：只有「旧表存在 && 新表不存在」才动手；新表已存在 → 中止本表、写错误日志、绝不自动 DROP 旧表。
 *   2. 迁移：RENAME TABLE（原子操作，数据 / 索引 / 自增全部保留，秒级完成）。
 *   3. 核对：RENAME 前记旧表行数与自增当前值，RENAME 后逐项比对；**不一致就报错转人工，绝不删旧表**。
 *   4. 幂等：已迁移过的（旧表已不在）自动跳过，可反复跑不报错。
 *   5. 前置：先确认插件代码已是新版，否则**整段跳过** —— 见下面「代码版本守卫」。
 *
 * @param string $prefix 站点表前缀
 * @param array  $renames [旧名(不含前缀) => 新名(不含前缀)]
 */
function migratePluginTables(string $prefix, array $renames): array {
    $items = [];

    // —— 代码版本守卫 ——
    // 风险：本脚本和插件代码是分别上传的文件。若站长只更新了 upgrade_v2.php、插件仍是旧版，
    // 那么插件代码还在按旧名读表 —— 这时把表改名等于把站搞挂（旧名没了，代码找不到表）。
    // 所以先确认插件的 plugin.json 里已经写了新表名；没有就整段跳过，只提示先更新插件。
    // 判据：插件声明的表名里有没有「插件key_」开头的（有 = 已换成新式命名的新版代码）。
    // 旧版 multiuser 声明的是 users / user_meta … 这类通用名，一律不带 multiuser_ 前缀。
    $pluginKey = explode('_', (string)reset($renames))[0] ?? '';
    $jsonFile  = dirname(__DIR__) . '/plugins/' . $pluginKey . '/plugin.json';
    $declared  = [];
    if (is_file($jsonFile)) {
        $info = json_decode((string)file_get_contents($jsonFile), true);
        $declared = is_array($info['tables'] ?? null) ? $info['tables'] : [];
    }
    $codeUpdated = false;
    foreach ($declared as $t) {
        if (strpos((string)$t, $pluginKey . '_') === 0) {
            $codeUpdated = true;
            break;
        }
    }
    if (!$codeUpdated) {
        $items[] = [
            'category' => '插件表命名统一',
            'name'     => '代码版本守卫',
            'status'   => 'warning',
            'detail'   => "插件 {$pluginKey} 的代码还没更新到新版（plugin.json 里没有新表名），已跳过整段迁移。"
                        . '请先把 plugins/' . $pluginKey . ' 整个目录更新到新版，再回来跑一次升级。'
                        . '（否则把表改了名、代码却还按旧名读，前台会直接报错）',
        ];
        return $items;
    }

    $tableExists = function (string $full): bool {
        return (bool) Database::queryOne(
            "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?",
            [$full]
        );
    };
    /** 自增当前值；表无自增列时返回 null */
    $autoInc = function (string $full): ?int {
        $row = Database::queryOne(
            "SELECT AUTO_INCREMENT AS ai FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?",
            [$full]
        );
        return ($row && $row['ai'] !== null) ? (int)$row['ai'] : null;
    };

    foreach ($renames as $old => $new) {
        $oldFull = $prefix . $old;
        $newFull = $prefix . $new;
        try {
            if (!$tableExists($oldFull)) {
                // 旧表不在：全新安装，或本次/往次已迁移过 —— 都属于正常
                $items[] = [
                    'category' => '插件表命名统一',
                    'name'     => $oldFull,
                    'status'   => 'ok',
                    'detail'   => '旧表不存在（全新安装或已迁移过），跳过',
                ];
                continue;
            }

            if ($tableExists($newFull)) {
                // 新旧同时在：说明上次执行到一半，或有人在改名后手工建了旧表。
                // 这种情况无法判断哪边是权威数据 —— 停手报警，交人工。
                Logger::log('upgrade_error', "插件表命名统一中止：{$oldFull} 与 {$newFull} 同时存在，请人工核对后再处理（脚本绝不自动删表）");
                $items[] = [
                    'category' => '插件表命名统一',
                    'name'     => $oldFull,
                    'status'   => 'error',
                    'detail'   => "新旧表同时存在（{$oldFull} / {$newFull}），已中止本表迁移，请人工核对（不会自动删任何表）",
                ];
                continue;
            }

            // —— 迁移前基线 ——
            $oldCount = (int) Database::scalar("SELECT COUNT(*) FROM `{$oldFull}`");
            $oldAi    = $autoInc($oldFull);

            Database::execute("RENAME TABLE `{$oldFull}` TO `{$newFull}`");

            // —— 迁移后严格核对（RENAME 是原子的，理论上必然一致；不一致说明环境异常，立即转人工）——
            $newCount = (int) Database::scalar("SELECT COUNT(*) FROM `{$newFull}`");
            $newAi    = $autoInc($newFull);

            if ($newCount !== $oldCount) {
                Logger::log('upgrade_error', "插件表命名统一核对失败：{$oldFull} → {$newFull} 行数 {$oldCount} ≠ {$newCount}，请从备份恢复");
                $items[] = [
                    'category' => '插件表命名统一',
                    'name'     => $oldFull,
                    'status'   => 'error',
                    'detail'   => "已改名为 {$newFull}，但行数核对失败（旧 {$oldCount} / 新 {$newCount}），请立即从备份核对",
                ];
                continue;
            }
            if ($oldAi !== null && $newAi !== null && $oldAi !== $newAi) {
                Logger::log('upgrade_error', "插件表命名统一核对失败：{$oldFull} → {$newFull} 自增值 {$oldAi} ≠ {$newAi}");
                $items[] = [
                    'category' => '插件表命名统一',
                    'name'     => $oldFull,
                    'status'   => 'error',
                    'detail'   => "已改名为 {$newFull}，但自增当前值核对失败（旧 {$oldAi} / 新 {$newAi}），请立即从备份核对",
                ];
                continue;
            }

            Logger::log('upgrade_tool', "插件表命名统一：{$oldFull} → {$newFull}（{$newCount} 行，核对一致）");
            $items[] = [
                'category' => '插件表命名统一',
                'name'     => $oldFull,
                'status'   => 'fixed',
                'detail'   => "已改名为 {$newFull}（{$newCount} 行，行数与自增核对一致）",
            ];
        } catch (Throwable $e) {
            Logger::log('upgrade_error', "插件表命名统一异常：{$oldFull} → {$newFull}，" . $e->getMessage());
            $items[] = [
                'category' => '插件表命名统一',
                'name'     => $oldFull,
                'status'   => 'error',
                'detail'   => '迁移异常：' . $e->getMessage(),
            ];
        }
    }

    // 总体校验：旧名在库里应 0 残留
    $leftover = [];
    foreach (array_keys($renames) as $old) {
        if ($tableExists($prefix . $old)) {
            $leftover[] = $prefix . $old;
        }
    }
    $items[] = [
        'category' => '插件表命名统一',
        'name'     => '旧名残留总检',
        'status'   => $leftover ? 'error' : 'ok',
        'detail'   => $leftover
            ? '仍有旧名表残留：' . implode('、', $leftover) . '（请人工处理，脚本不会自动删除）'
            : '13 张旧名表在库中 0 残留',
    ];

    return $items;
}

// ========== 检测函数：表备注同步（表注释只在建表时写入，老站要自动补齐） ==========
/**
 * 表的 COMMENT 只在 CREATE TABLE 时写进库；表已经存在时 CREATE IF NOT EXISTS 直接跳过，
 * 所以历史站点里早期建的几张表一直没有备注 —— 用 Navicat 之类的工具打开会看到「备注」列一片空白。
 * 这里比对库里实际的 TABLE_COMMENT 与期望值，不一致就 ALTER TABLE ... COMMENT 补上。
 *
 * @param string $prefix 站点表前缀
 * @param array  $expect [表名(不含前缀) => 期望备注]
 */
function syncTableComments(string $prefix, array $expect): array {
    $items = [];
    foreach ($expect as $table => $want) {
        $want = trim((string)$want);
        if ($want === '') {
            continue;
        }
        $full = $prefix . $table;
        try {
            $row = Database::queryOne(
                "SELECT TABLE_COMMENT AS c FROM information_schema.TABLES WHERE table_schema = DATABASE() AND table_name = ?",
                [$full]
            );
            if (!$row) {
                continue; // 表还没建：建表语句里本来就带 COMMENT，不用管
            }
            $have = (string)$row['c'];
            if ($have === $want) {
                continue;
            }
            Database::execute("ALTER TABLE `{$full}` COMMENT = '" . addslashes($want) . "'");
            $items[] = [
                'category' => '表备注同步',
                'name'     => $full,
                'status'   => 'fixed',
                'detail'   => $have === '' ? "已补上表备注：{$want}" : "备注已更新：{$have} → {$want}",
            ];
        } catch (Throwable $e) {
            $items[] = [
                'category' => '表备注同步',
                'name'     => $full,
                'status'   => 'error',
                'detail'   => '同步失败：' . $e->getMessage(),
            ];
        }
    }
    return $items;
}

/**
 * 汇总「期望的表备注」：
 *   - 核心表：取 $expectedSchema 里每个表的 comment 段
 *   - 插件自建表：从各启用插件 schema.php 的 CREATE SQL 里取表级 COMMENT='...'
 *     （字段级写法是 COMMENT '...' 不带等号，所以用 COMMENT= 能精确定位到表级那一个）
 */
function collectExpectedTableComments(array $expectedSchema): array {
    $out = [];
    foreach ($expectedSchema as $t => $def) {
        $c = trim((string)($def['comment'] ?? ''));
        if ($c !== '') {
            $out[$t] = $c;
        }
    }
    foreach (Plugin::getEnabledPlugins() as $name => $info) {
        try {
            $schema = Plugin::loadSchema($name);
        } catch (Throwable $e) {
            continue;
        }
        foreach (($schema['tables'] ?? []) as $tbl => $sql) {
            if (isset($out[$tbl])) {
                continue; // 核心表已定义，插件不覆盖
            }
            if (preg_match("/COMMENT\s*=\s*'((?:[^']|'')*)'/", (string)$sql, $m)) {
                $out[$tbl] = str_replace("''", "'", $m[1]);
            }
        }
    }
    return $out;
}

// ========== 检测函数：应用中心配置迁移（plugin_appcenter_* → appcenter_*） ==========
/**
 * 应用中心自 v1.9 起并入核心自带功能，配置键从 `plugin_appcenter_*` 改为 `appcenter_*`。
 * 必须**在「多余配置清理」之前**执行：那份清理会把 plugins/appcenter 目录已不存在的
 * `plugin_appcenter_*` 当成孤儿配置直接删掉，先迁移才不会丢站长配好的服务器地址。
 */
function checkAppcenterConfigMigration(): array {
    $cat = '应用中心配置迁移';
    $keys = ['preset', 'custom_url', 'server_url', 'auto_enable', 'tls_loose', 'download_hosts'];
    try {
        $settings = new SettingsModel();
        $moved = [];
        $already = 0;
        foreach ($keys as $k) {
            $newKey = 'appcenter_' . $k;
            $oldKey = 'plugin_appcenter_' . $k;
            if ($settings->get($newKey, null) !== null) {
                $already++;
                continue;   // 新键已有值（已迁移过，或站长在新版里改过）→ 不覆盖
            }
            $old = $settings->get($oldKey, null);
            if ($old === null) {
                continue;
            }
            $settings->set($newKey, (string)$old);
            $moved[] = $k;
        }
        if (empty($moved)) {
            return [[
                'category' => $cat,
                'name'     => 'appcenter_*',
                'status'   => 'ok',
                'detail'   => $already > 0 ? "配置已是新键（{$already} 项）" : '无旧配置需要迁移',
            ]];
        }
        return [[
            'category' => $cat,
            'name'     => 'appcenter_*',
            'status'   => 'fixed',
            'detail'   => '已从 plugin_appcenter_* 迁移配置：' . implode(', ', $moved)
                        . '（旧键随后由「多余配置清理」删除）',
        ]];
    } catch (Throwable $e) {
        return [[
            'category' => $cat,
            'name'     => 'appcenter_*',
            'status'   => 'error',
            'detail'   => '迁移失败：' . $e->getMessage() . '（可手工把 plugin_appcenter_server_url 等改名为 appcenter_*）',
        ]];
    }
}

// ========== 检测函数：收录配置迁移（plugin_submit_* → 核心键） ==========
/**
 * 「提交收录」2026-09-20 由 plugins/submit 插件升级为**核心自带功能**
 * （前台入口/提交页/API 端点改由核心提供，后台管理搬到「基础设置 → 收录设置」）。
 * 插件目录下架后，它的 9 条 plugin_submit_* 会被 checkOrphanSettings() 当孤儿配置删掉，
 * 所以这一步必须**跑在「多余配置清理」之前**（与 checkAppcenterConfigMigration 同理）。
 *
 * 键名变化（旧插件键 → 核心键）：
 *   plugin_submit_enable_submit     → enable_submit            （后台收录设置）
 *   plugin_submit_need_review       → need_review
 *   plugin_submit_show_weight       → show_weight
 *   plugin_submit_default_category  → submit_default_category
 *   plugin_submit_require_category  → submit_require_category
 *   plugin_submit_category_ids      → submit_category_ids
 *   plugin_submit_rate_limit        → submit_rate_limit
 *   plugin_submit_tdk_rate_limit    → submit_tdk_rate_limit
 *   plugin_submit_rules             → submit_rules
 * 另外顺带把更早期的两个无前缀遗留键 rate_limit_submit / rate_limit_tdk 一并归位。
 *
 * 判定用**直接查库**而不是 SettingsModel::get()：核心键在 SettingsModel::$defaults 里
 * 有默认值，用 get() 判断「新键是否已有值」永远为真，会把插件值挡在外面。
 * 插件键存在则以插件值为准（插件启用期间它才是真正的生效来源），迁移后删除旧键。
 *
 * @return array 检测结果项列表
 */
function checkSubmitConfigMigration(): array {
    $cat = '收录配置迁移';
    try {
        $settingsTbl = Database::table('settings');

        // 旧键 => 核心键
        $map = [
            'plugin_submit_enable_submit'    => 'enable_submit',
            'plugin_submit_need_review'      => 'need_review',
            'plugin_submit_show_weight'      => 'show_weight',
            'plugin_submit_default_category' => 'submit_default_category',
            'plugin_submit_require_category' => 'submit_require_category',
            'plugin_submit_category_ids'     => 'submit_category_ids',
            'plugin_submit_rate_limit'       => 'submit_rate_limit',
            'plugin_submit_tdk_rate_limit'   => 'submit_tdk_rate_limit',
            'plugin_submit_rules'            => 'submit_rules',
            // 更早期的无前缀遗留键（核心自身从未写入过，仅作兜底）
            'rate_limit_submit'              => 'submit_rate_limit',
            'rate_limit_tdk'                 => 'submit_tdk_rate_limit',
        ];

        $moved  = [];
        $kept   = 0;
        foreach ($map as $oldKey => $newKey) {
            $oldRow = Database::queryOne("SELECT setting_value FROM {$settingsTbl} WHERE setting_key = ?", [$oldKey]);
            if (!$oldRow) {
                continue; // 旧键不存在（站点从没启用过该插件）
            }
            $oldValue = (string)($oldRow['setting_value'] ?? '');

            $newRow = Database::queryOne("SELECT setting_value FROM {$settingsTbl} WHERE setting_key = ?", [$newKey]);
            if ($newRow && (string)($newRow['setting_value'] ?? '') === $oldValue) {
                // 两边一致：直接删旧键即可
                $kept++;
            } else {
                // 插件值是插件启用期间的生效值，优先写回核心键
                Database::execute(
                    "INSERT INTO {$settingsTbl} (setting_key, setting_value) VALUES (?, ?)
                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
                    [$newKey, $oldValue]
                );
                $moved[] = "{$oldKey} → {$newKey}";
            }
            Database::execute("DELETE FROM {$settingsTbl} WHERE setting_key = ?", [$oldKey]);
        }

        if (class_exists('SettingsModel')) {
            SettingsModel::clearCache();
        }

        if (empty($moved)) {
            return [[
                'category' => $cat,
                'name'     => 'submit_*',
                'status'   => 'ok',
                'detail'   => $kept > 0
                    ? "收录配置已是核心键（{$kept} 项与旧插件键一致，旧键已清除）"
                    : '未发现 submit 插件遗留配置，无需迁移',
            ]];
        }

        if (class_exists('Logger')) {
            Logger::log('upgrade_tool', '收录配置迁移：' . implode('；', $moved));
        }
        return [[
            'category' => $cat,
            'name'     => 'submit_*',
            'status'   => 'fixed',
            'detail'   => '已从 submit 插件迁移 ' . count($moved) . ' 项收录配置到核心键：' . implode('；', $moved)
                        . '（5118 API Key 位置不变，现归属「收录设置」）',
        ]];
    } catch (Throwable $e) {
        return [[
            'category' => $cat,
            'name'     => 'submit_*',
            'status'   => 'error',
            'detail'   => '迁移失败：' . $e->getMessage()
                        . '（可手工把 plugin_submit_rules 改名为 submit_rules、plugin_submit_enable_submit 改名为 enable_submit）',
        ]];
    }
}

// ========== 检测函数：日志目录属主/权限 ==========
/**
 * data/logs/YYYYMMDD 的属主必须是 web 用户（如 www）。
 * 计划任务（crontab / 宝塔计划任务）常以 root 运行，先建出 root:root 0755 的当天目录后，
 * 白天 PHP-FPM（www）就写不进去 —— 当天日志**静默丢失**，而且不看权限根本发现不了。
 *
 * 处理策略：能改就改（以 root 跑升级脚本时 chown 生效），改不了就给出一条可直接复制的命令。
 * 另外 core/Logger.php 也有自愈逻辑：任何进程（含 root 计划任务）写日志时都会把属主对齐给 web 用户；
 * plugins/wormhole/cron_check.php 在 CLI 下还会调用 Logger::repairLogPermissions() 顺手修复历史目录。
 */
function checkLogPermissions(): array {
    $base = dirname(__DIR__) . '/data/logs';
    $cat  = '日志权限';
    if (!is_dir($base)) {
        return [[
            'category' => $cat,
            'name'     => 'data/logs',
            'status'   => 'ok',
            'detail'   => '还没有日志目录（尚未产生日志），无需处理',
        ]];
    }
    // 基准属主 = data 目录的属主（正常就是 web 用户）
    $dataDir = dirname($base);
    $refPath = is_dir($dataDir) ? $dataDir : $base;
    $uid = @fileowner($refPath);
    $gid = @filegroup($refPath);
    $refName = _logOwnerName($refPath);
    // data/ 或 data/logs 若是 root 建的，$refName 会算成 root —— 那给出的修复命令就变成
    // "chown -R root:root"，反而更糟。这时改用 Logger 的推断结果（它会按常见 web 用户名兜底）。
    if ($uid !== false && (int)$uid <= 0
        && class_exists('Logger') && method_exists('Logger', 'logPermissionReport')) {
        $rep = Logger::logPermissionReport();
        if (!empty($rep['target_user'])) {
            $refName = $rep['target_user'];
            $uid     = (int)$rep['target_uid'];
        }
    }
    if ($uid === false) {
        return [[
            'category' => $cat,
            'name'     => 'data/logs',
            'status'   => 'warning',
            'detail'   => '无法读取 data 目录属主，请手工确认 data/logs 可被 PHP 运行用户写入',
        ]];
    }

    $dirs = (array)glob($base . '/*', GLOB_ONLYDIR);
    $bad = [];
    $fixedCount = 0;
    foreach ($dirs as $dir) {
        $changed = false;
        $g = ($gid === false ? 0 : (int)$gid);
        if (@fileowner($dir) !== $uid) {
            if (@chown($dir, $uid)) $changed = true;
            if ($g > 0 && @chgrp($dir, $g)) $changed = true;
        }
        @chmod($dir, 0755);
        $fOwner = @fileowner($dir);
        if ($fOwner !== $uid) {
            $bad[] = basename($dir) . '（属主 ' . _logOwnerName($dir) . '）';
        } elseif ($changed) {
            $fixedCount++;
        }
        // 目录里的日志文件也要能被 web 用户追加
        foreach ((array)glob($dir . '/*') as $f) {
            if (@fileowner($f) !== $uid) {
                @chown($f, $uid);
                if ($g > 0) @chgrp($f, $g);
            }
            @chmod($f, 0644);
        }
    }

    if ($bad) {
        $path = rtrim(str_replace('\\', '/', dirname(dirname($base))), '/');
        return [[
            'category' => $cat,
            'name'     => 'data/logs',
            'status'   => 'warning',
            'detail'   => implode('、', array_slice($bad, 0, 5)) . ' 的属主不是 web 用户（应为 ' . $refName . '），'
                        . '当前升级脚本也没有权限修改。请在服务器以 root 执行：'
                        . 'chown -R ' . $refName . ':' . $refName . ' ' . $path . '/data/logs'
                        . ' && chmod -R 755 ' . $path . '/data/logs'
                        . '；同时建议把计划任务的执行用户改为 ' . $refName . '（宝塔：计划任务 → 编辑 → 执行用户）。',
        ]];
    }

    return [[
        'category' => $cat,
        'name'     => 'data/logs',
        'status'   => $fixedCount > 0 ? 'fixed' : 'ok',
        'detail'   => $fixedCount > 0
            ? "已把 {$fixedCount} 个日期目录的属主改回 {$refName}"
            : '日志目录属主与权限正常（' . count($dirs) . ' 个日期目录）',
    ]];
}

/** 取属主名（供日志权限检测的提示文案用） */
function _logOwnerName(string $path): string {
    $uid = @fileowner($path);
    if ($uid === false) {
        return '未知';
    }
    if (function_exists('posix_getpwuid')) {
        $pw = posix_getpwuid($uid);
        if (is_array($pw) && isset($pw['name'])) {
            return (string)$pw['name'];
        }
    }
    return '#' . $uid;
}

// ========== 检测函数：废弃插件目录清理 ==========
/**
 * 递归删除目录（含所有文件与子目录）
 * @return bool 全部删除成功返回 true
 */
function deleteDirectoryRecursive(string $dir): bool {
    if (!is_dir($dir)) {
        return true;
    }
    $ok = true;
    try {
        foreach (new DirectoryIterator($dir) as $item) {
            if ($item->isDot()) continue;
            $path = $item->getPathname();
            if ($item->isDir()) {
                if (!deleteDirectoryRecursive($path)) {
                    $ok = false;
                }
            } else {
                if (!@unlink($path)) {
                    $ok = false;
                }
            }
        }
    } catch (Throwable $e) {
        return false;
    }
    if (!@rmdir($dir)) {
        $ok = false;
    }
    return $ok;
}

/**
 * 清理已并入核心的废弃插件目录（功能已内置，插件目录整体删除）
 * 说明：删除后剩余配置项（如 plugin_rewrite_enabled）会由
 *       checkOrphanSettings() 作为孤儿配置自动清理。
 * @param array $obsoletePlugins [插件名 => 原因说明]
 * @return array 检测结果项列表
 */
/**
 * 默认模块补齐（核心模块系统）
 * 程序自带「导航栏」「友情链接」两个默认模块，安装脚本会写入；
 * 老站升级时在这里补齐（按 ident 幂等判断，已存在则跳过，不会覆盖站长改过的配置）。
 */
function checkDefaultModules(): array {
    $items = [];
    try {
        if (!class_exists('ModuleModel')) {
            require_once dirname(__DIR__) . '/core/ModuleModel.php';
        }
        $added = (new ModuleModel())->ensureDefaultModules();
        if ($added > 0) {
            $items[] = [
                'category' => '核心模块系统',
                'name' => '默认模块补齐',
                'status' => 'fixed',
                'detail' => "已补齐 {$added} 个默认模块（导航栏 / 友情链接，主题用 module('main_nav')、module('friend_links') 调用）",
            ];
            if (class_exists('Logger')) {
                Logger::log('upgrade_tool', "默认模块补齐：新增 {$added} 个");
            }
        } else {
            $items[] = [
                'category' => '核心模块系统',
                'name' => '默认模块补齐',
                'status' => 'ok',
                'detail' => '默认模块（main_nav / friend_links）均已存在，无需处理',
            ];
        }
    } catch (Throwable $e) {
        $items[] = [
            'category' => '核心模块系统',
            'name' => '默认模块补齐',
            'status' => 'warning',
            'detail' => '跳过：' . $e->getMessage(),
        ];
    }
    return $items;
}

function checkObsoletePlugins(array $obsoletePlugins): array {
    $items = [];
    $pluginsDir = dirname(__DIR__) . '/plugins';
    $changed = false;

    foreach ($obsoletePlugins as $name => $reason) {
        $dir = $pluginsDir . '/' . $name;

        if (!is_dir($dir)) {
            $items[] = [
                'category' => '废弃插件清理',
                'name' => 'plugins/' . $name,
                'status' => 'ok',
                'detail' => '插件目录不存在，无需清理',
            ];
            continue;
        }

        $removed = deleteDirectoryRecursive($dir);
        if ($removed) {
            $changed = true;
            $items[] = [
                'category' => '废弃插件清理',
                'name' => 'plugins/' . $name,
                'status' => 'fixed',
                'detail' => $reason . '，插件目录已删除',
            ];
            if (class_exists('Logger')) {
                Logger::log('upgrade_tool', "废弃插件清理：已删除 plugins/{$name}（{$reason}）");
            }
        } else {
            $items[] = [
                'category' => '废弃插件清理',
                'name' => 'plugins/' . $name,
                'status' => 'error',
                'detail' => $reason . '，目录删除失败（请检查文件权限后重试）',
            ];
        }
    }

    // 目录已变动：清空插件扫描缓存，确保后续孤儿配置清理基于最新插件列表
    if ($changed && class_exists('Plugin')) {
        Plugin::clearCache();
    }

    return $items;
}

// ========== 检测函数：核心目录（admin/ 与 core/）旧文件清理 ==========
/**
 * 清理核心目录里「已被新版程序移除」的旧文件
 *
 * 逻辑：拿 $expectedCoreDirFiles 白名单比对目录实际内容，
 *       清单之外的文件/子目录**直接删除**（不是提示）。
 *       旧文件留着没有意义：可能报错、可能是已被废弃的入口、可能绕过新权限校验。
 *       例外：以 . 开头的隐藏文件（.htaccess / .user.ini 等）属服务器配置，一律保留。
 *
 * ⚠️ 白名单必须与实际目录保持一致，改完 admin/ 或 core/ 跑一下
 *    .workbuddy/tools/core_files_check.py，它会报出不一致。
 *
 * @param array $expectedFiles   [目录名 => 允许存在的文件名数组]
 * @param array $deprecatedFiles [相对路径 => 原因说明]，用于给已知废弃文件一句人话交代
 * @return array 检测结果项列表
 */
function checkCoreDirFiles(array $expectedFiles, array $deprecatedFiles = []): array {
    $items = [];
    $projectRoot = dirname(__DIR__);

    foreach ($expectedFiles as $dirName => $allowed) {
        $dir = $projectRoot . '/' . $dirName;

        if (!is_dir($dir)) {
            $items[] = [
                'category' => '核心目录清理',
                'name' => $dirName . '/',
                'status' => 'warning',
                'detail' => '目录不存在，跳过',
            ];
            continue;
        }

        $allowedMap = array_flip(array_map('strtolower', (array)$allowed));
        $removed = [];
        $failed  = [];
        $hiddenKept = [];

        try {
            foreach (new DirectoryIterator($dir) as $entry) {
                if ($entry->isDot()) {
                    continue;
                }
                $name = $entry->getBasename();

                // 隐藏文件（.htaccess / .user.ini / .git 等）属服务器配置，一律不动
                if ($name !== '' && $name[0] === '.') {
                    $hiddenKept[] = $name;
                    continue;
                }

                // 子目录：这两个目录下不应存在子目录，整体删除
                if ($entry->isDir()) {
                    if (deleteDirectoryRecursive($entry->getPathname())) {
                        $removed[] = $name . '/';
                    } else {
                        $failed[] = $name . '/';
                    }
                    continue;
                }

                // 白名单内：保留
                if (isset($allowedMap[strtolower($name)])) {
                    continue;
                }

                // 白名单外：直接删除
                if (@unlink($entry->getPathname())) {
                    $removed[] = $name;
                } else {
                    $failed[] = $name;
                }
            }
        } catch (Throwable $e) {
            $items[] = [
                'category' => '核心目录清理',
                'name' => $dirName . '/',
                'status' => 'error',
                'detail' => '扫描失败：' . $e->getMessage(),
            ];
            continue;
        }

        // 隐藏文件保留说明
        $hiddenNote = '';
        if (!empty($hiddenKept)) {
            $hiddenNote = '（保留隐藏配置文件：' . implode(', ', array_slice($hiddenKept, 0, 4))
                . (count($hiddenKept) > 4 ? ' 等' : '') . '）';
        }

        if (empty($removed) && empty($failed)) {
            $items[] = [
                'category' => '核心目录清理',
                'name' => $dirName . '/',
                'status' => 'ok',
                'detail' => '目录干净，无残留旧文件' . $hiddenNote,
            ];
            continue;
        }

        if (!empty($removed)) {
            $detail = '已删除 ' . count($removed) . ' 个旧文件：' . implode(', ', array_slice($removed, 0, 8));
            if (count($removed) > 8) {
                $detail .= ' 等';
            }
            $detail .= $hiddenNote;

            // 已知废弃文件附一句原因，让站长知道为什么被删
            $knownReasons = [];
            foreach ($removed as $one) {
                $base = rtrim($one, '/');
                $key  = $dirName . '/' . $base;
                if (isset($deprecatedFiles[$key])) {
                    $knownReasons[] = $base . '（' . $deprecatedFiles[$key] . '）';
                }
            }
            if (!empty($knownReasons)) {
                $detail .= '；其中已知废弃项：' . implode('；', $knownReasons);
            }

            $items[] = [
                'category' => '核心目录清理',
                'name' => $dirName . '/',
                'status' => 'fixed',
                'detail' => $detail,
            ];

            if (class_exists('Logger')) {
                Logger::log('upgrade_tool', "核心目录清理：{$dirName}/ 已删除 " . count($removed) . ' 个旧文件 → ' . implode(', ', $removed));
            }
        }

        if (!empty($failed)) {
            $items[] = [
                'category' => '核心目录清理',
                'name' => $dirName . '/',
                'status' => 'error',
                'detail' => '以下文件删除失败（请检查文件权限后手动删除）：' . implode(', ', array_slice($failed, 0, 8)),
            ];
        }
    }

    // 兜底核对：已知废弃文件若还在（说明上面删除失败），明确指出
    foreach ($deprecatedFiles as $rel => $reason) {
        if (!file_exists($projectRoot . '/' . $rel)) {
            continue;
        }
        $items[] = [
            'category' => '核心目录清理',
            'name' => $rel,
            'status' => 'error',
            'detail' => $reason . '；该文件仍存在，自动删除失败，请手动删除',
        ];
    }

    return $items;
}

// ========== 检测函数：核心表结构检测 ==========
function checkCoreTables(array $expectedSchema, string $prefix, array $abandonedFields): array {
    $items = [];

    foreach ($expectedSchema as $table => $schema) {
        $fullName = $prefix . $table;
        $addedFields = [];
        $droppedFields = [];
        $fixedIndexes = [];
        $errors = [];

        try {
            // 检查表是否存在
            $tableExists = (bool) Database::queryOne(
                "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?",
                [$fullName]
            );

            if (!$tableExists) {
                // 创建新表
                $sql = buildCreateTableSQL($fullName, $schema);
                Database::execute($sql);
                $items[] = [
                    'category' => '核心表检测',
                    'name' => $fullName . ' (' . ($schema['comment'] ?? $table) . ')',
                    'status' => 'fixed',
                    'detail' => '表不存在，已自动创建',
                ];
                continue;
            }

            // 表存在，获取当前字段
            $currentFields = [];
            $rows = Database::query(
                "SELECT COLUMN_NAME, DATA_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA, COLUMN_COMMENT
                 FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = ?
                 ORDER BY ORDINAL_POSITION",
                [$fullName]
            );
            foreach ($rows as $row) {
                $currentFields[$row['COLUMN_NAME']] = [
                    'type' => strtoupper($row['DATA_TYPE']),
                    'null' => $row['IS_NULLABLE'],
                    'default' => $row['COLUMN_DEFAULT'] ?? 'NULL',
                    'extra' => strtoupper($row['EXTRA'] ?? ''),
                    'comment' => $row['COLUMN_COMMENT'] ?? '',
                ];
            }

            $expectedFields = $schema['fields'];

            // 添加缺失字段
            $prevField = '';
            foreach ($expectedFields as $field => $def) {
                if (!isset($currentFields[$field])) {
                    try {
                        $sql = buildAddColumnSQL($fullName, $field, $def, $prevField);
                        Database::execute($sql);
                        $addedFields[] = $field;
                    } catch (Throwable $e) {
                        $errors[] = "添加字段 {$field} 失败: " . $e->getMessage();
                    }
                }
                $prevField = $field;
            }

            // 删除废弃字段（白名单模式：只删除明确声明为废弃的字段，不删除任何不在预期列表中的其他字段）
            foreach ($currentFields as $field => $def) {
                if (isset($expectedFields[$field])) {
                    continue; // 核心字段，保留
                }
                if (isset($abandonedFields[$table]) && in_array($field, $abandonedFields[$table])) {
                    try {
                        Database::execute("ALTER TABLE `{$fullName}` DROP COLUMN `{$field}`");
                        $droppedFields[] = $field;
                    } catch (Throwable $e) {
                        $errors[] = "删除废弃字段 {$field} 失败: " . $e->getMessage();
                    }
                }
                // 其他字段不删除（包括用户自定义插件字段、第三方插件字段）
            }

            // 修复索引
            if (!empty($schema['indexes'])) {
                $currentIndexes = [];
                $idxRows = Database::query(
                    "SELECT INDEX_NAME, COLUMN_NAME, NON_UNIQUE
                     FROM information_schema.statistics
                     WHERE table_schema = DATABASE() AND table_name = ?
                     AND INDEX_NAME != 'PRIMARY'",
                    [$fullName]
                );
                foreach ($idxRows as $row) {
                    $currentIndexes[$row['INDEX_NAME']]['columns'][] = $row['COLUMN_NAME'];
                    $currentIndexes[$row['INDEX_NAME']]['unique'] = ($row['NON_UNIQUE'] == 0);
                }

                foreach ($schema['indexes'] as $idx) {
                    $idxName = $idx['name'];
                    $expectedCols = implode(',', $idx['columns']);
                    $currentCols = isset($currentIndexes[$idxName]) ? implode(',', $currentIndexes[$idxName]['columns']) : '';

                    if (!isset($currentIndexes[$idxName]) || $expectedCols !== $currentCols) {
                        if (isset($currentIndexes[$idxName])) {
                            try {
                                Database::execute("ALTER TABLE `{$fullName}` DROP INDEX `{$idxName}`");
                            } catch (Throwable $e) {
                                // ignore
                            }
                        }
                        $unique = !empty($idx['unique']) ? 'UNIQUE' : '';
                        $cols = implode(',', array_map(function($c) { return "`{$c}`"; }, $idx['columns']));
                        try {
                            Database::execute("ALTER TABLE `{$fullName}` ADD {$unique} INDEX `{$idxName}` ({$cols})");
                            $fixedIndexes[] = $idxName;
                        } catch (Throwable $e) {
                            $errors[] = "修复索引 {$idxName} 失败: " . $e->getMessage();
                        }
                    }
                }
            }

            // 综合结果
            if (!empty($errors)) {
                $detail = implode('；', $errors);
                if (!empty($addedFields)) $detail .= '；添加字段: ' . implode(', ', $addedFields);
                if (!empty($droppedFields)) $detail .= '；删除字段: ' . implode(', ', $droppedFields);
                if (!empty($fixedIndexes)) $detail .= '；修复索引: ' . implode(', ', $fixedIndexes);
                $items[] = [
                    'category' => '核心表检测',
                    'name' => $fullName . ' (' . ($schema['comment'] ?? $table) . ')',
                    'status' => 'error',
                    'detail' => $detail,
                ];
            } elseif (!empty($addedFields) || !empty($droppedFields) || !empty($fixedIndexes)) {
                $details = [];
                if (!empty($addedFields)) $details[] = '添加字段: ' . implode(', ', $addedFields);
                if (!empty($droppedFields)) $details[] = '删除字段: ' . implode(', ', $droppedFields);
                if (!empty($fixedIndexes)) $details[] = '修复索引: ' . implode(', ', $fixedIndexes);
                $items[] = [
                    'category' => '核心表检测',
                    'name' => $fullName . ' (' . ($schema['comment'] ?? $table) . ')',
                    'status' => 'fixed',
                    'detail' => implode('；', $details),
                ];
            } else {
                $items[] = [
                    'category' => '核心表检测',
                    'name' => $fullName . ' (' . ($schema['comment'] ?? $table) . ')',
                    'status' => 'ok',
                    'detail' => '',
                ];
            }

        } catch (Throwable $e) {
            $items[] = [
                'category' => '核心表检测',
                'name' => $fullName . ' (' . ($schema['comment'] ?? $table) . ')',
                'status' => 'error',
                'detail' => $e->getMessage(),
            ];
        }
    }

    return $items;
}

// ========== 检测函数：已启用插件表检测 ==========
function checkPluginTables(): array {
    $items = [];

    if (!class_exists('Plugin')) {
        $items[] = [
            'category' => '插件表检测',
            'name' => '插件系统',
            'status' => 'error',
            'detail' => 'Plugin 类不存在',
        ];
        return $items;
    }

    $enabledPlugins = Plugin::getEnabledPlugins();

    if (empty($enabledPlugins)) {
        $items[] = [
            'category' => '插件表检测',
            'name' => '已启用插件',
            'status' => 'ok',
            'detail' => '当前没有已启用的插件',
        ];
        return $items;
    }

    $prefix = defined('DB_PREFIX') ? DB_PREFIX : 'nav_';

    foreach ($enabledPlugins as $name => $info) {
        $schema = Plugin::loadSchema($name);
        $issues = [];
        $hasTable = false;
        $hasColumns = false;

        // 检查插件独立表
        foreach ($schema['tables'] as $tableName => $rawSql) {
            $hasTable = true;
            $fullTable = $prefix . $tableName;
            try {
                $exists = Database::queryOne(
                    "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?",
                    [$fullTable]
                );
                if (!$exists) {
                    $sql = str_replace('{prefix}', $prefix, $rawSql);
                    Database::execute($sql);
                    $issues[] = "创建表 {$tableName}";
                }
            } catch (Throwable $e) {
                $issues[] = "表 {$tableName} 检查/创建失败: " . $e->getMessage();
            }
        }

        // 检查插件添加到已有表的字段
        foreach ($schema['columns'] as $targetTable => $columns) {
            $hasColumns = true;
            $fullTable = $prefix . $targetTable;
            foreach ($columns as $columnName => $columnDef) {
                try {
                    $exists = Database::queryOne(
                        "SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?",
                        [$fullTable, $columnName]
                    );
                    if (!$exists) {
                        Database::execute("ALTER TABLE `{$fullTable}` ADD COLUMN `{$columnName}` {$columnDef}");
                        $issues[] = "添加字段 {$targetTable}.{$columnName}";
                    }
                } catch (Throwable $e) {
                    $issues[] = "字段 {$targetTable}.{$columnName} 检查/添加失败: " . $e->getMessage();
                }
            }
        }

        // 检查插件配置项
        $settings = new SettingsModel();
        $missingConfig = [];
        foreach ($schema['config'] as $key => $value) {
            $existing = $settings->get($key, null);
            if ($existing === null) {
                $settings->set($key, (string)$value);
                $missingConfig[] = $key;
            }
        }
        if (!empty($missingConfig)) {
            $issues[] = '写入配置: ' . implode(', ', array_slice($missingConfig, 0, 3)) . (count($missingConfig) > 3 ? '等' . count($missingConfig) . '项' : '');
        }

        $title = $info['title'] ?? $name;
        if (!empty($issues)) {
            // 判断是否有错误
            $hasError = false;
            foreach ($issues as $issue) {
                if (str_contains($issue, '失败')) {
                    $hasError = true;
                    break;
                }
            }
            $items[] = [
                'category' => '插件表检测',
                'name' => $name . ' (' . $title . ')',
                'status' => $hasError ? 'error' : 'fixed',
                'detail' => implode('；', $issues),
            ];
        } else {
            $items[] = [
                'category' => '插件表检测',
                'name' => $name . ' (' . $title . ')',
                'status' => 'ok',
                'detail' => $hasTable || $hasColumns ? '表和字段完整' : '配置项完整',
            ];
        }
    }

    return $items;
}

// ========== 检测函数：多余配置项清理（第三方插件/主题残留设置） ==========
/**
 * 清理 settings 表中已卸载/已删除的第三方插件与主题残留配置
 * 规则：
 *  - plugin_{插件名}_* ：plugins/{插件名} 目录不存在 → 视为孤儿配置，删除；
 *  - theme_{主题名}_* ：templates/{主题名} 目录不存在 → 视为孤儿配置，删除；
 *  - 目录仍然存在的插件/主题，其配置一律保留（即使插件处于停用状态）；
 *  - 无 plugin_/theme_ 前缀的核心配置项不处理。
 * @return array 检测结果项列表
 */
function checkOrphanSettings(): array {
    $items = [];
    try {
        $settingsTbl = Database::table('settings');
        $rows = Database::query("SELECT setting_key FROM {$settingsTbl}");

        // 已安装插件/主题的目录名
        $pluginNames = [];
        foreach (Plugin::scan() as $pname => $pinfo) {
            $pluginNames[$pname] = true;
        }
        $themeNames = [];
        foreach (Theme::scan() as $tname => $tinfo) {
            $themeNames[$tname] = true;
        }

        // 归类孤儿配置：命名空间 => [具体 key]
        $orphans = [];
        foreach ($rows as $row) {
            $key = (string)($row['setting_key'] ?? '');
            if ($key === '') {
                continue;
            }
            if (str_starts_with($key, 'plugin_')) {
                $known = false;
                foreach ($pluginNames as $pname => $_) {
                    if (str_starts_with($key, 'plugin_' . $pname . '_')) {
                        $known = true;
                        break;
                    }
                }
                if (!$known) {
                    $name = preg_match('/^plugin_([^_]+)/', $key, $m) ? $m[1] : substr($key, 7);
                    $orphans['plugin_' . $name . '_*'][] = $key;
                }
            } elseif (str_starts_with($key, 'theme_')) {
                $known = false;
                foreach ($themeNames as $tname => $_) {
                    if (str_starts_with($key, 'theme_' . $tname . '_')) {
                        $known = true;
                        break;
                    }
                }
                if (!$known) {
                    $name = preg_match('/^theme_([^_]+)/', $key, $m) ? $m[1] : substr($key, 6);
                    $orphans['theme_' . $name . '_*'][] = $key;
                }
            }
        }

        if (empty($orphans)) {
            $items[] = [
                'category' => '多余配置清理',
                'name' => 'settings 设置表',
                'status' => 'ok',
                'detail' => '未发现已卸载插件/主题的残留配置',
            ];
            return $items;
        }

        $total = 0;
        foreach ($orphans as $ns => $keys) {
            $deleted = 0;
            foreach ($keys as $key) {
                Database::execute("DELETE FROM {$settingsTbl} WHERE setting_key = ?", [$key]);
                $deleted++;
            }
            $total += $deleted;
            $samples = array_slice($keys, 0, 3);
            $detail = '已删除 ' . $deleted . ' 项：' . implode('、', $samples)
                    . ($deleted > count($samples) ? ' 等共 ' . $deleted . ' 项' : '');
            $items[] = [
                'category' => '多余配置清理',
                'name' => $ns,
                'status' => 'fixed',
                'detail' => $detail,
            ];
        }

        if (class_exists('Logger')) {
            Logger::log('upgrade_tool', "多余配置清理完成，共删除 {$total} 项（第三方插件/主题残留设置）");
        }
    } catch (Throwable $e) {
        $items[] = [
            'category' => '多余配置清理',
            'name' => 'settings 设置表',
            'status' => 'error',
            'detail' => '清理失败: ' . $e->getMessage(),
        ];
    }
    return $items;
}

// ========== 检测函数：旧配置键迁移（无前缀 → plugin_ 前缀统一） ==========
/**
 * 将早期插件遗留的无前缀配置键迁移为 plugin_{插件名}_ 前缀键
 * 规则：旧键存在且新键不存在时复制（避免覆盖用户在新键上的值）；迁移后删除旧键。
 * 覆盖：auto-link（autolink_*）、wormhole（wormhole_enable 等，block_all_ip 属核心共享键不迁移）
 * @return array 检测结果项列表
 */
function checkLegacyKeyMigration(): array {
    $items = [];
    try {
        $settingsTbl = Database::table('settings');

        // 迁移映射：旧键 => [插件名, 新键]
        $mapping = [
            // auto-link 插件（plugin_auto-link_*）
            'autolink_enable'           => ['auto-link', 'enable'],
            'autolink_need_review'      => ['auto-link', 'need_review'],
            'autolink_default_category' => ['auto-link', 'default_category'],
            'autolink_banned_words'     => ['auto-link', 'banned_words'],
            // wormhole 插件（plugin_wormhole_*）
            'wormhole_enable'           => ['wormhole', 'enable'],
            'wormhole_need_review'      => ['wormhole', 'need_review'],
            'wormhole_fallback_category'=> ['wormhole', 'fallback_category'],
        ];

        $migrated = 0;
        $details = [];
        foreach ($mapping as $oldKey => [$plugin, $newKey]) {
            $oldRow = Database::queryOne("SELECT setting_value FROM {$settingsTbl} WHERE setting_key = ?", [$oldKey]);
            if (!$oldRow) {
                continue; // 旧键不存在，无需迁移
            }
            $newFullKey = 'plugin_' . $plugin . '_' . $newKey;
            $newRow = Database::queryOne("SELECT setting_key FROM {$settingsTbl} WHERE setting_key = ?", [$newFullKey]);
            if ($newRow) {
                // 新键已存在：删除旧键（避免残留）
                Database::execute("DELETE FROM {$settingsTbl} WHERE setting_key = ?", [$oldKey]);
                $details[] = "{$oldKey} → {$newFullKey}（已存在，清除旧键）";
            } else {
                // 复制旧值到新键后删除旧键
                Database::execute(
                    "INSERT INTO {$settingsTbl} (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
                    [$newFullKey, (string)$oldRow['setting_value']]
                );
                Database::execute("DELETE FROM {$settingsTbl} WHERE setting_key = ?", [$oldKey]);
                $details[] = "{$oldKey} → {$newFullKey}";
            }
            $migrated++;
        }

        if ($migrated === 0) {
            $items[] = [
                'category' => '配置键迁移',
                'name' => 'settings 设置表',
                'status' => 'ok',
                'detail' => '未发现旧版无前缀配置键，无需迁移',
            ];
            return $items;
        }

        if (class_exists('Logger')) {
            Logger::log('upgrade_tool', "配置键前缀迁移完成，共迁移 {$migrated} 项： " . implode('；', $details));
        }
        $items[] = [
            'category' => '配置键迁移',
            'name' => 'settings 设置表',
            'status' => 'fixed',
            'detail' => '已迁移 ' . $migrated . ' 项旧配置键：' . implode('；', $details),
        ];
    } catch (Throwable $e) {
        $items[] = [
            'category' => '配置键迁移',
            'name' => 'settings 设置表',
            'status' => 'error',
            'detail' => '迁移失败: ' . $e->getMessage(),
        ];
    }
    return $items;
}

/**
 * HTML 源码字段历史转义修复
 *
 * 旧版后台在保存「收录规则 / 广告代码 / 站点底部 HTML / 模块 HTML」这类输入框时，
 * 会把内容按 HTML 实体写进库（<ol> 变成 &lt;ol&gt;）。这种数据过一遍前台
 * strip_tags() 之后只会把实体原样吐出来，永远渲染不出真正的标签；而且站长
 * 每保存一次就可能再叠一层，形成"存一次、前台变源码一次"的恶性循环。
 *
 * 新版本已改为「文本框 = HTML 源码编辑器」：保存端 Security::normalizeHtml() 只做
 * 白名单清洗、**不再解码**（见该方法注释），所以历史脏数据不会在站长下次保存时被
 * 顺手修好，必须在这里一次性迁移。
 *
 * 安全边界（判据必须保守，宁可漏迁也不能误伤）：
 *   - 只处理白名单字段，普通文本配置一律不动
 *   - 只处理"确实含标签形状实体"（&lt;div / &lt;/div …）的值，避免误伤正常文本
 *   - **只处理整份内容都被转义的值**（值里一个真标签都没有）。一旦发现真标签，
 *     说明是"真标签 + 站长刻意转义"的混合内容，解码会把站长想当文字显示的部分
 *     变成真标签，必须跳过
 *   - 只解码一层，不做递归
 */
function checkLegacyHtmlEscaping(): array {
    $items = [];

    // 判定某个配置键是否属于「HTML 源码」字段（与 Security::normalizeHtml() 的使用点保持一致）
    $isHtmlSourceKey = static function (string $key): bool {
        // plugin_submit_rules 是历史键（2026-09-20 并入核心后改名为 submit_rules），一并兼容
        if (in_array($key, ['site_footer', 'plugin_submit_rules', 'submit_rules'], true)) {
            return true;
        }
        return strpos($key, 'plugin_ad_') === 0; // 广告位 plugin_ad_xxx，前台按 HTML 输出
    };

    // 只有出现"标签形状的实体"才认为被转义过：&lt;div、&lt;/div、&lt;a …
    $looksEscaped = static function (string $v): bool {
        return (bool)preg_match('/&lt;\/?[a-z][a-z0-9]*/i', $v);
    };

    // 但"含实体"不等于"是历史脏数据"：
    //   历史脏数据 = **整份内容**都被老版本按实体写库（值里一个真标签都没有）
    //   站长的刻意写法 = 容器是真标签、内层某个链接/代码被转义，
    //                    例如 <li>友链代码如下：&lt;a href=…&gt;友链&lt;/a&gt;</li>
    // 后者是站长**故意**要前台显示成文字的，解码会把它变成真链接、文字消失。
    // 所以再加一道门槛：值里只要已经存在真标签，就判定为混合内容，一律不动。
    $hasRealTags = static function (string $v): bool {
        return (bool)preg_match('/<\/?[a-z][a-z0-9]*(\s[^>]*)?>/i', $v);
    };

    // 统一的还原动作：解码一层 + 白名单清洗。
    // 注意这与保存端已**不一致**（保存端不再解码）——这是有意的：
    // 保存端无法区分"刻意转义"和"历史脏数据"，所以在保存端解码会误伤；
    // 迁移是一次性的、并且有 $hasRealTags 这道额外门槛，才能安全地解码。
    $restore = static function (string $v): string {
        return Security::cleanHtml(html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 0);
    };

    $fixed = [];
    try {
        // 1) settings 表中的 HTML 源码字段
        $settingsTbl = Database::table('settings');
        foreach (Database::query("SELECT setting_key, setting_value FROM {$settingsTbl}") as $row) {
            $key = (string)($row['setting_key'] ?? '');
            $val = (string)($row['setting_value'] ?? '');
            // 判定历史脏数据：含标签形状实体，且整份值里没有任何真标签
            if ($val === '' || !$isHtmlSourceKey($key) || !$looksEscaped($val) || $hasRealTags($val)) {
                continue;
            }
            $decoded = $restore($val);
            if ($decoded === '' || $decoded === $val) {
                continue;
            }
            Database::execute(
                "UPDATE {$settingsTbl} SET setting_value = ? WHERE setting_key = ?",
                [$decoded, $key]
            );
            $fixed[] = 'settings.' . $key;
        }

        // 2) modules 表：type=html 的模块，自定义 HTML 存在 config.html
        $modulesTbl = Database::table('modules');
        foreach (Database::query("SELECT id, config FROM {$modulesTbl} WHERE type = ?", ['html']) as $row) {
            $cfg = json_decode((string)($row['config'] ?? ''), true);
            if (!is_array($cfg) || empty($cfg['html']) || !is_string($cfg['html'])) {
                continue;
            }
            $val = $cfg['html'];
            // 同上：混合内容（已有真标签 + 刻意转义）不动
            if (!$looksEscaped($val) || $hasRealTags($val)) {
                continue;
            }
            $decoded = $restore($val);
            if ($decoded === '' || $decoded === $val) {
                continue;
            }
            $cfg['html'] = $decoded;
            $json = json_encode($cfg, JSON_UNESCAPED_UNICODE);
            if ($json === false) {
                continue;
            }
            Database::execute("UPDATE {$modulesTbl} SET config = ? WHERE id = ?", [$json, (int)$row['id']]);
            $fixed[] = 'modules#' . (int)$row['id'] . '.html';
        }
    } catch (Throwable $e) {
        return [[
            'category' => 'HTML 转义修复',
            'name' => 'HTML 源码字段',
            'status' => 'error',
            'detail' => '修复失败: ' . $e->getMessage(),
        ]];
    }

    if (!$fixed) {
        return [[
            'category' => 'HTML 转义修复',
            'name' => 'HTML 源码字段',
            'status' => 'ok',
            'detail' => '收录规则 / 广告代码 / 站点底部 HTML / 模块 HTML 均未发现被转义的实体，无需修复',
        ]];
    }

    if (class_exists('Logger')) {
        Logger::log('upgrade_tool', 'HTML 源码字段历史转义修复 ' . count($fixed) . ' 项：' . implode('；', $fixed));
    }
    return [[
        'category' => 'HTML 转义修复',
        'name' => 'HTML 源码字段',
        'status' => 'fixed',
        'detail' => '已将 ' . count($fixed) . ' 个字段从实体还原为原始 HTML（前台将直接渲染标签）：' . implode('；', $fixed),
    ]];
}

/**
 * 模块类型迁移：categories（分类宫格）→ category_list（导航分类列表）
 *
 * 「分类宫格」这个类型已下线：分类类模块现在按数据源拆成两个 ——
 * 「导航分类列表」（核心，站点分类 + 分类下挂最新收录站点）和
 * 「文章分类列表」（article 插件，文章分类 + 分类下挂最新文章）。
 *
 * 已有站点若用 categories 建过模块，类型一删它们就会变成
 * 「后台列表里还在、前台却渲染不出来」的幽灵，所以这里统一改成 category_list。
 *
 * 配置不用动：两者都用 category_ids / per_category 两个键，语义一致；
 * 宫格存下来的 per_category 一般是 0（纯入口），转过去后仍是纯入口的分类列表。
 */
function checkModuleTypeMigration(): array {
    $cat  = '模块类型迁移';
    $name = '分类宫格 → 导航分类列表';

    if (!class_exists('ModuleModel') || !class_exists('Database')) {
        return [[
            'category' => $cat, 'name' => $name, 'status' => 'ok',
            'detail' => '核心尚未就绪，跳过',
        ]];
    }

    try {
        $tbl  = Database::table('modules');
        $rows = Database::query("SELECT id FROM {$tbl} WHERE type = ?", ['categories']);
    } catch (Throwable $e) {
        return [[
            'category' => $cat, 'name' => $name, 'status' => 'error',
            'detail' => '迁移失败: ' . $e->getMessage(),
        ]];
    }

    $ids = [];
    foreach ((is_array($rows) ? $rows : []) as $r) {
        $id = (int)($r['id'] ?? 0);
        if ($id > 0) {
            $ids[] = $id;
        }
    }

    if (empty($ids)) {
        return [[
            'category' => $cat, 'name' => $name, 'status' => 'ok',
            'detail' => '没有使用已下线类型「分类宫格」的模块，无需迁移',
        ]];
    }

    try {
        $holders = implode(',', array_fill(0, count($ids), '?'));
        Database::execute(
            "UPDATE {$tbl} SET type = ?, updated_at = NOW() WHERE id IN ({$holders})",
            array_merge(['category_list'], $ids)
        );
    } catch (Throwable $e) {
        return [[
            'category' => $cat, 'name' => $name, 'status' => 'error',
            'detail' => '迁移失败: ' . $e->getMessage(),
        ]];
    }

    if (class_exists('Logger')) {
        Logger::log('upgrade_tool', '模块类型迁移 categories → category_list ' . count($ids) . ' 个：' . implode(',', $ids));
    }

    return [[
        'category' => $cat,
        'name'     => $name,
        'status'   => 'fixed',
        'detail'   => '已将 ' . count($ids) . ' 个「分类宫格」模块改为「导航分类列表」，配置原样保留'
                    . '（per_category=0 的仍是纯分类入口，不会突然多挂内容）',
    ]];
}

function checkLocalFiles(array $expectedRootFiles, array $expectedRootDirs, array $junkExtensions, array $junkFileNames): array {
    $items = [];
    $projectRoot = dirname(__DIR__);
    $redundantFiles = [];

    // 1. 检查根目录多余文件
    $rootFiles = [];
    $rootDirs = [];
    if (is_dir($projectRoot)) {
        foreach (new DirectoryIterator($projectRoot) as $item) {
            if ($item->isDot()) continue;
            $name = $item->getBasename();
            if ($item->isDir()) {
                $rootDirs[] = $name;
            } else {
                $rootFiles[] = $name;
            }
        }
    }

    // 根目录多余的文件
    $extraRootFiles = [];
    foreach ($rootFiles as $file) {
        if (!in_array($file, $expectedRootFiles)) {
            $extraRootFiles[] = $file;
        }
    }
    if (empty($extraRootFiles)) {
        $items[] = [
            'category' => '本地文件检测',
            'name' => '根目录文件检查',
            'status' => 'ok',
            'detail' => '无多余文件',
        ];
    } else {
        $items[] = [
            'category' => '本地文件检测',
            'name' => '根目录文件检查',
            'status' => 'warning',
            'detail' => '发现多余文件: ' . implode(', ', $extraRootFiles),
        ];
    }

    // 2. 递归扫描垃圾文件
    $junkFiles = [];
    $skipDirs = ['.git', 'node_modules', '.dumate'];
    scanJunkFiles($projectRoot, $junkExtensions, $junkFileNames, $skipDirs, $junkFiles, $projectRoot);

    if (empty($junkFiles)) {
        $items[] = [
            'category' => '本地文件检测',
            'name' => '临时/垃圾文件扫描',
            'status' => 'ok',
            'detail' => '未发现临时文件和垃圾文件',
        ];
    } else {
        $displayFiles = array_slice($junkFiles, 0, 5);
        $detail = implode(', ', $displayFiles);
        if (count($junkFiles) > 5) {
            $detail .= ' 等共 ' . count($junkFiles) . ' 个文件';
        }
        $items[] = [
            'category' => '本地文件检测',
            'name' => '临时/垃圾文件扫描',
            'status' => 'warning',
            'detail' => $detail,
        ];
    }

    // 3. 检查调试/测试文件
    $debugFiles = [];
    scanDebugFiles($projectRoot, $skipDirs, $debugFiles, $projectRoot);

    if (empty($debugFiles)) {
        $items[] = [
            'category' => '本地文件检测',
            'name' => '调试/测试文件检查',
            'status' => 'ok',
            'detail' => '未发现调试或测试文件',
        ];
    } else {
        $items[] = [
            'category' => '本地文件检测',
            'name' => '调试/测试文件检查',
            'status' => 'warning',
            'detail' => implode(', ', array_slice($debugFiles, 0, 5)) . (count($debugFiles) > 5 ? ' 等共 ' . count($debugFiles) . ' 个' : ''),
        ];
    }

    // 4. 废弃后台/核心文件由 checkCoreDirFiles() 统一清理（白名单比对 + 直接删除），此处不再重复检测

    return $items;
}

// ========== 检测函数：文件权限检测（独立区域） ==========
function checkPermissions(string $projectRoot): array {
    $items = [];

    // 当前 PHP 进程用户（只计算一次）
    $processUser = function_exists('posix_getpwuid') && function_exists('posix_geteuid')
        ? (posix_getpwuid(posix_geteuid())['name'] ?? 'uid:' . posix_geteuid())
        : (getenv('APACHE_RUN_USER') ?: getenv('USER') ?: getenv('USERNAME') ?: '未知');

    // 需要检测的路径列表（目录 + 文件）
    $checkList = [
        // 目录
        ['path' => 'data',          'type' => 'dir',  'desc' => '数据目录'],
        ['path' => 'data/backups',  'type' => 'dir',  'desc' => '系统备份'],
        ['path' => 'data/appcenter',  'type' => 'dir',  'desc' => '应用中心缓存与备份'],
        ['path' => 'data/sitemap', 'type' => 'dir',  'desc' => '站点地图'],
        ['path' => 'admin',         'type' => 'dir',  'desc' => '后台目录'],
        ['path' => 'api',           'type' => 'dir',  'desc' => 'API接口'],
        ['path' => 'assets',        'type' => 'dir',  'desc' => '静态资源'],
        ['path' => 'core',          'type' => 'dir',  'desc' => '核心代码'],
        ['path' => 'install',       'type' => 'dir',  'desc' => '安装目录'],
        ['path' => 'plugins',       'type' => 'dir',  'desc' => '插件目录'],
        ['path' => 'templates',     'type' => 'dir',  'desc' => '模板目录'],
        ['path' => 'wormhole',      'type' => 'dir',  'desc' => '虫洞联盟'],
        // 文件
        ['path' => 'config.php',    'type' => 'file', 'desc' => '配置文件'],
        ['path' => 'install.lock',  'type' => 'file', 'desc' => '安装锁定'],
        ['path' => 'go.php',        'type' => 'file', 'desc' => '跳转文件'],
        ['path' => 'index.php',     'type' => 'file', 'desc' => '首页入口'],
    ];

    foreach ($checkList as $itemDef) {
        $relPath = $itemDef['path'];
        $type    = $itemDef['type'];
        $desc    = $itemDef['desc'];
        $fullPath = $projectRoot . '/' . $relPath;

        // 权限数字
        $perms = '未创建';
        if (file_exists($fullPath)) {
            $perms = substr(decoct(fileperms($fullPath)), -4);
        }

        // 文件属主
        $owner = '未知';
        if (function_exists('posix_getpwuid') && file_exists($fullPath)) {
            $info = posix_getpwuid(fileowner($fullPath));
            $owner = $info['name'] ?? 'uid:' . fileowner($fullPath);
        }

        // 是否可写
        if ($type === 'dir') {
            $exists   = is_dir($fullPath);
            $writable = $exists && is_writable($fullPath);
        } else {
            if (file_exists($fullPath)) {
                $exists   = true;
                $writable = is_writable($fullPath);
            } else {
                $exists   = false;
                $parent   = dirname($fullPath);
                $writable = is_dir($parent) && is_writable($parent);
            }
        }

        $detail = $desc . ' · 权限' . $perms . ' · 属主' . $owner . ' · 进程' . $processUser;
        if (!$exists && $type === 'file') {
            $detail .= ' · 文件不存在（父目录可写则自动创建）';
        }

        if ($writable) {
            $items[] = [
                'category' => '文件权限检测',
                'name' => $relPath,
                'status' => 'ok',
                'detail' => $detail . ' · 可写',
            ];
        } else {
            $items[] = [
                'category' => '文件权限检测',
                'name' => $relPath,
                'status' => 'warning',
                'detail' => $detail . ' · 不可写 · 建议 chown ' . $processUser . ':' . $processUser . ' ' . $relPath . ' 或 chmod 755（目录）/ 644（文件）',
            ];
        }
    }

    return $items;
}

// 递归扫描垃圾文件
function scanJunkFiles(string $dir, array $junkExtensions, array $junkFileNames, array $skipDirs, array &$result, string $rootPath): void {
    if (!is_dir($dir)) return;

    try {
        foreach (new DirectoryIterator($dir) as $item) {
            if ($item->isDot()) continue;
            $name = $item->getBasename();

            if ($item->isDir()) {
                if (in_array($name, $skipDirs)) continue;
                scanJunkFiles($item->getPathname(), $junkExtensions, $junkFileNames, $skipDirs, $result, $rootPath);
            } else {
                // 检查垃圾文件名
                if (in_array($name, $junkFileNames)) {
                    $relPath = str_replace($rootPath . DIRECTORY_SEPARATOR, '', $item->getPathname());
                    $result[] = $relPath;
                    continue;
                }
                // 检查垃圾扩展名
                $ext = strtolower($item->getExtension());
                if (in_array($ext, $junkExtensions)) {
                    $relPath = str_replace($rootPath . DIRECTORY_SEPARATOR, '', $item->getPathname());
                    $result[] = $relPath;
                }
            }
        }
    } catch (Throwable $e) {
        // 忽略权限错误
    }
}

// 递归扫描调试/测试文件
function scanDebugFiles(string $dir, array $skipDirs, array &$result, string $rootPath): void {
    if (!is_dir($dir)) return;

    $debugPatterns = [
        '/^test_.*\.php$/i',
        '/^debug_.*\.php$/i',
        '/^__.*\.php$/i',
        '/^temp_.*\.php$/i',
        '/^_.*\.php$/i',
        '/^phpinfo\.php$/i',
        '/^info\.php$/i',
    ];

    try {
        foreach (new DirectoryIterator($dir) as $item) {
            if ($item->isDot()) continue;
            $name = $item->getBasename();

            if ($item->isDir()) {
                if (in_array($name, $skipDirs)) continue;
                scanDebugFiles($item->getPathname(), $skipDirs, $result, $rootPath);
            } else {
                foreach ($debugPatterns as $pattern) {
                    if (preg_match($pattern, $name)) {
                        $relPath = str_replace($rootPath . DIRECTORY_SEPARATOR, '', $item->getPathname());
                        $result[] = $relPath;
                        break;
                    }
                }
            }
        }
    } catch (Throwable $e) {
        // 忽略权限错误
    }
}

// ========== 主逻辑 ==========

// 未登录：显示登录提示
if ($needLogin):
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>系统检测 - 懒人导航</title>
    <link rel="stylesheet" href="/assets/css/tabler-icons.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; background: #f0f2f5; min-height: 100vh; display: flex; align-items: center; justify-content: center; }
        .card { background: white; border-radius: 16px; padding: 40px; box-shadow: 0 4px 24px rgba(0,0,0,0.08); max-width: 420px; text-align: center; }
        .card .icon { font-size: 48px; color: #6366f1; margin-bottom: 16px; }
        .card h1 { font-size: 18px; color: #1f2937; margin-bottom: 8px; }
        .card p { font-size: 14px; color: #6b7280; margin-bottom: 24px; line-height: 1.6; }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 10px 24px; border-radius: 8px; text-decoration: none; font-size: 14px; font-weight: 500; transition: all .2s; border: none; cursor: pointer; }
        .btn-primary { background: #6366f1; color: white; }
        .btn-primary:hover { background: #5558e0; }
    </style>
</head>
<body>
    <div class="card">
        <div class="icon"><i class="ti ti-lock"></i></div>
        <h1>需要管理员登录</h1>
        <p>系统检测工具需要管理员权限，请先登录后台管理账号。</p>
        <a href="/admin/login.php" class="btn btn-primary">
            <i class="ti ti-login"></i> 前往登录
        </a>
    </div>
</body>
</html>
<?php
    exit;
endif;

// GET 请求：显示确认页面
if ($_SERVER['REQUEST_METHOD'] === 'GET'):
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>系统检测 - 懒人导航</title>
    <link rel="stylesheet" href="/assets/css/tabler-icons.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; background: #f0f2f5; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        .card { background: white; border-radius: 16px; padding: 40px; box-shadow: 0 4px 24px rgba(0,0,0,0.08); max-width: 560px; width: 100%; }
        .header { text-align: center; margin-bottom: 32px; }
        .header .icon { font-size: 56px; color: #6366f1; margin-bottom: 12px; }
        .header h1 { font-size: 22px; color: #1f2937; margin-bottom: 8px; }
        .header p { font-size: 14px; color: #6b7280; line-height: 1.6; }

        .check-group { margin-bottom: 20px; }
        .check-item { display: flex; align-items: flex-start; gap: 12px; padding: 16px; border: 2px solid #e5e7eb; border-radius: 12px; cursor: pointer; transition: all .2s; }
        .check-item:hover { border-color: #c7d2fe; background: #f5f3ff; }
        .check-item.active { border-color: #6366f1; background: #eef2ff; }
        .check-item .checkbox { width: 20px; height: 20px; border: 2px solid #d1d5db; border-radius: 6px; flex-shrink: 0; margin-top: 1px; display: flex; align-items: center; justify-content: center; transition: all .2s; }
        .check-item.active .checkbox { background: #6366f1; border-color: #6366f1; }
        .check-item.active .checkbox::after { content: ''; width: 6px; height: 10px; border: solid white; border-width: 0 2px 2px 0; transform: rotate(45deg); }
        .check-item .info { flex: 1; }
        .check-item .info .title { font-size: 14px; font-weight: 600; color: #1f2937; margin-bottom: 4px; display: flex; align-items: center; gap: 6px; }
        .check-item .info .desc { font-size: 13px; color: #6b7280; line-height: 1.5; }

        .actions { display: flex; gap: 12px; justify-content: center; margin-top: 32px; }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 12px 28px; border-radius: 8px; text-decoration: none; font-size: 15px; font-weight: 500; transition: all .2s; border: none; cursor: pointer; }
        .btn-primary { background: #6366f1; color: white; }
        .btn-primary:hover { background: #5558e0; transform: translateY(-1px); box-shadow: 0 4px 12px rgba(99,102,241,0.3); }
        .btn-primary:disabled { background: #c7d2fe; cursor: not-allowed; transform: none; box-shadow: none; }
        .btn-ghost { background: #f3f4f6; color: #6b7280; }
        .btn-ghost:hover { background: #e5e7eb; }
    </style>
</head>
<body>
    <div class="card">
        <div class="header">
            <div class="icon"><i class="ti ti-health-recognition"></i></div>
            <h1>系统检测工具</h1>
            <p>本工具将检测数据库结构是否完整、本地文件是否有冗余。<br>检测到的问题会自动修复，并在下方逐行显示结果。</p>
        </div>

        <form method="POST" id="checkForm">
            <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
            <div class="check-group">
                <label class="check-item active" data-target="check_db">
                    <div class="checkbox"></div>
                    <div class="info">
                        <div class="title"><i class="ti ti-database"></i> 数据库结构检测</div>
                        <div class="desc">检查核心表、字段、索引是否完整，缺少的自动添加，多余的自动删除；同时自动清理已卸载/已删除的第三方插件与主题残留的数据库配置项（plugin_*/theme_* 孤儿设置）。已启用插件的表和字段也会检测</div>
                    </div>
                    <input type="checkbox" name="check_db" id="check_db" value="1" checked hidden>
                </label>
            </div>

            <div class="check-group">
                <label class="check-item active" data-target="check_files">
                    <div class="checkbox"></div>
                    <div class="info">
                        <div class="title"><i class="ti ti-folder-search"></i> 本地文件检测</div>
                        <div class="desc">清理 admin/ 与 core/ 目录中已被新版程序移除的残留旧文件（白名单比对，多余的直接删除），并扫描项目目录中的冗余文件、临时文件（.bak/.tmp/.swp 等）、系统垃圾文件和调试测试文件</div>
                    </div>
                    <input type="checkbox" name="check_files" id="check_files" value="1" checked hidden>
                </label>
            </div>

            <div class="actions">
                <button type="submit" class="btn btn-primary" id="startBtn">
                    <i class="ti ti-player-play"></i> 开始检测
                </button>
                <a href="/admin/" class="btn btn-ghost">
                    <i class="ti ti-arrow-left"></i> 返回后台
                </a>
            </div>
        </form>
    </div>

    <script>
        document.querySelectorAll('.check-item').forEach(function(item) {
            item.addEventListener('click', function(e) {
                e.preventDefault();
                this.classList.toggle('active');
                var input = document.getElementById(this.dataset.target);
                input.checked = this.classList.contains('active');
            });
        });

        document.getElementById('checkForm').addEventListener('submit', function(e) {
            var btn = document.getElementById('startBtn');
            btn.disabled = true;
            btn.innerHTML = '<i class="ti ti-loader ti-spin"></i> 正在检测...';
        });
    </script>
</body>
</html>
<?php
    exit;
endif;

// ========== POST 请求：执行检测 ==========

$checkDb = isset($_POST['check_db']);
$checkFiles = isset($_POST['check_files']);

// 如果都没选，默认全检测
if (!$checkDb && !$checkFiles) {
    $checkDb = true;
    $checkFiles = true;
}

// 收集所有检测结果
$checkItems = [];

// 阶段 1: 环境检查（始终执行）
$checkItems = array_merge($checkItems, checkEnvironment());

// 阶段 1.5: 废弃插件目录清理（功能已并入核心自带功能，始终执行，删除后其残留配置归入孤儿配置清理）
$checkItems = array_merge($checkItems, checkObsoletePlugins($obsoletePlugins));

// 阶段 1.6: 日志目录属主/权限（计划任务以 root 建目录会导致白天日志静默丢失，始终执行）
$checkItems = array_merge($checkItems, checkLogPermissions());

// 阶段 1.7: 应用中心配置迁移（必须在「多余配置清理」之前，否则旧键会被当孤儿配置删掉）
$checkItems = array_merge($checkItems, checkAppcenterConfigMigration());

// 阶段 1.8: 收录配置迁移（提交收录 2026-09-20 并入核心，同样必须在「多余配置清理」之前）
$checkItems = array_merge($checkItems, checkSubmitConfigMigration());

// 阶段 2-4: 数据库检测
if ($checkDb) {
    // 废弃表清理
    $checkItems = array_merge($checkItems, checkAbandonedTables($abandonedTables, $prefix));

    // 名字里带字面量 {prefix} 的错表清理（插件把 {prefix} 直接写进 CREATE 语句导致）
    $checkItems = array_merge($checkItems, checkLiteralPrefixTables($literalPrefixTables));

    // 插件自建表命名统一（旧通用名 → 前缀_插件key_表名）
    // ⚠️ 必须排在「插件表检测」之前：那边会按新 schema 建新表，先建了新表这里就会判定「新旧同时存在」而中止。
    $checkItems = array_merge($checkItems, migratePluginTables($prefix, $pluginTableRenames));

    // 核心表检测
    $checkItems = array_merge($checkItems, checkCoreTables($expectedSchema, $prefix, $abandonedFields));

    // 核心模块系统：补齐默认模块（导航栏 / 友情链接）
    $checkItems = array_merge($checkItems, checkDefaultModules());

    // 插件表检测
    $checkItems = array_merge($checkItems, checkPluginTables());

    // 表备注同步（必须排在所有建表检测之后：先把表建齐，再统一补/修表注释）
    $checkItems = array_merge($checkItems, syncTableComments($prefix, collectExpectedTableComments($expectedSchema)));

    // 多余配置清理（第三方插件/主题残留设置）
    $checkItems = array_merge($checkItems, checkOrphanSettings());

    // 旧配置键前缀迁移（autolink_* / wormhole_* 无前缀 → plugin_ 前缀）
    $checkItems = array_merge($checkItems, checkLegacyKeyMigration());

    // HTML 源码字段历史转义修复（库中 &lt;ol&gt; 实体 → 原始 <ol>，修复前台只显示源码的问题）
    $checkItems = array_merge($checkItems, checkLegacyHtmlEscaping());

    // 模块类型迁移（已下线的 categories「分类宫格」→ category_list「导航分类列表」）
    $checkItems = array_merge($checkItems, checkModuleTypeMigration());
}

    // 阶段 5: 核心目录清理（admin/ 与 core/ 的残留旧文件，白名单比对后直接删除）
    if ($checkFiles) {
        $checkItems = array_merge($checkItems, checkCoreDirFiles($expectedCoreDirFiles, $deprecatedAdminFiles));

        // 阶段 5.1: 本地文件检测
        $checkItems = array_merge($checkItems, checkLocalFiles($expectedRootFiles, $expectedRootDirs, $junkExtensions, $junkFileNames));

        // 阶段 6: 文件权限检测（独立区域）
        $projectRoot = dirname(__DIR__);
        $checkItems = array_merge($checkItems, checkPermissions($projectRoot));
    }

// 统计
$passCount = 0;
$fixedCount = 0;
$warningCount = 0;
$errorCount = 0;
foreach ($checkItems as $item) {
    switch ($item['status']) {
        case 'ok': $passCount++; break;
        case 'fixed': $fixedCount++; break;
        case 'warning': $warningCount++; break;
        case 'error': $errorCount++; break;
    }
}
$totalCount = count($checkItems);

// 按分类分组
$categories = [];
foreach ($checkItems as $item) {
    $cat = $item['category'];
    if (!isset($categories[$cat])) {
        $categories[$cat] = [];
    }
    $categories[$cat][] = $item;
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>系统检测结果 - 懒人导航</title>
    <link rel="stylesheet" href="/assets/css/tabler-icons.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', 'Consolas', monospace; background: #0f172a; min-height: 100vh; padding: 20px; color: #e2e8f0; }
        .container { max-width: 860px; margin: 0 auto; }

        /* 顶部状态栏 */
        .topbar { display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px; }
        .topbar .title { font-size: 18px; font-weight: 600; color: #f1f5f9; display: flex; align-items: center; gap: 8px; }
        .topbar .title .icon { color: #6366f1; }
        .topbar .actions { display: flex; gap: 8px; }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 8px 16px; border-radius: 6px; text-decoration: none; font-size: 13px; font-weight: 500; transition: all .2s; border: none; cursor: pointer; }
        .btn-primary { background: #6366f1; color: white; }
        .btn-primary:hover { background: #5558e0; }
        .btn-ghost { background: #1e293b; color: #94a3b8; border: 1px solid #334155; }
        .btn-ghost:hover { background: #334155; }

        /* 进度条 */
        .progress-wrap { margin-bottom: 20px; }
        .progress-bar { height: 6px; background: #1e293b; border-radius: 3px; overflow: hidden; }
        .progress-fill { height: 100%; background: linear-gradient(90deg, #6366f1, #818cf8); border-radius: 3px; transition: width .3s ease; width: 0%; }
        .progress-text { display: flex; justify-content: space-between; font-size: 12px; color: #64748b; margin-top: 6px; }

        /* 检测终端 */
        .terminal { background: #1e293b; border-radius: 12px; overflow: hidden; border: 1px solid #334155; }
        .terminal-header { background: #334155; padding: 10px 16px; display: flex; align-items: center; gap: 8px; }
        .terminal-header .dot { width: 12px; height: 12px; border-radius: 50%; }
        .dot-red { background: #ef4444; }
        .dot-yellow { background: #f59e0b; }
        .dot-green { background: #22c55e; }
        .terminal-header .label { font-size: 13px; color: #94a3b8; margin-left: 8px; }
        .terminal-body { padding: 16px; max-height: 600px; overflow-y: auto; }
        .terminal-body::-webkit-scrollbar { width: 6px; }
        .terminal-body::-webkit-scrollbar-track { background: transparent; }
        .terminal-body::-webkit-scrollbar-thumb { background: #475569; border-radius: 3px; }

        /* 检测项 */
        .check-category { font-size: 12px; color: #64748b; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; padding: 12px 0 6px; border-top: 1px solid #334155; margin-top: 12px; }
        .check-category:first-child { border-top: none; margin-top: 0; padding-top: 0; }
        .check-row { display: flex; align-items: flex-start; gap: 10px; padding: 6px 0; font-size: 13px; line-height: 1.6; opacity: 0; transform: translateX(-8px); transition: all .3s ease; }
        .check-row.visible { opacity: 1; transform: translateX(0); }
        .check-row .status-icon { flex-shrink: 0; width: 20px; text-align: center; font-size: 14px; margin-top: 1px; }
        .check-row .status-icon.checking { color: #64748b; }
        .check-row .status-icon.ok { color: #22c55e; }
        .check-row .status-icon.fixed { color: #f59e0b; }
        .check-row .status-icon.warning { color: #f59e0b; }
        .check-row .status-icon.error { color: #ef4444; }
        .check-row .name { color: #cbd5e1; }
        .check-row .detail { color: #64748b; font-size: 12px; }
        .check-row .detail.error-text { color: #fca5a5; }
        .check-row .detail.fixed-text { color: #fcd34d; }
        .check-row .detail.warning-text { color: #fcd34d; }

        /* 检查中动画 */
        @keyframes spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
        .ti-spin { animation: spin 0.8s linear infinite; display: inline-block; }

        /* 汇总卡片 */
        .summary { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-top: 20px; opacity: 0; transition: opacity .4s; }
        .summary.visible { opacity: 1; }
        .summary-card { background: #1e293b; border: 1px solid #334155; border-radius: 10px; padding: 16px; text-align: center; }
        .summary-card .num { font-size: 28px; font-weight: 700; }
        .summary-card .label { font-size: 12px; color: #64748b; margin-top: 4px; }
        .summary-card.ok .num { color: #22c55e; }
        .summary-card.fixed .num { color: #f59e0b; }
        .summary-card.warning .num { color: #f59e0b; }
        .summary-card.error .num { color: #ef4444; }

        .bottom-actions { display: flex; gap: 12px; justify-content: center; margin-top: 24px; opacity: 0; transition: opacity .4s; }
        .bottom-actions.visible { opacity: 1; }
    </style>
</head>
<body>
    <div class="container">
        <div class="topbar">
            <div class="title">
                <i class="ti ti-health-recognition icon"></i>
                系统检测结果
            </div>
            <div class="actions">
                <a href="/install/upgrade_v2.php" class="btn btn-primary">
                    <i class="ti ti-refresh"></i> 重新检测
                </a>
                <a href="/admin/" class="btn btn-ghost">
                    <i class="ti ti-dashboard"></i> 返回后台
                </a>
            </div>
        </div>

        <div class="progress-wrap">
            <div class="progress-bar">
                <div class="progress-fill" id="progressFill"></div>
            </div>
            <div class="progress-text">
                <span id="progressLabel">准备检测...</span>
                <span id="progressCount">0 / <?= $totalCount ?></span>
            </div>
        </div>

        <div class="terminal">
            <div class="terminal-header">
                <span class="dot dot-red"></span>
                <span class="dot dot-yellow"></span>
                <span class="dot dot-green"></span>
                <span class="label">检测日志</span>
            </div>
            <div class="terminal-body" id="terminalBody">
                <?php foreach ($categories as $catName => $catItems): ?>
                <div class="check-category"><?= htmlspecialchars($catName) ?></div>
                <?php foreach ($catItems as $item): ?>
                <div class="check-row" data-status="<?= $item['status'] ?>" data-detail="<?= htmlspecialchars($item['detail']) ?>">
                    <span class="status-icon checking"><i class="ti ti-loader ti-spin"></i></span>
                    <span class="name"><?= htmlspecialchars($item['name']) ?></span>
                    <?php if (!empty($item['detail'])): ?>
                    <span class="detail detail-text <?= $item['status'] === 'error' ? 'error-text' : ($item['status'] === 'fixed' ? 'fixed-text' : ($item['status'] === 'warning' ? 'warning-text' : '')) ?>"><?= htmlspecialchars($item['detail']) ?></span>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="summary" id="summary">
            <div class="summary-card ok">
                <div class="num"><?= $passCount ?></div>
                <div class="label">通过</div>
            </div>
            <div class="summary-card fixed">
                <div class="num"><?= $fixedCount ?></div>
                <div class="label">已修复</div>
            </div>
            <div class="summary-card warning">
                <div class="num"><?= $warningCount ?></div>
                <div class="label">警告</div>
            </div>
            <div class="summary-card error">
                <div class="num"><?= $errorCount ?></div>
                <div class="label">错误</div>
            </div>
        </div>

        <div class="bottom-actions" id="bottomActions">
            <a href="/install/upgrade_v2.php" class="btn btn-primary">
                <i class="ti ti-refresh"></i> 重新检测
            </a>
            <a href="/admin/" class="btn btn-ghost">
                <i class="ti ti-dashboard"></i> 返回后台
            </a>
        </div>
    </div>

    <script>
        (function() {
            var rows = document.querySelectorAll('.check-row');
            var total = rows.length;
            var index = 0;
            var progressFill = document.getElementById('progressFill');
            var progressLabel = document.getElementById('progressLabel');
            var progressCount = document.getElementById('progressCount');
            var summary = document.getElementById('summary');
            var bottomActions = document.getElementById('bottomActions');

            var statusIcons = {
                'ok': '<i class="ti ti-check" style="font-size:16px;"></i>',
                'fixed': '<i class="ti ti-tools" style="font-size:14px;"></i>',
                'warning': '<i class="ti ti-alert-triangle" style="font-size:14px;"></i>',
                'error': '<i class="ti ti-x" style="font-size:16px;"></i>',
            };

            var statusLabels = {
                'ok': '通过',
                'fixed': '已修复',
                'warning': '警告',
                'error': '错误',
            };

            function revealNext() {
                if (index >= total) {
                    // 全部完成
                    progressFill.style.width = '100%';
                    progressLabel.textContent = '检测完成';
                    progressCount.textContent = total + ' / ' + total;
                    summary.classList.add('visible');
                    setTimeout(function() {
                        bottomActions.classList.add('visible');
                    }, 200);
                    return;
                }

                var row = rows[index];
                var status = row.dataset.status;

                // 先显示"正在检测..."
                row.classList.add('visible');
                progressLabel.textContent = '正在检测: ' + row.querySelector('.name').textContent;
                progressCount.textContent = (index + 1) + ' / ' + total;
                progressFill.style.width = ((index + 1) / total * 100) + '%';

                // 短暂延迟后显示结果
                setTimeout(function() {
                    var iconEl = row.querySelector('.status-icon');
                    iconEl.className = 'status-icon ' + status;
                    iconEl.innerHTML = statusIcons[status] || statusIcons['ok'];

                    index++;
                    // 下一项
                    setTimeout(revealNext, 80 + Math.random() * 120);
                }, 150 + Math.random() * 200);
            }

            // 启动
            setTimeout(revealNext, 300);
        })();
    </script>
</body>
</html>
<?php
// 如果还有未关闭的输出缓冲，确保刷新
if (ob_get_level() > 0) {
    ob_end_flush();
}
?>