<?php
/**
 * 模块：会员等级（vip）
 *
 * 付费身份体系，与积分余额无关（积分是活跃度，会员身份是付费/授予的等级）：
 *  - 等级表 vip_tier：名称、虚拟币价、人民币价、徽章色、权益说明、排序、启用；
 *    全新安装自动种入「普通用户 / 黄金会员 / 钻石会员 / 至尊会员」，价格站长后台自定。
 *  - 购买：虚拟币价 > 0 时可用钱包余额升级；人民币价 > 0 时可走支付宝/易支付直购
 *    （复用 pay 模块订单，order_type=vip，回调成功自动升级）；两个价都为 0 = 仅后台手动授予。
 *  - 只能升不能降：只能购买排序高于当前身份的等级。
 *  - 权限矩阵：提交站点 / 发表文章 / 认领站点 三个动作可分别设置「最低等级」，
 *    通过基座能力层 mu_user_can 生效（article 插件的投稿闸门 article.submit 自动被管住）。
 *  - 认领计费：认领一次可设固定虚拟币消耗（0 = 免费）。
 *
 * 模块可在后台单独关闭（mod_vip）；关闭后权限矩阵与计费全部失效（不限制、免费）。
 */

if (!defined('APP_VERSION')) {
    die('Forbidden');
}

// =====================================================================
//                     MuVip 静态门面（同插件内直接调用）
// =====================================================================
class MuVip
{
    /** 表就绪标记（不写类型：项目声明兼容 PHP 7.3，类型化属性是 7.4+ 语法） */
    private static $tableReady = null;
    /** 请求内缓存：身份徽章/权限判定会在同一请求里被反复调用（顶栏、卡片、每行用户），
     *  不缓存就是每次一次查询 —— 后台用户列表还会退化成 N+1。 */
    private static $tiersCache   = null;
    private static $allTiersCache = null;
    private static $byIdCache    = [];

    /** 建表完成标记：置位后后续请求跳过 information_schema 探测（前台每页都会走到这里） */
    const CFG_READY = 'tbl_ready_vip';

    /** 模块开关（关闭 = 不限制、免费） */
    public static function enabled(): bool
    {
        return mu_config('mod_vip', '1') === '1';
    }

    /** 幂等建表 + 种子数据（全新安装自动种入四个默认等级） */
    public static function ensureTable(): void
    {
        if (self::$tableReady !== null) {
            return;
        }
        if (mu_config(self::CFG_READY, '0') === '1') {
            self::$tableReady = true;
            return;
        }
        self::$tableReady = false;
        try {
            $full = Database::table('multiuser_vip_tier');
            $exists = Database::queryOne(
                "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?",
                [$full]
            );
            if (!$exists) {
                // ⚠️ 必须用 Database::table() 得到的**真实表名**（含站点表前缀）。
                // `{prefix}` 占位符只有插件 schema 分发器（Plugin::ensureSchema / upgrade_v2）会替换，
                // 直接 Database::execute() 不会 —— 写错会建出一张名字字面上叫 `{prefix}multiuser_vip_tier` 的表达
                // （真实表仍然不存在，插件静默退化；2026-09-19 站长在库里看到了这张怪表）。
                Database::execute("CREATE TABLE IF NOT EXISTS `{$full}` (
                    id INT PRIMARY KEY AUTO_INCREMENT,
                    name VARCHAR(50) NOT NULL COMMENT '等级名称',
                    price_coin INT NOT NULL DEFAULT 0 COMMENT '虚拟币价(0=不可用币购买)',
                    price_cny DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT '人民币价(0=不可直购)',
                    color VARCHAR(20) NOT NULL DEFAULT '' COMMENT '徽章色(HEX,空=默认灰)',
                    perks VARCHAR(500) NOT NULL DEFAULT '' COMMENT '权益说明(每行一条)',
                    sort_order INT NOT NULL DEFAULT 0 COMMENT '排序(小=低等级,层级按此比较)',
                    enabled TINYINT NOT NULL DEFAULT 1 COMMENT '1启用0停用',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_sort (sort_order)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='会员等级'");
            }
            // 种子：仅当表为空时种入（不覆盖站长改过的配置）
            $cnt = (int)Database::scalar("SELECT COUNT(*) FROM {$full}");
            if ($cnt === 0) {
                Database::execute(
                    "INSERT INTO {$full} (name, price_coin, price_cny, color, perks, sort_order, enabled) VALUES
                     ('普通用户', 0, 0, '#94a3b8', '注册即为普通用户\n基础功能全部可用', 0, 1),
                     ('黄金会员', 500, 0, '#f59e0b', '享受普通用户全部权益\n更多站点提交配额', 1, 1),
                     ('钻石会员', 2000, 0, '#3b82f6', '享受黄金会员全部权益\n优先审核', 2, 1),
                     ('至尊会员', 5000, 0, '#a855f7', '享受钻石会员全部权益\n专属标识与客服', 3, 1)"
                );
                Logger::log('plugin_info', 'multiuser 会员等级表 vip_tier 已建表并种入默认等级');
            }
            self::$tableReady = true;
            Plugin::setConfig('multiuser', self::CFG_READY, '1');
        } catch (Throwable $e) {
            Logger::log('plugin_error', 'multiuser vip_tier 表自检失败: ' . $e->getMessage());
        }
    }

    /** 全部启用的等级（按 sort_order 升序；请求内缓存） */
    public static function tiers(): array
    {
        if (self::$tiersCache !== null) {
            return self::$tiersCache;
        }
        self::ensureTable();
        if (!self::$tableReady) {
            return self::$tiersCache = [];
        }
        try {
            $rows = Database::query(
                "SELECT * FROM " . Database::table('multiuser_vip_tier') . " WHERE enabled = 1 ORDER BY sort_order ASC, id ASC"
            );
            self::$tiersCache = is_array($rows) ? $rows : [];
        } catch (Throwable $e) {
            self::$tiersCache = [];
        }
        return self::$tiersCache;
    }

    /** 全部等级（含停用，后台管理用；请求内缓存） */
    public static function allTiers(): array
    {
        if (self::$allTiersCache !== null) {
            return self::$allTiersCache;
        }
        self::ensureTable();
        if (!self::$tableReady) {
            return self::$allTiersCache = [];
        }
        try {
            $rows = Database::query("SELECT * FROM " . Database::table('multiuser_vip_tier') . " ORDER BY sort_order ASC, id ASC");
            self::$allTiersCache = is_array($rows) ? $rows : [];
        } catch (Throwable $e) {
            self::$allTiersCache = [];
        }
        return self::$allTiersCache;
    }

    /** 后台保存/增删后让缓存失效（同一请求内改完要立刻看到新值） */
    public static function flushCache(): void
    {
        self::$tiersCache    = null;
        self::$allTiersCache = null;
        self::$byIdCache     = [];
    }

    public static function tierById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        if (array_key_exists($id, self::$byIdCache)) {
            return self::$byIdCache[$id];
        }
        self::ensureTable();
        if (!self::$tableReady) {
            return null;
        }
        try {
            $row = Database::queryOne("SELECT * FROM " . Database::table('multiuser_vip_tier') . " WHERE id = ?", [$id]);
            self::$byIdCache[$id] = is_array($row) ? $row : null;
        } catch (Throwable $e) {
            return null;
        }
        return self::$byIdCache[$id];
    }

