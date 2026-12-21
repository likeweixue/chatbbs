/* ChatBBS 前端通用脚本 */
(function () {
  'use strict';

  var SITE = window.CB_SITE_URL || '';
  var API = window.CB_API_BASE || (SITE + '/');
  var PAGE = window.CB_PAGE_BASE || API;
  var CSRF = window.CB_CSRF || '';

  /* ---------- 主题（暗色模式） ---------- */
  var Theme = {
    key: 'cb_theme',
    paletteKey: 'cb_palette',
    get: function () { return localStorage.getItem(this.key) || 'auto'; },
    apply: function (mode) {
      if (mode === 'auto') {
        var dark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
        document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
      } else {
        document.documentElement.setAttribute('data-theme', mode);
      }
      localStorage.setItem(this.key, mode);
    },
    getPalette: function () { return localStorage.getItem(this.paletteKey) || 'default'; },
    applyPalette: function (palette) {
      if (!palette || palette === 'default') {
        document.documentElement.removeAttribute('data-palette');
        palette = 'default';
      } else {
        document.documentElement.setAttribute('data-palette', palette);
      }
      localStorage.setItem(this.paletteKey, palette);
    },
    toggle: function () {
      var cur = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      this.apply(cur);
      return cur;
    },
    init: function () {
      this.apply(this.get());
      this.applyPalette(this.getPalette());
      var self = this;
      if (window.matchMedia) {
        window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function () {
          if (self.get() === 'auto') self.apply('auto');
        });
      }
    }
  };
  window.CBTheme = Theme;
  Theme.init();

  /* ---------- AJAX ---------- */
  function request(url, data, opts) {
    opts = opts || {};
    var body = new FormData();
    for (var k in data) {
      if (Object.prototype.hasOwnProperty.call(data, k)) body.append(k, data[k]);
    }
    if (!opts.noCsrf && CSRF) body.append('_csrf', CSRF);
    return fetch(url, {
      method: opts.method || 'POST',
      body: body,
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': CSRF }
    }).then(function (r) { return r.json(); });
  }
  window.CB = { request: request, site: SITE, csrf: CSRF };

  function toast(msg, type) {
    var box = document.getElementById('cb-toast');
    if (!box) {
      box = document.createElement('div');
      box.id = 'cb-toast';
      box.style.cssText = 'position:fixed;top:20px;left:50%;transform:translateX(-50%);z-index:9999;display:flex;flex-direction:column;gap:8px;';
      document.body.appendChild(box);
    }
    var el = document.createElement('div');
    el.className = 'cb-alert ' + (type || 'info');
    el.style.cssText = 'box-shadow:0 6px 20px rgba(0,0,0,.12);min-width:200px;text-align:center;';
    el.textContent = msg;
    box.appendChild(el);
    setTimeout(function () { el.remove(); }, 2600);
  }
  window.CB.toast = toast;

  function confirmBox(msg) { return window.confirm(msg || cbT('确定执行此操作？')); }
  window.CB.confirm = confirmBox;

  /* ---------- 内置弹窗（替代 alert / confirm / prompt） ---------- */
  function modalParts() {
    var mask = document.getElementById('cb-modal');
    if (!mask) {
      // 兜底：极少数主题布局缺省模态框 DOM 时动态补上，避免所有 CB.modal 操作静默失效
      mask = document.createElement('div');
      mask.className = 'cb-modal-mask';
      mask.id = 'cb-modal';
      mask.hidden = true;
      mask.innerHTML = '<div class="cb-modal-box" role="dialog" aria-modal="true">'
        + '<div class="cb-modal-title" id="cb-modal-title"></div>'
        + '<div class="cb-modal-body" id="cb-modal-body"></div>'
        + '<div class="cb-modal-actions" id="cb-modal-actions"></div></div>';
      (document.body || document.documentElement).appendChild(mask);
    }
    return {
      mask: mask,
      title: mask.querySelector('#cb-modal-title'),
      body: mask.querySelector('#cb-modal-body'),
      actions: mask.querySelector('#cb-modal-actions')
    };
  }
  function btn(label, cls) {
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'cb-btn' + (cls ? ' ' + cls : '');
    b.textContent = label;
    return b;
  }
  function cbAlert(msg, cb) {
    var p = modalParts();
    if (!p) { window.alert(msg); if (cb) cb(); return; }
    p.title.textContent = '';
    p.title.style.display = 'none';
    p.body.innerHTML = String(msg == null ? '' : msg);
    p.actions.innerHTML = '';
    var ok = btn(cbT('确定'), 'primary');
    ok.addEventListener('click', function () { p.mask.hidden = true; if (cb) cb(); });
    p.actions.appendChild(ok);
    p.mask.hidden = false;
    ok.focus();
  }
  function cbConfirm(msg, cb) {
    var p = modalParts();
    if (!p) { if (window.confirm(msg)) cb(); return; }
    p.title.textContent = '';
    p.title.style.display = 'none';
    p.body.innerHTML = String(msg == null ? '' : msg);
    p.actions.innerHTML = '';
    var cancel = btn(cbT('取消'));
    var ok = btn(cbT('确定'), 'primary');
    cancel.addEventListener('click', function () { p.mask.hidden = true; });
    ok.addEventListener('click', function () { p.mask.hidden = true; cb(); });
    p.actions.appendChild(cancel);
    p.actions.appendChild(ok);
    p.mask.hidden = false;
    ok.focus();
  }
  function cbPrompt(msg, cb, dft) {
    var p = modalParts();
    if (!p) { var v = window.prompt(msg, dft || ''); if (v !== null) cb(v); return; }
    p.title.style.display = 'none';
    p.body.innerHTML = '';
    var lab = document.createElement('div');
    lab.textContent = msg || '';
    var input = document.createElement('input');
    input.className = 'cb-modal-input';
    input.value = dft || '';
    p.body.appendChild(lab);
    p.body.appendChild(input);
    p.actions.innerHTML = '';
    var cancel = btn(cbT('取消'));
    var ok = btn(cbT('确定'), 'primary');
    cancel.addEventListener('click', function () { p.mask.hidden = true; });
    ok.addEventListener('click', function () { p.mask.hidden = true; cb(input.value); });
    input.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); ok.click(); } });
    p.actions.appendChild(cancel);
    p.actions.appendChild(ok);
    p.mask.hidden = false;
    input.focus();
  }


  /* ---------- 顶栏用户菜单（个人主页 / 退出登录） ---------- */
  var userBtn = document.getElementById('btn-user-menu');
  var userMenu = document.getElementById('menu-user');
  if (userBtn && userMenu) {
    userBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      var open = userMenu.classList.toggle('show');
      userBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    document.addEventListener('click', function (e) {
      if (!userMenu.contains(e.target) && !userBtn.contains(e.target)) {
        userMenu.classList.remove('show');
        userBtn.setAttribute('aria-expanded', 'false');
      }
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        userMenu.classList.remove('show');
        userBtn.setAttribute('aria-expanded', 'false');
      }
    });
  }
  /* ---------- 图片选择器：4:3 预览框 + 上传 / 附件库 / 链接 ---------- */
  document.addEventListener('click', function (e) {
    var trig = e.target.closest('[data-imgpick]');
    if (!trig) {
      document.querySelectorAll('.cb-imgpick-pop.open').forEach(function (n) { n.classList.remove('open'); });
      return;
    }
    e.preventDefault();
    var wrap = trig.closest('.cb-imgpick');
    if (!wrap) return;
    var pop = wrap.querySelector('.cb-imgpick-pop');
    if (!pop) return;
    var willOpen = !pop.classList.contains('open');
    document.querySelectorAll('.cb-imgpick-pop.open').forEach(function (n) { n.classList.remove('open'); });
    if (willOpen) { pop.classList.add('open'); }
  });
  function imgpickSet(wrap, url) {
    var input = wrap.querySelector('input[type="text"], input[type="hidden"]');
    if (input) {
      input.value = url || '';
      // 通知外部（如圈子创建页的实时预览）图片已变化
      try { input.dispatchEvent(new Event('change', { bubbles: true })); } catch (err) {}
    }
    var img = wrap.querySelector('.cb-imgpick-img');
    var empty = wrap.querySelector('.cb-imgpick-empty');
    var dots = wrap.querySelector('[data-imgpick-more]');
    var clear = wrap.querySelector('[data-imgpick-act="clear"]');
    if (url) {
      if (!clear) {
        var pop = wrap.querySelector('.cb-imgpick-pop');
        if (pop) {
          pop.insertAdjacentHTML('beforeend', '<button type="button" class="danger" data-imgpick-act="clear">' + cbT('删除') + '</button>');
        }
      }
    } else if (clear) {
      clear.remove();
    }
    if (url) {
      if (img) { img.src = url; img.hidden = false; }
      if (empty) { empty.hidden = true; }
      if (dots) { dots.hidden = false; }
    } else {
      if (img) { img.removeAttribute('src'); img.hidden = true; }
      if (empty) { empty.hidden = false; }
      if (dots) { dots.hidden = true; }
    }
    wrap.classList.toggle('has-image', !!url);
  }
  window.CB.imgpickSet = imgpickSet;
  document.addEventListener('click', function (e) {
    var item = e.target.closest('[data-imgpick-act]');
    if (!item) return;
    e.preventDefault();
    var wrap = item.closest('.cb-imgpick');
    if (!wrap) return;
    var act = item.getAttribute('data-imgpick-act');
    wrap.querySelectorAll('.cb-imgpick-pop').forEach(function (n) { n.classList.remove('open'); });
    if (act === 'upload') {
      var file = wrap.querySelector('.cb-imgpick-file');
      if (file) {
        file.dataset.mode = act;
        file.click();
      }
    } else if (act === 'library') {
      // 打开附件库弹窗，列出已上传的图片供选择
      var apiBase = window.CB_API_BASE || (SITE + '/');
      var sep = apiBase.indexOf('?') >= 0 ? '&' : '?';
      if (window.CB && CB.modal) {
        CB.modal(cbT('附件库'), '<div class="cb-ed-library" data-imgpick-library style="display:grid;grid-template-columns:repeat(auto-fill,minmax(80px,1fr));gap:6px">' + cbT('加载中…') + '</div>', []);
        var libBox = document.querySelector('[data-imgpick-library]');
        if (libBox) {
          fetch(apiBase + 'api/my-files' + sep + 'type=image', { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json(); })
            .then(function (res) {
              var items = (res && res.data && res.data.items) || [];
              if (!items.length) { libBox.textContent = cbT('暂无图片，先上传一张吧'); return; }
              libBox.innerHTML = '';
              items.forEach(function (it) {
                var cell = document.createElement('button');
                cell.type = 'button';
                cell.className = 'cb-ed-library__item';
                cell.title = it.name || '';
                cell.innerHTML = '<img src="' + (it.url || '') + '" alt="" loading="lazy">';
                cell.addEventListener('click', function () {
                  imgpickSet(wrap, it.url);
                  var mask = document.getElementById('cb-modal');
                  if (mask) mask.hidden = true;
                });
                libBox.appendChild(cell);
              });
            })
            .catch(function () { libBox.textContent = cbT('加载失败，请稍后重试'); });
        }
      } else {
        // 无弹窗组件时退化为打开文件选择
        var f2 = wrap.querySelector('.cb-imgpick-file');
        if (f2) { f2.dataset.mode = 'upload'; f2.click(); }
      }
    } else if (act === 'link') {
      cbPrompt(cbT('图片地址'), function (v) {
        v = (v || '').trim();
        if (v) { imgpickSet(wrap, v); }
      }, '');
    } else if (act === 'clear') {
      imgpickSet(wrap, '');
    }
  });
  document.addEventListener('change', function (e) {
    var file = e.target.closest('.cb-imgpick-file');
    if (!file || !file.files || !file.files[0]) return;
    var wrap = file.closest('.cb-imgpick');
    var f = file.files[0];
    if (f.type && f.type.indexOf('image/') !== 0) { cbAlert(cbT('请选择图片文件')); return; }
    var data = new FormData();
    data.append('file', f);
    data.append('_csrf', window.CB_CSRF || '');
    data.append('space', 'shared');
    fetch(PAGE + 'user/attachments/upload', { method: 'POST', body: data, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        file.value = '';
        if (!res || !res.ok) { cbAlert((res && res.msg) || cbT('上传失败')); return; }
        imgpickSet(wrap, res.data && res.data.url ? res.data.url : '');
      })
      .catch(function () { file.value = ''; cbAlert(cbT('上传失败')); });
  });

  /* ---------- 通用删除确认：[data-confirm] ---------- */
  // data-confirm 可以是提示文本本身，也可以是 "1"（表示提示文本在 data-confirm-text 里）。
  // 历史上 profile 的屏蔽按钮写成 data-confirm="1" + data-confirm-text="确定屏蔽该用户？"，
  // 老逻辑把 "1" 当提示文本弹出来，所以弹窗只显示一个"1"。这里统一兼容两种写法。
  function confirmTextOf(el) {
    var raw = (el.getAttribute('data-confirm') || '').trim();
    if (raw === '' || raw === '1') {
      return (el.getAttribute('data-confirm-text') || '').trim() || cbT('确定执行此操作？');
    }
    return raw;
  }
  document.addEventListener('click', function (e) {
    var el = e.target.closest('[data-confirm]');
    if (!el) return;
    if (el.dataset.cbOk === '1') { delete el.dataset.cbOk; return; }
    e.preventDefault();
    e.stopPropagation();
    cbConfirm(confirmTextOf(el), function () {
      el.dataset.cbOk = '1';
      var form = el.closest('form');
      if (form) { form.submit(); } else { el.click(); }
      delete el.dataset.cbOk;
    });
  }, true);
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form || !form.hasAttribute('data-confirm')) return;
    if (form.dataset.cbOk === '1') { delete form.dataset.cbOk; return; }
    e.preventDefault();
    cbConfirm(confirmTextOf(form), function () {
      form.dataset.cbOk = '1';
      form.submit();
    });
  }, true);
  function cbModal(title, bodyHtml, buttons) {
    var p = modalParts();
    if (!p) return null;
    p.title.textContent = title || '';
    p.title.style.display = title ? '' : 'none';
    p.body.innerHTML = bodyHtml || '';
    p.actions.innerHTML = '';
    var close = function () { p.mask.hidden = true; };
    (buttons || [{ label: cbT('确定'), primary: true }]).forEach(function (b) {
      var el = btn(b.label || cbT('确定'), b.primary ? 'primary' : (b.className || ''));
      if (b.danger) { el.classList.add('danger'); }
      el.addEventListener('click', function () {
        if (typeof b.onClick === 'function') { b.onClick(close); } else { close(); }
      });
      p.actions.appendChild(el);
    });
    p.mask.hidden = false;
    return { close: close, box: p.box || p.mask };
  }
  window.CB.modal = cbModal;
  window.CB.alert = cbAlert;
  window.CB.confirmBox = cbConfirm;
  window.CB.prompt = cbPrompt;
  window.cbAlert = cbAlert;
  window.cbConfirm = cbConfirm;
  window.cbPrompt = cbPrompt;
  document.addEventListener('click', function (e) {
    var mask = e.target.closest('#cb-modal');
    if (mask && e.target === mask) { mask.hidden = true; }
  });
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    var mask = document.getElementById('cb-modal');
    if (mask && !mask.hidden) { mask.hidden = true; }
    document.querySelectorAll('.cb-menu-pop.open, .cb-imgpick-pop.open').forEach(function (n) { n.classList.remove('open'); });
  });

  /* ---------- 点赞 ---------- */
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-like]');
    if (!btn) return;
    e.preventDefault();
    if (btn.dataset.guest === '1') { location.href = PAGE + 'login'; return; }
    var type = btn.dataset.type || 'thread';
    var id = btn.dataset.id;
    btn.disabled = true;
    request(API + 'api/like', { type: type, id: id }).then(function (res) {
      btn.disabled = false;
      if (!res.ok) { toast(res.msg, 'error'); if (res.data && res.data.login) location.href = PAGE + 'login'; return; }
      btn.classList.toggle('on', res.data.liked);
      var c = btn.querySelector('.count');
      if (c) c.textContent = res.data.count;
      toast(res.msg, 'success');
    }).catch(function () { btn.disabled = false; toast(cbT('网络异常'), 'error'); });
  });

  /* ---------- 关注 / 拉黑 ---------- */
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-action]');
    if (!btn) return;
    e.preventDefault();
    var action = btn.dataset.action;
    var userId = btn.dataset.userId;
    var urlMap = {
      follow: '/user/follow', block: '/user/block',
      friend: '/user/friend', unfriend: '/user/unfriend'
    };
    if (!urlMap[action]) return;
    if (btn.dataset.confirm === '1' && !confirmBox(btn.dataset.confirmText || cbT('确定吗？'))) return;
    btn.disabled = true;
    request(API + String(urlMap[action]).replace(/^\//, ''), { user_id: userId }).then(function (res) {
      btn.disabled = false;
      toast(res.msg, res.ok ? 'success' : 'error');
      if (res.ok) setTimeout(function () { location.reload(); }, 500);
    });
  });

  /* ---------- 推荐 / 避雷 ---------- */
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-recommend]');
    if (!btn) return;
    e.preventDefault();
    request(API + 'recommend/toggle', { thread_id: btn.dataset.id, kind: btn.dataset.recommend })
      .then(function (res) {
        toast(res.msg, res.ok ? 'success' : 'error');
        if (res.ok) setTimeout(function () { location.reload(); }, 400);
      });
  });

  /* ---------- 签到 ---------- */
  var ciBtn = document.getElementById('btn-checkin');
  if (ciBtn) {
    ciBtn.addEventListener('click', function () {
      ciBtn.disabled = true;
      request(API + 'checkin/do', {}).then(function (res) {
        toast(res.msg, res.ok ? 'success' : 'error');
        if (res.ok) setTimeout(function () { location.reload(); }, 800);
        else ciBtn.disabled = false;
      });
    });
  }

  /* ---------- 通知下拉 ---------- */
  var bellBtn = document.getElementById('btn-notifications');
  var bellMenu = document.getElementById('menu-notifications');
  if (bellBtn && bellMenu) {
    bellBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      bellMenu.classList.toggle('show');
      if (bellMenu.classList.contains('show')) loadNotifications();
    });
    document.addEventListener('click', function (e) {
      if (!bellMenu.contains(e.target)) bellMenu.classList.remove('show');
    });
  }

  /* 点击通知条目（下拉 / 通知中心）：open 路由负责服务端标已读，这里先做即时 UI 反馈，
     尤其是管理员链接新开窗口时原页面不会刷新，不能让红点和未读高亮继续挂着 */
  document.addEventListener('click', function (e) {
    if (!e.target || !e.target.closest) return;
    var link = e.target.closest('a');
    if (!link) return;
    var item = link.closest('[data-notif-id]');
    if (!item || item.getAttribute('data-notif-unread') !== '1') return;
    if (!/notifications\/\d+\/open(?:[?&#]|$)/.test(link.getAttribute('href') || '')) return;
    item.setAttribute('data-notif-unread', '0');
    var badge = document.querySelector('#btn-notifications .cb-badge');
    if (badge && badge.style.display !== 'none') {
      var left = Math.max(0, (parseInt(badge.textContent, 10) || 0) - 1);
      if (left > 0) { badge.textContent = left; } else { badge.style.display = 'none'; }
    }
    if (item.classList.contains('cb-list-item')) {
      item.style.background = '';
      var readForm = item.querySelector('form[action$="/read"]');
      if (readForm) readForm.remove();
    }
  });

  /* ---------- 布局切换下拉 ---------- */
  var layoutBtn = document.getElementById('btn-layout');
  var layoutMenu = document.getElementById('menu-layout');
  if (layoutBtn && layoutMenu) {
    layoutBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      var open = layoutMenu.classList.toggle('show');
      layoutBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    document.addEventListener('click', function (e) {
      if (!layoutMenu.contains(e.target) && !layoutBtn.contains(e.target)) {
        layoutMenu.classList.remove('show');
        layoutBtn.setAttribute('aria-expanded', 'false');
      }
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        layoutMenu.classList.remove('show');
        layoutBtn.setAttribute('aria-expanded', 'false');
      }
    });
  }

  /* ---------- 语言切换下拉 ---------- */
  var langBtn = document.getElementById('btn-lang');
  var langMenu = document.getElementById('menu-lang');
  if (langBtn && langMenu) {
    langBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      var open = langMenu.classList.toggle('show');
      langBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    document.addEventListener('click', function (e) {
      if (!langMenu.contains(e.target) && !langBtn.contains(e.target)) {
        langMenu.classList.remove('show');
        langBtn.setAttribute('aria-expanded', 'false');
      }
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { langMenu.classList.remove('show'); langBtn.setAttribute('aria-expanded', 'false'); }
    });
  }

  function loadNotifications() {
    // 准实时模块接管下拉刷新（首屏就带有缓存内容 + 轮询自动更新），避免两套渲染不一致
    if (typeof window.CBLiveLoadNotifications === 'function') {
      window.CBLiveLoadNotifications();
      return;
    }
    var list = bellMenu.querySelector('.list');
    fetch(API + 'api/notifications', { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res.ok) return;
        var items = res.data.items || [];
        if (!items.length) {
          list.innerHTML = '<div class="cb-empty" style="padding:24px">' + cbT('暂无新通知') + '</div>';
          return;
        }
        list.innerHTML = items.map(function (n) {
          var rawLink = n.link || '';
          // 点击通知统一走 open 路由：服务端先标已读再跳转目标
          var link = n.id ? PAGE + 'notifications/' + encodeURIComponent(n.id) + '/open' : (rawLink || PAGE + 'notifications');
          // 后台处理入口新开窗口，避免管理员从前台通知跳走后丢失当前页面
          var blank = /\/admin\/index\.php|[?&]r=admin([&#]|$)/i.test(rawLink);
          return '<a class="item" href="' + escapeHtml(link) + '"' + (blank ? ' target="_blank" rel="noopener noreferrer"' : '') +
            ' data-notif-id="' + escapeHtml(n.id || 0) + '" data-notif-unread="1">' +
            '<span class="cb-notify-ico">' + (n.icon || '') + '</span>' +
            '<span style="flex:1;min-width:0"><div class="t">' + escapeHtml(n.title) + '</div>' +
            '<div class="c">' + escapeHtml(n.content || '') + ' · ' + n.time + '</div></span></a>';
        }).join('');
        var badge = document.querySelector('#btn-notifications .cb-badge');
        if (badge && res.data.count) badge.textContent = res.data.count;
      });
  }

  function escapeHtml(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  window.CB.escapeHtml = escapeHtml;

  /* ---------- 未读计数轮询 ---------- */
  function pollCounters() {
    fetch(API + 'api/counters', { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res.ok) return;
        var n = res.data.notifications, m = res.data.messages;
        var b1 = document.querySelector('#btn-notifications .cb-badge');
        if (b1) { n > 0 ? (b1.textContent = n, b1.style.display = '') : (b1.style.display = 'none'); }
        var b2 = document.querySelector('#btn-messages .cb-badge');
        if (b2) { m > 0 ? (b2.textContent = m, b2.style.display = '') : (b2.style.display = 'none'); }
      }).catch(function () { });
  }
  // 准实时模块 live.js 接管角标轮询（更短的间隔 + 与新帖/新回复共用一次请求），
  // 避免两套轮询重复请求。仅在未加载 live.js 时保留旧逻辑兜底。
  if (!window.CB_LIVE || !window.CB_LIVE.enable) {
    if (document.querySelector('#btn-notifications') || document.querySelector('#btn-messages')) {
      pollCounters();
      setInterval(function () { if (!document.hidden) { pollCounters(); } }, 15000);
      document.addEventListener('visibilitychange', function () {
        if (!document.hidden) { pollCounters(); }
      });
    }
  }

  /* ---------- 主题切换按钮（图标由 CSS 按当前主题自动切换） ---------- */
  document.addEventListener('click', function (e) {
    var t = e.target.closest('[data-theme-toggle]');
    if (!t) return;
    e.preventDefault();
    Theme.toggle();
  });

  /* ---------- 图片灯箱 ---------- */
  document.addEventListener('click', function (e) {
    var img = e.target.closest('.cb-say__images img, .cb-content-html img, .cb-att-card__thumb img');
    if (!img || img.dataset.lightbox === '0') return;
    // 编辑器里的图片用于选中 / 调整大小，不触发前台灯箱
    if (img.closest('.cb-editor__area')) return;
    e.preventDefault();
    var overlay = document.createElement('div');
    overlay.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.85);z-index:9999;display:flex;align-items:center;justify-content:center;cursor:zoom-out;';
    var i = document.createElement('img');
    i.src = img.src;
    i.style.cssText = 'max-width:92%;max-height:92%;border-radius:8px;';
    overlay.appendChild(i);
    overlay.addEventListener('click', function () { overlay.remove(); });
    document.body.appendChild(overlay);
  });

  /* ---------- 发帖页自动保存草稿 ---------- */
  var editorForm = document.getElementById('thread-form');
  if (editorForm) {
    var timer = null;
    var draftTip = document.getElementById('draft-tip');
    /* 取当前生效的 content 字段值（简洁/高级模式自动切换 name 与 disabled） */
    function activeContent(form) {
      var val = '';
      (form || document).querySelectorAll('[name=content]').forEach(function (f) {
        if (!f.disabled) { val = f.value || ''; }
      });
      return val;
    }

    function saveDraft() {
      var fd = {
        forum_id: (editorForm.querySelector('[name=forum_id]') || {}).value || 0,
        thread_id: editorForm.dataset.threadId || 0,
        title: (editorForm.querySelector('[name=title]') || {}).value || '',
        content: activeContent(editorForm),
        tags: (editorForm.querySelector('[name=tags]') || {}).value || ''
      };
      if (!fd.title && !fd.content) return;
      request(API + 'draft/save', fd).then(function (res) {
        if (draftTip) {
          draftTip.textContent = res.ok ? cbT('草稿已保存 ') + new Date().toLocaleTimeString() : res.msg;
        }
      });
    }
    editorForm.addEventListener('input', function () {
      clearTimeout(timer);
      timer = setTimeout(saveDraft, 3000);
    });
    // 即使长时间不输入，也每分钟落一次草稿
    setInterval(saveDraft, 60000);
    var draftBtn = document.getElementById('btn-save-draft');
    if (draftBtn) draftBtn.addEventListener('click', function (e) { e.preventDefault(); saveDraft(); });

    /* 提交前校验正文，避免"点了没反应" */
    editorForm.addEventListener('submit', function (e) {
      var raw = activeContent(editorForm);
      var text = String(raw).replace(/<[^>]*>/g, '').replace(/&nbsp;/g, ' ').trim();
      if (!text) {
        e.preventDefault();
        toast(cbT('请先输入正文内容'), 'error');
        var edEl = editorForm.querySelector('[data-editor]');
        var ed = edEl && edEl.__cbEditor;
        var focusEl = ed ? ed.el : editorForm.querySelector('[name=content]');
        if (focusEl) { focusEl.focus(); }
      }
    });
  }

  /* ---------- 回复框快捷插入：引用内容带原文楼层链接 ---------- */
  document.addEventListener('click', function (e) {
    var q = e.target.closest('[data-quote]');
    if (!q) return;
    e.preventDefault();
    var target = document.getElementById('reply-content');
    var card = document.getElementById('reply-card');
    if (!target) return;
    // 引用使用富文本编辑区，便于插入可点击的原文楼层链接
    var adv = document.getElementById('reply-advanced');
    var modeBtn = document.getElementById('btn-reply-mode');
    var wasSimple = !!(adv && adv.classList.contains('hide'));
    if (wasSimple && modeBtn) { modeBtn.click(); }
    var ed = target.__cbEditor || window.CBEditor;
    var simpleBox = document.getElementById('reply_text');
    if (wasSimple && simpleBox && simpleBox.value.trim() && ed) {
      ed.area.innerHTML = escapeHtml(simpleBox.value).replace(/\n/g, '<br>');
      ed.sync();
    }
    var url = q.getAttribute('data-quote-url') || '';
    var text = q.getAttribute('data-quote') || '';
    var inner = url
      ? '<a href="' + escapeHtml(url) + '">' + escapeHtml(text) + '</a>'
      : escapeHtml(text);
    if (ed) {
      if (ed.mode !== 'rich') { ed.setMode('rich'); }
      ed.insertHTML('<blockquote class="cb-quote">' + inner + '</blockquote><p><br></p>');
    } else {
      var box = document.getElementById('reply_text');
      if (box) { box.value = '> ' + text + '\n' + box.value; box.focus(); }
    }
    if (card) card.scrollIntoView({ behavior: 'smooth', block: 'center' });
  });

  /* ---------- 移动端抽屉菜单（Flarum 风格：左侧滑出 + 遮罩） ---------- */
  (function () {
    var burger = document.getElementById('cb-burger');
    var header = document.getElementById('cb-header');
    var mask = document.getElementById('cb-drawer-mask');
    var closeBtn = document.getElementById('cb-drawer-close');
    if (!burger || !header) { return; }

    function setOpen(open) {
      header.classList.toggle('open', open);
      burger.setAttribute('aria-expanded', open ? 'true' : 'false');
      document.body.classList.toggle('cb-drawer-open', open);
    }

    burger.addEventListener('click', function () {
      setOpen(!header.classList.contains('open'));
    });
    if (mask) {
      mask.addEventListener('click', function () { setOpen(false); });
    }
    if (closeBtn) {
      closeBtn.addEventListener('click', function () { setOpen(false); });
    }
    // 点击菜单项后收起（后台链接等新窗口打开的除外）
    header.querySelectorAll('.cb-nav a').forEach(function (a) {
      a.addEventListener('click', function () { setOpen(false); });
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && header.classList.contains('open')) { setOpen(false); }
    });
    // 视口变宽时自动收起，避免桌面端残留抽屉状态
    window.addEventListener('resize', function () {
      if (window.innerWidth > 860 && header.classList.contains('open')) { setOpen(false); }
    });
  })();

  /* ---------- 楼中楼：展开 / 收起更多回复 ---------- */
  document.querySelectorAll('[data-more]').forEach(function (btn) {
    if (!btn.getAttribute('data-label')) {
      btn.setAttribute('data-label', btn.textContent.trim());
    }
  });
  document.addEventListener('click', function (e) {
    var more = e.target.closest('[data-more]');
    if (!more) return;
    var box = more.closest('.cb-subposts');
    if (!box) return;
    var opened = !box.classList.contains('expanded');
    box.classList.toggle('expanded', opened);
    box.querySelectorAll('.is-extra').forEach(function (el) { el.classList.toggle('hide', !opened); });
    more.textContent = opened ? cbT('收起回复') : (more.getAttribute('data-label') || cbT('展开更多回复'));
  });

  /* ---------- 楼中楼回复：设置 reply_to ---------- */
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-reply-to]');
    if (!btn) return;
    e.preventDefault();
    var form = document.getElementById('reply-form');
    if (!form) return;
    var input = form.querySelector('[name=reply_to]');
    if (input) { input.value = btn.getAttribute('data-reply-to'); }
    var tip = document.getElementById('reply-to-tip');
    if (tip) {
      tip.classList.remove('hide');
      // 显示正在回复谁，避免用户不知道回复的是楼层还是评论
      var name = (btn.getAttribute('data-reply-name') || '').trim();
      var who = tip.querySelector('[data-reply-who]');
      if (who) { who.textContent = name; }
      if (name) { tip.classList.add('has-target'); }
    }
    var card = document.getElementById('reply-card');
    if (card) { card.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
    var ed = (document.getElementById('reply-content') || {}).__cbEditor;
    if (ed && ed.mode === 'rich' && ed.area) { ed.area.focus(); return; }
    var ta = document.getElementById('reply_text');
    if (ta) { ta.focus(); }
  });
  var cancelReplyTo = document.getElementById('reply-to-cancel');
  if (cancelReplyTo) {
    cancelReplyTo.addEventListener('click', function () {
      var form = document.getElementById('reply-form');
      if (form) {
        var input = form.querySelector('[name=reply_to]');
        if (input) { input.value = 0; }
      }
      var tip = document.getElementById('reply-to-tip');
      if (tip) {
        tip.classList.add('hide');
        tip.classList.remove('has-target');
        var who = tip.querySelector('[data-reply-who]');
        if (who) { who.textContent = ''; }
      }
    });
  }

  /* ---------- 举报：主题 / 楼层 / 楼中楼 / 用户 统一入口 ----------
   * 按钮只带 data-report-type / data-report-id / data-report-title，
   * 统一填充页面上的 #report-box 并切换表单 action，避免每层楼各写一个表单。
   * 举报原因按类型动态加载（后台「举报审核 → 举报原因设置」可配置）。
   */
  var REPORT_TYPE_LABEL = {
    thread: '主题', post: '回复', user: '用户', say: '说说', circle: '圈子', pm: '私信', group_message: '群消息'
  };
  function fillReportReasons(type) {
    var sel = document.getElementById('report-reason');
    if (!sel) { return; }
    var map = window.CB_REPORT_REASONS || {};
    var list = (map && map[type]) ? map[type] : ((map && map.thread) ? map.thread : ['其他']);
    sel.innerHTML = list.map(function (v) {
      return '<option value="' + String(v).replace(/"/g, '&quot;') + '">' + String(v).replace(/</g, '&lt;') + '</option>';
    }).join('');
  }
  // 实时拉取后台最新的举报原因（不缓存），返回 Promise<map|null>
  function refreshReportReasons(type) {
    var api = window.CB_API_BASE || (SITE + '/');
    return fetch(api + 'api/report-reasons', {
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
    }).then(function (r) { return r.json(); }).then(function (res) {
      if (!res || !res.ok || !res.data || !res.data.reasons) { return null; }
      window.CB_REPORT_REASONS = res.data.reasons;
      return res.data.reasons;
    }).catch(function () { return null; });
  }
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-report]');
    if (!btn) return;
    e.preventDefault();
    var box = document.getElementById('report-box');
    var form = document.getElementById('report-form');
    if (!box || !form) {
      toast(cbT('登录后才能举报'));
      return;
    }
    var type = btn.getAttribute('data-report-type') || 'thread';
    var id = btn.getAttribute('data-report-id') || '0';
    var title = btn.getAttribute('data-report-title') || '';
    var base = (window.CB_SITE_URL || '/');
    if (base.slice(-1) !== '/') { base += '/'; }
    // 按类型选择举报接口：回复 post / 用户 user / 说说 say / 圈子 circle / 主题 thread
    var prefix = type === 'post' ? 'post/' : (type === 'user' ? 'user/' : (type === 'say' ? 'say/' : (type === 'circle' ? 'circle/' : 'thread/')));
    form.setAttribute('action', base + prefix + id + '/report');
    var target = document.getElementById('report-target');
    if (target) {
      var label = REPORT_TYPE_LABEL[type] || '内容';
      target.textContent = label + '：' + title;
    }
    // 先用页面内嵌原因立即展示，随后静默拉取后台最新配置并刷新选项（保留已选值）
    fillReportReasons(type);
    refreshReportReasons(type).then(function (map) {
      if (!map) return;
      var sel = document.getElementById('report-reason');
      if (!sel) return;
      var keep = sel.value;
      var btnType = btn.getAttribute('data-report-type') || 'thread';
      if (btnType !== type) return; // 用户已点了别的举报对象
      fillReportReasons(type);
      if (keep && Array.prototype.some.call(sel.options, function (o) { return o.value === keep; })) {
        sel.value = keep;
      }
    });
    box.classList.remove('hide');
    box.scrollIntoView({ behavior: 'smooth', block: 'center' });
  });
  // 举报框取消按钮：直接收起，无需刷新页面
  var reportCancel = document.getElementById('report-cancel');
  if (reportCancel) {
    reportCancel.addEventListener('click', function () {
      var box = document.getElementById('report-box');
      var form = document.getElementById('report-form');
      if (box) { box.classList.add('hide'); }
      if (form) { form.reset(); }
    });
  }

  /* 举报表单：异步提交，避免整页跳转丢上下文 */
  var reportForm = document.getElementById('report-form');
  if (reportForm) {
    reportForm.addEventListener('submit', function (e) {
      var reason = reportForm.querySelector('[name=reason]');
      if (reason && !reason.value) { e.preventDefault(); toast(cbT('请选择举报原因')); return; }
      e.preventDefault();
      var fd = new FormData(reportForm);
      fetch(reportForm.getAttribute('action'), {
        method: 'POST',
        body: fd,
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      }).then(function (r) { return r.json(); })
        .then(function (res) {
          toast((res && res.msg) || cbT('已提交'));
          if (res && res.ok) {
            var box = document.getElementById('report-box');
            if (box) { box.classList.add('hide'); }
            reportForm.reset();
          }
        })
        .catch(function () { toast(cbT('提交失败，请稍后重试')); });
    });
  }

  /* ---------- 修复历史数据：压缩包等被当成 <img> 插入的附件 ---------- */
  var NON_IMAGE_EXT = /\.(zip|rar|7z|gz|tgz|tar|bz2|xz|pdf|doc|docx|xls|xlsx|ppt|pptx|mp4|mov|avi|mkv|mp3|wav|flac|txt|md|csv|json|xml|apk|epub|psd)(\?|#|$)/i;
  function fixAttachmentImages(root) {
    (root || document).querySelectorAll('.cb-content-html img').forEach(function (img) {
      var src = img.getAttribute('src') || '';
      if (!src || !NON_IMAGE_EXT.test(src)) { return; }
      var link = document.createElement('a');
      link.className = 'cb-attachment';
      link.href = src;
      link.target = '_blank';
      link.setAttribute('rel', 'noopener');
      link.textContent = img.getAttribute('alt') || cbT('下载附件');
      if (img.parentNode) { img.parentNode.replaceChild(link, img); }
    });
  }
  fixAttachmentImages(document);

  /* ---------- 密码显示 / 隐藏 ---------- */
  document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var el = document.getElementById(btn.getAttribute('data-toggle-password'));
      if (!el) { return; }
      el.type = el.type === 'password' ? 'text' : 'password';
      btn.textContent = el.type === 'password' ? '👁' : '🙈';
    });
  });

  /* ---------- 侧边栏：显示/隐藏 + 左右位置（记忆到 localStorage） ---------- */
  (function () {
    var main = document.querySelector('.cb-main');
    var toggle = document.getElementById('btn-sidebar-toggle');
    // 侧边栏被后台关闭时没有切换按钮：保留服务端输出的布局类名，不做任何改动
    if (!main || !toggle) { return; }
    var KEY_HIDDEN = 'cb_sidebar_hidden';
    var KEY_SIDE = 'cb_sidebar_side';
    var defaultSide = main.classList.contains('sidebar-left') ? 'left' : 'right';
    // 服务端通过 data-sidebar-default 告诉前端「默认隐藏 / 默认展开」
    var defaultHidden = main.getAttribute('data-sidebar-default') !== 'visible';

    function isHidden() {
      var stored = localStorage.getItem(KEY_HIDDEN);
      return stored === null ? defaultHidden : stored === '1';
    }

    function apply() {
      var hidden = isHidden();
      var side = localStorage.getItem(KEY_SIDE) || defaultSide;
      main.classList.toggle('sidebar-hidden', hidden);
      main.classList.toggle('sidebar-left', side === 'left');
      toggle.classList.toggle('off', hidden);
    }

    toggle.addEventListener('click', function () {
      localStorage.setItem(KEY_HIDDEN, isHidden() ? '0' : '1');
      apply();
    });
    var sideBtn = document.getElementById('btn-sidebar-side');
    if (sideBtn) {
      sideBtn.addEventListener('click', function () {
        var side = localStorage.getItem(KEY_SIDE) || defaultSide;
        localStorage.setItem(KEY_SIDE, side === 'left' ? 'right' : 'left');
        apply();
      });
    }
    apply();
  })();

  /* ---------- 全选 / 批量 ---------- */
  var checkAll = document.querySelector('[data-check-all]');
  if (checkAll) {
    checkAll.addEventListener('change', function () {
      document.querySelectorAll('input[name="ids[]"]').forEach(function (c) { c.checked = checkAll.checked; });
    });
  }

  /* ---------- 附件上传（拖拽） ---------- */
  document.querySelectorAll('[data-upload-zone]').forEach(function (zone) {
    var input = zone.querySelector('input[type=file]');
    if (!input) return;
    zone.addEventListener('click', function () { input.click(); });
    zone.addEventListener('dragover', function (e) { e.preventDefault(); zone.style.borderColor = 'var(--color-primary)'; });
    zone.addEventListener('dragleave', function () { zone.style.borderColor = ''; });
    zone.addEventListener('drop', function (e) {
      e.preventDefault();
      zone.style.borderColor = '';
      if (e.dataTransfer.files.length) {
        input.files = e.dataTransfer.files;
        input.dispatchEvent(new Event('change'));
      }
    });
  });

  /* ---------- 帖子正文目录面板（Halo 风格：缩进层级 + 滚动高亮） ---------- */
  (function () {
    var card = document.getElementById('cb-toc-card');
    var list = document.getElementById('cb-toc-list');
    if (!card || !list) return;

    // 只从楼主（第一篇）的正文中提取标题
    var firstPost = document.querySelector('.cb-post .cb-content-html');
    if (!firstPost) return;
    var heads = firstPost.querySelectorAll('h1, h2, h3, h4');
    if (!heads.length) return;

    var items = [];
    Array.prototype.forEach.call(heads, function (h, i) {
      if (!h.id) { h.id = 'cb-toc-h-' + i; }
      var text = (h.textContent || '').trim() || (cbT('标题 ') + (i + 1));
      items.push({ id: h.id, text: text, level: parseInt(h.tagName.substring(1), 10) });
    });

    function esc(t) { return t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;'); }

    card.hidden = false;
    list.innerHTML = items.map(function (it) {
      return '<a class="cb-toc__item lv' + it.level + '" href="#' + it.id + '" data-target="' + it.id
        + '" title="' + esc(it.text) + '">' + esc(it.text) + '</a>';
    }).join('');

    function headerH() {
      var h = document.querySelector('.cb-header');
      return h ? h.offsetHeight + 12 : 76;
    }

    list.addEventListener('click', function (e) {
      var a = e.target.closest('.cb-toc__item');
      if (!a) return;
      var target = document.getElementById(a.getAttribute('data-target'));
      if (!target) return;
      e.preventDefault();
      var top = target.getBoundingClientRect().top + window.pageYOffset - headerH();
      window.scrollTo({ top: top, behavior: 'smooth' });
      history.replaceState(null, '', '#' + target.id);
      mark(target.id);
    });

    var toggle = document.getElementById('cb-toc-toggle');
    if (toggle) {
      toggle.addEventListener('click', function () {
        var folded = card.classList.toggle('folded');
        toggle.textContent = folded ? '+' : '\u2212';
      });
    }

    function mark(activeId) {
      list.querySelectorAll('.cb-toc__item').forEach(function (a) {
        a.classList.toggle('on', a.getAttribute('data-target') === activeId);
      });
    }

    // 滚动高亮：rAF 节流，避免每个滚动事件都触发布局计算
    var pending = false;
    function update() {
      if (pending) return;
      pending = true;
      requestAnimationFrame(function () {
        pending = false;
        var active = items.length ? items[0].id : null;
        for (var i = 0; i < items.length; i++) {
          var el = document.getElementById(items[i].id);
          if (!el) continue;
          if (el.getBoundingClientRect().top - headerH() <= 8) { active = items[i].id; } else { break; }
        }
        mark(active);
      });
    }
    window.addEventListener('scroll', update, { passive: true });
    update();
  })();

  /* ---------- 发帖 / 编辑页：从编辑器内容实时提取标题生成目录（富文本 + Markdown） ---------- */
  (function () {
    // 阅读页的目录由上面的逻辑处理
    if (document.querySelector('.cb-post .cb-content-html')) return;
    var card = document.getElementById('cb-toc-card');
    var list = document.getElementById('cb-toc-list');
    if (!card || !list) return;
    if (!document.querySelector('[data-editor]')) return;

    function mdHeads(text) {
      var out = [];
      (text || '').split('\n').forEach(function (line) {
        var m = line.match(/^(#{1,4})\s+(.+?)\s*$/);
        if (m) out.push({ text: m[2], level: m[1].length });
      });
      return out;
    }

    function richHeads() {
      var ed = window.CBEditor;
      if (!ed || !ed.area) return [];
      var out = [];
      ed.area.querySelectorAll('h1, h2, h3, h4').forEach(function (h) {
        var text = (h.textContent || '').trim();
        if (text) out.push({ el: h, text: text, level: parseInt(h.tagName.substring(1), 10) });
      });
      return out;
    }

    function build() {
      var ed = window.CBEditor;
      if (!ed) { card.hidden = true; return; }
      var items = ed.mode === 'markdown'
        ? mdHeads(ed.mdArea ? ed.mdArea.value : '')
        : richHeads();
      if (!items.length) { card.hidden = true; list.innerHTML = ''; return; }
      function esc(t) { return t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;'); }
      card.hidden = false;
      list.innerHTML = items.map(function (it, i) {
        return '<a class="cb-toc__item lv' + it.level + '" href="javascript:void(0)" data-i="' + i
          + '" title="' + esc(it.text) + '">' + esc(it.text) + '</a>';
      }).join('');
    }

    list.addEventListener('click', function (e) {
      var a = e.target.closest('.cb-toc__item');
      if (!a) return;
      var ed = window.CBEditor;
      if (!ed) return;
      if (ed.mode === 'rich' && ed.area) {
        var h = ed.area.querySelectorAll('h1, h2, h3, h4')[parseInt(a.getAttribute('data-i'), 10)];
        if (h) {
          h.scrollIntoView({ behavior: 'smooth', block: 'center' });
          if (h.focus) h.focus({ preventScroll: true });
        }
      } else if (ed.mdArea) {
        // Markdown 模式没有可定位的元素，滚到编辑器即可
        ed.mdArea.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    });

    var timer = null;
    function schedule() {
      if (timer) clearTimeout(timer);
      timer = setTimeout(build, 300);
    }

    // 编辑器可能在 app.js 之后才初始化，轮询等待一次
    var tries = 0;
    (function wait() {
      if (window.CBEditor) { build(); bind(); return; }
      if (tries++ > 40) return; // 最多等 4 秒
      setTimeout(wait, 100);
    })();

    function bind() {
      var ed = window.CBEditor;
      if (!ed) return;
      if (ed.area) ed.area.addEventListener('input', schedule);
      if (ed.mdArea) ed.mdArea.addEventListener('input', schedule);
      // 富文本 ↔ Markdown 切换后重建
      document.addEventListener('click', function (e) {
        if (e.target.closest('.cb-ed-mode')) setTimeout(build, 80);
      });
    }
  })();

  /* ---------- 帖子页「分享」按钮：复制 标题 / 链接 / 出自@站点 ---------- */
  (function () {
    var btn = document.getElementById('cb-share-btn');
    if (!btn) return;
    btn.addEventListener('click', function () {
      var text = (btn.getAttribute('data-title') || '') + '\n'
        + (btn.getAttribute('data-link') || location.href) + '\n'
        + (cbT('出自@') + (btn.getAttribute('data-site') || 'ChatBBS'));
      function done() {
        var old = btn.innerHTML;
        btn.innerHTML = cbT('已复制，去粘贴吧');
        setTimeout(function () { btn.innerHTML = old; }, 1800);
      }
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done, function () { fallback(text, done); });
      } else {
        fallback(text, done);
      }
      function fallback(t, cb) {
        var ta = document.createElement('textarea');
        ta.value = t;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        try { document.execCommand('copy'); cb(); } catch (e) { (window.cbPrompt || window.prompt)(cbT('请手动复制：'), function (v) {}, t); }
        document.body.removeChild(ta);
      }
    });
  })();

})();

  /* ---------- 移动端帖子操作：更多（底部面板） ---------- */
  (function () {
    var bar = document.querySelector('.cb-thread-actions');
    if (!bar) return;
    var more = bar.querySelector('.cb-thread-actions__more');
    var close = bar.querySelector('.cb-thread-actions__close');
    var mask = document.getElementById('cb-actions-mask');
    if (!more) return;

    function setOpen(open) {
      bar.classList.toggle('is-open', open);
      if (mask) mask.classList.toggle('is-open', open);
      document.body.classList.toggle('cb-sheet-open', open);
      more.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    more.addEventListener('click', function () {
      setOpen(!bar.classList.contains('is-open'));
    });
    if (close) close.addEventListener('click', function () { setOpen(false); });
    if (mask) mask.addEventListener('click', function () { setOpen(false); });
    bar.addEventListener('click', function (e) {
      if (e.target.closest('.cb-thread-actions__more') || e.target.closest('.cb-thread-actions__close')) return;
      if (e.target.closest('.cb-btn') || e.target.closest('a')) setOpen(false);
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') setOpen(false);
    });
  })();

/* 岛屿布局：移动端默认收起板块 / 标签菜单组 */
(function () {
  var groups = document.querySelectorAll('.cb-island-nav details[data-island-group]');
  if (!groups.length) return;
  try {
    if (window.matchMedia('(max-width: 860px)').matches) {
      Array.prototype.forEach.call(groups, function (g) { g.open = false; });
    }
  } catch (e) {}
})();

/* 工作台布局：导航侧栏 + 内容 + 默认侧栏，两栏联动 */
(function () {
  var main = document.querySelector('.cb-main--island');
  if (!main) return;
  var MIN = 200, MAX = 360;
  var resizer = document.getElementById('island-resizer');
  var topToggle = document.getElementById('island-nav-toggle');

  function save(key, value) {
    try { localStorage.setItem(key, String(value)); } catch (e) {}
  }
  function read(key) {
    try { return localStorage.getItem(key); } catch (e) { return null; }
  }
  function primaryHidden() { return main.classList.contains('island-primary-hidden'); }
  function asideHidden() { return main.classList.contains('island-aside-hidden'); }

  function setWidth(width) {
    width = Math.max(MIN, Math.min(MAX, Math.round(width)));
    main.style.setProperty('--island-nav-width', width + 'px');
    save('cb_island_width', width);
    if (resizer) resizer.setAttribute('aria-valuenow', String(width));
  }

  function updateButtons() {
    var ph = primaryHidden(), ah = asideHidden();
    var both = ph && ah;
    if (topToggle) {
      topToggle.setAttribute('aria-expanded', both ? 'false' : 'true');
      topToggle.classList.toggle('off', both);
      topToggle.setAttribute('title', both ? cbT('显示侧栏') : cbT('隐藏侧栏'));
    }
    document.querySelectorAll('[data-island-hide]').forEach(function (btn) {
      if (btn === topToggle) return;
      var side = btn.closest('.cb-island-sidebar') ? 'aside' : (btn.closest('.cb-island-nav') ? 'primary' : '');
      if (!side) return;
      var hidden = side === 'aside' ? ah : ph;
      btn.setAttribute('aria-expanded', hidden ? 'false' : 'true');
      btn.setAttribute('title', hidden ? cbT('显示侧栏') : cbT('隐藏侧栏'));
    });
  }

  function apply() {
    main.classList.toggle('island-primary-hidden', primaryHidden());
    main.classList.toggle('island-aside-hidden', asideHidden());
    main.classList.remove('island-nav-hidden');
    updateButtons();
  }

  function togglePrimary() {
    main.classList.toggle('island-primary-hidden');
    save('cb_island_primary_hidden', primaryHidden() ? '1' : '0');
    apply();
  }
  function toggleAside() {
    main.classList.toggle('island-aside-hidden');
    save('cb_island_aside_hidden', asideHidden() ? '1' : '0');
    apply();
  }
  function toggleBoth() {
    var show = primaryHidden() && asideHidden();
    main.classList.toggle('island-primary-hidden', !show);
    main.classList.toggle('island-aside-hidden', !show);
    save('cb_island_primary_hidden', show ? '0' : '1');
    save('cb_island_aside_hidden', show ? '0' : '1');
    apply();
  }
  function toggleSide() {
    var right = main.classList.toggle('island-side-right');
    save('cb_island_side', right ? 'right' : 'left');
  }

  if (topToggle) topToggle.addEventListener('click', toggleBoth);
  document.querySelectorAll('[data-island-hide]').forEach(function (btn) {
    if (btn === topToggle) return;
    var side = btn.closest('.cb-island-sidebar') ? 'aside' : (btn.closest('.cb-island-nav') ? 'primary' : '');
    if (!side) return;
    btn.addEventListener('click', side === 'aside' ? toggleAside : togglePrimary);
  });
  document.querySelectorAll('[data-island-side]').forEach(function (btn) {
    btn.addEventListener('click', toggleSide);
  });

  // 迁移旧版的单一隐藏状态；新状态存在时优先
  var legacy = read('cb_island_hidden');
  var hp = read('cb_island_primary_hidden');
  var ha = read('cb_island_aside_hidden');
  if (hp === null && legacy !== null) hp = legacy;
  if (ha === null && legacy !== null) ha = legacy;
  if (hp !== null) main.classList.toggle('island-primary-hidden', hp === '1');
  if (ha !== null) main.classList.toggle('island-aside-hidden', ha === '1');
  apply();

  if (!resizer) return;
  var drag = null;
  resizer.addEventListener('pointerdown', function (e) {
    if (window.matchMedia('(max-width: 860px)').matches) return;
    if (primaryHidden()) return;
    drag = { x: e.clientX, width: main.querySelector('.cb-island-nav').offsetWidth };
    try { resizer.setPointerCapture(e.pointerId); } catch (err) {}
    document.body.classList.add('island-resizing');
    e.preventDefault();
  });
  resizer.addEventListener('pointermove', function (e) {
    if (!drag) return;
    var dx = e.clientX - drag.x;
    if (main.classList.contains('island-side-right')) dx = -dx;
    setWidth(drag.width + dx);
  });
  function endDrag() {
    if (!drag) return;
    drag = null;
    document.body.classList.remove('island-resizing');
  }
  resizer.addEventListener('pointerup', endDrag);
  resizer.addEventListener('pointercancel', endDrag);
  resizer.addEventListener('dblclick', function () {
    var d = parseInt(main.getAttribute('data-island-default-width') || '240', 10);
    setWidth(isNaN(d) ? 240 : d);
  });
  resizer.addEventListener('keydown', function (e) {
    var w = parseInt(getComputedStyle(main).getPropertyValue('--island-nav-width'), 10) || 240;
    if (e.key === 'ArrowLeft') { e.preventDefault(); setWidth(w - 10); }
    if (e.key === 'ArrowRight') { e.preventDefault(); setWidth(w + 10); }
    if (e.key === 'Home') {
      e.preventDefault();
      var d = parseInt(main.getAttribute('data-island-default-width') || '240', 10);
      setWidth(isNaN(d) ? 240 : d);
    }
  });
})();

/* 工作台第二个侧栏：拖拽宽度 */
(function () {
  var main = document.querySelector('.cb-main--island');
  var resizer = document.getElementById('island-aside-resizer');
  if (!main || !resizer) return;
  var MIN = 200, MAX = 360;
  function save(k, v) { try { localStorage.setItem(k, String(v)); } catch (e) {} }
  function setWidth(width) {
    width = Math.max(MIN, Math.min(MAX, Math.round(width)));
    main.style.setProperty('--island-aside-width', width + 'px');
    save('cb_island_aside_width', width);
    resizer.setAttribute('aria-valuenow', String(width));
  }
  var saved = null;
  try { saved = parseInt(localStorage.getItem('cb_island_aside_width'), 10); } catch (e) {}
  if (saved >= MIN && saved <= MAX) setWidth(saved);
  var drag = null;
  resizer.addEventListener('pointerdown', function (e) {
    if (window.matchMedia('(max-width: 860px)').matches) return;
    if (main.classList.contains('island-aside-hidden')) return;
    drag = { x: e.clientX, width: main.querySelector('.cb-island-sidebar').offsetWidth };
    try { resizer.setPointerCapture(e.pointerId); } catch (err) {}
    document.body.classList.add('island-resizing');
    e.preventDefault();
  });
  resizer.addEventListener('pointermove', function (e) {
    if (!drag) return;
    var dx = e.clientX - drag.x;
    if (!main.classList.contains('island-side-right')) dx = -dx;
    setWidth(drag.width + dx);
  });
  function end() { if (!drag) return; drag = null; document.body.classList.remove('island-resizing'); }
  resizer.addEventListener('pointerup', end);
  resizer.addEventListener('pointercancel', end);
  resizer.addEventListener('dblclick', function () {
    var d = parseInt(main.getAttribute('data-island-aside-default-width') || '280', 10);
    setWidth(isNaN(d) ? 280 : d);
  });
  resizer.addEventListener('keydown', function (e) {
    var w = parseInt(getComputedStyle(main).getPropertyValue('--island-aside-width'), 10) || 280;
    if (e.key === 'ArrowLeft') { e.preventDefault(); setWidth(w - 10); }
    if (e.key === 'ArrowRight') { e.preventDefault(); setWidth(w + 10); }
  });
})();

/* 外观 / 色调菜单 */
(function () {
  var btn = document.getElementById('btn-theme');
  var menu = document.getElementById('menu-theme');
  if (!btn || !menu || !window.CBTheme) return;

  function paint() {
    var mode = window.CBTheme.get();
    var palette = window.CBTheme.getPalette();
    menu.querySelectorAll('[data-theme-mode]').forEach(function (b) {
      b.classList.toggle('on', b.getAttribute('data-theme-mode') === mode);
    });
    menu.querySelectorAll('[data-palette]').forEach(function (b) {
      b.classList.toggle('on', b.getAttribute('data-palette') === palette);
    });
  }
  btn.addEventListener('click', function (e) {
    e.stopPropagation();
    menu.classList.toggle('show');
    paint();
  });
  menu.addEventListener('click', function (e) {
    e.stopPropagation();
    var modeBtn = e.target.closest('[data-theme-mode]');
    if (modeBtn) {
      window.CBTheme.apply(modeBtn.getAttribute('data-theme-mode'));
      paint();
      return;
    }
    var paletteBtn = e.target.closest('[data-palette]');
    if (paletteBtn) {
      window.CBTheme.applyPalette(paletteBtn.getAttribute('data-palette'));
      paint();
    }
  });
  document.addEventListener('click', function (e) {
    if (!menu.contains(e.target) && !btn.contains(e.target)) menu.classList.remove('show');
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') menu.classList.remove('show');
  });
  paint();
})();

/* 岛屿布局：文章目录 */
(function () {
  var btn = document.getElementById('island-toc-toggle');
  var panel = document.getElementById('island-toc');
  var list = document.getElementById('island-toc-list');
  if (!btn || !panel || !list) return;
  var inner = document.querySelector('.cb-island-nav__inner');

  function collect() {
    list.innerHTML = '';
    var editor = document.querySelector('.cb-editor__area');
    var md = document.querySelector('.cb-editor__md');
    var view = document.querySelector('.cb-thread-detail .cb-content-html') || document.querySelector('.cb-content-html');
    var nodes = [];
    if (editor && !editor.classList.contains('hide')) {
      nodes = Array.prototype.slice.call(editor.querySelectorAll('h1,h2,h3,h4,h5,h6'));
    }
    if (nodes.length) {
      nodes.forEach(function (h, i) {
        var id = h.id || ('toc-' + i + '-' + Date.now());
        h.id = id;
        var a = document.createElement('a');
        a.href = '#' + id;
        a.textContent = (h.textContent || '').trim();
        a.className = 'lv' + h.tagName.slice(1);
        a.addEventListener('click', function (e) {
          e.preventDefault();
          h.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
        list.appendChild(a);
      });
    } else if (md && !md.classList.contains('hide') && md.value) {
      md.value.split('\n').forEach(function (line, i) {
        var m = line.match(/^(#{1,6})\s+(.+)$/);
        if (!m) return;
        var a = document.createElement('a');
        a.href = 'javascript:void(0)';
        a.textContent = m[2].trim();
        a.className = 'lv' + m[1].length;
        a.addEventListener('click', function () {
          var pos = md.value.split('\n').slice(0, i).join('\n').length;
          md.focus();
          md.setSelectionRange(pos, pos + line.length);
        });
        list.appendChild(a);
      });
    } else if (view) {
      nodes = Array.prototype.slice.call(view.querySelectorAll('h1,h2,h3,h4,h5,h6'));
      nodes.forEach(function (h, i) {
        var id = h.id || ('toc-' + i + '-' + Date.now());
        h.id = id;
        var a = document.createElement('a');
        a.href = '#' + id;
        a.textContent = (h.textContent || '').trim();
        a.className = 'lv' + h.tagName.slice(1);
        a.addEventListener('click', function (e) {
          e.preventDefault();
          h.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
        list.appendChild(a);
      });
    }
    if (!list.children.length) {
      list.innerHTML = '<div class="cb-island-toc__empty">' + cbT('暂无标题') + '</div>';
    }
  }

  btn.addEventListener('click', function () {
    var open = panel.classList.contains('hide');
    if (open) collect();
    panel.classList.toggle('hide', !open);
    if (inner) inner.classList.toggle('hide', open);
    btn.classList.toggle('on', open);
  });
})();

/* 帖子列表「更多」菜单与管理员快捷操作 */
(function () {
  document.addEventListener('click', function (e) {
    var more = e.target.closest('[data-thread-more]');
    if (more) {
      e.stopPropagation();
      var wrap = more.closest('.cb-thread__more');
      document.querySelectorAll('.cb-thread__more.is-open').forEach(function (x) {
        if (x !== wrap) x.classList.remove('is-open');
      });
      wrap.classList.toggle('is-open');
      return;
    }
    if (!e.target.closest('.cb-thread-menu')) {
      document.querySelectorAll('.cb-thread__more.is-open').forEach(function (x) { x.classList.remove('is-open'); });
    }
  });

  var quickModal = document.createElement('div');
  quickModal.className = 'cb-quick-dialog';
  quickModal.hidden = true;
  quickModal.innerHTML = '<div class="cb-quick-dialog__mask" data-quick-close></div>'
    + '<div class="cb-quick-dialog__box" role="dialog" aria-modal="true">'
    + '<div class="cb-quick-dialog__head"><b data-quick-title>快捷操作</b><button type="button" data-quick-close aria-label="关闭">×</button></div>'
    + '<div class="cb-quick-dialog__body">'
    + '<div data-quick-pane="move"><label class="cb-quick-dialog__label">目标板块</label><select class="cb-select" data-quick-forum></select></div>'
    + '<div data-quick-pane="tags" class="hide"><label class="cb-quick-dialog__label">标签</label><input class="cb-input" data-quick-tags placeholder="用逗号分隔，留空清除"><div class="cb-quick-dialog__tip">会保留当前选中的标签，也可以直接修改；输入不存在的标签会自动创建。</div></div>'
    + '</div>'
    + '<div class="cb-quick-dialog__foot"><button type="button" class="cb-btn" data-quick-close>取消</button><button type="button" class="cb-btn primary" data-quick-ok>保存</button></div>'
    + '</div>';
  document.body.appendChild(quickModal);
  var quickState = { id: 0, action: '' };
  function closeQuick() {
    quickModal.hidden = true;
    document.body.style.overflow = '';
    quickState = { id: 0, action: '' };
  }
  function openQuick(id, action) {
    document.querySelectorAll('.cb-thread__more.is-open').forEach(function (x) { x.classList.remove('is-open'); });
    quickState = { id: id, action: action };
    quickModal.hidden = false;
    document.body.style.overflow = 'hidden';
    quickModal.querySelector('[data-quick-title]').textContent = action === 'move' ? '移动板块' : '编辑标签';
    quickModal.querySelectorAll('[data-quick-pane]').forEach(function (pane) {
      pane.classList.toggle('hide', pane.getAttribute('data-quick-pane') !== action);
    });
    var select = quickModal.querySelector('[data-quick-forum]');
    var tags = quickModal.querySelector('[data-quick-tags]');
    select.innerHTML = '<option value="">加载中…</option>';
    tags.value = '';
    fetch((window.CB_API_BASE || '') + 'thread/' + encodeURIComponent(id) + '/quick-options', {
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (r) { return r.json(); }).then(function (res) {
      if (res.ok === false) { (window.cbAlert || window.alert)(res.msg || '加载失败'); closeQuick(); return; }
      select.innerHTML = '';
      (res.forums || []).forEach(function (f) {
        var opt = document.createElement('option');
        opt.value = f.id;
        opt.textContent = f.label;
        select.appendChild(opt);
      });
      select.value = String(res.forum_id || '');
      tags.value = res.tags_text || '';
    }).catch(function () { (window.cbAlert || window.alert)('网络异常'); closeQuick(); });
  }
  function submitQuick(data) {
    fetch((window.CB_API_BASE || '') + 'thread/' + encodeURIComponent(quickState.id) + '/quick', {
      method: 'POST', body: data,
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (r) { return r.json(); }).then(function (res) {
      if (!res.ok) { (window.cbAlert || window.alert)(res.msg || '操作失败'); return; }
      location.reload();
    }).catch(function () { (window.cbAlert || window.alert)('网络异常'); });
  }
  quickModal.querySelectorAll('[data-quick-close]').forEach(function (b) { b.addEventListener('click', closeQuick); });
  quickModal.querySelector('[data-quick-ok]').addEventListener('click', function () {
    var data = new FormData();
    data.append('action', quickState.action);
    data.append('_csrf', window.CB_CSRF || '');
    if (quickState.action === 'move') {
      data.append('forum_id', quickModal.querySelector('[data-quick-forum]').value);
    } else {
      data.append('tags', quickModal.querySelector('[data-quick-tags]').value);
    }
    submitQuick(data);
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !quickModal.hidden) closeQuick();
  });

  function postQuick(action, id, extra) {
    quickState = { id: id, action: action };
    var data = new FormData();
    data.append('action', action);
    data.append('_csrf', window.CB_CSRF || '');
    if (extra) {
      for (var k in extra) {
        if (Object.prototype.hasOwnProperty.call(extra, k)) data.append(k, extra[k]);
      }
    }
    submitQuick(data);
  }
  // 事件委托：实时刷新插入的新帖也能使用「更多」里的快捷操作
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-thread-quick]');
    if (!btn) return;
    var id = btn.getAttribute('data-id');
    var action = btn.getAttribute('data-thread-quick');
    if (action === 'move' || action === 'tags') {
      openQuick(id, action);
      return;
    }
    if (action === 'color') {
      var color = btn.closest('.cb-thread-menu').querySelector('[data-thread-color]');
      postQuick('color', id, { title_color: color ? color.value : '' });
      return;
    }
    if (action === 'hide') {
      var hideMsg = '确定隐藏该主题？隐藏后前台不再显示，但不会删除。';
      if (window.cbConfirm) {
        window.cbConfirm(hideMsg, function () { postQuick('hide', id); });
      } else if (window.confirm(hideMsg)) {
        postQuick('hide', id);
      }
      return;
    }
    postQuick(action, id);
  });
})();

/* 全局通知横幅：手动关闭 / 定时自动关闭 */
(function () {
  document.querySelectorAll('[data-notice-banner]').forEach(function (banner) {
    var close = banner.querySelector('[data-notice-close]');
    var timer = null;
    function dismiss() {
      if (banner.classList.contains('is-closing')) return;
      banner.classList.add('is-closing');
      if (timer) clearTimeout(timer);
      setTimeout(function () { banner.remove(); }, 360);
    }
    if (close) close.addEventListener('click', dismiss);
    var sec = parseInt(banner.getAttribute('data-auto-close') || '0', 10);
    if (sec > 0) timer = setTimeout(dismiss, sec * 1000);
  });
})();

/* 移动端抽屉内发帖 / 回复按钮：回复锚点点击后自动收起抽屉 */
(function () {
  document.querySelectorAll('.cb-drawer__island .cb-island-publish').forEach(function (a) {
    a.addEventListener('click', function () {
      var header = document.getElementById('cb-header');
      if (header) header.classList.remove('open');
      document.body.classList.remove('cb-drawer-open');
      var burger = document.getElementById('cb-burger');
      if (burger) burger.setAttribute('aria-expanded', 'false');
    });
  });
})();

/* 排行榜筛选下拉 */
(function () {
  document.querySelectorAll('[data-tab-rank]').forEach(function (wrap) {
    var btn = wrap.querySelector('.cb-tab');
    if (!btn) return;
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var open = !wrap.classList.contains('is-open');
      document.querySelectorAll('[data-tab-rank].is-open').forEach(function (x) { if (x !== wrap) x.classList.remove('is-open'); });
      wrap.classList.toggle('is-open', open);
    });
  });
  document.addEventListener('click', function (e) {
    if (!e.target.closest('[data-tab-rank]')) {
      document.querySelectorAll('[data-tab-rank].is-open').forEach(function (x) { x.classList.remove('is-open'); });
    }
  });
})();

/* 工作台顶栏搜索：放大镜点击展开 / 失焦收起 */
(function () {
  document.querySelectorAll('[data-header-search]').forEach(function (box) {
    var toggle = box.querySelector('.cb-header-search__toggle');
    var input = box.querySelector('input[name="q"]');
    var header = box.closest('.cb-header__inner');
    if (!toggle || !input) return;
    var closeTimer = null;
    function clearClose() { if (closeTimer) { clearTimeout(closeTimer); closeTimer = null; } }
    function close() {
      clearClose();
      if (!box.classList.contains('is-open') || box.classList.contains('is-closing')) return;
      box.classList.add('is-closing');
      toggle.setAttribute('aria-expanded', 'false');
      setTimeout(function () { box.classList.remove('is-open', 'is-closing'); if (header) header.classList.remove('is-searching'); }, 180);
    }
    function scheduleClose() {
      clearClose();
      if (box.classList.contains('is-open')) closeTimer = setTimeout(close, 260);
    }
    toggle.addEventListener('click', function (e) {
      e.stopPropagation();
      var open = !box.classList.contains('is-open');
      box.classList.remove('is-closing');
      box.classList.toggle('is-open', open);
      if (header) header.classList.toggle('is-searching', open);
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (open) setTimeout(function () { input.focus(); }, 40); else close();
    });
    var form = box.querySelector('form');
    if (form) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        var q = input.value.trim();
        if (!q) { return; }
        var action = form.getAttribute('action') || location.href;
        var sep = action.indexOf('?') >= 0 ? '&' : '?';
        location.href = action + sep + 'q=' + encodeURIComponent(q);
      });
    }
    input.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && form) {
        e.preventDefault();
        form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
      }
    });
    box.addEventListener('mouseenter', clearClose);
    box.addEventListener('mouseleave', scheduleClose);
    if (header) {
      header.addEventListener('mouseenter', clearClose);
      header.addEventListener('mouseleave', scheduleClose);
    }
    document.addEventListener('click', function (e) {
      if (!box.contains(e.target)) close();
    });
    input.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { close(); input.blur(); }
    });
  });
})();

