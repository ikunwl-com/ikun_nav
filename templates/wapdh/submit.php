<?php
/**
 * wapdh 主题 - 提交收录
 * 变量由 Route.php 注入：$categories $siteStats $settings $enable $needReview
 */
Theme::partial('header');
require_once __DIR__ . '/inc.php';

// 收录分类白名单（核心设置 submit_category_ids，逗号分隔）；留空 = 全部分类
$wAllowRaw = setting('submit_category_ids', '');
$wAllow    = array();
if ($wAllowRaw) {
    foreach (explode(',', $wAllowRaw) as $wCid) {
        $wCid = (int)trim($wCid);
        if ($wCid > 0) $wAllow[] = $wCid;
    }
}
$wCats = array();
foreach ($categories as $wCat) {
    if (empty($wAllow) || in_array((int)$wCat['id'], $wAllow, true)) {
        $wCats[] = $wCat;
    }
}

$wRules        = setting('submit_rules', '');
$wNeedReview   = setting('need_review', '1') === '1';
$wDefaultCat   = (int)setting('submit_default_category', 0);
$wRequireCat   = setting('submit_require_category', '1') === '1';
$wSiteUrl      = (string)($settings['site_url'] ?? '');
$wSiteName     = (string)($settings['site_name'] ?? '懒人导航');
?>
<main id="wMain">
  <nav class="w-crumb" aria-label="面包屑"><a href="<?= Theme::url('home') ?>">首页</a><span>/</span>提交收录</nav>

  <?php if (!$enable): ?>
  <section class="w-ph">
    <h1>提交收录<span class="w-k">已关闭</span></h1>
    <p>站长暂时关闭了投稿功能，过段时间再来看看。</p>
  </section>
  <div class="w-row"><a class="w-btn" href="<?= Theme::url('home') ?>">回到首页</a></div>
  <?php else: ?>

  <section class="w-ph">
    <h1>提交收录</h1>
    <p>填网址会自动抓取标题、描述和关键词。<?= $wNeedReview ? '提交后需要人工审核，通过才会上架。' : '提交后直接上架。' ?></p>
    <p class="w-meta">挂友链 <span>→</span> 填网址 <span>→</span> <?= $wNeedReview ? '审核上架' : '直接上架' ?></p>
  </section>

  <div class="w-form" style="max-width:560px">
    <div id="submitMsg" role="status"></div>

    <div class="w-field">
      <label for="sUrl">站点网址 <span class="req">*</span></label>
      <div class="w-inline">
        <input type="url" id="sUrl" maxlength="500" placeholder="https://example.com">
        <button type="button" class="w-btn s" id="fetchBtn" onclick="fetchTDK()">自动获取</button>
      </div>
      <small>先填网址点「自动获取」，名称、描述和标签会自动填进来。</small>
    </div>

    <!-- 权重字段只提交给后台存档，界面不展示 -->
    <input type="hidden" id="sBrPc" value="0">
    <input type="hidden" id="sBrMobile" value="0">
    <input type="hidden" id="sBr360" value="0">
    <input type="hidden" id="sBrShenma" value="0">

    <div class="w-field">
      <label for="sName">站点名称 <span class="req">*</span></label>
      <input type="text" id="sName" maxlength="100" placeholder="不超过 100 字">
    </div>

    <div class="w-field">
      <label for="sSubtitle">副标题</label>
      <input type="text" id="sSubtitle" maxlength="200" placeholder="选填，一句话说明">
    </div>

    <div class="w-field">
      <label for="sCat">所属分类 <?php if ($wRequireCat): ?><span class="req">*</span><?php endif; ?></label>
      <select id="sCat">
        <option value=""><?= $wRequireCat ? '请选择分类' : '不选择分类' ?></option>
        <?php foreach ($wCats as $wCat): ?>
        <option value="<?= (int)$wCat['id'] ?>"<?= $wDefaultCat === (int)$wCat['id'] ? ' selected' : '' ?>><?= Theme::e($wCat['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="w-field">
      <label for="sTags">标签</label>
      <input type="text" id="sTags" maxlength="200" placeholder="多个标签用逗号隔开，如：AI,工具,免费">
    </div>

    <div class="w-field">
      <label for="sDesc">描述</label>
      <textarea id="sDesc" maxlength="500" rows="3" placeholder="简要说明这个站是做什么的"></textarea>
    </div>

    <div class="w-field">
      <label for="sEmail">联系邮箱 <span class="req">*</span></label>
      <input type="email" id="sEmail" maxlength="100" placeholder="审核结果发到这个邮箱">
      <small>只用于通知审核结果，不会公开。</small>
    </div>

    <div class="w-row" style="margin-top:26px">
      <button type="button" class="w-btn p" id="submitBtn" onclick="submitSite()">提交收录申请</button>
      <span class="w-hint">提交即表示同意收录规则</span>
    </div>
  </div>

  <section class="w-sec">
    <h2 class="w-h2">收录规则<i class="w-ln"></i></h2>
    <?php if ($wRules): ?>
    <div class="w-plug"><?= Security::cleanHtml($wRules, 20000) ?></div>
    <?php else: ?>
    <ol class="w-lead" style="padding-left:20px;font-size:14px;line-height:2">
      <li>先在你自己网站挂上本站友链（代码见下）。</li>
      <li>站内不能有色情、挂马、纯广告页或者长期打不开的情况。</li>
      <li>没有实质内容、没有独立域名的一般不收。</li>
      <li>会不定期复查，撤掉友链或违规的会被下架。</li>
    </ol>
    <?php endif; ?>
  </section>

  <section class="w-sec">
    <h2 class="w-h2">本站友链代码<i class="w-ln"></i></h2>
    <pre class="w-code" id="wLinkCode">&lt;a href="<?= Theme::e($wSiteUrl) ?>" target="_blank"&gt;<?= Theme::e($wSiteName) ?>&lt;/a&gt;</pre>
    <div class="w-row"><button type="button" class="w-btn s" data-copy="#wLinkCode">复制代码</button></div>
  </section>

  <?php endif; ?>
</main>

<?php if ($enable): ?>
<script>
var WAPDH_CSRF = '<?= Security::eAttr(Security::generateCSRFToken()) ?>';

function wapdhTip(el, ok, text) {
  if (!el) return;
  el.textContent = '';
  var div = document.createElement('div');
  div.className = 'w-alert ' + (ok ? 'ok' : 'err');
  div.appendChild(document.createTextNode(text));
  el.appendChild(div);
}

function submitSite() {
  var btn = document.getElementById('submitBtn');
  var msg = document.getElementById('submitMsg');
  var box = {
    name: document.getElementById('sName').value.trim(),
    subtitle: document.getElementById('sSubtitle').value.trim(),
    url: document.getElementById('sUrl').value.trim(),
    cat: document.getElementById('sCat').value,
    tags: document.getElementById('sTags').value.trim(),
    desc: document.getElementById('sDesc').value.trim(),
    email: document.getElementById('sEmail').value.trim()
  };

  if (!box.name || !box.url || (<?= $wRequireCat ? 'true' : 'false' ?> && !box.cat)) {
    wapdhTip(msg, false, '必填项还没填完：网址、名称' + (<?= $wRequireCat ? 'true' : 'false' ?> ? '、分类' : ''));
    return;
  }
  if (!box.email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(box.email)) {
    wapdhTip(msg, false, '联系邮箱格式不对');
    return;
  }

  btn.disabled = true;
  var label = btn.textContent;
  btn.textContent = '提交中…';
  msg.textContent = '';

  fetch('/api/index.php?endpoint=submit', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': WAPDH_CSRF },
    body: JSON.stringify({
      name: box.name, subtitle: box.subtitle, url: box.url, category_id: box.cat,
      tags: box.tags, description: box.desc, email: box.email,
      br_pc: parseInt(document.getElementById('sBrPc').value) || 0,
      br_mobile: parseInt(document.getElementById('sBrMobile').value) || 0,
      br_360: parseInt(document.getElementById('sBr360').value) || 0,
      br_shenma: parseInt(document.getElementById('sBrShenma').value) || 0
    })
  })
  .then(function (res) { return res.json(); })
  .then(function (json) {
    if (json.success) {
      wapdhTip(msg, true, json.message || '提交成功，审核结果会发到你的邮箱');
      ['sName', 'sSubtitle', 'sUrl', 'sTags', 'sDesc'].forEach(function (id) {
        document.getElementById(id).value = '';
      });
      document.getElementById('sCat').value = '';
    } else {
      wapdhTip(msg, false, json.message || '提交失败，请稍后再试');
    }
  })
  .catch(function () {
    wapdhTip(msg, false, '提交失败：网络或服务端异常');
  })
  .then(function () {
    btn.disabled = false;
    btn.textContent = label;
  });
}

function fetchTDK() {
  var btn = document.getElementById('fetchBtn');
  var msg = document.getElementById('submitMsg');
  var url = document.getElementById('sUrl').value.trim();
  if (!url) {
    wapdhTip(msg, false, '先填网址');
    return;
  }

  btn.disabled = true;
  btn.textContent = '获取中…';
  ['sBrPc', 'sBrMobile', 'sBr360', 'sBrShenma'].forEach(function (id) {
    document.getElementById(id).value = 0;
  });

  var tdk = fetch('/api/tdk.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': WAPDH_CSRF },
    body: JSON.stringify({ url: url })
  }).then(function (r) { return r.json(); });

  var rank = fetch('/api/rank.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': WAPDH_CSRF },
    body: JSON.stringify({ url: url })
  }).then(function (r) { return r.json(); });

  Promise.allSettled([tdk, rank]).then(function (res) {
    var ok = false;
    var err = '';
    if (res[0].status === 'fulfilled' && res[0].value.success) {
      var d = res[0].value;
      if (!document.getElementById('sName').value.trim()) {
        document.getElementById('sName').value = d.main_title || d.title || '';
      }
      if (!document.getElementById('sSubtitle').value.trim() && d.subtitle) {
        document.getElementById('sSubtitle').value = d.subtitle;
      }
      document.getElementById('sDesc').value = d.description || '';
      document.getElementById('sTags').value = d.keywords || '';
      ok = true;
    } else if (res[0].status === 'fulfilled') {
      err = res[0].value.message || 'TDK 获取失败';
    } else {
      err = 'TDK 接口请求失败';
    }
    // 权重抓不到不阻断，界面本来也不显示权重
    if (res[1].status === 'fulfilled' && res[1].value.success) {
      var r = res[1].value;
      document.getElementById('sBrPc').value = r.br_pc || 0;
      document.getElementById('sBrMobile').value = r.br_mobile || 0;
      document.getElementById('sBr360').value = r.br_360 || 0;
      document.getElementById('sBrShenma').value = r.br_shenma || 0;
    }
    wapdhTip(msg, ok, ok ? '已获取标题、描述和关键词，检查一下再提交' : (err || '获取失败'));
    btn.disabled = false;
    btn.textContent = '自动获取';
  });
}
</script>
<?php endif; ?>

<?php Theme::partial('footer'); ?>
