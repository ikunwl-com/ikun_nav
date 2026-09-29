<?php
/**
 * 后台基础设置
 */
require_once __DIR__ . '/bootstrap.php';
$currentPage = 'settings';

$settingsModel = new SettingsModel();
$authModel = new AuthModel();

$msg = '';
$msgType = 'success';

// ========== 日志频道（基础信息 - 日志设置） ==========
// 频道列表 = 核心频道（Logger::coreChannels()）+ 插件注册（log_channels 过滤器）+ 自动识别
// 此处不写死任何频道，插件频道由插件自己声明，见 data/docs/log-guide.md
$logChannelGroups = Logger::coreChannels();

// 插件可用 log_channels 过滤器注册自己的频道（见 data/docs/log-guide.md）
// 插件返回非数组时忽略，保留内置列表，避免整个设置页挂掉
$filteredGroups = Plugin::filter('log_channels', $logChannelGroups);
if (is_array($filteredGroups)) {
    $logChannelGroups = $filteredGroups;
}

$logChannels = [];
foreach ($logChannelGroups as $channels) {
    foreach ($channels as $ch => $label) {
        $logChannels[] = $ch;
    }
}

// 自动发现：扫描最近 7 天日志目录里实际出现过的频道文件，
// 未登记的一律归入「插件 · 自动识别」，这样即便插件没写钩子也能在后台关掉它
$autoChannels = [];
$logBaseDir = __DIR__ . '/../data/logs';
if (is_dir($logBaseDir)) {
    for ($i = 0; $i < 7; $i++) {
        $dayDir = $logBaseDir . '/' . date('Ymd', strtotime("-{$i} days"));
        if (!is_dir($dayDir)) continue;
        $files = glob($dayDir . '/*.log') ?: [];
        foreach ($files as $file) {
            $ch = basename($file, '.log');
            if ($ch !== '' && !in_array($ch, $logChannels, true)) {
                $autoChannels[$ch] = $ch . '（自动识别）';
            }
        }
    }
}
if ($autoChannels) {
    ksort($autoChannels);
    $logChannelGroups['插件 · 自动识别'] = $autoChannels;
    $logChannels = array_merge($logChannels, array_keys($autoChannels));
}

// ========== POST 保存设置 ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        redirect('/admin/settings.php?msg=csrf&tab=' . urlencode($_POST['tab'] ?? 'general'));
    }

    $adminId = $_SESSION['admin_id'] ?? '未知';
    $ip = Security::getClientIP();
    $section = $_POST['section'] ?? '';

    switch ($section) {
        case 'general':
            $data = [
                'site_name' => Security::cleanString($_POST['site_name'] ?? '', 100),
                'site_url' => Security::cleanString($_POST['site_url'] ?? '', 200),
                'site_slogan' => Security::cleanString($_POST['site_slogan'] ?? '', 200),
                'seo_title' => Security::cleanString($_POST['seo_title'] ?? '', 100),
                'seo_description' => Security::cleanString($_POST['seo_description'] ?? '', 300),
                'seo_keywords' => Security::cleanString($_POST['seo_keywords'] ?? '', 300),
                'site_footer' => Security::normalizeHtml($_POST['site_footer'] ?? '', 2000),
                'default_per_page' => max(6, min(60, Security::int($_POST['default_per_page'] ?? 12))),
                'debug_mode' => isset($_POST['debug_mode']) ? '1' : '0',
                'session_timeout' => max(300, Security::int($_POST['session_timeout'] ?? 3600)),
                'enable_captcha' => isset($_POST['enable_captcha']) ? '1' : '0',
            ];

            // 日志设置：总开关 + 频道独立开关
            // 总开关关闭时不改动各频道开关值（保留原配置，重新开启后仍生效）
            $data['log_global'] = isset($_POST['log_global']) ? '1' : '0';
            if (isset($_POST['log_global'])) {
                foreach ($logChannels as $ch) {
                    $data['log_' . $ch] = isset($_POST['log_' . $ch]) ? '1' : '0';
                }
            }
            $settingsModel->setMany($data);
            Logger::log('admin_setting', "修改基础设置 admin_id={$adminId} IP={$ip}");
            $msg = '基础设置已保存';
            break;

        case 'submit':
            // 收录设置（核心自带功能，2026-09-20 从 submit 插件收回）
            // 旧版分布在 9 条 plugin_submit_* 配置里，现统一使用下面的核心键，
            // 迁移由 install/upgrade_v2.php 的「收录配置迁移」一次性完成。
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
                // 重复域名拦截：同域名已存在 published/pending 记录时拒绝写入
                'submit_dedup'            => isset($_POST['submit_dedup']) ? '1' : '0',
                'submit_rules'            => Security::normalizeHtml($_POST['submit_rules'] ?? '', 20000),
                // 5118 API Key（权重查询）原在「基础信息」，随收录功能一并归入此处
                'api_key_5118'            => Security::cleanString($_POST['api_key_5118'] ?? '', 200),
            ];
            $settingsModel->setMany($submitData);
            Logger::log('admin_setting', "修改收录设置 admin_id={$adminId} IP={$ip}");
            $msg = '收录设置已保存';
            break;

        case 'rewrite':
            // 伪静态设置（核心功能，配置项：rewrite_mode + url_format_*）
            $rewriteData = [
                'mode' => Security::enum($_POST['rewrite_mode'] ?? 'dynamic', ['dynamic', 'rewrite', 'index'], 'dynamic'),
            ];
            // 动态遍历当前活跃路由项（核心固定路由 + 已启用插件注册的路由）
            foreach (array_keys(Rewrite::getUrlItems()) as $key) {
                $rewriteData[$key] = Security::cleanString($_POST['url_format_' . $key] ?? '', 200);
            }
            Rewrite::saveConfig($rewriteData);
            SettingsModel::clearCache();
            Logger::log('admin_setting', "修改伪静态 admin_id={$adminId} IP={$ip} mode={$rewriteData['mode']}");
            $msg = '伪静态设置已保存';
            break;

        case 'sitemap':
            // 网站地图：手动重新生成 sitemap.xml / robots.txt（核心 SEO 引擎）
            try {
                $sitemap = new SitemapModel();
                $result = $sitemap->generate();
                if (!empty($result['success'])) {
                    Logger::log('admin_setting', "手动生成Sitemap admin_id={$adminId} IP={$ip} urls={$result['url_count']}");
                    $msg = "Sitemap 已重新生成，共 {$result['url_count']} 个 URL";
                } else {
                    Logger::log('admin_setting', "生成Sitemap失败 admin_id={$adminId} IP={$ip} error=" . ($result['error'] ?? ''));
                    $msg = 'Sitemap 生成失败：' . ($result['error'] ?? '未知错误');
                    $msgType = 'error';
                }
            } catch (\Exception $e) {
                $msg = '生成异常: ' . $e->getMessage();
                $msgType = 'error';
            }
            break;

        case 'blacklist':
            // 黑名单（核心安全能力）：拦截提交收录 / 友链自动收录 / 虫洞自动加入的 IP 与域名
            // 以前这套 UI 挂在虫洞插件里，导致"关掉插件就管不了黑名单"，现在回到核心
            $blacklist = new BlacklistModel();
            $blAction  = $_POST['bl_action'] ?? '';

            if ($blAction === 'toggle_block_all_ip') {
                $newValue = in_array($_POST['block_all_ip'] ?? '0', ['0', '1'], true) ? $_POST['block_all_ip'] : '0';
                Database::execute(
                    "INSERT INTO " . Database::table('settings') . " (setting_key, setting_value) VALUES ('block_all_ip', ?) ON DUPLICATE KEY UPDATE setting_value = ?",
                    [$newValue, $newValue]
                );
                SettingsModel::clearCache();
                $statusText = $newValue === '1' ? '开启' : '关闭';
                Logger::log('admin_blacklist', "全局IP屏蔽{$statusText} admin_id={$adminId} IP={$ip}");
                $msg = "全局 IP 屏蔽已{$statusText}";
            } elseif ($blAction === 'add') {
                $input  = trim($_POST['values'] ?? '');
                $remark = Security::cleanString($_POST['remark'] ?? '', 200);
                if ($input === '') {
                    $msg = '请输入要屏蔽的 IP 或域名';
                    $msgType = 'error';
                    Logger::log('admin_blacklist', "添加黑名单失败 admin_id={$adminId} IP={$ip} 原因=输入为空");
                } else {
                    $result = $blacklist->addBatchAuto($input, $remark, (int)$adminId);
                    $parts = [];
                    if ($result['added'] > 0)   $parts[] = "成功添加 {$result['added']} 条";
                    if ($result['skipped'] > 0) $parts[] = "跳过 {$result['skipped']} 条（已存在）";
                    if ($result['failed'] > 0)  $parts[] = "失败 {$result['failed']} 条";
                    $msg = implode('，', $parts);
                    if ($result['added'] === 0 && $result['skipped'] === 0) {
                        $msgType = 'error';
                        Logger::log('admin_blacklist', "添加黑名单失败 admin_id={$adminId} IP={$ip} 原因={$msg}");
                    } else {
                        Logger::log('admin_blacklist', "添加黑名单 admin_id={$adminId} IP={$ip} {$msg}");
                    }
                }
            } elseif ($blAction === 'delete') {
                $id = Security::int($_POST['id'] ?? 0);
                if ($id > 0 && $blacklist->delete($id)) {
                    $msg = '黑名单记录已删除';
                    Logger::log('admin_blacklist', "删除黑名单 admin_id={$adminId} IP={$ip} id={$id}");
                } else {
                    $msg = '删除失败';
                    $msgType = 'error';
                    Logger::log('admin_blacklist', "删除黑名单失败 admin_id={$adminId} IP={$ip} id={$id}");
                }
            } elseif ($blAction === 'batch_delete') {
                $ids = $_POST['ids'] ?? [];
                if (!empty($ids) && is_array($ids)) {
                    $count = $blacklist->deleteBatch($ids);
                    $msg   = "已批量删除 {$count} 条记录";
                    Logger::log('admin_blacklist', "批量删除黑名单 admin_id={$adminId} IP={$ip} count={$count}");
                } else {
                    $msg = '请选择要删除的记录';
                    $msgType = 'error';
                    Logger::log('admin_blacklist', "批量删除黑名单失败 admin_id={$adminId} IP={$ip} 原因=未选择记录");
                }
            }
            break;

        case 'password':
            $oldPassword = $_POST['old_password'] ?? '';
            $newPassword = $_POST['new_password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';

            $admin = $authModel->getById($adminId);

            if (!$admin || !password_verify($oldPassword, $admin['password_hash'])) {
                $msg = '原密码不正确';
                $msgType = 'error';
                Logger::log('admin_auth', "修改密码失败 admin_id={$adminId} IP={$ip} 原因=原密码不正确");
            } elseif ($newPassword !== $confirmPassword) {
                $msg = '两次输入的新密码不一致';
                $msgType = 'error';
                Logger::log('admin_auth', "修改密码失败 admin_id={$adminId} IP={$ip} 原因=两次输入不一致");
            } elseif (!Security::validatePasswordStrength($newPassword)) {
                $msg = '密码强度不足：至少8位，须包含字母和数字';
                $msgType = 'error';
                Logger::log('admin_auth', "修改密码失败 admin_id={$adminId} IP={$ip} 原因=密码强度不足");
            } else {
                $authModel->updatePassword($adminId, $newPassword);
                $msg = '密码修改成功';
                Logger::log('admin_auth', "修改密码成功 admin_id={$adminId} IP={$ip}");
            }
            break;
    }

    // ========== PRG：保存后跳转 GET，避免刷新重复提交 ==========
    $tab = urlencode($_POST['tab'] ?? 'general');
    if ($msgType === 'success') {
        redirect('/admin/settings.php?tab=' . $tab . '&ok=' . urlencode($msg));
    } else {
        redirect('/admin/settings.php?tab=' . $tab . '&err=' . urlencode($msg));
    }
}

