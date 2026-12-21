<?php
$canManage = !empty($current_user) && ((int)$current_user['id'] === (int)$post['user_id'] || is_admin());
?>
<div class="cb-card">
  <div class="cb-card__header">
    <span><?= h((string)$post['title']) ?></span>
    <?php if ($canManage): ?>
      <span class="flex items-center gap-8" style="font-weight:400">
        <a class="cb-btn sm" href="<?= h(url('blog/' . (int)$post['id'] . '/edit')) ?>"><?= L('编辑') ?></a>
        <form method="post" action="<?= h(url('blog/' . (int)$post['id'] . '/delete')) ?>" style="margin:0;display:inline-flex">
          <?= csrf_field() ?>
          <button class="cb-btn sm danger" type="submit" data-confirm="<?= L('确定删除这篇文章？删除后无法恢复。') ?>"><?= L('删除') ?></button>
        </form>
      </span>
    <?php endif; ?>
  </div>
  <div class="cb-card__body">
    <div class="text-xs text-muted" style="margin-bottom:12px">
      <?= h((string)$post['username']) ?> · <?= h(format_date((string)$post['created_at'])) ?>
      <?php if (!empty($post['updated_at']) && (string)$post['updated_at'] !== (string)$post['created_at']): ?>
        · <?= L('更新于') ?> <?= h(format_date((string)$post['updated_at'])) ?>
      <?php endif; ?>
      <?php if (!empty($category)): ?> · <?= h((string)$category['name']) ?><?php endif; ?>
      · <?= (int)$post['views'] ?> <?= L('浏览') ?>
    </div>
    <div class="cb-content-html cb-blog-content"><?= emoji_in_content((string)$post['content']) ?></div>
    <?php if (trim((string)$post['tags']) !== ''): ?>
      <div style="margin-top:16px"><?php foreach (array_filter(array_map('trim', explode(',', (string)$post['tags']))) as $tag): ?><span class="cb-tag"><?= h($tag) ?></span><?php endforeach; ?></div>
    <?php endif; ?>
  </div>
</div>
