<?php
$presets = ['#4D698E', '#2563EB', '#7C3AED', '#DB2777', '#D93026', '#EA580C', '#16A34A', '#0D9488', '#475569', '#111827'];
$defaultColor = '#4D698E';
?>
<div class="cb-circle-create">
  <div class="cb-circle-create__card">
    <div class="cb-circle-create__head">
      <div>
        <h1><?= L('创建圈子') ?></h1>
        <p><?= L('起个好名字、选个图标和主题色，就能把志同道合的人聚到一起') ?></p>
      </div>
      <a class="cb-btn sm" href="<?= h(url('circles')) ?>"><?= L('返回圈子列表') ?></a>
    </div>
    <form method="post" action="<?= h(url('circle/create')) ?>" class="cb-circle-create__form" data-circle-form>
      <?= csrf_field() ?>
      <div class="cb-field-row">
        <label for="circle-create-name"><?= L('圈子名称') ?> <em class="cb-req">*</em></label>
        <input class="cb-input" id="circle-create-name" type="text" name="name" maxlength="80" required autocomplete="off" placeholder="<?= L('例如：摄影交流、前端学习、读书会…') ?>">
      </div>
      <div class="cb-field-row">
        <label for="circle-create-desc"><?= L('简介') ?></label>
        <textarea class="cb-input" id="circle-create-desc" name="description" rows="4" maxlength="500" placeholder="<?= L('一句话介绍这个圈子的主题和氛围（选填）') ?>"></textarea>
        <div class="cb-field-hint"><?= L('最多 500 字，会显示在圈子主页和列表卡片中') ?></div>
      </div>
      <div class="cb-field-row">
        <label><?= L('圈子图标') ?></label>
        <?= imgpick_field('icon', '') ?>
      </div>
      <div class="cb-field-row">
        <label><?= L('主题色') ?></label>
        <div class="cb-color-picker" data-color-picker>
          <?php foreach ($presets as $i => $p): ?>
            <button type="button" class="cb-color-dot<?= $i === 0 ? ' on' : '' ?>" style="background:<?= h($p) ?>" data-color="<?= h($p) ?>" aria-label="<?= h($p) ?>"></button>
          <?php endforeach; ?>
          <input class="cb-color-input" type="color" name="color" value="<?= h($defaultColor) ?>" aria-label="<?= L('自定义颜色') ?>">
        </div>
      </div>
      <div class="cb-circle-create__actions">
        <button class="cb-btn cb-btn-newthread" type="submit"><?= L('创建圈子') ?></button>
        <a class="cb-btn" href="<?= h(url('circles')) ?>"><?= L('取消') ?></a>
      </div>
    </form>
  </div>

  <aside class="cb-circle-create__side">
    <div class="cb-circle-create__card cb-circle-create__preview">
      <div class="cb-circle-create__pv-title"><?= L('创建后效果预览') ?></div>
      <div class="cb-circle-pv">
        <div class="cb-circle-pv__icon" data-pv-icon style="background:<?= h($defaultColor) ?>">
          <img data-pv-img alt="" hidden>
          <span data-pv-text>圈</span>
        </div>
        <div class="cb-circle-pv__main">
          <b data-pv-name><?= L('圈子名称') ?></b>
          <p data-pv-desc><?= L('一句话介绍这个圈子的主题和氛围') ?></p>
        </div>
      </div>
    </div>
    <div class="cb-circle-create__card cb-circle-create__tips">
      <div class="cb-circle-create__pv-title"><?= L('小提示') ?></div>
      <ul>
        <li><?= L('图标可本地上传、从附件库选择，或直接粘贴图片链接') ?></li>
        <li><?= L('主题色会用于圈子头像底色、按钮与卡片点缀') ?></li>
        <li><?= L('创建后你自动成为圈主，可继续设置加入方式与公告') ?></li>
      </ul>
    </div>
  </aside>
</div>
<script>
(function () {
  var form = document.querySelector('[data-circle-form]');
  var box = document.querySelector('.cb-circle-create');
  if (!form || !box) { return; }
  var iconBox = box.querySelector('[data-pv-icon]');
  var pvImg = box.querySelector('[data-pv-img]');
  var pvText = box.querySelector('[data-pv-text]');
  var pvName = box.querySelector('[data-pv-name]');
  var pvDesc = box.querySelector('[data-pv-desc]');
  var nameInput = form.querySelector('[name="name"]');
  var descInput = form.querySelector('[name="description"]');
  var colorInput = form.querySelector('[name="color"]');
  var iconInput = form.querySelector('[name="icon"]');
  var dots = form.querySelectorAll('[data-color]');
  var fallbackName = pvName ? pvName.textContent : '';
  var fallbackDesc = pvDesc ? pvDesc.textContent : '';
  var fallbackChar = pvText ? pvText.textContent : '圈';

  function syncName() {
    var v = (nameInput && nameInput.value || '').trim();
    if (pvName) { pvName.textContent = v || fallbackName; }
    if (pvText) { pvText.textContent = v ? v.charAt(0).toUpperCase() : fallbackChar; }
  }
  function syncDesc() {
    var v = (descInput && descInput.value || '').trim();
    if (pvDesc) { pvDesc.textContent = v || fallbackDesc; }
  }
  function syncIcon() {
    var v = (iconInput && iconInput.value || '').trim();
    if (!pvImg || !pvText) { return; }
    if (v) {
      pvImg.src = v;
      pvImg.hidden = false;
      pvText.hidden = true;
    } else {
      pvImg.removeAttribute('src');
      pvImg.hidden = true;
      pvText.hidden = false;
    }
  }
  function syncColor() {
    if (!colorInput) { return; }
    var c = colorInput.value || '#4D698E';
    if (iconBox) { iconBox.style.background = c; }
    dots.forEach(function (d) {
      d.classList.toggle('on', (d.getAttribute('data-color') || '').toLowerCase() === c.toLowerCase());
    });
  }

  if (nameInput) { nameInput.addEventListener('input', syncName); }
  if (descInput) { descInput.addEventListener('input', syncDesc); }
  if (iconInput) { iconInput.addEventListener('change', syncIcon); }
  if (pvImg) { pvImg.addEventListener('error', function () { pvImg.hidden = true; if (pvText) { pvText.hidden = false; } }); }
  dots.forEach(function (d) {
    d.addEventListener('click', function () {
      if (!colorInput) { return; }
      colorInput.value = d.getAttribute('data-color') || '#4D698E';
      syncColor();
    });
  });
  if (colorInput) { colorInput.addEventListener('input', function () { syncColor(); }); }

  syncName();
  syncDesc();
  syncIcon();
  syncColor();
})();
</script>
