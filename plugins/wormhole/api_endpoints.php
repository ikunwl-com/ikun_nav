<?php
/**
 * 虫洞联盟插件 - 内部 API 端点
 *
 * 由 plugins/wormhole/include.php 通过 api_routes 过滤器注册到核心 API 路由，
 * 仅插件启用时生效。核心 api/index.php 不再包含任何虫洞业务代码。
 */

if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Forbidden');
}

// ==================== 虫洞联盟 API ====================

/**
 * GET /api/?endpoint=wormhole
 * 返回联盟成员站点列表（JSON，用于 /wormhole/ 页面展示）
 */
function api_wormhole_display(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');

    $wormhole = new WormholeModel();
    $members  = $wormhole->getMembers();
    Logger::log('wormhole_display', '获取联盟成员列表，共 ' . count($members) . ' 个站点');

    $items = array_map(function ($m) {
        $url = $m['url'] ?? '';
        // 确保 URL 有协议头
        if ($url !== '' && !preg_match('/^https?:\/\//i', $url)) {
            $url = 'https://' . ltrim($url, '/');
        }
        // 解析标签
        $tags = [];
        if (!empty($m['tags'])) {
            $tagsRaw = is_string($m['tags']) ? json_decode($m['tags'], true) : $m['tags'];
            if (is_array($tagsRaw)) {
                $tags = $tagsRaw;
            }
        }
        return [
            'name'        => $m['name'] ?? '',
            'url'         => $url,
            'domain'      => getDisplayDomain($url),
            'title'       => $m['name'] ?? '',  // 站点名称作为标题
            'description' => $m['description'] ?? '',  // 站点描述
            'keywords'    => implode(',', $tags),  // 标签转为关键词
        ];
    }, $members);

    echo json_encode(['success' => true, 'count' => count($items), 'data' => $items]);
    exit;
}

/**
 * GET /api/?endpoint=wormhole.js
 * 返回虫洞联盟 JS 脚本
 * 功能：外站挂载后，在页面底部展示 12 个随机联盟站点
 */
