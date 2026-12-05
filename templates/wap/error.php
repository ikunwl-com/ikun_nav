<?php
/**
 * wap 主题 - 通用错误页
 * 变量由 Route::abort() 注入：$code $message $settings
 */
Theme::partial('header');

$mCode = (int)($code ?? 404);
$mMsg  = (string)($message ?? '页面不存在');
?>
<section class="m-empty tall">
  <div class="g"><?= $mCode ?></div>
  <h3><?= Theme::e($mMsg) ?></h3>
  <p><?= $mCode === 404 ? '可能是站点已下架，或者链接打错了。搜一下试试。' : '这次请求没有完成，稍后再试。' ?></p>
</section>

<form class="m-search" action="<?= Theme::url('search') ?>" method="get" role="search">
  <input type="search" name="q" placeholder="搜站名、标签或网址" autocomplete="off" aria-label="搜索站点">
  <button type="submit">搜一下</button>
</form>

<div class="m-btns">
  <a class="m-btn sec" href="<?= Theme::url('home') ?>">回到首页</a>
  <?php if (setting('enable_submit', '1') === '1'): ?><a class="m-btn sec" href="<?= Theme::url('submit') ?>">提交收录</a><?php endif; ?>
</div>

<?php Theme::partial('footer'); ?>
