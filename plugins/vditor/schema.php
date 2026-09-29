<?php
/**
 * Vditor 编辑器插件 - 数据库声明
 *
 * ⚠️ 本插件不拥有任何表：附件关联表 article_attachments 归 article 插件独占。
 * 早期这里重复声明了同一张表，导致「只卸载 vditor」会把 article 的附件数据一起 DROP 掉。
 * 2026-09-20 去掉该声明；upload.php 写关联前会先判断表是否存在（不存在则跳过，不报错），
 * 所以不装 article 只装 vditor 也不会崩，只是不记录附件关联。
 */

return [
    // 无自建表（见上方说明）
    'tables' => [],

    // 无向已有表添加字段
    'columns' => [],

    // 默认配置项
    'config' => [
        'plugin_vditor_mode'            => 'wysiwyg',
        'plugin_vditor_height'          => '500',
        'plugin_vditor_cdn'             => '/plugins/vditor/assets',
        'plugin_vditor_placeholder'     => '开始你的创作...',
        'plugin_vditor_toolbar_custom'  => '',
    ],
];