// ========== GET 参数处理（PRG 跳转后的消息显示）==========
if (isset($_GET['ok'])) {
    $msg = Security::cleanString($_GET['ok']);
    $msgType = 'success';
} elseif (isset($_GET['err'])) {
    $msg = Security::cleanString($_GET['err']);
    $msgType = 'error';
} elseif (isset($_GET['msg'])) {
    $getMsg = $_GET['msg'];
    if ($getMsg === 'csrf') {
        $msg = 'CSRF验证失败，请重试';
        $msgType = 'error';
    }
}

// ========== 收录设置（核心自带功能，Tab 内嵌）==========
$navCategories = (new CategoryModel())->getAll();

$submitCatIdsStr = setting('submit_category_ids', '');
$submitCatIds = [];
if ($submitCatIdsStr !== '') {
    foreach (explode(',', $submitCatIdsStr) as $cid) {
        $cid = (int)trim($cid);
        if ($cid > 0) $submitCatIds[] = $cid;
    }
}
$submitDefaultCategory = (int)setting('submit_default_category', 0);
$submitRequireCategory = setting('submit_require_category', '1') === '1';
$submitRateLimit       = (int)setting('submit_rate_limit', 5);
$submitTdkRateLimit    = (int)setting('submit_tdk_rate_limit', 10);
$submitRulesText       = setting('submit_rules', '');

// ========== 伪静态设置（核心功能，Tab 内嵌）==========
// 配置项仍存于 rewrite_mode / url_format_*，解析与生成由 core/Rewrite.php 提供
$rewriteConfig = Rewrite::getConfig();
// 动态列表：核心固定路由 + 已启用插件注册的路由（插件停用后对应输入框自动隐藏）
$urlItems = Rewrite::getUrlItems();
// 按分组归类：核心页面一组（默认展开），每个插件一组（默认收起，点标题展开）
$rewriteCoreItems  = [];
$rewritePluginGroups = [];
foreach ($urlItems as $key => $item) {
    if (!empty($item['plugin'])) {
        $g = ($item['group'] ?? '') !== '' ? $item['group'] : '其他插件';
        $rewritePluginGroups[$g][$key] = $item;
    } else {
        $rewriteCoreItems[$key] = $item;
    }
}

// ========== 网站地图（核心功能，Tab 内嵌）==========
$sitemapModel  = new SitemapModel();
$sitemapStatus = $sitemapModel->getStatus();
$sitemapUrl    = $sitemapModel->getSitemapUrl();
$robotsUrl     = str_replace('sitemap.xml', 'robots.txt', $sitemapUrl);

