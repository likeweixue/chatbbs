<?php
$shop = $shop ?? null;
$stats = $stats ?? ['items' => 0, 'orders' => 0, 'pending' => 0, 'sales' => 0];
$logs = $logs ?? [];
$withdraws = $withdraws ?? [];
$templates = $templates ?? [];
$wStatus = [0 => [L('待处理'), 'is-pending'], 1 => [L('已打款'), 'is-completed'], 2 => [L('已拒绝'), 'is-refunded']];
$logType = [
    'sale' => L('订单结算'),
    'withdraw' => L('申请提现'),
    'withdraw_refund' => L('提现退回'),
    'other' => L('其他'),
];
?>
<?= \App\Core\View::partial('shop/_nav', ['active' => 'seller', 'cart_count' => $cart_count ?? 0, 'can_post' => false]) ?>

<?php if (empty($merchant_enable) && !$shop): ?>
  <div class="cb-card"><div class="cb-card__body"><div class="cb-alert info" style="margin:0"><?= L('商家入驻功能暂未开放。') ?></div></div></div>
<?php elseif (!$shop): ?>
  <div class="cb-shop-checkout">
    <div class="cb-shop-checkout__main">
      <div class="cb-card">
        <div class="cb-card__header"><?= L('申请入驻开店') ?></div>
        <div class="cb-card__body">
          <p class="text-sm text-muted" style="margin-top:0"><?= L('开店后可以拥有独立店铺名称与店铺主页，商品会归属到店铺；买家付款成功后货款立即到账你的账户余额（扣除平台佣金后）并计入店铺可提现余额，可申请提现。') ?></p>
          <form method="post" action="<?= h(url('shop/seller/apply')) ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <div class="cb-form-item">
              <label><?= L('店铺名称') ?> <em class="cb-req">*</em></label>
              <input class="cb-input" type="text" name="name" maxlength="100" required placeholder="<?= L('请输入店铺名称') ?>">
            </div>
            <div class="cb-form-item">
              <label><?= L('店铺 Logo') ?></label>
              <?= imgpick_field('logo', '') ?>
            </div>
            <div class="cb-form-item">
              <label><?= L('店铺简介') ?></label>
              <textarea class="cb-textarea" name="description" rows="3" maxlength="500" placeholder="<?= L('介绍一下你的店铺') ?>"></textarea>
            </div>
            <div class="cb-form-item">
              <label><?= L('联系方式') ?></label>
              <input class="cb-input" type="text" name="contact" maxlength="120" placeholder="<?= L('QQ / 微信 / 邮箱等') ?>">
            </div>
            <div class="cb-shop-actions">
              <button class="cb-btn primary lg" type="submit"><?= L('提交入驻申请') ?></button>
            </div>
          </form>
        </div>
      </div>
    </div>
    <div class="cb-shop-checkout__side">
      <div class="cb-card">
        <div class="cb-card__header"><?= L('入驻说明') ?></div>
        <div class="cb-card__body text-sm">
          <ul class="cb-shop-tips">
            <li><?= L('提交申请后需管理员审核，审核通过后即可使用商家功能。') ?></li>
            <li><?= L('买家付款成功后，货款立即到账你的账户余额（扣除平台佣金后）并计入店铺可提现余额。') ?></li>
            <li><?= L('平台会按比例收取佣金，可在店铺信息中查看。') ?></li>
            <li><?= L('可提现余额满足最低提现金额后可以申请提现，提现时同步从账户余额扣除。') ?></li>
          </ul>
        </div>
      </div>
    </div>
  </div>
