# 多用户系统插件（multiuser · 用户基座 + 会员全家桶）v1.3.1

为「懒人导航」提供**前台多用户体系**，一个插件内同时包含：

- **用户基座**：注册 / 登录 / 登出、个人中心、账号设置（资料/密码）、提交站点自动归属、右上角账户入口、后台用户管理；
- **会员全家桶（模块化自带）**：会员积分、积分等级称号、会员等级与权限、虚拟币钱包、每日签到、关注/粉丝/好友、收藏、站点管理（编辑自己站点）+ 已有站点认领/站长认证、邮箱验证 / 手机绑定 / 实名认证、扩展资料（头像/性别/简介）；
- **三大内置服务（v1.3，后台选服务商填 key 即用）**：
  - **短信验证码**：腾讯云短信 / 阿里云短信（纯 PHP 实现签名，无需 SDK），手机绑定验证码真实下发；
  - **实名认证自动核验**：默认人工审核；可选阿里云市场「身份证二要素」接口（填 AppCode 即用），一致立即通过、不一致立即驳回、接口异常自动转人工兜底；
  - **支付充值**：支付宝官方（电脑+手机网站支付，RSA2）/ 易支付（彩虹协议，可走支付宝与微信通道），后台选渠道填 key，异步通知验签+金额核对+幂等自动入账（写 coin_log 流水）；
- **对外扩展契约**：`multiuser_user_meta` 扩展存储、生命周期钩子、前后台插槽、`MultiUser` 稳定门面与 `can()` 能力层——**文章、付费会员、第三方登录等后续功能做成独立插件对接即可**，无需改本插件、也无需改 core。

> 文章功能按规划留给独立「文章插件」：它只需用 `mu_center_tabs` 插槽在个人中心插一个「文章管理」按钮即可。
> 发站点复用核心前台「提交站点」，登录用户提交后自动归属；编辑自己站点由本插件「站点管理」承担。

> **设计底线（始终遵守）**
> 1. **不修改 `core/` 内任何文件**；
> 2. **不向网站根目录写任何文件**——插件是可整体拷贝 / 整体删除的独立个体，所有文件（含前台入口、模块、前台页面）都在 `plugins/multiuser/` 内。

---

## 一、架构：模块化单体（对用户一个插件，对内一堆模块）

```
┌──────────────────────────────────────────────────────────┐
│ 外部扩展插件：文章管理 / 付费会员 / 第三方登录 / 真实短信SMTP …   │ 各自独立、可装卸
├──────────────────────────────────────────────────────────┤
│ 扩展契约：生命周期钩子 · Tab/区块/页面插槽 · can能力层 · 门面     │ 只增不改
├──────────────────────────────────────────────────────────┤
│ 自带模块 modules/：points wallet checkin social favorite     │
│   site_manage verify profile_ext（后台可单独开关）           │
├──────────────────────────────────────────────────────────┤
│ 基座：users / user_meta / 会话 / 个人中心 / 后台 / MuModules   │
├──────────────────────────────────────────────────────────┤
│ core（零改动）                                              │
└──────────────────────────────────────────────────────────┘
```

- **对内模块化**：每个功能是 `modules/` 下一个文件，统一继承 `MuModule`、由 `MuModules` 管理器挂到基座插槽（菜单 / 页面 / POST / 后台），互不耦合；后台「功能设置」可单独开关任一模块。
- **对外仍是一个插件**：用户只需启用 multiuser，即得到整套会员体系。
- **模块间只通过管理器拿实例调用，不直接 SQL 对方表**（如签到送积分：`MuModules::get('points')->change(...)`）。
- **扩展插件与加载顺序无关**：核心按目录序加载、无依赖管理，所有对接点都用「运行时过滤器/钩子」收集。

完整扩展规范见 **[`docs/EXTEND.md`](docs/EXTEND.md)**，可运行范例见 **`examples/mu_demo_vip/`**。

---

## 二、自带功能模块一览

