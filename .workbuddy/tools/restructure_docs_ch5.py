# -*- coding: utf-8 -*-
"""
文档重构：把「核心自带功能」从「内置插件」章里拆出来
- 新增 第五章 核心自带功能（精简版：速查表 + 4 个压缩小节 + 模块系统）
- 原第五章 内置插件 → 第六章（并补 vditor 章节、修 5.1 的错）
- 原第六章 参考文档 → 第七章
运行：python restructure_docs_ch5.py
"""
import re
import sys
import io

PATH = 'data/docs/index.php'

s = io.open(PATH, encoding='utf-8').read()
orig_len = len(s)

# ============================================================
# 1) 侧边栏目录
# ============================================================
old_side = u'''    <li class="nav-item"><a href="#ch5" class="nav-link">\u7b2c\u4e94\u7ae0 \u5185\u7f6e\u63d2\u4ef6</a></li>
    <li class="nav-item"><a href="#ch5-1" class="nav-link sub">5.1 \u63d2\u4ef6\u4e00\u89c8</a></li>
    <li class="nav-item"><a href="#ch5-2" class="nav-link sub">5.2 \u5e7f\u544a\u7ba1\u7406</a></li>
    <li class="nav-item"><a href="#ch5-3" class="nav-link sub">5.3 \u6587\u7ae0\u53d1\u5e03</a></li>
    <li class="nav-item"><a href="#ch5-4" class="nav-link sub">5.4 \u866b\u6d1e\u8054\u76df</a></li>
    <li class="nav-item"><a href="#ch5-5" class="nav-link sub">5.5 \u53cb\u94fe\u81ea\u52a8\u6536\u5f55</a></li>
    <li class="nav-item"><a href="#ch5-6" class="nav-link sub">5.6 \u4f2a\u9759\u6001\u8bbe\u7f6e</a></li>
    <li class="nav-item"><a href="#ch5-7" class="nav-link sub">5.7 \u63d0\u4ea4\u7f51\u7ad9\u6536\u5f55</a></li>
    <li class="nav-item"><a href="#ch5-8" class="nav-link sub">5.8 \u7ad9\u70b9\u5730\u56fe</a></li>
    <li class="nav-item"><a href="#ch5-9" class="nav-link sub">5.9 \u56fe\u7247\u706f\u7bb1</a></li>
    <li class="nav-item"><a href="#ch5-10" class="nav-link sub">5.10 \u56fe\u7247ALT</a></li>
    <li class="nav-item"><a href="#ch5-11" class="nav-link sub">5.11 \u90ae\u7bb1\u901a\u77e5</a></li>
    <li class="nav-item"><a href="#ch5-12" class="nav-link sub">5.12 \u53cb\u60c5\u94fe\u63a5\uff08\u6838\u5fc3\u81ea\u5e26\uff09</a></li>
    <li class="nav-item"><a href="#ch5-13" class="nav-link sub">5.13 \u6570\u636e\u5e93\u5907\u4efd</a></li>
    <li class="nav-item"><a href="#ch5-14" class="nav-link sub">5.14 \u591a\u7528\u6237 / \u7528\u6237\u4e2d\u5fc3</a></li>
    <li class="nav-item"><a href="#ch5-15" class="nav-link sub">5.15 \u6a21\u5757\u7cfb\u7edf</a></li>
    <li class="nav-divider"></li>
    <li class="nav-item"><a href="#ch6" class="nav-link">\u7b2c\u516d\u7ae0 \u53c2\u8003\u6587\u6863</a></li>
    <li class="nav-item"><a href="#ch6-1" class="nav-link sub">6.1 API \u63a5\u53e3</a></li>
    <li class="nav-item"><a href="#ch6-2" class="nav-link sub">6.2 \u65e5\u5fd7\u7cfb\u7edf</a></li>
    <li class="nav-item"><a href="#ch6-3" class="nav-link sub">6.3 \u4f2a\u9759\u6001\u914d\u7f6e</a></li>
    <li class="nav-item"><a href="#ch6-4" class="nav-link sub">6.4 \u5b89\u5168\u89c4\u8303</a></li>
    <li class="nav-item"><a href="#ch6-5" class="nav-link sub">6.5 \u5e94\u7528\u4e2d\u5fc3</a></li>
    <li class="nav-item"><a href="#ch6-6" class="nav-link sub">6.6 \u5f00\u53d1\u8005\u6587\u6863\u7d22\u5f15\uff08md\uff09</a></li>'''

new_side = u'''    <li class="nav-item"><a href="#ch5" class="nav-link">\u7b2c\u4e94\u7ae0 \u6838\u5fc3\u81ea\u5e26\u529f\u80fd</a></li>
    <li class="nav-item"><a href="#ch5-1" class="nav-link sub">5.1 \u6838\u5fc3\u529f\u80fd\u901f\u67e5</a></li>
    <li class="nav-item"><a href="#ch5-2" class="nav-link sub">5.2 \u4f2a\u9759\u6001\u8bbe\u7f6e</a></li>
    <li class="nav-item"><a href="#ch5-3" class="nav-link sub">5.3 \u63d0\u4ea4\u7f51\u7ad9\u6536\u5f55</a></li>
    <li class="nav-item"><a href="#ch5-4" class="nav-link sub">5.4 \u7ad9\u70b9\u5730\u56fe</a></li>
    <li class="nav-item"><a href="#ch5-5" class="nav-link sub">5.5 \u53cb\u60c5\u94fe\u63a5</a></li>
    <li class="nav-item"><a href="#ch5-6" class="nav-link sub">5.6 \u6a21\u5757\u7cfb\u7edf</a></li>
    <li class="nav-divider"></li>
    <li class="nav-item"><a href="#ch6" class="nav-link">\u7b2c\u516d\u7ae0 \u5185\u7f6e\u63d2\u4ef6</a></li>
    <li class="nav-item"><a href="#ch6-1" class="nav-link sub">6.1 \u63d2\u4ef6\u4e00\u89c8</a></li>
    <li class="nav-item"><a href="#ch6-2" class="nav-link sub">6.2 \u5e7f\u544a\u7ba1\u7406</a></li>
    <li class="nav-item"><a href="#ch6-3" class="nav-link sub">6.3 \u6587\u7ae0\u53d1\u5e03</a></li>
    <li class="nav-item"><a href="#ch6-4" class="nav-link sub">6.4 \u6587\u7ae0\u7f16\u8f91\u5668</a></li>
    <li class="nav-item"><a href="#ch6-5" class="nav-link sub">6.5 \u866b\u6d1e\u8054\u76df</a></li>
    <li class="nav-item"><a href="#ch6-6" class="nav-link sub">6.6 \u53cb\u94fe\u81ea\u52a8\u6536\u5f55</a></li>
    <li class="nav-item"><a href="#ch6-7" class="nav-link sub">6.7 \u56fe\u7247\u706f\u7bb1</a></li>
    <li class="nav-item"><a href="#ch6-8" class="nav-link sub">6.8 \u56fe\u7247ALT</a></li>
    <li class="nav-item"><a href="#ch6-9" class="nav-link sub">6.9 \u90ae\u7bb1\u901a\u77e5</a></li>
    <li class="nav-item"><a href="#ch6-10" class="nav-link sub">6.10 \u6570\u636e\u5e93\u5907\u4efd</a></li>
    <li class="nav-item"><a href="#ch6-11" class="nav-link sub">6.11 \u591a\u7528\u6237 / \u7528\u6237\u4e2d\u5fc3</a></li>
    <li class="nav-divider"></li>
    <li class="nav-item"><a href="#ch7" class="nav-link">\u7b2c\u4e03\u7ae0 \u53c2\u8003\u6587\u6863</a></li>
    <li class="nav-item"><a href="#ch7-1" class="nav-link sub">7.1 API \u63a5\u53e3</a></li>
    <li class="nav-item"><a href="#ch7-2" class="nav-link sub">7.2 \u65e5\u5fd7\u7cfb\u7edf</a></li>
    <li class="nav-item"><a href="#ch7-3" class="nav-link sub">7.3 \u4f2a\u9759\u6001\u914d\u7f6e</a></li>
    <li class="nav-item"><a href="#ch7-4" class="nav-link sub">7.4 \u5b89\u5168\u89c4\u8303</a></li>
    <li class="nav-item"><a href="#ch7-5" class="nav-link sub">7.5 \u5e94\u7528\u4e2d\u5fc3</a></li>
    <li class="nav-item"><a href="#ch7-6" class="nav-link sub">7.6 \u5f00\u53d1\u8005\u6587\u6863\u7d22\u5f15\uff08md\uff09</a></li>'''

