<?php
/**
 * 模块：积分等级称号（level）
 *
 * 定位：**纯展示 / 荣誉系统**。积分（users.points）是活跃度，按积分阈值算出一个等级，
 * 每一档配一个「称号」（Lv1 新手上路 … Lv9 殿堂宗师），以彩色徽章的形式挂在用户名旁边当装饰。
 *
 * 与会员身份（vip 模块）的区别（重要）：
 *   · vip_tier  = 付费/授予的身份，**决定权限**（能不能提交站点、发表文章、认领站点）；
 *   · level_title = 积分算出来的称号，**不参与任何权限判定**，纯粹好看 + 体现活跃度。
 *   两者可同时显示，互不干扰（站长可在后台分别开关两个模块）。
 *
 * 展示位（全部由本文件或基座统一输出，站长不用改主题）：
 *   用户中心顶栏「头像 + 昵称」下拉、个人中心概览个人信息卡、用户主页（公开页）、
 *   站点头部账户组件 mu_account_widget()、「我的积分」页的等级进度、后台用户列表。
 *
 * 不写 users.level：历史遗留列已废弃，等级永远由当前积分实时计算 —— 站长改门槛立即生效，
 * 也不需要给存量用户刷数据。
 */

if (!defined('APP_VERSION')) {
    die('Forbidden');
}

// =====================================================================
//                        MuLevel 静态门面（同插件内直接调用）
// =====================================================================
class MuLevel
{
    /** 表就绪标记（不写类型：项目声明兼容 PHP 7.3，类型化属性是 7.4+ 语法） */
    private static $tableReady = null;
    /** 请求内缓存：显示中 / 全部等级行。称号徽章会在同一请求里被多处计算（顶栏下拉、卡片、后台列），
     *  不缓存就是每处一次查询，同页 5~8 次。 */
    private static $rowsCache    = null;
    private static $allRowsCache = null;

    /**
     * 建表完成标记：置位后后续请求直接跳过 information_schema 探测。
     * 前台每个页面都会走到 ensureTable()（因为要显示称号徽章），不能再为"表存不存在"花两次查询。
     */
    const CFG_READY = 'tbl_ready_level';

    /** 模块开关（关闭 = 不显示称号徽章） */
    public static function enabled(): bool
    {
        return mu_config('mod_level', '1') === '1';
    }

