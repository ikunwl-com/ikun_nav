<?php
/**
 * 主题模板 - 通用错误页
 *
 * 变量由 Route::abort() 注入：$code（HTTP 状态码）、$message（提示语）、$settings
 * 404.php 是转发层，方便站长或 Web 服务器直接引用。
 */
Theme::partial('header');
$ikCode = (int)($code ?? 404);
?>
<div class="k-page k-page-1">
<main class="k-main">
  <section class="k-box k-nf">
    <div class="k-nf-code"><?= $ikCode ?></div>
    <h1><?= Theme::e($message ?? '页面不存在') ?></h1>
    <p><?= $ikCode === 404 ? '可能站点已经下架，或者链接写错了。搜一下试试。' : '当前请求无法完成，请稍后再试。' ?></p>
    <form class="k-sbox" action="<?= Theme::url('search') ?>" method="GET" onsubmit="event.preventDefault(); triggerSearch();">
      <input type="search" name="q" id="searchInput" placeholder="搜索站点名称、标签或网址" aria-label="搜索">
      <button type="submit">搜 索</button>
    </form>
    <div class="k-row"><a class="k-btn p" href="<?= Theme::url('home') ?>"><i class="ti ti-arrow-left"></i> 回到首页</a></div>
  </section>
</main>
</div>

<?php Theme::partial('footer'); ?>