if old_side not in s:
    print('ERROR: 侧边栏原文没匹配上')
    sys.exit(1)
s = s.replace(old_side, new_side, 1)

# ============================================================
# 2) 切出第五章正文
# ============================================================
M5 = u'    <!-- ===== \u7b2c\u4e94\u7ae0 \u5185\u7f6e\u63d2\u4ef6 ===== -->'
M6 = u'    <!-- ===== \u7b2c\u516d\u7ae0 \u53c2\u8003\u6587\u6863 ===== -->'
if M5 not in s or M6 not in s:
    print('ERROR: 章分隔注释没找到')
    sys.exit(1)
start = s.index(M5)
end = s.index(M6)
head_part = s[:start]
ch5_region = s[start:end]
tail_part = s[end:]

m = re.search(r'      <section id="ch5-1" class="doc-section">', ch5_region)
if not m:
    print('ERROR: 找不到 ch5-1')
    sys.exit(1)
sections_text = ch5_region[m.start():]

parts = re.split(r'(?=      <section id="ch5-\d+" class="doc-section">)', sections_text)
old = {}
for p in parts:
    mm = re.match(r'      <section id="ch5-(\d+)"', p)
    if mm:
        old[int(mm.group(1))] = p

need = list(range(1, 16))
missing = [n for n in need if n not in old]
if missing:
    print('ERROR: 缺章节 %s' % missing)
    sys.exit(1)


def renum(text, old_num, new_id, new_num, drop_suffix=False):
    u"""把旧节改成新编号：id 与 h2 序号"""
    t = text.replace(u'      <section id="ch5-%d" class="doc-section">' % old_num,
                     u'      <section id="%s" class="doc-section">' % new_id, 1)
    t2 = re.sub(r'(<h2>)5\.%d ' % old_num, lambda mm: mm.group(1) + u'%s ' % new_num, t, count=1)
    if t2 == t:
        print('ERROR: 第 %d 节的 h2 序号没替换成功' % old_num)
        sys.exit(1)
    t = t2
    if drop_suffix:
        t = t.replace(u'%s \u6a21\u5757\u7cfb\u7edf\uff08\u6838\u5fc3\u81ea\u5e26\u529f\u80fd\uff09' % new_num,
                      u'%s \u6a21\u5757\u7cfb\u7edf' % new_num, 1)
    return t


# ============================================================
# 3) 新第五章：核心自带功能
# ============================================================
NEW_CH5 = u'''    <!-- ===== \u7b2c\u4e94\u7ae0 \u6838\u5fc3\u81ea\u5e26\u529f\u80fd ===== -->
    <section id="ch5" class="doc-section">
      <h1>\u7b2c\u4e94\u7ae0 \u6838\u5fc3\u81ea\u5e26\u529f\u80fd <button class="share-anchor" data-anchor="ch5" title="\u590d\u5236\u7ae0\u8282\u94fe\u63a5">\U0001f517</button></h1>
      <p>\u8fd9\u4e00\u7ae0\u8bb2\u7684\u662f<strong>\u968f\u7a0b\u5e8f\u5b89\u88c5\u5373\u81ea\u5e26\u3001\u4e0d\u9700\u8981\u88c5\u63d2\u4ef6\u4e5f\u4e0d\u9700\u8981\u5f00\u5173</strong>\u7684\u529f\u80fd\u3002\u5b83\u4eec\u4e0e\u63d2\u4ef6\u662f\u4e24\u56de\u4e8b\uff1a\u63d2\u4ef6\u53ef\u4ee5\u5728\u300c\u63d2\u4ef6\u7ba1\u7406\u300d\u91cc\u542f\u505c\u3001\u5378\u8f7d\uff0c\u6838\u5fc3\u529f\u80fd\u6c38\u8fdc\u5728\u2014\u2014\u6240\u4ee5\u540e\u53f0\u300c\u63d2\u4ef6\u7ba1\u7406\u300d\u9875\u91cc\u770b\u4e0d\u5230\u5b83\u4eec\u3002</p>
      <p class="text-muted">\u672c\u7ae0\u53ea\u8bb2\u300c\u540e\u53f0\u5728\u54ea\u64cd\u4f5c + \u5f00\u53d1\u8005\u80fd\u6269\u5c55\u4ec0\u4e48\u300d\u3002\u63d2\u4ef6\u5982\u4f55\u501f\u8fd9\u4e9b\u80fd\u529b\u6269\u5c55\u81ea\u5df1\uff0c\u89c1 <a href="#ch4-9">4.9 \u63d2\u4ef6\u81ea\u5b9a\u4e49\u8def\u7531</a>\u3001\u6a21\u5757\u7c7b\u578b\u6ce8\u518c\u89c1 5.6\uff1b\u5404\u80fd\u529b\u7684\u7c7b\u4e0e\u65b9\u6cd5\u89c1\u7b2c\u4e8c\u7ae0 2.2\u3002</p>
'''

