<?php
$reviews = $reviews ?? [];
?>
<?= \App\Core\View::partial('shop/_nav', ['active' => 'seller', 'cart_count' => $cart_count ?? 0, 'can_post' => false]) ?>

<div class="cb-card">
  <div class="cb-card__header">
    <?= L('评价管理') ?>
    <span class="more">
      <?= L('共') ?> <?= (int)($total ?? 0) ?> <?= L('条评价') ?>
      <a class="cb-btn sm" href="<?= h(url('shop/seller')) ?>"><?= L('返回商家中心') ?></a>
    </span>
  </div>
  <div class="cb-card__body">
    <?php if (!$reviews): ?>
      <div class="cb-empty" style="padding:24px"><?= L('暂无买家评价') ?></div>
    <?php else: ?>
      <?php foreach ($reviews as $r):
        $imgs = \App\Models\ShopReview::images($r['images'] ?? '');
        $appImgs = \App\Models\ShopReview::images($r['append_images'] ?? '');
      ?>
        <div class="cb-shop-review">
          <div class="cb-shop-review__main">
            <div class="cb-shop-review__head">
              <b><?= h((string)($r['item_title'] ?? ('#' . $r['item_id']))) ?></b>
              <span class="cb-shop-stars"><?= str_repeat('★', max(1, min(5, (int)$r['rating']))) ?></span>
              <span class="text-xs text-muted"><?= h((string)($r['username'] ?? '')) ?> · <?= h(format_date((string)$r['created_at'])) ?></span>
              <?php if (!empty($r['order_no'])): ?>
                <a class="text-xs" href="<?= h(url('shop/orders/' . (int)$r['order_id'])) ?>"><?= L('订单') ?> <?= h((string)$r['order_no']) ?></a>
              <?php endif; ?>
            </div>
            <div class="cb-shop-review__text"><?= nl2br(h((string)$r['content'])) ?></div>
            <?php if ($imgs): ?>
              <div class="cb-shop-review__imgs">
                <?php foreach ($imgs as $u): ?>
                  <a href="<?= h($u) ?>" target="_blank" rel="noopener"><img src="<?= h($u) ?>" alt="" loading="lazy"></a>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
            <?php if (!empty($r['append_at'])): ?>
              <div class="cb-shop-review__append">
                <div class="cb-shop-review__sub"><?= L('追评') ?> <span class="text-xs text-muted"><?= h(format_date((string)$r['append_at'])) ?></span></div>
                <?php if (trim((string)($r['append_content'] ?? '')) !== ''): ?><div><?= nl2br(h((string)$r['append_content'])) ?></div><?php endif; ?>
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
            <details class="cb-shop-review__appendbox"<?= trim((string)($r['reply'] ?? '')) === '' ? ' open' : '' ?>>
              <summary><?= trim((string)($r['reply'] ?? '')) === '' ? L('回复评价') : L('修改回复') ?></summary>
              <form method="post" action="<?= h(url('shop/seller/review/' . (int)$r['id'] . '/reply')) ?>">
                <?= csrf_field() ?>
                <textarea class="cb-textarea" name="reply" rows="2" maxlength="500" placeholder="<?= L('回复买家评价，最多 500 字') ?>" required><?= h((string)($r['reply'] ?? '')) ?></textarea>
                <div class="cb-shop-actions" style="margin-top:8px">
                  <button class="cb-btn sm primary" type="submit"><?= L('保存回复') ?></button>
                </div>
              </form>
            </details>
          </div>
        </div>
      <?php endforeach; ?>
      <?= $pager ?? '' ?>
    <?php endif; ?>
  </div>
</div>
