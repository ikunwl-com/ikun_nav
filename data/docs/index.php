<?php
/**
 * 懒人导航 - 使用与开发文档
 * 单页技术文档，覆盖用户使用、主题开发、插件开发三大方向
 */
$docBase = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/';
?><!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>懒人导航 - 使用与开发文档</title>
  <link rel="stylesheet" href="<?= $docBase ?>css/doc.css">
</head>
<body>

<div class="doc-overlay"></div>
<button class="mobile-toggle">
  <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="3" y1="12" x2="21" y2="12"></line><line x1="3" y1="6" x2="21" y2="6"></line><line x1="3" y1="18" x2="21" y2="18"></line></svg>
</button>

<aside class="doc-sidebar">
  <div class="sidebar-header">
    <div class="sidebar-title">
      <span class="logo-icon">懒</span>
      <span>懒人导航</span>
    </div>
    <div class="sidebar-subtitle">使用与开发文档 v2.0</div>
  </div>
  <ul class="nav-menu">
    <li class="nav-item"><a href="#ch1" class="nav-link active">第一章 快速入门</a></li>
    <li class="nav-item"><a href="#ch1-1" class="nav-link sub">1.1 系统要求</a></li>
    <li class="nav-item"><a href="#ch1-2" class="nav-link sub">1.2 安装部署</a></li>
    <li class="nav-item"><a href="#ch1-3" class="nav-link sub">1.3 后台使用</a></li>
    <li class="nav-item"><a href="#ch1-4" class="nav-link sub">1.4 插件管理</a></li>
    <li class="nav-item"><a href="#ch1-5" class="nav-link sub">1.5 主题切换</a></li>
    <li class="nav-divider"></li>
    <li class="nav-item"><a href="#ch2" class="nav-link">第二章 系统概述</a></li>
    <li class="nav-item"><a href="#ch2-1" class="nav-link sub">2.1 目录结构</a></li>
    <li class="nav-item"><a href="#ch2-2" class="nav-link sub">2.2 核心类一览</a></li>
    <li class="nav-item"><a href="#ch2-3" class="nav-link sub">2.3 数据库表概览</a></li>
    <li class="nav-item"><a href="#ch2-4" class="nav-link sub">2.4 辅助函数速查</a></li>
    <li class="nav-divider"></li>
    <li class="nav-item"><a href="#ch3" class="nav-link">第三章 主题开发</a></li>
    <li class="nav-item"><a href="#ch3-1" class="nav-link sub">3.1 主题目录结构</a></li>
    <li class="nav-item"><a href="#ch3-2" class="nav-link sub">3.2 theme.json</a></li>
    <li class="nav-item"><a href="#ch3-3" class="nav-link sub">3.3 模板文件与变量</a></li>
    <li class="nav-item"><a href="#ch3-4" class="nav-link sub">3.4 Theme 类方法</a></li>
    <li class="nav-item"><a href="#ch3-5" class="nav-link sub">3.5 钩子列表</a></li>
    <li class="nav-item"><a href="#ch3-6" class="nav-link sub">3.6 URL 生成与资源引用</a></li>
    <li class="nav-item"><a href="#ch3-7" class="nav-link sub">3.7 实战案例：创建主题</a></li>
    <li class="nav-item"><a href="#ch3-8" class="nav-link sub">3.8 主题自带后台设置（配置项）</a></li>
    <li class="nav-divider"></li>
    <li class="nav-item"><a href="#ch4" class="nav-link">第四章 插件开发</a></li>
    <li class="nav-item"><a href="#ch4-1" class="nav-link sub">4.1 插件目录结构</a></li>
    <li class="nav-item"><a href="#ch4-2" class="nav-link sub">4.2 plugin.json</a></li>
    <li class="nav-item"><a href="#ch4-3" class="nav-link sub">4.3 schema.php 机制</a></li>
    <li class="nav-item"><a href="#ch4-4" class="nav-link sub">4.4 include.php 与钩子</a></li>
    <li class="nav-item"><a href="#ch4-5" class="nav-link sub">4.5 后台设置与保存（admin.php 一体化）</a></li>
    <li class="nav-item"><a href="#ch4-6" class="nav-link sub">4.6 Plugin 类 API</a></li>
    <li class="nav-item"><a href="#ch4-7" class="nav-link sub">4.7 共享表与卸载</a></li>
    <li class="nav-item"><a href="#ch4-8" class="nav-link sub">4.8 实战案例：每日一言</a></li>
    <li class="nav-item"><a href="#ch4-9" class="nav-link sub">4.9 插件自定义路由（伪静态）</a></li>
    <li class="nav-item"><a href="#ch4-10" class="nav-link sub">4.10 插件模板、样式与 API 契约</a></li>
    <li class="nav-divider"></li>
    <li class="nav-item"><a href="#ch5" class="nav-link">第五章 核心自带功能</a></li>
    <li class="nav-item"><a href="#ch5-1" class="nav-link sub">5.1 核心功能速查</a></li>
    <li class="nav-item"><a href="#ch5-2" class="nav-link sub">5.2 伪静态设置</a></li>
    <li class="nav-item"><a href="#ch5-3" class="nav-link sub">5.3 提交网站收录</a></li>
    <li class="nav-item"><a href="#ch5-4" class="nav-link sub">5.4 站点地图</a></li>
    <li class="nav-item"><a href="#ch5-5" class="nav-link sub">5.5 友情链接</a></li>
    <li class="nav-item"><a href="#ch5-6" class="nav-link sub">5.6 模块系统</a></li>
    <li class="nav-divider"></li>
    <li class="nav-item"><a href="#ch6" class="nav-link">第六章 内置插件</a></li>
    <li class="nav-item"><a href="#ch6-1" class="nav-link sub">6.1 插件一览</a></li>
    <li class="nav-item"><a href="#ch6-2" class="nav-link sub">6.2 广告管理</a></li>
    <li class="nav-item"><a href="#ch6-3" class="nav-link sub">6.3 文章发布</a></li>
    <li class="nav-item"><a href="#ch6-4" class="nav-link sub">6.4 文章编辑器</a></li>
    <li class="nav-item"><a href="#ch6-5" class="nav-link sub">6.5 虫洞联盟</a></li>
    <li class="nav-item"><a href="#ch6-6" class="nav-link sub">6.6 友链自动收录</a></li>
    <li class="nav-item"><a href="#ch6-7" class="nav-link sub">6.7 图片灯箱</a></li>
    <li class="nav-item"><a href="#ch6-8" class="nav-link sub">6.8 图片ALT</a></li>
    <li class="nav-item"><a href="#ch6-9" class="nav-link sub">6.9 邮箱通知</a></li>
    <li class="nav-item"><a href="#ch6-10" class="nav-link sub">6.10 数据库备份</a></li>
    <li class="nav-item"><a href="#ch6-11" class="nav-link sub">6.11 多用户 / 用户中心</a></li>
    <li class="nav-divider"></li>
    <li class="nav-item"><a href="#ch7" class="nav-link">第七章 参考文档</a></li>
    <li class="nav-item"><a href="#ch7-1" class="nav-link sub">7.1 API 接口</a></li>
    <li class="nav-item"><a href="#ch7-2" class="nav-link sub">7.2 日志系统</a></li>
    <li class="nav-item"><a href="#ch7-3" class="nav-link sub">7.3 伪静态配置</a></li>
    <li class="nav-item"><a href="#ch7-4" class="nav-link sub">7.4 安全规范</a></li>
    <li class="nav-item"><a href="#ch7-5" class="nav-link sub">7.5 应用中心</a></li>
    <li class="nav-item"><a href="#ch7-6" class="nav-link sub">7.6 开发者文档索引（md）</a></li>
  </ul>
