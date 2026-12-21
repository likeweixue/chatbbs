<?php
$rows = $rows ?? [];
$addresses = $addresses ?? [];
$claims = $claims ?? [];
$totals = !empty($quote['ok']) ? $quote['totals'] : null;
$firstAddr = $addresses[0] ?? null;
?>
<?= \App\Core\View::partial('shop/_nav', ['active' => 'cart', 'cart_count' => $cart_count ?? count($rows), 'can_post' => false]) ?>

<div id="shop-cart-page">
  <div class="cb-card">
    <div class="cb-card__header">
      <?= L('购物车') ?>
      <span class="more"><?= count($rows) ?> <?= L('件商品') ?></span>
    </div>
    <div class="cb-card__body">
      <?php if (!$rows): ?>
        <div class="cb-empty">
          <?= L('购物车还是空的') ?>
          <div style="margin-top:10px"><a class="cb-btn" href="<?= h(url('shops')) ?>"><?= L('去商城逛逛') ?></a></div>
        </div>
      <?php else: ?>
        <form id="cart-checkout" method="post" action="<?= h(url('shop/checkout')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="mode" value="cart">
        </form>

        <div class="cb-shop-table-wrap">
          <table class="cb-shop-table">
            <thead>
              <tr>
                <th style="width:34px"><?= L('选') ?></th>
                <th><?= L('商品') ?></th>
                <th><?= L('单价') ?></th>
                <th><?= L('数量') ?></th>
                <th><?= L('小计') ?></th>
                <th><?= L('操作') ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $r):
                $avail = !empty($r['available']);
                $img = (string)($r['image_url'] ?? '');
                $subtotal = (float)$r['unit_price'] * (int)$r['quantity'];
              ?>
                <tr>
                  <td>
                    <input type="checkbox" form="cart-checkout" name="cart_ids[]" value="<?= (int)$r['id'] ?>"
                           <?= $avail ? 'checked' : 'disabled' ?>>
                  </td>
                  <td>
                    <div class="cb-shop-table__item">
                      <a class="cb-shop-table__thumb" href="<?= h(url('shop/' . (int)$r['item_id'])) ?>">
                        <?php if ($img !== ''): ?><img src="<?= h($img) ?>" alt=""><?php else: ?><span><?= L('无图') ?></span><?php endif; ?>
                      </a>
                      <div>
                        <a href="<?= h(url('shop/' . (int)$r['item_id'])) ?>"><b><?= h((string)$r['title']) ?></b></a>
                        <div class="text-xs text-muted">
                          <?php if (trim((string)($r['sku_name'] ?? '')) !== ''): ?><?= L('规格') ?>：<?= h((string)$r['sku_name']) ?> · <?php endif; ?>
                          <?= L('库存') ?> <?= (int)$r['stock_avail'] ?>
                        </div>
                        <div class="text-xs text-muted"><?= h((string)($r['shop_name'] ?? '') ?: L('平台自营')) ?></div>
                        <?php if (!$avail): ?><span class="cb-shop-status is-refunded"><?= L('已下架或库存不足') ?></span><?php endif; ?>
                      </div>
                    </div>
                  </td>
                  <td><?= money((float)$r['unit_price']) ?></td>
                  <td>
                    <form class="cb-shop-qty__form" method="post" action="<?= h(url('shop/cart/update')) ?>">
                      <?= csrf_field() ?>
                      <input type="hidden" name="cart_id" value="<?= (int)$r['id'] ?>">
                      <input class="cb-input" type="number" name="quantity" min="1" max="<?= max(1, (int)$r['stock_avail']) ?>" value="<?= (int)$r['quantity'] ?>"<?= $avail ? '' : ' disabled' ?>>
                      <button class="cb-btn sm" type="submit"<?= $avail ? '' : ' disabled' ?>><?= L('更新') ?></button>
                    </form>
                  </td>
                  <td><b><?= money($subtotal) ?></b></td>
                  <td>
                    <form method="post" action="<?= h(url('shop/cart/remove')) ?>">
                      <?= csrf_field() ?>
                      <input type="hidden" name="cart_id" value="<?= (int)$r['id'] ?>">
                      <button class="cb-btn sm danger" type="submit" data-confirm="<?= L('确定从购物车移除该商品？') ?>"><?= L('移除') ?></button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div class="cb-shop-cart-foot">
          <div class="cb-shop-cart-opts">
            <?php if ($addresses): ?>
              <div class="cb-field-row">
                <label><?= L('收货地址') ?></label>
                <select class="cb-select" form="cart-checkout" name="address_id">
                  <?php foreach ($addresses as $a): ?>
                    <option value="<?= (int)$a['id'] ?>" data-province="<?= h((string)$a['province']) ?>">
                      <?= h((string)$a['name']) ?> <?= h((string)$a['phone']) ?> · <?= h(\App\Models\ShopAddress::text($a)) ?><?= (int)$a['is_default'] === 1 ? ' [默认]' : '' ?>
                    </option>
                  <?php endforeach; ?>
                </select>
                <div class="cb-field-hint">需要新增地址？<a href="<?= h(url('shop/addresses')) ?>"><?= L('管理收货地址') ?></a></div>
              </div>
            <?php else: ?>
              <div class="cb-shop-msg"><?= L('你还没有收货地址，请填写以下信息（提交订单时会自动保存到地址簿）。') ?> <a href="<?= h(url('shop/addresses')) ?>"><?= L('地址管理') ?></a></div>
              <div class="cb-shop-form-grid">
                <div class="cb-form-item">
                  <label><?= L('收货人') ?> <em class="cb-req">*</em></label>
                  <input class="cb-input" type="text" form="cart-checkout" name="name" maxlength="60" required>
                </div>
                <div class="cb-form-item">
                  <label><?= L('手机号') ?> <em class="cb-req">*</em></label>
                  <input class="cb-input" type="text" form="cart-checkout" name="phone" maxlength="30" required>
                </div>
                <div class="cb-form-item">
                  <label><?= L('省份') ?></label>
                  <input class="cb-input" type="text" form="cart-checkout" name="province" maxlength="40" placeholder="<?= L('如：广东') ?>">
                </div>
                <div class="cb-form-item">
                  <label><?= L('城市 / 区县') ?></label>
                  <div class="cb-shop-input-pair">
                    <input class="cb-input" type="text" form="cart-checkout" name="city" maxlength="40" placeholder="<?= L('城市') ?>">
                    <input class="cb-input" type="text" form="cart-checkout" name="district" maxlength="40" placeholder="<?= L('区县') ?>">
                  </div>
                </div>
                <div class="cb-form-item cb-shop-form-grid__full">
                  <label><?= L('详细地址') ?> <em class="cb-req">*</em></label>
                  <input class="cb-input" type="text" form="cart-checkout" name="address" maxlength="255" required placeholder="<?= L('街道、门牌号等') ?>">
                </div>
              </div>
            <?php endif; ?>

            <div class="cb-field-row">
              <label><?= L('优惠券') ?></label>
              <select class="cb-select" form="cart-checkout" name="coupon_claim_id" id="cart-coupon">
                <option value="0"><?= L('不使用优惠券') ?></option>
                <?php foreach ($claims as $c): ?>
                  <option value="<?= (int)$c['id'] ?>"><?= h((string)$c['title']) ?>（<?= h(\App\Models\ShopCoupon::label($c)) ?>）<?= (int)$c['shop_id'] > 0 ? ' - ' . L('店铺券') : ' - ' . L('平台券') ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="cb-field-row">
              <label><?= L('订单备注') ?></label>
              <input class="cb-input" type="text" form="cart-checkout" name="remark" maxlength="255" placeholder="<?= L('选填，给卖家留言') ?>">
            </div>
          </div>

          <div class="cb-shop-summary">
            <div class="cb-shop-summary__row"><span><?= L('商品金额') ?></span><b id="cart-sum-goods"><?= money($totals ? (float)$totals['goods_amount'] : 0) ?></b></div>
            <div class="cb-shop-summary__row"><span><?= L('运费') ?></span><b id="cart-sum-ship"><?= money($totals ? (float)$totals['shipping_fee'] : 0) ?></b></div>
            <div class="cb-shop-summary__row"><span><?= L('优惠券') ?></span><b id="cart-sum-discount">- <?= money($totals ? (float)$totals['discount_amount'] : 0) ?></b></div>
            <div class="cb-shop-summary__row is-total"><span><?= L('应付') ?></span><b id="cart-sum-pay"><?= money($totals ? (float)$totals['pay_amount'] : 0) ?></b></div>
            <div class="text-xs text-muted" style="margin:6px 0 10px"><?= L('最终金额以提交订单时为准') ?></div>
            <button class="cb-btn primary lg block" type="submit" form="cart-checkout"><?= L('去结算') ?></button>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php if ($rows): ?>
