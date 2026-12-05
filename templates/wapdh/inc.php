<?php
/**
 * wapdh 主题辅助函数
 *
 * 这个主题只输出文字：条目 = 名称 + 域名，没有任何图标或图片资源，
 * 所以下面这些函数都只负责拼文本，不做样式上的花活。
 * header.php / footer.php / 各页面都会 require 一次，函数统一包在 function_exists 里防重定义。
 */
if (!function_exists('w_page')) {

    /** 当前页面类型：partial 各自 include，变量不共享，按页面变量反推 */
    function w_page(array $v)
    {
        if (isset($v['site'], $v['related'])) return 'site';
        if (isset($v['category'], $v['sort'])) return 'category';
        if (array_key_exists('keyword', $v)) return 'search';
        if (isset($v['needReview'])) return 'submit';
        if (isset($v['ranking'])) return 'home';
        return 'other';
    }

    /** 站点详情链接（带分类 slug，伪静态下更友好） */
    function w_url(array $s)
    {
        return Theme::url('site', [
            'id'   => (int)($s['id'] ?? 0),
            'slug' => $s['category_slug'] ?? '',
        ]);
    }

    /** 收录编号，等宽字体下 6 位对齐 */
    function w_no($id)
    {
        return sprintf('No.%06d', (int)$id);
    }

    /** 是否为「显示域名」模式（后台主题设置可关） */
    function w_show_domain()
    {
        return Theme::config('show_domain', '1') === '1';
    }

    /**
     * 一个文字条目：名称 + 域名
     * $nameHtml 传入时视为已转义的高亮 HTML（搜索页用）
     */
    function w_item(array $s, $nameHtml = null)
    {
        $name   = (string)($s['name'] ?? '');
        $domain = function_exists('getDisplayDomain') ? getDisplayDomain((string)($s['url'] ?? '')) : '';
        $e      = function ($t) { return htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8'); };

        $h = '<a class="w-i" href="' . $e(w_url($s)) . '" title="' . $e($name . ($domain !== '' ? ' · ' . $domain : '')) . '">';
        $h .= '<span class="w-n">' . ($nameHtml !== null ? $nameHtml : $e($name)) . '</span>';
        if (w_show_domain() && $domain !== '') {
            $h .= '<span class="w-d">' . $e($domain) . '</span>';
        }
        $h .= '</a>';
        return $h;
    }

    function w_items(array $sites)
    {
        $out = '';
        foreach ($sites as $s) {
            $out .= w_item($s);
        }
        return $out;
    }

    /** 推荐条目：名称 + 一句描述 + 「荐」标记 */
    function w_pick(array $s)
    {
        $e    = function ($t) { return htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8'); };
        $desc = (string)($s['description'] ?? '');
        $desc = trim(preg_replace('/\s+/u', ' ', $desc));
        if (mb_strlen($desc, 'UTF-8') > 34) {
            $desc = mb_substr($desc, 0, 34, 'UTF-8') . '…';
        }
        $h  = '<a class="w-pick" href="' . $e(w_url($s)) . '">';
        $h .= '<b>' . $e($s['name'] ?? '') . '</b>';
        if ($desc !== '') {
            $h .= '<span>' . $e($desc) . '</span>';
        }
        $h .= '<i>荐</i></a>';
        return $h;
    }

    /**
     * 近 N 天数据画成 Unicode 条形（▁▂▃▄▅▆▇█）
     * 纯字符，不需要图表库，也不用请求图片
     */
    function w_bars(array $vals)
    {
        $blocks = array('▁', '▂', '▃', '▄', '▅', '▆', '▇', '█');
        $vals = array_values(array_map('intval', $vals));
        if (empty($vals)) {
            return '';
        }
        $max = max($vals);
        $out = '';
        foreach ($vals as $v) {
            if ($max <= 0) {
                $out .= $blocks[0];
                continue;
            }
            $idx = (int)round($v / $max * 7);
            if ($v > 0 && $idx === 0) {
                $idx = 1; // 有数据但很低时也留一个可见的柱，不要看起来像 0
            }
            $out .= $blocks[$idx];
        }
        return $out;
    }

    /** 收录时间：今年只显示月-日，跨年补年份 */
    function w_date($t)
    {
        $t = (string)$t;
        if ($t === '' || substr($t, 0, 4) === '0000') {
            return '';
        }
        $ts = strtotime($t);
        if (!$ts) {
            return '';
        }
        return date('Y') === date('Y', $ts) ? date('m-d', $ts) : date('Y-m-d', $ts);
    }

    /** 分页：文字版「← 上一页 · 第 2 / 5 页 · 下一页 →」 */
    function w_pager($current, $total, $urlTemplate)
    {
        $current = max(1, (int)$current);
        $total   = max(0, (int)$total);
        if ($total <= 1) {
            return '';
        }
        $urlTemplate = str_replace('{%page%}', '%d', (string)$urlTemplate);
        $e = function ($t) { return htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8'); };

        $h = '<nav class="w-pg" aria-label="分页">';
        if ($current > 1) {
            $h .= '<a href="' . $e(str_replace('%d', $current - 1, $urlTemplate)) . '" rel="prev">← 上一页</a>';
        }
        $h .= '<span class="w-pg-n">第 ' . $current . ' / ' . $total . ' 页</span>';
        if ($current < $total) {
            $h .= '<a href="' . $e(str_replace('%d', $current + 1, $urlTemplate)) . '" rel="next">下一页 →</a>';
        }
        // 首末页直达：页数多时比一个个页码更好用
        if ($total > 2) {
            $h .= '<span class="w-gap"></span>';
            if ($current > 1) {
                $h .= '<a href="' . $e(str_replace('%d', 1, $urlTemplate)) . '">首页</a>';
            }
            if ($current < $total) {
                $h .= '<a href="' . $e(str_replace('%d', $total, $urlTemplate)) . '">末页</a>';
            }
        }
        $h .= '</nav>';
        return $h;
    }
}
