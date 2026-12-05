/* ============================================================
 * admin-native 运行时（手写 JS · 无任何框架依赖）
 * NAV 核心：请求封装（CSRF 滚动）/ toast / modal / confirm /
 * 自研表格（排序 + 分页，AJAX 不重载页面）/ 经典内容切换路由
 * ============================================================ */
(function (window, document) {
    'use strict';

    var CFG = window.NAV_CFG || {};
    var nav = {
        base: CFG.base || 'admin',
        apiBase: CFG.apiBase || (CFG.base || 'admin') + '/api',
        csrfToken: CFG.csrfToken || '',
        user: CFG.user || '',
        siteName: CFG.siteName || '懒人导航'
    };

    /* ---------- 工具 ---------- */
    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    function el(tag, cls, html) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (html != null) e.innerHTML = html;
        return e;
    }
    function isMobile() { return window.innerWidth <= 860; }

    /* ---------- 内联 SVG 图标（16px 线性风格） ---------- */
    var PATHS = {
        dashboard: '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        globe: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.6 3.9 5.6 3.9 9S14.5 18.4 12 21c-2.5-2.6-3.9-5.6-3.9-9S9.5 5.6 12 3z"/>',
        folder: '<path d="M3 6a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6z"/>',
        form: '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/>',
        star: '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1-5.4-2.9-5.4 2.9 1-6.1L3.2 9.5l6.1-.9L12 3z"/>',
        chart: '<path d="M4 20V10M10 20V4M16 20v-7M21 20H3"/>',
        settings: '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.9 4.9l2.2 2.2M16.9 16.9l2.2 2.2M2 12h3M19 12h3M4.9 19.1l2.2-2.2M16.9 7.1l2.2-2.2"/>',
        theme: '<rect x="3" y="3" width="8" height="8" rx="1.5"/><rect x="13" y="3" width="8" height="8" rx="1.5"/><rect x="3" y="13" width="8" height="8" rx="1.5"/><rect x="13" y="13" width="8" height="8" rx="1.5"/>',
        plugin: '<path d="M10 3v4a2 2 0 0 1-2 2H4v4a2 2 0 0 1 2 2h2v4h4v-2a2 2 0 0 1 2-2h2v-4h2V5a2 2 0 0 0-2-2h-4v2h-4V3z"/>',
        key: '<circle cx="8" cy="15" r="4"/><path d="M11 12l8-8M16 4l3 3M13 7l3 3"/>',
        refresh: '<path d="M20 11a8 8 0 1 0-2.3 6.3M20 5v6h-6"/>',
        plus: '<path d="M12 5v14M5 12h14"/>',
        edit: '<path d="M4 20l1-4L16.5 4.5a2.1 2.1 0 0 1 3 3L8 19l-4 1z"/>',
        trash: '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5"/>',
        search: '<circle cx="11" cy="11" r="6"/><path d="M20 20l-4.5-4.5"/>',
        close: '<path d="M5 5l14 14M19 5L5 19"/>',
        check: '<path d="M4 12.5l5 5L20 6.5"/>',
        warn: '<path d="M12 3L2 21h20L12 3zM12 10v5M12 18v.5"/>',
        info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8v.5"/>',
        logout: '<path d="M10 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h4M16 8l4 4-4 4M20 12H10"/>',
        menu: '<path d="M4 7h16M4 12h16M4 17h16"/>',
        link: '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 1 0-5.7-5.7L11.5 7M14 10a4 4 0 0 0-5.7 0l-3 3A4 4 0 1 0 11 18.7l1.5-1.5"/>',
        eye: '<path d="M2 12s3.5-6.5 10-6.5S22 12 22 12s-3.5 6.5-10 6.5S2 12 2 12z"/><circle cx="12" cy="12" r="2.5"/>',
        inbox: '<path d="M4 13h4l2 3h4l2-3h4M4 13l2.5-8h11L20 13v6a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-6z"/>',
        puzzle: '<path d="M9 4a2 2 0 1 1 4 0v1h2a1 1 0 0 1 1 1v2h-1a2 2 0 1 0 0 4h1v2a1 1 0 0 1-1 1h-2v-1a2 2 0 1 0-4 0v1H7a1 1 0 0 1-1-1v-2h1a2 2 0 1 0 0-4H6V6a1 1 0 0 1 1-1h2V4z"/>',
        blocks: '<rect x="3" y="3" width="8" height="8" rx="1.5"/><rect x="13" y="3" width="8" height="8" rx="1.5"/><rect x="3" y="13" width="8" height="8" rx="1.5"/><path d="M17 13v8M13 17h8"/>',
        mail: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
        rocket: '<path d="M12 15c-3 1.5-4.5 4-5 7 3-.5 5.5-2 7-5M9 12l-3 1-2-2 4-4a12 12 0 0 1 8-4c1 3 .5 6-1.5 9L9 12zM6.5 15.5L5 17M12 9h.01"/>',
        back: '<path d="M11 5l-7 7 7 7M4 12h16"/>',
        'alert-triangle': '<path d="M12 3L2 20h20L12 3zM12 9v5M12 17v.5"/>',
        'arrow-in': '<path d="M12 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h6M20 12H9M14 8l4 4-4 4"/>',
        clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/>',
        code: '<path d="M8 8l-4 4 4 4M16 8l4 4-4 4M14 4l-4 16"/>',
        copy: '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1"/>',
        cube: '<path d="M12 3l8 4.5v9L12 21l-8-4.5v-9L12 3zM12 3v18M4 7.5l8 4.5 8-4.5"/>',
        download: '<path d="M12 3v12M7 11l5 5 5-5M4 20h16"/>',
        external: '<path d="M14 4h6v6M20 4l-9 9M18 13v5a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h5"/>',
        flame: '<path d="M12 3c1 3 4 4.5 4 8a4 4 0 1 1-8 0c0-1.5.7-2.5 1.5-3.5C10 9 11 6 12 3z"/>',
        list: '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
        sparkles: '<path d="M12 4l1.6 4.4L18 10l-4.4 1.6L12 16l-1.6-4.4L6 10l4.4-1.6L12 4zM19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8L19 15z"/>'
    };
    function icon(name, size) {
        var p = PATHS[name] || '';
        return '<svg width="' + (size || 16) + '" height="' + (size || 16) + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' + p + '</svg>';
    }

    /* ---------- 加载进度条 ---------- */
    var pending = 0, prog = null;
    function progressStart() {
        pending++;
        if (!prog) { prog = el('div', 'n-progress'); document.body.appendChild(prog); }
        prog.style.width = '30%';
        prog.classList.add('go');
        setTimeout(function () { if (pending > 0) prog.style.width = '70%'; }, 120);
    }
    function progressDone() {
        pending = Math.max(0, pending - 1);
        if (pending > 0) return;
        if (!prog) return;
        prog.style.width = '100%';
        setTimeout(function () {
            prog.classList.remove('go');
            prog.style.width = '0';
        }, 250);
    }

    /* ---------- 请求封装（CSRF 滚动） ---------- */
    function rollToken(resp) {
        if (resp && typeof resp.csrf_token === 'string' && resp.csrf_token) {
            nav.csrfToken = resp.csrf_token;
        }
    }
    function toLogin() {
        var top = window.top || window;
        top.location.href = nav.base + '/login.php?msg=timeout';
    }
    /* 把普通对象编码为 form-urlencoded：
     * - 数组值 -> key[]=v（PHP 数组约定）
     * - 一层嵌套对象 -> key[sub]=v（PHP 关联数组约定，如 orders[siteId]） */
    function encodeForm(obj) {
        var usp = new URLSearchParams();
        Object.keys(obj || {}).forEach(function (k) {
            var v = obj[k];
            if (Array.isArray(v)) {
                v.forEach(function (x) { usp.append(k + '[]', x); });
            } else if (v && typeof v === 'object') {
                Object.keys(v).forEach(function (sub) { usp.set(k + '[' + sub + ']', v[sub]); });
            } else if (v !== null && v !== undefined) {
                usp.set(k, v);
            }
        });
        return usp.toString();
    }

    function request(url, opts) {
        opts = opts || {};
        var init = { method: opts.method || 'GET', credentials: 'same-origin', headers: {} };
        if (opts.method === 'POST') {
            init.headers['X-CSRF-TOKEN'] = nav.csrfToken;
            init.body = typeof opts.data === 'string' ? opts.data : encodeForm(opts.data || {});
            init.headers['Content-Type'] = 'application/x-www-form-urlencoded; charset=utf-8';
        } else if (opts.params) {
            var qs = new URLSearchParams();
            Object.keys(opts.params).forEach(function (k) {
                var v = opts.params[k];
                if (v !== null && v !== undefined && v !== '') qs.set(k, v);
            });
            var s = qs.toString();
            if (s) url += (url.indexOf('?') === -1 ? '?' : '&') + s;
        }
        if (opts.method !== 'POST') init.cache = 'no-store';
        return fetch(url, init).then(function (r) {
            return r.json().catch(function () { return { code: -1, success: false, message: '服务器响应异常（HTTP ' + r.status + '）' }; });
        }).then(function (json) {
            if (opts.showProgress !== false) progressDone();
            rollToken(json);
            if (json && (json.code === 401 || (!json.success && json.code === 401))) {
                nav.toast(json.message || '登录已过期', 'error');
                setTimeout(toLogin, 600);
                return Promise.reject(json);
            }
            return json;
        }, function (err) {
            if (opts.showProgress !== false) progressDone();
            throw err;
        });
    }
    function get(url, params, opts) { return request(url, Object.assign({ params: params }, opts || {})); }
    function post(url, data, opts) {
        data = Object.assign({}, data || {});
        return request(url, Object.assign({ method: 'POST', data: data }, opts || {}));
    }

    /* ---------- toast ---------- */
    var toastBox = null;
    function toast(msg, type, ms) {
        if (!toastBox) { toastBox = el('div', 'n-toasts'); document.body.appendChild(toastBox); }
        var t = el('div', 'n-toast n-toast-' + (type || 'success'));
        t.innerHTML = '<span class="n-toast-i">' + icon(type === 'error' ? 'close' : type === 'warn' ? 'warn' : type === 'info' ? 'info' : 'check', 15) + '</span><span>' + esc(msg) + '</span>';
        toastBox.appendChild(t);
        setTimeout(function () {
            t.classList.add('out');
            setTimeout(function () { t.remove(); }, 260);
        }, ms || 2200);
    }

    /* ---------- modal ---------- */
    function modal(opts) {
        opts = opts || {};
        var mask = el('div', 'n-modal-mask');
        var box = el('div', 'n-modal');
        if (opts.width) box.style.maxWidth = (isMobile() ? 'none' : opts.width + 'px');
        var hd = el('div', 'n-modal-hd', '<span>' + esc(opts.title || '') + '</span>');
        var x = el('button', 'n-modal-x', icon('close', 15));
        x.type = 'button';
        hd.appendChild(x);
        var bd = el('div', 'n-modal-bd');
        if (typeof opts.content === 'string') bd.innerHTML = opts.content;
        else if (opts.content) bd.appendChild(opts.content);
        box.appendChild(hd); box.appendChild(bd);

        var ft = null;
        if (opts.buttons && opts.buttons.length) {
            ft = el('div', 'n-modal-ft');
            opts.buttons.forEach(function (b) {
                var btn = el('button', 'n-btn ' + (b.class || ''), esc(b.text));
                btn.type = 'button';
                btn.onclick = function () { b.onClick && b.onClick(close, bd, btn); };
                ft.appendChild(btn);
            });
            box.appendChild(ft);
        }
        mask.appendChild(box);
        document.body.appendChild(mask);
        document.body.style.overflow = 'hidden';

        function close() {
            mask.remove();
            if (!document.querySelector('.n-modal-mask')) document.body.style.overflow = '';
            document.removeEventListener('keydown', onKey);
        }
        function onKey(e) { if (e.key === 'Escape') close(); }
        x.onclick = close;
        mask.addEventListener('mousedown', function (e) { if (e.target === mask) close(); });
        document.addEventListener('keydown', onKey);
        if (opts.onOpen) opts.onOpen(bd, close);
        var f = bd.querySelector('input:not([type=hidden]),textarea');
        if (f && !isMobile()) setTimeout(function () { f.focus(); }, 60);
        return { close: close, body: bd, footer: ft };
    }

    function confirm(opts, cb) {
        if (typeof opts === 'string') opts = { message: opts };
        var m = modal({
            title: opts.title || '操作确认',
            width: 400,
            content: '<div class="n-confirm-msg">' + esc(opts.message || '确定执行该操作？') +
                (opts.hint ? '<small>' + esc(opts.hint) + '</small>' : '') + '</div>',
            buttons: [
                { text: '取消', onClick: function (close) { close(); } },
                {
                    text: opts.okText || '确定',
                    class: opts.danger ? 'n-btn-danger' : 'n-btn-primary',
                    onClick: function (close) { close(); cb && cb(); }
                }
            ]
        });
        return m;
    }

    /* ---------- 自研表格 ----------
     * cols:[{key,title,width,align,sortable,templet(row)->html,cls}]
     * url+params(): 服务端分页模式（{code:0,count,data}）；rows(): 本地模式
     * 排序为当前数据集内客户端排序；翻页 AJAX 切换，不重载页面
     * -------------------------------- */
    function table(opts) {
        var mount = typeof opts.mount === 'string' ? document.querySelector(opts.mount) : opts.mount;
        if (!mount) return null;
        var cols = opts.columns || [];
        var page = 1, limit = opts.limit || 20;
        var sortKey = null, sortDir = 0;   // 0 无 / 1 升 / -1 降
        var rows = [], total = 0, loading = false;
        var remote = !!opts.url;

        var wrap = el('div', 'n-card');
        if (opts.toolbar) wrap.appendChild(buildToolbar(opts.toolbar));
        var scroll = el('div', 'n-table-scroll');
        var tb = el('table', 'n-table');
        var thead = el('thead'), tbody = el('tbody');
        tb.appendChild(thead); tb.appendChild(tbody); scroll.appendChild(tb);
        wrap.appendChild(scroll);
        var pager = el('div', 'n-pager');
        wrap.appendChild(pager);
        mount.innerHTML = '';
        mount.appendChild(wrap);

        /* 表头 */
        var trH = el('tr');
        cols.forEach(function (c, i) {
            var th = el('th');
            if (c.width) th.style.width = (typeof c.width === 'number' ? c.width + 'px' : c.width);
            if (c.align) th.style.textAlign = c.align;
            th.innerHTML = esc(c.title);
            if (c.sortable) {
                th.classList.add('n-th-sort');
                th.innerHTML += '<span class="n-sort-i"><b class="up"></b><b class="dn"></b></span>';
                th.onclick = function () {
                    if (sortKey !== c.key) { sortKey = c.key; sortDir = 1; }
                    else { sortDir = sortDir === 1 ? -1 : sortDir === -1 ? 0 : 1; if (!sortDir) sortKey = null; }
                    renderBody();
                };
            }
            trH.appendChild(th);
        });
        thead.appendChild(trH);

        function markSort() {
            var ths = thead.children[0].children;
            cols.forEach(function (c, i) {
                ths[i].classList.remove('sorted-asc', 'sorted-desc');
                if (c.sortable && c.key === sortKey) ths[i].classList.add(sortDir === 1 ? 'sorted-asc' : 'sorted-desc');
            });
        }

        function sortedRows() {
            if (!sortKey || !sortDir) return rows;
            var col = null;
            for (var i = 0; i < cols.length; i++) if (cols[i].key === sortKey) col = cols[i];
            var arr = rows.slice();
            arr.sort(function (a, b) {
                var x = a[sortKey], y = b[sortKey];
                if (col && col.sortValue) { x = col.sortValue(a); y = col.sortValue(b); }
                if (typeof x === 'number' && typeof y === 'number') return (x - y) * sortDir;
                x = String(x == null ? '' : x); y = String(y == null ? '' : y);
                return x.localeCompare(y, 'zh') * sortDir;
            });
            return arr;
        }

        function renderBody() {
            markSort();
            var data = sortedRows();
            if (opts.remoteLocalPage) { /* 预留 */ }
            tbody.innerHTML = '';
            if (!loading && !data.length) {
                var trE = el('tr');
                var tdE = el('td', 'n-table-empty');
                tdE.colSpan = cols.length;
                tdE.innerHTML = '<div style="padding:34px 0;text-align:center;color:var(--n-text-3)">' + icon('inbox', 34) + '<div style="margin-top:8px">暂无数据</div></div>';
                tdE.style.padding = '0';
                trE.appendChild(tdE);
                tbody.appendChild(trE);
            }
            data.forEach(function (row, idx) {
                var tr = el('tr');
                cols.forEach(function (c) {
                    var td = el('td');
                    if (c.cls) td.className = c.cls;
                    if (c.align) td.style.textAlign = c.align;
                    var v = row[c.key];
                    if (c.templet) v = c.templet(row, idx);
                    else if (v == null) v = '';
                    if (typeof v === 'string') td.innerHTML = v;
                    else if (v instanceof Node) td.appendChild(v);
                    else td.textContent = String(v);
                    tr.appendChild(td);
                });
                tbody.appendChild(tr);
            });
            renderPager();
        }

        function renderPager() {
            pager.innerHTML = '';
            if (!remote && !opts.localPager) {
                var s0 = el('span');
                s0.textContent = '共 ' + data_local_count() + ' 条';
                pager.appendChild(s0);
                return;
            }
            var pages = Math.max(1, Math.ceil(total / limit));
            if (pages <= 1 && total <= limit && !opts.alwaysPager) {
                var s = el('span');
                s.textContent = '共 ' + total + ' 条';
                pager.appendChild(s);
                return;
            }
            var info = el('span');
            info.textContent = '共 ' + total + ' 条，第 ' + page + '/' + pages + ' 页';
            pager.appendChild(info);
            pager.appendChild(el('span', 'n-spacer'));

            var sizeSel = el('select', 'n-select');
            (opts.limits || [10, 20, 50, 100]).forEach(function (n) {
                var o = el('option'); o.value = n; o.textContent = n + ' 条/页';
                if (n === limit) o.selected = true;
                sizeSel.appendChild(o);
            });
            sizeSel.onchange = function () { limit = parseInt(sizeSel.value, 10); page = 1; load(); };
            pager.appendChild(sizeSel);

            function pbtn(label, p, dis, on) {
                var b = el('button', 'n-pg-btn' + (on ? ' on' : ''), esc(label));
                b.type = 'button';
                if (dis) b.disabled = true;
                else b.onclick = function () { page = p; load(); };
                pager.appendChild(b);
            }
            pbtn('‹', page - 1, page <= 1);
            var nums = pageNums(page, pages);
            nums.forEach(function (n) {
                if (n === '…') { pager.appendChild(el('span', '', '<span style="padding:0 2px;color:var(--n-text-3)">…</span>')); return; }
                pbtn(String(n), n, false, n === page);
            });
            pbtn('›', page + 1, page >= pages);
        }
        function data_local_count() { return rows.length; }

        var lastParams = null;
        function load(params) {
            if (params !== undefined) lastParams = params;
            if (loading) return;
            loading = true;
            if (remote) {
                var p = Object.assign({}, (opts.params ? opts.params() : lastParams || {}));
                p.page = page; p.limit = limit;
                if (opts.action) p.action = opts.action;
                get(opts.url, p).then(function (resp) {
                    loading = false;
                    if (resp && resp.code === 0) { rows = resp.data || []; total = resp.count || rows.length; }
                    else if (resp && resp.success) { rows = resp.data || []; total = resp.total || rows.length; }
                    else { rows = []; total = 0; if (resp && resp.message) toast(resp.message, 'error'); }
                    renderBody();
                    opts.onLoad && opts.onLoad(rows, total);
                }).catch(function () { loading = false; rows = []; total = 0; renderBody(); });
            } else {
                var r = opts.rows ? opts.rows() : [];
                rows = r; total = r.length;
                if (!opts.localPager) {
                    /* 本地不分页：直接渲染全部 */
                    loading = false; renderBody(); opts.onLoad && opts.onLoad(rows, total); return;
                }
                var pages = Math.max(1, Math.ceil(total / limit));
                if (page > pages) page = pages;
                rows = rows.slice((page - 1) * limit, page * limit);
                loading = false; renderBody(); opts.onLoad && opts.onLoad(rows, total);
            }
        }

        function buildToolbar(cfg) {
            var bar = el('div', 'n-toolbar');
            (cfg.items || []).forEach(function (it) {
                var node;
                if (it.type === 'search') {
                    node = el('input', 'n-input n-search');
                    node.placeholder = it.placeholder || '搜索…';
                    node.onkeydown = function (e) { if (e.key === 'Enter') { page = 1; load(); } };
                    if (it.id) node.id = it.id;
                    if (it.enterReset !== false) {}
                } else if (it.type === 'select') {
                    node = el('select', 'n-select');
                    if (it.id) node.id = it.id;
                    (it.options || []).forEach(function (o) {
                        var op = el('option', '', esc(o.text));
                        op.value = o.value;
                        node.appendChild(op);
                    });
                    node.onchange = function () { page = 1; load(); };
                } else if (it.type === 'btn') {
                    node = el('button', 'n-btn ' + (it.class || ''), (it.icon ? icon(it.icon, 14) : '') + esc(it.text));
                    node.type = 'button';
                    node.onclick = it.onClick;
                    if (it.id) node.id = it.id;
                } else if (it.type === 'spacer') {
                    node = el('span', 'n-spacer');
                } else if (it.type === 'html') {
                    node = el('span', it.cls || '', it.html);
                }
                if (node && it.df) node.setAttribute('data-f', it.df);
                if (node) bar.appendChild(node);
            });
            return bar;
        }

        renderBody();
        if (!remote && !opts.rows) { /* 空表 */ } else if (opts.autoload !== false) load();

        return {
            reload: function (resetPage) { if (resetPage !== false) page = 1; load(); },
            setParams: function (p) { lastParams = p; },
            element: wrap
        };
    }

    function pageNums(cur, pages) {
        if (pages <= 7) { var a = []; for (var i = 1; i <= pages; i++) a.push(i); return a; }
        var out = [1];
        if (cur > 3) out.push('…');
        for (var j = Math.max(2, cur - 1); j <= Math.min(pages - 1, cur + 1); j++) out.push(j);
        if (cur < pages - 2) out.push('…');
        out.push(pages);
        return out;
    }

    /* 动态加载脚本（片段内 <script src> 用；保证顺序与完成回调） */
    function loadScript(src) {
        return new Promise(function (resolve, reject) {
            var s = document.createElement('script');
            s.src = src;
            s.onload = function () { s.remove(); resolve(); };
            s.onerror = function () { s.remove(); reject(new Error('脚本加载失败: ' + src)); };
            document.head.appendChild(s);
        });
    }

    /* ---------- 外壳路由（经典内容切换 + 页面保活缓存） ---------- */
    /* 页面保活：已加载过的 SPA 片段缓存在内存中，切回时直接恢复 DOM，
       避免重复 fetch + 重新初始化（表格/图表/表单状态均保留）。
       缓存上限 KEEP_MAX，超出后淘汰最久未访问的页面。 */
    var KEEP_MAX = 8;
    var keepOrder = [];         // 最近使用的页面 key，末尾最新
    var keepStore = {};         // key -> {html}
    var currentPage = null;     // 当前展示中的页面 key（用于离开时重新快照）
    function keepGet(name) { return keepStore[name] || null; }
    function keepPut(name, html) {
        keepStore[name] = { html: html };
        keepOrder = keepOrder.filter(function (k) { return k !== name; });
        keepOrder.push(name);
        while (keepOrder.length > KEEP_MAX) {
            var evict = keepOrder.shift();
            delete keepStore[evict];
        }
    }
    function keepTouch(name) {
        keepOrder = keepOrder.filter(function (k) { return k !== name; });
        keepOrder.push(name);
    }

    function execScripts(html, mountEl) {
        var srcs = [];
        html = html.replace(/<script\b[^>]*\bsrc=["']([^"']+)["'][^>]*>\s*<\/script>/gi, function (_, src) {
            srcs.push(src); return '';
        });
        var inlines = [];
        html = html.replace(/<script\b[^>]*>([\s\S]*?)<\/script>/gi, function (_, body) {
            if (body.trim()) inlines.push(body);
            return '';
        });
        mountEl.innerHTML = html;
        var chain = Promise.resolve();
        srcs.forEach(function (src) {
            chain = chain.then(function () { return loadScript(src).catch(function () { /* 容忍单个脚本失败 */ }); });
        });
        return chain.then(function () {
            inlines.forEach(function (code) {
                var s = document.createElement('script');
                s.textContent = code;
                mountEl.appendChild(s);
                s.remove();
            });
        });
    }

    /* 骨架屏：与多数列表页结构近似（标题行 + 卡片 + 行条目），纯 CSS 动画 */
    function skeletonHtml() {
        return '<div class="n-skel" aria-hidden="true">' +
            '<div class="n-skel-line" style="width:180px;height:22px"></div>' +
            '<div class="n-skel-card">' +
            '<div class="n-skel-line" style="width:38%"></div>' +
            '<div class="n-skel-line" style="width:62%"></div>' +
            '<div class="n-skel-line" style="width:50%"></div>' +
            '<div class="n-skel-line" style="width:70%"></div>' +
            '</div>' +
            '<div class="n-skel-card n-skel-rows">' +
            new Array(5 + 1).join('<div class="n-skel-row"><i></i><b></b><u></u><em></em></div>') +
            '</div>' +
            '</div>';
    }

    function router(opts) {
        var content = document.getElementById('n-content');
        var titleEl = document.getElementById('n-head-title');
        var pages = opts.pages || {};   // name -> {title, url(带?v=), frame?}

        /* 离开当前页面时重新快照，保住用户停留期间产生的 DOM 状态
           （表单输入、Tab 位置等）。必须在 router 闭包内才能访问 content。 */
        function keepSnapshot() {
            if (currentPage && keepStore[currentPage]) {
                keepStore[currentPage].html = content.innerHTML;
            }
        }
        var firstHash = (location.hash || '').replace(/^#\/?/, '');

        function setActive(name) {
            document.querySelectorAll('.n-mi[data-route]').forEach(function (m) {
                m.classList.toggle('on', m.getAttribute('data-route') === name);
            });
            // 深链（如直接访问 #/plugins）或跨组跳转后，确保高亮项所在分组是展开的
            var g = activeMenuGroup();
            if (g && !g.classList.contains('open')) openMenuGroup(g);
        }
        function go(name, push) {
            var pg = pages[name];
            if (!pg) return;
            if (titleEl) titleEl.textContent = pg.title || '';
            document.title = (pg.title || '') + ' - ' + nav.siteName + ' 管理后台';
            setActive(name);
            if (isMobile()) closeDrawer();
            if (push !== false) history.replaceState(null, '', '#/' + name);

            if (pg.placeholder) {
                content.innerHTML = '<div class="n-card"><div class="n-card-bd" style="text-align:center;padding:60px 16px;color:var(--n-text-3)">'
                    + nav.icon(pg.icon || 'settings', 40)
                    + '<div style="margin-top:12px;font-size:15px;color:var(--n-text-2)">' + esc(pg.title) + '</div>'
                    + '<div style="margin-top:6px;font-size:13px">该页面正在迁移到手写皮肤，样板页验收后统一跟上</div></div></div>';
                return;
            }

            // 每次进入都重新请求页面片段并执行脚本，确保列表和统计数据是最新的。

            progressStart();
            content.innerHTML = skeletonHtml();
            var pre = pg.js ? loadScript('/assets/admin/js/' + pg.js).catch(function () {}) : Promise.resolve();
            pre.then(function () { return fetch(pg.url, { credentials: 'same-origin' }); }).then(function (r) {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.text();
            }).then(function (html) {
                return execScripts(html, content).then(function () {
                    progressDone();
                    currentPage = name;
                    keepPut(name, content.innerHTML);
                    if (typeof window.NAV_PAGE_INIT === 'function') window.NAV_PAGE_INIT(name, content);
                });
            }).catch(function () {
                progressDone();
                content.innerHTML = '<div class="n-card"><div class="n-card-bd" style="text-align:center;color:var(--n-danger)">页面加载失败，请重试</div></div>';
            });
        }
        document.querySelectorAll('.n-mi[data-page]').forEach(function (m) {
            m.onclick = function (e) { e.preventDefault(); go(m.getAttribute('data-page')); };
        });
        return { go: go };
    }

    /* 移动端抽屉 */
    function openDrawer() {
        var side = document.getElementById('n-side');
        var mask = document.getElementById('n-mask');
        if (side) side.classList.add('open');
        if (mask) mask.classList.add('show');
    }
    function closeDrawer() {
        var side = document.getElementById('n-side');
        var mask = document.getElementById('n-mask');
        if (side) side.classList.remove('open');
        if (mask) mask.classList.remove('show');
    }

    /* 单组的展开 / 收起：同时维护 .open 类与 data-open 属性
       —— data-open 是服务端也会写的权威标记（CSS 两条规则都认），两者保持一致。 */
    function setGroupOpen(group, on) {
        var title = group.querySelector('.n-mg-title');
        group.classList.toggle('open', !!on);
        if (on) group.setAttribute('data-open', '1');
        else group.removeAttribute('data-open');
        if (title) title.setAttribute('aria-expanded', on ? 'true' : 'false');
    }

    /* 手风琴：只展开传入的那一组，其余收起 */
    function openMenuGroup(group) {
        document.querySelectorAll('.n-mg').forEach(function (other) {
            if (other !== group) setGroupOpen(other, false);
        });
        if (!group) return;
        setGroupOpen(group, true);
    }

    /* 当前高亮项（.n-mi.on）所在的分组；没有高亮项时返回 null */
    function activeMenuGroup() {
        var active = document.querySelector('.n-mi.on');
        return active ? active.closest('.n-mg') : null;
    }

    function initMenuGroups() {
        var groups = document.querySelectorAll('.n-mg');
        // 初始展开哪一组，优先级：
        //   1) 服务端标注的 data-open（插件 / 主题配置页属于「扩展功能」组）
        //   2) 当前高亮项所在组（SPA 深链，如 #/plugins 在「系统管理」组）
        //   3) 第一组
        // 注意：绝不能写死展开第 0 组 —— 那样打开插件配置时当前页所在组是收起的。
        var target = document.querySelector('.n-mg[data-open]') || activeMenuGroup();
        if (!target && groups.length) target = groups[0];
        groups.forEach(function (group) {
            var title = group.querySelector('.n-mg-title');
            if (!title) return;
            title.onclick = function () {
                if (group.classList.contains('open') || group.hasAttribute('data-open')) {
                    setGroupOpen(group, false);
                } else {
                    openMenuGroup(group);
                }
            };
        });
        if (target) openMenuGroup(target);
    }

    /* ---------- 表单序列化辅助 ---------- */
    function formData(root) {
        var out = {};
        root.querySelectorAll('input[name],select[name],textarea[name]').forEach(function (i) {
            if (i.type === 'checkbox') out[i.name] = i.checked ? (i.value || '1') : '0';
            else if (i.type === 'radio') { if (i.checked) out[i.name] = i.value; }
            else out[i.name] = i.value;
        });
        return out;
    }

    /* 状态徽标公共渲染 */
    var STATUS_MAP = {
        published: ['已发布', 'green'],
        active:    ['已发布', 'green'],
        pending:   ['待审核', 'orange'],
        rejected:  ['已驳回', 'red'],
        offline:   ['已下线', 'gray'],
        hidden:    ['已隐藏', 'gray']
    };
    function statusBadge(s) {
        var m = STATUS_MAP[s] || [s, 'gray'];
        return '<span class="n-badge n-badge-' + m[1] + '">' + esc(m[0]) + '</span>';
    }

    nav.icon = icon;
    nav.esc = esc;
    nav.el = el;
    nav.get = get;
    nav.post = post;
    nav.request = request;
    nav.toast = toast;
    nav.modal = modal;
    nav.confirm = confirm;
    nav.table = table;
    nav.router = router;
    nav.formData = formData;
    nav.statusBadge = statusBadge;
    nav.openDrawer = openDrawer;
    nav.closeDrawer = closeDrawer;
    nav.csrf = function () { return nav.csrfToken; };
    /* 重同步 CSRF：GET csrf.php（generateCSRFToken 只读不轮换），
     * 用于调用不回传 token 的外部接口（如前台网关 fetch-tdk 会轮换会话 token）后补齐 */
    nav.resyncCsrf = function () {
        return get(nav.apiBase + '/csrf.php', {}, { showProgress: false }).then(function (r) {
            rollToken(r);
            return nav.csrfToken;
        });
    };
    nav.syncUpdateBadge = function (hasUpdate) {
        var link = document.querySelector('.n-mi[data-route="update"]');
        if (!link) return;
        var dot = link.querySelector('.n-side-dot');
        if (!dot && hasUpdate) {
            dot = document.createElement('span');
            dot.className = 'n-side-dot';
            dot.setAttribute('aria-label', '发现新版本');
            link.appendChild(dot);
        }
        if (dot) dot.hidden = !hasUpdate;
    };
    nav.showUpdatePrompt = function (r) {
        if (!r || !r.has_update || !nav.modal) return;
        var version = String(r.version || '');
        if (nav.updatePromptVersion === version) return;
        var dismissed = {};
        try { dismissed = JSON.parse(localStorage.getItem('nav_update_dismissed') || '{}'); } catch (e) {}
        if (dismissed.version === version && Number(dismissed.until || 0) > Date.now()) return;
        nav.updatePromptVersion = version;

        var changelog = r.changelog ? '<div class="n-log" style="max-height:180px;margin-top:10px">' + esc(r.changelog) + '</div>' : '';
        nav.modal({
            title: '发现新版本 v' + version,
            width: 520,
            content: '<div>当前版本 <strong>v' + esc(r.currentVersion || '') + '</strong>，可更新到 <strong>v' + esc(version) + '</strong>。</div>' + changelog,
            buttons: [
                { text: '暂不更新', onClick: function (close) {
                    try { localStorage.setItem('nav_update_dismissed', JSON.stringify({ version: version, until: Date.now() + 86400000 })); } catch (e) {}
                    close();
                }},
                { text: '前往更新', class: 'n-btn-primary', onClick: function (close) {
                    close();
                    var link = document.querySelector('.n-mi[data-route="update"]');
                    if (link) link.click();
                }}
            ]
        });
    };
    nav.checkUpdateBadge = function () {
        if (!nav.csrfToken || nav.updateCheckRunning) return;
        nav.updateCheckRunning = true;
        post(nav.apiBase + '/update.php', { action: 'check' }, { showProgress: false }).then(function (r) {
            if (r && r.success) {
                nav.syncUpdateBadge(!!r.has_update);
                if (r.has_update) nav.showUpdatePrompt(r);
            }
        }).catch(function () {}).then(function () { nav.updateCheckRunning = false; });
    };
    nav.startUpdatePolling = function () {
        nav.checkUpdateBadge();
        if (!nav.updatePollTimer) nav.updatePollTimer = setInterval(nav.checkUpdateBadge, 300000);
    };

    /* ---------- 极简 SVG 图表（无 echarts） ---------- */

    /* ---------- 极简 SVG 图表（无 echarts） ---------- */
    function fmtNum(n) {
        n = Number(n) || 0;
        return n >= 10000 ? (n / 10000).toFixed(1).replace(/\.0$/, '') + '万' : String(n);
    }
    // 趋势面积图：series [{date,count}]
    function trendChart(series) {
        var w = 100, h = 34, max = 1, i;
        for (i = 0; i < series.length; i++) if (series[i].count > max) max = series[i].count;
        var step = series.length > 1 ? w / (series.length - 1) : w;
        var pts = series.map(function (p, k) {
            return (k * step).toFixed(2) + ',' + (h - (p.count / max) * (h - 4) - 2).toFixed(2);
        });
        var area = 'M0,' + h + ' L' + pts.join(' L') + ' L' + w + ',' + h + ' Z';
        var last = series[series.length - 1] || { date: '', count: 0 };
        var first = series[0] || { date: '', count: 0 };
        return '' +
            '<div class="n-trend">' +
            '<svg viewBox="0 0 ' + w + ' ' + h + '" preserveAspectRatio="none">' +
            '<path d="' + area + '" class="n-trend-fill"/>' +
            '<polyline points="' + pts.join(' ') + '" class="n-trend-line"/>' +
            '</svg></div>' +
            '<div class="n-trend-meta"><span>' + esc((first.date || '').slice(5)) + ' → ' + esc((last.date || '').slice(5)) + '</span>' +
            '<span>区间峰值 ' + max + '</span></div>';
    }
    // 横向条形分布：items [{name,pct,count}]
    function barChart(items) {
        if (!items || !items.length) return '<div class="n-empty">暂无数据</div>';
        var h = '';
        items.forEach(function (it) {
            h += '<div class="n-bar-row">' +
                '<span class="n-bar-label" title="' + esc(it.name) + '">' + esc(it.name) + '</span>' +
                '<span class="n-bar-track"><i style="width:' + Math.max(2, Math.min(100, it.pct || 0)) + '%"></i></span>' +
                '<span class="n-bar-val">' + (it.count != null ? it.count : '') + (it.pct ? ' · ' + it.pct + '%' : '') + '</span>' +
                '</div>';
        });
        return '<div class="n-bars">' + h + '</div>';
    }
    // 排名列表：items [{name, value}]
    function rankList(items, unit) {
        if (!items || !items.length) return '<div class="n-empty">暂无数据</div>';
        var max = 0;
        items.forEach(function (it) { if (it.value > max) max = it.value; });
        return '<ol class="n-rank">' + items.map(function (it, i) {
            return '<li><span class="n-rank-i n-rank-' + (i < 3 ? (i + 1) : 'n') + '">' + (i + 1) + '</span>' +
                '<span class="n-rank-name" title="' + esc(it.name) + '">' + esc(it.name) + '</span>' +
                '<span class="n-rank-track"><i style="width:' + (max ? Math.max(4, it.value / max * 100) : 0) + '%"></i></span>' +
                '<span class="n-rank-val">' + fmtNum(it.value) + (unit || '') + '</span></li>';
        }).join('') + '</ol>';
    }
    nav.chart = { trend: trendChart, bar: barChart, rank: rankList, fmtNum: fmtNum };

    window.NAV = nav;

    /* 壳层菜单占位图标填充：<i data-icon="globe"></i> -> 内联 SVG */
    function paintIcons(root) {
        (root || document).querySelectorAll('i[data-icon]').forEach(function (i) {
            if (i.dataset.painted) return;
            i.dataset.painted = '1';
            i.innerHTML = icon(i.getAttribute('data-icon'), 16);
            i.style.display = 'inline-flex';
        });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { paintIcons(); initMenuGroups(); nav.startUpdatePolling(); });
    } else {
        paintIcons();
        initMenuGroups();
        nav.startUpdatePolling();
    }
    nav.paintIcons = paintIcons;
})(window, document);