</aside>
<main class="doc-main">
  <div class="doc-content">

    <!-- ===== 前言 ===== -->
    <section id="intro" class="doc-section">
      <h1>懒人导航 - 使用与开发文档</h1>
      <p>懒人导航基于原生 PHP + MySQL 构建，不依赖任何第三方框架。本文档面向三类读者：</p>
      <table>
        <thead><tr><th>角色</th><th>关注章节</th><th>目标</th></tr></thead>
        <tbody>
          <tr><td>普通用户 / 站长</td><td>第一章、第五章</td><td>安装部署、日常运营、按需启用插件</td></tr>
          <tr><td>主题开发者</td><td>第二章、第三章、7.5</td><td>自定义页面布局和视觉风格；向应用中心发布主题</td></tr>
          <tr><td>插件开发者</td><td>第二章、第四章、7.5</td><td>扩展功能、注册钩子、管理数据库；向应用中心发布扩展</td></tr>
        </tbody>
      </table>
      <div class="tip">
        <div class="tip-title">核心设计理念</div>
        <p>懒人导航采用<strong>按需加载</strong>架构：初始安装只创建核心表（sites、categories、settings 等 9 张），所有插件默认关闭。插件启用时才自动创建其所需的表、字段和配置——做到真正的插件单独安装、按需启用。</p>
      </div>
    </section>

    <!-- ===== 第一章 快速入门 ===== -->
    <section id="ch1" class="doc-section">
      <h1>第一章 快速入门 <button class="share-anchor" data-anchor="ch1" title="复制章节链接">🔗</button></h1>

      <section id="ch1-1" class="doc-section">
        <h2>1.1 系统要求</h2>
        <table>
          <thead><tr><th>组件</th><th>最低版本</th><th>推荐版本</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td>PHP</td><td>7.4</td><td>8.0+</td><td>PDO、GD、cURL、mbstring、JSON、OpenSSL、Session</td></tr>
            <tr><td>MySQL</td><td>5.7</td><td>8.0</td><td>utf8mb4 字符集</td></tr>
            <tr><td>Web 服务器</td><td>Nginx / Apache</td><td>Nginx</td><td>需支持伪静态</td></tr>
          </tbody>
        </table>
        <p>PHP 扩展要求：PDO_MYSQL（必需）、GD（必需）、cURL（必需）、mbstring（必需）、JSON（必需）、OpenSSL（必需）、Session（必需）、fileinfo（推荐）。</p>
        <p>可通过 <code>php -m</code> 命令查看已安装的扩展列表。</p>
      </section>

      <section id="ch1-2" class="doc-section">
        <h2>1.2 安装部署</h2>
        <h3>1.2.1 上传文件</h3>
        <ol>
          <li>将程序压缩包解压，上传到 Web 服务器根目录或子目录</li>
          <li>确保以下目录可写：<code>data/logs/</code>、<code>data/backups/</code>、<code>config.php</code>（在线更新、备份与日志功能需要）</li>
          <li>将 <code>config.php</code> 设置为可写（安装程序会自动写入数据库配置）</li>
        </ol>

        <h3>1.2.2 运行安装向导</h3>
        <ol>
          <li>浏览器访问 <code>http://你的域名/install/</code></li>
          <li>按提示填写数据库主机、库名、用户名、密码、表前缀</li>
          <li>设置管理员账号和密码</li>
          <li>点击安装，系统自动创建核心表、写入默认配置、生成 <code>config.php</code></li>
          <li>安装完成后删除 <code>install/</code> 目录或重命名</li>
        </ol>

        <h3>1.2.3 伪静态配置（可选，推荐）</h3>
        <p>系统支持三种 URL 模式，默认 <code>dynamic</code>（动态模式，无需任何服务器配置即可运行）。需要伪静态时：</p>
        <ol>
          <li>进入后台「基础设置 → 伪静态设置」标签页</li>
          <li>选择 <code>rewrite</code> 或 <code>index</code> 模式，可自定义各页面 URL 格式</li>
          <li>复制自动生成的服务器规则到 <code>.htaccess</code>（Apache）或 Nginx 配置文件中</li>
        </ol>
        <table>
          <thead><tr><th>模式</th><th>示例 URL</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td>dynamic</td><td><code>/index.php?route=category&amp;slug=tech</code></td><td>动态模式，无需服务器配置</td></tr>
            <tr><td>rewrite</td><td><code>/category/tech/</code></td><td>伪静态模式，需配置服务器规则</td></tr>
            <tr><td>index</td><td><code>/index.php/category/tech/</code></td><td>URL 中带 index.php 的兼容模式</td></tr>
          </tbody>
        </table>
      </section>

      <section id="ch1-3" class="doc-section">
        <h2>1.3 后台使用</h2>
        <p>安装完成后访问 <code>http://你的域名/admin/</code> 登录后台。</p>
        <table>
          <thead><tr><th>菜单</th><th>功能说明</th></tr></thead>
          <tbody>
            <tr><td>仪表盘</td><td>站点概况、登录日志提示、统计数据概览</td></tr>
            <tr><td>站点管理</td><td>站点增删改查、审核发布、批量操作</td></tr>
            <tr><td>分类管理</td><td>分类增删改、排序、SEO 字段设置</td></tr>
            <tr><td>推荐管理</td><td>设置全局推荐和分类推荐位</td></tr>
            <tr><td>提交审核</td><td>审核前台提交和自动收录的站点，通过/拒绝操作会触发邮箱通知钩子</td></tr>
            <tr><td>反馈管理</td><td>查看前台用户提交的问题反馈（网址变更 / 打不开 / 内容错误等），可按状态、类型、站点筛选；支持标记已处理 / 已忽略、删除与批量处理，点开看完整内容与「该站点的历史反馈」</td></tr>
            <tr><td>数据统计</td><td>站点浏览、点击、评分等数据统计</td></tr>
            <tr><td>基础设置</td><td>基础信息（站点信息、SEO、<strong>日志设置</strong>）、修改密码；Tab 导航行内并排显示启用插件的直达链接（内置插件的设置与管理在其插件管理页，见第四章）</td></tr>
            <tr><td>主题管理</td><td>查看可用主题、一键切换当前主题</td></tr>
            <tr><td>插件管理</td><td>启动/停用/卸载插件，查看插件钩子与数据库影响</td></tr>
            <tr><td>API 密钥</td><td>开放 API（open/*）的 API Key 管理与调用频率限制</td></tr>
            <tr><td>程序更新</td><td>检查并在线更新程序（侧边栏底部）</td></tr>
          </tbody>
        </table>
        <div class="tip">
          <div class="tip-title">基础设置中的面板</div>
          <p>基础设置页采用 Tab 面板设计：「基础信息」（站点信息、SEO、日志设置）、「收录设置」、「伪静态设置」、「网站地图」、「黑名单」与「修改密码」固定显示；内置插件的设置不在本页，而在各自的插件管理页（插件管理 →「管理」按钮）。启用相关插件后，其直达链接（广告/邮箱通知等）会与设置 Tab <strong>并排出现在导航行</strong>，样式一致，指向各自的插件管理页。主题切换在「主题管理」页面完成，「模块管理」为独立页面。</p>
        </div>
      </section>

      <section id="ch1-4" class="doc-section">
        <h2>1.4 插件管理</h2>
        <p>后台「插件管理」页面（<code>/admin/plugins.php</code>）展示所有已扫描到的插件（内置 10 个，全部默认关闭，安装时写入 <code>plugin_{name}_enabled=0</code>），列表显示插件名称、描述、版本、状态、声明钩子与数据库影响。插件之间依赖极低，可按任意顺序启动。每个插件有行级操作按钮：</p>
        <table>
          <thead><tr><th>操作</th><th>效果</th></tr></thead>
          <tbody>
            <tr><td><strong>启动</strong></td><td>自动执行 <code>Plugin::ensureSchema()</code>：创建 schema.php 声明的表、向已有表添加字段、写入默认配置；之后该插件的 <code>include.php</code> 才会被加载并注册钩子</td></tr>
            <tr><td><strong>停用</strong></td><td>仅修改启用状态（<code>plugin_{name}_enabled=0</code>）为关闭，<strong>保留</strong>所有数据库表和配置数据。再次启动时无需重新安装</td></tr>
            <tr><td><strong>卸载</strong></td><td>停用 + 删除插件自建表 + 删除插件向已有表添加的字段 + 清除插件配置（<code>plugin_{name}_*</code>）。共享表智能判断：仅当所有声明该表的插件都卸载时才删表。<strong style="color:#dc2626">同时删除插件目录（含全部文件）</strong>，全部不可恢复；只想临时关闭请用「停用」</td></tr>
          </tbody>
        </table>
        <p>插件启用后，若其目录下存在 <code>admin.php</code>，插件管理页会显示「管理」按钮（跳转 <code>/admin/plugin.php?p=插件名</code>）——这是内置插件的统一入口，设置与管理都在该页内完成。插件文件结构、钩子与后台入口规则见第四章。</p>
        <p>列表中的数据库信息格式如 <code>articles · settings(2配置)</code>，表示该插件创建了 articles 表并声明写入 2 条配置；向已有表添加字段时显示为 <code>sites(5字段)</code>。</p>
      </section>

      <section id="ch1-5" class="doc-section">
        <h2>1.5 主题切换</h2>
        <ol>
          <li>进入后台「主题管理」</li>
          <li>在可用主题列表中点击「启用」选择要使用的主题</li>
          <li>保存后前台立即生效</li>
        </ol>
        <p>主题文件放在 <code>templates/{主题名}/</code> 目录下。系统通过 <code>Theme::scan()</code> 扫描所有含 <code>index.php</code> 的子目录并读取其 <code>theme.json</code> 展示在后台主题列表中。切换结果写入 <code>current_theme</code> 配置。</p>
      </section>

    </section>

    <!-- ===== 第二章 系统概述 ===== -->
    <section id="ch2" class="doc-section">
      <h1>第二章 系统概述 <button class="share-anchor" data-anchor="ch2" title="复制章节链接">🔗</button></h1>

      <section id="ch2-1" class="doc-section">
        <h2>2.1 目录结构</h2>
        <div class="file-tree">
          <span class="dir">.</span><br>
          &nbsp;&nbsp;<span class="file">index.php</span> <span class="comment">前台统一入口（路由分发由 core/Route.php 完成）</span><br>
          &nbsp;&nbsp;<span class="file">go.php</span> <span class="comment">跳转中间页（记录点击统计后跳转）</span><br>
          &nbsp;&nbsp;<span class="file">config.php</span> <span class="comment">数据库配置（安装时自动生成，可写权限要求）</span><br>
          &nbsp;&nbsp;<span class="file">.htaccess</span> <span class="comment">伪静态规则（后台「伪静态设置」可自动生成）</span><br>
          &nbsp;&nbsp;<span class="dir">core/</span> <span class="comment">核心类库</span><br>
          &nbsp;&nbsp;&nbsp;&nbsp;<span class="file">bootstrap.php</span> <span class="comment">应用引导（Session、自动加载、插件初始化、调试模式）</span><br>
          &nbsp;&nbsp;&nbsp;&nbsp;<span class="file">Database.php</span> <span class="comment">PDO 单例 + 预处理封装（query/queryOne/execute/insert/scalar/table/事务）</span><br>
          &nbsp;&nbsp;&nbsp;&nbsp;<span class="file">Security.php</span> <span class="comment">安全模块（XSS/CSRF/频率限制/HTML清洗/Referer校验）</span><br>
          &nbsp;&nbsp;&nbsp;&nbsp;<span class="file">Route.php</span> <span class="comment">路由分发器（核心页：home/category/site/search/submit/sitemap/robots/api；插件页由插件经 route_dispatch 自己认领）</span><br>
          &nbsp;&nbsp;&nbsp;&nbsp;<span class="file">Rewrite.php</span> <span class="comment">伪静态系统（URL 解析/生成/服务器规则生成）</span><br>
          &nbsp;&nbsp;&nbsp;&nbsp;<span class="file">Theme.php</span> <span class="comment">主题系统（扫描/加载/渲染/片段/资源引用）</span><br>
          &nbsp;&nbsp;&nbsp;&nbsp;<span class="file">Plugin.php</span> <span class="comment">插件系统核心（扫描/启停/schema/钩子/卸载）</span><br>
          &nbsp;&nbsp;&nbsp;&nbsp;<span class="file">Logger.php</span> <span class="comment">日志工具类（按天/按频道写文件，支持开关）</span><br>
          &nbsp;&nbsp;&nbsp;&nbsp;<span class="file">helpers.php</span> <span class="comment">前台辅助函数库（setting/renderSiteCards/renderPagination 等）</span><br>
          &nbsp;&nbsp;&nbsp;&nbsp;<span class="file">SiteModel.php</span> <span class="comment">站点模型</span><br>
          &nbsp;&nbsp;&nbsp;&nbsp;<span class="file">CategoryModel.php</span> <span class="comment">分类模型</span><br>
          &nbsp;&nbsp;&nbsp;&nbsp;<span class="file">SettingsModel.php</span> <span class="comment">设置模型（键值对读写）</span><br>
          &nbsp;&nbsp;&nbsp;&nbsp;<span class="file">FeatureModel.php</span> <span class="comment">推荐模型</span><br>
          &nbsp;&nbsp;&nbsp;&nbsp;<span class="file">BlacklistModel.php</span> <span class="comment">黑名单模型（核心安全能力；后台「基础设置 → 黑名单」，收录入口统一走 screenRequest()）</span><br>
          &nbsp;&nbsp;&nbsp;&nbsp;<span class="file">ApiKeyModel.php</span> <span class="comment">开放 API Key 模型</span><br>
          &nbsp;&nbsp;&nbsp;&nbsp;<span class="file">SitemapModel.php</span> <span class="comment">Sitemap 生成模型（核心 SEO 引擎）</span><br>
          &nbsp;&nbsp;&nbsp;&nbsp;<span class="file">ModuleModel.php</span> <span class="comment">模块模型（导航栏/分类宫格/最新收录/最热文章等展示模块，主题用 module() 调用）</span><br>
          &nbsp;&nbsp;&nbsp;&nbsp;<span class="file">FriendlinkModel.php</span> <span class="comment">友情链接模型（核心自带，前台由 friendlink 模块展示）</span><br>
          &nbsp;&nbsp;&nbsp;&nbsp;<span class="file">Updater.php</span> <span class="comment">在线更新逻辑</span><br>
          &nbsp;&nbsp;&nbsp;&nbsp;<span class="comment">（伪静态解析与生成在 Rewrite.php，Sitemap 生成在 SitemapModel.php，均为核心自带功能；虫洞模型与检测脚本已迁入 plugins/wormhole/，core/ 不再保留插件代码）</span><br>
          &nbsp;&nbsp;<span class="dir">templates/</span> <span class="comment">主题目录（可含 modules.json 声明主题自带模块）</span><br>
          &nbsp;&nbsp;&nbsp;&nbsp;<span class="dir">default/</span> <span class="comment">默认主题（index/category/site/search/submit/error/404 等；文章页模板随 article 插件自带，虫洞前台在根目录 /wormhole/）</span><br>
          &nbsp;&nbsp;<span class="dir">plugins/</span> <span class="comment">插件目录（ad/article/auto-alt/auto-link/dbtool/lightbox/multiuser/notify/submit/vditor/wormhole）</span><br>
          &nbsp;&nbsp;<span class="dir">admin/</span> <span class="comment">后台管理（settings.php/plugins.php/themes.php/modules.php/api_keys.php/plugin.php 等）</span><br>
          &nbsp;&nbsp;<span class="dir">api/</span> <span class="comment">API 接口入口（index.php 分发，含 open/* 开放接口）</span><br>
          &nbsp;&nbsp;<span class="dir">assets/</span> <span class="comment">全局静态资源（css/tabler 图标字体等）</span><br>
          &nbsp;&nbsp;<span class="dir">install/</span> <span class="comment">安装程序</span><br>
          &nbsp;&nbsp;<span class="dir">data/</span> <span class="comment">数据目录（logs 日志 / backups 数据库备份 / docs 本文档）</span>
        </div>
      </section>

      <section id="ch2-2" class="doc-section">
        <h2>2.2 核心类一览</h2>
        <table>
          <thead><tr><th>类</th><th>文件</th><th>职责与常用方法</th></tr></thead>
          <tbody>
            <tr><td><code>Database</code></td><td><code>core/Database.php</code></td><td>PDO 单例：<code>query()</code>、<code>queryOne()</code>、<code>execute()</code>、<code>insert()</code>、<code>scalar()</code>、<code>table()</code>、事务（beginTransaction/commit/rollback）</td></tr>
            <tr><td><code>Security</code></td><td><code>core/Security.php</code></td><td>输入清洗、输出转义、CSRF、频率限制、HTML 清洗、Referer 校验（详见 7.4）</td></tr>
            <tr><td><code>Route</code></td><td><code>core/Route.php</code></td><td>路由分发：解析 URL 参数，收集模板变量后调用 <code>Theme::render()</code></td></tr>
            <tr><td><code>Rewrite</code></td><td><code>core/Rewrite.php</code></td><td>伪静态：<code>url()</code>、<code>getConfig()</code>、<code>parseRequest()</code>、<code>generateHtaccess()</code>、<code>generateNginx()</code></td></tr>
            <tr><td><code>Theme</code></td><td><code>core/Theme.php</code></td><td>主题扫描、加载、渲染、片段、资源引用（详见 3.4）</td></tr>
            <tr><td><code>Plugin</code></td><td><code>core/Plugin.php</code></td><td>插件扫描、启停/卸载、schema 安装、钩子系统（详见 4.6）</td></tr>
            <tr><td><code>Logger</code></td><td><code>core/Logger.php</code></td><td>日志写入：<code>log()</code>、<code>logs()</code>、<code>isEnabled()</code>、<code>getLogFile()</code>（详见 7.2）</td></tr>
            <tr><td><code>SettingsModel</code></td><td><code>core/SettingsModel.php</code></td><td>settings 表键值对读写：<code>loadAll()</code>、<code>get()</code>、<code>set()</code>、<code>setMany()</code>、<code>delete()</code>、<code>clearCache()</code></td></tr>
            <tr><td><code>SiteModel</code></td><td><code>core/SiteModel.php</code></td><td>站点数据：查询/统计/搜索/评分/反馈/点击浏览统计等</td></tr>
            <tr><td><code>CategoryModel</code></td><td><code>core/CategoryModel.php</code></td><td>分类数据：<code>getAll()</code>、<code>getSidebarCategories()</code>、<code>getBySlug()</code> 等</td></tr>
            <tr><td><code>FeatureModel</code></td><td><code>core/FeatureModel.php</code></td><td>推荐位（site_features）管理</td></tr>
            <tr><td><code>WormholeModel</code></td><td><code>plugins/wormhole/WormholeModel.php</code></td><td>虫洞联盟成员与统计（wormhole 插件专属，已由 core/ 迁入插件）</td></tr>
            <tr><td><code>AutoLinkModel</code></td><td><code>plugins/auto-link/AutoLinkModel.php</code></td><td>友链自动收录全流程（auto-link 插件目录内，插件启用时随 include.php 加载）</td></tr>
            <tr><td><code>BlacklistModel</code></td><td><code>core/BlacklistModel.php</code></td><td>黑名单管理（核心安全能力；后台入口「基础设置 → 黑名单」，各收录入口统一调用 <code>screenRequest()</code>）</td></tr>
            <tr><td><code>ApiKeyModel</code></td><td><code>core/ApiKeyModel.php</code></td><td>开放 API Key 校验与限流</td></tr>
            <tr><td><code>SitemapModel</code></td><td><code>core/SitemapModel.php</code></td><td>Sitemap / robots.txt 生成（核心 SEO 引擎）</td></tr>
            <tr><td><code>ModuleModel</code></td><td><code>core/ModuleModel.php</code></td><td>模块系统：<code>render()</code>（按标识渲染）、<code>renderAll()</code>、<code>getByIdent()</code>、<code>typeDefs()</code>（类型注册表，插件可经 <code>module_types</code> 过滤器扩展）、<code>builtinTemplates()</code>/<code>defaultTemplate()</code>（各类型默认模块代码）、<code>collectItems()</code>/<code>buildVars()</code>（统一数据）、<code>importFromTheme()</code>（详见 5.6）</td></tr>
            <tr><td><code>Template</code></td><td><code>core/Template.php</code></td><td>模块代码用的迷你模板引擎（<code>render()</code>）：支持 <code>{$var}</code>、<code>{loop}</code>、<code>{if}</code> 与 <code>|raw</code>/<code>|url</code>/<code>|date</code> 等过滤器，不执行 PHP，详见 5.6</td></tr>
            <tr><td><code>FriendlinkModel</code></td><td><code>core/FriendlinkModel.php</code></td><td>友情链接增删改查（核心自带，后台 <code>admin/friendlinks.php</code>，前台由 <code>friendlink</code> 模块展示）</td></tr>
          </tbody>
        </table>
        <p>所有核心类由 <code>core/bootstrap.php</code> 注册的 PSR-0 风格自动加载器按需加载（<code>core/{类名}.php</code>），插件代码可直接使用，无需手动 include。</p>
      </section>

      <section id="ch2-3" class="doc-section">
        <h2>2.3 数据库表概览</h2>
        <p>安装程序（<code>install/do_install.php</code>）初始创建以下 12 张核心表（不含插件表）：</p>
        <table>
          <thead><tr><th>表名</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td><code>sites</code></td><td>站点主表：名称、URL、分类、br_pc/br_mobile/br_360/br_shenma 权重、状态、标签、提交者邮箱（submit_email，核心字段，notify 插件读取）等</td></tr>
            <tr><td><code>categories</code></td><td>分类表：名称、slug、图标、排序、seo_title/seo_desc 等 SEO 字段</td></tr>
            <tr><td><code>settings</code></td><td>配置表：setting_key / setting_value 键值对，存储全站配置与插件配置</td></tr>
            <tr><td><code>site_features</code></td><td>推荐位关联表：全局推荐与分类推荐</td></tr>
            <tr><td><code>admins</code></td><td>管理员账号（password_hash 使用 password_hash()）</td></tr>
            <tr><td><code>site_ratings</code></td><td>用户评分（IP 防刷）</td></tr>
            <tr><td><code>site_feedback</code></td><td>站点反馈（网址变更/打不开/内容错误），后台「反馈管理」页查看与处理</td></tr>
            <tr><td><code>deleted_ids</code></td><td>ID 回收队列（删除站点后复用 ID）</td></tr>
            <tr><td><code>site_daily_stats</code></td><td>站点每日浏览/点击统计（趋势图数据源）</td></tr>
            <tr><td><code>blacklist</code></td><td>黑名单表：拦截自动收录 / 自动加入联盟的 IP 与域名（核心安全能力，<code>BlacklistModel</code> 读写，wormhole / auto-link 等插件直接调用）</td></tr>
            <tr><td><code>modules</code></td><td>模块表：导航栏 / 导航分类列表 / 最新收录 / 最热收录 / 最多点入 / 最新点入 / 最多点出 / 最新点出 / 最新文章 / 最热文章 / 文章分类列表 / 站长推荐 / 友情链接 / 自定义 HTML 等展示模块（核心模块系统，详见 5.6）。字段 <code>ident</code>（唯一标识）、<code>name</code>、<code>type</code>、<code>config</code>、<code>sort_order</code>、<code>status</code>、<code>source</code>（来源主题名）</td></tr>
            <tr><td><code>friendlinks</code></td><td>友情链接：名称、链接、CSS 类、图标、排序、状态（核心自带能力，后台「模块管理 → 友链内容」维护，前台由 <code>friendlink</code> 模块展示，见 5.5）</td></tr>
          </tbody>
        </table>
        <p>插件用到的表、向已有表添加的字段与默认配置都<strong>不在初始安装时创建</strong>，而是在插件启动时由 <code>Plugin::ensureSchema()</code> 自动安装（幂等：已存在即跳过），卸载时自动清理。伪静态、提交收录、网站地图、黑名单、友情链接、模块系统等能力已下沉核心，<strong>插件目前只剩下列自建表</strong>：</p>
        <table>
          <thead><tr><th>表名</th><th>创建插件</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td><code>articles</code></td><td>article</td><td>文章（标题、slug、内容、分类、标签、状态、浏览）</td></tr>
            <tr><td><code>notify_logs</code></td><td>notify</td><td>邮件发送记录（审核结果邮件字段 submit_email 属核心 sites 表，notify 仅为读取方）</td></tr>
            <tr><td colspan="3" class="text-muted">multiuser 另有 13 张表（<code>multiuser_users</code> / <code>multiuser_user_meta</code> / <code>multiuser_vip_tier</code> / <code>multiuser_level_title</code> …），见 6.11。</td></tr>
          </tbody>
        </table>
        <p><strong>自建表命名规范</strong>：一律 <code>{前缀}{插件key}[_{业务名}]</code>（如 <code>multiuser_users</code>、<code>articles</code>）。插件 key 由插件系统保证唯一，拿它作命名空间可避免两个插件都想要 <code>users</code> 而撞表；不要用 <code>mu_</code> 一类简称（简称仍可能撞，且要额外维护映射）。2026-09-20 起 multiuser 已由通用名统一为 <code>multiuser_*</code>，老站升级时由 <code>install/upgrade_v2.php</code> 的「插件表命名统一」自动 <code>RENAME TABLE</code>（带行数与自增核对，核对不通过绝不删旧表）。</p>
      </section>

      <section id="ch2-4" class="doc-section">
        <h2>2.4 辅助函数速查（core/helpers.php）</h2>
        <p>以下函数在引导阶段自动加载（<code>core/bootstrap.php</code> 引入 <code>helpers.php</code>），主题模板与插件代码中可直接调用：</p>
        <table>
          <thead><tr><th>函数名</th><th>参数</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td><code>setting()</code></td><td>$key, $default=null</td><td>读取配置（别名 <code>getConfig()</code>）</td></tr>
            <tr><td><code>getConfig()</code></td><td>$key, $default=null</td><td>读取配置（同 setting）</td></tr>
            <tr><td><code>isInstalled()</code></td><td>无</td><td>检查系统是否已安装</td></tr>
            <tr><td><code>isDebug()</code></td><td>无</td><td>判断调试模式（APP_DEBUG 或 debug_mode 配置）</td></tr>
            <tr><td><code>redirect()</code></td><td>$url</td><td>HTTP 重定向并终止</td></tr>
            <tr><td><code>getSiteUrl()</code></td><td>$path=''</td><td>获取站点完整 URL（支持子路径拼接）</td></tr>
            <tr><td><code>getCurrentSiteUrl()</code></td><td>无</td><td>从请求推导当前站点 URL</td></tr>
            <tr><td><code>getDisplayDomain()</code></td><td>$url</td><td>从 URL 提取域名（显示用）</td></tr>
            <tr><td><code>parseDomain()</code></td><td>$url</td><td>同 getDisplayDomain</td></tr>
            <tr><td><code>getCategoryUrl()</code></td><td>$slug</td><td>生成分类页 URL（等价 Rewrite::url('category')）</td></tr>
            <tr><td><code>normalizeSiteUrl()</code></td><td>$url</td><td>URL 无协议时补全 https://</td></tr>
            <tr><td><code>getWeightBadgeClass()</code></td><td>$br</td><td>权重数值 → CSS 类（weight-0 ~ weight-9）</td></tr>
            <tr><td><code>getBrColor()</code></td><td>$br</td><td>权重数值 → 颜色</td></tr>
            <tr><td><code>renderSiteIcon()</code></td><td>$name, $size=36</td><td>渲染首字符站点图标 HTML</td></tr>
            <tr><td><code>getSiteColor()</code></td><td>$name</td><td>按名称稳定取色</td></tr>
            <tr><td><code>renderPagination()</code></td><td>$current, $total, $urlTemplate</td><td>生成分页 HTML（%d / {%page%} 占位符均可）</td></tr>
            <tr><td><code>renderSiteCards()</code></td><td>$sites, $showWeight=1</td><td>批量渲染站点卡片列表 HTML</td></tr>
            <tr><td><code>formatNumber()</code></td><td>$num</td><td>格式化数字（1000→1k，1000000→1M）</td></tr>
            <tr><td><code>formatDate()</code></td><td>$date, $format='Y-m-d'</td><td>格式化日期</td></tr>
            <tr><td><code>parseTags()</code></td><td>$tags</td><td>解析 tags（JSON 字符串/数组/空）为数组</td></tr>
            <tr><td><code>tagsToKeywords()</code></td><td>$tags</td><td>标签数组 → SEO 关键词字符串</td></tr>
            <tr><td><code>table()</code></td><td>$name</td><td>获取带前缀的表名（等价 Database::table）</td></tr>
            <tr><td><code>getMaxBr()</code></td><td>$site</td><td>获取站点 PC/移动/360/神马最高权重</td></tr>
            <tr><td><code>extractMainTitle()</code></td><td>$title</td><td>从网站标题智能提取主标题（≤6 字）</td></tr>
          </tbody>
        </table>
      </section>

    </section>

    <!-- ===== 第三章 主题开发 ===== -->
    <section id="ch3" class="doc-section">
      <h1>第三章 主题开发 <button class="share-anchor" data-anchor="ch3" title="复制章节链接">🔗</button></h1>

      <section id="ch3-1" class="doc-section">
        <h2>3.1 主题目录结构</h2>
        <p>主题放在 <code>templates/{主题名}/</code> 目录下。判定一个目录是否为可用主题：目录存在且包含 <code>index.php</code>（<code>Theme::exists()</code>），<code>theme.json</code> 提供展示信息。</p>
        <div class="file-tree">
          <span class="dir">templates/mytheme/</span><br>
          &nbsp;&nbsp;<span class="file">theme.json</span> <span class="comment">主题信息（名称/标题/版本/作者/简介/预览图）</span><br>
          &nbsp;&nbsp;<span class="file">index.php</span> <span class="comment">首页模板（必需，判定主题存在与否的依据）</span><br>
          &nbsp;&nbsp;<span class="file">category.php</span> <span class="comment">分类页模板（可选，缺失时回退 default 主题）</span><br>
          &nbsp;&nbsp;<span class="file">site.php</span> <span class="comment">站点详情页模板</span><br>
          &nbsp;&nbsp;<span class="file">search.php</span> <span class="comment">搜索页模板</span><br>
          &nbsp;&nbsp;<span class="file">submit.php</span> <span class="comment">提交站点页模板</span><br>
          &nbsp;&nbsp;<span class="dir">plugins/</span> <span class="comment">覆写插件自带模板（可选；如 plugins/article/article_list.php）</span><br>
          &nbsp;&nbsp;<span class="file">error.php</span> <span class="comment">错误页模板（收到 $code / $message）</span><br>
          &nbsp;&nbsp;<span class="file">header.php</span> <span class="comment">公共头部片段（可选；Theme::partial('header') 加载）</span><br>
          &nbsp;&nbsp;<span class="file">footer.php</span> <span class="comment">公共底部片段（可选；含 before_footer / after_footer 钩子）</span><br>
          &nbsp;&nbsp;<span class="file">404.php</span> <span class="comment">404 兼容页（可选，参考模板）</span><br>
          &nbsp;&nbsp;<span class="dir">css/</span> <span class="comment">样式文件（Theme::asset('css/xxx.css') 引用）</span><br>
          &nbsp;&nbsp;<span class="dir">js/</span> <span class="comment">脚本文件（Theme::asset('js/xxx.js') 引用）</span><br>
          &nbsp;&nbsp;<span class="file">screenshot.png</span> <span class="comment">主题截图（可选，后台主题管理展示）</span><br>
          &nbsp;&nbsp;<span class="file">admin.php</span> <span class="comment">主题自带后台设置页（可选；存在时主题管理当前主题卡片出现「设置」，见 3.8）</span>
        </div>
        <p>缺失的模板文件会自动回退到 <code>templates/default/</code> 对应文件（<code>Theme::render()</code> / <code>Theme::partial()</code> 均支持回退），因此可以只覆盖想自定义的页面。直接复制 <code>templates/default/</code> 目录作为新主题起点是最快的做法。</p>
      </section>

      <section id="ch3-2" class="doc-section">
        <h2>3.2 theme.json</h2>
        <p>每个主题可包含 <code>theme.json</code>，由 <code>Theme::getInfo()</code> 读取并合并到默认值（名称/标题/版本/作者/简介），供后台主题管理展示；缺失时使用目录名等默认值。</p>
        <pre><code>{
  "name": "default",
  "title": "我的主题",
  "version": "1.0",
  "author": "你的名字",
  "description": "主题简介",
  "preview": ""
}</code></pre>
        <table>
          <thead><tr><th>字段</th><th>必填</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td><code>name</code></td><td>否</td><td>主题标识（默认取目录名，后台展示用）</td></tr>
            <tr><td><code>title</code></td><td>否</td><td>显示名称（默认取目录名）</td></tr>
            <tr><td><code>version</code></td><td>否</td><td>版本号（默认 1.0）</td></tr>
            <tr><td><code>author</code></td><td>否</td><td>作者</td></tr>
            <tr><td><code>description</code></td><td>否</td><td>简介</td></tr>
            <tr><td><code>preview</code></td><td>否</td><td>预览图 URL 或留空（<code>screenshot.png</code> 会被自动识别为截图）</td></tr>
          </tbody>
        </table>
        <p>除 <code>theme.json</code> 外，系统还会自动检测 <code>index.php / category.php / site.php / search.php / submit.php</code> 是否存在并记录到 <code>files</code> 字段，供后台展示文件齐全度。</p>
      </section>

      <section id="ch3-3" class="doc-section">
        <h2>3.3 模板文件与注入变量</h2>
        <p><code>Route::dispatch()</code> 解析请求后，将 <code>core/Route.php</code> 中各页面方法收集的变量交给 <code>Theme::render('模板名', $vars)</code>，通过 <code>extract()</code> 注入模板作用域，模板中直接使用变量（未注入的变量需用 <code>??</code> 兜底，默认主题即如此）。</p>
        <table>
          <thead><tr><th>模板文件</th><th>路由（rewrite 模式示例）</th><th>注入变量（$data = compact(...)）</th></tr></thead>
          <tbody>
            <tr><td><code>index.php</code></td><td><code>/</code>（home）</td><td>$categories, $activeCats, $featuredSites, $seoTitle, $seoDesc, $seoKeywords, $siteStats, $showWeight, $perCategory, $currentCat, $currentSites, $settings, $ranking</td></tr>
            <tr><td><code>category.php</code></td><td><code>category/{slug}/</code>（分页 <code>page-{n}</code>）</td><td>$category, $sites, $slug, $page, $sort, $total, $totalPages, $perPage, $seoTitle, $seoDesc, $seoKeywords, $showWeight, $categories, $settings</td></tr>
            <tr><td><code>site.php</code></td><td><code>site/{id}/</code></td><td>$site, $category, $related, $categories, $settings, $showWeight, $seoTitle, $seoDesc, $seoKeywords, $ratingStats, $trendData</td></tr>
            <tr><td><code>search.php</code></td><td><code>search/?q=关键词</code></td><td>$keyword, $sites, $page, $total, $totalPages, $perPage, $categories, $settings, $seoTitle, $seoDesc, $seoKeywords</td></tr>
            <tr><td><code>submit.php</code></td><td><code>submit/</code></td><td>$categories, $siteStats, $settings, $enable, $needReview, $seoTitle, $seoDesc, $seoKeywords</td></tr>
            <tr><td><code>error.php</code></td><td>任意错误（404 / 403 等）</td><td>$code, $message, $settings</td></tr>
          </tbody>
        </table>
        <div class="tip">
          <div class="tip-title">插件提供的页面不在上表里</div>
          <p>文章列表 <code>articles/</code>、文章详情 <code>article/{id}/</code>、用户中心等，模板<strong>由插件自带</strong>
          （经 <code>Theme::renderPlugin()</code> 渲染），主题不需要、也不该自带这些文件 —— 想改外观就在
          <code>templates/你的主题/plugins/{插件名}/</code> 下放一份同名文件覆写（见 <a href="#ch4-10">4.10</a>）。
          虫洞联盟前台是根目录独立页面 <code>/wormhole/</code>（自带 HTML/CSS/JS，不走主题模板，可绑定子目录或独立域名）。
          插件停用后这些页面自动 404，主题里不留任何关于它们的代码。</p>
        </div>
        <div class="tip">
          <div class="tip-title">模板中可用的公共调用</div>
          <ul>
            <li>转义：<code>Theme::e()</code> / <code>Theme::eAttr()</code>（等同 <code>Security::e()</code> / <code>Security::eAttr()</code>）</li>
            <li>URL 生成：<code>Theme::url()</code>（自动适配三种模式，见 3.6）</li>
            <li>资源引用：<code>Theme::asset()</code></li>
            <li>布局片段：<code>Theme::partial('header')</code> / <code>Theme::partial('footer')</code>（片段内继承页面注入的全部变量，也可显式传参 <code>Theme::partial('header', ['title'=&gt;'xx'])</code>）</li>
            <li>钩子输出：<code>Plugin::hook('钩子名', [参数])</code>（见 3.5）</li>
            <li>全局设置：<code>$settings['site_name']</code> 等（也可用 <code>setting('site_name')</code>）</li>
            <li>辅助函数：<code>setting()</code>、<code>renderSiteCards()</code>、<code>renderSiteIcon()</code>、<code>renderPagination()</code>、<code>formatNumber()</code>、<code>parseTags()</code>、<code>getDisplayDomain()</code>、<code>getMaxBr()</code>、<code>getWeightBadgeClass()</code>、<code>getCategoryUrl()</code> 等（完整清单见 2.4）</li>
          </ul>
        </div>
      </section>

      <section id="ch3-4" class="doc-section">
        <h2>3.4 Theme 类方法</h2>
        <p>全部为静态方法，主题模板与插件中可直接调用。完整清单（<code>core/Theme.php</code>）：</p>
        <table>
          <thead><tr><th>方法</th><th>参数</th><th>返回 / 说明</th></tr></thead>
          <tbody>
            <tr><td><code>Theme::current()</code></td><td>无</td><td><code>string</code> 当前主题名（读取 <code>current_theme</code>，不存在则回退 default）</td></tr>
            <tr><td><code>Theme::set()</code></td><td>$name</td><td><code>bool</code> 切换主题并写入 <code>current_theme</code>（主题不存在返回 false）</td></tr>
            <tr><td><code>Theme::scan()</code></td><td>无</td><td><code>array</code> 扫描 templates/ 下所有可用主题 [name =&gt; info]（按名称排序）</td></tr>
            <tr><td><code>Theme::getInfo()</code></td><td>$name</td><td><code>array</code> 主题信息：name/title/version/author/description/preview/screenshot/files 等</td></tr>
            <tr><td><code>Theme::exists()</code></td><td>$name</td><td><code>bool</code> 目录存在且含 index.php</td></tr>
            <tr><td><code>Theme::render()</code></td><td>$template, $vars=[]</td><td>渲染模板（当前主题缺失自动回退 default，仍缺失输出 500 提示）；由 Route 调用，开发者一般不直接调用</td></tr>
            <tr><td><code>Theme::renderPlugin()</code></td><td>$plugin, $template, $vars=[]</td><td>渲染<strong>插件自带的模板</strong>（插件页面专用）。查找顺序：当前主题覆写 <code>templates/{主题}/plugins/{插件}/</code> → default 主题覆写 → 主题根目录同名文件（老约定兼容）→ 插件自带 <code>plugins/{插件}/templates/</code>；插件名与模板名做白名单校验</td></tr>
            <tr><td><code>Theme::path()</code></td><td>$template</td><td><code>string</code> 当前主题下模板文件的绝对路径</td></tr>
            <tr><td><code>Theme::partial()</code></td><td>$name, $vars=[]</td><td>加载布局片段（header/footer 等），自动继承页面变量、显式参数优先；当前主题缺失回退 default，再缺失静默跳过</td></tr>
            <tr><td><code>Theme::e()</code></td><td>$value</td><td><code>string</code> HTML 实体转义（等价 <code>Security::e()</code>）</td></tr>
            <tr><td><code>Theme::eAttr()</code></td><td>$value</td><td><code>string</code> HTML 属性值转义（等价 <code>Security::eAttr()</code>）</td></tr>
            <tr><td><code>Theme::url()</code></td><td>$type, $params=[]</td><td><code>string</code> 生成 URL（内部委托 <code>Rewrite::url()</code>，自动适配动态/伪静态模式）</td></tr>
            <tr><td><code>Theme::asset()</code></td><td>$file</td><td><code>string</code> 主题资源 URL（<code>/templates/{当前主题}/{file}</code>）</td></tr>
            <tr><td><code>Theme::config()</code></td><td>$key, $default=null</td><td>读取<strong>当前主题</strong>配置值（settings 表，前缀 <code>theme_{主题名}_</code>，见 3.8）</td></tr>
            <tr><td><code>Theme::setConfig()</code></td><td>array $data</td><td>批量保存当前主题配置（自动加 <code>theme_{主题名}_</code> 前缀）</td></tr>
            <tr><td><code>Theme::hasSettingsPage()</code></td><td>$name</td><td><code>bool</code> 主题目录是否含 <code>admin.php</code>（决定后台「设置」入口是否显示）</td></tr>
          </tbody>
        </table>
        <p>模板中未注入变量时建议兜底默认值，例如默认主题 header.php 中：<code>$seoTitle = $seoTitle ?? $settings['site_name'] ?? '懒人导航';</code>。</p>
      </section>

      <section id="ch3-5" class="doc-section">
        <h2>3.5 钩子列表</h2>
        <p>钩子分三类：<strong>前台模板钩子</strong>（主题模板中放置 <code>Plugin::hook()</code> 调用点，插件在此输出内容）、<strong>业务事件钩子</strong>（核心/插件在事件发生时触发，主题通常不感知）、<strong>后台钩子</strong>（后台页面提供，供插件注入侧边栏菜单、基础设置快捷按钮等入口）。此外还有一批<strong>扩展过滤器</strong>（模块类型、站点地图、伪静态路由、接口端点等），见本节末尾与 <a href="#ch7-6">7.6</a> 列出的 <code>data/docs/hooks.md</code>。</p>
        <div class="tip">
          <div class="tip-title">完整钩子总览</div>
          <p>本节列出的是与主题/页面直接相关的钩子。<strong>全部钩子的权威清单</strong>（前台 12 个 + 路由 2 个 + 模块 3 个 + SEO 1 个 + 业务事件 5 个 + 后台 3 个 + 接口日志 3 个，含触发文件与参数）在 <code>data/docs/hooks.md</code>，那份表是直接从代码里统计出来的，与本节不一致时以它为准。</p>
        </div>
        <p><strong>约定（2026-09-19 起）：插件不在前台主题页面自动注入功能性内容</strong>（收藏按钮、账户入口这类）。
        需要展示什么，主题开发者在模板里自己插一行 —— 插件提供"拿来即用"的模板函数，
        并要求主题配合 <code>function_exists()</code> 使用（插件停用/模块关闭时函数不存在，页面不能报错）。
        例如收藏按钮：<code>&lt;?php if (function_exists('mu_favorite_button')) echo mu_favorite_button($site, 'btn-refresh'); ?&gt;</code>
        （传了第二个参数时外观完全交给主题的 class，插件只负责图标切换与 AJAX 请求）；
        账户入口：<code>mu_account_widget(true, 'tr')</code>（后台开启"自动悬浮"时则无需调用）。</p>
        <h3>前台模板钩子（主题开发必放）</h3>
        <table>
          <thead><tr><th>钩子名</th><th>所在文件 / 位置</th><th>参数</th><th>用途示例</th></tr></thead>
          <tbody>
            <tr><td><code>before_header</code></td><td>header.php：&lt;!DOCTYPE html&gt; 之前</td><td>无</td><td>head 之前注入内容/统计代码</td></tr>
            <tr><td><code>after_header</code></td><td>header.php：&lt;body&gt; 之后</td><td>无</td><td>body 开头注入横幅</td></tr>
            <tr><td><code>search_bar_after</code></td><td>index.php：搜索栏之后</td><td>无</td><td>核心在此注入「提交站点」按钮；插件也可继续用（hook 是按优先级依次输出，不会互相顶掉）</td></tr>
            <tr><td><code>site_list_before</code></td><td>index.php：站点卡片网格之前</td><td>无</td><td>列表上方广告/内容</td></tr>
            <tr><td><code>sidebar_top</code></td><td>index.php：侧边栏分类列表前</td><td>无</td><td>侧边栏顶部广告</td></tr>
            <tr><td><code>sidebar_bottom</code></td><td>index.php：侧边栏分类列表后</td><td>无</td><td>文章入口、虫洞联盟入口、广告等（多插件共享）</td></tr>
            <tr><td><code>site_list_after</code></td><td>index.php：站点卡片网格之后</td><td>无</td><td>列表下方广告/内容</td></tr>
            <tr><td><code>before_content</code></td><td>site.php：详情内容前</td><td>[$site]（当前站点数组）</td><td>详情上方广告/内容</td></tr>
            <tr><td><code>after_content</code></td><td>site.php：详情内容后</td><td>[$site]（当前站点数组）</td><td>详情下方广告/内容</td></tr>
            <tr><td><code>before_footer</code></td><td>footer.php：&lt;footer&gt; 之前</td><td>无</td><td>页脚前内容</td></tr>
            <tr><td><code>after_footer</code></td><td>footer.php：&lt;/body&gt; 之前</td><td>无</td><td>JS 注入（灯箱、自动收录等）</td></tr>
            <tr><td><code>footer_nav</code></td><td>footer.php：默认底部导航行末尾</td><td>无</td><td>追加底部链接（2026-09-20 新增；虫洞联盟入口原先写死在这里，现由插件注入）</td></tr>
          </tbody>
        </table>
        <p>调用方式（带参数钩子可直接传当前数据，便于插件使用）：</p>
        <pre><code>&lt;?php Plugin::hook('sidebar_top'); ?&gt;
&lt;?php Plugin::hook('before_content', [$site ?? []]); ?&gt;</code></pre>
        <div class="tip">
          <div class="tip-title">集成清单</div>
          <p>要让内置插件（广告 ad、文章 article、友链自动收录 auto-link、虫洞联盟 wormhole、灯箱 lightbox、图片ALT auto-alt、提交收录 submit 等）在自定义主题中全部生效，需要在新主题的 <code>header.php</code>、<code>index.php</code>、<code>site.php</code>、<code>footer.php</code> 中放置上述全部 12 处钩子调用（含 <code>footer_nav</code>）。最稳妥的方式是直接复制默认主题再改样式。</p>
        </div>
        <h3>业务事件钩子（插件间事件通知）</h3>
        <table>
          <thead><tr><th>钩子名</th><th>触发点</th><th>参数</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td><code>site_submitted</code></td><td>前台提交站点 API（api/index.php）</td><td>[['id','name','url','category_id','status','ip','email']]</td><td>站点提交成功时触发</td></tr>
            <tr><td><code>site_approved</code></td><td>后台审核通过（admin/review.php、admin/sites.php）</td><td>[['id','submit_email']]</td><td>站点审核通过时触发</td></tr>
            <tr><td><code>site_rejected</code></td><td>后台审核拒绝（admin/review.php）</td><td>[['id','submit_email']]</td><td>站点审核拒绝时触发</td></tr>
            <tr><td><code>feedback_submitted</code></td><td>前台反馈提交 API（api/index.php）</td><td>[['site_id','type','content','email','ip']]</td><td>用户提交问题反馈时触发</td></tr>
            <tr><td><code>article_editor_before</code> / <code>article_editor_after</code></td><td>article 插件后台编辑表单（plugins/article/admin.php）</td><td>无</td><td>供其他插件向文章编辑器扩展字段</td></tr>
          </tbody>
        </table>
        <h3>后台钩子（供插件注入）</h3>
        <table>
          <thead><tr><th>钩子名</th><th>位置</th><th>参数</th><th>用途</th></tr></thead>
          <tbody>
            <tr><td><code>admin_sidebar</code></td><td>后台侧边栏导航（admin/bootstrap.php）</td><td>无</td><td>注入后台菜单项（用 <code>$GLOBALS['currentPage']</code> 高亮）</td></tr>
            <tr><td><code>admin_settings_links</code></td><td>基础设置页 Tab 导航行（admin/settings.php）</td><td>无</td><td>注入与设置 Tab 并排的插件管理页直达链接（设置型插件推荐使用；class 用 <code>settings-tab</code>，链接到 <code>/admin/plugin.php?p=插件名</code>）</td></tr>
            <tr><td><code>admin_settings_nav</code> / <code>admin_settings_tabs</code></td><td>基础设置页 Tab（admin/settings.php）</td><td>[$activeTab]</td><td>旧式成对钩子（nav 注入 Tab 标签、tabs 注入整块 Tab 面板，需同时注册）。main.php 时代的机制，内置插件不再使用，仅兼容第三方旧插件，见 4.1</td></tr>
          </tbody>
        </table>
        <h3>路由扩展钩子（插件自定义伪静态 URL）</h3>
        <table>
          <thead><tr><th>钩子名</th><th>类型</th><th>参数</th><th>用途</th></tr></thead>
          <tbody>
            <tr><td><code>rewrite_routes</code></td><td>过滤器</td><td>($routes) 返回补充后的数组</td><td>注册插件自己的 URL 格式：解析、<code>Rewrite::url()</code> 生成、后台伪静态设置表单项<strong>三处自动生效</strong>（完整教程见 <a href="#ch4-9">4.9 插件自定义路由</a>）</td></tr>
            <tr><td><code>route_dispatch</code></td><td>过滤器</td><td>($handled, $route)</td><td>核心 switch 未命中的页面交给插件认领渲染，返回 true 表示已处理；无人认领才 404</td></tr>
          </tbody>
        </table>
        <h3>模块 / SEO / 接口扩展钩子（核心只留通用调用点，由插件上门）</h3>
        <p>这一组是「把插件专属判断从核心里赶出去」的产物。以前首页底部要不要显示虫洞入口、sitemap 里要不要收文章页，
        都是核心直接 <code>Plugin::isEnabled('xxx')</code> 判断的 —— 代价是核心必须认识插件名字。
        现在反过来：核心只留一个通用调用点，插件自己上门注册，停用即消失。</p>
        <table>
          <thead><tr><th>钩子名</th><th>类型</th><th>参数</th><th>用途</th></tr></thead>
          <tbody>
            <tr><td><code>module_types</code></td><td>过滤器</td><td>($types) 返回补充后的 <code>['类型key' =&gt; 定义]</code></td><td>向后台「模块管理」贡献新的展示类型（字段见 5.6 / plugin-dev.md）</td></tr>
            <tr><td><code>module_type_hints</code></td><td>过滤器</td><td>($hints) 返回补充后的提示表</td><td>为自己注册的类型补「可插入的模板变量」清单（文章插件的三个类型即走这里）</td></tr>
            <tr><td><code>module_styles</code></td><td>过滤器</td><td>($css) 返回追加的 CSS 文本</td><td><strong>插件专属 class 的样式由插件自带</strong>：核心基础样式里只有通用 class，插件渲染出来的 class（如文章插件的 <code>.nav-module-article</code>）由插件经这里追加；停用即消失。核心输出前会剔除 <code>&lt;/style</code> 与 <code>&lt;script</code></td></tr>
            <tr><td><code>sitemap_urls</code></td><td>过滤器</td><td>($urls) 返回补充后的 URL 数组</td><td>往 sitemap.xml 贡献自己的 URL。<code>loc</code> 必须用 <code>SitemapModel::absoluteUrl(Rewrite::url('路由'))</code> 生成，别自己拼域名</td></tr>
            <tr><td><code>api_routes</code></td><td>过滤器</td><td>($routes) 返回 <code>['端点' =&gt; ['GET','处理函数名']]</code></td><td>注册插件自己的 <code>/api/?endpoint=xxx</code>，停用即失效</td></tr>
            <tr><td><code>api_plugin_guards</code></td><td>过滤器</td><td>($guards) 返回 <code>['端点' =&gt; '插件名']</code></td><td>端点依赖插件但插件未启用时给出 403 明确提示</td></tr>
            <tr><td><code>log_channels</code></td><td>过滤器</td><td>($groups) 返回「分组 =&gt; [频道 =&gt; 说明]」</td><td>让插件自己的日志频道出现在后台「日志设置」的开关列表（见 7.2）</td></tr>
          </tbody>
        </table>
      </section>

      <section id="ch3-6" class="doc-section">
        <h2>3.6 URL 生成与资源引用</h2>
        <p>所有前台 URL 必须通过 <code>Theme::url()</code> / <code>Rewrite::url()</code> 生成，系统会自动适配 dynamic / rewrite / index 三种模式，主题内禁止硬编码链接。</p>
        <pre><code>// URL 生成（自动适配当前伪静态模式）
&lt;?= Theme::url('home') ?&gt;                                        // 首页
&lt;?= Theme::url('category', ['slug' =&gt; $cat['slug']]) ?&gt;          // 分类页
&lt;?= Theme::url('site', ['id' =&gt; $site['id'], 'slug' =&gt; $site['category_slug'] ?? '']) ?&gt;  // 站点详情
&lt;?= Theme::url('search', ['q' =&gt; 'AI']) ?&gt;                       // 搜索页
&lt;?= Theme::url('submit') ?&gt;                                      // 提交页
&lt;?= Theme::url('wormhole') ?&gt;                                    // 虫洞联盟页
&lt;?= Theme::url('article_list') ?&gt;                                // 文章列表页
&lt;?= Theme::url('article', ['id' =&gt; 1]) ?&gt;                        // 文章详情页
&lt;?= Theme::url('category_page', ['slug' =&gt; $slug, 'page' =&gt; 2, 'sort' =&gt; 'br']) ?&gt; // 分类分页

// 静态资源引用（基于当前主题目录）
&lt;link rel="stylesheet" href="&lt;?= Theme::asset('css/style.css') ?&gt;"&gt;
&lt;script src="&lt;?= Theme::asset('js/script.js') ?&gt;"&gt;&lt;/script&gt;
&lt;img src="&lt;?= Theme::asset('images/logo.png') ?&gt;"&gt;</code></pre>
        <p>URL 类型与默认格式（rewrite 模式，可在后台 rewrite 插件中自定义 <code>url_format_*</code>）：</p>
        <table>
          <thead><tr><th>type</th><th>默认格式（rewrite 模式）</th><th>占位符 / 说明</th></tr></thead>
          <tbody>
            <tr><td><code>home</code></td><td><code>/</code></td><td>首页</td></tr>
            <tr><td><code>category</code></td><td><code>/category/{%slug%}/</code></td><td>{%slug%} 分类识别名；page&gt;1 时自动切换为分页格式</td></tr>
            <tr><td><code>category_page</code></td><td><code>/category/{%slug%}/page-{%page%}/</code></td><td>{%slug%}、{%page%} 页码</td></tr>
            <tr><td><code>site</code></td><td><code>/site/{%id%}/</code></td><td>{%id%} 站点 ID</td></tr>
            <tr><td><code>search</code></td><td><code>/search/</code></td><td>关键词 q 以查询串传递</td></tr>
            <tr><td><code>submit</code></td><td><code>/submit/</code></td><td>提交收录页（核心自带，2026-09-20 起不再依赖插件）</td></tr>
            <tr><td><code>wormhole</code></td><td><code>/wormhole/</code></td><td>虫洞联盟页 —— <strong>插件注册</strong>（wormhole 插件启用后才有）</td></tr>
            <tr><td><code>article_list</code></td><td><code>/articles/</code></td><td>文章列表页 —— <strong>插件注册</strong>（article 插件）</td></tr>
            <tr><td><code>article</code></td><td><code>/article/{%id%}/</code></td><td>{%id%} 文章 ID —— <strong>插件注册</strong>（article 插件）</td></tr>
          </tbody>
        </table>
        <p>dynamic 模式生成的等价 URL 形如 <code>/index.php?route=category&amp;slug=tech</code>。分类分页模板中通常这样配合分页函数：</p>
        <pre><code>&lt;?php
$pgTemplate = Theme::url('category_page', ['slug' =&gt; $slug, 'page' =&gt; '%d', 'sort' =&gt; $sort]);
echo renderPagination($page, $totalPages, $pgTemplate);
?&gt;</code></pre>
        <p><code>Rewrite::url()</code> 与 <code>Theme::url()</code> 等价，插件或 PHP 逻辑中可直接使用 <code>Rewrite::url()</code>；<code>Theme::asset()</code> 返回 <code>/templates/{当前主题}/{file}</code> 形式的路径。</p>
        <div class="tip">
          <div class="tip-title">上表之外的 URL 类型</div>
          <p><code>wormhole</code> / <code>article_list</code> / <code>article</code> / <code>mu_*</code> 等全部由对应插件启用后经 <code>rewrite_routes</code> 注册 —— 插件停用即消失（伪静态设置表单项、URL 生成、路径解析三处同步生效，不需要改核心）；submit（提交收录）2026-09-20 起已收归核心，不属于插件。插件也可以注册全新的 URL 类型（如 multiuser 的 <code>/user/login/</code>、<code>/ucenter/</code>），注册后同样用 <code>Theme::url('路由key', [...])</code> / <code>Rewrite::url()</code> 生成。插件自定义路由的注册方式见 <a href="#ch4-9">4.9 插件自定义路由（伪静态）</a>。</p>
        </div>
      </section>

      <section id="ch3-7" class="doc-section">
        <h2>3.7 实战案例：创建一个主题</h2>
        <p>下面以默认主题 <code>default</code> 的实现模式为参照，从零创建一个可用的「极简主题」。</p>

        <h3>步骤 1：创建目录和 theme.json</h3>
        <pre><code>templates/mytheme/theme.json:
{
  "name": "mytheme",
  "title": "极简主题",
  "version": "1.0",
  "author": "懒人导航",
  "description": "极简风格，专注内容",
  "preview": ""
}</code></pre>

        <h3>步骤 2：编写 header.php（公共头部片段）</h3>
        <p>头部负责 SEO 变量兜底、meta 标签、CSS 引用和插件钩子：</p>
        <pre><code>&lt;?php
// 片段被多页面复用，先兜底 SEO 变量（$settings 由 Route 注入）
if (!isset($seoTitle))    $seoTitle    = $settings['site_name'] ?? '懒人导航';
if (!isset($seoDesc))     $seoDesc     = '';
if (!isset($seoKeywords)) $seoKeywords = '';
?&gt;
&lt;?php Plugin::hook('before_header'); ?&gt;
&lt;!DOCTYPE html&gt;
&lt;html lang="zh-CN"&gt;
&lt;head&gt;
&lt;meta charset="UTF-8"&gt;
&lt;meta name="viewport" content="width=device-width, initial-scale=1.0"&gt;
&lt;meta name="csrf-token" content="&lt;?= Security::eAttr(Security::generateCSRFToken()) ?&gt;"&gt;
&lt;title&gt;&lt;?= Theme::e($seoTitle) ?&gt;&lt;/title&gt;
&lt;?php if (!empty($seoDesc)): ?&gt;
&lt;meta name="description" content="&lt;?= Theme::eAttr($seoDesc) ?&gt;"&gt;
&lt;?php endif; ?&gt;
&lt;link rel="stylesheet" href="&lt;?= Theme::asset('css/common.css') ?&gt;"&gt;
&lt;/head&gt;
&lt;body&gt;
&lt;?php Plugin::hook('after_header'); ?&gt;</code></pre>

        <h3>步骤 3：编写 index.php（首页）</h3>
        <p>首页用 <code>Theme::partial('header')</code> / <code>Theme::partial('footer')</code> 引入公共片段，中间按默认主题的方式放置钩子调用与列表渲染（<code>$currentSites</code>、<code>$categories</code>、<code>$ranking</code>、<code>$siteStats</code>、<code>$showWeight</code> 等变量见 3.3）：</p>
        <pre><code>&lt;?php Theme::partial('header'); ?&gt;

&lt;div class="container"&gt;
  &lt;!-- 搜索栏（JS 搜索依赖 #searchInput，可参考默认主题 footer.php 的实现） --&gt;
  &lt;div class="search-bar"&gt;
    &lt;input type="search" id="searchInput" placeholder="搜索站点..."&gt;
    &lt;?php Plugin::hook('search_bar_after'); ?&gt;
  &lt;/div&gt;

  &lt;aside class="sidebar"&gt;
    &lt;?php Plugin::hook('sidebar_top'); ?&gt;
    &lt;?php foreach ($categories as $cat): ?&gt;
      &lt;a href="&lt;?= Theme::url('category', ['slug' =&gt; $cat['slug']]) ?&gt;"&gt;
        &lt;?= Theme::e($cat['name']) ?&gt; (&lt;?= (int)$cat['site_count'] ?&gt;)
      &lt;/a&gt;
    &lt;?php endforeach; ?&gt;
    &lt;?php Plugin::hook('sidebar_bottom'); ?&gt;
  &lt;/aside&gt;

  &lt;main&gt;
    &lt;?php Plugin::hook('site_list_before'); ?&gt;
    &lt;?= renderSiteCards($currentSites ?? [], $showWeight) ?&gt;
    &lt;?php Plugin::hook('site_list_after'); ?&gt;
  &lt;/main&gt;
&lt;/div&gt;

&lt;?php Theme::partial('footer'); ?&gt;</code></pre>
        <p>首页共放置了 5 个钩子：<code>search_bar_after</code>、<code>sidebar_top</code>、<code>sidebar_bottom</code>、<code>site_list_before</code>、<code>site_list_after</code>。默认主题还提供排行榜切换、分类就地切换等 JS 交互（见 <code>templates/default/js/site.js</code> 与 footer.php 内联脚本），追求功能完整可直接复用。</p>

        <h3>步骤 4：编写 footer.php（公共底部片段）</h3>
        <pre><code>&lt;?php Plugin::hook('before_footer'); ?&gt;
&lt;footer&gt;
  &lt;a href="&lt;?= Theme::url('home') ?&gt;"&gt;首页&lt;/a&gt; |
  &lt;a href="&lt;?= Theme::url('submit') ?&gt;"&gt;提交站点&lt;/a&gt;
  &lt;?php Plugin::hook('footer_nav'); ?&gt;
  &lt;p&gt;&lt;?= Theme::e($settings['site_name'] ?? '') ?&gt;&lt;/p&gt;
&lt;/footer&gt;
&lt;?php Plugin::hook('after_footer'); ?&gt;
&lt;/body&gt;
&lt;/html&gt;</code></pre>
        <div class="tip">
          <div class="tip-title">钩子位置要求</div>
          <ul>
            <li><code>before_footer</code> / <code>after_footer</code> 必须放在 <code>&lt;/body&gt;</code> 之前</li>
            <li>友链自动收录、灯箱、图片ALT 等插件都通过 <code>after_footer</code> 注入 JS；缺失则这些插件功能失效</li>
            <li>广告插件（ad）依赖 <code>site_list_before/site_list_after/sidebar_top/sidebar_bottom/before_content/after_content</code> 钩子</li>
          </ul>
        </div>

        <h3>步骤 5：编写其他页面</h3>
        <p>按同样模式编写 <code>category.php</code>、<code>site.php</code>、<code>search.php</code>、<code>submit.php</code> 等页面。变量由 <code>Route::dispatch()</code> 自动注入（见 3.3）。站点详情页记得在内容前后放置带站点参数的钩子：</p>
        <pre><code>&lt;?php Plugin::hook('before_content', [$site ?? []]); ?&gt;
&lt;!-- 详情内容 --&gt;
&lt;?php Plugin::hook('after_content', [$site ?? []]); ?&gt;</code></pre>

        <h3>步骤 6：添加 CSS 并在后台切换</h3>
        <p>在 <code>templates/mytheme/css/common.css</code> 中编写样式并通过 <code>Theme::asset('css/common.css')</code> 引用。进入后台「主题管理」，主题列表中会出现「极简主题」，点击启用后前台立即生效。</p>
        <div class="tip success">
          <div class="tip-title">推荐做法</div>
          <p>复制 <code>templates/default/</code> 整个目录改名为新主题再修改，可保证页面齐全（error.php 等）且不会遗漏钩子与 JS 交互。注意：文章页模板由 article 插件自带（要改放 <code>templates/你的主题/plugins/article/</code>），虫洞联盟前台不使用主题模板（独立目录 <code>/wormhole/</code>），提交收录页模板为 <code>submit.php</code>。</p>
        </div>
      </section>

      <section id="ch3-8" class="doc-section">
        <h2>3.8 主题自带后台设置（配置项）</h2>
        <p>主题可以像插件一样自带一个后台设置页，让站点管理员在后台配置该主题的专属选项（自定义 CSS、统计代码、开关等）。<strong>这是可选的</strong>：主题目录下存在 <code>admin.php</code> 即自动生效，无需在 <code>theme.json</code> 声明任何字段。</p>

        <h3>入口与访问规则</h3>
        <ul>
          <li>后台 → 主题管理 → <strong>当前使用中的主题</strong> 卡片右侧出现「设置」按钮（<code>Theme::hasSettingsPage()</code> 检测到 <code>templates/{主题名}/admin.php</code> 时显示）；</li>
          <li>点击进入 <code>/admin/theme.php?name={主题名}</code>（分发器 <code>admin/theme.php</code>，与插件分发器 <code>admin/plugin.php</code> 同构），加载该主题的 <code>admin.php</code> 并自动包裹后台页头尾（<code>adminHeader()</code> / <code>adminFooter()</code>）；</li>
          <li>安全规则：必须已登录，且<strong>只有「当前正在使用的主题」能进入设置页</strong>（与插件「未启用不能进设置」一致），未切换会提示先切换。</li>
        </ul>

        <h3>配置项读写（core/Theme.php）</h3>
        <p>主题配置与插件配置共用 settings 存储层，key 前缀 <code>theme_{主题名}_</code>（例如当前主题为 default 时，<code>custom_css</code> 实际存储为 <code>theme_default_custom_css</code>）。配置按主题隔离、存在数据库里，不随程序升级或主题文件覆盖而丢失。</p>
        <table>
          <thead><tr><th>方法</th><th>参数</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td><code>Theme::config()</code></td><td>$key, $default=null</td><td>读取<strong>当前主题</strong>配置值（自动加 <code>theme_{主题名}_</code> 前缀）</td></tr>
            <tr><td><code>Theme::setConfig()</code></td><td>array $data（原始键 =&gt; 值）</td><td>批量保存当前主题配置（自动加前缀并转字符串）</td></tr>
            <tr><td><code>Theme::hasSettingsPage()</code></td><td>$name</td><td><code>bool</code> 目录是否含 <code>admin.php</code>（后台「设置」入口是否显示）</td></tr>
          </tbody>
        </table>

        <h3>编写 admin.php（完整示例见 templates/default/admin.php）</h3>
        <p>分发器已输出 <code>adminHeader()</code> / <code>adminFooter()</code>，<code>admin.php</code> 只需：</p>
        <ul>
          <li>开头加访问守卫：<code>&lt;?php if (!defined('APP_VERSION') || !class_exists('Database')) { die('Direct access denied'); } ?&gt;</code>，防止被直接访问执行；</li>
          <li>文件顶部处理 POST 保存：<code>Security::verifyCSRFToken($_POST['csrf_token'] ?? '')</code> 校验 → <code>Theme::setConfig()</code> 保存 → <code>redirect()</code> 回本页（PRG，避免刷新重复提交）；</li>
          <li>输出 <code>&lt;div class="card"&gt;</code> 结构的内容，复用后台 CSS 类（form-group / form-input / btn 等）；表单必须带 <code>name="csrf_token"</code> 隐藏字段（值取 <code>$_SESSION['csrf_token']</code>）；</li>
          <li>读取已存值用 <code>Theme::config()</code>，输出到表单用 <code>Security::e()</code> 转义。</li>
        </ul>
        <pre><code>&lt;?php
// templates/mytheme/admin.php（骨架；完整示例照抄 templates/default/admin.php）
if (!defined('APP_VERSION') || !class_exists('Database')) { die('Direct access denied'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        redirect('/admin/theme.php?name=' . urlencode(Theme::current()) . '&amp;err=' . urlencode('CSRF验证失败'));
    }
    Theme::setConfig([
        'custom_css'  =&gt; Security::cleanString($_POST['custom_css'] ?? '', 50000),
        'footer_code' =&gt; Security::cleanString($_POST['footer_code'] ?? '', 50000),
    ]);
    redirect('/admin/theme.php?name=' . urlencode(Theme::current()) . '&amp;ok=' . urlencode('主题设置已保存'));
}
$customCss  = (string)Theme::config('custom_css', '');
$footerCode = (string)Theme::config('footer_code', '');
?&gt;
&lt;div class="card"&gt;
  &lt;div class="card-header"&gt;&lt;span class="card-title"&gt;主题设置&lt;/span&gt;&lt;/div&gt;
  &lt;form method="POST"&gt;
    &lt;input type="hidden" name="csrf_token" value="&lt;?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?&gt;"&gt;
    &lt;div class="form-group"&gt;
      &lt;label&gt;自定义 CSS&lt;/label&gt;
      &lt;textarea name="custom_css" class="form-input" rows="8"&gt;&lt;?= Security::e($customCss) ?&gt;&lt;/textarea&gt;
      &lt;div class="form-help"&gt;输出到前台 &amp;lt;head&amp;gt;&lt;/div&gt;
    &lt;/div&gt;
    &lt;div class="form-group"&gt;
      &lt;label&gt;页脚统计代码&lt;/label&gt;
      &lt;textarea name="footer_code" class="form-input" rows="4"&gt;&lt;?= Security::e($footerCode) ?&gt;&lt;/textarea&gt;
    &lt;/div&gt;
    &lt;button type="submit" class="btn btn-primary"&gt;保存设置&lt;/button&gt;
  &lt;/form&gt;
&lt;/div&gt;</code></pre>

        <h3>在主题模板中消费配置</h3>
        <p>主题模板（header/footer 等）用 <code>Theme::config()</code> 读取并输出。以默认主题为例：</p>
        <ul>
          <li><code>header.php</code>：在 <code>&lt;/head&gt;</code> 前把 <code>custom_css</code> 包进 <code>&lt;style&gt;</code> 输出（先对内容做 <code>str_ireplace('&lt;/style', '&lt;\/style', ...)</code> 转义，防止提前闭合样式块）；</li>
          <li><code>footer.php</code>：在 <code>&lt;/body&gt;</code> 前输出页脚代码（统计代码用 <code>Security::cleanHtml()</code> 过滤，允许 script 但剔除 on* 事件与危险协议）。</li>
        </ul>
        <div class="tip">
          <div class="tip-title">要点</div>
          <ul>
            <li>配置存数据库（settings 表），后台保存、前台立即生效，程序升级 / 主题覆盖不丢失；</li>
            <li>配置按主题隔离，切换主题互不影响；</li>
            <li>第三方主题开发者复制 <code>templates/default/admin.php</code> 即可快速提供专属设置页。</li>
          </ul>
        </div>
      </section>

    </section>

    <!-- ===== 第四章 插件开发 ===== -->
    <section id="ch4" class="doc-section">
      <h1>第四章 插件开发 <button class="share-anchor" data-anchor="ch4" title="复制章节链接">🔗</button></h1>

      <section id="ch4-1" class="doc-section">
        <h2>4.1 插件目录结构</h2>
        <p>插件放在 <code>plugins/{插件名}/</code> 目录下，目录名即插件名（小写字母/数字/连字符）。一个完整插件可包含以下文件：</p>
        <div class="file-tree">
          <span class="dir">plugins/myplugin/</span><br>
          &nbsp;&nbsp;<span class="file">plugin.json</span> <span class="comment">元数据声明（必需）</span><br>
          &nbsp;&nbsp;<span class="file">include.php</span> <span class="comment">主文件：类/函数定义 + 钩子注册（可选，由 plugin.json 的 main_file 指定）</span><br>
          &nbsp;&nbsp;<span class="file">admin.php</span> <span class="comment">后台管理页：设置+管理一体化（可选；插件目录存在该文件时后台自动显示「管理」按钮）</span><br>
          &nbsp;&nbsp;<span class="file">schema.php</span> <span class="comment">数据库声明：表、字段、默认配置（可选，固定文件名）</span><br>
          &nbsp;&nbsp;<span class="file">api.php</span> <span class="comment">开放 API 接口声明（可选）：需在 plugin.json 声明 api_file 才会被加载，启用后自动注册 /api/open/* 接口并出现在后台「API 密钥」文档（见 4.2 与 data/docs/api-guide.md）</span><br>
          &nbsp;&nbsp;<span class="file">settings.php</span> <span class="comment">插件内部自用页面/片段（可选，按需命名，如 article 插件）</span><br>
          &nbsp;&nbsp;<span class="dir">templates/</span> <span class="comment">插件自带页面模板（可选；用 Theme::renderPlugin() 渲染，站长可在主题里覆写，见 4.10）</span><br>
          &nbsp;&nbsp;<span class="dir">css/</span> <span class="comment">插件样式（可选，Plugin::asset() 引用）</span><br>
          &nbsp;&nbsp;<span class="dir">js/</span> <span class="comment">插件脚本（可选）</span>
        </div>
        <div class="tip">
          <div class="tip-title">加载机制</div>
          <ul>
            <li><strong>include.php</strong>：仅在插件启用时由 <code>Plugin::init()</code>（core/bootstrap.php 调用）加载，用于定义类/函数并注册前台与后台钩子</li>
            <li><strong>admin.php</strong>：通过 <code>/admin/plugin.php?p=插件名</code> 访问。分发器会先校验插件已启用并输出后台公共头尾；由于引导阶段已执行 <code>Plugin::init()</code>，<strong>include.php 中定义的类/函数可直接使用</strong>（分发器不负责加载 include.php，必要时可在 admin.php 顶部 <code>require_once</code> 兜底，参考 notify 插件）</li>
            <li><strong>schema.php</strong>：仅在插件启动（ensureSchema）与卸载（uninstall）时由 <code>Plugin::loadSchema()</code> 加载，返回声明数组</li>
            <li><strong>api.php</strong>：由 <code>core/OpenApi.php</code> 按需加载。插件启用后，其中声明的接口自动注册到 <code>/api/open/*</code>（需 API Key），并自动出现在后台「API 密钥」使用说明；停用后接口失效（返回 403 / 40301）。声明格式与内置参考见 <code>data/docs/plugin-dev.md</code> 与 <code>plugins/article/api.php</code></li>
            <li><strong>config_file（旧式，内置插件不使用）</strong>：旧版曾在 plugin.json 声明 <code>config_file</code>（如 <code>main.php</code>）把设置面板以 Tab 形式嵌入「基础设置」页（钩子 <code>admin_settings_nav</code> / <code>admin_settings_tabs</code>）。该机制仍保留以兼容第三方插件，但<strong>内置插件已统一把设置放入 admin.php</strong>，plugin.json 不再声明 config_file，也不再有 main.php 文件</li>
            <li><strong>未启用的插件完全不加载</strong>，不注册任何钩子、不执行任何代码；其 admin.php 也无法访问</li>
          </ul>
        </div>
        <p>所有 PHP 文件开头建议加安全检查，阻止被直接 URL 访问（各内置插件统一写法）：</p>
        <pre><code>&lt;?php
if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Forbidden');
}</code></pre>
      </section>

      <section id="ch4-2" class="doc-section">
        <h2>4.2 plugin.json</h2>
        <p>每个插件根目录必须有 <code>plugin.json</code>，由 <code>Plugin::getInfo()</code> 读取并与默认值合并：</p>
        <pre><code>{
    "name": "myplugin",
    "title": "我的插件",
    "version": "1.0",
    "author": "你的名字",
    "description": "插件功能描述",
    "main_file": "include.php",
    "schema_file": "schema.php",
    "hooks": ["sidebar_top", "after_footer"],
    "tables": ["mytable"],
    "builtin": true
}</code></pre>
        <table>
          <thead><tr><th>字段</th><th>必填</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td><code>name</code></td><td>是</td><td>插件目录名（必须与文件夹一致），用于启用状态键 <code>plugin_{name}_enabled</code> 与配置前缀</td></tr>
            <tr><td><code>title</code></td><td>是</td><td>显示名称（默认取目录名）</td></tr>
            <tr><td><code>version</code></td><td>否</td><td>版本号（默认 1.0）</td></tr>
            <tr><td><code>author</code></td><td>否</td><td>作者</td></tr>
            <tr><td><code>description</code></td><td>否</td><td>功能描述（后台插件列表展示）</td></tr>
            <tr><td><code>main_file</code></td><td>否</td><td>主文件名（默认 <code>{name}.php</code>，内置插件统一设为 <code>include.php</code>）</td></tr>
            <tr><td><code>config_file</code></td><td>否</td><td><strong>旧式字段（内置插件不使用）</strong>：设置 Tab 面板文件名（如 <code>main.php</code>），仅兼容第三方插件；内置插件设置已统一放入 <code>admin.php</code>，不填即可</td></tr>
            <tr><td><code>api_file</code></td><td>否</td><td>开放 API 声明文件名（如 <code>api.php</code>）。<strong>必须显式声明</strong>，<code>core/OpenApi.php</code> 才会加载它以注册 <code>open/*</code> 接口；未声明一律不加载——防止把"请求处理器"型文件（插件里的 <code>api.php</code> 之类）误当作声明文件 include</td></tr>
            <tr><td><code>config_tab</code></td><td>否</td><td><strong>旧式字段（内置插件不使用）</strong>：设置 Tab 的 ID（默认等于插件名），仅随 config_file 的「设置」按钮兜底使用（admin/plugins.php）</td></tr>
            <tr><td><code>schema_file</code></td><td>否</td><td>信息性字段——系统实际固定读取 <code>schema.php</code>，无需配置</td></tr>
            <tr><td><code>hooks</code></td><td>否</td><td>声明使用的钩子列表（后台插件列表展示，不影响实际注册——注册靠 include.php 中的 <code>Plugin::registerHook()</code>）</td></tr>
            <tr><td><code>tables</code></td><td>否</td><td>声明创建的表名列表（卸载共享表判断的补充来源）</td></tr>
            <tr><td><code>builtin</code></td><td>否</td><td>是否为内置插件（默认 true，后台列表显示「内置」标签）</td></tr>
          </tbody>
        </table>
        <p>注意：插件启用状态不写在 plugin.json 中，而是由系统管理在 settings 表（<code>plugin_{name}_enabled</code>，安装时写入 0）。</p>
      </section>

      <section id="ch4-3" class="doc-section">
        <h2>4.3 schema.php 机制</h2>
        <p><code>schema.php</code> 是插件数据库声明文件，返回一个包含三个部分的数组：</p>
        <pre><code>&lt;?php
return [
    // 1. 独立表：插件启用时自动 CREATE TABLE IF NOT EXISTS
    'tables' =&gt; [
        'mytable' =&gt; "CREATE TABLE IF NOT EXISTS `{prefix}mytable` (
            id INT PRIMARY KEY AUTO_INCREMENT,
            title VARCHAR(200) NOT NULL,
            content TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_title (title)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;",
    ],

    // 2. 向已有表添加字段：插件启用时自动 ALTER TABLE ADD COLUMN（跳过已存在）
    'columns' =&gt; [
        'sites' =&gt; [
            'my_field' =&gt; "VARCHAR(100) DEFAULT '' COMMENT '自定义字段'",
        ],
    ],

    // 3. 默认配置项：插件启用时写入 settings 表（仅当配置项不存在时写入）
    'config' =&gt; [
        'plugin_myplugin_count'  =&gt; '5',
        'plugin_myplugin_enable' =&gt; '1',
    ],
];</code></pre>

        <h3>ensureSchema() 执行流程</h3>
        <p>当插件被启用时，<code>Plugin::setEnabled($name, true)</code> 会自动调用 <code>Plugin::ensureSchema($name)</code>：</p>
        <ol>
          <li><strong>创建独立表</strong>：遍历 <code>tables</code>，通过 <code>information_schema</code> 检查表是否存在，不存在则执行 SQL（<code>{prefix}</code> 占位符替换为实际表前缀）</li>
          <li><strong>添加字段</strong>：遍历 <code>columns</code>，通过 <code>information_schema.columns</code> 检查字段是否存在，不存在则 <code>ALTER TABLE ADD COLUMN</code></li>
          <li><strong>写入配置</strong>：遍历 <code>config</code>，检查 settings 表中是否已存在该 key，不存在则写入默认值</li>
        </ol>
        <div class="tip">
          <div class="tip-title">幂等安全</div>
          <p>所有操作都是幂等的：表已存在则跳过，字段已存在则跳过，配置已存在则跳过。因此重复启用插件不会出错，也不会覆盖用户已修改的配置。</p>
        </div>

        <h3>配置项命名规范</h3>
        <p>插件配置项建议使用 <code>plugin_{插件名}_{配置键}</code> 的命名格式存储在 settings 表中（schema.php 的 <code>config</code> 中直接写完整 key，如 <code>'plugin_myplugin_count'</code>），并配合 <code>Plugin::config('myplugin', 'count', 默认值)</code> 读取——该方法内部即拼接 <code>plugin_{plugin}_{key}</code> 前缀。</p>
        <p>早期插件（如 auto-link、wormhole）曾沿用不带前缀的键名（<code>autolink_enable</code>、<code>wormhole_enable</code> 等），现已全部统一为 <code>plugin_{插件名}_*</code> 前缀（schema.php 声明带前缀键，读写走 <code>Plugin::config()/setConfig()</code>）；存量旧键由 <code>install/upgrade_v2.php</code> 的「配置键迁移」自动复制并清除。新插件请统一使用 <code>plugin_</code> 前缀。</p>
      </section>

      <section id="ch4-4" class="doc-section">
        <h2>4.4 include.php 与钩子注册</h2>
        <p><code>include.php</code> 是插件主文件（<code>main_file</code>），负责定义类/函数并注册钩子：</p>
        <pre><code>&lt;?php
// 安全检查：阻止直接访问（所有插件文件统一写法）
if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Forbidden');
}

/**
 * 输出插件内容（可用 Plugin::config 读取配置）
 */
