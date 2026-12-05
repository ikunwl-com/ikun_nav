<?php
/**
 * iKun 主题内部辅助函数（header.php 引入一次）
 */
if (!function_exists('ik_cat_color')) {
    /** 当前页面类型：partial 各自 include，变量不共享，所以每处按页面变量重新判断 */
    function ik_page(array $v): string
    {
        if (isset($v['site'], $v['related'])) return 'site';
        if (isset($v['category'], $v['sort'])) return 'category';
        if (array_key_exists('keyword', $v)) return 'search';
        if (isset($v['needReview'])) return 'submit';
        if (isset($v['ranking'])) return 'home';
        return 'other';
    }

    /** 分类识别色：[浅色主题用（白字 ≥4.5:1）, 暗色主题用] */
    function ik_cat_color(int $catId): array
    {
        $p = [
            ['#b42318', '#f87171'], ['#6d28d9', '#a78bfa'], ['#be185d', '#f472b6'], ['#1d4ed8', '#60a5fa'],
            ['#0b7a6e', '#3cc4b2'], ['#9a3412', '#fb923c'], ['#4d7c0f', '#a3e635'], ['#334155', '#94a3b8'],
        ];
        return $p[abs($catId) % count($p)];
    }

    function ik_cc_style(int $catId): string
    {
        $c = ik_cat_color($catId);
        return '--cc:' . $c[0] . ';--ccL:' . $c[1];
    }

    function ik_no(int $id): string
    {
        return sprintf('No.%06d', $id);
    }

    function ik_site_url(array $s): string
    {
        return Theme::url('site', ['id' => (int)$s['id'], 'slug' => $s['category_slug'] ?? '']);
    }

    function ik_icon(string $name, int $size = 52): string
    {
        // 白字底色，8 个色都 ≥4.5:1
        $tones = ['#0b7a6e', '#9a3412', '#1d4ed8', '#6d28d9', '#b45309', '#be123c', '#047857', '#334155'];
        $color = $tones[abs(crc32($name)) % count($tones)];
        return '<span class="k-ic" style="width:' . $size . 'px;height:' . $size . 'px;font-size:' . (int)round($size / 2.3) . 'px;background:' . $color . '">'
            . htmlspecialchars(mb_strtoupper(mb_substr($name, 0, 1)), ENT_QUOTES, 'UTF-8') . '</span>';
    }

    function ik_spark(array $vals, int $w = 150, int $h = 30): string
    {
        $n = count($vals);
        if ($n < 2) {
            return '';
        }
        $max = max(1, max($vals));
        $pts = [];
        foreach (array_values($vals) as $i => $v) {
            $pts[] = round($i / ($n - 1) * $w, 1) . ',' . round($h - 3 - $v / $max * ($h - 6), 1);
        }
        $last = explode(',', end($pts));
        return '<svg class="k-spark" viewBox="0 0 ' . $w . ' ' . $h . '" width="' . $w . '" height="' . $h . '" aria-hidden="true">'
            . '<polyline fill="none" stroke="currentColor" stroke-width="1.6" points="' . implode(' ', $pts) . '"/>'
            . '<circle cx="' . $last[0] . '" cy="' . $last[1] . '" r="2.2" fill="currentColor"/></svg>';
    }

    /** 名次变化：正数上升，'new' 新上榜，没有快照时不显示 */
    function ik_mv($v): string
    {
        if ($v === null) {
            return '';
        }
        if ($v === 'new') {
            return '<b class="k-mv up" title="新上榜">新</b>';
        }
        $v = (int)$v;
        if ($v > 0) {
            return '<b class="k-mv up" title="较昨日上升 ' . $v . ' 名">↑' . $v . '</b>';
        }
        if ($v < 0) {
            return '<b class="k-mv dn" title="较昨日下降 ' . (-$v) . ' 名">↓' . (-$v) . '</b>';
        }
        return '<b class="k-mv eq" title="名次不变">–</b>';
    }

    /**
     * 站点卡片：大图标 + 名称 + 简介 + 标签；悬停浮层显示简介和 7 日点入
     * $nameHtml/$descHtml 传入时为已转义的高亮 HTML（搜索页用）
     */
    function ik_card(array $s, array $sparks = [], bool $featured = false, ?string $nameHtml = null, ?string $descHtml = null): string
    {
        $name   = (string)($s['name'] ?? '');
        $desc   = (string)($s['description'] ?? '');
        $domain = getDisplayDomain((string)($s['url'] ?? ''));
        $tags   = parseTags($s['tags'] ?? '[]');
        $e      = function ($t) { return htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8'); };
        $spark  = $sparks[(int)$s['id']] ?? null;

        $h  = '<a class="k-card' . ($featured ? ' fe' : '') . '" style="' . ik_cc_style((int)($s['category_id'] ?? 0)) . '" href="' . $e(ik_site_url($s)) . '" data-domain="' . $e($domain) . '">';
        $h .= ik_icon($name);
        $h .= '<span class="k-cb"><span class="k-card-title">' . ($nameHtml ?? $e($name)) . '</span>';
        $h .= '<span class="k-card-desc">' . ($descHtml ?? $e($desc !== '' ? $desc : $domain)) . '</span>';
        if (!empty($tags)) {
            $h .= '<span class="k-tag">' . $e($tags[0]) . '</span>';
        }
        $h .= '</span>';
        if ($featured) {
            $h .= '<b class="k-seal" title="站长推荐">荐</b>';
        }
        $h .= '<span class="k-pop" role="tooltip"><b>' . $e($name) . ' <small>' . $e($domain) . '</small></b>';
        if ($desc !== '') {
            $h .= '<span class="k-pop-d">' . $e($desc) . '</span>';
        }
        if (is_array($spark)) {
            $h .= '<span class="k-pop-s"><span>近 7 天点入 ' . (int)array_sum($spark) . '</span>' . ik_spark($spark) . '</span>';
        }
        $h .= '</span></a>';
        return $h;
    }

    function ik_cards(array $sites, array $sparks = [], array $featuredIds = []): string
    {
        $out = '';
        foreach ($sites as $s) {
            $out .= ik_card($s, $sparks, in_array((int)$s['id'], $featuredIds, true));
        }
        return $out;
    }
}
