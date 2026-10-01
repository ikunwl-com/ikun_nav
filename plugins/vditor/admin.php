<?php
/**
 * Vditor 编辑器插件 - 后台设置页面
 *
 * 由 admin/plugin.php?p=vditor 分发进入此文件
 * 管理员可配置编辑器模式、高度、CDN 地址、占位符和工具栏
 */

// 安全检查（防止直接浏览器访问此文件）
if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Forbidden');
}

$msg     = '';
$msgType = 'success';

// ========== POST 处理：保存设置 ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        redirect(adminUrl('plugin.php?p=vditor&msg=csrf'));
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'save_settings') {
        // 编辑器模式
        $mode = Security::enum($_POST['mode'] ?? 'wysiwyg', ['wysiwyg', 'ir', 'sv'], 'wysiwyg');
        Plugin::setConfig('vditor', 'mode', $mode);

        // 编辑器高度
        $height = max(300, min(2000, (int)($_POST['height'] ?? 500)));
        Plugin::setConfig('vditor', 'height', (string)$height);

        // 资源地址（下拉预设 or 自定义）
        $cdnPreset = $_POST['cdn_preset'] ?? '/plugins/vditor/assets';
        $presets = [
            '/plugins/vditor/assets',
            'https://cdn.jsdelivr.net/npm/vditor@3',
            'https://unpkg.com/vditor@3',
            'https://cdn.bootcdn.net/ajax/libs/vditor/3.11.3',
            'https://npm.elemecdn.com/vditor@3',
        ];
        if ($cdnPreset === 'custom') {
            $cdn = Security::cleanString($_POST['cdn_custom'] ?? '', 500);
            if (empty($cdn)) {
                $cdn = '/plugins/vditor/assets';
            }
        } else {
            $cdn = in_array($cdnPreset, $presets, true) ? $cdnPreset : '/plugins/vditor/assets';
        }
        Plugin::setConfig('vditor', 'cdn', $cdn);

        // 占位符
        $placeholder = Security::cleanString($_POST['placeholder'] ?? '', 200);
        Plugin::setConfig('vditor', 'placeholder', $placeholder);

        // 自定义工具栏（JSON，不做 cleanString，存储原始 JSON 文本）
        $toolbarCustom = trim($_POST['toolbar_custom'] ?? '');
        if ($toolbarCustom) {
            // 验证 JSON 格式
            $decoded = json_decode($toolbarCustom, true);
            if (!is_array($decoded)) {
                $msg = '工具栏 JSON 格式无效，已忽略自定义工具栏';
                $msgType = 'error';
                $toolbarCustom = '';
            }
        }
        Plugin::setConfig('vditor', 'toolbar_custom', $toolbarCustom);

        if (empty($msg)) {
            redirect(adminUrl('plugin.php?p=vditor&ok=' . urlencode('设置已保存')));
        }
    }
}

// ========== GET 消息显示 ==========
if (isset($_GET['ok'])) {
    $msg = Security::cleanString($_GET['ok']);
} elseif (isset($_GET['msg']) && $_GET['msg'] === 'csrf') {
    $msg = 'CSRF验证失败';
    $msgType = 'error';
}

// ========== 读取当前设置 ==========
$mode           = Plugin::config('vditor', 'mode', 'wysiwyg');
$height         = (int)Plugin::config('vditor', 'height', 500);
$cdn            = Plugin::config('vditor', 'cdn', '/plugins/vditor/assets');
$placeholder    = Plugin::config('vditor', 'placeholder', '开始你的创作...');
$toolbarCustom  = Plugin::config('vditor', 'toolbar_custom', '');

if ($msg) { adminAlert($msg, $msgType); }
?>

