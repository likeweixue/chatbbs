<div class="cb-card">
  <div class="cb-card__header cb-card__header--tabs">
    <div class="cb-tabs">
      <a class="cb-tab cb-mobile-only" href="<?= h(url('chat')) ?>"><?= L('私信') ?></a>
      <a class="cb-tab <?= $filter === 'all' ? 'active' : '' ?>" href="<?= h(url('notifications')) ?>"><?= L('全部') ?></a>
      <a class="cb-tab <?= $filter === 'unread' ? 'active' : '' ?>" href="<?= h(url('notifications?filter=unread')) ?>"><?= L('未读') ?></a>
      <form method="post" action="<?= h(url('notifications/read-all')) ?>">
        <?= csrf_field() ?>
        <button class="cb-tab" type="submit"><?= L('一键已读') ?></button>
      </form>
    </div>
  </div>
  <div class="cb-card__body" data-live-notifications data-filter="<?= h($filter ?? 'all') ?>" data-sig="<?= h($sig ?? '') ?>">
    <?= \App\Core\View::partial('partials/notification_list_items', ['items' => $items ?? []]) ?>
  </div>
</div>
<?= $pager ?? '' ?>
