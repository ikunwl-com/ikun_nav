<?php
/**
 * 迷你模板引擎（核心自带功能）
 *
 * 用途：让「模块管理」里每个模块都带一段可编辑的 HTML 模板，站长在后台
 * 直接改代码即可控制模块长什么样（改完有「预览」看编译后的效果）。
 *
 * ========== 语法 ==========
 * 输出变量：      {$name}            {$v.name}          {$v.extra.字段}
 * 循环：          {loop $items as $v} ... {/loop}
 * 循环（点号取子数组，可多层嵌套）：
 *                 {loop $items as $v} ... {loop $v.sites as $s} ... {/loop} ... {/loop}
 *                 （循环源支持 a.b.c 点号路径，取值规则同输出变量）
 * 判断：          {if $items} ... {/if}
 * 判断+否则：     {if $items} ... {else} ... {/if}
 * 取反：          {if !$items} ... {/if}
 * 循环序号：      {$v_index}        从 1 开始
 *
 * 过滤器（用 | 接在变量后）：
 *   （默认）      自动 HTML 转义，输出文本
 *   |raw          原样输出（放 HTML 片段用，如图标）
 *   |url          按 HTML 属性转义（放 href / 属性里用）
 *   |int          转成整数
 *   |date         时间格式化，默认 Y-m-d（{$v.extra.created_at|date}）
 *   |date:Y年m月d日  带格式
 *   |nl2br        转义后把换行转成 br
 *
 * ========== 设计原则 ==========
 * 1. 不执行 PHP。站长在后台写的是纯 HTML + 上面这套标签，写错最多是不显示
 *    或输出为空，不会因为语法错误把整站搞成 500 —— 后台能安全地做实时预览。
 *    （此原则依赖第 5、6 条防线；早期版本因缺失它们而出现过模板写错 → 整页
 *     内存耗尽 500 的事故。）
 * 2. 变量找不到就输出空字符串，不报错。
 * 3. 默认全部转义，想输出 HTML 必须显式写 |raw，避免改个模板就出 XSS。
 * 4. 循环/判断嵌套深度有上限，避免恶意模板把 PHP 栈打爆。
 * 5. 所有「位置」一律用 -1 表示未找到，**绝不能把 strpos() 的 false 直接当数字用**
 *    （非严格模式下 false 会变成 0，与「命中第 0 字节」撞车，历史上因此死循环）。
 * 6. 渲染循环有两道防线：输出体积上限 + 游标必须严格前进。
 *    内存耗尽属 fatal error，调用方的 try/catch(Throwable) 拦不住，只能靠引擎自己收手。
 */
class Template
{
    /** 块嵌套深度上限（循环 + 判断合计） */
    private const MAX_DEPTH = 12;

    /**
     * 单次渲染的输出体积上限（字节）
     * 兜底用：正常模板远达不到；只有异常模板（标签错乱）才可能触碰，
     * 触碰即停止继续拼接，避免把 PHP 内存撑爆导致整页 500。
     */
    private const MAX_OUTPUT = 1048576; // 1MB

    /**
     * 渲染模板
     * @param string $tpl  模板源码
     * @param array  $vars 变量表（键名不带 $）
     * @return string
     */
    public static function render(string $tpl, array $vars): string
    {
        if ($tpl === '') {
            return '';
        }
        try {
            return self::renderBlock($tpl, $vars, 0);
        } catch (Throwable $e) {
            return '';
        }
    }

    /** 模板是否含块标签（后台判断要不要给提示用） */
    public static function hasBlocks(string $tpl): bool
    {
        return strpos($tpl, '{loop ') !== false || strpos($tpl, '{if ') !== false;
    }

    // ========== 内部实现 ==========

