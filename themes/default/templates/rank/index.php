<?php
/**
 * 用户排行榜
 * 变量：$cfg $tab $tabs $rows $total $my_rank $names $formula $current_user $current_uid
 */
$cfg = $cfg ?? ['enable' => true, 'limit' => 50];
$tab = $tab ?? 'overall';
$tabs = $tabs ?? [];
$rows = $rows ?? [];
$myRank = $my_rank ?? null;
$names = $names ?? ['level' => [], 'group' => []];
$unit = \App\Services\Leaderboard::tabUnit($tab);
$isMoney = $tab === 'money';
$fmt = static function ($v) use ($isMoney): string {
    $n = (float)$v;
    return $isMoney ? '¥' . number_format($n, 2) : number_format($n, 0);
};
$levelName = static function ($row) use ($names): string {
    $id = (int)($row['level_id'] ?? 0);
    return (string)($names['level'][$id] ?? ('LV' . $id));
};
$groupName = static function ($row) use ($names): string {
    $id = (int)($row['group_id'] ?? 0);
    return (string)($names['group'][$id] ?? '');
};
$podium = [
    2 => $rows[1] ?? null,
    1 => $rows[0] ?? null,
    3 => $rows[2] ?? null,
];
?>
<section class="cb-rank-hero">
  <div>
    <span class="cb-rank-hero__eyebrow">COMMUNITY RANKING</span>
    <h1><?= L('用户排行榜') ?></h1>
    <p><?= L('发帖、回帖、获赞、签到都会被看见。这里不只看谁话最多，也看看谁一直在。') ?></p>
  </div>
  <div class="cb-rank-hero__stat">
    <b><?= (int)$total ?></b><span><?= L('参与排行成员') ?></span>
  </div>
</section>

<?php if (empty($cfg['enable'])): ?>
  <div class="cb-rank-off"><?= L('排行榜暂时关闭，请稍后再来看看。') ?></div>
<?php endif; ?>

<nav class="cb-rank-tabs" aria-label="<?= L('榜单分类') ?>">
  <?php foreach ($tabs as $key => $label): ?>
    <a class="cb-rank-tab<?= $key === $tab ? ' on' : '' ?>" href="<?= h(url('rank?tab=' . rawurlencode($key))) ?>"><?= h(L($label)) ?></a>
  <?php endforeach; ?>
</nav>

<div class="cb-rank-layout">
  <div class="cb-rank-main">
    <?php if ($rows): ?>
      <div class="cb-rank-podium">
        <?php foreach ($podium as $place => $u): if (!$u) continue; ?>
          <a class="cb-rank-podium__item place-<?= (int)$place ?>" href="<?= h(url('user/' . (int)$u['id'])) ?>">
            <span class="cb-rank-podium__medal"><?= (int)$place ?></span>
            <div class="cb-rank-podium__avatar">
              <img class="cb-avatar" src="<?= h(avatar_url($u)) ?>" alt="">
            </div>
            <b class="cb-rank-podium__name"><?= h((string)$u['name']) ?></b>
            <span class="cb-rank-podium__meta"><?= h($levelName($u)) ?><?= $groupName($u) !== '' ? ' · ' . h($groupName($u)) : '' ?></span>
            <span class="cb-rank-podium__score"><?= h($fmt($u['score'])) ?> <em><?= h(L($unit)) ?></em></span>
          </a>
        <?php endforeach; ?>
      </div>

      <div class="cb-rank-list">
        <div class="cb-rank-list__head">
          <span><?= L('排名') ?></span><span><?= L('用户') ?></span><span><?= L(L($unit)) ?></span><span></span>
        </div>
        <?php foreach ($rows as $i => $u): if ((int)($u['rank'] ?? 0) <= 3) continue; ?>
          <div class="cb-rank-list__row<?= $current_uid > 0 && (int)$u['id'] === $current_uid ? ' is-me' : '' ?>">
            <span class="cb-rank-list__no"><?= (int)($u['rank'] ?? ($i + 1)) ?></span>
            <span class="cb-rank-list__user">
              <img class="cb-avatar" src="<?= h(avatar_url($u)) ?>" alt="">
              <span class="cb-rank-list__info">
                <b><?= h((string)$u['name']) ?></b>
                <small><?= h($levelName($u)) ?> · <?= L('主题') ?> <?= (int)$u['threads'] ?> / <?= L('回复') ?> <?= (int)$u['posts'] ?></small>
              </span>
            </span>
            <span class="cb-rank-list__score"><?= h($fmt($u['score'])) ?> <em><?= h(L($unit)) ?></em></span>
            <a class="cb-rank-list__link" href="<?= h(url('user/' . (int)$u['id'])) ?>"><?= L('主页') ?> →</a>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if (count($rows) < (int)$total): ?>
        <div class="cb-rank-more"><?= L('仅展示前') ?> <?= (int)count($rows) ?> <?= L('名，完整榜单可在后台调整展示条数') ?></div>
      <?php endif; ?>
    <?php else: ?>
      <div class="cb-rank-empty">
        <b><?= L('榜单还没有数据') ?></b>
        <p><?= L('成为第一个上榜的成员吧，发帖、回帖或签到都能积累活跃指数。') ?></p>
        <a class="cb-btn primary" href="<?= h(url('thread/create')) ?>"><?= L('去发帖') ?></a>
      </div>
    <?php endif; ?>
  </div>

  <aside class="cb-rank-aside">
    <?php if ($current_uid > 0): ?>
      <div class="cb-rank-card">
        <div class="cb-rank-card__head"><?= L('我的排名') ?></div>
        <?php if ($myRank): ?>
          <div class="cb-rank-mine">
            <b>#<?= (int)$myRank['rank'] ?></b>
            <span><?= h(L($unit)) ?> <?= h($fmt($myRank['score'])) ?></span>
          </div>
          <p><?= L('继续发帖、回帖和签到，排名会随之更新。') ?></p>
        <?php else: ?>
          <p><?= L('你暂时未进入排行，可能是账号未激活或被管理员排除。') ?></p>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <div class="cb-rank-card">
      <div class="cb-rank-card__head"><?= L('榜单规则') ?></div>
      <?php if ($tab === 'overall'): ?>
        <p><?= L('综合活跃指数：') ?></p>
        <code><?= h($formula) ?></code>
      <?php else: ?>
        <p><?= h(L('按' . \App\Services\Leaderboard::tabLabel($tab) . '数值从高到低排列，同分并列名次。')) ?></p>
      <?php endif; ?>
      <p class="cb-rank-card__tip"><?= h(L($rule_tip ?? \App\Services\Leaderboard::ruleTip())) ?></p>
    </div>
  </aside>
</div>
