<?php
/**
 * wap 主题辅助函数
 *
 * 只负责拼「行」：序号 + 名称 + 域名 + 右箭头，和底部文字分页。
 * header/footer/各页面都会 require 一次，统一用 function_exists 包住防重定义。
 */
if (!function_exists('m_page')) {

    /** 当前页面类型（partial 之间变量不共享，按页面变量反推） */
    function m_page(array $v)
    {
        if (isset($v['site'], $v['related'])) return 'site';
        if (isset($v['category'], $v['sort'])) return 'category';
        if (array_key_exists('keyword', $v)) return 'search';
        if (isset($v['needReview']) || isset($v['enable'])) return 'submit';
        if (isset($v['ranking'])) return 'home';
        // 文章插件注入的变量
        if (isset($v['article'])) return 'article';
        if (isset($v['articles'])) return 'article_list';
        return 'other';
    }

    /** 站点详情链接 */
    function m_url(array $s)
    {
        return Theme::url('site', [
            'id'   => (int)($s['id'] ?? 0),
            'slug' => $s['category_slug'] ?? '',
        ]);
    }

    function m_e($t)
    {
        return htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');
    }

    /** 后台主题设置：列表里是否显示域名 */
    function m_show_domain()
    {
        return Theme::config('show_domain', '1') === '1';
    }

    /**
     * 一行站点
     * @param array       $s        站点
     * @param int|string  $no       左侧序号，'' 表示不显示
     * @param string|null $nameHtml 已转义的高亮 HTML（搜索页）
     */
    function m_item(array $s, $no = '', $nameHtml = null)
    {
        $name   = (string)($s['name'] ?? '');
        $domain = function_exists('getDisplayDomain') ? getDisplayDomain((string)($s['url'] ?? '')) : '';

        $h = '<a class="m-row" href="' . m_e(m_url($s)) . '" title="' . m_e($name) . '">';
        if ($no !== '') {
            $h .= '<span class="m-no">' . m_e($no) . '</span>';
        }
        $h .= '<span class="m-t">' . ($nameHtml !== null ? $nameHtml : m_e($name)) . '</span>';
        if (m_show_domain() && $domain !== '') {
            $h .= '<em class="m-d">' . m_e($domain) . '</em>';
        }
        $h .= '<i class="m-ar">&rsaquo;</i></a>';
        return $h;
    }

    /** 一批站点，序号从 $start 连续编 */
    function m_items(array $sites, $start = 1)
    {
        $out = '';
        $i   = (int)$start;
        foreach ($sites as $s) {
            $out .= m_item($s, $i);
            $i++;
        }
        return $out;
    }

    /** 分类导航格：分类名 + 站点数（配合 .m-cats 网格，一行排 3 个） */
    function m_cat_cell(array $cat)
    {
        $name = (string)($cat['name'] ?? '');
        return '<a class="m-cat" href="' . m_e(Theme::url('category', array('slug' => $cat['slug']))) . '" title="' . m_e($name) . '">'
             . '<span class="n">' . m_e($name) . '</span>'
             . '<span class="c">' . (int)($cat['site_count'] ?? 0) . ' 站</span>'
             . '</a>';
    }

    /** 推荐格：名称 + 红色「荐」，下面一句描述（两行截断），配合 .m-grid 一行排 3 个 */
    function m_pick(array $s)
    {
        $name = (string)($s['name'] ?? '');
        $desc = (string)($s['description'] ?? '');
        $desc = trim(preg_replace('/\s+/u', ' ', $desc));
        if (mb_strlen($desc, 'UTF-8') > 30) {
            $desc = mb_substr($desc, 0, 30, 'UTF-8') . '…';
        }
        $h = '<a class="m-cell" href="' . m_e(m_url($s)) . '" title="' . m_e($name . ($desc !== '' ? '：' . $desc : '')) . '">';
        $h .= '<span class="n"><b class="t">' . m_e($name) . '</b><i class="tag">荐</i></span>';
        if ($desc !== '') {
            $h .= '<small>' . m_e($desc) . '</small>';
        }
        return $h . '</a>';
    }

    /**
     * 自动收录的一格：站名一行 + 日期一行（今天标红）
     * $tag 非空时日期后挂来源小标（友链 / 虫洞）—— 一排三格，塞不下时靠省略号与 title 兜底
     * 日期取「收录时间」与「最近一次友链来访」里较晚的一个，被回访的站直接显示来访日期
     */
    function m_auto_cell(array $s, string $tag = '')
    {
        $inc = (string)($s['published_at'] ?? '');
        if ($inc === '') {
            $inc = (string)($s['created_at'] ?? '');
        }
        $visit = (string)($s['last_visit_at'] ?? '');
        if ($visit !== '' && substr($visit, 0, 4) === '0000') {
            $visit = '';
        }
        $t = ($visit !== '' && ($inc === '' || $visit > $inc)) ? $visit : $inc;
        $isToday = $t !== '' && substr($t, 0, 10) === date('Y-m-d');
        $name    = (string)($s['name'] ?? '');
        // title 里同时给出收录与来访日期，避免老日期被当成排序错乱
        $title   = $name;
        $incDate = m_date($inc);
        $visDate = m_date($visit);
        if ($visDate !== '') {
            $title .= ($incDate !== '' && $incDate !== $visDate)
                ? '（收录 ' . $incDate . ' · 最近来访 ' . $visDate . '）'
                : '（最近来访 ' . $visDate . '）';
        }
        // 站名独占一行（超长省略），日期与来源小标在第二行；title 让长名可以长按看全
        return '<a class="m-cell" href="' . m_e(m_url($s)) . '" title="' . m_e($title) . '">'
             . '<span class="n"><b class="t">' . m_e($name) . '</b></span>'
             . '<span class="d' . ($isToday ? ' today' : '') . '">' . m_e(m_date($t) ?: '--')
             . ($tag !== '' ? '<em class="m-src">' . m_e($tag) . '</em>' : '')
             . '</span></a>';
    }

    /**
     * 近 N 天数据画成柱状图（纯 CSS，不引图表库）
     * 每列：柱顶数值 / 柱体 / 底部日期（MM-DD），高度按最大值等比
     */
    function m_bars(array $vals, array $dates = array())
    {
        $vals = array_values(array_map('intval', $vals));
        if (empty($vals)) {
            return '';
        }
        $max = max($vals);
        $html = '';
        foreach ($vals as $i => $v) {
            // 有数据但比例过小时给个下限，否则柱子会矮成一条线
            $pct = $max > 0 ? ($v / $max * 100) : 0;
            if ($v > 0 && $pct < 6) {
                $pct = 6;
            }
            $pct  = round($pct, 1);
            $d    = isset($dates[$i]) ? (string)$dates[$i] : '';
            $day  = strlen($d) >= 10 ? substr($d, 5, 5) : $d;
            // 数字贴着柱顶走（零值不显示，免得全挤在基线上）
            $num  = $v > 0
                  ? '<em class="v" style="bottom:calc(' . $pct . '% + 4px)">' . $v . '</em>'
                  : '';
            $html .= '<span class="col' . ($v > 0 ? '' : ' zero') . '" title="' . m_e($d) . '：' . $v . ' 次">'
                   . '<span class="track"><i class="bar" style="height:' . $pct . '%"></i>' . $num . '</span>'
                   . '<b class="d">' . m_e($day) . '</b>'
                   . '</span>';
        }
        return '<span class="plot">' . $html . '</span>';
    }

    /** 收录日期：今年只到月-日 */
    function m_date($t)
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

    /**
     * 分页：WAP 老写法「首页 上一页 2/5 下一页 尾页」
     */
    function m_pager($current, $total, $urlTemplate)
    {
        $current = max(1, (int)$current);
        $total   = max(0, (int)$total);
        if ($total <= 1) {
            return '';
        }
        $urlTemplate = str_replace('{%page%}', '%d', (string)$urlTemplate);
        $at = function ($p) use ($urlTemplate) {
            return m_e(str_replace('%d', $p, $urlTemplate));
        };

        $h = '<div class="m-pager">';
        if ($current > 1) {
            $h .= '<a href="' . $at(1) . '">首页</a>';
            $h .= '<a href="' . $at($current - 1) . '" rel="prev">上一页</a>';
        }
        $h .= '<span class="cur">' . $current . '/' . $total . '</span>';
        if ($current < $total) {
            $h .= '<a href="' . $at($current + 1) . '" rel="next">下一页</a>';
            $h .= '<a href="' . $at($total) . '">尾页</a>';
        }
        $h .= '</div>';
        return $h;
    }
}
