<?php
// footer partial 被多页面复用，确保关键变量有默认值
if (!isset($settings)) $settings = [];
require_once __DIR__ . '/inc.php';
$ikPage = ik_page(get_defined_vars());
// chart.js 只有详情页需要（由页面模板注入）
if (!isset($chartJs)) {
    $chartJs = '';
}
if (!isset($siteJs)) {
    $siteJs = '<script src="' . Theme::asset('js/site.js') . '"></script>';
}
if (!isset($extraHead)) {
    $extraHead = '';
}
// 安全：对 extraHead 做 HTML 清洗，防止 XSS
echo Security::cleanHtml($extraHead);
$ikFriends = (new FriendlinkModel())->getActiveLinks(40);
$ikSubmitOn = setting('enable_submit', '1') === '1';
?><script>
(function(){
  var searchUrl = '<?= Theme::url('search') ?>';
  function go(q) {
    if (!q) return;
    location.href = searchUrl + (searchUrl.indexOf('?') !== -1 ? '&' : '?') + 'q=' + encodeURIComponent(q);
  }
  // 站内搜索：回车或点按钮；外部引擎由 ikun.js 在输入框上先截住
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Enter' && e.target.matches('#searchInput')) {
      e.preventDefault();
      go(e.target.value.trim());
    }
  });
  window.searchTag = function(tag) { go(tag); };
  window.triggerSearch = function() {
    var input = document.getElementById('searchInput');
    go(input ? input.value.trim() : '');
  };
})();
</script>

</div><!-- /.k-wrap -->
<?php Plugin::hook('before_footer'); ?>
<footer class="k-foot">
  <?php if (!empty($ikFriends)): ?>
  <div class="k-fl">
    <b>友情链接</b>
    <?php foreach ($ikFriends as $fl): ?>
    <a href="<?= Theme::eAttr($fl['url']) ?>" target="_blank" rel="noopener"><?= Theme::e($fl['name']) ?></a>
    <?php endforeach; ?>
    <?php if ($ikSubmitOn): ?><a class="k-fl-apply" href="<?= Theme::url('submit') ?>">申请友链 →</a><?php endif; ?>
  </div>
  <?php endif; ?>
  <?php $footerContent = setting('site_footer'); ?>
  <?php if (!empty($footerContent)): ?>
    <div class="custom-footer"><?= Security::cleanHtml($footerContent) ?></div>
  <?php else: ?>
  <nav class="k-fnav">
    <a href="<?= Theme::url('home') ?>"><?= Theme::e($settings['site_name'] ?? '首页') ?></a>
    <?php if ($ikSubmitOn): ?><a href="<?= Theme::url('submit') ?>">提交站点</a><?php endif; ?>
    <?php /* 底部导航扩展点：插件经 Plugin::registerHook('footer_nav', ...) 追加自己的链接 */ ?>
    <?php Plugin::hook('footer_nav'); ?>
    <span class="k-copy"><?= Theme::e($settings['site_name'] ?? '') ?><?= !empty($settings['site_slogan']) ? ' · ' . Theme::e($settings['site_slogan']) : '' ?></span>
  </nav>
  <?php endif; ?>
</footer>
<nav class="k-tabbar" aria-label="底部导航">
  <a href="<?= Theme::url('home') ?>" class="<?= $ikPage === 'home' ? 'on' : '' ?>"><i class="ti ti-home"></i>首页</a>
  <button type="button" data-drawer class="<?= $ikPage === 'category' ? 'on' : '' ?>"><i class="ti ti-category"></i>分类</button>
  <a href="<?= Theme::url('search') ?>" class="<?= $ikPage === 'search' ? 'on' : '' ?>"><i class="ti ti-search"></i>搜索</a>
  <?php if ($ikSubmitOn): ?>
  <a href="<?= Theme::url('submit') ?>" class="<?= $ikPage === 'submit' ? 'on' : '' ?>"><i class="ti ti-plus"></i>投稿</a>
  <?php endif; ?>
  <a href="<?= Theme::url('home') ?>#ikRecent"><i class="ti ti-history"></i>最近</a>
</nav>
<?php echo $chartJs; ?>
<?php echo $siteJs; ?>
<script src="<?= Theme::asset('js/ikun.js') ?>"></script>

<?php Plugin::hook('after_footer'); ?>
<?php
// 主题自定义统计代码 / HTML（后台：主题管理 → 当前主题 → 设置 → 页脚代码）
$themeFooterCode = Theme::config('custom_footer_code', '');
if ($themeFooterCode !== '') {
    echo Security::cleanHtml((string)$themeFooterCode);
}
?>
</body>
</html>
