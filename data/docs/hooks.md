# 懒人导航 · 钩子总览

> 一份表查完所有钩子。**这张表是从代码里实际统计出来的**（`core/`、`admin/`、`templates/`、`api/` 里的
> 每一个 `Plugin::hook()` / `Plugin::filter()` 调用点），不是凭记忆写的——表里没有的钩子，核心不会触发。
>
> - 怎么用钩子 → [插件开发指南](plugin-dev.md) 第 6 节
> - 哪些接口能放心用 → [插件 API 契约](plugin-api.md)
> - 主题该在哪些位置留调用点 → [主题开发指南](theme-dev.md) 第 7 节

---

## 一、三种钩子，一句话区分

| 类型 | 触发方式 | 回调该做什么 | 典型用途 |
|---|---|---|---|
| **动作钩子** | `Plugin::hook('名', [参数])` | 直接 `echo` 输出，或做副作用（发邮件、写日志） | 往页面某个位置插内容 |
| **过滤钩子** | `Plugin::filter('名', $值, [参数])` | **返回**处理后的值 | 改数据、追加数组项 |
| **事件钩子** | 本质是动作钩子 | 不输出，只做逻辑 | 站点提交/审核等业务通知 |

注册两个动作钩子只是名字不同，行为完全一样：

```php
Plugin::registerHook('sidebar_top', $cb, 10);   // 语义偏向「输出」
Plugin::addFilter('sitemap_urls', $cb, 10);     // 语义偏向「返回值」，registerHook 的别名
```

---

## 二、前台模板钩子（主题必须留调用点）

主题不放这些调用点，对应插件的功能就失效。**完整的 12 个：**

| 钩子 | 触发位置 | 参数 | 谁在用 |
|---|---|---|---|
| `before_header` | header.php：`<!DOCTYPE html>` 之前 | 无 | 暂无内置插件，留给第三方 |
| `after_header` | header.php：`<body>` 之后 | 无 | multiuser（账户悬浮挂件） |
| `search_bar_after` | index.php：搜索栏之后 | 无 | 核心「提交站点」按钮、submit 相关 |
| `site_list_before` | index.php：站点卡片网格之前 | 无 | ad |
| `site_list_after` | index.php：站点卡片网格之后 | 无 | ad |
| `sidebar_top` | index.php：侧边栏分类列表前 | 无 | ad、article |
| `sidebar_bottom` | index.php：侧边栏分类列表后 | 无 | ad、article、wormhole（多插件共享） |
| `before_content` | site.php：详情内容前 | `[$site]` | ad |
| `after_content` | site.php：详情内容后 | `[$site]` | ad、multiuser |
| `before_footer` | footer.php：`<footer>` 之前 | 无 | article（自定义 CSS）、friendlink |
| `after_footer` | footer.php：`</body>` 之前 | 无 | auto-link、lightbox、auto-alt、friendlink |
| `footer_nav` | footer.php：底部导航行末尾 | 无 | wormhole（2026-09-20 起由插件自己注入，原先写死在主题里） |

---

## 三、页面与路由钩子

| 钩子 | 类型 | 触发位置 | 参数 | 说明 |
|---|---|---|---|---|
| `rewrite_routes` | 过滤 | `Rewrite::getPluginRoutes()` | `($routes)` 返回补充后的数组 | 注册插件自己的伪静态 URL。**解析、`Rewrite::url()` 生成、后台伪静态设置表单三处自动生效** |
| `route_dispatch` | 过滤 | `Route::dispatch()` 核心 switch 未命中时 | `($handled, $route)` | 认领页面渲染，返回 `true` 表示已处理；无人认领才 404 |

> 这两个是「插件自己造页面」的全部秘密。详见 [plugin-dev.md](plugin-dev.md) 第 12 节。

---

## 四、模块系统钩子

| 钩子 | 类型 | 触发位置 | 参数 | 说明 |
|---|---|---|---|---|
| `module_types` | 过滤 | `ModuleModel::typeDefs()` | `($types)` 返回补充后的 `['类型key' => 定义]` | 向后台「模块管理」贡献新的展示类型 |
| `module_type_hints` | 过滤 | `ModuleModel::typeVariables()` | `($hints)` 返回补充后的提示表 | 为自己注册的类型补「可插入的模板变量」清单 |
| `module_styles` | 过滤 | `ModuleModel::printStyle()` | `($css)` 返回追加的 CSS 文本 | 插件自己渲染出来的 class，样式由插件自己带过来（2026-09-20 新增） |

`module_styles` 的存在意义：核心的基础样式里**只放通用 class**，
插件专属的 class（比如文章插件的 `.nav-module-article`）由插件经这个钩子带过来。
插件一停用，类名和样式一起消失，核心里不留任何插件专属的 CSS。

```php
Plugin::addFilter('module_styles', function ($css) {
    return $css . '.nav-module-article{display:flex;justify-content:flex-start;}';
});
```

> 安全：这段 CSS 会被插进 `<style>` 里，核心会剔除 `</style` 与 `<script` 再输出，插件不用自己处理。

---

## 五、SEO 与站点地图