    /** 最低等级（普通用户兜底） */
    public static function lowestTier(): array
    {
        $tiers = self::tiers();
        if ($tiers) {
            return $tiers[0];
        }
        return ['id' => 0, 'name' => '普通用户', 'color' => '', 'perks' => '', 'sort_order' => 0, 'price_coin' => 0, 'price_cny' => 0];
    }

    /** 某用户的当前身份（vip_tier_id 无效或为 0 时回落到最低等级） */
    public static function tierOf(array $user): array
    {
        $tier = self::tierById((int)($user['vip_tier_id'] ?? 0));
        if ($tier && (int)$tier['enabled'] === 1) {
            return $tier;
        }
        return self::lowestTier();
    }

    /** 徽章 HTML（带等级色）。基础样式全部内联，保证在用户中心/站点头部/后台表格里都能正常显示 */
    public static function badgeHtml(array $tier, string $extraStyle = ''): string
    {
        $base = 'display:inline-flex;align-items:center;gap:4px;padding:2px 9px;border-radius:999px;'
              . 'font-size:12px;line-height:1.7;white-space:nowrap;vertical-align:middle;';
        $style = '';
        if (preg_match('/^#[0-9a-fA-F]{6}$/', (string)($tier['color'] ?? ''))) {
            $style = 'background:' . $tier['color'] . '1f;color:' . $tier['color'] . ';border:1px solid ' . $tier['color'] . '45;';
        } else {
            $style = 'background:#f3f4f6;color:#6b7280;border:1px solid #e5e7eb;';
        }
        return '<span class="mu-badge mu-b-vip" style="' . Security::eAttr($base . $style . $extraStyle) . '"><i class="ti ti-crown"></i> '
             . Security::e((string)($tier['name'] ?? '')) . '</span>';
    }

    /**
     * 能力校验（权限矩阵）：$cap 形如 site.submit / article.submit / site.claim
     * @return array{allow:bool,reason:string,tier:array,required:?array}
     */
    public static function capCheck(int $uid, string $cap): array
    {
        $me = Database::queryOne("SELECT * FROM " . Database::table('multiuser_users') . " WHERE id = ?", [$uid]);
        if (!$me) {
            return ['allow' => false, 'reason' => '用户不存在', 'tier' => self::lowestTier(), 'required' => null];
        }
        return self::capCheckUser($me, $cap);
    }

    /** 同 capCheck，但用户行已在手（省一次查询） */
    public static function capCheckUser(array $user, string $cap): array
    {
        $meTier    = self::tierOf($user);
        $cfgKey    = 'vip_cap_' . str_replace('.', '_', $cap);
        $required  = self::tierById((int)mu_config($cfgKey, '0'));
        if (!$required) {
            return ['allow' => true, 'reason' => '', 'tier' => $meTier, 'required' => null];
        }
        if ((int)$meTier['sort_order'] >= (int)$required['sort_order']) {
            return ['allow' => true, 'reason' => '', 'tier' => $meTier, 'required' => $required];
        }
        return [
            'allow'    => false,
            'reason'   => '该操作需要「' . $required['name'] . '」及以上身份，当前为「' . $meTier['name'] . '」',
            'tier'     => $meTier,
            'required' => $required,
        ];
    }

