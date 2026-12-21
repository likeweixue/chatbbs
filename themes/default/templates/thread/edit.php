<?php
$isEdit = $thread !== null;
$load_editor = true;
// 发布主题页采用 Flarum 风格写作界面；编辑主题页沿用传统表单
$compose = !$isEdit;
$currentTags = $current_tags ?? [];
$draft = $draft ?? null;
$tagNames = $isEdit ? implode(',', array_column($currentTags, 'name')) : (string)($draft['tags'] ?? '');
// 之前用 Markdown 保存的主题，编辑时自动回到 Markdown 模式并回填源码
$contentMd = $isEdit ? trim((string)($thread['content_md'] ?? '')) : '';
// 优先按入库时记录的格式还原；老数据没有 content_format 列时，退化为「有源码即 Markdown」
$contentFmt = $isEdit ? (string)($thread['content_format'] ?? '') : '';
$editMode = ($contentFmt === 'markdown' || ($contentFmt === '' && $contentMd !== '')) ? 'markdown' : 'rich';
$draftContent = $isEdit ? '' : (string)($draft['content'] ?? '');
$draftText = $draftContent !== '' ? \App\Services\Content::toText($draftContent) : '';

$tagInitial = trim((string)($tagNames ?: old('tags')));
$tagValues = $tagInitial === '' ? [] : array_values(array_unique(array_filter(array_map('trim', explode(',', $tagInitial)))));
$tagOptions = [];
foreach (($tags ?? []) as $tg) {
    $tagOptions[] = ['name' => (string)$tg['name'], 'color' => (string)($tg['color'] ?? '#4D698E')];
}
$canCreateTag = (int)$allow_user_tag === 1 || is_admin();
$adminOnlyTags = array_values(array_filter(array_map('strval', (array)($admin_only_tags ?? []))));
// 帖子标记：按当前版块配置（问答类版块才启用），切换版块时由 JS 动态刷新
$markCfg = $available_marks ?? ['enabled' => false, 'marks' => []];
$curMarkId = (int)($thread['mark_id'] ?? 0);
// 标题颜色：管理员可在标题输入框右侧圆形色块直接设置
$titleColor = (string)($thread['title_color'] ?? '');
$titlePick = preg_match('/^#[0-9a-fA-F]{6}$/', $titleColor) ? $titleColor : '#52c41a';
?>
<div class="cb-card cb-card--editor<?= $compose ? ' cb-compose' : '' ?>">
  <?php if (!$compose): ?><div class="cb-card__header"><?= L('编辑主题') ?></div><?php endif; ?>
  <div class="cb-card__body">
    <?php if (!$isEdit && $draft): ?>
      <div class="cb-alert info cb-compose-draft-tip" id="cb-draft-restored" style="margin-bottom:12px">已恢复自动保存的草稿（<?= h(format_date((string)($draft['updated_at'] ?? $draft['created_at'] ?? ''))) ?>），继续编辑或直接发布即可。</div>
    <?php endif; ?>
    <form id="thread-form" class="cb-thread-form<?= $compose ? ' cb-compose-form' : '' ?>" method="post"
          action="<?= h($isEdit ? url('thread/' . $thread['id'] . '/edit') : url('thread/create')) ?>"
          data-thread-id="<?= $isEdit ? (int)$thread['id'] : 0 ?>">
      <?= csrf_field() ?>

      <?php if ($compose): ?>
      <!-- 更多发布设置：首次点击右上角「发布」时从顶部滑下，板块 / 标签也收进这里 -->
      <div class="cb-compose-mask" id="cb-compose-mask"></div>
      <div class="cb-compose-sheet" id="cb-compose-sheet" aria-hidden="true">
        <div class="cb-compose-sheet__head">
          <span><?= L('更多发布设置') ?></span>
          <button type="button" class="cb-compose-sheet__publish" id="cb-compose-sheet-publish" aria-label="<?= L('发布') ?>" title="<?= L('发布') ?>"><?= cb_icon('send') ?></button>
        </div>
        <div class="cb-compose-sheet__body">
      <?php endif; ?>

      <!-- 板块与标签收进发布设置面板；编辑页仍保留在正文上方 -->
      <div class="cb-form-item cb-form-item--compact<?= $compose ? ' cb-forum-picker' : '' ?>"<?= $compose ? ' data-forum-picker' : '' ?>>
        <select class="cb-select" id="f-forum" name="forum_id" required>
          <option value="" disabled <?= (int)$forum_id === 0 ? 'selected' : '' ?>>请选择你发帖的板块…</option>
          <?php foreach ($forums as $cat): ?>
            <optgroup label="<?= h($cat['name']) ?>">
              <?php foreach ($cat['children'] as $b): ?>
                <?php if (($b['can_post'] ?? false) === false && (int)$b['id'] !== (int)$forum_id) continue; ?>
                <option value="<?= (int)$b['id'] ?>" <?= (int)$b['id'] === (int)$forum_id ? 'selected' : '' ?>>
                  <?= h($b['name']) ?>
                </option>
              <?php endforeach; ?>
            </optgroup>
          <?php endforeach; ?>
        </select>
        <?php if ($compose): ?>
        <button type="button" class="cb-forum-picker__trigger" id="cb-forum-trigger" aria-haspopup="listbox" aria-expanded="false">
          <span class="cb-forum-picker__label" id="cb-forum-label"></span>
          <span class="cb-forum-picker__arrow" aria-hidden="true">▾</span>
        </button>
        <div class="cb-forum-picker__menu hide" id="cb-forum-menu" role="listbox"></div>
        <?php endif; ?>
      </div>

      <div class="cb-form-item cb-form-item--compact">
        <input type="hidden" name="announce" value="<?= (int)($announce ?? 0) ?>">
        <?php if (!empty($announce)): ?>
          <div class="cb-form-tip">当前为「板块公告」发布模式，发布后将置顶显示在本板块。</div>
        <?php endif; ?>
        <input type="hidden" id="f-tags" name="tags" value="<?= h(implode(',', $tagValues)) ?>">
        <div class="cb-tag-picker" data-tag-picker
             data-options="<?= h(json_encode($tagOptions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"
             data-selected="<?= h(json_encode($tagValues, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"
             data-admin-only="<?= h(json_encode($adminOnlyTags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"
             data-max="<?= (int)$max_tags ?>" data-allow="<?= $canCreateTag ? '1' : '0' ?>">
          <div class="cb-tag-picker__chips" data-tag-chips></div>
          <input class="cb-input" id="f-tag-input" type="text" autocomplete="off"
                 placeholder="输入标签，选中建议或按回车创建，最多 <?= (int)$max_tags ?> 个">
          <div class="cb-tag-picker__menu hide" data-tag-menu></div>
        </div>
        <?php if (!$canCreateTag): ?>
          <div class="cb-form-tip"><?= L('仅可使用管理员已创建的标签') ?></div>
        <?php endif; ?>
      </div>


      <?php
      // 帖子标记：按当前版块配置（问答类版块才启用），切换版块时由 JS 动态刷新
      ?>
      <div class="cb-form-item" id="f-mark-wrap"<?= !$markCfg['enabled'] ? ' style="display:none"' : '' ?>>
        <label><?= L('帖子标记') ?></label>
        <select class="cb-select" name="mark_id" id="f-mark" style="max-width:320px">
          <option value="0"><?= L('无标记') ?></option>
          <?php foreach (($markCfg['enabled'] ? $markCfg['marks'] : []) as $mk): ?>
            <option value="<?= (int)$mk['id'] ?>" <?= $curMarkId === (int)$mk['id'] ? 'selected' : '' ?>>
              <?= h($mk['name']) ?><?= trim((string)($mk['icon'] ?? '')) !== '' ? ' ' . h($mk['icon']) : '' ?>
            </option>
          <?php endforeach; ?>
        </select>
        <div class="cb-form-tip"><?= L('本板块允许的状态标记（如：已解决 / 待解决），前台标题旁会显示') ?></div>
      </div>

      <div class="cb-form-item">
        <label class="cb-checkbox">
          <input type="checkbox" name="anonymous" value="1" <?= !empty($thread['anonymous']) ? 'checked' : '' ?>> <?= L('匿名发布') ?>
        </label>
      </div>

      <div class="cb-form-item cb-paid-box" id="cb-paid-box">
        <button type="button" class="cb-paid-toggle" id="cb-paid-toggle" aria-expanded="false"><?= L('付费面板') ?><span aria-hidden="true">▾</span></button>
        <div class="cb-paid-body" id="cb-paid-body">
          <input class="cb-input" id="f-paid-price" name="paid_price" type="number" min="0" step="0.01"
                 value="<?= h((string)($thread['paid_price'] ?? 0)) ?>" placeholder="价格（<?= h(currency_name()) ?>，0 为免费）">
          <textarea class="cb-input" id="f-paid-content" name="paid_content" rows="4"
                    placeholder="付费后可见的内容：下载链接、提取码、附件说明等"><?= h((string)($thread['paid_content'] ?? '')) ?></textarea>
          <div class="cb-form-tip">发布后会在文章底部显示「下载面板」，读者付费后可见这里的内容。</div>
        </div>
      </div>

      <div class="cb-form-item cb-form-item--compact">
        <div class="<?= $compose ? 'cb-forum-picker cb-license-picker' : '' ?>"<?= $compose ? ' data-license-picker' : '' ?>>
          <select class="cb-select" id="f-license" name="license">
            <?php $curLicense = (string)($thread['license'] ?? ''); ?>
            <option value=""><?= L('版权许可证（可选）') ?></option>
            <?php foreach (\license_options() as $lk => $lo): ?>
              <option value="<?= h($lk) ?>" <?= $lk === $curLicense ? 'selected' : '' ?>><?= h(L($lo[0])) ?></option>
            <?php endforeach; ?>
          </select>
          <?php if ($compose): ?>
          <button type="button" class="cb-forum-picker__trigger" id="cb-license-trigger" aria-haspopup="listbox" aria-expanded="false">
            <span class="cb-forum-picker__label" id="cb-license-label"></span>
            <span class="cb-forum-picker__arrow" aria-hidden="true">▾</span>
          </button>
          <div class="cb-forum-picker__menu cb-license-menu hide" id="cb-license-menu" role="listbox"></div>
          <?php endif; ?>
        </div>
        <div class="cb-form-tip" id="license-tip"><?= h(L('选择别人可以如何使用你这篇帖子')) ?></div>
        <textarea class="cb-textarea hide" id="f-license-custom" name="license_custom" rows="2"
                  placeholder="<?= L('写上你的自定义版权说明，如：转载需注明出处并私信告知作者') ?>"><?= h((string)($thread['license_custom'] ?? '')) ?></textarea>
      </div>

      <?php if ($compose): ?>
        </div>
      </div>
      <?php endif; ?>

      <div class="cb-form-item cb-form-item--compact cb-compose-title-field">
        <input class="cb-input" id="f-title" name="title" required maxlength="100"
               value="<?= h($thread['title'] ?? ($draft['title'] ?? old('title'))) ?>" placeholder="<?= L('请输入标题，一句话说明你的主题') ?>">
        <?php if (is_admin()): ?>
          <label class="cb-title-color" id="cb-title-color-dot" style="background:<?= h($titlePick) ?>"
                 title="<?= L('设置标题颜色') ?>">
            <input type="color" id="f-title-color-pick" value="<?= h($titlePick) ?>" aria-label="<?= L('选择标题颜色') ?>">
          </label>
          <button type="button" class="cb-title-color-clear<?= $titleColor !== '' ? ' show' : '' ?>"
                  id="f-title-color-clear" aria-label="<?= L('清除标题颜色') ?>">×</button>
          <input type="hidden" id="f-title-color" name="title_color" value="<?= h($titleColor) ?>">
        <?php endif; ?>
      </div>

      <div class="cb-form-item cb-form-item--editor">
        <?php if (!$compose): ?>
        <div class="flex justify-between items-center" style="margin-bottom:6px">
          <label style="margin:0"><?= L('正文') ?></label>
          <div class="flex gap-8 items-center">
            <button class="cb-btn sm" id="btn-editor-fullscreen" type="button" title="<?= L('全屏编辑') ?>" aria-label="<?= L('全屏编辑') ?>"><?= cb_icon('expand') ?></button>
            <a class="cb-btn sm" id="btn-thread-mode" href="javascript:void(0)"><?= L('高级模式') ?></a>
          </div>
        </div>
        <?php endif; ?>

        <!-- 简洁模式 -->
        <div id="thread-simple">
          <textarea class="cb-textarea" name="content" id="thread_text" rows="8"
                    placeholder="<?= L('写下正文内容…（Ctrl + Enter 发布）') ?>"><?= h($isEdit ? \App\Services\Content::toText((string)($thread['content'] ?? '')) : $draftText) ?></textarea>
        </div>

        <!-- 高级模式 -->
        <div id="thread-advanced" class="hide">
          <div id="thread-editor" data-editor data-input="content_html" data-mode="<?= h($editMode) ?>"
               data-placeholder="<?= L('支持标题、加粗、颜色、链接、代码、折叠、表格、图片、附件…') ?>"></div>
          <input type="hidden" name="content" id="content_html"
                 value="<?= h($contentMd !== '' ? $contentMd : (string)($thread['content'] ?? $draftContent)) ?>" disabled>
          <input type="hidden" name="content_format" id="content_html_format" value="<?= h($editMode) ?>">
        </div>
      </div>
      <script>
        (function () {
          var btn = document.getElementById('btn-thread-mode');
          var simple = document.getElementById('thread-simple');
          var adv = document.getElementById('thread-advanced');
          var text = document.getElementById('thread_text');
          var html = document.getElementById('content_html');
          if (!btn || !simple || !adv || !text || !html) return;
          // 默认高级模式（宽度与工具条更稳定）；编辑器初始化失败时自动退回简洁模式
          var advanced = true;
          function apply() {
            simple.classList.toggle('hide', advanced);
            adv.classList.toggle('hide', !advanced);
            btn.textContent = advanced ? '简洁模式' : '高级模式';
            var fmt = document.getElementById('content_html_format');
            if (fmt) {
              var ed = (document.getElementById('thread-editor') || {}).__cbEditor;
              fmt.value = advanced ? ((ed && ed.mode) || '<?= h($editMode) ?>') : 'rich';
            }
            if (advanced) {
              if (!html.value && text.value) {
                html.value = text.value.replace(/</g, '&lt;').replace(/\n/g, '<br>');
              }
              html.disabled = false; text.disabled = true;
              if (window.CBEditor) { window.CBEditor.el.innerHTML = html.value; window.CBEditor.sync(); }
            } else {
              text.value = html.value.replace(/<br\s*\/?>/gi, '\n').replace(/<[^>]+>/g, '');
              text.disabled = false; html.disabled = true;
            }
          }
          apply();
          btn.addEventListener('click', function () { advanced = !advanced; apply(); });
          window.addEventListener('load', function () {
            // 编辑器把 .cb-editor 插在 #thread-editor 之前（兄弟节点，不是子节点），
            // 所以不能写成 '#thread-editor .cb-editor'，否则永远匹配不到而误退回简洁模式。
            var mounted = document.querySelector('.cb-editor')
              || (document.getElementById('thread-editor') || {}).previousElementSibling;
            if (advanced && !mounted) {
              advanced = false;
              apply();
            }
          });
        })();
      </script>

      <div class="cb-form-actions flex gap-8 items-center">
        <button class="cb-btn primary lg" type="submit"><?= $isEdit ? L('保存修改') : L('发布主题') ?></button>
        <button class="cb-btn" id="btn-save-draft" type="button"><?= L('保存草稿') ?></button>
        <span class="text-xs text-muted" id="draft-tip"></span>
      </div>
    </form>
  </div>
