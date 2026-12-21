<?php
/**
 * 后台在线客服：会话列表 + 聊天窗口（客服会话可回复，买卖会话只读监督）
 * 变量：$conversations, $active, $payloads, $last_id, $type, $list_sig, $poll_ms, $service_unread, $error
 */
use App\Core\View;
use App\Models\ShopOrder;

$active = $active ?? null;
$payloads = $payloads ?? [];
$type = (string)($type ?? '');
$error = (string)($error ?? '');
$isService = $active && (string)$active['type'] === 'service';
$lastId = (int)($last_id ?? 0);
?>
<div class="adm-im" id="adm-im"
     data-active="<?= $active ? (int)$active['id'] : 0 ?>"
     data-last-id="<?= $lastId ?>"
     data-poll="<?= (int)($poll_ms ?? 3000) ?>"
     data-list-sig="<?= h((string)($list_sig ?? '')) ?>"
     data-url-poll="<?= h(admin_url('shop-im/poll')) ?>"
     data-url-send="<?= h(admin_url('shop-im/send')) ?>"
     data-url-upload="<?= h(url('api/upload')) ?>"
     data-csrf="<?= h(csrf_token()) ?>">

  <aside class="adm-im__side">
    <div class="adm-im__tabs">
      <a class="<?= $type === 'service' ? 'on' : '' ?>" href="<?= h(admin_url('shop-im?type=service')) ?>">客服会话</a>
      <a class="<?= $type === 'item' ? 'on' : '' ?>" href="<?= h(admin_url('shop-im?type=item')) ?>">买卖会话</a>
      <a class="<?= $type === '' ? 'on' : '' ?>" href="<?= h(admin_url('shop-im')) ?>">全部</a>
    </div>
    <div class="adm-im__side-head">
      <input type="search" class="adm-input adm-im__search" id="adm-im-search" placeholder="搜索买家 / 内容 / 订单号" autocomplete="off">
      <?php if ($type === 'service' && (int)($service_unread ?? 0) > 0): ?>
        <div class="adm-im__pending">待回复 <b><?= (int)$service_unread ?></b> 条</div>
      <?php endif; ?>
    </div>
    <div class="adm-im__list" id="adm-im-list">
      <?= View::renderFile(CB_ROOT . '/admin/templates/_shop_im_list.php', [
          'conversations' => $conversations ?? [],
          'active_id' => $active ? (int)$active['id'] : 0,
          'type' => $type,
      ]) ?>
    </div>
  </aside>

  <section class="adm-im__main">
    <?php if ($error !== ''): ?>
      <div class="adm-alert error" style="margin:16px"><?= h($error) ?></div>
    <?php endif; ?>

    <?php if (!$active): ?>
      <div class="adm-empty adm-im__blank">
        <p>选择左侧会话查看聊天记录</p>
        <p class="adm-form-tip">「客服会话」为用户在商城前台联系平台客服发起的对话，可直接回复；「买卖会话」为买家与卖家的沟通，仅供查看留证。</p>
      </div>
    <?php else: ?>
      <header class="adm-im__head">
        <img class="adm-im__head-avatar" src="<?= h((string)$active['avatar']) ?>" alt="">
        <div class="adm-im__head-main">
          <div class="adm-im__head-title">
            <b><?= h((string)$active['buyer_name']) ?></b>
            <span class="adm-tag <?= $isService ? 'blue' : 'gray' ?>"><?= $isService ? '客服会话' : '买卖会话' ?></span>
            <?php if ($isService && (int)$active['target_unread'] > 0): ?>
              <span class="adm-tag orange">待回复 <?= (int)$active['target_unread'] ?></span>
            <?php endif; ?>
          </div>
          <div class="adm-im__head-links">
            <a href="<?= h(url('user/' . (int)$active['user_id'])) ?>" target="_blank" rel="noopener">买家主页</a>
            <?php if (!$isService): ?>
              <a href="<?= h(url('user/' . (int)$active['target_id'])) ?>" target="_blank" rel="noopener">卖家：<?= h((string)$active['seller_name']) ?></a>
            <?php endif; ?>
            <?php if ((int)$active['shop_id'] > 0): ?>
              <a href="<?= h(url('shop/store/' . (int)$active['shop_id'])) ?>" target="_blank" rel="noopener">店铺：<?= h((string)($active['shop_name'] ?: ('#' . (int)$active['shop_id']))) ?></a>
            <?php endif; ?>
            <?php if ((int)$active['item_id'] > 0): ?>
              <a href="<?= h(admin_url('shops/edit/' . (int)$active['item_id'])) ?>">商品：<?= h(str_cut((string)($active['item_title'] ?: ('#' . (int)$active['item_id'])), 24)) ?></a>
            <?php endif; ?>
            <?php if ((int)$active['order_id'] > 0): ?>
              <a href="<?= h(admin_url('shop-orders/view/' . (int)$active['order_id'])) ?>">订单：<?= h((string)($active['order_no'] ?: ('#' . (int)$active['order_id']))) ?><?php if (isset(ShopOrder::STATUS[$active['order_status']])): ?>（<?= h(ShopOrder::STATUS[$active['order_status']]) ?>）<?php endif; ?></a>
            <?php endif; ?>
            <span class="adm-im__head-time">会话 #<?= (int)$active['id'] ?></span>
          </div>
        </div>
      </header>

      <?php if (!$isService): ?>
        <div class="adm-alert info" style="margin:10px 14px 0">该会话为买卖双方沟通，平台客服仅可查看不能直接发言；如需介入请前往「投诉与介入」处理。</div>
      <?php else: ?>
        <div class="adm-im__tip">回复会以「平台客服」身份发出，并同步站内通知与前台未读提醒给买家。</div>
      <?php endif; ?>

      <div class="adm-im__msgs" id="adm-im-msgs" data-last="<?= $lastId ?>">
        <?php foreach ($payloads as $p): ?>
          <?php if (!empty($p['is_system'])): ?>
            <div class="adm-im__sys" data-id="<?= (int)$p['id'] ?>"><span><?= $p['html'] ?></span></div>
          <?php else: ?>
            <div class="adm-im__msg<?= !empty($p['mine']) ? ' mine' : '' ?>" data-id="<?= (int)$p['id'] ?>">
              <img class="adm-im__msg-avatar" src="<?= h((string)$p['avatar']) ?>" alt="">
              <div class="adm-im__bubble-wrap">
                <?php if (empty($p['mine'])): ?>
                  <div class="adm-im__msg-name">
                    <?php if ((string)$p['tag'] !== ''): ?><span class="adm-im__role<?= ($p['role'] ?? '') === 'admin' ? ' is-admin' : '' ?>"><?= h((string)$p['tag']) ?></span><?php endif; ?>
                    <?= h((string)$p['name']) ?>
                  </div>
                <?php endif; ?>
                <div class="adm-im__bubble"><?= $p['html'] ?></div>
                <div class="adm-im__msg-time"><?= h((string)$p['time']) ?></div>
              </div>
            </div>
          <?php endif; ?>
        <?php endforeach; ?>
        <?php if (!$payloads): ?><div class="adm-empty adm-im__empty-msg">暂无消息</div><?php endif; ?>
      </div>

      <?php if ($isService): ?>
        <form class="adm-im__composer" id="adm-im-form" method="post" action="<?= h(admin_url('shop-im/send')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="conversation_id" value="<?= (int)$active['id'] ?>">
          <input type="hidden" name="type" value="<?= h($type) ?>">
          <div class="adm-im__composer-row">
            <div class="adm-im__composer-tools">
              <button class="adm-btn sm" type="button" data-adm-im-emoji title="表情">表情</button>
              <button class="adm-btn sm" type="button" data-adm-im-image title="发送图片">图片</button>
              <input type="file" accept="image/*" class="adm-im__file" hidden>
            </div>
            <div class="adm-textarea adm-im__input adm-im__editor" id="adm-im-input" contenteditable="true" role="textbox"
                 aria-multiline="true" data-placeholder="输入回复内容，Enter 发送，Shift + Enter 换行"
                 data-maxlength="1000" spellcheck="false"></div>
            <button class="adm-btn primary" type="submit" id="adm-im-send">发送回复</button>
          </div>
          <div class="adm-im__emoji-panel" hidden><?= emoji_picker_html('把鼠标移到表情上查看名称') ?></div>
        </form>
      <?php endif; ?>
    <?php endif; ?>
  </section>