/* 通用面板折叠（单栏底部统计 / 友链） */
(function () {
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-toggle-panel]');
    if (!btn) return;
    var id = btn.getAttribute('data-toggle-panel');
    var body = document.getElementById(id);
    if (!body) return;
    var hidden = body.style.display === 'none';
    body.style.display = hidden ? '' : 'none';
    btn.classList.toggle('is-collapsed', !hidden);
    btn.setAttribute('aria-expanded', hidden ? 'true' : 'false');
  });
})();

/* 顶栏二级菜单：从顶栏底部整条滑下 */
(function () {
  function closeAll(except) {
    document.querySelectorAll('.cb-nav-sub.open').forEach(function (panel) {
      if (panel !== except) panel.classList.remove('open');
    });
    document.querySelectorAll('.cb-nav-item.open').forEach(function (item) {
      item.classList.remove('open');
    });
  }
  document.addEventListener('click', function (e) {
    var toggle = e.target.closest('[data-nav-sub-toggle]');
    if (toggle) {
      e.preventDefault();
      var id = toggle.getAttribute('data-nav-sub-toggle');
      var panel = id ? document.getElementById(id) : null;
      if (!panel) return;
      var willOpen = !panel.classList.contains('open');
      closeAll(panel);
      panel.classList.toggle('open', willOpen);
      var item = toggle.closest('.cb-nav-item');
      if (item) item.classList.toggle('open', willOpen);
      return;
    }
    if (!e.target.closest('.cb-nav-sub')) closeAll(null);
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeAll(null);
  });
})();

