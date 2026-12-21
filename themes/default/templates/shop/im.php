<?php
/**
 * 商城消息页：左侧会话列表 + 右侧聊天窗口（买卖双方 IM / 平台客服）
 * 变量：$conversations, $active, $payloads, $list_sig, $poll_ms, $cart_count
 */
use App\Core\Auth;
use App\Models\ShopIm;

$conversations = $conversations ?? [];
$active = $active ?? null;
$payloads = $payloads ?? [];
$pollMs = (int)($poll_ms ?? 3000);
$listSig = (string)($list_sig ?? '');
$uid = (int)(Auth::id() ?? 0);
$activeId = $active ? (int)$active['id'] : 0;
$lastId = 0;
foreach ($payloads as $p) {
    $lastId = max($lastId, (int)($p['id'] ?? 0));
}
$isService = $active && !empty($active['is_service']);
$online = $active && !empty($active['service_online']);
?>
<?= \App\Core\View::partial('shop/_nav', ['active' => 'im', 'cart_count' => $cart_count ?? 0, 'can_post' => false]) ?>

<div class="cb-card cb-im-card">
  <div class="cb-card__header cb-card__header--tabs">
    <span style="font-weight:600"><?= L('消息') ?></span>
    <span class="cb-chat__seg">
      <a class="cb-chat__tab on" href="<?= h(url('shop/messages')) ?>"><?= L('我的会话') ?></a>
    </span>
    <span class="spacer"></span>
    <form method="post" action="<?= h(url('shop/im/start')) ?>" style="margin:0">
      <?= csrf_field() ?>
      <input type="hidden" name="type" value="service">
      <button class="cb-btn sm primary" type="submit"><?= cb_icon('comment') ?> <?= L('在线客服') ?></button>
    </form>
  </div>
  <div class="cb-card__body" style="padding:0">
    <div class="cb-im" id="cb-im"
         data-uid="<?= $uid ?>"
         data-active="<?= $activeId ?>"
         data-last-id="<?= $lastId ?>"
         data-poll="<?= $pollMs ?>"
         data-list-sig="<?= h($listSig) ?>"
         data-url-poll="<?= h(url('shop/im/poll')) ?>"
         data-url-send="<?= h(url('shop/im/send')) ?>"
         data-url-upload="<?= h(url('api/upload')) ?>"
         data-csrf="<?= h(csrf_token()) ?>">

      <aside class="cb-im__side">
        <div class="cb-im__side-head">
          <input class="cb-im__search" type="search" id="cb-im-search" placeholder="<?= L('搜索会话') ?>" autocomplete="off">
        </div>
        <div class="cb-im__list" id="cb-im-list">
          <?= \App\Core\View::partial('shop/_im_list', ['conversations' => $conversations, 'active_id' => $activeId]) ?>
        </div>
      </aside>

      <section class="cb-im__main">
        <?php if (!$active): ?>
          <div class="cb-empty cb-im__blank">
            <div class="icon"><?= cb_icon('comment') ?></div>
            <p><?= L('选择一个会话开始聊天') ?></p>
            <div class="text-xs text-muted" style="max-width:420px;line-height:1.8">
              <?= L('买卖沟通请从商品详情、店铺主页或订单页点击「联系卖家 / 联系买家」发起；需要平台帮助（退款纠纷、商家欺诈、失联等）可直接联系在线客服。') ?>
            </div>
            <div style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap;justify-content:center">
              <form method="post" action="<?= h(url('shop/im/start')) ?>" style="margin:0">
                <?= csrf_field() ?>
                <input type="hidden" name="type" value="service">
                <button class="cb-btn primary" type="submit"><?= cb_icon('comment') ?> <?= L('在线咨询平台客服') ?></button>
              </form>
              <a class="cb-btn" href="<?= h(url('shop/service')) ?>"><?= L('客服 / 投诉') ?></a>
            </div>
          </div>
        <?php else:
          $backTitle = (string)$active['title'];
        ?>
          <div class="cb-im__head">
            <?php if ($isService): ?>
              <span class="cb-im__avatar is-service">客</span>
            <?php elseif (trim((string)$active['avatar']) !== ''): ?>
              <img class="cb-im__avatar" src="<?= h((string)$active['avatar']) ?>" alt="">
            <?php else: ?>
              <span class="cb-im__avatar"><?= h((string)(($active['avatar_text'] ?? '') ?: '?')) ?></span>
            <?php endif; ?>
            <div class="cb-im__head-main">
              <div class="cb-im__head-title">
                <?php if ($isService): ?>
                  <span class="cb-im__head-name"><?= L('平台客服') ?></span>
                  <span class="cb-im__online<?= $online ? ' on' : '' ?>"><i></i><?= $online ? L('客服在线') : L('客服离线，可留言') ?></span>
                <?php else: ?>
                  <a class="cb-im__head-name" href="<?= h(url('user/' . (int)$active['peer_id'])) ?>" target="_blank" rel="noopener"><?= h($backTitle) ?></a>
                  <span class="cb-im__tag<?= !empty($active['is_buyer']) ? ' is-seller' : '' ?>"><?= !empty($active['is_buyer']) ? L('卖家') : L('买家') ?></span>
                <?php endif; ?>
              </div>
              <div class="cb-im__head-sub">
                <?php if ($isService): ?>
                  <?= $online ? L('官方客服在线，会尽快回复你') : L('客服暂时离线，留言后客服上线会回复你并发送站内通知') ?>
                <?php elseif (!empty($active['is_buyer'])): ?>
                  <?= L('向卖家咨询商品 / 订单问题，请勿脱离平台交易') ?>
                <?php else: ?>
                  <?= L('买家咨询会话，你回复后对方会收到未读提醒') ?>
                <?php endif; ?>
              </div>
            </div>
            <div class="cb-im__head-actions">
              <?php if ($isService): ?>
                <a class="cb-btn sm" href="<?= h(url('shop/service')) ?>"><?= L('客服 / 投诉') ?></a>
              <?php else: ?>
                <?php if ((int)$active['shop_id'] > 0): ?>
                  <a class="cb-btn sm" href="<?= h(url('shop/store/' . (int)$active['shop_id'])) ?>" target="_blank" rel="noopener"><?= L('店铺主页') ?></a>
                <?php endif; ?>
                <?php if ((int)$active['item_id'] > 0): ?>
                  <a class="cb-btn sm" href="<?= h(url('shop/' . (int)$active['item_id'])) ?>" target="_blank" rel="noopener"><?= L('查看商品') ?></a>
                <?php endif; ?>
                <?php if ((int)$active['order_id'] > 0): ?>
                  <a class="cb-btn sm" href="<?= h(url('shop/orders/' . (int)$active['order_id'])) ?>"><?= L('查看订单') ?></a>
                <?php endif; ?>
                <a class="cb-btn sm" href="<?= h(url('shop/service' . ((int)$active['order_id'] > 0 ? '?order=' . (int)$active['order_id'] : ''))) ?>"><?= L('投诉 / 平台介入') ?></a>
              <?php endif; ?>
            </div>
          </div>

          <?php if (!$isService && ((int)$active['item_id'] > 0 || (int)$active['order_id'] > 0 || (int)$active['shop_id'] > 0)): ?>
            <div class="cb-im__context">
              <?php if (trim((string)$active['item_image']) !== ''): ?>
                <a href="<?= h(url('shop/' . (int)$active['item_id'])) ?>" target="_blank" rel="noopener">
                  <img src="<?= h((string)$active['item_image']) ?>" alt="">
                </a>
              <?php endif; ?>
              <div class="cb-im__context-main">
                <?php if (trim((string)$active['item_title']) !== ''): ?>
                  <div class="cb-im__context-title">
                    <a href="<?= h(url('shop/' . (int)$active['item_id'])) ?>" target="_blank" rel="noopener"><?= h(str_cut((string)$active['item_title'], 40)) ?></a>
                    <b><?= money((float)$active['item_price']) ?></b>
                  </div>
                <?php endif; ?>
                <div class="cb-im__context-meta">
                  <?php if (trim((string)$active['shop_name']) !== ''): ?>
                    <span><?= L('店铺') ?>：<a href="<?= h(url('shop/store/' . (int)$active['shop_id'])) ?>" target="_blank" rel="noopener"><?= h((string)$active['shop_name']) ?></a></span>
                  <?php endif; ?>
                  <?php if (trim((string)$active['order_no']) !== ''): ?>
                    <span><?= L('订单') ?>：<a href="<?= h(url('shop/orders/' . (int)$active['order_id'])) ?>"><?= h((string)$active['order_no']) ?></a>
                      <?php if (isset(\App\Models\ShopOrder::STATUS[$active['order_status']])): ?>（<?= L(\App\Models\ShopOrder::STATUS[$active['order_status']]) ?>）<?php endif; ?>
                    </span>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          <?php endif; ?>

          <div class="cb-im__notice">
            <?php if ($isService): ?>
              <?= L('请尽量描述清楚问题并附上订单号，客服回复后会同步到站内通知与未读提醒。') ?>
            <?php else: ?>
              <?= L('安全提示：请在平台内完成下单与支付，勿脱离平台私下转账，勿透露验证码 / 密码；如遇诈骗请立即投诉。') ?>
            <?php endif; ?>
          </div>

          <div class="cb-im__msgs" id="cb-im-msgs" data-last="<?= $lastId ?>">
            <?php foreach ($payloads as $p): ?>
              <?php if (!empty($p['is_system'])): ?>
                <div class="cb-im__sys" data-id="<?= (int)$p['id'] ?>"><span><?= $p['html'] ?></span></div>
              <?php else: ?>
                <div class="cb-im__msg<?= !empty($p['mine']) ? ' mine' : '' ?>" data-id="<?= (int)$p['id'] ?>">
                  <img class="cb-avatar cb-avatar-sm" src="<?= h((string)$p['avatar']) ?>" alt="">
                  <div class="cb-chat__bubble-wrap">
                    <?php if (empty($p['mine'])): ?>
                      <div class="cb-chat__msg-name">
                        <?php if (trim((string)$p['tag']) !== ''): ?><span class="cb-im__tag<?= ($p['role'] ?? '') === 'admin' ? ' is-service' : '' ?>"><?= h((string)$p['tag']) ?></span><?php endif; ?>
                        <?= h((string)$p['name']) ?>
                      </div>
                    <?php endif; ?>
                    <div class="cb-chat__bubble"><?= $p['html'] ?></div>
                    <div class="cb-chat__meta"><span class="text-xs text-muted"><?= h((string)$p['time']) ?></span></div>
                  </div>
                </div>
              <?php endif; ?>
            <?php endforeach; ?>
            <?php if (!$payloads): ?>
              <div class="cb-empty cb-im__empty-msg" style="margin:auto">
                <div class="icon"><?= cb_icon('mail') ?></div>
                <p><?= L('还没有消息，打个招呼吧') ?></p>
              </div>
            <?php endif; ?>
          </div>

          <form class="cb-im__composer" id="cb-im-form" method="post" action="<?= h(url('shop/im/send')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="conversation_id" value="<?= $activeId ?>">
            <div class="cb-im__composer-row">
              <div class="cb-chat__tools">
                <button class="cb-chat__tool" type="button" data-im-emoji title="<?= L('表情') ?>" aria-label="<?= L('表情') ?>"><?= cb_icon('emoji') ?></button>
                <button class="cb-chat__tool" type="button" data-im-image title="<?= L('发送图片') ?>" aria-label="<?= L('发送图片') ?>"><?= cb_icon('image') ?></button>
                <input type="file" class="cb-im__file" accept="image/*" hidden>
              </div>
              <div class="cb-im__input" id="cb-im-input" contenteditable="true" role="textbox" aria-multiline="true"
                   aria-label="<?= L('输入消息…') ?>" data-placeholder="<?= L('输入消息…（Enter 发送，Shift + Enter 换行）') ?>"
                   data-maxlength="<?= (int)ShopIm::MSG_MAX ?>" spellcheck="false"></div>
              <button class="cb-btn primary" type="submit" id="cb-im-send"><?= L('发送') ?></button>
            </div>
            <div class="cb-chat__emoji-panel" hidden><?= emoji_picker_html(L('把鼠标移到表情上查看名称')) ?></div>
          </form>
        <?php endif; ?>
      </section>
    </div>
  </div>
