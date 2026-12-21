<?php
$claimedCounts = $claimed_counts ?? [];
$now = time();
?>
<?= \App\Core\View::partial('shop/_nav', ['active' => 'coupons', 'cart_count' => $cart_count ?? 0, 'can_post' => false]) ?>

<div class="cb-card">
  <div class="cb-card__header"><?= L('领券中心') ?></div>
  <div class="cb-card__body">
    <?php if (empty($available)): ?>
      <div class="cb-empty" style="padding:24px"><?= L('暂无可领取的优惠券') ?></div>
    <?php else: ?>
      <div class="cb-shop-coupons">
        <?php foreach ($available as $c):
          $got = (int)($claimedCounts[(int)$c['id']] ?? 0) >= max(1, (int)$c['per_user']);
          $left = (int)$c['total'] > 0 ? max(0, (int)$c['total'] - (int)$c['claimed']) : -1;
        ?>
          <div class="cb-shop-coupon<?= $got ? ' is-used' : '' ?>">
            <div class="cb-shop-coupon__main">
              <b><?= h((string)$c['title']) ?></b>
              <div class="cb-shop-coupon__rule"><?= h(\App\Models\ShopCoupon::label($c)) ?></div>
              <div class="text-xs text-muted">
                <?= (int)$c['shop_id'] > 0 ? L('店铺券') . '：' . h((string)($c['shop_name'] ?: ('#' . (int)$c['shop_id']))) : L('平台通用券') ?>
                <?php if (!empty($c['start_at']) || !empty($c['end_at'])): ?>
                  · <?= $c['start_at'] ? h(format_date((string)$c['start_at'], 'Y-m-d')) : L('即日起') ?> ~ <?= $c['end_at'] ? h(format_date((string)$c['end_at'], 'Y-m-d')) : L('长期') ?>
                <?php endif; ?>
                · <?= $left < 0 ? L('不限量') : L('剩余') . ' ' . $left . ' 张' ?>
              </div>
            </div>
            <div class="cb-shop-coupon__act">
              <?php if ($got): ?>
                <span class="cb-btn sm disabled"><?= L('已领取') ?></span>
              <?php else: ?>
                <form method="post" action="<?= h(url('shop/coupons/' . (int)$c['id'] . '/claim')) ?>">
                  <?= csrf_field() ?>
                  <button class="cb-btn sm primary" type="submit"><?= L('立即领取') ?></button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="cb-card">
  <div class="cb-card__header"><?= L('我的优惠券') ?><span class="more"><?= count($mine ?? []) ?> 张</span></div>
  <div class="cb-card__body">
    <?php if (empty($mine)): ?>
      <div class="cb-empty" style="padding:24px"><?= L('还没有优惠券，去领券中心看看吧') ?></div>
    <?php else: ?>
      <div class="cb-shop-coupons">
        <?php foreach ($mine as $c):
          $used = (int)$c['status'] === 1;
          $expired = !$used && (
              (int)($c['coupon_status'] ?? 0) !== 1
              || (!empty($c['end_at']) && strtotime((string)$c['end_at']) < $now)
              || (!empty($c['start_at']) && strtotime((string)$c['start_at']) > $now)
          );
          $stateText = $used ? L('已使用') : ($expired ? L('已失效') : L('可使用'));
        ?>
          <div class="cb-shop-coupon<?= ($used || $expired) ? ' is-used' : '' ?>">
            <div class="cb-shop-coupon__main">
              <b><?= h((string)$c['title']) ?></b>
              <div class="cb-shop-coupon__rule"><?= h(\App\Models\ShopCoupon::label($c)) ?></div>
              <div class="text-xs text-muted">
                <?= (int)$c['shop_id'] > 0 ? L('店铺券') : L('平台通用券') ?>
                <?php if (!empty($c['start_at']) || !empty($c['end_at'])): ?>
                  · <?= $c['start_at'] ? h(format_date((string)$c['start_at'], 'Y-m-d')) : L('即日起') ?> ~ <?= $c['end_at'] ? h(format_date((string)$c['end_at'], 'Y-m-d')) : L('长期') ?>
                <?php endif; ?>
              </div>
            </div>
            <div class="cb-shop-coupon__act">
              <span class="cb-shop-status <?= $used ? 'is-cancelled' : ($expired ? 'is-refunded' : 'is-completed') ?>"><?= h($stateText) ?></span>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
