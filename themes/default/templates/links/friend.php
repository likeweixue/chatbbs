<?php
/**
 * 友情链接：伙伴站点展示 + 申请友链
 * 变量：$links（已上线友链）、$my_applies（当前用户待审核申请）、$current_user
 */
$siteName = (string)config('site_name', 'ChatBBS');
$siteUrl = site_base();
$linkCount = count($links);
$hostOf = static function (string $url): string {
    $h = (string)(parse_url($url, PHP_URL_HOST) ?: '');
    $h = preg_replace('/^www\./i', '', $h) ?: '';
    return $h !== '' ? $h : $url;
};
?>
<section class="cb-fl-hero">
  <div class="cb-fl-hero__main">
    <span class="cb-fl-hero__eyebrow">FRIEND LINKS</span>
    <h1><?= L('友情链接') ?></h1>
    <p><?= L('与志同道合的站点彼此链接，让好内容被更多人发现。') ?></p>
  </div>
  <div class="cb-fl-hero__side">
    <div class="cb-fl-hero__stat"><b><?= $linkCount ?></b><span><?= L('已收录站点') ?></span></div>
    <a class="cb-btn primary" href="#friend-apply"><?= L('申请友情链接') ?></a>
  </div>
</section>

<section class="cb-fl-section">
  <div class="cb-fl-section__head">
    <h2><?= L('伙伴站点') ?></h2>
    <span><?= L('排名不分先后') ?></span>
  </div>
  <?php if ($links): ?>
    <div class="cb-fl-grid">
      <?php foreach ($links as $link):
        $host = $hostOf((string)$link['url']);
        $icon = trim((string)($link['icon'] ?? ''));
        $favicon = $icon !== '' ? $icon : 'https://' . $host . '/favicon.ico';
        $desc = trim((string)($link['desc'] ?? ''));
        $initial = mb_strtoupper(mb_substr((string)$link['name'], 0, 1));
      ?>
        <a class="cb-fl-card" href="<?= h($link['url']) ?>" target="_blank" rel="nofollow noopener">
          <span class="cb-fl-card__logo">
            <span class="cb-fl-card__initial"><?= h($initial !== '' ? $initial : '↗') ?></span>
            <img src="<?= h($favicon) ?>" alt="" loading="lazy" onerror="this.style.display='none'">
          </span>
          <span class="cb-fl-card__main">
            <span class="cb-fl-card__title"><?= h($link['name']) ?><span class="cb-fl-card__arrow">↗</span></span>
            <span class="cb-fl-card__desc<?= $desc === '' ? ' is-muted' : '' ?>"><?= h($desc !== '' ? $desc : L('点击访问该站点')) ?></span>
            <span class="cb-fl-card__url"><?= h($host) ?></span>
          </span>
        </a>
      <?php endforeach; ?>
      <a class="cb-fl-card cb-fl-card--apply" href="#friend-apply">
        <span class="cb-fl-card__logo cb-fl-card__logo--plus">+</span>
        <span class="cb-fl-card__main">
          <span class="cb-fl-card__title"><?= L('申请友情链接') ?><span class="cb-fl-card__arrow">→</span></span>
          <span class="cb-fl-card__desc"><?= L('提交你的站点，审核通过后展示在这里') ?></span>
          <span class="cb-fl-card__url"><?= L('成为伙伴站点') ?></span>
        </span>
      </a>
    </div>
  <?php else: ?>
    <div class="cb-fl-empty">
      <div class="cb-fl-empty__icon"><?= cb_icon('link') ?></div>
      <b><?= L('还没有友情链接') ?></b>
      <p><?= L('欢迎成为第一个伙伴站点，提交申请后经管理员审核即可展示在这里。') ?></p>
      <a class="cb-btn primary" href="#friend-apply"><?= L('申请友情链接') ?></a>
    </div>
  <?php endif; ?>
</section>

<?php if (!empty($my_applies)): ?>
  <section class="cb-fl-section">
    <div class="cb-fl-section__head">
      <h2><?= L('我的申请') ?></h2>
      <span><?= L('审核通过后自动上线') ?></span>
    </div>
    <div class="cb-fl-applies">
      <?php foreach ($my_applies as $a): ?>
        <div class="cb-fl-apply-row">
          <span class="cb-fl-apply-row__main">
            <b><?= h((string)($a['name'] ?? '')) ?></b>
            <em><?= h((string)($a['url'] ?? '')) ?></em>
          </span>
          <span class="cb-fl-badge"><?= L('审核中') ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
<?php endif; ?>