function myplugin_render(): void
{
    $count = (int)Plugin::config('myplugin', 'count', '5');
    // ... 业务逻辑（可用 Database::query 等核心类）
    echo '&lt;div class="myplugin"&gt;内容&lt;/div&gt;';
}

// 注册前台动作钩子（第 3 个参数为优先级，数字越小越先执行，默认 10）
Plugin::registerHook('sidebar_top', function () {
    myplugin_render();
});

// 注册过滤钩子（返回模式：返回值作为下一个回调的入参）
Plugin::registerHook('filter_title', function ($title) {
    return $title . ' - 我的插件';
});

// 注册后台侧边栏菜单（进入独立管理页 /admin/plugin.php?p=myplugin）
Plugin::registerHook('admin_sidebar', function () {
    $cls = ($GLOBALS['currentPage'] ?? '') === 'myplugin' ? 'active' : '';
    echo '&lt;a href="/admin/plugin.php?p=myplugin" class="nav-item ' . $cls . '"&gt;'
       . '&lt;i class="ti ti-star"&gt;&lt;/i&gt;&lt;span&gt;我的插件&lt;/span&gt;&lt;/a&gt;';
});</code></pre>
        <div class="tip">
          <div class="tip-title">钩子机制关键点</div>
          <ul>
            <li>注册：<code>Plugin::registerHook($hook, $callback, $priority = 10)</code>；执行动作钩子 <code>Plugin::hook($hook, $args = [])</code>；执行过滤钩子 <code>Plugin::filter($hook, $value, $args = [])</code></li>
            <li>模板/页面触发钩子时传入的参数数组会原样展开传给每个回调，例如 <code>Plugin::hook('before_content', [$site])</code> 中回调收到 <code>$site</code>；回调可忽略多余参数</li>
            <li>同一钩子可被多个插件注册，按优先级排序执行；单个回调抛异常只记录 <code>plugin_error</code> 日志，不影响其他回调</li>
            <li><code>Plugin::hasHook($hook)</code> 可判断钩子是否已有注册回调；<code>Plugin::addFilter()</code> 是 <code>registerHook</code> 的语义别名</li>
            <li>echo 的内容会直接输出到页面；事件类钩子（site_submitted 等）回调也可不输出，仅做逻辑处理（参考 notify 插件）</li>
          </ul>
        </div>
        <p>可用钩子全集与参数见 3.5 节。</p>
      </section>

      <section id="ch4-5" class="doc-section">
        <h2>4.5 后台设置与保存（admin.php 一体化）</h2>
        <p><strong>统一约定（内置插件）：设置不再以 Tab 形式嵌入「基础设置」页，而是与管理功能合并，全部写在 <code>admin.php</code> 中</strong>——一个插件 = 一个独立后台页（<code>/admin/plugin.php?p=插件名</code>），页面内同时完成设置与管理；<code>include.php</code> 只负责函数/类定义与钩子注册。旧式 <code>config_file</code>（<code>main.php</code> 设置 Tab）机制仅供第三方插件兼容，新插件不要使用（见 4.1/4.2）。</p>
        <p><strong>可选：给设置型插件在「基础设置」页放一个直达链接。</strong>基础设置页的 Tab 导航行中，与「基础信息 / 修改密码」并排显示插件入口，样式一致（class <code>settings-tab</code>）；插件在 include.php 注册 <code>admin_settings_links</code> 钩子，输出一个跳转到本插件管理页的链接即可（设置仍在本插件的 admin.php，不嵌入 Tab）：</p>
        <pre><code>// include.php 中
