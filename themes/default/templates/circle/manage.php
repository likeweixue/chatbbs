<?php
/** @var array $circle */
/** @var string $tab */
/** @var array $manage_stats */
/** @var bool $is_owner_admin */
/** @var array $members */
/** @var array $pending_requests */
/** @var array $content_threads */
/** @var array $recent_threads */
/** @var array $recent_members */

$cid = (int)$circle['id'];
$ownerId = (int)($circle['owner_id'] ?? 0);
$myId = (int)($current_user['id'] ?? 0);
$color = (string)($circle['color'] ?: '#4D698E');
$icon = circle_icon_url((string)($circle['icon'] ?? ''));
$isOpen = (int)($circle['is_open'] ?? 1) === 1;
$csrf = csrf_field();

$tabs = [
    'overview' => '概览',
    'profile' => '资料设置',
    'members' => '成员管理',
    'content' => '内容管理',
];
$presets = ['#4D698E', '#2563EB', '#7C3AED', '#DB2777', '#D93026', '#EA580C', '#16A34A', '#0D9488', '#475569', '#111827'];

/** 输出一个带 CSRF 的精简 POST 表单 */
$miniForm = function (string $action, array $hidden, string $label, string $btnClass = '', string $confirm = '') use ($csrf): void {
    echo '<form method="post" action="' . h(url($action)) . '" style="margin:0"'
        . ($confirm !== '' ? ' data-confirm="' . h($confirm) . '"' : '') . '>';
    echo $csrf;
    foreach ($hidden as $k => $v) {
        echo '<input type="hidden" name="' . h((string)$k) . '" value="' . h((string)$v) . '">';
    }
    echo '<button class="cb-btn sm' . ($btnClass !== '' ? ' ' . $btnClass : '') . '" type="submit">' . h($label) . '</button></form>';
};
?>
<div class="cb-mgmt">
  <aside class="cb-mgmt__side">
    <a class="cb-mgmt__back" href="<?= h(url('circle/' . $cid)) ?>">← <?= L('返回圈子') ?></a>
    <div class="cb-mgmt__circle">
      <div class="cb-circle-card__icon" style="background:<?= h($color) ?>">
        <?php if ($icon !== ''): ?>
          <img src="<?= h($icon) ?>" alt="">
        <?php else: ?>
          <?= h(str_cut((string)$circle['name'], 1)) ?>
        <?php endif; ?>
      </div>
      <div style="min-width:0">
        <b><?= h((string)$circle['name']) ?></b>
        <span class="text-xs text-muted"><?= (int)$circle['member_count'] ?> <?= L('成员') ?></span>
      </div>
    </div>
    <nav class="cb-mgmt__nav">
      <?php foreach ($tabs as $k => $label): ?>
        <a class="<?= $tab === $k ? 'active' : '' ?>" href="<?= h(url('circle/' . $cid . '/manage?tab=' . $k)) ?>">
          <span><?= L($label) ?></span>
          <?php if ($k === 'members' && (int)$manage_stats['requests'] > 0): ?>
            <em class="cb-mgmt__dot"><?= (int)$manage_stats['requests'] ?></em>
          <?php elseif ($k === 'content' && (int)$manage_stats['pending_threads'] > 0): ?>
            <em class="cb-mgmt__dot"><?= (int)$manage_stats['pending_threads'] ?></em>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <?php if (!$is_owner_admin): ?>
      <div class="cb-mgmt__note"><?= L('你以圈子管理员身份管理，资料与任命权限仅圈主可用。') ?></div>
    <?php endif; ?>
  </aside>

  <section class="cb-mgmt__main">
  <?php if ($tab === 'overview'): ?>
    <div class="cb-mgmt__head">
      <h2><?= L('圈子概览') ?></h2>
      <div class="cb-mgmt__actions">
        <a class="cb-btn sm" href="<?= h(url('circle/' . $cid)) ?>"><?= L('查看主页') ?></a>
        <a class="cb-btn sm primary" href="<?= h(url('circle/' . $cid . '/post')) ?>"><?= L('发帖') ?></a>
      </div>
    </div>
    <div class="cb-mgmt__stats">
      <div class="cb-mgmt__stat"><b><?= (int)$manage_stats['members'] ?></b><span><?= L('成员') ?></span></div>
      <div class="cb-mgmt__stat"><b><?= (int)$manage_stats['threads'] ?></b><span><?= L('帖子') ?></span></div>
      <div class="cb-mgmt__stat"><b><?= (int)$manage_stats['essence'] ?></b><span><?= L('精华') ?></span></div>
      <div class="cb-mgmt__stat <?= (int)$manage_stats['pending_threads'] > 0 ? 'warn' : '' ?>"><b><?= (int)$manage_stats['pending_threads'] ?></b><span><?= L('待审帖子') ?></span></div>
      <div class="cb-mgmt__stat <?= (int)$manage_stats['requests'] > 0 ? 'danger' : '' ?>"><b><?= (int)$manage_stats['requests'] ?></b><span><?= L('待审申请') ?></span></div>
    </div>
    <div class="cb-mgmt__grid2">
      <div class="cb-mgmt__card">
        <div class="cb-mgmt__card-head">
          <b><?= L('最新帖子') ?></b>
          <a href="<?= h(url('circle/' . $cid . '/manage?tab=content')) ?>"><?= L('全部') ?> →</a>
        </div>
        <?php if (empty($recent_threads)): ?>
          <div class="cb-mgmt__empty"><?= L('圈内还没有帖子') ?></div>
        <?php else: ?>
          <div class="cb-mlist">
            <?php foreach ($recent_threads as $t): ?>
              <div class="cb-crow">
                <div class="cb-crow__main">
                  <a class="cb-crow__title" href="<?= h(url('thread/' . (int)$t['id'])) ?>"><?= h((string)$t['title']) ?></a>
                  <div class="text-xs text-muted">
                    <?= h((string)($t['username'] ?? '')) ?> · <?= h(time_ago((string)$t['created_at'])) ?> · <?= (int)($t['replies'] ?? 0) ?> <?= L('回复') ?>
                  </div>
                </div>
                <span class="cb-crow__badges">
                  <?php if ((int)$t['status'] === 0): ?><span class="cb-chip warn"><?= L('待审核') ?></span><?php endif; ?>
                  <?php if ((int)($t['is_top'] ?? 0)): ?><span class="cb-chip"><?= L('置顶') ?></span><?php endif; ?>
                  <?php if ((int)($t['is_essence'] ?? 0)): ?><span class="cb-chip info"><?= L('精华') ?></span><?php endif; ?>
                  <?php if ((int)($t['is_closed'] ?? 0)): ?><span class="cb-chip"><?= L('已锁定') ?></span><?php endif; ?>
                </span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
      <div class="cb-mgmt__col">
        <div class="cb-mgmt__card">
          <div class="cb-mgmt__card-head">
            <b><?= L('待处理入圈申请') ?></b>
            <a href="<?= h(url('circle/' . $cid . '/manage?tab=members')) ?>"><?= L('成员管理') ?> →</a>
          </div>
          <?php if (empty($pending_requests)): ?>
            <div class="cb-mgmt__empty"><?= L('暂无待处理申请') ?></div>
          <?php else: ?>
            <div class="cb-mlist">
              <?php foreach ($pending_requests as $r): $ruid = (int)$r['user_id']; $rname = (string)($r['nickname'] ?: $r['username'] ?: ('UID ' . $ruid)); ?>
                <div class="cb-mrow">
                  <img class="cb-avatar cb-avatar-sm" src="<?= h(avatar_url(['avatar' => $r['avatar'] ?? ''])) ?>" alt="">
                  <div class="cb-mrow__main">
                    <a href="<?= h(url('user/' . $ruid)) ?>"><?= h($rname) ?></a>
                    <div class="text-xs text-muted"><?= h(time_ago((string)$r['created_at'])) ?><?= trim((string)($r['note'] ?? '')) !== '' ? ' · ' . h(str_cut((string)$r['note'], 30)) : '' ?></div>
                  </div>
                  <div class="cb-mrow__actions">
                    <?php $miniForm('circle/' . $cid . '/manage/request/approve', ['request_id' => (int)$r['id'], 'from' => 'overview'], L('通过'), 'primary'); ?>
                    <?php $miniForm('circle/' . $cid . '/manage/request/reject', ['request_id' => (int)$r['id'], 'from' => 'overview'], L('拒绝')); ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
        <div class="cb-mgmt__card">
          <div class="cb-mgmt__card-head"><b><?= L('最新成员') ?></b></div>
          <?php if (empty($recent_members)): ?>
            <div class="cb-mgmt__empty"><?= L('暂无成员') ?></div>
          <?php else: ?>
            <div class="cb-avatars-wrap">
              <?php foreach ($recent_members as $m): $mid = (int)$m['user_id']; ?>
                <a href="<?= h(url('user/' . $mid)) ?>" title="<?= h((string)($m['nickname'] ?: $m['username'] ?: ('UID ' . $mid))) ?>">
                  <img class="cb-avatar cb-avatar-md" src="<?= h(avatar_url(['avatar' => $m['avatar'] ?? ''])) ?>" alt="">
                </a>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

  <?php elseif ($tab === 'profile'): ?>
    <div class="cb-mgmt__head">
      <h2><?= L('资料设置') ?></h2>
      <div class="cb-mgmt__actions">
        <a class="cb-btn sm" href="<?= h(url('circle/' . $cid)) ?>"><?= L('查看主页') ?></a>
      </div>
    </div>
    <?php if (!$is_owner_admin): ?>
      <div class="cb-alert error" style="margin:0"><?= L('只有圈主可以修改圈子资料') ?></div>
    <?php else: ?>
      <form method="post" action="<?= h(url('circle/' . $cid . '/manage/profile')) ?>" class="cb-mgmt__form">
        <?= $csrf ?>
        <div class="cb-mgmt__card">
          <div class="cb-mgmt__card-head"><b><?= L('基础信息') ?></b></div>
          <div class="cb-field-row">
            <label for="mgmt-name"><?= L('圈子名称') ?></label>
            <input class="cb-input" id="mgmt-name" type="text" name="name" maxlength="80" required value="<?= h((string)$circle['name']) ?>">
          </div>
          <div class="cb-field-row">
            <label for="mgmt-desc"><?= L('圈子简介') ?></label>
            <textarea class="cb-input" id="mgmt-desc" name="description" rows="3" maxlength="5000" placeholder="<?= L('一句话介绍这个圈子是做什么的') ?>"><?= h((string)$circle['description']) ?></textarea>
          </div>
          <div class="cb-field-row">
            <label><?= L('圈子图标') ?></label>
            <?= imgpick_field('icon', $icon) ?>
          </div>
          <div class="cb-field-row">
            <label><?= L('主题色') ?></label>
            <div class="cb-color-picker" data-color-picker>
              <?php foreach ($presets as $p): ?>
                <button type="button" class="cb-color-dot<?= strcasecmp($color, $p) === 0 ? ' on' : '' ?>" style="background:<?= h($p) ?>" data-color="<?= h($p) ?>" aria-label="<?= h($p) ?>"></button>
              <?php endforeach; ?>
              <input class="cb-color-input" type="color" name="color" value="<?= h($color) ?>" aria-label="<?= L('自定义颜色') ?>">
            </div>
          </div>
        </div>

        <div class="cb-mgmt__card">
          <div class="cb-mgmt__card-head"><b><?= L('加入与公告') ?></b></div>
          <div class="cb-field-row">
            <label><?= L('加入方式') ?></label>
            <div class="cb-radio-cards">
              <label>
                <input type="radio" name="is_open" value="1" <?= $isOpen ? 'checked' : '' ?>>
                <span><b><?= L('开放加入') ?></b><small><?= L('成员可直接加入圈子') ?></small></span>
              </label>
              <label>
                <input type="radio" name="is_open" value="0" <?= !$isOpen ? 'checked' : '' ?>>
                <span><b><?= L('申请审核') ?></b><small><?= L('需圈主或管理员批准后才能加入') ?></small></span>
              </label>
            </div>
          </div>
          <div class="cb-field-row">
            <label for="mgmt-notice"><?= L('圈子公告') ?></label>
            <textarea class="cb-input" id="mgmt-notice" name="notice" rows="2" maxlength="500" placeholder="<?= L('显示在圈子主页顶部，例如活动通知') ?>"><?= h((string)($circle['notice'] ?? '')) ?></textarea>
          </div>
          <div class="cb-field-row">
            <label for="mgmt-rules"><?= L('入圈须知 / 圈规') ?></label>
            <textarea class="cb-input" id="mgmt-rules" name="rules" rows="5" maxlength="5000" placeholder="<?= L('成员加入前需要了解的内容，会展示在圈子主页') ?>"><?= h((string)($circle['rules'] ?? '')) ?></textarea>
          </div>
        </div>
        <div class="cb-mgmt__save-bar">
          <button class="cb-btn primary" type="submit"><?= L('保存资料') ?></button>
        </div>
      </form>

      <div class="cb-mgmt__card cb-mgmt__danger">
        <div class="cb-mgmt__card-head"><b><?= L('危险操作') ?></b></div>
        <p class="text-sm text-muted" style="margin:0 0 10px"><?= L('解散后圈子成员关系与圈内帖子将被清理，操作不可恢复。') ?></p>
        <?php $miniForm('circle/' . $cid . '/dissolve', [], L('解散圈子'), 'danger', L('解散圈子后无法恢复，确定继续？')); ?>
      </div>
    <?php endif; ?>

  <?php elseif ($tab === 'members'): ?>
    <div class="cb-mgmt__head">
      <h2><?= L('成员管理') ?> <small class="text-muted">（<?= count($members) ?>）</small></h2>
      <div class="cb-mgmt__search">
        <input class="cb-input" type="search" placeholder="<?= L('搜索昵称 / 用户名') ?>" data-filter="mgmt-members" aria-label="<?= L('搜索成员') ?>">
      </div>
    </div>

    <?php if (!empty($pending_requests)): ?>
      <div class="cb-mgmt__card">
        <div class="cb-mgmt__card-head">
          <b><?= L('待审核申请') ?></b>
          <span class="cb-chip warn"><?= count($pending_requests) ?> <?= L('条') ?></span>
        </div>
        <div class="cb-mlist" data-list="mgmt-members">
          <?php foreach ($pending_requests as $r): $ruid = (int)$r['user_id']; $rname = (string)($r['nickname'] ?: $r['username'] ?: ('UID ' . $ruid)); ?>
            <div class="cb-mrow" data-name="<?= h(mb_strtolower($rname . ' ' . (string)($r['username'] ?? ''))) ?>">
              <img class="cb-avatar cb-avatar-sm" src="<?= h(avatar_url(['avatar' => $r['avatar'] ?? ''])) ?>" alt="">
              <div class="cb-mrow__main">
                <a href="<?= h(url('user/' . $ruid)) ?>"><?= h($rname) ?></a>
                <div class="text-xs text-muted"><?= L('申请加入') ?> · <?= h(time_ago((string)$r['created_at'])) ?><?= trim((string)($r['note'] ?? '')) !== '' ? ' · ' . h(str_cut((string)$r['note'], 40)) : '' ?></div>
              </div>
              <span class="cb-role"><?= L('待审核') ?></span>
              <div class="cb-mrow__actions">
                <?php $miniForm('circle/' . $cid . '/manage/request/approve', ['request_id' => (int)$r['id'], 'from' => 'members'], L('通过'), 'primary'); ?>
                <?php $miniForm('circle/' . $cid . '/manage/request/reject', ['request_id' => (int)$r['id'], 'from' => 'members'], L('拒绝')); ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <div class="cb-mgmt__card">
      <div class="cb-mgmt__card-head"><b><?= L('全部成员') ?></b></div>
      <?php if (empty($members)): ?>
        <div class="cb-mgmt__empty"><?= L('暂无成员') ?></div>
      <?php else: ?>
        <div class="cb-mlist" data-list="mgmt-members">
          <?php foreach ($members as $m):
            $mid = (int)$m['user_id'];
            $isOwner = $mid === $ownerId || (int)($m['role'] ?? 0) === 1;
            $isAdminMember = !$isOwner && (int)($m['role'] ?? 0) >= 2;
            $mname = (string)($m['nickname'] ?: $m['username'] ?: ('UID ' . $mid));
            $musername = (string)($m['username'] ?? '');
          ?>
            <div class="cb-mrow" data-name="<?= h(mb_strtolower($mname . ' ' . $musername)) ?>">
              <img class="cb-avatar cb-avatar-sm" src="<?= h(avatar_url(['avatar' => $m['avatar'] ?? ''])) ?>" alt="">
              <div class="cb-mrow__main">
                <a href="<?= h(url('user/' . $mid)) ?>"><?= h($mname) ?></a>
                <div class="text-xs text-muted">@<?= h($musername) ?><?= !empty($m['joined_at']) ? ' · ' . L('加入于') . ' ' . h(time_ago((string)$m['joined_at'])) : '' ?></div>
              </div>
              <span class="cb-role <?= $isOwner ? 'owner' : ($isAdminMember ? 'admin' : '') ?>"><?= $isOwner ? L('圈主') : ($isAdminMember ? L('管理员') : L('普通成员')) ?></span>
              <?php if (!$isOwner && $mid !== $myId): ?>
                <div class="cb-mrow__actions">
                  <?php if ($is_owner_admin): ?>
                    <?php
                    $miniForm(
                        'circle/' . $cid . '/manage/member/role',
                        ['user_id' => $mid, 'role' => $isAdminMember ? 0 : 2],
                        $isAdminMember ? L('取消管理员') : L('设为管理员')
                    );
                    ?>
                    <?php $miniForm('circle/' . $cid . '/manage/member/transfer', ['user_id' => $mid], L('转让圈主'), '', L('将圈主转让给') . ' ' . $mname . '？' . L('转让后你将成为圈子管理员')); ?>
                  <?php endif; ?>
                  <?php if ($is_owner_admin || !$isAdminMember): ?>
                    <?php $miniForm('circle/' . $cid . '/manage/member/remove', ['user_id' => $mid], L('移出'), 'danger', L('确定将') . ' ' . $mname . ' ' . L('移出圈子？')); ?>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="cb-mgmt__empty" data-empty="mgmt-members" hidden><?= L('没有匹配的成员') ?></div>
      <?php endif; ?>
    </div>

  <?php elseif ($tab === 'content'): ?>
    <div class="cb-mgmt__head">
      <h2><?= L('内容管理') ?> <small class="text-muted">（<?= (int)$content_total ?>）</small></h2>
      <div class="cb-mgmt__search">
        <input class="cb-input" type="search" value="<?= h((string)$content_q) ?>" placeholder="<?= L('搜索帖子标题') ?>"
               data-content-search data-base="<?= h(url('circle/' . $cid . '/manage?tab=content')) ?>"
               aria-label="<?= L('搜索帖子') ?>">
        <button class="cb-btn sm" type="button" data-content-search-go><?= L('搜索') ?></button>
      </div>
    </div>

    <div class="cb-mgmt__card">
      <?php if (empty($content_threads)): ?>
        <div class="cb-mgmt__empty"><?= (string)$content_q !== '' ? L('没有匹配的帖子') : L('圈内还没有帖子') ?></div>
      <?php else: ?>
        <div class="cb-mlist">
          <?php foreach ($content_threads as $t):
            $tid = (int)$t['id'];
          ?>
            <div class="cb-crow">
              <div class="cb-crow__main">
                <a class="cb-crow__title" href="<?= h(url('thread/' . $tid)) ?>"><?= h((string)$t['title']) ?></a>
                <span class="cb-crow__badges">
                  <?php if ((int)$t['status'] === 0): ?><span class="cb-chip warn"><?= L('待审核') ?></span><?php endif; ?>
                  <?php if ((int)($t['is_top'] ?? 0)): ?><span class="cb-chip"><?= L('置顶') ?></span><?php endif; ?>
                  <?php if ((int)($t['is_essence'] ?? 0)): ?><span class="cb-chip info"><?= L('精华') ?></span><?php endif; ?>
                  <?php if ((int)($t['is_closed'] ?? 0)): ?><span class="cb-chip"><?= L('已锁定') ?></span><?php endif; ?>
                </span>
                <div class="text-xs text-muted" style="margin-top:3px">
                  <?= h((string)($t['username'] ?? '')) ?> · <?= h(time_ago((string)$t['created_at'])) ?> · <?= (int)($t['replies'] ?? 0) ?> <?= L('回复') ?> · <?= (int)($t['views'] ?? 0) ?> <?= L('浏览') ?>
                </div>
              </div>
              <div class="cb-crow__actions">
                <?php if ((int)$t['status'] === 0): ?>
                  <?php $miniForm('circle/' . $cid . '/manage/thread', ['thread_id' => $tid, 'action' => 'approve'], L('通过审核'), 'primary'); ?>
                <?php endif; ?>
                <?php if ((int)($t['is_top'] ?? 0) > 0): ?>
                  <?php $miniForm('circle/' . $cid . '/manage/thread', ['thread_id' => $tid, 'action' => 'untop'], L('取消置顶')); ?>
                <?php else: ?>
                  <?php $miniForm('circle/' . $cid . '/manage/thread', ['thread_id' => $tid, 'action' => 'top'], L('置顶')); ?>
                <?php endif; ?>
                <?php if ((int)($t['is_essence'] ?? 0) > 0): ?>
                  <?php $miniForm('circle/' . $cid . '/manage/thread', ['thread_id' => $tid, 'action' => 'unessence'], L('取消精华')); ?>
                <?php else: ?>
                  <?php $miniForm('circle/' . $cid . '/manage/thread', ['thread_id' => $tid, 'action' => 'essence'], L('设精华')); ?>
                <?php endif; ?>
                <?php if ((int)($t['is_closed'] ?? 0) > 0): ?>
                  <?php $miniForm('circle/' . $cid . '/manage/thread', ['thread_id' => $tid, 'action' => 'unlock'], L('解锁')); ?>
                <?php else: ?>
                  <?php $miniForm('circle/' . $cid . '/manage/thread', ['thread_id' => $tid, 'action' => 'lock'], L('锁定')); ?>
                <?php endif; ?>
                <?php $miniForm('circle/' . $cid . '/manage/thread', ['thread_id' => $tid, 'action' => 'delete'], L('删除'), 'danger', L('确定删除该帖子？删除后可在回收站恢复')); ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        <?= $pager ?? '' ?>
      <?php endif; ?>
    </div>
  <?php endif; ?>
  </section>
