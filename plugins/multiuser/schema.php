<?php
/**
 * 多用户「全家桶」基座 - 数据库声明（启用时由 Plugin::ensureSchema 幂等执行）
 *
 * 表分层（表名已统一为 multiuser_* 前缀，见 data/docs/plugin-dev.md「自建表命名规范」）：
 *   multiuser_users        用户主表（身份 + 常用聚合字段：积分/币/等级/资料/认证状态）
 *   multiuser_user_meta    扩展键值表（零散属性，供本插件模块与外部对接插件）
 *   各模块表               multiuser_points_log / multiuser_coin_log / multiuser_checkin /
 *                          multiuser_follow / multiuser_friend / multiuser_favorite /
 *                          multiuser_site_claim / multiuser_verify_code / multiuser_pay_order /
 *                          multiuser_vip_tier / multiuser_level_title
 *   sites.mu_user_id       给核心 sites 表追加归属列（卸载自动移除）
 *
 * 说明：users 是本插件自有表，故积分/币/等级等高频聚合字段直接建列；
 *       同时在 columns 中为“已安装旧版本”的 users 表幂等补列，全新安装则由建表语句直接包含。
 *
 * 历史：2026-09-20 之前这些表用通用名（users / pay_order / vip_tier …），易与其它插件撞名。
 *       改名由 install/upgrade_v2.php 的 migratePluginTables() 执行 RENAME TABLE（带计数核对），
 *       插件自身 modules/_bootstrap.php 的 mu_migrate_legacy_tables() 也有一处自检兜底。
 */

