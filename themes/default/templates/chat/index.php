<?php
$uid = (int)($current_user['id'] ?? 0);
$currentGroup = $group ?? null;
$currentWith = $with ?? null;
$lanOn = !empty($lan_enable);
$tabParam = isset($_GET['tab']) ? (string)$_GET['tab'] : '';
// 顶部与左侧默认激活的标签：群聊页优先群聊；正在私聊优先会话；否则跟随 ?tab=
if ($currentGroup) {
    $tab = 'group';
} elseif ($currentWith) {
    $tab = 'pm';
} elseif ($tabParam === 'group') {
    $tab = 'group';
} elseif ($tabParam === 'lan' && $lanOn) {
    $tab = 'lan';
} else {
    $tab = 'pm';
}
// 左侧面板默认展示项与顶部保持一致
$sideTab = $tab;
$discoverOn = !empty($discover_on);
$pollMs = (int)($poll_interval ?? 5000);
$myIp = (string)($my_ip ?? '');
$mySeg = (string)($my_segment ?? '');
if (!function_exists('cb_chat_content')) {
    /** 聊天内容：与后台共用同一渲染逻辑（图片 Markdown + 带中文名的表情图片） */
    function cb_chat_content(string $raw): string
    {
        return chat_content_html($raw);
    }
}
?>
<div class="cb-card">
  <div class="cb-card__header cb-card__header--tabs">
    <span style="font-weight:600"><?= L('聊天') ?></span>
    <span class="cb-chat__seg">
      <a class="cb-chat__tab <?= $tab === 'pm' ? 'on' : '' ?>" href="<?= h(url('chat')) ?>"><?= L('会话') ?></a>
      <a class="cb-chat__tab <?= $tab === 'group' ? 'on' : '' ?>" href="<?= h(url('chat?tab=group')) ?>"><?= L('群聊') ?></a>
      <?php if ($lanOn): ?>
        <a class="cb-chat__tab <?= $tab === 'lan' ? 'on' : '' ?>" href="<?= h(url('chat?tab=lan')) ?>"><?= L('附近的人') ?></a>
      <?php endif; ?>
    </span>
    <span class="spacer"></span>
    <?php if ($lanOn): ?>
      <label class="cb-chat__switch" title="<?= L('开启后，同一网段的其他用户可以在「附近的人」里看到你') ?>">
        <input type="checkbox" id="chk-discover" <?= $discoverOn ? 'checked' : '' ?>>
        <span><?= L('允许附近的人发现我') ?></span>
      </label>
    <?php endif; ?>
    <button class="cb-btn sm primary" id="btn-create-group" type="button"><?= L('+ 建群') ?></button>
  </div>

  <div class="cb-card__body" style="padding:0">
    <div class="cb-chat" id="cb-chat"
         data-uid="<?= $uid ?>"
         data-poll="<?= $pollMs ?>"
         data-scope="<?= $currentGroup ? 'group' : 'pm' ?>"
         data-id="<?= $currentGroup ? (int)$currentGroup['id'] : (int)($currentWith['id'] ?? 0) ?>">

      <!-- 左：列表（窄） -->
      <aside class="cb-chat__side">
        <div class="cb-chat__tabs" id="cb-chat-tabs">
          <button class="cb-chat__tab2<?= $sideTab === 'pm' ? ' on' : '' ?>" type="button" data-panel="pane-pm"><?= L('会话') ?></button>
          <button class="cb-chat__tab2<?= $sideTab === 'group' ? ' on' : '' ?>" type="button" data-panel="pane-group"><?= L('群聊') ?></button>
          <?php if ($lanOn): ?>
            <button class="cb-chat__tab2<?= $sideTab === 'lan' ? ' on' : '' ?>" type="button" data-panel="pane-lan"><?= L('附近') ?></button>
          <?php endif; ?>
        </div>

        <div class="cb-chat__pane<?= $sideTab === 'pm' ? ' on' : '' ?>" id="pane-pm">
          <?php if (!$conversations): ?>
            <div class="cb-empty" style="padding:20px"><div class="text-sm"><?= L('暂无会话') ?></div></div>
          <?php endif; ?>
          <?php foreach ($conversations as $c):
            $cuid = (int)$c['user_id'];
            $cName = trim((string)($c['user']['nickname'] ?? '')) !== '' ? (string)$c['user']['nickname'] : (string)($c['user']['username'] ?? '');
            if ($cName === '') { $cName = '用户#' . $cuid; }
            $cProfile = url('user/' . $cuid);
          ?>
            <div class="cb-chat__item <?= ($currentWith['id'] ?? 0) === $cuid ? 'active' : '' ?>"
                 data-chat-href="<?= h(url('chat?user=' . $cuid)) ?>">
              <a class="cb-chat__avatar-link" href="<?= h($cProfile) ?>" title="<?= L('查看资料') ?>">
                <img class="cb-avatar cb-avatar-sm" src="<?= h(avatar_url($c['user'])) ?>" alt="">
              </a>
              <div class="cb-chat__item-main">
                <a class="cb-chat__item-name" href="<?= h($cProfile) ?>"><?= h($cName) ?></a>
                <?php $lastText = (!empty($c['last']['recalled_at']) && trim((string)($c['last']['content'] ?? '')) === '') ? L('消息已撤回') : (string)($c['last']['content'] ?? ''); ?>
                <div class="cb-chat__item-last"><?= emoji_inline(h(str_cut($lastText, 18))) ?></div>
              </div>
              <?php if ($c['unread'] > 0): ?><span class="cb-badge"><?= (int)$c['unread'] ?></span><?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>

        <div class="cb-chat__pane<?= $sideTab === 'group' ? ' on' : '' ?>" id="pane-group">
          <?php if (!$groups): ?>
            <div class="cb-empty" style="padding:20px">
              <div class="text-sm"><?= L('还没有群聊') ?></div>
              <button class="cb-btn sm" style="margin-top:8px" type="button" data-act="create-group"><?= L('创建一个') ?></button>
            </div>
          <?php endif; ?>
          <?php foreach ($groups as $g): ?>
            <a class="cb-chat__item <?= $currentGroup && (int)$currentGroup['id'] === (int)$g['id'] ? 'active' : '' ?>"
               href="<?= h(url('chat/group/' . $g['id'])) ?>">
              <span class="cb-chat__avatar-group"><?= h(mb_substr((string)$g['name'], 0, 1)) ?></span>
              <div class="cb-chat__item-main">
                <div class="cb-chat__item-name"><?= h($g['name']) ?> <span class="text-xs text-muted"><?= (int)$g['member_count'] ?> 人</span></div>
                <?php
                  $gLast = (string)($g['last']['content'] ?? '');
                  if (!empty($g['last']['recalled_at']) && trim($gLast) === '') { $gLast = L('消息已撤回'); }
                  if (trim($gLast) === '') { $gLast = L('还没有消息'); }
                ?>
                <div class="cb-chat__item-last"><?= emoji_inline(h(str_cut($gLast, 18))) ?></div>
              </div>
              <?php if ((int)($g['unread'] ?? 0) > 0): ?><span class="cb-badge"><?= (int)$g['unread'] ?></span><?php endif; ?>
            </a>
          <?php endforeach; ?>
          <?php if ($open_groups): ?>
            <div class="cb-chat__subtitle"><?= L('可加入的公开群') ?></div>
            <?php foreach ($open_groups as $g): ?>
              <?php $pending = in_array((int)$g['id'], $pending_groups ?? [], true); ?>
              <div class="cb-chat__item">
                <a class="cb-chat__item-link" href="<?= h(url('chat/group/' . (int)$g['id'])) ?>">
                  <span class="cb-chat__avatar-group"><?= h(mb_substr((string)$g['name'], 0, 1)) ?></span>
                  <div class="cb-chat__item-main">
                    <div class="cb-chat__item-name"><?= h($g['name']) ?></div>
                    <div class="cb-chat__item-last"><?= (int)$g['member_count'] ?> 人 · <?= emoji_inline(h(str_cut((string)($g['notice'] ?: L('无群公告')), 16))) ?></div>
                  </div>
                </a>
                <?php if ($pending): ?>
                  <span class="cb-badge" title="<?= L('已提交申请，等待群主同意') ?>"><?= L('审核中') ?></span>
                <?php else: ?>
                  <button class="cb-btn sm" type="button" data-act="join-group" data-id="<?= (int)$g['id'] ?>"><?= L('加入') ?></button>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>

        <?php if ($lanOn): ?>
          <div class="cb-chat__pane<?= $sideTab === 'lan' ? ' on' : '' ?>" id="pane-lan">
            <div class="cb-chat__lan-tip">
              <?= L('当前网段') ?> <b><?= h($mySeg !== '' ? $mySeg . '.0/24' : L('未知')) ?></b>
              <span class="text-xs text-muted">（<?= h($myIp) ?>）</span>
              <div class="text-xs text-muted" style="margin-top:4px">
                <?= L('按 IP 网段判定同一局域网；只有开启「发现我」的用户会出现在这里。') ?>
              </div>
            </div>
            <?php if (!$nearby): ?>
              <div class="cb-empty" style="padding:20px"><div class="text-sm"><?= L('附近暂时没有人') ?></div></div>
            <?php endif; ?>
            <?php foreach ($nearby as $u):
              $nuid = (int)$u['id'];
              $nName = trim((string)($u['nickname'] ?? '')) !== '' ? (string)$u['nickname'] : (string)($u['username'] ?? '');
              if ($nName === '') { $nName = '用户#' . $nuid; }
              $nProfile = url('user/' . $nuid);
            ?>
              <div class="cb-chat__item" data-chat-href="<?= h(url('chat?user=' . $nuid)) ?>">
                <a class="cb-chat__avatar-link" href="<?= h($nProfile) ?>" title="<?= L('查看资料') ?>">
                  <img class="cb-avatar cb-avatar-sm" src="<?= h(avatar_url($u)) ?>" alt="">
                </a>
                <div class="cb-chat__item-main">
                  <a class="cb-chat__item-name" href="<?= h($nProfile) ?>"><?= h($nName) ?></a>
                  <div class="cb-chat__item-last"><?= h(time_ago((string)($u['last_active_at'] ?: $u['last_login_at'] ?: date('Y-m-d H:i:s')))) ?>活跃</div>
                </div>
                <span class="cb-btn sm"><?= L('聊聊') ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </aside>

      <!-- 右：会话内容（宽） -->
      <section class="cb-chat__main" id="cb-chat-main">
        <?php if ($currentGroup): ?>
          <div class="cb-chat__head">
            <div>
              <b><?= h($currentGroup['name']) ?></b>
              <span class="text-xs text-muted" style="margin-left:8px"><?= (int)$currentGroup['member_count'] ?> 位成员</span>
            </div>
            <div class="cb-chat__head-actions">
              <button class="cb-btn sm" type="button" data-act="members"><?= L('成员') ?></button>
              <?php if (!empty($is_owner)): ?>
                <button class="cb-btn sm" type="button" data-act="requests" data-id="<?= (int)$currentGroup['id'] ?>"><?= L('申请') ?><?php if (!empty($pending_requests)): ?> <span class="cb-badge"><?= (int)$pending_requests ?></span><?php endif; ?></button>
              <?php endif; ?>
              <button class="cb-btn sm" type="button" data-act="leave-group" data-id="<?= (int)$currentGroup['id'] ?>"><?= L('退出群聊') ?></button>
            </div>
          </div>
          <?php if (!empty($currentGroup['notice'])): ?>
            <div class="cb-chat__notice"><?= h((string)$currentGroup['notice']) ?></div>
          <?php endif; ?>
          <div class="cb-chat__messages" id="cb-chat-messages" data-last="0">
            <?php foreach ($group_messages as $m):
              $mine = (int)$m['user_id'] === $uid;
              $last = max($last ?? 0, (int)$m['id']);
              $mUid = (int)($m['user_id'] ?? 0);
              $mName = trim((string)($m['nickname'] ?? '')) !== '' ? (string)$m['nickname'] : (string)($m['username'] ?? '');
              if ($mName === '') { $mName = L('游客'); }
              $mAvatar = avatar_url(['avatar' => $m['avatar'] ?? '']);
              $recalled = !empty($m['recalled_at']);
              $canRecall = $mine && !$recalled && (time() - (int)strtotime((string)$m['created_at']) <= 120);
              $canDelete = !$recalled && ($mine || !empty($is_owner));
            ?>
              <div class="cb-chat__msg <?= $mine ? 'mine' : '' ?><?= $recalled ? ' is-recalled' : '' ?>" data-id="<?= (int)$m['id'] ?>">
                <?php if ($mUid > 0): ?>
                  <a class="cb-chat__msg-avatar" href="<?= h(url('user/' . $mUid)) ?>" title="<?= L('查看资料') ?>">
                    <img class="cb-avatar cb-avatar-sm" src="<?= h($mAvatar) ?>" alt="">
                  </a>
                <?php else: ?>
                  <img class="cb-avatar cb-avatar-sm" src="<?= h($mAvatar) ?>" alt="">
                <?php endif; ?>
                <div class="cb-chat__bubble-wrap">
                  <?php if (!$mine): ?>
                    <div class="cb-chat__msg-name"><?php if ($mUid > 0): ?><a class="cb-chat__msg-user" href="<?= h(url('user/' . $mUid)) ?>"><?= h($mName) ?></a><?php else: ?><?= h($mName) ?><?php endif; ?></div>
                  <?php endif; ?>
                  <?php if ($recalled): ?>
                    <div class="cb-chat__recalled"><?= $mine ? L('你撤回了一条消息') : h($mName) . ' ' . L('撤回了一条消息') ?></div>
                  <?php else: ?>
                    <div class="cb-chat__bubble"><?= cb_chat_content((string)$m['content']) ?></div>
                  <?php endif; ?>
                  <div class="cb-chat__meta">
                    <span class="text-xs text-muted"><?= h(format_date($m['created_at'])) ?></span>
                    <?php if (!$recalled): ?>
                      <?php if (!$mine): ?>
                        <button type="button" class="cb-chat__report" data-act="report" data-type="group_message" data-id="<?= (int)$m['id'] ?>" title="<?= L('举报此消息') ?>"><?= L('举报') ?></button>
                      <?php endif; ?>
                      <?php if ($canRecall): ?>
                        <button type="button" class="cb-chat__act cb-chat__act--recall" data-act="recall" data-scope="group" data-id="<?= (int)$m['id'] ?>" data-created="<?= (int)strtotime((string)$m['created_at']) ?>"><?= L('撤回') ?></button>
                      <?php endif; ?>
                      <?php if ($canDelete): ?>
                        <button type="button" class="cb-chat__act cb-chat__act--danger" data-act="delete-msg" data-scope="group" data-id="<?= (int)$m['id'] ?>"><?= L('删除') ?></button>
                      <?php endif; ?>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
            <?php if (!$group_messages): ?>
              <div class="cb-empty" style="margin:auto"><div class="icon"><?= cb_icon('comment') ?></div><p><?= L('群里还没有消息，说点什么吧') ?></p></div>
            <?php endif; ?>
          </div>
          <form class="cb-chat__composer" id="cb-chat-form" method="post" action="<?= h(url('chat/send')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="group_id" value="<?= (int)$currentGroup['id'] ?>">
            <div class="cb-chat__composer-row">
              <div class="cb-input cb-chat__editor" contenteditable="true" role="textbox" aria-label="<?= L('输入消息…') ?>" aria-multiline="false" data-placeholder="<?= L('输入消息…') ?>" title="<?= L('Ctrl + Enter 发送') ?>" data-maxlength="2000" spellcheck="false"></div>
              <div class="cb-chat__tools">
                <button class="cb-chat__tool" type="button" data-chat-emoji title="<?= L('表情') ?>" aria-label="<?= L('表情') ?>"><?= cb_icon('emoji') ?></button>
                <button class="cb-chat__tool" type="button" data-chat-image title="<?= L('发送图片') ?>" aria-label="<?= L('发送图片') ?>"><?= cb_icon('image') ?></button>
                <input type="file" class="cb-chat__image-file" accept="image/*" hidden>
              </div>
              <button class="cb-btn primary" type="submit"><?= L('发送') ?></button>
            </div>
            <div class="cb-chat__emoji-panel" hidden><?= emoji_picker_html(L('把鼠标移到表情上查看名称')) ?></div>
          </form>

        <?php elseif ($currentWith):
          $peerId = (int)$currentWith['id'];
          $peerName = trim((string)($currentWith['nickname'] ?? '')) !== '' ? (string)$currentWith['nickname'] : (string)($currentWith['username'] ?? '');
          if ($peerName === '') { $peerName = '用户#' . $peerId; }
          $peerProfile = url('user/' . $peerId);
          $myName = trim((string)($current_user['nickname'] ?? '')) !== '' ? (string)$current_user['nickname'] : (string)($current_user['username'] ?? '');
        ?>
          <div class="cb-chat__head">
            <div><b><a class="cb-chat__head-name" href="<?= h($peerProfile) ?>"><?= h($peerName) ?></a></b></div>
            <div class="cb-chat__head-actions">
              <a class="cb-btn sm" href="<?= h($peerProfile) ?>"><?= L('主页') ?></a>
            </div>
          </div>
          <div class="cb-chat__messages" id="cb-chat-messages" data-last="0">
            <?php foreach ($messages as $m):
              $mine = (int)$m['from_id'] === $uid;
              $last = max($last ?? 0, (int)$m['id']);
              $aUid = $mine ? $uid : $peerId;
              $aAvatar = avatar_url(['avatar' => $mine ? ($current_user['avatar'] ?? '') : ($currentWith['avatar'] ?? '')]);
              $mName = $mine ? $myName : $peerName;
              $mProfile = url('user/' . $aUid);
              $recalled = !empty($m['recalled_at']);
              $canRecall = $mine && !$recalled && (time() - (int)strtotime((string)$m['created_at']) <= 120);
              $canDelete = $mine && !$recalled;
            ?>
              <div class="cb-chat__msg <?= $mine ? 'mine' : '' ?><?= $recalled ? ' is-recalled' : '' ?>" data-id="<?= (int)$m['id'] ?>">
                <?php if ($aUid > 0): ?>
                  <a class="cb-chat__msg-avatar" href="<?= h($mProfile) ?>" title="<?= L('查看资料') ?>">
                    <img class="cb-avatar cb-avatar-sm" src="<?= h($aAvatar) ?>" alt="">
                  </a>
                <?php else: ?>
                  <img class="cb-avatar cb-avatar-sm" src="<?= h($aAvatar) ?>" alt="">
                <?php endif; ?>
                <div class="cb-chat__bubble-wrap">
                  <?php if (!$mine && $mName !== ''): ?>
                    <div class="cb-chat__msg-name"><?php if ($aUid > 0): ?><a class="cb-chat__msg-user" href="<?= h($mProfile) ?>"><?= h($mName) ?></a><?php else: ?><?= h($mName) ?><?php endif; ?></div>
                  <?php endif; ?>
                  <?php if ($recalled): ?>
                    <div class="cb-chat__recalled"><?= $mine ? L('你撤回了一条消息') : L('对方撤回了一条消息') ?></div>
                  <?php else: ?>
                    <div class="cb-chat__bubble"><?= cb_chat_content((string)$m['content']) ?></div>
                  <?php endif; ?>
                  <div class="cb-chat__meta">
                    <span class="text-xs text-muted"><?= h(format_date($m['created_at'])) ?></span>
                    <?php if (!$recalled): ?>
                      <?php if (!$mine): ?>
                        <button type="button" class="cb-chat__report" data-act="report" data-type="pm" data-id="<?= (int)$m['id'] ?>" title="<?= L('举报此消息') ?>"><?= L('举报') ?></button>
                      <?php endif; ?>
                      <?php if ($canRecall): ?>
                        <button type="button" class="cb-chat__act cb-chat__act--recall" data-act="recall" data-scope="pm" data-id="<?= (int)$m['id'] ?>" data-created="<?= (int)strtotime((string)$m['created_at']) ?>"><?= L('撤回') ?></button>
                      <?php endif; ?>
                      <?php if ($canDelete): ?>
                        <button type="button" class="cb-chat__act cb-chat__act--danger" data-act="delete-msg" data-scope="pm" data-id="<?= (int)$m['id'] ?>"><?= L('删除') ?></button>
                      <?php endif; ?>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
            <?php if (!$messages): ?>
              <div class="cb-empty" style="margin:auto"><div class="icon"><?= cb_icon('mail') ?></div><p><?= L('还没有消息，打个招呼吧') ?></p></div>
            <?php endif; ?>
          </div>
          <form class="cb-chat__composer" id="cb-chat-form" method="post" action="<?= h(url('chat/send')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="to_id" value="<?= (int)$currentWith['id'] ?>">
            <div class="cb-chat__composer-row">
              <div class="cb-input cb-chat__editor" contenteditable="true" role="textbox" aria-label="<?= L('输入消息…') ?>" aria-multiline="false" data-placeholder="<?= L('输入消息…') ?>" title="<?= L('Ctrl + Enter 发送') ?>" data-maxlength="1000" spellcheck="false"></div>
              <div class="cb-chat__tools">
                <button class="cb-chat__tool" type="button" data-chat-emoji title="<?= L('表情') ?>" aria-label="<?= L('表情') ?>"><?= cb_icon('emoji') ?></button>
                <button class="cb-chat__tool" type="button" data-chat-image title="<?= L('发送图片') ?>" aria-label="<?= L('发送图片') ?>"><?= cb_icon('image') ?></button>
                <input type="file" class="cb-chat__image-file" accept="image/*" hidden>
              </div>
              <button class="cb-btn primary" type="submit"><?= L('发送') ?></button>
            </div>
            <div class="cb-chat__emoji-panel" hidden><?= emoji_picker_html(L('把鼠标移到表情上查看名称')) ?></div>
          </form>

        <?php else: ?>
          <div class="cb-empty" style="margin:auto">
            <div class="icon"><?= cb_icon('comment') ?></div>
            <p><?= L('选择一个会话或群聊开始聊天') ?></p>
            <div class="text-xs text-muted" style="margin-top:8px"><?= L('也可以到「附近的人」找同网段的朋友') ?></div>
          </div>
        <?php endif; ?>
      </section>
    </div>
  </div>
