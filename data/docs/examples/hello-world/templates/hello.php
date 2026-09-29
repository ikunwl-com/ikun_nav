<?php
/**
 * Hello World 示例插件 - 自带页面模板
 *
 * 放在插件自己的目录里，不用往 templates/ 里塞文件。
 * 站长想改外观，就在主题里放 templates/{主题}/plugins/hello-world/hello.php 覆写。
 *
 * 变量由 include.php 的 Theme::renderPlugin('hello-world', 'hello', [...]) 注入。
 */
Theme::partial('header');
?>

<div class="container">
  <div class="error-page">
    <i class="ti ti-hand-wave"></i>
    <h1><?= Theme::e($message ?? '你好，世界！') ?></h1>
    <p>这是 Hello World 插件自带的模板，渲染自 <code>plugins/hello-world/templates/hello.php</code></p>
    <a href="<?= Theme::url('home') ?>" class="submit-btn"><i class="ti ti-arrow-left"></i> 返回首页</a>
  </div>
</div>

<?php Theme::partial('footer'); ?>