    /**
     * 认领站点扣费 + 权限（site_manage 发起认领前调用）
     * @return string ''=放行；其他 = 错误信息（直接透出给用户）
     */
    public static function claimApplyGate(array $user): string
    {
        if (!self::enabled()) {
            return '';
        }
        $check = self::capCheckUser($user, 'site.claim');
        if (!$check['allow']) {
            return $check['reason'];
        }
        $cost = (int)mu_config('vip_claim_coin', '0');
        if ($cost <= 0) {
            return '';
        }
        $wallet = MuModules::get('wallet');
        if (!$wallet instanceof MuWalletModule) {
            return '认领需要消耗 ' . $cost . ' 虚拟币，但钱包功能未开启，请联系管理员';
        }
        if (!$wallet->change((int)$user['id'], -$cost, 'vip_claim', '认领站点扣除')) {
            return '虚拟币余额不足（本次认领需 ' . $cost . ' 币），请先到「我的钱包」充值';
        }
        return '';
    }
}

// =====================================================================
//                            模块本体
// =====================================================================
class MuVipModule extends MuModule
{
    public $key = 'vip';
    public $title = '我的会员';
    public $icon = 'ti ti-crown';
    public $adminTitle = '会员等级';
    public $adminSwitch = '会员等级与权限';   // 关闭 = 权限矩阵失效 + 认领免费

    /** 价格展示文案 */
    private function priceText(array $tier): string
    {
        $coin = (int)$tier['price_coin'];
        $cny  = (float)$tier['price_cny'];
        $parts = [];
        if ($coin > 0) $parts[] = $coin . ' 虚拟币';
        if ($cny > 0)  $parts[] = '￥' . number_format($cny, 2);
        return $parts ? implode(' 或 ', $parts) : '仅限后台授予';
    }

