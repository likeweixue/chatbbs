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
$st = (string)$order['status'];
$cls = $statusClass[$st] ?? 'is-cancelled';
$refundStatus = [0 => L('待处理'), 1 => L('已同意退款'), 2 => L('已拒绝'), 3 => L('已撤销')];
$canApplyRefund = !empty($is_owner) && in_array($st, ['paid', 'shipped', 'completed'], true);
$canShip = !empty($is_seller) && $st === 'paid';
$isAdmin = \App\Core\Auth::isAdmin();
$reviewsByItem = $reviews_by_item ?? [];
$complaint = $complaint ?? null;
$service = $service ?? ['configured' => false];
$complaintStatus = [0 => L('待处理'), 1 => L('处理中'), 2 => L('已处理'), 3 => L('已驳回')];
?>
<?= \App\Core\View::partial('shop/_nav', ['active' => 'orders', 'cart_count' => $cart_count ?? 0, 'can_post' => false]) ?>

<div class="cb-card">
  <div class="cb-card__header">
    <?= L('订单详情') ?>
    <span class="more"><?= L('订单号') ?>：<?= h((string)$order['order_no']) ?></span>
  </div>
  <div class="cb-card__body">
    <div class="cb-shop-order__head">
      <div class="cb-shop-order__no">
        <span class="cb-shop-status <?= h($cls) ?>"><?= h($STATUS[$st] ?? $st) ?></span>
        <span class="text-xs text-muted"><?= L('下单时间') ?>：<?= h(format_date((string)$order['created_at'])) ?></span>
        <?php if (!empty($shop)): ?>
          <span class="cb-tag"><?= L('店铺') ?>：<?= h((string)$shop['name']) ?></span>
        <?php else: ?>
          <span class="cb-tag"><?= L('平台自营') ?></span>
        <?php endif; ?>
      </div>
      <div class="cb-shop-row-acts">
        <?php if ($isAdmin): ?>
          <a class="cb-btn sm" href="<?= h(admin_url('shop-orders/view/' . (int)$order['id'])) ?>"><?= L('后台查看') ?></a>
        <?php endif; ?>
        <?php if (!empty($is_owner) || !empty($is_seller)): ?>
          <form method="post" action="<?= h(url('shop/im/start')) ?>" style="display:inline">
            <?= csrf_field() ?>
            <input type="hidden" name="type" value="item">
            <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
            <button class="cb-btn sm primary" type="submit"><?= cb_icon('comment') ?> <?= (!empty($is_seller) && empty($is_owner)) ? L('联系买家') : L('联系卖家') ?></button>
          </form>
        <?php endif; ?>
        <a class="cb-btn sm" href="<?= h(url('shop/service?order=' . (int)$order['id'])) ?>"><?= L('客服 / 投诉') ?></a>
        <a class="cb-btn sm" href="<?= h(url('shop/orders')) ?>"><?= L('返回订单列表') ?></a>
      </div>
    </div>

    <?php if ($st === 'pending' && !empty($is_owner)): ?>
      <div class="cb-alert info" style="margin-top:12px;display:flex;align-items:center;gap:10px;flex-wrap:wrap">
        <span><?= L('订单待支付，请尽快完成付款。') ?><?php if (!empty($order['expire_at'])): ?> <?= L('支付截止') ?>：<?= h(format_date((string)$order['expire_at'])) ?>（<?= L('超时自动取消') ?>）<?php endif; ?></span>
        <a class="cb-btn sm primary" href="<?= h(url('shop/pay/' . (int)$order['id'])) ?>"><?= L('去支付') ?></a>
        <form method="post" action="<?= h(url('shop/order/' . (int)$order['id'] . '/cancel')) ?>" style="display:inline">
          <?= csrf_field() ?>
          <button class="cb-btn sm danger" type="submit" data-confirm="<?= L('确定取消该订单？') ?>"><?= L('取消订单') ?></button>
        </form>
      </div>
    <?php elseif ($st === 'shipped' && !empty($is_owner)): ?>
      <div class="cb-alert info" style="margin-top:12px;display:flex;align-items:center;gap:10px;flex-wrap:wrap">
        <span><?= L('卖家已发货，收到商品后请确认收货。') ?><?php if ((string)$order['tracking_company'] !== '' || (string)$order['tracking_no'] !== ''): ?> · <?= h((string)$order['tracking_company']) ?> <?= h((string)$order['tracking_no']) ?><?php endif; ?></span>
        <form method="post" action="<?= h(url('shop/order/' . (int)$order['id'] . '/confirm')) ?>" style="display:inline">
          <?= csrf_field() ?>
          <button class="cb-btn sm primary" type="submit" data-confirm="<?= L('确认已收到商品？') ?>"><?= L('确认收货') ?></button>
        </form>
      </div>
    <?php endif; ?>

    <?php if ($canShip): ?>
      <div class="cb-card" style="margin-top:12px">
        <div class="cb-card__header"><?= L('订单发货') ?></div>
        <div class="cb-card__body">
          <form class="cb-shop-form-grid" method="post" action="<?= h(url('shop/seller/order/' . (int)$order['id'] . '/ship')) ?>">
            <?= csrf_field() ?>
            <div class="cb-form-item">
              <label><?= L('物流公司') ?></label>
              <input class="cb-input" type="text" name="tracking_company" maxlength="60" value="<?= h((string)$order['tracking_company']) ?>" placeholder="<?= L('如：顺丰速运') ?>">
            </div>
            <div class="cb-form-item">
              <label><?= L('物流单号') ?></label>
              <input class="cb-input" type="text" name="tracking_no" maxlength="80" value="<?= h((string)$order['tracking_no']) ?>" placeholder="<?= L('请输入物流单号') ?>">
            </div>
            <div class="cb-shop-actions cb-shop-form-grid__full">
              <button class="cb-btn primary" type="submit"><?= L('确认发货') ?></button>
            </div>
          </form>
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="cb-card">
  <div class="cb-card__header"><?= L('商品清单') ?></div>
  <div class="cb-card__body">
    <?php foreach ($items as $it): ?>
      <div class="cb-shop-order-item">
        <div class="cb-shop-table__item">
          <a class="cb-shop-table__thumb" href="<?= h(url('shop/' . (int)$it['item_id'])) ?>">
            <?php if (trim((string)$it['image']) !== ''): ?><img src="<?= h((string)$it['image']) ?>" alt=""><?php else: ?><span><?= L('无图') ?></span><?php endif; ?>
          </a>
          <div>
            <a href="<?= h(url('shop/' . (int)$it['item_id'])) ?>"><b><?= h((string)$it['title']) ?></b></a>
            <div class="text-xs text-muted">
              <?php if (trim((string)$it['sku_name']) !== ''): ?><?= L('规格') ?>：<?= h((string)$it['sku_name']) ?> · <?php endif; ?>
              <?= money((float)$it['price']) ?> × <?= (int)$it['quantity'] ?>
            </div>
          </div>
        </div>
        <b><?= money((float)$it['subtotal']) ?></b>
      </div>
    <?php endforeach; ?>

    <div class="cb-shop-summary cb-shop-summary--inline">
      <div class="cb-shop-summary__row"><span><?= L('商品金额') ?></span><b><?= money((float)$order['goods_amount']) ?></b></div>
      <div class="cb-shop-summary__row"><span><?= L('运费') ?></span><b><?= money((float)$order['shipping_fee']) ?></b></div>
      <div class="cb-shop-summary__row"><span><?= L('优惠券') ?></span><b>- <?= money((float)$order['discount_amount']) ?></b></div>
      <div class="cb-shop-summary__row is-total"><span><?= L('实付金额') ?></span><b><?= money((float)$order['pay_amount']) ?></b></div>
    </div>
  </div>
