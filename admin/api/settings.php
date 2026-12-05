<?php
/**
 * 基础设置接口（JSON）
 *
 * 行为对齐原 admin/settings.php 的核心 Tab：
 *   - general（基础信息 + 日志设置）
 *   - submit（收录设置，核心自带）
 *   - rewrite（伪静态设置，核心自带）
 *   - sitemap（网站地图，核心 SEO 引擎）
 *   - blacklist（黑名单，核心安全能力）
 *   - password（修改密码）
 * 广告位 / 友链收录 / 邮箱通知等由插件通过 admin_settings_tabs 钩子注入，
 * 入口在侧边栏「扩展设置」（embed.php?settings=1），不再混入本页 Tab。
 * 本接口仍返回 hasExtSettings 标志，供前端按需判断。
 *
 * GET   ?action=general          读取全部核心设置（基础信息 / 日志 / 收录 / 伪静态 / 网站地图 / 黑名单统计）
 * GET   ?action=blacklist_list   黑名单列表（NAV.table 远程分页契约）
 * POST  action=save_general      保存基础信息 + 日志设置
 * POST  action=save_submit       保存收录设置
 * POST  action=save_rewrite      保存伪静态设置
 * POST  action=generate_sitemap  手动重新生成 Sitemap
 * POST  action=bl_toggle_all_ip  全局 IP 屏蔽开关
 * POST  action=bl_add            添加黑名单
 * POST  action=bl_delete         删除单条黑名单
 * POST  action=bl_batch_delete   批量删除黑名单
 * POST  action=password          修改密码
 */
require_once __DIR__ . '/../bootstrap.php';
pearRequireLoginApi();

$settingsModel = new SettingsModel();
$authModel = new AuthModel();

