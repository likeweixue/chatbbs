<?php
/**
 * 回收站
 *
 * 只展示"自己删的"内容（管理员处理的内容由管理员在后台恢复）。
 * 每一项都提供「恢复」，恢复即回到正常显示状态。
 */
$uid = (int)($current_user['id'] ?? 0);
$threads = $threads ?? [];
$posts = $posts ?? [];
?>
<div class="cb-card">
  <div class="cb-card__header"><?= L('回收站') ?></div>
  <div class="cb-card__body">
    <div class="cb-alert info" style="margin-bottom:12px">
      <?= L('这里存放你自己删除的主题和回复，可以随时恢复。被管理员处理的内容不在此处，需要联系管理员恢复。') ?>
    </div>

    <div class="cb-tabs" style="margin-bottom:8px">
      <span class="cb-tab active" style="cursor:pointer" data-trash-tab="thread"><?= L('主题') ?> (<?= count($threads) ?>)</span>
      <span class="cb-tab" style="cursor:pointer" data-trash-tab="post"><?= L('回复') ?> (<?= count($posts) ?>)</span>
    </div>

    <div data-trash-pane="thread">
      <?php if (!$threads): ?>
        <div class="cb-empty" style="padding:24px"><?= L('回收站是空的') ?></div>
      <?php else: ?>
        <?php foreach ($threads as $t): ?>
          <div class="cb-list-item">
            <div class="t">
              <a href="<?= h(url('thread/' . $t['id'])) ?>"><?= h($t['title']) ?></a>
              <div class="text-xs text-muted">
                <?= h($t['forum_name'] ?? '') ?> · <?= h($t['username'] ?? '') ?>
                · <?= L('删除于') ?> <?= h(time_ago((string)($t['deleted_at'] ?: $t['created_at']))) ?>
              </div>
            </div>
            <form method="post" action="<?= h(url('trash/restore/' . $t['id'])) ?>" style="margin:0;display:inline">
              <?= csrf_field() ?>
              <button class="cb-btn sm" type="submit"><?= L('恢复') ?></button>
            </form>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <div data-trash-pane="post" class="hide">
      <?php if (!$posts): ?>
        <div class="cb-empty" style="padding:24px"><?= L('没有已删除的回复') ?></div>
      <?php else: ?>
        <?php foreach ($posts as $rp): ?>
          <div class="cb-list-item">
            <div class="t">
              <a href="<?= h(url('thread/' . (int)$rp['thread_id'] . '#post-' . (int)$rp['id'])) ?>">
                <?= h(str_cut(strip_tags((string)$rp['content_text']), 50)) ?>
              </a>
              <div class="text-xs text-muted">
                <?= L('所属主题') ?>：<?= h(str_cut((string)($rp['thread_title'] ?? ''), 30)) ?>
                · <?= L('删除于') ?> <?= h(time_ago((string)($rp['deleted_at'] ?: $rp['created_at']))) ?>
              </div>
            </div>
            <form method="post" action="<?= h(url('trash/post/restore/' . $rp['id'])) ?>" style="margin:0;display:inline">
              <?= csrf_field() ?>
              <button class="cb-btn sm" type="submit"><?= L('恢复') ?></button>
            </form>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<script>
  (function () {
    var tabs = document.querySelectorAll('[data-trash-tab]');
    if (!tabs.length) { return; }
    function show(name) {
      document.querySelectorAll('[data-trash-tab]').forEach(function (el) {
        el.classList.toggle("active", el.getAttribute("data-trash-tab") === name);
      });
      document.querySelectorAll('[data-trash-pane]').forEach(function (el) {
        el.classList.toggle('hide', el.getAttribute('data-trash-pane') !== name);
      });
    }
    document.addEventListener('click', function (e) {
      var tab = e.target.closest('[data-trash-tab]');
      if (!tab) { return; }
      e.preventDefault();
      show(tab.getAttribute('data-trash-tab'));
    });
  })();
</script>
