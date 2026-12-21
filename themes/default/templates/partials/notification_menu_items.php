<?php
/**
 * 顶栏通知下拉条目（首屏/打开时拉取 + 实时轮询共用）
 * 依赖：$items（仅未读最新 N 条）
 */
$items = $items ?? [];
?>
<?php if (!$items): ?>
  <div class="cb-empty" style="padding:24px"><?= L('暂无新通知') ?></div>
<?php else: ?>
  <?php foreach ($items as $n):
    $rawLink = (string)($n['link'] ?? '');
    $link = url('notifications/' . (int)$n['id'] . '/open');
    $blank = $rawLink !== '' && is_admin_link($rawLink);
  ?>
    <a class="item" href="<?= h($link) ?>"<?= $blank ? ' target="_blank" rel="noopener noreferrer"' : '' ?> data-notif-id="<?= (int)$n['id'] ?>" data-notif-unread="1">
      <span class="cb-notify-ico"><?= \App\Controllers\NotifyController::typeIcon((string)$n['type']) ?></span>
      <span style="flex:1;min-width:0">
        <div class="t"><?= h($n['title']) ?></div>
        <div class="c"><?= emoji_in_content(h((string)($n['content'] ?? ''))) ?> · <?= h(time_ago($n['created_at'])) ?></div>
      </span>
    </a>
  <?php endforeach; ?>
<?php endif; ?>
