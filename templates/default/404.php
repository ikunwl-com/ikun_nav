<?php
/**
 * 主题模板 - 404 错误页
 *
 * 2026-09-20 起改为转发层：真正的错误页内容在 error.php（通用错误页，支持任意状态码）。
 * 保留这个文件名是为了兼容站长在 nginx / apache 里配的 error_page 指向。
 * 变量由 Route.php 注入，require 会继承当前作用域，无需重复传递。
 */
require __DIR__ . '/error.php';
