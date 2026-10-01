<?php
/**
 * 虫洞联盟插件 - 后台管理页面
 * 提供联盟成员管理、联盟设置、检测脚本
 * 注：黑名单管理是核心安全能力，入口在「后台 → 基础设置 → 黑名单」，不在此处
 *
 * 由 admin/plugin.php?p=wormhole 分发进入此文件
 */

// 安全检查（防止直接浏览器访问此文件）
if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Forbidden');
}

$wormhole = new WormholeModel();
$siteModel = new SiteModel();
$settingsModel = new SettingsModel();

// ========== POST 操作（PRG：操作后统一跳转，防止刷新重复提交）==========
$redirectMsg = '';
$redirectTab = '';
$redirectType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        redirect(adminUrl('plugin.php?p=wormhole&msg=csrf'));
    }

    $action = $_POST['action'] ?? '';
    $adminId = $_SESSION['admin_id'] ?? '未知';
    $ip = Security::getClientIP();

    // 黑名单管理已于 2026-09-19 收归核心（后台 → 基础设置 → 黑名单），
    // 原来这里带 bl_ 前缀的一组操作已移除，不要再往插件里加。

    // 虫洞联盟原有操作
    switch ($action) {
        case 'add':
            $redirectTab = 'members';
            $siteId = Security::int($_POST['site_id'] ?? 0);
            if ($siteId > 0) {
                if ($wormhole->joinManual($siteId)) {
                    $redirectMsg = '站点已加入虫洞联盟';
                    Logger::log('admin_wormhole', "加入联盟 admin_id={$adminId} IP={$ip} site_id={$siteId}");
                } else {
                    $redirectMsg = '加入失败：站点不存在或未发布';
                    $redirectType = 'error';
                    Logger::log('admin_wormhole', "加入联盟失败 admin_id={$adminId} IP={$ip} site_id={$siteId} 原因=站点不存在或未发布");
                }
            }
            break;

        case 'remove':
            $redirectTab = 'members';
            $siteId = Security::int($_POST['site_id'] ?? 0);
            if ($siteId > 0) {
                if ($wormhole->leave($siteId)) {
                    $redirectMsg = '站点已移出虫洞联盟';
                    Logger::log('admin_wormhole', "移出联盟 admin_id={$adminId} IP={$ip} site_id={$siteId}");
                } else {
                    $redirectMsg = '移出失败';
                    $redirectType = 'error';
                    Logger::log('admin_wormhole', "移出联盟失败 admin_id={$adminId} IP={$ip} site_id={$siteId}");
                }
            }
            break;

        case 'approve':
            $redirectTab = 'members';
            $siteId = Security::int($_POST['site_id'] ?? 0);
            if ($siteId > 0) {
                if ($wormhole->approve($siteId)) {
                    $redirectMsg = '审核已通过';
                    Logger::log('admin_wormhole', "审核通过 admin_id={$adminId} IP={$ip} site_id={$siteId}");
                } else {
                    $redirectMsg = '审核失败';
                    $redirectType = 'error';
                    Logger::log('admin_wormhole', "审核通过失败 admin_id={$adminId} IP={$ip} site_id={$siteId}");
                }
            }
            break;

        case 'reject':
            $redirectTab = 'members';
            $siteId = Security::int($_POST['site_id'] ?? 0);
            if ($siteId > 0) {
                if ($wormhole->reject($siteId)) {
                    $redirectMsg = '已拒绝加入';
                    Logger::log('admin_wormhole', "审核拒绝 admin_id={$adminId} IP={$ip} site_id={$siteId}");
                } else {
                    $redirectMsg = '操作失败';
                    $redirectType = 'error';
                    Logger::log('admin_wormhole', "审核拒绝失败 admin_id={$adminId} IP={$ip} site_id={$siteId}");
                }
            }
            break;

        case 'batch_approve':
            $redirectTab = 'members';
            $ids = $_POST['site_ids'] ?? [];
            if (!empty($ids) && is_array($ids)) {
                $count = $wormhole->approveBatch($ids);
                $redirectMsg = "已批量通过 {$count} 个站点";
                Logger::log('admin_wormhole', "批量审核通过 admin_id={$adminId} IP={$ip} count={$count}");
            }
            break;

        case 'save_settings':
            $redirectTab = 'settings';
            Plugin::setConfig('wormhole', 'enable',             isset($_POST['wormhole_enable']) ? '1' : '0');
            Plugin::setConfig('wormhole', 'need_review',        isset($_POST['wormhole_need_review']) ? '1' : '0');
            Plugin::setConfig('wormhole', 'fallback_category',  Security::cleanString($_POST['wormhole_fallback_category'] ?? '1', 50));
            Plugin::setConfig('wormhole', 'mount_selector',      Security::cleanString($_POST['wormhole_mount_selector'] ?? '', 200));
            Plugin::setConfig('wormhole', 'rate_limit',         (string)max(0, Security::int($_POST['plugin_wormhole_rate_limit'] ?? 1)));
            $redirectMsg = '联盟设置已保存';
            Logger::log('admin_wormhole', "修改联盟设置 admin_id={$adminId} IP={$ip}");
            break;

        case 'check_all':
            $redirectTab = 'check';
            // 真正执行检测（复用 CLI 脚本核心逻辑），而非仅清理旧失败记录
            require_once __DIR__ . '/cron_check.php';
            @set_time_limit(300); // 防止成员较多时超时
            try {
                if (function_exists('runWormholeCheck')) {
                    $result = runWormholeCheck(true); // 全量：忽略 24h 间隔，检测所有 auto 成员
                    $redirectMsg = '全量检测完成：检测' . (int)($result['checked'] ?? 0)
                        . '个，通过' . (int)($result['passed'] ?? 0)
                        . '个，失败' . (int)($result['failed'] ?? 0)
                        . '个，移出' . (int)($result['removed'] ?? 0) . '个';

                    // 保存本次检测明细（含失败站点与原因），供「检测脚本」Tab 展示
                    $_SESSION['wormhole_check_result'] = [
                        'time'    => date('Y-m-d H:i:s'),
                        'checked' => (int)($result['checked'] ?? 0),
                        'passed'  => (int)($result['passed'] ?? 0),
                        'failed'  => (int)($result['failed'] ?? 0),
                        'removed' => (int)($result['removed'] ?? 0),
                        'details' => $result['details'] ?? [],
                    ];

                    // 失败站点单独写日志，便于追查
                    foreach (($result['details'] ?? []) as $d) {
                        if (($d['result'] ?? '') !== 'pass') {
                            Logger::log('admin_wormhole', "检测未通过 name={$d['name']} url={$d['url']} reason={$d['result']} 累计失败={$d['fails']}");
                        }
                    }
                } else {
                    $removed = $wormhole->removeFailedMembers();
                    $redirectMsg = '检测脚本不可用，已清理 ' . (int)$removed . ' 个失效成员';
                }
            } catch (Throwable $e) {
                $redirectType = 'error';
                $redirectMsg = '全量检测失败：' . $e->getMessage();
                Logger::log('admin_wormhole', "全量检测异常 admin_id={$adminId} IP={$ip} " . $e->getMessage());
            }
            Logger::log('admin_wormhole', "全量检测 admin_id={$adminId} IP={$ip} {$redirectMsg}");
            break;

        case 'clear_check_result':
            $redirectTab = 'check';
            unset($_SESSION['wormhole_check_result']);
            $redirectMsg = '已清除最近一次检测结果';
            break;
    }

    // ========== PRG：统一跳转 GET，防止刷新重复提交 ==========
    if ($redirectMsg) {
        $url = adminUrl('plugin.php?p=wormhole&tab=' . urlencode($redirectTab));
        if ($redirectType === 'error') {
            $url .= '&err=' . urlencode($redirectMsg);
        } else {
            $url .= '&ok=' . urlencode($redirectMsg);
        }
        redirect($url);
    }
    // 无操作或空操作也跳转回当前页
    redirect(adminUrl('plugin.php?p=wormhole'));
}

