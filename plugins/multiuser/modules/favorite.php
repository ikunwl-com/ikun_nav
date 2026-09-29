<?php
/**
 * 模块：收藏（favorite）
 * - favorite 表按 (用户,类型,目标ID) 唯一，收藏站点时快照标题/链接
 * - **不自动往主题里注入按钮**（2026-09-19 按站长要求移除 after_content 注入）。
 *   主题想放收藏按钮，在需要的位置自己插入一行（见 mu_favorite_button() 注释）。
 * - 预留 article 类型：以后文章插件可直接调用 toggle() 收藏文章
 */

if (!defined('APP_VERSION')) die('Forbidden');

class MuFavoriteModule extends MuModule
{
    public $key = 'favorite';
    public $title = '我的收藏';
    public $icon = 'ti ti-star';
    public $adminSwitch = '收藏';

    public function isFavorite(int $uid, string $type, int $targetId): bool
    {
        return (bool)Database::scalar(
            "SELECT COUNT(*) FROM " . Database::table('multiuser_favorite') . " WHERE user_id=? AND target_type=? AND target_id=?",
            [$uid, $type, $targetId]
        );
    }

    /**
     * 切换收藏；返回收藏后的状态（true=已收藏，false=已取消）
     */
    public function toggle(int $uid, string $type, int $targetId, string $title, string $url): bool
    {
        if ($uid <= 0 || $targetId <= 0) return false;
        $t = Database::table('multiuser_favorite');
        if ($this->isFavorite($uid, $type, $targetId)) {
            Database::execute("DELETE FROM {$t} WHERE user_id=? AND target_type=? AND target_id=?", [$uid, $type, $targetId]);
            return false;
        }
        Database::execute(
            "INSERT INTO {$t} (user_id,target_type,target_id,title,url,fav_group) VALUES (?,?,?,?,?,'默认')",
            [$uid, $type, $targetId, $title, $url]
        );
        return true;
    }