NEW_51 = u'''      <section id="ch5-1" class="doc-section">
        <h2>5.1 \u6838\u5fc3\u529f\u80fd\u901f\u67e5</h2>
        <p>\u4e0b\u9762\u8fd9\u516d\u9879\u90fd\u662f\u6838\u5fc3\u81ea\u5e26\uff1a\u5b89\u88c5\u5b8c\u5c31\u80fd\u7528\uff0c\u4e0d\u7528\u88c5\u63d2\u4ef6\u3002\u540e\u53f0\u5165\u53e3\u90fd\u5728\u300c\u57fa\u7840\u8bbe\u7f6e\u300d\u7684 Tab \u6216\u5de6\u4fa7\u5bfc\u822a\u91cc\u3002</p>
        <table>
          <thead><tr><th>\u529f\u80fd</th><th>\u540e\u53f0\u5165\u53e3</th><th>\u4e00\u53e5\u8bdd\u8bf4\u660e</th><th>\u5bf9\u5f00\u53d1\u8005\u5f00\u653e\u7684\u6269\u5c55\u70b9</th></tr></thead>
          <tbody>
            <tr><td>\u4f2a\u9759\u6001\u8bbe\u7f6e</td><td>\u57fa\u7840\u8bbe\u7f6e \u2192 \u4f2a\u9759\u6001\u8bbe\u7f6e<br><code>/admin/settings.php?tab=rewrite</code></td><td>\u5207 URL \u6a21\u5f0f\u3001\u6539 URL \u683c\u5f0f\uff0c\u4e00\u952e\u751f\u6210 Apache / Nginx \u89c4\u5219</td><td><code>rewrite_routes</code> \u8fc7\u6ee4\u5668\uff08\u89c1 4.9\uff09</td></tr>
            <tr><td>\u6536\u5f55\u8bbe\u7f6e</td><td>\u57fa\u7840\u8bbe\u7f6e \u2192 \u6536\u5f55\u8bbe\u7f6e<br><code>/admin/settings.php?tab=submit</code></td><td>\u662f\u5426\u5141\u8bb8\u6295\u7a3f\u3001\u662f\u5426\u9700\u5ba1\u6838\u3001\u5206\u7c7b\u767d\u540d\u5355\u3001\u9891\u7387\u9650\u5236\u3001\u6536\u5f55\u89c4\u5219</td><td><code>site_submit_allow</code> \u8fc7\u6ee4\u5668\u3001<code>site_submitted</code> \u94a9\u5b50</td></tr>
            <tr><td>\u7f51\u7ad9\u5730\u56fe</td><td>\u57fa\u7840\u8bbe\u7f6e \u2192 \u7f51\u7ad9\u5730\u56fe<br><code>/admin/settings.php?tab=sitemap</code></td><td>\u751f\u6210 <code>sitemap.xml</code> / <code>robots.txt</code>\uff0c\u652f\u6301\u7f13\u5b58\u3001\u5206\u7247\u4e0e\u624b\u52a8\u91cd\u751f\u6210</td><td><code>sitemap_urls</code> \u8fc7\u6ee4\u5668</td></tr>
            <tr><td>\u53cb\u60c5\u94fe\u63a5</td><td>\u5de6\u4fa7\u5bfc\u822a\u300c\u53cb\u60c5\u94fe\u63a5\u300d<br><code>/admin/friendlinks.php</code></td><td>\u53cb\u94fe\u589e\u5220\u6539\u67e5\uff1b\u524d\u53f0\u5c55\u793a\u4ea4\u7ed9\u300c\u6a21\u5757\u7cfb\u7edf\u300d\u7684 <code>friendlink</code> \u6a21\u5757</td><td>\u5f00\u653e API <code>open/friendlinks</code>\uff08\u89c1 7.1\uff09</td></tr>
            <tr><td>\u6a21\u5757\u7cfb\u7edf</td><td>\u5de6\u4fa7\u5bfc\u822a\u300c\u6a21\u5757\u7ba1\u7406\u300d<br><code>/admin/modules.php</code></td><td>\u5bfc\u822a\u680f\u3001\u6700\u65b0\u6536\u5f55\u3001\u6700\u70ed\u6587\u7ae0\u7b49\u5c55\u793a\u7ec4\u4ef6\u7684\u53ef\u89c6\u5316\u7ba1\u7406</td><td><code>module_types</code> \u8fc7\u6ee4\u5668\uff08\u89c1 5.6\uff09</td></tr>
            <tr><td>\u9ed1\u540d\u5355</td><td>\u57fa\u7840\u8bbe\u7f6e \u2192 \u9ed1\u540d\u5355<br><code>/admin/settings.php?tab=blacklist</code></td><td>\u62e6\u622a\u81ea\u52a8\u6536\u5f55 / \u81ea\u52a8\u8054\u76df\u7684 IP \u4e0e\u57df\u540d</td><td>\u6838\u5fc3 <code>BlacklistModel</code>\uff0c\u63d2\u4ef6\u76f4\u63a5\u8c03\u7528</td></tr>
          </tbody>
        </table>
        <p class="text-muted">\u4ee5\u4e0b\u5404\u8282\u53ea\u8bb2\u300c\u600e\u4e48\u7528 + \u5f00\u53d1\u8005\u8981\u6ce8\u610f\u4ec0\u4e48\u300d\u3002\u4f2a\u9759\u6001\u4e09\u79cd\u6a21\u5f0f\u7684 URL \u5bf9\u7167\u4e0e\u670d\u52a1\u5668\u89c4\u5219\u7ec6\u8282\u89c1 <a href="#ch7-3">7.3 \u4f2a\u9759\u6001\u914d\u7f6e</a>\uff1b\u9ed1\u540d\u5355\u7684\u5b89\u5168\u7ea6\u5b9a\u89c1 <a href="#ch7-4">7.4 \u5b89\u5168\u89c4\u8303</a>\u3002</p>
      </section>

'''

NEW_52 = u'''      <section id="ch5-2" class="doc-section">
        <h2>5.2 \u4f2a\u9759\u6001\u8bbe\u7f6e</h2>
        <p>\u5165\u53e3\uff1a<strong>\u57fa\u7840\u8bbe\u7f6e \u2192 \u4f2a\u9759\u6001\u8bbe\u7f6e</strong>\uff08<code>/admin/settings.php?tab=rewrite</code>\uff09\u3002\u5c31\u4e09\u4ef6\u4e8b\uff1a</p>
        <ul>
          <li><strong>\u9009\u6a21\u5f0f</strong>\uff1a<code>dynamic</code>\uff08\u9ed8\u8ba4\uff0c\u4e0d\u9700\u8981\u670d\u52a1\u5668\u89c4\u5219\uff09/ <code>rewrite</code>\uff08\u771f\u4f2a\u9759\u6001\uff09/ <code>index</code>\uff08URL \u5e26 index.php \u7684\u517c\u5bb9\u6a21\u5f0f\uff09\u3002</li>
          <li><strong>\u6539\u683c\u5f0f</strong>\uff1a\u6838\u5fc3\u9875\u9762\uff08home / category / category_page / site / search\uff09\u7684 URL \u6a21\u677f\u53ef\u81ea\u5b9a\u4e49\uff0c\u5360\u4f4d\u7b26 <code>{%slug%}</code> / <code>{%id%}</code> / <code>{%page%}</code> / <code>{%q%}</code>\uff1b\u63d2\u4ef6\u6ce8\u518c\u7684\u8def\u7531\u4f1a\u6309\u63d2\u4ef6\u5206\u7ec4\u6298\u53e0\u5728\u540c\u4e00\u9875\u91cc\u3002</li>
          <li><strong>\u62ff\u89c4\u5219</strong>\uff1a\u4e00\u952e\u751f\u6210 Apache <code>.htaccess</code> / Nginx \u89c4\u5219\uff0c\u53ef\u76f4\u63a5\u5199\u5165\u9879\u76ee\u6839\u76ee\u5f55\uff08\u542b <code>core/</code>\u3001<code>config/</code>\u3001<code>install/</code> \u4e0e\u6a21\u677f\u6587\u4ef6\u7684\u8bbf\u95ee\u9632\u62a4\uff09\u3002</li>
        </ul>
        <p>\u5b9e\u73b0\u7c7b <code>core/Rewrite.php</code>\uff1b\u6838\u5fc3\u8def\u7531\u603b\u8868 <code>Rewrite::CORE_ROUTES</code> \u662f\u552f\u4e00\u7ef4\u62a4\u70b9\uff08\u89e3\u6790 / URL \u751f\u6210 / \u540e\u53f0\u8868\u5355\u4e09\u5904\u90fd\u4ece\u5b83\u6d3e\u751f\uff0c\u63d2\u4ef6\u53ef\u8bfb\u4e0d\u53ef\u6539\uff09\uff0c\u56fa\u5b9a key <code>home</code> / <code>category</code> / <code>category_page</code> / <code>site</code> / <code>search</code> / <code>submit</code> \u4e0d\u5141\u8bb8\u63d2\u4ef6\u8986\u76d6\u3002</p>
        <div class="tip">
          <div class="tip-title">\u63d2\u4ef6\u600e\u4e48\u52a0\u81ea\u5df1\u7684\u4f2a\u9759\u6001\u8def\u7531</div>
          <p>\u6ce8\u518c <code>rewrite_routes</code> + <code>route_dispatch</code> \u4e24\u4e2a\u8fc7\u6ee4\u5668\u5373\u53ef\uff1a\u89e3\u6790\u3001URL \u751f\u6210\u3001\u540e\u53f0\u8868\u5355\u9879\u4e09\u5904\u81ea\u52a8\u751f\u6548\uff0c\u4e09\u79cd\u6a21\u5f0f\u81ea\u9002\u5e94\uff0c\u670d\u52a1\u5668\u89c4\u5219\u4e0d\u7528\u6539\uff1b\u63d2\u4ef6\u505c\u7528\u540e\u8def\u7531\u4e0e\u540e\u53f0\u8bbe\u7f6e\u9879\u81ea\u52a8\u6d88\u5931\uff08\u5df2\u4fdd\u5b58\u7684\u683c\u5f0f\u4fdd\u7559\uff0c\u91cd\u65b0\u542f\u7528\u5373\u6062\u590d\uff09\u3002<strong>\u5b8c\u6574\u793a\u4f8b\u4e0e\u53c2\u6570\u8bf4\u660e\u89c1 <a href="#ch4-9">4.9 \u63d2\u4ef6\u81ea\u5b9a\u4e49\u8def\u7531\uff08\u4f2a\u9759\u6001\uff09</a></strong>\u3002</p>
        </div>
      </section>

'''