    /**
     * 渲染一段模板：按出现顺序处理最外层的 {loop} / {if}，其余文本走变量替换
     */
    private static function renderBlock(string $tpl, array $ctx, int $depth): string
    {
        if ($depth > self::MAX_DEPTH) {
            return '';
        }
        $out = '';
        $pos = 0;
        $len = strlen($tpl);

        while ($pos < $len) {
            // 防御 1：输出体积兜底（异常模板也不会把内存撑爆）
            if (strlen($out) >= self::MAX_OUTPUT) {
                break;
            }

            // 重要：strpos() 找不到时返回 false。false 一旦被塞进 int 形参
            // 会被隐式转成 0，于是「没有标签」被误判成「标签在第 0 字节」，
            // 后续走错分支、$pos 被往回调 → 死循环 → 内存耗尽。
            // 这里先归一成 -1，让「未找到」有明确哨兵值。
            $iLoop = strpos($tpl, '{loop ', $pos);
            $iIf   = strpos($tpl, '{if ', $pos);
            $iLoop = $iLoop === false ? -1 : $iLoop;
            $iIf   = $iIf === false ? -1 : $iIf;
            $i     = self::firstOf($iLoop, $iIf);

            if ($i === -1) {
                $out .= self::renderVars(substr($tpl, $pos), $ctx);
                break;
            }

            $out .= self::renderVars(substr($tpl, $pos, $i - $pos), $ctx);

            $tagEnd = strpos($tpl, '}', $i);
            if ($tagEnd === false) {
                break; // 标签没闭合：剩下的原样当文本
            }
            $tag       = substr($tpl, $i, $tagEnd - $i + 1);
            $bodyStart = $tagEnd + 1;

            if ($i === $iLoop) {
                $close = self::findClose($tpl, $bodyStart, '{loop ', '{/loop}');
                if ($close === -1) {
                    $out .= self::renderVars(substr($tpl, $i), $ctx);
                    break;
                }
                $body = substr($tpl, $bodyStart, $close - $bodyStart);
                $out .= self::renderLoop($tag, $body, $ctx, $depth);
                $next = $close + 7; // strlen('{/loop}')
            } else {
                $close = self::findClose($tpl, $bodyStart, '{if ', '{/if}');
                if ($close === -1) {
                    $out .= self::renderVars(substr($tpl, $i), $ctx);
                    break;
                }
                $body = substr($tpl, $bodyStart, $close - $bodyStart);
                $out .= self::renderIf($tag, $body, $ctx, $depth);
                $next = $close + 5; // strlen('{/if}')
            }

            // 防御 2：游标必须严格前进。正常模板永远满足；
            // 一旦不满足说明标签顺序异常，立即收手，宁可少输一段也不能死循环。
            if ($next <= $pos) {
                break;
            }
            $pos = $next;
        }
        return $out;
    }

    /**
     * 取两个位置中更早的那个
     *
     * 注意：形参刻意不加 int 类型声明 —— strpos() 未命中时返回 false，
     * 若形参声明为 int，非严格模式下 false 会被隐式转成 0，
     * 与「命中位置 0」无法区分，是历史死循环的根源。这里显式把
     * false / -1 统一成哨兵 -1。
     */
    private static function firstOf($a, $b): int
    {
        $a = ($a === false || $a === null || $a === -1) ? -1 : (int)$a;
        $b = ($b === false || $b === null || $b === -1) ? -1 : (int)$b;
        if ($a === -1) return $b;
        if ($b === -1) return $a;
        return $a < $b ? $a : $b;
    }

    /**
     * 从 $from 开始找与 $open 配对的 $close 位置（支持嵌套）
     */
    private static function findClose(string $tpl, int $from, string $open, string $close): int
    {
        $depth = 1;
        $p     = $from;
        $olen  = strlen($open);
        $clen  = strlen($close);

        while (true) {
            $a = strpos($tpl, $open, $p);
            $b = strpos($tpl, $close, $p);
            if ($b === false) {
                return -1;
            }
            if ($a !== false && $a < $b) {
                $depth++;
                $p = $a + $olen;
                continue;
            }
            $depth--;
            if ($depth === 0) {
                return $b;
            }
            $p = $b + $clen;
        }
    }

    /** 渲染循环块 */
    private static function renderLoop(string $tag, string $body, array $ctx, int $depth): string
    {
        // 循环源允许点号路径（如 $v.sites），取值仍走 lookup()，与输出变量一致；
        // 只匹配 $xxx / $xxx.yyy 两种形状，不会执行任何 PHP。
        if (!preg_match('/^\{loop\s+(\$[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z0-9_]+)*)(?:\s+as\s+(\$[A-Za-z_][A-Za-z0-9_]*))?\}$/', $tag, $m)) {
            return '';
        }
        $src   = substr($m[1], 1);
        $alias = isset($m[2]) && $m[2] !== '' ? substr($m[2], 1) : 'v';

        $list = self::lookup($ctx, $src);
        if (!is_array($list) || empty($list)) {
            return '';
        }

        $out = '';
        $i   = 0;
        foreach ($list as $item) {
            $sub = $ctx;
            $sub[$alias]         = is_array($item) ? $item : ['value' => $item];
            $sub[$alias . '_index'] = $i + 1;
            $out .= self::renderBlock($body, $sub, $depth + 1);
            $i++;
        }
        return $out;
    }

