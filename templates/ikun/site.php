<?php
/**
 * 站点详情页模板
 * 变量由 Route.php 通过 Theme::render() 的 extract() 展开后直接可用
 */
require_once __DIR__ . '/inc.php';
$chartJs = '<script src="' . Theme::asset('js/chart.min.js') . '"></script>';
$ikId = (int)$site['id'];
$ikBase = rtrim(getSiteUrl('/'), '/');
$ikBadge = '/api/badge?id=' . $ikId;
$ikPageUrl = Theme::url('site', ['id' => $ikId, 'slug' => $category['slug'] ?? '']);
if (strpos($ikPageUrl, 'http') !== 0) $ikPageUrl = $ikBase . $ikPageUrl;
$ikTags = parseTags($site['tags'] ?? '[]');
$ikPub = (string)(($site['published_at'] ?? '') ?: ($site['created_at'] ?? ''));
?>
<?php include __DIR__ . '/header.php'; ?>
<div class="k-page">
<main class="k-main">
  <nav class="k-crumb" aria-label="面包屑"><a href="<?= Theme::url('home') ?>">首页</a><span>/</span><a href="<?= Theme::eAttr(getCategoryUrl($category['slug'] ?? '')) ?>"><?= Theme::e($category['name'] ?? '') ?></a><span>/</span><span><?= Theme::e($site['name'] ?? '') ?></span></nav>

  <section class="k-box k-hero" style="<?= ik_cc_style((int)($site['category_id'] ?? 0)) ?>">
    <div class="k-hero-m">
      <?= ik_icon((string)$site['name'], 72) ?>
      <div class="k-hero-t">
        <h1><?= Theme::e($site['name'] ?? '') ?><?php if (!empty($site['subtitle'])): ?><span class="k-sub"><?= Theme::e($site['subtitle']) ?></span><?php endif; ?></h1>
        <div class="k-hero-u"><a href="<?= Theme::eAttr(normalizeSiteUrl($site['url'] ?? '')) ?>" target="_blank" rel="noopener"><?= Theme::e(parseDomain($site['url'] ?? '')) ?></a><span class="k-no"><?= ik_no($ikId) ?></span></div>
        <?php if (!empty($site['description'])): ?><p class="k-hero-d"><?= Theme::e($site['description']) ?></p><?php endif; ?>
      </div>
      <div class="k-acts">
        <a href="/go.php?url=<?= urlencode($site['url'] ?? '') ?>&id=<?= $ikId ?>" target="_blank" rel="noopener" class="k-btn p btn-visit" data-site-id="<?= $ikId ?>"><i class="ti ti-external-link"></i> 访问网站</a>
        <button type="button" class="k-btn s" id="btnUpdateMeta" data-site-id="<?= $ikId ?>" data-url="<?= Theme::eAttr($site['url'] ?? '') ?>"><i class="ti ti-refresh"></i> 更新数据</button>
        <?php /* 收藏按钮由多用户插件提供，插件未启用时不显示 */ ?>
        <?php if (function_exists('mu_favorite_button')): ?><?= mu_favorite_button($site, 'k-btn s') ?><?php endif; ?>
        <button type="button" class="k-btn s" id="btnShareSite" data-share-title="<?= Theme::eAttr($site['name'] ?? '') ?>"><i class="ti ti-share"></i> 分享</button>
      </div>
    </div>
    <div class="k-metrics">
      <div><span>浏览</span><b><?= formatNumber((int)($site['views'] ?? 0)) ?></b></div>
      <div><span>点入（来访）</span><b class="in"><?= formatNumber((int)($site['clicks_in'] ?? 0)) ?></b></div>
      <div><span>点出（去访）</span><b class="out"><?= formatNumber((int)($site['clicks_out'] ?? 0)) ?></b></div>
      <div class="k-rate" id="headerRating">
        <span>评分 · <span id="ratingCount"><?= (int)($ratingStats['count'] ?? 0) ?> 人评分</span></span>
        <b id="ratingAvg"><?= number_format((float)($ratingStats['avg'] ?? 0), 1) ?></b>
        <span class="rating-stars" id="ratingStars" data-site-id="<?= $ikId ?>">
          <?php for ($i = 1; $i <= 5; $i++): ?><span class="star <?= $i <= ($ratingStats['avg'] ?? 0) ? 'active' : '' ?>" data-rating="<?= $i ?>" role="button" tabindex="0" aria-label="打 <?= $i ?> 分">★</span><?php endfor; ?>
        </span>
      </div>
    </div>
  </section>

  <?php Plugin::hook('before_content', [$site ?? []]); ?>
  <section class="k-box k-blk">
    <h2>站点信息<a href="#" class="k-btn s" id="btnFeedback" data-site-id="<?= $ikId ?>"><i class="ti ti-flag"></i> 问题反馈</a></h2>
    <dl class="k-kv">
      <div><dt>所属分类</dt><dd><a href="<?= Theme::eAttr(getCategoryUrl($category['slug'] ?? '')) ?>"><?= Theme::e($category['name'] ?? '-') ?></a></dd></div>
      <div><dt>收录时间</dt><dd><?= Theme::e($ikPub !== '' ? substr($ikPub, 0, 10) : '-') ?> · <?= ik_no($ikId) ?></dd></div>
      <?php if (!empty($site['description'])): ?><div><dt>描述</dt><dd><?= Theme::e($site['description']) ?></dd></div><?php endif; ?>
      <?php if (!empty($ikTags)): ?><div><dt>关键词</dt><dd class="k-tags"><?php foreach ($ikTags as $tag): ?><a class="k-tag" href="javascript:void(0)" onclick="searchTag(this.textContent)"><?= Theme::e($tag) ?></a><?php endforeach; ?></dd></div><?php endif; ?>
    </dl>
  </section>

  <section class="k-box k-blk">
    <h2>近 7 天浏览趋势</h2>
    <div class="k-chart"><canvas id="trendChart" data-trend='<?= Theme::eAttr(json_encode($trendData ?? [], JSON_UNESCAPED_UNICODE)) ?>' aria-label="近 7 天浏览趋势图"></canvas></div>
  </section>

  <section class="k-box k-blk">
    <h2>收录证书<small>站长专用 · 挂上即是友链</small></h2>
    <div class="k-cert" data-badge-base="<?= Theme::eAttr($ikBase . $ikBadge) ?>" data-page-url="<?= Theme::eAttr($ikPageUrl) ?>" data-alt="<?= Theme::eAttr(($settings['site_name'] ?? '懒人导航') . '已收录') ?>">
      <div class="k-cert-pick" role="radiogroup" aria-label="徽章样式">
        <button type="button" role="radio" aria-checked="true" class="on" data-style="light">
          <span class="k-cert-prev light"><img src="<?= Theme::eAttr($ikBadge) ?>&amp;style=light" alt="浅色版徽章预览" height="28"></span>浅色版 · 适合浅色页脚
        </button>
        <button type="button" role="radio" aria-checked="false" data-style="dark">
          <span class="k-cert-prev dark"><img src="<?= Theme::eAttr($ikBadge) ?>&amp;style=dark" alt="深色版徽章预览" height="28"></span>深色版 · 适合深色页脚
        </button>
      </div>
      <div class="k-cert-r">
        <p>把下面的代码放到你网站的页脚。访客点击徽章会进入本站的详情页，并计入你的「点入」排名。</p>
        <pre id="ikBadgeCode">&lt;a href="<?= Theme::e($ikPageUrl) ?>" target="_blank"&gt;
  &lt;img src="<?= Theme::e($ikBase . $ikBadge) ?>" alt="<?= Theme::e($settings['site_name'] ?? '懒人导航') ?>已收录" height="28"&gt;