</div>
<script>
/* 版权许可证：选择「自定义」时显示自定义输入框；预设切换时更新提示 */
(function () {
  var sel = document.getElementById('f-license');
  var custom = document.getElementById('f-license-custom');
  var tip = document.getElementById('license-tip');
  if (!sel || !custom) return;
  var tips = <?= json_encode(array_map(static fn($o) => L($o[1] !== '' ? $o[1] : $o[0]), \license_options()), JSON_UNESCAPED_UNICODE) ?>;
  function apply() {
    var v = sel.value;
    custom.classList.toggle('hide', v !== 'custom');
    if (tip && tips[v] !== undefined) tip.textContent = tips[v];
  }
  sel.addEventListener('change', apply);
  apply();
})();
</script>
<script>
/* 版权许可证：与板块、标签一致的白底浮层，替代原生 select 下拉 */
(function () {
  var box = document.querySelector('[data-license-picker]');
  if (!box) return;
  var sel = document.getElementById('f-license');
  var trigger = document.getElementById('cb-license-trigger');
  var label = document.getElementById('cb-license-label');
  var menu = document.getElementById('cb-license-menu');
  if (!sel || !trigger || !label || !menu) return;

  Array.prototype.forEach.call(sel.options, function (o) {
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'cb-forum-picker__item';
    b.setAttribute('role', 'option');
    b.setAttribute('data-license-value', o.value);
    b.textContent = o.textContent.trim();
    menu.appendChild(b);
  });
  // 菜单挂到 body 并固定定位，避免被「更多发布设置」面板的滚动区裁切
  document.body.appendChild(menu);
  function positionMenu() {
    var r = trigger.getBoundingClientRect();
    var inset = window.innerWidth <= 480 ? 10 : 16;
    menu.style.left = (r.left + inset) + 'px';
    menu.style.width = Math.max(120, r.width - inset * 2) + 'px';
    menu.style.top = (r.bottom + 5) + 'px';
    var h = menu.offsetHeight;
    if (r.bottom + 5 + h > window.innerHeight && r.top - h - 5 > 0) {
      menu.style.top = Math.max(8, r.top - h - 5) + 'px';
    }
  }
  function sync() {
    var o = sel.options[sel.selectedIndex];
    label.textContent = o ? o.textContent.trim() : '';
    label.classList.toggle('is-placeholder', sel.value === '');
    Array.prototype.forEach.call(menu.querySelectorAll('[data-license-value]'), function (b) {
      var on = b.getAttribute('data-license-value') === String(sel.value);
      b.classList.toggle('on', on);
      b.setAttribute('aria-selected', on ? 'true' : 'false');
    });
  }
  function setOpen(on) {
    menu.classList.toggle('hide', !on);
    if (on) positionMenu();
    trigger.setAttribute('aria-expanded', on ? 'true' : 'false');
    box.classList.toggle('is-open', on);
  }
  trigger.addEventListener('click', function () { setOpen(menu.classList.contains('hide')); });
  menu.addEventListener('click', function (e) {
    var item = e.target.closest('[data-license-value]');
    if (!item) return;
    sel.value = item.getAttribute('data-license-value');
    sel.dispatchEvent(new Event('change', { bubbles: true }));
    sync(); setOpen(false);
  });
  document.addEventListener('click', function (e) {
    if (!box.contains(e.target) && !menu.contains(e.target)) setOpen(false);
  });
  window.addEventListener('resize', function () { if (!menu.classList.contains('hide')) positionMenu(); });
  var sheet = document.getElementById('cb-compose-sheet');
  if (sheet) sheet.addEventListener('scroll', function () {
    if (!menu.classList.contains('hide')) positionMenu();
  }, { passive: true });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !menu.classList.contains('hide')) setOpen(false);
  });
  sel.addEventListener('change', sync);
  sync();
})();
</script>
<script>
/* 标签选择器：建议 + 回车创建 + 标签 chip 显示 */
(function () {
  var box = document.querySelector('[data-tag-picker]');
  if (!box) return;
  var hidden = document.getElementById('f-tags');
  var input = document.getElementById('f-tag-input');
  var chips = box.querySelector('[data-tag-chips]');
  var menu = box.querySelector('[data-tag-menu]');
  if (!hidden || !input || !chips || !menu) return;
  var sheet = document.getElementById('cb-compose-sheet');
  // 发布设置面板带滚动区，浮层挂到 body 上并固定定位，避免被面板裁切
  if (sheet) {
    document.body.appendChild(menu);
    menu.classList.add('cb-picker-menu--fixed');
  }
  var options = [];
  var selected = [];
  try { options = JSON.parse(box.getAttribute('data-options') || '[]') || []; } catch (e) { options = []; }
  try { selected = JSON.parse(box.getAttribute('data-selected') || '[]') || []; } catch (e) { selected = []; }
  var max = parseInt(box.getAttribute('data-max') || '5', 10) || 5;
  var allow = box.getAttribute('data-allow') === '1';
  // 管理员专属标签（普通用户不可选择、不可自建同名标签）
  var adminOnly = {};
  try {
    (JSON.parse(box.getAttribute('data-admin-only') || '[]') || []).forEach(function (n) {
      n = String(n || '').trim();
      if (n) adminOnly[n.toLowerCase()] = n;
    });
  } catch (e) { adminOnly = {}; }
  function isAdminOnly(name) {
    return !!adminOnly[String(name || '').trim().replace(/^#+/, '').trim().toLowerCase()];
  }
  function flashTip(text) {
    menu.innerHTML = '';
    var tip = document.createElement('div');
    tip.className = 'cb-tag-empty';
    tip.textContent = text;
    menu.appendChild(tip);
    menu.classList.remove('hide');
  }

  function find(name) {
    name = String(name || '').trim();
    for (var i = 0; i < options.length; i++) {
      if (String(options[i].name).toLowerCase() === name.toLowerCase()) return options[i];
    }
    return null;
  }
  function colorOf(name) {
    var o = find(name);
    return o && o.color ? o.color : '#4D698E';
  }
  function positionMenu() {
    if (!sheet) return;
    var r = box.getBoundingClientRect();
    var inset = window.innerWidth <= 480 ? 10 : 16;
    menu.style.left = (r.left + inset) + 'px';
    menu.style.width = Math.max(120, r.width - inset * 2) + 'px';
    menu.style.top = (r.bottom + 5) + 'px';
    var h = menu.offsetHeight;
    if (r.bottom + 5 + h > window.innerHeight && r.top - h - 5 > 0) {
      menu.style.top = Math.max(8, r.top - h - 5) + 'px';
    }
  }
  function sync() {
    hidden.value = selected.join(',');
    hidden.dispatchEvent(new Event('input', { bubbles: true }));
  }
  function drawChips() {
    chips.innerHTML = '';
    selected.forEach(function (name) {
      var chip = document.createElement('span');
      chip.className = 'cb-tag-chip';
      chip.style.setProperty('--tag-color', colorOf(name));
      var label = document.createElement('span');
      label.textContent = name;
      var x = document.createElement('button');
      x.type = 'button';
      x.setAttribute('aria-label', '移除标签 ' + name);
      x.textContent = '×';
      x.addEventListener('click', function () {
        selected = selected.filter(function (v) { return v !== name; });
        sync(); drawChips(); drawMenu();
      });
      chip.appendChild(label);
      chip.appendChild(x);
      chips.appendChild(chip);
    });
    sync();
  }
  function drawMenu() {
    var q = (input.value || '').trim().toLowerCase();
    var list = options.filter(function (o) {
      return selected.indexOf(o.name) < 0 && (!q || String(o.name).toLowerCase().indexOf(q) >= 0);
    }).slice(0, 8);
    menu.innerHTML = '';
    list.forEach(function (o) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'cb-tag-suggest';
      var dot = document.createElement('span');
      dot.className = 'cb-tag-suggest__dot';
      dot.style.background = o.color || '#4D698E';
      var txt = document.createElement('span');
      txt.textContent = o.name;
      b.appendChild(dot); b.appendChild(txt);
      b.addEventListener('mousedown', function (e) { e.preventDefault(); add(o.name); });
      menu.appendChild(b);
    });
    if (q && allow && !find(q) && !isAdminOnly(q)) {
      var create = document.createElement('button');
      create.type = 'button';
      create.className = 'cb-tag-suggest cb-tag-suggest--create';
      create.textContent = '回车创建「' + input.value.trim() + '」';
      create.addEventListener('mousedown', function (e) { e.preventDefault(); add(input.value); });
      menu.appendChild(create);
    }
    if (!menu.children.length) {
      var tip = document.createElement('div');
      tip.className = 'cb-tag-empty';
      tip.textContent = isAdminOnly(q)
        ? '「' + input.value.trim().replace(/^#+/, '') + '」为管理员专属标签，不可使用或创建'
        : (q ? (allow ? '按回车创建这个标签' : '没有匹配的现有标签') : '输入标签名开始搜索');
      menu.appendChild(tip);
    }
    menu.classList.remove('hide');
    positionMenu();
  }
  function add(name) {
    name = String(name || '').trim().replace(/^#+/, '').trim();
    if (!name) return;
    if (isAdminOnly(name)) {
      flashTip('「' + name + '」为管理员专属标签，不可使用或创建');
      input.value = '';
      return;
    }
    if (selected.length >= max) { input.value = ''; menu.classList.add('hide'); return; }
    var found = find(name);
    if (!found && !allow) {
      menu.innerHTML = '<div class="cb-tag-empty">只能使用已有标签</div>';
      menu.classList.remove('hide');
      return;
    }
    if (!found) {
      found = { name: name, color: '#4D698E' };
      options.push(found);
    }
    if (selected.indexOf(found.name) < 0) selected.push(found.name);
    input.value = '';
    drawChips();
    menu.classList.add('hide');
  }
  function commit() {
    var raw = (input.value || '').trim();
    if (!raw) return;
    var parts = raw.split(/[,，]/).map(function (x) { return x.trim(); }).filter(Boolean);
    if (parts.length > 1) {
      parts.forEach(add);
    } else {
      add(raw);
    }
    input.value = '';
  }
  input.addEventListener('focus', drawMenu);
  input.addEventListener('input', function () {
    if (input.value.indexOf(',') >= 0 || input.value.indexOf('，') >= 0) {
      // 允许直接粘贴逗号分隔的标签
      var raw = input.value;
      input.value = '';
      raw.split(/[,，]/).forEach(function (x) { add(x); });
      return;
    }
    drawMenu();
  });
  input.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); commit(); }
    else if (e.key === ',' || e.key === '，') { e.preventDefault(); commit(); }
    else if (e.key === 'Backspace' && !input.value && selected.length) {
      selected.pop(); drawChips(); drawMenu();
    } else if (e.key === 'Escape') {
      menu.classList.add('hide');
    }
  });
  input.addEventListener('blur', function () { setTimeout(function () { menu.classList.add('hide'); }, 160); });
  // 标签内嵌输入框后，点击输入区空白处也能继续输入
  box.addEventListener('click', function (e) { if (e.target === box) input.focus(); });
  if (sheet) sheet.addEventListener('scroll', function () {
    if (!menu.classList.contains('hide')) positionMenu();
  }, { passive: true });
  window.addEventListener('resize', function () { if (!menu.classList.contains('hide')) positionMenu(); });
  drawChips();
  drawMenu();
  menu.classList.add('hide');
})();
</script>
<script>
/* 编辑器全屏：隐藏发帖元信息，只保留编辑器 */
(function () {
  var card = document.querySelector('.cb-card--editor');
  var btn = document.getElementById('btn-editor-fullscreen');
  if (!card || !btn) return;
  var exit = document.createElement('button');
  exit.type = 'button';
  exit.className = 'cb-editor-fs-exit';
  exit.title = '<?= L('退出全屏') ?>';
  exit.setAttribute('aria-label', '<?= L('退出全屏') ?>');
  exit.innerHTML = '<?= cb_icon('collapse') ?>';
  card.appendChild(exit);
  function setFull(on) {
    card.classList.toggle('is-fullscreen', on);
    document.body.classList.toggle('cb-editor-fullscreen', on);
    window.dispatchEvent(new Event('resize'));
    btn.title = on ? '<?= L('退出全屏') ?>' : '<?= L('全屏编辑') ?>';
    btn.setAttribute('aria-label', btn.title);
    btn.innerHTML = on ? '<?= cb_icon('collapse') ?>' : '<?= cb_icon('expand') ?>';
    exit.classList.toggle('show', on);
  }
  btn.addEventListener('click', function () { setFull(!card.classList.contains('is-fullscreen')); });
  exit.addEventListener('click', function () { setFull(false); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && card.classList.contains('is-fullscreen')) { setFull(false); }
  });
})();
</script>
<script>
/* 付费面板：点击标题才展开；已有付费内容时默认展开 */
(function () {
  var box = document.getElementById('cb-paid-box');
  var toggle = document.getElementById('cb-paid-toggle');
  if (!box || !toggle) return;
  function setOpen(on) {
    box.classList.toggle('is-open', on);
    toggle.setAttribute('aria-expanded', on ? 'true' : 'false');
  }
  toggle.addEventListener('click', function () { setOpen(!box.classList.contains('is-open')); });
  var price = document.getElementById('f-paid-price');
  var content = document.getElementById('f-paid-content');
  if ((price && parseFloat(price.value) > 0) || (content && content.value.trim() !== '')) setOpen(true);
})();
</script>
<script>
/* 标题颜色：输入框右侧圆形色块，点击直接选色；标题输入框实时预览当前颜色；× 清除 */
(function () {
  var pick = document.getElementById('f-title-color-pick');
  var hidden = document.getElementById('f-title-color');
  var dot = document.getElementById('cb-title-color-dot');
  var clear = document.getElementById('f-title-color-clear');
  var title = document.getElementById('f-title');
  if (!pick || !hidden) return;
  var initial = pick.value || '#52c41a';
  function apply(color) {
    hidden.value = color;
    if (dot) dot.style.background = color;
    if (title) title.style.color = color;
    if (clear) clear.classList.toggle('show', !!color);
  }
  // 原生取色器选了与当前相同的颜色时 input 不一定触发，点击色块即采用当前色
  pick.addEventListener('click', function () { apply(pick.value || initial); });
  pick.addEventListener('input', function () { apply(pick.value || initial); });
  pick.addEventListener('change', function () { apply(pick.value || initial); });
  if (clear) clear.addEventListener('click', function () {
    hidden.value = '';
    if (title) title.style.color = '';
    if (dot) dot.style.background = initial;
    clear.classList.remove('show');
  });
  // 编辑已有颜色的帖子时，输入框内立即显示该颜色
  if (hidden.value) apply(hidden.value);
})();
</script>
<script>
/* 草稿恢复提示：显示 5 秒后自动淡出，避免一直占着写作区顶部 */
(function () {
  var tip = document.getElementById('cb-draft-restored');
  if (!tip) return;
  setTimeout(function () {
    tip.classList.add('is-hiding');
    setTimeout(function () { if (tip.parentNode) tip.parentNode.removeChild(tip); }, 320);
  }, 5000);
})();
</script>
<script>
/* 发布按钮两阶段：首次点击从顶部滑下发布设置面板，面板内纸飞机图标提交 */
(function () {
  var btn = document.getElementById('btn-compose-publish');
  var sheet = document.getElementById('cb-compose-sheet');
  var mask = document.getElementById('cb-compose-mask');
  var sheetPublish = document.getElementById('cb-compose-sheet-publish');
  var form = document.getElementById('thread-form');
  if (!btn || !sheet || !form) return;
  var ready = false;    // 已展开过设置，右上「发布」进入可提交态
  var visible = false;  // 面板当前是否显示
  function setVisible(on) {
    visible = on;
    sheet.classList.toggle('is-open', on);
    sheet.setAttribute('aria-hidden', on ? 'false' : 'true');
    if (mask) mask.classList.toggle('is-open', on);
    document.body.classList.toggle('cb-composing-sheet', on);
    // 面板滑入/滑出后，挂到 body 的板块 / 标签 / 许可证浮层需要重新定位
    window.dispatchEvent(new Event('resize'));
  }
  function setReady(on) { ready = on; btn.classList.toggle('is-ready', on); }
  function submitForm() { if (form.requestSubmit) form.requestSubmit(); else form.submit(); }
  btn.addEventListener('click', function () {
    // 面板收起后再次点击可重新展开设置；面板展开时该按钮被面板覆盖
    if (!visible) { setVisible(true); setReady(true); return; }
    submitForm();
  });
  // 面板头部的纸飞机图标：确认设置并直接提交
  if (sheetPublish) sheetPublish.addEventListener('click', function () {
    setReady(true); setVisible(false); submitForm();
  });
  // 点击面板以下（其它区域）自动收起
  if (mask) mask.addEventListener('click', function () { setVisible(false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && visible) setVisible(false); });
  // Ctrl+Enter / 底部按钮提交时，若设置面板未展开，先滑下让用户确认
  form.addEventListener('submit', function (e) {
    if (!ready) {
      e.preventDefault();
      setVisible(true); setReady(true);
    }
  });
})();
</script>

