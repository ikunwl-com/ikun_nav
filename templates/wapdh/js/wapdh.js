/* wapdh —— 文字导航主题的交互
   只做六件事：明暗切换、复制、轻提示、访问计数、评分、问题反馈。没有图表库、没有图标库。 */
(function () {
    'use strict';

    var root = document.documentElement;

    /* ---------- 轻提示 ---------- */
    function toast(msg, type) {
        var box = document.getElementById('wToast');
        if (!box) {
            box = document.createElement('div');
            box.id = 'wToast';
            box.className = 'w-toast';
            box.setAttribute('role', 'status');
            box.setAttribute('aria-live', 'polite');
            document.body.appendChild(box);
        }
        box.textContent = msg;
        box.className = 'w-toast on' + (type === 'err' ? ' err' : '');
        clearTimeout(box._t);
        box._t = setTimeout(function () { box.className = 'w-toast'; }, 2600);
    }

    function csrf() {
        var m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.getAttribute('content') : '';
    }

    /* ---------- 明暗切换 ---------- */
    var tg = document.getElementById('wThemeToggle');
    function paintToggle() {
        if (!tg) return;
        // 按钮上写的是「接下来会切到哪个」，当前暗色就显示「亮」
        tg.textContent = root.getAttribute('data-theme') === 'dark' ? '亮' : '暗';
        tg.setAttribute('title', root.getAttribute('data-theme') === 'dark' ? '切到浅色' : '切到暗色');
    }
    paintToggle();
    if (tg) {
        tg.addEventListener('click', function () {
            var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-theme', next);
            try { localStorage.setItem('wapdh-theme', next); } catch (e) {}
            var c = next === 'dark' ? '#131312' : '#fbfaf7';
            var metas = document.querySelectorAll('meta[name="theme-color"]');
            for (var i = 0; i < metas.length; i++) metas[i].setAttribute('content', c);
            paintToggle();
        });
    }
    // 系统明暗变了，且用户没手动选过，就跟着变
    var mq = window.matchMedia('(prefers-color-scheme: dark)');
    var onSystem = function (e) {
        var stored = null;
        try { stored = localStorage.getItem('wapdh-theme'); } catch (err) {}
        if (stored === 'light' || stored === 'dark') return;
        root.setAttribute('data-theme', e.matches ? 'dark' : 'light');
        paintToggle();
    };
    if (mq.addEventListener) mq.addEventListener('change', onSystem);
    else if (mq.addListener) mq.addListener(onSystem);

    /* ---------- 复制 [data-copy="#id"] ---------- */
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-copy]');
        if (!btn) return;
        var src = document.querySelector(btn.getAttribute('data-copy'));
        if (!src) return;
        var text = src.textContent.trim();
        var done = function (ok) {
            toast(ok ? '已复制' : '复制失败，请手动选中', ok ? '' : 'err');
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(function () { done(true); }, function () { done(false); });
        } else {
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.top = '-9999px';
            document.body.appendChild(ta);
            ta.select();
            var ok = false;
            try { ok = document.execCommand('copy'); } catch (err) { ok = false; }
            document.body.removeChild(ta);
            done(ok);
        }
    });

    /* ---------- 访问网站：先记一次点入，再走 go.php 过渡页 ---------- */
    var go = document.querySelector('.w-go');
    if (go) {
        go.addEventListener('click', function (e) {
            var id = this.getAttribute('data-site-id');
            var href = this.getAttribute('href');
            if (!id || !href) return;
            e.preventDefault();
            fetch('/api/?endpoint=click', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'id=' + encodeURIComponent(id)
            }).catch(function () {});
            window.open(href, '_blank');
        });
    }

    /* ---------- 更新数据 ---------- */
    var upd = document.getElementById('btnUpdateMeta');
    if (upd) {
        upd.addEventListener('click', function () {
            var btn = this;
            var label = btn.textContent;
            btn.disabled = true;
            btn.textContent = '更新中…';
            fetch('/api/?endpoint=update-meta', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf() },
                body: JSON.stringify({ site_id: btn.getAttribute('data-site-id'), url: btn.getAttribute('data-url') })
            })
            .then(function (res) {
                var ct = res.headers.get('content-type') || '';
                if (ct.indexOf('json') === -1) throw new TypeError('non-json');
                return res.json();
            })
            .then(function (data) {
                if (data.success) {
                    toast('数据已更新');
                    setTimeout(function () { location.reload(); }, 700);
                } else {
                    toast(data.message || '更新失败', 'err');
                    btn.disabled = false;
                    btn.textContent = label;
                }
            })
            .catch(function (err) {
                toast(err && err.message === 'non-json' ? '更新失败：接口返回的不是 JSON，多半是 PHP 报错，看下服务器日志' : '网络错误，请重试', 'err');
                btn.disabled = false;
                btn.textContent = label;
            });
        });
    }

    /* ---------- 分享（复制「标题 + 链接」） ---------- */
    var share = document.getElementById('btnShareSite');
    if (share) {
        share.addEventListener('click', function () {
            var title = share.getAttribute('data-share-title') || '';
            var text = (title ? title.trim() + '\n' : '') + window.location.href;
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(function () { toast('已复制，可以粘贴分享'); }, function () { toast('复制失败', 'err'); });
            } else {
                var ta = document.createElement('textarea');
                ta.value = text;
                ta.style.position = 'fixed';
                ta.style.top = '-9999px';
                document.body.appendChild(ta);
                ta.select();
                var ok = false;
                try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
                document.body.removeChild(ta);
                toast(ok ? '已复制，可以粘贴分享' : '复制失败', ok ? '' : 'err');
            }
        });
    }

    /* ---------- 评分 ---------- */
    var starsBox = document.getElementById('ratingStars');
    if (starsBox) {
        var stars = Array.prototype.slice.call(starsBox.querySelectorAll('.star'));
        var avgEl = document.getElementById('ratingAvg');
        var cntEl = document.getElementById('ratingCount');

        var paint = function (n) {
            stars.forEach(function (s, i) { s.classList.toggle('on', i < n); });
        };
        var current = function () { return parseFloat(avgEl ? avgEl.textContent : '0') || 0; };

        stars.forEach(function (star) {
            star.addEventListener('mouseenter', function () { paint(parseInt(star.getAttribute('data-rating'), 10)); });
            star.addEventListener('click', function () {
                var rating = parseInt(star.getAttribute('data-rating'), 10);
                var fd = new FormData();
                fd.append('id', starsBox.getAttribute('data-site-id'));
                fd.append('rating', rating);
                fetch('/api/rate', { method: 'POST', body: fd })
                    .then(function (r) {
                        var ct = r.headers.get('content-type') || '';
                        if (ct.indexOf('json') === -1) throw new TypeError('non-json');
                        return r.json();
                    })
                    .then(function (d) {
                        if (d.code === 0) {
                            if (avgEl) avgEl.textContent = Number(d.data.avg_rating).toFixed(1);
                            if (cntEl) cntEl.textContent = d.data.total_ratings + ' 人评分';
                            paint(Math.round(Number(d.data.avg_rating)));
                            toast('评分成功，谢谢');
                        } else {
                            toast(d.msg || '评分失败', 'err');
                        }
                    })
                    .catch(function () { toast('评分失败，请稍后再试', 'err'); });
            });
            // 键盘也能打分
            star.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    star.click();
                }
            });
        });
        starsBox.addEventListener('mouseleave', function () { paint(Math.round(current())); });
    }

    /* ---------- 问题反馈 ---------- */
    var modal = document.getElementById('feedbackModal');
    var fbBtn = document.getElementById('btnFeedback');

    function closeModal() {
        if (!modal) return;
        modal.classList.remove('on');
        document.body.style.overflow = '';
        var m = document.getElementById('wFbMsg');
        if (m) m.textContent = '';
    }

    if (fbBtn && modal) {
        fbBtn.addEventListener('click', function () {
            modal.classList.add('on');
            document.body.style.overflow = 'hidden';
            var ta = document.getElementById('wFbContent');
            if (ta) setTimeout(function () { ta.focus(); }, 40);
        });
        modal.addEventListener('click', function (e) {
            if (e.target.closest('[data-close]')) closeModal();
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeModal();
        });
    }

    var fbSubmit = document.getElementById('wFbSubmit');
    if (fbSubmit) {
        fbSubmit.addEventListener('click', function () {
            var msgBox = document.getElementById('wFbMsg');
            var content = document.getElementById('wFbContent');
            var email = document.getElementById('wFbEmail');
            var typeEl = document.querySelector('input[name="fbType"]:checked');
            if (!content || !content.value.trim()) {
                if (msgBox) msgBox.innerHTML = '<div class="w-alert err">请填写反馈内容</div>';
                return;
            }
            var btn = this;
            btn.disabled = true;
            btn.textContent = '提交中…';
            fetch('/api/?endpoint=feedback', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    site_id: btn.getAttribute('data-site-id'),
                    type: typeEl ? typeEl.value : 'other',
                    content: content.value.trim(),
                    email: email ? email.value.trim() : ''
                })
            })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.success) {
                    if (msgBox) msgBox.innerHTML = '<div class="w-alert ok">' + (d.message || '已提交') + '</div>';
                    content.value = '';
                    if (email) email.value = '';
                    setTimeout(closeModal, 1200);
                } else if (msgBox) {
                    msgBox.innerHTML = '<div class="w-alert err">' + (d.message || '提交失败') + '</div>';
                }
                btn.disabled = false;
                btn.textContent = '提交反馈';
            })
            .catch(function () {
                if (msgBox) msgBox.innerHTML = '<div class="w-alert err">网络错误，请重试</div>';
                btn.disabled = false;
                btn.textContent = '提交反馈';
            });
        });
    }

    /* ---------- 回到顶部 ---------- */
    var top = document.createElement('button');
    top.type = 'button';
    top.className = 'w-top-btn';
    top.textContent = '↑ 顶部';
    top.setAttribute('aria-label', '回到顶部');
    top.addEventListener('click', function () { window.scrollTo({ top: 0, behavior: 'smooth' }); });
    document.body.appendChild(top);
    var onScroll = function () {
        top.classList.toggle('on', window.scrollY > 600);
    };
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
})();
