<div class="cb-card">
  <div class="cb-card__header">
    <?= L('圈子') ?>
    <?php if (!empty($can_create)): ?>
      <a class="cb-btn sm cb-btn-newthread" href="<?= h(url('circle/create')) ?>" style="margin-left:auto"><?= L('创建圈子') ?></a>
    <?php endif; ?>
  </div>
  <div class="cb-card__body">
    <?php if (empty($circles)): ?>
      <div class="cb-empty" style="padding:24px"><?= L('还没有圈子') ?></div>
    <?php else: ?>
      <div class="cb-circle-grid">
        <?php foreach ($circles as $c): $cid = (int)$c['id']; ?>
          <div class="cb-circle-card">
            <div class="cb-circle-icon-wrap">
              <a class="cb-circle-card__icon" href="<?= h(url('circle/' . $cid)) ?>" style="background:<?= h((string)$c['color']) ?>">
                <?php if (($ci = circle_icon_url((string)$c['icon'])) !== ''): ?>
                  <img src="<?= h($ci) ?>" alt="">
                <?php else: ?>
                  <?= h(str_cut((string)$c['name'], 1)) ?>
                <?php endif; ?>
              </a>
              <?php if (!empty($can_manage_ids[$cid])): ?>
                <a class="cb-circle-icon-more" href="<?= h(url('circle/' . $cid . '/manage')) ?>" aria-label="<?= L('管理圈子') ?>" title="<?= L('管理圈子') ?>">⋯</a>
              <?php endif; ?>
            </div>
            <div class="cb-circle-card__main">
              <a class="cb-circle-card__title" href="<?= h(url('circle/' . $cid)) ?>"><b><?= h((string)$c['name']) ?></b></a>
              <?php if (!empty($c['is_recommend'])): ?><span class="cb-badge-pill recommend">推荐</span><?php endif; ?>
              <span class="text-xs text-muted"><?= (int)$c['member_count'] ?> <?= L('成员') ?></span>
              <p class="text-sm"><?= h(str_cut((string)$c['description'], 60)) ?></p>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