<script>
/* 板块选择：与标签建议菜单一致的白色浮层，替代原生 select 下拉 */
(function () {
  var box = document.querySelector('[data-forum-picker]');
  if (!box) return;
  var sel = document.getElementById('f-forum');
  var trigger = document.getElementById('cb-forum-trigger');
  var label = document.getElementById('cb-forum-label');
  var menu = document.getElementById('cb-forum-menu');
  if (!sel || !trigger || !label || !menu) return;
  var sheet = document.getElementById('cb-compose-sheet');
  // 发布设置面板带滚动区，浮层挂到 body 上并固定定位，避免被面板裁切
  if (sheet) {
    document.body.appendChild(menu);
    menu.classList.add('cb-picker-menu--fixed');
  }
  // 原生 required 会抢先弹出浏览器气泡，这里交由浮层自行校验
  sel.required = false;
  var placeholder = '';
  var first = sel.querySelector('option[value=""]');
  if (first) placeholder = first.textContent.trim();

  function positionMenu() {
    var r = trigger.getBoundingClientRect();
    var inset = window.innerWidth <= 480 ? 10 : 16;
    menu.style.left = (r.left + inset) + 'px';
    menu.style.width = Math.max(120, r.width - inset * 2) + 'px';
    menu.style.top = (r.bottom + 5) + 'px';
    var h = menu.offsetHeight;
    if (r.bottom + 5 + h > window.innerHeight && r.top - h - 5 > 0) {
      menu.style.top = Math.max(8, r.top - h - 5) + 'px';
    }
  }

  function addItem(text, value, disabled) {
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'cb-forum-picker__item';
    b.setAttribute('role', 'option');
    b.setAttribute('data-forum-value', value);
    b.textContent = text;
    if (disabled) { b.disabled = true; b.classList.add('is-disabled'); }
    if (value !== '' && String(sel.value) === value) {
      b.classList.add('on'); b.setAttribute('aria-selected', 'true');
    }
    menu.appendChild(b);
  }
  Array.prototype.forEach.call(sel.children, function (node) {
    if (node.tagName === 'OPTGROUP') {
      var g = document.createElement('div');
      g.className = 'cb-forum-picker__group';
      g.textContent = node.getAttribute('label') || '';
      menu.appendChild(g);
      Array.prototype.forEach.call(node.children, function (o) {
        if (o.tagName === 'OPTION') addItem(o.textContent.trim(), o.value, o.disabled);
      });
    } else if (node.tagName === 'OPTION' && node.value !== '') {
      addItem(node.textContent.trim(), node.value, node.disabled);
    }
  });

  function sync() {
    var o = sel.options[sel.selectedIndex];
    var text = (o && sel.value) ? o.textContent.trim() : '';
    label.textContent = text || placeholder;
    label.classList.toggle('is-placeholder', !text);
    Array.prototype.forEach.call(menu.querySelectorAll('[data-forum-value]'), function (b) {
      var on = b.getAttribute('data-forum-value') !== '' && b.getAttribute('data-forum-value') === String(sel.value);
      b.classList.toggle('on', on);
      b.setAttribute('aria-selected', on ? 'true' : 'false');
    });
  }
  function setOpen(on) {
    menu.classList.toggle('hide', !on);
    if (on) positionMenu();
    trigger.setAttribute('aria-expanded', on ? 'true' : 'false');
    box.classList.toggle('is-open', on);
  }
  trigger.addEventListener('click', function () { setOpen(menu.classList.contains('hide')); });
  menu.addEventListener('click', function (e) {
    var item = e.target.closest('[data-forum-value]');
    if (!item || item.disabled) return;
    sel.value = item.getAttribute('data-forum-value');
    sel.dispatchEvent(new Event('change', { bubbles: true }));
    sync(); setOpen(false);
  });
  document.addEventListener('click', function (e) { if (!box.contains(e.target)) setOpen(false); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !menu.classList.contains('hide')) setOpen(false);
  });
  sel.addEventListener('change', sync);
  if (sheet) sheet.addEventListener('scroll', function () {
    if (!menu.classList.contains('hide')) positionMenu();
  }, { passive: true });
  window.addEventListener('resize', function () { if (!menu.classList.contains('hide')) positionMenu(); });
  // 发布时若未选板块，展开面板提示（原生 required 校验前给出可定位的浮层）
  document.getElementById('thread-form').addEventListener('submit', function (e) {
    if (!sel.value) { e.preventDefault(); setOpen(true); trigger.focus(); }
  }, true);
  sync();
})();
</script>
<script>
/* 帖子标记：随所选版块动态加载（只有开启标记的问答类版块才显示） */
(function () {
  var forumSel = document.getElementById('f-forum');
  var markWrap = document.getElementById('f-mark-wrap');
  var markSel = document.getElementById('f-mark');
  if (!forumSel || !markWrap || !markSel) return;
  var currentMark = '<?= (int)$curMarkId ?>';
  var seq = 0;
  function apply(res) {
    var enabled = !!(res && res.enabled);
    var marks = (res && res.data && res.data.marks) || [];
    markWrap.style.display = (enabled && marks.length) ? '' : 'none';
    // 保留当前已选标记（若仍可用），否则回退"无标记"
    var keep = '';
    marks.forEach(function (m) { if (String(m.id) === currentMark) { keep = currentMark; } });
    var html = '<option value="0"><?= L('无标记') ?></option>';
    marks.forEach(function (m) {
      var icon = m.icon ? ' ' + m.icon.replace(/</g, '&lt;') : '';
      html += '<option value="' + m.id + '"' + (String(m.id) === keep ? ' selected' : '') + '>'
        + m.name.replace(/</g, '&lt;') + icon + '</option>';
    });
    markSel.innerHTML = html;
    markSel.value = keep || '0';
    currentMark = markSel.value;
  }
  function load(forumId) {
    if (!forumId || !window.CB_API_BASE) { apply({ enabled: false }); return; }
    var my = ++seq;
    var url = window.CB_API_BASE + 'api/forum-marks' + (window.CB_API_BASE.indexOf('?') >= 0 ? '&' : '?') + 'forum_id=' + encodeURIComponent(forumId);
    fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.json(); })
      .then(function (res) { if (my === seq) { apply(res); } })
      .catch(function () { if (my === seq) { apply({ enabled: false }); } });
  }
  forumSel.addEventListener('change', function () { load(forumSel.value); });
  // 首屏：按当前选中版块校准一次（服务端已渲染初值，这里兜底切换场景）
  if (forumSel.value) { load(forumSel.value); }
})();
</script>
