(function () {
  var root = document.documentElement;

  function store(key, value) {
    try {
      if (value === undefined) return localStorage.getItem(key);
      if (value === null) localStorage.removeItem(key);
      else localStorage.setItem(key, value);
    } catch (e) {}
    return null;
  }

  /* ===== 浅色 / 暗色 ===== */
  // 两条 theme-color meta 都改成当前主题色：手动选的主题和系统明暗不一致时，地址栏也跟着变
  var setTheme = function (t) {
    root.setAttribute('data-theme', t);
    var color = t === 'dark' ? '#161e1d' : '#ffffff';
    document.querySelectorAll('meta[name="theme-color"]').forEach(function (m) { m.setAttribute('content', color); });
  };
  setTheme(root.getAttribute('data-theme') === 'dark' ? 'dark' : 'light');
  var themeBtn = document.getElementById('ikThemeToggle');
  if (themeBtn) {
    themeBtn.addEventListener('click', function () {
      var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      setTheme(next);
      store('ik-theme', next);
    });
  }
  var mq = window.matchMedia('(prefers-color-scheme: dark)');
  var onSystemChange = function (e) {
    if (!store('ik-theme')) setTheme(e.matches ? 'dark' : 'light');
  };
  if (mq.addEventListener) mq.addEventListener('change', onSystemChange);
  else if (mq.addListener) mq.addListener(onSystemChange);

  /* ===== 搜索引擎（分组）切换 ===== */
  var groups = {
    '常用': ['site', 'baidu', 'bing', 'google'],
    '搜索': ['sogou', 'so360', 'quark', 'ddg'],
    '社区': ['zhihu', 'bilibili', 'weibo', 'github']
  };
  var engines = {
    site:     { name: '站内',       placeholder: '搜索站点名称、标签或网址' },
    baidu:    { name: '百度',       url: 'https://www.baidu.com/s?wd=' },
    bing:     { name: 'Bing',       url: 'https://www.bing.com/search?q=' },
    google:   { name: 'Google',     url: 'https://www.google.com/search?q=' },
    sogou:    { name: '搜狗',       url: 'https://www.sogou.com/web?query=' },
    so360:    { name: '360',        url: 'https://www.so.com/s?q=' },
    quark:    { name: '夸克',       url: 'https://quark.sm.cn/s?q=' },
    ddg:      { name: 'DuckDuckGo', url: 'https://duckduckgo.com/?q=' },
    zhihu:    { name: '知乎',       url: 'https://www.zhihu.com/search?q=' },
    bilibili: { name: '哔哩哔哩',   url: 'https://search.bilibili.com/all?keyword=' },
    weibo:    { name: '微博',       url: 'https://s.weibo.com/weibo?q=' },
    github:   { name: 'GitHub',     url: 'https://github.com/search?q=' }
  };
  var groupBar = document.getElementById('ikGroups');
  var engineBar = document.getElementById('ikEngines');
  var searchInput = document.getElementById('searchInput');
  if (engineBar && searchInput) {
    var current = engines[store('ik-engine')] ? store('ik-engine') : 'site';
    var groupOf = function (key) {
      for (var g in groups) if (groups[g].indexOf(key) !== -1) return g;
      return '常用';
    };
    var curGroup = groupOf(current);
    var siteSearch = window.triggerSearch;

    var render = function () {
      if (groupBar) {
        groupBar.textContent = '';
        Object.keys(groups).forEach(function (g) {
          var b = document.createElement('button');
          b.type = 'button';
          b.setAttribute('role', 'tab');
          b.setAttribute('aria-selected', g === curGroup ? 'true' : 'false');
          b.className = g === curGroup ? 'on' : '';
          b.textContent = g;
          b.dataset.group = g;
          groupBar.appendChild(b);
        });
      }
      engineBar.textContent = '';
      groups[curGroup].forEach(function (key) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'k-eng' + (key === current ? ' on' : '');
        b.setAttribute('aria-pressed', key === current ? 'true' : 'false');
        b.dataset.engine = key;
        b.textContent = engines[key].name;
        engineBar.appendChild(b);
      });
      searchInput.placeholder = engines[current].placeholder || ('用 ' + engines[current].name + ' 搜索');
    };
    var externalSearch = function () {
      var q = searchInput.value.trim();
      if (q) window.open(engines[current].url + encodeURIComponent(q), '_blank', 'noopener');
    };

    if (groupBar) {
      groupBar.addEventListener('click', function (e) {
        var b = e.target.closest('button[data-group]');
        if (!b) return;
        curGroup = b.dataset.group;
        current = groups[curGroup][0];
        store('ik-engine', current);
        render();
      });
    }
    engineBar.addEventListener('click', function (e) {
      var b = e.target.closest('.k-eng');
      if (!b) return;
      current = b.dataset.engine;
      store('ik-engine', current);
      render();
      searchInput.focus();
    });
    // 站内搜索沿用 footer.php 里绑在 document 上的回车处理；外部引擎在输入框上先截住
    searchInput.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter' || current === 'site') return;
      e.stopPropagation();
      e.preventDefault();
      externalSearch();
    });
    window.triggerSearch = function () {
      if (current === 'site') siteSearch();
      else externalSearch();
    };
    render();
  }
  /* ===== 最近访问 ===== */
  var RECENT_KEY = 'ik-recent';
  var RECENT_MAX = 12;

  function readRecent() {
    try {
      var list = JSON.parse(store(RECENT_KEY) || '[]');
      return Array.isArray(list) ? list : [];
    } catch (e) {
      return [];
    }
  }

  function isSafeHref(href) {
    try {
      var u = new URL(href, location.href);
      return u.protocol === 'http:' || u.protocol === 'https:';
    } catch (e) {
      return false;
    }
  }

  document.addEventListener('click', function (e) {
    var a = e.target.closest('a.k-card');
    if (!a || !isSafeHref(a.href)) return;
    var nameEl = a.querySelector('.k-card-title');
    if (!nameEl) return;
    var item = { name: nameEl.textContent.trim(), domain: a.getAttribute('data-domain') || '', href: a.href };
    var list = readRecent().filter(function (r) { return r && r.href !== item.href; });
    list.unshift(item);
    store(RECENT_KEY, JSON.stringify(list.slice(0, RECENT_MAX)));
  }, true);

  var recentBox = document.getElementById('ikRecent');
  var recentList = document.getElementById('ikRecentList');
  function renderRecent() {
    if (!recentBox || !recentList) return;
    var list = readRecent().filter(function (r) { return r && r.name && isSafeHref(r.href); });
    recentList.textContent = '';
    recentBox.hidden = list.length === 0;
    list.forEach(function (r) {
      var a = document.createElement('a');
      a.href = r.href;
      a.title = r.domain || '';
      var icon = document.createElement('span');
      icon.className = 'k-recent-i';
      icon.textContent = String(r.name).charAt(0);
      a.appendChild(icon);
      a.appendChild(document.createTextNode(r.name));
      recentList.appendChild(a);
    });
  }
  var clearBtn = document.getElementById('ikRecentClear');
  if (clearBtn) {
    clearBtn.addEventListener('click', function () {
      store(RECENT_KEY, null);
      renderRecent();
    });
  }
  renderRecent();
  // 从详情页后退回来时页面可能来自 bfcache，重新渲染一次
  window.addEventListener('pageshow', renderRecent);

  /* ===== 回到顶部 ===== */
  var topBtn = document.createElement('button');
  topBtn.type = 'button';
  topBtn.className = 'k-fab';
  topBtn.setAttribute('aria-label', '回到顶部');
  topBtn.innerHTML = '<i class="ti ti-arrow-up"></i>';
  topBtn.addEventListener('click', function () {
    window.scrollTo({ top: 0, behavior: 'smooth' });
  });
  document.body.appendChild(topBtn);
  var onScroll = function () {
    topBtn.classList.toggle('show', window.scrollY > 400);
  };
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();

  /* ===== 移动端分类抽屉：顶栏 ☰ 和底部「分类」都能打开 ===== */
  var body = document.body;
  var setDrawer = function (open) {
    body.classList.toggle('k-drawer-open', open);
    document.querySelectorAll('[data-drawer]').forEach(function (b) { b.setAttribute('aria-expanded', open ? 'true' : 'false'); });
  };
  document.querySelectorAll('[data-drawer]').forEach(function (b) {
    b.addEventListener('click', function () { setDrawer(!body.classList.contains('k-drawer-open')); });
  });
  var backdrop = document.getElementById('ikBackdrop');
  if (backdrop) backdrop.addEventListener('click', function () { setDrawer(false); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') setDrawer(false);
  });

  /* ===== 日/周/月榜切换 ===== */
  document.querySelectorAll('[data-tabs]').forEach(function (box) {
    box.addEventListener('click', function (e) {
      var b = e.target.closest('button[data-tab]');
      if (!b) return;
      box.querySelectorAll('button[data-tab]').forEach(function (x) {
        x.classList.toggle('on', x === b);
        x.setAttribute('aria-selected', x === b ? 'true' : 'false');
      });
      box.querySelectorAll('[data-panel]').forEach(function (p) {
        p.hidden = p.getAttribute('data-panel') !== b.getAttribute('data-tab');
      });
    });
  });

  /* ===== 收录证书：切换浅色 / 深色徽章，嵌入代码跟着变 ===== */
  var cert = document.querySelector('.k-cert[data-badge-base]');
  if (cert) {
    var codeEl = document.getElementById('ikBadgeCode');
    var svgLink = document.getElementById('ikBadgeSvg');
    var pickStyle = function (style) {
      var src = cert.getAttribute('data-badge-base') + (style === 'dark' ? '&style=dark' : '');
      codeEl.textContent = '<a href="' + cert.getAttribute('data-page-url') + '" target="_blank">\n'
        + '  <img src="' + src + '" alt="' + cert.getAttribute('data-alt') + '" height="28">\n</a>';
      if (svgLink) svgLink.href = src;
      cert.querySelectorAll('[data-style]').forEach(function (b) {
        var on = b.getAttribute('data-style') === style;
        b.classList.toggle('on', on);
        b.setAttribute('aria-checked', on ? 'true' : 'false');
      });
    };
    cert.addEventListener('click', function (e) {
      var b = e.target.closest('[data-style]');
      if (b) pickStyle(b.getAttribute('data-style'));
    });
  }

  /* ===== 复制友链 / 徽章代码 ===== */
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy]');
    if (!b) return;
    var src = document.querySelector(b.getAttribute('data-copy'));
    if (!src) return;
    var text = src.textContent.trim();
    var done = function () {
      var old = b.textContent;
      b.textContent = '已复制';
      setTimeout(function () { b.textContent = old; }, 1500);
    };
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(done);
    } else {
      var ta = document.createElement('textarea');
      ta.value = text;
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand('copy'); done(); } catch (err) {}
      ta.remove();
    }
  });
})();
