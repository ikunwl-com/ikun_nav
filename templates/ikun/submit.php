<?php
/**
 * 主题模板 - 提交页
 * 变量由 Route.php 注入
 */
Theme::partial('header');
require_once __DIR__ . '/inc.php';

// 收录分类白名单（核心设置 submit_category_ids，逗号分隔的ID列表）
// 留空 = 所有分类都可收录
$submitCatIdsStr = setting('submit_category_ids', '');
$submitCatIds = [];
if ($submitCatIdsStr) {
    foreach (explode(',', $submitCatIdsStr) as $cid) {
        $cid = (int)trim($cid);
        if ($cid > 0) $submitCatIds[] = $cid;
    }
}

// 过滤侧边栏和表单中的分类，只显示已配置的收录分类
$filteredCategories = [];
foreach ($categories as $cat) {
    if (empty($submitCatIds) || in_array((int)$cat['id'], $submitCatIds)) {
        $filteredCategories[] = $cat;
    }
}
?>

<div class="k-page">
<main class="k-main">
  <nav class="k-crumb" aria-label="面包屑"><a href="<?= Theme::url('home') ?>">首页</a><span>/</span><span>投稿收录</span></nav>
  <?php if (!$enable): ?>
  <section class="k-box k-empty"><div class="k-glyph"><i class="ti ti-lock"></i></div><h3>站点提交功能已关闭</h3><p>站长暂时关闭了投稿，可以稍后再来。</p></section>
  <?php else: ?>
  <?php
  // 全部来自核心设置（后台「基础设置 → 收录设置」）
  $submitRules = setting('submit_rules', '');
  $submitNeedReview = setting('need_review', '1') === '1';
  $submitDefaultCat = (int)setting('submit_default_category', 0);
  $submitRequireCat = setting('submit_require_category', '1') === '1';
  ?>
  <section class="k-box">
    <div class="k-steps"><div class="on"><b>01</b>挂友链</div><div class="on"><b>02</b>填网址，自动抓取</div><div><b>03</b><?= $submitNeedReview ? '审核上架' : '直接上架' ?></div></div>
    <div class="k-form submit-form">
      <div id="submitMsg" role="status"></div>
      <div class="form-group">
        <label for="sUrl">站点网址 <span class="required">*</span></label>
        <div class="k-inl"><input type="url" id="sUrl" maxlength="500" placeholder="https://example.com"><button type="button" id="fetchBtn" class="k-btn s" onclick="fetchTDK()">自动获取标题/描述</button></div>
        <small class="k-hint">先填网址点自动获取，名称、描述和标签会自动回填。</small>
      </div>
      <!-- 隐藏字段由 fetchTDK() 填充，提交时一并传给后端，界面不显示 -->
      <input type="hidden" id="sBrPc" value="0">
      <input type="hidden" id="sBrMobile" value="0">
      <input type="hidden" id="sBr360" value="0">
      <input type="hidden" id="sBrShenma" value="0">
      <div class="form-group"><label for="sName">站点名称 <span class="required">*</span></label><input type="text" id="sName" maxlength="100" placeholder="请输入站点名称"></div>
      <div class="form-group"><label for="sSubtitle">副标题</label><input type="text" id="sSubtitle" maxlength="200" placeholder="选填，如：专业资源站"></div>
      <div class="form-group">
        <label for="sCat">所属分类 <?php if ($submitRequireCat): ?><span class="required">*</span><?php endif; ?></label>
        <select id="sCat">
          <option value=""><?= $submitRequireCat ? '请选择分类' : '不选择分类' ?></option>
          <?php foreach ($filteredCategories as $cat): ?>
          <option value="<?= (int)$cat['id'] ?>" <?= $submitDefaultCat === (int)$cat['id'] ? 'selected' : '' ?>><?= Theme::e($cat['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group"><label for="sTags">站点标签（逗号分隔）</label><input type="text" id="sTags" maxlength="200" placeholder="如：AI,工具,免费"></div>
      <div class="form-group"><label for="sDesc">描述</label><textarea id="sDesc" maxlength="500" rows="3" placeholder="简要描述站点功能..."></textarea></div>
      <div class="form-group"><label for="sEmail">联系邮箱 <span class="required">*</span></label><input type="email" id="sEmail" maxlength="100" placeholder="审核结果将通过此邮箱通知"><small class="k-hint">只用于通知审核结果，不公开。</small></div>
      <div class="k-row"><button type="button" class="k-btn p" id="submitBtn" onclick="submitSite()"><i class="ti ti-send"></i> 提交收录申请</button><span class="k-hint">提交后<?= $submitNeedReview ? '需要管理员审核通过才会显示' : '直接发布' ?></span></div>
    </div>
  </section>
  <?php endif; ?>
</main>
<aside class="k-rail">
  <?php if ($enable): ?>
  <section class="k-box k-w k-rules">
    <h3>收录规则</h3>
    <?php if ($submitRules): ?>
    <?= Security::cleanHtml($submitRules, 20000) ?>
    <?php else: ?>
    <ol>
      <li>先在你的网站挂上本站友链（代码见下方）。</li>
      <li>网站不得含有色情、挂马、虚假内容、广告过多等内容。</li>
      <li>不收录无实质内容、无独立域名或长期打不开的网站。</li>
      <li>不定期检查收录站点，撤掉友链或违规的会被删除。</li>
    </ol>
    <?php endif; ?>
  </section>
  <section class="k-box k-w k-apply">
    <h3>本站友链代码</h3>
    <code class="k-fcode" id="ikLinkCode">&lt;a href="<?= Theme::e($settings['site_url'] ?? '') ?>" target="_blank"&gt;<?= Theme::e($settings['site_name'] ?? '懒人导航') ?>&lt;/a&gt;</code>
    <div class="k-apply-b"><button type="button" class="k-btn p" data-copy="#ikLinkCode">复制代码</button></div>
  </section>
  <?php endif; ?>
  <section class="k-box k-w">
    <h3>收录统计</h3>
    <div class="k-stats">
      <div><b><?= number_format((int)$siteStats['published']) ?></b><span>已收录</span></div>
      <div><b><?= number_format((int)$siteStats['pending']) ?></b><span>待审核</span></div>
    </div>
  </section>
</aside>
</div>


<script>
// CSRF Token
const CSRF_TOKEN = '<?= Security::eAttr(Security::generateCSRFToken()) ?>';

async function submitSite() {
  const btn = document.getElementById('submitBtn');
  const msg = document.getElementById('submitMsg');

  const name = document.getElementById('sName').value.trim();
  const subtitle = document.getElementById('sSubtitle').value.trim();
  const url = document.getElementById('sUrl').value.trim();
  const cat = document.getElementById('sCat').value;
  const tags = document.getElementById('sTags').value.trim();
  const desc = document.getElementById('sDesc').value.trim();
  const email = document.getElementById('sEmail').value.trim();

  if (!name || !url || (<?= $submitRequireCat ? 'true' : 'false' ?> && !cat)) {
    msg.innerHTML = '<div class="alert alert-error"><i class="ti ti-alert-circle"></i> 请填写必填项</div>';
    return;
  }
  if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
    msg.innerHTML = '<div class="alert alert-error"><i class="ti ti-alert-circle"></i> 请输入有效的联系邮箱</div>';
    return;
  }

  btn.disabled = true;
  btn.innerHTML = '<i class="ti ti-loader-2 ti-spin"></i> 提交中...';
  msg.innerHTML = '';

  try {
    const res = await fetch('/api/index.php?endpoint=submit', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': CSRF_TOKEN
      },
      body: JSON.stringify({
        name, subtitle, url, category_id: cat, tags, description: desc, email,
        br_pc: parseInt(document.getElementById('sBrPc').value) || 0,
        br_mobile: parseInt(document.getElementById('sBrMobile').value) || 0,
        br_360: parseInt(document.getElementById('sBr360').value) || 0,
        br_shenma: parseInt(document.getElementById('sBrShenma').value) || 0,
      })
    });
    const json = await res.json();
    if (json.success) {
      msg.textContent = '';
      const alertDiv = document.createElement('div');
      alertDiv.className = 'alert alert-success';
      alertDiv.innerHTML = '<i class="ti ti-check"></i> ';
      alertDiv.appendChild(document.createTextNode(json.message || '提交成功'));
      msg.appendChild(alertDiv);
      document.getElementById('sName').value = '';
      document.getElementById('sSubtitle').value = '';
      document.getElementById('sUrl').value = '';
      document.getElementById('sCat').value = '';
      document.getElementById('sTags').value = '';
      document.getElementById('sDesc').value = '';
    } else {
      msg.textContent = '';
      const alertDiv = document.createElement('div');
      alertDiv.className = 'alert alert-error';
      alertDiv.innerHTML = '<i class="ti ti-alert-circle"></i> ';
      alertDiv.appendChild(document.createTextNode(json.message || '提交失败'));
      msg.appendChild(alertDiv);
    }
  } catch (e) {
    msg.innerHTML = '<div class="alert alert-error"><i class="ti ti-alert-circle"></i> 提交失败，请稍后重试</div>';
  }

  btn.disabled = false;
  btn.innerHTML = '<i class="ti ti-send"></i> 提交收录申请';
}