Plugin::registerHook('admin_settings_links', function () {
    echo '&lt;a class="settings-tab" href="/admin/plugin.php?p=myplugin"&gt;&lt;i class="ti ti-settings"&gt;&lt;/i&gt; 我的插件设置&lt;/a&gt;';
});</code></pre>
        <p><code>admin.php</code> 推荐骨架：GET 渲染页面 + POST 处理保存，表单提交到本页自身，消息提示用核心函数 <code>adminAlert()</code>：</p>
        <pre><code>&lt;?php
// 安全检查（阻止直接访问）
if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Forbidden');
}

// 消息提示：GET ok/err（保存后 redirect 回来时展示）
$msg = '';
$msgType = 'success';
if (isset($_GET['ok'])) {
    $msg = Security::cleanString($_GET['ok']);
} elseif (isset($_GET['err'])) {
    $msg = Security::cleanString($_GET['err']);
    $msgType = 'error';
}

// ========== POST：保存设置（插件自治） ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        redirect('/admin/plugin.php?p=myplugin&err=' . urlencode('CSRF验证失败'));
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'save_settings') {
        try {
            Plugin::setConfig('myplugin', 'count', (string)(int)($_POST['plugin_myplugin_count'] ?? 5));
            if (class_exists('Logger')) {
                Logger::log('admin_setting', '修改 myplugin 设置 admin_id=' . ($_SESSION['admin_id'] ?? '?') . ' IP=' . Security::getClientIP());
            }
            // 保存成功：redirect 回本页并提示
            redirect('/admin/plugin.php?p=myplugin&ok=' . urlencode('设置已保存'));
        } catch (\Exception $e) {
            redirect('/admin/plugin.php?p=myplugin&err=' . urlencode('保存失败: ' . $e->getMessage()));
        }
    }
}

// ========== GET：渲染管理页 ==========
$count = (int)Plugin::config('myplugin', 'count', '5');
if ($msg) { adminAlert($msg, $msgType); }
?&gt;
&lt;div class="card"&gt;
  &lt;div class="card-header"&gt;&lt;span class="card-title"&gt;我的插件&lt;/span&gt;&lt;/div&gt;
  &lt;div style="padding:20px;"&gt;
    &lt;form method="POST" action="/admin/plugin.php?p=myplugin"&gt;
      &lt;input type="hidden" name="csrf_token" value="&lt;?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?&gt;"&gt;
      &lt;input type="hidden" name="action" value="save_settings"&gt;

      &lt;div class="form-group"&gt;
        &lt;label&gt;显示数量&lt;/label&gt;
        &lt;input type="number" class="form-input" name="plugin_myplugin_count"
               value="&lt;?= Security::eAttr($count) ?&gt;"&gt;
      &lt;/div&gt;

      &lt;div class="text-right"&gt;
        &lt;button type="submit" class="btn btn-primary"&gt;保存&lt;/button&gt;
      &lt;/div&gt;
    &lt;/form&gt;
  &lt;/div&gt;
&lt;/div&gt;</code></pre>
        <div class="tip">
          <div class="tip-title">插件自治约定（重要）</div>
          <ul>
            <li>插件设置完全归属插件自身：设置表单与保存逻辑<strong>都在插件的 <code>admin.php</code> 内完成</strong>，表单 POST 到 <code>/admin/plugin.php?p=插件名</code>（本页自身），必须带 <code>csrf_token</code>、<code>action=save_settings</code>；页内做 CSRF 校验后保存并 redirect 回 <code>/admin/plugin.php?p=插件名&amp;ok=...</code>（参考 notify/submit/ad/auto-link 插件）</li>
            <li>程序核心 <code>admin/settings.php</code> 的 <code>switch ($section)</code> <strong>只保留核心 case（general / rewrite / sitemap / password）</strong>，不再包含任何插件的保存逻辑——插件卸载/更新不再依赖程序本体</li>
            <li>保存时用 <code>Plugin::setConfig('myplugin', 'count', $value)</code>（等价写入 <code>plugin_myplugin_count</code>），或 <code>$settingsModel-&gt;setMany([...])</code></li>
            <li>页面样式沿用后台 <code>card / card-header / card-title / form-group / form-input / text-right / btn btn-primary</code> 等类；成功/失败提示统一用核心函数 <code>adminAlert($msg, $type)</code>；分发器已输出 <code>adminHeader()</code>/<code>adminFooter()</code>，<code>admin.php</code> 只需输出内容，不要自行输出页面骨架</li>
            <li>分发器 <code>admin/plugin.php</code> 不会自动 include <code>include.php</code>：若 admin.php 用到 include.php 里定义的类/函数，可在文件顶部 <code>require_once __DIR__ . '/include.php'</code> 兜底（启用状态下 <code>Plugin::init()</code> 已加载过，require_once 为无副作用的保险，参考 notify 插件）</li>
            <li><strong>功能开关语义：插件是程序的附加能力——插件关闭/卸载后，该功能整体消失</strong>。推荐做法是「插件自治」：页面走 <code>rewrite_routes</code> + <code>route_dispatch</code> 自己注册、自己渲染，插件一停用路由随即消失、访问自然 404，<strong>核心里不需要留任何一行关于它的代码</strong>（2026-09-20 起 wormhole / article / multiuser 均已改成这种方式）；API 端点未启用返回 403/透明 GIF（<code>api/index.php</code> 的 pluginGuardedEndpoints）；Sitemap 是否收录某页面交给 <code>sitemap_urls</code> 钩子决定。核心引擎类（Rewrite/SitemapModel 等）不随管理面板插件开关变化。</li>
          </ul>
        </div>
      </section>

      <section id="ch4-6" class="doc-section">
        <h2>4.6 Plugin 类 API</h2>
        <p>以下为 <code>core/Plugin.php</code> 的全部公开静态方法（插件代码与模板中均可调用）：</p>
        <table>
          <thead><tr><th>方法</th><th>参数</th><th>返回 / 说明</th></tr></thead>
          <tbody>
            <tr><td><code>Plugin::init()</code></td><td>无</td><td>初始化：扫描并加载全部<strong>已启用</strong>插件的 include.php（及旧式 config_file；bootstrap 自动调用，勿手动重复调用）</td></tr>
            <tr><td><code>Plugin::scan()</code></td><td>无</td><td><code>array</code> 扫描 plugins/ 下所有含 plugin.json 的插件 [name =&gt; info]（含 enabled/dir 等）</td></tr>
            <tr><td><code>Plugin::getInfo()</code></td><td>$name</td><td><code>?array</code> 插件元数据（无 plugin.json 返回 null）</td></tr>
            <tr><td><code>Plugin::isEnabled()</code></td><td>$name</td><td><code>bool</code> 检查 <code>plugin_{name}_enabled</code> 是否为 1</td></tr>
            <tr><td><code>Plugin::setEnabled()</code></td><td>$name, $enabled</td><td>启停插件（启动时自动 <code>ensureSchema()</code>）</td></tr>
            <tr><td><code>Plugin::ensureSchema()</code></td><td>$name</td><td>安装数据库结构：建表 / 加字段 / 写默认配置（幂等）</td></tr>
            <tr><td><code>Plugin::loadSchema()</code></td><td>$name</td><td><code>array</code> 加载 schema.php，返回 ['tables','columns','config']</td></tr>
            <tr><td><code>Plugin::ensureTables()</code></td><td>$name</td><td>旧接口别名（内部转发 ensureSchema，已弃用）</td></tr>
            <tr><td><code>Plugin::uninstall()</code></td><td>$name</td><td><code>array</code> 卸载：停用 + 删自建表（共享表跳过）+ 删字段 + 清配置 + <strong>删插件目录</strong>，返回 ['success','dropped_tables','dropped_columns','cleared_keys','deleted_dir']</td></tr>
            <tr><td><code>Plugin::getEnabledPlugins()</code></td><td>无</td><td><code>array</code> 所有已启用插件 [name =&gt; info]</td></tr>
            <tr><td><code>Plugin::registerHook()</code></td><td>$hook, $callback, $priority=10</td><td>注册钩子回调（动作/过滤通用）</td></tr>
            <tr><td><code>Plugin::addFilter()</code></td><td>$hook, $callback, $priority=10</td><td>registerHook 的语义别名</td></tr>
            <tr><td><code>Plugin::hook()</code></td><td>$hook, $args=[]</td><td>执行动作钩子：按优先级依次调用回调并输出</td></tr>
            <tr><td><code>Plugin::filter()</code></td><td>$hook, $value, $args=[]</td><td><code>mixed</code> 执行过滤钩子：值链式经过所有回调后返回</td></tr>
            <tr><td><code>Plugin::hasHook()</code></td><td>$hook</td><td><code>bool</code> 钩子是否已有注册回调</td></tr>
            <tr><td><code>Plugin::config()</code></td><td>$plugin, $key, $default=null</td><td>读取插件配置（拼接 <code>plugin_{plugin}_{key}</code>）</td></tr>
            <tr><td><code>Plugin::setConfig()</code></td><td>$plugin, $key, $value</td><td>写入插件配置</td></tr>
            <tr><td><code>Plugin::getDir()</code></td><td>$name</td><td><code>string</code> 插件目录绝对路径</td></tr>
            <tr><td><code>Plugin::asset()</code></td><td>$plugin, $file</td><td><code>string</code> 插件资源 URL（/plugins/{plugin}/{file}）</td></tr>
            <tr><td><code>Plugin::clearCache()</code></td><td>无</td><td>清除扫描缓存（后台启停/卸载后调用）</td></tr>
          </tbody>
        </table>
        <p>数据库与安全的通用调用（插件内最常用）：<code>Database::table('表名')</code>（带前缀表名）、<code>Database::query()</code> / <code>queryOne()</code> / <code>execute()</code> / <code>insert()</code> / <code>scalar()</code>、<code>Security::e()</code> / <code>eAttr()</code> / <code>eTextarea()</code> / <code>cleanString()</code> / <code>cleanHtml()</code> / <code>normalizeHtml()</code> / <code>int()</code>、<code>setting()</code> / <code>Rewrite::url()</code>。</p>
      </section>

      <section id="ch4-7" class="doc-section">
        <h2>4.7 共享表与卸载</h2>
        <p>当多个插件声明同一张表时，系统会智能处理（例如：A、B 两个插件都声明了同一张表，卸载 A 时会检测到 B 仍在声明，从而跳过删表；仅当所有声明该表的插件都卸载时才真正 DROP）：</p>
        <ul>
          <li><strong>启动时</strong>：<code>ensureSchema()</code> 使用 <code>CREATE TABLE IF NOT EXISTS</code>，重复执行安全</li>
          <li><strong>卸载时</strong>：<code>Plugin::uninstall()</code> 通过 <code>getPluginsDeclaringTable()</code> 检查是否还有其他插件（无论启用与否）声明该表（schema.php tables + plugin.json tables 均计入）。只要有，就跳过删表</li>
          <li><strong>全部卸载时</strong>：当最后一个声明该表的插件被卸载时，才真正执行 <code>DROP TABLE</code></li>
        </ul>
        <p><code>Plugin::uninstall($name)</code> 的完整流程与返回：</p>
        <ol>
          <li>停用插件（<code>plugin_{name}_enabled = 0</code>）</li>
          <li>删除自建表（智能处理共享表，见上）</li>
          <li>删除 schema.php <code>columns</code> 声明添加到已有表的字段（<code>ALTER TABLE DROP COLUMN</code>）</li>
          <li>清除配置：删除 <code>plugin_{name}_%</code> 前缀通配命中项 + schema.php <code>config</code> 声明的 key</li>
          <li>清除扫描缓存，写 <code>plugin_uninstall</code> 频道日志</li>
          <li><strong>删除整个插件目录</strong>（v1.9 起的行为，见下方警告）</li>
          <li>返回 <code>['success' =&gt; bool, 'dropped_tables' =&gt; [], 'dropped_columns' =&gt; [], 'cleared_keys' =&gt; int, 'deleted_dir' =&gt; bool]</code>（后台插件管理页据此展示结果）</li>
        </ol>
        <div class="tip warning">
          <div class="tip-title">卸载 ≠ 停用</div>
          <p><strong>卸载会连插件目录一起删除</strong>（停用 + 删自建表 + 删字段 + 清配置 + 删目录），
          <strong>全部不可恢复</strong>。只想临时关闭、以后还要启用，请用「停用」（停用保留文件与数据）。
          卸载前请自行备份插件目录。</p>
        </div>
      </section>

      <section id="ch4-8" class="doc-section">
        <h2>4.8 实战案例：每日一言插件</h2>
        <p>下面创建一个完整的「每日一言」插件，展示从 plugin.json 到 schema.php、include.php、admin.php 的完整开发流程。</p>
        <p>功能：前台侧边栏显示每日一条名言，后台可管理名言列表和显示设置。</p>

        <h3>4.8.1 创建目录</h3>
        <pre><code>plugins/daily-quote/
    plugin.json
    schema.php
    include.php
    admin.php   &lt;!-- 设置 + 管理一体化（无 main.php） --&gt;</code></pre>

        <h3>4.8.2 plugin.json</h3>
        <pre><code>{
    "name": "daily-quote",
    "title": "每日一言",
    "version": "1.0",
    "author": "懒人导航",
    "description": "前台侧边栏显示每日名言，后台可管理名言列表。",
    "main_file": "include.php",
    "schema_file": "schema.php",
    "hooks": ["sidebar_bottom", "admin_sidebar"],
    "tables": ["quotes"],
    "builtin": false
}</code></pre>

        <h3>4.8.3 schema.php</h3>
        <p>声明一张独立的 <code>quotes</code> 表和 2 个默认配置项：</p>
        <pre><code>&lt;?php
/**
 * 每日一言插件 - 数据库声明
 * 启用插件时自动创建 quotes 表并写入默认配置
 */

