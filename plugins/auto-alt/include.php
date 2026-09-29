<?php
/**
 * 图片自动ALT插件
 * 1. 服务端：提供 auto_alt_fill_images()，供主题在输出富文本/文章正文时为缺失、空或
 *    “无意义”（如编辑器自动写入的 alt=".png"、文件名、时间戳）的 <img> 补齐标题
 *    （SEO 依赖源码中的 alt，JS 补填对搜索引擎无效）；
 * 2. 客户端：after_footer 注入脚本，为动态生成 / 未覆盖到的图片兜底补 alt，
 *    优先级：配置的默认 alt → 页面/文章标题 → 父级链接 title → 有意义的文件名 → 页面标题。
 *
 * 配置项：
 *   plugin_auto-alt_default_alt - 默认 alt 文本（留空则自动使用页面标题）
 */

if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Forbidden');
}

/**
 * 判断 alt 文本是否为“有意义的描述”
 * 空值、纯符号（.png / ---）、占位词（image/png/图片…）、纯数字、长十六进制、
 * UUID、时间戳、文件名风格（abc.png / 20260906_xxxx.png）等一律视为无意义。
 * @param mixed $alt
 * @return bool
 */
function auto_alt_is_useful_alt($alt): bool
{
    if ($alt === null) {
        return false;
    }
    $alt = trim((string)$alt);
    if ($alt === '') {
        return false;
    }
    // 全为点/横线/下划线等符号：如 ".png"、"---"
    if (trim($alt, " \t\r\n._-") === '') {
        return false;
    }

    $lower = strtolower($alt);
    // 常见占位词 / 图片扩展名等
    $placeholders = [
        'image', 'img', 'pic', 'photo', 'picture', 'photo2',
        'png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'svg',
        'avatar', 'thumb', 'thumbnail', 'temp', 'tmp', 'upload',
        'default', 'index', 'file', 'files', 'screenshot',
        '图片', '照片', 'null', 'undefined',
    ];
    if (in_array($lower, $placeholders, true)) {
        return false;
    }

    // 纯数字 / 长十六进制 / UUID / 时间戳段（20260906_6a9d… / 1715xxxx）
    if (preg_match('/^\d+$/', $alt)) {
        return false;
    }
    if (preg_match('/^[0-9a-f]{8,}$/i', $alt)) {
        return false;
    }
    if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-/i', $alt)) {
        return false;
    }
    if (preg_match('/(^|_|-)\d{6,}/', $alt)) {
        return false;
    }

    // 无空格的“文件名风”文本（name.ext / name_name / name-name）
    if (preg_match('/^[a-z0-9._\-]+$/i', $alt)) {
        $base = $alt;
        if (preg_match('/(\.[a-z0-9]{1,10})$/i', $alt, $em)) {
            $base = substr($alt, 0, -strlen($em[0]));
        }
        $baseLower = strtolower($base);
        if (in_array($baseLower, $placeholders, true)) {
            return false;
        }
        if (mb_strlen($base) < 4) {
            return false; // 过短：如 "a.png"
        }
        if (preg_match('/^[0-9a-f]+$/i', $base)) {
            return false; // 十六进制主名
        }
        if (mb_strlen($alt) > 30) {
            return false; // 长无空格 token，视为文件名
        }
        return true; // 如 logo / logo.png 等保留
    }
    return true;
}

/**
 * 服务端为 HTML 中缺失 / 空 / 无意义 alt 的 <img> 补齐标题
 * 已有有意义的 alt 的图片保持不变；标题为空时原样返回。
 * @param string|null $html  原始 HTML（建议先经 Security::cleanHtml() 清洗）
 * @param string      $title 用于填充的标题（如文章标题）
 * @return string
 */
function auto_alt_fill_images(?string $html, string $title): string
{
    if ($html === null || $html === '') {
        return '';
    }
    $title = trim($title);
    if ($title === '') {
        return $html;
    }
    $altAttr = 'alt="' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '"';

    $callback = static function (array $m) use ($altAttr): string {
        $tag = $m[0];
        // 提取已有 alt 值
        $existing = null;
        if (preg_match('/\balt\s*=\s*"([^"]*)"/i', $tag, $am)) {
            $existing = $am[1];
        } elseif (preg_match("/\balt\s*=\s*'([^']*)'/i", $tag, $am)) {
            $existing = $am[1];
        }

        if ($existing !== null && auto_alt_is_useful_alt($existing)) {
            return $tag; // 已有有意义的 alt，保留
        }

        if ($existing !== null) {
            // 空 / 无意义 alt → 替换为标题（先双引号形式，再单引号形式）
            $tag = preg_replace('/\balt\s*=\s*"[^"]*"/i', $altAttr, $tag, 1);
            $tag = preg_replace("/\balt\s*=\s*'[^']*'/i", $altAttr, $tag, 1);
            return $tag;
        }

        // 无 alt → 在 <img 后插入
        return preg_replace('/^<img/i', '<img ' . $altAttr, $tag, 1);
    };

    return preg_replace_callback('/<img\b[^>]*>/i', $callback, $html);
}

