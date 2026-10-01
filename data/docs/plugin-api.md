# 懒人导航 · 插件 API 契约

> 给第三方插件作者看的**兼容性承诺**。
> 本文列出「可以放心依赖」的接口；不在这里面的，随时可能变动，用了后果自负。
> 配套文档：[插件开发指南](plugin-dev.md)（怎么做）、[钩子总览](hooks.md)（有哪些插座）、
> 最小可运行骨架 `examples/hello-world/`。

---

## 一、契约分三级

| 级别 | 含义 | 改动时的处理 |
|---|---|---|
| **稳定** | 签名与语义保证跨小版本不变 | 要改就加新方法，旧的保留并标 `@deprecated` |
| **半稳定** | 目前可用，但可能因内核重构调整 | 会提前一个版本在更新日志里说明 |
| **内部** | 核心自用，不对外承诺 | 随时可能改名/删掉，插件**不要**调用 |

对插件作者的一句话：**只用「稳定」这一栏就够了**。用到了内部方法，插件早晚会在某次升级后崩。

---

## 二、稳定 API

### 插件自身（Plugin）

| 方法 | 说明 |
|---|---|
| `Plugin::isEnabled(string $name): bool` | 判断插件是否启用 |
| `Plugin::config(string $name, string $key, $default = null)` | 读插件配置。key 会自动拼成 `plugin_{name}_{key}` |
| `Plugin::setConfig(string $name, string $key, $value)` | 写插件配置 |
| `Plugin::registerHook(string $hook, callable $cb, int $priority = 10)` | 注册动作钩子（输出型） |
| `Plugin::addFilter(string $hook, callable $cb, int $priority = 10)` | 注册过滤钩子（返回型） |
| `Plugin::asset(string $file): string` | 插件静态资源 URL（`/plugins/{插件}/{文件}`） |
| `Plugin::getDir(string $name): string` | 插件目录绝对路径 |

### 路由与 URL（Rewrite / Route）

| 方法 | 说明 |
|---|---|
| `Rewrite::url(string $type, array $params = []): string` | **生成 URL 的唯一入口**。伪静态 / 动态 / index.php 三种模式自动适配，别自己拼 URL |
| `Rewrite::getCoreRoutes(): array` | 核心自带路由表（只读副本）。想知道哪些 key 不能占用可以读它；改它不会影响核心 |
| `Route::abort(int $code, string $message): void` | 输出错误页并结束请求。插件需要回 404 / 403 时用这个，别手写 `http_response_code` |

> 路由注册走 `rewrite_routes` 过滤器，页面渲染认领走 `route_dispatch` 过滤器 —— 见开发指南第 12 节。

### 稳定钩子（核心保证这些调用点一直存在）

由核心触发、跨版本不会移除的钩子（完整清单与参数见 [hooks.md](hooks.md)）：

**前台模板**：`before_header` `after_header` `search_bar_after` `site_list_before` `site_list_after`
`sidebar_top` `sidebar_bottom` `before_content` `after_content` `before_footer` `footer_nav` `after_footer`

**页面与路由**：`rewrite_routes` `route_dispatch`

**模块系统**：`module_types` `module_type_hints` `module_styles`

**SEO**：`sitemap_urls`

**业务事件**：`site_submitted` `site_approved` `site_rejected` `feedback_submitted` `site_submit_allow`

**后台 / 接口 / 日志**：`admin_sidebar` `admin_settings_links` `api_routes` `api_plugin_guards` `log_channels`

> 注：`payment_*` 那一批**不在承诺范围内**——它们是支付中心（payment）插件自己的扩展口子，
> 该插件停用即全部失效，跨插件依赖请自行做降级（先 `class_exists('Payment') && Payment::enabled()` 再调用）。
> 旧的 `mu_*` 系列随 multiuser 插件下线（2026-10-01）已移除。

### 主题与模板（Theme）

| 方法 | 说明 |
|---|---|
| `Theme::renderPlugin(string $plugin, string $template, array $vars = []): void` | **渲染插件自带的模板**。查找顺序：当前主题覆写 → default 主题覆写 → 老约定（主题根目录）→ 插件自带 |
| `Theme::render(string $template, array $vars = []): void` | 渲染主题模板（仅用于核心页面；插件请一律用上面的） |
| `Theme::partial(string $name): void` | 引入主题片段（header / footer） |
| `Theme::e($v)` / `Theme::eAttr($v)` | 安全输出（文本 / 属性） |
| `Theme::url(string $type, array $params = []): string` | 同 `Rewrite::url()` |
| `Theme::asset(string $file): string` | 主题静态资源 URL |