return [
    // 独立表
    'tables' =&gt; [
        'quotes' =&gt; "CREATE TABLE IF NOT EXISTS `{prefix}quotes` (
            id INT PRIMARY KEY AUTO_INCREMENT,
            content VARCHAR(500) NOT NULL COMMENT '名言内容',
            author VARCHAR(100) DEFAULT '' COMMENT '作者',
            status TINYINT DEFAULT 1 COMMENT '状态(1=启用,0=禁用)',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='每日言表';",
    ],

    // 向已有表添加字段（无）
    'columns' =&gt; [],

    // 默认配置项
    'config' =&gt; [
        'plugin_daily-quote_count'    =&gt; '1',
        'plugin_daily-quote_template' =&gt; 'card',
    ],
];</code></pre>
        <div class="tip">
          <div class="tip-title">说明</div>
          <ul>
            <li><code>{prefix}</code> 占位符在执行时被替换为实际表前缀（如 <code>nav_</code>）</li>
            <li>配置项 key 使用 <code>plugin_{插件名}_{配置键}</code> 格式</li>
            <li>表和字段声明中包含 <code>COMMENT</code> 方便数据库管理</li>
          </ul>
        </div>

        <h3>4.8.4 include.php</h3>
        <p>定义 Model 类、注册前台钩子和后台侧边栏入口：</p>
        <pre><code>&lt;?php
/**
 * 每日一言插件 - 主文件
 */

if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Forbidden');
}

/**
 * 每日一言模型
 */
class DailyQuoteModel
{
    /**
     * 获取随机名言
     */
    public function getRandom(int $limit = 1): array
    {
        $tbl = Database::table('quotes');
        return Database::query(
            "SELECT * FROM {$tbl} WHERE status = 1 ORDER BY RAND() LIMIT ?",
            [$limit]
        );
    }

    /**
     * 获取全部名言
     */
    public function getAll(): array
    {
        $tbl = Database::table('quotes');
        return Database::query("SELECT * FROM {$tbl} ORDER BY id DESC");
    }

    /**
     * 创建名言
     */
    public function create(string $content, string $author = ''): int
    {
        $tbl = Database::table('quotes');
        return Database::insert(
            "INSERT INTO {$tbl} (content, author) VALUES (?, ?)",
            [Security::cleanString($content, 500), Security::cleanString($author, 100)]
        );
    }

    /**
     * 删除名言
     */
    public function delete(int $id): bool
    {
        $tbl = Database::table('quotes');
        return Database::execute("DELETE FROM {$tbl} WHERE id = ?", [$id]) &gt; 0;
    }

    /**
     * 切换状态
     */
    public function toggleStatus(int $id): bool
    {
        $tbl = Database::table('quotes');
        return Database::execute(
            "UPDATE {$tbl} SET status = 1 - status WHERE id = ?",
            [$id]
        ) &gt; 0;
    }
}

// ========== 钩子注册 ==========

// 前台侧边栏：显示每日一言
Plugin::registerHook('sidebar_bottom', function () {
    $count = (int)Plugin::config('daily-quote', 'count', '1');
    $model = new DailyQuoteModel();
    $quotes = $model-&gt;getRandom($count);

    if (empty($quotes)) {
        return;
    }
    ?&gt;
    &lt;div class="daily-quote-widget" style="margin-top:16px;padding:12px;border-radius:8px;background:#f0f4ff;"&gt;
        &lt;div style="font-size:13px;color:#999;margin-bottom:8px;"&gt;
            &lt;i class="ti ti-quote"&gt;&lt;/i&gt; 每日一言
        &lt;/div&gt;
        &lt;?php foreach ($quotes as $q): ?&gt;
        &lt;div class="quote-item" style="margin-bottom:8px;"&gt;
            &lt;p style="font-size:14px;color:#333;line-height:1.6;"&gt;
                &lt;?= Theme::e($q['content']) ?&gt;
            &lt;/p&gt;
            &lt;?php if (!empty($q['author'])): ?&gt;
            &lt;p style="font-size:12px;color:#999;text-align:right;"&gt;
                —— &lt;?= Theme::e($q['author']) ?&gt;
            &lt;/p&gt;
            &lt;?php endif; ?&gt;
        &lt;/div&gt;
        &lt;?php endforeach; ?&gt;
    &lt;/div&gt;
    &lt;?php
});

// 后台侧边栏：注入管理入口
Plugin::registerHook('admin_sidebar', function () {
    $cls = ($GLOBALS['currentPage'] ?? '') === 'daily-quote' ? 'active' : '';
    echo '&lt;a href="/admin/plugin.php?p=daily-quote" class="nav-item ' . $cls . '"&gt;'
       . '&lt;i class="ti ti-quote"&gt;&lt;/i&gt;&lt;span&gt;每日一言&lt;/span&gt;&lt;/a&gt;';
});</code></pre>

        <h3>4.8.5 admin.php（设置 + 管理一体化，完整代码）</h3>
        <p>统一约定下<strong>没有 main.php</strong>：设置表单、保存分支与名言管理都在同一个 <code>admin.php</code> 内——页面顶部是「显示数量」设置卡片，下方是添加/列表卡片，POST 统一按 <code>action</code> 分发：</p>
        <pre><code>&lt;?php
/**
 * 每日一言插件 - 后台管理页（设置 + 管理一体化）
 * 由 /admin/plugin.php?p=daily-quote 分发进入（分发器已校验启用并输出后台头尾）
 */

if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Forbidden');
}

$model = new DailyQuoteModel();

// 消息提示：GET ok/err 或 POST 处理结果
$msg = '';
$msgType = 'success';
if (isset($_GET['ok'])) {
    $msg = Security::cleanString($_GET['ok']);
} elseif (isset($_GET['err'])) {
    $msg = Security::cleanString($_GET['err']);
    $msgType = 'error';
}

// ========== POST：保存设置 / 添加 / 删除 / 切换状态 ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        redirect('/admin/plugin.php?p=daily-quote&err=' . urlencode('CSRF验证失败'));
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'save_settings') {
        try {
            Plugin::setConfig('daily-quote', 'count', (string)max(1, min(10, Security::int($_POST['plugin_daily-quote_count'] ?? 1))));
            if (class_exists('Logger')) {
                Logger::log('admin_setting', "修改每日一言设置 admin_id=" . ($_SESSION['admin_id'] ?? '?') . " IP=" . Security::getClientIP());
            }
            // 保存成功：redirect 回本页并提示
            redirect('/admin/plugin.php?p=daily-quote&ok=' . urlencode('设置已保存'));
        } catch (\Exception $e) {
            redirect('/admin/plugin.php?p=daily-quote&err=' . urlencode('保存失败: ' . $e->getMessage()));
        }
    } elseif ($action === 'create') {
        $model-&gt;create($_POST['content'] ?? '', $_POST['author'] ?? '');
        $msg = '添加成功';
    } elseif ($action === 'delete') {
        $model-&gt;delete((int)($_POST['id'] ?? 0));
        $msg = '删除成功';
    } elseif ($action === 'toggle') {
        $model-&gt;toggleStatus((int)($_POST['id'] ?? 0));
    }
}

// ========== GET：渲染页面 ==========
$count = (int)Plugin::config('daily-quote', 'count', '1');
$quotes = $model-&gt;getAll();
if ($msg) { adminAlert($msg, $msgType); }
?&gt;

&lt;!-- 1. 设置卡片：侧边栏显示数量 --&gt;
&lt;div class="card"&gt;
  &lt;div class="card-header"&gt;&lt;span class="card-title"&gt;每日一言设置&lt;/span&gt;&lt;/div&gt;
  &lt;div style="padding:20px;"&gt;
    &lt;form method="POST" action="/admin/plugin.php?p=daily-quote"&gt;
      &lt;input type="hidden" name="csrf_token" value="&lt;?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?&gt;"&gt;
      &lt;input type="hidden" name="action" value="save_settings"&gt;
      &lt;div class="form-group"&gt;
        &lt;label&gt;显示数量&lt;/label&gt;
        &lt;input type="number" class="form-input" name="plugin_daily-quote_count" min="1" max="10"
               value="&lt;?= Security::eAttr($count) ?&gt;"&gt;
        &lt;p class="form-help"&gt;侧边栏每次显示几条名言&lt;/p&gt;
      &lt;/div&gt;
      &lt;div class="text-right"&gt;
        &lt;button type="submit" class="btn btn-primary"&gt;保存设置&lt;/button&gt;
      &lt;/div&gt;
    &lt;/form&gt;
  &lt;/div&gt;
&lt;/div&gt;

&lt;!-- 2. 添加名言卡片 --&gt;
&lt;div class="card" style="margin-top:16px;"&gt;
  &lt;div class="card-header"&gt;&lt;span class="card-title"&gt;添加名言&lt;/span&gt;&lt;/div&gt;
  &lt;div style="padding:20px;"&gt;
    &lt;form method="POST" action="/admin/plugin.php?p=daily-quote"&gt;
      &lt;input type="hidden" name="csrf_token" value="&lt;?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?&gt;"&gt;
      &lt;input type="hidden" name="action" value="create"&gt;
      &lt;div class="form-group"&gt;
        &lt;label&gt;内容&lt;/label&gt;
        &lt;textarea name="content" class="form-textarea" rows="3" required&gt;&lt;/textarea&gt;
      &lt;/div&gt;
      &lt;div class="form-group"&gt;
        &lt;label&gt;作者（可选）&lt;/label&gt;
        &lt;input type="text" class="form-input" name="author"&gt;
      &lt;/div&gt;
      &lt;button type="submit" class="btn btn-primary"&gt;添加&lt;/button&gt;
    &lt;/form&gt;
  &lt;/div&gt;
&lt;/div&gt;

&lt;!-- 3. 名言列表卡片 --&gt;
&lt;div class="card" style="margin-top:16px;"&gt;
  &lt;div class="card-header"&gt;&lt;span class="card-title"&gt;名言列表&lt;/span&gt;&lt;/div&gt;
  &lt;table&gt;
    &lt;thead&gt;&lt;tr&gt;&lt;th&gt;ID&lt;/th&gt;&lt;th&gt;内容&lt;/th&gt;&lt;th&gt;作者&lt;/th&gt;&lt;th&gt;状态&lt;/th&gt;&lt;th&gt;操作&lt;/th&gt;&lt;/tr&gt;&lt;/thead&gt;
    &lt;tbody&gt;
    &lt;?php foreach ($quotes as $q): ?&gt;
      &lt;tr&gt;
        &lt;td&gt;&lt;?= (int)$q['id'] ?&gt;&lt;/td&gt;
        &lt;td&gt;&lt;?= Security::e($q['content']) ?&gt;&lt;/td&gt;
        &lt;td&gt;&lt;?= Security::e($q['author']) ?&gt;&lt;/td&gt;
        &lt;td&gt;&lt;?= $q['status'] ? '启用' : '禁用' ?&gt;&lt;/td&gt;
        &lt;td&gt;
          &lt;form method="POST" style="display:inline"&gt;
            &lt;input type="hidden" name="csrf_token" value="&lt;?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?&gt;"&gt;
            &lt;input type="hidden" name="action" value="delete"&gt;
            &lt;input type="hidden" name="id" value="&lt;?= (int)$q['id'] ?&gt;"&gt;
            &lt;button type="submit" class="btn btn-sm" onclick="return confirm('确认删除?')"&gt;删除&lt;/button&gt;
          &lt;/form&gt;
        &lt;/td&gt;
      &lt;/tr&gt;
    &lt;?php endforeach; ?&gt;
    &lt;/tbody&gt;
  &lt;/table&gt;
&lt;/div&gt;</code></pre>
        <div class="tip">
          <div class="tip-title">关键点</div>
          <ul>
            <li>分发器 <code>admin/plugin.php</code> 已输出后台头尾并校验插件启用；页面不要输出 <code>adminHeader()</code>/<code>adminFooter()</code></li>
            <li>保存设置用 <code>Plugin::setConfig()</code> 后 redirect 回本页带 <code>ok</code>；增删改用 <code>$msg</code> + <code>adminAlert()</code> 原地提示，两种消息模式都在同一个文件里（参考 4.5 节「插件自治约定」）</li>
            <li>管理入口：include.php 里已用 <code>admin_sidebar</code> 钩子注册侧边栏菜单（见 4.8.4），插件管理页也会自动显示「管理」按钮</li>
          </ul>
        </div>

        <h3>4.8.7 启动插件</h3>
        <ol>
          <li>将 <code>daily-quote</code> 目录放入 <code>plugins/</code></li>
          <li>进入后台「插件管理」，找到「每日一言」</li>
          <li>点击「启动」——系统自动创建 <code>quotes</code> 表、写入 2 条默认配置、加载插件代码</li>
          <li>前台首页侧边栏底部出现每日一言</li>
          <li>后台侧边栏或插件管理页进入「每日一言」管理入口（<code>/admin/plugin.php?p=daily-quote</code>），可添加/删除名言，并可修改「显示数量」设置（设置与保存都在 admin.php 内，见 4.8.5、4.5）</li>
        </ol>
        <div class="tip success">
          <div class="tip-title">完整流程回顾</div>
          <p>这个案例展示了插件开发的完整流程：<code>plugin.json</code> 声明元数据 → <code>schema.php</code> 声明数据库 → <code>include.php</code> 定义业务逻辑和钩子 → <code>admin.php</code> 后台管理页（设置+管理一体化）。启用后自动安装，卸载后自动清理。</p>
        </div>
      </section>

      <section id="ch4-9" class="doc-section">
        <h2>4.9 插件自定义路由（伪静态）</h2>
        <p>插件可以注册<strong>自己的前台页面路由</strong>，获得与核心页面一致的伪静态 URL（如 <code>/myplugin/5/</code>）。注册后<strong>解析、URL 生成、后台伪静态设置表单项三处自动生效</strong>，且 dynamic / rewrite / index 三种 URL 模式自动适配，服务器规则无需改动（catch-all 已把未知路径转给 <code>index.php</code>）。插件停用后路由与后台设置项自动消失（已保存的格式保留，重新启用即恢复）。</p>
        <p>只需要在 <code>include.php</code> 中注册两个过滤器：</p>
        <pre><code>// 1. 注册 URL 格式（占位符支持 {%slug%}/{%id%}/{%page%}/{%q%}）
Plugin::addFilter('rewrite_routes', function ($routes) {
    $routes['myplugin'] = [
        'format' =&gt; 'myplugin/{%id%}/',    // URL 格式（默认值，站长可在后台改）
        'page'   =&gt; 'myplugin_detail',     // 路由参数 page 标识（分发依据，见第 2 步）
        'label'  =&gt; '我的插件页',            // 后台伪静态设置表单显示名
        'placeholders' =&gt; '{%id%} = 数据ID', // 表单提示（可选）
        'group'  =&gt; '我的插件名',            // 后台伪静态设置页的分组标题（同组路由折叠在一个标题下，可选）
    ];
    return $routes;
});

// 2. 认领页面渲染（核心 switch 未命中的 page 会交给插件）
Plugin::addFilter('route_dispatch', function ($handled, $route) {
    if ($handled) return $handled;           // 已有插件认领则跳过
    if (($route['page'] ?? '') === 'myplugin_detail') {
        $id = (int)($route['id'] ?? 0);      // 占位符捕获值在 $route 里
        // ... 查数据、渲染页面（echo 输出或 Theme::render）
        return true;                          // 返回 true = 已认领
    }
    return null;                              // 不认识就交回（最终 404）
});</code></pre>
        <h3>生成 URL</h3>
        <pre><code>Rewrite::url('myplugin', ['id' =&gt; 5]);
// rewrite 模式  → /myplugin/5/
// dynamic 模式  → /index.php?route=myplugin&amp;id=5
// index 模式    → /index.php/myplugin/5/</code></pre>
        <p>插件路由的额外参数（分页、tab、提示语等）会自动追加为查询串（如 <code>/ucenter/wallet/?page=2</code>）；核心路由仍只透传 page/sort。</p>
        <h3>注册字段说明</h3>
        <table>
          <thead><tr><th>字段</th><th>必填</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td><code>format</code></td><td>是</td><td>URL 格式，支持 <code>{%slug%}</code>（字母数字_-）、<code>{%id%}</code>（数字）、<code>{%page%}</code>（数字）、<code>{%q%}</code>（不含斜杠）占位符；不能为空（会劫持首页）</td></tr>
            <tr><td><code>page</code></td><td>是</td><td>路由参数 <code>page</code> 标识，需全局唯一（建议加插件前缀），<code>route_dispatch</code> 据此认领</td></tr>
            <tr><td><code>label</code></td><td>否</td><td>后台「伪静态设置」表单显示名（默认取 key）</td></tr>
            <tr><td><code>placeholders</code></td><td>否</td><td>表单可用变量提示文案</td></tr>
            <tr><td><code>group</code></td><td>否</td><td>后台伪静态设置页的分组标题。同插件的多个路由会折叠在同一个「分组标题」下，默认收起、点击标题展开；不填则归入「其他插件」分组</td></tr>
          </tbody>
        </table>
        <div class="tip">
          <div class="tip-title">规则与防护</div>
          <ul>
            <li>核心固定路由 key（<code>home</code> / <code>category</code> / <code>category_page</code> / <code>site</code> / <code>search</code> / <code>submit</code>）<strong>不允许插件覆盖</strong>；key 与 page 名会做字符白名单过滤</li>
            <li>站长在后台「伪静态设置」里自定义的格式优先于插件默认 format（存储为 <code>url_format_{key}</code>）</li>
            <li>后台设置页按插件分组折叠展示：「核心页面」默认展开，各插件一组（标题为 <code>group</code>）默认收起，点击标题展开设置；插件停用后其分组自动消失</li>
            <li>固定路径（无占位符，如 <code>ucenter/</code>）优先匹配；带占位符的按格式长度降序匹配（长格式优先，避免误吞）</li>
            <li><code>route_dispatch</code> 回调务必先判断 <code>$handled</code> 再判断自己的 page，返回 true 才算认领，避免多插件冲突</li>
            <li>页面渲染前建议自行做参数校验（如 id 不存在 → 输出 404 页面）</li>
          </ul>
        </div>
        <h3>参考实现（内置代码）</h3>
        <ul>
          <li><code>plugins/article/include.php</code>：固定路径（<code>articles/</code>）+ 带占位符（<code>article/{%id%}/</code>）混合注册，key 与核心一致实现无缝兼容</li>
          <li><code>plugins/multiuser/include.php</code>：批量注册多个路由（<code>/user/login/</code>、<code>/ucenter/</code>、<code>/ucenter/{模块}/</code>），<code>route_dispatch</code> 认领后转交统一控制器；同时保留旧 query 参数入口做兼容</li>
          <li><code>plugins/wormhole/include.php</code>：最简单的单固定路径注册（submit 原属此类，已收归核心）</li>
        </ul>
        <h3>页面怎么渲染：插件自带模板 + 错误出口</h3>
        <p>认领了路由之后，页面 HTML 用<strong>插件自己的模板</strong>渲染，不要用 <code>Theme::render()</code>
        （它只认 <code>templates/</code> 目录，找不到就报 500）：</p>
        <pre><code>// 模板放插件目录：plugins/myplugin/templates/detail.php
Theme::renderPlugin('myplugin', 'detail', ['id' =&gt; $id, 'rows' =&gt; $rows]);</code></pre>
        <p>查找顺序：<strong>当前主题覆写 → default 主题覆写 → 主题根目录同名文件（老约定兼容）→ 插件自带</strong>。
        也就是站长想改外观时，只要在自己主题里放 <code>templates/{主题}/plugins/myplugin/detail.php</code>，
        <strong>插件永远不该要求站长往主题目录里拷文件</strong>。插件名与模板名会做白名单校验（防路径穿越）。</p>
        <p>参数不对要返回错误页时，用核心出口，别自己手写 <code>http_response_code</code>：</p>
        <pre><code>if (!$row) {
    Route::abort(404, '内容不存在');   // 输出错误页并结束请求，与核心错误页表现一致
}</code></pre>
      </section>

      <section id="ch4-10" class="doc-section">
        <h2>4.10 插件模板、样式与 API 契约</h2>
        <p>前三节解决「插件怎么造页面」。这一节解决最后一公里：<strong>模板归谁、样式归谁、哪些接口能放心用</strong>。
        这几条是 2026-09-20 定下的规矩，目标只有一个 —— <strong>核心不认识任何插件</strong>。</p>

        <h3>规矩一：模板和样式都归插件自己</h3>
        <table>
          <thead><tr><th>东西</th><th>放哪儿 / 怎么给</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td>页面模板</td><td><code>plugins/{插件}/templates/{模板}.php</code>，用 <code>Theme::renderPlugin()</code> 渲染</td><td>站长想改外观：放 <code>templates/{主题}/plugins/{插件}/{模板}.php</code> 覆写</td></tr>
            <tr><td>模块样式</td><td>注册 <code>module_styles</code> 过滤器追加 CSS 文本</td><td>核心基础样式只保留通用 class（<code>.nav-module</code> 系列），插件专属 class 自带样式，停用即消失</td></tr>
            <tr><td>静态资源</td><td><code>plugins/{插件}/css|js/</code>，用 <code>Plugin::asset()</code> 引用</td><td>不要用硬编码 <code>/plugins/...</code> 路径</td></tr>
          </tbody>
        </table>
        <pre><code>// 插件专属 class 的样式由插件自己带过来
Plugin::addFilter('module_styles', function ($css) {
    return $css . '.myplugin-item{display:flex;gap:8px;}'
               . '.myplugin-item:hover{color:#3b82f6;}';
});</code></pre>
        <div class="tip">
          <div class="tip-title">反面教材</div>
          <p>曾经文章插件的 <code>.nav-module-article</code> 样式、虫洞入口链接都写死在核心里。
          结果核心必须知道「世界上有个文章插件 / 虫洞插件」，删掉插件后这些残留还赖在核心不走。
          现在它们全部归插件所有，核心里一行都不剩。</p>
        </div>

        <h3>规矩二：只用「稳定」那一栏的接口</h3>
        <p>核心 API 分三级：<strong>稳定</strong>（跨版本不变）、<strong>半稳定</strong>（会提前通知）、
        <strong>内部</strong>（随时可能改名，插件不要碰）。完整表格见 <code>data/docs/plugin-api.md</code>，这里是最常用的几条：</p>
        <ul>
          <li>URL 生成：<code>Rewrite::url()</code>（唯一入口，别自己拼）</li>
          <li>错误出口：<code>Route::abort($code, $message)</code></li>
          <li>模板渲染：<code>Theme::renderPlugin()</code></li>
          <li>配置读写：<code>Plugin::config() / setConfig()</code>（自动带 <code>plugin_{插件}_</code> 前缀）</li>
          <li>数据库：<code>Database::table()</code> + 参数化查询，禁止字符串拼 SQL，禁止直接 ALTER 核心表</li>
          <li>安全：<code>Security::e() / eAttr() / int() / cleanString() / cleanHtml() / normalizeHtml()</code></li>
          <li>站点地图：<code>SitemapModel::absoluteUrl()</code>（绝对地址必须用它生成，别拼域名）</li>
        </ul>
        <p><strong>四条禁令</strong>：不调核心的 private/protected 方法；不直接 ALTER 核心表（走 <code>schema.php</code>）；
        不依赖别的插件的内部类（跨插件协作走对方公开的过滤器并做降级）；不往 <code>core/</code>、<code>admin/</code>、<code>templates/</code> 里写任何文件。</p>

        <h3>规矩三：从骨架开始，不要从零开始</h3>
        <p><code>data/docs/examples/hello-world/</code> 是一个能跑的最小插件，覆盖了
        「注册路由 + 认领渲染 + 自带模板 + sitemap + 页脚入口 + 建表」这一整套。
        它故意不放进 <code>plugins/</code>（否则会被后台当成真插件列出来），用的时候复制到 <code>plugins/</code> 下改名字即可。</p>
        <pre><code>cp -r data/docs/examples/hello-world plugins/myplugin