NEW_53 = u'''      <section id="ch5-3" class="doc-section">
        <h2>5.3 \u63d0\u4ea4\u7f51\u7ad9\u6536\u5f55</h2>
        <p>\u5165\u53e3\uff1a<strong>\u57fa\u7840\u8bbe\u7f6e \u2192 \u6536\u5f55\u8bbe\u7f6e</strong>\uff08<code>/admin/settings.php?tab=submit</code>\uff09\u3002\u539f\u5148\u7684 <code>plugins/submit</code> \u63d2\u4ef6\u5df2\u4e0b\u67b6\uff1a\u8001\u7ad9\u5347\u7ea7\u65f6\u76ee\u5f55\u4f1a\u88ab\u81ea\u52a8\u5220\u9664\uff0c<code>plugin_submit_*</code> \u914d\u7f6e\u7531\u300c\u6536\u5f55\u914d\u7f6e\u8fc1\u79fb\u300d\u843d\u6210\u6838\u5fc3\u952e\u3002</p>
        <p>\u4e3b\u8981\u914d\u7f6e\u9879\uff1a\u5141\u8bb8\u63d0\u4ea4\uff08<code>enable_submit</code>\uff09\u3001\u63d0\u4ea4\u540e\u5ba1\u6838\uff08<code>need_review</code>\uff09\u3001\u524d\u53f0\u663e\u793a\u6743\u91cd\uff08<code>show_weight</code>\uff09\u3001\u6536\u5f55\u5206\u7c7b\u767d\u540d\u5355\uff08<code>submit_category_ids</code>\uff09\u3001\u9ed8\u8ba4\u5206\u7c7b\uff08<code>submit_default_category</code>\uff09\u3001\u5f3a\u5236\u9009\u5206\u7c7b\uff08<code>submit_require_category</code>\uff09\u3001\u63d0\u4ea4\u9891\u7387\u9650\u5236\uff08<code>submit_rate_limit</code>\uff09\u3001TDK \u6293\u53d6\u9891\u7387\u9650\u5236\uff08<code>submit_tdk_rate_limit</code>\uff09\u3001\u6536\u5f55\u89c4\u5219\uff08<code>submit_rules</code>\uff09\u30015118 API Key\uff08<code>api_key_5118</code>\uff0c\u6743\u91cd\u67e5\u8be2\uff09\u3002</p>
        <p>\u63d0\u4ea4\u9875\u8def\u7531 <code>submit</code> \u5df2\u5217\u5165\u6838\u5fc3\u8def\u7531\u603b\u8868 <code>Rewrite::CORE_ROUTES</code>\uff0c\u89e3\u6790 / URL \u751f\u6210 / \u540e\u53f0\u683c\u5f0f\u8868\u5355\u4e09\u5904\u81ea\u52a8\u751f\u6548\uff0c\u4e0d\u518d\u4f9d\u8d56\u63d2\u4ef6\u6ce8\u518c\u3002\u8868\u5355\u63d0\u4ea4\u5230 <code>/api/?endpoint=submit</code>\uff08\u9700 CSRF\uff0c\u652f\u6301 TDK \u81ea\u52a8\u6293\u53d6\u4e0e\u90ae\u7bb1\u91c7\u96c6\uff0c\u90ae\u7bb1\u5b58 <code>sites.submit_email</code>\uff0c\u4f9b notify \u63d2\u4ef6\u53d1\u4fe1\uff09\uff0c\u63d0\u4ea4\u540e\u8fdb\u540e\u53f0\u300c\u63d0\u4ea4\u5ba1\u6838\u300d\u5904\u7406\u3002\u9996\u9875\u641c\u7d22\u680f\u53f3\u4fa7\u7684\u300c\u63d0\u4ea4\u7ad9\u70b9\u300d\u6309\u94ae\u7531<strong>\u6838\u5fc3\u81ea\u5df1\u6ce8\u518c <code>search_bar_after</code> \u94a9\u5b50</strong>\u8f93\u51fa\uff08\u4e0d\u5199\u6b7b\u5728\u4e3b\u9898\u6a21\u677f\u91cc\uff09\u2014\u2014\u7b2c\u4e09\u65b9\u4e3b\u9898\u53ea\u8981\u5728\u641c\u7d22\u680f\u540e\u8c03\u7528\u4e86\u8fd9\u4e2a\u94a9\u5b50\u5c31\u81ea\u52a8\u6709\u6309\u94ae\uff0c\u5f00\u5173\u4e3a <code>enable_submit</code>\u3002</p>
        <div class="tip">
          <div class="tip-title">\u6536\u5f55\u89c4\u5219\u5b57\u6bb5\u662f\u300cHTML \u6e90\u7801\u7f16\u8f91\u5668\u300d</div>
          <p><code>submit_rules</code>\uff08\u65e7\u952e <code>plugin_submit_rules</code>\uff09\u5141\u8bb8\u7ad9\u957f\u76f4\u63a5\u586b HTML\uff1a\u4fdd\u5b58\u8d70 <code>Security::normalizeHtml()</code>\uff08<b>\u53ea\u6e05\u6d17\u3001\u4e0d\u89e3\u7801</b>\uff09\uff0c\u56de\u663e\u8d70 <code>Security::eTextarea()</code>\uff08\u5b58\u4ec0\u4e48\u663e\u793a\u4ec0\u4e48\uff09\u3002\u5199 <code>&lt;ol&gt;&lt;li&gt;\u2026</code> \u524d\u53f0\u5c31\u6e32\u67d3\u6210\u771f\u5217\u8868\uff1b\u5199 <code>&amp;lt;ol&amp;gt;</code> \u524d\u53f0\u5c31\u663e\u793a\u8fd9\u884c\u6587\u5b57\u3002\u6539\u8fd9\u4e2a\u5b57\u6bb5\u524d\u52a1\u5fc5\u5148\u770b <a href="#ch7-4">7.4 \u5b89\u5168\u89c4\u8303</a>\u91cc\u7684\u300cHTML \u6e90\u7801\u5b57\u6bb5\u300d\u3002\u8001\u7ad9\u82e5\u5e93\u91cc\u88ab\u65e7\u7248\u672c\u6574\u4efd\u8f6c\u4e49\u5199\u574f\uff0c\u8dd1\u4e00\u6b21 <code>/install/upgrade_v2.php</code> \u4f1a\u81ea\u52a8\u89e3\u7801\u4fee\u590d\uff08\u300c\u771f\u6807\u7b7e + \u523b\u610f\u8f6c\u4e49\u300d\u7684\u6df7\u5408\u5185\u5bb9\u4f1a\u8df3\u8fc7\uff0c\u4e0d\u4f1a\u8bef\u4f24\uff09\u3002</p>
        </div>
        <p>\u6269\u5c55\u70b9\uff1a<code>site_submit_allow</code> \u8fc7\u6ee4\u5668\uff08\u63d0\u4ea4\u524d\u7f6e\u95f8\u95e8\uff0cmultiuser \u7528\u5b83\u505a\u300c\u67d0\u7b49\u7ea7\u4ee5\u4e0a\u624d\u80fd\u63d0\u4ea4\u300d\uff09\u3001<code>site_submitted</code> \u94a9\u5b50\uff08\u63d0\u4ea4\u6210\u529f\u540e\u89e6\u53d1\uff0cnotify \u63d2\u4ef6\u76d1\u542c\u53d1\u4fe1\uff09\u3002</p>
      </section>

'''

