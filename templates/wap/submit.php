<?php
/**
 * wap 主题 - 提交收录
 * 变量由 Route.php 注入：$categories $siteStats $settings $enable $needReview
 */
Theme::partial('header');
require_once __DIR__ . '/inc.php';

// 收录分类白名单（核心设置 submit_category_ids，逗号分隔）；留空 = 全部分类
$mAllowRaw = setting('submit_category_ids', '');
$mAllow    = array();
if ($mAllowRaw) {
    foreach (explode(',', $mAllowRaw) as $mCid) {
        $mCid = (int)trim($mCid);
        if ($mCid > 0) $mAllow[] = $mCid;
    }
}
$mCats = array();
foreach ($categories as $mCat) {
    if (empty($mAllow) || in_array((int)$mCat['id'], $mAllow, true)) {
        $mCats[] = $mCat;
    }
}

$mRules      = setting('submit_rules', '');
$mNeedReview = setting('need_review', '1') === '1';
$mDefaultCat = (int)setting('submit_default_category', 0);
$mRequireCat = setting('submit_require_category', '1') === '1';
$mSiteUrl    = rtrim(getSiteUrl(), '/');
$mSiteName   = (string)($settings['site_name'] ?? '懒人导航');
?>
<nav class="m-crumb" aria-label="面包屑">
  <a href="<?= Theme::url('home') ?>">首页</a><em>&rsaquo;</em>提交收录
</nav>

<?php if (!$enable): ?>
<section class="m-empty">
  <div class="g">!</div>
  <h3>投稿功能已关闭</h3>
  <p>站长暂时关闭了投稿，过段时间再来看看。</p>
  <div class="m-btns"><a class="m-btn sec" href="<?= Theme::url('home') ?>">回到首页</a></div>
</section>
<?php else: ?>

<div class="m-note">
  填网址点「自动获取」会自动抓取标题、描述和关键词。<?= $mNeedReview ? '提交后需要人工审核，通过才会上架。' : '提交后直接上架。' ?>
</div>