// ========== 获取数据 ==========
$members = $wormhole->getMembers('all');
$stats = $wormhole->getStats();

// 注：黑名单数据曾在此加载（UI 已收归核心「基础设置 → 黑名单」，见 core/BlacklistModel.php）

// 最近一次检测结果（由 check_all 写入 session，含失败站点明细）
$checkResult = $_SESSION['wormhole_check_result'] ?? null;

// 嵌入代码
$siteUrl = getSiteUrl();
$jsEmbed = '<script src="' . $siteUrl . '/api/index.php?endpoint=wormhole.js" async></script>';
$linkCode = '<a href="' . $siteUrl . '/wormhole/teleport.php?ref=贵站网址" target="_blank">🌌 神秘虫洞传送</a>';

// 当前激活的 Tab
$activeTab = Security::enum($_GET['tab'] ?? 'members', ['members', 'settings', 'check'], 'members');

// ========== 从 URL 参数读取 PRG 消息 ==========
$msg = '';
$msgType = 'success';

if (isset($_GET['ok']) && $_GET['ok'] !== '') {
    $msg = Security::cleanString($_GET['ok'], 500);
} elseif (isset($_GET['err']) && $_GET['err'] !== '') {
    $msg = Security::cleanString($_GET['err'], 500);
    $msgType = 'error';
} elseif (isset($_GET['msg'])) {
    $msgParam = $_GET['msg'];
    if ($msgParam === 'toggle_ok') {
        $msg = '全局 IP 屏蔽设置已更新';
    } elseif ($msgParam === 'csrf') {
        $msg = 'CSRF 校验失败，请重试';
        $msgType = 'error';
    }
}