function api_wormhole_js(): void
{
    header('Content-Type: application/javascript; charset=utf-8');
    header('Access-Control-Allow-Origin: *');

    // 统一走核心取址函数（后台站点 URL → SITE_URL → 当前请求，且过滤 127.0.0.1/localhost）
    $siteUrl  = getSiteUrl();

    $apiUrl  = $siteUrl . '/api/?endpoint=wormhole-join';
    $dataUrl = $siteUrl . '/api/?endpoint=wormhole';

    $js = <<<'JS'
(function(){
    var d=document,
        api='__API_URL__',
        dataUrl='__DATA_URL__',
        siteUrl='__SITE_URL__';

    // 在同步阶段捕获脚本位置，否则异步回调后 currentScript 已失效
    var _script=d.currentScript;

    // ========== 自动上报（加入联盟）==========
    // 通过 fetch 访问加入接口，触发 Referer 上报
    try {
        var apiUrl = api;
        var ref = encodeURIComponent(window.location.href || '');
        apiUrl += (apiUrl.indexOf('?') > -1 ? '&' : '?') + 'ref=' + ref;
        // 使用 no-cors 模式，无需等待响应
        fetch(apiUrl, {mode: 'no-cors', referrerPolicy: 'no-referrer-when-downgrade'}).catch(function(){});
    } catch(e) {}

    // ========== 获取联盟成员并渲染 ==========
    function init(){
        if(!d.body)return;
        fetch(dataUrl)
            .then(function(r){return r.json();})
            .then(function(res){
                if(!res.success||!res.data||!res.data.length)return;
                var members=res.data;
                // Fisher-Yates 随机打乱
                for(var i=members.length-1;i>0;i--){
                    var j=Math.floor(Math.random()*(i+1));
                    var tmp=members[i];members[i]=members[j];members[j]=tmp;
                }
                // 截取前12个
                var list=members.slice(0,12);

                var box=d.createElement('div');
                box.id='wormhole-panel';
                box.style.cssText='padding:12px 0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif';

                var title=d.createElement('div');
                title.id='wormhole-title';
                title.textContent='🚀 虫洞联盟 · 随机站点';
                title.style.cssText='font-size:14px;color:#666;margin-bottom:10px;font-weight:500;padding-bottom:10px;border-bottom:1px solid #e0e0e0';
                box.appendChild(title);

                var listDiv=d.createElement('div');
                listDiv.id='wormhole-list';
                listDiv.style.cssText='display:flex;flex-wrap:wrap;gap:8px';

                for(var k=0;k<list.length;k++){
                    var m=list[k];
                    var a=d.createElement('a');
                    a.href=m.url||'#';
                    a.target='_blank';
                    a.rel='noopener nofollow';
                    a.textContent=m.name||'未知';
                    a.title=m.name||'';
                    a.style.cssText='display:inline-block;padding:5px 12px;background:#fff;border:1px solid #e0e0e0;border-radius:4px;font-size:13px;color:#333;text-decoration:none;transition:all .2s';
                    a.onmouseover=function(){this.style.borderColor='#4e73df';this.style.color='#4e73df';this.style.boxShadow='0 2px 6px rgba(78,115,223,.1)';};
                    a.onmouseout=function(){this.style.borderColor='#e0e0e0';this.style.color='#333';this.style.boxShadow='none';};
                    listDiv.appendChild(a);
                }
                box.appendChild(listDiv);

                // 智能定位：优先插到 <script> 标签原本的位置（用户挂载处）
                if (_script && _script.parentNode) {
                    _script.parentNode.insertBefore(box, _script.nextSibling);
                } else if (d.body.lastChild) {
                    d.body.insertBefore(box, d.body.lastChild);
                } else {
                    d.body.appendChild(box);
                }
            }).catch(function(e){});
    }

    if(d.readyState==='loading'){
        d.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
JS;

    $js = strtr($js, [
        '__API_URL__'  => $apiUrl,
        '__DATA_URL__' => $dataUrl,
        '__SITE_URL__' => $siteUrl,
    ]);
    echo $js;
    exit;
}

/**
 * GET /api/?endpoint=wormhole-teleport
 * 随机跳转到一个联盟站点
 * 支持参数:
 *   ref - 来源URL（JS/A-tag传入，用于自动加入联盟）
 *   action=redirect - 直接重定向到目标站点
 */
function api_wormhole_teleport(): void
{
    $wormhole = new WormholeModel();
    $member   = $wormhole->getRandomMember();

    // 获取来源：优先使用 GET ref 参数（JS/A-tag），其次使用 HTTP_REFERER
    $ref = $_GET['ref'] ?? '';
    if (empty($ref)) {
        $ref = $_SERVER['HTTP_REFERER'] ?? '';
    }

    // 检测 Referer，触发来源域名自动加入联盟
    $refDomain = '';
    if (!empty($ref)) {
        $refDomain = Security::extractDomain($ref);
        if ($refDomain && !Security::isInternalHost($refDomain)) {
            // 全局 IP 屏蔽 + 黑名单拦截：走核心统一入口（与提交收录 / 友链自动收录同一套规则）
            $screen = BlacklistModel::screenRequest(Security::getClientIP(), $refDomain);
            if (!empty($screen['blocked'])) {
                $refDomain = ''; // 清空，跳过后续自动加入逻辑
            }
        }
        if ($refDomain && !Security::isInternalHost($refDomain)) {
            // 异步触发加入逻辑（复用 wormhole-join 的处理）
            $tbl = Database::table('sites');
            $site = Database::queryOne(
                "SELECT id, wormhole_status FROM {$tbl} WHERE url LIKE ? AND status IN ('published', 'pending') LIMIT 1",
                ['%' . $refDomain . '%']
            );

            $wormholeEnabled = Plugin::config('wormhole', 'enable', '0') === '1';
            if ($wormholeEnabled && $site) {
                // 已收录站点：根据状态处理
                if ($site['wormhole_status'] === 'none') {
                    $wormholeNeedReview = Plugin::config('wormhole', 'need_review', '0') === '1';
                    if ($wormholeNeedReview) {
                        Database::execute(
                            "UPDATE {$tbl} SET wormhole_status = 'pending', wormhole_joined_at = NOW(), wormhole_last_check = NOW(), wormhole_check_fail = 0, wormhole_source_domain = ? WHERE id = ?",
                            [$refDomain, $site['id']]
                        );
                    } else {
                        $wormhole->joinAuto((int)$site['id'], $refDomain);
                    }
                } elseif ($site['wormhole_status'] === 'auto') {
                    $wormhole->markCheckPass((int)$site['id']);
                }
            } elseif ($wormholeEnabled && !$site) {
                // 未收录：自动创建并加入（复用 wormhole-join 逻辑）
                $catModel = new CategoryModel();
                $matchedCatId = $catModel->matchCategoryByKeywords($refDomain);
                if (!$matchedCatId) {
                    $fallbackRaw = trim(Plugin::config('wormhole', 'fallback_category', '1'));
                    $fallbackCat = null;
                    if (ctype_digit($fallbackRaw)) {
                        $fallbackCat = Database::queryOne("SELECT id FROM " . Database::table('categories') . " WHERE id = ?", [(int)$fallbackRaw]);
                    }
                    if (!$fallbackCat) {
                        $fallbackCat = Database::queryOne("SELECT id FROM " . Database::table('categories') . " WHERE slug = ?", [$fallbackRaw]);
                    }
                    $matchedCatId = $fallbackCat ? (int)$fallbackCat['id'] : (int)(Database::queryOne("SELECT id FROM " . Database::table('categories') . " WHERE is_show = 1 ORDER BY sort_order LIMIT 1")['id'] ?? 1);
                }

                $siteModel = new SiteModel();
                $wormholeNeedReview = Plugin::config('wormhole', 'need_review', '0') === '1';
                $siteId = $siteModel->create([
                    'name' => $refDomain,
                    'url' => 'https://' . $refDomain,
                    'category_id' => $matchedCatId,
                    'status' => $wormholeNeedReview ? 'pending' : 'published',
                    'source' => 'wormhole',
                    'submit_ip' => Security::getClientIP(),
                ]);

                if ($siteId > 0) {
                    if ($wormholeNeedReview) {
                        Database::execute("UPDATE {$tbl} SET wormhole_status = 'pending', wormhole_joined_at = NOW(), wormhole_last_check = NOW(), wormhole_check_fail = 0, wormhole_source_domain = ? WHERE id = ?", [$refDomain, $siteId]);
                    } else {
                        $wormhole->joinAuto((int)$siteId, $refDomain);
                    }

                    // 获取TDK + 权重（title/keywords 自动同步 name/tags，只更新 description 和权重）
                    $meta = fetchMetaData('https://' . $refDomain);
                    if (!empty($meta['description']) || isset($meta['br_pc'])) {
                        $updateData = ['description' => Security::cleanString($meta['description'] ?? '', 200)];
                        foreach (['br_pc','br_mobile','br_360','br_shenma'] as $bf) {
                            if (isset($meta[$bf])) $updateData[$bf] = max(0, min(10, (int)$meta[$bf]));
                        }
                        $siteModel->update($siteId, $updateData);
                    }
                }
            }
        }
    }

    // 无成员或请求直接重定向
    if (!$member) {
        if (($_GET['action'] ?? '') === 'redirect') {
            header('Location: ' . getSiteUrl());
            exit;
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => '暂无联盟站点']);
        exit;
    }

    // 直接重定向模式（适合 A-tag 嵌入）
    if (($_GET['action'] ?? '') === 'redirect') {
        $target = $member['url'];
        if (!preg_match('/^https?:\/\//i', $target)) {
            $target = 'https://' . $target;
        }
        header('Location: ' . $target);
        exit;
    }

    // JSON 模式（适合 JS 调用）
    header('Content-Type: application/json; charset=utf-8');
    $wormhole->incrementClickOut((int)$member['id']);
    echo json_encode([
        'success' => true,
        'url'     => $member['url'],
        'name'    => $member['name'] ?? '',
    ]);
    exit;
}

/**
 * GET /api/?endpoint=wormhole-join&ref=xxx
 * 外站 JS 主动上报域名，触发自动加入联盟
 */
function api_wormhole_join(): void
{
    header('Content-Type: image/gif');
    echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');

    // 写日志的快捷函数（统一使用 Logger 系统）
    $whLog = function(string $msg): void {
        Logger::log('wormhole_join', $msg);
    };

    // 记录原始请求参数（仅保留关键信息，不过度暴露 POST 内容）
    $refFromGet = $_GET['ref'] ?? '未提供';
    $requestUri = $_SERVER['REQUEST_URI'] ?? 'N/A';
    $whLog("[调试] 收到上报请求：ref={$refFromGet}，URI={$requestUri}");

    $domain = !empty($_GET['ref']) ? Security::extractDomain($_GET['ref']) : '';

    // 同时获取完整主机名（含 www/子域名），用于精确匹配避免子域名互相误判
    $refUrl = $_GET['ref'] ?? '';
    $parsed = parse_url($refUrl);
    $rawHost = ($parsed['host'] ?? '') ?: ($parsed['path'] ?? '');
    $rawHost = preg_replace('/:\d+$/', '', $rawHost);

    $whLog("[上报] 解析来源：原始域名={$rawHost}，处理后域名={$domain}");

    if (empty($domain) || Security::isInternalHost($domain)) {
        $whLog('[拒绝] 域名为空或属于内网地址');
        return;
    }

    // 过滤浏览器特殊伪协议（如 about:blank、javascript: 等）
    $badSchemes = ['about', 'javascript', 'data', 'blob', 'file', 'chrome', 'moz-extension'];
    foreach ($badSchemes as $scheme) {
        if (stripos($domain, $scheme . ':') === 0 || stripos($rawHost, $scheme . ':') === 0) {
            $whLog("[拒绝] 检测到非法伪协议：{$scheme}");
            return;
        }
    }

    // 全局 IP 屏蔽 + 黑名单拦截：走核心统一入口（与提交收录 / 友链自动收录同一套规则）
    $clientIp = Security::getClientIP();
    $screen   = BlacklistModel::screenRequest($clientIp, $domain);
    if (!empty($screen['blocked'])) {
        $whLog("[拒绝] {$screen['message']}（原因={$screen['reason']}，IP={$clientIp}，域名={$domain}）");
        return;
    }

    // 先查找该域名是否已收录
    $tbl = Database::table('sites');

    // 计算需要匹配的 host 变体：www 和非 www 互相识别
    $hostVariants = [$rawHost];
    if (preg_match('/^www\./i', $rawHost)) {
        $hostVariants[] = preg_replace('/^www\./i', '', $rawHost);
    } else {
        $hostVariants[] = 'www.' . $rawHost;
    }

    $likeClauses = [];
    $likeParams = [];
    foreach ($hostVariants as $h) {
        $likeClauses[] = "url LIKE ?";
        $likeParams[] = '%//' . $h . '%';
    }
    $site = Database::queryOne(
        "SELECT id, wormhole_status, status FROM {$tbl} WHERE " . implode(' OR ', $likeClauses) . " LIMIT 1",
        $likeParams
    );
    $whLog("[查询] 站点匹配结果（变体：" . implode(', ', $hostVariants) . "）：" . ($site ? "已收录（ID={$site['id']}，联盟状态={$site['wormhole_status']}）" : "未收录"));

    // ========== 已收录站点 ==========
    if ($site && in_array($site['status'], ['published', 'pending'])) {
        // 已在联盟中（非 none）：忽略，仅更新检测时间
        if ($site['wormhole_status'] !== 'none') {
            if ($site['wormhole_status'] === 'auto') {
                $wormhole = new WormholeModel();
                $wormhole->markCheckPass((int)$site['id']);
                $whLog("[加入] 该站点已是联盟成员，更新检测时间：{$domain}");
            } else {
                $whLog("[加入] 该站点状态为【{$site['wormhole_status']}】，无需重复处理：{$domain}");
            }
            return;
        }

        // 已收录但未加入联盟：直接加入
        $whLog("[加入] 已收录但未加入联盟，正在处理：{$domain}");
        $wormhole = new WormholeModel();
        $wormholeNeedReview = Plugin::config('wormhole', 'need_review', '0') === '1';
        if ($wormholeNeedReview) {
            $sql = "UPDATE {$tbl} SET
                    wormhole_status = 'pending',
                    wormhole_joined_at = NOW(),
                    wormhole_last_check = NOW(),
                    wormhole_check_fail = 0,
                    wormhole_source_domain = ?
                    WHERE id = ?";
            $result = Database::execute($sql, [$domain, (int)$site['id']]) > 0;
            $whLog("[加入] 已设为待审核状态：{$domain}（" . ($result ? '成功' : '失败') . "）");
        } else {
            $result = $wormhole->joinAuto((int)$site['id'], $domain);
            $whLog("[加入] 已直接加入联盟：{$domain}（" . ($result ? '成功' : '失败') . "）");
        }
        return;
    }

    // ========== 未收录站点：需要新建 ==========
    // 频率限制：仅对新站点生效，优先读取 wormhole 插件配置
    $pluginWhRate = Plugin::config('wormhole', 'rate_limit', null);
    $rateLimit = ($pluginWhRate !== null)
        ? (int)$pluginWhRate
        : (int)setting('rate_limit_wormhole', 1);
    if ($rateLimit > 0 && !Security::rateLimit("wormhole_join:{$domain}", $rateLimit, 3600)) {
        $whLog("[加入] 触发频率限制（域名：{$domain}）");
        return;
    }

    // 未收录则自动创建站点并加入联盟
    if (!$site) {
        $whLog("[加入] 未收录，正在自动创建站点并加入联盟：{$domain}");
        $siteModel = new SiteModel();
        $catModel = new CategoryModel();

        // 智能分类匹配：先用域名匹配
        $matchedCatId = $catModel->matchCategoryByKeywords($domain);
        if (!$matchedCatId) {
            $fallbackRaw = Plugin::config('wormhole', 'fallback_category', '1');
            $fallbackRaw = trim($fallbackRaw);
            $fallbackCat = null;
            if (ctype_digit($fallbackRaw)) {
                $fallbackCat = Database::queryOne("SELECT id FROM " . Database::table('categories') . " WHERE id = ?", [(int)$fallbackRaw]);
            }
            if (!$fallbackCat) {
                $fallbackCat = Database::queryOne("SELECT id FROM " . Database::table('categories') . " WHERE slug = ?", [$fallbackRaw]);
            }
            $matchedCatId = $fallbackCat ? (int)$fallbackCat['id'] : (int)(Database::queryOne("SELECT id FROM " . Database::table('categories') . " WHERE is_show = 1 ORDER BY sort_order LIMIT 1")['id'] ?? 1);
        }
        $catId = $matchedCatId;

        $wormholeNeedReview = Plugin::config('wormhole', 'need_review', '0') === '1';
        $siteId = $siteModel->create([
            'name' => $domain,
            'url' => 'https://' . $domain,
            'category_id' => $catId,
            'status' => $wormholeNeedReview ? 'pending' : 'published',
            'source' => 'wormhole',
            'submit_ip' => Security::getClientIP(),
        ]);

        $whLog("[加入] 站点创建结果：{$domain}（ID={$siteId}）");

        if ($siteId > 0) {
            $wormhole = new WormholeModel();
            $wormholeNeedReview = Plugin::config('wormhole', 'need_review', '0') === '1';
            if ($wormholeNeedReview) {
                Database::execute("UPDATE {$tbl} SET wormhole_status = 'pending', wormhole_joined_at = NOW(), wormhole_last_check = NOW(), wormhole_check_fail = 0, wormhole_source_domain = ? WHERE id = ?", [$domain, $siteId]);
                $whLog("[加入] 已设为待审核状态：{$domain}");
            } else {
                $joinResult = $wormhole->joinAuto((int)$siteId, $domain);
                $whLog("[加入] 已加入联盟：{$domain}（" . ($joinResult ? '成功' : '失败') . "）");
            }

        // 自动获取 TDK + 权重并更新
        $meta = fetchMetaData('https://' . $domain);
        if (!empty($meta['title']) || !empty($meta['description']) || isset($meta['br_pc']) || !empty($meta['keywords'])) {
            $updateData = [];
            if (!empty($meta['title'])) {
                // 统一标题策略：短段 → 主标题，长段 → 副标题
                $split = splitSiteTitle($meta['title']);
                if (!empty($split['name'])) {
                    $updateData['name'] = Security::cleanString($split['name'], 100);
                    $updateData['subtitle'] = Security::cleanString($split['subtitle'], 200);
                }
            }
            if (!empty($meta['description'])) {
                $updateData['description'] = Security::cleanString($meta['description'], 200);
            }
            if (!empty($meta['keywords'])) {
                $keywords = array_slice(array_filter(array_map('trim', explode(',', $meta['keywords']))), 0, 10);
                $updateData['tags'] = json_encode($keywords, JSON_UNESCAPED_UNICODE);
            }
            foreach (['br_pc','br_mobile','br_360','br_shenma'] as $bf) {
                if (isset($meta[$bf])) $updateData[$bf] = max(0, min(10, (int)$meta[$bf]));
            }
            if (!empty($updateData)) {
                $siteModel->update($siteId, $updateData);
                $whLog("[加入] 已更新站点信息：标题/描述/标签/权重，{$domain}");
            }
        }
        }
        return;
    }

    Logger::log('wormhole_join', "站点查找结果：" . ($site ? "已收录（ID={$site['id']}，状态={$site['wormhole_status']}）" : "未收录"));
    return;
}

// ===== 端点注册：插件启用后随 include.php 加载本文件自动生效 =====
Plugin::addFilter('api_routes', function (array $routes): array {
    return array_merge($routes, [
        'wormhole'          => ['GET', 'api_wormhole_display'],
        'wormhole.js'       => ['GET', 'api_wormhole_js'],
        'wormhole-teleport' => ['GET', 'api_wormhole_teleport'],
        'wormhole-join'     => ['GET', 'api_wormhole_join'],
    ]);
});
