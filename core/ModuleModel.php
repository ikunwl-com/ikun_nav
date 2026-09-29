<?php
/**
 * 模块系统 - 模块数据与渲染（核心自带功能）
 *
 * 定位：核心自带的「展示组件」能力。站长在后台「模块管理」里创建模块并取一个
 * 唯一标识（ident），主题在模板中按需调用即可显示：
 *
 *   <?php module('hot_sites'); ?>               // 推荐写法（助手函数）
 *   <?php ModuleModel::render('hot_sites'); ?>  // 等价写法
 *
 * 模块不会自动插入到主题任何位置 —— 放哪里由主题决定（这也让主题升级/换肤时
 * 不会和站长的配置打架）。主题若自带默认模块，只需在主题目录放 modules.json，
 * 站长切换主题时核心会自动把其中的模块导入到数据库（见 importFromTheme）。
 *
 * ========== 模块类型 ==========
 * 内置类型见 typeDefs()。插件也可以注册自己的模块类型（含数据与渲染逻辑）：
 *
 *   Plugin::addFilter('module_types', function ($types) {
 *       $types['daily_quote'] = [
 *           'label'  => '每日一言',
 *           'icon'   => 'ti-quote',
 *           'source' => 'myplugin',     // 归属插件名（后台据此分组标注）
 *           'limit'  => false,          // 是否显示「显示数量」输入框
 *           'template' => '...',        // 默认模块代码（站长可在后台改 + 实时预览）
 *           // 数据来源：返回模板里的 $items（每项 name/url/icon/desc/count/extra）
 *           'items' => function (array $cfg, int $limit) {
 *               return [['name' => '...', 'url' => '...', 'icon' => '', 'desc' => '', 'count' => 0, 'extra' => []]];
 *           },
 *           // 兜底渲染：模板缺失或渲染异常时才会用到
 *           'render' => function (array $module, array $cfg, string $title) {
 *               echo '<div class="nav-module">' . Security::e($cfg['text'] ?? '') . '</div>';
 *           },
 *           // 可选：自定义后台表单字段（输出 HTML）与配置收集
 *           'render_form' => function (array $cfg) { ... },
 *           'collect'     => function (array $post) { return ['text' => $post['text'] ?? '']; },
 *       ];
 *       return $types;
 *   });
 *
 * 注册后：后台「模块管理」的类型平铺区会自动出现该类型（按来源分组、标注插件），
 * 站长勾选即可；模块调用方式与内置类型完全一致。
 *
 * **类型的生命周期跟着插件走**：include.php 只在插件启用时加载，所以插件一停用，
 * 它注册的类型就消失（后台不再出现）。此时：
 *   · collectItems() 对未注册的类型直接返回空；renderBuiltin() 直接不输出 ——
 *     哪怕站长给该模块存过自定义模板，前台也不会漏出内容；
 *   · Plugin::setEnabled() 会调 disableByPlugin() 把用到这些类型的模块自动停用
 *     （只停用、不删除，保留站长改过的标题与配置）。
 *
 * 现有范例：article 插件的「最新文章 / 最热文章」（plugins/article/include.php）。
 *
 * ========== 数据表 {prefix}modules ==========
 *   ident  唯一标识（主题调用用），仅允许 a-z0-9_
 *   source 来源主题名（主题导入的模块会记录，站长手动创建为空）
 *   config 配置（JSON），按类型不同含义不同
 */
class ModuleModel
{
    /** 标识规则：字母开头，仅含小写字母/数字/下划线，2-50 位 */
    public const IDENT_PATTERN = '/^[a-z][a-z0-9_]{1,49}$/';

    /** 分类类模块「每个分类挂多少条内容」的默认值（站长未配置时用） */
    private const DEFAULT_PER_CATEGORY = 6;

    /** 分类类模块每个分类下最多挂多少条内容（后台可选项上限） */
    private const MAX_PER_CATEGORY = 20;

    // ========== 模块类型注册表 ==========

    /**
     * 内置模块类型定义
     *
     * 字段说明：
     *   label  后台显示名
     *   icon   Tabler 图标类名
     *   limit  是否需要「显示数量」配置（true 时后台显示输入框，config.limit）
     *   source 归属（'' = 核心；插件注册时填插件名）
     *   desc   一句话说明（后台卡片提示）
     */
    public static function builtinTypes(): array
    {
        return [
            // —— 结构与导航 ——
            'nav' => [
                'label' => '导航栏', 'icon' => 'ti-menu-2', 'limit' => false,
                'source' => '', 'desc' => '横排自定义链接导航',
            ],
            // 站点（导航）分类列表。
            // 注意与「文章分类列表」区分：那是另一个类型，归 article 插件所有
            // （article_categories），数据源是文章分类，别和这里混在一起。
            'category_list' => [
                'label' => '导航分类列表', 'icon' => 'ti-list', 'limit' => true,
                'source' => '', 'desc' => '站点分类分组，每个分类下展示其最新收录站点（推荐优先、最新兜底）',
                // 分类范围 + 每个分类展示的内容条数（条数 0 = 只作入口，不挂内容）
                'render_form' => function (array $cfg, array $module = []) {
                    self::renderCategoryPick($cfg);
                    self::renderCategoryPerField($cfg);
                },
                'collect' => function (array $post) {
                    return self::collectCategoryConfig($post, true);
                },
            ],

            // —— 站点榜单 ——
            'latest_sites' => [
                'label' => '最新收录', 'icon' => 'ti-sparkles', 'limit' => true,
                'source' => '', 'desc' => '最近收录的站点',
            ],
            'hot_sites' => [
                'label' => '最热收录', 'icon' => 'ti-flame', 'limit' => true,
                'source' => '', 'desc' => '按浏览量排序的站点',
            ],
            'most_clicks_in' => [
                'label' => '最多点入', 'icon' => 'ti-login-2', 'limit' => true,
                'source' => '', 'desc' => '累计点入（详情页浏览量）最多的站点',
            ],
            'latest_clicks_in' => [
                'label' => '最新点入', 'icon' => 'ti-clock-play', 'limit' => true,
                'source' => '', 'desc' => '最近有点入记录的站点',
            ],
            'most_clicks_out' => [
                'label' => '最多点出', 'icon' => 'ti-external-link', 'limit' => true,
                'source' => '', 'desc' => '累计点出（访问按钮点击）最多的站点',
            ],
            'latest_clicks_out' => [
                'label' => '最新点出', 'icon' => 'ti-clock-up', 'limit' => true,
                'source' => '', 'desc' => '最近有点出记录的站点',
            ],
            'featured' => [
                'label' => '站长推荐', 'icon' => 'ti-star', 'limit' => true,
                'source' => '', 'desc' => '后台「推荐管理」中的推荐站点',
            ],

            // —— 内容 ——
            // 「最新文章 / 最热文章」不在这里：它们归 article 插件（见该插件的 include.php）。
            // 插件停用时 include.php 不加载，这两个类型就不会注册 → 后台类型区自然不出现，
            // 前台也用不到（拿到未注册的类型一律不取数、不渲染）。
            'friendlink' => [
                'label' => '友情链接', 'icon' => 'ti-link', 'limit' => true,
                'source' => '', 'desc' => '模块内直接增删改友链，无需另开页面',
            ],
            'html' => [
                'label' => '自定义 HTML', 'icon' => 'ti-code', 'limit' => false,
                'source' => '', 'desc' => '公告、广告位、统计代码等',
            ],
        ];
    }

    /**
     * 全部可用模块类型（内置 + 插件注册）
     * 插件通过 module_types 过滤器追加自己的类型（见类头注释示例）。
     */
    public static function typeDefs(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }

        $defs = self::builtinTypes();

        // 默认模板（模块代码）：站长可在后台直接改，改坏了可一键恢复默认
        foreach (self::builtinTemplates() as $tplType => $tpl) {
            if (isset($defs[$tplType])) {
                $defs[$tplType]['template'] = $tpl;
            }
        }