| 模块文件 | 功能 | 前台 action（mu_url） | 主要数据表 |
|---|---|---|---|
| `vip.php` | **会员等级体系**：等级表（普通/黄金/钻石/至尊…）、虚拟币购买与人民币直购升级、权限矩阵、认领计费、后台等级管理与用户授予 | `vip`、`vip_buy_coin/vip_buy_cny` | `multiuser_vip_tier`、multiuser_users.vip_tier_id、multiuser_pay_order.tier_id |
| `points.php` | 积分余额/流水、注册/每日登录送分（**等级不再由积分计算**） | `points` | multiuser_users.points、`multiuser_points_log` |
| `level.php` | **积分等级称号**：按积分算 Lv1-Lv9，每档一个称号（新手上路…殿堂宗师）+ 彩色徽章，**纯展示不参与权限** | —（不占菜单，只出徽章与后台 Tab） | `multiuser_level_title` |
| `wallet.php` | 虚拟币余额/流水、充值（接好支付渠道后自动变为真实充值） | `wallet`、`wallet_recharge` | multiuser_users.coin、`multiuser_coin_log` |
| `checkin.php` | 每日签到、连续天数、奖励联动积分（**一行紧凑区块显示在「概览」页，不占菜单/独立页面；无月历**） | `checkin_do`（页面 `checkin` 仅作兼容保留） | `multiuser_checkin` |
| `social.php` | 关注/粉丝、好友申请/同意/拒绝 | `social`(tab) 、`social_follow/unfollow/friend_add/friend_accept/friend_reject/friend_del` | `multiuser_follow`、`multiuser_friend` |
| `favorite.php` | 收藏站点（**不自动注入**，主题在需要的位置调用 `mu_favorite_button()`）、收藏列表、预留文章收藏 | `multiuser_favorite`、`favorite_toggle` | `multiuser_favorite` |
| `site_manage.php` | 编辑自己名下站点（**全宽两栏 + 一键获取标题/描述/标签**）；已有站点认领/站长认证（**填域名**匹配目录，file/meta/dns/manual 四种验证） | `site_manage`、`site_manage_edit/save/claim/apply/check` | `multiuser_site_claim`、sites.mu_user_id |
| `verify.php` | 邮箱验证、手机绑定（可走短信服务真实下发）、实名认证（人工或自动核验） | `verify`(tab)、`verify_send_code/bind_email/bind_phone/realname` | `multiuser_verify_code`、users 认证列 |
| `profile_ext.php` | 头像 URL / 性别 / 简介（嵌入账号设置页，不单独占菜单） | `profile_ext_save` | multiuser_users.avatar/gender/bio |
| `sms.php` | 短信服务（腾讯云/阿里云，纯 PHP 签名实现；后台配置卡；接管 mu_send_code 手机场景） | — | — |
| `realname.php` | 实名自动核验（阿里云市场二要素 AppCode；后台配置卡；异常转人工） | — | — |
| `pay.php` + `paysdk.php` | 支付服务（支付宝官方/易支付；订单、回调、自动入账；后台配置卡+订单列表） | — | `multiuser_pay_order` |

> 各模块页面统一由 `MuModules::resolve($action)` 解析（`action===key` 或 `key_子动作`），基座负责登录校验与统一外壳，模块只返回 HTML 片段 / 处理 POST。

### 模块间可复用 API（其它模块或扩展插件可调用）

```php
$points = MuModules::get('points');
$points->change($uid, +10, 'checkin', '签到奖励');      // 加积分（写流水、发 mu_points_changed；不再改等级）

// 会员等级（vip 模块）：身份判定与权限
MuVip::tiers();                        // 全部启用等级（sort_order 升序，小=低）
MuVip::tierOf($user);                  // 某用户当前身份（vip_tier_id 无效时回落最低等级）
MuVip::badgeHtml($tier);               // 带等级色的徽章 HTML
MuVip::capCheck($uid, 'site.submit');  // ['allow'=>bool,'reason'=>string,'tier'=>..,'required'=>..]
MuVip::claimApplyGate($user);          // 认领站点闸门：'' = 放行，其它 = 错误信息

// 积分等级称号（level 模块，纯展示、不参与权限）
MuLevel::levelOf(320);                 // → 4
MuLevel::titleOf(320);                 // → ['level'=>4,'title'=>'小有名气','color'=>'#3b82f6', ...]
MuLevel::badgeOfUser($user);           // → 可直接输出的彩色称号徽章 HTML（未开启/无数据=空串）
MuLevel::progress(320);                // → ['level','row','next','need','percent','is_max']

$wallet = MuModules::get('wallet');
$wallet->change($uid, -50, 'consume', '兑换商品');       // 扣币，余额不足返回 false

$fav = MuModules::get('favorite');
$fav->toggle($uid, 'article', $articleId, $title, $url); // 文章插件可直接复用收藏
$fav->isFavorite($uid, 'site', $siteId);
```

