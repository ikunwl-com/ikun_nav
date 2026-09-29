# multiuser 用户基座 · 扩展开发约定（EXTEND）

本文件面向**对接 multiuser 的扩展插件开发者**（实名认证、付费会员、积分、风控、发帖认证等）。
multiuser 是「用户身份与能力基座」：它提供稳定的账号、会话、扩展存储与一套**钩子/插槽/能力层契约**，业务功能由你的扩展插件实现，**不需要修改 multiuser 本体，也不需要改 core**。

> **v1.2 起，基座在 `modules/` 内自带一套会员模块**（积分等级 / 虚拟币 / 签到 / 关注好友 / 收藏 / 站点管理与认领 / 邮箱手机实名 / 扩展资料）。它们与外部扩展插件走同一套插槽契约，后台可单独开关。你的插件既可以**复用**这些模块的能力（如用积分模块发分、用收藏模块收藏文章），也可以像 v1.1 那样完全独立对接，见第 5.6 节。

> 契约原则：本文件列出的钩子名、参数结构、门面方法**只增不删、签名保持向后兼容**。扩展只依赖这些公开契约，不要直接 SQL `users/user_meta` 表、不要直接读 `$_SESSION['mu_user_id']`。

---

## 0. 一个关键机制：为什么用「运行时过滤器」而不是「启动时注册」

核心按**插件目录顺序**加载，且没有依赖管理，不能保证 multiuser 比你的扩展先加载。因此：

- ❌ 不要在扩展 `include.php` 顶层立刻调用 `MultiUser::xxx()`（那时基座类可能还没加载）。
- ✅ 用 `Plugin::registerHook()` / `Plugin::addFilter()` 把逻辑挂到下面的钩子上。这些钩子只在**用户访问页面/提交请求的运行时**触发，那时所有插件都已加载完成，**与加载顺序无关**。
- 回调内部若要用到基座，第一行加自保：`if (!class_exists('MultiUser')) return $value;`。

核心两种触发方式的传参区别（重要）：

```php
// 动作型：Plugin::hook('xxx', [$payload]);  回调收到 $payload（无返回值，用于输出/通知）
Plugin::registerHook('xxx', function($payload){ /* ... */ });

// 过滤型：Plugin::filter('xxx', $default, [$ctx]); 回调收到 ($上一个值, $ctx)，必须返回值
Plugin::addFilter('xxx', function($value, $ctx){ $value['x']=1; return $value; });
// 返回 null 表示“不修改”，核心会保留上一个值；收集型/决策型过滤器务必 return $value。
```

---

## 1. 稳定门面 `MultiUser`（扩展只依赖它）

| 方法 | 说明 |
|---|---|
| `MultiUser::version()` | 基座版本号字符串，可用 `version_compare` 判断能力 |
| `MultiUser::isEnabled()` | 基座是否启用 |
| `MultiUser::id()` | 当前登录用户 ID（未登录 0） |
| `MultiUser::isLoggedIn()` | 当前是否登录 |
| `MultiUser::current($key=null)` | 当前用户整行；传字段名取单值，如 `current('nickname')`，未登录 null |
| `MultiUser::get($uid)` / `findByUsername($name)` | 按 ID / 用户名取用户 |
| `MultiUser::meta($uid,$key,$default=null)` | 读扩展属性 |
| `MultiUser::setMeta($uid,$key,$value)` | 写扩展属性（标量/数组均可，自动序列化） |
| `MultiUser::allMeta($uid)` / `deleteMeta($uid,$key=null)` | 读全部 / 删除 |
| `MultiUser::can($uid,$cap,$ctx=[])` | 能力决策，返回 `['allow'=>bool,'reason'=>string,...]` |
| `MultiUser::canBool($uid,$cap,$ctx=[])` | 能力决策布尔版 |
| `MultiUser::url($action,$params=[])` | 生成前台入口 URL |
| `MultiUser::emit($hook,$payload)` / `apply($filter,$default,$ctx)` | 统一触发钩子 |

---

