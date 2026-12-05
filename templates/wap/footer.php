<?php
/**
 * wap 主题 - 页脚
 * 负责关掉 header 打开的 .m-main / .m-page，输出友链、底部导航、统计代码
 */
require_once __DIR__ . '/inc.php';

if (!isset($settings)) $settings = array();
$mSiteName = $settings['site_name'] ?? '懒人导航';

$mFriends = array();
if (class_exists('FriendlinkModel')) {
    try {
        $mFriends = (new FriendlinkModel())->getActiveLinks(50);
    } catch (Throwable $e) {
        $mFriends = array();
    }
}
?>
<?php Plugin::hook('before_footer'); ?>
</main>

<footer class="m-foot">
  <?php if (!empty($mFriends)): ?>
  <div class="fl">
    <b>友情链接：</b>
    <?php foreach ($mFriends as $mFl): ?>
    <a href="<?= Theme::eAttr($mFl['url'] ?? '#') ?>" target="_blank" rel="noopener"><?= Theme::e($mFl['name'] ?? '') ?></a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php $mFooterContent = setting('site_footer'); ?>
  <?php if (!empty($mFooterContent)): ?>
  <div class="custom-footer"><?= Security::cleanHtml($mFooterContent) ?></div>
  <?php endif; ?>

  <?php /* 顶部导航已覆盖首页 / 搜索 / 投稿，这里只留回到顶部和插件扩展位 */ ?>
  <div class="nav">
    <?php Plugin::hook('footer_nav'); ?>
    <a href="#" class="top" onclick="window.scrollTo({top:0,behavior:'smooth'});return false;">↑ 回到顶部</a>
  </div>

  <div class="cp">© <?= date('Y') ?> <?= Theme::e($mSiteName) ?> · 手机版</div>
</footer>

</div><!-- /.m-page -->

<?php if (!isset($siteJs)): ?>
<script src="<?= Theme::asset('js/wap.js') ?>"></script>
<?php else: ?><?= $siteJs; ?><?php endif; ?>

<?php Plugin::hook('after_footer'); ?>
<?php
$mFooterCode = Theme::config('custom_footer_code', '');
if ($mFooterCode !== '') {
    echo Security::cleanHtml((string)$mFooterCode);
}
?>
</body>
</html>