    /** 幂等建表 + 种子（全新安装自动种入 Lv1-Lv9 九档默认称号） */
    public static function ensureTable(): void
    {
        if (self::$tableReady !== null) {
            return;
        }
        // 快路径：之前已确认建好并种过 —— 直接信任标记，零查询
        if (mu_config(self::CFG_READY, '0') === '1') {
            self::$tableReady = true;
            return;
        }
        self::$tableReady = false;
        try {
            $full = Database::table('multiuser_level_title');
            $exists = Database::queryOne(
                "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?",
                [$full]
            );
            if (!$exists) {
                // 同 vip.php：`{prefix}` 占位符只由插件 schema 分发器替换，这里必须用真实表名（$full = Database::table(...)）
                Database::execute("CREATE TABLE IF NOT EXISTS `{$full}` (
                    level TINYINT NOT NULL COMMENT '等级 1-9',
                    title VARCHAR(30) NOT NULL DEFAULT '' COMMENT '称号名',
                    min_points INT NOT NULL DEFAULT 0 COMMENT '达到该等级所需积分下限',
                    color VARCHAR(20) NOT NULL DEFAULT '' COMMENT '徽章色(HEX,空=默认灰)',
                    icon VARCHAR(40) NOT NULL DEFAULT '' COMMENT '图标 class(如 ti ti-medal)',
                    enabled TINYINT NOT NULL DEFAULT 1 COMMENT '1显示0隐藏',
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (level)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='积分等级称号'");
            }
            // 种子：仅当表为空时种入（不覆盖站长改过的称号）
            $cnt = (int)Database::scalar("SELECT COUNT(*) FROM {$full}");
            if ($cnt === 0) {
                Database::execute(
                    "INSERT INTO {$full} (level, title, min_points, color, icon, enabled) VALUES
                     (1, '新手上路', 0,     '#94a3b8', 'ti ti-plant',       1),
                     (2, '初来乍到', 50,    '#10b981', 'ti ti-leaf',        1),
                     (3, '渐入佳境', 150,   '#06b6d4', 'ti ti-trending-up', 1),
                     (4, '小有名气', 400,   '#3b82f6', 'ti ti-star',        1),
                     (5, '导航达人', 1000,  '#6366f1', 'ti ti-medal',       1),
                     (6, '圈内高手', 2500,  '#8b5cf6', 'ti ti-award',       1),
                     (7, '人气之星', 6000,  '#ec4899', 'ti ti-flame',       1),
                     (8, '传奇站长', 12000, '#f59e0b', 'ti ti-bolt',        1),
                     (9, '殿堂宗师', 25000, '#ef4444', 'ti ti-crown',       1)"
                );
                Logger::log('plugin_info', 'multiuser 积分等级称号表 level_title 已建表并种入 Lv1-Lv9 默认称号');
            }
            self::$tableReady = true;
            Plugin::setConfig('multiuser', self::CFG_READY, '1');
        } catch (Throwable $e) {
            Logger::log('plugin_error', 'multiuser level_title 表自检失败: ' . $e->getMessage());
        }
    }

    /** 显示中的等级（按 level 升序；请求内缓存） */
    public static function rows(): array
    {
        if (self::$rowsCache !== null) {
            return self::$rowsCache;
        }
        self::ensureTable();
        if (!self::$tableReady) {
            return self::$rowsCache = [];
        }
        try {
            $rows = Database::query(
                "SELECT * FROM " . Database::table('multiuser_level_title') . " WHERE enabled = 1 ORDER BY level ASC"
            );
            self::$rowsCache = is_array($rows) ? $rows : [];
        } catch (Throwable $e) {
            self::$rowsCache = [];
        }
        return self::$rowsCache;
    }

    /** 全部等级（含隐藏，后台管理用；请求内缓存） */
    public static function allRows(): array
    {
        if (self::$allRowsCache !== null) {
            return self::$allRowsCache;
        }
        self::ensureTable();
        if (!self::$tableReady) {
            return self::$allRowsCache = [];
        }
        try {
            $rows = Database::query("SELECT * FROM " . Database::table('multiuser_level_title') . " ORDER BY level ASC");
            self::$allRowsCache = is_array($rows) ? $rows : [];
        } catch (Throwable $e) {
            self::$allRowsCache = [];
        }
        return self::$allRowsCache;
    }

    /** 后台保存后让缓存失效（同一请求内改完要立刻看到新值） */
    public static function flushCache(): void
    {
        self::$rowsCache = null;
        self::$allRowsCache = null;
    }

    /** 按积分取该等级的称号行（一次遍历）；表为空/未启用时返回 null */
    public static function titleOf(int $points): ?array
    {
        $best = null;
        foreach (self::rows() as $r) {
            if ($points >= (int)$r['min_points']) {
                $best = $r;
            } else {
                break; // 已按 level 升序，门槛递增，后面的不用再看
            }
        }
        return $best;
    }

    /** 按积分算等级号（1-9） */
    public static function levelOf(int $points): int
    {
        $row = self::titleOf($points);
        return $row ? (int)$row['level'] : 1;
    }

    /** 按积分算「≥ 各启用门槛」的人数（一次聚合查询，避免后台把 users 全捞出来） */
    public static function userCounts(): array
    {
        $enabled = [];
        foreach (self::allRows() as $r) {
            if ((int)$r['enabled'] === 1) {
                $enabled[] = $r;
            }
        }
        if (!$enabled) {
            return ['total' => 0, 'counts' => []];
        }
        try {
            $sel = [];
            $bind = [];
            foreach ($enabled as $r) {
                $sel[]  = 'SUM(points >= ?) AS ge' . (int)$r['level'];
                $bind[] = (int)$r['min_points'];
            }
            $row = Database::queryOne(
                "SELECT COUNT(*) AS total, " . implode(', ', $sel) . " FROM " . Database::table('multiuser_users'),
                $bind
            );
        } catch (Throwable $e) {
            return ['total' => 0, 'counts' => []];
        }
        // 每档人数 = 达到本档门槛的人数 − 达到下一档门槛的人数
        $counts = [];
        $n = count($enabled);
        for ($i = 0; $i < $n; $i++) {
            $lv   = (int)$enabled[$i]['level'];
            $ge   = (int)($row['ge' . $lv] ?? 0);
            $geUp = ($i + 1 < $n) ? (int)($row['ge' . (int)$enabled[$i + 1]['level']] ?? 0) : 0;
            $counts[$lv] = max(0, $ge - $geUp);
        }
        return ['total' => (int)($row['total'] ?? 0), 'counts' => $counts];
    }

    /**
     * 等级/进度信息（「我的积分」页展示用）
     * @return array{level:int,row:?array,next:?array,need:int,percent:int,is_max:bool}
     */
    public static function progress(int $points): array
    {
        $row = self::titleOf($points);
        $lv  = $row ? (int)$row['level'] : 1;
        $next = null;
        foreach (self::rows() as $r) {
            if ((int)$r['level'] > $lv) {
                $next = $r;
                break;
            }
        }
        $curMin = $row ? (int)$row['min_points'] : 0;
        $percent = 100;
        if ($next) {
            $span = max(1, (int)$next['min_points'] - $curMin);
            $percent = (int)min(100, max(0, round(($points - $curMin) / $span * 100)));
        }
        return [
            'level'   => $lv,
            'row'     => $row,
            'next'    => $next,
            'need'    => $next ? max(0, (int)$next['min_points'] - $points) : 0,
            'percent' => $percent,
            'is_max'  => $next === null,
        ];
    }

    /**
     * 称号徽章 HTML。
     * 样式**全部内联**，不依赖页面 CSS —— 因为同一份徽章要用在用户中心（有 .mu-badge 样式）、
     * 站点头部组件、后台表格（无 .mu-badge 样式）三种环境里。
     * @param bool $withLevel 是否带 "LvN " 前缀
     */
    public static function badgeHtml(?array $row, bool $withLevel = true): string
    {
        if (!$row) {
            return '';
        }
        $color = '';
        if (preg_match('/^#[0-9a-fA-F]{6}$/', (string)($row['color'] ?? ''))) {
            $color = (string)$row['color'];
        }
        $style = 'display:inline-flex;align-items:center;gap:4px;padding:2px 9px;border-radius:999px;'
               . 'font-size:12px;line-height:1.7;white-space:nowrap;vertical-align:middle;';
        $style .= $color !== ''
            ? 'background:' . $color . '1f;color:' . $color . ';border:1px solid ' . $color . '45;'
            : 'background:#f3f4f6;color:#6b7280;border:1px solid #e5e7eb;';

        $icon = trim((string)($row['icon'] ?? ''));
        $html = '<span class="mu-lv" style="' . Security::eAttr($style) . '">';
        if ($icon !== '') {
            $html .= '<i class="' . Security::eAttr($icon) . '"></i>';
        }
        if ($withLevel) {
            $html .= 'Lv' . (int)$row['level'] . ' ';
        }
        return $html . Security::e((string)($row['title'] ?? '')) . '</span>';
    }

    /** 直接按用户行输出称号徽章（模块未开启 / 无数据时返回空串） */
    public static function badgeOfUser(?array $user): string
    {
        if (!$user || !self::enabled()) {
            return '';
        }
        return self::badgeHtml(self::titleOf((int)($user['points'] ?? 0)));
    }
}

// =====================================================================
//                              模块本体
// =====================================================================
class MuLevelModule extends MuModule
{
    public $key = 'level';
    public $title = '积分等级';
    public $icon = 'ti ti-medal';
    public $adminTitle = '积分等级';
    public $adminSwitch = '积分等级';

