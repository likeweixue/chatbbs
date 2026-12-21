<?php
/**
 * 个人中心。
 * 移动端：从底部滑出的面板，先显示入口菜单，再切到个人主页 / 设置。
 * 桌面端：保留原有卡片式页面。
 */
$p = $profile;
$displayName = (string)($p['nickname'] ?: $p['username']);
$myThreads = $my_threads ?? $latest_threads ?? [];
?>
<?php if (is_mobile()): ?>
<div class="cb-me-sheet-mask" id="cb-me-sheet-mask" aria-hidden="true"></div>
<section class="cb-me-sheet" id="cb-me-sheet" aria-label="<?= L('个人中心') ?>">
  <div class="cb-me-sheet__handle" aria-hidden="true"></div>

  <div class="cb-me-sheet__view is-active" data-view="root">
    <header class="cb-me-sheet__head">
      <span><?= L('个人中心') ?></span>
    </header>
    <div class="cb-me-sheet__menu">
      <button type="button" class="cb-me-sheet__menu-item" data-me-view="home">
        <?= cb_icon('user') ?>
        <span><?= L('个人主页') ?></span>
        <i aria-hidden="true">&rsaquo;</i>
      </button>
      <button type="button" class="cb-me-sheet__menu-item" data-me-view="settings">
        <?= cb_icon('tools') ?>
        <span><?= L('设置') ?></span>
        <i aria-hidden="true">&rsaquo;</i>
      </button>
    </div>
  </div>

  <div class="cb-me-sheet__view" data-view="home">
    <header class="cb-me-sheet__head">
      <button type="button" class="cb-me-sheet__back" data-me-back aria-label="<?= L('返回') ?>">&lsaquo;</button>
      <span><?= L('个人主页') ?></span>
    </header>
    <div class="cb-me-sheet__body">
      <div class="cb-card cb-me-card">
        <div class="cb-card__header"><?= cb_icon('user') ?> <?= L('个人') ?></div>
        <div class="cb-card__body">
          <a class="cb-me-user" href="<?= h(url('user/' . (int)$p['id'])) ?>">
            <img class="cb-avatar cb-avatar-lg" src="<?= h(avatar_url($p)) ?>" alt="" loading="lazy" decoding="async">
            <span class="cb-me-user__info">
              <b><?= h($displayName) ?></b>
              <span class="text-xs text-muted">@<?= h((string)$p['username']) ?></span>
            </span>
            <span class="cb-me-user__more" aria-hidden="true">&rsaquo;</span>
          </a>
        </div>
      </div>

      <div class="cb-card cb-me-card">
        <div class="cb-card__header"><?= cb_icon('edit') ?> <?= L('我发布的') ?></div>
        <div class="cb-card__body">
          <?= \App\Core\View::partial('partials/thread_list', [
              'threads' => $myThreads,
              'boxed' => false,
              'compact' => true,
              'empty_text' => L('还没有发布过帖子。'),
          ]) ?>
        </div>
      </div>
    </div>
  </div>

  <div class="cb-me-sheet__view" data-view="settings">
    <header class="cb-me-sheet__head">
      <button type="button" class="cb-me-sheet__back" data-me-back aria-label="<?= L('返回') ?>">&lsaquo;</button>
      <span><?= L('设置') ?></span>
    </header>
    <div class="cb-me-sheet__body" id="cb-me-appearance">
      <div class="cb-card cb-me-card">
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
    </div>
  </div>
</section>
<?php else: ?>
<div class="cb-me-desktop">
  <div class="cb-card cb-me-card">
    <div class="cb-card__header"><?= cb_icon('user') ?> <?= L('个人') ?></div>
    <div class="cb-card__body">
      <a class="cb-me-user" href="<?= h(url('user/' . (int)$p['id'])) ?>">
        <img class="cb-avatar cb-avatar-lg" src="<?= h(avatar_url($p)) ?>" alt="" loading="lazy" decoding="async">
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
</div>
<?php endif; ?>

<script>
/* 移动端个人中心：底部滑出面板 + 入口 / 主页 / 设置 三视图切换 */
document.addEventListener('DOMContentLoaded', function () {
  var sheet = document.getElementById('cb-me-sheet');
  if (sheet) {
    var mask = document.getElementById('cb-me-sheet-mask');
    var views = sheet.querySelectorAll('[data-view]');
    function show(name) {
      views.forEach(function (v) {
        var on = v.getAttribute('data-view') === name;
        v.classList.toggle('is-active', on);
        v.setAttribute('aria-hidden', on ? 'false' : 'true');
      });
      var active = sheet.querySelector('.cb-me-sheet__view.is-active');
      if (active) active.scrollTop = 0;
    }
    function syncHash() {
      var h = (location.hash || '').replace(/^#/, '');
      show(h === 'home' || h === 'settings' ? h : 'root');
    }
    requestAnimationFrame(function () {
      sheet.classList.add('is-open');
      if (mask) mask.classList.add('is-open');
    });
    sheet.addEventListener('click', function (e) {
      var go = e.target.closest('[data-me-view]');
      if (go) {
        var name = go.getAttribute('data-me-view');
        show(name);
        if (location.hash !== '#' + name) location.hash = name;
        return;
      }
      if (e.target.closest('[data-me-back]')) {
        show('root');
        if (location.hash) history.replaceState(null, '', location.pathname + location.search);
        return;
      }
    });
    if (mask) mask.addEventListener('click', function () {
      show('root');
      if (location.hash) history.replaceState(null, '', location.pathname + location.search);
    });
    syncHash();
    window.addEventListener('hashchange', syncHash);
  }

  /* 外观 / 色调选项：复用 app.js 的 CBTheme，避免再维护一套偏好逻辑 */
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
