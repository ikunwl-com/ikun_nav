# 懒人导航主题开发指南

> 本指南面向希望为懒人导航开发自定义主题的前端开发者。完整章节内容可参考在线文档 `data/docs/index.php` 第三章；
> 主题需要在哪些位置给插件留调用点，见 [hooks.md](hooks.md) 第二节（共 12 个，缺一个就有一个插件失效）。

## 目录

1. [主题目录结构](#主题目录结构)
2. [theme.json](#themejson)
3. [模板文件与注入变量](#模板文件与注入变量)
4. [模板可用调用（方法/函数）](#模板可用调用方法函数)
5. [URL 生成与资源引用](#url-生成与资源引用)
6. [主题自带模块（modules.json）](#主题自带模块modulesjson)
7. [钩子集成（插件兼容关键）](#钩子集成插件兼容关键)
8. [主题自带后台设置（配置项）](#主题自带后台设置配置项)
9. [最佳实践](#最佳实践)
10. [主题测试清单](#主题测试清单)
11. [最小可工作示例](#最小可工作示例)

---

## 主题目录结构

```
templates/
  default/              # 默认主题（复制它作为起点最稳妥）
    theme.json          # 主题元数据
    index.php           # 首页
    category.php        # 分类页
    site.php            # 站点详情页
    search.php          # 搜索结果页
    submit.php          # 提交站点页
    error.php           # 错误页（收到 $code / $message）
    plugins/            # 覆写插件自带模板的地方（可选，见下方说明）
      article/
        article_list.php
        article_detail.php
    404.php             # 404 兼容页（参考模板）
    header.php          # 公共头部片段（partial）
    footer.php          # 公共底部片段（partial，含钩子）
    css/                # 样式
    js/                 # 脚本
    screenshot.png      # 主题截图（后台展示，可选）
    modules.json        # 主题自带默认模块声明（可选，切换主题时自动导入，见第 6 节）
    modules.json.example # 模块声明示例（参考用，不会被导入）
    admin.php           # 主题自带后台设置页（可选；存在时后台「主题管理」当前主题卡片出现「设置」入口，见第 8 节）
  mytheme/              # 你的主题
```

- 判定目录是否为可用主题：存在 `index.php`（`Theme::exists()`）
- **模板缺失自动回退**：`Theme::render()` / `Theme::partial()` 在当前主题找不到文件时回退到 `templates/default/` 同名文件，因此可以只覆盖想自定义的页面

### 覆写插件自带的页面模板

插件的页面模板由插件自己携带（`plugins/{插件}/templates/{模板}.php`），**不在主题目录里**。
主题想改它们的样子，就在自己的目录下按同样路径放一个同名文件：

```
templates/mytheme/plugins/article/article_list.php   ← 你的版本优先
plugins/article/templates/article_list.php           ← 插件默认版本（兜底）
```

查找顺序：**当前主题 → default 主题 → 主题根目录同名文件（老约定兼容）→ 插件自带**。
所以「复制一份改」对插件页面依然有效，只是路径变了。这也是为什么 `templates/default/`
里不再有 `article_list.php` —— 它已经跟着文章插件走了，主题不需要自带它。

## theme.json

每个主题可包含 `theme.json`，供后台「主题管理」展示（缺失时用默认值）：

```json
{
  "name": "mytheme",
  "title": "我的主题",
  "version": "1.0",
  "author": "你的名字",
  "description": "主题简介",
  "preview": ""
}
```

| 字段 | 必填 | 说明 |
|------|------|------|
| `name` | 否 | 主题标识（默认取目录名） |
| `title` | 否 | 显示名称（默认取目录名） |
| `version` | 否 | 版本号（默认 1.0） |
| `author` | 否 | 作者 |
| `description` | 否 | 简介 |
| `preview` | 否 | 预览图 URL；目录中的 `screenshot.png` 会被自动识别为截图 |

## 模板文件与注入变量

`core/Route.php` 收集变量后交给 `Theme::render('模板名', $vars)`，经 `extract()` 注入模板作用域，模板直接使用变量（默认主题习惯用 `?? ` 兜底）。

| 模板文件 | 路由（rewrite 模式示例） | 主要注入变量 |
|----------|--------------------------|--------------|
| `index.php` | `/` | `$categories` `$activeCats` `$featuredSites` `$currentCat` `$currentSites` `$ranking` `$siteStats` `$showWeight` `$perCategory` `$settings` `$seoTitle` `$seoDesc` `$seoKeywords` |
| `category.php` | `/category/{slug}/` | `$category` `$sites` `$slug` `$page` `$sort` `$total` `$totalPages` `$perPage` `$showWeight` `$categories` `$settings` `$seo*` |
| `site.php` | `/site/{id}/` | `$site` `$category` `$related` `$categories` `$settings` `$showWeight` `$ratingStats` `$trendData` `$seo*` |
| `search.php` | `/search/?q=` | `$keyword` `$sites` `$page` `$total` `$totalPages` `$perPage` `$categories` `$settings` `$seo*` |
| `submit.php` | `/submit/` | `$categories` `$siteStats` `$settings` `$enable` `$needReview` `$seo*` |
| `error.php` | 任意错误（404 / 403 …） | `$code` `$message` `$settings` |

> **插件提供的页面不在上表里**。文章列表/详情、虫洞联盟页、用户中心等，模板由对应插件自带
> （`Theme::renderPlugin()` 渲染），主题不需要、也不应该自带这些文件——想改外观就放一份同名的去覆写，
> 见下节。其中虫洞联盟是根目录独立页面 `/wormhole/`（自带 HTML/CSS/JS，不走主题模板）。
> 插件停用后这些页面自动 404，主题里不该留下任何关于它们的代码。

`$settings` 为全站配置（`site_name`、`site_slogan`、`site_footer`、SEO 等）。

## 模板可用调用（方法/函数）

### Theme 类（全部静态方法，`core/Theme.php`）

| 方法 | 说明 |
|------|------|
| `Theme::current()` | 当前主题名（`current_theme`，无效回退 default） |
| `Theme::set($name)` | 切换主题并写入配置 |
| `Theme::scan()` | 扫描 templates/ 下所有主题 |
| `Theme::getInfo($name)` | 主题信息（含 files/screenshot） |
| `Theme::exists($name)` | 主题是否存在 |
| `Theme::render($tpl, $vars)` | 渲染模板（Route 调用，自动回退 default） |
| `Theme::renderPlugin($plugin, $tpl, $vars=[])` | 渲染**插件自带的模板**（插件页面专用，主题一般不用直接调）。查找顺序：当前主题覆写 → default 主题覆写 → 主题根目录同名文件 → 插件自带 |
| `Theme::path($tpl)` | 当前主题模板绝对路径 |
| `Theme::partial($name, $vars=[])` | 加载片段 header/footer（继承页面变量、显式参数优先、自动回退） |
| `Theme::e($value)` | HTML 转义（= `Security::e()`） |
| `Theme::eAttr($value)` | 属性值转义（= `Security::eAttr()`） |
| `Theme::url($type, $params=[])` | 生成 URL（自动适配动态/伪静态模式） |
| `Theme::asset($file)` | 主题资源 URL，如 `/templates/default/css/style.css` |
| `Theme::config($key, $default=null)` | 读取当前主题的配置值（settings 表，前缀 `theme_{主题名}_`，见第 8 节） |
| `Theme::setConfig(array $data)` | 批量保存当前主题配置（自动加 `theme_{主题名}_` 前缀） |
| `Theme::hasSettingsPage($name)` | 主题目录是否包含 `admin.php`（决定后台「主题管理」是否显示「设置」入口） |

### 常用全局函数（`core/helpers.php`）

`setting($key, $default)`、`renderSiteCards($sites, $showWeight)`、`renderSiteIcon($name, $size)`、`renderPagination($current, $total, $urlTemplate)`、`formatNumber($num)`、`parseTags($tags)`、`getDisplayDomain($url)`、`getMaxBr($site)`、`getWeightBadgeClass($br)`、`getCategoryUrl($slug)`、`normalizeSiteUrl($url)`、`module($ident)`、`modules_all()` 等（完整清单见在线文档 2.4 节）。

### 安全类

`Security::e()` / `Security::eAttr()` 与 Theme 同名方法等价；表单/接口场景使用 `Security::csrfField()` 与 `Security::verifyCSRFToken()`。

## URL 生成与资源引用

```php
// URL 生成（自动适配 dynamic / rewrite / index 模式，禁止硬编码）
Theme::url('home');                                        // 首页
Theme::url('category', ['slug' => $cat['slug']]);          // 分类页
Theme::url('site', ['id' => $site['id'], 'slug' => $site['category_slug'] ?? '']); // 详情页
Theme::url('search', ['q' => 'AI']);                       // 搜索页
Theme::url('submit');                                      // 提交页（核心自带）
Theme::url('category_page', ['slug' => $slug, 'page' => 2, 'sort' => 'br']); // 分类分页

// 下面这几个 key 由插件注册，插件没启用时生成出来的是空串/兜底值 —— 用之前先判断
Theme::url('wormhole');                                    // 虫洞页（wormhole 插件）
Theme::url('article_list');                                // 文章列表（article 插件）
Theme::url('article', ['id' => 1]);                        // 文章详情（article 插件）

// 分类分页 + 分页组件
$pgTemplate = Theme::url('category_page', ['slug' => $slug, 'page' => '%d', 'sort' => $sort]);
echo renderPagination($page, $totalPages, $pgTemplate);

// 资源引用（基于当前主题）
<link rel="stylesheet" href="<?= Theme::asset('css/style.css') ?>">
<script src="<?= Theme::asset('js/script.js') ?>"></script>
```

rewrite 模式下默认格式：`category/{%slug%}/`、`site/{%id%}/`、`article/{%id%}/`、`category/{%slug%}/page-{%page%}/`（后台「伪静态设置」可自定义）。

> **插件注册的路由**：submit / wormhole / article 等页面的 URL 类型由对应插件启用后注册（key 与用法不变）；插件也可以注册全新的 URL 类型（如 multiuser 的 `/user/login/`、`/ucenter/`），注册后同样用 `Theme::url('路由key', [...])` 生成，主题无需任何适配。插件路由的注册方式见 `data/docs/plugin-dev.md`「插件自定义路由（伪静态）」或在线文档 4.9 节。

## 主题自带模块（modules.json）

**模块是核心自带的展示能力**。核心内置 11 种类型：`nav` 导航栏、`category_list` 导航分类列表、`latest_sites` 最新收录、`hot_sites` 最热收录、`most_clicks_in` 最多点入、`latest_clicks_in` 最新点入、`most_clicks_out` 最多点出、`latest_clicks_out` 最新点出、`featured` 站长推荐、`friendlink` 友情链接、`html` 自定义 HTML。另外 article 插件会注册 3 种：`latest_articles` 最新文章、`hot_articles` 最热文章、`article_categories` 文章分类列表（插件停用则类型消失、相关模块自动停用）。站长在后台「模块管理」勾选类型创建模块，并取一个**唯一标识（ident）**。

> 后台的模块类型是**平铺卡片式、可勾选**：新建时能一次勾多个类型批量创建（标题取类型名、标识自动生成）；插件经 `module_types` 过滤器注册的类型也会一起平铺展示，并标注来源插件名。
>
> 程序安装即自带两个模块：`main_nav`（导航栏）与 `friend_links`（友情链接）。友链内容归核心 friendlinks 表，后台「模块管理」编辑 friendlink 模块时内嵌的「友链内容」区，和独立管理页 `/admin/friendlinks.php`，两处都能直接增删改。
核心**不会**把模块自动插到主题任何位置 —— 放哪儿由主题决定。主题模板里按需调用即可：

```php
<?php module('hot_sites'); ?>                  // 输出标识为 hot_sites 的模块（推荐写法）
<?php ModuleModel::render('hot_sites'); ?>     // 等价写法

// 需要逐个摆放时按标识调用；想一次性输出全部启用模块（按后台排序）：
<?php modules_all(); ?>
```

- 模块不存在或已禁用时**静默不输出**（不报错、不占位），所以可以放心写在模板里。
- 同一标识在同一页面重复调用会重复输出，请自行控制。
- 模块的 HTML 结构与样式默认由核心输出（`nav-module` 系列 class），主题可以在自己的 CSS 里覆盖；站长也可以在后台改「模块代码」把结构整个换掉（见下节）。

### 模块代码（模板）—— 站长可在后台改

每个模块都带一段**可编辑的 HTML 模板**，决定它长什么样。这段代码存在模块配置的 `config.template` 里；为空就表示「用该类型的默认模板」。后台「模块管理 → 编辑模块 → 模块内容」里有「HTML 代码 / 预览」两个视图。

模板语法（**不执行 PHP**，所以改错不会把站点搞成 500，后台能安全地实时预览）：

| 写法 | 作用 |
|------|------|
| `{$title}` | 输出变量（默认自动 HTML 转义） |
| `{loop $items as $v} … {/loop}` | 循环数据，内部用 `$v.字段`；`{$v_index}` 是序号（从 1 开始） |
| `{loop $v.sites as $s} … {/loop}` | 循环源支持**点号取子数组**，可多层嵌套（分类类模块用它输出分类下的站点） |
| `{if $items} … {else} … {/if}` | 判断（支持 `{if !$items}` 取反） |
| `{$v.extra.字段名}` | 取该类型数据源的原始字段 |
| 过滤器：`\|raw` / `\|url` / `\|int` / `\|date[:格式]` / `\|nl2br` | `raw` 原样输出 HTML（放图标），`url` 按属性转义（放 href） |

所有类型的数据都统一放在 `$items` 里，每个条目字段固定为：

| 字段 | 说明 |
|------|------|
| `name` | 名称 / 标题 |
| `url` | 链接（站内链接已带伪静态，可直接用） |
| `icon` | 图标 HTML（要用 `{$v.icon\|raw}` 输出） |
| `desc` | 描述 / 域名 |
| `count` | 数值（分类站点数、文章浏览量等） |
| `extra` | 该类型的原始数据行，可用 `{$v.extra.xxx}` 取任意数据库字段 |

例：把「最热收录」改成两列卡片，只要在后台把代码换成：

```html
{if $items}
<div class="nav-module">
  <div class="nav-module-body">
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
      {loop $items as $v}
      <a href="{$v.url|url}">{$v_index}. {$v.name}</a>
      {/loop}
    </div>
  </div>
</div>
{/if}
```

> 主题的 `modules.json` 里也可以用 `config.template` 预置一段自定义代码，作为该模块的初始样子。

### 让主题自带默认模块

主题目录放一个 `modules.json`（数组），站长**切换该主题时会自动导入**到数据库：

```json
[
  { "ident": "hot_sites",   "name": "最热收录", "type": "hot_sites",   "sort_order": 1, "status": 1, "config": { "limit": 10 } },
  { "ident": "site_notice", "name": "站内公告", "type": "html",        "config": { "html": "<p>欢迎来到本站</p>" } },
  { "ident": "main_nav",    "name": "",        "type": "nav",         "config": { "links": [ { "name": "首页", "url": "/" } ] } }
]
```

字段说明：

| 字段 | 必填 | 说明 |
|------|------|------|
| `ident` | 是 | 唯一标识，字母开头，仅小写字母/数字/下划线（2-50 位）。主题用 `module('ident')` 调用 |
| `type` | 否 | 模块类型（见上表），缺省或非法时按 `html` 处理 |
| `name` | 否 | 模块标题，留空用类型名称 |
| `sort_order` | 否 | 排序，越小越靠前，默认 0 |
| `status` | 否 | 1 启用（默认）/ 0 禁用 |
| `config` | 否 | 按类型不同：列表类 `{"limit":10}`；`nav` 用 `{"links":[{"name":"","url":""}]}`；`html` 用 `{"html":"..."}`；任何类型都可加 `"template": "<HTML 模板>"` 预设该模块的代码 |

导入规则（很重要）：

- **按 `ident` 去重**：数据库里已有同名标识就**跳过**，绝不覆盖站长改过的配置。所以主题升级时改 `modules.json` 不会破坏站长已有的模块。
- 想让新版本主题补一个新模块，只要用**新的 `ident`** 加进 `modules.json` 即可，站长切换主题时会被增量导入。
- 导入的模块会在后台标记「来自主题 xxx」；站长可以照常编辑/禁用/删除。
- 也可以在后台「模块管理」点「导入当前主题的模块」手动触发导入。
- 完整示例见 `templates/default/modules.json.example`（`.example` 后缀不会被扫描导入）。

## 钩子集成（插件兼容关键）

主题负责在正确位置调用 `Plugin::hook()`，插件注册的回调会在此输出内容。**以下钩子调用点必须保留，否则对应插件功能失效：**

| 钩子 | 文件/位置 | 参数 | 依赖它的插件 |
|------|-----------|------|--------------|
| `before_header` | header.php：`<!DOCTYPE html>` 之前 | 无 | —（暂无内置插件使用，保留调用点供第三方） |
| `after_header` | header.php：`<body>` 之后 | 无 | — |
| `search_bar_after` | index.php：搜索栏之后 | 无 | submit（提交站点按钮） |
| `site_list_before` / `site_list_after` | index.php：站点卡片网格前后 | 无 | ad |
| `sidebar_top` / `sidebar_bottom` | index.php：侧边栏分类列表前后 | 无 | ad、article、wormhole 等（多插件共享，调用一次即可） |
| `before_content` / `after_content` | site.php：详情内容前后 | `[$site]` | ad |
| `before_footer` | footer.php：`<footer>` 前 | 无 | article（自定义 CSS）、friendlink |
| `footer_nav` | footer.php：底部导航行末尾 | 无 | wormhole（虫洞入口，2026-09-20 起由插件注入，主题不要再写死） |
| `after_footer` | footer.php：`</body>` 前 | 无 | auto-link（自动收录 JS）、lightbox、auto-alt、friendlink |

调用方式：

```php
<?php Plugin::hook('sidebar_top'); ?>
<?php Plugin::hook('before_content', [$site ?? []]); ?>
```

> **特别注意**：友链自动收录（auto-link）的检测 JS、灯箱、图片 ALT 均由插件自己通过 `after_footer` 钩子注入，主题**不需要**再写任何硬编码代码，但必须保留 `Plugin::hook('after_footer')` 调用点（放在 `</body>` 之前）。业务事件钩子（site_submitted 等）由核心触发，主题不感知。

## 主题自带后台设置（配置项）

主题可以像插件一样自带一个后台设置页，让站点管理员在后台配置该主题的专属选项（自定义 CSS、统计代码、开关等）。**这是可选的**：主题目录下存在 `admin.php` 即自动生效，无需在 `theme.json` 中声明任何字段。

### 入口与访问规则

- 后台 → 主题管理 → **当前使用中的主题** 卡片右侧出现「设置」按钮（`Theme::hasSettingsPage()` 检测到 `templates/{主题名}/admin.php` 时显示）；
- 点击进入 `/admin/theme.php?name={主题名}`（分发器 `admin/theme.php`，与插件分发器 `admin/plugin.php` 同构），分发器加载该主题的 `admin.php` 并自动包裹后台页头尾（`adminHeader()` / `adminFooter()`）；
- 安全规则：必须已登录，且**只有"当前正在使用的主题"能进入设置页**（与插件"未启用不能进设置"一致），未切换会提示先切换。

### 配置项读写（`core/Theme.php`）

主题配置与插件配置共用 settings 存储层，key 前缀 `theme_{主题名}_`（例如当前主题为 default 时，`custom_css` 实际存储为 `theme_default_custom_css`）。配置按主题隔离、存在数据库里，**不随程序文件升级或主题文件覆盖而丢失**。

| 方法 | 说明 |
|------|------|
| `Theme::config($key, $default=null)` | 读取**当前主题**的配置值（自动加 `theme_{主题名}_` 前缀） |
| `Theme::setConfig(array $data)` | 批量保存当前主题配置（原始键 => 值，自动加前缀并转字符串） |
| `Theme::hasSettingsPage($name)` | 主题目录是否包含 `admin.php`（后台「设置」入口是否显示） |

### 编写 admin.php（完整示例见 `templates/default/admin.php`）

分发器已输出 `adminHeader()`/`adminFooter()`，`admin.php` 只需：

1. 开头加访问守卫，防止被直接访问执行：
   ```php
   if (!defined('APP_VERSION') || !class_exists('Database')) {
       die('Direct access denied');
   }
   ```
2. 在文件顶部处理 POST 保存：先 `Security::verifyCSRFToken($_POST['csrf_token'] ?? '')` 校验 CSRF，再用 `Theme::setConfig()` 保存，最后 `redirect()` 回本页（PRG 模式，避免刷新重复提交）；
3. 输出 `<div class="card">` 结构的内容（表单、说明等），复用后台既有 CSS 类（`form-group` / `form-input` / `btn` 等）；表单必须带 `name="csrf_token"` 隐藏字段（值取 `$_SESSION['csrf_token']`）；
4. 读取已存值用 `Theme::config()`，输出到表单时用 `Security::e()` 转义。

骨架示例：

```php
<?php
// templates/mytheme/admin.php（骨架；完整示例照抄 templates/default/admin.php）
if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Direct access denied');
}

// ========== POST 保存 ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        redirect('/admin/theme.php?name=' . urlencode(Theme::current()) . '&err=' . urlencode('CSRF验证失败'));
    }
    Theme::setConfig([
        'custom_css'  => Security::cleanString($_POST['custom_css'] ?? '', 50000),
        'footer_code' => Security::cleanString($_POST['footer_code'] ?? '', 50000),
    ]);
    redirect('/admin/theme.php?name=' . urlencode(Theme::current()) . '&ok=' . urlencode('主题设置已保存'));
}

$customCss  = (string)Theme::config('custom_css', '');
$footerCode = (string)Theme::config('footer_code', '');
?>
<div class="card">
    <div class="card-header"><span class="card-title">主题设置</span></div>
    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
        <div class="form-group">
            <label>自定义 CSS</label>
            <textarea name="custom_css" class="form-input" rows="8"><?= Security::eTextarea($customCss) ?></textarea>
            <div class="form-help">输出到前台 &lt;head&gt;</div>
        </div>
        <div class="form-group">
            <label>页脚统计代码</label>
            <textarea name="footer_code" class="form-input" rows="4"><?= Security::eTextarea($footerCode) ?></textarea>
        </div>
        <button type="submit" class="btn btn-primary">保存设置</button>
    </form>
</div>
```

### 在主题模板中消费配置

主题模板（header/footer 等）用 `Theme::config()` 读取并输出。以默认主题为例：

- `header.php`：在 `</head>` 前把 `custom_css` 包进 `<style>` 输出（先对内容做 `str_ireplace('</style', '<\/style', ...)` 转义，防止提前闭合样式块）；
- `footer.php`：在 `</body>` 前输出页脚代码（如统计代码，用 `Security::cleanHtml()` 过滤，允许 script 但剔除 on* 事件与危险协议）。

要点：配置存数据库，后台保存、前台立即生效；按主题隔离，切换主题互不影响；第三方主题作者复制 `templates/default/admin.php` 即可快速提供专属设置页。

> **代码类字段的转义约定**：`custom_css` / 页脚代码这类「站长填源码」的字段，
> 回显到 `<textarea>` 必须用 `Security::eTextarea()`（`double_encode=true`，整体转义一层），
> 这样文本框等同「HTML 源码编辑器」——库里存什么它就显示什么，反复保存不会变形，
> 也能一眼分清站长写的是"真标签"还是"想当文字显示的转义标签"。
> 若该字段允许 HTML（如页脚代码），保存端用 `Security::normalizeHtml()`
> （**只做白名单清洗，不解码**）、前台输出用 `Security::cleanHtml()`，
> 完整约定见 `data/docs/plugin-dev.md`「HTML 源码字段的读写约定」。

## 最佳实践

1. **优先复制 default 主题**再改样式，可保证页面齐全且不遗漏钩子与 JS 交互（搜索、分类切换、评分、反馈弹窗等）
2. 所有用户/数据库输出用 `Theme::e()` / `Theme::eAttr()` 转义，防 XSS
3. URL 一律 `Theme::url()`，资源一律 `Theme::asset()`，不要硬编码主题名与链接
4. header/footer 用 `Theme::partial('header')` / `Theme::partial('footer')` 引入（片段内可访问页面变量；`site.php` 直接 `include __DIR__.'/header.php'` 也可）
5. 未注入的变量用 `?? ` 兜底默认值（参照 default 主题 header.php）
6. SEO 变量 `$seoTitle` / `$seoDesc` / `$seoKeywords` 由 Route 注入，header 中记得输出 title/description/keywords

## 主题测试清单

开发完主题后，请逐项验证：

- [ ] 首页/分类页/详情页/搜索页/提交页正常渲染，无 PHP 报错
- [ ] 12 个前台钩子调用点一个不落（尤其 `footer_nav` 与 `after_footer`，见 [hooks.md](hooks.md)）
- [ ] dynamic、rewrite、index 三种模式下 URL 都正确（后台「伪静态设置」切换验证）
- [ ] 启用 wormhole 插件后页脚出现虫洞入口；停用后入口消失且页面无残留报错
- [ ] 移动端布局正常
- [ ] 启用 ad 插件后各广告位出现在对应钩子位置
- [ ] 启用 auto-link 插件后从外站点击友链进入，2 秒后 Network 面板出现 `auto-link` 请求
- [ ] 详情页图片可灯箱放大（lightbox 插件）、评分与反馈可用
- [ ] `theme.json` 与 screenshot.png 齐全，后台「主题管理」可切换
- [ ] （可选）主题自带 `admin.php`：切换为该主题后，「主题管理」当前主题卡片出现「设置」按钮，进入后可保存配置且前台立即生效

## 最小可工作示例

```php
<?php
// templates/mytheme/theme.json
{
  "name": "mytheme",
  "title": "极简主题",
  "version": "1.0",
  "author": "你",
  "description": "极简主题",
  "preview": ""
}
```

```php
<?php
// templates/mytheme/header.php
if (!isset($seoTitle))    $seoTitle    = $settings['site_name'] ?? '导航站';
if (!isset($seoDesc))     $seoDesc     = '';
if (!isset($seoKeywords)) $seoKeywords = '';
?>
<?php Plugin::hook('before_header'); ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= Theme::e($seoTitle) ?></title>
<?php if (!empty($seoDesc)): ?>
<meta name="description" content="<?= Theme::eAttr($seoDesc) ?>">
<?php endif; ?>
<link rel="stylesheet" href="<?= Theme::asset('css/style.css') ?>">
</head>
<body>
<?php Plugin::hook('after_header'); ?>
```

```php
<?php
// templates/mytheme/index.php
Theme::partial('header');
?>
<div class="container">
  <?php Plugin::hook('site_list_before'); ?>
  <?php foreach ($currentSites as $site): ?>
    <a href="<?= Theme::url('site', ['id' => (int)$site['id'], 'slug' => $site['category_slug'] ?? '']) ?>">
      <?= Theme::e($site['name']) ?> - <?= Theme::e($site['description'] ?? '') ?>
    </a>
  <?php endforeach; ?>
  <?php Plugin::hook('site_list_after'); ?>
</div>
<?php Theme::partial('footer'); ?>
```

```php
<?php
// templates/mytheme/footer.php
Plugin::hook('before_footer');
?>
<footer>
  <?= Theme::e($settings['site_name'] ?? '') ?>
  <?php Plugin::hook('footer_nav'); ?>
</footer>
<?php Plugin::hook('after_footer'); ?>
</body>
</html>
```