## 2. 扩展存储 `multiuser_user_meta`（不要给 `multiuser_users` 表加列）

- 适合：某用户的**单值标记/属性**，如 `pay_vip_level`、`verify_realname`、`score_points`。
- key **必须带插件前缀**，避免撞名；value 支持标量和数组。
- 需要**跨用户筛选/统计、一对多、强结构**的数据（订单、积分流水、认证材料）请**自建表**并用 `user_id` 关联，不要塞 meta。

```php
$uid = MultiUser::id();
MultiUser::setMeta($uid, 'pay_vip_level', 3);
$level = MultiUser::meta($uid, 'pay_vip_level', 0);
```

---

## 3. 生命周期钩子（在关键流程埋点，可通知、可拦截）

### 3.1 动作型（通知，`Plugin::registerHook`，回调第一参为 payload）

| 钩子 | payload | 典型用途 |
|---|---|---|
| `mu_after_register` | `user_id,username,email,ip` | 注册送积分、初始化资料、发欢迎信 |
| `mu_after_login` | `user`(整行) | 登录奖励、记录设备、刷新会员状态 |
| `mu_login_failed` | `username,ip,reason` | 风控告警、验证码升级（reason 见下） |
| `mu_after_logout` | `user_id` | 清理在线状态 |
| `mu_profile_updated` | `user_id,data(nickname,email)` | 资料同步 |
| `mu_password_changed` | `user_id` | 踢下线、通知 |
| `mu_status_changed` | `user_id,status` | 联动封禁/解封 |
| `mu_user_deleted` | `user_id` | 用户被删时清理本插件数据 |
| `mu_points_changed` | `user_id,delta,balance,type`（v1.2 积分模块） | 积分变动后联动（如积分商城、等级权益） |
| `mu_coin_changed` | `user_id,delta,balance,type`（v1.2 钱包模块） | 虚拟币变动后联动 |
| `mu_checked_in` | `user_id,continuous,reward`（v1.2 签到模块） | 签到后发额外奖励/成就 |
| `mu_realname_submitted` | `user_id,name`（v1.2 认证模块） | 实名提交后通知/对接第三方核验 |

`mu_login_failed` 的 reason：`user_not_found / disabled / locked / bad_password / blocked_by_extension`。

### 3.2 拦截型（过滤器，`Plugin::addFilter`，把 `allow` 置 false 即阻断）

| 过滤器 | 默认值 | 上下文 `$ctx` | 用途 |
|---|---|---|---|
| `mu_before_register` | `['allow'=>true,'errors'=>[]]` | `input(username,email,nickname),ip,post` | 邀请码、验证码、注册审核、协议勾选 |
| `mu_before_login` | 同上 | `user(整行),ip` | 二次验证、异地/设备风控、临时冻结 |

```php
// 示例：注册必须填邀请码
Plugin::addFilter('mu_before_register', function($decision, $ctx){
    if (empty($ctx['post']['invite_code'])) {
        $decision['allow'] = false;
        $decision['errors'][] = '请填写邀请码';
    }
    return $decision;
});
```

---

## 4. 能力层 `can()` —— 对接「发布/编辑站点认证」的核心

判断“某用户能不能做某事”，规则可被多个扩展叠加（一票否决）。

```php
$d = MultiUser::can($uid, 'site.submit');          // ['allow'=>bool,'reason'=>string]
if (!MultiUser::canBool($uid, 'site.submit')) { /* 拦截提交 */ }
```

扩展参与决策（过滤器 `mu_user_can`，回调 `($decision,$ctx)`）：

```php
Plugin::addFilter('mu_user_can', function($decision, $ctx){
    if ($ctx['cap'] === 'site.submit' && MultiUser::meta($ctx['uid'],'verify_realname') !== 'passed') {
        return ['allow'=>false,'reason'=>'请先完成实名认证再提交站点'];
    }
    return $decision; // 不相关能力原样返回
});
```

