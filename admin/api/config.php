<?php
/**
 * 外壳配置 / CSRF 重同步接口（JSON）
 *
 * 返回当前站点名、登录态与「最新未轮换」的 CSRF Token。
 * generateCSRFToken() 只读取会话现有 token、不轮换，故本接口是安全的
 * token 重同步源：前端调用外部抓取接口（如 /api/?endpoint=fetch-tdk 会
 * 轮换会话 token 却不回传）后，再 GET 本接口即可把最新 token 取回，
 * 保证后续保存类写操作不因滑动窗口越界而 403。
 */
require_once __DIR__ . '/../bootstrap.php';
pearRequireLoginApi();

pearJson([
    'success'  => true,
    'code'     => 0,
    'siteName' => setting('site_name') ?: '懒人导航',
    'user'     => $_SESSION['admin_username'] ?? '',
    'base'     => PEAR_BASE,
    'apiBase'  => PEAR_BASE . '/api',
]);
