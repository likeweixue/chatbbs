<?php
/** 移动端底部导航「个人」页：外观 / 语言 / 账号 / 退出登录 */
$p = $profile;
$displayName = (string)($p['nickname'] ?: $p['username']);
?>
<div class="cb-card cb-me-card">
  <div class="cb-card__header"><?= cb_icon('user') ?> <?= L('个人') ?></div>
  <div class="cb-card__body">
    <a class="cb-me-user" href="<?= h(url('user/' . (int)$p['id'])) ?>">
      <img class="cb-avatar cb-avatar-lg" src="<?= h(avatar_url($p)) ?>" alt="">
      <span class="cb-me-user__info">
        <b><?= h($displayName) ?></b>
        <span class="text-xs text-muted">@<?= h((string)$p['username']) ?></span>
      </span>
      <span class="cb-me-user__more" aria-hidden="true">&rsaquo;</span>
    </a>
  </div>
</div>

<div class="cb-card cb-me-card" id="cb-me-appearance">
  <div class="cb-card__header"><?= cb_icon('shirt') ?> <?= L('皮肤') ?></div>
  <div class="cb-card__body">
    <div class="cb-me-label"><?= L('明暗') ?></div>
    <div class="cb-me-options">
      <button type="button" class="cb-me-opt" data-me-mode="light">&#9728; <?= L('明亮') ?></button>
      <button type="button" class="cb-me-opt" data-me-mode="dark">&#9790; <?= L('暗色') ?></button>
      <button type="button" class="cb-me-opt" data-me-mode="auto">&#9680; <?= L('跟随系统') ?></button>
    </div>
    <div class="cb-me-label"><?= L('色调') ?></div>
    <div class="cb-me-options">
      <button type="button" class="cb-me-opt" data-me-palette="default"><?= L('默认') ?></button>
      <button type="button" class="cb-me-opt" data-me-palette="green"><?= L('绿色护眼纸') ?></button>
      <button type="button" class="cb-me-opt" data-me-palette="retro"><?= L('黄色复古') ?></button>
      <button type="button" class="cb-me-opt" data-me-palette="blackgold"><?= L('黑金') ?></button>
      <button type="button" class="cb-me-opt" data-me-palette="orange"><?= L('橙黄') ?></button>
    </div>
  </div>
</div>

<?php if (!empty($lang_on) && count($lang_list) > 1): ?>
<div class="cb-card cb-me-card">
  <div class="cb-card__header"><?= cb_icon('globe') ?> <?= L('语言') ?> / Language</div>
  <div class="cb-card__body">
    <div class="cb-me-options">
      <?php foreach ($lang_list as $code => $name): ?>
        <a class="cb-me-opt <?= $cur_lang === (string)$code ? 'on' : '' ?>"
           href="<?= h(url('lang/' . rawurlencode((string)$code)) . '?back=' . rawurlencode('me')) ?>"><?= h((string)$name) ?></a>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php endif; ?>

<div class="cb-card cb-me-card">
  <div class="cb-card__header"><?= cb_icon('tools') ?> <?= L('账号') ?></div>
  <div class="cb-card__body cb-me-links">
    <a href="<?= h(url('user/settings')) ?>"><?= cb_icon('tools') ?><?= L('账号设置') ?><span>&rsaquo;</span></a>
    <a href="<?= h(url('notifications')) ?>"><?= cb_icon('bell') ?><?= L('我的通知') ?><span>&rsaquo;</span></a>
    <a href="<?= h(url('chat')) ?>"><?= cb_icon('mail') ?><?= L('消息 / 聊天') ?><span>&rsaquo;</span></a>
    <a href="<?= h(url('user/' . (int)$p['id'])) ?>"><?= cb_icon('user') ?><?= L('个人主页') ?><span>&rsaquo;</span></a>
    <?php if (is_admin()): ?>
      <a href="<?= h(url('admin')) ?>"><?= cb_icon('shield') ?><?= L('管理后台') ?><span>&rsaquo;</span></a>
    <?php endif; ?>
  </div>
</div>

<div class="cb-card cb-me-card">
  <div class="cb-card__body">
    <a class="cb-me-logout" href="<?= h(url('logout')) ?>"><?= cb_icon('logout') ?> <?= L('退出登录') ?></a>
  </div>
</div>

<script>
/* 外观 / 色调选项：复用 app.js 的 CBTheme，避免再维护一套偏好逻辑 */
document.addEventListener('DOMContentLoaded', function () {
  var root = document.getElementById('cb-me-appearance');
  if (!root || !window.CBTheme) return;
  function paint() {
    var mode = window.CBTheme.get();
    var palette = window.CBTheme.getPalette();
    root.querySelectorAll('[data-me-mode]').forEach(function (b) {
      b.classList.toggle('on', b.getAttribute('data-me-mode') === mode);
    });
    root.querySelectorAll('[data-me-palette]').forEach(function (b) {
      b.classList.toggle('on', b.getAttribute('data-me-palette') === palette);
    });
  }
  root.addEventListener('click', function (e) {
    var modeBtn = e.target.closest('[data-me-mode]');
    if (modeBtn) { window.CBTheme.apply(modeBtn.getAttribute('data-me-mode')); paint(); return; }
    var paletteBtn = e.target.closest('[data-me-palette]');
    if (paletteBtn) { window.CBTheme.applyPalette(paletteBtn.getAttribute('data-me-palette')); paint(); }
  });
  paint();
});
</script>