NEW_54 = u'''      <section id="ch5-4" class="doc-section">
        <h2>5.4 \u7ad9\u70b9\u5730\u56fe</h2>
        <p>\u5165\u53e3\uff1a<strong>\u57fa\u7840\u8bbe\u7f6e \u2192 \u7f51\u7ad9\u5730\u56fe</strong>\uff08<code>/admin/settings.php?tab=sitemap</code>\uff09\u3002\u81ea\u52a8\u751f\u6210 <code>sitemap.xml</code> \u4e0e <code>robots.txt</code>\uff0c\u6536\u5f55\u9996\u9875\u3001\u5206\u7c7b\u9875\u3001\u7ad9\u70b9\u8be6\u60c5\u9875\u4e0e\u6587\u7ae0\u9875\uff1b\u652f\u6301\u7f13\u5b58\u3001\u5206\u7247\uff08<code>sitemap-{n}.xml</code>\uff09\u4e0e\u624b\u52a8\u91cd\u65b0\u751f\u6210\u3002</p>
        <p>\u6838\u5fc3\u81ea\u5e26\u3001\u65e0\u5f00\u5173\u3001\u65e0\u524d\u53f0\u94a9\u5b50\uff1a\u8def\u7531\u5c42\u76f4\u63a5\u8f93\u51fa\uff08<code>Route::sitemap()</code> / <code>Route::robots()</code>\uff09\uff0c\u5b9e\u73b0\u7c7b <code>core/SitemapModel.php</code>\u3002\u63d2\u4ef6\u8981\u8ba9\u81ea\u5df1\u9875\u9762\u7684 URL \u8fdb\u5730\u56fe\uff0c\u6ce8\u518c <code>sitemap_urls</code> \u8fc7\u6ee4\u5668\u5373\u53ef\uff08\u53c2\u6570\u4e0e\u793a\u4f8b\u89c1 <code>data/docs/plugin-dev.md</code>\uff09\u3002</p>
      </section>

'''

NEW_55 = u'''      <section id="ch5-5" class="doc-section">
        <h2>5.5 \u53cb\u60c5\u94fe\u63a5</h2>
        <p>\u53cb\u60c5\u94fe\u63a5\u5728\u6838\u5fc3\uff0c\u4e14<strong>\u4e0d\u6ce8\u518c\u4efb\u4f55\u524d\u53f0\u94a9\u5b50</strong>\u2014\u2014\u5b83\u88ab\u62c6\u6210\u4e24\u534a\uff1a<strong>\u5185\u5bb9\u7ba1\u7406</strong>\u5728\u540e\u53f0\u300c\u53cb\u60c5\u94fe\u63a5\u300d\uff0c<strong>\u524d\u53f0\u5c55\u793a</strong>\u4ea4\u7ed9\u300c\u6a21\u5757\u7cfb\u7edf\u300d\u7684 <code>friendlink</code> \u6a21\u5757\u7c7b\u578b\uff08\u89c1 5.6\uff09\u2014\u2014\u7ad9\u957f\u5728\u300c\u6a21\u5757\u7ba1\u7406\u300d\u5efa\u4e00\u4e2a friendlink \u6a21\u5757\uff0c\u4e3b\u9898\u7528 <code>module('\u6807\u8bc6')</code> \u8c03\u7528\uff0c\u653e\u54ea\u513f\u3001\u663e\u793a\u591a\u5c11\u6761\u90fd\u7531\u6a21\u5757\u914d\u7f6e\u51b3\u5b9a\u3002</p>
        <table>
          <thead><tr><th>\u5165\u53e3 / \u63a5\u53e3</th><th>\u4f4d\u7f6e</th><th>\u8bf4\u660e</th></tr></thead>
          <tbody>
            <tr><td><code>/admin/friendlinks.php</code></td><td>\u540e\u53f0\u4fa7\u8fb9\u680f\u300c\u53cb\u60c5\u94fe\u63a5\u300d</td><td>\u589e\u5220\u6539\u67e5\u3001\u663e\u793a / \u9690\u85cf\u3001\u6392\u5e8f\uff08\u540d\u79f0 + \u94fe\u63a5 + CSS \u7c7b + \u56fe\u6807\uff09</td></tr>
            <tr><td><code>friendlink</code> \u6a21\u5757\u7c7b\u578b</td><td>\u540e\u53f0\u300c\u6a21\u5757\u7ba1\u7406\u300d\uff085.6\uff09</td><td>\u524d\u53f0\u5c55\u793a\uff0c\u53ef\u914d\u663e\u793a\u6570\u91cf</td></tr>
            <tr><td><code>open/friendlinks</code> \u7b49</td><td>\u5f00\u653e API\uff087.1 / api-guide.md\uff09</td><td>\u53cb\u94fe\u5217\u8868 / \u65b0\u589e / \u7f16\u8f91 / \u5220\u9664</td></tr>
          </tbody>
        </table>
        <p>\u6570\u636e\u8868 <code>friendlinks</code>\uff08<code>id</code>\u3001<code>name</code>\u3001<code>url</code>\u3001<code>css_class</code>\u3001<code>icon</code>\u3001<code>sort_order</code>\u3001<code>status</code>\u3001<code>created_at</code>\uff09\uff0c\u7531\u6838\u5fc3\u5b89\u88c5\u811a\u672c\u5efa\u8868\u3001\u8001\u7ad9\u7531\u5347\u7ea7\u811a\u672c\u81ea\u52a8\u8865\u8868\uff0c\u8bfb\u5199\u8d70 <code>core/FriendlinkModel.php</code>\uff1b\u5c55\u793a\u6a21\u5757\u7684\u9ed8\u8ba4\u6a21\u677f\u5185\u7f6e\u5728\u6838\u5fc3\uff0c\u4e3b\u9898\u53ef\u5728 CSS \u91cc\u8986\u76d6\u6837\u5f0f\u3002</p>
        <p class="text-muted">\u8001\u7ad9\u5347\u7ea7\u65f6\uff0c\u82e5 <code>plugins/friendlink/</code> \u4ecd\u5b58\u5728\uff0c\u5347\u7ea7\u811a\u672c\u4f1a<strong>\u76f4\u63a5\u5220\u9664\u8be5\u76ee\u5f55</strong>\u5e76\u6e05\u7406\u6b8b\u7559\u7684\u63d2\u4ef6\u914d\u7f6e\u5f00\u5173\u3002</p>
      </section>

'''

# 模块系统（原 5.15），改成 5.6 并修掉重复的 h3 标题
the_mod = renum(old[15], 15, 'ch5-6', '5.6', drop_suffix=True)
the_mod = the_mod.replace(
    u'        <h3>\u63d2\u4ef6\u63d0\u4f9b\u7684\u6a21\u5757\u7c7b\u578b</h3>\n        <p>\u4e0b\u9762\u8fd9\u4e9b\u7c7b\u578b',
    u'        <h3>\u63d2\u4ef6\u6ce8\u518c\u7684\u6a21\u5757\u7c7b\u578b\u4e00\u89c8</h3>\n        <p>\u4e0b\u9762\u8fd9\u4e9b\u7c7b\u578b',
    1)
the_mod = the_mod.replace(
    u'        <h3>\u63d2\u4ef6\u63d0\u4f9b\u7684\u6a21\u5757\u7c7b\u578b</h3>\n        <p>\u63d2\u4ef6\u53ef\u4ee5\u5f80\u6a21\u5757\u7cfb\u7edf\u91cc',
    u'        <h3>\u63d2\u4ef6\u6ce8\u518c\u6a21\u5757\u7c7b\u578b\uff08\u5f00\u53d1\uff09</h3>\n        <p>\u63d2\u4ef6\u53ef\u4ee5\u5f80\u6a21\u5757\u7cfb\u7edf\u91cc',
    1)

