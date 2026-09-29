(function() {
    'use strict';

    /**
     * Vditor 初始化脚本（由 plugins/vditor/include.php 注入页面）
     *
     * 设计要点：
     * 1. 文章以 HTML 存储（文章插件模型）。载入时把 HTML 经官方 API 转成
     *    Markdown 后 setValue，让 Vditor 按当前模式走标准渲染管线，
     *    保证编辑、撤销、模式切换、保存的内容模型一致。
     * 2. 图片上传完全交给 Vditor 原生流程：服务端按标准 succMap 格式返回，
     *    Vditor 会按当前模式在光标处正确插入图片（wysiwyg/ir/sv 均可用）。
     */

    // 从页面内嵌 JSON 读取服务端配置
    function readConfig() {
        var el = document.getElementById('vditor-config-data');
        if (!el) {
            return { height: 500, mode: 'wysiwyg' };
        }
        try {
            return JSON.parse(el.textContent || el.innerText);
        } catch (e) {
            console.error('[Vditor] 配置解析失败，使用默认配置:', e);
            return { height: 500, mode: 'wysiwyg', toolbar: ['emoji', 'upload'] };
        }
    }

    var cfg = readConfig();
    var retryCount = 0;

    function initVditor() {
        var textarea = document.getElementById('article-content');
        if (!textarea) {
            console.error('[Vditor] 未找到 #article-content textarea');
            return;
        }

        if (typeof Vditor === 'undefined') {
            retryCount++;
            if (retryCount > 100) {
                textarea.placeholder = 'Vditor 编辑器加载失败，请检查资源地址（CDN）设置';
                return;
            }
            setTimeout(initVditor, 100);
            return;
        }

        var initialContent = textarea.value || '';
        var hadRequired = textarea.hasAttribute('required');

        // 移除 required（HTML5 校验无法作用于 display:none 的字段）
        if (hadRequired) {
            textarea.removeAttribute('required');
        }

        // 隐藏原始 textarea，Vditor 接管编辑
        textarea.style.display = 'none';

        var container = document.createElement('div');
        container.id = 'vditor-container';
        textarea.parentNode.insertBefore(container, textarea);

        // 上传配置：不覆盖 success —— 让 Vditor 使用内置插入逻辑
        // （内置逻辑按当前模式构造 DOM/文本并进入撤销栈，无需手写选区插入）
        cfg.upload = {
            url: '/plugins/vditor/upload.php',
            max: 5 * 1024 * 1024, // 与 upload.php 一致：5MB
            fieldName: 'file',
            multiple: true,
            accept: 'image/*',
            withCredentials: true,
            error: function(msg) {
                // HTTP 错误时 Vditor 把 responseText 传给 error(msg)
                var text = msg;
                if (typeof msg === 'string') {
                    try {
                        var resp = JSON.parse(msg);
                        if (resp && resp.msg) {
                            text = resp.msg;
                        }
                    } catch (e) { /* 非 JSON 响应，原样提示 */ }
                }
                alert('上传失败：' + text);
            }
        };

        // 编辑已有文章时携带文章 ID，服务端即时建立附件关联，
        // 使「上传后又从正文删除」的图片能在下次保存时被级联清理。
        var articleMatch = window.location.href.match(/[?&]id=(\d+)/);
        if (articleMatch) {
            cfg.upload.extraData = { article_id: parseInt(articleMatch[1], 10) };
        }

        var vditor = null;
        try {
            vditor = new Vditor('vditor-container', Object.assign({}, cfg, {
                after: function() {
                    // 通过官方管线载入既有内容（HTML → Markdown → 当前模式 DOM）
                    if (initialContent && initialContent.trim()) {
                        var md = '';
                        try {
                            md = vditor.html2md(initialContent);
                        } catch (e) {
                            console.warn('[Vditor] HTML→MD 转换失败，尝试原样载入:', e);
                        }
                        try {
                            if (md && md.trim()) {
                                // clearStack=true：以载入内容为撤销栈基线，避免首次撤销跳回空白
                                vditor.setValue(md, true);
                            } else if (vditor.currentMode === 'wysiwyg') {
                                // 兜底：HTML 转换结果为空时直接回填 wysiwyg 容器（仅 wysiwyg 模式）
                                var wysiwyg = document.querySelector('#vditor-container .vditor-wysiwyg__element');
                                if (wysiwyg) {
                                    wysiwyg.innerHTML = initialContent;
                                }
                            } else {
                                vditor.setValue(initialContent, true);
                            }
                        } catch (e2) {
                            console.error('[Vditor] 内容载入失败:', e2);
                        }
                    }
                }
            }));
        } catch (e) {
            // 初始化失败：回退为普通文本框，避免内容无法编辑/丢失
            console.error('[Vditor] 初始化失败，已回退到普通文本框:', e);
            container.parentNode && container.parentNode.removeChild(container);
            textarea.style.display = '';
            textarea.value = initialContent;
            if (hadRequired) {
                textarea.setAttribute('required', 'required');
            }
            alert('编辑器初始化失败，已回退为普通文本框：' + (e && e.message ? e.message : e));
            return;
        }

        // 表单提交时把编辑器 HTML 同步回隐藏 textarea
        var form = textarea.closest('form');
        if (form) {
            form.addEventListener('submit', function() {
                try {
                    textarea.value = vditor.getHTML();
                } catch (e) {
                    try {
                        textarea.value = vditor.getValue();
                    } catch (e2) {
                        /* 保留原值 */
                    }
                }
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initVditor);
    } else {
        initVditor();
    }
})();