</div>

<script>
  // 表情清单：[[字符, 图片地址, 中文名], ...]，新消息渲染时把表情字符换成带名称的图片
  window.CB_EMOJI_DATA = <?= json_encode(emoji_js_data(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<script>
  (function () {
    var root = document.getElementById('cb-chat');
    if (!root) return;
    var box = document.getElementById('cb-chat-messages');
    var form = document.getElementById('cb-chat-form');
    var uid = parseInt(root.getAttribute('data-uid'), 10) || 0;
    var scope = root.getAttribute('data-scope') || 'pm';
    var id = parseInt(root.getAttribute('data-id'), 10) || 0;
    var chatIsOwner = <?= !empty($is_owner) ? 'true' : 'false' ?>;
    var pollMs = parseInt(root.getAttribute('data-poll'), 10) || 5000;
    // 头像地址基准：轮询消息的 avatar 必须是完整 URL，缺省时按「自己 / 默认头像」区分，
    // 避免对方无头像或只返回文件名时裂图、或错显示成当前登录用户的头像。
    var siteBase = <?= json_encode(site_base(), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var myAvatar = <?= json_encode(avatar_url($current_user ?? ['avatar' => '']), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var defaultAvatar = <?= json_encode(avatar_url(['avatar' => '']), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    function resolveAvatar(raw, mine) {
      var a = raw || (mine ? myAvatar : defaultAvatar);
      if (a.indexOf('http://') === 0 || a.indexOf('https://') === 0 || a.charAt(0) === '/') { return a; }
      return siteBase + '/data/uploads/avatars/' + a;
    }
    var userBase = <?= json_encode(url('user/'), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    function profileUrl(u) { return userBase + (parseInt(u, 10) || 0); }
    function displayName(nickname, username, u) {
      var n = (nickname == null ? '' : String(nickname)).trim();
      if (n !== '') { return n; }
      var uname = (username == null ? '' : String(username)).trim();
      if (uname !== '') { return uname; }
      return u > 0 ? ('用户#' + u) : '<?= L('游客') ?>';
    }

    /* ---- 左侧面板切换 ---- */
    var tabs = document.getElementById('cb-chat-tabs');
    if (tabs) {
      tabs.addEventListener('click', function (e) {
        var b = e.target.closest('.cb-chat__tab2');
        if (!b) return;
        tabs.querySelectorAll('.cb-chat__tab2').forEach(function (x) { x.classList.remove('on'); });
        b.classList.add('on');
        root.querySelectorAll('.cb-chat__pane').forEach(function (p) { p.classList.remove('on'); });
        var pane = document.getElementById(b.getAttribute('data-panel'));
        if (pane) { pane.classList.add('on'); }
      });
      // URL 带 ?tab= 时自动切到对应面板（无参数时保持服务端渲染的默认面板）
      var q = (location.search.match(/[?&]tab=([^&]+)/) || [])[1];
      if (q) {
        var map = { pm: 'pane-pm', group: 'pane-group', lan: 'pane-lan' };
        var target = tabs.querySelector('[data-panel="' + (map[q] || 'pane-pm') + '"]');
        if (target && !target.classList.contains('on')) { target.click(); }
      }
    }

    /* ---- 滚动到底 ---- */
    function toBottom() {
      if (!box) return;
      box.scrollTop = box.scrollHeight;
    }
    toBottom();

    var lastId = 0;
    if (box) {
      box.querySelectorAll('.cb-chat__msg').forEach(function (n) {
        lastId = Math.max(lastId, parseInt(n.getAttribute('data-id'), 10) || 0);
      });
    }

    /* ---- 把一条消息渲染到对话区 ---- */
    function esc(s) { return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }
    // 表情字符 → 带中文名提示的内联图片（与 PHP 端 emoji_inline 保持一致）
    var EMOJI_DATA = window.CB_EMOJI_DATA || [];
    function renderEmoji(text) {
      for (var i = 0; i < EMOJI_DATA.length; i++) {
        var item = EMOJI_DATA[i];
        var ch = item[0];
        if (!ch || text.indexOf(ch) === -1) { continue; }
        var name = esc(item[2] || '');
        var chEsc = esc(ch);
        var img = '<img class="cb-emoji-inline" src="' + esc(item[1]) + '" alt="' + chEsc + '"'
          + ' data-emoji-char="' + chEsc + '" data-emoji-name="' + name + '"'
          + ' title="' + (name || chEsc) + '" loading="lazy" draggable="false">';
        text = text.split(ch).join(img);
      }
      return text;
    }
    // 把 ![图片](url) 渲染为图片（仅图片文件扩展名，避免任意链接注入）
    function renderContent(raw) {
      var text = esc(raw);
      text = text.replace(/!\[([^\]]*)\]\((https?:\/\/[^\s)]+\.(?:png|jpe?g|gif|webp|bmp))\)/gi,
        function (whole, alt, url) {
          return '<a href="' + url + '" target="_blank" rel="noopener"><img class="cb-chat__img" src="' + url + '" alt="' + alt + '" loading="lazy"></a>';
        });
      return renderEmoji(text);
    }
    // 撤回按钮仅在发送 2 分钟内可用（服务端同样会校验，这里负责按钮显示与过期隐藏）
    function recallPlaceholder(mine, name) {
      if (mine) { return '<?= L('你撤回了一条消息') ?>'; }
      if (scope === 'group') {
        var nm = String(name || '').trim();
        return nm ? (nm + ' <?= L('撤回了一条消息') ?>') : '<?= L('撤回了一条消息') ?>';
      }
      return '<?= L('对方撤回了一条消息') ?>';
    }
    function actionButtons(mid, mine, createdAt, recalled, canRecallFlag) {
      if (!mid || recalled) { return ''; }
      var html = '';
      if (!mine) {
        html += '<button type="button" class="cb-chat__report" data-act="report" data-type="' + (scope === 'group' ? 'group_message' : 'pm') + '" data-id="' + mid + '" title="<?= L('举报此消息') ?>"><?= L('举报') ?></button>';
      }
      var canRecall = false;
      if (mine) {
        if (canRecallFlag === true || canRecallFlag === 1) { canRecall = true; }
        else {
          var t = Date.parse(String(createdAt || '').replace(' ', 'T'));
          canRecall = isNaN(t) ? true : ((Date.now() - t) <= 120000);
        }
        if (canRecall) {
          var epoch = Math.floor(Date.parse(String(createdAt || '').replace(' ', 'T')) / 1000);
          if (!isNaN(epoch)) {
            html += '<button type="button" class="cb-chat__act cb-chat__act--recall" data-act="recall" data-scope="' + scope + '" data-id="' + mid + '" data-created="' + epoch + '"><?= L('撤回') ?></button>';
          }
        }
        html += '<button type="button" class="cb-chat__act cb-chat__act--danger" data-act="delete-msg" data-scope="' + scope + '" data-id="' + mid + '"><?= L('删除') ?></button>';
      } else if (scope === 'group' && chatIsOwner) {
        html += '<button type="button" class="cb-chat__act cb-chat__act--danger" data-act="delete-msg" data-scope="' + scope + '" data-id="' + mid + '"><?= L('删除') ?></button>';
      }
      return html;
    }
    function appendMessage(m) {
      if (!box) return;
      var mid = parseInt(m.id, 10) || 0;
      if (mid && box.querySelector('.cb-chat__msg[data-id="' + mid + '"]')) return; // 去重
      if (mid) lastId = Math.max(lastId, mid);
      var mine = parseInt(m.user_id || m.from_id, 10) === uid;
      var stick = box.scrollTop + box.clientHeight >= box.scrollHeight - 60;
      var wrap = document.createElement('div');
      var recalled = !!m.recalled_at;
      wrap.className = 'cb-chat__msg' + (mine ? ' mine' : '') + (recalled ? ' is-recalled' : '');
      if (mid) wrap.setAttribute('data-id', mid);
      var actor = parseInt(m.user_id || m.from_id, 10) || (mine ? uid : id);
      var actorName = displayName(m.nickname, m.username, actor);
      var pUrl = actor > 0 ? profileUrl(actor) : '';
      var who = '';
      if (!mine) {
        who = '<div class="cb-chat__msg-name">'
          + (pUrl !== '' ? '<a class="cb-chat__msg-user" href="' + esc(pUrl) + '">' + esc(actorName) + '</a>' : esc(actorName))
          + '</div>';
      }
      var avatar = resolveAvatar(m.avatar, mine);
      var avatarHtml = pUrl !== ''
        ? '<a class="cb-chat__msg-avatar" href="' + esc(pUrl) + '" title="<?= L('查看资料') ?>"><img class="cb-avatar cb-avatar-sm" src="' + esc(avatar) + '" alt=""></a>'
        : '<img class="cb-avatar cb-avatar-sm" src="' + esc(avatar) + '" alt="">';
      var time = m.created_at || '<?= date('Y-m-d H:i:s') ?>';
      var bodyHtml = recalled
        ? '<div class="cb-chat__recalled">' + recallPlaceholder(mine, actorName) + '</div>'
        : '<div class="cb-chat__bubble">' + renderContent(m.content) + '</div>';
      var acts = actionButtons(mid, mine, time, recalled, m.can_recall);
      wrap.innerHTML =
        avatarHtml
        + '<div class="cb-chat__bubble-wrap">' + who
        + bodyHtml
        + '<div class="cb-chat__meta"><span class="text-xs text-muted">' + esc(time) + (m._pending ? ' · <?= L('发送中') ?>…' : '') + '</span>' + acts + '</div></div>';
      box.appendChild(wrap);
      // 清空空状态占位
      var emptyEl = box.querySelector('.cb-empty');
      if (emptyEl) emptyEl.remove();
      if (stick) toBottom();
      return wrap;
    }
    // 把消息节点标记为"已撤回"（保留时间，替换气泡为提示文字并移除操作按钮）
    function markRecalledNode(node) {
      if (!node || node.classList.contains('is-recalled')) return;
      var mine = node.classList.contains('mine');
      var wrapEl = node.querySelector('.cb-chat__bubble-wrap');
      if (!wrapEl) return;
      node.classList.add('is-recalled');
      var nameEl = node.querySelector('.cb-chat__msg-name');
      var name = nameEl ? nameEl.textContent.trim() : '';
      var bubble = wrapEl.querySelector('.cb-chat__bubble');
      var tip = wrapEl.querySelector('.cb-chat__recalled');
      if (!tip) {
        tip = document.createElement('div');
        tip.className = 'cb-chat__recalled';
        if (bubble && bubble.parentNode) { bubble.parentNode.replaceChild(tip, bubble); }
        else { wrapEl.insertBefore(tip, wrapEl.querySelector('.cb-chat__meta')); }
      } else if (bubble) {
        bubble.remove();
      }
      tip.textContent = recallPlaceholder(mine, name);
      wrapEl.querySelectorAll('.cb-chat__act, .cb-chat__report').forEach(function (b) { b.remove(); });
    }
    // 轮询同步：对方撤回 / 删除后立即反映到当前界面
    function syncMessageStates(d) {
      if (!d || !box) return;
      (d.deleted_ids || []).forEach(function (mid) {
        var node = box.querySelector('.cb-chat__msg[data-id="' + (parseInt(mid, 10) || 0) + '"]');
        if (node) node.remove();
      });
      (d.recalled_ids || []).forEach(function (mid) {
        var node = box.querySelector('.cb-chat__msg[data-id="' + (parseInt(mid, 10) || 0) + '"]');
        if (node) markRecalledNode(node);
      });
      var now = Math.floor(Date.now() / 1000);
      box.querySelectorAll('.cb-chat__act--recall').forEach(function (b) {
        var ep = parseInt(b.getAttribute('data-created'), 10) || 0;
        if (ep && now - ep > 120) { b.remove(); }
      });
    }
    /* ---- 表情中文名提示（鼠标悬停或手机上点一下消息里的表情） ---- */
    var emojiTip = document.createElement('div');
    emojiTip.className = 'cb-emoji-tip';
    emojiTip.hidden = true;
    document.body.appendChild(emojiTip);
    var tipTimer = null;
    // 气泡内容：中文名 + 原始字符（方便学习或复制）；note 为「已复制」等附加提示
    function showEmojiTip(el, note, autoHide) {
      var name = el.getAttribute('data-emoji-name') || '';
      var ch = el.getAttribute('data-emoji-char') || el.getAttribute('alt') || '';
      var src = el.getAttribute('src') || '';
      if (!name && !ch) { return; }
      emojiTip.textContent = '';
      if (note) {
        var n = document.createElement('span');
        n.className = 'cb-emoji-tip__note';
        n.textContent = note;
        emojiTip.appendChild(n);
      }
      if (name) {
        var nm = document.createElement('span');
        nm.className = 'cb-emoji-tip__name';
        nm.textContent = name;
        emojiTip.appendChild(nm);
      }
      // 气泡里的字符图标直接用消息里同一张图片，保证与气泡内显示一致
      if (src) {
        var ci = document.createElement('img');
        ci.className = 'cb-emoji-tip__char';
        ci.src = src;
        ci.alt = ch;
        ci.draggable = false;
        emojiTip.appendChild(ci);
      } else if (ch) {
        var cc = document.createElement('span');
        cc.className = 'cb-emoji-tip__char';
        cc.textContent = ch;
        emojiTip.appendChild(cc);
      }
      emojiTip.hidden = false;
      var r = el.getBoundingClientRect();
      var tw = emojiTip.offsetWidth;
      var th = emojiTip.offsetHeight;
      var left = Math.min(Math.max(6, r.left + r.width / 2 - tw / 2), window.innerWidth - tw - 6);
      var top = r.top - th - 6;
      if (top < 6) { top = r.bottom + 6; }
      emojiTip.style.left = Math.round(left) + 'px';
      emojiTip.style.top = Math.round(top) + 'px';
      clearTimeout(tipTimer);
      if (autoHide) {
        tipTimer = setTimeout(function () { emojiTip.hidden = true; }, 1800);
      }
    }
    function hideEmojiTip() {
      clearTimeout(tipTimer);
      emojiTip.hidden = true;
    }
    // 复制文字：优先 Clipboard API，http 环境降级 execCommand
    function copyEmojiText(text, done) {
      if (!text) { done(false); return; }
      function fallback() {
        try {
          var ta = document.createElement('textarea');
          ta.value = text;
          ta.setAttribute('readonly', '');
          ta.style.position = 'fixed';
          ta.style.left = '-9999px';
          document.body.appendChild(ta);
          ta.select();
          var ok = false;
          try { ok = document.execCommand('copy'); } catch (x) {}
          ta.remove();
          done(!!ok);
        } catch (x) { done(false); }
      }
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(function () { done(true); }, fallback);
      } else {
        fallback();
      }
    }
    // 用事件委托挂在 document 上：消息区、左侧会话预览、轮询新增的消息都生效
    document.addEventListener('mouseover', function (e) {
      var el = e.target.closest ? e.target.closest('.cb-emoji-inline') : null;
      if (el) { showEmojiTip(el, '', false); }
    });
    document.addEventListener('mouseout', function (e) {
      var el = e.target.closest ? e.target.closest('.cb-emoji-inline') : null;
      if (el) { hideEmojiTip(); }
    });
    // 点击表情：自动复制对应字符，并提示「已复制 + 名称 + 字符」（手机端点一下同样生效）
    document.addEventListener('click', function (e) {
      var el = e.target.closest ? e.target.closest('.cb-emoji-inline') : null;
      if (!el) { return; }
      // 输入框里的表情仅用于定位光标，不触发复制提示
      if (el.closest && el.closest('.cb-chat__editor')) { return; }
      var ch = el.getAttribute('data-emoji-char') || el.getAttribute('alt') || '';
      copyEmojiText(ch, function (ok) {
        showEmojiTip(el, ok ? '<?= L('已复制') ?>' : '<?= L('复制失败，请长按复制') ?>', true);
      });
    });
    document.addEventListener('pointerdown', function (e) {
      if (!e.target.closest || !e.target.closest('.cb-emoji-inline')) { hideEmojiTip(); }
    }, true);

    /* ---- 轮询拉新消息（页面不可见时暂停，省请求） ---- */
    var timer = null;
    var busy = false;
    function poll() {
      if (!box || !id || busy || document.hidden) { return; }
      busy = true;
      var pollUrl = '<?= h(cb_url_mode() === 'query' ? site_base() . '/?r=api/chat/poll' : site_base() . '/api/chat/poll') ?>'
        + (<?= cb_url_mode() === 'query' ? 'true' : 'false' ?> ? '&' : '?')
        + 'scope=' + encodeURIComponent(scope) + '&id=' + id + '&after=' + lastId;
      fetch(pollUrl, {
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          busy = false;
          var pdata = (res && res.data) ? res.data : {};
          var list = pdata.messages || [];
          list.forEach(function (m) { appendMessage(m); });
          syncMessageStates(pdata);
        })
        .catch(function () { busy = false; });
    }
    if (id) {
      timer = setInterval(poll, pollMs);
      document.addEventListener('visibilitychange', function () {
        if (!document.hidden) { poll(); }
      });
    }

    /* ---- 富文本输入区：表情与消息气泡、表情面板统一使用 static/emoji 图标 ---- */
    var EMOJI_MAP = {};
    var EMOJI_KEY_MAX = 1;
    (function () {
      for (var i = 0; i < EMOJI_DATA.length; i++) {
        var it = EMOJI_DATA[i];
        if (it && it[0]) {
          EMOJI_MAP[it[0]] = it;
          if (it[0].length > EMOJI_KEY_MAX) { EMOJI_KEY_MAX = it[0].length; }
        }
      }
    })();
    var savedRange = null;

    function nodePlainText(node) {
      if (node.nodeType === 3) { return node.nodeValue; }
      if (node.nodeName === 'IMG') { return node.getAttribute('data-emoji-char') || ''; }
      if (node.nodeName === 'BR') { return ''; }
      var out = '';
      for (var i = 0; i < node.childNodes.length; i++) { out += nodePlainText(node.childNodes[i]); }
      return out;
    }
    // 编辑区纯文本：文本节点直接拼接，表情图片还原成原始字符
    function editorPlainText(el) {
      if (!el) { return ''; }
      return nodePlainText(el).replace(/\u00a0/g, ' ');
    }
    function emojiItemAt(text, pos) {
      for (var l = Math.min(EMOJI_KEY_MAX, text.length - pos); l >= 1; l--) {
        var sub = text.substr(pos, l);
        if (EMOJI_MAP[sub]) { return EMOJI_MAP[sub]; }
      }
      return null;
    }
    function parseEmojiText(text) {
      var parts = [];
      var buf = '';
      for (var i = 0; i < text.length; ) {
        var item = emojiItemAt(text, i);
        if (item) {
          if (buf) { parts.push({ text: buf }); buf = ''; }
          parts.push({ item: item });
          i += item[0].length;
        } else {
          buf += text.charAt(i);
          i++;
        }
      }
      if (buf) { parts.push({ text: buf }); }
      return parts;
    }
    function emojiImgNode(item) {
      var img = document.createElement('img');
      img.className = 'cb-emoji-inline';
      img.src = item[1];
      img.alt = item[0];
      img.setAttribute('data-emoji-char', item[0]);
      img.setAttribute('data-emoji-name', item[2] || '');
      img.title = (item[2] || '') + ' ' + item[0];
      img.setAttribute('draggable', 'false');
      return img;
    }
    function editorCaretOffset(el) {
      var sel = window.getSelection();
      if (!sel || !sel.rangeCount) { return editorPlainText(el).length; }
      var r = sel.getRangeAt(0);
      if (!el.contains(r.startContainer)) { return editorPlainText(el).length; }
      var pre = document.createRange();
      pre.selectNodeContents(el);
      try { pre.setEnd(r.startContainer, r.startOffset); } catch (x) { return editorPlainText(el).length; }
      return nodePlainText(pre.cloneContents()).replace(/\u00a0/g, ' ').length;
    }
    function setEditorCaret(el, offset) {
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
            if (remain <= len) {
              range.setStart(c, remain);
              range.collapse(true);
              done = true;
              return;
            }
            remain -= len;
          } else if (c.nodeName === 'IMG') {
            var gl = (c.getAttribute('data-emoji-char') || '').length || 1;
            if (remain <= gl) {
              if (remain === 0) { range.setStartBefore(c); } else { range.setStartAfter(c); }
              range.collapse(true);
              done = true;
              return;
            }
            remain -= gl;
          } else if (c.nodeType === 1) {
            walk(c);
          }
        }
      }
      walk(el);
      if (!done) {
        range.selectNodeContents(el);
        range.collapse(false);
      }
      var sel = window.getSelection();
      if (sel) {
        sel.removeAllRanges();
        sel.addRange(range);
      }
      return range.cloneRange();
    }
    function saveEditorRange(el) {
      var sel = window.getSelection();
      if (!sel || !sel.rangeCount) { return; }
      var r = sel.getRangeAt(0);
      if (el.contains(r.commonAncestorContainer)) { savedRange = r.cloneRange(); }
    }
    // 把编辑区文本里的表情字符替换成 <img>（与消息气泡同一套 static/emoji 图标）
    function decorateEditor(el) {
      if (!el) { return; }
      var text = editorPlainText(el);
      var parts = parseEmojiText(text);
      var hasEmoji = false;
      for (var i = 0; i < parts.length; i++) {
        if (parts[i].item) { hasEmoji = true; break; }
      }
      if (!hasEmoji) { return; }
      var caret = editorCaretOffset(el);
      var frag = document.createDocumentFragment();
      for (var j = 0; j < parts.length; j++) {
        if (parts[j].item) { frag.appendChild(emojiImgNode(parts[j].item)); }
        else { frag.appendChild(document.createTextNode(parts[j].text)); }
      }
      el.innerHTML = '';
      el.appendChild(frag);
      savedRange = setEditorCaret(el, caret);
    }
    function insertTextAtSelection(el, text) {
      var sel = window.getSelection();
      var range = (sel && sel.rangeCount) ? sel.getRangeAt(0) : null;
      if (!range || !el.contains(range.commonAncestorContainer)) {
        range = document.createRange();
        range.selectNodeContents(el);
        range.collapse(false);
      } else {
        range = range.cloneRange();
      }
      range.deleteContents();
      var tn = document.createTextNode(text);
      range.insertNode(tn);
      range.setStartAfter(tn);
      range.collapse(true);
      if (sel) { sel.removeAllRanges(); sel.addRange(range); }
    }
    function insertEmojiAtCaret(el, item) {
      if (!el || !item) { return; }
      var img = emojiImgNode(item);
      el.focus();
      var sel = window.getSelection();
      var range = savedRange ? savedRange.cloneRange() : null;
      if (!range || !el.contains(range.commonAncestorContainer)) {
        range = document.createRange();
        range.selectNodeContents(el);
        range.collapse(false);
      }
      range.deleteContents();
      range.insertNode(img);
      range.setStartAfter(img);
      range.collapse(true);
      if (sel) { sel.removeAllRanges(); sel.addRange(range); }
      savedRange = range.cloneRange();
    }
    function setEditorPlainText(el, text) {
      if (!el) { return; }
      el.innerHTML = '';
      if (text) { el.appendChild(document.createTextNode(text)); }
      el.focus();
      savedRange = setEditorCaret(el, text ? text.length : 0);
      decorateEditor(el);
      saveEditorRange(el);
    }
    function bindEditor(el) {
      if (!el) { return; }
      var composing = false;
      function handleChange() {
        if (editorPlainText(el) === '') {
          if (el.innerHTML !== '') { el.innerHTML = ''; }
          savedRange = null;
          return;
        }
        decorateEditor(el);
        saveEditorRange(el);
      }
      el.addEventListener('compositionstart', function () { composing = true; });
      el.addEventListener('compositionend', function () {
        composing = false;
        handleChange();
      });
      el.addEventListener('input', function () {
        if (composing) { return; }
        handleChange();
      });
      el.addEventListener('beforeinput', function (e) {
        if (e.inputType === 'insertParagraph' || e.inputType === 'insertLineBreak') { e.preventDefault(); }
      });
      // 粘贴统一按纯文本处理（换行转空格），随后自动把表情转成图片
      el.addEventListener('paste', function (e) {
        var cd = e.clipboardData || window.clipboardData;
        if (!cd) { return; }
        e.preventDefault();
        var text = (cd.getData('text/plain') || '').replace(/\r?\n+/g, ' ');
        if (!text) { return; }
        insertTextAtSelection(el, text);
        handleChange();
      });
      el.addEventListener('drop', function (e) { e.preventDefault(); });
      el.addEventListener('keyup', function () { saveEditorRange(el); });
      el.addEventListener('mouseup', function () { saveEditorRange(el); });
      el.addEventListener('focus', function () { saveEditorRange(el); });
      el.addEventListener('blur', function () { saveEditorRange(el); });
    }

    /* ---- 发送（Ajax，不刷新页面） ---- */
    if (form) {
      var input = form.querySelector('.cb-chat__editor');
      bindEditor(input);
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!input) return;
        var val = editorPlainText(input).trim();
        if (!val) return;
        var maxLen = parseInt(input.getAttribute('data-maxlength'), 10) || 2000;
        if (val.length > maxLen) { val = val.slice(0, maxLen); }
        var body = new FormData(form);
        body.set('content', val);
        fetch(form.getAttribute('action'), {
          method: 'POST', body: body, credentials: 'same-origin',
          headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
          .then(function (r) { return r.json(); })
          .then(function (res) {
            if (!res || !res.ok) { (window.cbAlert || window.alert)((res && res.msg) || '发送失败'); return; }
            // 立即把刚发的消息显示出来，避免用户误以为没发送成功
            var newId = (res.data && res.data.id) || 0;
            appendMessage({
              id: newId,
              user_id: uid,
              from_id: uid,
              content: val,
              avatar: '<?= h(avatar_url($current_user ?? ['avatar' => ''])) ?>',
              created_at: '<?= date('Y-m-d H:i:s') ?>',
              can_recall: true
            });
            input.innerHTML = '';
            savedRange = null;
            input.focus();
            // 轮询可能被 busy 拦住，稍后再拉一次以校正服务端数据
            setTimeout(poll, 300);
          })
          .catch(function () { (window.cbAlert || window.alert)('网络异常，请重试'); });
      });
      if (input) {
        input.addEventListener('keydown', function (e) {
          // 输入法组合中的 Enter 用于确认候选词，不能当发送
          if (e.isComposing || e.keyCode === 229) { return; }
          if (e.key === 'Enter') {
            e.preventDefault();
            form.dispatchEvent(new Event('submit', { cancelable: true }));
          }
        });
      }

      /* 表情面板 */
      var emojiBtn = form.querySelector('[data-chat-emoji]');
      var emojiPanel = form.querySelector('.cb-chat__emoji-panel');
      if (emojiBtn && emojiPanel) {
        emojiBtn.addEventListener('click', function (e) {
          e.preventDefault();
          emojiPanel.hidden = !emojiPanel.hidden;
        });
        // 悬停表情时在面板底部显示中文名称
        var emojiLabel = emojiPanel.querySelector('[data-emoji-label]');
        var emojiLabelTip = emojiLabel ? emojiLabel.textContent : '';
        emojiPanel.addEventListener('mouseover', function (e) {
          var b = e.target.closest('[data-emoji]');
          if (emojiLabel && b) {
            emojiLabel.textContent = b.getAttribute('data-emoji-name') || b.getAttribute('title') || '';
          }
        });
        emojiPanel.addEventListener('mouseleave', function () {
          if (emojiLabel) { emojiLabel.textContent = emojiLabelTip; }
        });
        emojiPanel.addEventListener('click', function (e) {
          var b = e.target.closest('[data-emoji]');
          if (!b) return;
          e.preventDefault();
          if (!input) return;
          insertEmojiAtCaret(input, EMOJI_MAP[b.getAttribute('data-emoji')]);
        });
        document.addEventListener('click', function (e) {
          if (!form.contains(e.target)) { emojiPanel.hidden = true; }
        });
      }

      /* 发送图片：先上传，再把图片以 [图片] 链接随消息发出 */
      var imgBtn = form.querySelector('[data-chat-image]');
      var imgFile = form.querySelector('.cb-chat__image-file');
      if (imgBtn && imgFile) {
        imgBtn.addEventListener('click', function (e) { e.preventDefault(); imgFile.click(); });
        imgFile.addEventListener('change', function () {
          var f = imgFile.files && imgFile.files[0];
          if (!f) return;
          if (f.type.indexOf('image/') !== 0) { (window.cbAlert || window.alert)('<?= L('请选择图片文件') ?>'); return; }
          var data = new FormData();
          data.append('file', f);
          data.append('_csrf', window.CB_CSRF || '');
          data.append('space', 'shared');
          var oldBtn = imgBtn.textContent;
          imgBtn.disabled = true;
          fetch('<?= h(url('user/attachments/upload')) ?>', {
            method: 'POST', body: data, credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
          })
            .then(function (r) { return r.json(); })
            .then(function (res) {
              imgBtn.disabled = false;
              imgFile.value = '';
              if (!res || !res.ok || !res.data || !res.data.url) {
                (window.cbAlert || window.alert)((res && res.msg) || '<?= L('上传失败') ?>'); return;
              }
              // 把图片以 Markdown 放入输入框并立即发送
              if (input) { setEditorPlainText(input, '![<?= L('图片') ?>](' + res.data.url + ')'); }
              form.dispatchEvent(new Event('submit', { cancelable: true }));
            })
            .catch(function () { imgBtn.disabled = false; imgFile.value = ''; (window.cbAlert || window.alert)('<?= L('上传失败') ?>'); });
        });
      }
    }

    /* ---- 建群 ---- */
    function pushCreate(body) {
      fetch('<?= h(url('chat/create')) ?>', {
        method: 'POST', body: body, credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (!res || !res.ok) { (window.cbAlert || window.alert)((res && res.msg) || '创建失败'); return; }
          location.href = (res.data && res.data.url) || '<?= h(url('chat')) ?>';
        })
        .catch(function () { (window.cbAlert || window.alert)('网络异常'); });
    }
    function createGroup() {
      if (!window.CB || !CB.modal) { legacyCreate(); return; }
      CB.modal('<?= L('创建群聊') ?>', '<form id="cb-cg-form">'
        + '<input class="cb-modal-input" name="name" placeholder="<?= L('群名称（最多 60 字）') ?>" maxlength="60" required>'
        + '<input class="cb-modal-input" name="notice" placeholder="<?= L('群公告（可留空）') ?>" maxlength="255">'
        + '<label style="display:flex;gap:8px;align-items:center;margin-top:10px"><input type="checkbox" name="is_open" value="1" checked> <?= L('公开群（可在「可加入的公开群」申请加入）') ?></label>'
        + '</form>', [{label: '取消'}, {label: '创建', primary: true, onClick: function (close) {
          var f = document.getElementById('cb-cg-form');
          if (!f.name.value.trim()) { (window.cbAlert || window.alert)('请填写群名称'); return; }
          var body = new FormData();
          body.append('name', f.name.value.trim());
          body.append('notice', f.notice.value.trim());
          if (f.is_open.checked) { body.append('is_open', '1'); }
          body.append('_csrf', CB_CSRF);
          close();
          pushCreate(body);
        }}]);
    }
    function legacyCreate() {
      var name = prompt('群名称（最多 60 字）');
      if (!name) return;
      var notice = prompt('群公告（可留空）', '') || '';
      var open = confirm('设为公开群？附近的人可以直接加入。（取消 = 私有群）');
      var body = new FormData();
      body.append('name', name);
      body.append('notice', notice);
      if (open) { body.append('is_open', '1'); }
      body.append('_csrf', (window.CB_CSRF || (document.querySelector('input[name="_csrf"]') || {}).value || ''));
      pushCreate(body);
    }
    var cg = document.getElementById('btn-create-group');
    if (cg) { cg.addEventListener('click', createGroup); }

    // 会话 / 附近的人整行点击进入聊天；昵称与头像仍是独立链接，优先进入个人资料页
    document.addEventListener('click', function (e) {
      if (e.target.closest('a,button,input,textarea,select,label')) return;
      var row = e.target.closest('[data-chat-href]');
      if (!row) return;
      location.href = row.getAttribute('data-chat-href');
    });

    document.addEventListener('click', function (e) {
      var el = e.target.closest('[data-act]');
      if (!el) return;
      var act = el.getAttribute('data-act');
      // 群聊页按钮可能没写 data-id，兜底用当前会话的群 id
      var gid = parseInt(el.getAttribute('data-id'), 10) || id || 0;
      var csrf = (window.CB_CSRF || (document.querySelector('input[name="_csrf"]') || {}).value || '');

      function toast(msg) {
        if (!msg) { return; }
        if (window.CB && CB.toast) { CB.toast(msg); }
      }
      function post(u, extra, onOk) {
        var body = new FormData();
        body.append('_csrf', csrf);
        if (extra) { Object.keys(extra).forEach(function (k) { body.append(k, extra[k]); }); }
        fetch(u, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
          .then(function (r) { return r.json(); })
          .then(function (res) {
            if (!res || !res.ok) { (window.cbAlert || window.alert)((res && res.msg) || '操作失败'); return; }
            if (onOk) { onOk(res); return; }
            toast(res.msg);
            if (res.data && res.data.url) { location.href = res.data.url; } else { setTimeout(function () { location.reload(); }, 400); }
          })
          .catch(function () { (window.cbAlert || window.alert)('网络异常，请重试'); });
      }

      if (act === 'report') {
        var rtype = el.getAttribute('data-type');
        var rid = parseInt(el.getAttribute('data-id'), 10) || 0;
        if (!rid) return;
        var openReportModal = function () {
          // 举报原因按类型取后台配置（后台「举报审核 → 举报原因设置」可改，实时拉取）
          var reasonMap = window.CB_REPORT_REASONS || {};
          var reasons = reasonMap[rtype] || reasonMap.pm || ['其他'];
          var optsHtml = reasons.map(function (r, i) {
            var safe = String(r).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;');
            return '<label class="cb-report-opt"><input type="radio" name="cb-report-reason" value="' + safe + '"' + (i === 0 ? ' checked' : '') + '> ' + safe + '</label>';
          }).join('');
          var bodyHtml = '<div class="cb-report-form"><div class="text-sm" style="margin-bottom:8px"><?= L('请选择举报理由') ?></div>'
            + optsHtml
            + '<textarea class="cb-input" name="cb-report-detail" rows="2" placeholder="<?= L('补充说明（选填）') ?>" style="width:100%;margin-top:10px"></textarea></div>';
          var submitReport = function (close) {
            var picked = document.querySelector('.cb-report-form input[name="cb-report-reason"]:checked');
            var reason = picked ? picked.value : (reasons[0] || '其他');
            var detailEl = document.querySelector('.cb-report-form textarea[name="cb-report-detail"]');
            var fd = new FormData();
            fd.append('type', rtype);
            fd.append('id', rid);
            fd.append('reason', reason);
            fd.append('detail', detailEl ? detailEl.value : '');
            fd.append('_csrf', csrf);
            fetch('<?= h(url('chat/report')) ?>', {
              method: 'POST', body: fd, credentials: 'same-origin',
              headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
              .then(function (r) { return r.json(); })
              .then(function (res) {
                close();
                if (!res || !res.ok) { (window.cbAlert || window.alert)((res && res.msg) || '<?= L('举报失败') ?>'); return; }
                if (window.CB && CB.toast) { CB.toast(res.msg || '<?= L('举报已提交') ?>'); }
              })
              .catch(function () { close(); (window.cbAlert || window.alert)('<?= L('网络异常，请重试') ?>'); });
          };
          if (window.CB && CB.modal) {
            CB.modal('<?= L('举报消息') ?>', bodyHtml, [{ label: '<?= L('取消') ?>' }, { label: '<?= L('提交举报') ?>', primary: true, onClick: submitReport }]);
          } else {
            var reason = prompt('<?= L('举报理由') ?>：' + reasons.join(' / '), reasons[0]) || '';
            if (reason) {
              var fd = new FormData();
              fd.append('type', rtype); fd.append('id', rid); fd.append('reason', reason); fd.append('_csrf', csrf);
              fetch('<?= h(url('chat/report')) ?>', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.json(); })
                .then(function (res) { (window.cbAlert || window.alert)((res && res.msg) || '<?= L('举报已提交') ?>'); });
            }
          }
        };
        // 打开举报框前实时拉取后台最新举报原因（不缓存），保证无需刷新页面即可看到最新配置
        var reasonApi = window.CB_API_BASE || (window.CB_SITE_URL || '/');
        fetch(reasonApi + 'api/report-reasons', {
          credentials: 'same-origin', cache: 'no-store',
          headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(function (r) { return r.json(); }).then(function (res) {
          if (res && res.ok && res.data && res.data.reasons) { window.CB_REPORT_REASONS = res.data.reasons; }
        }).catch(function () {}).then(openReportModal);
      }
      else if (act === 'recall') {
        var rscope = el.getAttribute('data-scope') || scope;
        var rid = parseInt(el.getAttribute('data-id'), 10) || 0;
        if (!rid) return;
        post('<?= h(url('chat/recall')) ?>', { id: rid, scope: rscope }, function (res) {
          var node = box && box.querySelector('.cb-chat__msg[data-id="' + rid + '"]');
          if (node) markRecalledNode(node);
          toast((res && res.msg) || '<?= L('已撤回') ?>');
        });
      }
      else if (act === 'delete-msg') {
        var dscope = el.getAttribute('data-scope') || scope;
        var did = parseInt(el.getAttribute('data-id'), 10) || 0;
        if (!did) return;
        var doDelete = function () {
          post('<?= h(url('chat/delete')) ?>', { id: did, scope: dscope }, function (res) {
            var node = box && box.querySelector('.cb-chat__msg[data-id="' + did + '"]');
            if (node) node.remove();
            toast((res && res.msg) || '<?= L('已删除') ?>');
          });
        };
        if (window.cbConfirm) { window.cbConfirm('<?= L('确定删除这条消息？删除后将无法恢复') ?>', doDelete); }
        else if (window.confirm('<?= L('确定删除这条消息？删除后将无法恢复') ?>')) { doDelete(); }
      }
      else if (act === 'create-group') { createGroup(); }
      else if (act === 'join-group') {
        // 加入公开群：成功后就地把按钮改成「审核中」，不再整页刷新导致看起来没反应
        post('<?= h(url('chat/join/')) ?>' + gid, null, function (res) {
          toast(res.msg || '已提交申请，等待群主同意');
          el.disabled = true;
          el.removeAttribute('data-act');
          el.className = 'cb-badge';
          el.textContent = '审核中';
        });
      }
      else if (act === 'leave-group') {
        (window.cbConfirm || window.confirm)('确定退出该群？', function () { post('<?= h(url('chat/leave/')) ?>' + gid); });
      } else if (act === 'members') {
        var list = <?= json_encode(array_map(static function ($m) {
            $nm = trim((string)($m['nickname'] ?? '')) !== '' ? (string)$m['nickname'] : (string)($m['username'] ?? '');
            if ($nm === '') { $nm = '用户#' . (int)$m['user_id']; }
            return [
                'name' => $nm,
                'url' => url('user/' . (int)$m['user_id']),
                'role' => (int)$m['role'] === 2 ? L('群主') : ((int)$m['role'] === 1 ? L('管理员') : ''),
            ];
        }, $group_members ?? []), JSON_UNESCAPED_UNICODE) ?>;
        var html = list.length
          ? '<div class="cb-member-list">' + list.map(function (m) {
              return '<a class="cb-member-item" href="' + m.url + '">' + m.name + (m.role ? ' <span class="text-xs text-muted">' + m.role + '</span>' : '') + '</a>';
            }).join('') + '</div>'
          : '<div class="cb-empty" style="padding:16px">暂无成员</div>';
        (window.CB && CB.modal) ? CB.modal('<?= L('群成员') ?>', html, [{ label: '<?= L('关闭') ?>', primary: true }]) : (window.cbAlert || window.alert)(html);
      } else if (act === 'requests') {
        fetch('<?= h(url('api/chat/requests/')) ?>' + gid, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
          .then(function (r) { return r.json(); })
          .then(function (res) {
            if (!res || !res.ok) { (window.cbAlert || window.alert)((res && res.msg) || '加载申请失败'); return; }
            var rows = res.data || [];
            if (!rows.length) { (window.cbAlert || window.alert)('暂无待处理的申请'); return; }
            var html = '<div class="cb-member-list">' + rows.map(function (m) {
              return '<div class="cb-member-item" data-req="' + m.id + '"><a href="' + m.url + '">' + m.username + '</a>'
                + '<span class="cb-req-actions"><button class="cb-btn sm primary" data-req-act="1">通过</button>'
                + '<button class="cb-btn sm" data-req-act="0">拒绝</button></span></div>';
            }).join('') + '</div>';
            if (window.CB && CB.modal) { CB.modal('<?= L('入群申请') ?>', html, [{ label: '<?= L('关闭') ?>', primary: true }]); }
            else { (window.cbAlert || window.alert)(html); }
          });
      }
    });

    /* ---- 处理入群申请 ---- */
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-req-act]');
      if (!b) return;
      var row = b.closest('[data-req]');
      if (!row) return;
      var rid = row.getAttribute('data-req');
      var body = new FormData();
      body.append('_csrf', (window.CB_CSRF || (document.querySelector('input[name="_csrf"]') || {}).value || ''));
      body.append('approve', b.getAttribute('data-req-act'));
      fetch('<?= h(url('chat/request/')) ?>' + rid, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (!res || !res.ok) { (window.cbAlert || window.alert)((res && res.msg) || '操作失败'); return; }
          row.remove();
          if (window.CB && CB.toast) { CB.toast(res.msg || '操作成功'); }
        });
    });

    /* ---- 附近的人开关 ---- */
    var chk = document.getElementById('chk-discover');
    if (chk) {
      chk.addEventListener('change', function () {
        var body = new FormData();
        body.append('_csrf', (window.CB_CSRF || (document.querySelector('input[name="_csrf"]') || {}).value || ''));
        if (chk.checked) { body.append('on', '1'); }
        fetch('<?= h(url('chat/discover')) ?>', {
          method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
          .then(function (r) { return r.json(); })
          .then(function (res) { if (res && res.msg) { (window.cbAlert || window.alert)(res.msg); } });
      });
    }
  })();
</script>
