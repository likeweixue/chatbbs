<?php
$service = $service ?? ['configured' => false];
$orders = $orders ?? [];
$myComplaints = $my_complaints ?? [];
$types = $types ?? [];
$statusMap = $status_map ?? [];
$selOrder = $sel_order ?? null;
$selShop = $sel_shop ?? null;
$selItem = $sel_item ?? null;
$loggedIn = !empty($logged_in);
$orderStatus = \App\Models\ShopOrder::STATUS;
$defaultType = $selOrder ? 'refund' : ($selShop ? 'service' : 'other');
$evidenceDefault = [];
?>
<?= \App\Core\View::partial('shop/_nav', ['active' => 'service', 'cart_count' => $cart_count ?? 0, 'can_post' => false]) ?>

<div class="cb-card">
  <div class="cb-card__header"><?= L('联系平台客服') ?></div>
  <div class="cb-card__body">
    <?php if (empty($service['configured'])): ?>
      <div class="cb-alert info">
        <?= L('平台暂未填写客服联系方式。如遇退款问题、商家失联或欺诈，请直接使用下方「投诉 / 申请平台介入」提交，管理员会在后台收到并尽快处理。') ?>
      </div>
    <?php else: ?>
      <div class="cb-shop-service-grid">
        <?php if (trim((string)$service['qq']) !== ''): ?>
          <div class="cb-shop-service-item">
            <span><?= L('客服 QQ / QQ 群') ?></span>
            <b><?= h((string)$service['qq']) ?></b>
          </div>
        <?php endif; ?>
        <?php if (trim((string)$service['wechat']) !== ''): ?>
          <div class="cb-shop-service-item">
            <span><?= L('客服微信') ?></span>
            <b><?= h((string)$service['wechat']) ?></b>
          </div>
        <?php endif; ?>
        <?php if (trim((string)$service['email']) !== ''): ?>
          <div class="cb-shop-service-item">
            <span><?= L('客服邮箱') ?></span>
            <b><a href="mailto:<?= h((string)$service['email']) ?>"><?= h((string)$service['email']) ?></a></b>
          </div>
        <?php endif; ?>
        <?php if (trim((string)$service['phone']) !== ''): ?>
          <div class="cb-shop-service-item">
            <span><?= L('客服电话 / 服务时间') ?></span>
            <b><?= h((string)$service['phone']) ?></b>
          </div>
        <?php endif; ?>
      </div>
      <?php if (trim((string)$service['note']) !== ''): ?>
        <div class="cb-shop-service-note"><?= nl2br(h((string)$service['note'])) ?></div>
      <?php endif; ?>
      <?php if (trim((string)$service['url']) !== ''): ?>
        <div style="margin-top:10px">
          <a class="cb-btn primary sm" href="<?= h((string)$service['url']) ?>" target="_blank" rel="noopener"><?= L('前往在线客服 / 工单') ?></a>
        </div>
      <?php endif; ?>
    <?php endif; ?>

    <div class="cb-alert info" style="margin-top:12px">
      <?= L('订单有退款或退货需求时，请先到「我的订单 → 订单详情」申请售后；如果商家拒绝处理、失联或涉嫌欺诈，可在下方提交投诉，由平台客服介入处理。') ?>
    </div>

    <?php if (\App\Models\ShopIm::enabled()): ?>
      <div class="cb-shop-im-entry">
        <div>
          <b><?= L('在线客服（实时聊天）') ?></b>
          <div class="text-xs text-muted"><?= \App\Models\ShopIm::serviceOnline() ? L('客服当前在线，发起会话后可实时对话') : L('客服暂时离线，可先留言，客服上线后会回复并提醒你') ?></div>
        </div>
        <?php if ($loggedIn): ?>
          <form method="post" action="<?= h(url('shop/im/start')) ?>" style="margin:0">
            <?= csrf_field() ?>
            <input type="hidden" name="type" value="service">
            <button class="cb-btn primary" type="submit"><?= cb_icon('comment') ?> <?= L('发起在线咨询') ?></button>
          </form>
        <?php else: ?>
          <a class="cb-btn primary" href="<?= h(url('login?back=' . rawurlencode('shop/service'))) ?>"><?= L('登录后在线咨询') ?></a>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="cb-card">
  <div class="cb-card__header"><?= L('投诉 / 申请平台介入') ?></div>
  <div class="cb-card__body">
    <?php if (!$loggedIn): ?>
      <div class="cb-empty">
        <?= L('提交投诉需要登录账号') ?>
        <div style="margin-top:10px"><a class="cb-btn sm primary" href="<?= h(url('login')) ?>"><?= L('去登录') ?></a></div>
      </div>
    <?php else: ?>
      <?php if ($selOrder): ?>
        <div class="cb-alert info" style="margin-bottom:12px">
          <?= L('关联订单') ?>：<b><?= h((string)$selOrder['order_no']) ?></b>
          · <?= h($orderStatus[(string)$selOrder['status']] ?? (string)$selOrder['status']) ?>
          <?php if ((string)($selOrder['shop_name'] ?? '') !== ''): ?> · <?= L('店铺') ?>：<?= h((string)$selOrder['shop_name']) ?><?php endif; ?>
        </div>
      <?php elseif ($selShop): ?>
        <div class="cb-alert info" style="margin-bottom:12px"><?= L('被投诉店铺') ?>：<b><?= h((string)$selShop['name']) ?></b></div>
      <?php elseif ($selItem): ?>
        <div class="cb-alert info" style="margin-bottom:12px"><?= L('关联商品') ?>：<b><?= h((string)$selItem['title']) ?></b></div>
      <?php endif; ?>

      <form class="cb-shop-service-form" method="post" enctype="multipart/form-data" action="<?= h(url('shop/service')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="shop_id" value="<?= (int)($selOrder['shop_id'] ?? ($selShop['id'] ?? 0)) ?>">
        <input type="hidden" name="item_id" value="<?= (int)($selItem['id'] ?? 0) ?>">
        <div class="cb-shop-form-grid">
          <div class="cb-form-item">
            <label><?= L('关联订单（选填）') ?></label>
            <select class="cb-select" name="order_id">
              <option value="0"><?= L('不关联订单（仅投诉店铺 / 其他问题）') ?></option>
              <?php foreach ($orders as $o): ?>
                <?php $oid = (int)$o['id']; ?>
                <option value="<?= $oid ?>"<?= $selOrder && (int)$selOrder['id'] === $oid ? ' selected' : '' ?>>
                  #<?= h((string)$o['order_no']) ?> · <?= h($orderStatus[(string)$o['status']] ?? (string)$o['status']) ?><?= (string)($o['shop_name'] ?? '') !== '' ? ' · ' . h((string)$o['shop_name']) : '' ?> · <?= money((float)$o['pay_amount']) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <div class="text-xs text-muted" style="margin-top:4px"><?= L('选择订单后平台可直接核实订单与售后记录，处理更快') ?></div>
          </div>
          <div class="cb-form-item">
            <label><?= L('问题类型') ?> <em class="cb-req">*</em></label>
            <select class="cb-select" name="type" required>
              <?php foreach ($types as $k => $label): ?>
                <option value="<?= h((string)$k) ?>"<?= (string)$k === $defaultType ? ' selected' : '' ?>><?= h((string)$label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="cb-form-item">
            <label><?= L('联系方式（选填）') ?></label>
            <input class="cb-input" type="text" name="contact" maxlength="120" placeholder="<?= L('QQ / 微信 / 邮箱 / 手机，方便平台联系你') ?>">
          </div>
          <div class="cb-form-item">
            <label><?= L('证据截图（选填，最多 3 张）') ?></label>
            <input class="cb-input" type="file" name="evidence_files[]" accept="image/*" multiple>
          </div>
          <div class="cb-form-item cb-shop-form-grid__full">
            <label><?= L('问题描述') ?> <em class="cb-req">*</em></label>
            <textarea class="cb-textarea" name="content" rows="5" minlength="5" maxlength="1000" required placeholder="<?= L('请描述具体情况：发生了什么、商家如何处理、你的诉求（退款 / 补发 / 处罚商家等），至少 5 个字') ?>"></textarea>
          </div>
        </div>
        <div class="cb-shop-actions">
          <button class="cb-btn danger" type="submit" data-confirm="<?= L('确定提交投诉？请如实填写，平台会介入处理。') ?>"><?= L('提交投诉') ?></button>
        </div>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php if ($loggedIn): ?>
  <div class="cb-card">
    <div class="cb-card__header">
      <?= L('我的投诉记录') ?>
      <span class="more"><?= L('共') ?> <?= count($myComplaints) ?> <?= L('条') ?></span>
    </div>
    <div class="cb-card__body">
      <?php if (empty($myComplaints)): ?>
        <div class="cb-empty"><?= L('还没有投诉记录') ?></div>
      <?php else: ?>
        <?php foreach ($myComplaints as $c):
          $st = (int)$c['status'];
          $cls = $st === 2 ? 'is-completed' : ($st === 3 ? 'is-cancelled' : 'is-pending');
          $evid = \App\Models\ShopComplaint::images($c['evidence'] ?? '');
        ?>
          <div class="cb-shop-complaint">
            <div class="cb-shop-complaint__head">
              <div>
                <span class="cb-shop-status <?= h($cls) ?>"><?= h($statusMap[$st] ?? \App\Models\ShopComplaint::statusName($st)) ?></span>
                <b><?= h((string)$c['title']) ?></b>
                <span class="text-xs text-muted"><?= h(format_date((string)$c['created_at'])) ?></span>
              </div>
              <?php if ((int)$c['order_id'] > 0): ?>
                <a class="cb-btn sm" href="<?= h(url('shop/orders/' . (int)$c['order_id'])) ?>"><?= L('查看订单') ?></a>
              <?php endif; ?>
            </div>
            <div class="cb-shop-complaint__text"><?= nl2br(h((string)$c['content'])) ?></div>
            <?php if ($evid): ?>
              <div class="cb-shop-review__imgs">
                <?php foreach ($evid as $u): ?>
                  <a href="<?= h($u) ?>" target="_blank" rel="noopener"><img src="<?= h($u) ?>" alt="" loading="lazy"></a>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
            <?php if (trim((string)($c['reply'] ?? '')) !== ''): ?>
              <div class="cb-shop-complaint__reply">
                <b><?= L('平台回复') ?>：</b><?= nl2br(h((string)$c['reply'])) ?>
                <?php if (!empty($c['handled_at'])): ?>
                  <span class="text-xs text-muted">（<?= h(format_date((string)$c['handled_at'])) ?>）</span>
                <?php endif; ?>
              </div>
            <?php else: ?>
              <div class="text-xs text-muted" style="margin-top:8px"><?= L('平台已收到投诉，正在等待处理，请耐心等待回复。') ?></div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>
