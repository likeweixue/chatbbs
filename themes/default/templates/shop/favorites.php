<?= \App\Core\View::partial('shop/_nav', ['active' => 'favorites', 'cart_count' => $cart_count ?? 0, 'can_post' => false]) ?>

<div class="cb-card">
  <div class="cb-card__header"><?= L('我的收藏') ?><span class="more"><?= count($items ?? []) ?> <?= L('件商品') ?></span></div>
  <div class="cb-card__body">
    <?php if (empty($items)): ?>
      <div class="cb-empty">
        <?= L('还没有收藏商品') ?>
        <div style="margin-top:10px"><a class="cb-btn" href="<?= h(url('shops')) ?>"><?= L('去商城逛逛') ?></a></div>
      </div>
    <?php else: ?>
      <div class="cb-shop-grid cb-shop-grid--fav">
        <?php foreach ($items as $it): ?>
          <div class="cb-shop-card cb-shop-card--plain">
            <a class="cb-shop-card__link" href="<?= h(url('shop/' . (int)$it['id'])) ?>">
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
                <div class="text-xs text-muted"><?= L('已售') ?> <?= (int)($it['sales'] ?? 0) ?> · <?= L('收藏于') ?> <?= h(format_date((string)$it['fav_at'], 'Y-m-d')) ?></div>
              </div>
            </a>
            <div class="cb-shop-card__foot">
              <a class="cb-btn sm" href="<?= h(url('shop/' . (int)$it['id'])) ?>"><?= L('查看') ?></a>
              <form method="post" action="<?= h(url('shop/' . (int)$it['id'] . '/favorite')) ?>">
                <?= csrf_field() ?>
                <button class="cb-btn sm danger" type="submit" data-confirm="<?= L('确定取消收藏该商品？') ?>"><?= L('取消收藏') ?></button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