<section class="cb-fl-apply" id="friend-apply">
  <div class="cb-fl-apply__info">
    <h2><?= L('申请友情链接') ?></h2>
    <p class="cb-fl-apply__lead"><?= L('互换链接前请先了解以下要求，按要求提交可加快审核。') ?></p>
    <ul class="cb-fl-check">
      <li><?= L('站点内容健康、可正常访问，无违法或侵权信息') ?></li>
      <li><?= L('请先在您的站点添加本站链接，再提交申请') ?></li>
      <li><?= L('建议与论坛主题相关，有一定原创内容与更新') ?></li>
    </ul>
    <div class="cb-fl-siteinfo">
      <div class="cb-fl-siteinfo__title"><?= L('本站信息') ?></div>
      <div class="cb-fl-siteinfo__row"><span><?= L('站点名称') ?></span><b><?= h($siteName) ?></b></div>
      <div class="cb-fl-siteinfo__row"><span><?= L('站点地址') ?></span><b><a href="<?= h($siteUrl) ?>" target="_blank" rel="noopener"><?= h($siteUrl) ?></a></b></div>
      <button type="button" class="cb-btn sm cb-fl-copy" data-copy-text="<?= h($siteName . ' ' . $siteUrl) ?>"><?= L('复制本站信息') ?></button>
    </div>
  </div>
  <div class="cb-fl-apply__form">
    <?php if (!$current_user): ?>
      <div class="cb-fl-login">
        <b><?= L('登录后申请') ?></b>
        <p><?= L('登录账号后即可填写并提交友情链接申请，随时查看审核进度。') ?></p>
        <a class="cb-btn primary" href="<?= h(url('login')) ?>"><?= L('登录 / 注册') ?></a>
      </div>
    <?php else: ?>
      <form method="post" action="<?= h(url('friend-links/apply')) ?>" class="cb-fl-form" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <div class="cb-fl-form__row">
          <label class="cb-fl-field">
            <span><?= L('网站名称') ?> <em>*</em></span>
            <input class="cb-input" type="text" name="name" maxlength="40" required
                   placeholder="<?= L('例如：硬核指南') ?>" autocomplete="off">
          </label>
          <label class="cb-fl-field">
            <span><?= L('网站地址') ?> <em>*</em></span>
            <input class="cb-input" type="text" name="url" maxlength="200" required
                   placeholder="https://example.com" autocomplete="off">
          </label>
        </div>
        <div class="cb-fl-form__row">
          <div class="cb-fl-field">
            <span><?= L('网站图标') ?></span>
            <div class="cb-fl-icon-field">
              <label class="cb-fl-upload">
                <input type="file" name="icon_file" accept=".jpg,.jpeg,.png,.gif,.webp,.bmp,.ico,image/jpeg,image/png,image/gif,image/webp,image/bmp,image/x-icon">
                <span><?= cb_icon('upload') ?><?= L('上传图标') ?></span>
              </label>
              <span class="cb-fl-upload__preview" hidden><img src="" alt=""></span>
              <input class="cb-input" type="text" name="icon" maxlength="300"
                     placeholder="<?= L('或填写图标地址（选填）') ?>" autocomplete="off">
            </div>
            <small class="cb-fl-hint"><?= L('可上传图片或填写图标地址；支持 JPG / PNG / GIF / WEBP / ICO，建议正方形。留空自动获取网站 favicon') ?></small>
          </div>
          <label class="cb-fl-field">
            <span><?= L('联系方式') ?> <em>*</em></span>
            <input class="cb-input" type="text" name="contact" maxlength="60" required
                   placeholder="<?= L('邮箱 / QQ / 微信，仅用于审核联系') ?>" autocomplete="off">
          </label>
        </div>
        <label class="cb-fl-field">
          <span><?= L('网站简介') ?></span>
          <textarea class="cb-textarea" name="desc" rows="3" maxlength="120"
                    placeholder="<?= L('一句话介绍你的网站（选填，最多 120 字）') ?>"></textarea>
        </label>
        <div class="cb-fl-form__foot">
          <span><?= L('提交后需管理员审核，通过后自动展示') ?></span>
          <button class="cb-btn primary" type="submit"><?= L('提交申请') ?></button>
        </div>
      </form>
    <?php endif; ?>
  </div>
</section>

<script>
  (function () {
    // 网站图标：选择文件后回显文件名
    document.querySelectorAll('.cb-fl-upload input[type="file"]').forEach(function (inp) {
      inp.addEventListener('change', function () {
        var btn = inp.closest('.cb-fl-upload');
        var txt = btn ? btn.querySelector('span') : null;
        if (!btn || !txt) return;
        if (!btn.getAttribute('data-label')) btn.setAttribute('data-label', txt.innerHTML);
        var field = btn.closest('.cb-fl-icon-field');
        var preview = field ? field.querySelector('.cb-fl-upload__preview') : null;
        if (inp.files && inp.files.length) {
          var file = inp.files[0];
          btn.classList.add('has-file');
          txt.textContent = file.name;
          if (preview) {
            var img = preview.querySelector('img');
            if (img) img.src = URL.createObjectURL(file);
            preview.hidden = false;
          }
        } else {
          btn.classList.remove('has-file');
          txt.innerHTML = btn.getAttribute('data-label');
          if (preview) {
            var old = preview.querySelector('img');
            if (old && old.src) URL.revokeObjectURL(old.src);
            preview.hidden = true;
          }
        }
      });
    });

    document.querySelectorAll('.cb-fl-copy').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var text = btn.getAttribute('data-copy-text') || '';
        if (!text) return;
        var done = function () {
          var old = btn.textContent;
          btn.textContent = '<?= L('已复制') ?>';
          btn.disabled = true;
          setTimeout(function () { btn.textContent = old; btn.disabled = false; }, 1600);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(text).then(done, function () {});
        } else {
          var ta = document.createElement('textarea');
          ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
          document.body.appendChild(ta); ta.select();
          try { document.execCommand('copy'); done(); } catch (e) {}
          ta.remove();
        }
      });
    });
  })();
</script>