| 钩子 | 类型 | 触发位置 | 参数 | 说明 |
|---|---|---|---|---|
| `sitemap_urls` | 过滤 | `SitemapModel::getUrls()` | `($urls)` 返回补充后的数组 | 往 sitemap.xml 贡献自己的 URL，插件停用即自动消失 |

单条格式：`['loc' => 绝对URL, 'lastmod' => 'Y-m-d', 'changefreq' => 'weekly', 'priority' => 0.6]`
`loc` 必须用 `SitemapModel::absoluteUrl(Rewrite::url('你的路由'))` 生成，别自己拼域名。

---

## 六、业务事件钩子（插件监听，通常不输出）

| 钩子 | 触发点 | 参数 |
|---|---|---|
| `site_submitted` | 前台提交站点成功（`api/index.php`） | `[['id','name','url','category_id','status','ip','email']]` |
| `site_approved` | 后台审核通过（`admin/review.php`、`admin/sites.php`） | `[['id','submit_email']]` |
| `site_rejected` | 后台审核拒绝（`admin/review.php`） | `[['id','submit_email']]` |
| `feedback_submitted` | 前台反馈提交（`api/index.php`） | `[['site_id','type','content','email','ip']]` |
| `payment_order_created` | 支付插件建单成功（`plugins/payment/include.php`） | `[['order_no','order']]` |
| `payment_paid` | 支付成功（幂等，只触发一次） | `[['order_no','order','user_id','amount','biz_type','biz_id','title','provider','channel','trade_no','buyer','meta','paid_at']]` |

---

## 七、业务前置闸门

| 过滤器 | 触发点 | 参数 | 返回 |
|---|---|---|---|
| `site_submit_allow` | 前台提交站点写入前（`api/index.php`） | `['uid','ip','category_id']` | `['allow'=>bool,'reason'=>string]`；`allow=false` 直接 403 + reason |

---

## 八、后台钩子

| 钩子 | 触发位置 | 参数 | 说明 |
|---|---|---|---|
| `admin_sidebar` | 后台侧边栏导航（`admin/bootstrap.php`） | 无 | 注入菜单项；所有插件项会被自动收进可折叠的「插件设置 ↓」分组，用 `$GLOBALS['currentPage']` 判高亮 |
| `admin_settings_links` | 基础设置页 Tab 导航行（`admin/settings.php`） | 无 | 与设置 Tab 并排的直达链接，class 用 `settings-tab` |
| `admin_settings_nav` / `admin_settings_tabs` | 基础设置页 Tab（`admin/settings.php`） | `[$activeTab]` | **旧式成对钩子**，仅兼容第三方老插件，新插件不要用 |

---

## 九、内部 API 与日志

| 钩子 | 类型 | 触发位置 | 参数 | 说明 |
|---|---|---|---|---|
| `api_routes` | 过滤 | `api/index.php` | `($routes)` 返回 `['端点' => ['GET','处理函数名']]` | 注册 `/api/?endpoint=xxx`，插件停用即失效 |
| `api_plugin_guards` | 过滤 | `api/index.php` | `($guards)` 返回 `['端点' => '插件名']` | 端点依赖插件但插件未启用时给 403 明确提示 |
| `log_channels` | 过滤 | 日志设置页 | `($groups)` 返回「分组 => [频道 => 说明]」 | 让插件自己的日志频道出现在后台开关列表 |

---

## 十、插件之间自己的钩子（`payment_*` 系列）

现成的范例是**支付中心插件**（`plugins/payment/`）给其它插件开的扩展口子：

| 钩子 | 类型 | 用途 |
|---|---|---|
| `payment_paid` | 事件 | 订单支付成功 → 业务插件在这里发货 / 入账 / 开通权限 |
| `payment_order_created` | 事件 | 订单创建完成 |
| `payment_providers` | 过滤 | 追加第三方支付渠道（返回 `['渠道key' => ['label','channels','ready','missing','pay','verify']]`） |
| `payment_admin_fields` | 过滤 | 在支付设置页追加自己的配置框（字段名用 `pay_extra_{配置key}` 前缀） |

规则：

- 核心不认识这些钩子，payment 没启用时它们永远不会触发；
- 要用就做存在性判断 / 降级处理（如 `class_exists('Payment') && Payment::enabled()`），
  别把自己的核心功能押在另一个插件上；
- 你自己的插件如果想给别人开扩展口子，照这个模式做：`Plugin::filter('你的前缀_xxx', $值)` + 一份文档说明。

> 旧的 `mu_*` 系列（multiuser 插件的用户中心扩展口子）随 multiuser 插件下线已一并移除。

---

## 十一、想加新钩子怎么办（给核心维护者）

钩子是「核心留给别人的插座」，加的时候守住三条：

1. **调用点只写通用语义**：`Plugin::hook('sidebar_bottom')` 可以，
   `Plugin::hook('article_entry')` 不行——后者等于核心认识了某个插件。
2. **一个位置一个钩子，多插件共享**：不要为每个插件单开一个钩子，按优先级排队即可。
3. **插件能自己声明的，核心不要替它判断**：
   sitemap 收不收某页面、底部要不要加链接，都由插件自己上门注册（`sitemap_urls` / `footer_nav`），
   核心里不该出现 `Plugin::isEnabled('xxx')` 这种判断。
