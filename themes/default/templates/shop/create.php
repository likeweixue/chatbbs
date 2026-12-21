<?php
$isEdit = !empty($item);
$action = $isEdit ? url('shop/' . (int)$item['id'] . '/edit') : url('shop/create');
$titleVal = (string)old('title', $item['title'] ?? '');
$catVal = (int)old('category_id', $item['category_id'] ?? 0);
$descVal = (string)old('description', $item['description'] ?? '');
$priceVal = old('price', $item['price'] ?? '0.00');
$stockVal = old('stock', $item['stock'] ?? 0);
$shipVal = old('shipping_fee', $item['shipping_fee'] ?? '0.00');
$imageVal = (string)old('image', $item['image'] ?? '');
$imgsVal = (string)old('images', $images_text ?? '');
$skusVal = (string)old('skus_text', $skus_text ?? '');
$contentVal = (string)old('content', $item['content'] ?? '');
$statusVal = (int)old('status', $item['status'] ?? 1);
$reject = $isEdit ? trim((string)($item['reject_reason'] ?? '')) : '';
?>
<?= \App\Core\View::partial('shop/_nav', ['active' => $isEdit ? 'my_items' : '', 'cart_count' => $cart_count ?? 0, 'can_post' => false]) ?>

<div class="cb-card cb-shop-form-card">
  <div class="cb-card__header"><?= $isEdit ? L('编辑商品') : L('发布商品') ?></div>
  <div class="cb-card__body">
    <?php if (!empty($need_audit)): ?>
      <div class="cb-alert info"><?= L('商城已开启商品发布审核，提交后需管理员审核通过才会公开展示。') ?></div>
    <?php endif; ?>
    <?php if ($isEdit && (int)$item['audit_status'] === 2): ?>
      <div class="cb-alert error"><?= L('该商品未通过审核') ?><?= $reject !== '' ? '：' . h($reject) : '' ?><?= L('。修改并保存后将重新提交审核。') ?></div>
    <?php endif; ?>
    <?php if ($isEdit && (int)$item['audit_status'] === 0): ?>
      <div class="cb-alert info"><?= L('该商品正在等待管理员审核。') ?></div>
    <?php endif; ?>

    <form method="post" action="<?= h($action) ?>" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <div class="cb-shop-form-grid">
        <div class="cb-form-item cb-shop-form-grid__full">
          <label><?= L('商品名称') ?> <em class="cb-req">*</em></label>
          <input class="cb-input" type="text" name="title" maxlength="120" required value="<?= h($titleVal) ?>" placeholder="<?= L('请输入商品名称，最多 120 字') ?>">
        </div>

        <div class="cb-form-item">
          <label><?= L('商品分类') ?></label>
          <select class="cb-select" name="category_id">
            <option value="0"><?= L('未分类') ?></option>
            <?php foreach (($categories ?? []) as $c): ?>
              <option value="<?= (int)$c['id'] ?>"<?= $catVal === (int)$c['id'] ? ' selected' : '' ?>><?= h((string)$c['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="cb-form-item">
          <label><?= L('所属店铺') ?></label>
          <?php if (!empty($shop)): ?>
            <div class="cb-shop-msg"><?= L('将以店铺身份发布') ?>：<b><?= h((string)$shop['name']) ?></b></div>
          <?php else: ?>
            <div class="cb-shop-msg"><?= L('将作为平台自营商品发布') ?></div>
          <?php endif; ?>
        </div>

        <div class="cb-form-item cb-shop-form-grid__full">
          <label><?= L('商品简介') ?></label>
          <textarea class="cb-textarea" name="description" rows="3" maxlength="2000" placeholder="<?= L('简短介绍商品卖点，最多 2000 字') ?>"><?= h($descVal) ?></textarea>
        </div>

        <div class="cb-form-item">
          <label><?= L('商品主图') ?></label>
          <?= imgpick_field('image', $imageVal) ?>
        </div>
        <div class="cb-form-item">
          <label><?= L('图集地址（每行一个）') ?></label>
          <textarea class="cb-input" name="images" rows="5" placeholder="https://...&#10;https://..."><?= h($imgsVal) ?></textarea>
          <div class="cb-field-hint"><?= L('可填写多张图片地址，每行一个；下方也可直接上传多张图集。') ?></div>
        </div>

        <div class="cb-form-item cb-shop-form-grid__full">
          <label><?= L('上传图集') ?></label>
          <input class="cb-input" type="file" name="gallery_files[]" accept="image/*" multiple>
        </div>

        <div class="cb-form-item">
          <label><?= L('售价') ?></label>
          <input class="cb-input" type="number" name="price" step="0.01" min="0" value="<?= h((string)$priceVal) ?>" required>
          <div class="cb-field-hint"><?= L('设置了规格时，售价与库存以规格中的最低价与总库存为准。') ?></div>
        </div>
        <div class="cb-form-item">
          <label><?= L('库存') ?></label>
          <input class="cb-input" type="number" name="stock" min="0" value="<?= (int)$stockVal ?>" required>
        </div>

        <div class="cb-form-item">
          <label><?= L('运费') ?></label>
          <input class="cb-input" type="number" name="shipping_fee" step="0.01" min="0" value="<?= h((string)$shipVal) ?>">
          <div class="cb-field-hint"><?= L('固定运费（未绑定运费模板时生效），0 表示包邮。') ?></div>
        </div>
        <div class="cb-form-item">
          <label><?= L('商品状态') ?></label>
          <label class="cb-shop-check">
            <input type="hidden" name="status" value="0">
            <input type="checkbox" name="status" value="1"<?= $statusVal === 1 ? ' checked' : '' ?>>
            <span><?= L('上架出售') ?></span>
          </label>
        </div>

        <div class="cb-form-item cb-shop-form-grid__full">
          <label><?= L('商品规格（每行一条：规格名|价格|库存）') ?></label>
          <textarea class="cb-input" name="skus_text" rows="5" placeholder="标准版|99.00|100&#10;高级版|199.00|50"><?= h($skusVal) ?></textarea>
          <div class="cb-field-hint"><?= L('可选。例如：标准版|99.00|100；留空表示不使用规格，直接使用上方售价与库存。') ?></div>
        </div>

        <div class="cb-form-item cb-shop-form-grid__full">
          <label><?= L('商品详情（支持 HTML）') ?></label>
          <textarea class="cb-input" name="content" rows="10" placeholder="<?= L('可使用 HTML 标签编写图文详情') ?>"><?= h($contentVal) ?></textarea>
          <input type="hidden" name="content_format" value="rich">
        </div>
      </div>

      <div class="cb-shop-actions">
        <button class="cb-btn primary lg" type="submit"><?= $isEdit ? L('保存修改') : L('发布商品') ?></button>
        <a class="cb-btn lg" href="<?= h($isEdit ? url('shop/' . (int)$item['id']) : url('shops')) ?>"><?= L('取消') ?></a>
      </div>
    </form>
  </div>
</div>