# 改 plugin.json 的 name/title/author，改 include.php 里的路由 key，后台启用</code></pre>
        <p>配套的 md 文档（都在 <code>data/docs/</code> 下，见 <a href="#ch7-6">7.6</a>）：</p>
        <ul>
          <li><code>plugin-dev.md</code> —— 怎么做（教程，含第 0 节「10 分钟写第一个插件」）</li>
          <li><code>hooks.md</code> —— 有哪些插座（钩子总览，从代码统计出来的权威清单）</li>
          <li><code>plugin-api.md</code> —— 哪些接口能放心用（兼容性契约）</li>
          <li><code>theme-dev.md</code> —— 主题怎么配合插件（覆写模板、保留钩子调用点）</li>
        </ul>
      </section>

    </section>

    <!-- ===== 第五章 核心自带功能 ===== -->
    <section id="ch5" class="doc-section">
      <h1>第五章 核心自带功能 <button class="share-anchor" data-anchor="ch5" title="复制章节链接">🔗</button></h1>
      <p>这一章讲的是<strong>随程序安装即自带、不需要装插件也不需要开关</strong>的功能。它们与插件是两回事：插件可以在「插件管理」里启停、卸载，核心功能永远在——所以后台「插件管理」页里看不到它们。</p>
      <p class="text-muted">本章只讲「后台在哪操作 + 开发者能扩展什么」。插件如何借这些能力扩展自己，见 <a href="#ch4-9">4.9 插件自定义路由</a>、模块类型注册见 5.6；各能力的类与方法见第二章 2.2。</p>
      <section id="ch5-1" class="doc-section">
        <h2>5.1 核心功能速查</h2>
        <p>下面这六项都是核心自带：安装完就能用，不用装插件。后台入口都在「基础设置」的 Tab 或左侧导航里。</p>
        <table>
          <thead><tr><th>功能</th><th>后台入口</th><th>一句话说明</th><th>对开发者开放的扩展点</th></tr></thead>
          <tbody>
            <tr><td>伪静态设置</td><td>基础设置 → 伪静态设置<br><code>/admin/settings.php?tab=rewrite</code></td><td>切 URL 模式、改 URL 格式，一键生成 Apache / Nginx 规则</td><td><code>rewrite_routes</code> 过滤器（见 4.9）</td></tr>
            <tr><td>收录设置</td><td>基础设置 → 收录设置<br><code>/admin/settings.php?tab=submit</code></td><td>是否允许投稿、是否需审核、分类白名单、频率限制、收录规则</td><td><code>site_submit_allow</code> 过滤器、<code>site_submitted</code> 钩子</td></tr>
            <tr><td>网站地图</td><td>基础设置 → 网站地图<br><code>/admin/settings.php?tab=sitemap</code></td><td>生成 <code>sitemap.xml</code> / <code>robots.txt</code>，支持缓存、分片与手动重生成</td><td><code>sitemap_urls</code> 过滤器</td></tr>
            <tr><td>友情链接</td><td>模块管理 → 编辑 friendlink 模块时内嵌「友链内容」<br><code>/admin/friendlinks.php</code></td><td>友链增删改查；前台展示交给「模块系统」的 <code>friendlink</code> 模块</td><td>开放 API <code>open/friendlinks</code>（见 7.1）</td></tr>
            <tr><td>模块系统</td><td>左侧导航「模块管理」<br><code>/admin/modules.php</code></td><td>导航栏、最新收录、最热文章等展示组件的可视化管理</td><td><code>module_types</code> 过滤器（见 5.6）</td></tr>
            <tr><td>黑名单</td><td>基础设置 → 黑名单<br><code>/admin/settings.php?tab=blacklist</code></td><td>拦截自动收录 / 自动联盟的 IP 与域名</td><td>核心 <code>BlacklistModel</code>，插件直接调用</td></tr>
          </tbody>
        </table>
        <p class="text-muted">以下各节只讲「怎么用 + 开发者要注意什么」。伪静态三种模式的 URL 对照与服务器规则细节见 <a href="#ch7-3">7.3 伪静态配置</a>；黑名单的安全约定见 <a href="#ch7-4">7.4 安全规范</a>。</p>
      </section>

      <section id="ch5-2" class="doc-section">
        <h2>5.2 伪静态设置</h2>
        <p>入口：<strong>基础设置 → 伪静态设置</strong>（<code>/admin/settings.php?tab=rewrite</code>）。就三件事：</p>
        <ul>
          <li><strong>选模式</strong>：<code>dynamic</code>（默认，不需要服务器规则）/ <code>rewrite</code>（真伪静态）/ <code>index</code>（URL 带 index.php 的兼容模式）。</li>
          <li><strong>改格式</strong>：核心页面（home / category / category_page / site / search）的 URL 模板可自定义，占位符 <code>{%slug%}</code> / <code>{%id%}</code> / <code>{%page%}</code> / <code>{%q%}</code>；插件注册的路由会按插件分组折叠在同一页里。</li>
          <li><strong>拿规则</strong>：一键生成 Apache <code>.htaccess</code> / Nginx 规则，可直接写入项目根目录（含 <code>core/</code>、<code>config/</code>、<code>install/</code> 与模板文件的访问防护）。</li>
        </ul>
        <p>实现类 <code>core/Rewrite.php</code>；核心路由总表 <code>Rewrite::CORE_ROUTES</code> 是唯一维护点（解析 / URL 生成 / 后台表单三处都从它派生，插件可读不可改），固定 key <code>home</code> / <code>category</code> / <code>category_page</code> / <code>site</code> / <code>search</code> / <code>submit</code> 不允许插件覆盖。</p>
        <div class="tip">
          <div class="tip-title">插件怎么加自己的伪静态路由</div>
          <p>注册 <code>rewrite_routes</code> + <code>route_dispatch</code> 两个过滤器即可：解析、URL 生成、后台表单项三处自动生效，三种模式自适应，服务器规则不用改；插件停用后路由与后台设置项自动消失（已保存的格式保留，重新启用即恢复）。<strong>完整示例与参数说明见 <a href="#ch4-9">4.9 插件自定义路由（伪静态）</a></strong>。</p>
        </div>
      </section>

      <section id="ch5-3" class="doc-section">
        <h2>5.3 提交网站收录</h2>
        <p>入口：<strong>基础设置 → 收录设置</strong>（<code>/admin/settings.php?tab=submit</code>）。原先的 <code>plugins/submit</code> 插件已下架：老站升级时目录会被自动删除，<code>plugin_submit_*</code> 配置由「收录配置迁移」落成核心键。</p>
        <p>主要配置项：允许提交（<code>enable_submit</code>）、提交后审核（<code>need_review</code>）、前台显示权重（<code>show_weight</code>）、收录分类白名单（<code>submit_category_ids</code>）、默认分类（<code>submit_default_category</code>）、强制选分类（<code>submit_require_category</code>）、<strong>重复域名拦截</strong>（<code>submit_dedup</code>，默认开启）、提交频率限制（<code>submit_rate_limit</code>）、TDK 抓取频率限制（<code>submit_tdk_rate_limit</code>）、收录规则（<code>submit_rules</code>）、5118 API Key（<code>api_key_5118</code>，权重查询）。</p>
        <p>提交页路由 <code>submit</code> 已列入核心路由总表 <code>Rewrite::CORE_ROUTES</code>，解析 / URL 生成 / 后台格式表单三处自动生效，不再依赖插件注册。表单提交到 <code>/api/?endpoint=submit</code>（需 CSRF，支持 TDK 自动抓取与邮箱采集，邮箱存 <code>sites.submit_email</code>，供 notify 插件发信），提交后进后台「提交审核」处理。首页搜索栏右侧的「提交站点」按钮由<strong>核心自己注册 <code>search_bar_after</code> 钩子</strong>输出（不写死在主题模板里）——第三方主题只要在搜索栏后调用了这个钩子就自动有按钮，开关为 <code>enable_submit</code>。</p>
        <div class="tip">
          <div class="tip-title">收录规则字段是「HTML 源码编辑器」</div>
          <p><code>submit_rules</code>（旧键 <code>plugin_submit_rules</code>）允许站长直接填 HTML：保存走 <code>Security::normalizeHtml()</code>（<b>只清洗、不解码</b>），回显走 <code>Security::eTextarea()</code>（存什么显示什么）。写 <code>&lt;ol&gt;&lt;li&gt;…</code> 前台就渲染成真列表；写 <code>&amp;lt;ol&amp;gt;</code> 前台就显示这行文字。改这个字段前务必先看 <a href="#ch7-4">7.4 安全规范</a>里的「HTML 源码字段」。老站若库里被旧版本整份转义写坏，跑一次 <code>/install/upgrade_v2.php</code> 会自动解码修复（「真标签 + 刻意转义」的混合内容会跳过，不会误伤）。</p>
        </div>
        <div class="tip">
          <div class="tip-title">重复域名拦截（submit_dedup，默认开启）</div>
          <p>同一个域名已存在「已发布」或「待审核」记录时，<strong>前台提交、开放 API 发布、后台新增/编辑站点</strong>三处都会被拦下（HTTP 409）。判重由核心 <code>SiteModel::findDuplicateSite()</code> 统一处理：自动忽略协议、<code>www</code> 前缀、端口、末尾斜杠与大小写，编辑已有站点时会把自己排除在外。拦截日志写在 <code>site_submit</code> 频道。需要收录同一域名下的多个栏目页时，临时关闭本开关即可。</p>
        </div>
        <p>扩展点：<code>site_submit_allow</code> 过滤器（提交前置闸门，multiuser 用它做「某等级以上才能提交」）、<code>site_submitted</code> 钩子（提交成功后触发，notify 插件监听发信）。</p>
      </section>

      <section id="ch5-4" class="doc-section">
        <h2>5.4 站点地图</h2>
        <p>入口：<strong>基础设置 → 网站地图</strong>（<code>/admin/settings.php?tab=sitemap</code>）。自动生成 <code>sitemap.xml</code> 与 <code>robots.txt</code>，收录首页、分类页、站点详情页与文章页；支持缓存、分片（<code>sitemap-{n}.xml</code>）与手动重新生成。</p>
        <p>核心自带、无开关、无前台钩子：路由层直接输出（<code>Route::sitemap()</code> / <code>Route::robots()</code>），实现类 <code>core/SitemapModel.php</code>。插件要让自己页面的 URL 进地图，注册 <code>sitemap_urls</code> 过滤器即可（参数与示例见 <code>data/docs/plugin-dev.md</code>）。</p>
      </section>

      <section id="ch5-5" class="doc-section">
        <h2>5.5 友情链接</h2>
        <p>友情链接在核心，且<strong>不注册任何前台钩子</strong>——它被拆成两半：<strong>内容管理</strong>在后台「模块管理」里（编辑 friendlink 模块时会内嵌一个「友链内容」区，也可直接访问 <code>/admin/friendlinks.php</code>），<strong>前台展示</strong>交给「模块系统」的 <code>friendlink</code> 模块类型（见 5.6）——站长在「模块管理」建一个 friendlink 模块，主题用 <code>module('标识')</code> 调用，放哪儿、显示多少条都由模块配置决定。</p>
        <table>
          <thead><tr><th>入口 / 接口</th><th>位置</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td><code>/admin/friendlinks.php</code></td><td>模块管理 → 编辑 friendlink 模块 →「打开独立管理页」</td><td>增删改查、显示 / 隐藏、排序（名称 + 链接 + CSS 类 + 图标）</td></tr>
            <tr><td><code>friendlink</code> 模块类型</td><td>后台「模块管理」（5.6）</td><td>前台展示，可配显示数量</td></tr>
            <tr><td><code>open/friendlinks</code> 等</td><td>开放 API（7.1 / api-guide.md）</td><td>友链列表 / 新增 / 编辑 / 删除</td></tr>
          </tbody>
        </table>
        <p>数据表 <code>friendlinks</code>（<code>id</code>、<code>name</code>、<code>url</code>、<code>css_class</code>、<code>icon</code>、<code>sort_order</code>、<code>status</code>、<code>created_at</code>），由核心安装脚本建表、老站由升级脚本自动补表，读写走 <code>core/FriendlinkModel.php</code>；展示模块的默认模板内置在核心，主题可在 CSS 里覆盖样式。</p>
        <p class="text-muted">老站升级时，若 <code>plugins/friendlink/</code> 仍存在，升级脚本会<strong>直接删除该目录</strong>并清理残留的插件配置开关。</p>
      </section>

      <section id="ch5-6" class="doc-section">
        <h2>5.6 模块系统</h2>
        <p><strong>模块</strong>是核心自带的「展示组件」能力，与插件是两回事：插件是可选业务模块（带独立逻辑与钩子，可启停），模块只是把内容按预设样式渲染出来。模块<strong>不是插件、也不需要插件</strong>，后台入口为「模块管理」（<code>/admin/modules.php</code>）。</p>

        <h3>内置模块类型</h3>
        <p>后台「模块管理」的新增页把<strong>全部类型平铺成卡片</strong>（不再用下拉框），按来源分组（核心模块 / 各插件模块），<strong>需要哪个就勾哪个</strong>；新建时支持多选，勾几个就一次性创建几个模块（标题取类型名、标识自动生成，之后仍可逐个编辑）。编辑已有模块时只能选一个类型。</p>
        <table>
          <thead><tr><th>类型</th><th>名称</th><th>数据来源</th><th>可配数量</th></tr></thead>
          <tbody>
            <tr><td><code>nav</code></td><td>导航栏</td><td>站长填写的自定义链接（名称 + 链接）</td><td>—</td></tr>
            <tr><td><code>category_list</code></td><td>导航分类列表</td><td>核心 <code>CategoryModel</code>，按站点分类分组展示，每组下列出该分类的最新收录站点（推荐优先、最新兜底）</td><td>是</td></tr>
            <tr><td><code>latest_sites</code></td><td>最新收录</td><td>核心 <code>SiteModel::getRanking()['newest']</code></td><td>是</td></tr>
            <tr><td><code>hot_sites</code></td><td>最热收录</td><td>核心 <code>SiteModel::getRanking()['hottest']</code>（按浏览量）</td><td>是</td></tr>
            <tr><td><code>most_clicks_in</code></td><td>最多点入</td><td>核心 <code>SiteModel::getRanking()['mostClicksIn']</code>（累计点入最多）</td><td>是</td></tr>
            <tr><td><code>latest_clicks_in</code></td><td>最新点入</td><td>核心 <code>SiteModel::getRanking()['latestClicksIn']</code>（最近有点入记录）</td><td>是</td></tr>
            <tr><td><code>most_clicks_out</code></td><td>最多点出</td><td>核心 <code>SiteModel::getRanking()['mostClicksOut']</code>（累计点出最多）</td><td>是</td></tr>
            <tr><td><code>latest_clicks_out</code></td><td>最新点出</td><td>核心 <code>SiteModel::getRanking()['latestClicksOut']</code>（最近有点出记录）</td><td>是</td></tr>
            <tr><td><code>featured</code></td><td>站长推荐</td><td>核心 <code>SiteModel::getGlobalFeatured()</code>（后台「推荐管理」）</td><td>是</td></tr>
            <tr><td><code>friendlink</code></td><td>友情链接</td><td>核心 <code>friendlinks</code> 表（后台「模块管理 → 友链内容」，或模块编辑页内嵌增删改，见 5.5）</td><td>是</td></tr>
            <tr><td><code>html</code></td><td>自定义 HTML</td><td>站长填写的 HTML（保存时安全过滤）</td><td>—</td></tr>
          </tbody>
        </table>
        <p class="text-muted">「程序安装即自带」两个模块：<code>main_nav</code>（导航栏）与 <code>friend_links</code>（友情链接），装好就可用 <code>module('main_nav')</code> / <code>module('friend_links')</code> 调用；老站升级时由升级脚本幂等补齐（已存在则跳过，不覆盖站长配置）。</p>

        <h3>插件注册的模块类型一览</h3>
        <p>下面这些类型<strong>由插件注册</strong>，插件没启用时后台就看不到；插件被停用时，用这些类型建的模块会自动跟着停用（不会留下空白模块），重新启用也不会自动恢复，需要站长手动开启。</p>
        <table>
          <thead><tr><th>类型</th><th>名称</th><th>来源插件</th><th>数据来源</th><th>可配数量</th></tr></thead>
          <tbody>
            <tr><td><code>latest_articles</code></td><td>最新文章</td><td>article</td><td><code>articles</code> 表（缺表静默不输出）</td><td>是</td></tr>
            <tr><td><code>hot_articles</code></td><td>最热文章</td><td>article</td><td><code>articles</code> 表（按浏览量）</td><td>是</td></tr>
            <tr><td><code>article_categories</code></td><td>文章分类列表</td><td>article</td><td><code>articles</code> 表按 <code>category</code> 分组，每组下列出该分类的最新文章（可勾选要展示的分类）</td><td>是</td></tr>
          </tbody>
        </table>
        <p class="text-muted">「导航分类列表」<code>category_list</code> 走的是<strong>站点</strong>分类（<code>categories</code> 表），跟这里的<strong>文章</strong>分类是两个数据源，别混用。以前的「分类宫格」<code>categories</code> 类型已下线，老站升级时会自动迁移成 <code>category_list</code>，配置原样保留。</p>

        <h3>模块代码（模板）—— 站长可在后台改</h3>
        <p>每个模块都带一段<strong>可编辑的 HTML 模板</strong>，决定它长什么样。编辑页的「模块内容」区提供两个视图：<strong>HTML 代码</strong>（写代码）与<strong>预览</strong>（看编译后的真实渲染效果）。代码存在模块配置的 <code>config.template</code>；留空、或改回与默认一模一样，就按该类型的默认模板渲染，所以程序以后升级默认模板能自动跟上。</p>
        <p>模板<strong>不执行 PHP</strong>，用的是一套标签（引擎在 <code>core/Template.php</code>）。写错最多是不显示，不会因为语法错误把站点搞成 500，所以后台可以安全地实时预览：</p>
        <table>
          <thead><tr><th>写法</th><th>作用</th></tr></thead>
          <tbody>
            <tr><td><code>{$title}</code></td><td>输出变量，默认自动 HTML 转义</td></tr>
            <tr><td><code>{loop $items as $v} … {/loop}</code></td><td>循环数据，内部用 <code>$v.字段</code>；<code>{$v_index}</code> 是序号（从 1 开始）</td></tr>
            <tr><td><code>{loop $v.sites as $s} … {/loop}</code></td><td>循环源支持<strong>点号取子数组</strong>，可多层嵌套；分类类模块用它输出该分类下的站点</td></tr>
            <tr><td><code>{if $items} … {else} … {/if}</code></td><td>判断，支持 <code>{if !$items}</code> 取反</td></tr>
            <tr><td><code>{$v.extra.字段名}</code></td><td>取该类型数据源的原始字段</td></tr>
            <tr><td><code>|raw</code> / <code>|url</code> / <code>|int</code> / <code>|date[:格式]</code> / <code>|nl2br</code></td><td>过滤器：<code>raw</code> 原样输出 HTML（放图标），<code>url</code> 按属性转义（放 href）</td></tr>
          </tbody>
        </table>
        <p>所有类型的数据统一放在 <code>$items</code> 里，条目字段固定为 <code>name</code>（名称）、<code>url</code>（链接，站内已带伪静态）、<code>icon</code>（图标 HTML，需 <code>|raw</code>）、<code>desc</code>（描述/域名）、<code>count</code>（数值，如分类站点数、文章浏览量）、<code>extra</code>（该类型的原始数据行）。后台编辑页会按当前类型列出<strong>可用变量</strong>，点一下即插入到光标处，并带「恢复默认模板」按钮。</p>
        <p class="text-muted">插件注册模块类型时可以用 <code>template</code> 提供默认模板（见下节）；主题的 <code>modules.json</code> 也可用 <code>config.template</code> 预置一段自定义代码。语法细节见 <code>data/docs/theme-dev.md</code> 第 6 节。</p>

        <h3>插件注册模块类型（开发）</h3>
        <p>插件可以往模块系统里<strong>注册自己的模块类型</strong>，注册后会自动出现在后台平铺选择区，并标注<strong>来源插件名</strong>，站长勾选使用的方式与内置类型完全一致。插件在 <code>include.php</code> 里用过滤器注册：</p>
        <pre><code>Plugin::addFilter('module_types', function (array $types) {
    $types['daily_quote'] = [
        'label'  => '每日一言',
        'icon'   => 'ti-quote',
        'source' => 'myplugin',        // 归属插件名（后台据此分组标注）
        'desc'   => '随机展示一句签名',
        'limit'  => false,             // 是否需要「显示数量」配置
        'template' => '&lt;div class="nav-module"&gt;{$text}&lt;/div&gt;',   // 默认 HTML 模板（推荐：站长可在后台改并预览）
        'render' => function (array $module, array $config) {   // 兜底渲染（仅无 template 或模板异常时调用）
            echo '&lt;div class="nav-module"&gt;' . Security::e($config['text'] ?? '') . '&lt;/div&gt;';
        },
        'render_form' => function (array $config, array $module) { /* 输出自己的配置表单 */ },
        'collect'     => function (array $post) { return ['text' =&gt; $post['text'] ?? '']; },
    ];
    return $types;
});</code></pre>
        <p class="text-muted">注册不规范（缺 <code>label</code>、类型 key 非法等）会被核心自动规整或丢弃，不会把后台搞崩；<code>source</code> 留空视为核心类型。<strong>推荐用 <code>template</code> 而不是 <code>render</code></strong>：前者让站长在后台就能看到并改这段 HTML、还能实时预览，后者站长改不了。详见 <code>data/docs/plugin-dev.md</code>。</p>

        <h3>调用方式（主题按需摆放）</h3>
        <p>模块<strong>不会自动插进主题任何位置</strong>——放哪儿由主题决定。站长在后台创建模块并取一个唯一标识（<code>ident</code>），主题模板里调用：</p>
        <pre><code>&lt;?php module('hot_sites'); ?&gt;                  // 输出标识为 hot_sites 的模块（推荐）
&lt;?php ModuleModel::render('hot_sites'); ?&gt;     // 等价写法
&lt;?php modules_all(); ?&gt;                        // 一次性输出全部启用模块（按后台排序）</code></pre>
        <ul>
          <li>模块不存在或已禁用时<strong>静默不输出</strong>（不报错、不占位），可以放心写在模板里。</li>
          <li>后台「模块管理」列表与编辑页都会显示调用代码，支持一键复制。</li>
          <li>好处：换主题、升级主题都不会和站长的模块配置互相打架。</li>
        </ul>

        <h3>主题自带默认模块（modules.json）</h3>
        <p>主题目录放 <code>modules.json</code> 声明默认模块，站长<strong>切换该主题时自动导入</strong>到 <code>modules</code> 表；也可在后台「模块管理」点「导入当前主题的模块」手动触发。</p>
        <pre><code>// templates/你的主题/modules.json
