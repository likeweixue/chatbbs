<?php if ((int)$circle['status'] === 0): ?>
  <div class="cb-card" style="padding:12px 16px;margin-bottom:12px;color:var(--color-warning)">
    <?= L('该圈子正在等待管理员审核，审核通过后才会出现在圈子列表中。') ?>
  </div>
<?php endif; ?>
<div class="cb-card cb-circle-head">
  <div class="cb-card__body" style="display:flex;gap:16px;align-items:center;flex-wrap:wrap">
    <div class="cb-circle-icon-wrap">
      <div class="cb-circle-card__icon" style="background:<?= h((string)$circle['color']) ?>">
        <?php if (trim((string)$circle['icon']) !== '' && preg_match('#^https?://#i', (string)$circle['icon'])): ?>
          <img src="<?= h((string)$circle['icon']) ?>" alt="">
        <?php else: ?>
          <?= h(str_cut((string)$circle['name'], 1)) ?>
        <?php endif; ?>
      </div>
      <?php if (!empty($can_edit)): ?>
        <button class="cb-circle-icon-more" type="button" data-circle-edit aria-label="<?= L('编辑圈子') ?>">⋯</button>
      <?php endif; ?>
    </div>
    <div style="flex:1;min-width:200px">
      <h2 style="margin:0 0 4px"><?= h((string)$circle['name']) ?></h2>
      <div class="text-sm text-muted"><?= (int)$circle['member_count'] ?> <?= L('成员') ?></div>
      <?php if (trim((string)$circle['description']) !== ''): ?>
        <p class="text-sm" style="margin:6px 0 0"><?= h((string)$circle['description']) ?></p>
      <?php endif; ?>
    </div>
    <div class="flex gap-8" style="display:flex;gap:8px">
      <?php if (!empty($can_edit)): ?>
        <button class="cb-btn" type="button" data-circle-edit><?= L('编辑') ?></button>
      <?php endif; ?>
      <?php if ($is_member): ?>
        <?php if ($can_post): ?>
          <a class="cb-btn cb-btn-newthread" href="<?= h(url('circle/' . $circle['id'] . '/post')) ?>"><?= L('发帖') ?></a>
        <?php endif; ?>
        <form method="post" action="<?= h(url('circle/' . $circle['id'] . '/leave')) ?>" style="margin:0">
          <?= csrf_field() ?>
          <button class="cb-btn" type="submit"><?= L('退出圈子') ?></button>
        </form>
      <?php else: ?>
        <form method="post" action="<?= h(url('circle/' . $circle['id'] . '/join')) ?>" style="margin:0">
          <?= csrf_field() ?>
          <button class="cb-btn cb-btn-newthread" type="submit"><?= L('加入圈子') ?></button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php if (!empty($can_edit)): ?>
<div class="cb-modal-mask" id="circle-edit-mask" <?= !empty($open_edit) ? '' : 'hidden' ?>>
  <div class="cb-modal-box" role="dialog" aria-modal="true">
    <form method="post" action="<?= h(url('circle/' . (int)$circle['id'] . '/update')) ?>">
      <?= csrf_field() ?>
      <div class="cb-modal-title"><?= L('编辑圈子') ?></div>
      <div class="cb-form-item">
        <label><?= L('圈子名称') ?></label>
        <input class="cb-input" type="text" name="name" maxlength="80" required value="<?= h((string)$circle['name']) ?>">
      </div>
      <div class="cb-form-item">
        <label><?= L('简介') ?></label>
        <textarea class="cb-input" name="description" rows="3"><?= h((string)$circle['description']) ?></textarea>
      </div>
      <div class="cb-form-item">
        <label><?= L('图标') ?></label>
        <?= imgpick_field('icon', (string)$circle['icon']) ?>
      </div>
      <div class="cb-form-item">
        <label><?= L('主题色') ?></label>
        <input class="cb-input" type="color" name="color" value="<?= h((string)$circle['color'] ?: '#4D698E') ?>" style="width:64px">
      </div>
      <div class="cb-modal-actions">
        <button class="cb-btn" type="button" data-circle-edit-cancel><?= L('取消') ?></button>
        <button class="cb-btn primary" type="submit"><?= L('保存') ?></button>
      </div>
    </form>
  </div>
</div>
<script>
(function () {
  var mask = document.getElementById('circle-edit-mask');
  if (!mask) return;
  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-circle-edit]')) { e.preventDefault(); mask.hidden = false; }
    if (e.target.closest('[data-circle-edit-cancel]') || e.target === mask) { mask.hidden = true; }
    if (e.target.closest('#circle-edit-mask .cb-imgpick-pop')) { e.stopPropagation(); }
  }, true);
})();
</script>
<?php endif; ?>

<div class="cb-card">
  <div class="cb-card__header"><?= L('圈内帖子') ?></div>
  <?= \App\Core\View::partial('partials/thread_list', ['threads' => $threads, 'marks' => \App\Models\Thread::marks(), 'boxed' => false]) ?>
</div>
<?= $pager ?? '' ?>