// 日志频道分组（与原 admin/settings.php 一致）
$logChannelGroups = [
    '虫洞联盟' => [
        'wormhole_join'    => '虫洞上报 / 加入联盟',
        'wormhole_check'   => '虫洞每日检测',
        'wormhole_model'   => '虫洞模型操作',
        'wormhole_display' => '联盟成员列表展示',
    ],
    '友链自动收录' => [
        'autolink' => '自动收录全流程',
    ],
    '安全风控' => [
        'security_ratelimit' => '频率限制拦截',
        'security_csrf'      => 'CSRF 校验失败',
        'security_referer'   => 'Referer 校验失败',
    ],
    '跳转与 API' => [
        'go_jump'  => '跳转请求（go.php）',
        'api_5118' => '5118 权重 API 调用',
        'api_tdk'  => 'TDK 抓取 API',
        'open_api' => '开放 API（open/*）调用审计',
    ],
    '后台管理审计' => [
        'admin_auth'      => '后台登录 / 登出 / 改密',
        'admin_site'      => '站点增删改审',
        'admin_category'  => '分类增删改排序',
        'admin_feature'   => '推荐位设置',
        'admin_blacklist' => '黑名单管理',
        'admin_setting'   => '系统设置修改',
        'admin_wormhole'  => '虫洞管理操作',
        'admin_api_key'   => 'API Key 管理',
    ],
    '系统与数据库' => [
        'database_error'   => 'SQL 执行失败',
        'plugin_error'     => '插件运行错误',
        'plugin_info'      => '插件安装 / 启用信息',
        'plugin_uninstall' => '插件卸载记录',
        'search_fallback'  => '搜索回退（FULLTEXT 不可用）',
    ],
];
$logChannels = [];
foreach ($logChannelGroups as $channels) {
    foreach ($channels as $ch => $label) {
        $logChannels[] = $ch;
    }
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

// ===================== GET =====================
if ($method === 'GET') {
    // ---- 黑名单列表（NAV.table 远程分页契约）----
    if (($_GET['action'] ?? '') === 'blacklist_list') {
        $blModel  = new BlacklistModel();
        $blType   = Security::enum($_GET['bl_type'] ?? '', ['ip', 'domain'], '');
        $blSearch = Security::cleanString($_GET['bl_search'] ?? '', 60);
        $page     = max(1, Security::int($_GET['page'] ?? 1));
        $perPage  = max(1, min(100, Security::int($_GET['limit'] ?? 20)));
        $tableOk  = true;
        try {
            Database::queryOne("SELECT 1 FROM " . Database::table('blacklist') . " LIMIT 1");
        } catch (\Throwable $e) {
            $tableOk = false;
        }
        if (!$tableOk) {
            pearJson(['code' => 0, 'success' => true, 'data' => [], 'count' => 0, 'total' => 0, 'pages' => 1, 'needUpgrade' => true]);
        }
        $list = $blModel->getAll($blType, $blSearch, $page, $perPage);
        pearJson([
            'code'    => 0,
            'success' => true,
            'data'    => $list['items'],
            'count'   => (int)$list['total'],
            'total'   => (int)$list['total'],
            'pages'   => max(1, (int)$list['totalPages']),
        ]);
    }

    // ---- 收录设置（核心自带）----
    $navCategories = (new CategoryModel())->getAll();
    $cats = [];
    foreach ($navCategories as $cat) {
        $cats[] = [
            'id'         => (int)$cat['id'],
            'name'       => $cat['name'],
            'site_count' => (int)($cat['site_count'] ?? 0),
        ];
    }
    $submitCatIds = [];
    foreach (explode(',', setting('submit_category_ids', '')) as $cid) {
        $cid = (int)trim($cid);
        if ($cid > 0) $submitCatIds[] = $cid;
    }
    $submit = [
        'enable_submit'           => setting('enable_submit', '1') === '1',
        'need_review'             => setting('need_review', '1') === '1',
        'show_weight'             => setting('show_weight', '1') === '1',
        'submit_require_category' => setting('submit_require_category', '1') === '1',
        'submit_default_category' => (int)setting('submit_default_category', 0),
        'submit_category_ids'     => $submitCatIds,
        'submit_rate_limit'       => (int)setting('submit_rate_limit', 5),
        'submit_tdk_rate_limit'   => (int)setting('submit_tdk_rate_limit', 10),
        'submit_dedup'            => setting('submit_dedup', '1') === '1',
        'submit_rules'            => setting('submit_rules', ''),
        'api_key_5118'            => setting('api_key_5118', ''),
    ];

    // ---- 伪静态设置（核心）----
    $rewriteConfig = Rewrite::getConfig();
    $urlItems = Rewrite::getUrlItems();
    $coreItems = [];
    $pluginGroups = [];
    foreach ($urlItems as $key => $item) {
        $node = [
            'key'          => $key,
            'label'        => $item['label'] ?? $key,
            'placeholders' => $item['placeholders'] ?? '',
            'default'      => $item['default'] ?? '',
            'value'        => $rewriteConfig[$key] ?? '',
        ];
        if (!empty($item['plugin'])) {
            $g = ($item['group'] ?? '') !== '' ? $item['group'] : '其他插件';
            $pluginGroups[$g][] = $node;
        } else {
            $coreItems[] = $node;
        }
    }
    $rewrite = [
        'mode'         => $rewriteConfig['mode'] ?? 'dynamic',
        'coreItems'    => $coreItems,
        'pluginGroups' => $pluginGroups,
        'htaccess'     => Rewrite::generateHtaccess(),
        'nginx'        => Rewrite::generateNginx(),
    ];

    // ---- 网站地图（核心 SEO 引擎）----
    $sitemapModel  = new SitemapModel();
    $sitemapStatus = $sitemapModel->getStatus();
    $sitemapUrl    = $sitemapModel->getSitemapUrl();
    $sitemap = [
        'status'   => $sitemapStatus,
        'url'      => $sitemapUrl,
        'robots'   => str_replace('sitemap.xml', 'robots.txt', $sitemapUrl),
    ];

    // ---- 黑名单统计（核心安全能力）----
    $blStats   = ['ip_count' => 0, 'domain_count' => 0, 'total_count' => 0];
    $blTableOk = true;
    try {
        Database::queryOne("SELECT 1 FROM " . Database::table('blacklist') . " LIMIT 1");
        $blStats = (new BlacklistModel())->getStats();
    } catch (\Throwable $e) {
        $blTableOk = false;
    }
    $blacklist = [
        'tableOk'    => $blTableOk,
        'stats'      => $blStats,
        'blockAllIp' => setting('block_all_ip', '0') === '1',
    ];

    $groups = [];
    foreach ($logChannelGroups as $title => $channels) {
        $items = [];
        foreach ($channels as $chKey => $chLabel) {
            $items[] = ['key' => $chKey, 'label' => $chLabel, 'on' => setting('log_' . $chKey, '1') === '1'];
        }
        $groups[] = ['title' => $title, 'channels' => $items];
    }

    pearJson([
        'success' => true,
        'data' => [
            'site_name'         => setting('site_name'),
            // 优先回显已保存的值；没有保存过就回显实际可访问地址（而不是 config 里可能过期的常量）
            'site_url'          => setting('site_url') ?: getSiteUrl(),
            'site_slogan'       => setting('site_slogan'),
            'seo_title'         => setting('seo_title'),
            'seo_description'   => setting('seo_description'),
            'seo_keywords'      => setting('seo_keywords'),
            'site_footer'       => setting('site_footer'),
            'home_featured_count' => (int)setting('home_featured_count', 6),
            'home_category_count' => (int)setting('home_category_count', 11),
            'home_per_category'   => (int)setting('home_per_category', 12),
            'default_per_page'  => (int)setting('default_per_page', 12),
            'session_timeout'   => (int)setting('session_timeout', 3600),
            'enable_captcha'    => setting('enable_captcha') === '1',
            'debug_mode'        => setting('debug_mode') === '1',
            'log_global'        => setting('log_global', '1') === '1',
            'logGroups'         => $groups,
            // 核心自带的 4 个设置 Tab（收录 / 伪静态 / 网站地图 / 黑名单），一比一对齐 admin/settings.php
            'submit'            => $submit,
            'cats'              => $cats,
            'rewrite'           => $rewrite,
            'sitemap'           => $sitemap,
            'blacklist'         => $blacklist,
            // 是否存在插件注入的扩展设置 Tab（广告 / 友链收录 / 邮箱通知等）。
            // 有则由侧边栏「扩展设置」入口以整页打开 embed.php?settings=1。
            'hasExtSettings'    => Plugin::hasHook('admin_settings_tabs'),
        ],
    ]);
}

// ===================== POST =====================
if ($method !== 'POST') {
    pearJson(['success' => false, 'message' => '请求方法不允许'], 405);
}

pearVerifyCsrf();
$action = $_POST['action'] ?? '';
$adminId = $_SESSION['admin_id'] ?? '未知';
$ip = Security::getClientIP();

switch ($action) {
    case 'save_general':
        $data = [
            'site_name'        => Security::cleanString($_POST['site_name'] ?? '', 100),
            'site_url'         => Security::cleanString($_POST['site_url'] ?? '', 200),
            'site_slogan'      => Security::cleanString($_POST['site_slogan'] ?? '', 200),
            'seo_title'        => Security::cleanString($_POST['seo_title'] ?? '', 100),
            'seo_description'  => Security::cleanString($_POST['seo_description'] ?? '', 300),
            'seo_keywords'     => Security::cleanString($_POST['seo_keywords'] ?? '', 300),
            'site_footer'      => Security::cleanHtml($_POST['site_footer'] ?? '', 2000),
            'default_per_page'  => max(6, min(60, Security::int($_POST['default_per_page'] ?? 12))),
            'session_timeout'   => max(300, Security::int($_POST['session_timeout'] ?? 3600)),
            'home_featured_count' => max(1, min(50, Security::int($_POST['home_featured_count'] ?? 6))),
            'home_category_count' => max(1, min(50, Security::int($_POST['home_category_count'] ?? 11))),
            'home_per_category'   => max(1, min(50, Security::int($_POST['home_per_category'] ?? 12))),
            'debug_mode'       => isset($_POST['debug_mode']) ? '1' : '0',
            'enable_captcha'   => isset($_POST['enable_captcha']) ? '1' : '0',
        ];
        // 日志总开关 + 频道开关：仅在提交总开关时同步各频道（与原逻辑一致）
        $data['log_global'] = isset($_POST['log_global']) ? '1' : '0';
        if (isset($_POST['log_global'])) {
            foreach ($logChannels as $ch) {
                $data['log_' . $ch] = isset($_POST['log_' . $ch]) ? '1' : '0';
            }
        }
        $settingsModel->setMany($data);
        SettingsModel::clearCache();
        Logger::log('admin_setting', "[Pear] 修改基础设置 admin_id={$adminId} IP={$ip}");
        pearJson(['success' => true, 'message' => '基础设置已保存']);

    case 'save_submit':
        // 收录设置（核心自带功能，逻辑对齐 admin/settings.php section=submit）
        $categoryIds = [];
        if (!empty($_POST['submit_category_ids']) && is_array($_POST['submit_category_ids'])) {
            foreach ($_POST['submit_category_ids'] as $cid) {
                $cid = (int)$cid;
                if ($cid > 0) $categoryIds[] = $cid;
            }
        }
        $submitData = [
            'enable_submit'           => isset($_POST['enable_submit']) ? '1' : '0',
            'need_review'             => isset($_POST['need_review']) ? '1' : '0',
            'show_weight'             => isset($_POST['show_weight']) ? '1' : '0',
            'submit_require_category' => isset($_POST['submit_require_category']) ? '1' : '0',
            'submit_default_category' => (string)max(0, Security::int($_POST['submit_default_category'] ?? 0)),
            'submit_category_ids'     => implode(',', $categoryIds),
            'submit_rate_limit'       => (string)max(0, min(1440, Security::int($_POST['submit_rate_limit'] ?? 5))),
            'submit_tdk_rate_limit'   => (string)max(0, min(200, Security::int($_POST['submit_tdk_rate_limit'] ?? 10))),
            'submit_dedup'            => isset($_POST['submit_dedup']) ? '1' : '0',
            'submit_rules'            => Security::normalizeHtml($_POST['submit_rules'] ?? '', 20000),
            'api_key_5118'            => Security::cleanString($_POST['api_key_5118'] ?? '', 200),
        ];
        $settingsModel->setMany($submitData);
        SettingsModel::clearCache();
        Logger::log('admin_setting', "修改收录设置 admin_id={$adminId} IP={$ip}");
        pearJson(['success' => true, 'message' => '收录设置已保存']);

    case 'save_rewrite':
        // 伪静态设置（核心功能，逻辑对齐 admin/settings.php section=rewrite）
        $rewriteData = [
            'mode' => Security::enum($_POST['rewrite_mode'] ?? 'dynamic', ['dynamic', 'rewrite', 'index'], 'dynamic'),
        ];
        foreach (array_keys(Rewrite::getUrlItems()) as $key) {
            $rewriteData[$key] = Security::cleanString($_POST['url_format_' . $key] ?? '', 200);
        }
        Rewrite::saveConfig($rewriteData);
        SettingsModel::clearCache();
        Logger::log('admin_setting', "修改伪静态 admin_id={$adminId} IP={$ip} mode={$rewriteData['mode']}");
        pearJson(['success' => true, 'message' => '伪静态设置已保存']);

    case 'generate_sitemap':
        // 网站地图：手动重新生成（核心 SEO 引擎，逻辑对齐 admin/settings.php section=sitemap）
        try {
            $result = (new SitemapModel())->generate();
            if (!empty($result['success'])) {
                Logger::log('admin_setting', "手动生成Sitemap admin_id={$adminId} IP={$ip} urls={$result['url_count']}");
                pearJson(['success' => true, 'message' => "Sitemap 已重新生成，共 {$result['url_count']} 个 URL"]);
            }
            Logger::log('admin_setting', "生成Sitemap失败 admin_id={$adminId} IP={$ip} error=" . ($result['error'] ?? ''));
            pearJson(['success' => false, 'message' => 'Sitemap 生成失败：' . ($result['error'] ?? '未知错误')]);
        } catch (\Throwable $e) {
            pearJson(['success' => false, 'message' => '生成异常: ' . $e->getMessage()]);
        }
        break;

    case 'bl_toggle_all_ip':
        // 全局 IP 屏蔽开关（核心安全能力，逻辑对齐 bl_action=toggle_block_all_ip）
        $newValue = in_array($_POST['block_all_ip'] ?? '0', ['0', '1'], true) ? $_POST['block_all_ip'] : '0';
        Database::execute(
            "INSERT INTO " . Database::table('settings') . " (setting_key, setting_value) VALUES ('block_all_ip', ?) ON DUPLICATE KEY UPDATE setting_value = ?",
            [$newValue, $newValue]
        );
        SettingsModel::clearCache();
        $statusText = $newValue === '1' ? '开启' : '关闭';
        Logger::log('admin_blacklist', "全局IP屏蔽{$statusText} admin_id={$adminId} IP={$ip}");
        pearJson(['success' => true, 'message' => "全局 IP 屏蔽已{$statusText}"]);

    case 'bl_add':
        // 添加黑名单（自动识别 IP / 域名，逻辑对齐 bl_action=add）
        $blModel = new BlacklistModel();
        $input  = trim((string)($_POST['values'] ?? ''));
        $remark = Security::cleanString($_POST['remark'] ?? '', 200);
        if ($input === '') {
            Logger::log('admin_blacklist', "添加黑名单失败 admin_id={$adminId} IP={$ip} 原因=输入为空");
            pearJson(['success' => false, 'message' => '请输入要屏蔽的 IP 或域名']);
        }
        $result = $blModel->addBatchAuto($input, $remark, (int)$adminId);
        $parts = [];
        if ($result['added'] > 0)   $parts[] = "成功添加 {$result['added']} 条";
        if ($result['skipped'] > 0) $parts[] = "跳过 {$result['skipped']} 条（已存在）";
        if ($result['failed'] > 0)  $parts[] = "失败 {$result['failed']} 条";
        $msg = implode('，', $parts);
        if ($result['added'] === 0 && $result['skipped'] === 0) {
            Logger::log('admin_blacklist', "添加黑名单失败 admin_id={$adminId} IP={$ip} 原因={$msg}");
            pearJson(['success' => false, 'message' => $msg ?: '添加失败']);
        }
        Logger::log('admin_blacklist', "添加黑名单 admin_id={$adminId} IP={$ip} {$msg}");
        pearJson(['success' => true, 'message' => $msg]);

    case 'bl_delete':
        // 删除单条黑名单（逻辑对齐 bl_action=delete）
        $blModel = new BlacklistModel();
        $id = Security::int($_POST['id'] ?? 0);
        if ($id > 0 && $blModel->delete($id)) {
            Logger::log('admin_blacklist', "删除黑名单 admin_id={$adminId} IP={$ip} id={$id}");
            pearJson(['success' => true, 'message' => '黑名单记录已删除']);
        }
        Logger::log('admin_blacklist', "删除黑名单失败 admin_id={$adminId} IP={$ip} id={$id}");
        pearJson(['success' => false, 'message' => '删除失败']);

    case 'bl_batch_delete':
        // 批量删除黑名单（逻辑对齐 bl_action=batch_delete）
        $ids = $_POST['ids'] ?? [];
        if (!empty($ids) && is_array($ids)) {
            $count = (new BlacklistModel())->deleteBatch($ids);
            Logger::log('admin_blacklist', "批量删除黑名单 admin_id={$adminId} IP={$ip} count={$count}");
            pearJson(['success' => true, 'message' => "已批量删除 {$count} 条记录"]);
        }
        Logger::log('admin_blacklist', "批量删除黑名单失败 admin_id={$adminId} IP={$ip} 原因=未选择记录");
        pearJson(['success' => false, 'message' => '请选择要删除的记录']);

    case 'password':
        $oldPassword = $_POST['old_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        $admin = $authModel->getById((int)$adminId);

        if (!$admin || !password_verify($oldPassword, $admin['password_hash'])) {
            Logger::log('admin_auth', "[Pear] 修改密码失败 admin_id={$adminId} IP={$ip} 原因=原密码不正确");
            pearJson(['success' => false, 'message' => '原密码不正确']);
        }
        if ($newPassword !== $confirmPassword) {
            Logger::log('admin_auth', "[Pear] 修改密码失败 admin_id={$adminId} IP={$ip} 原因=两次输入不一致");
            pearJson(['success' => false, 'message' => '两次输入的新密码不一致']);
        }
        if (!Security::validatePasswordStrength($newPassword)) {
            Logger::log('admin_auth', "[Pear] 修改密码失败 admin_id={$adminId} IP={$ip} 原因=密码强度不足");
            pearJson(['success' => false, 'message' => '密码强度不足：至少8位，须包含字母和数字']);
        }
        $authModel->updatePassword((int)$adminId, $newPassword);
        Logger::log('admin_auth', "[Pear] 修改密码成功 admin_id={$adminId} IP={$ip}");
        pearJson(['success' => true, 'message' => '密码修改成功']);

    default:
        pearJson(['success' => false, 'message' => '未知操作'], 400);
}