建议的能力名（可自定义扩展）：`site.submit`（提交站点）、`site.edit`（编辑站点）、`comment`（评论）、`upload`（上传）、`message`（私信）。
在你自己的功能入口处调用 `MultiUser::can()` 即可把“认证/付费/风控”全部解耦。

> **两套等级不要混用**：
> · `multiuser_vip_tier`（`MuVip`）= **会员身份**，决定权限，能买、能被后台授予，`mu_user_can` 按它判定；
> · `multiuser_level_title`（`MuLevel`）= **积分等级称号**，由积分实时算出，**只用于显示徽章**，不参与任何 `can()` 判定。
> 扩展要「按活跃度给权限」时请自行读积分或用能力层，不要让 `MuLevel` 承担权限职责。

**自带 vip 模块的权限矩阵**就是这套机制的一个实现：它注册 `mu_user_can` 接管
`site.submit`（另经核心 `site_submit_allow` 过滤器在提交 API 里生效）、`article.submit`、`site.claim`
三个动作，按「最低身份」一票否决；判定可单独调用：

```php
if (class_exists('MuVip')) {
    $r = MuVip::capCheck($uid, 'site.claim');   // ['allow','reason','tier','required']
    if (!$r['allow']) echo $r['reason'];        // 「该操作需要「钻石会员」及以上身份，当前为「黄金会员」」
    MuVip::tierOf($user);                       // 当前身份
}
```

---

## 5. 前台个人中心插槽（用户中心加 Tab / 区块 / 整页）

入口统一是 `public/index.php?action=xxx`，由 `mu_url()`/`MultiUser::url()` 生成。

### 5.1 加一个 Tab：过滤器 `mu_center_tabs`
回调收到当前 tabs 数组与 `['user']`，追加 `['key','title','url']`（`icon` 可省略，缺省时按 key 取自带模块图标，再缺省为圆点）：
```php
Plugin::addFilter('mu_center_tabs', function($tabs, $ctx){
    $tabs[] = ['key'=>'vip','title'=>'我的会员','url'=>MultiUser::url('vip'),'icon'=>'ti ti-crown'];
    return $tabs;
});
```

> 顶栏右上角的「头像 + 昵称」下拉、个人中心 Tab 条、站点头部组件 `mu_account_widget()`
> 三处**共用同一份数据源**：基座函数 `mu_nav_items($user)`（概览/账号设置 + 各自带模块菜单 +
> `mu_center_tabs` 追加项，按 key 与 URL 去重后统一输出）。所以只要挂了 `mu_center_tabs`，
> 顶栏下拉里就会自动出现，无需再单独挂 `mu_account_menu`。
>
> **v1.7 起用户中心页面内不再渲染 Tab 条**（导航全部收口在上述顶栏下拉里），
> 对接插件渲染自己的整页时**不要**再自己拼一份导航；页面内只放内容。
> 插件页内若确实需要二级切换（如「关注 / 粉丝 / 好友」），可以用 `.mu-tabs` 做**页内子 Tab**，
> 但不要再复刻一级导航。

### 5.2 在概览/设置页插入卡片：动作钩子
- `mu_center_overview`（统计卡之后，echo 概览卡片；payload `['user']`）
- `mu_center_after_sites`（站点列表之后）
- `mu_profile_sections`（账号设置页底部，echo 设置卡）

**自带 `checkin`（每日签到）模块就是这么做的**：`menu()` 返回 `null`（不占菜单/独立页面），
`boot()` 里挂 `mu_center_overview` 把签到区块 echo 到概览页；签到按钮仍 POST 到自己的
`checkin_do`，处理完 `redirect(mu_url('center'))` 回到概览看结果 —— 需要「页面内嵌一块功能」
时照这个模式写（模块 page 与插槽区块可以共用同一个 `blockHtml($user)` 方法）。

