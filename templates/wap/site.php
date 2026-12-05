<?php
/**
 * wap 主题 - 站点详情
 * 变量由 Route.php 注入：$site $category $related $ratingStats $trendData $settings $categories
 */
require_once __DIR__ . '/inc.php';

$mId      = (int)($site['id'] ?? 0);
$mName    = (string)($site['name'] ?? '');
$mDomain  = function_exists('parseDomain') ? parseDomain((string)($site['url'] ?? '')) : '';
$mTags    = parseTags($site['tags'] ?? '[]');
$mPub     = (string)(($site['published_at'] ?? '') ?: ($site['created_at'] ?? ''));
$mBase    = rtrim(getSiteUrl(), '/');
$mBadge   = '/api/badge?id=' . $mId;
$mPageUrl = Theme::url('site', array('id' => $mId, 'slug' => $category['slug'] ?? ''));
if (strpos($mPageUrl, 'http') !== 0) $mPageUrl = $mBase . $mPageUrl;
$mAvg     = (float)($ratingStats['avg'] ?? 0);
$mCount   = (int)($ratingStats['count'] ?? 0);

// 收录证书：两种徽章各备一份「预览地址 + 嵌入代码」
$mBadgeAlt   = (string)($settings['site_name'] ?? '懒人导航') . '已收录';
$mBadgeLight = '<a href="' . $mPageUrl . '" target="_blank"><img src="' . $mBase . $mBadge . '" alt="' . $mBadgeAlt . '" height="28"></a>';
$mBadgeDark  = '<a href="' . $mPageUrl . '" target="_blank"><img src="' . $mBase . $mBadge . '&style=dark" alt="' . $mBadgeAlt . '" height="28"></a>';

// 近 7 天点入：纯 CSS 柱状图，不引图表库
$mViews = array();
$mDates = array();
$mFrom  = '';
$mTo    = '';
foreach ((array)($trendData ?? array()) as $mD) {
    $mViews[] = (int)($mD['views'] ?? 0);
    $mDates[] = (string)($mD['date'] ?? '');
    if ($mFrom === '') $mFrom = (string)($mD['date'] ?? '');
    $mTo = (string)($mD['date'] ?? '');
}
$mViewsSum = array_sum($mViews);
?>
<?php Theme::partial('header'); ?>

<nav class="m-crumb" aria-label="面包屑">
  <a href="<?= Theme::url('home') ?>">首页</a><em>&rsaquo;</em>
  <a href="<?= Theme::eAttr(getCategoryUrl($category['slug'] ?? '')) ?>"><?= Theme::e($category['name'] ?? '') ?></a><em>&rsaquo;</em><?= Theme::e($mName) ?>
</nav>

<section class="m-site">
  <h2>
    <?= Theme::e($mName) ?>
    <?php if (!empty($site['subtitle'])): ?><span class="sub"><?= Theme::e($site['subtitle']) ?></span><?php endif; ?>
  </h2>
  <p class="dom"><a href="<?= Theme::eAttr(normalizeSiteUrl($site['url'] ?? '')) ?>" target="_blank" rel="noopener"><?= Theme::e($mDomain) ?></a></p>
  <?php if (!empty($site['description'])): ?>
  <p class="desc"><?= Theme::e($site['description']) ?></p>
  <?php endif; ?>
</section>

<div class="m-kv-wrap">
  <table class="m-kv">
    <tr><th>分类</th><td><a href="<?= Theme::eAttr(getCategoryUrl($category['slug'] ?? '')) ?>"><?= Theme::e($category['name'] ?? '-') ?></a></td></tr>
    <tr><th>收录</th><td class="num"><?= Theme::e($mPub !== '' ? substr($mPub, 0, 10) : '-') ?></td></tr>
    <tr><th>浏览</th><td class="num"><?= Theme::e(formatNumber((int)($site['views'] ?? 0))) ?></td></tr>
    <tr><th>点入</th><td class="num"><?= (int)($site['clicks_in'] ?? 0) ?></td></tr>
    <tr><th>点出</th><td class="num"><?= (int)($site['clicks_out'] ?? 0) ?></td></tr>
    <tr>
      <th>评分</th>
      <td>
        <span class="m-stars" id="ratingStars" data-site-id="<?= $mId ?>" role="group" aria-label="给站点评分">
          <?php for ($mI = 1; $mI <= 5; $mI++): ?>
          <span class="star<?= $mI <= $mAvg ? ' on' : '' ?>" data-rating="<?= $mI ?>" role="button" tabindex="0" aria-label="打 <?= $mI ?> 分">★</span>
          <?php endfor; ?>
          <b id="ratingAvg"><?= number_format($mAvg, 1) ?></b>
          <span class="cnt" id="ratingCount"><?= $mCount ?> 人评分</span>
        </span>
      </td>
    </tr>
  </table>
</div>

