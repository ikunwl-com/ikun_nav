# 懒人导航插件开发指南

> 本指南面向希望为懒人导航开发自定义插件的开发者。
>
> **三份文档的分工**：本文 = 怎么做（教程）；[hooks.md](hooks.md) = 有哪些插座（钩子总览，按场景查）；
> [plugin-api.md](plugin-api.md) = 哪些接口能放心用（兼容性承诺）。
>
> - **新手直接看第 0 节**：10 分钟跑通第一个插件
> - **最小可运行骨架**见 `examples/hello-world/`：复制目录 → 改名字 → 后台启用即可跑
> - 完整版内容见在线文档 `data/docs/index.php` 第四章；插件自定义伪静态路由见第 12 节（在线文档 4.9 节）

## 目录

0. [10 分钟写第一个插件](#10-分钟写第一个插件)
1. [插件系统概述](#插件系统概述)
2. [插件目录结构与文件规范](#插件目录结构与文件规范)
3. [plugin.json 元数据](#pluginjson-元数据)
4. [启动 / 停用 / 卸载](#启动--停用--卸载)
5. [schema.php 数据库声明](#schemaphp-数据库声明)
6. [钩子系统](#钩子系统)
7. [可用钩子位置](#可用钩子位置)
8. [后台设置与保存（admin.php）](#后台设置与保存adminphp)
9. [Plugin 类 API 速查](#plugin-类-api-速查)
10. [内置插件一览](#内置插件一览)
11. [开发示例](#开发示例)
12. [插件自定义路由（伪静态）](#插件自定义路由伪静态)
13. [最佳实践与调试](#最佳实践与调试)

---

## 10 分钟写第一个插件

第一次写插件，照这个顺序走一遍就够了。目标是做一个「在页脚显示一行字」的插件，
跑通之后，加设置页 / 加数据表 / 加前台页面都只是在这个骨架上长出来。

### 第 1 步：建目录

```
plugins/hello/
```

目录名就是插件名，只能用小写字母、数字、连字符。**不要用 `plugins/` 以外的路径** ——
`Plugin::scan()` 只扫 `plugins/` 下的目录（点号开头的目录会被跳过，所以示例插件放在 `data/docs/examples/`）。

### 第 2 步：plugin.json

```json
{
    "name": "hello",
    "title": "你好世界",
    "version": "1.0",
    "author": "你的名字",
    "description": "在页脚输出一行字",
    "main_file": "include.php",
    "builtin": false
}
```

`builtin: false` 表示这是第三方插件（内置插件才写 true）。后台插件列表据此显示标签。

### 第 3 步：include.php

```php
<?php
if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Forbidden');
}

Plugin::registerHook('footer_nav', function () {
    echo '<a href="/about/">关于我们</a>';
});
```

三件事说明白：

- 开头的守卫必须有，否则别人直接访问这个 URL 就能执行你的文件
- `footer_nav` 是主题在页脚导航行末尾留的调用点（完整清单见 [hooks.md](hooks.md)）
- 回调直接 `echo`，不用 `return`

### 第 4 步：后台启用

后台 → 插件管理 → 找到「你好世界」→ 点「启动」。前台页脚立刻出现链接。

**停用 = 这个功能整体消失**，核心里不需要你清理任何东西。

### 接下来往骨架上加东西

| 想做什么 | 加哪个文件 / 注册哪个钩子 | 看第几节 |
|---|---|---|
| 有设置项（站长可配） | 加 `admin.php`，POST 里 `Plugin::setConfig()` | 第 8 节 |
| 要存自己的数据 | 加 `schema.php` 建表 + 加字段 | 第 5 节 |
| 要一个前台页面（如 `/hello/5/`） | 注册 `rewrite_routes` + `route_dispatch` | 第 12 节 |
| 页面要模板 / 模块要样式 | 模板放 `templates/`，用 `Theme::renderPlugin()`；样式注册 `module_styles` | 第 6 节 |
| 模块里要自己的样式 | 注册 `module_styles` | 第 6 节 |
| 页面要进 sitemap | 注册 `sitemap_urls` | 第 6 节 |
| 要后台菜单入口 | 注册 `admin_sidebar` | 第 6 节 |

> 完整的骨架（含页面 + 模板 + 路由 + sitemap + 页脚，全部注释版）在
> **`data/docs/examples/hello-world/`**。它故意不放进 `plugins/`，
> 免得被后台当成真插件列出来；要用就复制到 `plugins/` 下改名字。

---

## 插件系统概述

- 插件放在 `plugins/{插件名}/` 目录（小写字母/数字/连字符），目录名即插件名
- 插件与主程序共享运行环境，可直接调用全部核心类（Database/Security/Theme/Rewrite/SettingsModel/各 Model 等）
- 插件配置与系统设置共用 `settings` 表，键名规范 `plugin_{插件名}_{配置键}`
- 代码需兼容 PHP 7.4+
- **加载机制**（`core/Plugin.php` + `core/bootstrap.php`）：
  1. `Plugin::scan()` 扫描 plugins/ 下含 `plugin.json` 的目录
  2. `Plugin::isEnabled($name)` 检查 `plugin_{name}_enabled` 是否为 `1`
  3. `Plugin::init()` 仅加载**已启用**插件的 `include.php`（`main_file`）
  4. 未启用插件完全不加载、不注册任何钩子；所有 PHP 文件被直接 URL 访问时也因安全检查而拒绝

## 插件目录结构与文件规范

```
plugins/myplugin/
  plugin.json     # 元数据（必需）
  include.php     # 主文件：类/函数定义 + 钩子注册（main_file，可选但推荐）
  admin.php       # 后台管理页：设置 + 管理一体化（可选；存在该文件时后台自动显示「管理」按钮）
  schema.php      # 数据库声明：表/字段/默认配置（固定文件名，可选）
  api.php         # 开放 API 接口声明（可选；需在 plugin.json 声明 api_file 才会被加载，见下）
  css/ js/        # 资源（可选，Plugin::asset() 引用）
```

> **统一约定（内置插件）**：没有 `main.php`。插件的设置面板不再以 Tab 形式嵌入「基础设置」页，而是与后台管理功能一起写在 `admin.php` 中（一个插件 = 一个独立后台页 `/admin/plugin.php?p=插件名`）。旧式 `config_file`/`main.php`（设置 Tab 机制）仍保留仅供第三方插件兼容，新插件不要使用。

所有 PHP 文件开头统一安全检查，阻止直接访问：

```php
<?php
if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Forbidden');
}
```

- `include.php` 仅插件启用时由 `Plugin::init()` 加载
- `schema.php` 仅启动（ensureSchema）与卸载（uninstall）时加载
- `api.php` 由 `core/OpenApi.php` 加载：插件**必须在 plugin.json 中声明 `"api_file": "api.php"`**（见上表），声明后接口自动注册到 `/api/open/*`（需 API Key），并自动出现在后台「API 密钥」使用说明与开放 API 对接文档中；插件停用后接口自动失效
- `admin.php` 由 `/admin/plugin.php?p=插件名` 分发加载；分发器校验插件已启用并输出后台布局。**分发器不会自动 include `include.php`**：引导阶段 `Plugin::init()` 已加载过它（启用状态下其中定义的类/函数可用），如不放心可在 admin.php 顶部 `require_once __DIR__ . '/include.php'` 兜底（无副作用，参考 notify 插件）

## plugin.json 元数据

```json
{
    "name": "myplugin",
    "title": "我的插件",
    "version": "1.0",
    "author": "作者名",
    "description": "插件功能描述",
    "main_file": "include.php",
    "schema_file": "schema.php",
    "hooks": ["sidebar_bottom", "after_footer"],
    "tables": ["my_table"],
    "builtin": true
}
```

| 字段 | 必填 | 说明 |
|------|------|------|
| `name` | 是 | 插件目录名（与文件夹一致） |
| `title` | 是 | 显示名称 |
| `version` | 否 | 版本号，默认 `1.0` |
| `author` | 否 | 作者 |
| `description` | 否 | 功能描述（后台插件列表展示） |
| `main_file` | 否 | 主文件名，默认 `{name}.php`，内置插件统一 `include.php` |
| `config_file` | 否 | **旧式字段（不要用）**：设置 Tab 面板文件名（如 `main.php`），仅供第三方旧插件兼容；设置已统一放入 `admin.php`，不填即可 |
| `api_file` | 否 | 开放 API 声明文件名（如 `api.php`）。**必须显式声明**，`core/OpenApi.php` 才会加载它以注册 `open/*` 接口；未声明一律不加载——防止把"请求处理器"型文件（插件里的 `api.php` 之类）误当作声明文件 include |
| `config_tab` | 否 | **旧式字段（不要用）**：设置 Tab 的 ID，仅随 config_file 的「设置」按钮兜底使用 |
| `schema_file` | 否 | 信息性字段，系统固定读取 `schema.php` |
| `hooks` | 否 | 声明使用的钩子（后台展示用；实际注册靠代码中 `Plugin::registerHook()`） |
| `tables` | 否 | 声明自建表名列表（卸载共享表判断的补充来源） |
| `builtin` | 否 | 是否内置插件（默认 true，后台显示「内置」标签） |

> 启用状态不写在 plugin.json，由系统写入 settings 表 `plugin_{name}_enabled`。

## 启动 / 停用 / 卸载

后台「插件管理」每行提供三个按钮（行级独立操作）：

| 操作 | 效果 | 数据 |
|------|------|------|
| **启动** | `Plugin::setEnabled($name, true)`：写启用状态 + 自动 `ensureSchema()` 安装表/字段/默认配置；之后 include.php 才会被加载 | 自动安装 |
| **停用** | `setEnabled($name, false)`：仅改状态 | **保留**数据表与配置 |
| **卸载** | `Plugin::uninstall($name)`：停用 + 删自建表（共享表智能跳过）+ 删添加的字段 + 清 `plugin_{name}_*` 配置 | **永久删除，不可恢复** |

**卸载会连插件目录一起删除**（v1.9 起：停用 + 删自建表 + 删字段 + 清配置 + 删整个插件目录），全部不可恢复；只想临时关闭、以后还要启用请用「停用」（停用保留文件与数据）。
`tables` 声明/`schema.php` 中的表名不含前缀，系统自动拼接 `{prefix}`。

> ⚠️ **运行时自建表不要写 `{prefix}`**。这个占位符只在上面那个 schema 分发流程里被替换；
> 在你自己的代码里直接 `Database::execute("CREATE TABLE ... `{prefix}xxx`")` 会建出一张
> **名字真的叫 `{prefix}xxx` 的表**，而真实表仍然不存在 —— 查询失败会被 try/catch 悄悄吞掉，
> 表现只是"功能没数据"，极难排查（2026-09-19 真实事故）。
> 正确写法：`$full = Database::table('xxx');` 然后 `` CREATE TABLE ... `{$full}` ``。
> 自检：`.workbuddy/tools/schema_prefix_check.py`。

## schema.php 数据库声明

`schema.php` 返回数组，三个部分，全部**幂等**（已存在则跳过，重复启动不出错、不覆盖用户配置）：

```php
<?php
return [
    // 1. 独立表：启动时自动 CREATE TABLE IF NOT EXISTS（{prefix} 在执行时替换为表前缀）
    'tables' => [
        'my_table' => "CREATE TABLE IF NOT EXISTS `{prefix}my_table` (
            id INT PRIMARY KEY AUTO_INCREMENT,
            title VARCHAR(200) NOT NULL,
            content TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_title (title)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;",
    ],

    // 2. 向已有表添加字段（跳过已存在）
    'columns' => [
        'sites' => [
            'my_field' => "VARCHAR(100) DEFAULT '' COMMENT '自定义字段'",
        ],
    ],

    // 2.5 补建索引（跳过已存在）。加完字段通常还要加索引，否则查询全表扫。
    //     和 columns 一样随插件一起增删：卸载时先删索引、再删字段。
    'indexes' => [
        ['table' => 'sites', 'name' => 'idx_my_field', 'columns' => ['my_field']],
        // 复合索引同理：'columns' => ['a', 'b']
    ],

    // 3. 默认配置项（仅当 key 不存在时写入）
    'config' => [
        'plugin_myplugin_count'  => '5',
        'plugin_myplugin_enable' => '1',
    ],
];
```

### 自建表命名规范（强烈建议遵守）

表名一律用 **「站点表前缀 + 插件 key + 业务名」**，即 `{prefix}{插件key}[_{业务名}]`：

| 插件 | 表 | 说明 |
|---|---|---|
| `payment` | `payment_order` | 插件 key 作命名空间 |
| `article` | `articles`、`article_attachments` | 名字本身已自标识，不必再叠 `article_article_*` |
| ~~`multiuser`~~ | ~~`multiuser_users` …~~ | 该插件已下线（2026-10-01），仅作历史参照 |

**为什么不要起通用名**：`users`、`logs`、`orders` 这类名字谁都可能想要。两个插件都建 `users` 就会互相踩——后启用那个直接 `CREATE TABLE IF NOT EXISTS` 拿到别人已存在的表，字段对不上就静默出错。插件 key 由插件系统保证全局唯一（不可能有两个同名插件目录），拿它当前缀天然不冲突。

**不要用简称**（如 `mu_users`）：简称得另建映射表维护，而且两个不同插件仍可能缩成同一个名字，白绕一圈。

代码里一律走 `Database::table('payment_order')`，不要自己拼 `DB_PREFIX . 'payment_order'` —— 前者是唯一收口，将来改前缀解析规则时不用改插件。

> 历史：2026-09-20 之前 multiuser 用的是通用名（`users`、`pay_order` …），后统一为 `multiuser_*`；
> 老站由 `install/upgrade_v2.php` 的「插件表命名统一」段自动 `RENAME TABLE`（带行数与自增核对）。
> 2026-10-01 multiuser 插件下线，其支付模块独立为 `payment` 插件（表 `payment_order`）。

- 配置 key 建议完整书写 `plugin_{插件名}_{配置键}`，与 `Plugin::config('myplugin','count','5')` 的拼接规则一致
- 早期插件（如 auto-link、wormhole）曾沿用无前缀键名，现已全部统一为 `plugin_{插件名}_*` 前缀（读写走 `Plugin::config()/setConfig()`）；存量旧键由 `install/upgrade_v2.php`「配置键迁移」自动复制并清除。新插件一律使用 `plugin_` 前缀
- **共享表**：多插件声明同一表时，卸载会检查是否还有插件声明该表，最后一个卸载才真正 DROP（注：`blacklist` 自 v2 起已下沉为核心安全能力，由核心安装创建，不再由插件声明）
- ⚠ **不要声明别人的表**：共享表保护只是兜底，别当设计用。保护生效的前提是「另一个插件仍在 `plugins/` 目录里」，而且只装你这个插件也会把那位的表一起建出来（`ensureSchema()` 认的是声明，不看归属），站长由此误判「这表是我装的」，对方目录一被清理、这张表就跟着被删。一张表一个主人，`vditor` 就吃过亏：它曾和 `article` 同时声明 `article_attachments`，现已把 `tables` 清空、只借用（见 `plugins/vditor/schema.php` 顶部注释）
- ⚠ **`columns` 是双向的**：启用时 ADD COLUMN，**卸载时 DROP COLUMN** —— 加在核心表（如 `sites`）上的字段会连同里面的数据一起被删掉，不可撤销。放进 `columns` 就等于向站长承诺「卸载即彻底清理」；若字段里存的是不该随插件消失的业务数据，就不要声明它（后台卸载确认框会自动提示本插件会删除 N 个字段）
- 同理 `indexes` 也在卸载时 DROP INDEX。索引必须在对应的列被删之前删，核心已按「先 index 后 column」的顺序处理

## 钩子系统

### 动作钩子（输出模式）

```php
// 注册（第 3 参数为优先级，越小越先执行，默认 10）
Plugin::registerHook('sidebar_bottom', 'my_plugin_sidebar', 10);

function my_plugin_sidebar() {
    echo '<div class="my-block">' . Security::e(Plugin::config('myplugin', 'text', '')) . '</div>';
}
```

### 过滤钩子（返回模式）

```php
Plugin::registerHook('filter_title', function ($title) {
    return $title . ' - 后缀';
});

// 模板/代码中触发：值链式经过所有回调
$title = Plugin::filter('filter_title', $title);
```

### 触发与辅助

```php
Plugin::hook('sidebar_top');                    // 无参数动作钩子
Plugin::hook('before_content', [$site]);        // 带参数（回调依次收到 $site）
Plugin::hasHook('after_footer');                // 是否有注册回调
Plugin::addFilter('filter_title', $cb);         // registerHook 的语义别名
```

模板中放置钩子调用点后，任何已启用插件的注册回调都会按优先级执行（同一钩子可被多个插件注册）；单个回调异常只写 `plugin_error` 日志，不影响其他回调。

## 可用钩子位置

> **完整清单见 [hooks.md](hooks.md)**（按场景分组，含触发文件与参数）。
> 本节保留的是最容易用到的几个，方便边写边查；两者有出入时以 hooks.md 为准。

### 前台模板钩子（主题中调用 `Plugin::hook()`）

`before_header`、`after_header`（header.php）；`search_bar_after`、`site_list_before`、`sidebar_top`、`sidebar_bottom`、`site_list_after`（index.php）；`before_content`（带 `[$site]`）、`after_content`（带 `[$site]`）（site.php）；`before_footer`、`after_footer`（footer.php）。

### 业务事件钩子（核心触发，插件监听；notify 插件即监听这些）

| 钩子 | 触发点 | 参数 |
|------|--------|------|
| `site_submitted` | 前台提交站点成功（api/index.php） | `['id','name','url','category_id','status','ip','email']` |
| `site_approved` | 后台审核通过（admin/review.php、admin/sites.php） | `['id','submit_email']` |
| `site_rejected` | 后台审核拒绝（admin/review.php） | `['id','submit_email']` |
| `feedback_submitted` | 前台反馈提交（api/index.php） | `['site_id','type','content','email','ip']` |
| `article_editor_before` / `article_editor_after` | article 插件后台编辑表单 | 无 |

### 业务前置闸门过滤器（核心触发，插件可一票否决）

| 过滤器 | 触发点 | 参数 | 返回 |
|------|------|------|------|
| `site_submit_allow` | 前台提交站点 API 写入前（api/index.php，多用户插件的会员权限矩阵即挂这里） | `['uid','ip','category_id']` | `['allow'=>bool,'reason'=>string]`；`allow=false` 时直接以 403 + reason 返回前端 |

### 后台钩子（系统页面触发，插件注入）

| 钩子 | 位置 | 参数 |
|------|------|------|
| `admin_sidebar` | 后台侧边栏导航（admin/bootstrap.php）；所有插件菜单项会被自动收进可折叠的「插件设置 ↓」分组，点击展开 | 无（用 `$GLOBALS['currentPage']` 判断高亮） |
| `admin_settings_links` | 基础设置页 Tab 导航行（admin/settings.php） | 无（输出与设置 Tab 并排的插件管理页直达链接） |
| `admin_settings_nav` / `admin_settings_tabs` | 基础设置页 Tab（admin/settings.php） | `$activeTab`（旧式 config_file 机制，内置插件不再使用） |

### 路由扩展钩子（插件自定义伪静态 URL，见第 12 节）

| 钩子 | 类型 | 参数 | 说明 |
|------|------|------|------|
| `rewrite_routes` | 过滤器 | `($routes)` 返回补充后的数组 | 注册插件自己的 URL 格式；解析、`Rewrite::url()` 生成、后台伪静态设置表单项三处自动生效 |
| `route_dispatch` | 过滤器 | `($handled, $route)` | 核心 switch 未命中的页面交给插件认领渲染，返回 `true` 表示已处理；无人认领才 404 |

### SEO / UI 扩展钩子（2026-09-20 新增）

这几个钩子是「把插件专属判断从核心里赶出去」的产物。以前首页底部要不要显示虫洞入口、
sitemap 里要不要收文章页，都是由核心直接 `Plugin::isEnabled('xxx')` 判断的 —— 代价是
核心必须认识插件名字。现在反过来：核心只留一个通用调用点，由插件自己上门。

| 钩子 | 类型 | 参数 | 说明 |
|------|------|------|------|
| `sitemap_urls` | 过滤器 | `($urls)` 返回补充后的 URL 数组 | 往 sitemap 里贡献自己的 URL。插件停用即不再注册 → URL 自动消失。单条格式：`['loc' => 绝对URL, 'lastmod' => 'Y-m-d', 'changefreq' => 'daily', 'priority' => 0.6]`；`loc` 用 `SitemapModel::absoluteUrl(Rewrite::url('你的路由'))` 生成，别自己拼域名 |
| `footer_nav` | 动作 | 无 | 前台页脚导航行末尾追加链接（`templates/default/footer.php` 调用） |
| `module_type_hints` | 过滤器 | `($hints)` 返回补充后的提示表 | 为本插件注册的模块类型补充「可插入的模板变量」清单，形如 `['你的类型' => [['code' => '{$v.extra.views}', 'tip' => '浏览量']]]` |
| `module_styles` | 过滤器 | `($css)` 返回追加的 CSS 文本 | **为你自己渲染出来的 class 提供样式**。核心的基础样式里只放通用 class，插件专属 class 由插件自己带过来 —— 插件一停用，类名和样式一起消失（2026-09-20 新增，见下方「插件自带模板与样式」） |

```php
// 往 sitemap 贡献 URL
Plugin::addFilter('sitemap_urls', function (array $urls): array {
    $urls[] = [
        'loc'        => SitemapModel::absoluteUrl(Rewrite::url('myplugin')),
        'lastmod'    => date('Y-m-d'),
        'changefreq' => 'weekly',
        'priority'   => 0.6,
    ];
    return $urls;
});
```

### 给插件用的核心出口

| 方法 | 说明 |
|------|------|
| `Route::abort(int $code, string $message)` | 输出错误页并结束请求。插件在 `route_dispatch` 里接管渲染后需要回 404 / 403 时用这个，别自己手写 `http_response_code` + `Theme::render`，否则和核心的错误页表现不一致 |

### 插件自带模板与样式

插件要出页面，模板**放在自己目录里**，不要用 `Theme::render()`（它只认 `templates/` 目录），
更不要要求站长往主题目录拷文件。样式同理：你渲染出来的 class，样式也由你自己带过来。

```
plugins/myplugin/templates/detail.php        ← 作者写在这里
templates/{主题}/plugins/myplugin/detail.php ← 站长想改外观时放这里覆写
```

```php
Theme::renderPlugin('myplugin', 'detail', ['id' => $id, 'rows' => $rows]);
```

查找顺序：当前主题覆写 → default 主题覆写 → 老约定（主题根目录同名文件，兼容既有主题）→ 插件自带。
四级都没有才报错。插件名与模板名会做白名单校验（防路径穿越）。

**模块样式走 `module_styles` 钩子**：核心的基础样式（`ModuleModel::printStyle()`）里只有通用 class，
插件专属的 class 由插件自己追加，停用即消失（核心会剔除 `</style` 与 `<script` 再输出，你不用管安全）：

```php
Plugin::addFilter('module_styles', function ($css) {
    return $css . '.myplugin-item{display:flex;gap:8px;}'
               . '.myplugin-item:hover{color:#3b82f6;}';
});
```

> 反面教材：曾经文章插件的 `.nav-module-article` 样式写死在核心的 `ModuleModel` 里。
> 结果核心必须知道「世界上有个文章插件」，删掉插件后样式还赖在核心不走。
> 现在这个类名和它的样式一起归文章插件所有。

### 内部 API 钩子（/api/?endpoint=xxx）

核心 `api/index.php` 只保留核心端点，插件端点一律自己注册：

| 钩子 | 类型 | 参数 | 说明 |
|------|------|------|------|
| `api_routes` | 过滤器 | `($routes)` 返回补充后的 `['端点' => ['GET','处理函数名']]` | 注册插件自己的 `/api/?endpoint=xxx` 端点，插件停用即自动失效 |
| `api_plugin_guards` | 过滤器 | `($guards)` 返回补充后的 `['端点' => '插件名']` | 端点依赖插件、但插件未启用时给出 403 明确提示（一般用于端点处理函数写在核心、只做前置拦截的场景；端点整体迁入插件时用 `api_routes` 即可） |

```php
// 插件内 endpoints.php 末尾
Plugin::addFilter('api_routes', function (array $routes): array {
    $routes['my-endpoint'] = ['GET', 'my_plugin_api_endpoint'];
    return $routes;
});
```

**约定**：插件的业务代码（模型、端点、CLI 脚本、日志频道）全部放在插件目录内，
由 `include.php` 通过钩子注册到核心，核心不写死任何插件专属内容。

### 日志频道钩子（可选）

| 钩子 | 类型 | 参数 | 说明 |
|------|------|------|------|
| `log_channels` | 过滤器 | `($groups)` 返回补充后的「分组 => [频道 => 说明]」数组 | 让插件自己的日志频道出现在「基础设置 → 日志设置」的频道开关列表里，站长可单独开关 |

```php
// include.php 中
Plugin::addFilter('log_channels', function (array $groups): array {
    $groups['我的插件'] = [
        'my_plugin' => '同步 / 回调 / 异常',
    ];
    return $groups;
});
```

不注册也能写日志（频道默认开启、文件自动创建），只是后台看不到开关。详见 `data/docs/log-guide.md`。

### 模块类型钩子（插件向「模块管理」贡献展示组件）

核心「模块管理」是一套**标识调用制**的展示组件系统：站长在后台勾选类型创建模块，主题用 `module('标识')` 调用。插件可以注册自己的模块类型，注册后会**自动出现在后台的平铺选择区**并标注来源插件名，站长勾选使用的方式与内置类型完全一致。

| 钩子 | 类型 | 参数 | 说明 |
|------|------|------|------|
| `module_types` | 过滤器 | `($types)` 返回补充后的 `['类型key' => 定义]` 数组 | 追加插件自己的模块类型，见下方字段说明 |

类型定义字段：

| 字段 | 必填 | 说明 |
|------|------|------|
| `label` | 是 | 类型显示名（后台卡片标题）；缺失时退化用类型 key |
| `icon` | 否 | Tabler 图标类名，如 `ti-quote`，缺省 `ti-puzzle` |
| `source` | 否 | 归属插件名（如 `'myplugin'`）。后台据此**分组并标注「插件」**，同时用于类型可用性判断；留空视为核心类型 |
| `desc` | 否 | 一句话说明，显示在卡片上 |
| `limit` | 否 | 是否提供「显示数量」配置（`true` 时后台自动渲染数量输入框，配置落在 `config.limit`） |
| `template` | 否 | 该类型的**默认 HTML 模板**（站长可在后台「模块内容」里改）。模板语法见 `core/Template.php` 头注释：`{$title}`、`{loop $items as $v}…{/loop}`、`{if}`；变量统一放 `$items`，条目字段 `name/url/icon/desc/count/extra`。填了它后台就会自带「HTML 代码 / 预览」双视图，站长不用碰 PHP 就能定制样子 |
| `render` | 否 | `function (array $module, array $config): void`，直接 echo 该模块的 HTML。**仅在没有 `template`、或模板渲染异常时作为兜底调用**；两者都没提供则该类型不输出任何内容 |
| `render_form` | 否 | `function (array $config, array $module): void`，输出该类型的自定义配置表单（`$module` 为编辑中的记录，新建时为空数组） |
| `collect` | 否 | `function (array $post): array`，把 POST 收集成 `config` 数组返回（保存时调用） |

```php
// include.php 中
Plugin::addFilter('module_types', function (array $types): array {
    $types['daily_quote'] = [
        'label'  => '每日一言',
        'icon'   => 'ti-quote',
        'source' => 'myplugin',      // 后台会显示在「myplugin 插件」分组下
        'desc'   => '随机展示一句签名',
        'limit'  => false,
        'render' => function (array $module, array $config): void {
            echo '<div class="nav-module nav-module-quote">';
            echo '<div class="nav-module-body">' . Security::e($config['text'] ?? '') . '</div>';
            echo '</div>';
        },
        'render_form' => function (array $config, array $module): void {
            $text = Security::eAttr($config['text'] ?? '');
            echo '<div class="form-group"><label>内容</label>'
               . '<input type="text" class="form-input" name="text" value="' . $text . '"></div>';
        },
        'collect' => function (array $post): array {
            return ['text' => Security::cleanString($post['text'] ?? '', 200)];
        },
    ];
    return $types;
});
```

**约定与容错**：

- 类型 key 必须是字符串且非空，定义必须是数组；不符合的项会被核心**静默丢弃**，缺省字段自动补齐，所以注册不规范不会把后台搞崩。
- 配置收集优先级：插件声明了 `collect` 就交给它；`limit` 由核心统一处理（对声明了 `limit` 的类型自动写入 `config.limit`，范围 1-50）。
- **推荐用 `template` 而不是 `render`**：`template` 让站长在后台就能看到并改这段 HTML，还能实时预览；`render` 是纯代码输出，站长改不了。两者都提供时 `template` 优先，`render` 只在模板缺失/异常时兜底。
- 模板里要用的数据，请在 `collect`/自有逻辑里组织成 `$items` 那种统一结构（`name/url/icon/desc/count/extra`）；`extra` 放原始行，站长就能用 `{$v.extra.任意字段}` 自由取用。
- **插件未启用或已删除时**，其类型不出现在选择区；已有的这类模块在后台仍可见，但会标注「类型不可用」，渲染时静默跳过（不会报错）。
- 想内置到核心的展示能力（如榜单、分类）请走核心 `core/ModuleModel.php` 的 `builtinTypes()`；插件只应提供与自身业务强相关的类型。

## 后台设置与保存（admin.php）

**统一约定（内置插件）：插件的设置面板、保存逻辑与后台管理功能全部写在 `admin.php` 中**，通过 `/admin/plugin.php?p=插件名` 访问；`include.php` 只负责类/函数定义与钩子注册。不再创建 `main.php`，也不要在 plugin.json 声明 `config_file`。

- 插件管理列表会在插件**启用后**自动为存在 `admin.php` 的插件显示「管理」按钮（跳转 `/admin/plugin.php?p=插件名`）
- 分发器会：校验插件已启用 → `adminHeader($title)` 输出后台布局 → `require_once` 插件 admin.php → `adminFooter()`——因此 admin.php 不要自行输出页面骨架
- admin.php 内 GET 渲染设置表单/管理内容，POST 统一按 `action` 分发处理（必须校验 `Security::verifyCSRFToken()`）

推荐骨架（GET 渲染 + POST 保存，表单提交到本页自身）：

```php
<?php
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
?>
<div class="card">
  <div class="card-header"><span class="card-title">我的插件</span></div>
  <div style="padding:20px;">
    <form method="POST" action="/admin/plugin.php?p=myplugin">
      <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
      <input type="hidden" name="action" value="save_settings">

      <div class="form-group">
        <label>显示数量</label>
        <input type="number" class="form-input" name="plugin_myplugin_count"
               value="<?= Security::eAttr($count) ?>">
      </div>

      <div class="text-right">
        <button type="submit" class="btn btn-primary">保存</button>
      </div>
    </form>
  </div>
</div>
```

**重要约定（插件自治）**：

- 表单 POST 到插件自己的 `/admin/plugin.php?p=插件名`（本页自身），隐藏字段 `csrf_token` / `action=save_settings`
- （可选）希望在最常进的「基础设置」页导航行放一个直达链接（与「基础信息 / 修改密码」Tab 并排、样式一致，class 用 `settings-tab`）：在 include.php 注册 `admin_settings_links` 钩子，输出指向本插件管理页的链接即可（设置仍在本页，不嵌入 Tab）：
  ```php
  Plugin::registerHook('admin_settings_links', function () {
      echo '<a class="settings-tab" href="/admin/plugin.php?p=myplugin"><i class="ti ti-settings"></i> 我的插件设置</a>';
  });
  ```
- （可选）希望常驻在后台左侧导航栏（管理型插件常用）：在 include.php 注册 `admin_sidebar` 钩子，输出一个 `nav-item` 链接到本插件管理页，用 `$GLOBALS['currentPage']` 判断当前页高亮（内置参考：article/wormhole；appcenter 与 friendlink 已并入核心，不再有插件目录）：
  ```php
  Plugin::registerHook('admin_sidebar', function () {
      $cls = ($GLOBALS['currentPage'] ?? '') === 'myplugin' ? 'active' : '';
      echo '<a href="/admin/plugin.php?p=myplugin" class="nav-item ' . $cls . '">'
         . '<i class="ti ti-settings"></i><span>我的插件</span></a>';
  });
  ```
- 保存：CSRF 校验 → 读取字段（`Plugin::setConfig()` 或 `$settingsModel->setMany()`）→ redirect 回 `/admin/plugin.php?p=插件名&ok=...`；管理类操作（增删改）可用 `$msg` + `adminAlert()` 原地提示（参考 notify/submit/ad/auto-link 插件）
- **程序核心 `admin/settings.php` 不再包含任何插件保存 case**（`switch ($section)` 只保留 general/password）——插件更新/卸载不依赖程序本体
- **功能开关语义：插件关闭/卸载 = 功能整体消失**。正确做法是「插件自治」：页面走 `rewrite_routes` + `route_dispatch` 自己注册、自己渲染，插件一停用路由随即消失、访问自然 404，**核心里不需要留任何一行关于它的代码**（wormhole / article / multiuser 都是这个模式）；前台入口链接走 `footer_nav`、`sidebar_bottom` 这类钩子注入，不要在主模板里写 `Plugin::isEnabled('xxx')` 判断；sitemap 收录走 `sitemap_urls` 钩子。核心引擎类（Rewrite/SitemapModel 等）不随管理面板插件开关变化
- 样式沿用后台 `card/card-header/card-title/form-group/form-input/text-right/btn btn-primary` 等类；成功/失败提示用核心函数 `adminAlert($msg, $type)`
- 分发器不会自动 include `include.php`：admin.php 用到其中函数时顶部 `require_once __DIR__ . '/include.php'` 兜底（启用状态已加载过，无副作用）
- 参考实现：`plugins/notify/admin.php`（设置+测试+日志一页）、`plugins/wormhole/admin.php`（成员/检测/黑名单）、`plugins/article/admin.php`（文章管理）、`plugins/dbtool/admin.php`（备份恢复）；核心自带设置页可参考 `admin/settings.php` 的「伪静态设置」Tab（设置+规则生成）

## Plugin 类 API 速查

| 方法 | 参数 | 返回 / 说明 |
|------|------|-------------|
| `Plugin::init()` | 无 | 加载全部已启用插件的 include.php（及旧式 config_file；bootstrap 自动调用） |
| `Plugin::scan()` | 无 | 全部插件 [name => info] |
| `Plugin::getInfo($name)` | $name | 插件元数据（?array） |
| `Plugin::isEnabled($name)` | $name | bool |
| `Plugin::setEnabled($name, $enabled)` | $name, bool | 启停（启动自动 ensureSchema） |
| `Plugin::ensureSchema($name)` | $name | 建表/加字段/写默认配置（幂等） |
| `Plugin::loadSchema($name)` | $name | ['tables','columns','config'] |
| `Plugin::ensureTables($name)` | $name | 旧接口（弃用，转发 ensureSchema） |
| `Plugin::uninstall($name)` | $name | ['success','dropped_tables','dropped_columns','cleared_keys'] |
| `Plugin::getEnabledPlugins()` | 无 | 已启用插件列表 |
| `Plugin::registerHook($hook, $cb, $p=10)` | — | 注册钩子 |
| `Plugin::addFilter($hook, $cb, $p=10)` | — | registerHook 别名 |
| `Plugin::hook($hook, $args=[])` | — | 执行动作钩子 |
| `Plugin::filter($hook, $value, $args=[])` | — | 执行过滤钩子 |
| `Plugin::hasHook($hook)` | $hook | bool |
| `Plugin::config($plugin, $key, $default=null)` | — | 读配置（拼 `plugin_{plugin}_{key}`） |
| `Plugin::setConfig($plugin, $key, $value)` | — | 写配置 |
| `Plugin::getDir($name)` | $name | 插件目录绝对路径 |
| `Plugin::asset($plugin, $file)` | — | 插件资源 URL |
| `Plugin::clearCache()` | 无 | 清扫描缓存（后台启停后调用） |

数据库与安全常用：`Database::table('表名')`（带前缀）、`Database::query/queryOne/execute/insert/scalar`、`Security::e/eAttr/cleanString/cleanHtml/int/enum`、`setting()`、`Rewrite::url()`、`Theme::e()` 等。

## 内置插件一览

内置插件全部默认关闭（当前 10 个：ad / article / vditor / wormhole / auto-link / lightbox / auto-alt / notify / dbtool / payment），安装后按需在后台「插件管理」启动。注：伪静态设置、提交收录、网站地图、友情链接、模块系统、黑名单已并入核心程序自带功能，**不再是插件**；multiuser 用户中心已于 2026-10-01 下线，其支付能力独立为 payment。各插件功能 / 数据库影响 / 钩子见在线文档第六章 6.1。

## 开发示例

### 示例 1：最小插件（无设置项）

`plugins/hello/plugin.json`：

```json
{
    "name": "hello",
    "title": "Hello World",
    "version": "1.0",
    "description": "在页脚输出内容",
    "main_file": "include.php",
    "hooks": ["after_footer"],
    "builtin": true
}
```

`plugins/hello/include.php`：

```php
<?php
if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Forbidden');
}

Plugin::registerHook('after_footer', function () {
    echo '<!-- hello plugin -->';
});
```

### 示例 2：带后台设置的插件（notice）

`plugins/notice/plugin.json`：`"main_file": "include.php"`（不声明 `config_file`，无 main.php）。

- `include.php` 注册 `sidebar_top` 输出公告内容
- `admin.php`：GET 渲染公告文本设置表单（textarea，值存 `plugin_notice_text`），POST 处理 `action=save_settings`（CSRF 校验 → `Plugin::setConfig('notice','text',...)` → redirect 回 `/admin/plugin.php?p=notice&ok=...`）——按上文「后台设置与保存」模板即可，无需改动 `admin/settings.php`

### 示例 3：带数据表与管理页的插件

参考第 5 节 schema.php（声明表与配置）、第 8 节 admin.php（管理页，设置+管理一体化）。数据读写统一用：

```php
$tbl = Database::table('my_table');
$rows = Database::query("SELECT * FROM {$tbl} WHERE status = 1 ORDER BY id DESC");
Database::execute("UPDATE {$tbl} SET status = ? WHERE id = ?", [1, $id]);
```

## 开放 API 接口声明（api.php，可选）

如果希望 App / 小程序等第三方通过开放 API 读写插件数据（如文章、友链），可在插件目录放一个 `api.php` 声明接口，并**在 plugin.json 中声明 `"api_file": "api.php"`**（未声明不会被 `core/OpenApi.php` 加载；声明文件必须是"纯 return 数组"结构，不能是请求处理器/带 exit 的脚本）：

```php
<?php
// plugins/myplugin/api.php
if (!defined('APP_VERSION') || !class_exists('Database') || !class_exists('Plugin')) {
    die('Forbidden');
}

// 处理器：命名建议 open_api_{插件}_{动作}；请求体用 api_json_input()，输出用 Security::jsonOutput()
function open_api_myplugin_list(): void
{
    $rows = Database::query("SELECT * FROM " . Database::table('my_table') . " WHERE status = 1");
    Security::jsonOutput(['success' => true, 'code' => 0, 'message' => 'ok', 'data' => ['list' => $rows]]);
}

return [
    [
        'endpoint' => 'open/myplugin/list',      // 访问路径 /api/open/myplugin/list
        'method'   => 'GET',
        'handler'  => 'open_api_myplugin_list',  // 处理器函数名
        'group'    => '我的插件',                 // 后台文档分组名
        'title'    => '数据列表',
        'desc'     => '一句话说明。',
        'params'   => 'page / limit 等参数说明',
        'example'  => 'GET /api/open/myplugin/list?page=1',
    ],
];
```

约定与说明：

1. 所有 `open/*` 接口**默认需要 API Key**（后台「API 密钥」创建），`X-API-Key` 请求头 / `api_key` 参数 / POST JSON 字段三选一
2. 插件**启用后接口自动注册**（无需改 api/index.php）；**停用后访问返回 403（40301）**
3. 处理器运行于 api/index.php 环境：可用 `api_json_input()` 读取 JSON 请求体、`Security::jsonOutput()` 输出、`api_open_log()` 写审计日志、`Logger`、`Database`、核心各 Model 与已加载的插件 Model
4. `include.php` 在引导阶段已加载，处理器可放心使用其中定义的类与函数
5. 每个插件可声明多个接口，`handler` 名建议加插件前缀避免冲突
6. 内置插件参考实现：`plugins/article/api.php`（含文章发布/编辑/删除）、`plugins/wormhole/api.php`；核心自带接口（不依赖插件）的写法见 `core/OpenApi.php` 的 `coreEndpoints()`（友链接口即在此声明）

## 插件自定义路由（伪静态）

插件可以注册**自己的前台页面路由**，获得与核心页面一致的伪静态 URL（如 `/myplugin/5/`）。注册后**解析、URL 生成、后台伪静态设置表单项三处自动生效**：

- **解析**：rewrite / index 模式按格式匹配 PATH，dynamic 模式自动变成 `/?route={key}&...`
- **生成**：`Rewrite::url('路由key', [...])` 自动适配三种模式
- **后台表单**：站长在「伪静态设置」里可自定义格式（带「插件」标记，停用自动隐藏，重新启用恢复）

服务器规则无需改动（catch-all 已把未知路径转给 `index.php`）。插件停用后路由自动消失。

### 注册方法（include.php 中两步）

```php
// 1. 注册 URL 格式（占位符支持 {%slug%}/{%id%}/{%page%}/{%q%}）
Plugin::addFilter('rewrite_routes', function ($routes) {
    $routes['myplugin'] = [
        'format' => 'myplugin/{%id%}/',     // URL 格式（默认值，站长可在后台改）
        'page'   => 'myplugin_detail',      // 路由参数 page 标识（分发依据）
        'label'  => '我的插件页',             // 后台伪静态表单显示名
        'placeholders' => '{%id%} = 数据ID', // 表单提示（可选）
        'group'  => '我的插件名',            // 后台伪静态设置页的分组标题（同组路由折叠在一个标题下，可选）
    ];
    return $routes;
});

// 2. 认领页面渲染（核心 switch 未命中的 page 会交给插件）
Plugin::addFilter('route_dispatch', function ($handled, $route) {
    if ($handled) return $handled;          // 已有插件认领则跳过
    if (($route['page'] ?? '') === 'myplugin_detail') {
        $id = (int)($route['id'] ?? 0);     // 占位符捕获值在 $route 里
        // ... 查数据，然后用插件自带的模板渲染（见下方「插件自带模板」）
        Theme::renderPlugin('myplugin', 'detail', ['id' => $id]);
        return true;                         // 返回 true = 已认领
    }
    return null;                             // 不认识就交回（最终 404）
});
```

### 生成 URL

```php
Rewrite::url('myplugin', ['id' => 5]);
// rewrite 模式  → /myplugin/5/
// dynamic 模式  → /index.php?route=myplugin&id=5
// index 模式    → /index.php/myplugin/5/
```

插件路由的额外参数（分页、tab、提示语等）自动追加为查询串（如 `/ucenter/wallet/?page=2`）；核心路由仍只透传 page/sort。

### 带分页的插件路由：页码读 `cpage`

`{%page%}` 是唯一会和路由标识 `page` 同名的占位符，所以核心会在解析时把页码**改名**交给插件，避免它把 `page` 冲掉：

```php
$routes['myplugin_list'] = [
    'format' => 'myplugin/page-{%page%}/',
    'page'   => 'myplugin_list',
    'label'  => '我的插件列表',
];

// 分发后：
//   /myplugin/page-3/            → $route = ['page' => 'myplugin_list', 'cpage' => 3]
//   /index.php?route=myplugin_list&page=3 → $route = ['page' => 'myplugin_list', 'cpage' => 3]
Plugin::addFilter('route_dispatch', function ($handled, $route) {
    if (($route['page'] ?? '') === 'myplugin_list') {
        $p = max(1, (int)($route['cpage'] ?? 1));   // 页码在这里，不是 $route['page']
        // ...
        return true;
    }
    return $handled;
});
```

这与核心自己的约定一致（分类分页也是 `cpage`，文章列表是 `apage`）。两种 URL 模式下行为一致。

### 注册字段说明

| 字段 | 必填 | 说明 |
|------|------|------|
| `format` | 是 | URL 格式，支持 `{%slug%}`（字母数字_-）、`{%id%}`（数字）、`{%page%}`（数字）、`{%q%}`（不含斜杠）；不能为空（会劫持首页） |
| `page` | 是 | 路由参数 `page` 标识，需全局唯一（建议加插件前缀），`route_dispatch` 据此认领 |
| `label` | 否 | 后台「伪静态设置」表单显示名（默认取 key） |
| `placeholders` | 否 | 表单可用变量提示文案 |
| `group` | 否 | 后台伪静态设置页的分组标题。同插件的多个路由会折叠在同一个「分组标题」下，默认收起，点击标题展开；不填则归入「其他插件」分组 |

### 规则与防护

- 核心固定路由 key（`home` / `category` / `category_page` / `site` / `search` / `submit`）**不允许插件覆盖**，同名 key 会被静默忽略；key 与 page 名会做字符白名单过滤。这些 key 由核心 `Rewrite::CORE_ROUTES` 总表统一维护（想查当前有哪些，用 `Rewrite::getCoreRoutes()`，返回的是只读副本）；别去猜它们的 URL 格式——站长可以在后台改
- 站长在后台自定义的格式优先于插件默认 format（存储为 `url_format_{key}`）
- 固定路径（无占位符，如 `ucenter/`）优先匹配；带占位符的按格式长度降序匹配（长格式优先，避免误吞）
- `route_dispatch` 回调务必先判断 `$handled` 再判断自己的 page，返回 `true` 才算认领，避免多插件冲突
- 页面渲染前建议自行做参数校验（如 id 不存在 → 输出 404 页面）

### 参考实现

- `plugins/article/include.php`：固定路径（`articles/`）+ 带占位符（`article/{%id%}/`）混合注册
- `plugins/multiuser/include.php`：批量注册多个路由（`/user/login/`、`/ucenter/`、`/ucenter/{模块}/`），`route_dispatch` 认领后转交统一控制器；同时保留旧 query 参数入口做兼容
- `plugins/wormhole/include.php`：最简单的单固定路径注册（submit 原属此类，2026-09-20 已收归核心）
- 想看「原本是插件、后来收归核心」的迁移做法，参考 `install/upgrade_v2.php` 的 `$obsoletePlugins` + `checkSubmitConfigMigration()`（删除插件目录前先把 `plugin_submit_*` 迁成核心键，再让「多余配置清理」收尾）

## 最佳实践与调试

1. **安全**：输出转义 `Security::e()/eAttr()`；富文本 `Security::cleanHtml()`；表单带 CSRF；SQL 一律预处理
2. **命名**：函数/类加前缀避免冲突（`plugin_myplugin_` 风格）
3. **文件分工**：include.php = 业务+钩子注册；admin.php = 后台页（设置+管理一体化）；建表/默认配置才加 schema.php；**不写 main.php**（旧式 config_file 机制仅兼容第三方，新插件不用）
4. **日志**：关键操作写 `Logger::log('my_channel', ...)`（后台可开关，见 log-guide.md）
5. **性能**：钩子回调避免重查询/阻塞操作
6. 调试：后台「基础设置-基础信息」开启调试模式可看到错误详情；`data/logs/YYYYMMDD/plugin_error.log` 记录插件运行错误
7. 检查插件是否生效：后台「插件管理」看状态与注册钩子；`Plugin::isEnabled('hello')` 可在代码中判断

## HTML 源码字段的读写约定（转义坑）

插件设置页里经常有「允许站长填 HTML」的字段——收录规则、广告代码、页脚代码、统计代码等。
这类字段有一套**必须遵守的读写约定**。

**先记住模型：那个 `<textarea>` 是一份「HTML 源码编辑器」——存什么，就原样显示什么。**

### 约定

| 环节 | 用法 | 说明 |
| --- | --- | --- |
| 保存（`$_POST` → 库） | `Security::normalizeHtml($v, 20000)` | **只做白名单清洗，不做任何实体解码** |
| 回显到 `<textarea>` | `Security::eTextarea($v)` | 整体转义一层（`double_encode=true`），文本框里展示的就是库里的源码本身 |
| 前台输出 | `Security::cleanHtml($v, 20000)` | 只做白名单清洗 |

```php
// 保存：plugins/myplugin/admin.php
Plugin::setConfig('myplugin', 'rules', Security::normalizeHtml($_POST['rules'] ?? '', 20000));

// 回显：同一个文件里的表单
<textarea name="rules"><?= Security::eTextarea(Plugin::config('myplugin', 'rules', '')) ?></textarea>

// 前台渲染：templates/*.php 或 include.php 的钩子里
<?= Security::cleanHtml(Plugin::config('myplugin', 'rules', ''), 20000) ?>
```

站长写什么，前台就得到什么，两种写法各行其是：

| 站长在文本框里写 | 库里存的 | 前台效果 |
| --- | --- | --- |
| `<ol><li>x</li></ol>` | 一样 | 渲染成**真列表** |
| `&lt;ol&gt;` | 一样 | 显示**文字** `<ol>` |

### 三个「为什么」

1. **为什么保存端不解码？** 保存端根本没有依据区分「站长**刻意**转义的文字」和
   「老版本按实体写库的历史脏数据」。曾经在这里解码，结果把站长想当文字展示的
   `&lt;a href=…&gt;` 还原成了真链接——前台凭空多出一个链接、代码文字消失，
   也就是「填了转义文本，保存后变成真标签」这个被反复反馈的 bug。
   历史脏数据改由 `/install/upgrade_v2.php` 的「HTML 转义修复」一次性迁移，
   判据放在迁移里（只处理整份被转义、没有任何真标签的值）。
2. **为什么回显要 `double_encode=true`？** 浏览器渲染 `<textarea>` 时会把实体解码一层，
   所以源码必须整体转义一层才能**原样**显示。曾经用 `double_encode=false`（"只编码一次"）：
   它让「库中 `<ol>`」和「库中 `&lt;ol&gt;`」在文本框里长得一模一样（都显示 `<ol>`），
   文本框分不清"真标签"和"想当文字显示的标签"，站长也无从判断自己写对没有。
3. **为什么不再需要 `<code>` / `<pre>` 特例？** 以前那两个容器是靠"跳过解码"来保住实体；
   现在保存端压根不解码，任何位置的实体都原样保留，这个特例自然消失。

### 相关工具

改完这类字段逻辑后，跑 `.workbuddy/tools/html_escape_check.py`
（HTML 源码字段往返回归测试，46 条断言覆盖 **old/new 对照复现 bug**、往返幂等性、
文本框忠实性、前台渲染、迁移判据、XSS 边界），详见 `.workbuddy/tools/README.md`。

老站库里已经有实体脏数据的，跑一次 `/install/upgrade_v2.php`：
「HTML 转义修复」阶段会把「整份被转义」的 `site_footer` / `submit_rules`（旧键 `plugin_submit_rules`）/
`plugin_ad_*` / `type=html` 模块的 `config.html` 解码回真标签，不必逐个字段重新保存。
注意它**只动整份转义的值**：真标签 + 刻意转义的混合内容会被跳过，避免误伤。