    /** 不占用户中心菜单：等级只作为徽章挂在各处，「我的积分」页里已有等级进度 */
    public function menu(): ?array
    {
        return null;
    }

    // ---------------- 后台：积分等级（称号）管理 ----------------
    public function adminTabs(): array
    {
        return [[
            'key'   => 'level',
            'title' => $this->adminTitle,
            'html'  => $this->adminTitlesHtml(),
        ]];
    }

    private function adminTitlesHtml(): string
    {
        // 各等级用户数：一次聚合查询搞定（不要 SELECT 全表 points 再在 PHP 里算）
        $stat   = MuLevel::userCounts();
        $counts = $stat['counts'];
        $levels = MuLevel::allRows();
        $total  = $stat['total'];

        ob_start();
        ?>
        <div class="card" style="margin-bottom:16px">
          <div class="card-header"><span class="card-title">积分等级（称号）</span></div>
          <div style="padding:16px 20px 20px">
            <p class="form-help" style="margin:0 0 14px">
              等级由<b>积分</b>自动算出（取满足积分下限的最高档），只用于在用户名旁显示<b>称号徽章</b>当装饰，
              <b>不参与任何权限判定</b>（权限由「会员等级」决定）；站长改门槛立即生效，无需刷数据。
              每档可单独隐藏（不参与计算也不显示）。积分规则在「会员积分」里配置。
            </p>
            <form method="POST" action="/admin/plugin.php?p=multiuser">
              <?= Security::csrfField() ?>
              <input type="hidden" name="action" value="level_titles_save">
              <div style="overflow-x:auto">
              <table class="table" style="width:100%;border-collapse:collapse;font-size:13px">
                <thead><tr style="background:#f8f9fa">
                  <th style="padding:8px;border:1px solid #e9ecef;width:64px">等级</th>
                  <th style="padding:8px;border:1px solid #e9ecef">称号名</th>
                  <th style="padding:8px;border:1px solid #e9ecef">所需积分</th>
                  <th style="padding:8px;border:1px solid #e9ecef">徽章色</th>
                  <th style="padding:8px;border:1px solid #e9ecef">图标(class)</th>
                  <th style="padding:8px;border:1px solid #e9ecef;width:80px">显示</th>
                  <th style="padding:8px;border:1px solid #e9ecef;width:110px">预览</th>
                  <th style="padding:8px;border:1px solid #e9ecef;width:90px">用户数</th>
                </tr></thead>
                <tbody>
                <?php foreach ($levels as $r): $lv = (int)$r['level']; ?>
                <tr>
                  <td style="padding:6px;border:1px solid #e9ecef;text-align:center;font-weight:700">Lv<?= $lv ?></td>
                  <td style="padding:6px;border:1px solid #e9ecef">
                    <input type="text" class="form-input" name="lv[<?= $lv ?>][title]"
                           value="<?= Security::eAttr((string)$r['title']) ?>" maxlength="30" style="min-width:120px">
                  </td>
                  <td style="padding:6px;border:1px solid #e9ecef">
                    <input type="number" class="form-input" name="lv[<?= $lv ?>][min_points]"
                           value="<?= (int)$r['min_points'] ?>" min="0" style="width:110px">
                  </td>
                  <td style="padding:6px;border:1px solid #e9ecef">
                    <input type="color" name="lv[<?= $lv ?>][color]"
                           value="<?= Security::eAttr(preg_match('/^#[0-9a-fA-F]{6}$/', (string)$r['color']) ? $r['color'] : '#94a3b8') ?>"
                           style="width:44px;height:32px;padding:2px;cursor:pointer">
                  </td>
                  <td style="padding:6px;border:1px solid #e9ecef">
                    <input type="text" class="form-input" name="lv[<?= $lv ?>][icon]"
                           value="<?= Security::eAttr((string)$r['icon']) ?>" placeholder="ti ti-medal" style="min-width:130px">
                  </td>
                  <td style="padding:6px;border:1px solid #e9ecef;text-align:center">
                    <input type="checkbox" name="lv[<?= $lv ?>][enabled]" value="1" <?= (int)$r['enabled'] === 1 ? 'checked' : '' ?>>
                  </td>
                  <td style="padding:6px;border:1px solid #e9ecef;text-align:center"><?= MuLevel::badgeHtml($r) ?></td>
                  <td style="padding:6px;border:1px solid #e9ecef;text-align:center"><?= (int)($counts[$lv] ?? 0) ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
              </div>
              <div style="margin-top:14px;display:flex;align-items:center;gap:14px;flex-wrap:wrap">
                <button class="btn btn-primary"><i class="ti ti-device-floppy"></i> 保存称号设置</button>
                <span class="form-help" style="margin:0">当前共 <?= (int)$total ?> 位用户参与等级计算；图标可填任意 tabler 图标 class（如 <code>ti ti-star</code>）。</span>
              </div>
            </form>
          </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public function adminPost(string $action, array $post): bool
    {
        if ($action !== 'level_titles_save') {
            return false;
        }
        $rows = is_array($post['lv'] ?? null) ? $post['lv'] : [];
        $tbl  = Database::table('multiuser_level_title');
        foreach ($rows as $lv => $row) {
            $lv = (int)$lv;
            if ($lv < 1 || $lv > 99 || !is_array($row)) {
                continue;
            }
            $title = Security::cleanString($row['title'] ?? '', 30);
            if ($title === '') {
                continue; // 称号名不能为空，跳过该行
            }
            $min   = max(0, (int)($row['min_points'] ?? 0));
            $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($row['color'] ?? '')) ? (string)$row['color'] : '';
            $icon  = preg_replace('/[^a-zA-Z0-9 _\-]/', '', (string)($row['icon'] ?? '')); // 只留合法 class 字符
            $icon  = trim((string)$icon);
            $on    = !empty($row['enabled']) ? 1 : 0;
            Database::execute(
                "UPDATE {$tbl} SET title=?, min_points=?, color=?, icon=?, enabled=? WHERE level=?",
                [$title, $min, $color, $icon, $on, $lv]
            );
        }
        MuLevel::flushCache(); // 同一请求内后续要按新门槛算
        redirect('/admin/plugin.php?p=multiuser&tab=level&ok=' . urlencode('积分等级（称号）已保存'));
        return true;
    }

    /** 启动：后台用户列表加「积分」列（优先级 20，排在会员身份列之后，保证表头与单元格顺序一致） */
    public function boot(): void
    {
        Plugin::registerHook('mu_admin_user_table_head', function () {
            echo '<th>会员积分 / 积分等级</th>';
        }, 20);

        Plugin::registerHook('mu_admin_user_table_row', function ($ctx) {
            $u = $ctx['user'] ?? null;
            if (!is_array($u)) {
                return;
            }
            $points = (int)($u['points'] ?? 0);
            $badge  = MuLevel::badgeHtml(MuLevel::titleOf($points));
            echo '<td>'
               . '<div style="color:#6b7280">会员积分：<b style="color:#374151">' . $points . '</b></div>'
               . '<div style="margin-top:3px;color:#6b7280">积分等级：'
               . ($badge !== '' ? $badge : '<span style="color:#bbb">—</span>') . '</div>'
               . '</td>';
        }, 20);
    }
}

MuModules::register(new MuLevelModule());