// ========== 黑名单（核心安全能力，Tab 内嵌）==========
// 所有收录入口（提交收录 / 友链自动收录 / 虫洞自动加入）统一走 BlacklistModel::screenRequest()
$blModel     = new BlacklistModel();
$blTableOk   = true;
try {
    Database::queryOne("SELECT 1 FROM " . Database::table('blacklist') . " LIMIT 1");
} catch (Throwable $e) {
    $blTableOk = false;
}
$blockAllIp = setting('block_all_ip', '0') === '1';
$blType     = Security::enum($_GET['bl_type'] ?? '', ['ip', 'domain'], '');
$blSearch   = Security::cleanString($_GET['bl_search'] ?? '', 60);
$blPage     = max(1, (int)($_GET['bl_page'] ?? 1));
$blStats    = $blTableOk ? $blModel->getStats() : ['ip_count' => 0, 'domain_count' => 0, 'total_count' => 0];
$blList     = $blTableOk
    ? $blModel->getAll($blType, $blSearch, $blPage, 20)
    : ['items' => [], 'total' => 0, 'page' => 1, 'perPage' => 20, 'totalPages' => 1];

$activeTab = Security::enum(
    $_GET['tab'] ?? ($_POST['tab'] ?? 'general'),
    ['general', 'submit', 'rewrite', 'sitemap', 'password', 'blacklist'],
    'general'
);

adminHeader('基础设置');
if ($msg) { adminAlert($msg, $msgType);
}

?>

<!-- Tab 导航：基础信息/伪静态/网站地图/修改密码为页内 Tab；插件通过 admin_settings_links 钩子注入并排直达链接（样式同 Tab，跳转各自插件管理页） -->
<div class="settings-tabs">
  <a href="/admin/settings.php?tab=general" class="settings-tab <?= $activeTab === 'general' ? 'active' : '' ?>">基础信息</a>
  <a href="/admin/settings.php?tab=submit" class="settings-tab <?= $activeTab === 'submit' ? 'active' : '' ?>">收录设置</a>
  <a href="/admin/settings.php?tab=rewrite" class="settings-tab <?= $activeTab === 'rewrite' ? 'active' : '' ?>">伪静态设置</a>
  <a href="/admin/settings.php?tab=sitemap" class="settings-tab <?= $activeTab === 'sitemap' ? 'active' : '' ?>">网站地图</a>
  <a href="/admin/settings.php?tab=password" class="settings-tab <?= $activeTab === 'password' ? 'active' : '' ?>">修改密码</a>
  <a href="/admin/settings.php?tab=blacklist" class="settings-tab <?= $activeTab === 'blacklist' ? 'active' : '' ?>">黑名单</a>
  <?php Plugin::hook('admin_settings_nav', [$activeTab]); ?>
  <?php Plugin::hook('admin_settings_links'); ?>
</div>

<!-- 基础信息 Tab -->
<div id="tab-general" class="tab-panel <?= $activeTab === 'general' ? 'active' : '' ?>">
  <div class="card">
    <div class="card-header"><span class="card-title">基础信息</span></div>
    <form method="POST">
      <input type="hidden" name="tab" value="general">
      <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
      <input type="hidden" name="section" value="general">

      <div class="form-row">
        <div class="form-group">
          <label>站点名称</label>
          <input type="text" class="form-input" name="site_name" value="<?= Security::eAttr(setting('site_name')) ?>" placeholder="虫洞联盟" maxlength="100">
        </div>
        <div class="form-group">
          <label>站点URL <span class="text-xs-dim-2">（必填，影响虫洞联盟代码生成）</span></label>
          <?php $currentUrl = getCurrentSiteUrl(); $siteUrl = setting('site_url'); ?>
          <input type="text" class="form-input" name="site_url" value="<?= Security::eAttr($siteUrl ?: $currentUrl) ?>" placeholder="<?= Security::eAttr($currentUrl) ?>" maxlength="200">
          <div class="form-help">请填写完整URL，如 https://nav.example.com，虫洞联盟代码将使用此地址</div>
        </div>
      </div>

      <div class="form-group">
        <label>站点口号</label>
        <input type="text" class="form-input" name="site_slogan" value="<?= Security::eAttr(setting('site_slogan')) ?>" placeholder="精选优质站点，一个页面搞定日常上网需求" maxlength="200">
      </div>

      <div class="form-group">
        <label>首页标题（SEO Title）</label>
        <input type="text" class="form-input" name="seo_title" value="<?= Security::eAttr(setting('seo_title')) ?>" placeholder="懒人导航 - 精选优质站点" maxlength="100">
        <div class="form-help">显示在浏览器标签和搜索引擎结果中，建议60字以内</div>
      </div>

      <div class="form-group">
        <label>首页描述（SEO Description）</label>
        <textarea class="form-textarea" name="seo_description" maxlength="300"><?= Security::e(setting('seo_description')) ?></textarea>
        <div class="form-help">显示在搜索引擎结果摘要中，建议150字以内</div>
      </div>

      <div class="form-group">
        <label>首页关键词（SEO Keywords，逗号分隔）</label>
        <input type="text" class="form-input" name="seo_keywords" value="<?= Security::eAttr(setting('seo_keywords')) ?>" placeholder="导航站,懒人导航,网站导航" maxlength="300">
        <div class="form-help">多个关键词用英文逗号分隔</div>
      </div>

      <div class="form-group">
        <label>站点底部内容 <span class="text-xs-dim-2">（支持 HTML，可放备案号、版权、统计代码等）</span></label>
        <textarea class="form-textarea font-mono-sm" name="site_footer" rows="5"  placeholder="如：&lt;div&gt;&lt;a href=&quot;/beian/&quot;&gt;京ICP备XXXXXXXX号&lt;/a&gt; | &amp;copy; 2026 懒人导航&lt;/div&gt;"><?= Security::eTextarea(setting('site_footer')) ?></textarea>
        <div class="form-help">5118 API Key 已移到「收录设置」标签页</div>
      </div>

      <div class="form-row">
        <div class="form-group w-8f77" >
          <label>每页显示数量</label>
          <input type="number" class="form-input" name="default_per_page" value="<?= (int)setting('default_per_page', 12) ?>" min="6" max="60">
        </div>
        <div class="form-group w-8f77" >
          <label>后台登录超时（秒）</label>
          <input type="number" class="form-input" name="session_timeout" value="<?= (int)setting('session_timeout', 3600) ?>" min="300">
          <div class="form-help">默认 3600 秒（1小时），超过此时间无操作将自动退出</div>
        </div>
      </div>

      <div class="form-group">
        <label class="flex-center-gap-10">
          <input type="checkbox" name="enable_captcha" value="1" <?= setting('enable_captcha') === '1' ? 'checked' : '' ?> class="wh-18">
          <span>开启登录验证码</span>
        </label>
      </div>

      <div class="form-group">
        <label class="flex-center-gap-10">
          <input type="checkbox" name="debug_mode" value="1" <?= setting('debug_mode') === '1' ? 'checked' : '' ?> class="wh-18">
          <span><strong>调试模式</strong>（开启后前台显示详细错误信息，生产环境请关闭）</span>
        </label>
      </div>

      <!-- 日志设置（全局总开关 + 频道独立开关） -->
      <div style="margin-top:26px;padding-top:18px;border-top:1px solid #e9ecef;">
        <div class="section-title" style="margin-bottom:12px;"><i class="ti ti-file-text"></i> 日志设置</div>
        <div class="form-group">
          <label class="flex-center-gap-10">
            <input type="checkbox" name="log_global" value="1" id="logGlobal"
                   <?= setting('log_global', '1') === '1' ? 'checked' : '' ?>
                   class="wh-18" onchange="toggleLogChannels(this)">
            <span><strong>日志总开关</strong>（关闭后所有日志停止记录；开启后自动展开下方频道开关，可逐项单独开启/关闭）</span>
          </label>
          <div class="form-help">对应配置 <code>log_global</code>。日志按天分目录写入 <code>data/logs/YYYYMMDD/{channel}.log</code>，频道开关对应 <code>log_{channel}</code> 配置，默认全部开启。</div>
        </div>

        <div id="log-channels" <?= setting('log_global', '1') === '1' ? '' : 'style="display:none;"' ?>>
          <?php foreach ($logChannelGroups as $groupTitle => $channels): ?>
          <div style="margin:14px 0 8px;font-size:13px;font-weight:600;color:#495057;"><?= Security::e($groupTitle) ?></div>
          <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:8px;">
            <?php foreach ($channels as $chKey => $chLabel): ?>
            <label class="log-channel-item" style="display:flex;align-items:center;gap:8px;padding:8px 10px;background:#f8f9fa;border:1px solid #e9ecef;border-radius:8px;cursor:pointer;">
              <input type="checkbox" name="log_<?= Security::e($chKey) ?>" value="1"
                     <?= setting('log_' . $chKey, '1') === '1' ? 'checked' : '' ?>
                     style="width:16px;height:16px;cursor:pointer;flex-shrink:0;">
              <span style="font-family:ui-monospace,Consolas,monospace;font-size:13px;white-space:nowrap;"><?= Security::e($chKey) ?></span>
              <span style="color:#868e96;font-size:12px;line-height:1.4;"><?= Security::e($chLabel) ?></span>
            </label>
            <?php endforeach; ?>
          </div>
          <?php endforeach; ?>
          <div class="form-help" style="margin-top:12px;">提示：关闭总开关时不会清空各频道开关状态，再次开启后按原频道设置生效；如需查看日志内容可直接打开对应 <code>data/logs/</code> 目录文件。</div>
        </div>
      </div>

      <div class="text-right">
        <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy"></i> 保存基础设置</button>
      </div>
    </form>
  </div>