// ========== 页面渲染 ==========
if ($msg) { adminAlert($msg, $msgType); }
?>
<!-- Tab 导航 -->
<div class="settings-tabs">
  <a href="#tab-members" class="settings-tab <?= $activeTab === 'members' ? 'active' : '' ?>" onclick="switchTab('members', this)">联盟成员</a>
  <a href="#tab-settings" class="settings-tab <?= $activeTab === 'settings' ? 'active' : '' ?>" onclick="switchTab('settings', this)">联盟设置</a>
  <a href="#tab-check" class="settings-tab <?= $activeTab === 'check' ? 'active' : '' ?>" onclick="switchTab('check', this)">检测脚本</a>
</div>

<!-- ========== Tab 1: 联盟成员 ========== -->
<div id="tab-members" class="tab-panel <?= $activeTab === 'members' ? 'active' : '' ?>">

    <!-- 统计卡片 -->
    <div class="stat-grid mb-af8d">
        <div class="stat-card">
            <div class="stat-icon icon-ad9d"><i class="ti ti-users"></i></div>
            <div class="stat-info">
                <div class="stat-value"><?= (int)$stats['total_count'] ?></div>
                <div class="stat-label">联盟成员</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon icon-bg-blue"><i class="ti ti-star"></i></div>
            <div class="stat-info">
                <div class="stat-value"><?= (int)$stats['manual_count'] ?></div>
                <div class="stat-label">站长推荐</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon icon-bf83"><i class="ti ti-bolt"></i></div>
            <div class="stat-info">
                <div class="stat-value"><?= (int)$stats['auto_count'] ?></div>
                <div class="stat-label">自动加入</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon icon-bg-pink"><i class="ti ti-clock"></i></div>
            <div class="stat-info">
                <div class="stat-value"><?= (int)$stats['pending_count'] ?></div>
                <div class="stat-label">待审核</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon icon-3c3e"><i class="ti ti-refresh"></i></div>
            <div class="stat-info">
                <div class="stat-value">—</div>
                <div class="stat-label">今日检测</div>
            </div>
        </div>
    </div>

    <div class="grid-2-start">
        <!-- 左侧：联盟成员 -->
        <div class="card">
            <div class="card-header d-flex justify-between items-center">
                <span class="card-title"><i class="ti ti-users"></i> 联盟成员</span>
                <form method="POST" class="d-inline">
                    <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
                    <input type="hidden" name="action" value="check_all">
                    <button type="submit" class="btn btn-sm btn-secondary" onclick="return confirm('即将触发全量检测，自动移出连续3次未检测到联盟代码的站点，确定继续？')"><i class="ti ti-refresh"></i> 全量检测</button>
                </form>
            </div>

            <?php
            $tab = Security::enum($_GET['subtab'] ?? 'all', ['all', 'pending'], 'all');
            $displayMembers = $tab === 'pending' ? $wormhole->getMembers('pending') : $wormhole->getMembers();
            ?>
            <div class="flex-p-gap-b500">
                <a href="<?= Security::eAttr(adminUrl('plugin.php?p=wormhole&tab=members&subtab=all')) ?>" class="btn btn-sm <?= $tab === 'all' ? 'btn-primary' : 'btn-ghost' ?> rounded-top-6">已审核</a>
                <?php if ((int)$stats['pending_count'] > 0): ?>
                <a href="<?= Security::eAttr(adminUrl('plugin.php?p=wormhole&tab=members&subtab=pending')) ?>" class="btn btn-sm <?= $tab === 'pending' ? 'btn-primary' : 'btn-ghost' ?> flex-center-gap-bbea">
                    待审核
                    <span class="badge badge-danger text-p-8470"><?= (int)$stats['pending_count'] ?></span>
                </a>
                <?php endif; ?>
            </div>

            <?php if (empty($displayMembers)): ?>
            <div class="empty-state p-24">
                <div class="icon"><i class="ti ti-world-question"></i></div>
                <p><?= $tab === 'pending' ? '暂无待审核站点' : '暂无联盟成员' ?></p>
                <?php if ($tab !== 'pending'): ?>
                <p class="text-mt-c639">从右侧添加站点，或通过前台嵌入代码自动加入</p>
                <?php endif; ?>
            </div>
            <?php else: ?>
            <form id="batchForm" method="POST" class="m-0">
                <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
                <input type="hidden" name="action" value="batch_approve">
                <table class="data-table table-full-sm">
                    <thead>
                        <tr class="table-th">
                            <th width="30"><input type="checkbox" id="checkAll" onclick="toggleAll(this)"></th>
                            <th>站点</th>
                            <th width="70">类型</th>
                            <th width="90">来源</th>
                            <th width="80">最后检测</th>
                            <th width="50">失败</th>
                            <th width="120">操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($displayMembers as $m):
                            $id = (int)$m['id'];
                            $name = $m['name'] ?? '';
                            $url = $m['url'] ?? '';
                            $status = $m['wormhole_status'] ?? 'none';
                            $source = $m['wormhole_source_domain'] ?? '';
                            $lastCheck = $m['wormhole_last_check'] ?? '';
                            $failCount = (int)($m['wormhole_check_fail'] ?? 0);
                            $domain = getDisplayDomain($url);
                        ?>
                        <tr class="tr-border">
                            <td class="py-10 px-6"><input type="checkbox" name="site_ids[]" value="<?= $id ?>"></td>
                            <td class="py-10 px-6">
                                <div class="fw-600"><?= Security::e($name) ?></div>
                                <div class="text-xs-dim-3"><?= Security::e($domain) ?></div>
                            </td>
                            <td class="py-10 px-6">
                                <?php if ($status === 'manual'): ?>
                                <span class="badge badge-info">站长推荐</span>
                                <?php elseif ($status === 'pending'): ?>
                                <span class="badge badge-warning">待审核</span>
                                <?php else: ?>
                                <span class="badge badge-secondary">自动</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-p-5cd4"><?= Security::e($source) ?: '—' ?></td>
                            <td class="text-p-5cd4"><?= Security::e($lastCheck) ?: '—' ?></td>
                            <td class="py-10 px-6">
                                <?php if ($failCount > 0): ?>
                                <span class="badge badge-danger"><?= (int)$failCount ?></span>
                                <?php else: ?>
                                <span class="text-muted">0</span>
                                <?php endif; ?>
                            </td>
                            <td class="py-10 px-6">
                                <?php /* 行内按钮用 form="..." 关联到表格外的独立表单：HTML 不允许 form 嵌套，
                                   套在这里会被浏览器丢弃，点按钮提交的就成了上面的批量表单。 */ ?>
                                <?php if ($status === 'pending'): ?>
                                <div class="flex-gap-4">
                                    <button type="submit" form="whRow<?= $id ?>" name="action" value="approve"
                                            class="btn btn-sm btn-success">通过</button>
                                    <button type="submit" form="whRow<?= $id ?>" name="action" value="reject"
                                            class="btn btn-sm btn-danger"
                                            onclick="return confirm('确定拒绝该站点加入联盟？')">拒绝</button>
                                </div>
                                <?php else: ?>
                                <button type="submit" form="whRow<?= $id ?>" name="action" value="remove"
                                        class="btn btn-sm btn-danger"
                                        onclick="return confirm('确定将该站点移出虫洞联盟？')">移出</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </form>

            <?php /* 行内「通过/拒绝/移出」的独立表单：必须放在批量表单外面（HTML 不允许 form 嵌套） */ ?>
            <?php foreach ($displayMembers as $whMember):
                $whMid = (int)($whMember['id'] ?? 0);
                if ($whMid <= 0) continue;
            ?>
            <form id="whRow<?= $whMid ?>" method="POST" style="display:none">
                <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
                <input type="hidden" name="site_id" value="<?= $whMid ?>">
            </form>
            <?php endforeach; ?>

            <?php if ($tab === 'pending' && count($displayMembers) > 1): ?>
            <div class="px-16-py-12-border-top">
                <button type="button" class="btn btn-primary" onclick="submitBatchApprove()">批量通过</button>
            </div>
            <script>
            function toggleAll(cb) {
                var items = document.querySelectorAll('input[name="site_ids[]"]');
                for (var i = 0; i < items.length; i++) { items[i].checked = cb.checked; }
            }
            function submitBatchApprove() {
                var checked = document.querySelectorAll('input[name="site_ids[]"]:checked');
                if (checked.length === 0) { alert('请至少选择一个站点'); return; }
                if (!confirm('确定批量通过 ' + checked.length + ' 个站点？')) return;
                document.getElementById('batchForm').submit();
            }
            </script>
            <?php endif; ?>
            <?php endif; ?>
        </div>

        <!-- 右侧：添加站点 + 嵌入代码 -->
        <div>
            <!-- 添加站点 -->
            <div class="card mb-20">
                <div class="card-header">
                    <span class="card-title"><i class="ti ti-plus"></i> 添加站点</span>
                </div>
                <div class="p-16">
                    <form method="GET" class="flex-mb-gap-e274" action="<?= Security::eAttr(adminUrl('plugin.php?p=wormhole&tab=members')) ?>">
                        <input type="text" name="q" value="<?= Security::eAttr($_GET['q'] ?? '') ?>" placeholder="搜索站点名称或域名..." class="form-input flex-1">
                        <input type="hidden" name="p" value="wormhole">
                        <input type="hidden" name="tab" value="members">
                        <button type="submit" class="btn btn-primary"><i class="ti ti-search"></i> 搜索</button>
                    </form>

                    <?php
                    $q = trim($_GET['q'] ?? '');
                    $searchResults = [];
                    if ($q !== '') {
                        $like = '%' . $q . '%';
                        $searchResults = Database::query(
                            "SELECT id, name, url, br_pc, br_mobile
                             FROM " . table('sites') . "
                             WHERE status = 'published'
                               AND (name LIKE ? OR url LIKE ?)
                               AND (wormhole_status = 'none' OR wormhole_status IS NULL OR wormhole_status = '' OR wormhole_status = 'pending')
                             ORDER BY br_pc DESC, br_mobile DESC
                             LIMIT 20",
                            [$like, $like]
                        );
                    }
                    ?>

                    <?php if ($q === ''): ?>
                    <div class="empty-center-md">
                        <i class="ti ti-search icon-32-block"></i>
                        <p class="fs-13">输入关键词搜索站点</p>
                    </div>
                    <?php elseif (empty($searchResults)): ?>
                    <div class="empty-center-md">
                        <i class="ti ti-mood-empty icon-32-block"></i>
                        <p class="fs-13">未找到匹配的站点</p>
                        <p class="text-mt-1357">可能已加入联盟，或不存在该站点</p>
                    </div>
                    <?php else: ?>
                    <div class="style-d6f8">
                        <p class="text-mb-0bdc">共 <?= count($searchResults) ?> 个结果</p>
                        <?php foreach ($searchResults as $s):
                            $id = (int)$s['id'];
                            $name = $s['name'] ?? '';
                            $url = $s['url'] ?? '';
                            $brPc = (int)($s['br_pc'] ?? 0);
                            $brMobile = (int)($s['br_mobile'] ?? 0);
                            $domain = getDisplayDomain($url);
                        ?>
                        <div class="flex-center-bg-mb-p-gap-4b11">
                            <div class="flex-1 text-ellipsis">
                                <div class="text-sm-bold"><?= Security::e($name) ?></div>
                                <div class="text-xs-dim-3"><?= Security::e($domain) ?></div>
                            </div>
                            <span class="badge badge-info">BR<?= $brPc ?></span>
                            <form method="POST" class="d-inline">
                                <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
                                <input type="hidden" name="action" value="add">
                                <input type="hidden" name="site_id" value="<?= $id ?>">
                                <button type="submit" class="btn btn-sm btn-success" onclick="return confirm('确定将「<?= Security::eAttr($name) ?>」加入虫洞联盟？')"><i class="ti ti-plus"></i> 加入</button>
                            </form>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 嵌入代码 -->
            <div class="card">
                <div class="card-header">
                    <span class="card-title"><i class="ti ti-code"></i> 联盟嵌入代码</span>
                </div>
                <div class="mb-16">
                    <label class="label-block">JS 嵌入（推荐）</label>
                    <div class="code-block"><?= Security::e($jsEmbed) ?></div>
                    <button type="button" class="btn btn-sm btn-secondary mt-6" onclick='copyCode(this, <?= json_encode($jsEmbed, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>复制代码</button>
                </div>
                <div>
                    <label class="label-block">传送友链</label>
                    <div class="code-block"><?= Security::e($linkCode) ?></div>
                    <button type="button" class="btn btn-sm btn-secondary mt-6" onclick='copyCode(this, <?= json_encode($linkCode, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>复制代码</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ========== Tab 2: 联盟设置 ========== -->
