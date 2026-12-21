<?php
/**
 * 后台在线客服：会话列表（首屏与轮询刷新共用）
 * 变量：$conversations, $active_id, $type（''=全部 / service / item）
 */
$conversations = $conversations ?? [];
$activeId = (int)($active_id ?? 0);
$type = (string)($type ?? '');
?>
<?php if (!$conversations): ?>
  <div class="adm-empty">暂无会话</div>
<?php else: ?>
  <?php foreach ($conversations as $c):
    $cid = (int)$c['id'];
    $last = trim((string)($c['last_preview'] ?? ''));
    if ($last === '') {
        $last = '暂无消息';
    }
    $unread = (int)($c['unread'] ?? 0);
    $href = admin_url('shop-im/view/' . $cid . ($type !== '' ? '?type=' . rawurlencode($type) : ''));
  ?>
    <a class="adm-im-item<?= $cid === $activeId ? ' active' : '' ?>" href="<?= h($href) ?>"
       data-im-name="<?= h(mb_strtolower((string)$c['title'] . ' ' . (string)($c['subtitle'] ?? '') . ' ' . $last)) ?>">
      <img class="adm-im-item__avatar" src="<?= h((string)$c['avatar']) ?>" alt="">
      <div class="adm-im-item__main">
        <div class="adm-im-item__top">
          <b><?= h((string)$c['title']) ?></b>
          <span><?= h((string)($c['last_time'] ?? '')) ?></span>
        </div>
        <div class="adm-im-item__sub"><?= h((string)($c['subtitle'] ?? '')) ?></div>
        <div class="adm-im-item__last"><?= emoji_inline(h(str_cut($last, 34))) ?></div>
      </div>
      <?php if ($unread > 0): ?><span class="adm-im-item__badge"><?= $unread > 99 ? '99+' : $unread ?></span><?php endif; ?>
    </a>
  <?php endforeach; ?>
<?php endif; ?>
