<div class="cb-card">
  <div class="cb-card__header">
    <?= L('我的通知') ?>
    <div class="flex gap-8">
      <a class="cb-btn sm <?= $filter === 'all' ? 'primary' : '' ?>" href="<?= h(url('notifications')) ?>"><?= L('全部') ?></a>
      <a class="cb-btn sm <?= $filter === 'unread' ? 'primary' : '' ?>" href="<?= h(url('notifications?filter=unread')) ?>"><?= L('未读') ?></a>
      <form method="post" action="<?= h(url('notifications/read-all')) ?>" style="margin:0">
        <?= csrf_field() ?>
        <button class="cb-btn sm" type="submit"><?= L('一键已读') ?></button>
      </form>
    </div>
  </div>
  <div class="cb-card__body" data-live-notifications data-filter="<?= h($filter ?? 'all') ?>" data-sig="<?= h($sig ?? '') ?>">
    <?= \App\Core\View::partial('partials/notification_list_items', ['items' => $items ?? []]) ?>
  </div>
</div>
<?= $pager ?? '' ?>