    // ---------------- 前台：我的会员 ----------------
    public function render(array $user, array $get, string $sub = ''): string
    {
        $uid    = (int)$user['id'];
        $meTier = MuVip::tierOf($user);
        $tiers  = MuVip::tiers();
        $wallet = MuModules::get('wallet');
        $payOk  = class_exists('MuPay') && MuPay::enabled();
        $channels = $payOk ? MuPay::channels() : [];
        $flash  = '';
        if (isset($get['ok']))  $flash = '<div class="mu-msg mu-msg-ok"><i class="ti ti-circle-check"></i>' . Security::e(Security::cleanString($get['ok'], 200)) . '</div>';
        if (isset($get['err'])) $flash = '<div class="mu-msg mu-msg-err"><i class="ti ti-alert-circle"></i>' . Security::e(Security::cleanString($get['err'], 200)) . '</div>';

        ob_start();
        ?>
        <?= $flash ?>
        <div class="mu-card" style="background:linear-gradient(135deg,#667eea 0%,#764ba2 100%);color:#fff;border:none">
          <div class="mu-row-between">
            <div style="display:flex;align-items:center;gap:14px">
              <div style="width:52px;height:52px;border-radius:50%;background:rgba(255,255,255,.2);display:flex;align-items:center;justify-content:center;font-size:26px">
                <i class="ti ti-crown"></i>
              </div>
              <div>
                <div style="font-size:20px;font-weight:700"><?= Security::e((string)$meTier['name']) ?></div>
                <div style="font-size:13px;opacity:.85;margin-top:3px"><?= Security::e((string)($user['nickname'] !== '' ? $user['nickname'] : $user['username'])) ?> 的当前会员身份</div>
              </div>
            </div>
            <?php if ($wallet instanceof MuWalletModule): ?>
            <div style="text-align:right">
              <div style="font-size:22px;font-weight:700"><?= (int)$user['coin'] ?></div>
              <div style="font-size:12px;opacity:.85">虚拟币余额</div>
            </div>
            <?php endif; ?>
          </div>
          <?php if ((string)$meTier['perks'] !== ''): ?>
          <div style="margin-top:14px;font-size:13px;opacity:.92;white-space:pre-line"><?= Security::e((string)$meTier['perks']) ?></div>
          <?php endif; ?>
        </div>

        <div class="mu-card">
          <h2 style="font-size:17px;margin:0 0 4px"><i class="ti ti-arrow-up-circle"></i> 等级与升级</h2>
          <p class="mu-sub">升级立即生效；只能升级到更高身份，不能降级。虚拟币可在「我的钱包」充值。</p>
          <?php if (empty($tiers)): ?>
          <div class="mu-empty"><i class="ti ti-crown" style="font-size:36px"></i><p>站点暂未配置会员等级</p></div>
          <?php else: ?>
          <div class="mu-vip-grid">
            <?php foreach ($tiers as $t):
                $isCur   = (int)$t['id'] === (int)$meTier['id'];
                $isLower = (int)$t['sort_order'] <= (int)$meTier['sort_order'] && !$isCur;
                $coin    = (int)$t['price_coin'];
                $cny     = (float)$t['price_cny'];
            ?>
            <div class="mu-vip-card<?= $isCur ? ' mu-vip-cur' : '' ?>">
              <div class="mu-vip-name"><?= MuVip::badgeHtml($t) ?></div>
              <div class="mu-vip-price"><?= Security::e($this->priceText($t)) ?></div>
              <?php if ((string)$t['perks'] !== ''): ?>
              <div class="mu-vip-perks"><?= nl2br(Security::e((string)$t['perks'])) ?></div>
              <?php endif; ?>
              <?php if ($isCur): ?>
                <div class="mu-vip-state" style="color:#059669"><i class="ti ti-circle-check"></i> 当前身份</div>
              <?php elseif ($isLower): ?>
                <div class="mu-vip-state" style="color:#aaa"><i class="ti ti-lock"></i> 低于当前身份</div>
              <?php elseif ($coin > 0 && $wallet instanceof MuWalletModule): ?>
                <form method="POST" action="<?= Security::eAttr(mu_url('vip_buy_coin')) ?>" onsubmit="return confirm('确定花费 <?= $coin ?> 虚拟币升级到「<?= Security::eAttr((string)$t['name']) ?>」？')">
                  <?= Security::csrfField() ?>
                  <input type="hidden" name="tier_id" value="<?= (int)$t['id'] ?>">
                  <button type="submit" class="mu-btn mu-btn-sm" style="width:100%">币购升级</button>
                </form>
                <?php if ($cny > 0 && $payOk): ?><?= $this->cnyForm($t, $channels) ?><?php endif; ?>
              <?php elseif ($cny > 0 && $payOk): ?>
                <?= $this->cnyForm($t, $channels) ?>
              <?php else: ?>
                <div class="mu-vip-state" style="color:#aaa"><i class="ti ti-info-circle"></i> 请联系管理员开通</div>
              <?php endif; ?>
            </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
          <?php if (!$payOk && mu_config('pay_provider', 'none') !== 'none'): ?>
          <p style="font-size:12px;color:#d97706;margin:10px 0 0">人民币支付渠道未配置完整：<?= Security::e(MuPay::missingText()) ?></p>
          <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    /** 人民币直购小表单（多渠道时附渠道单选） */
    private function cnyForm(array $t, array $channels): string
    {
        $html = '<form method="POST" action="' . Security::eAttr(mu_url('vip_buy_cny')) . '" style="margin-top:6px" onsubmit="return confirm(\'确定按 ￥' . number_format((float)$t['price_cny'], 2) . ' 购买「' . Security::eAttr((string)$t['name']) . '」？\')">';
        $html .= Security::csrfField();
        $html .= '<input type="hidden" name="tier_id" value="' . (int)$t['id'] . '">';
        if (count($channels) > 1) {
            $html .= '<div style="display:flex;gap:10px;font-size:12px;color:#666;margin-bottom:6px">';
            foreach ($channels as $ch => $label) {
                $html .= '<label style="display:inline-flex;align-items:center;gap:4px;cursor:pointer"><input type="radio" name="channel" value="' . Security::eAttr($ch) . '" checked>' . Security::e($label) . '</label>';
            }
            $html .= '</div>';
        } else {
            $html .= '<input type="hidden" name="channel" value="' . Security::eAttr((string)array_key_first($channels)) . '">';
        }
        $html .= '<button type="submit" class="mu-btn mu-btn-sm mu-btn-ghost" style="width:100%"><i class="ti ti-shopping-cart"></i> 人民币购买</button>';
        return $html . '</form>';
    }

    // ---------------- POST：购买 ----------------
    public function post(array $user, string $sub, array $post): bool
    {
        $uid  = (int)$user['id'];
        $tier = MuVip::tierById((int)($post['tier_id'] ?? 0));
        if (!$tier || (int)$tier['enabled'] !== 1) {
            redirect(mu_url('vip', ['err' => '等级不存在或已停用']));
        }
        $meTier = MuVip::tierOf($user);
        if ((int)$tier['sort_order'] <= (int)$meTier['sort_order']) {
            redirect(mu_url('vip', ['err' => '只能升级到更高的会员身份']));
        }

        if ($sub === 'buy_coin') {
            $wallet = MuModules::get('wallet');
            if (!$wallet instanceof MuWalletModule) {
                redirect(mu_url('vip', ['err' => '钱包功能未开启，无法使用虚拟币购买']));
            }
            $coin = (int)$tier['price_coin'];
            if ($coin <= 0) {
                redirect(mu_url('vip', ['err' => '该等级不支持虚拟币购买']));
            }
            if (!$wallet->change($uid, -$coin, 'vip_buy', '升级会员「' . $tier['name'] . '」')) {
                redirect(mu_url('vip', ['err' => '虚拟币余额不足（需 ' . $coin . ' 币），请先充值']));
            }
            $this->grant($uid, (int)$tier['id']);
            redirect(mu_url('vip', ['ok' => '升级成功，欢迎成为「' . $tier['name'] . '」']));
        }

        if ($sub === 'buy_cny') {
            if (!class_exists('MuPay') || !MuPay::enabled()) {
                redirect(mu_url('vip', ['err' => '人民币支付未配置完整，请联系管理员']));
            }
            $amount = (float)$tier['price_cny'];
            if ($amount <= 0) {
                redirect(mu_url('vip', ['err' => '该等级不支持人民币直购']));
            }
            $channel = Security::cleanString($post['channel'] ?? '', 20);
            $res = MuPay::createVipOrder($uid, $amount, $channel, (int)$tier['id']);
            if (!$res['ok'] || !$res['order']) {
                redirect(mu_url('vip', ['err' => $res['msg']]));
            }
            $pay = MuPay::buildPay($res['order']);
            if (!$pay['ok']) {
                redirect(mu_url('vip', ['err' => $pay['msg']]));
            }
            if ($pay['type'] === 'redirect') {
                redirect($pay['url']);
            }
            // html：自动提交表单页（支付宝）
            mu_layout('正在跳转支付', '<div class="mu-card" style="text-align:center;max-width:460px;margin:40px auto">
                <div class="mu-spin"></div>
                <h2 style="margin:0 0 6px">正在前往支付…</h2>
                <p class="mu-sub" style="color:#999;font-size:13px">订单号 ' . Security::e($res['order']['order_no']) . '，金额 ￥' . number_format((float)$res['order']['amount'], 2) . '</p>
                ' . $pay['html'] . '
                <div style="margin-top:14px"><a href="' . mu_url('vip') . '" style="color:#888;font-size:13px">取消并返回会员页</a></div>
            </div>');
            exit;
        }
        return false;
    }

    /** 授予身份 */
    private function grant(int $uid, int $tierId): void
    {
        Database::execute("UPDATE " . Database::table('multiuser_users') . " SET vip_tier_id = ? WHERE id = ?", [$tierId, $uid]);
        Plugin::hook('mu_vip_changed', [['user_id' => $uid, 'tier_id' => $tierId]]);
    }

    // ---------------- 后台：等级管理 + 权限设置 ----------------
    public function adminTabs(): array
    {
        return [
            ['key' => 'vip',       'title' => '会员等级', 'html' => $this->adminTiersHtml()],
            ['key' => 'vip_perm',  'title' => '会员权限', 'html' => $this->adminPermHtml()],
        ];
    }

    private function adminTiersHtml(): string
    {
        $tiers = MuVip::allTiers();
        // 各等级用户数（vip_tier_id=0 视为最低等级）
        $counts = [];
        try {
            $rows = Database::query(
                "SELECT vip_tier_id AS tid, COUNT(*) AS cnt FROM " . Database::table('multiuser_users') . " GROUP BY vip_tier_id"
            );
            foreach ((array)$rows as $r) {
                $counts[(int)$r['tid']] = (int)$r['cnt'];
            }
            $lowest = MuVip::lowestTier();
            $counts[(int)$lowest['id']] = ($counts[(int)$lowest['id']] ?? 0) + ($counts[0] ?? 0);
        } catch (Throwable $e) {
            $counts = [];
        }
        ob_start();
        ?>
        <div class="card" style="margin-bottom:16px">
          <div class="card-header"><span class="card-title">会员等级管理</span></div>
          <div style="padding:16px 20px 20px">
            <p class="form-help" style="margin:0 0 14px">
                排序小的为低等级（普通用户为 0），权限按排序比较高低；虚拟币价 / 人民币价填 0 表示不支持该方式购买（仅后台手动授予）。
                用户升级 = 授予对应身份；支付成功（人民币单）或扣币成功（虚拟币）后立即生效。
            </p>
            <form method="POST" action="/admin/plugin.php?p=multiuser">
              <?= Security::csrfField() ?>
              <input type="hidden" name="action" value="vip_tiers_save">
              <div style="overflow-x:auto">
              <table class="table" style="width:100%;border-collapse:collapse;font-size:13px">
                <thead><tr style="background:#f8f9fa">
                  <th style="padding:8px;border:1px solid #e9ecef">名称</th>
                  <th style="padding:8px;border:1px solid #e9ecef">虚拟币价</th>
                  <th style="padding:8px;border:1px solid #e9ecef">人民币价(元)</th>
                  <th style="padding:8px;border:1px solid #e9ecef">徽章色</th>
                  <th style="padding:8px;border:1px solid #e9ecef">排序</th>
                  <th style="padding:8px;border:1px solid #e9ecef">用户(人)</th>
                  <th style="padding:8px;border:1px solid #e9ecef">启用</th>
                  <th style="padding:8px;border:1px solid #e9ecef">权益说明（每行一条）</th>
                  <th style="padding:8px;border:1px solid #e9ecef">操作</th>
                </tr></thead>
                <tbody>
                <?php foreach ($tiers as $t): ?>
                <tr>
                  <td style="padding:6px;border:1px solid #e9ecef"><input type="text" class="form-input" name="tier[<?= (int)$t['id'] ?>][name]" value="<?= Security::eAttr($t['name']) ?>" required style="min-width:90px"></td>
                  <td style="padding:6px;border:1px solid #e9ecef"><input type="number" class="form-input" name="tier[<?= (int)$t['id'] ?>][price_coin]" value="<?= (int)$t['price_coin'] ?>" min="0" style="width:100px"></td>
                  <td style="padding:6px;border:1px solid #e9ecef"><input type="number" step="0.01" class="form-input" name="tier[<?= (int)$t['id'] ?>][price_cny]" value="<?= Security::eAttr(number_format((float)$t['price_cny'], 2, '.', '')) ?>" min="0" style="width:100px"></td>
                  <td style="padding:6px;border:1px solid #e9ecef"><input type="color" name="tier[<?= (int)$t['id'] ?>][color]" value="<?= Security::eAttr(preg_match('/^#[0-9a-fA-F]{6}$/', (string)$t['color']) ? $t['color'] : '#94a3b8') ?>" style="width:44px;height:32px;padding:2px;cursor:pointer"></td>
                  <td style="padding:6px;border:1px solid #e9ecef"><input type="number" class="form-input" name="tier[<?= (int)$t['id'] ?>][sort_order]" value="<?= (int)$t['sort_order'] ?>" style="width:80px"></td>
                  <td style="padding:6px;border:1px solid #e9ecef;text-align:center"><?= (int)($counts[(int)$t['id']] ?? 0) ?></td>
                  <td style="padding:6px;border:1px solid #e9ecef;text-align:center"><input type="checkbox" name="tier[<?= (int)$t['id'] ?>][enabled]" value="1" <?= (int)$t['enabled'] === 1 ? 'checked' : '' ?>></td>
                  <td style="padding:6px;border:1px solid #e9ecef"><textarea class="form-textarea" name="tier[<?= (int)$t['id'] ?>][perks]" rows="2" style="min-width:200px;font-size:12px"><?= Security::e($t['perks']) ?></textarea></td>
                  <td style="padding:6px;border:1px solid #e9ecef;white-space:nowrap">
                    <?php /* 删除按钮必须是**同一个表单内**的具名 submit 按钮：
                       HTML 不允许 form 嵌套，套一层内层 <form> 会被浏览器直接丢弃，
                       那些隐藏域会并进外层表单 —— 点「保存」时 PHP 取到最后一个 action（=删除），
                       结果就是「保存一次删掉一个」。这里用 name=del_id 区分动作。 */ ?>
                    <button type="submit" name="del_id" value="<?= (int)$t['id'] ?>" formnovalidate
                            class="btn btn-sm" style="color:#ef4444"
                            onclick="return confirm('确定删除「<?= Security::eAttr($t['name']) ?>」？其下用户将回落为最低等级')">删除</button>
                  </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
              </div>
              <div style="margin-top:14px"><button class="btn btn-primary"><i class="ti ti-device-floppy"></i> 保存全部等级</button></div>
            </form>

            <form method="POST" action="/admin/plugin.php?p=multiuser" style="display:flex;gap:10px;align-items:flex-end;margin-top:18px;flex-wrap:wrap;border-top:1px dashed #e9ecef;padding-top:16px">
              <?= Security::csrfField() ?>
              <input type="hidden" name="action" value="vip_tier_add">
              <div class="form-group" style="margin:0"><label>新增等级名称</label><input type="text" name="name" class="form-input" required placeholder="如：铂金会员" style="width:160px"></div>
              <div class="form-group" style="margin:0"><label>排序</label><input type="number" name="sort_order" class="form-input" value="<?= count($tiers) ?>" style="width:90px"></div>
              <button class="btn"><i class="ti ti-plus"></i> 新增等级</button>
            </form>
          </div>
        </div>
        <?php
        return ob_get_clean();
    }

    private function adminPermHtml(): string
    {
        $tiers  = MuVip::tiers();
        $caps   = [
            'site_submit'    => ['label' => '提交站点', 'cap' => 'site.submit',    'desc' => '前台「提交站点」入口需要的最低身份（含提交审核页）'],
            'article_submit' => ['label' => '发表文章', 'cap' => 'article.submit', 'desc' => '用户中心「发表文章 / 文章管理」需要的最低身份（文章插件投稿闸门）'],
            'site_claim'     => ['label' => '认领站点', 'cap' => 'site.claim',     'desc' => '发起「认领已有站点」需要的最低身份'],
        ];
        $claimCoin = (int)mu_config('vip_claim_coin', '0');
        ob_start();
        ?>
        <div class="card" style="margin-bottom:16px">
          <div class="card-header"><span class="card-title">会员权限矩阵</span></div>
          <div style="padding:16px 20px 20px">
            <p class="form-help" style="margin:0 0 14px">每个动作可设置「最低需要哪个会员身份」，选「不限制」则所有登录用户可用；判定按等级排序比较（不低于所选等级即可）。</p>
            <form method="POST" action="/admin/plugin.php?p=multiuser">
              <?= Security::csrfField() ?>
              <input type="hidden" name="action" value="vip_perm_save">
              <?php foreach ($caps as $key => $c):
                  $cur = (int)mu_config('vip_cap_' . $key, '0');
              ?>
              <div class="form-group">
                <label><i class="ti ti-shield-check"></i> <?= Security::e($c['label']) ?>（<code><?= Security::e($c['cap']) ?></code>）</label>
                <select class="form-input" name="cap_<?= Security::eAttr($key) ?>" style="max-width:280px">
                  <option value="0" <?= $cur === 0 ? 'selected' : '' ?>>不限制（所有登录用户）</option>
                  <?php foreach ($tiers as $t): ?>
                  <option value="<?= (int)$t['id'] ?>" <?= $cur === (int)$t['id'] ? 'selected' : '' ?>><?= Security::e((string)$t['name']) ?> 及以上</option>
                  <?php endforeach; ?>
                </select>
                <div class="form-help"><?= Security::e($c['desc']) ?></div>
              </div>
              <?php endforeach; ?>
              <div class="form-group">
                <label><i class="ti ti-coin"></i> 认领站点消耗虚拟币（每次）</label>
                <input type="number" class="form-input" name="vip_claim_coin" value="<?= $claimCoin ?>" min="0" style="max-width:160px">
                <div class="form-help">发起一次认领申请扣除的虚拟币数量，<b>0 = 免费认领</b>；发起时即扣费，审核不通过不退币（防恶意刷认领）。需要「虚拟币」模块开启。</div>
              </div>
              <button class="btn btn-primary"><i class="ti ti-device-floppy"></i> 保存权限设置</button>
            </form>
          </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public function adminPost(string $action, array $post): bool
    {
        if ($action === 'vip_tiers_save') {
            $rows = is_array($post['tier'] ?? null) ? $post['tier'] : [];
            $tbl  = Database::table('multiuser_vip_tier');
            foreach ($rows as $id => $row) {
                $id = (int)$id;
                if ($id <= 0 || !is_array($row)) {
                    continue;
                }
                $name  = Security::cleanString($row['name'] ?? '', 50);
                if ($name === '') {
                    continue;
                }
                $coin  = max(0, (int)($row['price_coin'] ?? 0));
                $cny   = max(0, round((float)($row['price_cny'] ?? 0), 2));
                $color = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($row['color'] ?? '')) ? (string)$row['color'] : '';
                $perks = Security::cleanString($row['perks'] ?? '', 500);
                $sort  = (int)($row['sort_order'] ?? 0);
                $on    = !empty($row['enabled']) ? 1 : 0;
                Database::execute(
                    "UPDATE {$tbl} SET name=?, price_coin=?, price_cny=?, color=?, perks=?, sort_order=?, enabled=? WHERE id=?",
                    [$name, $coin, $cny, $color, $perks, $sort, $on, $id]
                );
            }
            // 行内「删除」与「保存」共用一个表单（HTML 不允许 form 嵌套），
            // 靠具名 submit 按钮 name=del_id 区分：先保存所有行，再删掉被点的那一行。
            $delId = (int)($post['del_id'] ?? 0);
            if ($delId > 0) {
                Database::execute("UPDATE " . Database::table('multiuser_users') . " SET vip_tier_id = 0 WHERE vip_tier_id = ?", [$delId]);
                Database::execute("DELETE FROM {$tbl} WHERE id = ?", [$delId]);
                MuVip::flushCache();
                redirect('/admin/plugin.php?p=multiuser&tab=vip&ok=' . urlencode('已保存，并删除所选等级（其下用户已回落为最低等级）'));
            }
            MuVip::flushCache();
            redirect('/admin/plugin.php?p=multiuser&tab=vip&ok=' . urlencode('会员等级已保存'));
        }

        if ($action === 'vip_tier_add') {
            $name = Security::cleanString($post['name'] ?? '', 50);
            $sort = (int)($post['sort_order'] ?? 0);
            if ($name !== '') {
                Database::execute(
                    "INSERT INTO " . Database::table('multiuser_vip_tier') . " (name, sort_order, enabled) VALUES (?,?,1)",
                    [$name, $sort]
                );
            }
            MuVip::flushCache();
            redirect('/admin/plugin.php?p=multiuser&tab=vip&ok=' . urlencode('等级已新增，请补充价格与权益'));
        }

        // 兼容仍停留在旧版页面（浏览器缓存了旧 HTML）的删除请求
        if ($action === 'vip_tier_del') {
            $id = (int)($post['id'] ?? 0);
            if ($id > 0) {
                // 该身份下的用户回落为普通用户（vip_tier_id=0）
                Database::execute("UPDATE " . Database::table('multiuser_users') . " SET vip_tier_id = 0 WHERE vip_tier_id = ?", [$id]);
                Database::execute("DELETE FROM " . Database::table('multiuser_vip_tier') . " WHERE id = ?", [$id]);
            }
            MuVip::flushCache();
            redirect('/admin/plugin.php?p=multiuser&tab=vip&ok=' . urlencode('等级已删除'));
        }

        if ($action === 'vip_perm_save') {
            Plugin::setConfig('multiuser', 'vip_cap_site_submit',    (string)max(0, (int)($post['cap_site_submit'] ?? 0)));
            Plugin::setConfig('multiuser', 'vip_cap_article_submit', (string)max(0, (int)($post['cap_article_submit'] ?? 0)));
            Plugin::setConfig('multiuser', 'vip_cap_site_claim',     (string)max(0, (int)($post['cap_site_claim'] ?? 0)));
            Plugin::setConfig('multiuser', 'vip_claim_coin',         (string)max(0, (int)($post['vip_claim_coin'] ?? 0)));
            redirect('/admin/plugin.php?p=multiuser&tab=vip_perm&ok=' . urlencode('会员权限已保存'));
        }
        return false;
    }

    /** 启动：挂能力决策过滤器（权限矩阵生效点）+ 后台用户列表插槽 */
    public function boot(): void
    {
        Plugin::addFilter('mu_user_can', function ($decision, $ctx) {
            $cap = (string)($ctx['cap'] ?? '');
            if ($cap === '' || !MuVip::enabled()) {
                return $decision; // 不相关能力 / 模块关闭：不干预
            }
            // 只接管本模块声明的三个动作，其余能力（评论/上传等）交还给其他插件
            if (!in_array($cap, ['site.submit', 'article.submit', 'site.claim'], true)) {
                return $decision;
            }
            $uid  = (int)($ctx['uid'] ?? 0);
            $user = Database::queryOne("SELECT * FROM " . Database::table('multiuser_users') . " WHERE id = ?", [$uid]);
            if (!$user) {
                return $decision;
            }
            $check = MuVip::capCheckUser($user, $cap);
            if (!$check['allow']) {
                $decision['allow']  = false;
                $decision['reason'] = $check['reason'];
            }
            return $decision;
        }, 30);

        // 前台「提交站点」API 闸门：达到权限矩阵要求的身份才允许提交（未登录交回站点自己的设置）
        Plugin::addFilter('site_submit_allow', function ($gate, $ctx) {
            if (!MuVip::enabled()) {
                return $gate;
            }
            $uid = (int)($ctx['uid'] ?? 0);
            if ($uid <= 0) {
                return $gate;
            }
            $check = MuVip::capCheck($uid, 'site.submit');
            if (!$check['allow']) {
                $gate['allow']  = false;
                $gate['reason'] = $check['reason'];
            }
            return $gate;
        }, 30);

        // —— 后台「用户管理」：会员身份列 + 行内调整（全部走插槽，不侵入 admin.php） ——
        Plugin::registerHook('mu_admin_user_table_head', function () {
            echo '<th>会员身份</th>';
        }, 10);

        Plugin::registerHook('mu_admin_user_table_row', function ($ctx) {
            $u = $ctx['user'] ?? null;
            if (!is_array($u)) {
                return;
            }
            echo '<td>' . MuVip::badgeHtml(MuVip::tierOf($u)) . '</td>';
        }, 10);

        Plugin::registerHook('mu_admin_user_row_actions', function ($ctx) {
            $u = $ctx['user'] ?? null;
            if (!is_array($u)) {
                return;
            }
            $tiers = MuVip::tiers();
            if (!$tiers) {
                return;
            }
            $curId = (int)($u['vip_tier_id'] ?? 0);
            if ($curId === 0) {
                $curId = (int)MuVip::lowestTier()['id'];
            }
            ?>
            <form method="POST" action="/admin/plugin.php?p=multiuser&tab=users" style="display:inline">
              <?= Security::csrfField() ?>
              <input type="hidden" name="action" value="vip_set_tier">
              <input type="hidden" name="uid" value="<?= (int)$u['id'] ?>">
              <select name="tier_id" class="form-input" style="width:auto;display:inline-block;padding:4px 6px;font-size:12px;vertical-align:middle" title="会员身份">
                <?php foreach ($tiers as $t): ?>
                <option value="<?= (int)$t['id'] ?>" <?= (int)$t['id'] === $curId ? 'selected' : '' ?>><?= Security::e((string)$t['name']) ?></option>
                <?php endforeach; ?>
              </select>
              <button type="submit" class="btn" title="保存会员身份">设为</button>
            </form>
            <?php
        }, 10);

        Plugin::addFilter('mu_admin_action_vip_set_tier', function ($result, $ctx) {
            if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
                return $result;
            }
            $uid    = (int)($_POST['uid'] ?? 0);
            $tierId = (int)($_POST['tier_id'] ?? 0);
            $tier   = MuVip::tierById($tierId);
            if ($uid > 0 && $tier && (int)$tier['enabled'] === 1) {
                Database::execute("UPDATE " . Database::table('multiuser_users') . " SET vip_tier_id = ? WHERE id = ?", [$tierId, $uid]);
                Plugin::hook('mu_vip_changed', [['user_id' => $uid, 'tier_id' => $tierId, 'by' => 'admin']]);
                redirect('/admin/plugin.php?p=multiuser&tab=users&ok='
                    . urlencode('已将该用户设为「' . $tier['name'] . '」'));
            }
            redirect('/admin/plugin.php?p=multiuser&tab=users&err=' . urlencode('设置失败：等级不存在或已停用'));
        }, 10);
    }
}

MuModules::register(new MuVipModule());