</div>

<!-- 收录设置 Tab（核心自带功能，2026-09-20 从 submit 插件收回）
     承载原插件的 9 条配置 + 从「基础信息」迁移过来的 5118 API Key -->
<div id="tab-submit" class="tab-panel <?= $activeTab === 'submit' ? 'active' : '' ?>">
  <div class="card">
    <div class="card-header"><span class="card-title"><i class="ti ti-send"></i> 收录设置</span></div>
    <div style="padding:20px;">
      <form method="POST">
        <input type="hidden" name="tab" value="submit">
        <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
        <input type="hidden" name="section" value="submit">

        <!-- 基础开关 -->
        <div class="form-row">
          <div class="form-group">
            <label class="flex-center-gap-10">
              <input type="checkbox" name="enable_submit" value="1" <?= setting('enable_submit', '1') === '1' ? 'checked' : '' ?> class="wh-18">
              <span>允许用户提交站点</span>
            </label>
          </div>
          <div class="form-group">
            <label class="flex-center-gap-10">
              <input type="checkbox" name="need_review" value="1" <?= setting('need_review', '1') === '1' ? 'checked' : '' ?> class="wh-18">
              <span>提交后需要审核</span>
            </label>
            <div class="form-help">开启后需管理员审核通过才会显示；关闭则直接发布</div>
          </div>
        </div>

        <div class="form-group">
          <label class="flex-center-gap-10">
            <input type="checkbox" name="show_weight" value="1" <?= setting('show_weight', '1') === '1' ? 'checked' : '' ?> class="wh-18">
            <span>前台显示站点权重（BR 徽标）</span>
          </label>
        </div>

        <!-- 收录分类白名单 -->
        <div class="form-group">
          <label>收录分类</label>
          <div class="form-help" style="margin-bottom:12px;">
            勾选允许收录的导航分类。前台提交表单、提交页侧边栏只显示这些分类；全部不勾 = 不限分类。
          </div>
          <div class="category-checkbox-group" style="display:grid;grid-template-columns:repeat(auto-fill, minmax(180px, 1fr));gap:10px;margin-top:8px;">
            <?php foreach ($navCategories as $cat): ?>
            <label class="category-checkbox-item" style="display:flex;align-items:center;gap:8px;padding:10px 12px;background:#f8f9fa;border:1px solid #e9ecef;border-radius:8px;cursor:pointer;transition:all .2s;">
              <input type="checkbox" name="submit_category_ids[]" value="<?= (int)$cat['id'] ?>" <?= in_array((int)$cat['id'], $submitCatIds, true) ? 'checked' : '' ?> style="width:16px;height:16px;cursor:pointer;">
              <span style="flex:1;"><?= Security::e($cat['name']) ?></span>
              <span style="color:#999;font-size:12px;">(<?= (int)$cat['site_count'] ?>)</span>
            </label>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="form-row">
          <div class="form-group">
            <label>默认提交分类</label>
            <select class="form-input" name="submit_default_category">
              <option value="0" <?= $submitDefaultCategory === 0 ? 'selected' : '' ?>>不指定（用户自由选择）</option>
              <?php foreach ($navCategories as $cat): ?>
              <?php if (empty($submitCatIds) || in_array((int)$cat['id'], $submitCatIds, true)): ?>
              <option value="<?= (int)$cat['id'] ?>" <?= $submitDefaultCategory === (int)$cat['id'] ? 'selected' : '' ?>>
                <?= Security::e($cat['name']) ?>（<?= (int)$cat['site_count'] ?> 站）
              </option>
              <?php endif; ?>
              <?php endforeach; ?>
            </select>
            <div class="form-help">在已勾选的收录分类里指定默认项，前台提交表单自动选中</div>
          </div>
          <div class="form-group">
            <label>强制要求选择分类</label>
            <div style="padding-top:8px;">
              <label class="flex-center-gap-10">
                <input type="checkbox" name="submit_require_category" value="1" <?= $submitRequireCategory ? 'checked' : '' ?> class="wh-18">
                <span>未选分类不允许提交</span>
              </label>
            </div>
            <div class="form-help">关闭后分类变为可选项</div>
          </div>
        </div>

        <!-- 频率限制 -->
        <div class="form-row">
          <div class="form-group">
            <label>提交站点频率限制（每X分钟1次）</label>
            <input type="number" class="form-input" name="submit_rate_limit" value="<?= $submitRateLimit ?>" min="0" max="1440">
            <div class="form-help">每个IP每 X 分钟最多提交 1 次：填 1 = 每1分钟1次，填 10 = 每10分钟1次，0=不限制</div>
          </div>
          <div class="form-group">
            <label>TDK获取频率限制（次/分钟）</label>
            <input type="number" class="form-input" name="submit_tdk_rate_limit" value="<?= $submitTdkRateLimit ?>" min="0" max="200">
            <div class="form-help">每个IP每分钟最多获取TDK次数（提交页「自动获取」按钮），0=不限制</div>
          </div>
        </div>

        <!-- 重复域名拦截 -->
        <div class="form-group">
          <label>重复域名拦截</label>
          <div style="padding-top:8px;">
            <label class="flex-center-gap-10">
              <input type="checkbox" name="submit_dedup" value="1" <?= setting('submit_dedup', '1') === '1' ? 'checked' : '' ?> class="wh-18">
              <span>禁止重复域名提交</span>
            </label>
          </div>
          <div class="form-help">
            开启后，同一个域名（自动忽略 http/https、www 前缀、端口、末尾斜杠）已存在「已发布」或「待审核」记录时，
            前台提交、开放 API 发布、后台新增/编辑站点都会被拦下。<br>
            如果你的站需要收录同一域名下的多个栏目页，可临时关闭本项再添加。
          </div>
        </div>

        <!-- 5118 权重查询 -->
        <div class="form-group">
          <label>5118 API Key <span class="text-xs-dim-2">（权重查询）</span></label>
          <input type="text" class="form-input" name="api_key_5118" value="<?= Security::eAttr(setting('api_key_5118')) ?>" placeholder="留空则权重显示为0" maxlength="200">
          <div class="form-help">用于自动抓取百度 PC / 移动权重（BR）。原在「基础信息」，现已归入收录设置。</div>
        </div>

        <!-- 收录规则 -->
        <div class="form-group">
          <label>收录规则（支持 HTML）</label>
          <textarea name="submit_rules" class="form-textarea font-mono-sm" rows="10" placeholder="在此填写提交页的收录规则，直接写 HTML 标签即可，例如 &lt;ol&gt;&lt;li&gt;...&lt;/li&gt;&lt;/ol&gt;"><?= Security::eTextarea($submitRulesText) ?></textarea>
          <div class="form-help">
            显示在提交页表单上方。可直接使用 &lt;ol&gt;、&lt;ul&gt;、&lt;a&gt; 等 HTML 标签，留空则显示默认规则。<br>
            这里填写的是<b>原始 HTML 源码</b>，保存后<b>原样保留</b>（写什么，文本框里就是什么）。<br>
            想让某个标签在前台<b>当文字显示</b>（例如展示友链代码），把尖括号写成实体即可 ——
            写成 &amp;lt;a href=&amp;quot;/&amp;quot;&amp;gt;友链&amp;lt;/a&amp;gt;，前台就会显示这行代码本身，而不是渲染成一个链接。
          </div>
        </div>

        <div class="text-right">
          <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy"></i> 保存收录设置</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- 伪静态设置 Tab（核心自带功能，原独立页面 /admin/rewrite.php 已并入此处） -->