<div class="m-btns flush">
  <a class="m-btn m-go full" href="/go.php?url=<?= urlencode($site['url'] ?? '') ?>&id=<?= $mId ?>" target="_blank" rel="noopener" data-site-id="<?= $mId ?>">访问网站</a>
  <button type="button" class="m-btn sec" id="btnUpdateMeta" data-site-id="<?= $mId ?>" data-url="<?= Theme::eAttr($site['url'] ?? '') ?>">更新数据</button>
  <?php if (function_exists('mu_favorite_button')): ?><?= mu_favorite_button($site, 'm-btn sec') ?><?php endif; ?>
  <button type="button" class="m-btn sec" id="btnShareSite" data-share-title="<?= Theme::eAttr($mName) ?>">分享</button>
  <button type="button" class="m-btn sec" id="btnFeedback" data-site-id="<?= $mId ?>">问题反馈</button>
</div>

<?php Plugin::hook('before_content', array($site ?? array())); ?>

<?php if ($mViewsSum > 0): ?>
<section>
  <h2 class="m-h">近 7 天点入<span class="k">合计 <?= (int)$mViewsSum ?></span></h2>
  <div class="m-bars">
    <?= m_bars($mViews, $mDates) ?>
    <p class="n"><?= Theme::e($mFrom) ?> 至 <?= Theme::e($mTo) ?>，每日点入次数</p>
  </div>
</section>
<?php endif; ?>

<?php if (!empty($mTags)): ?>
<section>
  <h2 class="m-h">关键词</h2>
  <div class="m-tags">
    <?php $mSearchBase = Theme::url('search'); ?>
    <?php foreach ($mTags as $mTag): ?>
    <a href="<?= Theme::eAttr($mSearchBase . (strpos($mSearchBase, '?') === false ? '?' : '&') . 'q=' . urlencode($mTag)) ?>"><?= Theme::e($mTag) ?></a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<section>
  <h2 class="m-h">收录证书<span class="k">站长专用</span></h2>
  <p class="m-note">把下面这段放进你网站页脚。访客点徽章会回到本站这个页面，并计入你的「点入」。</p>

  <div class="m-tabs" role="tablist" aria-label="徽章样式">
    <button type="button" role="tab" class="on" aria-selected="true" data-tab="light">浅色徽章</button>
    <button type="button" role="tab" aria-selected="false" data-tab="dark">深色徽章</button>
  </div>

  <div class="m-tab-panel" data-panel="light">
    <p class="m-badge-preview"><img src="<?= Theme::eAttr($mBase . $mBadge) ?>" alt="<?= Theme::eAttr($mBadgeAlt) ?>" height="28"></p>
    <pre class="m-code"><?= Theme::e($mBadgeLight) ?></pre>
  </div>

  <div class="m-tab-panel" data-panel="dark" hidden>
    <p class="m-badge-preview dark"><img src="<?= Theme::eAttr($mBase . $mBadge . '&style=dark') ?>" alt="<?= Theme::eAttr($mBadgeAlt) ?>" height="28"></p>
    <pre class="m-code"><?= Theme::e($mBadgeDark) ?></pre>
  </div>

  <div class="m-btns flush">
    <button type="button" class="m-btn" id="btnCopyBadge">复制代码</button>
  </div>
</section>

<?php Plugin::hook('after_content', array($site ?? array())); ?>

<?php if (!empty($related)): ?>
<section>
  <h2 class="m-h">
    同类站点<span class="k"><?= count($related) ?></span>
    <a class="more" href="<?= Theme::eAttr(getCategoryUrl($category['slug'] ?? '')) ?>"><?= Theme::e($category['name'] ?? '') ?> &rsaquo;</a>
  </h2>
  <div class="m-list<?= m_show_domain() ? '' : ' no-dom' ?>"><?= m_items($related) ?></div>
</section>
<?php endif; ?>

<div class="m-modal" id="feedbackModal" role="dialog" aria-modal="true" aria-labelledby="mFbTitle">
  <div class="bg" data-close="1"></div>
  <div class="box">
    <div class="hd">
      <h3 id="mFbTitle">问题反馈</h3>
      <button type="button" data-close="1" aria-label="关闭">&times;</button>
    </div>
    <div class="bd">
      <div id="mFbMsg" role="status"></div>
      <div class="m-field">
        <label>类型</label>
        <div class="m-choices">
          <label><input type="radio" name="fbType" value="url_change" checked><span>网址变更</span></label>
          <label><input type="radio" name="fbType" value="broken"><span>链接失效</span></label>
          <label><input type="radio" name="fbType" value="error"><span>信息错误</span></label>
          <label><input type="radio" name="fbType" value="other"><span>其他</span></label>
        </div>
      </div>
      <div class="m-field">
        <label for="mFbContent">内容 <span class="req">*</span></label>
        <textarea id="mFbContent" rows="4" maxlength="500" placeholder="比如：网址已变更为 https://..."></textarea>
        <small>最多 500 字</small>
      </div>
      <div class="m-field">
        <label for="mFbEmail">联系邮箱（选填）</label>
        <input type="email" id="mFbEmail" maxlength="100" placeholder="方便回复处理结果">
      </div>
      <div class="m-btns" style="padding:0">
        <button type="button" class="m-btn" id="mFbSubmit" data-site-id="<?= $mId ?>">提交反馈</button>
        <button type="button" class="m-btn sec" data-close="1">取消</button>
      </div>
    </div>
  </div>
</div>

<?php Theme::partial('footer'); ?>
