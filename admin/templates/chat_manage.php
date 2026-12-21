<?php
/**
 * 后台：聊天管理（三栏式）
 * 变量：scope, kw, conversations, pager, a, b, gid, thread, threadPager, threadTotal,
 *       threadPage, peer, group, members, stats
 */
$scope = (string)($scope ?? 'pm');
$kw = (string)($kw ?? '');
$a = (int)($a ?? 0);
$b = (int)($b ?? 0);
$gid = (int)($gid ?? 0);
$thread = $thread ?? [];
$stats = $stats ?? [];
$csrf = csrf_field();
?>
<div class="adm-chat-wrap">
  <!-- 顶部统计 -->
  <div class="adm-stats adm-chat-stats">
    <div class="adm-stat"><div class="adm-stat__label">私信会话</div><div class="adm-stat__value"><?= (int)($stats['pm_conversations'] ?? 0) ?></div></div>
    <div class="adm-stat"><div class="adm-stat__label">私信消息</div><div class="adm-stat__value"><?= (int)($stats['pm_messages'] ?? 0) ?></div></div>
    <div class="adm-stat"><div class="adm-stat__label">群聊</div><div class="adm-stat__value"><?= (int)($stats['groups'] ?? 0) ?></div></div>
    <div class="adm-stat"><div class="adm-stat__label">群消息</div><div class="adm-stat__value"><?= (int)($stats['group_messages'] ?? 0) ?></div></div>
  </div>

  <!-- scope 切换 + 搜索 -->
  <div class="adm-toolbar adm-chat-toolbar">
    <div class="adm-chat-scope">
      <a class="adm-btn sm <?= $scope === 'pm' ? 'primary' : '' ?>" href="<?= h(admin_url('chat-manage?scope=pm' . ($kw !== '' ? '&kw=' . urlencode($kw) : ''))) ?>">私信会话</a>
      <a class="adm-btn sm <?= $scope === 'group' ? 'primary' : '' ?>" href="<?= h(admin_url('chat-manage?scope=group' . ($kw !== '' ? '&kw=' . urlencode($kw) : ''))) ?>">群聊消息</a>
    </div>
    <form class="adm-chat-search" method="get" action="<?= h(admin_url('chat-manage')) ?>">
      <input type="hidden" name="r" value="chat-manage">
      <input type="hidden" name="scope" value="<?= h($scope) ?>">
      <input class="adm-input" type="text" name="kw" value="<?= h($kw) ?>" placeholder="<?= $scope === 'group' ? '搜索群名/群主' : '搜索消息内容/用户名' ?>">
      <button class="adm-btn primary" type="submit">搜索</button>
      <?php if ($kw !== ''): ?><a class="adm-btn" href="<?= h(admin_url('chat-manage?scope=' . $scope)) ?>">重置</a><?php endif; ?>
    </form>
  </div>

  <div class="adm-chat-grid">
    <!-- 左：会话列表 -->
    <aside class="adm-chat-col adm-chat-list">
      <div class="adm-chat-col__head">
        <span><?= $scope === 'group' ? '群聊列表' : '会话列表' ?></span>
        <span class="adm-hint"><?= (int)($listTotal ?? 0) ?> 个</span>
      </div>
      <div class="adm-chat-list__body">
        <?php if (!$conversations): ?>
          <div class="adm-empty" style="padding:24px 12px">暂无<?= $scope === 'group' ? '群聊' : '会话' ?></div>
        <?php elseif ($scope === 'pm'): ?>
          <?php foreach ($conversations as $c): ?>
            <?php
              $ca = (int)$c['uid_a'];
              $cb = (int)$c['uid_b'];
              $active = ($a === $ca && $b === $cb);
              $nameA = $c['a_nickname'] ?: $c['a_username'];
              $nameB = $c['b_nickname'] ?: $c['b_username'];
              $url = admin_url('chat-manage?scope=pm&a=' . $ca . '&b=' . $cb . ($kw !== '' ? '&kw=' . urlencode($kw) : ''));
            ?>
            <a class="adm-chat-session<?= $active ? ' active' : '' ?>" href="<?= h($url) ?>">
              <span class="adm-chat-session__avatar"><?= h(mb_substr((string)$nameB, 0, 1)) ?></span>
              <span class="adm-chat-session__main">
                <span class="adm-chat-session__title"><?= h((string)$nameB) ?></span>
                <span class="adm-chat-session__preview"><?= h((string)($c['preview'] ?? '')) ?></span>
              </span>
              <span class="adm-chat-session__meta">
                <span class="adm-chat-session__count"><?= (int)$c['msg_count'] ?></span>
              </span>
            </a>
          <?php endforeach; ?>
        <?php else: ?>
          <?php foreach ($conversations as $g): ?>
            <?php
              $active = ($gid === (int)$g['id']);
              $url = admin_url('chat-manage?scope=group&gid=' . (int)$g['id'] . ($kw !== '' ? '&kw=' . urlencode($kw) : ''));
            ?>
            <a class="adm-chat-session<?= $active ? ' active' : '' ?>" href="<?= h($url) ?>">
              <span class="adm-chat-session__avatar"><?= h(mb_substr((string)$g['name'], 0, 1)) ?></span>
              <span class="adm-chat-session__main">
                <span class="adm-chat-session__title"><?= h((string)$g['name']) ?></span>
                <span class="adm-chat-session__preview"><?= (int)$g['member_count'] ?> 人 · <?= (int)$g['msg_count'] ?> 条消息 · <?= (int)$g['is_open'] === 1 ? '公开' : '私有' ?></span>
              </span>
            </a>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
      <?php if ($pager): ?><div class="adm-chat-list__pager"><?= $pager ?></div><?php endif; ?>
    </aside>

    <!-- 中：消息记录 -->
    <section class="adm-chat-col adm-chat-thread">
      <div class="adm-chat-col__head">
        <?php if ($scope === 'pm' && $a > 0 && $b > 0): ?>
          <span>会话记录 <span class="adm-hint">共 <?= (int)$threadTotal ?> 条</span></span>
        <?php elseif ($scope === 'group' && $group): ?>
          <span>群消息 · <?= h((string)$group['name']) ?> <span class="adm-hint">共 <?= (int)$threadTotal ?> 条</span></span>
        <?php else: ?>
          <span>消息记录</span>
        <?php endif; ?>
      </div>
      <div class="adm-chat-thread__body">
        <?php if (!$thread): ?>
          <div class="adm-empty" style="margin:auto">从左侧选择一个<?= $scope === 'group' ? '群聊' : '会话' ?>查看消息</div>
        <?php else: ?>
          <?php foreach ($thread as $m): ?>
            <?php
              if ($scope === 'pm') {
                  $fromId = (int)$m['from_id'];
                  $who = ($m['from_nick'] ?? '') ?: ($m['from_name'] ?? '');
                  $msgId = (int)$m['id'];
                  $delUrl = admin_url('chat-manage/delete-message/' . $msgId);
                  $mine = ($fromId === $a);
              } else {
                  $fromId = (int)$m['user_id'];
                  $who = $m['nickname'] ?: ($m['username'] ?? '');
                  $msgId = (int)$m['id'];
                  $delUrl = admin_url('chat-manage/delete-group-message/' . $msgId);
                  $mine = false;
              }
            ?>
            <div class="adm-chat-msg<?= $mine ? ' mine' : '' ?>">
              <div class="adm-chat-msg__hd">
                <b><?= h((string)($who ?: '用户#' . $fromId)) ?></b>
                <span class="adm-hint"><?= h(format_date($m['created_at'])) ?></span>
              </div>
              <div class="adm-chat-msg__content"><?= nl2br(chat_content_html((string)$m['content'])) ?></div>
              <div class="adm-chat-msg__ops">
                <form method="post" action="<?= h($delUrl) ?>" style="display:inline" data-confirm="确定删除这条消息？">
                  <?= $csrf ?>
                  <button class="adm-link danger" type="submit">删除</button>
                </form>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
      <?php if ($threadPager): ?><div class="adm-chat-thread__pager"><?= $threadPager ?></div><?php endif; ?>
    </section>

    <!-- 右：详情与操作 -->
    <aside class="adm-chat-col adm-chat-detail">
      <div class="adm-chat-col__head"><span>详情与操作</span></div>
      <div class="adm-chat-detail__body">
        <?php if ($scope === 'pm' && $a > 0 && $b > 0): ?>
          <?php
            $ua = \App\Models\User::find($a);
            $ub = \App\Models\User::find($b);
          ?>
          <div class="adm-chat-detail__section">
            <div class="adm-chat-detail__label">会话双方</div>
            <div class="adm-chat-peer">
              <?php if ($ua): ?>
                <a href="<?= h(admin_url('users/edit/' . $a)) ?>"><img src="<?= h(avatar_url($ua)) ?>" alt=""><span><?= h((string)($ua['nickname'] ?: $ua['username'])) ?></span></a>
              <?php endif; ?>
              <span class="adm-chat-peer__sep">⇄</span>
              <?php if ($ub): ?>
                <a href="<?= h(admin_url('users/edit/' . $b)) ?>"><img src="<?= h(avatar_url($ub)) ?>" alt=""><span><?= h((string)($ub['nickname'] ?: $ub['username'])) ?></span></a>
              <?php else: ?>
                <span class="adm-hint">用户 #<?= $b ?> 已不存在</span>
              <?php endif; ?>
            </div>
          </div>
          <div class="adm-chat-detail__section">
            <div class="adm-chat-detail__label">隐私提示</div>
            <div class="adm-alert info" style="margin:0">私信内容受隐私保护，查看行为已记入操作日志。请仅用于违规内容审查。</div>
          </div>
          <div class="adm-chat-detail__section">
            <form method="post" action="<?= h(admin_url('chat-manage/delete-thread')) ?>" data-confirm="确定删除这两人之间的全部私信？不可恢复">
              <?= $csrf ?>
              <input type="hidden" name="a" value="<?= $a ?>">
              <input type="hidden" name="b" value="<?= $b ?>">
              <button class="adm-btn danger" type="submit" style="width:100%">删除整个会话</button>
            </form>
          </div>

        <?php elseif ($scope === 'group' && $group): ?>
          <div class="adm-chat-detail__section">
            <div class="adm-chat-detail__label">群资料</div>
            <div class="adm-kv">
              <dt>群名称</dt><dd><?= h((string)$group['name']) ?></dd>
              <dt>群主</dt><dd><?= h((string)($group['owner_name'] ?? '-')) ?></dd>
              <dt>成员</dt><dd><?= (int)$group['member_count'] ?> 人</dd>
              <dt>类型</dt><dd><?= (int)$group['is_open'] === 1 ? '公开' : '私有' ?></dd>
              <dt>创建时间</dt><dd><?= h(format_date($group['created_at'])) ?></dd>
              <?php if (!empty($group['notice'])): ?><dt>群公告</dt><dd><?= nl2br(h((string)$group['notice'])) ?></dd><?php endif; ?>
            </div>
          </div>
          <div class="adm-chat-detail__section">
            <div class="adm-chat-detail__label">群成员（<?= count($members) ?>）</div>
            <div class="adm-chat-member-list">
              <?php foreach ($members as $m): ?>
                <div class="adm-chat-member">
                  <img src="<?= h(avatar_url(['avatar' => $m['avatar'] ?? ''])) ?>" alt="">
                  <a href="<?= h(admin_url('users/edit/' . (int)$m['user_id'])) ?>"><?= h((string)($m['nickname'] ?: $m['username'] ?: '用户#' . $m['user_id'])) ?></a>
                  <?php if ((int)$m['role'] === 2): ?><span class="adm-tag">群主</span><?php elseif ((int)$m['role'] === 1): ?><span class="adm-tag">管理</span><?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="adm-chat-detail__section">
            <a class="adm-btn danger" style="width:100%" href="<?= h(admin_url('chat-groups/delete/' . $gid)) ?>" data-confirm="确定解散该群？群消息会一并删除，不可恢复">解散该群</a>
          </div>

        <?php else: ?>
          <div class="adm-empty" style="padding:24px 8px">选择一个会话查看详情</div>
        <?php endif; ?>
      </div>
    </aside>
  </div>
