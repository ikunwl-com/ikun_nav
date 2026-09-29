mysqldump: [Warning] Using a password on the command line interface can be insecure.
-- MySQL dump 10.13  Distrib 5.7.26, for Win64 (x86_64)
--
-- Host: 127.0.0.1    Database: ceshi123
-- ------------------------------------------------------
-- Server version	5.7.26

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `nav_admins`
--

DROP TABLE IF EXISTS `nav_admins`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_admins` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '用户名',
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '密码哈希',
  `email` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT '邮箱',
  `status` tinyint(4) DEFAULT '1' COMMENT '状态(1=正常,0=禁用)',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_admins`
--

LOCK TABLES `nav_admins` WRITE;
/*!40000 ALTER TABLE `nav_admins` DISABLE KEYS */;
INSERT INTO `nav_admins` VALUES (1,'Jack0709','$2y$10$pe3k2j7hnvN6W2OC45R6IemiRAOP3H7RFFFBViQRzwS9k5zY8Tzn.','lkba@aliyun.com',1,'2026-09-20 01:31:23','2026-09-20 01:31:23');
/*!40000 ALTER TABLE `nav_admins` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_api_keys`
--

DROP TABLE IF EXISTS `nav_api_keys`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_api_keys` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT '主键自增',
  `api_key` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT 'API Key',
  `api_secret` varchar(128) COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT 'API Secret(用于签名验证)',
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '密钥名称/备注',
  `status` tinyint(4) NOT NULL DEFAULT '1' COMMENT '状态(1=启用,0=禁用)',
  `rate_limit_per_minute` int(11) NOT NULL DEFAULT '60' COMMENT '每分钟调用限制',
  `rate_limit_per_hour` int(11) NOT NULL DEFAULT '1000' COMMENT '每小时调用限制',
  `rate_limit_per_day` int(11) NOT NULL DEFAULT '10000' COMMENT '每天调用限制',
  `call_count` bigint(20) NOT NULL DEFAULT '0' COMMENT '总调用次数',
  `last_call_at` timestamp NULL DEFAULT NULL COMMENT '上次调用时间',
  `expires_at` timestamp NULL DEFAULT NULL COMMENT '过期时间(NULL=永不过期)',
  `created_by` int(11) NOT NULL DEFAULT '0' COMMENT '创建者管理员ID',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_api_key` (`api_key`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='API开放接口密钥表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_api_keys`
--

LOCK TABLES `nav_api_keys` WRITE;
/*!40000 ALTER TABLE `nav_api_keys` DISABLE KEYS */;
/*!40000 ALTER TABLE `nav_api_keys` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_api_rate_limit`
--

DROP TABLE IF EXISTS `nav_api_rate_limit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_api_rate_limit` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT COMMENT '主键自增',
  `api_key` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT 'API Key(或IP)',
  `period` enum('minute','hour','day') COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '统计周期',
  `period_key` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '周期键值(如202401011200)',
  `call_count` int(11) NOT NULL DEFAULT '0' COMMENT '调用次数',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_key_period` (`api_key`,`period`,`period_key`),
  KEY `idx_api_key` (`api_key`),
  KEY `idx_period_key` (`period_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='API调用限流记录表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_api_rate_limit`
--

LOCK TABLES `nav_api_rate_limit` WRITE;
/*!40000 ALTER TABLE `nav_api_rate_limit` DISABLE KEYS */;
/*!40000 ALTER TABLE `nav_api_rate_limit` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_article_attachments`
--

DROP TABLE IF EXISTS `nav_article_attachments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_article_attachments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `article_id` int(11) NOT NULL COMMENT '文章ID',
  `file_path` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '相对文件路径',
  `file_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT '文件类型',
  `file_size` int(11) DEFAULT '0' COMMENT '文件大小（字节）',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_article` (`article_id`),
  KEY `idx_path` (`file_path`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='文章附件关联表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_article_attachments`
--

LOCK TABLES `nav_article_attachments` WRITE;
/*!40000 ALTER TABLE `nav_article_attachments` DISABLE KEYS */;
/*!40000 ALTER TABLE `nav_article_attachments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_articles`
--

DROP TABLE IF EXISTS `nav_articles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_articles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '文章标题',
  `slug` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT 'URL别名',
  `content` mediumtext COLLATE utf8mb4_unicode_ci COMMENT '文章内容（HTML）',
  `excerpt` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT '摘要',
  `author` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT '作者',
  `category` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT '分类',
  `tags` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT '标签（逗号分隔）',
  `status` enum('published','draft','pending') COLLATE utf8mb4_unicode_ci DEFAULT 'draft' COMMENT '状态',
  `views` int(11) DEFAULT '0' COMMENT '浏览量',
  `user_id` int(11) NOT NULL DEFAULT '0' COMMENT '投稿用户ID（0=管理员创建）',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_status` (`status`),
  KEY `idx_created` (`created_at`),
  KEY `idx_slug` (`slug`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='文章表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_articles`
--

LOCK TABLES `nav_articles` WRITE;
/*!40000 ALTER TABLE `nav_articles` DISABLE KEYS */;
/*!40000 ALTER TABLE `nav_articles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_blacklist`
--

DROP TABLE IF EXISTS `nav_blacklist`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_blacklist` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `type` enum('ip','domain') COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '屏蔽类型',
  `value` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '屏蔽值（IP或域名）',
  `remark` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT '备注说明',
  `created_by` int(11) DEFAULT '0' COMMENT '创建者管理员ID',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `status` tinyint(4) DEFAULT '1' COMMENT '状态(1=启用,0=禁用)',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_type_value` (`type`,`value`),
  KEY `idx_type` (`type`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='黑名单表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_blacklist`
--

LOCK TABLES `nav_blacklist` WRITE;
/*!40000 ALTER TABLE `nav_blacklist` DISABLE KEYS */;
/*!40000 ALTER TABLE `nav_blacklist` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_categories`
--

DROP TABLE IF EXISTS `nav_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '分类名称',
  `slug` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'URL标识',
  `icon` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT 'category' COMMENT '图标',
  `sort_order` int(11) DEFAULT '0' COMMENT '排序',
  `show_count` int(11) DEFAULT '12' COMMENT '首页展示数量上限',
  `is_show` tinyint(4) DEFAULT '1' COMMENT '是否显示在侧边栏',
  `seo_title` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT 'SEO标题',
  `seo_desc` text COLLATE utf8mb4_unicode_ci COMMENT '分类描述',
  `fill_sort` enum('newest','views','br') COLLATE utf8mb4_unicode_ci DEFAULT 'newest' COMMENT '补位排序方式',
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_categories`
--

LOCK TABLES `nav_categories` WRITE;
/*!40000 ALTER TABLE `nav_categories` DISABLE KEYS */;
INSERT INTO `nav_categories` VALUES (1,'AI工具','ai','robot',1,12,1,'',NULL,'newest'),(2,'视频站','video','device-tv',2,12,1,'',NULL,'newest'),(3,'音乐站','music','music',3,12,1,'',NULL,'newest'),(4,'小说站','novel','book',4,12,1,'',NULL,'newest'),(5,'漫画站','comic','books',5,12,1,'',NULL,'newest'),(6,'动漫站','anime','device-tv-old',6,12,1,'',NULL,'newest'),(7,'游戏站','game','device-gamepad-2',7,12,1,'',NULL,'newest'),(8,'壁纸站','wallpaper','photo',8,12,1,'',NULL,'newest'),(9,'工具站','tool','tool',9,12,1,'',NULL,'newest'),(10,'云服务','cloud','cloud',10,12,1,'',NULL,'newest'),(11,'博客站','blog','rss',11,12,1,'',NULL,'newest'),(12,'论坛站','forum','message-circle',12,12,1,'',NULL,'newest');
/*!40000 ALTER TABLE `nav_categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_checkin`
--

DROP TABLE IF EXISTS `nav_checkin`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_checkin` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `check_date` date NOT NULL COMMENT '签到日',
  `continuous` int(11) NOT NULL DEFAULT '1' COMMENT '连续签到天数',
  `reward` int(11) NOT NULL DEFAULT '0' COMMENT '本次奖励积分',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_user_date` (`user_id`,`check_date`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='每日签到';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_checkin`
--

LOCK TABLES `nav_checkin` WRITE;
/*!40000 ALTER TABLE `nav_checkin` DISABLE KEYS */;
/*!40000 ALTER TABLE `nav_checkin` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_coin_log`
--

DROP TABLE IF EXISTS `nav_coin_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_coin_log` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `change_num` int(11) NOT NULL COMMENT '变动值(正增负减)',
  `balance` int(11) NOT NULL COMMENT '变动后余额',
  `type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'other' COMMENT 'recharge/consume/reward/admin/other',
  `remark` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_type` (`type`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='虚拟币流水';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_coin_log`
--

LOCK TABLES `nav_coin_log` WRITE;
/*!40000 ALTER TABLE `nav_coin_log` DISABLE KEYS */;
/*!40000 ALTER TABLE `nav_coin_log` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_deleted_ids`
--

DROP TABLE IF EXISTS `nav_deleted_ids`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_deleted_ids` (
  `id` int(11) NOT NULL,
  `deleted_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_deleted_ids`
--

LOCK TABLES `nav_deleted_ids` WRITE;
/*!40000 ALTER TABLE `nav_deleted_ids` DISABLE KEYS */;
/*!40000 ALTER TABLE `nav_deleted_ids` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_favorite`
--

DROP TABLE IF EXISTS `nav_favorite`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_favorite` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `target_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'site' COMMENT 'site/article',
  `target_id` int(11) NOT NULL,
  `title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '收藏时快照标题',
  `url` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '收藏时快照链接',
  `fav_group` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '默认' COMMENT '收藏分组',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_user_target` (`user_id`,`target_type`,`target_id`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='用户收藏';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_favorite`
--

LOCK TABLES `nav_favorite` WRITE;
/*!40000 ALTER TABLE `nav_favorite` DISABLE KEYS */;
/*!40000 ALTER TABLE `nav_favorite` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_follow`
--

DROP TABLE IF EXISTS `nav_follow`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_follow` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `fan_uid` int(11) NOT NULL COMMENT '粉丝(发起关注者)',
  `star_uid` int(11) NOT NULL COMMENT '被关注者',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_fan_star` (`fan_uid`,`star_uid`),
  KEY `idx_star` (`star_uid`),
  KEY `idx_fan` (`fan_uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='关注关系';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_follow`
--

LOCK TABLES `nav_follow` WRITE;
/*!40000 ALTER TABLE `nav_follow` DISABLE KEYS */;
/*!40000 ALTER TABLE `nav_follow` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_friend`
--

DROP TABLE IF EXISTS `nav_friend`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_friend` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `uid_low` int(11) NOT NULL COMMENT '两人中较小UID(规范化)',
  `uid_high` int(11) NOT NULL COMMENT '两人中较大UID',
  `from_uid` int(11) NOT NULL COMMENT '发起申请者',
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending' COMMENT 'pending/accepted/rejected',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_pair` (`uid_low`,`uid_high`),
  KEY `idx_low` (`uid_low`),
  KEY `idx_high` (`uid_high`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='好友关系';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_friend`
--

LOCK TABLES `nav_friend` WRITE;
/*!40000 ALTER TABLE `nav_friend` DISABLE KEYS */;
/*!40000 ALTER TABLE `nav_friend` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_friendlinks`
--

DROP TABLE IF EXISTS `nav_friendlinks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_friendlinks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '友链名称',
  `url` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '友链链接',
  `css_class` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT '自定义CSS类名(填写则输出,不填则不输出)',
  `icon` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT '图标URL或Tabler图标类名(填写则显示,不填则不显示)',
  `sort_order` int(11) DEFAULT '0' COMMENT '排序(越小越靠前)',
  `status` tinyint(4) DEFAULT '1' COMMENT '状态(1=显示,0=隐藏)',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_status` (`status`),
  KEY `idx_sort` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='友情链接表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_friendlinks`
--

LOCK TABLES `nav_friendlinks` WRITE;
/*!40000 ALTER TABLE `nav_friendlinks` DISABLE KEYS */;
/*!40000 ALTER TABLE `nav_friendlinks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_level_title`
--

DROP TABLE IF EXISTS `nav_level_title`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_level_title` (
  `level` tinyint(4) NOT NULL COMMENT '等级 1-9',
  `title` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '称号名',
  `min_points` int(11) NOT NULL DEFAULT '0' COMMENT '达到该等级所需积分下限',
  `color` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '徽章色(HEX,空=默认灰)',
  `icon` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '图标 class(如 ti ti-medal)',
  `enabled` tinyint(4) NOT NULL DEFAULT '1' COMMENT '1显示0隐藏',
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`level`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='积分等级称号';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_level_title`
--

LOCK TABLES `nav_level_title` WRITE;
/*!40000 ALTER TABLE `nav_level_title` DISABLE KEYS */;
INSERT INTO `nav_level_title` VALUES (1,'新手上路',0,'#94a3b8','ti ti-plant',1,'2026-09-20 07:31:48'),(2,'初来乍到',50,'#10b981','ti ti-leaf',1,'2026-09-20 07:31:48'),(3,'渐入佳境',150,'#06b6d4','ti ti-trending-up',1,'2026-09-20 07:31:48'),(4,'小有名气',400,'#3b82f6','ti ti-star',1,'2026-09-20 07:31:48'),(5,'导航达人',1000,'#6366f1','ti ti-medal',1,'2026-09-20 07:31:48'),(6,'圈内高手',2500,'#8b5cf6','ti ti-award',1,'2026-09-20 07:31:48'),(7,'人气之星',6000,'#ec4899','ti ti-flame',1,'2026-09-20 07:31:48'),(8,'传奇站长',12000,'#f59e0b','ti ti-bolt',1,'2026-09-20 07:31:48'),(9,'殿堂宗师',25000,'#ef4444','ti ti-crown',1,'2026-09-20 07:31:48');
/*!40000 ALTER TABLE `nav_level_title` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_modules`
--

DROP TABLE IF EXISTS `nav_modules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_modules` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ident` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '模块标识（主题调用用，唯一）',
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '模块标题',
  `type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'html' COMMENT '模块类型',
  `config` text COLLATE utf8mb4_unicode_ci COMMENT '模块配置（JSON）',
  `sort_order` int(11) DEFAULT '0' COMMENT '排序（越小越靠前）',
  `status` tinyint(4) DEFAULT '1' COMMENT '状态(1=启用,0=禁用)',
  `source` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '来源（主题名，空=站长手动创建）',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ident` (`ident`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='模块表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_modules`
--

LOCK TABLES `nav_modules` WRITE;
/*!40000 ALTER TABLE `nav_modules` DISABLE KEYS */;
INSERT INTO `nav_modules` VALUES (1,'main_nav','导航栏','nav','{\"links\":[{\"name\":\"首页\",\"url\":\"\\/\"},{\"name\":\"提交网站\",\"url\":\"\\/submit\\/\"}]}',1,1,'','2026-09-20 01:31:23','2026-09-20 01:31:23'),(2,'friend_links','友情链接','friendlink','{\"limit\":50}',2,1,'','2026-09-20 01:31:23','2026-09-20 01:31:23');
/*!40000 ALTER TABLE `nav_modules` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_notify_logs`
--

DROP TABLE IF EXISTS `nav_notify_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_notify_logs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '通知类型(submitted/feedback/approved/rejected/test)',
  `recipient` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '收件人邮箱',
  `subject` varchar(300) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '邮件主题',
  `body` text COLLATE utf8mb4_unicode_ci COMMENT '邮件正文(截断存储)',
  `status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '0=失败 1=成功',
  `error` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT '失败原因',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_type` (`type`),
  KEY `idx_status` (`status`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_notify_logs`
--

LOCK TABLES `nav_notify_logs` WRITE;
/*!40000 ALTER TABLE `nav_notify_logs` DISABLE KEYS */;
INSERT INTO `nav_notify_logs` VALUES (1,'approved','','【111】站点审核通过：逸坤网络','<!DOCTYPE html>\n<html lang=\"zh-CN\">\n<head>\n<meta charset=\"UTF-8\">\n<meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n<title>站点审核通过：逸坤网络</title>\n</head>\n<body style=\"margin:0;padding:0;background:#f5f5f5;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',\'PingFang SC\',\'Microsoft YaHei\',sans-serif;\">\n<table width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" style=\"min-width:320px;max-width:640px;margin:20px auto;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,0.06);\">\n    <tr>\n        <td style=\"padding:24px 32px;background:linear-gradient(135deg,#667eea 0%,#764ba2 100%);\">\n            <span style=\"font-size:22px;color:#fff;font-weight:700;letter-spacing:1px;\">111</span>\n        </td>\n    </tr>\n    <tr>\n        <td style=\"padding:32px 32px 24px 32px;\">\n            <h2 style=\"margin:0 0 20px 0;font-size:18px;color:#333;line-height:1.5;\">站点审核通过：逸坤网络</h2>\n            <div style=\"font-size:14px;color:#555;line-height:1.8;\">\n                <p style=\"margin:0 0 12px 0;\">以下站点已审核通过并发布：</p><table style=\"width:100%;font-size:14px;border-collapse:collapse;\"><tr><td style=\"padding:6px 0;color:#999;width:80px;\">站点名称</td><td style=\"padding:6px 0;color:#333;font-weight:600;\">逸坤网络</td></tr><tr><td style=\"padding:6px 0;color:#999;\">站点URL</td><td style=\"padding:6px 0;color:#333;\"><a href=\"https://www.ikunwl.com\" style=\"color:#667eea;text-decoration:none;\">https://www.ikunwl.com</a></td></tr></table>\n            </div>\n        </td>\n    </tr>\n    <tr>\n        <td style=\"padding:20px 32px;border-top:1px solid #f0f0f0;\">\n            <p style=\"margin:0;font-size:12px;color:#999;line-height:1.6;\">\n                此邮件由 111 系统自动发送，请勿直接回复。<br>\n                &copy; 2026 111 127.0.0.1\n            </p>\n        </td>\n    </tr>\n</table>\n</body>\n</html>',0,'未配置收件人邮箱','2026-09-20 15:55:40'),(2,'feedback','','【111】用户反馈：url_change','<!DOCTYPE html>\n<html lang=\"zh-CN\">\n<head>\n<meta charset=\"UTF-8\">\n<meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n<title>用户反馈：url_change</title>\n</head>\n<body style=\"margin:0;padding:0;background:#f5f5f5;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',\'PingFang SC\',\'Microsoft YaHei\',sans-serif;\">\n<table width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" style=\"min-width:320px;max-width:640px;margin:20px auto;background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,0.06);\">\n    <tr>\n        <td style=\"padding:24px 32px;background:linear-gradient(135deg,#667eea 0%,#764ba2 100%);\">\n            <span style=\"font-size:22px;color:#fff;font-weight:700;letter-spacing:1px;\">111</span>\n        </td>\n    </tr>\n    <tr>\n        <td style=\"padding:32px 32px 24px 32px;\">\n            <h2 style=\"margin:0 0 20px 0;font-size:18px;color:#333;line-height:1.5;\">用户反馈：url_change</h2>\n            <div style=\"font-size:14px;color:#555;line-height:1.8;\">\n                <p style=\"margin:0 0 12px 0;\">收到新的用户反馈：</p><table style=\"width:100%;font-size:14px;border-collapse:collapse;\"><tr><td style=\"padding:6px 0;color:#999;width:80px;\">关联站点</td><td style=\"padding:6px 0;color:#333;\">逸坤网络 (https://www.ikunwl.com)</td></tr><tr><td style=\"padding:6px 0;color:#999;\">反馈类型</td><td style=\"padding:6px 0;color:#333;\">url_change</td></tr><tr><td style=\"padding:6px 0;color:#999;\">联系方式</td><td style=\"padding:6px 0;color:#333;\">lkba@aliyun.com</td></tr><tr><td style=\"padding:6px 0;color:#999;\">反馈内容</td><td style=\"padding:6px 0;color:#333;\">测试</td></tr><tr><td style=\"padding:6px 0;color:#999;\">提交IP</td><td style=\"padding:6px 0;color:#333;\">127.0.0.1</td></tr></table>\n            </div>\n        </td>\n    </tr>\n    <tr>\n        <td style=\"padding:20px 32px;border-top:1px solid #f0f0f0;\">\n            <p style=\"margin:0;font-size:12px;color:#999;line-height:1.6;\">\n                此邮件由 111 系统自动发送，请勿直接回复。<br>\n                &copy; 2026 111 127.0.0.1\n            </p>\n        </td>\n    </tr>\n</table>\n</body>\n</html>',0,'未配置收件人邮箱','2026-09-20 15:55:55');
/*!40000 ALTER TABLE `nav_notify_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_pay_order`
--

DROP TABLE IF EXISTS `nav_pay_order`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_pay_order` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `order_no` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '商户订单号(MU+时间+随机)',
  `user_id` int(11) NOT NULL COMMENT '充值用户',
  `provider` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT 'alipay/epay',
  `channel` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '支付方式:alipay/wxpay',
  `amount` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '支付金额(元)',
  `coin` int(11) NOT NULL DEFAULT '0' COMMENT '应到账币数',
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending' COMMENT 'pending/paid/closed',
  `order_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'recharge' COMMENT '订单类型:recharge充值/vip会员升级',
  `tier_id` int(11) NOT NULL DEFAULT '0' COMMENT 'vip订单的目标等级ID',
  `trade_no` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '渠道交易号',
  `buyer` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '买家账号(脱敏)',
  `notify_raw` text COLLATE utf8mb4_unicode_ci COMMENT '异步通知原文(排查用)',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `paid_at` timestamp NULL DEFAULT NULL COMMENT '支付完成时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_order_no` (`order_no`),
  KEY `idx_user` (`user_id`),
  KEY `idx_status` (`status`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='充值订单(multiuser支付)';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_pay_order`
--

LOCK TABLES `nav_pay_order` WRITE;
/*!40000 ALTER TABLE `nav_pay_order` DISABLE KEYS */;
/*!40000 ALTER TABLE `nav_pay_order` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_points_log`
--

DROP TABLE IF EXISTS `nav_points_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_points_log` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `change_num` int(11) NOT NULL COMMENT '变动值(正增负减)',
  `balance` int(11) NOT NULL COMMENT '变动后余额',
  `type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'other' COMMENT 'register/login/checkin/consume/admin/other',
  `remark` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_type` (`type`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='积分流水';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_points_log`
--

LOCK TABLES `nav_points_log` WRITE;
/*!40000 ALTER TABLE `nav_points_log` DISABLE KEYS */;
/*!40000 ALTER TABLE `nav_points_log` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_settings`
--

DROP TABLE IF EXISTS `nav_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_settings` (
  `setting_key` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `setting_value` text COLLATE utf8mb4_unicode_ci,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_settings`
--

LOCK TABLES `nav_settings` WRITE;
/*!40000 ALTER TABLE `nav_settings` DISABLE KEYS */;
INSERT INTO `nav_settings` VALUES ('admin_email','lkba@aliyun.com','2026-09-20 01:31:23'),('api_key_5118','F66280A1AE5744549A0074A3110C2C98','2026-09-20 01:35:41'),('appcenter_origin_plugin_multiuser','官方','2026-09-20 01:31:50'),('current_theme','default','2026-09-20 01:31:23'),('debug_mode','0','2026-09-20 01:31:23'),('default_per_page','12','2026-09-20 01:31:23'),('enable_captcha','0','2026-09-20 01:31:23'),('enable_submit','1','2026-09-20 01:31:23'),('home_category_count','11','2026-09-20 01:31:23'),('home_featured_count','6','2026-09-20 01:31:23'),('home_per_category','12','2026-09-20 01:31:23'),('log_admin_api_key','1','2026-09-20 01:35:41'),('log_admin_auth','1','2026-09-20 01:35:41'),('log_admin_blacklist','1','2026-09-20 01:35:41'),('log_admin_category','1','2026-09-20 01:35:41'),('log_admin_feature','1','2026-09-20 01:35:41'),('log_admin_setting','1','2026-09-20 01:35:41'),('log_admin_site','1','2026-09-20 01:35:41'),('log_admin_wormhole','1','2026-09-20 01:35:41'),('log_api_5118','1','2026-09-20 01:35:41'),('log_api_tdk','1','2026-09-20 01:35:41'),('log_appcenter','1','2026-09-20 01:35:41'),('log_database_error','1','2026-09-20 01:35:41'),('log_global','1','2026-09-20 01:35:41'),('log_go_jump','1','2026-09-20 01:35:41'),('log_open_api','1','2026-09-20 01:35:41'),('log_plugin_error','1','2026-09-20 01:35:41'),('log_plugin_info','1','2026-09-20 01:35:41'),('log_plugin_uninstall','1','2026-09-20 01:35:41'),('log_search_fallback','1','2026-09-20 01:35:41'),('log_security_blacklist','1','2026-09-20 01:35:41'),('log_security_csrf','1','2026-09-20 01:35:41'),('log_security_ratelimit','1','2026-09-20 01:35:41'),('log_security_referer','1','2026-09-20 01:35:41'),('log_upgrade_tool','1','2026-09-20 01:35:41'),('log_wormhole_check','1','2026-09-20 01:35:41'),('log_wormhole_display','1','2026-09-20 01:35:41'),('log_wormhole_join','1','2026-09-20 01:35:41'),('log_wormhole_model','1','2026-09-20 01:35:41'),('need_review','1','2026-09-20 01:31:23'),('plugin_ad_after_content','','2026-09-20 07:31:20'),('plugin_ad_before_content','','2026-09-20 07:31:20'),('plugin_ad_enabled','1','2026-09-20 07:31:20'),('plugin_ad_sidebar_bottom','','2026-09-20 07:31:20'),('plugin_ad_sidebar_top','','2026-09-20 07:31:20'),('plugin_ad_site_list_after','','2026-09-20 07:31:20'),('plugin_ad_site_list_before','','2026-09-20 07:31:20'),('plugin_article_enable_submit','0','2026-09-20 04:58:25'),('plugin_article_enabled','1','2026-09-20 07:31:21'),('plugin_article_per_page','10','2026-09-20 04:58:25'),('plugin_article_uc_enable','1','2026-09-20 04:58:25'),('plugin_article_uc_mode','review','2026-09-20 04:58:25'),('plugin_auto-alt_enabled','1','2026-09-20 07:31:23'),('plugin_auto-link_banned_words','','2026-09-20 07:31:25'),('plugin_auto-link_default_category','0','2026-09-20 07:31:25'),('plugin_auto-link_enable','0','2026-09-20 07:31:25'),('plugin_auto-link_enabled','1','2026-09-20 07:31:25'),('plugin_auto-link_need_review','1','2026-09-20 07:31:25'),('plugin_dbtool_enabled','1','2026-09-20 07:31:26'),('plugin_lightbox_enabled','1','2026-09-20 07:31:28'),('plugin_multiuser_alipay_app_id','','2026-09-20 07:31:30'),('plugin_multiuser_alipay_gateway','https://openapi.alipay.com/gateway.do','2026-09-20 07:31:30'),('plugin_multiuser_alipay_private_key','','2026-09-20 07:31:30'),('plugin_multiuser_alipay_public_key','','2026-09-20 07:31:30'),('plugin_multiuser_aliyun_sms_ak','','2026-09-20 07:31:30'),('plugin_multiuser_aliyun_sms_sign','','2026-09-20 07:31:30'),('plugin_multiuser_aliyun_sms_sk','','2026-09-20 07:31:30'),('plugin_multiuser_aliyun_sms_tpl','','2026-09-20 07:31:30'),('plugin_multiuser_auto_widget','0','2026-09-20 07:31:30'),('plugin_multiuser_bind_submit','1','2026-09-20 07:31:30'),('plugin_multiuser_code_channel','auto','2026-09-20 07:31:30'),('plugin_multiuser_enable_register','1','2026-09-20 07:31:30'),('plugin_multiuser_enabled','1','2026-09-20 07:31:30'),('plugin_multiuser_epay_api','','2026-09-20 07:31:30'),('plugin_multiuser_epay_key','','2026-09-20 07:31:30'),('plugin_multiuser_epay_pid','','2026-09-20 07:31:30'),('plugin_multiuser_fail_lock','5','2026-09-20 07:31:30'),('plugin_multiuser_login_limit','10','2026-09-20 07:31:30'),('plugin_multiuser_mod_checkin','1','2026-09-20 07:31:30'),('plugin_multiuser_mod_favorite','1','2026-09-20 07:31:30'),('plugin_multiuser_mod_level','1','2026-09-20 07:31:30'),('plugin_multiuser_mod_pay','1','2026-09-20 07:31:30'),('plugin_multiuser_mod_points','1','2026-09-20 07:31:30'),('plugin_multiuser_mod_profile_ext','1','2026-09-20 07:31:30'),('plugin_multiuser_mod_realname','1','2026-09-20 07:31:30'),('plugin_multiuser_mod_site_manage','1','2026-09-20 07:31:30'),('plugin_multiuser_mod_sms','1','2026-09-20 07:31:30'),('plugin_multiuser_mod_social','1','2026-09-20 07:31:30'),('plugin_multiuser_mod_verify','1','2026-09-20 07:31:30'),('plugin_multiuser_mod_vip','1','2026-09-20 07:31:30'),('plugin_multiuser_mod_wallet','1','2026-09-20 07:31:30'),('plugin_multiuser_pay_custom','1','2026-09-20 07:31:30'),('plugin_multiuser_pay_demo','1','2026-09-20 07:31:30'),('plugin_multiuser_pay_max','1000','2026-09-20 07:31:30'),('plugin_multiuser_pay_min','1','2026-09-20 07:31:30'),('plugin_multiuser_pay_packages','10,50,100,500','2026-09-20 07:31:30'),('plugin_multiuser_pay_provider','none','2026-09-20 07:31:30'),('plugin_multiuser_pay_rate','10','2026-09-20 07:31:30'),('plugin_multiuser_points_checkin','5','2026-09-20 07:31:30'),('plugin_multiuser_points_login','2','2026-09-20 07:31:30'),('plugin_multiuser_points_register','20','2026-09-20 07:31:30'),('plugin_multiuser_realname_api_url','https://idcard.market.alicloudapi.com/idCard','2026-09-20 07:31:30'),('plugin_multiuser_realname_appcode','','2026-09-20 07:31:30'),('plugin_multiuser_realname_provider','manual','2026-09-20 07:31:30'),('plugin_multiuser_register_limit','5','2026-09-20 07:31:30'),('plugin_multiuser_require_email','0','2026-09-20 07:31:30'),('plugin_multiuser_sms_provider','none','2026-09-20 07:31:30'),('plugin_multiuser_tbl_ready_level','1','2026-09-20 07:31:48'),('plugin_multiuser_tbl_ready_vip','1','2026-09-20 07:31:48'),('plugin_multiuser_tencent_secret_id','','2026-09-20 07:31:30'),('plugin_multiuser_tencent_secret_key','','2026-09-20 07:31:30'),('plugin_multiuser_tencent_sms_appid','','2026-09-20 07:31:30'),('plugin_multiuser_tencent_sms_region','ap-guangzhou','2026-09-20 07:31:30'),('plugin_multiuser_tencent_sms_sign','','2026-09-20 07:31:30'),('plugin_multiuser_tencent_sms_tpl','','2026-09-20 07:31:30'),('plugin_multiuser_user_delete_site','1','2026-09-20 07:31:30'),('plugin_multiuser_vip_cap_article_submit','0','2026-09-20 07:31:30'),('plugin_multiuser_vip_cap_site_claim','0','2026-09-20 07:31:30'),('plugin_multiuser_vip_cap_site_submit','0','2026-09-20 07:31:30'),('plugin_multiuser_vip_claim_coin','0','2026-09-20 07:31:30'),('plugin_multiuser_widget_pos','tr','2026-09-20 07:31:30'),('plugin_notify_approved_content','','2026-09-20 07:31:32'),('plugin_notify_approved_subject','','2026-09-20 07:31:32'),('plugin_notify_enabled','1','2026-09-20 07:31:32'),('plugin_notify_from_email','','2026-09-20 07:31:32'),('plugin_notify_from_name','懒人导航','2026-09-20 07:31:32'),('plugin_notify_on_approve','1','2026-09-20 07:31:32'),('plugin_notify_on_feedback','1','2026-09-20 07:31:32'),('plugin_notify_on_reject','1','2026-09-20 07:31:32'),('plugin_notify_on_submit','1','2026-09-20 07:31:32'),('plugin_notify_recipient','','2026-09-20 07:31:32'),('plugin_notify_rejected_content','','2026-09-20 07:31:32'),('plugin_notify_rejected_subject','','2026-09-20 07:31:32'),('plugin_notify_smtp_host','','2026-09-20 07:31:32'),('plugin_notify_smtp_pass','','2026-09-20 07:31:32'),('plugin_notify_smtp_port','465','2026-09-20 07:31:32'),('plugin_notify_smtp_secure','ssl','2026-09-20 07:31:32'),('plugin_notify_smtp_user','','2026-09-20 07:31:32'),('plugin_vditor_cdn','/plugins/vditor/assets','2026-09-20 07:31:34'),('plugin_vditor_enabled','1','2026-09-20 07:31:34'),('plugin_vditor_height','500','2026-09-20 07:31:34'),('plugin_vditor_mode','wysiwyg','2026-09-20 07:31:34'),('plugin_vditor_placeholder','开始你的创作...','2026-09-20 07:31:34'),('plugin_vditor_toolbar_custom','','2026-09-20 07:31:34'),('plugin_wormhole_enable','1','2026-09-20 01:32:22'),('plugin_wormhole_enabled','1','2026-09-20 07:31:37'),('plugin_wormhole_fallback_category','1','2026-09-20 01:32:22'),('plugin_wormhole_need_review','0','2026-09-20 01:32:22'),('plugin_wormhole_rate_limit','1','2026-09-20 01:32:22'),('rewrite_mode','dynamic','2026-09-20 05:19:12'),('seo_description','','2026-09-20 01:31:23'),('seo_keywords','','2026-09-20 01:31:23'),('seo_title','','2026-09-20 01:31:23'),('session_timeout','3600','2026-09-20 01:31:23'),('show_weight','1','2026-09-20 01:31:23'),('site_footer','','2026-09-20 01:31:23'),('site_logo','','2026-09-20 01:31:23'),('site_name','111','2026-09-20 07:31:08'),('site_slogan','','2026-09-20 01:31:23'),('site_url','http://localhost','2026-09-20 01:35:41'),('submit_category_ids','','2026-09-20 02:15:01'),('submit_default_category','0','2026-09-20 02:15:01'),('submit_rate_limit','5','2026-09-20 07:21:11'),('submit_require_category','1','2026-09-20 02:09:18'),('submit_rules','','2026-09-20 02:15:01'),('submit_tdk_rate_limit','10','2026-09-20 02:15:01');
/*!40000 ALTER TABLE `nav_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_site_claim`
--

DROP TABLE IF EXISTS `nav_site_claim`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_site_claim` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL COMMENT '认领发起人',
  `site_id` int(11) NOT NULL COMMENT '被认领站点',
  `verify_type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'manual' COMMENT 'file/meta/dns/manual',
  `verify_code` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '站点所有权验证码',
  `reason` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '认领说明',
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending' COMMENT 'pending/approved/rejected',
  `reviewer` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '审核管理员',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_site` (`site_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='站点认领/站长认证';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_site_claim`
--

LOCK TABLES `nav_site_claim` WRITE;
/*!40000 ALTER TABLE `nav_site_claim` DISABLE KEYS */;
/*!40000 ALTER TABLE `nav_site_claim` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_site_daily_stats`
--

DROP TABLE IF EXISTS `nav_site_daily_stats`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_site_daily_stats` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `site_id` int(11) NOT NULL COMMENT '站点ID',
  `stat_date` date NOT NULL COMMENT '统计日期',
  `views` int(11) DEFAULT '0' COMMENT '当天浏览量',
  `clicks` int(11) DEFAULT '0' COMMENT '当天点击量',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_site_date` (`site_id`,`stat_date`),
  KEY `idx_site_id` (`site_id`),
  KEY `idx_stat_date` (`stat_date`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='站点日统计表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_site_daily_stats`
--

LOCK TABLES `nav_site_daily_stats` WRITE;
/*!40000 ALTER TABLE `nav_site_daily_stats` DISABLE KEYS */;
INSERT INTO `nav_site_daily_stats` VALUES (1,1,'2026-09-20',1,0,'2026-09-20 07:55:43','2026-09-20 07:55:43');
/*!40000 ALTER TABLE `nav_site_daily_stats` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_site_features`
--

DROP TABLE IF EXISTS `nav_site_features`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_site_features` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `site_id` int(11) NOT NULL COMMENT '站点ID',
  `category_id` int(11) NOT NULL COMMENT '分类ID',
  `feature_order` int(11) DEFAULT '0' COMMENT '推荐排序',
  `is_excluded` tinyint(4) DEFAULT '0' COMMENT '是否排除',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_site_cat` (`site_id`,`category_id`),
  KEY `idx_category` (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_site_features`
--

LOCK TABLES `nav_site_features` WRITE;
/*!40000 ALTER TABLE `nav_site_features` DISABLE KEYS */;
/*!40000 ALTER TABLE `nav_site_features` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_site_feedback`
--

DROP TABLE IF EXISTS `nav_site_feedback`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_site_feedback` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `site_id` int(11) NOT NULL COMMENT '站点ID',
  `type` enum('url_change','broken','error','other') COLLATE utf8mb4_unicode_ci DEFAULT 'other' COMMENT '反馈类型',
  `content` text COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '反馈内容',
  `email` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT '提交者邮箱',
  `ip` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT '提交者IP',
  `status` enum('pending','resolved','ignored') COLLATE utf8mb4_unicode_ci DEFAULT 'pending' COMMENT '处理状态',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_site` (`site_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_site_feedback`
--

LOCK TABLES `nav_site_feedback` WRITE;
/*!40000 ALTER TABLE `nav_site_feedback` DISABLE KEYS */;
INSERT INTO `nav_site_feedback` VALUES (5,1,'url_change','测试','lkba@aliyun.com','127.0.0.1','pending','2026-09-20 07:55:55');
/*!40000 ALTER TABLE `nav_site_feedback` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_site_ratings`
--

DROP TABLE IF EXISTS `nav_site_ratings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_site_ratings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `site_id` int(11) NOT NULL COMMENT '站点ID',
  `rating` tinyint(4) NOT NULL COMMENT '评分1-5',
  `ip` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT '评分者IP',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_site_ip` (`site_id`,`ip`),
  KEY `idx_site` (`site_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_site_ratings`
--

LOCK TABLES `nav_site_ratings` WRITE;
/*!40000 ALTER TABLE `nav_site_ratings` DISABLE KEYS */;
/*!40000 ALTER TABLE `nav_site_ratings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_sites`
--

DROP TABLE IF EXISTS `nav_sites`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_sites` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '站点名称(主标题)',
  `subtitle` varchar(200) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '副标题',
  `url` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '站点网址',
  `category_id` int(11) NOT NULL COMMENT '所属分类ID',
  `description` text COLLATE utf8mb4_unicode_ci COMMENT '站点描述',
  `br_pc` int(11) DEFAULT '0' COMMENT '百度PC权重',
  `br_mobile` int(11) DEFAULT '0' COMMENT '百度移动权重',
  `br_360` int(11) DEFAULT '0' COMMENT '360权重',
  `br_shenma` int(11) DEFAULT '0' COMMENT '神马权重',
  `tags` json DEFAULT NULL COMMENT '标签数组',
  `is_featured` tinyint(4) DEFAULT '0' COMMENT '是否推荐',
  `sort_order` int(11) DEFAULT '0' COMMENT '排序权重',
  `views` int(11) DEFAULT '0' COMMENT '浏览量',
  `clicks` int(11) DEFAULT '0' COMMENT '点击量（兼容旧统计）',
  `clicks_in` int(11) DEFAULT '0' COMMENT '点入统计（排行榜用）',
  `clicks_out` int(11) DEFAULT '0' COMMENT '点出统计（排行榜用）',
  `status` enum('published','pending','rejected','offline') COLLATE utf8mb4_unicode_ci DEFAULT 'pending' COMMENT '状态',
  `submit_ip` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT '提交者IP',
  `submit_email` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '提交者邮箱（审核结果通知用）',
  `wormhole_status` enum('none','manual','auto','pending','broken') COLLATE utf8mb4_unicode_ci DEFAULT 'none' COMMENT '虫洞联盟状态',
  `wormhole_joined_at` timestamp NULL DEFAULT NULL COMMENT '加入联盟时间',
  `wormhole_last_check` timestamp NULL DEFAULT NULL COMMENT '上次检测时间',
  `wormhole_check_fail` int(11) DEFAULT '0' COMMENT '连续检测失败次数',
  `wormhole_source_domain` varchar(200) COLLATE utf8mb4_unicode_ci DEFAULT '' COMMENT '检测来源域名',
  `wormhole_quality_score` decimal(5,2) DEFAULT '0.00' COMMENT '虫洞质量评分(0-100)',
  `wormhole_click_in` int(11) DEFAULT '0' COMMENT '虫洞点入次数(回流)',
  `wormhole_click_out` int(11) DEFAULT '0' COMMENT '虫洞点出次数(送出)',
  `wormhole_last_content_update` timestamp NULL DEFAULT NULL COMMENT '站点内容上次更新时间',
  `wormhole_quality_updated_at` timestamp NULL DEFAULT NULL COMMENT '质量评分上次更新时间',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `mu_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '归属前台用户ID(0=无主)',
  PRIMARY KEY (`id`),
  KEY `idx_category` (`category_id`),
  KEY `idx_status` (`status`),
  KEY `idx_featured` (`is_featured`),
  KEY `idx_views` (`views`),
  KEY `idx_created` (`created_at`),
  KEY `idx_mu_user_id` (`mu_user_id`),
  KEY `idx_wormhole_status` (`wormhole_status`),
  KEY `idx_wormhole_quality` (`wormhole_quality_score`)
) ENGINE=InnoDB AUTO_INCREMENT=88891 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_sites`
--

LOCK TABLES `nav_sites` WRITE;
/*!40000 ALTER TABLE `nav_sites` DISABLE KEYS */;
INSERT INTO `nav_sites` VALUES (1,'逸坤网络','国内优秀的中文互联网联盟官网及年轻人都喜欢玩的互联网社区','https://www.ikunwl.com',1,'逸坤网络(www.ikunwl.com)是一款国内优秀的中文互联网联盟平台及年轻人都喜欢玩的互联网社区，提供虫洞传送、万站同盟、流量互传、娱乐活动、休闲游戏、IT互联网教程分享等网站收录服务。',0,0,0,0,'[\"逸坤导航\", \"逸坤社区\", \"逸坤网络\"]',0,0,1,0,1,0,'published','127.0.0.1','','none',NULL,NULL,0,'',0.00,0,0,NULL,NULL,'2026-09-20 07:17:20','2026-09-20 07:55:43',0),(88890,'虫洞联盟','国内优秀的中文互联网导航联盟官网','https://site.ikunwl.com',1,'虫洞联盟(bbs.ikunwl.com)是一款国内优秀的中文互联网导航联盟平台，提供虫洞传送、万站同盟、流量互传、网站收录等服务。',0,0,0,0,'[\"ikun导航\", \"网站收录\", \"虫洞联盟\", \"虫洞官网\"]',0,0,0,0,0,0,'pending','127.0.0.1','lkba@aliyun.com','none',NULL,NULL,0,'',0.00,0,0,NULL,NULL,'2026-09-20 07:30:35','2026-09-20 07:30:35',0);
/*!40000 ALTER TABLE `nav_sites` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_user_meta`
--

DROP TABLE IF EXISTS `nav_user_meta`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_user_meta` (
  `umeta_id` bigint(20) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `meta_key` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `meta_value` longtext COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`umeta_id`),
  UNIQUE KEY `uk_user_key` (`user_id`,`meta_key`),
  KEY `idx_user` (`user_id`),
  KEY `idx_key` (`meta_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='用户扩展键值表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_user_meta`
--

LOCK TABLES `nav_user_meta` WRITE;
/*!40000 ALTER TABLE `nav_user_meta` DISABLE KEYS */;
/*!40000 ALTER TABLE `nav_user_meta` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_users`
--

DROP TABLE IF EXISTS `nav_users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_users` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT '前台用户ID',
  `username` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '登录用户名',
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '密码哈希(bcrypt)',
  `email` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '邮箱',
  `nickname` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '昵称',
  `avatar` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '头像URL(空则用昵称首字母)',
  `gender` tinyint(4) NOT NULL DEFAULT '0' COMMENT '性别:0未知,1男,2女',
  `bio` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '个人简介',
  `status` tinyint(4) NOT NULL DEFAULT '1' COMMENT '状态:1正常,0禁用',
  `points` int(11) NOT NULL DEFAULT '0' COMMENT '积分余额',
  `coin` int(11) NOT NULL DEFAULT '0' COMMENT '虚拟币余额',
  `level` int(11) NOT NULL DEFAULT '1' COMMENT '旧成长等级(已废弃,仅保留历史数据)',
  `vip_tier_id` int(11) NOT NULL DEFAULT '0' COMMENT '会员身份(vip_tier.id,0=最低等级)',
  `email_verified` tinyint(4) NOT NULL DEFAULT '0' COMMENT '邮箱已验证:0否1是',
  `phone` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '手机号',
  `phone_verified` tinyint(4) NOT NULL DEFAULT '0' COMMENT '手机已验证:0否1是',
  `realname_status` tinyint(4) NOT NULL DEFAULT '0' COMMENT '实名:0未认证,1待审核,2已认证,3驳回',
  `realname_name` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '真实姓名(认证)',
  `realname_idno` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '证件号(认证)',
  `register_ip` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '注册IP',
  `last_login_at` timestamp NULL DEFAULT NULL COMMENT '最近登录时间',
  `last_login_ip` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '最近登录IP',
  `login_fail` int(11) NOT NULL DEFAULT '0' COMMENT '连续登录失败次数',
  `locked_until` timestamp NULL DEFAULT NULL COMMENT '锁定截止时间',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '注册时间',
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_username` (`username`),
  KEY `idx_email` (`email`),
  KEY `idx_status` (`status`),
  KEY `idx_points` (`points`),
  KEY `idx_level` (`level`),
  KEY `idx_vip_tier` (`vip_tier_id`),
  KEY `idx_realname` (`realname_status`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='前台用户表(multiuser基座)';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_users`
--

LOCK TABLES `nav_users` WRITE;
/*!40000 ALTER TABLE `nav_users` DISABLE KEYS */;
/*!40000 ALTER TABLE `nav_users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_verify_code`
--

DROP TABLE IF EXISTS `nav_verify_code`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_verify_code` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `target` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '邮箱或手机号',
  `scene` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT 'bind_email/bind_phone/reset',
  `code` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expire_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_target` (`target`,`scene`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='邮箱/短信验证码';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_verify_code`
--

LOCK TABLES `nav_verify_code` WRITE;
/*!40000 ALTER TABLE `nav_verify_code` DISABLE KEYS */;
/*!40000 ALTER TABLE `nav_verify_code` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `nav_vip_tier`
--

DROP TABLE IF EXISTS `nav_vip_tier`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `nav_vip_tier` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT '等级名称',
  `price_coin` int(11) NOT NULL DEFAULT '0' COMMENT '虚拟币价(0=不可用币购买)',
  `price_cny` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '人民币价(0=不可直购)',
  `color` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '徽章色(HEX,空=默认灰)',
  `perks` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT '权益说明(每行一条)',
  `sort_order` int(11) NOT NULL DEFAULT '0' COMMENT '排序(小=低等级,层级按此比较)',
  `enabled` tinyint(4) NOT NULL DEFAULT '1' COMMENT '1启用0停用',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sort` (`sort_order`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='会员等级';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `nav_vip_tier`
--

LOCK TABLES `nav_vip_tier` WRITE;
/*!40000 ALTER TABLE `nav_vip_tier` DISABLE KEYS */;
INSERT INTO `nav_vip_tier` VALUES (1,'普通用户',0,0.00,'#94a3b8','注册即为普通用户\n基础功能全部可用',0,1,'2026-09-20 07:31:48'),(2,'黄金会员',500,0.00,'#f59e0b','享受普通用户全部权益\n更多站点提交配额',1,1,'2026-09-20 07:31:48'),(3,'钻石会员',2000,0.00,'#3b82f6','享受黄金会员全部权益\n优先审核',2,1,'2026-09-20 07:31:48'),(4,'至尊会员',5000,0.00,'#a855f7','享受钻石会员全部权益\n专属标识与客服',3,1,'2026-09-20 07:31:48');
/*!40000 ALTER TABLE `nav_vip_tier` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping routines for database 'ceshi123'
--
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-09-20 15:57:05
