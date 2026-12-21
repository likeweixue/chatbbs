<?php
$STATUS = \App\Models\ShopOrder::STATUS;
$statusClass = [
    'pending' => 'is-pending',
    'paid' => 'is-info',
    'shipped' => 'is-info',
    'completed' => 'is-completed',
    'cancelled' => 'is-cancelled',
    'refunding' => 'is-pending',
    'refunded' => 'is-refunded',
];
?>
<?= \App\Core\View::partial('shop/_nav', ['active' => 'orders', 'cart_count' => $cart_count ?? 0, 'can_post' => false]) ?>

<div class="cb-card">
  <div class="cb-card__header cb-card__header--tabs">
    <div class="cb-tabs">
      <a class="cb-tab<?= $status === '' ? ' active' : '' ?>" href="<?= h(url('shop/orders')) ?>"><?= L('全部') ?></a>
      <?php foreach ($STATUS as $k => $label): ?>
        <a class="cb-tab<?= $status === $k ? ' active' : '' ?>" href="<?= h(url('shop/orders?status=' . $k)) ?>">
          <?= h($label) ?><?php if (!empty($counts[$k])): ?> <em class="cb-shop-count"><?= (int)$counts[$k] ?></em><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="cb-card__body">
    <?php if (empty($orders)): ?>
      <div class="cb-empty">
        <?= L('还没有相关订单') ?>
        <div style="margin-top:10px"><a class="cb-btn" href="<?= h(url('shops')) ?>"><?= L('去商城逛逛') ?></a></div>
      </div>
    <?php else: ?>
      <?php foreach ($orders as $o):
        $st = (string)$o['status'];
        $cls = $statusClass[$st] ?? 'is-cancelled';
      ?>
        <div class="cb-shop-order">
          <div class="cb-shop-order__head">
            <div class="cb-shop-order__no">
              <span><?= L('订单号') ?>：<b><?= h((string)$o['order_no']) ?></b></span>
              <span class="text-xs text-muted"><?= h(format_date((string)$o['created_at'])) ?></span>
              <?php if ((string)($o['shop_name'] ?? '') !== ''): ?><span class="cb-tag"><?= h((string)$o['shop_name']) ?></span><?php endif; ?>
            </div>
            <span class="cb-shop-status <?= h($cls) ?>"><?= h($STATUS[$st] ?? $st) ?></span>
          </div>
          <div class="cb-shop-order__items">
            <?php foreach ((array)($o['items'] ?? []) as $it): ?>
              <div class="cb-shop-order-item">
                <div class="cb-shop-table__item">
                  <a class="cb-shop-table__thumb" href="<?= h(url('shop/' . (int)$it['item_id'])) ?>">
                    <?php if (trim((string)$it['image']) !== ''): ?><img src="<?= h((string)$it['image']) ?>" alt=""><?php else: ?><span><?= L('无图') ?></span><?php endif; ?>
                  </a>
                  <div>
                    <a href="<?= h(url('shop/' . (int)$it['item_id'])) ?>"><b><?= h((string)$it['title']) ?></b></a>
                    <div class="text-xs text-muted">
                      <?php if (trim((string)$it['sku_name']) !== ''): ?><?= h((string)$it['sku_name']) ?> · <?php endif; ?>
                      <?= money((float)$it['price']) ?> × <?= (int)$it['quantity'] ?>
                    </div>
                  </div>
                </div>
                <b><?= money((float)$it['subtotal']) ?></b>
              </div>
            <?php endforeach; ?>
          </div>
          <div class="cb-shop-order__foot">
            <div class="cb-shop-order__total">
              <?= L('共') ?> <?= count((array)($o['items'] ?? [])) ?> <?= L('件') ?>，<?= L('实付') ?>：<b><?= money((float)$o['pay_amount']) ?></b>
            </div>
            <div class="cb-shop-row-acts">
              <?php if ($st === 'pending'): ?>
                <a class="cb-btn sm primary" href="<?= h(url('shop/pay/' . (int)$o['id'])) ?>"><?= L('去支付') ?></a>
                <form method="post" action="<?= h(url('shop/order/' . (int)$o['id'] . '/cancel')) ?>">
                  <?= csrf_field() ?>
                  <button class="cb-btn sm danger" type="submit" data-confirm="<?= L('确定取消该订单？') ?>"><?= L('取消订单') ?></button>
                </form>
              <?php elseif ($st === 'shipped'): ?>
                <form method="post" action="<?= h(url('shop/order/' . (int)$o['id'] . '/confirm')) ?>">
                  <?= csrf_field() ?>
                  <button class="cb-btn sm primary" type="submit" data-confirm="<?= L('确认已收到商品？') ?>"><?= L('确认收货') ?></button>
                </form>
              <?php endif; ?>
              <a class="cb-btn sm" href="<?= h(url('shop/service?order=' . (int)$o['id'])) ?>"><?= L('投诉') ?></a>
              <a class="cb-btn sm" href="<?= h(url('shop/orders/' . (int)$o['id'] . ($st === 'completed' || $st === 'paid' || $st === 'shipped' ? '#refund' : ''))) ?>"><?= $st === 'completed' || $st === 'paid' || $st === 'shipped' ? L('申请售后') : L('订单详情') ?></a>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
      <?= $pager ?? '' ?>
    <?php endif; ?>
  </div>
</div>
