<?php
/**
 * 写文章 / 编辑文章
 * 高级模式：富文本编辑器（支持富文本 / Markdown / BBCode / 易文本）
 * 简洁模式：纯文本输入，发布时自动换行转 HTML
 */
$isEdit = !empty($post);
$load_editor = true;
$editMode = 'rich';
$contentMd = '';
if ($isEdit) {
    $contentFmt = (string)($post['content_format'] ?? '');
    $contentMd = trim((string)($post['content_md'] ?? ''));
    if ($contentFmt === 'markdown' || ($contentFmt === '' && $contentMd !== '')) {
        $editMode = 'markdown';
    }
}
$plainText = $isEdit ? \App\Services\Content::toText((string)($post['content'] ?? '')) : (string)old('content');
$richValue = $isEdit ? ($contentMd !== '' ? $contentMd : (string)($post['content'] ?? '')) : '';
$catValue = $isEdit ? (string)($category_name ?? '') : (string)old('category');
?>
<div class="cb-card cb-card--editor">
  <div class="cb-card__header"><?= $isEdit ? L('编辑文章') : L('写文章') ?></div>
  <div class="cb-card__body">
    <form id="blog-form" class="cb-thread-form" method="post"
          action="<?= h($isEdit ? url('blog/' . (int)$post['id'] . '/edit') : url('blog/create')) ?>">
      <?= csrf_field() ?>
      <div class="cb-form-item">
        <label><?= L('标题') ?></label>
        <input class="cb-input" type="text" name="title" maxlength="200" required
               value="<?= h((string)($post['title'] ?? old('title'))) ?>">
      </div>
      <div class="cb-form-item">
        <label><?= L('分类') ?></label>
        <input class="cb-input" type="text" name="category" list="blog-cats" placeholder="<?= L('输入或选择分类，可留空') ?>"
               value="<?= h($catValue) ?>">
        <datalist id="blog-cats"><?php foreach (($categories ?? []) as $c): ?><option value="<?= h((string)$c['name']) ?>"><?php endforeach; ?></datalist>
      </div>
      <div class="cb-form-item">
        <label><?= L('标签') ?></label>
        <input class="cb-input" type="text" name="tags" placeholder="<?= L('多个用英文逗号分隔') ?>"
               value="<?= h((string)($post['tags'] ?? old('tags'))) ?>">
      </div>
      <div class="cb-form-item cb-form-item--editor">
        <div class="flex justify-between items-center" style="margin-bottom:6px">
          <label style="margin:0"><?= L('内容') ?></label>
          <div class="flex gap-8 items-center">
            <button class="cb-btn sm" id="btn-editor-fullscreen" type="button" title="<?= L('全屏编辑') ?>" aria-label="<?= L('全屏编辑') ?>"><?= cb_icon('expand') ?></button>
            <button class="cb-btn sm" id="btn-blog-mode" type="button"><?= L('简洁模式') ?></button>
          </div>
        </div>

        <!-- 简洁模式 -->
        <div id="blog-simple">
          <textarea class="cb-textarea" name="content" id="blog_text" rows="14"
                    placeholder="<?= L('写下正文内容…（换行会保留，适合纯文字写作）') ?>"><?= h($plainText) ?></textarea>
        </div>

        <!-- 高级模式 -->
        <div id="blog-advanced" class="hide">
          <div id="blog-editor" data-editor data-input="content_html" data-mode="<?= h($editMode) ?>"
               data-placeholder="<?= L('支持标题、加粗、颜色、链接、代码、折叠、表格、图片、附件…') ?>"></div>
          <input type="hidden" name="content" id="content_html" value="<?= h($richValue) ?>" disabled>
          <input type="hidden" name="content_format" id="content_html_format" value="<?= h($editMode) ?>">
        </div>
      </div>
      <div class="cb-form-item">
        <button class="cb-btn primary lg" type="submit"><?= $isEdit ? L('保存修改') : L('发布') ?></button>
        <a class="cb-btn" href="<?= h($isEdit ? url('blog/' . (int)$post['id']) : url('blog')) ?>"><?= L('返回') ?></a>
      </div>
    </form>
  </div>
