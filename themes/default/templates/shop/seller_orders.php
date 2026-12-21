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
<?= \App\Core\View::partial('shop/_nav', ['active' => 'seller', 'cart_count' => $cart_count ?? 0, 'can_post' => false]) ?>

<div class="cb-card">
  <div class="cb-card__header cb-card__header--tabs">
    <div class="cb-tabs">
      <a class="cb-tab<?= $status === '' ? ' active' : '' ?>" href="<?= h(url('shop/seller/orders')) ?>"><?= L('全部') ?></a>
      <?php foreach ($STATUS as $k => $label): ?>
        <a class="cb-tab<?= $status === $k ? ' active' : '' ?>" href="<?= h(url('shop/seller/orders?status=' . $k)) ?>"><?= h($label) ?></a>
      <?php endforeach; ?>
    </div>
    <div class="cb-header-actions">
      <a class="cb-btn sm" href="<?= h(url('shop/seller')) ?>"><?= L('返回商家中心') ?></a>
    </div>
  </div>
  <div class="cb-card__body">
    <?php if (empty($orders)): ?>
      <div class="cb-empty"><?= L('暂无店铺订单') ?></div>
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
              <span class="cb-tag"><?= L('买家') ?>：<?= h((string)($o['buyer_name'] ?? '')) ?></span>
            </div>
            <span class="cb-shop-status <?= h($cls) ?>"><?= h($STATUS[$st] ?? $st) ?></span>
          </div>

          <div class="cb-shop-order__items">
            <?php foreach ((array)($o['items'] ?? []) as $it): ?>
              <div class="cb-shop-order-item">
                <div class="cb-shop-table__item">
                  <span class="cb-shop-table__thumb">
                    <?php if (trim((string)$it['image']) !== ''): ?><img src="<?= h((string)$it['image']) ?>" alt=""><?php else: ?><span><?= L('无图') ?></span><?php endif; ?>
                  </span>
                  <div>
                    <b><?= h((string)$it['title']) ?></b>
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

          <div class="cb-shop-shipinfo">
            <div><span><?= L('收货人') ?></span><b><?= h((string)$o['contact_name']) ?> <?= h((string)$o['contact_phone']) ?></b></div>
            <div><span><?= L('收货地址') ?></span><b><?= h((string)$o['address_text']) ?></b></div>
            <?php if (trim((string)$o['remark']) !== ''): ?>
              <div><span><?= L('买家备注') ?></span><b><?= nl2br(h((string)$o['remark'])) ?></b></div>
            <?php endif; ?>
          </div>

          <?php if ($st === 'paid'): ?>
            <form class="cb-shop-shipform" method="post" action="<?= h(url('shop/seller/order/' . (int)$o['id'] . '/ship')) ?>">
              <?= csrf_field() ?>
              <input class="cb-input" type="text" name="tracking_company" maxlength="60" placeholder="<?= L('物流公司') ?>" value="<?= h((string)$o['tracking_company']) ?>">
              <input class="cb-input" type="text" name="tracking_no" maxlength="80" placeholder="<?= L('物流单号') ?>" value="<?= h((string)$o['tracking_no']) ?>">
              <button class="cb-btn primary sm" type="submit" data-confirm="<?= L('确认发货？') ?>"><?= L('发货') ?></button>
            </form>
          <?php elseif ($st === 'shipped' && ((string)$o['tracking_company'] !== '' || (string)$o['tracking_no'] !== '')): ?>
            <div class="text-xs text-muted" style="margin-top:8px"><?= L('已发货') ?>：<?= h((string)$o['tracking_company']) ?> <?= h((string)$o['tracking_no']) ?></div>
          <?php endif; ?>

          <div class="cb-shop-order__foot">
            <div class="cb-shop-order__total"><?= L('订单金额') ?>：<b><?= money((float)$o['pay_amount']) ?></b></div>
            <div class="cb-shop-row-acts">
              <?php if ($st === 'paid'): ?>
                <a class="cb-btn sm primary" href="<?= h(url('shop/orders/' . (int)$o['id'])) ?>"><?= L('去发货') ?></a>
              <?php endif; ?>
              <form method="post" action="<?= h(url('shop/im/start')) ?>" style="display:inline">
                <?= csrf_field() ?>
                <input type="hidden" name="type" value="item">
                <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
                <button class="cb-btn sm" type="submit"><?= cb_icon('comment') ?> <?= L('联系买家') ?></button>
              </form>
              <a class="cb-btn sm" href="<?= h(url('shop/orders/' . (int)$o['id'])) ?>"><?= L('订单详情') ?></a>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
      <?= $pager ?? '' ?>
    <?php endif; ?>
  </div>
</div>
