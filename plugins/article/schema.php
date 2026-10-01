<?php
/**
 * 文章发布插件 - 数据库声明
 * 启用插件时自动创建 articles 表并写入默认配置
 */

return [
    // 独立表
    'tables' => [
        'articles' => "CREATE TABLE IF NOT EXISTS `{prefix}articles` (
            id INT PRIMARY KEY AUTO_INCREMENT,
            title VARCHAR(200) NOT NULL COMMENT '文章标题',
            slug VARCHAR(200) DEFAULT '' COMMENT 'URL别名',
            content MEDIUMTEXT COMMENT '文章内容（HTML）',
            excerpt VARCHAR(500) DEFAULT '' COMMENT '摘要',
            author VARCHAR(100) DEFAULT '' COMMENT '作者',
            category VARCHAR(100) DEFAULT '' COMMENT '分类',
            tags VARCHAR(500) DEFAULT '' COMMENT '标签（逗号分隔）',
            status ENUM('published','draft','pending') DEFAULT 'draft' COMMENT '状态',
            views INT DEFAULT 0 COMMENT '浏览量',
            user_id INT NOT NULL DEFAULT 0 COMMENT '投稿用户ID（0=管理员创建）',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_status (status),
            INDEX idx_created (created_at),
            INDEX idx_slug (slug),
            INDEX idx_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='文章表';",
        // 附件关联表（与 vditor 插件共享声明）：
        // 记录文章内嵌图片，删除/更新文章时由 AttachmentService 级联清理。
        // 由 article 插件同时声明后，即使 vditor 插件被卸载，文章增删改也不会因缺表报错。
        'article_attachments' => "CREATE TABLE IF NOT EXISTS `{prefix}article_attachments` (
            id INT PRIMARY KEY AUTO_INCREMENT,
            article_id INT NOT NULL COMMENT '文章ID',
            file_path VARCHAR(500) NOT NULL COMMENT '相对文件路径',
            file_type VARCHAR(50) DEFAULT '' COMMENT '文件类型',
            file_size INT DEFAULT 0 COMMENT '文件大小（字节）',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_article (article_id),
            INDEX idx_path (file_path)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='文章附件关联表';",
    ],

    // 向已有表添加字段（老站升级时 upgrade_v2.php 按此补列）
    'columns' => [
        'articles' => [
            'user_id' => "INT NOT NULL DEFAULT 0 COMMENT '投稿用户ID（0=管理员创建）'",
        ],
    ],

    // 默认配置项
    'config' => [
        'plugin_article_per_page'       => '10',
        'plugin_article_mount_selector'  => '',
        'plugin_article_enable_submit'  => '0',
        // 用户中心对接（multiuser 用户基座）：开关 + 投稿模式（review=待审核 / direct=直接发布）
        'plugin_article_uc_enable'      => '1',
        'plugin_article_uc_mode'        => 'review',
    ],
];