</div>

<script>
(function () {
  /* 成员搜索过滤 */
  document.querySelectorAll('[data-filter]').forEach(function (input) {
    var key = input.getAttribute('data-filter');
    var lists = document.querySelectorAll('[data-list="' + key + '"]');
    var empty = document.querySelector('[data-empty="' + key + '"]');
    if (!lists.length) return;
    var apply = function () {
      var q = (input.value || '').trim().toLowerCase();
      var shown = 0;
      lists.forEach(function (list) {
        list.querySelectorAll('.cb-mrow').forEach(function (row) {
          var hit = !q || (row.getAttribute('data-name') || '').indexOf(q) !== -1;
          row.style.display = hit ? '' : 'none';
          if (hit) shown++;
        });
      });
      if (empty) empty.hidden = shown > 0;
    };
    input.addEventListener('input', apply);
  });

  /* 主题色选择 */
  document.querySelectorAll('[data-color-picker]').forEach(function (box) {
    var color = box.querySelector('input[type="color"]');
    var dots = box.querySelectorAll('[data-color]');
    if (!color) return;
    dots.forEach(function (dot) {
      dot.addEventListener('click', function () {
        dots.forEach(function (d) { d.classList.remove('on'); });
        dot.classList.add('on');
        color.value = dot.getAttribute('data-color') || '#4D698E';
      });
    });
    color.addEventListener('input', function () {
      dots.forEach(function (d) {
        d.classList.toggle('on', (d.getAttribute('data-color') || '').toLowerCase() === (color.value || '').toLowerCase());
      });
    });
  });

  /* 帖子搜索：回车 / 点击按钮跳转 */
  var cs = document.querySelector('[data-content-search]');
  if (cs) {
    var go = function () {
      var v = (cs.value || '').trim();
      var base = cs.getAttribute('data-base') || '';
      location.href = base + (v !== '' ? '&q=' + encodeURIComponent(v) : '');
    };
    cs.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); go(); }
    });
    var btn = document.querySelector('[data-content-search-go]');
    if (btn) btn.addEventListener('click', go);
  }
})();
</script>