### 5.3 认领一整个页面：过滤器 `mu_render_page_{action}`
当访问 `?action=vip` 这类**非基座内置页**时，基座会让扩展认领。返回
`['handled'=>true,'title'=>'我的会员','html'=>'片段HTML']`，基座负责套统一外壳：
```php
Plugin::addFilter('mu_render_page_vip', function($slot, $ctx){
    if (!$ctx['user']) { header('Location: '.MultiUser::url('login')); exit; } // 需要登录
    $slot['handled'] = true;
    $slot['title']    = '我的会员';
    $slot['html']     = '<div class="mu-card">会员内容……</div>';
    return $slot;
});
```

### 5.4 认领该页的 POST：过滤器 `mu_handle_post_{action}`
表单 post 到 `?action=save_vip`，扩展返回 `['handled'=>true]`（一般内部自行 redirect）。

### 5.5 右上角账户下拉加菜单项：过滤器 `mu_account_menu`
追加 `['html'=>'<a href="...">…</a>']` 或直接返回 HTML 字符串。

### 5.6 自带模块体系（v1.2）：认领优先级、复用模块、新增自带模块

**① 页面 / POST 的认领优先级（从高到低）**
1. 基座内置页（login/register/center/profile）；
2. **自带模块**：`MuModules::resolve($action)` 按 `key` / `key_子动作` 解析；
3. 外部扩展过滤器 `mu_render_page_{action}` / `mu_handle_post_{action}`。
因此外部插件自定义 action 只要不与自带模块 key 撞名即可；想覆盖某自带模块，在后台关掉它再用外部过滤器认领同名 action。

> ⚠️ **子动作的 action 名前缀必须与模块 `$key` 完全一致**（`site_manage` 模块 → `site_manage_apply`）。
> 前缀写错（历史上认领表单写成 `site_claim_apply`）会**解析不到模块**，POST 被静默丢弃 ——
> 表现是「填完点提交、跳回个人中心、没有成功也没有失败提示、后台也没记录」，最难查的一类 bug。
> 改过名就把旧名登记到模块的 `postAliases()`（`['site_claim_apply' => 'apply']`），老页面里缓存的表单仍可提交。
> 改完跑 `.workbuddy/tools/mu_action_check.py` 扫一遍全项目入口名。

**② 复用自带模块能力（推荐，不要去改它的表）**
```php
// 积分：发分/扣分（自动维护 multiuser_users.points、等级、multiuser_points_log，并发 mu_points_changed）
$points = class_exists('MuModules') ? MuModules::get('points') : null;
if ($points) $points->change($uid, 5, 'reward', '完成任务奖励');

// 虚拟币：$wallet->change($uid, -10, 'consume', '兑换');  余额不足返回 false
// 收藏：文章插件可直接收藏文章（favorite 表已预留 article 类型）
$fav = MuModules::get('favorite');
$fav->toggle($uid, 'article', $articleId, $articleTitle, $articleUrl);
```
模块可能被后台关闭，调用前先判空；模块 key：`points / wallet / checkin / social / favorite / site_manage / verify / profile_ext`。

**⑤ 验证码 / 发信对接（v1.2）**：`auto` 通道下，**邮箱验证码会自动调用 notify 邮箱插件的 `notify_send()` 走其配置的 SMTP**（运行时检测 `Plugin::isEnabled('notify') && function_exists('notify_send')`，未启用/发送失败则回退页面显示验证码）。要接**短信**或其它发信渠道，监听 `mu_send_code` 过滤器（优先级高于内置逻辑），ctx 为 `[['target','scene','code','channel']]`，发送成功返回 `['handled'=>true]` 即阻止回退：
```php
Plugin::addFilter('mu_send_code', function($result, $ctx){
    $c = $ctx[0];
    if ($c['scene'] === 'bind_phone' && 你的短信发送函数($c['target'], $c['code'])) {
        $result['handled'] = true;
    }
    return $result; // 不相关务必原样返回
});
```

**③ 文章插件的对接（本契约的第一个完整实现，v1.5 起）**