模板归属规则：插件把模板放 `plugins/{插件}/templates/{模板}.php`；站长要改外观就在主题里放 `templates/{主题}/plugins/{插件}/{模板}.php`。**插件永远不该要求用户往主题目录里拷贝文件。**

### 配置读写（SettingsModel）

```php
$sm = new SettingsModel();
$sm->get(string $key, $default = null);   // 读
$sm->set(string $key, $value);            // 写
$sm->setMany(array $pairs);               // 批量写
$sm->delete(string $key);                 // 删
$sm->loadAll(): array;                    // 全部配置
SettingsModel::clearCache(): void;        // 写库后如需立即生效，清一下缓存
```

全局辅助函数 `setting(string $key, $default = null)` 等价于 `$sm->get()`，写起来更短。

### 数据库（Database）

```php
Database::table(string $name): string;                  // 带前缀的表名，SQL 里一律用它，别硬写 nav_sites
Database::query(string $sql, array $params = []): array;
Database::queryOne(string $sql, array $params = []): ?array;
Database::execute(string $sql, array $params = []): void;
Database::insert(string $table, array $data): int;      // 返回自增 ID
Database::scalar(string $sql, array $params = []);
```

**所有 SQL 必须参数化**（`?` 占位符），禁止字符串拼接变量进 SQL。

### 安全（Security）

| 方法 | 用途 |
|---|---|
| `Security::e($v)` / `eAttr($v)` / `eTextarea($v)` | 输出转义 |
| `Security::int($v)` / `cleanString($v, $max)` / `enum($v, $allow, $default)` | 入参过滤 |
| `Security::validateUrl($url)` / `safeUrl($url)` | URL 校验与输出（防 `javascript:` 伪协议） |
| `Security::validateSlug($v)` | slug 白名单校验 |
| `Security::normalizeHtml($html, $max)` | HTML 清洗（允许站长填 HTML 的字段用它） |
| `Security::getClientIP(): string` | 客户端 IP |
| `Security::rateLimit(string $key, int $seconds)` | 频率限制 |
| `Security::jsonOutput(array $data, int $code = 200)` | 输出 JSON 并结束 |
| `Security::csrfField()` / `verifyCSRFToken($t)` | CSRF：后台表单一律带 `csrfField()` |

### 日志（Logger）

```php
Logger::log(string $channel, string $message): void;
```

想让频道出现在后台「日志设置」的开关列表里，注册 `log_channels` 过滤器。

### Sitemap

```php
SitemapModel::absoluteUrl(string $relativeUrl): string;   // 相对 URL → 绝对 URL
```

配合 `sitemap_urls` 过滤器贡献自己的 URL。绝对地址**必须**用这个方法生成，别自己拼域名，否则可能生成出 localhost。

---

## 三、半稳定（可用，但会提前通知再改）

- `Rewrite::getConfig()` / `getUrlItems()` / `getPluginRoutes()` —— 路由元数据，内核重构时可能调整
- `ModuleModel::typeDefs()` / `typeVariables()` 等模块类型相关方法
- `core/helpers.php` 里的全局函数（`renderSiteCards()`、`formatNumber()` 等）—— 目前可用，未做兼容承诺

---

## 四、明确不保证（插件不要调用）

- 任何 `private` / `protected` 方法
- 核心类里没列进本文的其他 public 方法（可能随重构改名）
- 核心数据库表结构（`sites`、`categories` 等）—— 要加字段请走 `schema.php` 的 `columns`，不要直接 ALTER TABLE
- `templates/default/` 内的模板文件名与结构 —— 主题属于主题作者，不属于你
- 另一个插件内部的类、函数、配置（如 `ArticleModel`、`Payment`）── 跨插件依赖请在文档里写明，并做存在性判断

---

## 五、兼容性约定

1. **插件目录名**只能用小写字母、数字、连字符，且目录名即插件标识
2. **配置 key** 统一 `plugin_{插件名}_{键}` 前缀，走 `Plugin::config()` 读写，不要直接碰 `settings` 表
3. **不要用 `Plugin::isEnabled()` 去判断别的插件**来支撑自己的核心功能；确需协作（如多用户系统的用户中心集成）请走对方公开的过滤器，并做降级处理
4. 停用 / 卸载时，本插件注册的一切（路由、钩子、端点、sitemap 条目）必须自动消失，**不能**在核心或主题里留下需要手工清理的东西
5. 插件不得修改 `core/`、`admin/`、`templates/` 下任何文件