        if (class_exists('Plugin')) {
            $filtered = Plugin::filter('module_types', $defs);
            if (is_array($filtered) && !empty($filtered)) {
                $defs = $filtered;
            }
        }

        // 规整：补齐缺省字段，丢弃非法项，避免插件注册不规范把后台搞崩
        $clean = [];
        foreach ($defs as $key => $def) {
            if (!is_string($key) || $key === '' || !is_array($def)) {
                continue;
            }
            $clean[$key] = [
                'label'  => (string)($def['label'] ?? $key),
                'icon'   => (string)($def['icon'] ?? 'ti-puzzle'),
                'limit'  => (bool)($def['limit'] ?? false),
                'source' => (string)($def['source'] ?? ''),
                'desc'   => (string)($def['desc'] ?? ''),
                'template'    => (string)($def['template'] ?? ''),
                'render' => is_callable($def['render'] ?? null) ? $def['render'] : null,
                'render_form' => is_callable($def['render_form'] ?? null) ? $def['render_form'] : null,
                'collect'     => is_callable($def['collect'] ?? null) ? $def['collect'] : null,
                // 数据来源：插件类型自己提供条目数组（见 collectItems）。
                // 有它才能用「模板 + $items」那套（后台可编辑代码 / 可预览）。
                'items'       => is_callable($def['items'] ?? null) ? $def['items'] : null,
            ];
        }