article 插件已按本契约原生对接（代码见 `plugins/article/include.php` 的「用户中心对接」段）：
`mu_center_tabs` 挂「发表文章 / 文章管理」两个 Tab，`mu_render_page_article_publish / article_manage / article_edit`
认领三个页面，`mu_handle_post_article_*` 认领对应 POST。要点：
- 表单 textarea 沿用 `id="article-content"` 并触发 `article_editor_before/after`，编辑器插件零改动自动生效；
- 投稿走能力决策 `article.submit`（默认登录即可），其他插件可用 `mu_user_can` 一票否决；
- 内容保存与后台同源（`Security::normalizeHtml` 白名单清洗），分类限定在站长勾选的范围内；
- 用户只能改/删**自己的待审核**稿件，已发布内容归站点，防止审核后内容被投稿人替换。

其他插件照此模式对接即可（下面是通用写法示例）：
```php
Plugin::addFilter('mu_center_tabs', function($tabs,$ctx){
    if (!class_exists('MultiUser')) return $tabs;
    $tabs[] = ['key'=>'your_key','title'=>'你的入口','url'=>MultiUser::url('your_action')];
    return $tabs;
});
Plugin::addFilter('mu_render_page_your_action', function($slot,$ctx){ /* 返回 handled/title/html */ return $slot; });
```

**④ 给 multiuser 增加一个「自带模块」（可选，愿意把功能收进本插件时）**
在 `modules/` 新建 `xxx.php`，继承 `MuModule`（实现 `$key/$title`、`render()`、`post()`，需要后台再实现 `adminRender()/adminPost()`，需要核心钩子在 `boot()` 注册），文件末尾 `MuModules::register(new XxxModule());`，再到 `modules/_bootstrap.php` 的 `$muModuleFiles` 数组里登记文件名即可。模块页面样式直接复用 `mu-card/mu-field/mu-btn/mu-table/mu-tabs/mu-stat/mu-grid/mu-badge/mu-empty/mu-row-between` 等既有 class。

模块可声明的显示名有三个，各管一处，互不干扰：

| 属性 | 用在哪 | 例子 |
| --- | --- | --- |
| `$title` | 前台用户中心菜单 / 页面标题 | `我的积分` |
| `$adminTitle` | 后台 Tab 标题 | `会员积分` |
| `$adminSwitch` | 后台「基础设置 → 功能模块开关」的复选框名 | `会员积分` |

- **后台开关列表由注册表驱动**（`MuModules::declared()`，含已停用的模块），不在页面里硬编码 ——
  新增模块自动出现在开关列表；被关掉的模块也仍在列表里，随时能开回来。
  注意区分：`MuModules::all()` = 仅启用（菜单/路由用），`declared()` = 全部声明（后台开关用）。
- `menu()` 返回 `null` 可以让模块不占前台菜单（只做徽章/后台设置之类的功能，如 `sms` / `level`）。

> 模块**页面内不要再自己拼一级导航**（v1.7 起导航收口在顶栏下拉）；`menu()` 返回 `null` 可以让模块不占菜单
> （只做徽章/后台 Tab 之类的功能，如自带的 `level` 模块）。

### 5.7 用户名旁边的徽章：过滤器 `mu_user_badges`（v1.8）

用户中心顶栏下拉、个人中心概览、用户主页三处显示的都是**同一份**徽章串：

```php
echo mu_user_badges($user);   // 会员身份（vip）+ 积分等级称号（level）+ 插件追加
```

扩展只要挂过滤器就能往用户名旁加自己的标记（如"已实名""官方认证""贡献者"）：

```php
Plugin::addFilter('mu_user_badges', function ($html, $ctx) {
    $u = $ctx['user'] ?? null;
    if (!$u || MultiUser::meta((int)$u['id'], 'realname_ok') !== '1') return $html;
    return $html . '<span style="display:inline-flex;align-items:center;gap:4px;padding:2px 9px;border-radius:999px;'
                 . 'font-size:12px;background:#10b9811f;color:#10b981;border:1px solid #10b98145"><i class="ti ti-shield-check"></i>已实名</span>';
});
```

**返回值按可信 HTML 处理**（与 `mu_account_menu` 一致），所以自己转义好用户数据。
徽章建议自带内联样式 —— 同一个徽章会出现在用户中心（有 `.mu-badge` 样式）、站点头部组件、
后台表格（没有 `.mu-badge`）三种环境里。

