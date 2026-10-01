<?php
/**
 * 虫洞联盟插件 - 数据库声明
 * 启用插件时写入默认配置
 *
 * 字段/配置归属说明：
 * - blacklist 表属核心安全能力（install/do_install.php 与 upgrade_v2.php 声明，
 *   由核心 BlacklistModel 读写），本插件直接调用，不再声明，避免卸载时误删。
 * - sites 表的 wormhole_* 字段在本文件声明（columns），2026-09-20 从核心 schema 收回：
 *   以前写在 install/do_install.php 和 install/upgrade_v2.php 里，导致核心认识插件，
 *   而且不装虫洞的站点主表也白占 10 列。现在启用插件时才加，不启用就没有。
 *   ⚠ 代价：这是双向的 —— 卸载本插件时 core/Plugin.php 会 DROP COLUMN 删掉这 10 列，
 *   联盟状态、加入时间、质量评分、点入/点出统计随之永久消失，无法撤销。
 *   后台卸载确认框里已有红色警示提示站长先导出。
 * - 配置键统一 plugin_wormhole_* 前缀（读写走 Plugin::config/setConfig）；
 *   旧版无前缀键（wormhole_enable 等）由 install/upgrade_v2.php 迁移。
 * - block_all_ip 为跨模块安全开关（核心 api / auto-link / teleport 共用），
 *   已在核心 SettingsModel 提供默认值，不在本插件声明。
 */

return [
    // 独立表：无（blacklist 已下沉为核心安全能力，见头部说明）
    'tables' => [],

    // 向 sites 表添加字段（启用插件时自动添加，已存在则跳过；卸载时会被删除，见头部警告）
    'columns' => [
        'sites' => [
            'wormhole_status'              => "ENUM('none','manual','auto','pending','broken') DEFAULT 'none' COMMENT '虫洞联盟状态'",
            'wormhole_joined_at'           => "TIMESTAMP NULL COMMENT '加入联盟时间'",
            'wormhole_last_check'          => "TIMESTAMP NULL COMMENT '上次检测时间'",
            'wormhole_check_fail'          => "INT DEFAULT 0 COMMENT '连续检测失败次数'",
            'wormhole_source_domain'       => "VARCHAR(200) DEFAULT '' COMMENT '检测来源域名'",
            'wormhole_quality_score'       => "DECIMAL(5,2) DEFAULT 0.00 COMMENT '虫洞质量评分(0-100)'",
            'wormhole_click_in'            => "INT DEFAULT 0 COMMENT '虫洞点入次数(回流)'",
            'wormhole_click_out'           => "INT DEFAULT 0 COMMENT '虫洞点出次数(送出)'",
            'wormhole_last_content_update' => "TIMESTAMP NULL COMMENT '站点内容上次更新时间'",
            'wormhole_quality_updated_at'  => "TIMESTAMP NULL COMMENT '质量评分上次更新时间'",
        ],
    ],

    // 索引：插件往已有表加字段后通常也需要索引，否则按状态筛站点会全表扫。
    // 这两个原写在 install/upgrade_v2.php 的核心 schema 里，2026-09-20 一并收回插件。
    'indexes' => [
        ['table' => 'sites', 'name' => 'idx_wormhole_status',  'columns' => ['wormhole_status']],
        ['table' => 'sites', 'name' => 'idx_wormhole_quality', 'columns' => ['wormhole_quality_score']],
    ],

    // 默认配置项（plugin_ 前缀统一；旧版无前缀 wormhole_* 键由升级脚本迁移）
    // 注：block_all_ip（全站封禁IP）为跨模块安全开关（核心 api / auto-link / teleport 共用），
    //     已在核心 SettingsModel 提供默认值，此处不再声明，避免卸载本插件时误删他人依赖的配置。
    'config' => [
        'plugin_wormhole_enable'             => '1',
        'plugin_wormhole_need_review'        => '0',
        'plugin_wormhole_fallback_category'  => '1',
        'plugin_wormhole_mount_selector'     => '',
        'plugin_wormhole_rate_limit'         => '1',
    ],
];
