<?php
/**
 * wapdh 主题 - 站点详情
 * 变量由 Route.php 注入：$site $category $related $ratingStats $trendData $settings $categories
 */
require_once __DIR__ . '/inc.php';

$wId     = (int)($site['id'] ?? 0);
$wName   = (string)($site['name'] ?? '');
$wDomain = function_exists('parseDomain') ? parseDomain((string)($site['url'] ?? '')) : '';
$wTags   = parseTags($site['tags'] ?? '[]');
$wPub    = (string)(($site['published_at'] ?? '') ?: ($site['created_at'] ?? ''));
$wBase   = rtrim(getSiteUrl('/'), '/');
$wBadge  = '/api/badge?id=' . $wId;
$wPageUrl = Theme::url('site', array('id' => $wId, 'slug' => $category['slug'] ?? ''));
if (strpos($wPageUrl, 'http') !== 0) $wPageUrl = $wBase . $wPageUrl;
$wAvg    = (float)($ratingStats['avg'] ?? 0);
$wCount  = (int)($ratingStats['count'] ?? 0);

// 近 7 天点入：用 Unicode 条形画，不引图表库
$wViews = array();
$wFrom  = '';
$wTo    = '';
foreach ((array)($trendData ?? array()) as $wD) {
    $wViews[] = (int)($wD['views'] ?? 0);
    if ($wFrom === '') $wFrom = (string)($wD['date'] ?? '');
    $wTo = (string)($wD['date'] ?? '');
}
$wViewsSum = array_sum($wViews);
?>
<?php include __DIR__ . '/header.php'; ?>
<main id="wMain">
  <nav class="w-crumb" aria-label="面包屑"><a href="<?= Theme::url('home') ?>">首页</a><span>/</span><a href="<?= Theme::eAttr(getCategoryUrl($category['slug'] ?? '')) ?>"><?= Theme::e($category['name'] ?? '') ?></a><span>/</span><?= Theme::e($wName) ?></nav>

  <section class="w-site-head">
    <h1><?= Theme::e($wName) ?><?php if (!empty($site['subtitle'])): ?><span class="w-sub"><?= Theme::e($site['subtitle']) ?></span><?php endif; ?></h1>
    <p class="w-dom">
      <a href="<?= Theme::eAttr(normalizeSiteUrl($site['url'] ?? '')) ?>" target="_blank" rel="noopener"><?= Theme::e($wDomain) ?></a>
      <span class="w-no"><?= Theme::e(w_no($wId)) ?></span>
    </p>
    <?php if (!empty($site['description'])): ?>
    <p class="w-desc"><?= Theme::e($site['description']) ?></p>
    <?php endif; ?>
  </section>

  <dl class="w-kv">
    <div><dt>分类</dt><dd><a href="<?= Theme::eAttr(getCategoryUrl($category['slug'] ?? '')) ?>"><?= Theme::e($category['name'] ?? '-') ?></a></dd></div>
    <div><dt>收录</dt><dd class="w-num"><?= Theme::e($wPub !== '' ? substr($wPub, 0, 10) : '-') ?></dd></div>
    <div><dt>浏览</dt><dd class="w-num"><?= Theme::e(formatNumber((int)($site['views'] ?? 0))) ?></dd></div>
    <div><dt>点入</dt><dd class="w-num"><?= Theme::e(formatNumber((int)($site['clicks_in'] ?? 0))) ?></dd></div>
    <div><dt>点出</dt><dd class="w-num"><?= Theme::e(formatNumber((int)($site['clicks_out'] ?? 0))) ?></dd></div>
    <div>
      <dt>评分</dt>
      <dd>
        <span class="w-rate">
          <span class="w-stars" id="ratingStars" data-site-id="<?= $wId ?>" role="group" aria-label="给站点评分">
            <?php for ($wI = 1; $wI <= 5; $wI++): ?>
            <span class="star<?= $wI <= $wAvg ? ' on' : '' ?>" data-rating="<?= $wI ?>" role="button" tabindex="0" aria-label="打 <?= $wI ?> 分">★</span>
            <?php endfor; ?>
          </span>
          <b id="ratingAvg"><?= number_format($wAvg, 1) ?></b>
          <span class="w-hint" id="ratingCount"><?= $wCount ?> 人评分</span>
        </span>
      </dd>
    </div>
  </dl>

  <div class="w-row">
    <a class="w-btn p w-go" href="/go.php?url=<?= urlencode($site['url'] ?? '') ?>&id=<?= $wId ?>" target="_blank" rel="noopener" data-site-id="<?= $wId ?>">访问网站 →</a>
    <button type="button" class="w-btn s" id="btnUpdateMeta" data-site-id="<?= $wId ?>" data-url="<?= Theme::eAttr($site['url'] ?? '') ?>">更新数据</button>
    <?php /* 收藏按钮由多用户插件提供，未启用时不存在 */ ?>
    <?php if (function_exists('mu_favorite_button')): ?><?= mu_favorite_button($site, 'w-btn s') ?><?php endif; ?>
    <button type="button" class="w-btn s" id="btnShareSite" data-share-title="<?= Theme::eAttr($wName) ?>">分享</button>
    <button type="button" class="w-btn s" id="btnFeedback" data-site-id="<?= $wId ?>">问题反馈</button>
  </div>

  <?php Plugin::hook('before_content', array($site ?? array())); ?>

  <?php if ($wViewsSum > 0): ?>
  <section class="w-sec">
    <h2 class="w-h2">近 7 天点入<span class="w-k">合计 <?= (int)$wViewsSum ?></span><i class="w-ln"></i></h2>
    <div class="w-bars">
      <span class="w-bars-g" aria-hidden="true"><?= Theme::e(w_bars($wViews)) ?></span>
      <span class="w-bars-l"><?= Theme::e($wFrom) ?> → <?= Theme::e($wTo) ?></span>
      <span class="w-bars-n"><?= Theme::e(implode(' / ', $wViews)) ?></span>
    </div>
  </section>
  <?php endif; ?>

  <?php if (!empty($wTags)): ?>
  <section class="w-sec">
    <h2 class="w-h2">关键词<i class="w-ln"></i></h2>
    <p class="w-lead" style="font-size:14px">
      <?php $wSearchBase = Theme::url('search'); ?>
      <?php foreach ($wTags as $wTag): ?>
      <a href="<?= Theme::eAttr($wSearchBase . (strpos($wSearchBase, '?') === false ? '?' : '&') . 'q=' . urlencode($wTag)) ?>" style="text-decoration:none;border-bottom:1px solid var(--line);margin-right:12px;display:inline-block"><?= Theme::e($wTag) ?></a>
      <?php endforeach; ?>
    </p>
  </section>
  <?php endif; ?>

  <section class="w-sec">
    <h2 class="w-h2">收录证书<span class="w-k">站长专用</span><i class="w-ln"></i></h2>
    <p class="w-hint">把下面这段放进你网站的页脚。访客点徽章会回到本站的这个页面，并计入你的「点入」。</p>
    <pre class="w-code" id="wBadgeCode">&lt;a href="<?= Theme::e($wPageUrl) ?>" target="_blank"&gt;&lt;img src="<?= Theme::e($wBase . $wBadge) ?>" alt="<?= Theme::e(($settings['site_name'] ?? '懒人导航') . '已收录') ?>" height="28"&gt;&lt;/a&gt;</pre>
    <div class="w-row">
      <button type="button" class="w-btn" data-copy="#wBadgeCode">复制代码</button>
      <a class="w-btn s" href="<?= Theme::eAttr($wBadge) ?>" target="_blank" rel="noopener">浅色 SVG</a>
      <a class="w-btn s" href="<?= Theme::eAttr($wBadge . '&style=dark') ?>" target="_blank" rel="noopener">深色 SVG</a>
    </div>
    <?php if (trim((string)($settings['site_url'] ?? '')) === ''): ?>
    <p class="w-hint">注意：代码里的地址是按当前访问自动生成的（<?= Theme::e($wBase) ?>）。建议到后台「基础设置」填写正式网站地址。</p>
    <?php endif; ?>
  </section>

  <?php Plugin::hook('after_content', array($site ?? array())); ?>

  <?php if (!empty($related)): ?>
  <section class="w-sec">
    <h2 class="w-h2">同类站点<span class="w-k"><?= count($related) ?></span><i class="w-ln"></i><a class="w-more" href="<?= Theme::eAttr(getCategoryUrl($category['slug'] ?? '')) ?>"><?= Theme::e($category['name'] ?? '') ?> →</a></h2>
    <div class="w-list<?= w_show_domain() ? '' : ' no-dom' ?>"><?= w_items($related) ?></div>
  </section>
  <?php endif; ?>