### 5.8 导航项带角标：`mu_center_tabs` 里的 `badge`（v1.8）

给 Tab / 下拉项加一个红色数字角标（未读消息、待处理数量等）：

```php
$tabs[] = ['key'=>'msg','title'=>'我的消息','url'=>MultiUser::url('msg'),'icon'=>'ti ti-mail','badge'=>'3'];
```

`badge` 为空则不显示。渲染统一走 `mu_nav_item_html($item, $active)`（你要自己画菜单时也可以调用它）。

---

## 6. 后台「多用户管理」插槽

| 钩子/过滤器 | 类型 | 用途 |
|---|---|---|
| `mu_admin_user_table_head` | hook | 用户列表表头追加 `<th>` |
| `mu_admin_user_table_row` | hook（payload `['user']`） | 每行追加与表头对应的 `<td>` |
| `mu_admin_user_row_actions` | hook（payload `['user']`） | 行内追加操作按钮（如“调积分”“看认证”） |
| `mu_admin_sections` | hook（payload `['kw']`） | 在设置与列表之间输出独立管理卡（如认证审核台） |
| `mu_admin_action_{action}` | filter（`['handled'=>false]`，ctx `post,kw,page`） | 认领后台 POST 动作 |

后台表单务必带 `<?= Security::csrfField() ?>`，POST 到 `/admin/plugin.php?p=multiuser`，用隐藏域 `action=你的动作名`。

---

## 7. 扩展插件最小骨架（自保模板）

```
plugins/your_ext/
├─ plugin.json     # name/title/version/main_file=include.php；需要建表再加 schema.php
└─ include.php
```

```php
<?php
// plugins/your_ext/include.php
if (!defined('APP_VERSION')) { die('Forbidden'); }

// 1) 用户中心加 Tab（运行时才触发，无加载顺序问题）
Plugin::addFilter('mu_center_tabs', function($tabs, $ctx){
    if (!class_exists('MultiUser')) return $tabs;           // 基座不在则自保
    $tabs[] = ['key'=>'your','title'=>'我的权益','url'=>MultiUser::url('your')];
    return $tabs;
});

// 2) 认领 ?action=your 页面
Plugin::addFilter('mu_render_page_your', function($slot, $ctx){
    if (!class_exists('MultiUser')) return $slot;
    if (!$ctx['user']) { header('Location: '.MultiUser::url('login')); exit; }
    $slot['handled']=true; $slot['title']='我的权益';
    $slot['html']='<div class="mu-card">……</div>';
    return $slot;
});

// 3) 参与能力决策
Plugin::addFilter('mu_user_can', function($decision,$ctx){ /* … */ return $decision; });

// 4) 注册后初始化本插件数据
Plugin::registerHook('mu_after_register', function($p){
    if (!class_exists('MultiUser')) return;
    MultiUser::setMeta($p['user_id'], 'your_ext_init', 1);
});
```

完整可运行范例见本插件 `examples/mu_demo_vip/`（复制到 `plugins/` 后改名启用即可）。

---

## 8. 卸载与兼容约定

- 扩展卸载：删除自建表 + 删除自己前缀的 user_meta（`MultiUser::deleteMeta` 按 key），不要动基座表。
- 基座删除用户时会触发 `mu_user_deleted`，扩展应监听并清理自己的数据。
- 需要较新基座能力时：`if (version_compare(MultiUser::version(),'1.2.0','>=')) { … }`。
- 所有输出经 `Security::e()/eAttr()` 转义，SQL 用预处理，表单带 CSRF。

---

## 9. 性能与移动端约定（改代码前请先读，v1.8 起）

### 性能

1. **不要在每次调用里查表**。`MuVip::tiers() / tierById()`、`MuLevel::rows() / allRows()` 都做了
   **请求内静态缓存**（同页被调用 5~10 次也只查一次）。新增的"表级配置"（等级、称号、套餐…）请照这个模式写，
   并提供一个 `flushCache()` 给后台保存后调用 —— 否则后台用户列表会退化成 **N+1 查询**。
