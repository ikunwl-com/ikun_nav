<?php
/**
 * 多用户系统（multiuser 插件）— 自包含前台入口
 * ------------------------------------------------------------------
 * 本文件位于插件目录内部（plugins/multiuser/public/），不向网站根目录
 * 写任何文件，保证“插件是独立个体，可整体拷贝 / 整体删除”。
 *
 * 直接访问：/plugins/multiuser/public/index.php?action=login|register|center|profile
 *
 * 它是“入口文件”（与 wormhole/index.php 同机制）：先引导核心环境、做插件
 * 启用守卫，再把请求转交给插件上级目录的 frontend.php 业务控制器。
 * 相对路径层级：public -> multiuser -> plugins -> 根目录（../../../）。
 */

// 1. 引导核心环境（Session、配置、自动加载、Plugin::init() 等）
require_once __DIR__ . '/../../../core/bootstrap.php';

// 2. 插件自治：未启用则该入口整体不可用
if (!Plugin::isEnabled('multiuser')) {
    http_response_code(404);
    exit('多用户功能未开启');
}

// 3. 转交业务控制器（含二次 Forbidden / 启用校验）
$frontend = __DIR__ . '/../frontend.php';
if (!is_file($frontend)) {
    http_response_code(404);
    exit('多用户插件文件缺失');
}

require $frontend;