Plugin::registerHook('after_footer', function () {
    $defaultAlt = Plugin::config('auto-alt', 'default_alt', '');
    ?>
<!-- 图片自动ALT插件 -->
<script>
(function(){
    var defaultAlt = <?= json_encode($defaultAlt) ?>;

    // 提取页面标题：优先取正文主标题(h1)，其次 document.title 去掉 "- 站点名" 后缀
    function cleanPageTitle() {
        var h1 = document.querySelector('h1');
        if (h1 && h1.textContent) {
            var t = h1.textContent.replace(/\s+/g, ' ').trim();
            if (t) return t;
        }
        var dt = (document.title || '').trim();
        var sep = dt.indexOf(' - ');
        return sep > 0 ? dt.substring(0, sep).trim() : dt;
    }

    // 判断已有 alt 是否有意义（与 PHP auto_alt_is_useful_alt() 保持一致）
    function altIsUseful(alt) {
        if (!alt) return false;
        alt = String(alt).trim();
        if (!alt) return false;
        if (/^[\s._\-]+$/.test(alt)) return false;              // ".png"、"---"
        var lower = alt.toLowerCase();
        var placeholders = ['image','img','pic','photo','picture','photo2','png','jpg','jpeg','gif','webp','bmp','svg','avatar','thumb','thumbnail','temp','tmp','upload','default','index','file','files','screenshot','图片','照片','null','undefined'];
        if (placeholders.indexOf(lower) !== -1) return false;
        if (/^\d+$/.test(alt)) return false;                    // 纯数字
        if (/^[0-9a-f]{8,}$/i.test(alt)) return false;          // 长十六进制
        if (/^[0-9a-f]{8}-[0-9a-f]{4}-/i.test(alt)) return false; // UUID
        if (/(^|_|-)\d{6,}/.test(alt)) return false;            // 时间戳段
        if (/^[a-z0-9._\-]+$/i.test(alt)) {                     // 文件名风
            var base = alt;
            var m = alt.match(/(\.[a-z0-9]{1,10})$/i);
            if (m) base = alt.substring(0, alt.length - m[1].length);
            var baseLower = base.toLowerCase();
            if (baseLower !== '' && placeholders.indexOf(baseLower) !== -1) return false;
            if (base.length < 4) return false;
            if (base !== '' && /^[0-9a-f]+$/i.test(base)) return false;
            if (alt.length > 30) return false;
        }
        return true;
    }

    // 从图片 URL 提取有意义的文件名；时间戳/纯数字/十六进制/UUID/占位名一律视为无意义
    function meaningfulFileName(src) {
        if (!src) return '';
        var fileName = String(src).split('/').pop().split('?')[0].split('.')[0] || '';
        if (fileName.length < 2 || fileName.length > 60) return '';
        if (/^[0-9]+$/.test(fileName)) return '';
        if (/^[0-9a-f]{8,}$/i.test(fileName)) return '';
        if (/^[0-9a-f]{8}-[0-9a-f]{4}-/i.test(fileName)) return '';
        var meaningless = ['random','api','image','img','placeholder','pic','photo','temp','upload','thumb','default','index'];
        if (meaningless.indexOf(fileName.toLowerCase()) !== -1) return '';
        return fileName.replace(/[-_]+/g, ' ');
    }

    var pageTitle = cleanPageTitle();
    var imgs = document.querySelectorAll('img');
    imgs.forEach(function(img){
        // 已有有意义的 alt：跳过（如编辑器已写好的中文描述）
        if (altIsUseful(img.getAttribute('alt'))) return;

        // 1. 配置的默认 alt（管理员显式配置时优先）
        var alt = defaultAlt || '';

        // 2. 页面/文章标题（标题优先于文件名，避免时间戳乱码）
        if (!alt && pageTitle) {
            alt = pageTitle;
        }

        // 3. 父级链接的 title（如图标链接场景）
        if (!alt) {
            var parentA = img.closest('a');
            if (parentA && parentA.title) alt = parentA.title;
        }

        // 4. 有意义的文件名（最后手段，且已过滤纯数字等乱码）
        if (!alt) {
            alt = meaningfulFileName(img.getAttribute('src') || '');
        }

        // 5. 兜底：document.title
        if (!alt) {
            alt = document.title || '图片';
        }

        img.setAttribute('alt', alt);
    });
})();
</script>
<?php
});