</div>

<?php if ($active): ?>
<script>
(function () {
  'use strict';
  var root = document.getElementById('cb-im');
  if (!root) return;
  var box = document.getElementById('cb-im-msgs');
  var list = document.getElementById('cb-im-list');
  var form = document.getElementById('cb-im-form');
  var input = document.getElementById('cb-im-input');
  var sendBtn = document.getElementById('cb-im-send');
  var search = document.getElementById('cb-im-search');
  var activeId = parseInt(root.getAttribute('data-active'), 10) || 0;
  var lastId = parseInt((box && box.getAttribute('data-last')) || root.getAttribute('data-last-id'), 10) || 0;
  var pollMs = parseInt(root.getAttribute('data-poll'), 10) || 3000;
  var listSig = root.getAttribute('data-list-sig') || '';
  var pollUrl = root.getAttribute('data-url-poll') || '';
  var sendUrl = root.getAttribute('data-url-send') || '';
  var uploadUrl = root.getAttribute('data-url-upload') || '';
  var csrf = root.getAttribute('data-csrf') || '';
  var sending = false, polling = false;

  function alertMsg(m) { if (window.cbAlert) { window.cbAlert(m); } else { window.alert(m); } }
  function nearBottom() { return box ? (box.scrollTop + box.clientHeight >= box.scrollHeight - 90) : true; }
  function toBottom() { if (box) { box.scrollTop = box.scrollHeight; } }

  function setHeadBadge(n) {
    n = parseInt(n, 10) || 0;
    var btn = document.getElementById('btn-shop-im');
    if (!btn) return;
    var b = btn.querySelector('.cb-badge');
    if (n > 0) {
      if (!b) { b = document.createElement('span'); b.className = 'cb-badge'; btn.appendChild(b); }
      b.textContent = n > 99 ? '99+' : String(n);
      b.style.display = '';
    } else if (b) {
      b.style.display = 'none';
    }
  }

  function applyFilter() {
    if (!list || !search) return;
    var q = (search.value || '').trim().toLowerCase();
    list.querySelectorAll('.cb-im__item').forEach(function (el) {
      var name = (el.getAttribute('data-im-name') || '').toLowerCase();
      el.style.display = (!q || name.indexOf(q) >= 0) ? '' : 'none';
    });
  }
  if (search) { search.addEventListener('input', applyFilter); }

  function buildMsg(m) {
    if (m.is_system) {
      var sys = document.createElement('div');
      sys.className = 'cb-im__sys';
      if (m.id) sys.setAttribute('data-id', m.id);
      var sp = document.createElement('span');
      sp.innerHTML = m.html || '';
      sys.appendChild(sp);
      return sys;
    }
    var wrap = document.createElement('div');
    wrap.className = 'cb-im__msg' + (m.mine ? ' mine' : '');
    if (m.id) wrap.setAttribute('data-id', m.id);
    var img = document.createElement('img');
    img.className = 'cb-avatar cb-avatar-sm';
    img.src = m.avatar || '';
    img.alt = '';
    wrap.appendChild(img);
    var bw = document.createElement('div');
    bw.className = 'cb-chat__bubble-wrap';
    if (!m.mine) {
      var nm = document.createElement('div');
      nm.className = 'cb-chat__msg-name';
      if (m.tag) {
        var tg = document.createElement('span');
        tg.className = 'cb-im__tag' + (m.role === 'admin' ? ' is-service' : '');
        tg.textContent = m.tag;
        nm.appendChild(tg);
        nm.appendChild(document.createTextNode(' '));
      }
      nm.appendChild(document.createTextNode(m.name || ''));
      bw.appendChild(nm);
    }
    var b = document.createElement('div');
    b.className = 'cb-chat__bubble';
    b.innerHTML = m.html || '';
    bw.appendChild(b);
    var meta = document.createElement('div');
    meta.className = 'cb-chat__meta';
    var tm = document.createElement('span');
    tm.className = 'text-xs text-muted';
    tm.textContent = m.time || '';
    meta.appendChild(tm);
    bw.appendChild(meta);
    wrap.appendChild(bw);
    return wrap;
  }

  function appendMsg(m, forceScroll) {
    if (!box || !m) return;
    var mid = parseInt(m.id, 10) || 0;
    if (mid && box.querySelector('[data-id="' + mid + '"]')) return;
    var stick = forceScroll || nearBottom();
    var empty = box.querySelector('.cb-im__empty-msg');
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
  var emojiPanel = form ? form.querySelector('.cb-chat__emoji-panel') : null;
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
  // 用纯文本重建编辑区：表情字符渲染成图片、换行渲染成 <br>（输入框与气泡显示同一套图标）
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
    if (!input || sending) return;
    var maxLen = parseInt(input.getAttribute('data-maxlength'), 10) || 1000;
    var content = getText().trim();
    if (content.length > maxLen) { content = content.slice(0, maxLen); }
    if (content === '') return;
    sending = true;
    if (sendBtn) sendBtn.disabled = true;
    var fd = new FormData();
    fd.append('_csrf', csrf);
    fd.append('conversation_id', String(activeId));
    fd.append('content', content);
    fetch(sendUrl, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        sending = false;
        if (sendBtn) sendBtn.disabled = false;
        if (!res || !res.ok) { alertMsg((res && res.msg) || '发送失败'); return; }
        input.innerHTML = '';
        input.focus();
        var d = res.data || {};
        if (d.message) appendMsg(d.message, true);
        applyList(d.list_html, d.list_sig);
        if (typeof d.unread !== 'undefined') setHeadBadge(d.unread);
      })
      .catch(function () {
        sending = false;
        if (sendBtn) sendBtn.disabled = false;
        alertMsg('网络异常，请重试');
      });
  }

  if (form && input) {
    form.addEventListener('submit', function (e) { e.preventDefault(); submitMessage(); });
  }

  /* 表情面板 */
  var emojiBtn = form ? form.querySelector('[data-im-emoji]') : null;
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
    // 用 mousedown 阻止按钮抢走输入框选区，点击后按选区插入表情图片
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

  /* 发送图片：上传后把 Markdown 图片插入输入框并立即发送 */
  var imgBtn = form ? form.querySelector('[data-im-image]') : null;
  var imgFile = form ? form.querySelector('.cb-im__file') : null;
  if (imgBtn && imgFile && input) {
    imgBtn.addEventListener('click', function (e) { e.preventDefault(); imgFile.click(); });
    imgFile.addEventListener('change', function () {
      var f = imgFile.files && imgFile.files[0];
      if (!f) return;
      if (f.type.indexOf('image/') !== 0) { alertMsg('请选择图片文件'); imgFile.value = ''; return; }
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
          if (!res || !res.ok || !res.data || !res.data.url) { alertMsg((res && res.msg) || '上传失败'); return; }
          var cur = getText().replace(/\s+$/, '');
          renderText((cur !== '' ? cur + '\n' : '') + '![图片](' + res.data.url + ')');
          submitMessage();
        })
        .catch(function () { imgBtn.disabled = false; imgFile.value = ''; alertMsg('上传失败'); });
    });
  }

  /* 轮询：新消息 + 左侧会话列表 + 顶栏未读角标 */
  function poll() {
    if (polling || document.hidden) return;
    polling = true;
    var qs = '?conversation_id=' + activeId + '&after=' + lastId;
    fetch(pollUrl + qs, { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        polling = false;
        if (!res || !res.ok) return;
        var d = res.data || {};
        (d.messages || []).forEach(function (m) { appendMsg(m, false); });
        applyList(d.list_html, d.list_sig);
        if (typeof d.unread !== 'undefined') setHeadBadge(d.unread);
      })
      .catch(function () { polling = false; });
  }
  setInterval(poll, pollMs);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); });

  if (input) { input.focus(); }
  toBottom();
})();
</script>
<?php endif; ?>
