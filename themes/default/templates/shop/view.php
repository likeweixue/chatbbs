<?php
$images = array_values(array_filter((array)($images ?? []), static fn($u) => trim((string)$u) !== ''));
$mainImg = $images[0] ?? '';
$skus = $skus ?? [];
$firstSku = $skus[0] ?? null;
$displayPrice = $firstSku ? (float)$firstSku['price'] : (float)$item['price'];
$displayStock = $firstSku ? (int)$firstSku['stock'] : (int)$item['stock'];
$avg = (float)($rating['avg'] ?? 0);
$cnt = (int)($rating['count'] ?? 0);
$loggedIn = \App\Core\Auth::check();
$stars = static function (int $n): string {
    $n = max(0, min(5, $n));
    return str_repeat('★', $n) . str_repeat('☆', 5 - $n);
};
?>
<?= \App\Core\View::partial('shop/_nav', ['active' => '', 'cart_count' => $cart_count ?? 0, 'can_post' => false]) ?>

<div class="cb-shop-detail">
  <div class="cb-card cb-shop-gallery">
    <div class="cb-shop-gallery__main" id="shop-gallery-main">
      <?php if ($mainImg !== ''): ?>
        <img src="<?= h($mainImg) ?>" alt="<?= h((string)$item['title']) ?>">
      <?php else: ?>
        <span><?= L('暂无图片') ?></span>
      <?php endif; ?>
    </div>
    <?php if (count($images) > 1): ?>
      <div class="cb-shop-gallery__thumbs">
        <?php foreach ($images as $i => $img): ?>
          <button type="button" class="cb-shop-thumb<?= $i === 0 ? ' on' : '' ?>" data-src="<?= h($img) ?>">
            <img src="<?= h($img) ?>" alt="">
          </button>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <div class="cb-card cb-shop-info">
    <div class="cb-card__body">
      <h1 class="cb-shop-title"><?= h((string)$item['title']) ?></h1>
      <div class="cb-shop-meta">
        <span><?= L('已售') ?> <?= (int)($item['sales'] ?? 0) ?></span>
        <span><?= L('浏览') ?> <?= (int)($item['views'] ?? 0) ?></span>
        <?php if (!empty($category)): ?>
          <a href="<?= h(url('shops?category=' . (int)$category['id'])) ?>"><?= h((string)$category['name']) ?></a>
        <?php endif; ?>
        <?php if (!empty($shop)): ?>
          <a href="<?= h(url('shop/store/' . (int)$shop['id'])) ?>"><?= L('店铺') ?>：<?= h((string)$shop['name']) ?></a>
        <?php endif; ?>
        <span><?= L('卖家') ?>：<?= h((string)$item['username']) ?></span>
        <a href="<?= h(url('shop/service?item=' . (int)$item['id'] . (!empty($shop) ? '&shop=' . (int)$shop['id'] : ''))) ?>"><?= L('举报 / 投诉') ?></a>
      </div>

      <div class="cb-shop-rating">
        <span class="cb-shop-stars"><?= $stars((int)round($avg)) ?></span>
        <?php if ($cnt > 0): ?>
          <b><?= number_format($avg, 1) ?></b><span class="text-xs text-muted">（<?= $cnt ?> <?= L('条评价') ?>）</span>
        <?php else: ?>
          <span class="text-xs text-muted"><?= L('暂无评价') ?></span>
        <?php endif; ?>
        <?php if (!empty($item['audit_status']) && (int)$item['audit_status'] === 0): ?>
          <span class="cb-shop-status is-pending"><?= L('审核中') ?></span>
        <?php endif; ?>
      </div>

      <div class="cb-shop-pricebox">
        <span class="cb-shop-price" id="shop-price"><?= money($displayPrice) ?></span>
        <span class="text-sm text-muted" id="shop-stock-text"><?= L('库存') ?> <?= $displayStock ?></span>
      </div>

      <?php if ($skus): ?>
        <div class="cb-shop-skus" id="shop-skus">
          <?php foreach ($skus as $i => $s): ?>
            <label class="cb-shop-sku<?= $i === 0 ? ' on' : '' ?>">
              <input type="radio" name="sku_pick" value="<?= (int)$s['id'] ?>"
                     data-price="<?= h(number_format((float)$s['price'], 2, '.', '')) ?>"
                     data-stock="<?= (int)$s['stock'] ?>"<?= $i === 0 ? ' checked' : '' ?>>
              <span class="cb-shop-sku__name"><?= h((string)$s['name']) ?></span>
              <span class="cb-shop-sku__price"><?= money((float)$s['price']) ?></span>
              <span class="cb-shop-sku__stock"><?= L('库存') ?> <?= (int)$s['stock'] ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <div class="cb-shop-qty">
        <span class="cb-shop-qty__label"><?= L('数量') ?></span>
        <div class="cb-shop-qty__box">
          <button type="button" data-qty="-1" aria-label="<?= L('减少') ?>">−</button>
          <input type="number" id="shop-qty" value="1" min="1" max="<?= max(1, $displayStock) ?>" inputmode="numeric">
          <button type="button" data-qty="1" aria-label="<?= L('增加') ?>">+</button>
        </div>
      </div>

      <?php if ($can_buy): ?>
        <div class="cb-shop-actions">
          <form id="shop-cart-form" method="post" action="<?= h(url('shop/cart/add')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="item_id" value="<?= (int)$item['id'] ?>">
            <input type="hidden" name="sku_id" id="shop-sku-id" value="<?= $firstSku ? (int)$firstSku['id'] : 0 ?>">
            <input type="hidden" name="quantity" id="shop-qty-hidden" value="1">
            <button class="cb-btn lg" type="submit"<?= $displayStock <= 0 ? ' disabled' : '' ?>><?= $displayStock > 0 ? L('加入购物车') : L('已售罄') ?></button>
          </form>
          <form id="shop-buy-form" method="post" action="<?= h(url('shop/' . (int)$item['id'] . '/buy')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="sku_id" id="shop-buy-sku-id" value="<?= $firstSku ? (int)$firstSku['id'] : 0 ?>">
            <input type="hidden" name="quantity" id="shop-buy-qty" value="1">
            <button class="cb-btn primary lg" type="submit"<?= $displayStock <= 0 ? ' disabled' : '' ?>><?= L('立即购买') ?></button>
          </form>
          <form method="post" action="<?= h(url('shop/' . (int)$item['id'] . '/favorite')) ?>">
            <?= csrf_field() ?>
            <button class="cb-btn lg<?= !empty($is_favorite) ? ' is-faved' : '' ?>" type="submit">
              <?= !empty($is_favorite) ? '★ ' . L('已收藏') : '☆ ' . L('收藏') ?>
            </button>
          </form>
          <form method="post" action="<?= h(url('shop/im/start')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="type" value="item">
            <input type="hidden" name="item_id" value="<?= (int)$item['id'] ?>">
            <?php if (!empty($item['shop_id'])): ?><input type="hidden" name="shop_id" value="<?= (int)$item['shop_id'] ?>"><?php endif; ?>
            <button class="cb-btn lg" type="submit"><?= cb_icon('comment') ?> <?= L('联系卖家') ?></button>
          </form>
        </div>
      <?php else: ?>
        <div class="cb-shop-msg"><?= L('这是你发布的商品，不能购买自己的商品。') ?></div>
      <?php endif; ?>

      <?php if (!empty($can_manage)): ?>
        <div class="cb-shop-manage">
          <a class="cb-btn sm" href="<?= h(url('shop/' . (int)$item['id'] . '/edit')) ?>"><?= L('编辑商品') ?></a>
          <form method="post" action="<?= h(url('shop/' . (int)$item['id'] . '/delete')) ?>">
            <?= csrf_field() ?>
            <button class="cb-btn sm danger" type="submit" data-confirm="<?= L('确定删除该商品？删除后无法恢复。') ?>"><?= L('删除商品') ?></button>
          </form>
        </div>
      <?php endif; ?>

      <?php if (trim((string)$item['description']) !== ''): ?>
        <div class="cb-shop-desc"><?= nl2br(h((string)$item['description'])) ?></div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php if (trim((string)$item['content']) !== ''): ?>
  <div class="cb-card">
    <div class="cb-card__header"><?= L('商品详情') ?></div>
    <div class="cb-card__body cb-shop-content"><?= (string)$item['content'] ?></div>
  </div>