<div class="card">
    <div class="card-header flex-between-center">
        <span class="card-title"><i class="ti ti-edit"></i> Vditor 编辑器设置</span>
        <a href="<?= Security::eAttr(adminUrl('plugins.php')) ?>" class="btn btn-secondary"><i class="ti ti-arrow-left"></i> 返回插件列表</a>
    </div>

    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= Security::eAttr($_SESSION['csrf_token'] ?? '') ?>">
        <input type="hidden" name="action" value="save_settings">

        <!-- 编辑模式 -->
        <div class="form-group">
            <label>编辑模式</label>
            <select class="form-input" name="mode">
                <option value="wysiwyg" <?= $mode === 'wysiwyg' ? 'selected' : '' ?>>所见即所得（WYSIWYG）</option>
                <option value="ir" <?= $mode === 'ir' ? 'selected' : '' ?>>即时渲染（IR）</option>
                <option value="sv" <?= $mode === 'sv' ? 'selected' : '' ?>>分屏预览（SV）</option>
            </select>
            <div class="form-help">
                <strong>所见即所得</strong>：类似 Word 的编辑体验，输入 Markdown 语法自动渲染为富文本，推荐使用。<br>
                <strong>即时渲染</strong>：输入 Markdown 语法时即时渲染，保留 Markdown 源码结构。<br>
                <strong>分屏预览</strong>：左侧 Markdown 源码编辑，右侧实时预览渲染效果。<br>
                三种模式下编辑的内容统一以 HTML 存储（文章插件模型），保存时自动转换，无需额外处理。
            </div>
        </div>

        <div class="form-row">
            <div class="form-group">
                <label>编辑器高度（像素）</label>
                <input type="number" class="form-input" name="height" value="<?= $height ?>" min="300" max="2000" step="50">
                <div class="form-help">范围 300 - 2000，默认 500</div>
            </div>
            <div class="form-group">
                <label>占位符文本</label>
                <input type="text" class="form-input" name="placeholder" value="<?= Security::eAttr($placeholder) ?>" maxlength="200">
                <div class="form-help">编辑器空白时显示的提示文字</div>
            </div>
        </div>

        <!-- 资源地址 -->
        <div class="form-group">
            <label>资源地址</label>
            <?php
            // 预设选项
            $cdnPresets = [
                '/plugins/vditor/assets'                            => '本地资源（推荐，加载最快）',
                'https://cdn.jsdelivr.net/npm/vditor@3'             => 'jsdelivr CDN（海外）',
                'https://unpkg.com/vditor@3'                       => 'unpkg CDN（海外）',
                'https://cdn.bootcdn.net/ajax/libs/vditor/3.11.3'   => 'BootCDN（国内加速）',
                'https://npm.elemecdn.com/vditor@3'                => '阿里云 CDN（国内加速）',
            ];
            $isPreset = isset($cdnPresets[$cdn]);
            ?>
            <select class="form-input" name="cdn_preset" id="cdn_preset" onchange="toggleCdnCustom()">
                <?php foreach ($cdnPresets as $url => $label): ?>
                    <option value="<?= Security::eAttr($url) ?>" <?= (!$isPreset && $url === '/plugins/vditor/assets') || $cdn === $url ? 'selected' : '' ?>><?= Security::e($label) ?></option>
                <?php endforeach; ?>
                <option value="custom" <?= !$isPreset ? 'selected' : '' ?>>自定义地址 ↓</option>
            </select>
            <input type="text" class="form-input" name="cdn_custom" id="cdn_custom" value="<?= Security::eAttr($cdn) ?>" placeholder="https://your-cdn.com/vditor@3" style="margin-top:8px;<?= $isPreset ? 'display:none;' : '' ?>">
            <div class="form-help">
                <strong>本地资源</strong>：静态文件存放在插件目录 <code>/plugins/vditor/assets/</code>，无需外网，加载速度最快，推荐使用。<br>
                <strong>CDN</strong>：从公共 CDN 加载，适合本地资源缺失或希望减轻服务器带宽的场景。<br>
                <strong>自定义</strong>：填写完整的资源根地址（不含 <code>/dist</code> 后缀），如 <code>https://your-cdn.com/vditor@3</code><br>
                <?php
                // 检测本地资源是否存在
                $localVditorPath = __DIR__ . '/assets/dist/index.min.js';
                if (file_exists($localVditorPath)):
                ?>
                <span style="color:#16a34a;"><i class="ti ti-circle-check"></i> 本地资源已就绪（v3.11.3）</span>
                <?php else: ?>
                <span style="color:#dc2626;"><i class="ti ti-alert-circle"></i> 本地资源缺失，请将 Vditor dist 文件放入插件 /plugins/vditor/assets/ 目录，或改用 CDN</span>
                <?php endif; ?>
            </div>
            <script>
            function toggleCdnCustom() {
                var sel = document.getElementById('cdn_preset');
                var inp = document.getElementById('cdn_custom');
                inp.style.display = (sel.value === 'custom') ? '' : 'none';
            }
            </script>
        </div>

        <!-- 自定义工具栏 -->
        <div class="form-group">
            <label>自定义工具栏（JSON 格式，留空使用默认）</label>
            <textarea class="form-textarea" name="toolbar_custom" rows="6" style="font-family:monospace;font-size:13px;" placeholder='["headings","bold","italic","strike","|","line","quote","list","ordered-list","check","outdent","indent","|","code","inline-code","upload","link","table","|","emoji","undo","redo","|","edit-mode","preview","fullscreen"]'><?= Security::e($toolbarCustom) ?></textarea>
            <div class="form-help">
                使用 JSON 数组格式配置工具栏按钮。可用按钮名称：<br>
                <code>headings</code> 标题 · <code>bold</code> 粗体 · <code>italic</code> 斜体 · <code>strike</code> 删除线 ·
                <code>line</code> 分割线 · <code>quote</code> 引用 · <code>list</code> 无序列表 · <code>ordered-list</code> 有序列表 ·
                <code>check</code> 任务列表 · <code>outdent</code> 减少缩进 · <code>indent</code> 增加缩进 ·
                <code>code</code> 代码块 · <code>inline-code</code> 行内代码 · <code>upload</code> 上传图片 · <code>link</code> 链接 · <code>table</code> 表格 · <code>emoji</code> 表情 ·
                <code>undo</code> 撤销 · <code>redo</code> 重做 · <code>edit-mode</code> 切换模式 ·
                <code>preview</code> 预览 · <code>fullscreen</code> 全屏<br>
                使用 <code>"|"</code> 作为按钮组分隔符。
            </div>
        </div>

        <!-- 使用说明 -->
        <div class="form-group">
            <label>使用说明</label>
            <div style="background:#f8f9fa;border:1px solid #e9ecef;border-radius:8px;padding:16px;font-size:13px;color:#555;line-height:1.7;">
                <p style="margin:0 0 10px 0;"><strong>Vditor 编辑器插件</strong>为文章管理提供所见即所得的富文本编辑体验。</p>
                <ul style="margin:0 0 10px 0;padding-left:20px;">
                    <li>启用本插件后，进入 <a href="<?= Security::eAttr(adminUrl('plugin.php?p=article&action=new')) ?>">文章编辑页面</a> 将自动加载 Vditor 编辑器</li>
                    <li>需同时启用<strong>文章发布</strong>插件（plugins/article）</li>
                    <li>编辑器内容以 HTML 格式存储，前台直接渲染显示，无需额外配置</li>
                    <li>支持 Markdown 语法输入，实时渲染为富文本</li>
                    <li>编辑已有文章时，原有 HTML 内容会自动加载到编辑器中</li>
                    <li>点击工具栏表情按钮可插入 Unicode 表情（😀😂👍 等），图片表情可通过往插件 <code>/plugins/vditor/assets/dist/images/emoji/</code> 目录添加 PNG/GIF/JPG 图片自动扩展</li>
                    <li>如遇编辑器加载缓慢，可尝试切换上方资源地址为本地或其他 CDN</li>
                </ul>
                <div style="background:#fff3cd;border:1px solid #ffe082;border-radius:6px;padding:10px 12px;margin-top:8px;">
                    <strong style="color:#856404;"><i class="ti ti-alert-triangle"></i> 注意</strong>
                    <p style="margin:4px 0 0 0;color:#856404;">停用本插件后，文章编辑页面将恢复为普通文本框，已有文章内容不受影响。</p>
                </div>
                <div style="background:#e8f4fd;border:1px solid #b3d9ff;border-radius:6px;padding:10px 12px;margin-top:8px;">
                    <strong style="color:#0066cc;"><i class="ti ti-smile"></i> 表情扩展</strong>
                    <p style="margin:4px 0 0 0;color:#0066cc;">将 PNG/GIF/JPG 格式的表情图片放入 <code>plugins/vditor/assets/dist/images/emoji/</code> 目录，文件名即为表情名称（如 <code>doge.png</code> → 在面板中显示为 <code>:doge:</code>），刷新编辑页即可自动出现在表情面板中。</p>
                </div>
            </div>
        </div>

        <div class="text-right">
            <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy"></i> 保存设置</button>
        </div>
    </form>
</div>