[
  { "ident": "hot_sites", "name": "最热收录", "type": "hot_sites", "sort_order": 1, "status": 1, "config": { "limit": 10 } },
  { "ident": "site_notice", "name": "站内公告", "type": "html", "config": { "html": "&lt;p&gt;欢迎来到本站&lt;/p&gt;" } }
]</code></pre>
        <ul>
          <li><strong>按 <code>ident</code> 去重</strong>：数据库已有同名标识就跳过，绝不覆盖站长改过的配置；想让新版主题补模块，用新的 <code>ident</code> 加进去即可增量导入。</li>
          <li>导入的模块在后台标记「来自主题 xxx」，站长可照常编辑 / 禁用 / 删除。</li>
          <li>字段与规则详见 <code>data/docs/theme-dev.md</code>「主题自带模块」，示例见 <code>templates/default/modules.json.example</code>。</li>
        </ul>

        <h3>数据与实现</h3>
        <ul>
          <li>数据表 <code>{prefix}modules</code>：<code>ident</code>（唯一标识）、<code>name</code>、<code>type</code>、<code>config</code>（JSON）、<code>sort_order</code>、<code>status</code>、<code>source</code>（来源主题名，空=站长手动创建）。</li>
          <li>实现类 <code>core/ModuleModel.php</code>；后台页 <code>admin/modules.php</code>；主题助手函数 <code>module()</code> / <code>modules_all()</code>（<code>core/helpers.php</code>）。</li>
          <li>模块渲染的 HTML 与样式由核心输出（<code>nav-module</code> 系列 class），主题可在自己的 CSS 里覆盖。</li>
        </ul>
      </section>

    </section>

    <!-- ===== 第六章 内置插件 ===== -->
    <section id="ch6" class="doc-section">
      <h1>第六章 内置插件 <button class="share-anchor" data-anchor="ch6" title="复制章节链接">🔗</button></h1>
      <p>这一章讲的是<strong>可选的插件</strong>：全部默认关闭，在后台「插件管理」里按需启用，不想用了随时停用或卸载。伪静态、收录、网站地图、友情链接、模块系统、黑名单已经是<strong>核心自带</strong>，不在本章，见<a href="#ch5">第五章</a>。</p>

      <section id="ch6-1" class="doc-section">
        <h2>6.1 插件一览</h2>
        <p>系统内置 <strong>10 个插件</strong>，全部默认关闭（安装时写入 <code>plugin_{name}_enabled=0</code>）。安装后根据需要在后台「插件管理」中启动，启用时才执行建表 / 加字段 / 写默认配置。</p>
        <p class="text-muted">注：伪静态设置、提交收录、网站地图、友情链接、模块系统、黑名单<strong>不是插件</strong>，是核心自带功能，见<a href="#ch5">第五章</a>。老站升级时，升级脚本会检测到 <code>submit</code> / <code>sitemap</code> / <code>rewrite</code> / <code>friendlink</code> / <code>appcenter</code> 等旧插件目录并直接删除（相关配置由各迁移段落成核心键）。</p>
        <table>
          <thead><tr><th>插件</th><th>功能</th><th>数据库影响</th><th>主要钩子</th></tr></thead>
          <tbody>
            <tr><td>广告管理 (ad)</td><td>后台配置 6 个广告位 HTML，前台对应位置展示</td><td>6 条配置（plugin_ad_*），无独立表</td><td>site_list_before/after、sidebar_top/bottom、before/after_content</td></tr>
            <tr><td>文章发布 (article)</td><td>后台文章管理，前台文章列表 / 详情</td><td>articles 表 + article_attachments 附件表 + 2 条配置</td><td>sidebar_bottom、before_footer、article_editor_before/after、admin_sidebar</td></tr>
            <tr><td>文章编辑器 (vditor)</td><td>把文章编辑页的正文框换成 Vditor 可见即所得编辑器（内部 Markdown，保存时转 HTML），支持图片上传</td><td>无自建表（借用 article 的 article_attachments）</td><td>article_editor_after</td></tr>
            <tr><td>虫洞联盟 (wormhole)</td><td>站点互推、随机传送、定时检测</td><td>调用核心 blacklist 表 + 自建 <code>sites</code> 表 10 个 <code>wormhole_*</code> 字段（2026-09-20 起归本插件所有，卸载会删）+ 4 条配置（plugin_wormhole_*）</td><td>rewrite_routes、route_dispatch、sitemap_urls、module_type_hints、sidebar_bottom、footer_nav、admin_sidebar、log_channels、api_routes</td></tr>
            <tr><td>友链自动收录 (auto-link)</td><td>检测来路、验证回链、抓取 TDK、自动收录</td><td>调用核心 blacklist 表 + 4 条配置（plugin_auto-link_*）</td><td>after_footer、log_channels、api_routes（入口：插件管理页）</td></tr>
            <tr><td>图片灯箱 (lightbox)</td><td>详情 / 文章页图片点击放大</td><td>无数据库影响</td><td>after_footer</td></tr>
            <tr><td>图片ALT (auto-alt)</td><td>自动给无 alt 的 img 补填描述</td><td>无数据库影响</td><td>after_footer</td></tr>
            <tr><td>邮箱通知 (notify)</td><td>SMTP 邮件：提交 / 审核 / 反馈事件自动通知</td><td>notify_logs 表 + sites.submit_email 字段 + 配置</td><td>site_submitted / site_approved / site_rejected / feedback_submitted（入口：插件管理页）</td></tr>
            <tr><td>数据库备份 (dbtool)</td><td>一键备份 / 恢复 / 下载 / 导入数据库 SQL</td><td>无自建表</td><td>无（后台经插件管理「管理」按钮进入）</td></tr>
            <tr><td>多用户 / 用户中心 (multiuser)</td><td>前台注册登录、个人中心、<strong>会员等级体系</strong>、积分、钱包充值、签到关注收藏、站点认领、邮箱 / 手机 / 实名认证</td><td>multiuser_users / multiuser_user_meta / multiuser_vip_tier / multiuser_level_title 等 13 张表 + sites.mu_user_id + 配置</td><td>after_header、after_content、site_submitted、site_submit_allow、admin_sidebar、log_channels（详见 6.11）</td></tr>
          </tbody>
        </table>
        <p>钩子列 = 插件实际注册的钩子；主题需要为前台钩子保留调用点（见 3.5），后台钩子（admin_*）由系统页面自动触发。</p>
      </section>

      <section id="ch6-2" class="doc-section">
        <h2>6.2 广告管理 (ad)</h2>
        <p>后台可配置 6 个广告位的 HTML 代码，前台在对应位置展示。</p>
        <table>
          <thead><tr><th>广告位</th><th>钩子位置</th></tr></thead>
          <tbody>
            <tr><td>首页列表前</td><td><code>site_list_before</code></td></tr>
            <tr><td>首页列表后</td><td><code>site_list_after</code></td></tr>
            <tr><td>侧边栏顶部</td><td><code>sidebar_top</code></td></tr>
            <tr><td>侧边栏底部</td><td><code>sidebar_bottom</code></td></tr>
            <tr><td>详情内容前</td><td><code>before_content</code></td></tr>
            <tr><td>详情内容后</td><td><code>after_content</code></td></tr>
          </tbody>
        </table>
        <p>启用后在插件管理页（<code>/admin/plugin.php?p=ad</code>；另有基础设置导航行直达链接）为每个广告位填写 HTML。内容存储为 <code>plugin_ad_{位置}</code> 配置，保存时经 <code>Security::normalizeHtml()</code> 清洗（<b>只做白名单清洗，不解码</b>），前台输出前再经 <code>Security::cleanHtml()</code> 清洗。文本框回显用 <code>Security::eTextarea()</code>，属「HTML 源码编辑器」模型（存什么显示什么）。ad/include.php 在前台注册了上表全部 6 个钩子，内容直接 echo 到对应位置。</p>
        <div class="tip">
          <div class="tip-title">自定义主题须知</div>
          <p>广告内容能否显示取决于主题是否在对应位置调用 <code>Plugin::hook()</code>（含 <code>before_content</code>/<code>after_content</code> 传 <code>[$site]</code>）。钩子调用点清单与示例见 3.5、3.7 节，直接复制默认主题即可保证兼容。</p>
        </div>
      </section>

      <section id="ch6-3" class="doc-section">
        <h2>6.3 文章发布 (article)</h2>
        <p>启用后前台出现文章列表/详情页（路由 <code>article_list</code> / <code>article</code>，模板 <code>article_list.php</code> / <code>article_detail.php</code>），侧边栏注入「文章专栏」入口；后台侧边栏出现「文章管理」入口（<code>/admin/plugin.php?p=article</code>，plugins/article/admin.php）。列表里<strong>已发布文章的标题直达前台详情页</strong>（新窗口），草稿/待审核仍进编辑页。支持分类、标签、发布/草稿/待审状态与浏览量统计；编辑器支持扩展钩子（<code>article_editor_before</code> / <code>article_editor_after</code>）供其他插件加字段。</p>
        <p>数据库：<code>articles</code> 表（title、slug、content(HTML)、excerpt、author、category、tags、status、views、<code>user_id</code>（投稿用户，0=管理员创建）、created_at、updated_at）。默认配置：<code>plugin_article_per_page</code>（列表每页条数）、<code>plugin_article_uc_enable</code>（用户中心对接开关，默认开）、<code>plugin_article_uc_mode</code>（投稿模式：review 待审核 / direct 直接发布，默认 review）。</p>
        <p><strong>用户中心对接（需 multiuser 插件）</strong>：按 multiuser 用户基座的插槽契约对接（不修改用户中心本体），登录用户在用户中心多出两个入口 ——</p>
        <ul>
          <li><strong>发表文章</strong>（<code>?action=article_publish</code>）：与后台同一套表单字段；textarea 仍是 <code>article-content</code> 挂载点并触发编辑器钩子，vditor 等编辑器插件在用户中心自动生效。默认提交进<strong>待审核</strong>，站长在后台文章列表改为「已发布」才对外可见（可在设置页切为「直接发布」）。</li>
          <li><strong>文章管理</strong>（<code>?action=article_manage</code>）：只看自己的投稿，待审核的可随时编辑 / 删除；<strong>已发布的内容归站点</strong>，用户不可再改删，需联系站长。</li>
        </ul>
        <p>投稿权限走能力决策 <code>article.submit</code>（默认登录即可），其他插件可用 <code>mu_user_can</code> 过滤器追加限制（如实名后才能投稿）；发表动作带频次限制（每用户每小时 10 篇）。</p>
        <table>
          <thead><tr><th>钩子</th><th>位置</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td><code>sidebar_bottom</code></td><td>前台首页侧边栏</td><td>注入「文章专栏」入口（含文章数统计）</td></tr>
            <tr><td><code>before_footer</code></td><td>前台公共底部</td><td>注入插件自定义 CSS（<code>plugin_article_custom_css</code>）</td></tr>
            <tr><td><code>admin_sidebar</code></td><td>后台侧边栏</td><td>注入「文章管理」导航入口</td></tr>
          </tbody>
        </table>
        <p>文章相关页面未启用该插件时访问返回 404；article_list / article_detail 模板仅在该插件启用后有意义。</p>
      </section>

      <section id="ch6-4" class="doc-section">
        <h2>6.4 文章编辑器 (vditor)</h2>
        <p>把<strong>文章编辑页的正文输入框换成 Vditor 编辑器</strong>（带工具栏、实时预览、代码块、表格、Emoji）。三种模式：<code>wysiwyg</code>（所见即所得，默认）/ <code>ir</code>（即时渲染）/ <code>sv</code>（分屏预览）；三者内部都是 Markdown 模型，保存时统一转成 HTML 存入文章正文，与文章插件的 HTML 存储模型一致。</p>
        <p>它不自己建表，也<strong>不拥有 <code>article_attachments</code> 附件表</strong>（那张表归 article 插件独占）：上传图片会先判断附件表是否存在，不存在就跳过记录、不报错，所以只装 vditor 不装 article 也能跑，只是不记附件关联。</p>
        <table>
          <thead><tr><th>项</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td>开关与依赖</td><td>靠文章插件的 <code>article_editor_after</code> 钩子注入，<strong>必须先启用文章插件</strong>，否则没有钩子调用点、编辑器不会出现</td></tr>
            <tr><td>后台入口</td><td>插件管理 →「管理」按钮，即 <code>/admin/plugin.php?p=vditor</code></td></tr>
            <tr><td>可配项</td><td>模式（wysiwyg / ir / sv）、编辑器高度（300–2000 px）、资源地址（插件自带本地 assets，也可切 jsDelivr / unpkg / bootcdn / elemecdn）、占位符、自定义工具栏（JSON，格式不合法会被忽略）</td></tr>
            <tr><td>图片上传</td><td>选择 / 粘贴 / 拖拽上传，接口 <code>/plugins/vditor/upload.php</code>，文件存 <code>uploads/vditor/</code>（校验扩展名与 MIME）</td></tr>
          </tbody>
        </table>
        <p class="text-muted">配置键：<code>plugin_vditor_mode</code> / <code>_height</code> / <code>_cdn</code> / <code>_placeholder</code> / <code>_toolbar_custom</code>。不想用编辑器时直接停用本插件即可，文章后台会回到原生 textarea，已存的 HTML 不受影响。</p>
      </section>

      <section id="ch6-5" class="doc-section">
        <h2>6.5 虫洞联盟 (wormhole)</h2>
        <p>站点互推机制：联盟成员在页面嵌入 JS（<code>/api/?endpoint=wormhole.js</code>），互相展示成员站点实现流量互传；内置随机传送（teleport）与每日检测。命中黑名单（核心能力）时自动跳过加入。</p>
        <p>数据库影响：插件启动时由 <code>plugins/wormhole/schema.php</code> 自动创建 —— 向 <code>sites</code> 表加 10 个联盟字段（wormhole_status、wormhole_joined_at、wormhole_last_check、wormhole_check_fail、wormhole_source_domain、wormhole_quality_score、wormhole_click_in/out、wormhole_last_content_update、wormhole_quality_updated_at）并补两个索引（idx_wormhole_status、idx_wormhole_quality）；默认配置：<code>plugin_wormhole_enable</code>、<code>plugin_wormhole_need_review</code>、<code>plugin_wormhole_fallback_category</code>、<code>plugin_wormhole_rate_limit</code>。<code>blacklist</code> 表属核心安全能力，本插件只调用不声明。</p>
        <div class="warn">
          <div class="tip-title">卸载 = 删除联盟数据</div>
          <p>这 10 个字段写在 schema.php 的 <code>columns</code> 里，而 <code>Plugin::uninstall()</code> 会执行 DROP COLUMN —— <strong>卸载本插件，所有站点的联盟状态、加入时间、质量评分、点入/点出统计会被永久删除且无法恢复</strong>（后台卸载确认框有红色警示）。只是临时不用请选「停用」；确实要卸载请先备份数据库。</p>
        </div>
        <p>2026-09-20 之前这些字段写死在核心安装脚本里（不装虫洞的站点主表也白占 10 列，且核心必须认识插件名）。现在移交给插件后，老站升级不会丢数据：<code>install/upgrade_v2.php</code> 的列清理是白名单模式，只删明确声明废弃的字段。</p>
        <table>
          <thead><tr><th>状态</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td><code>none</code></td><td>未加入联盟</td></tr>
            <tr><td><code>manual</code></td><td>后台手动加入（不检测）</td></tr>
            <tr><td><code>auto</code></td><td>JS 上报自动加入（每日检测）</td></tr>
            <tr><td><code>pending</code></td><td>待审核</td></tr>
            <tr><td><code>broken</code></td><td>连续检测失败达阈值，已移出</td></tr>
          </tbody>
        </table>
        <table>
          <thead><tr><th>钩子</th><th>位置</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td><code>sidebar_bottom</code></td><td>前台首页侧边栏</td><td>注入「🌀 虫洞联盟」入口（含成员数，点击前往 wormhole 页）</td></tr>
            <tr><td><code>admin_sidebar</code></td><td>后台侧边栏</td><td>注入「虫洞联盟」管理入口（<code>/admin/plugin.php?p=wormhole</code>，成员管理/联盟设置/检测）</td></tr>
          </tbody>
        </table>
        <h3>外站嵌入代码</h3>
        <p>联盟成员需要在页面中嵌入以下 JS（后台虫洞联盟管理页可复制）：</p>
        <pre><code>&lt;script&gt;
