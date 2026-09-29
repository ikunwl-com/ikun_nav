<?php
/**
 * Hello World 示例插件 - 数据库声明
 *
 * 三部分全部幂等（已存在则跳过），重复启用不会出错、不会覆盖站长改过的配置。
 * 本插件不需要建表，只声明一条配置项。
 */

return [
    // 1. 独立表：启动时 CREATE TABLE IF NOT EXISTS。本示例不需要。
    'tables' => [],

    // 2. 向已有表添加字段。本示例不需要。
    'columns' => [],

    // 3. 补建索引。本示例不需要。
    //    注意：columns 和 indexes 都是双向的 —— 卸载插件时会被 DROP 掉。
    //    如果字段里存的是不该随插件消失的数据，就不要声明在这里。
    'indexes' => [],

    // 4. 默认配置项（仅当 key 不存在时写入）
    'config' => [
        'plugin_hello-world_message' => '你好，世界！',
    ],
];