&lt;/a&gt;</pre>
        <?php if (trim((string)($settings['site_url'] ?? '')) === ''): ?>
        <p class="k-cert-warn" role="note"><i class="ti ti-alert-triangle"></i> 代码里的地址是按当前访问自动生成的（<?= Theme::e($ikBase) ?>）。请到后台「基础设置」填写正式的网站地址，避免站长挂上的是临时地址。</p>
        <?php endif; ?>
        <div class="k-row"><button type="button" class="k-btn p" data-copy="#ikBadgeCode"><i class="ti ti-copy"></i> 复制代码</button><a class="k-btn s" id="ikBadgeSvg" href="<?= Theme::eAttr($ikBadge) ?>" target="_blank" rel="noopener"><i class="ti ti-download"></i> 打开 SVG 图片</a></div>
      </div>
    </div>
  </section>

  <?php Plugin::hook('after_content', [$site ?? []]); ?>

  <?php if (!empty($related)): ?>
  <section>
    <div class="k-sec-h"><h2><i class="k-sec-i">同</i>同类推荐</h2></div>
    <div class="k-grid"><?= ik_cards($related, (new SiteModel())->getDailyViewsBatch(array_column($related, 'id'), 7)) ?></div>
  </section>
  <?php endif; ?>
</main>
<?php Theme::partial('rail'); ?>
</div>

<!-- 问题反馈弹窗 -->
<div class="modal hidden" id="feedbackModal">
  <div class="modal-backdrop" onclick="closeFeedback()"></div>
  <div class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="fbTitle">
    <div class="modal-header">
      <h3 class="modal-title" id="fbTitle"><i class="ti ti-flag"></i> 问题反馈 · <?= Theme::e($site['name'] ?? '') ?></h3>
      <button type="button" class="modal-close" onclick="closeFeedback()" aria-label="关闭">&times;</button>
    </div>
    <div class="modal-body">
      <form id="feedbackForm" onsubmit="return false;">
        <div class="form-group">
          <label>反馈类型 <span class="required">*</span></label>
          <div class="fb-type-group">
            <label class="fb-type-item active" data-value="url_change"><input type="radio" name="fbType" value="url_change" checked hidden><span>网址变更</span></label>
            <label class="fb-type-item" data-value="broken"><input type="radio" name="fbType" value="broken" hidden><span>链接失效</span></label>
            <label class="fb-type-item" data-value="error"><input type="radio" name="fbType" value="error" hidden><span>信息错误</span></label>
            <label class="fb-type-item" data-value="other"><input type="radio" name="fbType" value="other" hidden><span>其他问题</span></label>
          </div>
        </div>
        <div class="form-group">
          <label for="fbContent">反馈内容 <span class="required">*</span></label>
          <textarea id="fbContent" rows="4" maxlength="500" placeholder="请描述具体问题，如：网址已变更为 https://..."></textarea>
          <small class="k-hint">最多 500 字</small>
        </div>
        <div class="form-group">
          <label for="fbEmail">联系邮箱（选填）</label>
          <input type="email" id="fbEmail" maxlength="100" placeholder="方便我们回复处理结果">
        </div>
        <div id="fbMsg" role="status"></div>
      </form>
    </div>
    <div class="modal-footer">
      <button type="button" class="k-btn s" onclick="closeFeedback()">取消</button>
      <button type="button" class="k-btn p" id="fbSubmitBtn" onclick="submitFeedback()"><i class="ti ti-send"></i> 提交反馈</button>
    </div>
  </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>