        $cache = $clean;
        return $cache;
    }

    /** 类型定义（单个），不存在返回 null */
    public static function typeDef(string $type): ?array
    {
        $defs = self::typeDefs();
        return $defs[$type] ?? null;
    }

    /** 类型 => 显示名（兼容旧调用） */
    public static function types(): array
    {
        $out = [];
        foreach (self::typeDefs() as $k => $d) {
            $out[$k] = $d['label'];
        }
        return $out;
    }

    /** 需要「显示数量」配置的类型 */
    public static function typesWithLimit(): array
    {
        $out = [];
        foreach (self::typeDefs() as $k => $d) {
            if (!empty($d['limit'])) {
                $out[] = $k;
            }
        }
        return $out;
    }

    // ========== 分类类模块的后台表单 ==========

    /**
     * 分类范围选择（勾选要显示的分类）
     *
     * 一个都不勾 = 显示全部分类；只勾几个 = 只显示这几个，且按后台分类排序输出。
     * 这样站长既能「只放某几个分类」，也能不加限制，不需要额外开关。
     */
    public static function renderCategoryPick(array $cfg): void
    {
        self::printCategoryFormStyle();

        $cats = [];
        try {
            $cats = (new CategoryModel())->getSidebarCategories();
        } catch (Throwable $e) {
            $cats = [];
        }
        if (!is_array($cats)) {
            $cats = [];
        }

        $picked = $cfg['category_ids'] ?? [];
        if (!is_array($picked)) {
            $picked = [];
        }
        $picked = array_map('intval', $picked);

        echo '<div class="form-group">';
        echo '<label>显示哪些分类</label>';

        if (empty($cats)) {
            echo '<div class="form-help">还没有可显示的分类（分类需在「分类管理」里开启显示）。</div>';
            echo '</div>';
            return;
        }

        echo '<div class="cat-pick">';
        foreach ($cats as $c) {
            if (!is_array($c)) {
                continue;
            }
            $id = (int)($c['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $chk = in_array($id, $picked, true) ? ' checked' : '';
            echo '<label class="cat-pick-item">'
               . '<input type="checkbox" name="category_ids[]" value="' . $id . '"' . $chk . '>'
               . '<span class="cat-pick-name">' . Security::e((string)($c['name'] ?? '')) . '</span>'
               . '<em class="cat-pick-count">' . (int)($c['site_count'] ?? 0) . '</em>'
               . '</label>';
        }
        echo '</div>';
        echo '<div class="form-help">一个都不勾选 = 显示全部分类；勾选后只显示勾中的那些（顺序仍按后台分类排序）。</div>';
        echo '</div>';
    }

    /**
     * 「每个分类下挂多少条内容」选择
     * 0 = 不挂内容，只当分类入口用。
     *
     * @param int    $default 站长还没配置过时的默认值
     * @param string $hint    额外说明（按类型给不同提示）
     */
    public static function renderCategoryPerField(array $cfg, int $default = self::DEFAULT_PER_CATEGORY, string $hint = ''): void
    {
        self::printCategoryFormStyle();

        $per = array_key_exists('per_category', $cfg) ? (int)$cfg['per_category'] : $default;
        $options = [
            0  => '不展示内容（只当分类入口）',
            3  => '每类 3 条',
            6  => '每类 6 条',
            9  => '每类 9 条',
            12 => '每类 12 条',
        ];
        if (!isset($options[$per])) {
            $per = self::DEFAULT_PER_CATEGORY; // 存的是历史/非法值时回落到默认选项
        }

        echo '<div class="form-group">';
        echo '<label for="per_category">每个分类下展示的内容</label>';
        echo '<select class="form-select" name="per_category" id="per_category">';
        foreach ($options as $val => $text) {
            echo '<option value="' . (int)$val . '"' . ((int)$val === $per ? ' selected' : '') . '>'
               . Security::e($text) . '</option>';
        }
        echo '</select>';
        echo '<div class="form-help">内容取自该分类下的收录站点，排序规则为「推荐优先 → 最新兜底」，与该分类页一致。'
           . ($hint !== '' ? '<br>' . Security::e($hint) : '')
           . '</div>';
        echo '</div>';
    }

    /**
     * 收集分类类模块的表单配置
     * @param bool $withPer 是否收集「每个分类展示条数」（目前只有导航分类列表用到）
     */
    public static function collectCategoryConfig(array $post, bool $withPer = true): array
    {
        $raw = $post['category_ids'] ?? [];
        if (!is_array($raw)) {
            $raw = [$raw];
        }
        $ids = [];
        foreach ($raw as $id) {
            $id = (int)$id;
            if ($id > 0 && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        $cfg = ['category_ids' => $ids]; // 空数组 = 全部分类

        if ($withPer) {
            $per = (int)($post['per_category'] ?? self::DEFAULT_PER_CATEGORY);
            if ($per < 0) {
                $per = 0;
            }
            if ($per > self::MAX_PER_CATEGORY) {
                $per = self::MAX_PER_CATEGORY;
            }
            $cfg['per_category'] = $per;
        }

        return $cfg;
    }

    /**
     * 分类类模块后台表单样式（整个请求只输出一次）
     *
     * 设为 public 是为了让插件也能用同一套勾选框样式 —— 例如 article 插件的
     * 「文章分类列表」要和核心「导航分类列表」长得一模一样。
     */
    public static function printCategoryFormStyle(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        echo '<style>'
           . '.cat-pick{display:flex;flex-wrap:wrap;gap:8px;margin:2px 0 6px;}'
           . '.cat-pick-item{display:inline-flex;align-items:center;gap:6px;padding:6px 10px;'
           . 'border:1px solid #e9ecef;border-radius:8px;background:#fafbfc;font-size:13px;'
           . 'color:#343a40;cursor:pointer;line-height:1.2;}'
           . '.cat-pick-item:hover{border-color:#c7d2fe;background:#f5f7ff;}'
           . '.cat-pick-item input{margin:0;cursor:pointer;}'
           . '.cat-pick-name{max-width:150px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}'
           . '.cat-pick-count{font-style:normal;font-size:11px;color:#adb5bd;background:#f1f3f5;'
           . 'border-radius:8px;padding:0 6px;line-height:16px;}'
           . '</style>';
    }

    /**
     * 各内置类型的默认「模块代码」（HTML 模板）
     *
     * 这份代码只是**默认值**：站长在后台「模块管理 → 模块内容」里可以随便改，
     * 前台就按改后的样子输出；改坏了点「恢复默认模板」即可还原。
     *
     * 模板语法见 core/Template.php 头注释。可用变量见 typeVariables()。
     * 所有类型的数据都统一放在 $items 里，每个条目的字段：
     *   name  名称       url   链接（站内已带伪静态）
     *   icon  图标 HTML（要用 |raw 输出）   desc  描述/域名
     *   count 数值（分类站点数、文章浏览量等）
     *   extra 原始数据（想用数据库里的其它字段时用 {$v.extra.字段名}）
     *
     * 导航分类列表（category_list）的条目还多一个 sites 数组 —— 该分类下的收录站点
     * （推荐优先、最新兜底），模板里用嵌套循环输出：
     *   {loop $v.sites as $s} ... {$s.name} / {$s.url|url} / {$s.desc} ... {/loop}
     * 文章分类列表（article_categories，归 article 插件）的形状与之对称，只是
     * 内层叫 articles —— 模板里用 {loop $v.articles as $s}。
     *
     * 插件注册模块类型时也可以自带 'template' => '...' 作为默认模板。
     */
    public static function builtinTemplates(): array
    {
        $siteList = '{if $items}
<div class="nav-module">
  {if $title}<div class="nav-module-title">{$title}</div>{/if}
  <div class="nav-module-body">
    <div class="nav-module-sites">
      {loop $items as $v}<a class="nav-module-site" href="{$v.url|url}"><span class="nav-module-site-name">{$v.name}</span><span class="nav-module-site-url">{$v.desc}</span></a>
      {/loop}
    </div>
  </div>
</div>
{/if}';

        // 注：「最新文章 / 最热文章」的默认模板不在这里 —— 那两个类型归 article 插件，
        // 默认模板由插件在自己的 module_types 定义里给（defaultTemplate() 会回落到它）。
        return [
            'nav' => '{if $items}
<nav class="nav-module nav-module-nav">
  {if $title}<span class="nav-module-nav-title">{$title}</span>{/if}
  <div class="nav-module-nav-links">
    {loop $items as $v}<a href="{$v.url|url}">{$v.name}</a>
    {/loop}
  </div>
</nav>
{/if}',

            'category_list' => '{if $items}
<div class="nav-module">
  {if $title}<div class="nav-module-title">{$title}</div>{/if}
  <div class="nav-module-body">
    <div class="nav-module-catgroups">
      {loop $items as $v}<div class="nav-module-catgroup">
        <a class="nav-module-cat-list" href="{$v.url|url}">{$v.icon|raw}<span>{$v.name}</span>{if $v.count}<em class="nav-module-count">{$v.count}</em>{/if}</a>
        {if $v.sites}<div class="nav-module-cat-sites">{loop $v.sites as $s}<a class="nav-module-cat-site" href="{$s.url|url}">{$s.name}</a>{/loop}</div>{/if}
      </div>
      {/loop}
    </div>
  </div>
</div>
{/if}',

            'friendlink' => '{if $items}
<div class="nav-module">
  {if $title}<div class="nav-module-title">{$title}</div>{/if}
  <div class="nav-module-body">
    <div class="nav-module-links">
      {loop $items as $v}<a href="{$v.url|url}" target="_blank" rel="nofollow noopener"{if $v.extra.css_class} class="nav-module-link {$v.extra.css_class|url}"{/if}>{$v.icon|raw}{$v.name}</a>
      {/loop}
    </div>
  </div>
</div>
{/if}',

            'latest_sites'      => $siteList,
            'hot_sites'         => $siteList,
            'most_clicks_in'    => $siteList,
            'latest_clicks_in'  => $siteList,
            'most_clicks_out'   => $siteList,
            'latest_clicks_out' => $siteList,
            'featured'          => $siteList,

            'html' => '{if $html}<div class="nav-module nav-module-html">{$html|raw}</div>{/if}',
        ];
    }

    /** 某个类型的默认模板（不存在返回空串） */
    public static function defaultTemplate(string $type): string
    {
        $tpls = self::builtinTemplates();
        if (isset($tpls[$type])) {
            return $tpls[$type];
        }
        $def = self::typeDef($type);
        return $def ? (string)($def['template'] ?? '') : '';
    }

    /**
     * 某个类型模板里可用的变量清单（后台「可用变量」提示，点一下插进代码框）
     * @return array [['code' => '{$v.name}', 'tip' => '名称'], ...]
     */
    public static function typeVariables(string $type): array
    {
        $common = [
            ['code' => '{$title}', 'tip' => '模块标题'],
            ['code' => '{$items}', 'tip' => '数据列表'],
            ['code' => '{$total}', 'tip' => '条目数量'],
            ['code' => '{$ident}', 'tip' => '模块标识'],
        ];
        if ($type === 'html') {
            $common[] = ['code' => '{$html}', 'tip' => 'HTML 内容（配 |raw）'];
            return $common;
        }

        $extra = [
            ['code' => '{$v_index}', 'tip' => '循环序号（从 1 开始）'],
            ['code' => '{$v.name}', 'tip' => '名称'],
            ['code' => '{$v.url|url}', 'tip' => '链接（放 href 里）'],
            ['code' => '{$v.icon|raw}', 'tip' => '图标 HTML'],
            ['code' => '{$v.desc}', 'tip' => '描述 / 域名'],
            ['code' => '{$v.count}', 'tip' => '数值'],
        ];

        // 各类型额外暴露的原始字段提示
        $hints = [
            'nav'               => [['code' => '{$v.extra.url}', 'tip' => '原始链接']],
            'friendlink'        => [
                ['code' => '{$v.extra.css_class}', 'tip' => '自定义 CSS 类'],
                ['code' => '{$v.extra.icon}', 'tip' => '图标原始值'],
            ],
            'category_list'     => [
                ['code' => '{$v.extra.slug}', 'tip' => '分类别名'],
                ['code' => '{$v.extra.site_count}', 'tip' => '站点数'],
                ['code' => '{loop $v.sites as $s}{$s.name}{/loop}', 'tip' => '该分类下的站点（嵌套循环）'],
                ['code' => '{$s.name}', 'tip' => '┬ 嵌套里的站点名'],
                ['code' => '{$s.url|url}', 'tip' => '└ 嵌套里的站点链接'],
            ],
            // 注：插件注册的类型（如文章插件的「最新文章 / 最热文章 / 文章分类列表」）的模板变量
            // 提示不写在这里了 —— 2026-09-20 起改由插件自己经 module_type_hints 过滤器追加。
            // 插件停用时既不注册类型也不注册提示，两边一致。
        ];
        // 通用扩展点：插件经 Plugin::addFilter('module_type_hints', ...) 追加自己类型的变量提示
        $hints = Plugin::filter('module_type_hints', $hints);
        if (isset($hints[$type])) {
            $extra = array_merge($extra, $hints[$type]);
        } else {
            $extra[] = ['code' => '{$v.extra.views}', 'tip' => '浏览量'];
            $extra[] = ['code' => '{$v.extra.clicks_in}', 'tip' => '点入次数'];
            $extra[] = ['code' => '{$v.extra.clicks_out}', 'tip' => '点出次数'];
            $extra[] = ['code' => '{$v.extra.subtitle}', 'tip' => '副标题'];
        }

        return array_merge($common, $extra);
    }

    /** 类型名 → 显示名 */
    public static function typeLabel(string $type): string
    {
        $defs = self::typeDefs();
        return $defs[$type]['label'] ?? $type;
    }

    /**
     * 类型来源标签：核心 / 插件名（插件会转成插件标题）
     */
    public static function typeSourceLabel(string $type): string
    {
        $def = self::typeDef($type);
        if (!$def || $def['source'] === '') {
            return '核心';
        }
        $source = $def['source'];
        if (class_exists('Plugin')) {
            $info = Plugin::getInfo($source);
            if (is_array($info) && !empty($info['title'])) {
                return (string)$info['title'];
            }
        }
        return $source;
    }

    /**
     * 按来源分组后的类型定义（后台平铺选择用）
     * @return array [['source' => '', 'label' => '核心模块', 'types' => [key => def]], ...]
     */
    public static function typeGroups(): array
    {
        $groups = [];
        foreach (self::typeDefs() as $key => $def) {
            $groups[$def['source']][$key] = $def;
        }
        // 核心排最前，插件按名称排序
        uksort($groups, function ($a, $b) {
            if ($a === $b) return 0;
            if ($a === '') return -1;
            if ($b === '') return 1;
            return strcmp($a, $b);
        });

        $out = [];
        foreach ($groups as $source => $types) {
            $out[] = [
                'source' => $source,
                'label'  => $source === '' ? '核心模块' : self::typeSourceLabel(array_key_first($types)),
                'types'  => $types,
            ];
        }
        return $out;
    }

    // ========== 标识（ident）处理 ==========

    /** 标识是否合法 */
    public static function isValidIdent(string $ident): bool
    {
        return (bool)preg_match(self::IDENT_PATTERN, $ident);
    }

    /** 根据名称/类型自动推荐一个可用标识 */
    public static function suggestIdent(string $name, string $type = 'html'): string
    {
        $base = strtolower(trim($name));
        // 非 ASCII（如中文）无法转写时，退回类型名
        if (!preg_match('/[a-z0-9]/i', $base)) {
            $base = $type;
        }
        // 只保留 a-z0-9，其余（空格、短横、中文、标点）转下划线
        $base = preg_replace('/[^a-z0-9]+/i', '_', $base) ?? '';
        $base = trim($base, '_');
        if ($base === '' || !preg_match('/^[a-z]/', $base)) {
            $base = 'm_' . $base;
        }
        $base = substr($base, 0, 40);
        if (!self::isValidIdent($base)) {
            $base = 'module_' . substr(md5($name . microtime()), 0, 6);
        }

        // 冲突则追加序号
        $ident = $base;
        $i = 2;
        while (self::identExists($ident)) {
            $ident = substr($base, 0, 44) . '_' . $i;
            $i++;
        }
        return $ident;
    }

    /** 标识是否已被占用（$exceptId 用于编辑时排除自身） */
    public static function identExists(string $ident, int $exceptId = 0): bool
    {
        $tbl = Database::table('modules');
        try {
            $row = Database::queryOne(
                "SELECT id FROM {$tbl} WHERE ident = ?" . ($exceptId > 0 ? " AND id <> ?" : "") . " LIMIT 1",
                $exceptId > 0 ? [$ident, $exceptId] : [$ident]
            );
            return !empty($row);
        } catch (Throwable $e) {
            return false;
        }
    }

    // ========== 数据访问 ==========

    private function table(): string
    {
        return Database::table('modules');
    }

    /** 全部模块（后台列表用），按排序、ID 排列 */
    public function getAll(): array
    {
        $tbl = $this->table();
        try {
            return Database::query("SELECT * FROM {$tbl} ORDER BY sort_order ASC, id ASC");
        } catch (Throwable $e) {
            return [];
        }
    }

    /** 全部启用模块（前台用） */
    public static function getActive(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $tbl = Database::table('modules');
        try {
            $rows = Database::query("SELECT * FROM {$tbl} WHERE status = 1 ORDER BY sort_order ASC, id ASC");
        } catch (Throwable $e) {
            $rows = [];
        }
        $cache = $rows;
        return $cache;
    }

    /** 单个模块（按主键） */
    public function getById(int $id): ?array
    {
        $tbl = $this->table();
        try {
            return Database::queryOne("SELECT * FROM {$tbl} WHERE id = ?", [$id]);
        } catch (Throwable $e) {
            return null;
        }
    }

    /** 单个模块（按标识） */
    public static function getByIdent(string $ident): ?array
    {
        if ($ident === '') {
            return null;
        }
        $tbl = Database::table('modules');
        try {
            return Database::queryOne("SELECT * FROM {$tbl} WHERE ident = ? LIMIT 1", [$ident]);
        } catch (Throwable $e) {
            return null;
        }
    }

    /** 新增模块，返回新 ID */
    public function create(array $data): int
    {
        $tbl = $this->table();
        return Database::insert(
            "INSERT INTO {$tbl} (ident, name, type, config, sort_order, status, source, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())",
            [
                (string)($data['ident'] ?? ''),
                (string)($data['name'] ?? ''),
                (string)($data['type'] ?? 'html'),
                (string)($data['config'] ?? '{}'),
                (int)($data['sort_order'] ?? 0),
                (int)($data['status'] ?? 1),
                (string)($data['source'] ?? ''),
            ]
        );
    }

    /** 更新模块 */
    public function update(int $id, array $data): bool
    {
        $tbl = $this->table();
        return Database::execute(
            "UPDATE {$tbl} SET ident = ?, name = ?, type = ?, config = ?, sort_order = ?, status = ?, source = ?
             WHERE id = ?",
            [
                (string)($data['ident'] ?? ''),
                (string)($data['name'] ?? ''),
                (string)($data['type'] ?? 'html'),
                (string)($data['config'] ?? '{}'),
                (int)($data['sort_order'] ?? 0),
                (int)($data['status'] ?? 1),
                (string)($data['source'] ?? ''),
                $id,
            ]
        ) >= 0;
    }

    /** 删除模块 */
    public function delete(int $id): bool
    {
        $tbl = $this->table();
        return Database::execute("DELETE FROM {$tbl} WHERE id = ?", [$id]) > 0;
    }

    /** 设置启用状态 */
    public function setStatus(int $id, int $status): bool
    {
        $tbl = $this->table();
        return Database::execute(
            "UPDATE {$tbl} SET status = ?, updated_at = NOW() WHERE id = ?",
            [$status === 1 ? 1 : 0, $id]
        ) >= 0;
    }

    /** 解析模块配置 JSON */
    public static function config(array $module): array
    {
        $raw = $module['config'] ?? '';
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        $cfg = json_decode($raw, true);
        return is_array($cfg) ? $cfg : [];
    }

    // ========== 插件停用时的善后 ==========

    /**
     * 把「某个插件提供的模块类型」对应的模块全部停用
     *
     * 插件停用后它的类型就注册不出来了，模块会变成「类型不可用」的幽灵状态
     * （列表里还在、前台渲染不出来）。这里在插件停用的当下把它们自动停用。
     *
     * 只停用、不删除 —— 保留记录和站长改过的标题/配置，重新启用插件后
     * 站长在列表里手动打开即可恢复。
     *
     * 注意：必须在插件「启用状态被写回 settings 之前」调用（见 Plugin::setEnabled）。
     * 因为本请求的 Plugin::init() 是在插件还启用的时候跑的，module_types 过滤器
     * 此时仍在，才能问出该插件贡献了哪些类型。
     *
     * @param string $source 插件名（类型定义里的 source）
     * @return int 被停用的模块数
     */
    public static function disableByPlugin(string $source): int
    {
        $source = trim($source);
        if ($source === '') {
            return 0;
        }

        try {
            // 找出归属该插件的模块类型
            $types = [];
            foreach (self::typeDefs() as $key => $def) {
                if ((string)($def['source'] ?? '') === $source) {
                    $types[] = $key;
                }
            }
            if (empty($types)) {
                return 0;
            }

            $tbl = Database::table('modules');
            $holders = implode(',', array_fill(0, count($types), '?'));
            $affected = (int)Database::execute(
                "UPDATE {$tbl} SET status = 0, updated_at = NOW()
                 WHERE status = 1 AND type IN ({$holders})",
                $types
            );

            if ($affected > 0 && class_exists('Logger')) {
                Logger::log('plugin_info', "插件停用，自动停用其模块 {$affected} 个 source={$source} types=" . implode(',', $types));
            }
            return $affected;
        } catch (Throwable $e) {
            if (class_exists('Logger')) {
                Logger::log('plugin_error', "停用插件时自动停用模块失败 source={$source} - " . $e->getMessage());
            }
            return 0;
        }
    }

    // ========== 默认模块 / 主题模块导入 ==========

    /**
     * 安装时默认创建的模块（程序安装后即存在，主题调用即可显示）
     * @return array [ [ident, name, type, sort_order, status, config], ... ]
     */
    public static function defaultModules(): array
    {
        return [
            [
                'ident' => 'main_nav',
                'name'  => '导航栏',
                'type'  => 'nav',
                'sort_order' => 1,
                'status' => 1,
                'config' => ['links' => [
                    ['name' => '首页', 'url' => '/'],
                    ['name' => '提交网站', 'url' => '/submit/'],
                ]],
            ],
            [
                'ident' => 'friend_links',
                'name'  => '友情链接',
                'type'  => 'friendlink',
                'sort_order' => 2,
                'status' => 1,
                'config' => ['limit' => 50],
            ],
        ];
    }

    /**
     * 补齐默认模块（幂等：按 ident 判断，已存在则跳过）
     * 安装脚本与升级脚本都调用它，保证老站也能拿到默认模块。
     * @return int 实际新增数量
     */
    public function ensureDefaultModules(): int
    {
        $added = 0;
        foreach (self::defaultModules() as $mod) {
            $ident = (string)$mod['ident'];
            if (self::identExists($ident)) {
                continue;
            }
            try {
                $this->create([
                    'ident'      => $ident,
                    'name'       => (string)$mod['name'],
                    'type'       => (string)$mod['type'],
                    'config'     => json_encode($mod['config'] ?? [], JSON_UNESCAPED_UNICODE) ?: '{}',
                    'sort_order' => (int)($mod['sort_order'] ?? 0),
                    'status'     => (int)($mod['status'] ?? 1),
                    'source'     => '',
                ]);
                $added++;
            } catch (Throwable $e) {
                // 表不存在等原因：静默跳过，不影响安装/升级流程
            }
        }
        return $added;
    }

    /** 主题模块声明文件路径：templates/{主题}/modules.json */
    public static function themeModulesFile(string $theme): string
    {
        return __DIR__ . '/../templates/' . $theme . '/modules.json';
    }

    /**
     * 从主题导入模块（切换主题时自动调用，也可在模块管理页手动触发）
     *
     * 读取 templates/{主题}/modules.json，逐条按 ident 导入：
     *   - ident 已存在 → 跳过（不覆盖站长已改过的配置）
     *   - ident 不存在 → 新建，source 记录主题名
     *
     * 文件格式（JSON 数组）：
     * [
     *   {"ident":"hot_sites","name":"最热收录","type":"hot_sites",
     *    "sort_order":1,"status":1,"config":{"limit":10}}
     * ]
     *
     * @return array{imported:int, skipped:int, total:int, errors:array}
     */
    public static function importFromTheme(string $theme): array
    {
        $result = ['imported' => 0, 'skipped' => 0, 'total' => 0, 'errors' => []];

        $file = self::themeModulesFile($theme);
        if (!is_file($file)) {
            return $result;
        }

        $raw = @file_get_contents($file);
        if ($raw === false || trim($raw) === '') {
            $result['errors'][] = 'modules.json 读取失败或为空';
            return $result;
        }
        // 兼容 BOM
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        $list = json_decode($raw, true);
        if (!is_array($list)) {
            $result['errors'][] = 'modules.json 不是合法的 JSON';
            return $result;
        }

        $types = self::typeDefs();
        $self  = new self();

        foreach ($list as $item) {
            if (!is_array($item)) {
                continue;
            }
            $ident = strtolower(trim((string)($item['ident'] ?? '')));
            if ($ident === '' || !self::isValidIdent($ident)) {
                $result['errors'][] = '跳过无效标识：' . (string)($item['ident'] ?? '(空)');
                continue;
            }
            $result['total']++;

            if (self::identExists($ident)) {
                $result['skipped']++;
                continue;
            }

            $type = (string)($item['type'] ?? 'html');
            if (!array_key_exists($type, $types)) {
                $type = 'html';
            }
            $name = trim((string)($item['name'] ?? ''));
            if ($name === '') {
                $name = self::typeLabel($type);
            }
            $config = $item['config'] ?? [];
            if (!is_array($config)) {
                $config = [];
            }

            try {
                $self->create([
                    'ident'      => $ident,
                    'name'       => $name,
                    'type'       => $type,
                    'config'     => json_encode($config, JSON_UNESCAPED_UNICODE) ?: '{}',
                    'sort_order' => (int)($item['sort_order'] ?? 0),
                    'status'     => (int)($item['status'] ?? 1) === 1 ? 1 : 0,
                    'source'     => $theme,
                ]);
                $result['imported']++;
            } catch (Throwable $e) {
                $result['errors'][] = "导入 {$ident} 失败：" . $e->getMessage();
            }
        }

        return $result;
    }

    // ========== 渲染 ==========

    /** 是否已输出过模块样式（只输出一次） */
    private static bool $stylePrinted = false;

    /** 收集插件追加样式期间的防递归标记 */
    private static bool $styleCollecting = false;

    /**
     * 按标识渲染单个模块（主题调用入口）
     * 模块不存在或未启用时静默不输出。
     */
    public static function render(string $ident): void
    {
        $module = self::getByIdent($ident);
        if (!$module || (int)($module['status'] ?? 0) !== 1) {
            return;
        }
        self::renderModule($module);
    }

    /** 渲染全部启用模块（按排序，主要用于调试/通用列表页） */
    public static function renderAll(): void
    {
        foreach (self::getActive() as $module) {
            self::renderModule($module);
        }
    }

    /**
     * 渲染单个模块
     *
     * 流程：先按类型取数据（统一成 $items 等变量），再套「模块代码」（模板）输出。
     * 模板取模块配置里的 cfg.template；为空就用该类型的默认模板。
     * 站长在后台改模板 → 前台立刻变样，不必碰程序代码。
     */
    public static function renderModule(array $module): void
    {
        $type  = (string)($module['type'] ?? 'html');
        $def   = self::typeDef($type);
        $cfg   = self::config($module);
        $rawTitle = trim((string)($module['name'] ?? ''));
        $title = $rawTitle !== '' ? $rawTitle : (string)($def['label'] ?? '');
        $limit = max(1, min(50, (int)($cfg['limit'] ?? 10)));

        self::printStyle();

        // 模块代码（模板）：站长改过的优先，没有则用类型默认模板
        $tpl = trim((string)($cfg['template'] ?? ''));
        if ($tpl === '' && $def) {
            $tpl = (string)($def['template'] ?? '');
        }
        if ($tpl !== '' && class_exists('Template')) {
            try {
                echo Template::render($tpl, self::buildVars($module, $type, $cfg, $title, $limit));
                return;
            } catch (Throwable $e) {
                if (class_exists('Logger')) {
                    Logger::log('plugin_error', "模块代码渲染失败 type={$type} ident=" . ($module['ident'] ?? '') . ' - ' . $e->getMessage());
                }
            }
        }

        // 兜底：模板缺失或异常时走内置渲染，保证前台不会白板
        self::renderBuiltin($module, $type, $def, $cfg, $rawTitle, $title, $limit);
    }

    /** 组装模板变量（后台预览与前台渲染共用） */
    public static function buildVars(array $module, string $type, array $cfg, string $title, int $limit): array
    {
        $def   = self::typeDef($type);
        $items = self::collectItems($type, $cfg, $limit);

        $vars = [
            'title'      => $title,
            'name'       => (string)($module['name'] ?? ''),
            'ident'      => (string)($module['ident'] ?? ''),
            'type'       => $type,
            'type_label' => $def ? (string)$def['label'] : $type,
            'limit'      => $limit,
            'total'      => count($items),
            'items'      => $items,
        ];
        if ($type === 'html') {
            $vars['html'] = Security::cleanHtml((string)($cfg['html'] ?? ''), 20000);
        }
        return $vars;
    }

    /**
     * 按类型收集数据，统一成模板可用的条目数组
     * 每个条目：name / url / icon / desc / count / extra
     *
     * 顺序：① 类型未注册 → 直接空（插件被停用/删除时的关键防线）；
     *       ② 类型自带 items 回调（插件类型）→ 交给它；
     *       ③ 内置类型 → 下面的 switch。
     */
    public static function collectItems(string $type, array $cfg, int $limit): array
    {
        $def = self::typeDef($type);

        // 类型没注册说明提供它的插件当前没启用（或已被删除）。
        // 此时一律不取数：即使站长给这个模块存过自定义模板，模板里的
        // {if $items} 也拿不到东西，前台自然不会输出这个模块。
        if ($def === null) {
            return [];
        }

        // 插件类型自带数据收集（如 article 插件的「最新文章 / 最热文章」）
        if (is_callable($def['items'])) {
            try {
                $rows = ($def['items'])($cfg, $limit);
                return is_array($rows) ? $rows : [];
            } catch (Throwable $e) {
                if (class_exists('Logger')) {
                    Logger::log('plugin_error', "收集模块数据失败 type={$type} - " . $e->getMessage());
                }
                return [];
            }
        }

        switch ($type) {
            case 'nav':
                $links = $cfg['links'] ?? [];
                if (!is_array($links)) {
                    return [];
                }
                $out = [];
                foreach ($links as $l) {
                    if (!is_array($l)) {
                        continue;
                    }
                    if (trim((string)($l['name'] ?? '')) === '' || trim((string)($l['url'] ?? '')) === '') {
                        continue;
                    }
                    $out[] = self::normalizeLink($l);
                }
                return $out;

            case 'friendlink':
                $out = [];
                foreach (self::collectFriendLinks($limit) as $l) {
                    if (is_array($l)) {
                        $out[] = self::normalizeLink($l);
                    }
                }
                return $out;

            case 'category_list':
                $out = [];
                foreach (self::collectCategories($limit, $cfg) as $c) {
                    if (is_array($c)) {
                        $out[] = self::normalizeCategory($c);
                    }
                }
                return $out;

            case 'latest_sites':
                return self::normalizeSites(self::collectRanking('newest', $limit));
            case 'hot_sites':
                return self::normalizeSites(self::collectRanking('hottest', $limit));
            case 'most_clicks_in':
                return self::normalizeSites(self::collectRanking('mostClicksIn', $limit));
            case 'latest_clicks_in':
                return self::normalizeSites(self::collectRanking('latestClicksIn', $limit));
            case 'most_clicks_out':
                return self::normalizeSites(self::collectRanking('mostClicksOut', $limit));
            case 'latest_clicks_out':
                return self::normalizeSites(self::collectRanking('latestClicksOut', $limit));
            case 'featured':
                return self::normalizeSites(self::collectFeatured($limit));
        }
        return [];
    }

    /** 图标值 → HTML（图片地址输出 img，否则当图标类名输出 i） */
    public static function iconHtml(string $icon, string $alt = ''): string
    {
        $icon = trim($icon);
        if ($icon === '') {
            return '';
        }
        if (preg_match('#^(https?:)?/#i', $icon) || preg_match('/\.(png|jpg|jpeg|gif|svg|webp|ico)$/i', $icon)) {
            // 列表里的图标多数在首屏之外：懒加载 + 异步解码；加载失败就隐藏，不留破图
            return '<img src="' . Security::eAttr($icon) . '" alt="' . Security::eAttr($alt) . '"'
                 . ' class="nav-module-icon" loading="lazy" decoding="async"'
                 . ' onerror="this.style.visibility=\'hidden\'">';
        }
        $cls = strpos($icon, 'ti') === 0 ? $icon : 'ti ' . $icon;
        return '<i class="' . Security::eAttr($cls) . '"></i>';
    }

    /** 链接类条目（导航 / 友链） */
    private static function normalizeLink(array $l): array
    {
        $name = trim((string)($l['name'] ?? ''));
        return [
            'name'  => $name,
            'url'   => trim((string)($l['url'] ?? '')),
            'icon'  => self::iconHtml((string)($l['icon'] ?? ''), $name),
            'desc'  => '',
            'count' => '',
            'extra' => $l,
        ];
    }

    /** 分类条目 */
    private static function normalizeCategory(array $c): array
    {
        $name = (string)($c['name'] ?? '');
        $slug = (string)($c['slug'] ?? '');
        return [
            'name'  => $name,
            'url'   => $slug !== '' ? Rewrite::url('category', ['slug' => $slug]) : '',
            'icon'  => self::iconHtml((string)($c['icon'] ?? ''), $name),
            'desc'  => (string)($c['seo_desc'] ?? ''),
            // 「导航分类列表」一律带上该分类下的内容数，
            // 模板里用 {if $v.count} 自行决定是否显示。不再受分类的 show_count
            // 开关限制 —— 站长反馈「分类列表要能看出每个分类下有多少条」。
            'count' => (int)($c['site_count'] ?? 0),
            // 该分类下的收录站点（推荐优先、最新兜底）。
            // 默认模板已经把它输出出来了，站长也可以改模板自定义这部分。
            'sites' => self::normalizeSites($c['sites'] ?? []),
            'extra' => $c,
        ];
    }

    /** 站点条目 */
    private static function normalizeSites($rows): array
    {
        if (!is_array($rows)) {
            return [];
        }
        $out = [];
        foreach ($rows as $s) {
            if (!is_array($s)) {
                continue;
            }
            $id = (int)($s['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $name = (string)($s['name'] ?? '');
            $out[] = [
                'name'  => $name,
                'url'   => Rewrite::url('site', ['id' => $id, 'slug' => $s['category_slug'] ?? '']),
                'icon'  => self::iconHtml((string)($s['icon'] ?? ''), $name),
                'desc'  => (string)($s['url'] ?? ''),
                'count' => (int)($s['views'] ?? 0),
                'extra' => $s,
            ];
        }
        return $out;
    }

    // 注：原先还有一个 normalizeArticles()（文章条目）。它拼的是 article 插件的
    // Rewrite::url('article', ...)，属插件专属逻辑，且唯一的调用方是「最新文章 /
    // 最热文章」两个类型 —— 这两个类型连同它们的取数与规范化都已迁到
    // plugins/article/include.php（通过类型定义的 items 回调接入本文件）。

    /** 内置渲染（无模板或模板异常时的兜底；插件类型走插件注册的 render 回调） */
    private static function renderBuiltin(array $module, string $type, ?array $def, array $cfg, string $rawTitle, string $title, int $limit): void
    {
        // 类型未注册（提供它的插件被停用/删除）→ 什么都不输出。
        // 内置类型与在用插件类型都一定有 $def，所以这里只可能是「类型已失效」。
        if ($def === null) {
            return;
        }

        switch ($type) {
            case 'nav':
                self::renderNav($module, $cfg, $rawTitle);
                return;
            case 'category_list':
                self::renderCategoryList($module, $title, self::collectCategories($limit, $cfg));
                return;
            case 'friendlink':
                self::renderFriendLinks($module, $title, $limit);
                return;
            case 'latest_sites':
                self::renderSiteList($module, $title, self::collectRanking('newest', $limit));
                return;
            case 'hot_sites':
                self::renderSiteList($module, $title, self::collectRanking('hottest', $limit));
                return;
            case 'most_clicks_in':
                self::renderSiteList($module, $title, self::collectRanking('mostClicksIn', $limit));
                return;
            case 'latest_clicks_in':
                self::renderSiteList($module, $title, self::collectRanking('latestClicksIn', $limit));
                return;
            case 'most_clicks_out':
                self::renderSiteList($module, $title, self::collectRanking('mostClicksOut', $limit));
                return;
            case 'latest_clicks_out':
                self::renderSiteList($module, $title, self::collectRanking('latestClicksOut', $limit));
                return;
            case 'featured':
                self::renderSiteList($module, $title, self::collectFeatured($limit));
                return;
            case 'html':
                self::renderHtml($module, $cfg);
                return;
        }

        // 插件注册的模块类型（含 article 插件的「最新文章 / 最热文章」）
        if ($def && is_callable($def['render'])) {
            try {
                ($def['render'])($module, $cfg, $title);
            } catch (Throwable $e) {
                if (class_exists('Logger')) {
                    Logger::log('plugin_error', "渲染模块失败 type={$type} ident=" . ($module['ident'] ?? '') . ' - ' . $e->getMessage());
                }
            }
        }
    }

    // ========== 数据集合 ==========

    /** 榜单集合：newest / hottest / mostClicksIn / latestClicksIn / mostClicksOut / latestClicksOut */
    private static function collectRanking(string $key, int $limit): array
    {
        try {
            $siteModel = new SiteModel();
            $ranking = $siteModel->getRanking($limit);
            return is_array($ranking[$key] ?? null) ? $ranking[$key] : [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /** 站长推荐（全局推荐站点） */
    private static function collectFeatured(int $limit): array
    {
        try {
            $siteModel = new SiteModel();
            $rows = $siteModel->getGlobalFeatured($limit);
            return is_array($rows) ? $rows : [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * 分类集合（后台可见的分类，含站点计数）
     *
     * 配置：
     *   category_ids  要显示的分类 ID（空 = 不限制，全部显示）
     *   per_category  每个分类下挂多少条收录站点（0 = 不挂）
     *
     * 每个分类会附上一个 sites 字段：该分类下的收录站点，排序复用
     * SiteModel::getCategorySites() —— 「推荐优先 → 不足补位（最新兜底）→ 超过截断」。
     *
     * per_category 缺省时用 DEFAULT_PER_CATEGORY；配置里显式存了 0 就是 0，
     * 表示只当分类入口、不去查各分类的站点（配置里没存过这个键才算缺省）。
     */
    private static function collectCategories(int $limit, array $cfg = []): array
    {
        try {
            $cats = (new CategoryModel())->getSidebarCategories();
        } catch (Throwable $e) {
            return [];
        }
        if (!is_array($cats)) {
            return [];
        }

        // 分类范围限制：勾了就只留勾中的，一个没勾 = 全部
        $picked = $cfg['category_ids'] ?? [];
        if (is_array($picked) && !empty($picked)) {
            $allow = [];
            foreach ($picked as $id) {
                $id = (int)$id;
                if ($id > 0) {
                    $allow[$id] = true;
                }
            }
            if (!empty($allow)) {
                $cats = array_values(array_filter($cats, function ($c) use ($allow) {
                    return is_array($c) && isset($allow[(int)($c['id'] ?? 0)]);
                }));
            }
        }

        $cats = array_slice($cats, 0, max(1, $limit));

        // 每个分类挂上最新内容（只挂收录站点）
        $per = array_key_exists('per_category', $cfg)
            ? (int)$cfg['per_category']
            : self::DEFAULT_PER_CATEGORY;
        if ($per > 0) {
            $siteModel = null;
            foreach ($cats as $i => $c) {
                if (!is_array($c)) {
                    continue;
                }
                $cid = (int)($c['id'] ?? 0);
                if ($cid <= 0) {
                    $cats[$i]['sites'] = [];
                    continue;
                }
                try {
                    if ($siteModel === null) {
                        $siteModel = new SiteModel();
                    }
                    $rows = $siteModel->getCategorySites($cid, $per, 'newest');
                    $cats[$i]['sites'] = is_array($rows) ? $rows : [];
                } catch (Throwable $e) {
                    // 单个分类取数失败不影响其它分类
                    $cats[$i]['sites'] = [];
                }
            }
        }

        return $cats;
    }

    /** 友情链接集合（核心 friendlinks 表，缺表则返回空） */
    private static function collectFriendLinks(int $limit): array
    {
        try {
            return (new FriendlinkModel())->getActiveLinks($limit);
        } catch (Throwable $e) {
            return [];
        }
    }

    // 文章集合原先也在核心（collectArticles）。已随类型一起迁到 article 插件的
    // include.php —— articles 表由那个插件建，查表逻辑放它自己那儿才不会出现
    // 「插件停用了，核心还在查它的表」。

    // ========== 各类型 HTML 输出 ==========

    private static function openBox(string $title, string $extraClass = ''): void
    {
        self::printStyle();
        echo '<div class="nav-module ' . Security::eAttr($extraClass) . '">';
        if ($title !== '') {
            echo '<div class="nav-module-title">' . Security::e($title) . '</div>';
        }
        echo '<div class="nav-module-body">';
    }

    private static function closeBox(): void
    {
        echo '</div></div>';
    }

    /** 导航栏（横排链接） */
    private static function renderNav(array $module, array $cfg, string $title): void
    {
        $links = $cfg['links'] ?? [];
        if (!is_array($links)) {
            return;
        }
        $valid = [];
        foreach ($links as $l) {
            $name = trim((string)($l['name'] ?? ''));
            $url  = trim((string)($l['url'] ?? ''));
            if ($name === '' || $url === '') {
                continue;
            }
            $valid[] = ['name' => $name, 'url' => $url];
        }
        if (empty($valid)) {
            return;
        }

        self::printStyle();
        echo '<nav class="nav-module nav-module-nav">';
        if ($title !== '') {
            echo '<span class="nav-module-nav-title">' . Security::e($title) . '</span>';
        }
        echo '<div class="nav-module-nav-links">';
        foreach ($valid as $l) {
            echo '<a href="' . Security::eAttr($l['url']) . '">' . Security::e($l['name']) . '</a>';
        }
        echo '</div></nav>';
    }

    /** 通用链接列表（友链等） */
    private static function renderLinkList(string $title, array $links): void
    {
        self::openBox($title);
        echo '<div class="nav-module-links">';
        foreach ($links as $l) {
            $name = (string)($l['name'] ?? '');
            $url  = (string)($l['url'] ?? '');
            $icon = trim((string)($l['icon'] ?? ''));
            $cls  = trim((string)($l['css_class'] ?? ''));
            $attr = $cls !== '' ? ' class="' . Security::eAttr('nav-module-link ' . $cls) . '"' : '';
            $iconHtml = self::iconHtml($icon, $name);
            echo '<a href="' . Security::eAttr($url) . '" target="_blank" rel="nofollow noopener"' . $attr . '>'
               . $iconHtml . Security::e($name) . '</a>';
        }
        echo '</div>';
        self::closeBox();
    }

    /** 友情链接（核心 friendlinks 表） */
    private static function renderFriendLinks(array $module, string $title, int $limit): void
    {
        $links = self::collectFriendLinks($limit);
        if (empty($links)) {
            return;
        }
        self::renderLinkList($title, $links);
    }

    /** 分类列表（竖排；每个分类下可挂其最新收录站点） */
    private static function renderCategoryList(array $module, string $title, array $cats): void
    {
        if (empty($cats)) {
            return;
        }

        $hasSites = false;
        foreach ($cats as $c) {
            if (is_array($c) && !empty($c['sites'])) {
                $hasSites = true;
                break;
            }
        }

        self::openBox($title);
        if ($hasSites) {
            echo '<div class="nav-module-catgroups">';
            self::echoCategoryGroups($cats);
            echo '</div>';
        } else {
            echo '<div class="nav-module-catlist">';
            self::echoCategoryItems($cats);
            echo '</div>';
        }
        self::closeBox();
    }

    /**
     * 分类 + 其下站点（与默认模板同结构的内置兜底输出）
     * 仅在站长模板丢失/渲染异常时才会走到这里。
     */
    private static function echoCategoryGroups(array $cats): void
    {
        foreach ($cats as $c) {
            if (!is_array($c)) {
                continue;
            }
            $slug = (string)($c['slug'] ?? '');
            if ($slug === '') {
                continue;
            }
            $name     = (string)($c['name'] ?? '');
            $iconHtml = self::iconHtml((string)($c['icon'] ?? ''), $name);
            $count    = (int)($c['site_count'] ?? 0);
            $url      = Rewrite::url('category', ['slug' => $slug]);

            echo '<div class="nav-module-catgroup">';
            echo '<a class="nav-module-cat-list" href="' . Security::eAttr($url) . '">'
               . $iconHtml
               . '<span>' . Security::e($name) . '</span>'
               . '<em class="nav-module-count">' . $count . '</em>'
               . '</a>';

            $sites = is_array($c['sites'] ?? null) ? $c['sites'] : [];
            if (!empty($sites)) {
                echo '<div class="nav-module-cat-sites">';
                foreach ($sites as $s) {
                    if (!is_array($s)) {
                        continue;
                    }
                    $sid = (int)($s['id'] ?? 0);
                    if ($sid <= 0) {
                        continue;
                    }
                    $sUrl = Rewrite::url('site', ['id' => $sid, 'slug' => $s['category_slug'] ?? '']);
                    echo '<a class="nav-module-cat-site" href="' . Security::eAttr($sUrl) . '">'
                       . Security::e((string)($s['name'] ?? ''))
                       . '</a>';
                }
                echo '</div>';
            }

            echo '</div>';
        }
    }

    /** 分类条目的公共输出 */
    private static function echoCategoryItems(array $cats): void
    {
        foreach ($cats as $c) {
            $slug = (string)($c['slug'] ?? '');
            if ($slug === '') {
                continue;
            }
            $name = (string)($c['name'] ?? '');
            $iconHtml = self::iconHtml((string)($c['icon'] ?? ''), $name);
            // 与 normalizeCategory() 对齐：分类数一律输出（不再看 show_count）
            $count = '<em class="nav-module-count">' . (int)($c['site_count'] ?? 0) . '</em>';
            $url = Rewrite::url('category', ['slug' => $slug]);
            $itemClass = 'nav-module-cat-list';
            echo '<a class="' . $itemClass . '" href="' . Security::eAttr($url) . '">'
               . $iconHtml
               . '<span>' . Security::e($name) . '</span>'
               . $count
               . '</a>';
        }
    }

    /** 站点列表（各类榜单） */
    private static function renderSiteList(array $module, string $title, array $sites): void
    {
        if (empty($sites)) {
            return;
        }
        self::openBox($title);
        echo '<div class="nav-module-sites">';
        foreach ($sites as $s) {
            $id = (int)($s['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $url = Rewrite::url('site', ['id' => $id, 'slug' => $s['category_slug'] ?? '']);
            echo '<a class="nav-module-site" href="' . Security::eAttr($url) . '">'
               . '<span class="nav-module-site-name">' . Security::e((string)($s['name'] ?? '')) . '</span>'
               . '<span class="nav-module-site-url">' . Security::e((string)($s['url'] ?? '')) . '</span>'
               . '</a>';
        }
        echo '</div>';
        self::closeBox();
    }

    // 文章列表的内置兜底渲染（renderArticleList）同样已迁到 article 插件；
    // 插件类型的 render 回调由本文件 renderBuiltin() 末尾统一分发。

    /** 自定义 HTML */
    private static function renderHtml(array $module, array $cfg): void
    {
        $html = (string)($cfg['html'] ?? '');
        if (trim($html) === '') {
            return;
        }
        self::printStyle();
        echo '<div class="nav-module nav-module-html">' . Security::cleanHtml($html) . '</div>';
    }

    /** 输出模块基础样式（整个请求仅一次；后台预览也会调用） */
    public static function printStyle(): void
    {
        if (self::$stylePrinted) {
            return;
        }
        self::$stylePrinted = true;
        $extraCss = self::collectPluginStyles();
        ?>
<style>
.nav-module{background:#fff;border:1px solid #e9ecef;border-radius:12px;padding:14px 16px;margin-bottom:14px;}
.nav-module-title{font-size:14px;font-weight:600;color:#212529;margin-bottom:10px;padding-left:8px;border-left:3px solid #5B7CFA;line-height:1.2;}
.nav-module-body{font-size:13px;}
.nav-module-links,.nav-module-sites,.nav-module-catlist{display:flex;flex-direction:column;gap:6px;}
.nav-module-links{flex-direction:row;flex-wrap:wrap;gap:8px 16px;}
.nav-module-links a{color:#6b7280;text-decoration:none;display:inline-flex;align-items:center;gap:4px;}
.nav-module-links a:hover{color:#3b82f6;}
.nav-module-icon{width:16px;height:16px;vertical-align:middle;border-radius:4px;animation:navIconIn .3s ease-out}
@keyframes navIconIn{from{opacity:0}to{opacity:1}}
@media(prefers-reduced-motion:reduce){.nav-module-icon{animation:none}}
.nav-module-site,.nav-module-cat-list{display:flex;justify-content:space-between;gap:10px;color:#343a40;text-decoration:none;padding:4px 6px;border-radius:6px;overflow:hidden;}
.nav-module-site:hover,.nav-module-cat-list:hover{background:#f8f9fa;color:#3b82f6;}
.nav-module-site-name{white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.nav-module-site-url{color:#adb5bd;font-size:12px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:55%;}
.nav-module-nav{margin:0;padding:10px 16px;border-radius:0;border:none;border-bottom:1px solid #e9ecef;display:flex;align-items:center;gap:16px;flex-wrap:wrap;background:#fff;}
.nav-module-nav-title{font-weight:600;color:#212529;}
.nav-module-nav-links{display:flex;gap:16px;flex-wrap:wrap;}
.nav-module-nav-links a{color:#495057;text-decoration:none;font-size:14px;}
.nav-module-nav-links a:hover{color:#3b82f6;}
.nav-module-html{margin-bottom:14px;}
.nav-module-count{font-style:normal;font-size:11px;color:#adb5bd;background:#f1f3f5;border-radius:8px;padding:0 6px;line-height:16px;}
/* 分类列表（竖排） */
.nav-module-catlist{gap:2px;}
.nav-module-cat-list{align-items:center;}
.nav-module-cat-list i[class^="ti"],.nav-module-cat-list i[class*=" ti"]{font-size:16px;color:#868e96;}
.nav-module-cat-list span{flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
/* 分类分组：分类标题 + 该分类下的最新收录站点 */
.nav-module-catgroups{display:flex;flex-direction:column;gap:10px;}
.nav-module-catgroup{display:flex;flex-direction:column;gap:3px;padding:8px 10px;border:1px solid #eef0f3;border-radius:10px;background:#fff;}
.nav-module-catgroup .nav-module-cat-list{font-weight:600;color:#343a40;}
.nav-module-catgroup .nav-module-cat-list i[class^="ti"],.nav-module-catgroup .nav-module-cat-list i[class*=" ti"]{color:#5B7CFA;}
.nav-module-cat-sites{display:flex;flex-wrap:wrap;gap:6px;padding:2px 0 0 2px;}
.nav-module-cat-site{font-size:12px;line-height:1.7;color:#6b7280;text-decoration:none;background:#f8f9fa;border:1px solid #eef0f3;border-radius:6px;padding:1px 8px;max-width:100%;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.nav-module-cat-site:hover{color:#3b82f6;border-color:#c7d2fe;background:#f5f7ff;}
<?php echo $extraCss; ?></style>
        <?php
    }

    /**
     * 收集插件追加的模块样式（module_styles 过滤器）
     *
     * 核心只提供通用类名（.nav-module-* 里与具体插件无关的那一批），
     * 插件自己渲染出来的专属 class 由插件自己带样式过来，
     * 这样插件停用后样式也跟着消失，核心里不留任何插件专属的 CSS。
     *
     * 安全：返回值会被插进 <style> 里，因此过滤掉闭合标签和脚本起始标签，
     * 防止插件（或被篡改的插件）借这段 CSS 跳出样式上下文。
     */
    private static function collectPluginStyles(): string
    {
        if (self::$styleCollecting || !class_exists('Plugin')) {
            return '';
        }
        self::$styleCollecting = true;
        $css = (string)Plugin::filter('module_styles', '');
        self::$styleCollecting = false;

        if (trim($css) === '') {
            return '';
        }
        $css = preg_replace('#</\s*style#i', '', $css);
        $css = preg_replace('#<\s*/?\s*script#i', '', $css);
        return "\n/* 以下为插件追加样式 */\n" . trim($css) . "\n";
    }
}
