<div class="cb-card">
  <div class="cb-card__header"><?= L('在圈子发帖') ?> · <?= h((string)$circle['name']) ?></div>
  <div class="cb-card__body">
    <form method="post" action="<?= h(url('circle/' . $circle['id'] . '/post')) ?>" id="circle-post-form">
      <?= csrf_field() ?>
      <div class="cb-form-item">
        <label><?= L('标题') ?></label>
        <input class="cb-input" type="text" name="title" maxlength="100" required
               placeholder="<?= L('一句话说明你的主题') ?>">
      </div>
      <div class="cb-form-item cb-form-item--editor">
        <div class="flex justify-between items-center" style="margin-bottom:6px">
          <label style="margin:0"><?= L('内容') ?></label>
          <div class="flex gap-8 items-center">
            <button class="cb-btn sm" id="btn-circle-post-fullscreen" type="button" title="<?= L('全屏编辑') ?>" aria-label="<?= L('全屏编辑') ?>"><?= cb_icon('expand') ?></button>
            <a class="cb-btn sm" href="javascript:void(0)" id="btn-circle-post-mode"><?= L('高级模式') ?></a>
          </div>
        </div>
        <!-- 简洁模式 -->
        <div id="circle-post-simple">
          <textarea class="cb-input" name="content" id="circle_post_text" rows="10"
                    placeholder="<?= L('写下正文内容…') ?>"></textarea>
        </div>
        <!-- 高级模式 -->
        <div id="circle-post-advanced" class="hide">
          <div id="circle-post-editor" data-editor data-input="circle_post_html"
               data-placeholder="<?= L('支持标题、加粗、颜色、链接、代码、折叠、表格、图片、附件…') ?>"></div>
          <input type="hidden" name="content" id="circle_post_html" value="" disabled>
        </div>
      </div>
      <div class="cb-form-item">
        <button class="cb-btn cb-btn-newthread" type="submit"><?= L('发布') ?></button>
        <a class="cb-btn" href="<?= h(url('circle/' . $circle['id'])) ?>"><?= L('返回') ?></a>
      </div>
    </form>
  </div>
</div>
<script>
(function () {
  var btn = document.getElementById('btn-circle-post-mode');
  var simple = document.getElementById('circle-post-simple');
  var adv = document.getElementById('circle-post-advanced');
  var text = document.getElementById('circle_post_text');
  var html = document.getElementById('circle_post_html');
  if (!btn || !simple || !adv || !text || !html) return;
  var advanced = false;
  function mountEditor() {
    var el = document.getElementById('circle-post-editor');
    if (!window.CBEditor || !el || el.querySelector('.cb-editor')) return;
    var inst = new window.CBEditor(el);
    el.__cbEditor = inst;
    el.setAttribute('data-bound', '1');
  }
  function apply() {
    simple.classList.toggle('hide', advanced);
    adv.classList.toggle('hide', !advanced);
    btn.textContent = advanced ? '<?= L('简洁模式') ?>' : '<?= L('高级模式') ?>';
    if (advanced) {
      if (!html.value && text.value) { html.value = text.value.replace(/</g, '&lt;').replace(/\n/g, '<br>'); }
      html.disabled = false;
      text.disabled = true;
      text.removeAttribute('name');
      mountEditor();
      var el = document.getElementById('circle-post-editor');
      if (el && el.__cbEditor) { el.__cbEditor.el.innerHTML = html.value; el.__cbEditor.sync(); }
    } else {
      html.disabled = true;
      text.disabled = false;
      text.setAttribute('name', 'content');
      if (html.value) { text.value = html.value.replace(/<br\s*\/?>/gi, '\n').replace(/<[^>]+>/g, ''); }
    }
  }
  btn.addEventListener('click', function () { advanced = !advanced; apply(); });
  var fs = document.getElementById('btn-circle-post-fullscreen');
  if (fs) {
    fs.addEventListener('click', function () {
      var card = document.querySelector('.cb-card--editor') || btn.closest('.cb-card');
      if (card) { card.classList.toggle('is-fullscreen'); }
    });
  }
})();
</script>