CHAPTER5 = NEW_CH5 + NEW_51 + NEW_52 + NEW_53 + NEW_54 + NEW_55 + the_mod + u'    </section>\n\n'

# ============================================================
# 4) 新第六章：内置插件
# ============================================================
NEW_CH6_HEAD = u'''    <!-- ===== \u7b2c\u516d\u7ae0 \u5185\u7f6e\u63d2\u4ef6 ===== -->
    <section id="ch6" class="doc-section">
      <h1>\u7b2c\u516d\u7ae0 \u5185\u7f6e\u63d2\u4ef6 <button class="share-anchor" data-anchor="ch6" title="\u590d\u5236\u7ae0\u8282\u94fe\u63a5">\U0001f517</button></h1>
      <p>\u8fd9\u4e00\u7ae0\u8bb2\u7684\u662f<strong>\u53ef\u9009\u7684\u63d2\u4ef6</strong>\uff1a\u5168\u90e8\u9ed8\u8ba4\u5173\u95ed\uff0c\u5728\u540e\u53f0\u300c\u63d2\u4ef6\u7ba1\u7406\u300d\u91cc\u6309\u9700\u542f\u7528\uff0c\u4e0d\u60f3\u7528\u4e86\u968f\u65f6\u505c\u7528\u6216\u5378\u8f7d\u3002\u4f2a\u9759\u6001\u3001\u6536\u5f55\u3001\u7f51\u7ad9\u5730\u56fe\u3001\u53cb\u60c5\u94fe\u63a5\u3001\u6a21\u5757\u7cfb\u7edf\u3001\u9ed1\u540d\u5355\u5df2\u7ecf\u662f<strong>\u6838\u5fc3\u81ea\u5e26</strong>\uff0c\u4e0d\u5728\u672c\u7ae0\uff0c\u89c1<a href="#ch5">\u7b2c\u4e94\u7ae0</a>\u3002</p>
'''

NEW_61 = u'''      <section id="ch6-1" class="doc-section">
        <h2>6.1 \u63d2\u4ef6\u4e00\u89c8</h2>
        <p>\u7cfb\u7edf\u5185\u7f6e <strong>10 \u4e2a\u63d2\u4ef6</strong>\uff0c\u5168\u90e8\u9ed8\u8ba4\u5173\u95ed\uff08\u5b89\u88c5\u65f6\u5199\u5165 <code>plugin_{name}_enabled=0</code>\uff09\u3002\u5b89\u88c5\u540e\u6839\u636e\u9700\u8981\u5728\u540e\u53f0\u300c\u63d2\u4ef6\u7ba1\u7406\u300d\u4e2d\u542f\u52a8\uff0c\u542f\u7528\u65f6\u624d\u6267\u884c\u5efa\u8868 / \u52a0\u5b57\u6bb5 / \u5199\u9ed8\u8ba4\u914d\u7f6e\u3002</p>
        <p class="text-muted">\u6ce8\uff1a\u4f2a\u9759\u6001\u8bbe\u7f6e\u3001\u63d0\u4ea4\u6536\u5f55\u3001\u7f51\u7ad9\u5730\u56fe\u3001\u53cb\u60c5\u94fe\u63a5\u3001\u6a21\u5757\u7cfb\u7edf\u3001\u9ed1\u540d\u5355<strong>\u4e0d\u662f\u63d2\u4ef6</strong>\uff0c\u662f\u6838\u5fc3\u81ea\u5e26\u529f\u80fd\uff0c\u89c1<a href="#ch5">\u7b2c\u4e94\u7ae0</a>\u3002\u8001\u7ad9\u5347\u7ea7\u65f6\uff0c\u5347\u7ea7\u811a\u672c\u4f1a\u68c0\u6d4b\u5230 <code>submit</code> / <code>sitemap</code> / <code>rewrite</code> / <code>friendlink</code> / <code>appcenter</code> \u7b49\u65e7\u63d2\u4ef6\u76ee\u5f55\u5e76\u76f4\u63a5\u5220\u9664\uff08\u76f8\u5173\u914d\u7f6e\u7531\u5404\u79fb\u79fb\u6bb5\u843d\u6210\u6838\u5fc3\u952e\uff09\u3002</p>
        <table>
          <thead><tr><th>\u63d2\u4ef6</th><th>\u529f\u80fd</th><th>\u6570\u636e\u5e93\u5f71\u54cd</th><th>\u4e3b\u8981\u94a9\u5b50</th></tr></thead>
          <tbody>
            <tr><td>\u5e7f\u544a\u7ba1\u7406 (ad)</td><td>\u540e\u53f0\u914d\u7f6e 6 \u4e2a\u5e7f\u544a\u4f4d HTML\uff0c\u524d\u53f0\u5bf9\u5e94\u4f4d\u7f6e\u5c55\u793a</td><td>6 \u6761\u914d\u7f6e\uff08plugin_ad_*\uff09\uff0c\u65e0\u72ec\u7acb\u8868</td><td>site_list_before/after\u3001sidebar_top/bottom\u3001before/after_content</td></tr>
            <tr><td>\u6587\u7ae0\u53d1\u5e03 (article)</td><td>\u540e\u53f0\u6587\u7ae0\u7ba1\u7406\uff0c\u524d\u53f0\u6587\u7ae0\u5217\u8868 / \u8be6\u60c5</td><td>articles \u8868 + article_attachments \u9644\u4ef6\u8868 + 2 \u6761\u914d\u7f6e</td><td>sidebar_bottom\u3001before_footer\u3001article_editor_before/after\u3001admin_sidebar</td></tr>
            <tr><td>\u6587\u7ae0\u7f16\u8f91\u5668 (vditor)</td><td>\u628a\u6587\u7ae0\u7f16\u8f91\u9875\u7684\u6b63\u6587\u6846\u6362\u6210 Vditor \u53ef\u89c1\u5373\u6240\u5f97\u7f16\u8f91\u5668\uff08\u5185\u90e8 Markdown\uff0c\u4fdd\u5b58\u65f6\u8f6c HTML\uff09\uff0c\u652f\u6301\u56fe\u7247\u4e0a\u4f20</td><td>\u65e0\u81ea\u5efa\u8868\uff08\u501f\u7528 article \u7684 article_attachments\uff09</td><td>article_editor_after</td></tr>
            <tr><td>\u866b\u6d1e\u8054\u76df (wormhole)</td><td>\u7ad9\u70b9\u4e92\u63a8\u3001\u968f\u673a\u4f20\u9001\u3001\u5b9a\u65f6\u68c0\u6d4b</td><td>\u8c03\u7528\u6838\u5fc3 blacklist \u8868 + \u81ea\u5efa <code>sites</code> \u8868 10 \u4e2a <code>wormhole_*</code> \u5b57\u6bb5\uff082026-09-20 \u8d77\u5f52\u672c\u63d2\u4ef6\u6240\u6709\uff0c\u5378\u8f7d\u4f1a\u5220\uff09+ 4 \u6761\u914d\u7f6e\uff08plugin_wormhole_*\uff09</td><td>rewrite_routes\u3001route_dispatch\u3001sitemap_urls\u3001module_type_hints\u3001sidebar_bottom\u3001footer_nav\u3001admin_sidebar\u3001log_channels\u3001api_routes</td></tr>
            <tr><td>\u53cb\u94fe\u81ea\u52a8\u6536\u5f55 (auto-link)</td><td>\u68c0\u6d4b\u6765\u8def\u3001\u9a8c\u8bc1\u56de\u94fe\u3001\u6293\u53d6 TDK\u3001\u81ea\u52a8\u6536\u5f55</td><td>\u8c03\u7528\u6838\u5fc3 blacklist \u8868 + 4 \u6761\u914d\u7f6e\uff08plugin_auto-link_*\uff09</td><td>after_footer\u3001log_channels\u3001api_routes\uff08\u5165\u53e3\uff1a\u63d2\u4ef6\u7ba1\u7406\u9875\uff09</td></tr>
            <tr><td>\u56fe\u7247\u706f\u7bb1 (lightbox)</td><td>\u8be6\u60c5 / \u6587\u7ae0\u9875\u56fe\u7247\u70b9\u51fb\u653e\u5927</td><td>\u65e0\u6570\u636e\u5e93\u5f71\u54cd</td><td>after_footer</td></tr>
            <tr><td>\u56fe\u7247ALT (auto-alt)</td><td>\u81ea\u52a8\u7ed9\u65e0 alt \u7684 img \u8865\u586b\u63cf\u8ff0</td><td>\u65e0\u6570\u636e\u5e93\u5f71\u54cd</td><td>after_footer</td></tr>
            <tr><td>\u90ae\u7bb1\u901a\u77e5 (notify)</td><td>SMTP \u90ae\u4ef6\uff1a\u63d0\u4ea4 / \u5ba1\u6838 / \u53cd\u9988\u4e8b\u4ef6\u81ea\u52a8\u901a\u77e5</td><td>notify_logs \u8868 + sites.submit_email \u5b57\u6bb5 + \u914d\u7f6e</td><td>site_submitted / site_approved / site_rejected / feedback_submitted\uff08\u5165\u53e3\uff1a\u63d2\u4ef6\u7ba1\u7406\u9875\uff09</td></tr>
            <tr><td>\u6570\u636e\u5e93\u5907\u4efd (dbtool)</td><td>\u4e00\u952e\u5907\u4efd / \u6062\u590d / \u4e0b\u8f7d / \u5bfc\u5165\u6570\u636e\u5e93 SQL</td><td>\u65e0\u81ea\u5efa\u8868</td><td>\u65e0\uff08\u540e\u53f0\u7ecf\u63d2\u4ef6\u7ba1\u7406\u300c\u7ba1\u7406\u300d\u6309\u94ae\u8fdb\u5165\uff09</td></tr>
            <tr><td>\u591a\u7528\u6237 / \u7528\u6237\u4e2d\u5fc3 (multiuser)</td><td>\u524d\u53f0\u6ce8\u518c\u767b\u5f55\u3001\u4e2a\u4eba\u4e2d\u5fc3\u3001<strong>\u4f1a\u5458\u7b49\u7ea7\u4f53\u7cfb</strong>\u3001\u79ef\u5206\u3001\u94b1\u5305\u5145\u503c\u3001\u7b7e\u5230\u5173\u6ce8\u6536\u85cf\u3001\u7ad9\u70b9\u8ba4\u9886\u3001\u90ae\u7bb1 / \u624b\u673a / \u5b9e\u540d\u8ba4\u8bc1</td><td>multiuser_users / multiuser_user_meta / multiuser_vip_tier / multiuser_level_title \u7b49 13 \u5f20\u8868 + sites.mu_user_id + \u914d\u7f6e</td><td>after_header\u3001after_content\u3001site_submitted\u3001site_submit_allow\u3001admin_sidebar\u3001log_channels\uff08\u8be6\u89c1 6.11\uff09</td></tr>
          </tbody>
        </table>
        <p>\u94a9\u5b50\u5217 = \u63d2\u4ef6\u5b9e\u9645\u6ce8\u518c\u7684\u94a9\u5b50\uff1b\u4e3b\u9898\u9700\u8981\u4e3a\u524d\u53f0\u94a9\u5b50\u4fdd\u7559\u8c03\u7528\u70b9\uff08\u89c1 3.5\uff09\uff0c\u540e\u53f0\u94a9\u5b50\uff08admin_*\uff09\u7531\u7cfb\u7edf\u9875\u9762\u81ea\u52a8\u89e6\u53d1\u3002</p>
      </section>

'''

