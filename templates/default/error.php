<?php
/**
 * 主题模板 - 通用错误页
 *
 * 变量由 Route::abort() 注入：$code（HTTP 状态码）、$message（提示语）、$settings
 *
 * 背景：以前 Route 渲染的模板名叫 'error'，但主题里只有 404.php，从来没有 error.php ——
 * 结果任何一次核心 404（Route::abort / Route::error）都会走进 Theme::render 的兜底分支，
 * 吐出「模板文件不存在: error」并返回 500，而不是正常的 404 页面。
 * 2026-09-20 建这个文件修复；404.php 保留为转发层，方便站长或 Web 服务器直接引用。
 */
Theme::partial('header');
?>

<div class="container">
  <div class="error-page">
    <div class="error-code"><?= (int)($code ?? 404) ?></div>
    <i class="ti ti-mood-empty"></i>
    <h1><?= Theme::e($message ?? '页面不存在') ?></h1>
    <p><?= ((int)($code ?? 404) === 404) ? '您访问的页面不存在或已被移除' : '当前请求无法完成，请稍后再试' ?></p>
    <a href="<?= Theme::url('home') ?>" class="submit-btn"><i class="ti ti-arrow-left"></i> 返回首页</a>
  </div>
</div>

<?php Theme::partial('footer'); ?>