async function fetchTDK() {
  const btn = document.getElementById('fetchBtn');
  const url = document.getElementById('sUrl').value.trim();
  const msgDiv = document.getElementById('submitMsg');

  if (!url) {
    msgDiv.innerHTML = '<div class="alert alert-error"><i class="ti ti-alert-circle"></i> 请先输入网址</div>';
    return;
  }

  btn.disabled = true;
  const originalText = btn.textContent;
  btn.innerHTML = '<i class="ti ti-loader-2 ti-spin"></i> 获取中...';

  // 重置权重隐藏字段
  document.getElementById('sBrPc').value = 0;
  document.getElementById('sBrMobile').value = 0;
  document.getElementById('sBr360').value = 0;
  document.getElementById('sBrShenma').value = 0;

  let tdkOk = false;
  let rankOk = false;
  let errMsg = '';

  // ===== 并行调用本地 TDK 接口和权重接口 =====
  const [tdkRes, rankRes] = await Promise.allSettled([
    fetch('/api/tdk.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
      body: JSON.stringify({ url })
    }).then(r => r.json()),
    fetch('/api/rank.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN },
      body: JSON.stringify({ url })
    }).then(r => r.json())
  ]);

  // 处理 TDK 结果
  if (tdkRes.status === 'fulfilled' && tdkRes.value.success) {
    const data = tdkRes.value;
    if (!document.getElementById('sName').value.trim()) {
      document.getElementById('sName').value = data.main_title || data.title || '';
    }
    if (!document.getElementById('sSubtitle').value.trim() && data.subtitle) {
      document.getElementById('sSubtitle').value = data.subtitle;
    }
    document.getElementById('sDesc').value = data.description || '';
    document.getElementById('sTags').value = data.keywords || '';
    tdkOk = true;
  } else if (tdkRes.status === 'fulfilled') {
    errMsg += (tdkRes.value.message || 'TDK 获取失败') + '; ';
  } else {
    errMsg += 'TDK 接口请求失败; ';
  }

  // 处理权重结果
  if (rankRes.status === 'fulfilled' && rankRes.value.success) {
    const r = rankRes.value;
    document.getElementById('sBrPc').value = r.br_pc || 0;
    document.getElementById('sBrMobile').value = r.br_mobile || 0;
    document.getElementById('sBr360').value = r.br_360 || 0;
    document.getElementById('sBrShenma').value = r.br_shenma || 0;
    rankOk = true;
  }
  // 权重获取失败不阻断流程，也不提示（界面不展示权重）

  // 汇总结果：权重只在后台收集，界面上不展示
  if (tdkOk) {
    msgDiv.innerHTML = '<div class="alert alert-success"><i class="ti ti-check"></i> 已获取标题、描述和关键词，请检查后提交</div>';
  } else {
    msgDiv.innerHTML = '<div class="alert alert-error"><i class="ti ti-alert-circle"></i> ' + (errMsg || '获取失败') + '</div>';
  }

  btn.disabled = false;
  btn.textContent = originalText;
}
</script>

<?php Theme::partial('footer'); ?>