    /** 收藏按钮的公共样式与行为脚本（每页只注入一次） */
    public static function assetHtml(): string
    {
        static $done = false;
        if ($done) return '';
        $done = true;
        return <<<HTML
<style>
/* 行为层：只管图标切换。外观完全交给主题的 class（或 .mu-fav-plain），
   这里不写 padding/border/background，避免盖过主题样式 */
.mu-fav-btn{cursor:pointer;text-decoration:none}
.mu-fav-btn .mu-fav-on{display:none}
.mu-fav-btn.is-faved .mu-fav-off{display:none}
.mu-fav-btn.is-faved .mu-fav-on{display:inline-block}
/* 外观层：主题没传 class 时才生效 */
.mu-fav-plain{display:inline-flex;align-items:center;gap:7px;padding:9px 18px;border-radius:10px;
  font-size:14px;font-weight:600;border:1px solid #e5e7eb;background:#fff;color:#555;
  font-family:inherit;line-height:1;transition:all .2s}
.mu-fav-plain:hover{border-color:#667eea;color:#667eea}
.mu-fav-plain.is-faved{background:#fff7ed;border-color:#fdba74;color:#c2410c}
</style>
<script>
(function(){
  if (window.__muFavBound) return; window.__muFavBound = true;
  function setFav(btn, faved){
    btn.classList.toggle('is-faved', faved);
    btn.setAttribute('data-faved', faved ? '1' : '0');
    var t = btn.querySelector('[data-fav-text]');
    if (t) t.textContent = faved ? '已收藏' : '收藏';
  }
  document.addEventListener('click', function(e){
    var btn = e.target.closest ? e.target.closest('.mu-fav-btn') : null;
    if (!btn || btn.tagName === 'A') return;
    var form = btn.closest('form');
    if (!form) return;
    e.preventDefault();
    var fd = new FormData(form);
    fd.set('ajax', '1');
    fetch(form.getAttribute('action'), {method:'POST', body:fd, credentials:'same-origin'})
      .then(function(r){ return r.json(); })
      .then(function(d){
        if (!d || d.success !== true) throw new Error('bad');
        setFav(btn, !!d.faved);
      })
      .catch(function(){ form.submit(); });   // AJAX 不可用 → 整页提交，结果一致
  });
})();
</script>
HTML;
    }

    /**
     * 主题插入收藏按钮用（本插件**不会**自动往主题里注入任何东西）
     *
     * 用法（站点详情页，放在你想放的位置）：
     *   <?php if (function_exists('mu_favorite_button')) echo mu_favorite_button($site); ?>
     * 想直接套用主题已有按钮的样式，把 class 传进去：
     *   <?= mu_favorite_button($site, 'btn-refresh') ?>
     * 文章详情页（文章插件接入后）：
     *   mu_favorite_button(['id' => $articleId, 'type' => 'article', 'title' => $title, 'url' => $url])
     *
     * 行为：未登录 → 「收藏」点击后跳登录并回跳本页；
     *       已登录 → 显示 收藏 / 已收藏，点击 AJAX 切换（无需刷新），AJAX 失败自动回退整页提交。
     */
    public function buttonHtml(array $target, string $class = ''): string
    {
        $type = (string)($target['type'] ?? 'site');
        if (!in_array($type, ['site', 'article'], true)) {
            $type = 'site';
        }
        $id = (int)($target['id'] ?? 0);
        if ($id <= 0) {
            return '';
        }

        $uid  = MultiUser::id();
        $back = (string)($_SERVER['REQUEST_URI'] ?? '/');
        if ($back === '' || $back[0] !== '/' || strpos($back, '//') === 0) {
            $back = '/';
        }

        $title = (string)($target['title'] ?? '');
        $url   = (string)($target['url'] ?? '');
        if ($type === 'site') {
            // 站点以库里数据为准，防篡改快照
            $s = Database::queryOne("SELECT name,url FROM " . Database::table('sites') . " WHERE id=?", [$id]);
            if ($s) {
                $title = $s['name'];
                $url   = $s['url'];
            }
        }

        $star = '<svg width="16" height="16" viewBox="0 0 24 24" stroke-width="2"'
              . ' stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">'
              . '<path d="M12 17.75l-6.172 3.245l1.179 -6.873l-5 -4.867l6.9 -1l3.086 -6.253l3.086 6.253l6.9 1l-5 4.867l1.179 6.873z"/></svg>';
        $starOn = '<svg class="mu-fav-on" width="16" height="16" viewBox="0 0 24 24"'
                . ' fill="currentColor" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'
                . '<path d="M12 17.75l-6.172 3.245l1.179 -6.873l-5 -4.867l6.9 -1l3.086 -6.253l3.086 6.253l6.9 1l-5 4.867l1.179 6.873z"/></svg>';

        $cls = 'mu-fav-btn' . ($class !== '' ? ' ' . $class : ' mu-fav-plain');
        $asset = self::assetHtml();

        if ($uid <= 0) {
            return $asset . '<a class="' . $cls . '" href="' . Security::eAttr(mu_url('login', ['redirect' => $back])) . '">'
                 . $star . '<span data-fav-text>收藏</span></a>';
        }

        $faved = $this->isFavorite($uid, $type, $id);
        return $asset
            . '<form method="POST" action="' . Security::eAttr(mu_url('favorite_toggle')) . '" style="display:inline-flex;margin:0">'
            . Security::csrfField()
            . '<input type="hidden" name="type" value="' . Security::eAttr($type) . '">'
            . '<input type="hidden" name="id" value="' . $id . '">'
            . '<input type="hidden" name="title" value="' . Security::eAttr($title) . '">'
            . '<input type="hidden" name="url" value="' . Security::eAttr($url) . '">'
            . '<input type="hidden" name="redirect" value="' . Security::eAttr($back) . '">'
            . '<button type="submit" class="' . $cls . ($faved ? ' is-faved' : '') . '" data-faved="' . ($faved ? '1' : '0') . '">'
            . '<span class="mu-fav-off">' . $star . '</span>' . $starOn
            . '<span data-fav-text>' . ($faved ? '已收藏' : '收藏') . '</span>'
            . '</button></form>';
    }

    public function boot(): void
    {
        // 2026-09-19：移除 after_content 自动注入 —— 按站长要求，插件不再自动往主题里插东西。
        // 主题自己在需要的位置调用 mu_favorite_button()（见上方注释与 README「主题接入」）。
    }

    public function render(array $user, array $get, string $sub = ''): string
    {
        $uid = (int)$user['id'];
        $page = max(1, (int)($get['page'] ?? 1));
        $perPage = 20;
        $offset = ($page - 1) * $perPage;
        $list = Database::query(
            "SELECT * FROM " . Database::table('multiuser_favorite') . " WHERE user_id=? ORDER BY id DESC LIMIT {$perPage} OFFSET {$offset}", [$uid]
        );
        $total = (int)Database::scalar("SELECT COUNT(*) FROM " . Database::table('multiuser_favorite') . " WHERE user_id=?", [$uid]);

        ob_start();
        ?>
        <div class="mu-card">
          <h2 style="font-size:17px;margin:0 0 14px">我的收藏（<?= $total ?>）</h2>
          <?php if (empty($list)): ?>
            <div class="mu-empty"><i class="ti ti-star" style="font-size:36px"></i><p>还没有收藏内容，去站点详情页点“收藏本站”吧</p></div>
          <?php else: ?>
            <?php foreach ($list as $f): ?>
              <div style="display:flex;align-items:center;gap:12px;padding:11px 0;border-bottom:1px solid #f3f4f6">
                <i class="ti ti-star" style="color:#f59e0b"></i>
                <div style="flex:1;min-width:0">
                  <a href="<?= Security::eAttr($f['url'] ?: '#') ?>" target="_blank" style="font-weight:600;text-decoration:none;color:#333">
                      <?= Security::e($f['title'] ?: '未命名') ?>
                  </a>
                  <div style="color:#aaa;font-size:12px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= Security::e($f['url']) ?></div>
                </div>
                <span class="mu-badge mu-b-pending"><?= $f['target_type'] === 'site' ? '站点' : '文章' ?></span>
                <form method="POST" action="<?= mu_url('favorite_toggle') ?>" style="margin:0">
                    <?= Security::csrfField() ?>
                    <input type="hidden" name="type" value="<?= Security::eAttr($f['target_type']) ?>">
                    <input type="hidden" name="id" value="<?= (int)$f['target_id'] ?>">
                    <button class="mu-btn mu-btn-sm mu-btn-ghost" style="width:auto">取消收藏</button>
                </form>
              </div>
            <?php endforeach; ?>
            <?= $this->pager($total, $page, $perPage, mu_url('favorite')) ?>
          <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    public function post(array $user, string $sub, array $post): bool
    {
        if ($sub !== 'toggle') return false;
        $uid = (int)$user['id'];
        $type = (string)($post['type'] ?? 'site');
        if (!in_array($type, ['site', 'article'], true)) {
            $type = 'site';
        }
        $id = (int)($post['id'] ?? 0);

        $title = Security::cleanString($post['title'] ?? '', 150);
        $url = Security::cleanString($post['url'] ?? '', 255);
        // site 类型以库里数据为准，防篡改快照
        if ($type === 'site') {
            $s = Database::queryOne("SELECT name,url FROM " . Database::table('sites') . " WHERE id=?", [$id]);
            if ($s) { $title = $s['name']; $url = $s['url']; }
        }
        $faved = $this->toggle($uid, $type, $id, $title, $url);

        // AJAX 调用（mu_favorite_button 的按钮默认走这里）：返回 JSON，不跳转
        if (($_POST['ajax'] ?? '') === '1') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => true,
                'faved'   => $faved,
                'message' => $faved ? '已收藏' : '已取消收藏',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $back = Security::cleanString($post['redirect'] ?? '', 255);
        if ($back !== '' && $back[0] === '/' && strpos($back, '//') !== 0) {
            redirect($back);
        }
        redirect(mu_url('favorite'));
        return true;
    }
}

MuModules::register(new MuFavoriteModule());

/**
 * 主题用的全局快捷函数（插件停用/模块关闭时不存在，主题务必配合 function_exists 使用）：
 *   <?php if (function_exists('mu_favorite_button')) echo mu_favorite_button($site, 'btn-refresh'); ?>
 */
if (!function_exists('mu_favorite_button')) {
    function mu_favorite_button(array $target, string $class = ''): string
    {
        $m = MuModules::get('favorite');
        return $m ? $m->buttonHtml($target, $class) : '';
    }
}
