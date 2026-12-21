<?php
/**
 * 商城消息：前台会话列表（首屏渲染与轮询刷新共用）
 * 变量：$conversations, $active_id
 */
$conversations = $conversations ?? [];
$activeId = (int)($active_id ?? 0);
?>
<?php if (!$conversations): ?>
  <div class="cb-empty cb-im__empty-list">
    <div class="icon"><?= cb_icon('mail') ?></div>
    <div class="text-sm"><?= L('还没有消息会话') ?></div>
    <div class="text-xs text-muted" style="margin-top:4px"><?= L('在商品或店铺页点击「联系卖家」，或联系平台客服') ?></div>
  </div>
<?php else: ?>
  <?php foreach ($conversations as $c):
    $cid = (int)$c['id'];
    $isActive = $cid === $activeId;
    $isService = !empty($c['is_service']);
    $name = (string)($c['title'] ?? '');
    $sub = (string)($c['subtitle'] ?? '');
    $last = trim((string)($c['last_preview'] ?? ''));
    if ($last === '') {
        $last = L('还没有消息');
    }
    $unread = (int)($c['unread'] ?? 0);
  ?>
    <a class="cb-im__item<?= $isActive ? ' active' : '' ?>" href="<?= h((string)$c['href']) ?>"
       data-im-name="<?= h(mb_strtolower($name . ' ' . $sub . ' ' . $last)) ?>">
      <?php if ($isService): ?>
        <span class="cb-im__avatar is-service"><?= h((string)(($c['avatar_text'] ?? '') ?: '客')) ?></span>
      <?php elseif (trim((string)($c['avatar'] ?? '')) !== ''): ?>
        <img class="cb-im__avatar" src="<?= h((string)$c['avatar']) ?>" alt="">
      <?php else: ?>
        <span class="cb-im__avatar"><?= h((string)(($c['avatar_text'] ?? '') ?: '?')) ?></span>
      <?php endif; ?>
      <div class="cb-im__item-main">
        <div class="cb-im__item-top">
          <span class="cb-im__item-name"><?= h($name) ?></span>
          <span class="cb-im__item-time"><?= h((string)($c['last_time'] ?? '')) ?></span>
        </div>
        <div class="cb-im__item-last">
          <?php if ($isService): ?><span class="cb-im__tag is-service"><?= L('官方') ?></span><?php else: ?><span class="cb-im__tag"><?= !empty($c['is_buyer']) ? L('卖家') : L('买家') ?></span><?php endif; ?>
          <?= emoji_inline(h(str_cut($last, 36))) ?>
        </div>
      </div>
      <?php if ($unread > 0): ?><span class="cb-badge cb-im__item-badge"><?= $unread > 99 ? '99+' : $unread ?></span><?php endif; ?>
    </a>
  <?php endforeach; ?>
<?php endif; ?>