</div>
<script>
(function () {
  var btn = document.getElementById('btn-blog-mode');
  var simple = document.getElementById('blog-simple');
  var adv = document.getElementById('blog-advanced');
  var text = document.getElementById('blog_text');
  var html = document.getElementById('content_html');
  if (!btn || !simple || !adv || !text || !html) return;
  var advanced = true;
  var simpleDirty = false;
  var TEXT_ADV = <?= json_encode(L('高级模式'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var TEXT_SIMPLE = <?= json_encode(L('简洁模式'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var DEFAULT_MODE = <?= json_encode($editMode) ?>;

  function escText(s) {
    return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  }
  function textToHtml(s) {
    return escText(s).replace(/\r\n?/g, '\n').replace(/\n/g, '<br>');
  }
  function htmlToText(src) {
    var box = document.createElement('div');
    box.innerHTML = src || '';
    var brs = box.querySelectorAll('br');
    for (var i = 0; i < brs.length; i++) {
      brs[i].parentNode.replaceChild(document.createTextNode('\n'), brs[i]);
    }
    var blocks = box.querySelectorAll('p,div,li,h1,h2,h3,h4,h5,h6,blockquote,pre,tr');
    for (var j = 0; j < blocks.length; j++) {
      blocks[j].appendChild(document.createTextNode('\n'));
    }
    return (box.textContent || '').replace(/\u00a0/g, ' ').replace(/\n{3,}/g, '\n\n').replace(/^\n+|\n+$/g, '');
  }
  function apply() {
    simple.classList.toggle('hide', advanced);
    adv.classList.toggle('hide', !advanced);
    btn.textContent = advanced ? TEXT_SIMPLE : TEXT_ADV;
    var fmt = document.getElementById('content_html_format');
    if (advanced) {
      html.disabled = false; text.disabled = true;
      if (simpleDirty) {
        html.value = text.value.trim() === '' ? '' : textToHtml(text.value);
        simpleDirty = false;
      }
      if (window.CBEditor && document.getElementById('blog-editor')) {
        window.CBEditor.el.innerHTML = html.value;
        window.CBEditor.sync();
      }
      if (fmt) {
        var ed = (document.getElementById('blog-editor') || {}).__cbEditor;
        fmt.value = (ed && ed.mode) || DEFAULT_MODE;
      }
    } else {
      if (window.CBEditor) { window.CBEditor.sync(); }
      text.value = htmlToText(html.value);
      simpleDirty = false;
      html.disabled = true; text.disabled = false;
      if (fmt) { fmt.value = 'rich'; }
    }
  }
  text.addEventListener('input', function () { simpleDirty = true; });
  apply();
  btn.addEventListener('click', function () { advanced = !advanced; apply(); });
  window.addEventListener('load', function () {
    // 编辑器初始化失败时自动退回简洁模式，保证一定可以发文
    var mounted = document.querySelector('.cb-editor')
      || (document.getElementById('blog-editor') || {}).previousElementSibling;
    if (advanced && !mounted) {
      advanced = false;
      apply();
    }
  });
})();
</script>
<script>
/* 编辑器全屏：隐藏文章元信息，只保留编辑器 */
(function () {
  var card = document.querySelector('.cb-card--editor');
  var btn = document.getElementById('btn-editor-fullscreen');
  if (!card || !btn) return;
  var exit = document.createElement('button');
  exit.type = 'button';
  exit.className = 'cb-editor-fs-exit';
  exit.title = <?= json_encode(L('退出全屏'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  exit.setAttribute('aria-label', exit.title);
  exit.innerHTML = <?= json_encode(cb_icon('collapse'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  card.appendChild(exit);
  function setFull(on) {
    card.classList.toggle('is-fullscreen', on);
    document.body.classList.toggle('cb-editor-fullscreen', on);
    window.dispatchEvent(new Event('resize'));
    btn.title = on ? <?= json_encode(L('退出全屏'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?> : <?= json_encode(L('全屏编辑'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    btn.setAttribute('aria-label', btn.title);
    btn.innerHTML = on ? <?= json_encode(cb_icon('collapse'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?> : <?= json_encode(cb_icon('expand'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    exit.classList.toggle('show', on);
  }
  btn.addEventListener('click', function () { setFull(!card.classList.contains('is-fullscreen')); });
  exit.addEventListener('click', function () { setFull(false); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && card.classList.contains('is-fullscreen')) { setFull(false); }
  });
})();
</script>
