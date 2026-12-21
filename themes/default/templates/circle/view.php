<?php
/** @var array $circle */
$cid = (int)$circle['id'];
$isOpen = (int)($circle['is_open'] ?? 1) === 1;
$notice = trim((string)($circle['notice'] ?? ''));
$rules = trim((string)($circle['rules'] ?? ''));
$icon = circle_icon_url((string)($circle['icon'] ?? ''));
?>
<?php if ((int)$circle['status'] === 0): ?>
  <div class="cb-card" style="padding:12px 16px;margin-bottom:12px;color:var(--color-warning)">
    <?= L('该圈子正在等待管理员审核，审核通过后才会出现在圈子列表中。') ?>
  </div>
<?php endif; ?>
<div class="cb-card cb-circle-head">
  <div class="cb-card__body" style="display:flex;gap:16px;align-items:center;flex-wrap:wrap">
    <div class="cb-circle-icon-wrap">
      <div class="cb-circle-card__icon" style="background:<?= h((string)$circle['color']) ?>">
        <?php if ($icon !== ''): ?>
          <img src="<?= h($icon) ?>" alt="">
        <?php else: ?>
          <?= h(str_cut((string)$circle['name'], 1)) ?>
        <?php endif; ?>
      </div>
    </div>
    <div style="flex:1;min-width:200px">
      <h2 style="margin:0 0 4px;display:flex;align-items:center;gap:8px;flex-wrap:wrap">
        <?= h((string)$circle['name']) ?>
        <span class="cb-chip"><?= $isOpen ? L('开放加入') : L('申请审核') ?></span>
      </h2>
      <div class="text-sm text-muted">
        <?= (int)$circle['member_count'] ?> <?= L('成员') ?>
        <span class="text-muted"> · </span>
        <?= (int)($total ?? 0) ?> <?= L('帖子') ?>
      </div>
      <?php if (trim((string)$circle['description']) !== ''): ?>
        <div class="text-sm cb-circle-desc" style="margin:6px 0 0"><?= str_contains((string)$circle['description'], '<') ? $circle['description'] : h((string)$circle['description']) ?></div>
      <?php endif; ?>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <?php if (!empty($can_manage)): ?>
        <a class="cb-btn primary" href="<?= h(url('circle/' . $cid . '/manage')) ?>"><?= L('管理圈子') ?></a>
      <?php endif; ?>
      <?php if (!empty($current_user) && (int)($current_user['id'] ?? 0) !== (int)($circle['owner_id'] ?? 0)): ?>
        <button type="button" class="cb-btn" data-report data-report-type="circle"
                data-report-id="<?= $cid ?>" data-report-title="<?= h(str_cut((string)$circle['name'], 40)) ?>"><?= cb_icon('flag') ?> <?= L('举报') ?></button>
      <?php endif; ?>
      <?php if ($is_member): ?>
        <?php if ($can_post): ?>
          <a class="cb-btn cb-btn-newthread" href="<?= h(url('circle/' . $cid . '/post')) ?>"><?= L('发帖') ?></a>
        <?php endif; ?>
        <form method="post" action="<?= h(url('circle/' . $cid . '/leave')) ?>" style="margin:0">
          <?= csrf_field() ?>
          <button class="cb-btn" type="submit"><?= L('退出圈子') ?></button>
        </form>
      <?php else: ?>
        <?php if (!empty($has_pending_request)): ?>
          <button class="cb-btn" type="button" disabled><?= L('申请审核中') ?></button>
        <?php else: ?>
          <form method="post" action="<?= h(url('circle/' . $cid . '/join')) ?>" style="margin:0">
            <?= csrf_field() ?>
            <button class="cb-btn <?= $isOpen ? 'cb-btn-newthread' : '' ?>" type="submit"><?= $isOpen ? L('加入圈子') : L('申请加入') ?></button>
          </form>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
  <?php if ($notice !== ''): ?>
    <div class="cb-circle-notice">
      <b><?= L('公告') ?></b>
      <span><?= nl2br(h($notice)) ?></span>
    </div>
  <?php endif; ?>
</div>

<?php if (!empty($members)): ?>
  <div class="cb-circle-members">
    <span class="text-sm text-muted"><?= L('成员') ?></span>
    <div class="avatars">
      <?php foreach (array_slice($members, 0, 16) as $m):
        $mid = (int)$m['user_id'];
        $isOwner = $mid === (int)($circle['owner_id'] ?? 0) || (int)($m['role'] ?? 0) === 1;
      ?>
        <a href="<?= h(url('user/' . $mid)) ?>" title="<?= h((string)($m['nickname'] ?: $m['username'] ?: ('UID ' . $mid)) . ($isOwner ? ' · ' . L('圈主') : '')) ?>">
          <img class="cb-avatar" src="<?= h(avatar_url(['avatar' => $m['avatar'] ?? ''])) ?>" alt="">
        </a>
      <?php endforeach; ?>
    </div>
    <?php if (!empty($can_manage)): ?>
      <a class="text-sm" style="margin-left:auto" href="<?= h(url('circle/' . $cid . '/manage?tab=members')) ?>"><?= L('管理成员') ?> →</a>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if ($rules !== ''): ?>
  <details class="cb-card cb-circle-rules">
    <summary><?= L('入圈须知 / 圈规') ?></summary>
    <div class="cb-circle-rules__body"><?= nl2br(h($rules)) ?></div>
  </details>
<?php endif; ?>

<div class="cb-card">
  <div class="cb-card__header"><?= L('圈内帖子') ?></div>
  <?= \App\Core\View::partial('partials/thread_list', ['threads' => $threads, 'marks' => \App\Models\Thread::marks(), 'boxed' => false]) ?>
</div>
<?= $pager ?? '' ?>

<?php if (!empty($current_user)): ?>
  <!-- 举报弹框：与主题页共用 app.js 的统一处理，原因按后台配置动态加载 -->
  <div id="report-box" class="hide mt-16">
    <form method="post" action="<?= h(url('circle/' . $cid . '/report')) ?>" id="report-form">
      <?= csrf_field() ?>
      <div class="cb-form-item">
        <label><?= L('举报对象') ?></label>
        <div class="text-sm" id="report-target" style="padding:6px 0"><?= h((string)$circle['name']) ?></div>
      </div>
      <div class="cb-form-item">
        <label><?= L('举报原因') ?></label>
        <select class="cb-select" name="reason" id="report-reason" required>
          <?php foreach (\App\Models\Report::reasonsFor('circle') as $rs): ?>
            <option value="<?= h($rs) ?>"><?= h($rs) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="cb-form-item">
        <textarea class="cb-textarea" name="detail" placeholder="<?= L('补充说明（可选）') ?>"></textarea>
      </div>
      <div class="flex gap-8 items-center">
        <button class="cb-btn danger" type="submit"><?= L('提交举报') ?></button>
        <button class="cb-btn" type="button" id="report-cancel"><?= L('取消') ?></button>
      </div>
    </form>
  </div>
<?php endif; ?>
