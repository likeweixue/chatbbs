<div class="cb-card">
  <div class="cb-card__header"><?= L('我的博客') ?> <a class="cb-btn sm cb-btn-newthread" href="<?= h(url('blog/create')) ?>" style="margin-left:auto"><?= L('写文章') ?></a></div>
  <div class="cb-card__body">
    <?php if (empty($posts)): ?><div class="cb-empty" style="padding:24px"><?= L('还没有文章') ?></div><?php else: ?>
      <?php foreach ($posts as $p): ?>
        <div class="cb-list-item cb-blog-item">
          <div class="t">
            <a href="<?= h(url('blog/' . $p['id'])) ?>"><?= h((string)$p['title']) ?></a>
            <div class="text-xs text-muted"><?= h(time_ago((string)$p['created_at'])) ?> · <?= (int)$p['views'] ?> <?= L('浏览') ?></div>
          </div>
          <span class="flex items-center gap-8 cb-blog-item__actions">
            <a class="cb-btn sm" href="<?= h(url('blog/' . (int)$p['id'] . '/edit')) ?>"><?= L('编辑') ?></a>
            <form method="post" action="<?= h(url('blog/' . (int)$p['id'] . '/delete')) ?>" style="margin:0;display:inline-flex">
              <?= csrf_field() ?>
              <button class="cb-btn sm danger" type="submit" data-confirm="<?= L('确定删除这篇文章？删除后无法恢复。') ?>"><?= L('删除') ?></button>
            </form>
          </span>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>