NEW_VDITOR = u'''      <section id="ch6-4" class="doc-section">
        <h2>6.4 \u6587\u7ae0\u7f16\u8f91\u5668 (vditor)</h2>
        <p>\u628a<strong>\u6587\u7ae0\u7f16\u8f91\u9875\u7684\u6b63\u6587\u8f93\u5165\u6846\u6362\u6210 Vditor \u7f16\u8f91\u5668</strong>\uff08\u5e26\u5de5\u5177\u680f\u3001\u5b9e\u65f6\u9884\u89c8\u3001\u4ee3\u7801\u5757\u3001\u8868\u683c\u3001Emoji\uff09\u3002\u4e09\u79cd\u6a21\u5f0f\uff1a<code>wysiwyg</code>\uff08\u6240\u89c1\u5373\u6240\u5f97\uff0c\u9ed8\u8ba4\uff09/ <code>ir</code>\uff08\u5373\u65f6\u6e32\u67d3\uff09/ <code>sv</code>\uff08\u5206\u5c4f\u9884\u89c8\uff09\uff1b\u4e09\u8005\u5185\u90e8\u90fd\u662f Markdown \u6a21\u578b\uff0c\u4fdd\u5b58\u65f6\u7edf\u4e00\u8f6c\u6210 HTML \u5b58\u5165\u6587\u7ae0\u6b63\u6587\uff0c\u4e0e\u6587\u7ae0\u63d2\u4ef6\u7684 HTML \u5b58\u50a8\u6a21\u578b\u4e00\u81f4\u3002</p>
        <p>\u5b83\u4e0d\u81ea\u5df1\u5efa\u8868\uff0c\u4e5f<strong>\u4e0d\u62e5\u6709 <code>article_attachments</code> \u9644\u4ef6\u8868</strong>\uff08\u90a3\u5f20\u8868\u5f52 article \u63d2\u4ef6\u72ec\u5360\uff09\uff1a\u4e0a\u4f20\u56fe\u7247\u4f1a\u5148\u5224\u65ad\u9644\u4ef6\u8868\u662f\u5426\u5b58\u5728\uff0c\u4e0d\u5b58\u5728\u5c31\u8df3\u8fc7\u8bb0\u5f55\u3001\u4e0d\u62a5\u9519\uff0c\u6240\u4ee5\u53ea\u88c5 vditor \u4e0d\u88c5 article \u4e5f\u80fd\u8dd1\uff0c\u53ea\u662f\u4e0d\u8bb0\u9644\u4ef6\u5173\u8054\u3002</p>
        <table>
          <thead><tr><th>\u9879</th><th>\u8bf4\u660e</th></tr></thead>
          <tbody>
            <tr><td>\u5f00\u5173\u4e0e\u4f9d\u8d56</td><td>\u9760\u6587\u7ae0\u63d2\u4ef6\u7684 <code>article_editor_after</code> \u94a9\u5b50\u6ce8\u5165\uff0c<strong>\u5fc5\u987b\u5148\u542f\u7528\u6587\u7ae0\u63d2\u4ef6</strong>\uff0c\u5426\u5219\u6ca1\u6709\u94a9\u5b50\u8c03\u7528\u70b9\u3001\u7f16\u8f91\u5668\u4e0d\u4f1a\u51fa\u73b0</td></tr>
            <tr><td>\u540e\u53f0\u5165\u53e3</td><td>\u63d2\u4ef6\u7ba1\u7406 \u2192\u300c\u7ba1\u7406\u300d\u6309\u94ae\uff0c\u5373 <code>/admin/plugin.php?p=vditor</code></td></tr>
            <tr><td>\u53ef\u914d\u9879</td><td>\u6a21\u5f0f\uff08wysiwyg / ir / sv\uff09\u3001\u7f16\u8f91\u5668\u9ad8\u5ea6\uff08300\u20132000 px\uff09\u3001\u8d44\u6e90\u5730\u5740\uff08\u63d2\u4ef6\u81ea\u5e26\u672c\u5730 assets\uff0c\u4e5f\u53ef\u5207 jsDelivr / unpkg / bootcdn / elemecdn\uff09\u3001\u5360\u4f4d\u7b26\u3001\u81ea\u5b9a\u4e49\u5de5\u5177\u680f\uff08JSON\uff0c\u683c\u5f0f\u4e0d\u5408\u6cd5\u4f1a\u88ab\u5ffd\u7565\uff09</td></tr>
            <tr><td>\u56fe\u7247\u4e0a\u4f20</td><td>\u9009\u62e9 / \u7c98\u8d34 / \u62d6\u62fd\u4e0a\u4f20\uff0c\u63a5\u53e3 <code>/plugins/vditor/upload.php</code>\uff0c\u6587\u4ef6\u5b58 <code>uploads/vditor/</code>\uff08\u6821\u9a8c\u6269\u5c55\u540d\u4e0e MIME\uff09</td></tr>
          </tbody>
        </table>
        <p class="text-muted">\u914d\u7f6e\u952e\uff1a<code>plugin_vditor_mode</code> / <code>_height</code> / <code>_cdn</code> / <code>_placeholder</code> / <code>_toolbar_custom</code>\u3002\u4e0d\u60f3\u7528\u7f16\u8f91\u5668\u65f6\u76f4\u63a5\u505c\u7528\u672c\u63d2\u4ef6\u5373\u53ef\uff0c\u6587\u7ae0\u540e\u53f0\u4f1a\u56de\u5230\u539f\u751f textarea\uff0c\u5df2\u5b58\u7684 HTML \u4e0d\u53d7\u5f71\u54cd\u3002</p>
      </section>

'''