<div id="tab-rewrite" class="tab-panel <?= $activeTab === 'rewrite' ? 'active' : '' ?>">
  <div class="card">
    <div class="card-header"><span class="card-title"><i class="ti ti-link"></i> 伪静态设置</span></div>
    <div style="padding:20px;">
      <form method="POST">
        <input type="hidden" name="tab" value="rewrite">
        <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
        <input type="hidden" name="section" value="rewrite">

        <div class="form-group">
          <label class="mb-2937">URL 模式</label>
          <div class="flex-gap-16-mt-8">
            <label class="flex-center-gap-00bf">
              <input type="radio" name="rewrite_mode" value="dynamic" <?= $rewriteConfig['mode'] === 'dynamic' ? 'checked' : '' ?> onchange="toggleRewriteFields(this)">
              <span><strong class="text-dark">动态模式</strong></span>
            </label>
            <label class="flex-center-gap-00bf">
              <input type="radio" name="rewrite_mode" value="rewrite" <?= $rewriteConfig['mode'] !== 'dynamic' ? 'checked' : '' ?> onchange="toggleRewriteFields(this)">
              <span><strong class="text-dark">伪静态模式</strong></span>
            </label>
          </div>
          <div class="form-help mt-8">动态模式使用 URL 参数（/?route=category&amp;slug=xxx），伪静态模式使用友好 URL（/category/xxx/，需服务器支持重写）</div>
        </div>

        <div id="rewrite-url-fields" style="<?= $rewriteConfig['mode'] === 'dynamic' ? 'display:none' : '' ?>">
          <p class="text-mb-ff51"><i class="ti ti-info-circle"></i><strong class="text-primary">URL 格式说明：</strong><span class="text-muted">留空使用默认格式；插件路由已按插件分组，点击标题展开设置</span></p>

          <?php
          /** 渲染一组路由格式输入项（$items: [key => item]） */
          $renderRewriteGroupItems = function (array $items) use ($rewriteConfig) {
              foreach ($items as $key => $item): ?>
              <div class="form-row mb-12">
                <div class="form-group flex-1">
                  <label class="fs-13"><?= Security::e($item['label']) ?></label>
                  <input type="text" class="form-input font-mono" name="url_format_<?= Security::eAttr($key) ?>"
                    value="<?= Security::eAttr($rewriteConfig[$key] ?? '') ?>"
                    placeholder="默认：<?= Security::eAttr($item['default'] ?? '') ?>">
                  <?php if (!empty($item['placeholders'])): ?>
                  <div class="form-help text-mt-ab33">可用变量：<?= Security::e($item['placeholders']) ?></div>
                  <?php endif; ?>
                </div>
              </div>
              <?php endforeach;
          };
          ?>

          <?php if (!empty($rewriteCoreItems)): ?>
          <details class="rw-group" open>
            <summary class="rw-group-summary">
              <i class="ti ti-layout-grid rw-core-icon"></i> 核心页面
              <span class="rw-group-count">（<?= count($rewriteCoreItems) ?> 项）</span>
              <i class="ti ti-chevron-right rw-group-arrow"></i>
            </summary>
            <div class="rw-group-body">
              <?php $renderRewriteGroupItems($rewriteCoreItems); ?>
            </div>
          </details>
          <?php endif; ?>

          <?php foreach ($rewritePluginGroups as $groupName => $groupItems): ?>
          <details class="rw-group">
            <summary class="rw-group-summary">
              <i class="ti ti-plug"></i> <?= Security::e($groupName) ?>
              <span class="rw-group-count">（插件，<?= count($groupItems) ?> 项）</span>
              <i class="ti ti-chevron-right rw-group-arrow"></i>
            </summary>
            <div class="rw-group-body">
              <?php $renderRewriteGroupItems($groupItems); ?>
            </div>
          </details>
          <?php endforeach; ?>
        </div>

        <!-- 规则代码展示（仅伪静态模式显示） -->
        <?php if ($rewriteConfig['mode'] !== 'dynamic'): ?>
        <div id="rewrite-server-rules" class="mb-20">
          <div class="flex-center-mb-gap-b1b7">
            <h4 class="text-b493"><i class="ti ti-code"></i> 服务器重写规则</h4>
            <span class="text-5728">请根据服务器类型选择对应规则复制到配置文件中</span>
          </div>

          <!-- Apache .htaccess -->
          <div class="mb-16">
            <div class="flex-center-mb-0c7b">
              <span class="text-1a99"><i class="ti ti-brand-apache"></i> Apache (.htaccess)</span>
              <button type="button" class="btn btn-sm text-p-59fb" onclick="copyCode('htaccess-code', this)">
                <i class="ti ti-copy"></i> 复制
              </button>
            </div>
            <pre id="htaccess-code" style="background:#f8f9fa;padding:12px;border-radius:6px;overflow-x:auto;font-size:13px;line-height:1.5;color:#495057;font-family:'Consolas','Monaco',monospace"><?= Security::e(Rewrite::generateHtaccess()) ?></pre>
          </div>

          <!-- Nginx -->
          <div>
            <div class="flex-center-mb-0c7b">
              <span class="text-1a99"><i class="ti ti-brand-nginx"></i> Nginx (server 块)</span>
              <button type="button" class="btn btn-sm text-p-59fb" onclick="copyCode('nginx-code', this)">
                <i class="ti ti-copy"></i> 复制
              </button>
            </div>
            <pre id="nginx-code" style="background:#f8f9fa;padding:12px;border-radius:6px;overflow-x:auto;font-size:13px;line-height:1.5;color:#495057;font-family:'Consolas','Monaco',monospace"><?= Security::e(Rewrite::generateNginx()) ?></pre>
          </div>
        </div>
        <?php endif; ?>

        <div class="text-right">
          <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy"></i> 保存伪静态设置</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- 网站地图 Tab（核心自带功能，原独立页面 /admin/sitemap.php 已并入此处） -->
