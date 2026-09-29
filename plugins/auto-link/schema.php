<?php
/**
 * 友链自动收录插件 - 数据库声明
 * 启用插件时写入默认配置
 *
 * blacklist 表属核心安全能力（install/do_install.php 与 upgrade_v2.php 声明，
 * 由核心 BlacklistModel 读写），本插件直接调用，不再声明，避免卸载时误删。
 *
 * 配置键统一 plugin_auto-link_* 前缀（读写走 Plugin::config/setConfig）；
 * 旧版无前缀键（autolink_enable 等）由 install/upgrade_v2.php 迁移。
 * 注：插件名含连字符，键形如 plugin_auto-link_enable（Plugin::config 自动拼接）。
 */

return [
    // 独立表：无（blacklist 已下沉为核心安全能力，见头部说明）
    'tables' => [],

    // 向已有表添加字段（无）
    'columns' => [],

    // 默认配置项（plugin_ 前缀统一；旧版 autolink_* 无前缀键由升级脚本迁移）
    'config' => [
        'plugin_auto-link_enable'           => '0',
        'plugin_auto-link_need_review'      => '1',
        'plugin_auto-link_default_category' => '0',
        'plugin_auto-link_banned_words'     => '',
    ],
];
