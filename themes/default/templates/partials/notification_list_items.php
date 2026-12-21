<?php
/**
 * 通知中心列表条目（首屏 + 实时增量替换共用，保证标记/按钮/表情渲染一致）
 * 依赖：$items
 */
$items = $items ?? [];
?>
<?php if (!$items): ?>
  <div class="cb-empty"><div class="icon"><?= cb_icon('bell') ?></div><p><?= L('暂无通知') ?></p></div>
<?php else: ?>
  <?php foreach ($items as $n):
    $rawLink = (string)($n['link'] ?? '');
    $link = url('notifications/' . (int)$n['id'] . '/open');
    $blank = $rawLink !== '' && is_admin_link($rawLink);
  ?>
    <div class="cb-list-item" data-notif-id="<?= (int)$n['id'] ?>" data-notif-unread="<?= (int)$n['is_read'] ? 0 : 1 ?>" style="align-items:flex-start;<?= (int)$n['is_read'] ? '' : 'background:var(--color-primary-light)' ?>">
      <span class="cb-notify-ico"><?= \App\Controllers\NotifyController::typeIcon((string)$n['type']) ?></span>
      <div style="flex:1;min-width:0">
        <a href="<?= h($link) ?>"<?= $blank ? ' target="_blank" rel="noopener noreferrer"' : '' ?> style="color:var(--color-text);font-weight:500">
          <?= h($n['title']) ?>
        </a>
        <?php if ($n['content']): ?><div class="text-sm text-muted"><?= emoji_in_content(h($n['content'])) ?></div><?php endif; ?>
        <div class="text-xs text-muted" style="margin-top:4px"><?= h(time_ago($n['created_at'])) ?></div>
      </div>
      <div class="flex gap-8">
        <?php if (!(int)$n['is_read']): ?>
          <form method="post" action="<?= h(url('notifications/' . $n['id'] . '/read')) ?>" style="display:inline">
            <?= csrf_field() ?><button class="cb-btn sm" type="submit"><?= L('已读') ?></button>
          </form>
        <?php endif; ?>
        <form method="post" action="<?= h(url('notifications/' . $n['id'] . '/delete')) ?>" style="display:inline">
          <?= csrf_field() ?><button class="cb-btn sm" type="submit"><?= L('删除') ?></button>
        </form>
      </div>
    </div>
  <?php endforeach; ?>
<?php endif; ?>