<div id="tab-sitemap" class="tab-panel <?= $activeTab === 'sitemap' ? 'active' : '' ?>">
  <div class="card">
    <div class="card-header"><span class="card-title"><i class="ti ti-map-2"></i> 网站地图 (Sitemap)</span></div>
    <div style="padding:20px;">

      <!-- 状态展示 -->
      <div class="form-group">
        <label>当前状态</label>
        <table class="table" style="width:100%;border-collapse:collapse">
          <tbody>
            <tr>
              <td style="padding:8px 12px;border:1px solid #e9ecef;width:180px"><strong>Sitemap 地址</strong></td>
              <td style="padding:8px 12px;border:1px solid #e9ecef">
                <a href="<?= Security::eAttr($sitemapUrl) ?>" target="_blank"><?= Security::e($sitemapUrl) ?></a>
              </td>
            </tr>
            <tr>
              <td style="padding:8px 12px;border:1px solid #e9ecef"><strong>robots.txt 地址</strong></td>
              <td style="padding:8px 12px;border:1px solid #e9ecef">
                <a href="<?= Security::eAttr($robotsUrl) ?>" target="_blank"><?= Security::e($robotsUrl) ?></a>
              </td>
            </tr>
            <tr>
              <td style="padding:8px 12px;border:1px solid #e9ecef"><strong>是否已生成</strong></td>
              <td style="padding:8px 12px;border:1px solid #e9ecef">
                <?php if ($sitemapStatus['exists']): ?>
                  <span class="text-success"><i class="ti ti-circle-check"></i> 已生成</span>
                <?php else: ?>
                  <span class="text-warning"><i class="ti ti-alert-triangle"></i> 未生成</span>
                <?php endif; ?>
              </td>
            </tr>
            <?php if ($sitemapStatus['exists']): ?>
            <tr>
              <td style="padding:8px 12px;border:1px solid #e9ecef"><strong>URL 数量</strong></td>
              <td style="padding:8px 12px;border:1px solid #e9ecef"><?= (int)$sitemapStatus['url_count'] ?> 个</td>
            </tr>
            <tr>
              <td style="padding:8px 12px;border:1px solid #e9ecef"><strong>上次生成时间</strong></td>
              <td style="padding:8px 12px;border:1px solid #e9ecef"><?= Security::e($sitemapStatus['last_generated']) ?></td>
            </tr>
            <tr>
              <td style="padding:8px 12px;border:1px solid #e9ecef"><strong>文件大小</strong></td>
              <td style="padding:8px 12px;border:1px solid #e9ecef"><?= round($sitemapStatus['file_size'] / 1024, 2) ?> KB</td>
            </tr>
            <tr>
              <td style="padding:8px 12px;border:1px solid #e9ecef"><strong>缓存有效期</strong></td>
              <td style="padding:8px 12px;border:1px solid #e9ecef"><?= $sitemapStatus['cache_ttl'] / 3600 ?> 小时（过期后自动重新生成）</td>
            </tr>
            <?php if ($sitemapStatus['is_index']): ?>
            <tr>
              <td style="padding:8px 12px;border:1px solid #e9ecef"><strong>模式</strong></td>
              <td style="padding:8px 12px;border:1px solid #e9ecef">分片模式（URL 数量超过 50000，已自动拆分）</td>
            </tr>
            <?php endif; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <!-- 手动生成 -->
      <div class="form-group">
        <form method="POST">
          <input type="hidden" name="tab" value="sitemap">
          <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
          <input type="hidden" name="section" value="sitemap">
          <button type="submit" class="btn btn-primary" onclick="return confirm('确定要立即重新生成 Sitemap 吗？')">
            <i class="ti ti-refresh"></i> 立即重新生成
          </button>
        </form>
      </div>

      <div class="alert" style="background:#f8f9fa;border:1px solid #e9ecef;padding:12px;border-radius:6px">
        <h4 style="margin:0 0 8px 0;font-size:14px"><i class="ti ti-info-circle"></i> Sitemap 说明</h4>
        <ul style="margin:0;padding-left:20px;font-size:13px;color:#495057;line-height:1.8">
          <li>Sitemap 会自动收录所有<strong>已发布</strong>的站点详情页、分类页（含分页）、首页等 URL</li>
          <li>缓存有效期 6 小时，过期后访问 <code>/sitemap.xml</code> 会自动重新生成</li>
          <li>支持伪静态模式：URL 格式会根据当前伪静态设置自动适配</li>
          <li><code>robots.txt</code> 会自动包含 Sitemap 声明，引导搜索引擎抓取</li>
          <li>建议将 Sitemap 地址提交到<a href="https://ziyuan.baidu.com" target="_blank">百度搜索资源平台</a>和<a href="https://search.google.com/search-console" target="_blank">Google Search Console</a></li>
          <li>当 URL 数量超过 50000 时，会自动启用分片模式（生成 sitemap-index.xml + 多个分片文件）</li>
        </ul>
      </div>
    </div>
  </div>
</div>

