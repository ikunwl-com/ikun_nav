<?php
/**
 * wapdh 主题 - 页脚
 * 负责关掉 header 打开的 .w-wrap，输出友链、底部导航、统计代码
 */
require_once __DIR__ . '/inc.php';

if (!isset($settings)) $settings = array();
$wSubmitOn = setting('enable_submit', '1') === '1';
$wSiteName = $settings['site_name'] ?? '懒人导航';

$wFriends = array();
if (class_exists('FriendlinkModel')) {
    try {
        $wFriends = (new FriendlinkModel())->getActiveLinks(60);
    } catch (Throwable $e) {
        $wFriends = array();
    }
}
?>
<?php Plugin::hook('before_footer'); ?>
<footer class="w-foot">
  <?php if (!empty($wFriends)): ?>
  <div class="w-fl">
    <b>友情链接</b>
    <?php foreach ($wFriends as $wFl): ?>
    <a href="<?= Theme::eAttr($wFl['url'] ?? '#') ?>" target="_blank" rel="noopener"><?= Theme::e($wFl['name'] ?? '') ?></a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php $wFooterContent = setting('site_footer'); ?>
  <?php if (!empty($wFooterContent)): ?>
  <div class="custom-footer"><?= Security::cleanHtml($wFooterContent) ?></div>
  <?php else: ?>
  <nav class="w-fnav" aria-label="底部导航">
    <a href="<?= Theme::url('home') ?>">首页</a>
    <a href="<?= Theme::url('search') ?>">搜索</a>
    <?php if ($wSubmitOn): ?><a href="<?= Theme::url('submit') ?>">提交收录</a><?php endif; ?>
    <?php /* 插件扩展点：Plugin::registerHook('footer_nav', ...) 往这里加链接 */ ?>
    <?php Plugin::hook('footer_nav'); ?>
    <span class="w-copy">© <?= date('Y') ?> <?= Theme::e($wSiteName) ?><?= !empty($settings['site_slogan']) ? ' · ' . Theme::e($settings['site_slogan']) : '' ?></span>
  </nav>
  <?php endif; ?>
</footer>
</div><!-- /.w-wrap -->

<?php if (!isset($siteJs)): ?>
<script src="<?= Theme::asset('js/wapdh.js') ?>"></script>
<?php else: ?><?= $siteJs; ?><?php endif; ?>

<?php Plugin::hook('after_footer'); ?>
<?php
// 页脚统计代码 / 自定义 HTML：后台「主题管理 → 当前主题 → 设置」
$wFooterCode = Theme::config('custom_footer_code', '');
if ($wFooterCode !== '') {
    echo Security::cleanHtml((string)$wFooterCode);
}
?>
</body>
</html>
