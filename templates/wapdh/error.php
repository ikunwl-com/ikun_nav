<?php
/**
 * wapdh 主题 - 通用错误页
 * 变量由 Route::abort() 注入：$code $message $settings
 * 404.php 只是转发层，方便服务器配置 error_page 指向它
 */
Theme::partial('header');

$wCode = (int)($code ?? 404);
$wMsg  = (string)($message ?? '页面不存在');
?>
<main id="wMain">
  <section class="w-empty" style="padding:64px 0 0">
    <div class="w-glyph"><?= $wCode ?></div>
    <h3><?= Theme::e($wMsg) ?></h3>
    <p><?= $wCode === 404 ? '可能是站点已下架，或者链接打错了。搜一下试试。' : '这次请求没有完成，稍后再试。' ?></p>

    <form class="w-search" action="<?= Theme::url('search') ?>" method="get" role="search" style="margin-top:26px">
      <label for="wSearchInput">搜索</label>
      <input type="search" name="q" id="wSearchInput" placeholder="站名、标签或网址" autocomplete="off" aria-label="搜索站点">
      <button type="submit">回车 / 查</button>
    </form>

    <div class="w-row">
      <a class="w-btn" href="<?= Theme::url('home') ?>">← 回到首页</a>
      <?php if (setting('enable_submit', '1') === '1'): ?><a class="w-btn s" href="<?= Theme::url('submit') ?>">提交收录</a><?php endif; ?>
    </div>
  </section>
</main>

<?php Theme::partial('footer'); ?>
