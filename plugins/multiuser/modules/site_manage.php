<?php
/**
 * 模块：站点管理 + 已有站点认领/站长认证（site_manage）
 *  - 编辑自己名下站点（site_manage_edit / site_manage_save），编辑已发布站点后回退待审核（UGC 治理）
 *  - 认领无主站点：file(文件) / meta(首页标签) / dns(TXT) 三种所有权验证 + manual 人工审核
 *  - 后台审核认领：通过后把 sites.mu_user_id 绑定给认领人
 */

if (!defined('APP_VERSION')) die('Forbidden');

class MuSiteManageModule extends MuModule
{
    public $key = 'site_manage';
    public $title = '站点管理';
    public $icon = 'ti ti-world-www';
    public $adminSwitch = '站点管理与认领认证';
    public $adminTitle = '认领审核';

    /** 校验站点归属当前用户，返回站点行，否则 null */
    private function ownSite(int $uid, int $siteId): ?array
    {
        return Database::queryOne(
            "SELECT * FROM " . Database::table('sites') . " WHERE id=? AND mu_user_id=?", [$siteId, $uid]
        );
    }

    /**
     * 旧 action 名兼容：本模块早期把认领相关的入口写成了 site_claim_apply / site_claim_check，
     * 但模块 key 是 site_manage —— 前缀对不上时 MuModules::resolve() 解析不到模块，POST 会被静默丢弃
     * （站长反馈：填完认领点提交，跳回用户中心、没提示、后台也没有待审核记录）。
     * 现在表单已改用 site_manage_apply / site_manage_check，旧名登记在此，老页面仍可提交。
     */
    public function postAliases(): array
    {
        return [
            'site_claim_apply' => 'apply',
            'site_claim_check' => 'check',
        ];
    }

    /** 尽力发起 HTTP GET（外连验证用；优先 curl，退化 file_get_contents；都不行返回 null 转人工审核） */
    private function httpGet(string $url)
    {
        if (!filter_var($url, FILTER_VALIDATE_URL)) return null;
        if (class_exists('MuHttp')) {
            try {
                $r = MuHttp::get($url, ['User-Agent: mu-site-verify/1.0'], 8);
                if ($r['ok'] && $r['status'] >= 200 && $r['status'] < 400) {
                    return $r['body'];
                }
                return null;
            } catch (Throwable $e) {
                return null;
            }
        }
        if (!ini_get('allow_url_fopen')) return null;
        $ctx = stream_context_create(['http' => ['timeout' => 6, 'method' => 'GET', 'header' => "User-Agent: mu-verify\r\n"]]);
        $v = @file_get_contents($url, false, $ctx);
        return $v === false ? null : $v;
    }

    /**
     * 自动校验站点所有权，返回是否通过；任何不确定都返回 false（交人工审核）
     */
    public function checkOwnership(array $site, array $claim): bool
    {
        $parts = parse_url($site['url']);
        if (empty($parts['host'])) return false;
        $scheme = $parts['scheme'] ?? 'http';
        $base = $scheme . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $code = $claim['verify_code'];

        try {
            if ($claim['verify_type'] === 'file') {
                $body = $this->httpGet($base . '/mu_verify_' . $code . '.txt');
                return $body !== null && strpos(trim($body), $code) !== false;
            }
            if ($claim['verify_type'] === 'meta') {
                $body = $this->httpGet($base . '/');
                return $body !== null && preg_match('/<meta[^>]+name=["\']mu-site-verify["\'][^>]+content=["\']' . preg_quote($code, '/') . '["\']/i', $body) === 1;
            }
            if ($claim['verify_type'] === 'dns') {
                if (!function_exists('dns_get_record')) return false;
                $records = @dns_get_record($parts['host'], DNS_TXT);
                if (!$records) return false;
                foreach ($records as $r) {
                    if (isset($r['txt']) && strpos($r['txt'], $code) !== false) return true;
                }
            }
        } catch (Throwable $e) {
            return false;
        }
        return false; // manual 或检测失败
    }