CHAPTER6 = (NEW_CH6_HEAD
            + NEW_61
            + renum(old[2], 2, 'ch6-2', '6.2')
            + renum(old[3], 3, 'ch6-3', '6.3')
            + NEW_VDITOR
            + renum(old[4], 4, 'ch6-5', '6.5')
            + renum(old[5], 5, 'ch6-6', '6.6')
            + renum(old[9], 9, 'ch6-7', '6.7')
            + renum(old[10], 10, 'ch6-8', '6.8')
            + renum(old[11], 11, 'ch6-9', '6.9')
            + renum(old[13], 13, 'ch6-10', '6.10')
            + renum(old[14], 14, 'ch6-11', '6.11')
            + u'    </section>\n\n')

# ============================================================
# 5) 第六章 参考文档 → 第七章
# ============================================================
tail_part = tail_part.replace(M6, u'    <!-- ===== \u7b2c\u4e03\u7ae0 \u53c2\u8003\u6587\u6863 ===== -->', 1)
tail_part = tail_part.replace(u'id="ch6-', u'id="ch7-')
tail_part = tail_part.replace(u'id="ch6"', u'id="ch7"')
tail_part = tail_part.replace(u'data-anchor="ch6"', u'data-anchor="ch7"')
tail_part = tail_part.replace(u'<h1>\u7b2c\u516d\u7ae0 \u53c2\u8003\u6587\u6863', u'<h1>\u7b2c\u4e03\u7ae0 \u53c2\u8003\u6587\u6863', 1)
tail_part = re.sub(r'<h2>6\.(\d+) ', lambda mm: u'<h2>7.%s ' % mm.group(1), tail_part)

s = head_part + CHAPTER5 + CHAPTER6 + tail_part

# ============================================================
# 6) 全局交叉引用修正
# ============================================================
fixes = [
    (u'\u8be6\u89c1 5.15', u'\u8be6\u89c1 5.6'),
    (u'\u89c1 5.15', u'\u89c1 5.6'),
    (u'\u89c1 5.12', u'\u89c1 5.5'),
    (u'\u89c1 5.14', u'\u89c1 6.11'),
    (u'\u8be6\u89c1 6.4', u'\u8be6\u89c1 7.4'),
    (u'\u8be6\u89c1 6.2', u'\u8be6\u89c1 7.2'),
    (u'\u89c1 6.2', u'\u89c1 7.2'),
    (u'\u89c1 6.6', u'\u89c1 7.6'),
    (u'#ch6-6</a>', u'#ch7-6</a>'),
    (u'\u7b2c\u4e8c\u7ae0\u3001\u7b2c\u4e09\u7ae0\u30016.5', u'\u7b2c\u4e8c\u7ae0\u3001\u7b2c\u4e09\u7ae0\u30017.5'),
    (u'\u7b2c\u4e8c\u7ae0\u3001\u7b2c\u56db\u7ae0\u30016.5', u'\u7b2c\u4e8c\u7ae0\u3001\u7b2c\u56db\u7ae0\u30017.5'),
    (u'\u5185\u7f6e 11 \u4e2a', u'\u5185\u7f6e 10 \u4e2a'),
]
for a, b in fixes:
    s = s.replace(a, b)

# 1.3 后台使用：Tab 面板那段补上遗漏的 Tab
old_tab = u'<p>\u57fa\u7840\u8bbe\u7f6e\u9875\u91c7\u7528 Tab \u9762\u677f\u8bbe\u8ba1\uff1a\u300c\u57fa\u7840\u4fe1\u606f\u300d\uff08\u7ad9\u70b9\u4fe1\u606f\u3001SEO\u3001\u65e5\u5fd7\u8bbe\u7f6e\uff09\u3001\u300c\u4f2a\u9759\u6001\u8bbe\u7f6e\u300d\u3001\u300c\u7f51\u7ad9\u5730\u56fe\u300d\u4e0e\u300c\u4fee\u6539\u5bc6\u7801\u300d\u56fa\u5b9a\u663e\u793a\uff1b'
new_tab = u'<p>\u57fa\u7840\u8bbe\u7f6e\u9875\u91c7\u7528 Tab \u9762\u677f\u8bbe\u8ba1\uff1a\u300c\u57fa\u7840\u4fe1\u606f\u300d\uff08\u7ad9\u70b9\u4fe1\u606f\u3001SEO\u3001\u65e5\u5fd7\u8bbe\u7f6e\uff09\u3001\u300c\u6536\u5f55\u8bbe\u7f6e\u300d\u3001\u300c\u4f2a\u9759\u6001\u8bbe\u7f6e\u300d\u3001\u300c\u7f51\u7ad9\u5730\u56fe\u300d\u3001\u300c\u9ed1\u540d\u5355\u300d\u4e0e\u300c\u4fee\u6539\u5bc6\u7801\u300d\u56fa\u5b9a\u663e\u793a\uff1b'
if old_tab not in s:
    print('WARN: 1.3 Tab 面板那段没匹配上')
else:
    s = s.replace(old_tab, new_tab, 1)

# 2.3 那段「已下沉核心」的能力清单补全
old_down = u'\u4f2a\u9759\u6001\u3001\u7f51\u7ad9\u5730\u56fe\u3001\u9ed1\u540d\u5355\u3001\u53cb\u60c5\u94fe\u63a5\u7b49\u80fd\u529b\u5df2\u4e0b\u6c89\u6838\u5fc3'
new_down = u'\u4f2a\u9759\u6001\u3001\u63d0\u4ea4\u6536\u5f55\u3001\u7f51\u7ad9\u5730\u56fe\u3001\u9ed1\u540d\u5355\u3001\u53cb\u60c5\u94fe\u63a5\u3001\u6a21\u5757\u7cfb\u7edf\u7b49\u80fd\u529b\u5df2\u4e0b\u6c89\u6838\u5fc3'
if old_down not in s:
    print('WARN: 2.3 能力清单那句没匹配上')
else:
    s = s.replace(old_down, new_down, 1)

io.open(PATH, 'w', encoding='utf-8', newline='').write(s)
print('OK  %d -> %d bytes' % (orig_len, len(s)))