    /** 渲染判断块（支持 {else} 与前置 ! 取反） */
    private static function renderIf(string $tag, string $body, array $ctx, int $depth): string
    {
        if (!preg_match('/^\{if\s+(!?)\s*(\$[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z0-9_]+)*)\}$/', $tag, $m)) {
            return '';
        }
        $negate = $m[1] === '!';
        $truthy = self::truthy(self::lookup($ctx, substr($m[2], 1)));
        if ($negate) {
            $truthy = !$truthy;
        }

        $elsePos = self::findTopLevel($body, '{else}');
        if ($elsePos === -1) {
            return $truthy ? self::renderBlock($body, $ctx, $depth + 1) : '';
        }
        $yes = substr($body, 0, $elsePos);
        $no  = substr($body, $elsePos + 6); // strlen('{else}')
        return self::renderBlock($truthy ? $yes : $no, $ctx, $depth + 1);
    }

    /** 找最外层的 $needle（跳过嵌套的 {if}...{/if} 内部） */
    private static function findTopLevel(string $s, string $needle): int
    {
        $p     = 0;
        $depth = 0;
        $len   = strlen($s);
        while ($p < $len) {
            $cands = [];
            $a = strpos($s, '{if ', $p);
            $b = strpos($s, '{/if}', $p);
            $e = strpos($s, $needle, $p);
            if ($a !== false) $cands[$a] = 'open';
            if ($b !== false) $cands[$b] = 'close';
            if ($e !== false) $cands[$e] = 'else';
            if (empty($cands)) {
                return -1;
            }
            ksort($cands);
            $pos  = (int)array_key_first($cands);
            $kind = $cands[$pos];
            if ($kind === 'open') {
                $depth++;
                $p = $pos + 4;
            } elseif ($kind === 'close') {
                $depth--;
                $p = $pos + 5;
            } else {
                if ($depth === 0) {
                    return $pos;
                }
                $p = $pos + 6;
            }
        }
        return -1;
    }

    /** 把一段纯文本里的 {$var} / {$var|filter} 全部替换成值 */
    private static function renderVars(string $text, array $ctx): string
    {
        if ($text === '' || strpos($text, '{$') === false) {
            return $text;
        }
        $result = preg_replace_callback(
            '/\{\$([A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z0-9_]+)*)(?:\|([A-Za-z]+)(?::([^}]*))?)?\}/',
            function (array $m) use ($ctx) {
                $val    = self::lookup($ctx, $m[1]);
                $filter = isset($m[2]) && $m[2] !== '' ? strtolower($m[2]) : 'text';
                $arg    = $m[3] ?? '';
                return self::filter($val, $filter, $arg);
            },
            $text
        );
        return $result === null ? $text : $result;
    }

    /**
     * 按点号路径取值：'v.extra.name' => $ctx['v']['extra']['name']
     * 取不到返回空字符串
     */
    private static function lookup(array $ctx, string $path)
    {
        if ($path === '') {
            return '';
        }
        $cur = $ctx;
        foreach (explode('.', $path) as $seg) {
            if (is_array($cur) && array_key_exists($seg, $cur)) {
                $cur = $cur[$seg];
                continue;
            }
            if ($cur instanceof ArrayAccess && $cur->offsetExists($seg)) {
                $cur = $cur[$seg];
                continue;
            }
            return '';
        }
        return $cur;
    }

    /** 值过滤器 */
    private static function filter($val, string $name, string $arg = ''): string
    {
        if (is_array($val) || is_object($val)) {
            return '';
        }
        if ($val === null) {
            return '';
        }
        $s = (string)$val;

        switch ($name) {
            case 'raw':
                return $s;
            case 'url':
                return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
            case 'int':
                return (string)(int)$val;
            case 'date':
                $fmt = $arg !== '' ? $arg : 'Y-m-d';
                $ts  = strtotime($s);
                return $ts ? date($fmt, $ts) : '';
            case 'nl2br':
                return nl2br(htmlspecialchars($s, ENT_QUOTES, 'UTF-8'));
            case 'text':
            default:
                return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        }
    }

    /** 判断真假：空数组/空串/0/空值 为假 */
    private static function truthy($val): bool
    {
        if (is_array($val)) {
            return !empty($val);
        }
        if (is_bool($val)) {
            return $val;
        }
        if ($val === null) {
            return false;
        }
        if (is_numeric($val)) {
            return (float)$val != 0;
        }
        return trim((string)$val) !== '';
    }
}