### 主题接入（模板里自己插，插件不自动注入）

**原则（2026-09-19 站长定死）：多用户插件不在前台主题页面自动注入任何内容**，
需要展示什么，主题开发者在模板里自己插一行。插件只提供"拿来即用"的函数，
全部要用 `function_exists` 包起来（插件停用/模块关闭时函数不存在，页面不能报错）：

```php
<?php /* 收藏按钮：放在站点详情页你想放的位置（默认主题放在「更新数据」和「分享」之间） */ ?>
<?php if (function_exists('mu_favorite_button')): ?>
    <?= mu_favorite_button($site) ?>                    <?php /* 自带一套朴素外观 */ ?>
    <?= mu_favorite_button($site, 'btn-refresh') ?>     <?php /* 套用主题已有按钮 class */ ?>
<?php endif; ?>

<?php /* 账户入口（头像/登录菜单）：后台「自动悬浮」开启时无需调用；关闭时主题自己放 */ ?>
<?php if (function_exists('mu_account_widget')) mu_account_widget(true, 'tr'); ?>
```

- `mu_favorite_button($target, $class = '')`：`$target` 为站点详情页的 `$site`
  （或文章 `['id'=>…, 'type'=>'article', 'title'=>…, 'url'=>…]`）。
  未登录显示「收藏」点击去登录并回跳本页；已登录显示 收藏/已收藏，
  点击 **AJAX 切换不刷新页面**（失败自动回退整页提交，结果一致）。
  传了 `$class` 时**外观完全交给主题**，插件只负责图标切换与请求，不会覆盖主题样式。
- 图标用的是**内联 SVG**，不依赖 tabler-icons 里的某个具体图标名
  （默认主题自带的 tabler-icons.css 里没有 `ti-star-filled`，用字体图标会缺图）。
- 默认主题已在 `templates/default/site.php` 的「更新数据」和「分享」之间接入。
- **「已收藏」的高亮样式由主题自己写**（插件只加 `is-faved` class，不写外观）。默认主题的做法：
  `templates/default/css/common.css` 里 `.btn-refresh.mu-fav-btn.is-faved { background:…; color:…; }`。
  若主题完全不管，按钮仍有「实心星图标 + 文案变已收藏」的行为反馈，只是底色不变。

---

## 三、目录结构（全部在 plugins/multiuser/ 内，根目录零新增）

```
plugins/multiuser/
├─ plugin.json      # 元数据 v1.8（13 张表）
├─ schema.php       # users 全列 + user_meta + 11 张模块表 + sites.mu_user_id + 默认配置（幂等）
├─ include.php      # MultiUserModel + MultiUser 门面 + 核心钩子；末尾加载 modules/_bootstrap 并启动模块
├─ frontend.php     # 前台控制器/页面（内置页 → 自带模块 → 外部扩展 三级分发）
├─ admin.php        # 后台设置（含模块开关）+ 用户管理 + 模块审核台（认领/实名）
├─ modules/
│   ├─ _bootstrap.php # MuModule 基类、MuModules 管理器、MuCode 验证码、MuHttp 通用 HTTP 客户端、模块统一挂插槽
│   ├─ points.php  level.php  wallet.php  checkin.php  social.php  vip.php
│   ├─ favorite.php  site_manage.php  verify.php  profile_ext.php
│   ├─ sms.php  realname.php  pay.php  paysdk.php # v1.3 三大服务：短信/实名核验/支付
├─ public/
│   ├─ index.php    # 自包含前台入口（引导核心 + 启用守卫 + 转发 frontend）
│   ├─ pay.php      # v1.3 支付入口：渠道异步通知 / 同步回跳 / 订单状态轮询
│   └─ .htaccess
├─ docs/EXTEND.md   # ★ 扩展开发约定（含模块体系说明）
├─ examples/mu_demo_vip/ # 对接范例（复制到 plugins/ 启用即看效果，默认不加载）
└─ README.md
```

### 数据表（schema.php 启用时自动、幂等创建；旧库升级自动补列）

