# 懒人导航 - 项目长期记忆

## 运行环境

- **演示站**：`E:\phpStudy\WWW`，访问地址 http://127.0.0.1
  - 它是源码目录 `E:\AAA学习项目\懒人导航` 的**完整副本，不是软链接**，改完源码必须手动同步才会在演示站生效
  - 两者差异仅限运行时文件：`config/`、`config.php`、`install.lock`、`data/logs/`、`data/appcenter/`
- **PHP**：`E:\phpStudy\phpstudy_pro\Extensions\php\php8.0.2nts\php.exe`（`-l` 语法检查用）
- **本机工具坑**：
  - Bash 工具需先 `export PATH="/usr/bin:/bin:$PATH"`，否则 ls/grep/cp/rm 全部 command not found
  - PowerShell 工具当前取不到任何回显，别用它看结果

## 项目约定

- **后台分发器必须「先执行被分发文件，再渲染页头」**（2026-09-22 修）：`admin/plugin.php`、`admin/theme.php` 曾经先 `adminHeader()` 再 include 插件/主题的 admin.php，而后者全是「顶部处理 POST → redirect()」写法 → headers already sent、跳转失效、页面渲染一半。正确姿势：`ob_start(); require $file; $content = ob_get_clean(); adminHeader(); echo $content; adminFooter();`（缓冲期间 header() 仍可用）。排查手法：比对每个 admin 页 `adminHeader()` 与 POST 块的行号，只有分发器会 HEADER 在前
- **`redirect()` 有两层兜底**（core/helpers.php）：headers 未发送时逐层清缓冲（**带循环上限**，防不可清除层打转）再发 Location；真发不出去时用 JS + meta refresh 跳。所以它既不会白屏，也不会死循环
- **`install/upgrade_v2.php` 必须手动访问才会执行**（全项目无 require、无自动跳转）。里面的 `checkSubmitConfigMigration()`（plugin_submit_* → enable_submit / submit_*）、`checkLegacyKeyMigration()`（wormhole_* / autolink_* → plugin_xxx_*）、`checkCoreTables()` / `checkPluginTables()`（补表补字段）都是「访问即修复」。站长只换文件不跑它 → 库里还是旧键 → 核心读新键拿默认值 → 表现为**整片开关失效**。线上报「开关没生效」先问有没有跑过这一页
- **`api_update_meta` 是已知越权点（2026-09-22 发现，待修）**：`core/ApiRoutes.php` 里它只要求 CSRF，而 token 在任何页面 HTML 里都能拿到 → 任何访客可传 `site_id` + 自己的 `url`，让服务器抓 TDK 后改写任意站点的 name/subtitle/description/tags/权重。前台 `templates/default/site.php` 的「更新数据」按钮也没做管理员判断。修法：端点加 `admin_id` 鉴权 + 按钮加管理员判断（或加开关）
- **`plugins/article` 是命名规范的唯一例外**：它声明的表叫 `articles`（应为 `article_*`），违反「插件 key 作命名空间」约定，目前与核心表不冲突。要改走 `nav-table-rename` 技能（schema + plugin.json 的 tables + 代码 + upgrade 的 pluginTableRenames 四处同步）
- **查重 SQL 用不上索引**：`SiteModel::findDuplicateSite()` 用 SQL 函数剥 host 做比对，必然全表扫描。站点量几千无感，上万要考虑冗余「域名」列 + 索引。同理 `sites.url` 没建唯一索引是刻意的（会拒绝同域名不同栏目页，且与 submit_dedup 开关冲突）
- **提交查重在核心 `SiteModel::findDuplicateSite($url, $excludeId)`**（2026-09-22 补）：SQL 现场剥 host（`SUBSTRING_INDEX(url,'://',-1)` → 取首段 → 去端口 → `TRIM LEADING 'www.'`），www 互认、忽略协议/端口/末尾斜杠/大小写，只认 published + pending；`same_url` 区分「同址」与「同域名不同栏目」。三处接入：api_submit、api_open_submit（409）、admin/sites.php（拦截并提示）。开关 `submit_dedup`（默认 1），日志频道 `site_submit`
- **判断「配置项有没有接错线」的体检法**：① 提取所有 `setting('x'` 读到的键 → 检查 admin/ 里有没有写入入口（插件键要连 plugins/*/admin.php 一起查）；② 提取 settings.php 表单 `name="x"` → 检查 core/api/templates/plugins 里有没有人消费。两边都对得上才算干净
- **修改前先问 confirm**，只在用户确认后动手（用户明确要求）
- **核心 vs 插件的分界趋势**：黑名名单、伪静态设置、网站地图、友情链接、应用中心、提交收录都已由插件收归核心；反向地，虫洞字段已从核心交还插件（2026-09-20）
- **插件接核心的唯一正确姿势 = 自己注册钩子**：`rewrite_routes`（URL 格式）+ `route_dispatch`（自己认领渲染）。做到这两点，插件停用后路由自动消失、访问自动 404，核心里不需要关于它的任何一行代码。`plugins/multiuser` 是这个模式的样板；2026-09-20 起 `plugins/wormhole`、`plugins/article` 也已改成这种方式
- **判断「是不是硬编码」的硬标准**：排除注释后，在 `core/`、`admin/`、`templates/` 里 grep 插件名，搜不到才算干净
- **插件需要的能力就补成通用扩展点，不要在核心里写插件名**。已补：`sitemap_urls`、`footer_nav`、`module_type_hints`、schema.php 的 `indexes` 段、`Route::abort()`（public 404 出口）、`SitemapModel::absoluteUrl()`（改 public）、`Theme::renderPlugin()`（插件自带模板）
- **插件自带模板的约定**：作者放 `plugins/{插件}/templates/{模板}.php`，用 `Theme::renderPlugin('插件','模板',$vars)` 渲染；站长覆写放 `templates/{主题}/plugins/{插件}/{模板}.php`。查找顺序：当前主题 → default → 主题根目录同名（老约定兼容）→ 插件自带。**不要用 `Theme::render()`（它只认 templates/ 目录）**
- **示例/脚手架不能放 `plugins/`**：`Plugin::scan()` 只跳过 `.` 开头的目录，放进去会混进后台插件列表。放 `data/docs/examples/`，文档里指路
- **「随插件走」是双向的**：写进 `schema.php` 的 `columns` / `indexes`，启用时自动创建，**卸载时会被 DROP TABLE/DROP COLUMN 真删数据**。想要「卸载不删」就别声明在插件 schema 里
- **收插件归核心的标准套路**（见 `install/upgrade_v2.php`）：
  1. `$obsoletePlugins` 数组加条目 → 「废弃插件清理」自动删目录
  2. 新增 `checkXxxConfigMigration()` 把 `plugin_xxx_*` 迁为核心键 → **必须排在 `checkOrphanSettings()` 之前**，否则旧键会被当孤儿删掉
  3. 后台入口统一并到 `/admin/settings.php` 的某个 Tab
  4. `SettingsModel::$defaults` 和 `install/do_install.php` 都要补新键默认值
- **在线文档章节基线**（`data/docs/index.php`）：五=核心自带功能（5.1 速查/5.2 伪静态/5.3 提交收录/5.4 站点地图/5.5 友情链接/5.6 模块系统）、六=内置插件（10 个，含 vditor）、七=参考文档。**核心 vs 插件分界的判据是 `ls plugins/` + `admin/settings.php` 的 Tab + `admin/bootstrap.php` 侧边栏，不是文档里原来怎么写**。重构流程见 `nav-docs-structure` 技能
- **文档里写「后台 XX 菜单」前必须去 `admin/bootstrap.php` 数 `nav-item`**：后台侧边栏**没有**「友情链接」入口，`/admin/friendlinks.php` 只能从「模块管理 → 编辑 friendlink 模块」的内嵌区进去（模块列表页还有个「友链内容」按钮）（文档曾长期写错）
- **后台路由 `submit` 是核心固定 key**，在 `Rewrite::CORE_KEYS` 里，插件不可覆盖
- **插件自建表命名规范**：`{前缀}{插件key}[_{业务名}]`，如 `multiuser_users`。插件 key 由插件系统保证唯一，用它作命名空间天然不撞表；**不要用 `mu_` 一类简称**。代码一律走 `Database::table('xxx')`，不自己拼 `DB_PREFIX`。2026-09-20 已把 multiuser 的 13 张表由通用名统一为 `multiuser_*`
- **卸载时 DROP 哪些表 = `schema.php` 的 `tables` 键 ∪ `plugin.json` 的 `tables` 数组**。改表名时两处必须同步改
- **一张表只能由一个插件声明**：vditor 曾和 article 都声明 `article_attachments`，导致卸载 vditor 会把 article 的附件数据一起删掉（2026-09-20 已修：vditor 的 tables 置空）

## 已知易漏点

- 插件之间会互相引用：`Plugin::isEnabled('submit')` 这类调用散落在 multiuser 等其他插件里，收核心时必须全局搜一遍
- HTML 源码字段（站点底部/收录规则/广告位）保存端走 `Security::normalizeHtml()` **只清洗不解码**，文本框是「HTML 源码编辑器」语义，不要改成解码
- `deploy()` / `redirect()` 会 `exit`，脚本里要注意后续代码不执行
- **`install/upgrade_v2.php` 删字段是白名单模式**（第 1261-1275 行）：只删 `$abandonedFields[$table]` 里明确声明的，其他字段一律保留（注释明写包括第三方插件字段）。所以把字段从核心 schema 摘掉**不会丢已装站点的数据**——这条不确认千万别动数据库结构
- 后台插件页 `confirmUninstall()` 的 JS 参数有 4 个，漏传就静默失效（曾漏传 `isBuiltin` 导致内置插件警告不显示）
- `templates/default/error.php` 必须存在 —— `Route::abort()` / `Route::error()` 渲染的就是它；缺了会让所有核心 404 变成 500
- **`install/upgrade_v2.php` 是手动访问的，不是自动执行**。所以任何「代码已改、库还没迁」的改动，都必须同时在插件侧加自检兜底，否则站长更新后不点升级页就会崩。multiuser 的兜底是 `modules/_bootstrap.php` 的 `mu_migrate_legacy_tables()`
- **升级脚本里新增迁移段的调用顺序**：要改名的迁移必须排在 `checkPluginTables()` 之前 —— 后者会按新 schema 先建出新表，先建了改名逻辑就会判「新旧同时存在」而中止
- **改表名的迁移段必须先做「代码版本守卫」**：升级脚本和插件目录是分别上传的文件，只传了 `upgrade_v2.php` 而插件还是旧版时，改名会让旧代码找不到表、整站崩。判据：读 `plugins/{key}/plugin.json` 的 `tables` 看有没有 `{key}_` 开头的表名，没有就整段跳过并提示先更新插件
- **`install/upgrade_v2.php` 不会自动执行**，全项目没有任何 require / 自动跳转，只能手动访问。所以「代码已改、库还没迁」的改动必须有插件侧兜底，否则站长不点升级页就崩
- **应用中心靠 `plugin.json` 的 version 判断更新**：服务端 `appcenter-server/list.php` 自动扫描 `apps/plugins/{id}/` 读 plugin.json（无清单要维护）；客户端比对「服务端 version > 本地已装 version」才提示可更新。**改了插件代码就必须升版本号**，否则客户端永远拿不到新代码
- **通过应用中心更新「已启用」的插件不会触发 `ensureSchema()`**（`AppCenter::install()` 只在插件未启用时才调 `setEnabled`）→ 不会建新表。所以插件改了表结构，必须自己有运行时兜底，或让站长手动访问 `upgrade_v2.php`
- **CLI 伪造管理员会话**要填 4 个键：`admin_id`、`admin_username`、**`last_activity`**（缺了会被 `Security::isSessionExpired()` 判超时踢回登录页）、`csrf_token`
- **表级 COMMENT 只在 CREATE TABLE 那一刻写入**，而所有建表都带 `IF NOT EXISTS` → 已存在的表永远补不上备注（Navicat「备注」列空白就是这个）。老站漏备注要靠 `upgrade_v2.php` 的 `syncTableComments()` 补（幂等）。新增/改表时记得在 CREATE 末尾写 `COMMENT='...'`（**表级带等号，字段级不带**）
