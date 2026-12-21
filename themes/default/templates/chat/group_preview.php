<?php
/**
 * 群聊资料预览（非成员点击群聊时进入）
 * - 公开群：显示公告，可提交「申请加入」；已申请显示「审核中」
 * - 私有群：提示需要群成员邀请
 */
$g = $group ?? [];
$rs = (int)($req_status ?? -1);
$isOpen = (int)($g['is_open'] ?? 0) === 1;
$ownerName = trim((string)($owner['nickname'] ?? '')) !== '' ? (string)$owner['nickname'] : (string)($owner['username'] ?? '');
$ownerId = (int)($owner['id'] ?? 0);
$notice = (string)($g['notice'] ?? '');
?>
<div class="cb-card cb-gpreview">
  <div class="cb-card__header">
    <span style="font-weight:600"><?= L('群聊资料') ?></span>
    <span class="spacer"></span>
    <a class="cb-btn sm" href="<?= h(url('chat?tab=group')) ?>"><?= L('返回群聊列表') ?></a>
  </div>
  <div class="cb-card__body">
    <div class="cb-gpreview__hero">
      <span class="cb-chat__avatar-group cb-gpreview__avatar"><?= h(mb_substr((string)$g['name'], 0, 1)) ?></span>
      <div class="cb-gpreview__meta">
        <div class="cb-gpreview__name"><?= h((string)$g['name']) ?></div>
        <div class="text-xs text-muted">
          <?= (int)($g['member_count'] ?? 0) ?> 人
          <?php if ($ownerName !== ''): ?> · <?= L('群主') ?>：<?php if ($ownerId > 0): ?><a href="<?= h(url('user/' . $ownerId)) ?>"><?= h($ownerName) ?></a><?php else: ?><?= h($ownerName) ?><?php endif; ?><?php endif; ?>
          · <?= $isOpen ? L('公开群') : L('私有群') ?>
        </div>
      </div>
    </div>

    <div class="cb-gpreview__notice">
      <div class="text-xs text-muted" style="margin-bottom:4px"><?= L('群公告') ?></div>
      <div><?= $notice !== '' ? nl2br(h($notice)) : '<span class="text-muted">' . L('暂无公告') . '</span>' ?></div>
    </div>

    <div class="cb-gpreview__actions">
      <?php if (!$isOpen): ?>
        <span class="text-sm text-muted"><?= L('该群为私有群，需要群成员邀请才能加入') ?></span>
      <?php elseif ($rs === 0): ?>
        <span class="cb-badge"><?= L('审核中') ?></span>
        <span class="text-sm text-muted"><?= L('已提交申请，等待群主同意') ?></span>
      <?php else: ?>
        <?php if ($rs === 2): ?><span class="text-sm text-muted"><?= L('上次申请未通过，可以重新申请') ?></span><?php endif; ?>
        <form id="cb-gp-join" method="post" action="<?= h(url('chat/join/' . (int)$g['id'])) ?>">
          <?= csrf_field() ?>
          <button class="cb-btn primary" type="submit"><?= $rs === 2 ? L('重新申请加入') : L('申请加入') ?></button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>

<script>
  (function () {
    var form = document.getElementById('cb-gp-join');
    if (!form) return;
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var btn = form.querySelector('button[type="submit"]');
      if (btn) { btn.disabled = true; }
      fetch(form.getAttribute('action'), {
        method: 'POST', body: new FormData(form), credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (!res || !res.ok) {
            if (btn) { btn.disabled = false; }
            (window.cbAlert || window.alert)((res && res.msg) || '<?= L('操作失败') ?>');
            return;
          }
          location.reload();
        })
        .catch(function () {
          if (btn) { btn.disabled = false; }
          (window.cbAlert || window.alert)('<?= L('网络异常，请重试') ?>');
        });
    });
  })();
</script>
