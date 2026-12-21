<?php
$edit = $edit ?? null;
$v = static function (string $k, $default = '') use ($edit) {
    return (string)old($k, $edit[$k] ?? $default);
};
?>
<?= \App\Core\View::partial('shop/_nav', ['active' => 'addresses', 'cart_count' => $cart_count ?? 0, 'can_post' => false]) ?>

<div class="cb-shop-checkout">
  <div class="cb-shop-checkout__main">
    <div class="cb-card">
      <div class="cb-card__header"><?= L('收货地址') ?><span class="more"><?= count($addresses ?? []) ?> 个地址</span></div>
      <div class="cb-card__body">
        <?php if (empty($addresses)): ?>
          <div class="cb-empty" style="padding:24px"><?= L('还没有收货地址，请在右侧添加') ?></div>
        <?php else: ?>
          <div class="cb-shop-addr-list">
            <?php foreach ($addresses as $a): ?>
              <div class="cb-shop-addr<?= (int)$a['is_default'] === 1 ? ' is-default' : '' ?>">
                <div class="cb-shop-addr__main">
                  <div>
                    <b><?= h((string)$a['name']) ?></b>
                    <span class="text-sm text-muted"><?= h((string)$a['phone']) ?></span>
                    <?php if ((int)$a['is_default'] === 1): ?><span class="cb-tag"><?= L('默认') ?></span><?php endif; ?>
                  </div>
                  <div class="text-sm"><?= h(\App\Models\ShopAddress::text($a)) ?><?= trim((string)$a['zip']) !== '' ? ' · ' . h((string)$a['zip']) : '' ?></div>
                </div>
                <div class="cb-shop-row-acts">
                  <?php if ((int)$a['is_default'] !== 1): ?>
                    <form method="post" action="<?= h(url('shop/addresses/default/' . (int)$a['id'])) ?>">
                      <?= csrf_field() ?>
                      <button class="cb-btn sm" type="submit"><?= L('设为默认') ?></button>
                    </form>
                  <?php endif; ?>
                  <a class="cb-btn sm" href="<?= h(url('shop/addresses?edit=' . (int)$a['id'])) ?>"><?= L('编辑') ?></a>
                  <form method="post" action="<?= h(url('shop/addresses/delete/' . (int)$a['id'])) ?>">
                    <?= csrf_field() ?>
                    <button class="cb-btn sm danger" type="submit" data-confirm="<?= L('确定删除该收货地址？') ?>"><?= L('删除') ?></button>
                  </form>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="cb-shop-checkout__side">
    <div class="cb-card">
      <div class="cb-card__header"><?= $edit ? L('编辑地址') : L('新增地址') ?></div>
      <div class="cb-card__body">
        <form method="post" action="<?= h(url('shop/addresses/save')) ?>">
          <?= csrf_field() ?>
          <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
          <div class="cb-form-item">
            <label><?= L('收货人') ?> <em class="cb-req">*</em></label>
            <input class="cb-input" type="text" name="name" maxlength="60" required value="<?= h($v('name')) ?>">
          </div>
          <div class="cb-form-item">
            <label><?= L('手机号') ?> <em class="cb-req">*</em></label>
            <input class="cb-input" type="text" name="phone" maxlength="30" required value="<?= h($v('phone')) ?>">
          </div>
          <div class="cb-shop-form-grid">
            <div class="cb-form-item">
              <label><?= L('省份') ?></label>
              <input class="cb-input" type="text" name="province" maxlength="40" value="<?= h($v('province')) ?>" placeholder="<?= L('如：广东') ?>">
            </div>
            <div class="cb-form-item">
              <label><?= L('城市') ?></label>
              <input class="cb-input" type="text" name="city" maxlength="40" value="<?= h($v('city')) ?>">
            </div>
            <div class="cb-form-item">
              <label><?= L('区县') ?></label>
              <input class="cb-input" type="text" name="district" maxlength="40" value="<?= h($v('district')) ?>">
            </div>
            <div class="cb-form-item">
              <label><?= L('邮编') ?></label>
              <input class="cb-input" type="text" name="zip" maxlength="20" value="<?= h($v('zip')) ?>">
            </div>
          </div>
          <div class="cb-form-item">
            <label><?= L('详细地址') ?> <em class="cb-req">*</em></label>
            <textarea class="cb-textarea" name="address" rows="2" maxlength="255" required placeholder="<?= L('街道、门牌号等') ?>"><?= h($v('address')) ?></textarea>
          </div>
          <label class="cb-shop-check" style="margin-bottom:12px">
            <input type="checkbox" name="is_default" value="1"<?= $edit && (int)$edit['is_default'] === 1 ? ' checked' : '' ?>>
            <span><?= L('设为默认收货地址') ?></span>
          </label>
          <div class="cb-shop-actions">
            <button class="cb-btn primary" type="submit"><?= $edit ? L('保存修改') : L('保存地址') ?></button>
            <?php if ($edit): ?>
              <a class="cb-btn" href="<?= h(url('shop/addresses')) ?>"><?= L('取消编辑') ?></a>
            <?php endif; ?>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>
