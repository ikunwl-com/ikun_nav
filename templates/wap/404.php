<?php
/**
 * wap 主题 - 404
 *
 * 真正的错误页是 error.php（支持任意状态码）。保留这个文件名是为了兼容
 * nginx / apache 里 error_page 指向 404.php 的既有配置。
 * 用 require 而不是 partial：要继承 Route::abort() 注入的 $code / $message。
 */
require __DIR__ . '/error.php';