<?php endif; ?>

<?php if (!empty($review_enable)): ?>
  <div class="cb-card" id="shop-reviews">
    <div class="cb-card__header">
      <?= L('商品评价') ?>
      <span class="more"><?= $cnt > 0 ? number_format($avg, 1) . ' 分 · ' . $cnt . ' 条评价' : L('暂无评价') ?></span>
    </div>
    <div class="cb-card__body">
      <?php if (empty($reviews)): ?>
        <div class="cb-empty" style="padding:24px"><?= L('还没有评价，购买后可在订单详情中评价') ?></div>
      <?php else: ?>
        <?php foreach ($reviews as $r):
          $isAnon = (int)$r['anonymous'] === 1;
          $rName = $isAnon ? L('匿名用户') : (string)($r['nickname'] ?: $r['username']);
          $rAvatar = $isAnon ? ['avatar' => ''] : ['avatar' => (string)($r['avatar'] ?? '')];
        ?>
          <div class="cb-shop-review">
            <img class="cb-avatar cb-avatar-sm" src="<?= h(avatar_url($rAvatar)) ?>" alt="">
            <div class="cb-shop-review__main">
              <div class="cb-shop-review__head">
                <b><?= h($rName) ?></b>
                <span class="cb-shop-stars"><?= $stars((int)$r['rating']) ?></span>
                <span class="text-xs text-muted"><?= h(format_date((string)$r['created_at'])) ?></span>
              </div>
              <div class="cb-shop-review__text"><?= nl2br(h((string)$r['content'])) ?></div>
              <?php $rvImgs = \App\Models\ShopReview::images($r['images'] ?? ''); ?>
              <?php if ($rvImgs): ?>
                <div class="cb-shop-review__imgs">
                  <?php foreach ($rvImgs as $u): ?>
                    <a href="<?= h($u) ?>" target="_blank" rel="noopener"><img src="<?= h($u) ?>" alt="" loading="lazy"></a>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
              <?php if (!empty($r['append_at'])): ?>
                <?php $appImgs = \App\Models\ShopReview::images($r['append_images'] ?? ''); ?>
                <div class="cb-shop-review__append">
                  <div class="cb-shop-review__sub"><?= L('追评') ?> <span class="text-xs text-muted"><?= h(format_date((string)$r['append_at'])) ?></span></div>
                  <?php if (trim((string)$r['append_content']) !== ''): ?>
                    <div><?= nl2br(h((string)$r['append_content'])) ?></div>
                  <?php endif; ?>
                  <?php if ($appImgs): ?>
                    <div class="cb-shop-review__imgs">
                      <?php foreach ($appImgs as $u): ?>
                        <a href="<?= h($u) ?>" target="_blank" rel="noopener"><img src="<?= h($u) ?>" alt="" loading="lazy"></a>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
              <?php if (trim((string)($r['reply'] ?? '')) !== ''): ?>
                <div class="cb-shop-review__reply"><?= L('商家回复') ?>：<?= nl2br(h((string)$r['reply'])) ?></div>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
      <p class="text-xs text-muted" style="margin:10px 0 0"><?= L('购买并确认收货后，可在订单详情中评价商品。') ?></p>
    </div>
  </div>