<script>
(function () {
  var page = document.getElementById('shop-cart-page');
  var form = document.getElementById('cart-checkout');
  if (!page || !form) return;
  var sym = <?= json_encode(trim((string)config('currency_symbol', ''))) ?>;
  var cname = <?= json_encode(currency_name()) ?>;
  var quoteUrl = <?= json_encode(url('shop/quote'), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  function fmt(n) {
    n = Number(n || 0).toFixed(2);
    return sym !== '' ? sym + n : n + ' ' + cname;
  }
  function setText(id, txt) { var el = document.getElementById(id); if (el) el.textContent = txt; }
  function province() {
    var sel = page.querySelector('select[name="address_id"]');
    if (sel && sel.selectedOptions && sel.selectedOptions[0]) {
      return sel.selectedOptions[0].getAttribute('data-province') || '';
    }
    var inp = page.querySelector('input[name="province"]');
    return inp ? inp.value : '';
  }
  function refresh() {
    var fd = new FormData();
    fd.append('_csrf', window.CB_CSRF || '');
    fd.append('mode', 'cart');
    var ids = page.querySelectorAll('input[name="cart_ids[]"]:checked');
    ids.forEach(function (el) { fd.append('cart_ids[]', el.value); });
    if (!ids.length) {
      setText('cart-sum-goods', fmt(0));
      setText('cart-sum-ship', fmt(0));
      setText('cart-sum-discount', '- ' + fmt(0));
      setText('cart-sum-pay', fmt(0));
      return;
    }
    fd.append('coupon_claim_id', (document.getElementById('cart-coupon') || {}).value || '0');
    fd.append('province', province());
    fetch(quoteUrl, {
      method: 'POST',
      body: fd,
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (r) { return r.json(); }).then(function (res) {
      if (!res || !res.ok) {
        if (window.cbAlert) cbAlert((res && res.msg) || '<?= L('优惠券不可用') ?>');
        return;
      }
      var t = res.data.totals || {};
      setText('cart-sum-goods', fmt(t.goods_amount));
      setText('cart-sum-ship', fmt(t.shipping_fee));
      setText('cart-sum-discount', '- ' + fmt(t.discount_amount));
      setText('cart-sum-pay', fmt(t.pay_amount));
    }).catch(function () {});
  }
  page.addEventListener('change', function (e) {
    var t = e.target;
    if (!t) return;
    if (t.matches('input[name="cart_ids[]"], select[name="address_id"], input[name="province"], #cart-coupon')) {
      refresh();
    }
  });
})();
</script>
<?php endif; ?>