<div id="tab-settings" class="tab-panel <?= $activeTab === 'settings' ? 'active' : '' ?>">
    <div class="card">
        <div class="card-header">
            <span class="card-title"><i class="ti ti-settings"></i> 联盟设置</span>
        </div>
    <?php
    $wormholeEnable = Plugin::config('wormhole', 'enable', '1') === '1';
    $wormholeNeedReview = Plugin::config('wormhole', 'need_review', '0') === '1';
    $rateLimit = (int)Plugin::config('wormhole', 'rate_limit', '1');
    ?>
    <form method="POST" class="p-16">
        <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
        <input type="hidden" name="action" value="save_settings">

        <div class="form-group">
            <label class="flex-center-gap-10">
                <input type="checkbox" name="wormhole_enable" value="1" <?= $wormholeEnable ? 'checked' : '' ?> class="wh-18">
                <span><strong>启用联盟</strong></span>
            </label>
            <div class="form-help">关闭后前台不再响应虫洞联盟自动加入请求</div>
        </div>

        <div class="form-group">
            <label class="flex-center-gap-10">
                <input type="checkbox" name="wormhole_need_review" value="1" <?= $wormholeNeedReview ? 'checked' : '' ?> class="wh-18">
                <span><strong>新成员需审核</strong></span>
            </label>
            <div class="form-help">开启后自动加入的站点需管理员审核后才显示在联盟中</div>
        </div>

        <div class="form-group">
            <label>兜底分类</label>
            <input type="text" name="wormhole_fallback_category" value="<?= Security::eAttr(Plugin::config('wormhole', 'fallback_category', '1')) ?>" placeholder="ID 或 slug" class="form-input" style="max-width:200px">
            <div class="form-help">自动加入联盟时，站点默认归入的分类 ID 或别名</div>
        </div>

        <div class="form-group">
            <label>自动加入频率限制（次/小时）</label>
            <input type="number" class="form-input" name="plugin_wormhole_rate_limit" value="<?= $rateLimit ?>" min="0" max="100" style="max-width:200px">
            <div class="form-help">同一域名每小时最多自动加入联盟次数，0=不限制</div>
        </div>

        <div class="form-group">
            <label>前台入口挂载元素选择器</label>
            <input type="text" name="wormhole_mount_selector" value="<?= Security::eAttr(Plugin::config('wormhole', 'mount_selector', '')) ?>" placeholder="如：.nav 或 #wormhole-entry" class="form-input">
            <div class="form-help">填写 CSS 选择器后，虫洞联盟入口会插入匹配到的第一个元素内；留空则显示在主题侧边栏底部。</div>
        </div>

        <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy"></i> 保存设置</button>
    </form>
    </div>