| 表 | 职责 |
|---|---|
| `multiuser_users` | 用户主表：身份 + 高频聚合列（points/coin/vip_tier_id/avatar/gender/bio/邮箱手机验证/实名状态等；`level` 为历史遗留列已废弃） |
| `multiuser_user_meta` | 扩展键值表，供零散属性与外部插件，无需改 users |
| `multiuser_points_log` / `multiuser_coin_log` | 积分 / 虚拟币流水（变动值、变动后余额、类型、备注） |
| `multiuser_checkin` | 每日签到（用户+日期唯一、连续天数、奖励） |
| `multiuser_follow` / `multiuser_friend` | 单向关注 / 双向好友（规范化 uid_low/high + 申请状态） |
| `multiuser_favorite` | 收藏（用户+类型+目标唯一，快照标题/链接，预留文章类型） |
| `multiuser_site_claim` | 站点认领/站长认证申请与审核 |
| `multiuser_verify_code` | 邮箱/短信验证码（10 分钟有效、60 秒限频） |
| `multiuser_vip_tier` | 会员等级（名称、虚拟币价、人民币价、徽章色、权益、排序、启用） |
| `multiuser_level_title` | 积分等级称号（Lv1-Lv9：称号名、积分下限、徽章色、图标、是否显示）—— 纯展示 |
| `sites.mu_user_id` | 给核心 sites 表追加的归属列（0=无主），卸载自动移除 |

> 数据分层：高频聚合进 users 列；强结构/一对多/要筛选统计的数据独立建表；零散标记进 user_meta。

---

## 四、安装与使用

1. 把整个 `multiuser/` 文件夹放进 `plugins/`（根目录无需任何文件）；
2. 后台「插件管理」找到本插件点「启动」（自动建全部表、给旧 users/sites 幂等补列、写默认配置）；
3. 前台右上角自动出现「登录/注册」悬浮入口，登录后个人中心顶部出现各模块 Tab；
   - 伪静态入口（v1.4 起接入核心可扩展路由，三种 URL 模式自动适配，后台「伪静态设置」可自定义格式）：`/user/login/`、`/user/register/`、`/ucenter/`、`/ucenter/profile/`、`/ucenter/{模块}/`、用户主页 `/user/{用户ID}/`；
   - 原始入口永久有效：`/plugins/multiuser/public/index.php?action=login`（其余 action 见上表，URL 统一由 `mu_url()` 生成）；
4. 后台「多用户管理」`/admin/plugin.php?p=multiuser`（**v1.3.1 起为 Tab 切换卡布局**，URL `?tab=` 记忆当前页）：
   - 概览：用户统计 + **前台页面链接一览**（每页当前链接与原始入口并排展示，伪静态模式下可直接点开验证）+ 服务状态速览（邮箱/短信/实名/支付四项配置状态一目了然）；
     > 前台**个人中心概览页**的构成（v1.8.1 起）：个人信息卡（头像 / 昵称 / 徽章 / 信息列表 + 会员升级引导条）
     > → 站点维度统计卡（站点总数 / 已发布 / 待审核 / 未通过，社交模块开启时追加 关注 / 粉丝）
     > → **每日签到区块**（`checkin` 模块挂 `mu_center_overview` 插槽，不再占菜单；一行紧凑样式：
     > 图标 + 连续/累计/每日奖励小字 + 签到按钮，**不带月历**）→ 我提交的站点。
     > 个人信息列表内容：注册时间 / 最近登录 / 绑定邮箱 / 绑定手机 / 账号状态 / 会员积分 / 积分等级 /
     > **会员余额** / 会员身份。
     > 会员积分、虚拟币、收藏、签到**不再占统计卡**（按站长要求移除），会员积分与会员余额在个人信息列表里以文字显示。
   - 基础设置：注册/限流、站点归属、**各模块开关**、验证码通道（按注册登录/站点归属/模块开关分节）；
   - 用户管理：搜索 / 启禁用 / 重置密码 / 删除（删用户不删站点，只把站点置为无主）；**列表带「会员身份」与「会员积分 / 积分等级」列**（后者两行显示 `会员积分：320` / `积分等级：Lv4 小有名气`），行内可直接下拉改等级；
   - 会员积分 / 积分等级 / 会员等级 / 会员权限 / 虚拟币调整 / 认领审核 / 实名审核 / 短信服务 / 实名认证 / 支付设置 / 充值订单：每个设置独立一个 Tab；
   - 「基础设置 → 功能模块开关」的列表**由模块注册表驱动**（不再硬编码）：新增模块自动出现，
     被关掉的模块也仍在列表里、随时能开回来（关掉的模块进 `MuModules::declared()`，但不进 `all()`）。
   - 扩展插件：外部对接插件经 `mu_admin_sections` 输出的管理卡（无内容时自动隐藏）。

