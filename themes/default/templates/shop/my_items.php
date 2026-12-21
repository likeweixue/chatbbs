<?php
$statusMap = [
    0 => [L('待审核'), 'is-pending'],
    1 => [L('已通过'), 'is-completed'],
    2 => [L('已拒绝'), 'is-refunded'],
];
?>
<?= \App\Core\View::partial('shop/_nav', ['active' => 'my_items', 'cart_count' => $cart_count ?? 0, 'can_post' => $can_post ?? false]) ?>

<div class="cb-card">
  <div class="cb-card__header">
    <?= L('我的商品') ?>
    <span class="more">
      <?php if (!empty($shop) && (int)$shop['status'] === 1): ?>
        <?= L('店铺') ?>：<?= h((string)$shop['name']) ?> · <a href="<?= h(url('shop/seller')) ?>"><?= L('商家中心') ?></a>
      <?php elseif (!empty($shop)): ?>
        <?= L('店铺审核中') ?>
      <?php else: ?>
        <a href="<?= h(url('shop/seller')) ?>"><?= L('申请开店') ?></a>
      <?php endif; ?>
    </span>
  </div>
  <div class="cb-card__body">
    <?php if (empty($items)): ?>
      <div class="cb-empty">
        <?= L('你还没有发布过商品') ?>
        <?php if (!empty($can_post)): ?>
          <div style="margin-top:10px"><a class="cb-btn primary" href="<?= h(url('shop/create')) ?>"><?= L('发布商品') ?></a></div>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <div class="cb-shop-table-wrap">
        <table class="cb-shop-table">
          <thead>
            <tr>
              <th><?= L('商品') ?></th>
              <th><?= L('价格') ?></th>
              <th><?= L('库存 / 已售') ?></th>
              <th><?= L('分类 / 店铺') ?></th>
              <th><?= L('审核') ?></th>
              <th><?= L('上架') ?></th>
              <th><?= L('操作') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $it):
              $st = $statusMap[(int)$it['audit_status']] ?? [L('未知'), 'is-pending'];
              $onSale = (int)$it['status'] === 1;
            ?>
              <tr>
                <td>
                  <div class="cb-shop-table__item">
                    <a class="cb-shop-table__thumb" href="<?= h(url('shop/' . (int)$it['id'])) ?>">
                      <?php if (trim((string)$it['image']) !== ''): ?><img src="<?= h((string)$it['image']) ?>" alt=""><?php else: ?><span><?= L('无图') ?></span><?php endif; ?>
                    </a>
                    <div>
                      <a href="<?= h(url('shop/' . (int)$it['id'])) ?>"><b><?= h((string)$it['title']) ?></b></a>
                      <div class="text-xs text-muted"><?= h(format_date((string)$it['created_at'])) ?></div>
                    </div>
                  </div>
                </td>
                <td><?= money((float)$it['price']) ?></td>
                <td><?= (int)$it['stock'] ?> / <?= (int)$it['sales'] ?></td>
                <td>
                  <div class="text-sm"><?= h((string)($it['category_name'] ?: L('未分类'))) ?></div>
                  <div class="text-xs text-muted"><?= h((string)($it['shop_name'] ?: L('平台自营'))) ?></div>
                </td>
                <td>
                  <span class="cb-shop-status <?= h($st[1]) ?>"><?= h($st[0]) ?></span>
                  <?php if ((int)$it['audit_status'] === 2 && trim((string)($it['reject_reason'] ?? '')) !== ''): ?>
                    <div class="text-xs text-muted" style="margin-top:4px"><?= h((string)$it['reject_reason']) ?></div>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($onSale): ?>
                    <span class="cb-shop-status is-completed"><?= L('已上架') ?></span>
                  <?php else: ?>
                    <span class="cb-shop-status is-cancelled"><?= L('已下架') ?></span>
                  <?php endif; ?>
                </td>
                <td>
                  <div class="cb-shop-row-acts">
                    <a class="cb-btn sm" href="<?= h(url('shop/' . (int)$it['id'] . '/edit')) ?>"><?= L('编辑') ?></a>
                    <?php if ($onSale): ?>
                      <a class="cb-btn sm" href="<?= h(url('shop/' . (int)$it['id'])) ?>"><?= L('查看') ?></a>
                    <?php endif; ?>
                    <form method="post" action="<?= h(url('shop/' . (int)$it['id'] . '/delete')) ?>">
                      <?= csrf_field() ?>
                      <button class="cb-btn sm danger" type="submit" data-confirm="<?= L('确定删除该商品？删除后无法恢复。') ?>"><?= L('删除') ?></button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>