<div class="m-form">
  <div id="submitMsg" role="status"></div>

  <div class="m-field">
    <label for="sUrl">站点网址 <span class="req">*</span></label>
    <div class="m-inline">
      <input type="url" id="sUrl" maxlength="500" placeholder="https://example.com">
      <button type="button" id="fetchBtn" onclick="fetchTDK()">自动获取</button>
    </div>
    <small>先填网址再点自动获取，下面的名称、描述、标签会自动填进来。</small>
  </div>

  <!-- 权重只提交给后台存档，界面不展示 -->
  <input type="hidden" id="sBrPc" value="0">
  <input type="hidden" id="sBrMobile" value="0">
  <input type="hidden" id="sBr360" value="0">
  <input type="hidden" id="sBrShenma" value="0">

  <div class="m-field">
    <label for="sName">站点名称 <span class="req">*</span></label>
    <input type="text" id="sName" maxlength="100" placeholder="不超过 100 字">
  </div>

  <div class="m-field">
    <label for="sSubtitle">副标题</label>
    <input type="text" id="sSubtitle" maxlength="200" placeholder="选填，一句话说明">
  </div>

  <div class="m-field">
    <label for="sCat">所属分类 <?php if ($mRequireCat): ?><span class="req">*</span><?php endif; ?></label>
    <select id="sCat">
      <option value=""><?= $mRequireCat ? '请选择分类' : '不选择分类' ?></option>
      <?php foreach ($mCats as $mCat): ?>
      <option value="<?= (int)$mCat['id'] ?>"<?= $mDefaultCat === (int)$mCat['id'] ? ' selected' : '' ?>><?= Theme::e($mCat['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="m-field">
    <label for="sTags">标签</label>
    <input type="text" id="sTags" maxlength="200" placeholder="多个标签用逗号隔开，如：AI,工具,免费">
  </div>

  <div class="m-field">
    <label for="sDesc">描述</label>
    <textarea id="sDesc" maxlength="500" rows="3" placeholder="简要说明这个站是做什么的"></textarea>
  </div>

  <div class="m-field">
    <label for="sEmail">联系邮箱 <span class="req">*</span></label>
    <input type="email" id="sEmail" maxlength="100" placeholder="审核结果发到这个邮箱">
    <small>只用于通知审核结果，不会公开。</small>
  </div>

  <button type="button" class="m-btn" id="submitBtn" onclick="submitSite()">提交收录申请</button>
</div>

<section>
  <h2 class="m-h">收录规则</h2>
  <div class="m-plug">
    <?php if ($mRules): ?>
    <?= Security::cleanHtml($mRules, 20000) ?>
    <?php else: ?>
    <ol class="m-rules">
      <li>先在你自己网站挂上本站友链（代码见下）。</li>
      <li>站内不能有色情、挂马、纯广告页或者长期打不开的情况。</li>
      <li>没有实质内容、没有独立域名的一般不收。</li>
      <li>会不定期复查，撤掉友链或违规的会被下架。</li>
    </ol>
    <?php endif; ?>
  </div>
</section>

<section>
  <h2 class="m-h">本站友链代码</h2>
  <pre class="m-code" id="mLinkCode">&lt;a href="<?= Theme::e($mSiteUrl) ?>" target="_blank"&gt;<?= Theme::e($mSiteName) ?>&lt;/a&gt;</pre>
  <div class="m-btns flush">
    <button type="button" class="m-btn sec" data-copy="#mLinkCode">复制代码</button>
  </div>
</section>

<script>
var WAP_CSRF = '<?= Security::eAttr(Security::generateCSRFToken()) ?>';

function wapTip(el, ok, text) {
  if (!el) return;
  el.textContent = '';
  var div = document.createElement('div');
  div.className = 'm-alert ' + (ok ? 'ok' : 'err');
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
  var needCat = <?= $mRequireCat ? 'true' : 'false' ?>;

  if (!box.name || !box.url || (needCat && !box.cat)) {
    wapTip(msg, false, '必填项还没填完：网址、名称' + (needCat ? '、分类' : ''));
    return;
  }
  if (!box.email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(box.email)) {
    wapTip(msg, false, '联系邮箱格式不对');
    return;
  }

  btn.disabled = true;
  var label = btn.textContent;
  btn.textContent = '提交中…';
  msg.textContent = '';

  fetch('/api/index.php?endpoint=submit', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': WAP_CSRF },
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
      wapTip(msg, true, json.message || '提交成功，审核结果会发到你的邮箱');
      ['sName', 'sSubtitle', 'sUrl', 'sTags', 'sDesc'].forEach(function (id) {
        document.getElementById(id).value = '';
      });
      document.getElementById('sCat').value = '';
    } else {
      wapTip(msg, false, json.message || '提交失败，请稍后再试');
    }
  })
  .catch(function () {
    wapTip(msg, false, '提交失败：网络或服务端异常');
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
    wapTip(msg, false, '先填网址');
    return;
  }

  btn.disabled = true;
  btn.textContent = '获取中…';
  ['sBrPc', 'sBrMobile', 'sBr360', 'sBrShenma'].forEach(function (id) {
    document.getElementById(id).value = 0;
  });

  var tdk = fetch('/api/tdk.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': WAP_CSRF },
    body: JSON.stringify({ url: url })
  }).then(function (r) { return r.json(); });

  var rank = fetch('/api/rank.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': WAP_CSRF },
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
    // 权重抓不到不阻断，界面本来也不显示
    if (res[1].status === 'fulfilled' && res[1].value.success) {
      var r = res[1].value;
      document.getElementById('sBrPc').value = r.br_pc || 0;
      document.getElementById('sBrMobile').value = r.br_mobile || 0;
      document.getElementById('sBr360').value = r.br_360 || 0;
      document.getElementById('sBrShenma').value = r.br_shenma || 0;
    }
    wapTip(msg, ok, ok ? '已获取标题、描述和关键词，检查一下再提交' : (err || '获取失败'));
    btn.disabled = false;
    btn.textContent = '自动获取';
  });
}
</script>

<?php endif; ?>

<?php Theme::partial('footer'); ?>