<?php else: ?>
  <div class="cb-card">
    <div class="cb-card__header">
      <?= L('商家中心') ?>
      <span class="more">
        <?php if ((int)$shop['status'] === 1): ?>
          <a class="cb-btn sm" href="<?= h(url('shop/seller/orders')) ?>"><?= L('店铺订单') ?></a>
          <a class="cb-btn sm" href="<?= h(url('shop/seller/reviews')) ?>"><?= L('评价管理') ?></a>
          <a class="cb-btn sm" href="<?= h(url('shop/store/' . (int)$shop['id'])) ?>"><?= L('店铺主页') ?></a>
          <a class="cb-btn sm" href="<?= h(url('shop/create')) ?>"><?= L('发布商品') ?></a>
        <?php endif; ?>
      </span>
    </div>
    <div class="cb-card__body">
      <div class="cb-shop-shophead">
        <div class="cb-shop-shophead__logo">
          <?php if (trim((string)$shop['logo']) !== ''): ?>
            <img src="<?= h((string)$shop['logo']) ?>" alt="">
          <?php else: ?>
            <span><?= h(mb_substr((string)$shop['name'], 0, 1)) ?></span>
          <?php endif; ?>
        </div>
        <div class="cb-shop-shophead__main">
          <div>
            <b><?= h((string)$shop['name']) ?></b>
            <?php if ((int)$shop['status'] === 1): ?>
              <span class="cb-shop-status is-completed"><?= L('正常营业') ?></span>
            <?php elseif ((int)$shop['status'] === 0): ?>
              <span class="cb-shop-status is-pending"><?= L('待审核') ?></span>
            <?php else: ?>
              <span class="cb-shop-status is-refunded"><?= L('已禁用') ?></span>
            <?php endif; ?>
          </div>
          <?php if (trim((string)$shop['description']) !== ''): ?><p class="text-sm text-muted" style="margin:4px 0 0"><?= h((string)$shop['description']) ?></p><?php endif; ?>
          <div class="text-xs text-muted" style="margin-top:4px">
            <?= L('店主') ?>：<?= h((string)$shop['username']) ?>
            <?php if (trim((string)$shop['contact']) !== ''): ?> · <?= L('联系方式') ?>：<?= h((string)$shop['contact']) ?><?php endif; ?>
            · <?= L('佣金比例') ?>：<?php $cr = (float)$shop['commission_rate']; ?><?= $cr < 0 ? L('按平台默认') : rtrim(rtrim(number_format($cr, 2, '.', ''), '0'), '.') . '%' ?>
          </div>
        </div>
      </div>

      <?php if ((int)$shop['status'] === 0): ?>
        <div class="cb-alert info" style="margin-top:12px"><?= L('店铺资料已提交，正在等待管理员审核。') ?></div>
      <?php elseif ((int)$shop['status'] === 2): ?>
        <div class="cb-alert error" style="margin-top:12px">
          <?= L('店铺已被禁用或审核未通过') ?><?= trim((string)$shop['reject_reason']) !== '' ? '：' . h((string)$shop['reject_reason']) : '' ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <?php if ((int)$shop['status'] === 1): ?>
    <div class="cb-shop-stats">
      <div class="cb-shop-stat"><span><?= L('店铺商品') ?></span><b><?= (int)$stats['items'] ?></b></div>
      <div class="cb-shop-stat"><span><?= L('店铺订单') ?></span><b><?= (int)$stats['orders'] ?></b></div>
      <div class="cb-shop-stat"><span><?= L('待发货') ?></span><b><?= (int)$stats['pending'] ?></b></div>
      <div class="cb-shop-stat"><span><?= L('成交金额') ?></span><b><?= money((float)$stats['sales']) ?></b></div>
      <div class="cb-shop-stat is-primary"><span><?= L('可提现余额') ?></span><b><?= money((float)$shop['balance']) ?></b></div>
      <div class="cb-shop-stat"><span><?= L('累计结算') ?></span><b><?= money((float)$shop['total_sales']) ?></b></div>
    </div>

    <div class="cb-shop-checkout">
      <div class="cb-shop-checkout__main">
        <div class="cb-card">
          <div class="cb-card__header"><?= L('余额流水') ?><span class="more"><?= L('最近') ?> <?= count($logs) ?> 条</span></div>
          <div class="cb-card__body">
            <?php if (!$logs): ?>
              <div class="cb-empty" style="padding:24px"><?= L('暂无余额流水') ?></div>
            <?php else: ?>
              <div class="cb-shop-table-wrap">
                <table class="cb-shop-table">
                  <thead>
                    <tr><th><?= L('时间') ?></th><th><?= L('类型') ?></th><th><?= L('金额') ?></th><th><?= L('余额') ?></th><th><?= L('备注') ?></th></tr>
                  </thead>
                  <tbody>
                    <?php foreach ($logs as $lg): ?>
                      <tr>
                        <td class="text-xs"><?= h(format_date((string)$lg['created_at'])) ?></td>
                        <td><?= h($logType[(string)$lg['type']] ?? (string)$lg['type']) ?></td>
                        <td class="<?= (float)$lg['amount'] >= 0 ? 'cb-shop-plus' : 'cb-shop-minus' ?>"><?= ((float)$lg['amount'] >= 0 ? '+' : '') . money((float)$lg['amount']) ?></td>
                        <td><?= money((float)$lg['balance']) ?></td>
                        <td class="text-xs"><?= h((string)$lg['note']) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <div class="cb-card">
          <div class="cb-card__header"><?= L('提现记录') ?></div>
          <div class="cb-card__body">
            <?php if (!$withdraws): ?>
              <div class="cb-empty" style="padding:24px"><?= L('暂无提现记录') ?></div>
            <?php else: ?>
              <div class="cb-shop-table-wrap">
                <table class="cb-shop-table">
                  <thead>
                    <tr><th><?= L('申请时间') ?></th><th><?= L('金额') ?></th><th><?= L('收款账户') ?></th><th><?= L('状态') ?></th><th><?= L('备注') ?></th></tr>
                  </thead>
                  <tbody>
                    <?php foreach ($withdraws as $w):
                      $ws = $wStatus[(int)$w['status']] ?? [L('未知'), 'is-cancelled'];
                    ?>
                      <tr>
                        <td class="text-xs"><?= h(format_date((string)$w['created_at'])) ?></td>
                        <td><b><?= money((float)$w['amount']) ?></b></td>
                        <td class="text-xs"><?= h((string)$w['account_type']) ?> · <?= h((string)$w['account']) ?><?= trim((string)$w['account_name']) !== '' ? ' · ' . h((string)$w['account_name']) : '' ?></td>
                        <td><span class="cb-shop-status <?= h($ws[1]) ?>"><?= h($ws[0]) ?></span></td>
                        <td class="text-xs"><?= h((string)$w['note']) ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <div class="cb-shop-checkout__side">
        <div class="cb-card">
          <div class="cb-card__header"><?= L('申请提现') ?></div>
          <div class="cb-card__body">
            <div class="cb-shop-summary__row"><span><?= L('可提现余额') ?></span><b><?= money((float)$shop['balance']) ?></b></div>
            <div class="text-xs text-muted" style="margin:4px 0 12px"><?= L('最低提现金额') ?>：<?= money((float)$withdraw_min) ?></div>
            <form method="post" action="<?= h(url('shop/seller/withdraw')) ?>">
              <?= csrf_field() ?>
              <div class="cb-form-item">
                <label><?= L('提现金额') ?> <em class="cb-req">*</em></label>
                <input class="cb-input" type="number" name="amount" step="0.01" min="<?= h(number_format((float)$withdraw_min, 2, '.', '')) ?>" max="<?= h(number_format((float)$shop['balance'], 2, '.', '')) ?>" required placeholder="0.00">
              </div>
              <div class="cb-form-item">
                <label><?= L('收款方式') ?></label>
                <select class="cb-select" name="account_type">
                  <option value="alipay"><?= L('支付宝') ?></option>
                  <option value="wechat"><?= L('微信') ?></option>
                  <option value="bank"><?= L('银行卡') ?></option>
                </select>
              </div>
              <div class="cb-form-item">
                <label><?= L('收款账号') ?> <em class="cb-req">*</em></label>
                <input class="cb-input" type="text" name="account" maxlength="120" required placeholder="<?= L('支付宝账号 / 微信号 / 银行卡号') ?>">
              </div>
              <div class="cb-form-item">
                <label><?= L('收款人姓名') ?></label>
                <input class="cb-input" type="text" name="account_name" maxlength="80" placeholder="<?= L('选填') ?>">
              </div>
              <button class="cb-btn primary block" type="submit" data-confirm="<?= L('确定提交提现申请？') ?>"><?= L('提交提现申请') ?></button>
              <div class="text-xs text-muted" style="margin-top:8px"><?= L('提交后由管理员审核打款，审核期间金额将从余额中冻结。') ?></div>
            </form>
          </div>
        </div>

        <div class="cb-card">
          <div class="cb-card__header"><?= L('可用运费模板') ?></div>
          <div class="cb-card__body">
            <?php if (!$templates): ?>
              <div class="text-sm text-muted"><?= L('暂无运费模板，可在商品中使用固定运费。') ?></div>
            <?php else: ?>
              <?php foreach ($templates as $t): ?>
                <div class="cb-shop-tpl">
                  <b><?= h((string)$t['name']) ?></b>
                  <div class="text-xs text-muted">
                    <?= L('基础运费') ?> <?= money((float)$t['base_fee']) ?>
                    <?php if ((float)$t['free_threshold'] > 0): ?> · <?= L('满') ?> <?= money((float)$t['free_threshold']) ?> <?= L('包邮') ?><?php endif; ?>
                    <?= (int)$t['shop_id'] === 0 ? ' · ' . L('平台模板') : '' ?>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  <?php endif; ?>
<?php endif; ?>