</div>

<?php if (!empty($review_enable) && !empty($is_owner) && $st === 'completed'): ?>
  <?php
  $pendingReview = [];
  foreach ($items as $it) {
      if (empty($reviewed[(int)$it['id']])) { $pendingReview[] = $it; }
  }
  ?>
  <?php if ($pendingReview): ?>
    <div class="cb-card">
      <div class="cb-card__header"><?= L('评价商品') ?></div>
      <div class="cb-card__body">
        <?php foreach ($pendingReview as $it): ?>
          <form class="cb-shop-review-form" method="post" enctype="multipart/form-data" action="<?= h(url('shop/review')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="order_item_id" value="<?= (int)$it['id'] ?>">
            <div class="cb-shop-review-form__title"><b><?= h((string)$it['title']) ?></b></div>
            <div class="cb-shop-form-grid">
              <div class="cb-form-item">
                <label><?= L('评分') ?></label>
                <select class="cb-select" name="rating">
                  <option value="5">5 <?= L('分') ?> - <?= L('非常满意') ?></option>
                  <option value="4">4 <?= L('分') ?> - <?= L('满意') ?></option>
                  <option value="3">3 <?= L('分') ?> - <?= L('一般') ?></option>
                  <option value="2">2 <?= L('分') ?> - <?= L('不满意') ?></option>
                  <option value="1">1 <?= L('分') ?> - <?= L('很差') ?></option>
                </select>
              </div>
              <div class="cb-form-item" style="display:flex;align-items:flex-end">
                <label class="cb-shop-check" style="margin:0">
                  <input type="checkbox" name="anonymous" value="1">
                  <span><?= L('匿名评价') ?></span>
                </label>
              </div>
              <div class="cb-form-item cb-shop-form-grid__full">
                <label><?= L('评价内容') ?></label>
                <textarea class="cb-textarea" name="content" rows="3" maxlength="500" placeholder="<?= L('说说商品的使用感受吧（最多 500 字）') ?>"></textarea>
              </div>
              <div class="cb-form-item cb-shop-form-grid__full">
                <label><?= L('晒图（选填，最多 3 张）') ?></label>
                <input class="cb-input" type="file" name="review_files[]" accept="image/*" multiple>
              </div>
            </div>
            <button class="cb-btn primary" type="submit"><?= L('发布评价') ?></button>
          </form>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

  <?php
  $reviewedItems = [];
  foreach ($items as $it) {
      if (!empty($reviewsByItem[(int)$it['id']])) { $reviewedItems[] = $it; }
  }
  ?>
  <?php if ($reviewedItems): ?>
    <div class="cb-card">
      <div class="cb-card__header"><?= L('我的评价') ?></div>
      <div class="cb-card__body">
        <?php foreach ($reviewedItems as $it):
          $rv = $reviewsByItem[(int)$it['id']];
          $rvImgs = \App\Models\ShopReview::images($rv['images'] ?? '');
          $appImgs = \App\Models\ShopReview::images($rv['append_images'] ?? '');
        ?>
          <div class="cb-shop-review">
            <div class="cb-shop-review__main">
              <div class="cb-shop-review__head">
                <b><?= h((string)$it['title']) ?></b>
                <span class="cb-shop-stars"><?= str_repeat('★', max(1, min(5, (int)$rv['rating']))) ?></span>
                <span class="text-xs text-muted"><?= h(format_date((string)$rv['created_at'])) ?></span>
              </div>
              <div class="cb-shop-review__text"><?= nl2br(h((string)$rv['content'])) ?></div>
              <?php if ($rvImgs): ?>
                <div class="cb-shop-review__imgs">
                  <?php foreach ($rvImgs as $u): ?>
                    <a href="<?= h($u) ?>" target="_blank" rel="noopener"><img src="<?= h($u) ?>" alt="" loading="lazy"></a>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
              <?php if (!empty($rv['append_at'])): ?>
                <div class="cb-shop-review__append">
                  <div class="cb-shop-review__sub"><?= L('追评') ?> <span class="text-xs text-muted"><?= h(format_date((string)$rv['append_at'])) ?></span></div>
                  <?php if (trim((string)$rv['append_content']) !== ''): ?><div><?= nl2br(h((string)$rv['append_content'])) ?></div><?php endif; ?>
                  <?php if ($appImgs): ?>
                    <div class="cb-shop-review__imgs">
                      <?php foreach ($appImgs as $u): ?>
                        <a href="<?= h($u) ?>" target="_blank" rel="noopener"><img src="<?= h($u) ?>" alt="" loading="lazy"></a>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                </div>
              <?php else: ?>
                <details class="cb-shop-review__appendbox">
                  <summary><?= L('追加追评') ?></summary>
                  <form method="post" enctype="multipart/form-data" action="<?= h(url('shop/review/append')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="review_id" value="<?= (int)$rv['id'] ?>">
                    <textarea class="cb-textarea" name="append_content" rows="2" maxlength="500" placeholder="<?= L('使用一段时间后的感受（最多 500 字）') ?>"></textarea>
                    <div class="cb-shop-actions" style="margin-top:8px">
                      <input class="cb-input" type="file" name="append_files[]" accept="image/*" multiple>
                      <button class="cb-btn sm primary" type="submit"><?= L('发布追评') ?></button>
                    </div>
                  </form>
                </details>
              <?php endif; ?>
              <?php if (trim((string)($rv['reply'] ?? '')) !== ''): ?>
                <div class="cb-shop-review__reply"><?= L('商家回复') ?>：<?= nl2br(h((string)$rv['reply'])) ?></div>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>
