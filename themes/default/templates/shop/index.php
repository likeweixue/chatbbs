<?php
$totalAll = array_sum(array_map('intval', $counts ?: []));
$sortOptions = [
    'new' => L('最新发布'),
    'price_asc' => L('价格从低到高'),
    'price_desc' => L('价格从高到低'),
    'sales' => L('销量优先'),
    'hot' => L('人气优先'),
];
?>
<?= \App\Core\View::partial('shop/_nav', ['active' => 'index', 'cart_count' => $cart_count ?? 0, 'can_post' => $can_post ?? false]) ?>

<div class="cb-card">
  <div class="cb-card__body">
    <form class="cb-shop-search" method="get" action="<?= h(url('shops')) ?>">
      <?php if ((int)$category_id > 0): ?><input type="hidden" name="category" value="<?= (int)$category_id ?>"><?php endif; ?>
      <input class="cb-input" type="search" name="kw" value="<?= h((string)$kw) ?>" placeholder="<?= L('搜索商品名称或描述') ?>">
      <input class="cb-input" type="number" name="min_price" min="0" step="0.01" style="width:96px;flex:0 0 96px;min-width:0" value="<?= !empty($min_price) ? h(rtrim(rtrim(number_format((float)$min_price, 2, '.', ''), '0'), '.')) : '' ?>" placeholder="<?= L('最低价') ?>">
      <span class="text-muted">-</span>
      <input class="cb-input" type="number" name="max_price" min="0" step="0.01" style="width:96px;flex:0 0 96px;min-width:0" value="<?= !empty($max_price) ? h(rtrim(rtrim(number_format((float)$max_price, 2, '.', ''), '0'), '.')) : '' ?>" placeholder="<?= L('最高价') ?>">
      <select class="cb-select" name="sort">
        <?php foreach ($sortOptions as $k => $label): ?>
          <option value="<?= h($k) ?>"<?= (string)$sort === $k ? ' selected' : '' ?>><?= h($label) ?></option>
        <?php endforeach; ?>
      </select>
      <label class="cb-shop-check" style="margin:0;white-space:nowrap">
        <input type="checkbox" name="in_stock" value="1"<?= !empty($in_stock) ? ' checked' : '' ?>>
        <span><?= L('仅看有货') ?></span>
      </label>
      <button class="cb-btn primary" type="submit"><?= L('搜索') ?></button>
      <?php if ((string)$kw !== '' || !empty($min_price) || !empty($max_price) || !empty($in_stock)): ?>
        <a class="cb-btn" href="<?= h(url('shops' . ((int)$category_id > 0 ? '?category=' . (int)$category_id : ''))) ?>"><?= L('重置') ?></a>
      <?php endif; ?>
    </form>

    <div class="cb-shop-cats">
      <a class="cb-shop-cat<?= (int)$category_id === 0 ? ' on' : '' ?>" href="<?= h(url('shops')) ?>">
        <?= L('全部') ?><em><?= (int)$totalAll ?></em>
      </a>
      <?php foreach (($categories ?? []) as $c): ?>
        <a class="cb-shop-cat<?= (int)$category_id === (int)$c['id'] ? ' on' : '' ?>" href="<?= h(url('shops?category=' . (int)$c['id'])) ?>">
          <?= h((string)$c['name']) ?><em><?= (int)($counts[(int)$c['id']] ?? 0) ?></em>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<div class="cb-card">
  <div class="cb-card__header">
    <?= L('商品列表') ?>
    <span class="more"><?= L('共') ?> <?= (int)$total ?> <?= L('件商品') ?><?php if ((string)$kw !== ''): ?> · <?= L('搜索') ?>：<?= h((string)$kw) ?><?php endif; ?><?php if (!empty($min_price) || !empty($max_price)): ?> · <?= L('价格') ?>：<?= h(!empty($min_price) ? (string)$min_price : '0') ?> ~ <?= h(!empty($max_price) ? (string)$max_price : '∞') ?><?php endif; ?><?php if (!empty($in_stock)): ?> · <?= L('仅看有货') ?><?php endif; ?></span>
  </div>
  <div class="cb-card__body">
    <?php if (empty($items)): ?>
      <div class="cb-empty"><?= L('没有找到相关商品') ?></div>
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
              <?php if ((string)($it['category_name'] ?? '') !== '' || (string)($it['shop_name'] ?? '') !== ''): ?>
                <div class="cb-shop-card__tags">
                  <?php if ((string)($it['category_name'] ?? '') !== ''): ?><span class="cb-tag"><?= h((string)$it['category_name']) ?></span><?php endif; ?>
                  <?php if ((string)($it['shop_name'] ?? '') !== ''): ?><span class="cb-tag"><?= h((string)$it['shop_name']) ?></span><?php endif; ?>
                </div>
              <?php endif; ?>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
      <?= $pager ?? '' ?>
    <?php endif; ?>
  </div>
</div>