### 验证码通道说明（自动对接 notify 邮箱插件）
- 默认 `auto`：**邮箱验证码自动调用 `notify` 邮箱通知插件配置好的 SMTP 真实发出**（运行时检测，notify 启用且函数存在才用，互不耦合）；当 notify 未启用 / SMTP 未配好 / 发送失败时，自动回退为在页面临时显示验证码，保证流程不卡死。
- `dev` 测试模式：始终在页面回显验证码、不发邮件，用于本地自测。
- **手机短信（v1.3 内置）**：后台「短信服务」卡片选择腾讯云/阿里云并填 key（签名、模板），保存即真实下发；发送失败时错误原因直接透出页面，绝不回显验证码明文。外部仍可用 `mu_send_code` 过滤器更高优先级接管。
- 后台「功能设置 → 验证码发送通道」会实时提示是否检测到 notify 插件启用。

### 支付充值说明（v1.3）
- 后台「支付」卡片选择渠道并填 key：**支付宝官方**（AppId/应用私钥/支付宝公钥，支持正式与沙箱网关）/ **易支付**（网关/商户ID/密钥，可走支付宝与微信通道）。
- 充值入口在个人中心「我的钱包」：套餐 + 自定义金额 + 支付方式单选；汇率、套餐、金额上下限均可配。
- 支付宝跳转支付宝收银台（PC/手机自动选择产品）；易支付跳转对应网关（可走支付宝或微信通道，页面轮询到账自动跳转）。
- 回调地址统一为 `/plugins/multiuser/public/pay.php?c=notify&ch=渠道`，需公网可访问；**验签 + 金额核对 + 幂等入账**三重保障，金额不符自动关单并记日志。
- 老版本升级：`multiuser_pay_order` 表在首次使用/进后台时自动补建（幂等 CREATE IF NOT EXISTS），无需重新启用插件。

### 会员等级体系（vip 模块）

身份与积分解耦：**积分是活跃度，会员身份是付费/授予的等级**。

- **等级表 `multiuser_vip_tier`**：全新安装自动种入「普通用户 / 黄金会员 / 钻石会员 / 至尊会员」，站长在后台「会员等级」Tab 改名称、**虚拟币价**、**人民币价**、徽章色、权益说明、排序、启用；可自行新增等级。
- **两种货币都能买**：每个等级可同时填币价与人民币价——填了币价就显示「币购升级」（扣钱包余额），填了人民币价就显示「人民币购买」（走支付宝/易支付，支付成功回调自动授予身份）；两个价都填则两个按钮都在；都为 0 = 只能后台手动授予。**只能升不能降**。
- **权限矩阵**：后台「会员权限」Tab 为「提交站点 / 发表文章 / 认领站点」分别设置**最低身份**（不限制 = 所有登录用户）。提交站点走 API 闸门 `site_submit_allow`，文章投稿走 `article.submit`，认领走 `site.claim`，判定统一在 `mu_user_can`。
- **认领计费**：后台设「认领一次消耗多少虚拟币」，0 = 免费；发起认领时即扣币（审核不通过不退，防刷）。
- **后台授予**：用户管理列表行内下拉可直接把某用户设为任意等级（触发 `mu_vip_changed`）。
- 关闭 vip 模块 = 权限矩阵失效（不限制）+ 认领免费。

### 积分等级称号（level 模块）—— 纯展示的荣誉勋章

**注意分工：会员身份（vip）决定权限，积分等级（level）只决定"好看"。**

- 等级由**积分自动算出**：取「积分 ≥ 门槛」的最高档，站长改门槛立即生效，**不需要刷存量数据**
  （也不写 `users.level`，那一列是历史遗留、已废弃）。
- 每档配一个**称号**：默认 Lv1 新手上路 / Lv2 初来乍到 / Lv3 渐入佳境 / Lv4 小有名气 /
  Lv5 导航达人 / Lv6 圈内高手 / Lv7 人气之星 / Lv8 传奇站长 / Lv9 殿堂宗师；
  称号名、积分门槛、徽章色、图标（任意 tabler 图标 class）都在后台「积分等级」Tab 里改，可单档隐藏。