<?php endif; ?>

<?php if (!empty($related)): ?>
  <div class="cb-card">
    <div class="cb-card__header"><?= L('相关商品') ?></div>
    <div class="cb-card__body">
      <div class="cb-shop-grid">
        <?php foreach ($related as $it): ?>
          <a class="cb-shop-card" href="<?= h(url('shop/' . (int)$it['id'])) ?>">
            <div class="cb-shop-card__img">
              <?php if (trim((string)$it['image']) !== ''): ?>
                <img src="<?= h((string)$it['image']) ?>" alt="" loading="lazy" decoding="async">
              <?php else: ?>
                <span><?= L('暂无图片') ?></span>
              <?php endif; ?>
            </div>
            <div class="cb-shop-card__main">
              <b class="cb-shop-card__title"><?= h((string)$it['title']) ?></b>
              <div class="cb-shop-card__price"><?= money((float)$it['price']) ?></div>
              <div class="text-xs text-muted"><?= L('已售') ?> <?= (int)($it['sales'] ?? 0) ?></div>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
<?php endif; ?>

<script>
(function () {
  var detail = document.querySelector('.cb-shop-detail');
  if (!detail) return;
  var priceEl = document.getElementById('shop-price');
  var stockEl = document.getElementById('shop-stock-text');
  var qtyEl = document.getElementById('shop-qty');
  var skuIdEls = [document.getElementById('shop-sku-id'), document.getElementById('shop-buy-sku-id')];
  var qtyEls = [document.getElementById('shop-qty-hidden'), document.getElementById('shop-buy-qty')];
  var curPrice = <?= json_encode($displayPrice) ?>;
  var curStock = <?= (int)$displayStock ?>;
  var sym = <?= json_encode(trim((string)config('currency_symbol', ''))) ?>;
  var cname = <?= json_encode(currency_name()) ?>;

  function fmt(n) {
    n = Number(n || 0).toFixed(2);
    return sym !== '' ? sym + n : n + ' ' + cname;
  }
  function clampQty() {
    var max = Math.max(1, curStock);
    var v = parseInt(qtyEl.value, 10) || 1;
    if (v < 1) v = 1;
    if (v > max) v = max;
    qtyEl.value = v;
    qtyEls.forEach(function (el) { if (el) el.value = v; });
  }
  function applySku(radio) {
    if (!radio) return;
    curPrice = parseFloat(radio.getAttribute('data-price')) || 0;
    curStock = parseInt(radio.getAttribute('data-stock'), 10) || 0;
    if (priceEl) priceEl.textContent = fmt(curPrice);
    if (stockEl) stockEl.textContent = '<?= L('库存') ?> ' + curStock;
    skuIdEls.forEach(function (el) { if (el) el.value = radio.value; });
    qtyEl.setAttribute('max', String(Math.max(1, curStock)));
    clampQty();
    detail.querySelectorAll('.cb-shop-sku').forEach(function (l) {
      var r = l.querySelector('input[type=radio]');
      l.classList.toggle('on', !!r && r.checked);
    });
  }
  detail.querySelectorAll('.cb-shop-sku input[type=radio]').forEach(function (r) {
    r.addEventListener('change', function () { applySku(r); });
  });
  qtyEl.addEventListener('input', clampQty);
  qtyEl.addEventListener('change', clampQty);
  detail.querySelectorAll('[data-qty]').forEach(function (b) {
    b.addEventListener('click', function () {
      var v = (parseInt(qtyEl.value, 10) || 1) + parseInt(b.getAttribute('data-qty'), 10);
      qtyEl.value = v;
      clampQty();
    });
  });
  // 图集切换
  var mainBox = document.getElementById('shop-gallery-main');
  detail.querySelectorAll('.cb-shop-thumb').forEach(function (t) {
    t.addEventListener('click', function () {
      var src = t.getAttribute('data-src') || '';
      if (!src || !mainBox) return;
      mainBox.innerHTML = '';
      var img = document.createElement('img');
      img.src = src;
      img.alt = '';
      mainBox.appendChild(img);
      detail.querySelectorAll('.cb-shop-thumb').forEach(function (x) { x.classList.toggle('on', x === t); });
    });
  });
  clampQty();
})();
</script>