</div>
<script>
/* 后台聊天管理：表情中文名提示（与前台一致，提示里的表情用消息里同一张图） */
(function () {
  var tip = document.createElement('div');
  tip.className = 'adm-emoji-tip';
  tip.hidden = true;
  document.body.appendChild(tip);
  var timer = null;
  function show(el) {
    var name = el.getAttribute('data-emoji-name') || '';
    var ch = el.getAttribute('data-emoji-char') || el.getAttribute('alt') || '';
    var src = el.getAttribute('src') || '';
    if (!name && !ch) { return; }
    // 去掉原生 title，避免与自定义浮层重叠
    el.removeAttribute('title');
    tip.textContent = '';
    if (name) {
      var nm = document.createElement('span');
      nm.className = 'adm-emoji-tip__name';
      nm.textContent = name;
      tip.appendChild(nm);
    }
    if (src) {
      var ci = document.createElement('img');
      ci.src = src;
      ci.alt = ch;
      ci.draggable = false;
      tip.appendChild(ci);
    } else if (ch) {
      var cc = document.createElement('span');
      cc.textContent = ch;
      tip.appendChild(cc);
    }
    tip.hidden = false;
    var r = el.getBoundingClientRect();
    var tw = tip.offsetWidth, th = tip.offsetHeight;
    var left = Math.min(Math.max(6, r.left + r.width / 2 - tw / 2), window.innerWidth - tw - 6);
    var top = r.top - th - 6;
    if (top < 6) { top = r.bottom + 6; }
    tip.style.left = Math.round(left) + 'px';
    tip.style.top = Math.round(top) + 'px';
    clearTimeout(timer);
  }
  function hide() { clearTimeout(timer); tip.hidden = true; }
  document.addEventListener('mouseover', function (e) {
    var el = e.target.closest ? e.target.closest('.cb-emoji-inline') : null;
    if (el) { show(el); }
  });
  document.addEventListener('mouseout', function (e) {
    var el = e.target.closest ? e.target.closest('.cb-emoji-inline') : null;
    if (el) { hide(); }
  });
})();
</script>