- **徽章挂在用户名旁边当装饰**，展示位：用户中心顶栏「头像 + 昵称」下拉、个人中心概览的个人信息卡、
  用户主页（公开页）、站点头部账户组件 `mu_account_widget()`；「我的积分」页还有等级进度条
  （距下一档称号还差多少分）；后台用户列表也多一列（`会员积分：320` + `积分等级：Lv4 小有名气`）。
- 徽章样式**全部内联**（`MuLevel::badgeHtml()`），所以它在用户中心、站点头部、后台表格三种
  不同 CSS 环境里都能正常显示，不依赖 `.mu-badge` 是否被定义。
- 对外可直接调用：`MuLevel::levelOf($points)` / `MuLevel::titleOf($points)` /
  `MuLevel::progress($points)` / `MuLevel::badgeOfUser($user)`（未开启时返回空串）。

### 性能与移动端（v1.8 起的约定，详见 docs/EXTEND.md 第 9 节）

- **请求内缓存**：`MuVip::tiers()/tierById()`、`MuLevel::rows()/allRows()` 都有静态缓存，
  同一页被调用 5~10 次也只查一次库（后台用户列表不再 N+1）；后台保存后有 `flushCache()`。
- **建表探测只做一次**：`ensureTable()` 成功后写配置标记（`tbl_ready_vip` / `tbl_ready_level`），
  后续请求零查询 —— 否则前台每个 PV 都要付 `information_schema` + `COUNT(*)` 两次查询
  （因为要显示身份/称号徽章）。
- **统计用聚合**：`MuLevel::userCounts()` 一次 `SUM(points >= ?)` 出各档人数，不把 users 捞进 PHP 循环。
- **H5**：按钮/下拉项点击热区 ≥40px；**≤640px 账户菜单变底部弹层**（遮罩 + 上滑动画 + 锁背景滚动，
  单手可及）；下拉限高可滚（导航再多也点得到）；移动端输入框 16px 防 iOS 自动放大；
  统计卡手机上两列；表格包 `.mu-table-scroll` 横向滚动；长文本 `overflow-wrap:anywhere`；顶栏吸顶 + 安全区适配。
- **图片**：列表图片一律 `loading="lazy" decoding="async"`（模块图标已生效，失败自动隐藏不留破图）；
  用户中心头像走 `mu_avatar_html()` —— 骨架占位 → 加载完淡入 → 失败回落首字母圆牌。
  （首页/列表的站点图标是 CSS 字母圆牌，不是图片，天然零加载。）
- **用户中心不加载主题 `common.css`**（省 58KB/页，也避免切主题后 404）：用户中心页面只认 `.mu-*` class，
  插件渲染整页时不要再依赖主题的 `.btn/.form-input`（后台不受影响）。

### 站点认领/站长认证（**按域名认领**）

- **编辑站点**（`site_manage_edit`）：全宽两栏（表单 + 编辑说明）。填好网址后可点
  **「自动获取标题 / 描述 / 标签」** —— 复用 submit 插件的 `/api/tdk.php`
  （名称/副标题仅在留空时填充，描述与标签直接覆盖；submit 插件未启用时不显示该按钮）。
- **标签字段的存储格式是 JSON 数组**（与前台提交、后台同源）：回显要 `parseTags()` 拆成逗号文本，
  保存要 `Security::cleanTags()` 清洗后 `json_encode` ——
  ⚠️ 早先这里直接 `cleanString` 存纯文本，`parseTags()` 解析不出来，等于**把已有标签存坏**。
  输入里的中文逗号 / 顿号 / 分号 / 空格都会自动当分隔符。