</div>

<script>
(function () {
  'use strict';
  var root = document.getElementById('adm-im');
  if (!root) return;
  var activeId = parseInt(root.getAttribute('data-active'), 10) || 0;
  var pollMs = parseInt(root.getAttribute('data-poll'), 10) || 3000;
  var pollUrl = root.getAttribute('data-url-poll') || '';
  var sendUrl = root.getAttribute('data-url-send') || '';
  var uploadUrl = root.getAttribute('data-url-upload') || '';
  var csrf = root.getAttribute('data-csrf') || window.CB_ADMIN_CSRF || '';
  var savedType = <?= json_encode($type, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var box = document.getElementById('adm-im-msgs');
  var list = document.getElementById('adm-im-list');
  var search = document.getElementById('adm-im-search');
  var form = document.getElementById('adm-im-form');
  var input = document.getElementById('adm-im-input');
  var sendBtn = document.getElementById('adm-im-send');
  var lastId = parseInt((box && box.getAttribute('data-last')) || root.getAttribute('data-last-id'), 10) || 0;
  var listSig = root.getAttribute('data-list-sig') || '';
  var sending = false, polling = false;

  function nearBottom() { return box ? (box.scrollTop + box.clientHeight >= box.scrollHeight - 90) : true; }
  function toBottom() { if (box) { box.scrollTop = box.scrollHeight; } }
  function applyFilter() {
    if (!list || !search) return;
    var q = (search.value || '').trim().toLowerCase();
    list.querySelectorAll('.adm-im-item').forEach(function (el) {
      var name = (el.getAttribute('data-im-name') || '').toLowerCase();
      el.style.display = (!q || name.indexOf(q) >= 0) ? '' : 'none';
    });
  }
  if (search) search.addEventListener('input', applyFilter);

  function buildMsg(m) {
    if (m.is_system) {
      var sys = document.createElement('div');
      sys.className = 'adm-im__sys';
      if (m.id) sys.setAttribute('data-id', m.id);
      var sp = document.createElement('span');
      sp.innerHTML = m.html || '';
      sys.appendChild(sp);
      return sys;
    }
    var wrap = document.createElement('div');
    wrap.className = 'adm-im__msg' + (m.mine ? ' mine' : '');
    if (m.id) wrap.setAttribute('data-id', m.id);
    var img = document.createElement('img');
    img.className = 'adm-im__msg-avatar';
    img.src = m.avatar || '';
    img.alt = '';
    wrap.appendChild(img);
    var bw = document.createElement('div');
    bw.className = 'adm-im__bubble-wrap';
    if (!m.mine) {
      var nm = document.createElement('div');
      nm.className = 'adm-im__msg-name';
      if (m.tag) {
        var tg = document.createElement('span');
        tg.className = 'adm-im__role' + (m.role === 'admin' ? ' is-admin' : '');
        tg.textContent = m.tag;
        nm.appendChild(tg);
        nm.appendChild(document.createTextNode(' '));
      }
      nm.appendChild(document.createTextNode(m.name || ''));
      bw.appendChild(nm);
    }
    var b = document.createElement('div');
    b.className = 'adm-im__bubble';
    b.innerHTML = m.html || '';
    bw.appendChild(b);
    var tm = document.createElement('div');
    tm.className = 'adm-im__msg-time';
    tm.textContent = m.time || '';
    bw.appendChild(tm);
    wrap.appendChild(bw);
    return wrap;
  }

  function appendMsg(m, forceScroll) {
    if (!box || !m) return;
    var mid = parseInt(m.id, 10) || 0;
    if (mid && box.querySelector('[data-id="' + mid + '"]')) return;
    var stick = forceScroll || nearBottom();
    var empty = box.querySelector('.adm-im__empty-msg');
    if (empty) empty.remove();
    box.appendChild(buildMsg(m));
    if (mid > lastId) lastId = mid;
    if (stick) toBottom();
  }

  function applyList(html, sig) {
    if (!list || !html || !sig || sig === listSig) return;
    list.innerHTML = html;
    listSig = sig;
    applyFilter();
  }

  /* ================= 富文本输入区：表情统一显示为 static/emoji 图片 ================= */
  var emojiPanel = form ? form.querySelector('.adm-im__emoji-panel') : null;
  var EMOJI_MAP = {};
  var EMOJI_LIST = [];
  var EMOJI_MAX = 1;
  (function initEmoji() {
    if (!emojiPanel) return;
    emojiPanel.querySelectorAll('[data-emoji]').forEach(function (b) {
      var ch = b.getAttribute('data-emoji') || '';
      var im = b.querySelector('img');
      var src = im ? (im.getAttribute('src') || '') : '';
      if (!ch || !src || EMOJI_MAP[ch]) return;
      var item = { ch: ch, src: src, name: b.getAttribute('data-emoji-name') || '' };
      EMOJI_MAP[ch] = item;
      EMOJI_LIST.push(item);
      if (ch.length > EMOJI_MAX) { EMOJI_MAX = ch.length; }
    });
    EMOJI_LIST.sort(function (a, b) { return b.ch.length - a.ch.length; });
  })();

  function isEditor(node) { return !!(input && node && (node === input || input.contains(node))); }
  function nodeText(node) {
    if (node.nodeType === 3) { return node.nodeValue || ''; }
    if (node.nodeName === 'IMG') { return node.getAttribute('data-emoji-char') || ''; }
    if (node.nodeName === 'BR') { return '\n'; }
    var out = '';
    if (node.childNodes) {
      for (var i = 0; i < node.childNodes.length; i++) { out += nodeText(node.childNodes[i]); }
    }
    return out;
  }
  function getText() { return input ? nodeText(input).replace(/\u00a0/g, ' ') : ''; }
  function findEmojiAt(text, pos) {
    for (var l = Math.min(EMOJI_MAX, text.length - pos); l >= 1; l--) {
      var sub = text.substr(pos, l);
      if (EMOJI_MAP[sub]) { return EMOJI_MAP[sub]; }
    }
    return null;
  }
  function emojiImgNode(item) {
    var img = document.createElement('img');
    img.className = 'cb-emoji-inline';
    img.src = item.src;
    img.alt = item.ch;
    img.setAttribute('data-emoji-char', item.ch);
    img.setAttribute('data-emoji-name', item.name || '');
    img.title = (item.name ? item.name + ' ' : '') + item.ch;
    img.setAttribute('draggable', 'false');
    return img;
  }
  function absOffset(container, offset) {
    var pre = document.createRange();
    pre.selectNodeContents(input);
    try { pre.setEnd(container, offset); } catch (x) { return getText().length; }
    return nodeText(pre.cloneContents()).replace(/\u00a0/g, ' ').length;
  }
  function selectionOffsets() {
    var len = getText().length;
    var sel = window.getSelection();
    if (!sel || !sel.rangeCount) { return [len, len]; }
    var r = sel.getRangeAt(0);
    if (!isEditor(r.startContainer) || !isEditor(r.endContainer)) { return [len, len]; }
    var s = Math.min(len, absOffset(r.startContainer, r.startOffset));
    var e = Math.min(len, absOffset(r.endContainer, r.endOffset));
    if (e < s) { e = s; }
    return [s, e];
  }
  function setCaret(offset) {
    if (!input) return;
    var range = document.createRange();
    var remain = Math.max(0, offset || 0);
    var done = false;
    function walk(node) {
      if (done) { return; }
      var kids = node.childNodes;
      for (var i = 0; i < kids.length && !done; i++) {
        var c = kids[i];
        if (c.nodeType === 3) {
          var len = c.nodeValue.length;
          if (remain <= len) { range.setStart(c, remain); range.collapse(true); done = true; return; }
          remain -= len;
        } else if (c.nodeName === 'IMG') {
          var gl = (c.getAttribute('data-emoji-char') || '').length || 1;
          if (remain <= gl) {
            if (remain === 0) { range.setStartBefore(c); } else { range.setStartAfter(c); }
            range.collapse(true); done = true; return;
          }
          remain -= gl;
        } else if (c.nodeName === 'BR') {
          if (remain <= 1) {
            if (remain === 0) { range.setStartBefore(c); } else { range.setStartAfter(c); }
            range.collapse(true); done = true; return;
          }
          remain -= 1;
        } else if (c.nodeType === 1) {
          walk(c);
        }
      }
    }
    walk(input);
    if (!done) { range.selectNodeContents(input); range.collapse(false); }
    var sel = window.getSelection();
    if (sel) { sel.removeAllRanges(); sel.addRange(range); }
  }
  function renderText(text, caret) {
    if (!input) return;
    text = String(text == null ? '' : text);
    var frag = document.createDocumentFragment();
    var buf = '';
    function flush() { if (buf) { frag.appendChild(document.createTextNode(buf)); buf = ''; } }
    for (var i = 0; i < text.length;) {
      var item = findEmojiAt(text, i);
      if (item) { flush(); frag.appendChild(emojiImgNode(item)); i += item.ch.length; continue; }
      var ch = text.charAt(i);
      if (ch === '\n') { flush(); frag.appendChild(document.createElement('br')); }
      else { buf += ch; }
      i++;
    }
    flush();
    input.innerHTML = '';
    input.appendChild(frag);
    input.focus();
    setCaret(caret == null ? text.length : caret);
  }
  function decorate() {
    if (!input) return;
    var text = getText();
    if (text === '') {
      if (input.innerHTML !== '') { input.innerHTML = ''; }
      return;
    }
    var hasEmoji = false;
    for (var i = 0; i < text.length; i++) {
      if (findEmojiAt(text, i)) { hasEmoji = true; break; }
    }
    if (!hasEmoji) { return; }
    var offs = selectionOffsets();
    renderText(text, offs[0]);
  }
  function insertTextAtCaret(text) {
    if (!input) return;
    var offs = selectionOffsets();
    var cur = getText();
    var next = cur.slice(0, offs[0]) + text + cur.slice(offs[1]);
    var maxLen = parseInt(input.getAttribute('data-maxlength'), 10) || 1000;
    if (next.length > maxLen) {
      next = next.slice(0, maxLen);
      offs[0] = Math.min(offs[0], maxLen);
    }
    renderText(next, Math.min(next.length, offs[0] + text.length));
  }

  if (input) {
    var composing = false;
    input.addEventListener('compositionstart', function () { composing = true; });
    input.addEventListener('compositionend', function () { composing = false; decorate(); });
    input.addEventListener('input', function () { if (!composing) { decorate(); } });
    input.addEventListener('beforeinput', function (e) {
      if (e.inputType === 'insertParagraph' || e.inputType === 'insertLineBreak') { e.preventDefault(); }
    });
    input.addEventListener('paste', function (e) {
      var cd = e.clipboardData || window.clipboardData;
      if (!cd) return;
      e.preventDefault();
      var text = (cd.getData('text/plain') || '').replace(/\r\n?/g, '\n');
      if (text) { insertTextAtCaret(text); }
    });
    input.addEventListener('drop', function (e) { e.preventDefault(); });
    input.addEventListener('keydown', function (e) {
      if (e.isComposing || e.keyCode === 229) return;
      if (e.key === 'Enter') {
        e.preventDefault();
        if (e.shiftKey) { insertTextAtCaret('\n'); return; }
        if (emojiPanel) { emojiPanel.hidden = true; }
        submitMessage();
      } else if (e.key === 'Escape' && emojiPanel) {
        emojiPanel.hidden = true;
      }
    });
  }

  function submitMessage() {
    if (!form || !input || sending) return;
    var maxLen = parseInt(input.getAttribute('data-maxlength'), 10) || 1000;
    var content = getText().trim();
    if (content.length > maxLen) { content = content.slice(0, maxLen); }
    if (content === '') return;
    sending = true;
    if (sendBtn) sendBtn.disabled = true;
    var fd = new FormData();
    fd.append('_csrf', csrf);
    fd.append('conversation_id', String(activeId));
    fd.append('type', savedType);
    fd.append('content', content);
    fetch(sendUrl, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        sending = false;
        if (sendBtn) sendBtn.disabled = false;
        if (!res || !res.ok) { alert((res && res.msg) || '发送失败'); return; }
        input.innerHTML = '';
        input.focus();
        var d = res.data || {};
        if (d.message) appendMsg(d.message, true);
        applyList(d.list_html, d.list_sig);
      })
      .catch(function () { sending = false; if (sendBtn) sendBtn.disabled = false; alert('网络异常，请重试'); });
  }

  if (form && input) {
    form.addEventListener('submit', function (e) { e.preventDefault(); submitMessage(); });
  }

  /* 表情面板 */
  var emojiBtn = form ? form.querySelector('[data-adm-im-emoji]') : null;
  if (emojiBtn && emojiPanel) {
    emojiBtn.addEventListener('click', function (e) {
      e.preventDefault();
      emojiPanel.hidden = !emojiPanel.hidden;
      if (!emojiPanel.hidden && input) { input.focus(); }
    });
    var emojiLabel = emojiPanel.querySelector('[data-emoji-label]');
    var emojiTip = emojiLabel ? emojiLabel.textContent : '';
    emojiPanel.addEventListener('mouseover', function (e) {
      var b = e.target.closest('[data-emoji]');
      if (emojiLabel && b) emojiLabel.textContent = b.getAttribute('data-emoji-name') || b.title || '';
    });
    emojiPanel.addEventListener('mouseleave', function () { if (emojiLabel) emojiLabel.textContent = emojiTip; });
    emojiPanel.addEventListener('mousedown', function (e) {
      if (e.target.closest('[data-emoji]')) { e.preventDefault(); }
    });
    emojiPanel.addEventListener('click', function (e) {
      var b = e.target.closest('[data-emoji]');
      if (!b) return;
      e.preventDefault();
      var ch = b.getAttribute('data-emoji') || '';
      if (!ch || !input) return;
      insertTextAtCaret(ch);
    });
    document.addEventListener('click', function (e) { if (form && !form.contains(e.target)) emojiPanel.hidden = true; });
  }

  var imgBtn = form ? form.querySelector('[data-adm-im-image]') : null;
  var imgFile = form ? form.querySelector('.adm-im__file') : null;
  if (imgBtn && imgFile && input) {
    imgBtn.addEventListener('click', function (e) { e.preventDefault(); imgFile.click(); });
    imgFile.addEventListener('change', function () {
      var f = imgFile.files && imgFile.files[0];
      if (!f) return;
      if (f.type.indexOf('image/') !== 0) { alert('请选择图片文件'); imgFile.value = ''; return; }
      var fd = new FormData();
      fd.append('file', f);
      fd.append('_csrf', csrf);
      fd.append('space', 'shared');
      imgBtn.disabled = true;
      fetch(uploadUrl, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          imgBtn.disabled = false;
          imgFile.value = '';
          if (!res || !res.ok || !res.data || !res.data.url) { alert((res && res.msg) || '上传失败'); return; }
          var cur = getText().replace(/\s+$/, '');
          renderText((cur !== '' ? cur + '\n' : '') + '![图片](' + res.data.url + ')');
          submitMessage();
        })
        .catch(function () { imgBtn.disabled = false; imgFile.value = ''; alert('上传失败'); });
    });
  }

  function poll() {
    if (!activeId || polling || document.hidden) return;
    polling = true;
    var qs = '?conversation_id=' + activeId + '&after=' + lastId + '&type=' + encodeURIComponent(savedType);
    fetch(pollUrl + qs, { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        polling = false;
        if (!res || !res.ok) return;
        var d = res.data || {};
        (d.messages || []).forEach(function (m) { appendMsg(m, false); });
        applyList(d.list_html, d.list_sig);
      })
      .catch(function () { polling = false; });
  }
  if (activeId) {
    setInterval(poll, pollMs);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); });
  }
  applyFilter();
  toBottom();
})();
</script>
