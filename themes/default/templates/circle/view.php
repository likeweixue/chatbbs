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
        <div class="text-sm cb-circle-desc" style="margin:6px 0 0"><?= str_contains((string)$circle['description'], '<') ? $circle['description'] : h((string)$circle['description']) ?></div>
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
        <div class="flex justify-between items-center" style="margin-bottom:6px">
          <label style="margin:0"><?= L('简介') ?></label>
          <a class="cb-btn sm" href="javascript:void(0)" id="btn-circle-mode"><?= L('高级编辑') ?></a>
        </div>
        <div id="circle-simple">
          <?php
          // 已有 HTML 简介时自动进入高级编辑
          $descRaw = (string)$circle['description'];
          $descIsHtml = preg_match('/<[a-z][\s\S]*>/i', $descRaw) === 1;
          ?>
          <textarea class="cb-input" name="description" id="circle_desc" rows="3"<?= $descIsHtml ? ' disabled' : '' ?>><?= h($descIsHtml ? strip_tags($descRaw) : $descRaw) ?></textarea>
        </div>
        <div id="circle-advanced" class="hide">
          <div id="circle-editor" data-editor data-input="circle_desc_html" data-placeholder="<?= L('支持标题、加粗、颜色、链接、代码、图片…') ?>"></div>
          <input type="hidden" name="description" id="circle_desc_html" value="<?= h((string)$circle['description']) ?>"<?= $descIsHtml ? '' : ' disabled' ?>>
        </div>
      </div>
      <script>
        (function () {
          var btn = document.getElementById('btn-circle-mode');
          var simple = document.getElementById('circle-simple');
          var adv = document.getElementById('circle-advanced');
          var text = document.getElementById('circle_desc');
          var html = document.getElementById('circle_desc_html');
          if (!btn || !simple || !adv || !text || !html) return;
          var advanced = <?= $descIsHtml ? 'true' : 'false' ?>;
          function apply() {
            simple.classList.toggle('hide', advanced);
            adv.classList.toggle('hide', !advanced);
            btn.textContent = advanced ? '<?= L('简洁编辑') ?>' : '<?= L('高级编辑') ?>';
            if (advanced) {
              if (!html.value && text.value) { html.value = text.value.replace(/</g, '&lt;').replace(/\n/g, '<br>'); }
              html.disabled = false;
              text.disabled = true;
              text.removeAttribute('name');
              var ed = document.getElementById('circle-editor');
              if (ed && window.CBEditor && !ed.querySelector('.cb-editor')) {
                var inst = new window.CBEditor(ed);
                ed.__cbEditor = inst;
                if (html.value) { inst.el.innerHTML = html.value; inst.sync(); }
              } else if (window.CBEditor && window.CBEditor.el) {
                window.CBEditor.el.innerHTML = html.value;
                window.CBEditor.sync();
              }
            } else {
              html.disabled = true;
              text.disabled = false;
              text.setAttribute('name', 'description');
            }
          }
          btn.addEventListener('click', function () { advanced = !advanced; apply(); });
          if (advanced) {
            window.addEventListener('load', function () { apply(); });
          }
        })();
      </script>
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