- 认领页只需要填**域名**（也可直接粘贴完整网址）：`normalizeDomain()` 是**两段式**，且**不依赖 mbstring**：
  ① 常规清洗：全角字符（含 `：．。／－` 与全角字母数字）→ 半角 → 去协议 / 路径 / 端口 / `www.`；
  ② 清洗后不合法、或**标签里中英混在一起**（域名和说明文字粘住了，如 `看我的站 site.x.com 谢谢`）时，
  就**从输入里把域名那段"抠"出来**（按非域名字符切段，取最长的含点段）。
  ⚠️ 这里有个必须遵守的坑：**带 `/u` 的 `preg_*` 遇到非法 UTF-8 字节会整体失败返回 `null`**，
  写成 `(string)preg_replace(...)` 会静默变成**空串**（`mb_convert_kana` 失败返回 `false` 同理）——
  表现就是「输入被吃掉、程序却拿着空串报格式错」。代码统一走 `pregSub()/pregSubCb()` 包装（失败返回原串），
  并有字节级兜底。域名不合法时，报错会回显**你填的内容 + 解析后的结果 + 自检信息**，hex 写日志。
  系统在站点目录里按域名匹配 `sites.url`（`siteByDomain()`）：先 `LIKE` 缩小候选，再比主机名，
  **完全同域**或**输入是收录域的父域**都算命中（输入 `ikunwl.com` 能命中收录的 `site.ikunwl.com`）；
  反例仍拦住 —— 输入 `example.com` **不会**命中收录的 `notexample.com`（后缀比较带 `.` 边界）。
  只有「本站已收录且尚无归属人」的站点才能认领，未收录/已归属会明确告知原因。
- 四种所有权验证：
  - 文件验证：在站点根目录放 `mu_verify_验证码.txt`；
  - Meta 验证：首页 head 加 `<meta name="mu-site-verify" content="验证码">`；
  - DNS 验证：域名加 TXT 记录；
  - 也可直接选「人工审核」。
  自动校验通过即绑定，否则进后台人工审核；通过后把 `sites.mu_user_id` 绑定给认领人（仅当站点仍无主）。
- 用户中心内**不再有页面内 Tab 条**：所有导航收口在顶栏右上角「头像 + 昵称」下拉里。
- 表单/入口的 action 名规则：**前缀必须等于所属模块的 `$key`**（`site_manage` 模块用 `site_manage_apply`）。
  写错前缀会让 `MuModules::resolve()` 解析不到模块、**POST 被静默丢弃**（2026-09-19 修过一次：
  认领表单写成 `site_claim_apply`，导致认领提交一直不落库且没有任何提示）。
  旧名用模块的 `postAliases()` 登记兼容；改完跑 `.workbuddy/tools/mu_action_check.py` 自检。

---

## 五、扩展点速览（详见 docs/EXTEND.md）

**生命周期**：拦截 filter `mu_before_register / mu_before_login / mu_user_can`；通知 hook `mu_after_register / mu_after_login / mu_login_failed / mu_after_logout / mu_profile_updated / mu_password_changed / mu_status_changed / mu_user_deleted`，以及模块新增 `mu_points_changed / mu_coin_changed / mu_checked_in / mu_realname_submitted / mu_vip_changed`。

**前台插槽**：`mu_center_tabs`（加 Tab / 导航项，支持 `icon` 与 `badge` 角标；**文章插件就在这里加「文章管理」**；该项会同时出现在顶栏右上角头像下拉里）、`mu_center_overview / mu_center_after_sites / mu_profile_sections`（插卡片）、`mu_render_page_{action}`（认领整页）、`mu_handle_post_{action}`（认领 POST）、`mu_account_menu`（右上角菜单追加项）、`mu_user_badges`（往用户名旁的徽章串里追加，如"已实名"）。

**后台插槽**：`mu_admin_user_table_head/row`（加列）、`mu_admin_user_row_actions`（行操作）、`mu_admin_sections`（管理卡，模块审核台即挂这里）、`mu_admin_action_{action}`（认领后台 POST）。

**跨插件闸门**：`site_submit_allow`（核心前台提交站点 API 的前置过滤器，vip 模块用它做“某等级以上才能提交站点”）。

**通道过滤器**：`mu_send_code`（最高优先接管验证码发送；邮箱默认已自动走 notify 插件 SMTP，短信可用此过滤器对接）、`mu_wallet_pay`（预留真实支付）。

**门面 API**：`MultiUser::id/current/isLoggedIn/get/findByUsername`、`meta/setMeta/allMeta/deleteMeta`、`can/canBool`、`url`、`version`、`emit/apply`。

---

## 六、后台可配置项（键前缀 plugin_multiuser_）