<style>
/* 伪静态设置 - 路由分组折叠块 */
.rw-group { border:1px solid #e9ecef; border-radius:8px; background:#fff; margin-bottom:12px; overflow:hidden; }
.rw-group-summary { cursor:pointer; padding:10px 14px; font-weight:600; font-size:14px; color:#212529;
  user-select:none; list-style:none; display:flex; align-items:center; gap:8px; background:#f8f9fa; }
.rw-group-summary::-webkit-details-marker { display:none; }
.rw-group-summary .rw-core-icon { color:#5B7CFA; }
.rw-group-summary .ti-plug { color:#12b886; }
.rw-group-count { font-weight:400; font-size:12px; color:#868e96; }
.rw-group-arrow { margin-left:auto; font-size:14px; color:#adb5bd; transition:transform .15s ease; }
.rw-group[open] > .rw-group-summary .rw-group-arrow { transform:rotate(90deg); }
.rw-group-body { padding:4px 14px 14px; border-top:1px solid #f1f3f5; }
</style>

<!-- 插件设置已按统一约定迁入各插件的独立管理页（/admin/plugin.php?p=插件名）；
     admin_settings_nav / admin_settings_tabs 钩子保留供需要嵌入基础设置页的第三方插件使用 -->
<?php Plugin::hook('admin_settings_tabs', [$activeTab]); ?>

<!-- 修改密码 Tab -->
<div id="tab-password" class="tab-panel <?= $activeTab === 'password' ? 'active' : '' ?>">
  <div class="card">
    <div class="card-header"><span class="card-title">修改密码</span></div>
    <form method="POST">
      <input type="hidden" name="tab" value="password">
      <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
      <input type="hidden" name="section" value="password">

      <div class="form-group">
        <label>原密码</label>
        <input type="password" class="form-input" name="old_password" required>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label>新密码</label>
          <input type="password" class="form-input" name="new_password" required>
          <div class="form-help">至少8位，须包含字母和数字</div>
        </div>
        <div class="form-group">
          <label>确认新密码</label>
          <input type="password" class="form-input" name="confirm_password" required>
        </div>
      </div>

      <div class="text-right">
        <button type="submit" class="btn btn-primary"><i class="ti ti-key"></i> 修改密码</button>
      </div>
    </form>
  </div>
</div>

<!-- 黑名单 Tab（核心安全能力；原挂在虫洞联盟插件里，2026-09-19 收回到核心） -->
<div id="tab-blacklist" class="tab-panel <?= $activeTab === 'blacklist' ? 'active' : '' ?>">

  <?php if (!$blTableOk): ?>
  <div class="card">
    <div class="card-header"><span class="card-title"><i class="ti ti-alert-circle"></i> 需要升级</span></div>
    <div class="p-16">
      <p class="text-dim-mt-4">检测到 blacklist 表尚未创建，请先执行升级脚本完成数据库更新。</p>
      <a href="/install/upgrade_v2.php" class="btn btn-primary mt-12"><i class="ti ti-rocket"></i> 立即升级</a>
    </div>
  </div>
  <?php else: ?>

  <div class="stat-grid mb-24">
    <div class="stat-card stat-card-inner">
      <div class="stat-icon icon-mb-w-b9ee"><i class="ti ti-shield-off"></i></div>
      <div>
        <div class="stat-value mb-2"><?= (int)$blStats['total_count'] ?></div>
        <div class="stat-label">黑名单总数</div>
      </div>
    </div>
    <div class="stat-card stat-card-inner">
      <div class="stat-icon icon-mb-w-401d"><i class="ti ti-world"></i></div>
      <div>
        <div class="stat-value mb-2"><?= (int)$blStats['domain_count'] ?></div>
        <div class="stat-label">域名屏蔽</div>
      </div>
    </div>
    <div class="stat-card stat-card-inner">
      <div class="stat-icon" style="background:<?= $blockAllIp ? '#fee2e2' : '#f3f4f6' ?>;color:<?= $blockAllIp ? '#ef4444' : '#6b7280' ?>">
        <i class="ti ti-<?= $blockAllIp ? 'shield-check' : 'shield-off' ?>"></i>
      </div>
      <div>
        <div class="stat-value mb-2"><?= $blockAllIp ? '<span class="text-dd0f">全部</span>' : (int)$blStats['ip_count'] ?></div>
        <div class="stat-label"><?= $blockAllIp ? '全局屏蔽中' : 'IP 屏蔽' ?></div>
      </div>
    </div>
  </div>

  <!-- 全局 IP 屏蔽开关 -->
  <div class="card mb-20" style="background:<?= $blockAllIp ? '#fef2f2' : '#f0fdf4' ?>;border-left:4px solid <?= $blockAllIp ? '#ef4444' : '#22c55e' ?>">
    <div class="card-header flex-between">
      <div>
        <span class="card-title"><i class="ti ti-toggle-<?= $blockAllIp ? 'right' : 'left' ?>"></i> 全局 IP 屏蔽</span>
        <p class="text-dim-mt-4">
          <?= $blockAllIp
              ? '已开启：所有纯 IP 地址的提交收录与自动加入都将被拒绝，仅域名可通过'
              : '已关闭：纯 IP 地址和域名均可触发提交收录与自动加入（黑名单仍生效）' ?>
        </p>
      </div>
      <form method="POST" class="m-0">
        <input type="hidden" name="tab" value="blacklist">
        <input type="hidden" name="section" value="blacklist">
        <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
        <input type="hidden" name="bl_action" value="toggle_block_all_ip">
        <input type="hidden" name="block_all_ip" value="<?= $blockAllIp ? '0' : '1' ?>">
        <button type="submit" class="btn btn-<?= $blockAllIp ? 'danger' : 'success' ?> w-0b55">
          <i class="ti ti-power"></i> <?= $blockAllIp ? '关闭屏蔽' : '开启屏蔽' ?>
        </button>
      </form>
    </div>
  </div>

  <!-- 添加黑名单 -->
  <div class="card mb-24">
    <div class="card-header"><span class="card-title"><i class="ti ti-plus"></i> 添加黑名单</span></div>
    <form method="POST" class="p-16">
      <input type="hidden" name="tab" value="blacklist">
      <input type="hidden" name="section" value="blacklist">
      <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
      <input type="hidden" name="bl_action" value="add">

      <div class="mb-12">
        <textarea name="values" placeholder="输入要屏蔽的 IP 或域名，多个值用逗号、空格或换行分隔&#10;例如：&#10;example.com&#10;192.168.1.1"
          class="textarea-w-full-h-120" required></textarea>
        <p class="text-dim-mt-4"><i class="ti ti-info-circle"></i> 自动识别类型：IP 格式识别为 IP，其他识别为域名；屏蔽 example.com 后 site.example.com 同样生效</p>
      </div>
      <div class="mb-12">
        <input type="text" name="remark" placeholder="备注说明（可选）..." class="input-w-full-sm">
      </div>
      <button type="submit" class="btn btn-primary"><i class="ti ti-plus"></i> 添加屏蔽</button>
    </form>
  </div>

  <!-- 黑名单列表 -->
  <div class="card">
    <div class="card-header flex-between">
      <span class="card-title"><i class="ti ti-shield-off"></i> 黑名单列表</span>
      <div class="flex-center-gap-faaa">
        <form method="GET" class="flex-gap-8" action="/admin/settings.php">
          <input type="hidden" name="tab" value="blacklist">
          <select name="bl_type" class="input-sm-cbd">
            <option value="">全部类型</option>
            <option value="domain" <?= $blType === 'domain' ? 'selected' : '' ?>>域名</option>
            <option value="ip" <?= $blType === 'ip' ? 'selected' : '' ?>>IP</option>
          </select>
          <input type="text" name="bl_search" value="<?= Security::eAttr($blSearch) ?>" placeholder="搜索..." class="text-p-w-93e6">
          <button type="submit" class="btn btn-sm btn-secondary"><i class="ti ti-search"></i></button>
        </form>
      </div>
    </div>

    <form id="batchDeleteForm" method="POST" class="m-0">
      <input type="hidden" name="tab" value="blacklist">
      <input type="hidden" name="section" value="blacklist">
      <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
      <input type="hidden" name="bl_action" value="batch_delete">

      <table class="data-table table-full-sm">
        <thead>
          <tr class="table-th">
            <th width="30"><input type="checkbox" id="checkAllBl" onclick="toggleAllBl(this)"></th>
            <th width="80">类型</th>
            <th>值</th>
            <th>备注</th>
            <th width="160">添加时间</th>
            <th width="80">操作</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($blList['items'])): ?>
          <tr>
            <td colspan="6" class="empty-center-lg">
              <i class="ti ti-shield-check icon-32-block"></i>
              <p>暂无黑名单记录</p>
            </td>
          </tr>
          <?php else: ?>
          <?php foreach ($blList['items'] as $item): ?>
          <tr class="tr-border">
            <td class="td-compact"><input type="checkbox" name="ids[]" value="<?= (int)$item['id'] ?>"></td>
            <td class="td-compact">
              <?php if (($item['type'] ?? 'domain') === 'ip'): ?>
              <span class="badge badge-danger">IP</span>
              <?php else: ?>
              <span class="badge badge-warning">域名</span>
              <?php endif; ?>
            </td>
            <td class="text-p-abd2"><?= Security::e($item['value'] ?? '') ?></td>
            <td class="text-p-892b"><?= Security::e($item['remark'] ?? '') ?: '&#8212;' ?></td>
            <td class="text-p-3310"><?= Security::e($item['created_at'] ?? '') ?></td>
            <td class="td-compact">
              <?php /* form="..." 关联到表格外的独立表单：HTML 不允许 form 嵌套，
                 套在里面会被浏览器丢弃，点删除提交的就成了上面的批量表单。 */ ?>
              <button type="submit" form="blDel<?= (int)$item['id'] ?>" name="bl_action" value="delete"
                      class="btn btn-sm btn-danger"
                      onclick="return confirm('确定删除此黑名单记录？')"><i class="ti ti-trash"></i> 删除</button>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </form>

    <?php /* 行内删除的独立表单：放在批量表单外面（HTML 不允许 form 嵌套） */ ?>
    <?php foreach ($blList['items'] as $blItem): ?>
    <form id="blDel<?= (int)$blItem['id'] ?>" method="POST" style="display:none">
      <input type="hidden" name="tab" value="blacklist">
      <input type="hidden" name="section" value="blacklist">
      <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
      <input type="hidden" name="id" value="<?= (int)$blItem['id'] ?>">
    </form>
    <?php endforeach; ?>

    <?php if (!empty($blList['items'])): ?>
      <?php if ($blList['totalPages'] > 1): ?>
      <div class="flex-between-p-12-16-border-top">
        <div>
          <button type="button" class="btn btn-sm btn-danger" onclick="submitBatchDelete()"><i class="ti ti-trash"></i> 批量删除</button>
        </div>
        <div class="flex-gap-4">
          <?php if ($blPage > 1): ?>
          <a href="/admin/settings.php?tab=blacklist&bl_page=<?= $blPage - 1 ?>&bl_type=<?= urlencode($blType) ?>&bl_search=<?= urlencode($blSearch) ?>" class="btn btn-sm btn-ghost">上一页</a>
          <?php endif; ?>
          <span class="px-6-py-12-text-muted"><?= $blPage ?> / <?= $blList['totalPages'] ?> 页（共 <?= $blList['total'] ?> 条）</span>
          <?php if ($blPage < $blList['totalPages']): ?>
          <a href="/admin/settings.php?tab=blacklist&bl_page=<?= $blPage + 1 ?>&bl_type=<?= urlencode($blType) ?>&bl_search=<?= urlencode($blSearch) ?>" class="btn btn-sm btn-ghost">下一页</a>
          <?php endif; ?>
        </div>
      </div>
      <?php else: ?>
      <div class="px-16-py-12-border-top">
        <button type="button" class="btn btn-sm btn-danger" onclick="submitBatchDelete()"><i class="ti ti-trash"></i> 批量删除</button>
      </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<script>
function switchTab(tabId, el) {
  // 隐藏所有 panel
  document.querySelectorAll('.tab-panel').forEach(function(p) {
    p.classList.remove('active');
  });
  // 显示目标 panel
  document.getElementById('tab-' + tabId).classList.add('active');
  // 更新 tab 样式
  document.querySelectorAll('.settings-tab').forEach(function(t) {
    t.classList.remove('active');
  });
  if (el) el.classList.add('active');
  // 同步更新 URL hash
  if (history.replaceState) {
    history.replaceState(null, null, '#tab-' + tabId);
  }
  // 切换 Tab 时立即隐藏提示弹窗
  var alertEl = document.getElementById('auto-alert');
  if (alertEl) {
    alertEl.style.opacity = '0';
    setTimeout(function() { alertEl.style.display = 'none'; }, 500);
  }
}

// 日志总开关：开启时展开频道独立开关列表，关闭时收起
function toggleLogChannels(el) {
  var box = document.getElementById('log-channels');
  if (!box) return;
  box.style.display = el.checked ? '' : 'none';
}

// 伪静态模式切换：控制 URL 格式字段与服务器规则区域的显隐
function toggleRewriteFields(el) {
  var fields = document.getElementById('rewrite-url-fields');
  var rules = document.getElementById('rewrite-server-rules');
  if (!fields) return;
  if (el.value === 'dynamic') {
    fields.style.display = 'none';
    if (rules) rules.style.display = 'none';
  } else {
    fields.style.display = '';
    if (rules) rules.style.display = '';
  }
}

// 复制服务器规则代码
function copyCode(id, btn) {
  var code = document.getElementById(id);
  if (!code) return;
  var text = code.innerText || code.textContent;
  var done = function() {
    var orig = btn.innerHTML;
    btn.innerHTML = '<i class="ti ti-check"></i> 已复制';
    setTimeout(function() { btn.innerHTML = orig; }, 2000);
  };
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(text).then(done);
  } else {
    var ta = document.createElement('textarea');
    ta.value = text;
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); } catch(e) {}
    document.body.removeChild(ta);
    done();
  }
}

// 黑名单：全选 / 批量删除
function toggleAllBl(cb) {
  var items = document.querySelectorAll('input[name="ids[]"]');
  for (var i = 0; i < items.length; i++) { items[i].checked = cb.checked; }
}
function submitBatchDelete() {
  var checked = document.querySelectorAll('input[name="ids[]"]:checked');
  if (checked.length === 0) { alert('请至少选择一条记录'); return; }
  if (!confirm('确定批量删除 ' + checked.length + ' 条黑名单记录？')) return;
  document.getElementById('batchDeleteForm').submit();
}

// 页面加载时初始化
(function() {
  // 初始化日志频道开关的显示状态
  var logGlobal = document.getElementById('logGlobal');
  if (logGlobal) toggleLogChannels(logGlobal);

  // 初始化伪静态设置项的显示状态
  var mode = document.querySelector('input[name="rewrite_mode"]:checked');
  if (mode) toggleRewriteFields(mode);

  // 支持通过 URL hash 直达某个 Tab（如 /admin/settings.php#tab-sitemap）
  var hash = location.hash || '';
  if (hash.indexOf('#tab-') === 0) {
    var tabId = hash.substring(5);
    var panel = document.getElementById('tab-' + tabId);
    if (panel && !panel.classList.contains('active')) {
      var link = document.querySelector('.settings-tab[href="#tab-' + tabId + '"]');
      switchTab(tabId, link);
    }
  }

  // 自动隐藏提示弹窗（3秒后淡出，切换Tab时立即隐藏）
  function hideAlert() {
    var el = document.getElementById('auto-alert');
    if (!el) return;
    el.style.opacity = '0';
    setTimeout(function() { el.style.display = 'none'; }, 500);
  }
  setTimeout(hideAlert, 3000);
})();
</script>

<?php adminFooter(); ?>
