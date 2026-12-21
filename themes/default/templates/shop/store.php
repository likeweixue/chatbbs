<?php
$shop = $shop ?? [];
$items = $items ?? [];
$sortOptions = [
    'new' => L('最新发布'),
    'price_asc' => L('价格从低到高'),
    'price_desc' => L('价格从高到低'),
    'sales' => L('销量优先'),
    'hot' => L('人气优先'),
];
$shopId = (int)($shop['id'] ?? 0);
?>
<?= \App\Core\View::partial('shop/_nav', ['active' => '', 'cart_count' => $cart_count ?? 0, 'can_post' => $can_post ?? false]) ?>

<div class="cb-card">
  <div class="cb-card__body">
    <div class="cb-shop-shophead">
      <div class="cb-shop-shophead__logo">
        <?php if (trim((string)($shop['logo'] ?? '')) !== ''): ?>
          <img src="<?= h((string)$shop['logo']) ?>" alt="">
        <?php else: ?>
          <span><?= h(mb_substr((string)($shop['name'] ?? '店'), 0, 1)) ?></span>
        <?php endif; ?>
      </div>
      <div class="cb-shop-shophead__main">
        <div>
          <b><?= h((string)($shop['name'] ?? '')) ?></b>
          <span class="cb-shop-status is-completed"><?= L('正常营业') ?></span>
        </div>
        <?php if (trim((string)($shop['description'] ?? '')) !== ''): ?>
          <div class="text-sm text-muted" style="margin-top:4px"><?= nl2br(h((string)$shop['description'])) ?></div>
        <?php endif; ?>
        <div class="text-xs text-muted" style="margin-top:6px">
          <?= L('店主') ?>：<?= h((string)($shop['username'] ?? '')) ?>
          <?php if (trim((string)($shop['contact'] ?? '')) !== ''): ?> · <?= L('联系') ?>：<?= h((string)$shop['contact']) ?><?php endif; ?>
          · <?= L('累计销售') ?> <?= money((float)($shop['total_sales'] ?? 0)) ?>
        </div>
      </div>
      <div>
        <?php if (!\App\Core\Auth::check() || (int)\App\Core\Auth::id() !== (int)($shop['user_id'] ?? 0)): ?>
          <form method="post" action="<?= h(url('shop/im/start')) ?>" style="display:inline">
            <?= csrf_field() ?>
            <input type="hidden" name="type" value="item">
            <input type="hidden" name="shop_id" value="<?= $shopId ?>">
            <input type="hidden" name="item_id" value="0">
            <button class="cb-btn sm primary" type="submit"><?= cb_icon('comment') ?> <?= L('联系卖家') ?></button>
          </form>
        <?php endif; ?>
        <a class="cb-btn sm" href="<?= h(url('shop/service?shop=' . $shopId)) ?>"><?= L('投诉该店铺') ?></a>
        <a class="cb-btn sm" href="<?= h(url('shops')) ?>"><?= L('返回商城') ?></a>
      </div>
    </div>
  </div>
</div>

<div class="cb-card">
  <div class="cb-card__header">
    <?= L('店铺商品') ?>
    <span class="more"><?= L('共') ?> <?= (int)$total ?> <?= L('件商品') ?></span>
  </div>
  <div class="cb-card__body">
    <form class="cb-shop-search" method="get" action="<?= h(url('shop/store/' . $shopId)) ?>" style="margin-bottom:12px">
      <input class="cb-input" type="search" name="kw" value="<?= h((string)$kw) ?>" placeholder="<?= L('搜索本店商品') ?>">
      <select class="cb-select" name="sort">
        <?php foreach ($sortOptions as $k => $label): ?>
          <option value="<?= h($k) ?>"<?= (string)$sort === $k ? ' selected' : '' ?>><?= h($label) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="cb-btn primary" type="submit"><?= L('搜索') ?></button>
    </form>
    <?php if (!$items): ?>
      <div class="cb-empty"><?= L('该店铺暂无商品') ?></div>
    <?php else: ?>
      <div class="cb-shop-grid">
        <?php foreach ($items as $it): ?>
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
              <div class="text-xs text-muted cb-shop-card__meta">
                <?= L('已售') ?> <?= (int)($it['sales'] ?? 0) ?> · <?= L('库存') ?> <?= (int)$it['stock'] ?>
              </div>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
      <?= $pager ?? '' ?>
    <?php endif; ?>
  </div>
</div>
