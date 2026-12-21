/* ChatBBS 准实时刷新：短轮询 + 增量 DOM 更新（不整页刷新，不打断输入） */
(function () {
  'use strict';

  var CFG = window.CB_LIVE || { enable: true, interval: 3000 };
  if (!CFG.enable) { return; }

  var API = window.CB_API_BASE || (window.CB_SITE_URL || '/');
  var interval = Math.max(2000, parseInt(CFG.interval, 10) || 3000);
  var inFlight = false;
  var pendingTick = false;

  function apiUrl() {
    var sep = API.indexOf('?') >= 0 ? '&' : '?';
    return API + 'api/live' + sep;
  }

  function fetchLive(params, done) {
    if (inFlight) { pendingTick = true; return; }
    inFlight = true;
    var qs = [];
    for (var k in params) {
      if (Object.prototype.hasOwnProperty.call(params, k)) {
        qs.push(encodeURIComponent(k) + '=' + encodeURIComponent(params[k]));
      }
    }
    fetch(apiUrl() + qs.join('&'), {
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (r) { return r.json(); })
      .then(function (res) {
        inFlight = false;
        if (res && res.ok) {
          if (params.notif_force) { notif.force = false; }
          done(res.data || {});
        }
        if (pendingTick) { pendingTick = false; setTimeout(tick, 50); }
      })
      .catch(function () {
        inFlight = false;
        if (pendingTick) { pendingTick = false; setTimeout(tick, 50); }
      });
  }

  /**
   * 独立请求：不参与轮询的 inFlight 节流（用于下拉展开时的补充拉取，
   * 避免正好撞上轮询在飞时被丢弃，导致下拉一直显示旧内容）
   */
  function fetchDirect(params, done) {
    var qs = [];
    for (var k in params) {
      if (Object.prototype.hasOwnProperty.call(params, k)) {
        qs.push(encodeURIComponent(k) + '=' + encodeURIComponent(params[k]));
      }
    }
    fetch(apiUrl() + qs.join('&'), {
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (r) { return r.json(); })
      .then(function (res) { if (res && res.ok) { done(res.data || {}); } })
      .catch(function () {});
  }

  /* ---------- 用户是否正在输入：输入时不替换正在编辑的区域 ---------- */
  function userTyping() {
    var a = document.activeElement;
    if (!a) { return false; }
    var t = (a.tagName || '').toLowerCase();
    if (t === 'input' || t === 'textarea' || a.isContentEditable) { return true; }
    return false;
  }

  /* ---------- 通用：更新未读角标（首屏为 0 时 DOM 里没有角标节点，需动态补上） ---------- */
  function setBadge(btnId, count) {
    var btn = document.getElementById(btnId);
    if (!btn) { return; }
    var b = btn.querySelector('.cb-badge');
    count = parseInt(count, 10) || 0;
    if (count > 0) {
      if (!b) {
        b = document.createElement('span');
        b.className = 'cb-badge';
        btn.appendChild(b);
      }
      b.textContent = count;
      b.style.display = '';
    } else if (b) {
      b.style.display = 'none';
    }
  }

  var prevShopIm = -1;
  function applyCounters(c) {
    if (!c) { return; }
    setBadge('btn-notifications', c.notifications || 0);
    setBadge('btn-messages', c.messages || 0);
    var shopIm = parseInt(c.shop_im, 10) || 0;
    setBadge('btn-shop-im', shopIm);
    // 商城 IM 新消息提醒：未读增加且不在消息页时轻提示一次
    if (prevShopIm >= 0 && shopIm > prevShopIm && !/\/shop\/messages/.test(location.pathname)) {
      if (window.CB && CB.toast) { CB.toast('你有新的商城消息'); }
    }
    prevShopIm = shopIm;
  }

  /* ---------- 通知：顶栏下拉 + 通知中心 ---------- */
  var notifRoot = document.querySelector('[data-live-notifications]');
  var bellMenu = document.getElementById('menu-notifications');
  var notifPage = parseInt(urlParam('page') || '1', 10) || 1;

  var notif = {
    target: '',
    sig: '',
    filter: 'all',
    maxId: 0,
    force: false,
    menuHtml: ''
  };
  if (notifRoot && notifPage === 1) {
    notif.target = 'page';
    notif.sig = notifRoot.getAttribute('data-sig') || '';
    notif.filter = notifRoot.getAttribute('data-filter') || 'all';
    notif.maxId = maxNotifId(notifRoot);
  } else if (bellMenu) {
    notif.target = 'menu';
  }

  function maxNotifId(root) {
    var max = 0;
    if (!root) { return max; }
    root.querySelectorAll('[data-notif-id]').forEach(function (el) {
      var v = parseInt(el.getAttribute('data-notif-id'), 10) || 0;
      if (v > max) { max = v; }
    });
    return max;
  }

  function collectNotifParams() {
    if (!notif.target) { return {}; }
    var p = {
      notif_target: notif.target,
      notif_sig: notif.sig,
      notif_max: notif.maxId
    };
    if (notif.target === 'page') { p.notif_filter = notif.filter; }
    if (notif.force) { p.notif_force = 1; }
    return p;
  }

  function withNotif(params) {
    var np = collectNotifParams();
    for (var k in np) {
      if (Object.prototype.hasOwnProperty.call(np, k)) { params[k] = np[k]; }
    }
    return params;
  }

  function highlightNew(root, prevMax) {
    if (!root || !(prevMax > 0)) { return; }
    var added = [];
    root.querySelectorAll('[data-notif-id]').forEach(function (el) {
      var id = parseInt(el.getAttribute('data-notif-id'), 10) || 0;
      if (id > prevMax) {
        el.classList.add('cb-live-new');
        added.push(el);
      }
    });
    if (added.length) {
      setTimeout(function () {
        added.forEach(function (el) { el.classList.remove('cb-live-new'); });
      }, 2600);
    }
  }

  function paintMenu(html, prevMax, highlight) {
    if (!bellMenu) { return; }
    var list = bellMenu.querySelector('.list');
    if (!list) { return; }
    list.innerHTML = html || '';
    if (highlight) { highlightNew(list, prevMax); }
  }

  function applyNotifications(n) {
    if (!n || notif.target === '') { return; }
    if (!n.changed) { return; }

    if (notif.target === 'menu') {
      var prevMenuMax = notif.maxId;
      notif.menuHtml = n.html || '';
      notif.sig = n.sig || '';
      if (typeof n.max_id === 'number' && n.max_id > notif.maxId) { notif.maxId = n.max_id; }
      // 下拉正打开时立刻重绘；未打开只缓存，展开时秒开
      if (bellMenu && bellMenu.classList.contains('show')) {
        paintMenu(notif.menuHtml, prevMenuMax, true);
      }
      return;
    }

    // 通知中心：用户正在操作其中按钮时先不替换，下一轮再更新（签名不推进 → 服务端下轮仍会判为有变化）
    if (!notifRoot || notifRoot.contains(document.activeElement)) { return; }
    var prevMax = notif.maxId;
    notif.sig = n.sig || '';
    if (typeof n.max_id === 'number' && n.max_id > notif.maxId) { notif.maxId = n.max_id; }
    notifRoot.innerHTML = n.html || '';
    highlightNew(notifRoot, prevMax);
    if (prevMax > 0 && n.new_count > 0) {
      showNewTip(document.body, n.new_count, false, '有 {n} 条新通知，点击查看');
    }
    // 通知中心页的轮询目标是列表；下拉这时是另一个数据集，展开中且有新通知时同步刷新
    if (bellMenu && bellMenu.classList.contains('show') && n.new_count > 0 && window.CBLiveLoadNotifications) {
      window.CBLiveLoadNotifications();
    }
  }

  // 供 app.js 在下拉展开时调用：先画缓存，再强制拉一次最新
  // 通知中心页的 notif.target 是 page（轮询的是列表片段），下拉仍需单独拉一次未读菜单
  if (bellMenu) {
    window.CBLiveLoadNotifications = function () {
      if (notif.target === 'menu') {
        if (notif.menuHtml) { paintMenu(notif.menuHtml, 0, false); }
        notif.force = true;
        tickNotif();
        return;
      }
      // 页面目标是通知中心：用一次 menu 目标的独立请求填充下拉
      var p = { scope: 'counters', notif_target: 'menu', notif_sig: '', notif_max: menuMaxId() };
      fetchDirect(p, function (d) {
        applyCounters(d.counters);
        var n = d.notifications;
        if (n && n.changed) {
          notif.menuHtml = n.html || '';
          paintMenu(notif.menuHtml, 0, false);
        }
      });
    };
  }

  function menuMaxId() {
    if (!bellMenu) { return 0; }
    var list = bellMenu.querySelector('.list');
    return maxNotifId(list);
  }

  function tickNotif() {
    fetchLive(withNotif({ scope: 'counters' }), function (d) {
      applyCounters(d.counters);
      applyNotifications(d.notifications);
    });
  }

  /* ---------- 列表页 ---------- */
  function collectListState(root) {
    var ids = [], counts = [];
    root.querySelectorAll('[data-thread-id]').forEach(function (el) {
      var id = el.getAttribute('data-thread-id');
      if (!id) { return; }
      ids.push(id);
      var r = el.querySelector('[data-count-replies]');
      var v = el.querySelector('[data-count-views]');
      // views 在简洁模式下不展示，用空串表示"未知，不比较"
      counts.push(id + '=' + (r ? r.textContent.trim() : '0') + ',' + (v ? v.textContent.trim() : ''));
    });
    return { ids: ids.join(','), counts: counts.join(';') };
  }

  function urlParam(name) {
    var m = new RegExp('(?:\\?|&)' + name + '=([^&#]*)').exec(location.search);
    return m ? decodeURIComponent(m[1]) : '';
  }

  // 板块 id：兼容 /forum/5 与 ?r=forum/5 两种 URL
  function forumId() {
    var m = /(?:^|\/)forum\/(\d+)/.exec(location.pathname);
    if (!m) { m = /(?:^|[?&])r=forum\/(\d+)/.exec(location.search); }
    return m ? m[1] : '0';
  }

  function doList(root) {
    var st = collectListState(root);
    if (!st.ids) { return; }
    var params = withNotif({
      scope: 'list',
      ids: st.ids,
      counts: st.counts,
      tab: urlParam('tab'),
      order: urlParam('order'),
      sort: urlParam('sort'),
      page: urlParam('page') || '1',
      forum_id: forumId(),
      per_page: root.getAttribute('data-per-page') || ''
    });
    fetchLive(params, function (data) {
      applyCounters(data.counters);
      applyNotifications(data.notifications);
      if (!data.changed) { return; }

      // 已列出帖子的计数更新（原地改数字，不重建 DOM）
      var changes = data.count_changes || {};
      root.querySelectorAll('[data-thread-id]').forEach(function (el) {
        var id = el.getAttribute('data-thread-id');
        var c = changes[id];
        if (!c) { return; }
        var r = el.querySelector('[data-count-replies]');
        var v = el.querySelector('[data-count-views]');
        if (r && typeof c.replies !== 'undefined') { r.textContent = c.replies; }
        if (v && typeof c.views !== 'undefined') { v.textContent = c.views; }
        el.classList.add('cb-live-updated');
        setTimeout(function () { el.classList.remove('cb-live-updated'); }, 1500);
      });

      // 新帖：插入到列表顶部，带提示（输入时不插，下一轮再插）
      if (data.new_html && !userTyping()) {
        var tmp = document.createElement('div');
        tmp.innerHTML = data.new_html;
        var first = tmp.firstElementChild;
        if (first) {
          // 兼容 partial 可能带外层包裹：逐个摘出子节点（必须 removeChild，否则死循环）
          var nodes = [];
          if (first.classList && first.classList.contains('cb-thread-list')) {
            while (first.firstChild) { nodes.push(first.removeChild(first.firstChild)); }
          } else {
            nodes.push(first);
          }
          // 接口按列表顺序返回（最新在前）；依次插到最前面需倒序处理，才能保持原顺序
          var listNodes = nodes.filter(function (n) { return n.nodeType === 1; });
          var emptyBox = root.querySelector('.cb-empty');
          if (emptyBox) { emptyBox.remove(); }
          for (var i = listNodes.length - 1; i >= 0; i--) {
            listNodes[i].classList.add('cb-live-new');
            root.insertBefore(listNodes[i], root.firstChild);
          }
          showNewTip(root, (data.new_ids || []).length);
        }
      }
    });
  }

  /* ---------- 详情页 ---------- */
  function collectThreadState(root) {
    var known = [];
    // 知乎式楼中楼：主楼只有首楼，但所有楼中楼回复 id 都要上报，
    // 否则服务端 maxPostId 会停留在首楼，导致把已有回复当成新回复重复插入。
    root.querySelectorAll('.cb-post[data-post-id], .cb-subpost[data-post-id]').forEach(function (el) {
      var id = el.getAttribute('data-post-id');
      var btn = el.querySelector('[data-like][data-type="post"] .count');
      var likes = btn ? btn.textContent.trim() : '0';
      var subBox = el.querySelector('.cb-subposts[data-count]');
      var sub = subBox ? subBox.getAttribute('data-count') : '0';
      if (id && id !== '0') { known.push(id + ':' + likes + ':' + sub); }
    });
    return known.join(',');
  }

  function doThread(root) {
    var threadId = root.getAttribute('data-thread-id');
    if (!threadId) { return; }
    var params = withNotif({
      scope: 'thread',
      thread_id: threadId,
      known: collectThreadState(root)
    });
    fetchLive(params, function (data) {
      applyCounters(data.counters);
      applyNotifications(data.notifications);

      // 主题统计数字（标题区 meta + 底部操作栏）
      var s = data.stats || {};
      setText('[data-live-stat="replies"]', s.replies);
      setText('[data-live-stat="likes"]', s.likes);
      setText('[data-live-stat="views"]', s.views);
      setText('[data-live-stat="recommends"]', s.recommends);
      // 底部点赞按钮的计数
      if (typeof s.likes === 'number') {
        document.querySelectorAll('.cb-thread-actions__like .count').forEach(function (n) { n.textContent = s.likes; });
      }

      if (!data.changed) { return; }

      // 楼栋点赞数变化
      var changes = data.like_changes || {};
      Object.keys(changes).forEach(function (id) {
        var el = root.querySelector('.cb-post[data-post-id="' + id + '"] [data-like][data-type="post"] .count');
        if (el) { el.textContent = changes[id]; }
      });

      // 被删除的楼层
      (data.removed_ids || []).forEach(function (id) {
        var el = root.querySelector('.cb-post[data-post-id="' + id + '"]');
        if (el) { el.remove(); }
      });

      // 楼中楼新增：给对应楼层打亮提示（内容需展开时手动刷新，避免重建 DOM 打断交互）
      var subs = data.sub_counts || {};
      var subChanged = 0;
      Object.keys(subs).forEach(function (id) {
        var box = root.querySelector('.cb-post[data-post-id="' + id + '"] .cb-subposts');
        if (box) {
          box.setAttribute('data-count', subs[id]);
          box.classList.add('cb-live-updated');
          setTimeout(function () { box.classList.remove('cb-live-updated'); }, 2000);
          subChanged++;
        }
      });

      // 新回复（知乎式树形楼中楼）：顶层插到首楼评论流；嵌套回复插到父回复的 children 里
      if (data.new_posts && data.new_posts.length && !userTyping()) {
        var added = 0;
        data.new_posts.forEach(function (post) {
          if (root.querySelector('#post-' + post.id)) { return; }
          var tmp = document.createElement('div');
          tmp.innerHTML = post.html;
          var node = tmp.firstElementChild;
          if (!node) { return; }
          node.classList.add('cb-live-new');
          var mount = post.mount || 0;
          var box;
          if (post.nested) {
            // 嵌套回复：挂到父回复节点自身的 .cb-subpost__children
            var parent = root.querySelector('.cb-subpost[data-post-id="' + mount + '"]');
            if (!parent) { return; }
            box = parent.querySelector(':scope > .cb-subpost__children');
            if (!box) {
              box = document.createElement('div');
              box.className = 'cb-subpost__children';
              parent.appendChild(box);
            }
            box.appendChild(node);
          } else {
            // 顶层回复：挂到首楼的 .cb-subposts 评论流
            var host = root.querySelector('.cb-post[data-post-id="' + mount + '"]');
            box = host ? host.querySelector('.cb-subposts') : null;
            if (!box) {
              var main = host ? host.querySelector('.cb-post__main') : root.querySelector('.cb-post__main');
              if (!main) { return; }
              box = document.createElement('div');
              box.className = 'cb-subposts';
              box.setAttribute('data-count', '0');
              main.appendChild(box);
            }
            var more = box.querySelector('.cb-subposts__more');
            if (more) { box.insertBefore(node, more); } else { box.appendChild(node); }
            box.setAttribute('data-count', String((parseInt(box.getAttribute('data-count'), 10) || 0) + 1));
          }
          added++;
        });
        if (added) { showNewTip(root, added, true); }
      } else if (subChanged) {
        showNewTip(root, subChanged, true);
      }
    });
  }

  function setText(sel, val) {
    if (typeof val === 'undefined' || val === null) { return; }
    document.querySelectorAll(sel).forEach(function (n) { n.textContent = val; });
  }

  /* ---------- 新内容提示条 ---------- */
  function showNewTip(root, count, isReply, tpl) {
    var tip = document.getElementById('cb-live-tip');
    if (!tip) {
      tip = document.createElement('button');
      tip.type = 'button';
      tip.id = 'cb-live-tip';
      tip.className = 'cb-live-tip';
      tip.addEventListener('click', function () {
        window.scrollTo({ top: 0, behavior: 'smooth' });
        tip.style.display = 'none';
      });
      document.body.appendChild(tip);
    }
    var raw = tpl || '有 {n} 条新内容，点击查看';
    tip.textContent = (window.cbT ? cbT(raw) : raw).replace('{n}', count);
    tip.style.display = '';
    clearTimeout(showNewTip._t);
    showNewTip._t = setTimeout(function () { tip.style.display = 'none'; }, 6000);
  }

  /* ---------- 调度 ---------- */
  function tick() {
    if (document.hidden) { return; }
    var threadRoot = document.querySelector('[data-live-thread]');
    var listRoot = document.querySelector('[data-live-list]');
    if (threadRoot) { doThread(threadRoot); }
    else if (listRoot) { doList(listRoot); }
    else {
      fetchLive(withNotif({ scope: 'counters' }), function (d) {
        applyCounters(d.counters);
        applyNotifications(d.notifications);
      });
    }
  }

  // 首屏立即可见时跑一次，随后按间隔轮询
  setTimeout(tick, 800);
  setInterval(tick, interval);
  document.addEventListener('visibilitychange', function () {
    if (!document.hidden) { tick(); }
  });
})();