<?php endif; ?>

<?php if (!empty($refund)): ?>
  <div class="cb-card">
    <div class="cb-card__header">
      <?= L('售后记录') ?>
      <span class="more"><?= h($refundStatus[(int)$refund['status']] ?? '') ?></span>
    </div>
    <div class="cb-card__body">
      <div class="cb-shop-order-meta">
        <div><span><?= L('类型') ?></span><b><?= (string)$refund['type'] === 'return' ? L('退货退款') : L('仅退款') ?></b></div>
        <div><span><?= L('退款金额') ?></span><b><?= money((float)$refund['amount']) ?></b></div>
        <div><span><?= L('原因') ?></span><b><?= h((string)$refund['reason']) ?></b></div>
        <div><span><?= L('申请时间') ?></span><b><?= h(format_date((string)$refund['created_at'])) ?></b></div>
        <?php if (trim((string)$refund['description']) !== ''): ?>
          <div style="grid-column:1/-1"><span><?= L('问题描述') ?></span><b><?= nl2br(h((string)$refund['description'])) ?></b></div>
        <?php endif; ?>
        <?php if (trim((string)$refund['seller_note']) !== ''): ?>
          <div style="grid-column:1/-1"><span><?= L('处理说明') ?></span><b><?= nl2br(h((string)$refund['seller_note'])) ?></b></div>
        <?php endif; ?>
        <?php if (!empty($refund['handled_at'])): ?>
          <div><span><?= L('处理时间') ?></span><b><?= h(format_date((string)$refund['handled_at'])) ?></b></div>
        <?php endif; ?>
      </div>
      <?php if ((int)$refund['status'] === 0 && !empty($is_owner)): ?>
        <form method="post" action="<?= h(url('shop/refund/' . (int)$refund['id'] . '/cancel')) ?>" style="margin-top:10px">
          <?= csrf_field() ?>
          <button class="cb-btn danger" type="submit" data-confirm="<?= L('确定撤销这次退款申请？') ?>"><?= L('撤销退款申请') ?></button>
        </form>
        <div class="text-xs text-muted" style="margin-top:8px">
          <?= L('退款申请正在处理中。如商家或平台长时间未处理，可') ?>
          <a href="<?= h(url('shop/service?order=' . (int)$order['id'])) ?>"><?= L('联系平台客服 / 投诉') ?></a>。
        </div>
      <?php endif; ?>
      <?php if ((int)$refund['status'] === 2 && !empty($is_owner)): ?>
        <div class="cb-alert warning" style="margin-top:12px;display:flex;align-items:center;gap:10px;flex-wrap:wrap">
          <span><?= L('退款申请被拒绝。如果你认为商家存在欺诈、商品问题或对处理结果不满意，可以申请平台介入。') ?></span>
          <a class="cb-btn danger sm" href="<?= h(url('shop/service?order=' . (int)$order['id'])) ?>"><?= L('申请平台介入') ?></a>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<?php if (!empty($complaint)): ?>
  <?php
  $cSt = (int)$complaint['status'];
  $cCls = $cSt === 2 ? 'is-completed' : ($cSt === 3 ? 'is-cancelled' : 'is-pending');
  $cEvid = \App\Models\ShopComplaint::images($complaint['evidence'] ?? '');
  ?>
  <div class="cb-card">
    <div class="cb-card__header">
      <?= L('投诉 / 平台介入进度') ?>
      <span class="more"><span class="cb-shop-status <?= h($cCls) ?>"><?= h($complaintStatus[$cSt] ?? '') ?></span></span>
    </div>
    <div class="cb-card__body">
      <div class="cb-shop-complaint">
        <div class="cb-shop-complaint__head">
          <div>
            <b><?= h((string)$complaint['title']) ?></b>
            <span class="text-xs text-muted"><?= h(format_date((string)$complaint['created_at'])) ?></span>
          </div>
          <a class="cb-btn sm" href="<?= h(url('shop/service?order=' . (int)$order['id'])) ?>"><?= L('查看 / 补充投诉') ?></a>
        </div>
        <div class="cb-shop-complaint__text"><?= nl2br(h((string)$complaint['content'])) ?></div>
        <?php if ($cEvid): ?>
          <div class="cb-shop-review__imgs">
            <?php foreach ($cEvid as $u): ?>
              <a href="<?= h($u) ?>" target="_blank" rel="noopener"><img src="<?= h($u) ?>" alt="" loading="lazy"></a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <?php if (trim((string)($complaint['reply'] ?? '')) !== ''): ?>
          <div class="cb-shop-complaint__reply">
            <b><?= L('平台回复') ?>：</b><?= nl2br(h((string)$complaint['reply'])) ?>
            <?php if (!empty($complaint['handled_at'])): ?><span class="text-xs text-muted">（<?= h(format_date((string)$complaint['handled_at'])) ?>）</span><?php endif; ?>
          </div>
        <?php else: ?>
          <div class="text-xs text-muted" style="margin-top:8px"><?= L('平台已收到投诉，正在等待处理。') ?></div>
        <?php endif; ?>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php if ($canApplyRefund): ?>
  <div class="cb-card" id="refund">
    <div class="cb-card__header"><?= L('申请售后') ?></div>
    <div class="cb-card__body">
      <form method="post" action="<?= h(url('shop/order/' . (int)$order['id'] . '/refund')) ?>">
        <?= csrf_field() ?>
        <div class="cb-shop-form-grid">
          <div class="cb-form-item">
            <label><?= L('售后类型') ?></label>
            <select class="cb-select" name="type">
              <option value="refund"><?= L('仅退款') ?></option>
              <option value="return"><?= L('退货退款') ?></option>
            </select>
          </div>
          <div class="cb-form-item">
            <label><?= L('申请原因') ?> <em class="cb-req">*</em></label>
            <input class="cb-input" type="text" name="reason" maxlength="100" required placeholder="<?= L('如：商品与描述不符') ?>">
          </div>
          <div class="cb-form-item cb-shop-form-grid__full">
            <label><?= L('问题描述') ?></label>
            <textarea class="cb-textarea" name="description" rows="3" maxlength="500" placeholder="<?= L('请详细描述遇到的问题（最多 500 字）') ?>"></textarea>
          </div>
        </div>
        <div class="cb-shop-actions">
          <button class="cb-btn danger" type="submit" data-confirm="<?= L('确定提交售后申请？提交后订单将进入退款处理中。') ?>"><?= L('提交申请') ?></button>
          <a class="cb-btn" href="<?= h(url('shop/service?order=' . (int)$order['id'])) ?>"><?= L('联系平台 / 投诉商家') ?></a>
        </div>
      </form>
      <div class="text-xs text-muted" style="margin-top:8px"><?= L('遇到商家欺诈、收款不发货、拒绝退款等情况，请直接提交投诉，平台会介入处理。') ?></div>
    </div>
  </div>