/* ---------- 密码框显示 / 隐藏（眼睛按钮） ----------
   自动包裹页面上的 password 输入框，点击眼睛切换明文；支持登录/注册/改密/重置。 */
(function () {
  function label() { return (window.cbT && cbT('显示密码')) || '显示密码'; }
  function wrap(input) {
    if (!input || input.dataset.pwToggle === '1') return;
    // 已在带开关的结构里则跳过
    if (input.parentElement && input.parentElement.classList.contains('cb-pw-wrap')) return;
    input.dataset.pwToggle = '1';
    var box = document.createElement('div');
    box.className = 'cb-pw-wrap';
    input.parentNode.insertBefore(box, input);
    box.appendChild(input);
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'cb-pw-eye';
    btn.setAttribute('aria-label', label());
    btn.title = label();
    btn.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>';
    btn.addEventListener('click', function () {
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.classList.toggle('is-on', show);
      btn.setAttribute('aria-label', (window.cbT && cbT(show ? '隐藏密码' : '显示密码')) || (show ? '隐藏密码' : '显示密码'));
      btn.title = btn.getAttribute('aria-label');
      input.focus();
    });
    box.appendChild(btn);
  }
  function init() {
    document.querySelectorAll('input[type="password"]').forEach(wrap);
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();

/* ---------- 正文表情：悬停显示中文名（用正文同一张图），全站通用 ----------
 * 帖子 / 博客 / 说说等正文里的表情是 <img class="cb-emoji-inline">，
 * 原生 title tooltip 会把 data-emoji-char 的系统 emoji 用系统字体渲染，和正文的 SVG 图不一样。
 * 这里给出与聊天页一致的深色圆角提示：中文名 + 正文同款图片，并在显示时临时移除 title，
 * 避免系统 tooltip 弹出造成“两个提示 / 表情不一致”。聊天页已自带完整 tip，检测存在则跳过。
 */
(function () {
  'use strict';
  if (document.querySelector('.cb-emoji-tip')) { return; } // 聊天页已有自己的实现
  if (!document.querySelector('.cb-emoji-inline')) { return; } // 本页没有表情，省事

  var tip = document.createElement('div');
  tip.className = 'cb-emoji-tip';
  tip.hidden = true;
  document.body.appendChild(tip);

  var active = null; // 当前正在提示的表情图

  function restoreTitle(el) {
    if (el && el.getAttribute) {
      var bak = el.getAttribute('data-cb-emoji-title');
      if (bak !== null) {
        el.setAttribute('title', bak);
        el.removeAttribute('data-cb-emoji-title');
      }
    }
  }

  function show(el) {
    if (active && active !== el) { restoreTitle(active); }
    active = el;
    var name = el.getAttribute('data-emoji-name') || '';
    var ch = el.getAttribute('data-emoji-char') || el.getAttribute('alt') || '';
    var src = el.getAttribute('src') || '';
    if (!name && !ch) { return; }

    // 临时收起原生 title，避免系统字体表情 tooltip 与本提示重叠、显示不一致
    var t = el.getAttribute('title');
    if (t !== null) {
      el.setAttribute('data-cb-emoji-title', t);
      el.removeAttribute('title');
    }

    tip.textContent = '';
    if (name) {
      var nm = document.createElement('span');
      nm.className = 'cb-emoji-tip__name';
      nm.textContent = name;
      tip.appendChild(nm);
    }
    // 用正文里的同一张图，保证提示里的表情与正文完全一致
    if (src) {
      var img = document.createElement('img');
      img.className = 'cb-emoji-tip__char';
      img.src = src;
      img.alt = ch;
      img.draggable = false;
      tip.appendChild(img);
    } else if (ch) {
      var cc = document.createElement('span');
      cc.className = 'cb-emoji-tip__char';
      cc.textContent = ch;
      tip.appendChild(cc);
    }
    tip.hidden = false;
    var r = el.getBoundingClientRect();
    var tw = tip.offsetWidth;
    var th = tip.offsetHeight;
    var left = Math.min(Math.max(6, r.left + r.width / 2 - tw / 2), window.innerWidth - tw - 6);
    var top = r.top - th - 8;
    if (top < 6) { top = r.bottom + 8; }
    tip.style.left = Math.round(left) + 'px';
    tip.style.top = Math.round(top) + 'px';
  }

  function hide() {
    tip.hidden = true;
    if (active) { restoreTitle(active); active = null; }
  }

  function pick(e) {
    var el = e.target && e.target.closest ? e.target.closest('.cb-emoji-inline') : null;
    // 编辑区内的表情用于定位光标，不弹提示
    if (el && el.closest('.cb-editor__area')) { return null; }
    return el;
  }

  document.addEventListener('mouseover', function (e) {
    var el = pick(e);
    if (el) { show(el); }
  });
  document.addEventListener('mouseout', function (e) {
    var el = pick(e);
    if (el && el === active) { hide(); }
  });
  document.addEventListener('pointerdown', function (e) {
    if (!e.target.closest || !e.target.closest('.cb-emoji-inline')) { hide(); }
  }, true);
})();

/* ---------- 闪存提示（.cb-flash）：停留数秒后自动淡出 ----------
 * 表单提交后跳转回来的 success/error 横幅不该一直占在页面上。
 * 成功停留 3 秒、错误停留 5 秒（错误需要更长阅读时间）；鼠标悬停时暂停计时。
 */
(function () {
  var boxes = document.querySelectorAll('.cb-flash');
  if (!boxes.length) { return; }
  boxes.forEach(function (box) {
    var delay = box.classList.contains('success') ? 3000 : 5000;
    var timer = null;
    function schedule() {
      clearTimeout(timer);
      timer = setTimeout(function () {
        box.classList.add('is-fading');
        setTimeout(function () { if (box.parentNode) { box.parentNode.removeChild(box); } }, 350);
      }, delay);
    }
    box.addEventListener('mouseenter', function () { clearTimeout(timer); });
    box.addEventListener('mouseleave', schedule);
    schedule();
  });
})();

/* 顶栏高度同步：导航菜单多行换行后，把真实高度写入 --header-height，
   避免吸顶侧栏 / 目录 / 二级菜单仍按单行高度定位而被顶栏盖住 */
(function () {
  var header = document.getElementById('cb-header');
  if (!header) { return; }
  var raf = 0;
  function sync() {
    raf = 0;
    var desktop = window.innerWidth > 860;
    // 先移除内联变量再量，避免 min-height 跟随上次结果导致顶栏只长不缩
    document.documentElement.style.removeProperty('--header-height');
    if (!desktop) { return; }
    // 用 clientHeight（不含 1px 底边框），与 .cb-header__inner 的高度一致，
    // 否则把含边框的总高写回 min-height 会每帧多出 1px，顶栏会被撑到整屏
    var h = Math.round(header.clientHeight);
    if (h > 0) {
      document.documentElement.style.setProperty('--header-height', h + 'px');
    }
  }
  function schedule() {
    if (raf) { return; }
    raf = window.requestAnimationFrame ? window.requestAnimationFrame(sync) : setTimeout(sync, 16);
  }
  sync();
  window.addEventListener('resize', schedule);
  if (window.ResizeObserver) {
    try { new ResizeObserver(schedule).observe(header); } catch (e) {}
  }
  window.addEventListener('load', schedule);
})();

/* ---------- GET 表单在 query 路由模式下的兼容修复 ----------
 * 未开启伪静态时 url() 输出 /?r=controller/action；浏览器提交 GET 表单会丢弃 action 里的查询串，
 * 导致只提交表单字段（丢失 r）被当成首页。这里把 r 补成隐藏字段随表单提交。
 */
(function () {
  function patch() {
    var forms = document.querySelectorAll('form');
    for (var i = 0; i < forms.length; i++) {
      var f = forms[i];
      var method = (f.getAttribute('method') || 'get').toLowerCase();
      if (method !== 'get') { continue; }
      var action = f.getAttribute('action') || '';
      var m = action.match(/[?&]r=([^&#]+)/);
      if (!m) { continue; }
      if (f.querySelector('input[name="r"]')) { continue; }
      var h = document.createElement('input');
      h.type = 'hidden';
      h.name = 'r';
      try { h.value = decodeURIComponent(m[1].replace(/\+/g, ' ')); } catch (e) { h.value = m[1]; }
      f.appendChild(h);
    }
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', patch);
  } else {
    patch();
  }
})();
