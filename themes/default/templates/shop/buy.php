<?php
$addresses = $addresses ?? [];
$claims = $claims ?? [];
$skus = $skus ?? [];
$skuId = (int)($sku_id ?? 0);
$qty = max(1, (int)($quantity ?? 1));
$skuRow = null;
foreach ($skus as $s) {
    if ((int)$s['id'] === $skuId) { $skuRow = $s; break; }
}
if (!$skuRow && $skus) { $skuRow = $skus[0]; $skuId = (int)$skuRow['id']; }
$unitPrice = $skuRow ? (float)$skuRow['price'] : (float)$item['price'];
$img = trim((string)$item['image']) !== '' ? (string)$item['image'] : (string)(\App\Models\ShopItem::primaryImage($item));
$totals = !empty($quote['ok']) ? $quote['totals'] : null;
?>
<?= \App\Core\View::partial('shop/_nav', ['active' => '', 'cart_count' => $cart_count ?? 0, 'can_post' => false]) ?>

<form id="buy-form" method="post" action="<?= h(url('shop/checkout')) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="mode" value="single">
  <input type="hidden" name="item_id" value="<?= (int)$item['id'] ?>">
  <input type="hidden" name="sku_id" value="<?= $skuId ?>">
  <input type="hidden" name="quantity" value="<?= $qty ?>">

  <div class="cb-shop-checkout">
    <div class="cb-shop-checkout__main">
      <div class="cb-card">
        <div class="cb-card__header"><?= L('确认商品') ?></div>
        <div class="cb-card__body">
          <div class="cb-shop-table__item">
            <a class="cb-shop-table__thumb" href="<?= h(url('shop/' . (int)$item['id'])) ?>">
              <?php if ($img !== ''): ?><img src="<?= h($img) ?>" alt=""><?php else: ?><span><?= L('无图') ?></span><?php endif; ?>
            </a>
            <div>
              <a href="<?= h(url('shop/' . (int)$item['id'])) ?>"><b><?= h((string)$item['title']) ?></b></a>
              <div class="text-xs text-muted">
                <?php if ($skuRow): ?><?= L('规格') ?>：<?= h((string)$skuRow['name']) ?> · <?php endif; ?>
                <?= L('单价') ?> <?= money($unitPrice) ?> × <?= $qty ?>
              </div>
            </div>
            <div class="cb-shop-checkout__sub"><b><?= money($unitPrice * $qty) ?></b></div>
          </div>
        </div>
      </div>

      <div class="cb-card">
        <div class="cb-card__header">
          <?= L('收货地址') ?>
          <span class="more"><a href="<?= h(url('shop/addresses')) ?>"><?= L('管理地址') ?></a></span>
        </div>
        <div class="cb-card__body">
          <?php if ($addresses): ?>
            <div class="cb-field-row">
              <select class="cb-select" name="address_id" id="buy-address">
                <?php foreach ($addresses as $a): ?>
                  <option value="<?= (int)$a['id'] ?>" data-province="<?= h((string)$a['province']) ?>">
                    <?= h((string)$a['name']) ?> <?= h((string)$a['phone']) ?> · <?= h(\App\Models\ShopAddress::text($a)) ?><?= (int)$a['is_default'] === 1 ? ' [默认]' : '' ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <div class="cb-field-hint"><?= L('如需使用新地址，请先到地址管理添加，或在购物车结算时直接填写。') ?></div>
            </div>
          <?php else: ?>
            <div class="cb-shop-msg"><?= L('还没有收货地址，请填写以下信息（提交订单时会自动保存到地址簿）。') ?></div>
            <div class="cb-shop-form-grid">
              <div class="cb-form-item">
                <label><?= L('收货人') ?> <em class="cb-req">*</em></label>
                <input class="cb-input" type="text" name="name" maxlength="60" required>
              </div>
              <div class="cb-form-item">
                <label><?= L('手机号') ?> <em class="cb-req">*</em></label>
                <input class="cb-input" type="text" name="phone" maxlength="30" required>
              </div>
              <div class="cb-form-item">
                <label><?= L('省份') ?></label>
                <input class="cb-input" type="text" name="province" maxlength="40" placeholder="<?= L('如：广东') ?>">
              </div>
              <div class="cb-form-item">
                <label><?= L('城市 / 区县') ?></label>
                <div class="cb-shop-input-pair">
                  <input class="cb-input" type="text" name="city" maxlength="40" placeholder="<?= L('城市') ?>">
                  <input class="cb-input" type="text" name="district" maxlength="40" placeholder="<?= L('区县') ?>">
                </div>
              </div>
              <div class="cb-form-item cb-shop-form-grid__full">
                <label><?= L('详细地址') ?> <em class="cb-req">*</em></label>
                <input class="cb-input" type="text" name="address" maxlength="255" required placeholder="<?= L('街道、门牌号等') ?>">
              </div>
              <div class="cb-form-item">
                <label><?= L('邮编') ?></label>
                <input class="cb-input" type="text" name="zip" maxlength="20">
              </div>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <div class="cb-card">
        <div class="cb-card__header"><?= L('优惠与备注') ?></div>
        <div class="cb-card__body">
          <div class="cb-field-row">
            <label><?= L('优惠券') ?></label>
            <select class="cb-select" name="coupon_claim_id" id="buy-coupon">
              <option value="0"><?= L('不使用优惠券') ?></option>
              <?php foreach ($claims as $c): ?>
                <option value="<?= (int)$c['id'] ?>"><?= h((string)$c['title']) ?>（<?= h(\App\Models\ShopCoupon::label($c)) ?>）</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="cb-field-row" style="margin-top:12px">
            <label><?= L('订单备注') ?></label>
            <input class="cb-input" type="text" name="remark" maxlength="255" placeholder="<?= L('选填，给卖家留言') ?>">
          </div>
        </div>
      </div>
    </div>

    <div class="cb-shop-checkout__side">
      <div class="cb-card cb-shop-summary">
        <div class="cb-card__header"><?= L('金额明细') ?></div>
        <div class="cb-card__body">
          <div class="cb-shop-summary__row"><span><?= L('商品金额') ?></span><b id="buy-sum-goods"><?= money($totals ? (float)$totals['goods_amount'] : $unitPrice * $qty) ?></b></div>
          <div class="cb-shop-summary__row"><span><?= L('运费') ?></span><b id="buy-sum-ship"><?= money($totals ? (float)$totals['shipping_fee'] : 0) ?></b></div>
          <div class="cb-shop-summary__row"><span><?= L('优惠券') ?></span><b id="buy-sum-discount">- <?= money($totals ? (float)$totals['discount_amount'] : 0) ?></b></div>
          <div class="cb-shop-summary__row is-total"><span><?= L('应付') ?></span><b id="buy-sum-pay"><?= money($totals ? (float)$totals['pay_amount'] : $unitPrice * $qty) ?></b></div>
          <button class="cb-btn primary lg block" type="submit" style="margin-top:12px"><?= L('提交订单') ?></button>
          <div class="text-xs text-muted" style="margin-top:8px"><?= L('提交订单后进入支付页面，可选择使用') ?><?= h(currency_name()) ?><?= L('支付或在线支付。') ?></div>
        </div>
      </div>
    </div>
  </div>