2. **建表探测要留"已完成"标记**。`ensureTable()` 第一次成功后写一个配置标记
   （`MuVip::CFG_READY` / `MuLevel::CFG_READY`），后续请求零查询直接信任。
   前台每个页面都会去算称号/身份徽章，若每页都跑 `information_schema` + `COUNT(*)`，全站每个 PV 都要付两次查询。
   （已知代价：表被手工删除后徽章会静默消失，不会报错 —— 查询都包了 try/catch。）
3. **统计类需求用聚合查询，不要把行捞到 PHP 里数**。范例：`MuLevel::userCounts()` 用一次
   `SUM(points >= ?)` 拿到各档人数，而不是 `SELECT points FROM users` 再循环。
4. **只在需要的页面加查询**：模块没开启（`MuModules::get($key) === null`）就不要发那个统计查询。

### 移动端（H5）

1. **点击热区 ≥ 40px**：按钮用 `.mu-btn-sm`（已含 `min-height:40px`），下拉项 `min-height:40px`。
2. **下拉菜单必须限高可滚**：`.mu-tb-menu` 有 `max-height:calc(100vh - 110px)` + `overflow-y:auto`；
   同理站点头部组件的 `.mu-menu`。导航项越加越多时别把这行删了，否则手机上底部项点不到。
3. **≤640px 时账户菜单是「底部弹层」**：`.mu-tb-menu` / `.mu-menu` 变成 `position:fixed` 贴底、圆角上沿、
   带上滑动画，配一层半透明遮罩（`.mu-tb-mask` / `.mu-sheet-mask`）并临时锁 `body` 滚动
   （JS 按 `matchMedia('(max-width:640px)')` 判断，桌面端不受影响）。**别自己再写一套菜单外壳**，
   沿用这两个 class 就自动获得同样的手机体验。
4. **输入框移动端字号 ≥16px**：否则 iOS 聚焦时会自动放大整页（`@media(max-width:640px)` 里统一提到 16px）。
5. **统计卡在手机上排两列**（`.mu-grid` 在 ≤640px 强制 2 列）；表格一律包在 `.mu-table-scroll` 里横向滚动。
6. **长文本**（邮箱、昵称、简介）要 `overflow-wrap:anywhere`，否则窄屏会被撑破。
7. 新增页面请复用 `mu-card/mu-field/mu-btn/mu-stat/mu-grid/mu-table-scroll/mu-msg/mu-empty` 这套 class，
   不要在插件里另起一套配色 —— 主题改了主色时，用户中心能整体跟着走（主色来自 `--mu-primary`）。

### 图片与用户中心样式（v1.8.1 起）

1. **用户中心不再加载主题的 `common.css`**（省一个 58KB 的 CSS；也修掉了"切主题后用户中心 404"的问题）。
   所以在用户中心页面里，**只有 `.mu-*` 系列 class 是有效的** —— 插件渲染整页时不要再依赖
   主题的 `.btn/.form-input/.card` 等 class（后台页面不受影响，后台有自己的 admin CSS）。
   确实需要主题样式就自己 `<link>` 主题 CSS。
2. **头像**：用户中心内可直接用基座函数
   `mu_avatar_html($user, $cls, $loading)`（`$cls` 传 `'mu-tb-avatar'` / `'mu-avatar-lg'` 等尺寸类；
   `$loading` 传 `'eager'` 给首屏、`'lazy'` 给列表）。它会输出骨架占位 → 加载完淡入 →
   **加载失败自动回落成首字母圆牌**，不用自己判空 avatar。
3. **列表里的图片一律加 `loading="lazy" decoding="async"`**：模块图标就是这么输出的
   （`ModuleModel::iconHtml()`），并且失败时 `visibility:hidden`，不留破图。
   注意首页/列表里的站点图标其实是 **CSS 字母圆牌**（不是图片），所以那部分天然没有加载开销。
