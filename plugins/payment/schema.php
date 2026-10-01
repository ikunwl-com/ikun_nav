<?php
/**
 * 支付中心（payment）插件 - 数据库声明（启用时由 Plugin::ensureSchema 幂等执行）
 *
 * 表：{prefix}payment_order —— 全站统一支付订单表
 *   业务插件不建自己的支付单表，只在这张表里落单，用 biz_type / biz_id 标记「谁的单、哪一笔」；
 *   支付成功后 Payment 改状态为 paid 并广播 payment_paid 钩子，业务插件在钩子里完成发货/入账。
 *
 * 命名遵循 data/docs/plugin-dev.md「自建表命名规范」：{prefix}{插件key}_{业务名}。
 *
 * 字段说明：
 *   order_no    商户订单号（PA + 时间 + 随机），唯一，传给渠道与回调定位订单
 *   biz_type    业务方标识（建议用插件名，如 recharge / vip / shop）
 *   biz_id      业务方自己的单据号（可空；用于业务插件反查，如 商城订单ID）
 *   user_id     下单用户ID（0=游客；有 multiuser 时为其前台用户ID）
 *   token       订单令牌：游客场景下「发起支付 / 查单」的凭证，避免订单号被遍历
 *   meta        业务方附加数据（JSON），回调时原样带回
 *   return_url  支付完成后回跳地址（业务插件给；为空则回到插件自带结果页）
 */

return [
    'tables' => [
        'payment_order' => "CREATE TABLE IF NOT EXISTS `{prefix}payment_order` (
            id BIGINT PRIMARY KEY AUTO_INCREMENT,
            order_no VARCHAR(40) NOT NULL COMMENT '商户订单号(PA+时间+随机)',
            biz_type VARCHAR(32) NOT NULL DEFAULT 'general' COMMENT '业务方标识(插件名/自定义)',
            biz_id VARCHAR(64) NOT NULL DEFAULT '' COMMENT '业务方单据号',
            user_id INT NOT NULL DEFAULT 0 COMMENT '下单用户ID(0=游客)',
            title VARCHAR(150) NOT NULL DEFAULT '' COMMENT '商品/订单标题(收银台展示)',
            amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT '支付金额(元)',
            provider VARCHAR(20) NOT NULL DEFAULT '' COMMENT '支付渠道:alipay/epay/第三方注册key',
            channel VARCHAR(20) NOT NULL DEFAULT '' COMMENT '支付方式:alipay/wxpay/qqpay',
            status VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT 'pending待支付/paid已支付/closed已关闭',
            trade_no VARCHAR(64) NOT NULL DEFAULT '' COMMENT '渠道交易号',
            buyer VARCHAR(64) NOT NULL DEFAULT '' COMMENT '买家账号(脱敏)',
            return_url VARCHAR(255) NOT NULL DEFAULT '' COMMENT '支付完成后回跳地址',
            meta TEXT NULL COMMENT '业务方附加数据(JSON,回调原样带回)',
            token VARCHAR(32) NOT NULL DEFAULT '' COMMENT '订单令牌(游客发起支付/查单凭证)',
            client_ip VARCHAR(50) NOT NULL DEFAULT '' COMMENT '下单IP',
            notify_raw TEXT NULL COMMENT '异步通知原文(排查用)',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT '下单时间',
            paid_at TIMESTAMP NULL COMMENT '支付完成时间',
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
            UNIQUE KEY uk_pay_order_no (order_no),
            INDEX idx_pay_user (user_id),
            INDEX idx_pay_status (status),
            INDEX idx_pay_biz (biz_type, biz_id),
            INDEX idx_pay_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='统一支付订单(payment插件)';",
    ],

    'columns' => [],

    'config' => [
        // —— 渠道选择（none=不启用；alipay=支付宝官方；epay=易支付；第三方渠道由 payment_providers 过滤器追加） ——
        'plugin_payment_provider' => 'none',
        // —— 金额限制（元） ——
        'plugin_payment_min'      => '0.01',
        'plugin_payment_max'      => '5000',
        // —— 支付宝官方（RSA2；公钥模式填前 4 项即可，证书模式再填两个证书） ——
        'plugin_payment_alipay_app_id'      => '',
        'plugin_payment_alipay_gateway'     => 'https://openapi.alipay.com/gateway.do',
        'plugin_payment_alipay_private_key' => '',
        'plugin_payment_alipay_public_key'  => '',
        'plugin_payment_alipay_app_cert'    => '',
        'plugin_payment_alipay_root_cert'   => '',
        // —— 易支付（彩虹易支付协议） ——
        'plugin_payment_epay_api' => '',
        'plugin_payment_epay_pid' => '',
        'plugin_payment_epay_key' => '',
        // —— 兜底回跳地址（业务插件没给 return_url 时用；留空则用插件自带结果页） ——
        'plugin_payment_return_url' => '',
    ],
];