</form>

<script>
(function () {
  var form = document.getElementById('buy-form');
  if (!form) return;
  var sym = <?= json_encode(trim((string)config('currency_symbol', ''))) ?>;
  var cname = <?= json_encode(currency_name()) ?>;
  var quoteUrl = <?= json_encode(url('shop/quote'), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  function fmt(n) {
    n = Number(n || 0).toFixed(2);
    return sym !== '' ? sym + n : n + ' ' + cname;
  }
  function setText(id, txt) { var el = document.getElementById(id); if (el) el.textContent = txt; }
  function province() {
    var sel = document.getElementById('buy-address');
    if (sel && sel.selectedOptions && sel.selectedOptions[0]) {
      return sel.selectedOptions[0].getAttribute('data-province') || '';
    }
    var inp = form.querySelector('input[name="province"]');
    return inp ? inp.value : '';
  }
  function refresh() {
    var fd = new FormData();
    fd.append('_csrf', window.CB_CSRF || '');
    fd.append('mode', 'single');
    fd.append('item_id', form.querySelector('input[name="item_id"]').value);
    fd.append('sku_id', form.querySelector('input[name="sku_id"]').value);
    fd.append('quantity', form.querySelector('input[name="quantity"]').value);
    fd.append('coupon_claim_id', (document.getElementById('buy-coupon') || {}).value || '0');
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
      setText('buy-sum-goods', fmt(t.goods_amount));
      setText('buy-sum-ship', fmt(t.shipping_fee));
      setText('buy-sum-discount', '- ' + fmt(t.discount_amount));
      setText('buy-sum-pay', fmt(t.pay_amount));
    }).catch(function () {});
  }
  form.addEventListener('change', function (e) {
    var t = e.target;
    if (!t) return;
    if (t.matches('#buy-address, #buy-coupon, input[name="province"]')) {
      refresh();
    }
  });
})();
</script>