</main>

<div class="w-modal" id="feedbackModal" role="dialog" aria-modal="true" aria-labelledby="wFbTitle">
  <div class="w-modal-bg" data-close="1"></div>
  <div class="w-modal-d">
    <div class="w-modal-h">
      <h3 id="wFbTitle">问题反馈 · <?= Theme::e($wName) ?></h3>
      <button type="button" data-close="1" aria-label="关闭">&times;</button>
    </div>
    <div id="wFbMsg" role="status"></div>
    <div class="w-field">
      <label>类型</label>
      <div class="w-choices">
        <label><input type="radio" name="fbType" value="url_change" checked><span>网址变更</span></label>
        <label><input type="radio" name="fbType" value="broken"><span>链接失效</span></label>
        <label><input type="radio" name="fbType" value="error"><span>信息错误</span></label>
        <label><input type="radio" name="fbType" value="other"><span>其他</span></label>
      </div>
    </div>
    <div class="w-field">
      <label for="wFbContent">内容 <span class="req">*</span></label>
      <textarea id="wFbContent" rows="4" maxlength="500" placeholder="比如：网址已变更为 https://..."></textarea>
      <small>最多 500 字</small>
    </div>
    <div class="w-field">
      <label for="wFbEmail">联系邮箱（选填）</label>
      <input type="email" id="wFbEmail" maxlength="100" placeholder="方便回复处理结果">
    </div>
    <div class="w-row" style="margin-top:18px">
      <button type="button" class="w-btn" id="wFbSubmit" data-site-id="<?= $wId ?>">提交反馈</button>
      <button type="button" class="w-btn s" data-close="1">取消</button>
    </div>
  </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>