<?php endif; ?>

<?php if (trim((string)$order['tracking_company']) !== '' || trim((string)$order['tracking_no']) !== ''): ?>
  <div class="cb-card">
    <div class="cb-card__header">
      <?= L('物流信息') ?>
      <span class="more">
        <?= h(trim((string)$order['tracking_company'])) ?> <?= h(trim((string)$order['tracking_no'])) ?>
        <?php if (trim((string)$order['tracking_no']) !== ''): ?>
          <button type="button" class="cb-btn sm" id="logi-btn" data-url="<?= h(url('shop/logistics/' . (int)$order['id'])) ?>"><?= L('查看物流轨迹') ?></button>
        <?php endif; ?>
      </span>
    </div>
    <div class="cb-card__body">
      <div id="logi-box" class="text-sm text-muted" hidden></div>
    </div>
  </div>
  <script>
  (function () {
    var btn = document.getElementById('logi-btn');
    if (!btn) return;
    var box = document.getElementById('logi-box');
    function esc(s) {
      return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
      });
    }
    btn.addEventListener('click', function () {
      if (btn.getAttribute('data-loaded') === '1') {
        box.hidden = !box.hidden;
        return;
      }
      box.hidden = false;
      box.innerHTML = '<?= L('正在查询物流轨迹...') ?>';
      fetch(btn.getAttribute('data-url'), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          btn.setAttribute('data-loaded', '1');
          if (!res || !res.ok) {
            box.innerHTML = '<div class="text-muted">' + esc((res && res.msg) || '<?= L('暂无物流信息') ?>') + '</div>';
            return;
          }
          var d = res.data || {};
          if (!d.list || !d.list.length) {
            box.innerHTML = '<div class="text-muted">' + esc(res.msg || '<?= L('暂无物流信息') ?>') + '</div>';
            return;
          }
          var html = '<div class="cb-shop-timeline">';
          d.list.forEach(function (it) {
            html += '<div class="cb-shop-timeline__item"><span class="cb-shop-timeline__dot"></span><div>'
              + '<div class="text-sm">' + esc(it.context) + '</div>'
              + '<div class="text-xs text-muted">' + esc(it.time) + '</div>'
              + '</div></div>';
          });
          html += '</div>';
          box.innerHTML = html;
        })
        .catch(function () {
          box.innerHTML = '<div class="text-muted"><?= L('物流查询失败，请稍后再试') ?></div>';
        });
    });
  })();
  </script>