| 键 | 默认 | 说明 |
|---|---|---|
| enable_register / require_email | 1 / 0 | 开放注册 / 注册必填邮箱 |
| bind_submit / user_delete_site | 1 / 1 | 提交自动归属 / 允许删除自己站点 |
| register_limit / login_limit / fail_lock | 5 / 10 / 5 | IP 限流与失败锁定 |
| mod_points/wallet/checkin/social/favorite/site_manage/verify/profile_ext/sms/realname/pay/vip/level | 1 | 各自带模块开关（关 vip = 权限矩阵失效、认领免费；关 level = 不显示称号徽章） |
| points_register / points_login / points_checkin | 20 / 2 / 5 | 注册、每日登录、签到基础积分 |
| vip_cap_site_submit / vip_cap_article_submit / vip_cap_site_claim | 0 / 0 / 0 | 提交站点 / 发表文章 / 认领站点 的最低身份（vip_tier.id，0=不限制） |
| vip_claim_coin | 0 | 认领一次站点消耗虚拟币（0=免费） |
| code_channel | auto | 验证码通道：auto=邮箱走 notify 插件 SMTP、失败回退页面显示；dev=始终页面回显 |
| sms_provider | none | 短信服务商 none/tencent/aliyun（配 tencent_*/aliyun_sms_* 密钥） |
| realname_provider | manual | 实名核验 manual/aliyun_market（配 realname_appcode/api_url） |
| pay_provider | none | 支付渠道 none/alipay/epay（alipay 配应用私钥/支付宝公钥；epay 配网关地址/PID/密钥，可走支付宝与微信通道） |
| pay_rate / pay_packages / pay_min / pay_max / pay_custom / pay_demo | 10 / 10,50,100,500 / 1 / 1000 / 1 / 1 | 充值汇率、套餐、自定义金额区间与开关、演示充值开关 |

---

## 七、安全设计

bcrypt 密码（复用核心强度校验）、全站 CSRF、IP 限流 + 失败锁定（统一错误文案防枚举）、登录成功 regenerate 会话、前台用户与后台管理员会话/数据双隔离；**所有用户写操作都校验资源归属（mu_user_id）防水平越权**；认领绑定要求站点仍无主防抢占；编辑已发布站点回退待审核防“改挂”；证件号前台脱敏；登录回跳仅允许本站相对路径；SQL 全预处理、输出统一转义。

---

## 八、停用 / 卸载 / 兼容性

- **停用**：数据保留，前台与扩展功能整体 404，核心不受影响；单独关模块只隐藏对应菜单/页面，数据保留。
- **卸载**：自动 DROP users/user_meta 及 11 张模块表、移除 `sites.mu_user_id`、清配置；删用户前触发 `mu_user_deleted` 让外部扩展清理各自数据。
- **整体移除**：直接删 `plugins/multiuser/`，根目录与 core 无需清理。
- **契约兼容**：钩子签名与门面方法只增不改；v1.1 → v1.2 为纯增量（旧库自动补列补表）。扩展可用 `version_compare(MultiUser::version(),'1.2.0','>=')` 判断能力。
  - **v1.7**：`users.level` 正式废弃（改由 vip_tier 管身份、level_title 管展示）；用户中心页面内不再渲染一级 Tab 条（导航收口到顶栏下拉），插件整页里不要再自己拼导航。
  - **v1.8**：新增 `level` 模块（积分等级称号，纯展示）与 `multiuser_level_title` 表；新增静态门面 `MuLevel`。
  - **v1.9**：`Logger` 日志目录属主自愈（root 计划任务建目录后自动 chown 给 web 用户），
    升级脚本新增「日志权限」检测项；`sites.tags` 在用户中心编辑页按 JSON 数组正确读写。
- **PHP 版本要求：8.0+**（与核心一致）。
  ⚠️ 这里纠正过两次不准确的结论：
  1. 早前写「兼容 7.3」是错的 —— `core/Plugin.php`、`core/Logger.php`、`core/Theme.php`、`core/Rewrite.php`
     等核心文件用了**类型化属性**（7.4+ 语法）；
  2. 随后写「7.4+」也不够 —— `api/index.php` 用了 **`match()`**（8.0+ 语法），而 `match` 是**语法结构**，
     7.4 上整个文件直接解析失败（前台提交/开放 API 全挂）。
  所以：**可以**用类型化属性、`match()`、`??`、命名参数、`str_contains()` 等；
  唯一要守的是"改动必须过语法检查"——本地 `.workbuddy/tools/php_lint.py`，上线前服务器再 `php -l`。