    public function render(array $user, array $get, string $sub = ''): string
    {
        $uid = (int)$user['id'];

        // ---------------- 编辑站点 ----------------
        if ($sub === 'edit') {
            return $this->renderEdit($uid, (int)($get['id'] ?? 0));
        }
        // ---------------- 认领站点 ----------------
        if ($sub === 'claim') {
            return $this->renderClaim($uid);
        }

        // ---------------- 默认：我的站点管理 ----------------
        $page = max(1, (int)($get['page'] ?? 1));
        $perPage = 15;
        $offset = ($page - 1) * $perPage;
        $sites = Database::query(
            "SELECT * FROM " . Database::table('sites') . " WHERE mu_user_id=? ORDER BY id DESC LIMIT {$perPage} OFFSET {$offset}", [$uid]
        );
        $total = (int)Database::scalar("SELECT COUNT(*) FROM " . Database::table('sites') . " WHERE mu_user_id=?", [$uid]);
        $statusMap = ['published' => ['已发布', 'mu-b-published'], 'pending' => ['待审核', 'mu-b-pending'],
                      'rejected' => ['已拒绝', 'mu-b-rejected'], 'offline' => ['已下线', 'mu-b-offline']];
        ob_start();
        ?>
        <div class="mu-card">
          <div class="mu-row-between" style="margin-bottom:14px">
            <h2 style="margin:0;font-size:17px">我管理的站点（<?= $total ?>）</h2>
            <a class="mu-btn mu-btn-sm" href="<?= mu_url('site_manage_claim') ?>" style="text-decoration:none"><i class="ti ti-certificate"></i>认领已有站点</a>
          </div>
          <?php if (!$sites): ?>
            <div class="mu-empty"><i class="ti ti-world-www" style="font-size:36px"></i><p>名下还没有站点，去提交或认领一个吧</p></div>
          <?php else: ?>
          <div style="overflow-x:auto">
          <table class="mu-table">
            <thead><tr><th>ID</th><th>站点</th><th>状态</th><th>操作</th></tr></thead>
            <tbody>
            <?php foreach ($sites as $s): [$t,$c] = $statusMap[$s['status']] ?? [$s['status'],'mu-b-offline']; ?>
              <tr>
                <td><?= (int)$s['id'] ?></td>
                <td><strong><?= Security::e($s['name']) ?></strong><div style="color:#aaa;font-size:12px"><?= Security::e(parseDomain($s['url'])) ?></div></td>
                <td><span class="mu-badge <?= $c ?>"><?= $t ?></span></td>
                <td><a class="mu-btn mu-btn-sm mu-btn-ghost" style="text-decoration:none" href="<?= mu_url('site_manage_edit', ['id'=>(int)$s['id']]) ?>">编辑</a></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
          </div>
          <?= $this->pager($total, $page, $perPage, mu_url('site_manage')) ?>
          <?php endif; ?>
        </div>

        <?php // 我的认领记录 ?>
        <div class="mu-card">
          <h2 style="font-size:17px;margin:0 0 14px">我的认领记录</h2>
          <?php
          $claims = Database::query(
              "SELECT c.*, s.name AS site_name, s.url AS site_url FROM " . Database::table('multiuser_site_claim') . " c
               LEFT JOIN " . Database::table('sites') . " s ON s.id=c.site_id WHERE c.user_id=? ORDER BY c.id DESC", [$uid]);
          if (!$claims) echo '<div class="mu-empty" style="padding:20px">暂无认领记录</div>';
          $cMap = ['pending'=>'待审核/待验证','approved'=>'已通过','rejected'=>'已驳回'];
          foreach ($claims as $c): ?>
            <div style="padding:11px 0;border-bottom:1px solid #f3f4f6">
              <div style="display:flex;align-items:center;gap:10px">
                <i class="ti ti-certificate"></i>
                <span style="flex:1">
                  <strong><?= Security::e($c['site_name'] ?? ('站点#'.$c['site_id'])) ?></strong>
                  <?php if (!empty($c['site_url'])): ?>
                    <span style="color:#999;font-size:12px">· <?= Security::e(parseDomain($c['site_url'])) ?></span>
                  <?php endif; ?>
                  <span style="color:#999;font-size:12px">· <?= Security::e($c['verify_type']) ?> 验证</span>
                </span>
                <span class="mu-badge <?= $c['status']==='approved'?'mu-b-published':($c['status']==='rejected'?'mu-b-rejected':'mu-b-pending') ?>"><?= $cMap[$c['status']] ?? $c['status'] ?></span>
                <?php if ($c['status']==='pending' && in_array($c['verify_type'],['file','meta','dns'])): ?>
                  <form method="POST" action="<?= mu_url('site_manage_check') ?>" style="margin:0">
                    <?= Security::csrfField() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                    <button class="mu-btn mu-btn-sm mu-btn-ghost" style="width:auto">我已完成验证</button>
                  </form>
                <?php endif; ?>
              </div>
              <?php if ($c['status']==='pending' && in_array($c['verify_type'],['file','meta','dns'])): ?>
                <div style="margin-top:8px;padding:10px 12px;background:#f8f9fc;border-radius:10px;font-size:13px;color:#555;line-height:1.9">
                  专属验证码：<code style="font-size:13px;color:#667eea"><?= Security::e($c['verify_code']) ?></code><br>
                  <?php if ($c['verify_type']==='file'): ?>
                    在网站根目录创建文件 <code>mu_verify_<?= Security::e($c['verify_code']) ?>.txt</code>，内容填验证码
                  <?php elseif ($c['verify_type']==='meta'): ?>
                    首页 &lt;head&gt; 内加入 <code>&lt;meta name="mu-site-verify" content="<?= Security::e($c['verify_code']) ?>"&gt;</code>
                  <?php else: ?>
                    为域名添加 TXT 解析记录，记录值填验证码
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    private function renderEdit(int $uid, int $siteId): string
    {
        $site = $this->ownSite($uid, $siteId);
        if (!$site) {
            return '<div class="mu-card"><div class="mu-msg mu-msg-err"><i class="ti ti-alert-circle"></i>站点不存在或不属于您</div>
                    <a class="mu-btn mu-btn-sm" href="' . mu_url('site_manage') . '" style="text-decoration:none">返回列表</a></div>';
        }
        $cats = class_exists('CategoryModel') ? (new CategoryModel())->getAll() : [];
        // 标签在库里是 JSON 数组（前台提交 / 后台都这么存），回显要拆成逗号文本，不能直接输出原始 JSON
        $tagsText = implode(',', parseTags($site['tags'] ?? ''));
        // 「自动获取」按钮复用收录功能自带的 TDK 抓取 API（核心自带，随 enable_submit 开关）
        $canFetch = setting('enable_submit', '1') === '1';
        $backUrl  = mu_url('site_manage');
        ob_start();
        ?>
        <div class="mu-card">
          <div class="mu-row-between" style="margin-bottom:4px">
            <h2 style="margin:0;font-size:18px"><i class="ti ti-world-www" style="color:#667eea"></i> 编辑站点：<?= Security::e($site['name']) ?></h2>
            <a class="mu-btn mu-btn-sm mu-btn-ghost" href="<?= Security::eAttr($backUrl) ?>" style="text-decoration:none"><i class="ti ti-arrow-left"></i>返回我的站点</a>
          </div>
          <p class="mu-sub">修改已发布站点后会重新进入审核，审核通过前仍展示旧内容。</p>

          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:24px;align-items:start">
            <form method="POST" action="<?= mu_url('site_manage_save') ?>" style="margin:0">
              <?= Security::csrfField() ?>
              <input type="hidden" name="id" value="<?= (int)$site['id'] ?>">

              <div class="mu-field">
                <label>站点名称</label>
                <input id="muEditName" name="name" maxlength="80" value="<?= Security::eAttr($site['name']) ?>" required>
              </div>

              <div class="mu-field">
                <label>网址</label>
                <input id="muEditUrl" name="url" value="<?= Security::eAttr($site['url']) ?>" required
                       inputmode="url" autocapitalize="none" autocorrect="off" spellcheck="false">
                <?php if ($canFetch): ?>
                <div style="margin-top:8px">
                  <button type="button" id="muFetchBtn" class="mu-btn mu-btn-sm mu-btn-ghost" style="width:auto">
                    <i class="ti ti-cloud-download"></i> 自动获取标题 / 描述 / 标签
                  </button>
                </div>
                <?php endif; ?>
              </div>

              <div class="mu-field">
                <label>所属分类</label>
                <select name="category_id" class="mu-field-input">
                  <?php foreach ($cats as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= (int)$c['id']===(int)$site['category_id']?'selected':'' ?>><?= Security::e($c['name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="mu-field">
                <label>一句话简介（副标题）</label>
                <input id="muEditSubtitle" name="subtitle" maxlength="100" value="<?= Security::eAttr($site['subtitle'] ?? '') ?>">
              </div>

              <div class="mu-field">
                <label>详细描述</label>
                <textarea id="muEditDesc" name="description" rows="4"><?= Security::e($site['description'] ?? '') ?></textarea>
              </div>

              <div class="mu-field">
                <label>标签 <span style="color:#bbb">多个用逗号分隔</span></label>
                <input id="muEditTags" name="tags" maxlength="255" value="<?= Security::eAttr($tagsText) ?>" placeholder="如：影视,在线观看,免费">
              </div>

              <div id="muEditMsg" style="margin:0 0 12px"></div>

              <div style="display:flex;gap:10px;flex-wrap:wrap">
                <button class="mu-btn mu-btn-sm" style="width:auto"><i class="ti ti-device-floppy"></i>保存修改</button>
                <a class="mu-btn mu-btn-sm mu-btn-ghost" href="<?= Security::eAttr($backUrl) ?>" style="text-decoration:none">取消</a>
              </div>
            </form>

            <div style="background:#f8f9fc;border:1px solid #eef0f6;border-radius:14px;padding:18px 20px;font-size:13px;color:#555;line-height:2">
              <b style="display:block;margin-bottom:8px;color:#333"><i class="ti ti-help-circle"></i> 编辑说明</b>
              · <b>已发布站点</b>改完会回到「待审核」，审核通过前前台仍显示旧内容；<br>
              · <b>标签</b>用英文逗号分隔（中文逗号也会自动转换），保存后按数组存储；<br>
              <?php if ($canFetch): ?>
              · <b>自动获取</b>会抓取该网址的标题 / 描述 / 关键词：<b>名称与副标题仅在留空时填充</b>，
                描述与标签直接覆盖（可先复制备份再获取）；<br>
              <?php else: ?>
              · 「自动获取」需要启用 <b>提交收录（submit）</b> 插件后可用；<br>
              <?php endif; ?>
              · 当前状态：<?= Security::e($site['status']) ?>；共 <?= (int)($site['views'] ?? 0) ?> 次浏览。
            </div>
          </div>
        </div>
        <?php if ($canFetch): ?>
        <script>
        (function(){
          var btn = document.getElementById('muFetchBtn');
          if (!btn) return;
          var msg = document.getElementById('muEditMsg');
          function setMsg(cls, html){ msg.innerHTML = '<div class="mu-msg ' + cls + '">' + html + '</div>'; }
          btn.addEventListener('click', async function(){
            var url = (document.getElementById('muEditUrl').value || '').trim();
            if (!url) { setMsg('mu-msg-err', '<i class="ti ti-alert-circle"></i>请先填写网址'); return; }
            var meta = document.querySelector('meta[name="csrf-token"]');
            var token = meta ? meta.getAttribute('content') : '';
            var old = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<i class="ti ti-loader-2"></i> 获取中…';
            try {
              var res = await fetch('/api/tdk.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token },
                body: JSON.stringify({ url: url })
              });
              var data = await res.json();
              if (!data.success) { setMsg('mu-msg-err', '<i class="ti ti-alert-circle"></i>' + (data.message || '获取失败')); return; }
              var nameEl = document.getElementById('muEditName');
              var subEl  = document.getElementById('muEditSubtitle');
              if (!nameEl.value.trim()) nameEl.value = data.main_title || data.title || '';
              if (!subEl.value.trim() && data.subtitle) subEl.value = data.subtitle;
              document.getElementById('muEditDesc').value = data.description || '';
              document.getElementById('muEditTags').value = data.keywords || '';
              setMsg('mu-msg-ok', '<i class="ti ti-circle-check"></i>获取成功，已填入标题 / 描述 / 标签，确认后点「保存修改」');
            } catch (e) {
              setMsg('mu-msg-err', '<i class="ti ti-alert-circle"></i>请求失败，请稍后重试');
            } finally {
              btn.disabled = false;
              btn.innerHTML = old;
            }
          });
        })();
        </script>
        <?php endif; ?>
        <?php
        return ob_get_clean();
    }

    /** 取 URL 的主机名（去协议/路径/参数/端口/www、转小写） */
    private function urlHost(string $url): string
    {
        $h = strtolower((string)parseDomain(trim($url)));
        $h = (string)preg_replace('#^www\.#', '', $h);
        return trim($h, ".");
    }

    /**
     * 拿输入的域名去匹配 sites.url（语义就按站长说的：跟 url 字段匹配即可）
     * 先 LIKE 缩小候选，再比主机名，两种都算命中：
     *   ① 完全同域：输入 example.com ↔ 收录 https://example.com/xx
     *   ② 输入是它的父域：输入 ikunwl.com ↔ 收录 https://site.ikunwl.com/
     * 反例仍然拦住：输入 example.com **不会**命中收录的 notexample.com（后缀比较带 '.' 边界）。
     */
    private function siteByDomain(string $domain): ?array
    {
        if ($domain === '') {
            return null;
        }
        // 转义 LIKE 通配符（域名已只含字母/数字/连字符/下划线/点，这里是双保险）
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $domain) . '%';
        $rows = Database::query(
            "SELECT id, name, url, mu_user_id FROM " . Database::table('sites') . " WHERE url LIKE ? LIMIT 50",
            [$like]
        );
        $suffix = '.' . $domain;
        foreach ((array)$rows as $r) {
            $host = $this->urlHost((string)$r['url']);
            if ($host === $domain || substr($host, -strlen($suffix)) === $suffix) {
                return $r;
            }
        }
        return null;
    }

    /**
     * 把用户填的「域名或完整网址」归一成纯域名
     *
     * 现场经验（2026-09-19 连续三次反馈）：站长填的 `site.ikunwl.com` 明明是合法域名却被判不合法。
     * 真凶不是"隐形字符"，而是**输入被清成了空串**：
     *   · `preg_*('/…/u')` 遇到**非法 UTF-8 字节**会**整体失败返回 null** ——
     *     写成 `(string)preg_replace(...)` 时，null 被转成**空串**，后续全在空串上跑；
     *   · `mb_convert_kana()` 失败时返回 **false**，`(string)false` 同样是空串；
     *   · 而报错里回显的是**原文**，于是看起来就是"程序明明白了域名却说不对"。
     * 所以这里：① 不依赖 mbstring；② 所有正则都有 null 保护与字节级兜底；
     * ③ 只要输入里有一段像域名就把它抠出来。
     */
    private function normalizeDomain(string $raw): string
    {
        $d = $this->cleanDomainString($raw);

        // ① 直接清洗：优先保留国际域名（\p{L}）；/u 失败（非法 UTF-8）时退回字节级 ASCII 清洗
        $direct = trim($this->pregSub('/[^\p{L}\p{N}\-_.]+/u', '', $d), '.');
        if ($direct === '' && $d !== '') {
            $direct = trim($this->pregSub('/[^A-Za-z0-9\-_.]+/', '', $d), '.');
        }
        if ($this->isDomain($direct) && !$this->hasMixedScriptLabel($direct)) {
            return $direct;
        }

        // ② 兜底：按「非域名字符」切段，取最长的含点段（说明文字/标点/空格/隐形字符都成了分隔符）
        $parts = preg_split('/[^\p{L}\p{N}\-_.]+/u', $d);
        if ($parts === false) {
            $parts = preg_split('/[^A-Za-z0-9\-_.]+/', $d);
        }
        $best = '';
        foreach ((array)$parts as $seg) {
            $seg = trim((string)$seg, '.');
            if (strpos($seg, '.') !== false && $this->charLen($seg) > $this->charLen($best)) {
                $best = $seg;
            }
        }
        if ($best !== '') {
            return $best;
        }
        // ③ 都不行：把整串里非域名字节丢掉后原样返回（哪怕仍不合法，至少报错能显示"解析后"是什么）
        return $direct !== '' ? $direct : trim($this->pregSub('/[^A-Za-z0-9\-_.]+/', '', $d), '.');
    }

    /**
     * 正则替换，**失败时返回原串**。
     * 关键：`preg_replace('/…/u')` 遇到非法 UTF-8 会返回 null，直接 `(string)` 转换会变成空串 ——
     * 这正是前面「输入被吃掉」的根因。所有处理用户输入的正则都要走这个包装。
     */
    private function pregSub(string $pattern, string $replacement, string $subject): string
    {
        $r = preg_replace($pattern, $replacement, $subject);
        return $r === null ? $subject : $r;
    }

    /** 正则回调替换，失败时返回原串（同上） */
    private function pregSubCb(string $pattern, callable $cb, string $subject): string
    {
        $r = preg_replace_callback($pattern, $cb, $subject);
        return $r === null ? $subject : $r;
    }

    /** 字符数（UTF-8 安全、不依赖 mbstring）：/u 失败时退回字节数 */
    private function charLen(string $s): int
    {
        $n = preg_match_all('/./us', $s);
        return $n === false ? strlen($s) : (int)$n;
    }

    /** 常规清洗：全角 → 半角（不依赖 mbstring）→ 小写 → 去协议/路径/端口/www. */
    private function cleanDomainString(string $raw): string
    {
        $d = (string)$raw;
        // 1) 全角 ASCII（U+FF01–U+FF5E，含全角字母/数字/标点）→ 半角。
        //    用手工解 UTF-8 码点的方式，避免依赖 mb_convert_kana（它失败时会返回 false → 变空串）。
        $d = $this->pregSubCb('/[\x{FF01}-\x{FF5E}]/u', function ($m) {
            $s = $m[0];
            if (strlen($s) < 3) {
                return $s;
            }
            $cp = ((ord($s[0]) & 0x0F) << 12) | ((ord($s[1]) & 0x3F) << 6) | (ord($s[2]) & 0x3F);
            return chr($cp - 0xFEE0);
        }, $d);
        // 2) 其余「视觉等价」标点（非全角 ASCII 区，mb_convert_kana 本来就管不到）
        $d = strtr($d, [
            '：' => ':', '．' => '.', '。' => '.', '｡' => '.', '､' => '.',
            '，' => '.', '、' => '.', '·' => '.', '•' => '.',
            '／' => '/', '＼' => '\\', '－' => '-', '—' => '-', '–' => '-', '＿' => '_',
            '？' => '?', '＃' => '#', '＠' => '@', '　' => ' ',
        ]);
        $d = strtolower($d);   // 只动 ASCII，中文/国际域名不受影响
        // 3) 去协议 / 取 ?# 之前 / 去端口 / 去 www. / 去掉常见分隔符
        $d = $this->pregSub('#^[a-z][a-z0-9+.\-]*://#i', '', $d);
        $split = preg_split('#[/?#]#', $d);
        $d = ($split === false || !isset($split[0])) ? $d : (string)$split[0];
        $d = $this->pregSub('#:\d+$#', '', $d);
        $d = $this->pregSub('#^www\.#', '', $d);
        return str_replace(['/', '\\', ':', '@'], '', $d);
    }

    /** 统计输入里「既不是字母数字、也不是 - _ .」的字符个数（NBSP / 零宽 / 误入标点都算），只写日志用 */
    private function junkCharCount(string $raw): int
    {
        return $this->charLen($this->pregSub('/[\p{L}\p{N}\-_.]/u', '', $raw));
    }

    /**
     * 域名格式校验：至少两段（必须有点）、每段由「字母 / 数字 / 连字符 / 下划线」组成且首尾不能是 - 或 _、
     * 顶级域至少 2 个字符。放行中文等国际域名（\p{L}）与常见下划线主机名。
     */
    private function isDomain(string $d): bool
    {
        if ($d === '' || strpos($d, '.') === false) {
            return false;
        }
        $labels = explode('.', $d);
        if (count($labels) < 2 || $this->charLen((string)$labels[count($labels) - 1]) < 2) {
            return false;
        }
        foreach ($labels as $lb) {
            if ($lb === '' || $this->charLen($lb) > 63) {
                return false;
            }
            if (!preg_match('/^[\p{L}\p{N}]([\p{L}\p{N}\-_]*[\p{L}\p{N}])?$/u', $lb)) {
                return false;
            }
        }
        return true;
    }

    /**
     * 某个标签里 ASCII 字母数字与「非 ASCII 字母」混在一起 → 多半是「域名和说明文字粘住了」
     * （真实域名的每个标签只会有一种字符集；中文域名整段都是中文，或整段是 punycode）
     */
    private function hasMixedScriptLabel(string $d): bool
    {
        foreach (explode('.', $d) as $lb) {
            if (preg_match('/[A-Za-z0-9]/', $lb) && preg_match('/[^\x00-\x7F]/', $lb)) {
                return true;
            }
        }
        return false;
    }

    private function renderClaim(int $uid): string
    {
        // 会员权限 + 认领计费（vip 模块未启用时不限制、免费）
        $canClaim = true;
        $why      = '';
        $cost     = 0;
        if (class_exists('MuVip') && MuVip::enabled()) {
            $cost = (int)mu_config('vip_claim_coin', '0');
            $row  = Database::queryOne("SELECT * FROM " . Database::table('multiuser_users') . " WHERE id=?", [$uid]);
            if ($row) {
                $chk = MuVip::capCheckUser($row, 'site.claim');
                if (!$chk['allow']) {
                    $canClaim = false;
                    $why = (string)$chk['reason'];
                }
            }
        }
        $backUrl  = mu_url('site_manage');
        $keepVal  = Security::eAttr((string)($_GET['domain'] ?? ''));

        // 权限不足：只给提示 + 升级入口，不显示无法使用的表单
        if (!$canClaim) {
            return '<div class="mu-card">'
                 . '<div class="mu-row-between" style="margin-bottom:4px">'
                 . '<h2 style="margin:0;font-size:18px"><i class="ti ti-certificate" style="color:#667eea"></i> 认领已有站点</h2>'
                 . '<a class="mu-btn mu-btn-sm mu-btn-ghost" href="' . Security::eAttr($backUrl) . '" style="text-decoration:none"><i class="ti ti-arrow-left"></i>返回我的站点</a>'
                 . '</div>'
                 . '<p class="mu-sub">认领本站已收录、但尚无归属人的站点，验证所有权后即归到你名下。</p>'
                 . '<div class="mu-msg mu-msg-err"><i class="ti ti-lock"></i>' . Security::e($why) . '</div>'
                 . '<a class="mu-btn mu-btn-sm" href="' . Security::eAttr(mu_url('vip')) . '" style="text-decoration:none;width:auto"><i class="ti ti-crown"></i>去升级会员身份</a>'
                 . '</div>';
        }

        ob_start();
        ?>
        <div class="mu-card">
          <div class="mu-row-between" style="margin-bottom:4px">
            <h2 style="margin:0;font-size:18px"><i class="ti ti-certificate" style="color:#667eea"></i> 认领已有站点</h2>
            <a class="mu-btn mu-btn-sm mu-btn-ghost" href="<?= Security::eAttr($backUrl) ?>" style="text-decoration:none"><i class="ti ti-arrow-left"></i>返回我的站点</a>
          </div>
          <p class="mu-sub">输入你拥有的网站域名，系统会匹配本站已收录、但尚无归属人的站点；完成所有权验证后，该站点即归到你名下。</p>

          <?php if ($cost > 0): ?>
          <div class="mu-msg mu-msg-info"><i class="ti ti-coin"></i>本次认领将消耗 <b><?= $cost ?></b> 虚拟币（提交时即扣除，审核不通过不退还）</div>
          <?php endif; ?>

          <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:24px;align-items:start">
            <form method="POST" action="<?= mu_url('site_manage_apply') ?>" style="margin:0">
              <?= Security::csrfField() ?>
              <div class="mu-field">
                <label>要认领的域名 <span style="color:#ef4444">*</span></label>
                <input name="domain" required maxlength="120" placeholder="example.com" value="<?= $keepVal ?>"
                       inputmode="url" autocapitalize="none" autocorrect="off" spellcheck="false" autocomplete="off">
                <div style="font-size:12px;color:#999;margin-top:6px">填域名即可；也可直接粘贴完整网址，系统会自动取域名（全角字符会自动转半角）</div>
              </div>
              <div class="mu-field">
                <label>所有权验证方式</label>
                <select name="verify_type" class="mu-field-input">
                  <option value="file">文件验证（网站根目录放验证文件，推荐）</option>
                  <option value="meta">Meta 标签验证（首页 head 加标签）</option>
                  <option value="dns">DNS TXT 验证（域名解析加记录）</option>
                  <option value="manual">人工审核（提交说明，由管理员审核）</option>
                </select>
              </div>
              <div class="mu-field">
                <label>补充说明（选填）</label>
                <textarea name="reason" maxlength="255" rows="3" placeholder="例如：我是该站站长，备案号 / 工商信息 / 联系方式…"></textarea>
              </div>
              <div style="display:flex;gap:10px;flex-wrap:wrap">
                <button class="mu-btn mu-btn-sm" style="width:auto"><i class="ti ti-send"></i>生成验证码并提交</button>
                <a class="mu-btn mu-btn-sm mu-btn-ghost" href="<?= Security::eAttr($backUrl) ?>" style="text-decoration:none">取消</a>
              </div>
            </form>

            <div style="background:#f8f9fc;border:1px solid #eef0f6;border-radius:14px;padding:18px 20px;font-size:13px;color:#555;line-height:2">
              <b style="display:block;margin-bottom:8px;color:#333"><i class="ti ti-help-circle"></i> 认领流程</b>
              1. 填域名提交后，系统生成一枚<b>专属验证码</b>；<br>
              2. 按所选方式把验证码配置到你的网站上；<br>
              3. 回到「站点管理 → 我的认领记录」点「我已完成验证」，或等待人工审核。
              <div style="margin-top:10px;color:#888">
                · 文件验证：根目录创建 <code>mu_verify_验证码.txt</code>，内容填验证码<br>
                · Meta 验证：首页 &lt;head&gt; 加 <code>&lt;meta name="mu-site-verify" content="验证码"&gt;</code><br>
                · DNS 验证：域名加一条 TXT 记录，值填验证码
              </div>
              <div style="margin-top:10px;color:#d97706"><i class="ti ti-info-circle"></i> 只能认领本站<strong>已收录且尚无归属人</strong>的站点；已归属他人的站点需原站长转交。</div>
            </div>
          </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public function post(array $user, string $sub, array $post): bool
    {
        $uid = (int)$user['id'];

        if ($sub === 'save') {
            $siteId = (int)($post['id'] ?? 0);
            $site = $this->ownSite($uid, $siteId);
            if (!$site) { redirect(mu_url('site_manage', ['err' => '站点不存在或不属于您'])); }
            // 标签：库里存的是 JSON 数组（前台提交 api 与后台同源），这里把
            // 「英文/中文逗号、顿号、空格」分隔的文本统一成数组再 json_encode ——
            // 以前直接 cleanString 存纯文本，会让 parseTags() 解析不出标签、把已有标签"存坏"。
            $tagsArr = Security::cleanTags(str_replace(['，', '、', '；', ';', '　', ' '], ',', (string)($post['tags'] ?? '')));
            $data = [
                'name'        => Security::cleanString($post['name'] ?? '', 80),
                'url'         => Security::cleanString($post['url'] ?? '', 255),
                'category_id' => (int)($post['category_id'] ?? 0),
                'subtitle'    => Security::cleanString($post['subtitle'] ?? '', 100),
                'description' => Security::cleanString($post['description'] ?? '', 1000),
                'tags'        => json_encode($tagsArr, JSON_UNESCAPED_UNICODE),
            ];
            if ($data['name'] === '' || !filter_var($data['url'], FILTER_VALIDATE_URL)) {
                redirect(mu_url('site_manage_edit', ['id' => $siteId, 'err' => '名称或网址不合法']));
            }
            // 已发布站点被用户编辑后回退待审核，防止改挂
            if ($site['status'] === 'published') $data['status'] = 'pending';
            if (class_exists('SiteModel')) {
                (new SiteModel())->update($siteId, $data);
            } else {
                redirect(mu_url('site_manage', ['err' => '系统缺少站点模型']));
            }
            Logger::log('multiuser', "[用户编辑站点] uid={$uid} site={$siteId}");
            redirect(mu_url('site_manage', ['ok' => '已保存，如需复审将在通过后更新展示']));
            return true;
        }

        if ($sub === 'apply') {
            $type = (string)($post['verify_type'] ?? 'manual');
            if (!in_array($type, ['file', 'meta', 'dns', 'manual'], true)) {
                $type = 'manual';
            }
            $reason = Security::cleanString($post['reason'] ?? '', 255);

            // —— 用户填的是域名（可粘贴完整网址），由系统在站点目录里匹配 ——
            $rawDomain = (string)($post['domain'] ?? '');
            // 兼容旧页面（缓存里的老表单只提交 site_id）：有 ID 就按 ID 找站点
            $legacyId = (int)($post['site_id'] ?? 0);
            $domain   = $this->normalizeDomain($rawDomain);
            if (!$this->isDomain($domain)) {
                // 提示里带上"解析结果 + 自检"，把"为什么判不合法"直接暴露出来（无需翻日志）
                $echo = $rawDomain !== '' ? $rawDomain : '（空）';
                $bits = ['解析后：「' . ($domain === '' ? '空' : Security::cleanString($domain, 60)) . '」'];
                if (!$this->isDomain('example.com'))     $bits[] = '程序自检异常：连 example.com 都判为不合法';
                if (!function_exists('mb_substr'))       $bits[] = 'mbstring 未启用';
                Logger::log('multiuser', '[认领申请·域名不合法] uid=' . $uid
                    . ' raw=' . json_encode($rawDomain, JSON_UNESCAPED_UNICODE)
                    . ' hex=' . bin2hex($rawDomain)
                    . ' normalized=' . json_encode($domain, JSON_UNESCAPED_UNICODE)
                    . ' junk=' . $this->junkCharCount($rawDomain));
                redirect(mu_url('site_manage_claim', [
                    'err'    => '请输入正确的域名，例如 example.com（你填的是「' . Security::cleanString($echo, 60) . '」，'
                              . implode('；', $bits) . '）',
                    'domain' => Security::cleanString($rawDomain, 120),
                ]));
            }
            $site = $domain !== '' ? $this->siteByDomain($domain) : null;
            if (!$site && $legacyId > 0) {
                $site = Database::queryOne(
                    "SELECT id, name, url, mu_user_id FROM " . Database::table('sites') . " WHERE id = ?", [$legacyId]
                );
                if ($site) {
                    $domain = (string)preg_replace('#^www\.#', '', strtolower((string)parseDomain((string)$site['url'])));
                }
            }
            if (!$site) {
                redirect(mu_url('site_manage_claim', [
                    'err'    => '站点目录里没有找到「' . $domain . '」：请确认域名是否正确（需本站已收录该站点）',
                    'domain' => $domain,
                ]));
            }
            if ((int)$site['mu_user_id'] > 0) {
                redirect(mu_url('site_manage_claim', [
                    'err'    => '「' . $domain . '」已有归属人，请联系站长转交',
                    'domain' => $domain,
                ]));
            }
            $siteId = (int)$site['id'];
            $dup = Database::queryOne(
                "SELECT id FROM " . Database::table('multiuser_site_claim') . " WHERE user_id=? AND site_id=? AND status='pending'", [$uid,$siteId]);
            if ($dup) redirect(mu_url('site_manage', ['err' => '该站点你已提交过认领，请勿重复']));
            // 会员权限闸门 + 认领计费（vip 模块设置：最低身份 / 每次扣币，0=免费；模块关闭时全放行）
            $gateErr = class_exists('MuVip') ? MuVip::claimApplyGate($user) : '';
            if ($gateErr !== '') {
                redirect(mu_url('site_manage_claim', ['err' => $gateErr, 'domain' => $domain]));
            }
            $code = strtolower(bin2hex(random_bytes(8)));
            Database::execute(
                "INSERT INTO " . Database::table('multiuser_site_claim') . " (user_id,site_id,verify_type,verify_code,reason,status) VALUES (?,?,?,?,?,'pending')",
                [$uid,$siteId,$type,$code,$reason]
            );
            Logger::log('multiuser', "[站点认领申请] uid={$uid} site={$siteId} domain={$domain} type={$type}");
            redirect(mu_url('site_manage', ['ok' => '认领申请已提交（' . $domain . '），请按指引完成所有权验证']));
            return true;
        }

        if ($sub === 'check') {
            $claimId = (int)($post['id'] ?? 0);
            $claim = Database::queryOne("SELECT * FROM " . Database::table('multiuser_site_claim') . " WHERE id=? AND user_id=? AND status='pending'", [$claimId,$uid]);
            if (!$claim) redirect(mu_url('site_manage', ['err' => '认领记录不存在']));
            $site = Database::queryOne("SELECT * FROM " . Database::table('sites') . " WHERE id=?", [(int)$claim['site_id']]);
            if ($site && $this->checkOwnership($site, $claim)) {
                // 自动验证通过：直接绑定（要求站点仍无主）
                Database::execute("UPDATE " . Database::table('sites') . " SET mu_user_id=? WHERE id=? AND mu_user_id=0", [$uid,(int)$claim['site_id']]);
                Database::execute("UPDATE " . Database::table('multiuser_site_claim') . " SET status='approved',reviewer='auto' WHERE id=?", [$claimId]);
                redirect(mu_url('site_manage', ['ok' => '所有权验证通过，站点已归到你名下']));
            }
            redirect(mu_url('site_manage', ['err' => '暂未检测到验证信息，请确认已正确配置后重试，或等待人工审核']));
            return true;
        }
        return false;
    }

    // ---------------- 后台：认领审核 ----------------
    public function adminRender(): string
    {
        $pending = Database::query(
            "SELECT c.*, u.username, s.name AS site_name, s.url AS site_url
             FROM " . Database::table('multiuser_site_claim') . " c
             LEFT JOIN " . Database::table('multiuser_users') . " u ON u.id=c.user_id
             LEFT JOIN " . Database::table('sites') . " s ON s.id=c.site_id
             WHERE c.status='pending' ORDER BY c.id DESC LIMIT 50"
        );
        ob_start();
        ?>
        <div class="card" style="margin-bottom:16px">
          <div class="card-header"><span class="card-title">站点认领 / 站长认证审核（<?= count($pending) ?> 条待审）</span></div>
          <div style="padding:16px 20px">
            <?php if (!$pending): ?>
              <div style="color:#aaa;padding:14px 0">暂无待审核认领</div>
            <?php else: ?>
            <div style="overflow-x:auto">
            <table class="data-table" style="width:100%">
              <thead><tr><th>ID</th><th>申请人</th><th>站点</th><th>方式</th><th>验证码</th><th>说明</th><th style="width:180px">操作</th></tr></thead>
              <tbody>
              <?php foreach ($pending as $c): ?>
                <tr>
                  <td><?= (int)$c['id'] ?></td>
                  <td><?= Security::e($c['username']) ?>(#<?= (int)$c['user_id'] ?>)</td>
                  <td><?= Security::e($c['site_name'] ?? ('#'.$c['site_id'])) ?><div style="color:#bbb;font-size:12px"><?= Security::e($c['site_url']) ?></div></td>
                  <td><?= Security::e($c['verify_type']) ?></td>
                  <td><code style="font-size:11px"><?= Security::e($c['verify_code']) ?></code></td>
                  <td><?= Security::e($c['reason']) ?></td>
                  <td style="white-space:nowrap">
                    <form method="POST" action="/admin/plugin.php?p=multiuser" style="display:inline">
                      <?= Security::csrfField() ?>
                      <input type="hidden" name="action" value="site_claim_approve">
                      <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                      <button class="btn btn-primary" style="padding:4px 10px">通过并绑定</button>
                    </form>
                    <form method="POST" action="/admin/plugin.php?p=multiuser" style="display:inline">
                      <?= Security::csrfField() ?>
                      <input type="hidden" name="action" value="site_claim_reject">
                      <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                      <button class="btn" style="padding:4px 10px">驳回</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
            </div>
            <?php endif; ?>
          </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public function adminPost(string $action, array $post): bool
    {
        if ($action === 'site_claim_approve' || $action === 'site_claim_reject') {
            $id = (int)($post['id'] ?? 0);
            $claim = Database::queryOne("SELECT * FROM " . Database::table('multiuser_site_claim') . " WHERE id=?", [$id]);
            $back = '/admin/plugin.php?p=multiuser&tab=site_manage';
            if (!$claim) { redirect($back . '&err=' . urlencode('认领记录不存在')); }
            if ($action === 'site_claim_approve') {
                // 仅当站点仍无主时绑定，避免抢占
                Database::execute(
                    "UPDATE " . Database::table('sites') . " SET mu_user_id=? WHERE id=? AND mu_user_id=0",
                    [(int)$claim['user_id'], (int)$claim['site_id']]
                );
                Database::execute("UPDATE " . Database::table('multiuser_site_claim') . " SET status='approved',reviewer=? WHERE id=?",
                    [$_SESSION['admin_username'] ?? 'admin', $id]);
                redirect($back . '&ok=' . urlencode('已通过认领并绑定站点'));
            } else {
                Database::execute("UPDATE " . Database::table('multiuser_site_claim') . " SET status='rejected',reviewer=? WHERE id=?",
                    [$_SESSION['admin_username'] ?? 'admin', $id]);
                redirect($back . '&ok=' . urlencode('已驳回认领'));
            }
            return true;
        }
        return false;
    }
}

MuModules::register(new MuSiteManageModule());