return [
    'tables' => [
        // ---------------- 用户主表 ----------------
        'multiuser_users' => "CREATE TABLE IF NOT EXISTS `{prefix}multiuser_users` (
            id INT PRIMARY KEY AUTO_INCREMENT COMMENT '前台用户ID',
            username VARCHAR(50) NOT NULL COMMENT '登录用户名',
            password_hash VARCHAR(255) NOT NULL COMMENT '密码哈希(bcrypt)',
            email VARCHAR(100) NOT NULL DEFAULT '' COMMENT '邮箱',
            nickname VARCHAR(50) NOT NULL DEFAULT '' COMMENT '昵称',
            avatar VARCHAR(255) NOT NULL DEFAULT '' COMMENT '头像URL(空则用昵称首字母)',
            gender TINYINT NOT NULL DEFAULT 0 COMMENT '性别:0未知,1男,2女',
            bio VARCHAR(255) NOT NULL DEFAULT '' COMMENT '个人简介',
            status TINYINT NOT NULL DEFAULT 1 COMMENT '状态:1正常,0禁用',
            points INT NOT NULL DEFAULT 0 COMMENT '积分余额',
            coin INT NOT NULL DEFAULT 0 COMMENT '虚拟币余额',
            level INT NOT NULL DEFAULT 1 COMMENT '旧成长等级(已废弃,仅保留历史数据)',
            vip_tier_id INT NOT NULL DEFAULT 0 COMMENT '会员身份(vip_tier.id,0=最低等级)',
            email_verified TINYINT NOT NULL DEFAULT 0 COMMENT '邮箱已验证:0否1是',
            phone VARCHAR(20) NOT NULL DEFAULT '' COMMENT '手机号',
            phone_verified TINYINT NOT NULL DEFAULT 0 COMMENT '手机已验证:0否1是',
            realname_status TINYINT NOT NULL DEFAULT 0 COMMENT '实名:0未认证,1待审核,2已认证,3驳回',
            realname_name VARCHAR(50) NOT NULL DEFAULT '' COMMENT '真实姓名(认证)',
            realname_idno VARCHAR(50) NOT NULL DEFAULT '' COMMENT '证件号(认证)',
            register_ip VARCHAR(50) NOT NULL DEFAULT '' COMMENT '注册IP',
            last_login_at TIMESTAMP NULL COMMENT '最近登录时间',
            last_login_ip VARCHAR(50) NOT NULL DEFAULT '' COMMENT '最近登录IP',
            login_fail INT NOT NULL DEFAULT 0 COMMENT '连续登录失败次数',
            locked_until TIMESTAMP NULL COMMENT '锁定截止时间',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP COMMENT '注册时间',
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
            UNIQUE KEY uk_username (username),
            INDEX idx_email (email),
            INDEX idx_status (status),
            INDEX idx_points (points),
            INDEX idx_level (level),
            INDEX idx_vip_tier (vip_tier_id),
            INDEX idx_realname (realname_status),
            INDEX idx_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='前台用户表(multiuser基座)';",

        // ---------------- 扩展键值 ----------------
        'multiuser_user_meta' => "CREATE TABLE IF NOT EXISTS `{prefix}multiuser_user_meta` (
            umeta_id BIGINT PRIMARY KEY AUTO_INCREMENT,
            user_id INT NOT NULL,
            meta_key VARCHAR(64) NOT NULL,
            meta_value LONGTEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uk_user_key (user_id, meta_key),
            INDEX idx_user (user_id),
            INDEX idx_key (meta_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='用户扩展键值表';",

        // ---------------- 积分 ----------------
        'multiuser_points_log' => "CREATE TABLE IF NOT EXISTS `{prefix}multiuser_points_log` (
            id BIGINT PRIMARY KEY AUTO_INCREMENT,
            user_id INT NOT NULL,
            change_num INT NOT NULL COMMENT '变动值(正增负减)',
            balance INT NOT NULL COMMENT '变动后余额',
            type VARCHAR(30) NOT NULL DEFAULT 'other' COMMENT 'register/login/checkin/consume/admin/other',
            remark VARCHAR(255) NOT NULL DEFAULT '',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_user (user_id),
            INDEX idx_type (type),
            INDEX idx_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='积分流水';",

        // ---------------- 虚拟币 ----------------
        'multiuser_coin_log' => "CREATE TABLE IF NOT EXISTS `{prefix}multiuser_coin_log` (
            id BIGINT PRIMARY KEY AUTO_INCREMENT,
            user_id INT NOT NULL,
            change_num INT NOT NULL COMMENT '变动值(正增负减)',
            balance INT NOT NULL COMMENT '变动后余额',
            type VARCHAR(30) NOT NULL DEFAULT 'other' COMMENT 'recharge/consume/reward/admin/other',
            remark VARCHAR(255) NOT NULL DEFAULT '',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_user (user_id),
            INDEX idx_type (type),
            INDEX idx_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='虚拟币流水';",

        // ---------------- 签到 ----------------
        'multiuser_checkin' => "CREATE TABLE IF NOT EXISTS `{prefix}multiuser_checkin` (
            id BIGINT PRIMARY KEY AUTO_INCREMENT,
            user_id INT NOT NULL,
            check_date DATE NOT NULL COMMENT '签到日',
            continuous INT NOT NULL DEFAULT 1 COMMENT '连续签到天数',
            reward INT NOT NULL DEFAULT 0 COMMENT '本次奖励积分',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uk_user_date (user_id, check_date),
            INDEX idx_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='每日签到';",

        // ---------------- 关注 / 粉丝 ----------------
        'multiuser_follow' => "CREATE TABLE IF NOT EXISTS `{prefix}multiuser_follow` (
            id BIGINT PRIMARY KEY AUTO_INCREMENT,
            fan_uid INT NOT NULL COMMENT '粉丝(发起关注者)',
            star_uid INT NOT NULL COMMENT '被关注者',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uk_fan_star (fan_uid, star_uid),
            INDEX idx_star (star_uid),
            INDEX idx_fan (fan_uid)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='关注关系';",

        // ---------------- 好友（双向） ----------------
        'multiuser_friend' => "CREATE TABLE IF NOT EXISTS `{prefix}multiuser_friend` (
            id BIGINT PRIMARY KEY AUTO_INCREMENT,
            uid_low INT NOT NULL COMMENT '两人中较小UID(规范化)',
            uid_high INT NOT NULL COMMENT '两人中较大UID',
            from_uid INT NOT NULL COMMENT '发起申请者',
            status VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT 'pending/accepted/rejected',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uk_pair (uid_low, uid_high),
            INDEX idx_low (uid_low),
            INDEX idx_high (uid_high),
            INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='好友关系';",

        // ---------------- 收藏 ----------------
        'multiuser_favorite' => "CREATE TABLE IF NOT EXISTS `{prefix}multiuser_favorite` (
            id BIGINT PRIMARY KEY AUTO_INCREMENT,
            user_id INT NOT NULL,
            target_type VARCHAR(20) NOT NULL DEFAULT 'site' COMMENT 'site/article',
            target_id INT NOT NULL,
            title VARCHAR(150) NOT NULL DEFAULT '' COMMENT '收藏时快照标题',
            url VARCHAR(255) NOT NULL DEFAULT '' COMMENT '收藏时快照链接',
            fav_group VARCHAR(50) NOT NULL DEFAULT '默认' COMMENT '收藏分组',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uk_user_target (user_id, target_type, target_id),
            INDEX idx_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='用户收藏';",

        // ---------------- 站点认领 / 站长认证 ----------------
        'multiuser_site_claim' => "CREATE TABLE IF NOT EXISTS `{prefix}multiuser_site_claim` (
            id INT PRIMARY KEY AUTO_INCREMENT,
            user_id INT NOT NULL COMMENT '认领发起人',
            site_id INT NOT NULL COMMENT '被认领站点',
            verify_type VARCHAR(20) NOT NULL DEFAULT 'manual' COMMENT 'file/meta/dns/manual',
            verify_code VARCHAR(64) NOT NULL DEFAULT '' COMMENT '站点所有权验证码',
            reason VARCHAR(255) NOT NULL DEFAULT '' COMMENT '认领说明',
            status VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT 'pending/approved/rejected',
            reviewer VARCHAR(50) NOT NULL DEFAULT '' COMMENT '审核管理员',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_user (user_id),
            INDEX idx_site (site_id),
            INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='站点认领/站长认证';",

        // ---------------- 通用验证码（邮箱/手机） ----------------
        'multiuser_verify_code' => "CREATE TABLE IF NOT EXISTS `{prefix}multiuser_verify_code` (
            id BIGINT PRIMARY KEY AUTO_INCREMENT,
            target VARCHAR(100) NOT NULL COMMENT '邮箱或手机号',
            scene VARCHAR(30) NOT NULL DEFAULT '' COMMENT 'bind_email/bind_phone/reset',
            code VARCHAR(10) NOT NULL,
            expire_at TIMESTAMP NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_target (target, scene)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='邮箱/短信验证码';",

        // ---------------- 支付订单（充值收款） ----------------
        'multiuser_pay_order' => "CREATE TABLE IF NOT EXISTS `{prefix}multiuser_pay_order` (
            id BIGINT PRIMARY KEY AUTO_INCREMENT,
            order_no VARCHAR(40) NOT NULL COMMENT '商户订单号(MU+时间+随机)',
            user_id INT NOT NULL COMMENT '充值用户',
            provider VARCHAR(20) NOT NULL DEFAULT '' COMMENT 'alipay/epay',
            channel VARCHAR(20) NOT NULL DEFAULT '' COMMENT '支付方式:alipay/wxpay',
            amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT '支付金额(元)',
            coin INT NOT NULL DEFAULT 0 COMMENT '应到账币数',
            status VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT 'pending/paid/closed',
            order_type VARCHAR(20) NOT NULL DEFAULT 'recharge' COMMENT '订单类型:recharge充值/vip会员升级',
            tier_id INT NOT NULL DEFAULT 0 COMMENT 'vip订单的目标等级ID',
            trade_no VARCHAR(64) NOT NULL DEFAULT '' COMMENT '渠道交易号',
            buyer VARCHAR(64) NOT NULL DEFAULT '' COMMENT '买家账号(脱敏)',
            notify_raw TEXT NULL COMMENT '异步通知原文(排查用)',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            paid_at TIMESTAMP NULL COMMENT '支付完成时间',
            UNIQUE KEY uk_order_no (order_no),
            INDEX idx_user (user_id),
            INDEX idx_status (status),
            INDEX idx_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='充值订单(multiuser支付)';",

        // ---------------- 会员等级（vip 模块；ensureTable 亦会自愈补建） ----------------
        'multiuser_vip_tier' => "CREATE TABLE IF NOT EXISTS `{prefix}multiuser_vip_tier` (
            id INT PRIMARY KEY AUTO_INCREMENT,
            name VARCHAR(50) NOT NULL COMMENT '等级名称',
            price_coin INT NOT NULL DEFAULT 0 COMMENT '虚拟币价(0=不可用币购买)',
            price_cny DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT '人民币价(0=不可直购)',
            color VARCHAR(20) NOT NULL DEFAULT '' COMMENT '徽章色(HEX,空=默认灰)',
            perks VARCHAR(500) NOT NULL DEFAULT '' COMMENT '权益说明(每行一条)',
            sort_order INT NOT NULL DEFAULT 0 COMMENT '排序(小=低等级,层级按此比较)',
            enabled TINYINT NOT NULL DEFAULT 1 COMMENT '1启用0停用',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_sort (sort_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='会员等级';",

        // ---------------- 积分等级称号（level 模块；纯展示的荣誉勋章，不参与权限） ----------------
        'multiuser_level_title' => "CREATE TABLE IF NOT EXISTS `{prefix}multiuser_level_title` (
            level TINYINT NOT NULL COMMENT '等级 1-9',
            title VARCHAR(30) NOT NULL DEFAULT '' COMMENT '称号名',
            min_points INT NOT NULL DEFAULT 0 COMMENT '达到该等级所需积分下限',
            color VARCHAR(20) NOT NULL DEFAULT '' COMMENT '徽章色(HEX,空=默认灰)',
            icon VARCHAR(40) NOT NULL DEFAULT '' COMMENT '图标 class(如 ti ti-medal)',
            enabled TINYINT NOT NULL DEFAULT 1 COMMENT '1显示0隐藏',
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (level)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='积分等级称号';",
    ],

    // 给“已安装旧版本”的 users 表幂等补列（全新安装由上面建表语句直接包含；跳过已存在列）
    'columns' => [
        'multiuser_users' => [
            'avatar'          => "VARCHAR(255) NOT NULL DEFAULT '' COMMENT '头像URL'",
            'gender'          => "TINYINT NOT NULL DEFAULT 0 COMMENT '性别0未知1男2女'",
            'bio'             => "VARCHAR(255) NOT NULL DEFAULT '' COMMENT '简介'",
            'points'          => "INT NOT NULL DEFAULT 0 COMMENT '积分', ADD INDEX idx_mu_points (points)",
            'coin'            => "INT NOT NULL DEFAULT 0 COMMENT '虚拟币'",
            'level'           => "INT NOT NULL DEFAULT 1 COMMENT '等级', ADD INDEX idx_mu_level (level)",
            'vip_tier_id'     => "INT NOT NULL DEFAULT 0 COMMENT '会员身份(vip_tier.id,0=最低等级)', ADD INDEX idx_mu_vip_tier (vip_tier_id)",
            'email_verified'  => "TINYINT NOT NULL DEFAULT 0 COMMENT '邮箱已验证'",
            'phone'           => "VARCHAR(20) NOT NULL DEFAULT '' COMMENT '手机号'",
            'phone_verified'  => "TINYINT NOT NULL DEFAULT 0 COMMENT '手机已验证'",
            'realname_status' => "TINYINT NOT NULL DEFAULT 0 COMMENT '实名状态', ADD INDEX idx_mu_realname (realname_status)",
            'realname_name'   => "VARCHAR(50) NOT NULL DEFAULT '' COMMENT '真实姓名'",
            'realname_idno'   => "VARCHAR(50) NOT NULL DEFAULT '' COMMENT '证件号'",
        ],
        'sites' => [
            'mu_user_id' => "INT NOT NULL DEFAULT 0 COMMENT '归属前台用户ID(0=无主)', ADD INDEX idx_mu_user_id (mu_user_id)",
        ],
        'multiuser_pay_order' => [
            'order_type' => "VARCHAR(20) NOT NULL DEFAULT 'recharge' COMMENT '订单类型:recharge充值/vip会员升级'",
            'tier_id'    => "INT NOT NULL DEFAULT 0 COMMENT 'vip订单的目标等级ID'",
        ],
    ],

    // 默认配置
    'config' => [
        // 基础
        'plugin_multiuser_enable_register'  => '1',
        'plugin_multiuser_require_email'    => '0',
        'plugin_multiuser_user_delete_site' => '1',
        'plugin_multiuser_bind_submit'      => '1',
        'plugin_multiuser_register_limit'   => '5',
        'plugin_multiuser_login_limit'      => '10',
        'plugin_multiuser_fail_lock'        => '5',
        // 模块开关（默认全开，可在后台关闭某模块）
        'plugin_multiuser_mod_points'      => '1',
        'plugin_multiuser_mod_wallet'      => '1',
        'plugin_multiuser_mod_checkin'     => '1',
        'plugin_multiuser_mod_social'      => '1',
        'plugin_multiuser_mod_favorite'    => '1',
        'plugin_multiuser_mod_site_manage' => '1',
        'plugin_multiuser_mod_verify'      => '1',
        'plugin_multiuser_mod_profile_ext' => '1',
        'plugin_multiuser_mod_sms'         => '1',
        'plugin_multiuser_mod_realname'    => '1',
        'plugin_multiuser_mod_pay'         => '1',
        'plugin_multiuser_mod_vip'         => '1',
        'plugin_multiuser_mod_level'       => '1',   // 积分等级称号（纯展示的荣誉徽章，不参与权限）
        // 积分规则
        'plugin_multiuser_points_register' => '20',  // 注册赠送
        'plugin_multiuser_points_login'    => '2',   // 每日首次登录
        'plugin_multiuser_points_checkin'  => '5',   // 签到基础分
        // —— 会员等级（vip 模块）：权限矩阵 + 认领计费 ——
        'plugin_multiuser_vip_cap_site_submit'    => '0',  // 提交站点最低身份(0=不限制,值为 vip_tier.id)
        'plugin_multiuser_vip_cap_article_submit' => '0',  // 发表文章最低身份
        'plugin_multiuser_vip_cap_site_claim'     => '0',  // 认领站点最低身份
        'plugin_multiuser_vip_claim_coin'         => '0',  // 认领一次消耗虚拟币(0=免费)
        // 验证码：auto=邮箱优先走 notify 邮箱插件 SMTP、不可用回退页面显示；dev=始终页面回显（测试）；手机短信走短信服务（sms 模块）
        'plugin_multiuser_code_channel'    => 'auto',
        // 前台账户入口：默认不自动注入（由主题自行调用 mu_account_widget()）；开启后按 widget_pos 悬浮到四角
        'plugin_multiuser_auto_widget'     => '0',
        'plugin_multiuser_widget_pos'      => 'tr',   // tr|tl|br|bl
        // —— 短信服务（后台选择服务商并填 key，默认不发送） ——
        'plugin_multiuser_sms_provider'    => 'none',   // none|tencent|aliyun
        'plugin_multiuser_tencent_secret_id'  => '',
        'plugin_multiuser_tencent_secret_key' => '',
        'plugin_multiuser_tencent_sms_appid'  => '',
        'plugin_multiuser_tencent_sms_region' => 'ap-guangzhou',
        'plugin_multiuser_tencent_sms_sign'   => '',
        'plugin_multiuser_tencent_sms_tpl'    => '',
        'plugin_multiuser_aliyun_sms_ak'      => '',
        'plugin_multiuser_aliyun_sms_sk'      => '',
        'plugin_multiuser_aliyun_sms_sign'    => '',
        'plugin_multiuser_aliyun_sms_tpl'     => '',
        // —— 实名认证（默认人工审核；可选阿里云市场自动核验） ——
        'plugin_multiuser_realname_provider' => 'manual', // manual|aliyun_market
        'plugin_multiuser_realname_appcode'  => '',
        'plugin_multiuser_realname_api_url'  => 'https://idcard.market.alicloudapi.com/idCard',
        // —— 支付（默认不启用；后台选择渠道并填 key） ——
        'plugin_multiuser_pay_provider'  => 'none',  // none|alipay|epay
        'plugin_multiuser_pay_rate'      => '10',   // 1元=N币
        'plugin_multiuser_pay_packages'  => '10,50,100,500',
        'plugin_multiuser_pay_min'       => '1',
        'plugin_multiuser_pay_max'       => '1000',
        'plugin_multiuser_pay_custom'    => '1',
        'plugin_multiuser_pay_demo'      => '1',
        'plugin_multiuser_alipay_app_id'     => '',
        'plugin_multiuser_alipay_gateway'    => 'https://openapi.alipay.com/gateway.do',
        'plugin_multiuser_alipay_private_key' => '',
        'plugin_multiuser_alipay_public_key'  => '',
        'plugin_multiuser_epay_api' => '',
        'plugin_multiuser_epay_pid' => '',
        'plugin_multiuser_epay_key' => '',
    ],
];