(function(){
    var d=document,s=d.createElement('script');
    s.src='https://你的主站/api/?endpoint=wormhole.js';
    s.async=1;
    d.body.appendChild(s);
})();
&lt;/script&gt;</code></pre>
        <p>定时检测：可配 crontab 每天执行 <code>plugins/wormhole/cron_check.php</code>（抓取 auto 成员页面检查是否仍含联盟代码，失败累计达阈值标记 broken）：</p>
        <pre><code>0 3 * * * php /path/to/plugins/wormhole/cron_check.php</code></pre>
        <p>相关 API 端点：<code>wormhole</code>（成员列表）、<code>wormhole.js</code>（嵌入脚本）、<code>wormhole-teleport</code>（随机传送）、<code>wormhole-join</code>（加入上报，返回 GIF）；插件未启用时这些端点返回 403（join 返回透明 GIF）。</p>
      </section>

      <section id="ch6-6" class="doc-section">
        <h2>6.6 友链自动收录 (auto-link)</h2>
        <p>当用户从挂了本站友链的外站点击进入时，系统自动检测来路、验证回链、抓取 TDK、检查违禁词与黑名单，通过后自动收录。</p>
        <p><strong>工作流程</strong>：PHP 渲染页面时捕获 Referer → 过滤本站与搜索引擎 → 插件在 <code>after_footer</code> 钩子注入 JS，延迟 2 秒发送 <code>/api/?endpoint=auto-link&ref=xxx</code> → 后端 <code>AutoLinkModel::process()</code> 抓取对方首页验证回链、抓取 TDK、检查违禁词/黑名单/频率限制/重复域名 → 插入数据库。</p>
        <p>配置项（后台插件管理页「友链收录」→ 管理，<code>/admin/plugin.php?p=auto-link</code>；键名统一 <code>plugin_auto-link_*</code>）：<code>plugin_auto-link_enable</code>（开关）、<code>plugin_auto-link_need_review</code>（是否需审核）、<code>plugin_auto-link_default_category</code>（默认分类）、<code>plugin_auto-link_banned_words</code>（违禁词）。</p>
        <table>
          <thead><tr><th>钩子</th><th>位置</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td><code>after_footer</code></td><td>前台公共底部</td><td>在 <code>&lt;/body&gt;</code> 前注入检测 JS（仅 <code>autolink_enable=1</code> 时输出）</td></tr>
          </tbody>
        </table>
        <div class="tip">
          <div class="tip-title">主题集成要点</div>
          <p>检测 JS 由<strong>插件自身</strong>通过 <code>after_footer</code> 钩子注入，主题<strong>无需</strong>再硬编码任何自动收录代码——但主题 footer.php 必须调用 <code>Plugin::hook('after_footer')</code>（放在 <code>&lt;/body&gt;</code> 之前），否则该插件启用后功能不生效。</p>
        </div>
        <p>安全机制：Referer 预过滤、搜索引擎排除、内网地址防护（<code>Security::isInternalHost()</code>）、黑名单检查（核心 <code>blacklist</code> 表）、频率限制、回链验证、违禁词检查、重复域名检查。插件未启用时访问 <code>auto-link</code> 端点返回 1x1 透明 GIF。</p>
      </section>

      <section id="ch6-7" class="doc-section">
        <h2>6.7 图片灯箱 (lightbox)</h2>
        <p>纯前端钩子插件，无数据库影响。详情页图片点击放大，自动给图片加 <code>data-lightbox</code> 属性。内置轻量灯箱实现，无需外部依赖。</p>

        <h3>钩子与模板挂接</h3>
        <table>
          <thead><tr><th>钩子</th><th>位置</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td><code>after_footer</code></td><td>前台</td><td>在页面底部注入灯箱 CSS + JS</td></tr>
          </tbody>
        </table>

        <h4>插件注入效果</h4>
        <p>插件通过 <code>after_footer</code> 钩子注入轻量 CSS + JS（无需外部依赖），自动为 <code>.site-details img</code> 与 <code>.article-content img</code> 绑定点击放大，支持键盘 ESC 关闭；不改变原图 DOM 与链接行为。</p>
      </section>

      <section id="ch6-8" class="doc-section">
        <h2>6.8 图片ALT (auto-alt)</h2>
        <p>纯前端钩子插件，无数据库影响。通过 <code>after_footer</code> 钩子注入 JS，自动给页面中缺少 <code>alt</code> 属性的 <code>&lt;img&gt;</code> 补填站点名称或描述，提升 SEO 与无障碍访问。</p>
        <table>
          <thead><tr><th>钩子</th><th>位置</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td><code>after_footer</code></td><td>前台公共底部</td><td>注入补 alt 脚本</td></tr>
          </tbody>
        </table>
        <p>与灯箱（lightbox）插件一样依赖主题在 <code>footer.php</code> 中调用 <code>Plugin::hook('after_footer')</code>。</p>
      </section>

      <section id="ch6-9" class="doc-section">
        <h2>6.9 邮箱通知 (notify)</h2>
        <p>通过原生 PHP socket 实现 SMTP 邮件发送，在站点提交、审核通过/拒绝、用户反馈时自动通知管理员和提交者。</p>

        <h3>触发场景</h3>
        <table>
          <thead><tr><th>场景</th><th>触发钩子</th><th>通知对象</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td>前台提交站点</td><td><code>site_submitted</code></td><td>管理员（always）</td><td>始终通知站长，不受邮箱配置影响</td></tr>
            <tr><td>审核通过</td><td><code>site_approved</code></td><td>管理员 + 提交者（如有邮箱）</td><td>"通过"按钮或"编辑并发布"都会触发</td></tr>
            <tr><td>审核拒绝</td><td><code>site_rejected</code></td><td>管理员 + 提交者（如有邮箱）</td><td>拒绝操作触发，提交者无邮箱则跳过</td></tr>
            <tr><td>用户反馈</td><td><code>feedback_submitted</code></td><td>管理员（always）</td><td>收到反馈后通知站长</td></tr>
          </tbody>
        </table>

        <h3>数据库影响</h3>
        <table>
          <thead><tr><th>影响</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td><code>notify_logs</code> 表</td><td>记录每次邮件发送的状态、收件人、主题和失败原因</td></tr>
            <tr><td><code>sites.submit_email</code></td><td>核心 sites 表字段，存储前台提交者填写的联系邮箱（notify 插件读取用于审核结果通知）</td></tr>
            <tr><td>17 条配置项</td><td>总开关（plugin_notify_enabled）、SMTP 服务器/端口/用户名/密码/加密、发件人、收件人、4 个通知开关、4 条审核结果邮件模板（通过/拒绝各标题+正文）</td></tr>
          </tbody>
        </table>

        <h3>SMTP 配置</h3>
        <p>启用后进入插件管理页（<code>/admin/plugin.php?p=notify</code>；另有基础设置导航行直达链接）的「SMTP 邮箱配置」卡片配置：</p>
        <table>
          <thead><tr><th>配置项</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td>SMTP 服务器</td><td>如 smtp.qq.com、smtp.163.com</td></tr>
            <tr><td>端口</td><td>常用 465（SSL）或 587（TLS）</td></tr>
            <tr><td>用户名/密码</td><td>邮箱账号和授权码（非登录密码）</td></tr>
            <tr><td>加密方式</td><td>ssl / tls / none</td></tr>
            <tr><td>发件人邮箱/名称</td><td>邮件中显示的发件人</td></tr>
            <tr><td>收件人邮箱</td><td>管理员通知邮箱，多个用英文逗号分隔</td></tr>
            <tr><td>通知开关</td><td>分别控制提交/反馈/通过/拒绝四种通知</td></tr>
            <tr><td>审核结果邮件模板</td><td>发给提交者的「审核通过/拒绝」邮件，标题与正文可分别自定义，支持 {site_name}/{site_url}/{site_title} 变量，留空使用默认模板</td></tr>
          </tbody>
        </table>

        <h3>测试发送</h3>
        <p>插件管理页面（<code>/admin/plugin.php?p=notify</code>）提供：</p>
        <ul>
          <li><strong>SMTP 测试发送</strong>：输入任意邮箱地址，立即发送测试邮件验证配置是否正确</li>
          <li><strong>发送日志</strong>：分页查看所有通知记录，支持按类型/状态筛选</li>
          <li><strong>清空日志</strong>：一键清空历史发送记录</li>
        </ul>

        <h3>通知行为细节</h3>
        <ul>
          <li><strong>无邮箱的提交者</strong>：通过/拒绝通知只发送给管理员，不尝试通知提交者（不会报错或空发）</li>
          <li><strong>审核通过</strong>：在「提交审核」页直接点「通过」、点「编辑并发布」、或在「站点管理」编辑 pending 站点为 published，都会触发 site_approved 钩子</li>
          <li><strong>HTML 邮件模板</strong>：内置响应式邮件模板，含站点名称、URL、审核结果和操作按钮</li>
          <li><strong>自定义审核模板</strong>：后台插件管理页（<code>/admin/plugin.php?p=notify</code>）可分别设置「审核通过 / 审核拒绝」发给提交者的邮件标题与正文（支持 HTML），变量 {site_name}=提交站点名称、{site_url}=站点网址、{site_title}=本站站名；留空则使用默认模板（标题如「您提交的XX站点审核已通过」）</li>
          <li><strong>失败重试</strong>：SMTP 连接失败时记录错误日志但不中断页面流程</li>
        </ul>

        <h3>提交者邮箱采集</h3>
        <p>前台提交表单（<code>/templates/default/submit.php</code>）已增加邮箱输入框。API 端点 <code>/api/?endpoint=submit</code> 接收并写入 <code>sites.submit_email</code> 字段。没有邮箱的提交不影响正常收录。</p>
      </section>

      <section id="ch6-10" class="doc-section">
        <h2>6.10 数据库备份 (dbtool)</h2>
        <p>数据库备份与恢复工具：一键备份（纯 PHP PDO 导出当前表前缀下全部表结构与数据为 SQL）、下载备份到本地、删除备份、从备份文件恢复、上传 SQL 文件导入。备份存储于 <code>data/backups/</code>，文件名严格校验并防路径穿越。</p>
        <p><strong>无任何钩子</strong>：后台入口由插件管理页自动提供——该插件目录存在 <code>admin.php</code>，启用后在「插件管理」点击「管理」进入（<code>/admin/plugin.php?p=dbtool</code>），不会出现在侧边栏导航中。</p>
      </section>

      <section id="ch6-11" class="doc-section">
        <h2>6.11 多用户 / 用户中心 (multiuser)</h2>
        <p>为前台提供完整多用户体系：<strong>用户基座</strong>（注册 / 登录 / 登出、个人中心、账号设置、提交站点自动归属、右上角账户入口、后台用户管理）+ <strong>会员模块</strong>（<strong>会员等级体系</strong>、积分、虚拟币钱包、每日签到、关注粉丝好友、收藏、我的站点与认领、邮箱 / 手机 / 实名认证、扩展资料）+ <strong>内置服务</strong>（短信验证码、实名自动核验、支付充值）。</p>
        <p>用户中心导航统一收口在<strong>顶栏右上角「头像 + 昵称」下拉</strong>（概览 / 账号设置 / 各模块 / 插件对接项 / 我的主页 / 返回首页 / 退出登录），页面内不再重复渲染 Tab 条；三处入口（顶栏下拉、站点头部组件、插件挂载点）共用同一份数据源 <code>mu_nav_items()</code>。手机端（≤640px）该下拉会自动变成<strong>底部弹层</strong>（遮罩 + 上滑动画 + 锁背景滚动），单手可及。</p>
        <p>用户中心<strong>不加载主题的 CSS</strong>，页面样式全部来自 <code>.mu-*</code> 自带 class（插件渲染整页时请只用这套 class；后台页面不受影响）。列表图片一律 <code>loading="lazy" decoding="async"</code>，头像走 <code>mu_avatar_html()</code>（骨架 → 淡入 → 失败回落首字母）。</p>
        <p>设计底线：<strong>不修改 <code>core/</code> 任何文件、不向网站根目录写任何文件</strong>，全部内容都在 <code>plugins/multiuser/</code> 内，可整体拷贝或整体删除。</p>

        <h3>前台入口（三种 URL 模式自动适配）</h3>
        <table>
          <thead><tr><th>页面</th><th>伪静态</th><th>原始入口</th></tr></thead>
          <tbody>
            <tr><td>登录 / 注册</td><td><code>/user/login/</code>、<code>/user/register/</code></td><td><code>/plugins/multiuser/public/index.php?action=login</code></td></tr>
            <tr><td>个人中心</td><td><code>/ucenter/</code>、<code>/ucenter/{模块}/</code></td><td><code>.../public/index.php?action=ucenter</code></td></tr>
            <tr><td>用户主页</td><td><code>/user/{用户ID}/</code></td><td><code>.../public/index.php?action=user&amp;id=</code></td></tr>
            <tr><td>支付回调</td><td>—</td><td><code>/plugins/multiuser/public/pay.php?c=notify&amp;ch=渠道</code></td></tr>
          </tbody>
        </table>
        <p>URL 统一由 <code>mu_url()</code> 生成，后台「多用户管理 → 概览」的「前台页面链接一览」可直接点开验证当前模式下的真实链接。</p>

        <h3>自带模块（后台可单独开关）</h3>
        <table>
          <thead><tr><th>模块</th><th>功能</th><th>主要数据表</th></tr></thead>
          <tbody>
            <tr><td><code>vip</code></td><td><strong>会员等级体系</strong>：等级表（普通用户 / 黄金 / 钻石 / 至尊，站长可增删改价）、虚拟币购买或人民币直购升级、权限矩阵（提交站点 / 发表文章 / 认领站点 的最低身份）、认领计费（每次消耗多少虚拟币，0=免费）、后台用户列表可直接授予等级</td><td><code>multiuser_vip_tier</code>、multiuser_users.vip_tier_id、multiuser_pay_order.tier_id</td></tr>
            <tr><td><code>level</code></td><td><strong>积分等级称号</strong>：按积分自动算 Lv1-Lv9，每档一个称号（新手上路 / 初来乍到 / … / 殿堂宗师）+ 彩色徽章，<strong>纯展示不参与权限</strong>；徽章出现在用户中心顶栏下拉、概览个人信息卡、用户主页、站点头部组件、后台用户列表，「我的积分」页有等级进度。站长可改称号名 / 积分门槛 / 徽章色 / 图标，可单档隐藏</td><td><code>multiuser_level_title</code>（不写 multiuser_users.level）</td></tr>
            <tr><td><code>points</code></td><td><strong>会员积分</strong>：积分余额/流水、注册与每日登录送分（<strong>等级不再由积分计算</strong>）</td><td>users.points、<code>multiuser_points_log</code></td></tr>
            <tr><td><code>wallet</code></td><td>虚拟币余额/流水、充值（接好支付渠道即真实充值）</td><td>users.coin、<code>multiuser_coin_log</code></td></tr>
            <tr><td><code>multiuser_checkin</code></td><td>每日签到、连续天数、奖励联动积分（<strong>签到是一行紧凑区块，显示在「概览」页</strong>，由模块挂 <code>mu_center_overview</code> 插槽插入，不占菜单 / 独立页面、不含月历）</td><td><code>multiuser_checkin</code></td></tr>
            <tr><td><code>social</code></td><td>关注/粉丝、好友申请与处理</td><td><code>multiuser_follow</code>、<code>multiuser_friend</code></td></tr>
            <tr><td><code>multiuser_favorite</code></td><td>收藏站点（<strong>不自动注入</strong>，主题在需要的位置调用 <code>mu_favorite_button()</code>）、收藏列表</td><td><code>multiuser_favorite</code></td></tr>
            <tr><td><code>site_manage</code></td><td>编辑自己名下站点、已有站点认领 / 站长认证（<strong>按域名认领</strong>，file/meta/dns/人工 四种验证；只能认领已收录且无主的站点）</td><td><code>multiuser_site_claim</code>、sites.mu_user_id</td></tr>
            <tr><td><code>verify</code></td><td>邮箱验证、手机绑定（可走短信真实下发）、实名认证（人工或自动核验）</td><td><code>multiuser_verify_code</code>、multiuser_users 认证列</td></tr>
            <tr><td><code>profile_ext</code></td><td>头像 / 性别 / 简介（嵌入账号设置页）</td><td>multiuser_users.avatar/gender/bio</td></tr>
            <tr><td><code>sms</code> / <code>realname</code> / <code>pay</code></td><td>三大服务：短信验证码、实名自动核验、支付充值（各带后台配置卡）</td><td><code>multiuser_pay_order</code></td></tr>
          </tbody>
        </table>

        <h3>内置服务配置</h3>
        <ul>
          <li><strong>短信验证码</strong>：腾讯云 / 阿里云（纯 PHP 签名，无需 SDK），后台填 key + 签名 + 模板即用；发送失败错误直接透出，不回显验证码明文。</li>
          <li><strong>实名认证</strong>：默认人工审核；可选阿里云市场「身份证二要素」（填 AppCode），一致即通过、不一致即驳回、接口异常自动转人工兜底。</li>
          <li><strong>支付充值</strong>：支付宝官方（RSA2，PC/手机自动选产品）、易支付（彩虹协议，可走支付宝与微信通道）。回调统一走 <code>public/pay.php</code>，验签 + 金额核对 + 幂等入账三重保障，金额不符自动关单并记日志。</li>
          <li><strong>邮箱验证码</strong>：通道 <code>auto</code> 时自动调用 notify 插件的 SMTP 真实发信，失败回退页面显示；<code>dev</code> 模式始终页面回显（仅自测用）。</li>
          <li><strong>会员等级</strong>：后台「会员等级」增删等级并填虚拟币价 / 人民币价（都填则两种购买按钮都出现，都为 0 则只能后台授予），「会员权限」分别为提交站点 / 发表文章 / 认领站点 设最低身份并设认领扣币数；用户管理列表行内可手动授予等级。</li>
          <li><strong>积分等级</strong>：后台「积分等级」Tab 改 Lv1-Lv9 的称号名 / 积分门槛 / 徽章色 / 图标，可单档隐藏；等级由积分实时算出（取满足门槛的最高档），<b>只用于显示徽章</b>，不参与权限判定，改门槛立即生效、无需刷数据。</li>
          <li><strong>功能模块开关</strong>：基础设置里的开关列表由<strong>模块注册表驱动</strong>（每个模块用 <code>$adminSwitch</code> 声明自己的开关名），新增模块自动出现；被关掉的模块仍留在列表里，随时能开回来。</li>
        </ul>

        <h3>扩展点（其他插件对接用）</h3>
        <ul>
          <li><strong>生命周期</strong>：filter <code>mu_before_register / mu_before_login / mu_user_can</code>；hook <code>mu_after_register / mu_after_login / mu_login_failed / mu_after_logout / mu_profile_updated / mu_password_changed / mu_status_changed / mu_user_deleted</code>，模块另增 <code>mu_points_changed / mu_coin_changed / mu_checked_in / mu_realname_submitted / mu_vip_changed</code>。</li>
          <li><strong>前台插槽</strong>：<code>mu_center_tabs</code>（加 Tab，文章插件就在这里挂「发表文章 / 文章管理」；顶栏右下头像下拉与个人中心 Tab 条共用同一份数据源 <code>mu_nav_items()</code>）、<code>mu_center_overview / mu_center_after_sites / mu_profile_sections</code>、<code>mu_render_page_{action}</code>、<code>mu_handle_post_{action}</code>、<code>mu_account_menu</code>。</li>
          <li><strong>跨插件闸门</strong>：<code>site_submit_allow</code>（核心前台提交站点 API 的前置过滤器，vip 模块用它做“某等级以上才能提交站点”）。</li>
          <li><strong>后台插槽</strong>：<code>mu_admin_sections</code>（管理卡）、<code>mu_admin_user_table_head/row</code>、<code>mu_admin_user_row_actions</code>、<code>mu_admin_action_{action}</code>。</li>
          <li><strong>门面 API</strong>：<code>MultiUser::id/current/isLoggedIn/get/findByUsername</code>、<code>meta/setMeta/allMeta</code>、<code>can/canBool</code>、<code>url</code>、<code>emit/apply</code>；模块互调用 <code>MuModules::get('points')->change(...)</code>。</li>
        </ul>

        <h3>日志与停用</h3>
        <ul>
          <li>业务日志写入 <code>multiuser</code> 频道（<code>data/logs/YYYYMMDD/multiuser.log</code>），异常走 <code>plugin_error</code>；后台「基础设置 → 日志设置」可单独开关（插件启用时才显示该频道）。</li>
          <li><strong>停用</strong>：数据保留，前台与扩展功能整体 404；单独关模块只隐藏菜单/页面。<strong>卸载</strong>：自动删 multiuser_users 等 13 张表、移除 <code>sites.mu_user_id</code>、清配置。</li>
        </ul>
        <p>📄 完整说明见 <code>plugins/multiuser/README.md</code>，扩展开发规范见 <code>plugins/multiuser/docs/EXTEND.md</code>，可运行范例见 <code>plugins/multiuser/examples/mu_demo_vip/</code>。</p>
      </section>

    </section>

    <!-- ===== 第七章 参考文档 ===== -->
    <section id="ch7" class="doc-section">
      <h1>第七章 参考文档 <button class="share-anchor" data-anchor="ch7" title="复制章节链接">🔗</button></h1>

      <section id="ch7-1" class="doc-section">
        <h2>7.1 API 接口</h2>
        <p>所有 API 通过 <code>/api/?endpoint={端点名}</code>（或伪静态 <code>/api/{端点名}</code>）访问。POST 接口默认需要 CSRF 校验（Token 放在 <code>X-CSRF-Token</code> 头或 <code>csrf_token</code> 字段，页面模板会输出 <code>csrf-token</code> meta），<code>click/rate/feedback</code> 三个公开端点豁免。</p>
        <table>
          <thead><tr><th>端点</th><th>方法</th><th>说明</th><th>鉴权</th></tr></thead>
          <tbody>
            <tr><td><code>sites</code></td><td>GET</td><td>分类站点列表（category=slug、page、sort=br/newest/views/clicks）</td><td>无</td></tr>
            <tr><td><code>featured</code></td><td>GET</td><td>推荐站点</td><td>无</td></tr>
            <tr><td><code>site</code></td><td>GET</td><td>站点详情</td><td>无</td></tr>
            <tr><td><code>search</code></td><td>GET</td><td>搜索站点</td><td>无</td></tr>
            <tr><td><code>submit</code></td><td>POST</td><td>提交站点（CSRF；核心自带，<code>enable_submit</code> 关闭时返回 403）</td><td>CSRF</td></tr>
            <tr><td><code>click</code></td><td>POST</td><td>记录点击</td><td>无</td></tr>
            <tr><td><code>fetch-tdk</code></td><td>POST</td><td>获取 TDK + 权重（CSRF；支持 internal HMAC 签名）</td><td>CSRF</td></tr>
            <tr><td><code>update-meta</code></td><td>POST</td><td>更新站点 TDK + 权重</td><td>CSRF</td></tr>
            <tr><td><code>rate</code></td><td>POST</td><td>提交评分（id、rating=1~5，IP 防刷）</td><td>无</td></tr>
            <tr><td><code>feedback</code></td><td>POST</td><td>提交问题反馈</td><td>无</td></tr>
            <tr><td><code>wormhole</code></td><td>GET</td><td>联盟成员列表（<strong>wormhole 插件</strong>注册，未启用则 404）</td><td>无</td></tr>
            <tr><td><code>wormhole.js</code></td><td>GET</td><td>联盟嵌入 JS 脚本（wormhole 插件）</td><td>无</td></tr>
            <tr><td><code>wormhole-teleport</code></td><td>GET</td><td>虫洞随机传送（wormhole 插件）</td><td>无</td></tr>
            <tr><td><code>wormhole-join</code></td><td>GET</td><td>加入上报，返回透明 GIF（wormhole 插件）</td><td>无</td></tr>
            <tr><td><code>auto-link</code></td><td>GET</td><td>友链自动收录触发（ref 参数，返回透明 GIF；<strong>auto-link 插件</strong>注册）</td><td>无</td></tr>
          </tbody>
        </table>
        <h3>端点注册机制（谁提供谁注册）</h3>
        <p><code>api/index.php</code> 只做分发，不写死任何端点：</p>
        <ul>
          <li><strong>核心端点</strong>：<code>core/ApiRoutes.php</code> 的 <code>ApiRoutes::coreRoutes()</code> 声明，格式 <code>[HTTP方法, 处理函数, 是否豁免CSRF, 是否支持内部HMAC签名]</code>，后两项省略即默认需要 CSRF、不支持内部签名。</li>
          <li><strong>插件端点</strong>：插件在 <code>include.php</code> 里用 <code>Plugin::addFilter('api_routes', ...)</code> 注册，插件停用即自动失效（如 wormhole 的 4 个端点、auto-link 的 <code>auto-link</code>）。</li>
          <li><strong>open/* 端点</strong>：由 <code>core/OpenApi.php</code> 注册表管理，插件在 <code>api.php</code> 声明，启用后自动注册。</li>
          <li><strong>插件守卫</strong>：端点依赖插件但处理函数仍在核心时，由插件用 <code>Plugin::addFilter('api_plugin_guards', ...)</code> 声明「端点 =&gt; 插件名」，未启用返回 403。submit 端点 2026-09-20 已收归核心，改由 <code>enable_submit</code> 开关控制，不再走守卫。</li>
        </ul>
        <h3>开放 API（API Key 鉴权，open/*）</h3>
        <p>需在后台「API 密钥」创建 Key，请求头携带 <code>X-API-Key</code>（或参数 <code>api_key</code>，POST 也支持 JSON 请求体中的 <code>api_key</code> 字段），响应头返回 <code>X-RateLimit-*</code> 限流信息。API Key 视为受信凭证：除查询外，还提供站点<strong>发布 / 编辑 / 删除</strong>与<strong>分类新增 / 编辑 / 删除</strong>，App、小程序、前台自定义提交页可直接调用（免 CSRF）。</p>
        <p>📄 完整《开放 API 对接文档》（含各接口请求/响应示例与代码示例）：<code>data/docs/api-guide.md</code>；后台「API 密钥」页面的使用说明为实时清单（已启用插件接口自动出现）。</p>
        <h4>站点查询</h4>
        <table>
          <thead><tr><th>端点</th><th>方法</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td><code>open/sites</code></td><td>GET</td><td>开放站点列表（category/page/limit/sort=views|clicks|br|newest|name）</td></tr>
            <tr><td><code>open/site</code></td><td>GET</td><td>开放站点详情（id）</td></tr>
            <tr><td><code>open/site/check</code></td><td>GET</td><td>网址收录/审核状态查询（url，App 查收录进度、提交前查重用）</td></tr>
            <tr><td><code>open/site/related</code></td><td>GET</td><td>相关站点（id、limit）</td></tr>
            <tr><td><code>open/featured</code></td><td>GET</td><td>推荐位站点（limit）</td></tr>
            <tr><td><code>open/rank</code></td><td>GET</td><td>开放排行榜（type=views|clicks|br_pc|br_mobile|newest）</td></tr>
            <tr><td><code>open/search</code></td><td>GET</td><td>开放搜索（q）</td></tr>
            <tr><td><code>open/stats</code></td><td>GET</td><td>开放统计</td></tr>
          </tbody>
        </table>
        <h4>站点发布 / 编辑 / 删除（写接口）</h4>
        <table>
          <thead><tr><th>端点</th><th>方法</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td><code>open/submit</code></td><td>POST</td><td>发布/提交站点（name/url/category_id 必填；默认 published，可传 status=pending）</td></tr>
            <tr><td><code>open/site/update</code></td><td>POST</td><td>编辑站点（id + 部分更新：名称/网址/分类/描述/标签/权重/状态/推荐/排序）</td></tr>
            <tr><td><code>open/site/delete</code></td><td>POST</td><td>删除站点（id）</td></tr>
          </tbody>
        </table>
        <h4>分类管理</h4>
        <table>
          <thead><tr><th>端点</th><th>方法</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td><code>open/categories</code></td><td>GET</td><td>开放分类列表（含站点数与 SEO 信息）</td></tr>
            <tr><td><code>open/category/create</code></td><td>POST</td><td>新增分类（name/slug 必填，slug 唯一）</td></tr>
            <tr><td><code>open/category/update</code></td><td>POST</td><td>编辑分类（id + 部分更新）</td></tr>
            <tr><td><code>open/category/delete</code></td><td>POST</td><td>删除分类（分类下仍有站点时返回 40901）</td></tr>
          </tbody>
        </table>
        <h4>系统查询</h4>
        <table>
          <thead><tr><th>端点</th><th>方法</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td><code>open/plugins</code></td><td>GET</td><td>插件列表与启用状态（判断哪些插件接口可用）</td></tr>
          </tbody>
        </table>
        <h4>核心自带接口（始终可用）</h4>
        <p>下列接口由核心 <code>core/OpenApi.php</code> 的 <code>coreEndpoints()</code> 声明，<strong>不依赖任何插件</strong>，装上就有：</p>
        <table>
          <thead><tr><th>能力</th><th>端点（节选）</th><th>方法</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td>友情链接</td><td><code>open/friendlinks</code></td><td>GET</td><td>友链列表（<code>status=all</code> 返回全部）</td></tr>
            <tr><td>友情链接</td><td><code>open/friendlink/create</code> / <code>open/friendlink/update</code> / <code>open/friendlink/delete</code></td><td>POST</td><td>友链新增 / 编辑 / 删除</td></tr>
          </tbody>
        </table>

        <h4>内置插件接口（插件启用后自动注册）</h4>
        <p>内置插件在各自目录提供 <code>api.php</code> 接口声明：插件<strong>启用后</strong>其 <code>open/插件/*</code> 接口自动注册并在后台「API 密钥」使用说明中自动展示查询案例与说明；停用后接口失效（返回 403 / 40301）。</p>
        <table>
          <thead><tr><th>插件</th><th>端点（节选）</th><th>方法</th><th>说明</th></tr></thead>
          <tbody>
            <tr><td>文章</td><td><code>open/article/list</code> / <code>open/article/detail</code></td><td>GET</td><td>文章列表/详情</td></tr>
            <tr><td>文章</td><td><code>open/article/publish</code> / <code>open/article/update</code> / <code>open/article/delete</code></td><td>POST</td><td>文章发布/编辑/删除</td></tr>
            <tr><td>虫洞联盟</td><td><code>open/wormhole/members</code> / <code>open/wormhole/stats</code> / <code>open/wormhole/random</code></td><td>GET</td><td>联盟成员/统计/随机成员</td></tr>
          </tbody>
        </table>
        <div class="tip">
          <div class="tip-title">开放 API 约定</div>
          <p>成功响应 <code>{success:true, code:0, message:"ok", data:{...}}</code>；失败 <code>{success:false, code:错误码, message:"原因"}</code>。错误码：40101 缺 Key、40102 Key 无效、42901 超限、40001 参数错误、40301 插件未启用、40401 资源不存在、40901 冲突。列表接口分页字段 <code>data.total/page/limit/total_pages</code>。写接口默认操作任意站点（受信凭证），请勿将 Key 交给不可信方；接口被调用时会写入 <code>open_api</code> 日志频道（后台「日志设置」可开关）。</p>
        </div>
      </section>

      <section id="ch7-2" class="doc-section">
        <h2>7.2 日志系统</h2>
        <p>通过 <code>Logger::log($channel, $message)</code> 写入日志，按日期分目录、按频道分文件存储。</p>
        <pre><code>// 写单条日志
Logger::log('admin_site', "[编辑] 站点ID={$siteId}，结果=成功");

// 批量写日志
Logger::logs('wormhole_check', [
    "检测通过：site_id=1",
    "检测失败：site_id=3，原因=404",
]);

// 判断某频道是否开启（可在耗时日志前使用）
if (Logger::isEnabled('autolink')) {
    Logger::log('autolink', $detail);
}

// 获取日志文件路径
$file = Logger::getLogFile('wormhole_join');
// 返回：data/logs/20260808/wormhole_join.log</code></pre>
        <p>日志目录：<code>data/logs/YYYYMMDD/{channel}.log</code>，单行格式 <code>[HH:MM:SS] 内容</code>。</p>

        <h3>开关配置（后台操作）</h3>
        <p>后台「基础设置 - 基础信息 - 日志设置」提供完整开关界面：</p>
        <ul>
          <li><strong>日志总开关</strong> <code>log_global</code>：关闭后所有日志停止写入；关闭时不会改动各频道开关值，重新开启后按原频道设置生效</li>
          <li><strong>频道独立开关</strong> <code>log_{channel}</code>：总开关开启后自动展开，可按频道单独开启/关闭（默认全部开启）</li>
        </ul>
        <p>全部频道（分组与后台界面一致；标「插件」的分组由对应插件通过 <code>log_channels</code> 过滤器注册，插件启用时才显示）：</p>
        <table>
          <thead><tr><th>分组</th><th>频道</th></tr></thead>
          <tbody>
            <tr><td>虫洞联盟（wormhole 插件）</td><td><code>wormhole_join</code>、<code>wormhole_check</code>、<code>wormhole_model</code>、<code>wormhole_display</code>、<code>admin_wormhole</code>、<code>admin_blacklist</code></td></tr>
            <tr><td>友链自动收录（auto-link 插件）</td><td><code>autolink</code></td></tr>
            <tr><td>多用户（multiuser 插件）</td><td><code>multiuser</code></td></tr>
            <tr><td>应用中心（核心自带）</td><td><code>appcenter</code></td></tr>
            <tr><td>安全风控</td><td><code>security_ratelimit</code>、<code>security_csrf</code>、<code>security_referer</code></td></tr>
            <tr><td>跳转与 API</td><td><code>go_jump</code>、<code>api_5118</code>、<code>api_tdk</code>、<code>open_api</code></td></tr>
            <tr><td>后台管理审计</td><td><code>admin_auth</code>、<code>admin_site</code>、<code>admin_category</code>、<code>admin_feature</code>、<code>admin_setting</code>、<code>admin_api_key</code></td></tr>
            <tr><td>系统与数据库</td><td><code>database_error</code>、<code>plugin_error</code>、<code>plugin_info</code>、<code>plugin_uninstall</code>、<code>search_fallback</code>、<code>upgrade_tool</code></td></tr>
          </tbody>
        </table>
        <p>除内置频道外任意频道均可写入（如 <code>Logger::log('my_channel', ...)</code>），未配置开关的频道默认开启。新插件请在 <code>include.php</code> 注册 <code>log_channels</code> 过滤器声明自己的频道，不要在后台页面写死。</p>
      </section>

      <section id="ch7-3" class="doc-section">
        <h2>7.3 伪静态配置</h2>
        <p>伪静态系统支持三种模式（配置入口：后台「基础设置 → 伪静态设置」<code>/admin/settings.php?tab=rewrite</code>，核心自带功能）：</p>
        <table>
          <thead><tr><th>模式</th><th>首页</th><th>分类页</th><th>详情页</th></tr></thead>
          <tbody>
            <tr><td>dynamic</td><td><code>/</code></td><td><code>/index.php?route=category&amp;slug=tech</code></td><td><code>/index.php?route=site&amp;id=1</code></td></tr>
            <tr><td>rewrite</td><td><code>/</code></td><td><code>/category/tech/</code></td><td><code>/site/1/</code></td></tr>
            <tr><td>index</td><td><code>/index.php</code></td><td><code>/index.php/category/tech/</code></td><td><code>/index.php/site/1/</code></td></tr>
          </tbody>
        </table>
        <p>分类页分页格式 <code>category/{slug}/page-{n}/</code>；核心 5 个页面（home/category/category_page/site/search）的 URL 格式均可自定义（占位符 <code>{%slug%}</code>、<code>{%id%}</code>、<code>{%page%}</code>、<code>{%q%}</code>）。submit / wormhole / article 等插件页面与 multiuser 的用户页（<code>/user/login/</code>、<code>/ucenter/</code> 等）由插件启用后自动出现在同一设置页（带「插件」标记，停用自动隐藏）；插件如何注册自己的路由见 <a href="#ch4-9">4.9 插件自定义路由（伪静态）</a>。后台可按当前配置自动生成 Apache <code>.htaccess</code> 与 Nginx 规则（含 <code>core/</code>、<code>config/</code>、<code>install/</code>、<code>.git/</code>、模板 PHP 文件的访问防护），并可一键写入项目根 .htaccess。</p>
      </section>

      <section id="ch7-4" class="doc-section">
        <h2>7.4 安全规范</h2>
        <ul>
          <li><strong>输出转义</strong>：所有输出到 HTML 的内容必须使用 <code>Theme::e()</code> / <code>Security::e()</code>；HTML 属性值使用 <code>Theme::eAttr()</code> / <code>Security::eAttr()</code></li>
          <li><strong>URL 生成</strong>：必须使用 <code>Theme::url()</code> / <code>Rewrite::url()</code> 生成 URL，不能硬编码</li>
          <li><strong>CSRF 防护</strong>：所有 POST 表单必须包含 <code>Security::csrfField()</code>（或 <code>$_SESSION['csrf_token']</code>），后端使用 <code>Security::verifyCSRFToken()</code> 校验</li>
          <li><strong>输入过滤</strong>：<code>Security::cleanString()</code> 清洗字符串、<code>Security::int()</code> 清洗整数、<code>Security::enum()</code> 枚举白名单、<code>Security::validateSlug()</code> 校验 slug、<code>Security::validateUrl()</code> 校验 URL、<code>Security::cleanHtml()</code> 清洗富文本、<code>Security::normalizeHtml()</code> 保存 HTML 源码字段、<code>Security::cleanTags()</code> 清洗标签</li>
          <li><strong>HTML 源码字段（重要）</strong>：收录规则、广告代码、页脚代码、模块 HTML 这类「允许站长填 HTML」的字段，<b>保存一律用 <code>Security::normalizeHtml()</code></b>（<b>只做白名单清洗，不解码</b>），<b>回显到 <code>&lt;textarea&gt;</code> 一律用 <code>Security::eTextarea()</code></b>（<code>double_encode=true</code>，整体转义一层）。
            模型是「<b>文本框 = HTML 源码编辑器，存什么显示什么</b>」：写 <code>&lt;ol&gt;</code> 前台渲染成真列表，写 <code>&amp;lt;ol&amp;gt;</code> 前台显示成文字 <code>&lt;ol&gt;</code>，两种写法互不干扰且往返幂等。
            用错会出毛病：用 <code>e()</code>（<code>double_encode=false</code>）回显，文本框就分不清"真标签"和"想当文字显示的标签"；
            在保存端解码（曾经这么做），会把站长刻意写的 <code>&amp;lt;a href=…&amp;gt;</code> 还原成真链接，前台凭空多出链接、文字消失。
            详见 <code>data/docs/plugin-dev.md</code>「HTML 源码字段的读写约定」。</li>
          <li><strong>频率限制</strong>：<code>Security::rateLimit($key, $maxCount, $windowSeconds)</code> 防刷接口</li>
          <li><strong>Referer 校验</strong>：<code>Security::checkReferer()</code>（后台接口按需启用）</li>
          <li><strong>SQL 注入</strong>：一律使用 PDO 预处理（<code>Database::query()</code> / <code>queryOne()</code> / <code>execute()</code> / <code>insert()</code> / <code>scalar()</code>），禁止拼接 SQL</li>
          <li><strong>文件安全</strong>：<code>data/logs/</code>、<code>data/backups/</code> 等目录不可通过 Web 直接访问（后台生成的 .htaccess / Nginx 规则已默认防护 <code>core/</code>、<code>templates/*.php</code> 等）</li>
        </ul>
      </section>

      <section id="ch7-5" class="doc-section">
        <h2>7.5 应用中心（扩展分发）</h2>
        <p>「应用中心」是懒人导航的在线扩展分发通道：站长在后台「应用中心」页浏览目录，
          对插件 / 主题<strong>一键安装、升级</strong>。开发者只需把符合规范的扩展文件夹上传到发布服务器
          的 <code>apps/plugins/</code> 或 <code>apps/themes/</code> 目录即自动生效——无需维护清单、无需手动打包 ZIP。</p>
        <ul>
          <li><strong>站长侧</strong>：<strong>核心自带功能</strong>（侧边栏「应用中心」→ <code>/admin/appcenter.php</code>；实现在 <code>core/AppCenter.php</code> + <code>admin/appcenter.php</code>，AJAX 接口 <code>admin/appcenter_api.php</code>；配置项 <code>appcenter_*</code>。该功能自 v1.9 起由插件并入核心，老站的 <code>plugins/appcenter/</code> 目录会被升级脚本自动删除）</li>
          <li><strong>发布侧</strong>：服务端 <code>appcenter-server/</code>（<code>list.php</code> 自动扫描 + <code>download.php</code> 按需打包；部署运维见 <code>appcenter-server/README.md</code>）</li>
          <li><strong>开发者</strong>：插件 / 主题发布规范、元数据字段、版本与升级规则、自测清单、FAQ —— 📄 完整《应用中心开发者接入指南》：<code>data/docs/appcenter.md</code></li>
        </ul>
        <div class="tip">
          <div class="tip-title">一句话流程</div>
          <p>写好插件 / 主题并在本地验证 → 文件夹（含 <code>plugin.json</code> / <code>theme.json</code>）上传到
            <code>apps/plugins/</code> 或 <code>apps/themes/</code> → 浏览器访问 <code>list.php</code> 确认目录出现 →
            站长后台即可一键安装；改 <code>version</code> 重新上传即自动升级。</p>
        </div>
      </section>

      <section id="ch7-6" class="doc-section">
        <h2>7.6 开发者文档索引（md）</h2>
        <p>在线文档（本页）讲全貌，<code>data/docs/</code> 下的 md 讲细节。<strong>开发和对接请以下面这些为准</strong>，
        本页与之冲突时以 md 为准（md 更新更勤）。</p>
        <table>
          <thead><tr><th>文件</th><th>面向</th><th>内容</th></tr></thead>
          <tbody>
            <tr><td><code>plugin-dev.md</code></td><td>插件作者</td><td>插件开发完整教程。第 0 节「10 分钟写第一个插件」是新手入口；含目录规范、plugin.json、schema.php、钩子、admin.php、自定义路由、HTML 源码字段转义约定</td></tr>
            <tr><td><code>hooks.md</code></td><td>插件 / 主题作者</td><td><strong>钩子总览</strong>：前台 12 个 + 路由 2 个 + 模块 3 个 + SEO 1 个 + 业务事件 5 个 + 后台 3 个 + 接口日志 3 个，逐个标注触发文件与参数（从代码统计得出）</td></tr>
            <tr><td><code>plugin-api.md</code></td><td>插件作者</td><td><strong>兼容性契约</strong>：稳定 / 半稳定 / 内部三级 API 表 + 稳定钩子清单 + 四条禁令。只用它列出的接口，升级不会崩</td></tr>
            <tr><td><code>theme-dev.md</code></td><td>主题作者</td><td>主题开发教程：目录结构、模板变量、Theme 类、覆写插件模板、modules.json、主题自带设置页、测试清单</td></tr>
            <tr><td><code>api-guide.md</code></td><td>对接方 / 插件作者</td><td>开放 API 对接文档（API Key）：站点、分类、发布、统计等接口；7.3 节讲插件如何声明自己的 <code>open/*</code> 接口</td></tr>
            <tr><td><code>log-guide.md</code></td><td>运维 / 插件作者</td><td>日志频道与文件说明、后台开关、CLI 脚本属主坑</td></tr>
            <tr><td><code>appcenter.md</code></td><td>发布者</td><td>应用中心接入规范：元数据、版本与升级、自测清单、FAQ</td></tr>
            <tr><td><code>examples/hello-world/</code></td><td>插件作者</td><td><strong>最小可运行骨架</strong>（路由 + 渲染 + 模板 + sitemap + 页脚 + 建表，全注释）。复制到 <code>plugins/</code> 下改名字即可跑</td></tr>
          </tbody>
        </table>
        <div class="tip">
          <div class="tip-title">一句话分工</div>
          <p><code>plugin-dev.md</code> = 怎么做；<code>hooks.md</code> = 有哪些插座；<code>plugin-api.md</code> = 哪些能放心用。
          三份配合 <code>examples/hello-world/</code> 骨架，就是第三方作者需要的全部东西 —— 全程不需要改核心一行代码。</p>
        </div>
      </section>

    </section>

    <!-- 文档结束 -->
    <div class="tip success">
      <div class="tip-title">文档结束</div>
      <p>如需了解更多细节，请查阅 <code>core/</code> 目录下的源代码、<code>data/docs/</code> 下的 md 文档（见 7.6），
        或查看 <code>plugins/</code> 目录中内置插件的实际实现。</p>
    </div>

  </div>
</main>

<button class="back-to-top">
  <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 15l-6-6-6 6"/></svg>
</button>

<script src="<?= $docBase ?>js/doc.js"></script>
</body>
</html>