</div>

<!-- ========== Tab 3: 检测脚本 ========== -->
<div id="tab-check" class="tab-panel <?= $activeTab === 'check' ? 'active' : '' ?>">
    <div class="card mb-20">
        <div class="card-header">
            <span class="card-title"><i class="ti ti-terminal"></i> 宝塔计划任务设置</span>
        </div>
        <div class="p-16">
            <p class="mb-12">建议每 6~12 小时执行一次全量检测，自动清理已移除联盟代码的站点。</p>
            <div class="flex-gap-8-wrap-center-mb-8">
                <span class="fw-600">脚本路径：</span>
                <code class="icon-text-p-6bb6"><?= Security::e($_SERVER['DOCUMENT_ROOT'] . '/plugins/wormhole/cron_check.php') ?></code>
                <button type="button" class="btn btn-sm btn-secondary" onclick="copyPath(this)">复制路径</button>
            </div>
            <div class="flex-gap-8-wrap-center">
                <span class="fw-600">宝塔命令示例：</span>
                <code class="icon-text-p-6bb6">php <?= Security::e($_SERVER['DOCUMENT_ROOT']) ?>/plugins/wormhole/cron_check.php</code>
            </div>
            <div class="form-help mt-8">提示：脚本已随插件迁入 <code>plugins/wormhole/</code>，若计划任务里仍是旧路径 <code>core/cron_wormhole_check.php</code> 请一并修改；执行用户建议设为 <code>www</code>，否则当天日志目录会变成 root 属主导致日志写不进（详见日志使用文档）。</div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <span class="card-title"><i class="ti ti-refresh"></i> 手动全量检测</span>
        </div>
        <div class="p-16">
            <p class="mb-12">立即触发一次全量检测，自动移出连续 3 次未检测到联盟代码的站点。</p>
            <form method="POST" class="m-0">
                <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
                <input type="hidden" name="action" value="check_all">
                <button type="submit" class="btn btn-primary" onclick="return confirm('即将触发全量检测，自动移出连续3次未检测到联盟代码的站点，确定继续？')"><i class="ti ti-refresh"></i> 立即全量检测</button>
            </form>
        </div>
    </div>

    <?php if (is_array($checkResult) && !empty($checkResult)): ?>
    <div class="card mt-20">
        <div class="card-header flex-between-center">
            <span class="card-title">
                <i class="ti ti-report"></i> 最近一次检测结果
                <?php if (!empty($checkResult['time'])): ?>
                <span class="text-xs-dim-3" style="font-weight:400;margin-left:8px;"><?= Security::e($checkResult['time']) ?></span>
                <?php endif; ?>
            </span>
            <form method="POST" class="m-0">
                <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
                <input type="hidden" name="action" value="clear_check_result">
                <button type="submit" class="btn btn-sm btn-ghost"><i class="ti ti-x"></i> 清除结果</button>
            </form>
        </div>
        <div class="p-16">
            <p class="mb-12">
                检测 <?= (int)($checkResult['checked'] ?? 0) ?> 个 ·
                通过 <?= (int)($checkResult['passed'] ?? 0) ?> 个 ·
                <span style="color:#dc2626;">失败 <?= (int)($checkResult['failed'] ?? 0) ?> 个</span> ·
                移出 <?= (int)($checkResult['removed'] ?? 0) ?> 个
            </p>

            <?php if (!empty($checkResult['details'])): ?>
            <table class="table" style="width:100%;border-collapse:collapse;font-size:13px;">
                <thead>
                    <tr style="background:#f8f9fa;">
                        <th style="padding:8px 10px;border:1px solid #e9ecef;text-align:left;">站点</th>
                        <th style="padding:8px 10px;border:1px solid #e9ecef;text-align:left;">URL</th>
                        <th style="padding:8px 10px;border:1px solid #e9ecef;text-align:center;width:110px;">结果</th>
                        <th style="padding:8px 10px;border:1px solid #e9ecef;text-align:center;width:70px;">累计失败</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($checkResult['details'] as $d):
                        $dResult = $d['result'] ?? '';
                        $dFails = (int)($d['fails'] ?? 0);
                        $dUrl = $d['url'] ?? '';
                        if ($dResult === 'pass') {
                            $badge = '<span style="color:#16a34a;font-weight:600;"><i class="ti ti-circle-check"></i> 通过</span>';
                        } elseif ($dResult === 'fetch_failed') {
                            $badge = '<span style="color:#dc2626;font-weight:600;"><i class="ti ti-alert-circle"></i> 抓取失败</span>';
                        } else {
                            $badge = '<span style="color:#d97706;font-weight:600;"><i class="ti ti-alert-triangle"></i> 未检测到代码</span>';
                        }
                    ?>
                    <tr>
                        <td style="padding:8px 10px;border:1px solid #e9ecef;font-weight:600;"><?= Security::e($d['name'] ?? '') ?></td>
                        <td style="padding:8px 10px;border:1px solid #e9ecef;word-break:break-all;">
                            <?php if ($dUrl): ?>
                            <a href="<?= Security::safeUrl($dUrl) ?>" target="_blank" rel="noopener"><?= Security::e($dUrl) ?></a>
                            <?php else: ?><span style="color:#ccc;">-</span><?php endif; ?>
                        </td>
                        <td style="padding:8px 10px;border:1px solid #e9ecef;text-align:center;"><?= $badge ?></td>
                        <td style="padding:8px 10px;border:1px solid #e9ecef;text-align:center;">
                            <?php if ($dFails > 0): ?>
                            <span class="badge badge-danger"><?= $dFails ?> / 3</span>
                            <?php else: ?>
                            <span style="color:#9ca3af;">0</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="flex-mt-gap-8" style="margin-top:12px;font-size:12px;color:#6b7280;line-height:1.7;">
                <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:10px 14px;">
                    <strong style="color:#b91c1c;">结果说明：</strong>
                    「抓取失败」= 无法获取对方首页（超时/被拦截/证书问题等），不算未挂码；
                    「未检测到代码」= 能打开页面但没找到本站联盟嵌入代码。
                    连续 3 次未检测到代码（累计失败 = 3）才会自动移出联盟。
                </div>
            </div>
            <?php endif; ?>
        </div>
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
    // 更新 URL hash，便于刷新后保持当前 Tab（保留 p=wormhole，防止丢失插件参数）
    if (history.replaceState) {
        history.replaceState(null, null, <?= json_encode(adminUrl('plugin.php?p=wormhole&tab=')) ?> + tabId);
    }
}

function copyCode(btn, code) {
    var text = code;
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(function() {
            var orig = btn.textContent;
            btn.textContent = '已复制';
            btn.classList.add('btn-success');
            setTimeout(function() {
                btn.textContent = orig;
                btn.classList.remove('btn-success');
            }, 2000);
        });
    } else {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        try { document.execCommand('copy'); } catch(e) {}
        document.body.removeChild(ta);
        var orig = btn.textContent;
        btn.textContent = '已复制';
        setTimeout(function() { btn.textContent = orig; }, 2000);
    }
}

function copyPath(btn) {
    var path = btn.previousElementSibling.textContent.trim();
    copyCode(btn, path);
}

</script>