<?php endif; ?>

<div class="cb-card">
  <div class="cb-card__header"><?= L('订单信息') ?></div>
  <div class="cb-card__body">
    <div class="cb-shop-order-meta">
      <div><span><?= L('订单编号') ?></span><b><?= h((string)$order['order_no']) ?></b></div>
      <div><span><?= L('订单状态') ?></span><b><?= h($STATUS[$st] ?? $st) ?></b></div>
      <div><span><?= L('支付方式') ?></span><b><?= h((string)($order['payment_method'] ?: '-')) ?></b></div>
      <div><span><?= L('支付单号') ?></span><b><?= h((string)($order['pay_trade_no'] ?: '-')) ?></b></div>
      <div><span><?= L('下单时间') ?></span><b><?= h(format_date((string)$order['created_at'])) ?></b></div>
      <div><span><?= L('支付时间') ?></span><b><?= $order['paid_at'] ? h(format_date((string)$order['paid_at'])) : '-' ?></b></div>
      <div><span><?= L('发货时间') ?></span><b><?= $order['shipped_at'] ? h(format_date((string)$order['shipped_at'])) : '-' ?></b></div>
      <div><span><?= L('完成时间') ?></span><b><?= $order['completed_at'] ? h(format_date((string)$order['completed_at'])) : '-' ?></b></div>
      <div><span><?= L('物流公司') ?></span><b><?= h((string)($order['tracking_company'] ?: '-')) ?></b></div>
      <div><span><?= L('物流单号') ?></span><b><?= h((string)($order['tracking_no'] ?: '-')) ?></b></div>
      <div><span><?= L('收货人') ?></span><b><?= h((string)$order['contact_name']) ?> <?= h((string)$order['contact_phone']) ?></b></div>
      <div><span><?= L('收货地址') ?></span><b><?= h((string)$order['address_text']) ?></b></div>
      <?php if (trim((string)$order['remark']) !== ''): ?>
        <div style="grid-column:1/-1"><span><?= L('买家备注') ?></span><b><?= nl2br(h((string)$order['remark'])) ?></b></div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php if (!empty($logs)): ?>
  <div class="cb-card">
    <div class="cb-card__header"><?= L('订单日志') ?></div>
    <div class="cb-card__body">
      <div class="cb-shop-timeline">
        <?php foreach ($logs as $lg): ?>
          <div class="cb-shop-timeline__item">
            <span class="cb-shop-timeline__dot"></span>
            <div>
              <div class="text-sm"><?= h((string)$lg['note'] !== '' ? (string)$lg['note'] : (string)$lg['action']) ?></div>
              <div class="text-xs text-muted"><?= h(format_date((string)$lg['created_at'])) ?></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
<?php endif; ?>
