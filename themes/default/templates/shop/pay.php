<?php
$payAmount = (float)$order['pay_amount'];
$isFree = $payAmount <= 0.001;
$balance = (float)($balance ?? 0);
$canBalance = $balance + 0.001 >= $payAmount;
$epay = !empty($epay_enable);
$items = $items ?? [];
$expireTs = (int)($expire_ts ?? 0);
?>
<?= \App\Core\View::partial('shop/_nav', ['active' => 'orders', 'cart_count' => $cart_count ?? 0, 'can_post' => false]) ?>

<div class="cb-shop-checkout">
  <div class="cb-shop-checkout__main">
    <div class="cb-card">
      <div class="cb-card__header">
        <?= L('订单支付') ?>
        <span class="more"><?= h((string)$order['order_no']) ?></span>
      </div>
      <div class="cb-card__body">
        <div class="cb-shop-pay-amount">
          <span><?= L('待支付金额') ?></span>
          <b><?= money($payAmount) ?></b>
        </div>
        <?php if ($isFree): ?>
          <div class="cb-alert info"><?= L('该订单无需支付，点击下方按钮即可完成支付。') ?></div>
        <?php endif; ?>
        <?php if ($expireTs > time()): ?>
          <div class="cb-alert info" style="margin-bottom:12px">
            <?= L('请在') ?> <b id="pay-countdown" data-expire="<?= $expireTs ?>">--:--</b> <?= L('内完成支付，超时未支付订单将自动取消并释放库存。') ?>
          </div>
        <?php endif; ?>

        <form method="post" action="<?= h(url('shop/pay/' . (int)$order['id'])) ?>">
          <?= csrf_field() ?>
          <?php if (!$isFree): ?>
            <div class="cb-shop-pay-options">
              <label class="cb-shop-pay-opt<?= $canBalance ? '' : ' disabled' ?>">
                <input type="radio" name="method" value="balance"<?= $canBalance ? ' checked' : ' disabled' ?>>
                <div>
                  <b><?= h(currency_name()) ?> <?= L('支付') ?></b>
                  <div class="text-xs text-muted"><?= L('当前可用') ?>：<?= money($balance) ?><?= $canBalance ? '' : ' · ' . h(currency_name()) . L('不足') ?></div>
                </div>
              </label>
              <?php if ($epay): ?>
                <label class="cb-shop-pay-opt">
                  <input type="radio" name="method" value="epay"<?= $canBalance ? '' : ' checked' ?>>
                  <div>
                    <b><?= L('在线支付') ?></b>
                    <div class="text-xs text-muted"><?= L('跳转第三方支付平台完成付款') ?></div>
                  </div>
                </label>
              <?php endif; ?>
            </div>
            <?php if (!$canBalance && !$epay): ?>
              <div class="cb-alert error"><?= h(currency_name()) ?><?= L('不足，且在线支付未开启，请联系管理员或先获取') ?><?= h(currency_name()) ?>。</div>
            <?php endif; ?>
          <?php endif; ?>

          <div class="cb-shop-actions">
            <button class="cb-btn primary lg" type="submit"<?= (!$isFree && !$canBalance && !$epay) ? ' disabled' : '' ?>>
              <?= $isFree ? L('确认完成') : L('立即支付') ?>
            </button>
            <a class="cb-btn lg" href="<?= h(url('shop/orders/' . (int)$order['id'])) ?>"><?= L('查看订单') ?></a>
          </div>
        </form>
      </div>
    </div>

    <div class="cb-card">
      <div class="cb-card__header"><?= L('订单商品') ?></div>
      <div class="cb-card__body">
        <?php foreach ($items as $it): ?>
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
    </div>
  </div>

  <div class="cb-shop-checkout__side">
    <div class="cb-card cb-shop-summary">
      <div class="cb-card__header"><?= L('订单信息') ?></div>
      <div class="cb-card__body">
        <div class="cb-shop-summary__row"><span><?= L('商品金额') ?></span><b><?= money((float)$order['goods_amount']) ?></b></div>
        <div class="cb-shop-summary__row"><span><?= L('运费') ?></span><b><?= money((float)$order['shipping_fee']) ?></b></div>
        <div class="cb-shop-summary__row"><span><?= L('优惠券') ?></span><b>- <?= money((float)$order['discount_amount']) ?></b></div>
        <div class="cb-shop-summary__row is-total"><span><?= L('应付') ?></span><b><?= money($payAmount) ?></b></div>

        <div class="cb-shop-order-meta" style="margin-top:12px">
          <div><span><?= L('订单编号') ?></span><b><?= h((string)$order['order_no']) ?></b></div>
          <div><span><?= L('下单时间') ?></span><b><?= h(format_date((string)$order['created_at'])) ?></b></div>
          <div><span><?= L('收货人') ?></span><b><?= h((string)$order['contact_name']) ?> <?= h((string)$order['contact_phone']) ?></b></div>
          <div><span><?= L('收货地址') ?></span><b><?= h((string)$order['address_text']) ?></b></div>
        </div>
      </div>
    </div>
  </div>
</div>

<?php if ($expireTs > time()): ?>
<script>
(function () {
  var el = document.getElementById('pay-countdown');
  if (!el) return;
  var end = parseInt(el.getAttribute('data-expire'), 10) * 1000;
  var done = false;
  function tick() {
    var left = Math.max(0, Math.floor((end - Date.now()) / 1000));
    if (left <= 0) {
      el.textContent = '00:00';
      if (!done) {
        done = true;
        // 超时后刷新页面，服务端会自动取消订单并跳转订单页
        setTimeout(function () { location.reload(); }, 1200);
      }
      return;
    }
    var m = Math.floor(left / 60), s = left % 60;
    el.textContent = (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
    setTimeout(tick, 1000);
  }
  tick();
})();
</script>
<?php endif; ?>
