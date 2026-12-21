<?php
/** @var array $threads */
$threads = $threads ?? [];
// $boxed = false 时用于嵌入 .cb-card 内部（去掉自身边框和圆角）
$boxed = $boxed ?? true;
// $compact = true 时为简洁模式：不显示正文摘要，紧凑单行
$compact = $compact ?? ((int)config('list_compact', 0) === 1);
$cls = ($boxed ? '' : ' cb-thread-list--plain') . ($compact ? ' cb-thread-list--compact' : '');
$showIdentity = is_admin();
$anonAvatar = avatar_url(['avatar' => '']);
$highlight = trim((string)($highlight ?? ''));
$emptyText = (string)($empty_text ?? L('还没有内容，来发第一个帖子吧。'));
// 仅首页帖子流 / 板块页启用实时刷新（这两处 LiveController 能还原相同查询条件）
$liveList = !empty($live);
?>
<div class="cb-thread-list<?= $cls ?>"<?= $liveList ? ' data-live-list' : '' ?>>
  <?php if (!$threads): ?>
    <div class="cb-empty">
      <div class="icon"><?= cb_icon('inbox') ?></div>
      <p><?= h($emptyText) ?></p>
    </div>
  <?php elseif ($compact): ?>
    <?php foreach ($threads as $t): ?>
      <article class="cb-trow" data-thread-id="<?= (int)$t['id'] ?>">
        <?php $hideAuthor = !empty($t['is_anonymous']) && !$showIdentity; $hideLast = !empty($t['last_reply_hidden']) && !$showIdentity; ?>
        <?php if ($hideAuthor): ?>
          <span class="cb-trow__avatar"><img class="cb-avatar" src="<?= h($anonAvatar) ?>" alt=""></span>
        <?php else: ?>
          <a class="cb-trow__avatar" href="<?= h(url('user/' . $t['user_id'])) ?>">
            <img class="cb-avatar" src="<?= h(avatar_url(['avatar' => $t['avatar'] ?? ''])) ?>" alt="">
          </a>
        <?php endif; ?>
        <div class="cb-trow__main">
          <div class="cb-trow__title">
            <?php if ((int)($t['is_top'] ?? 0)): ?><span class="cb-badge-pill top"><?= L('置顶') ?></span><?php endif; ?>
            <?php if ((int)($t['is_announce'] ?? 0)): ?><span class="cb-badge-pill digest"><?= L('公告') ?></span><?php endif; ?>
            <?php if ((int)($t['is_essence'] ?? 0)): ?><span class="cb-badge-pill essence"><?= L('精华') ?></span><?php endif; ?>
            <?php if ((int)($t['is_closed'] ?? 0)): ?><span class="cb-badge-pill closed"><?= L('已关闭') ?></span><?php endif; ?>
            <a href="<?= h(url('thread/' . $t['id'])) ?>"
               <?php if (!empty($t['title_color'])): ?>style="color:<?= h($t['title_color']) ?>"<?php endif; ?>
               title="<?= h($t['title']) ?>"><?= highlight_keyword($t['title'], $highlight) ?></a>
          </div>
          <div class="cb-trow__meta">
            <?php if ($hideAuthor): ?><span>匿名用户</span><?php else: ?><a href="<?= h(url('user/' . $t['user_id'])) ?>"><?= h($t['nickname'] ?? $t['username'] ?? '') ?></a><?php endif; ?>
            <?php if (!empty($t['is_anonymous']) && $showIdentity): ?><span class="cb-badge-pill">匿名</span><?php endif; ?>
            <span><?= h(time_ago($t['created_at'])) ?></span>
            <?php if (!empty($t['last_reply_user'])): ?>
              <span class="arrow">←</span>
              <?php if ($hideLast): ?><span>匿名用户</span><?php else: ?><a href="<?= h(url('user/' . (int)$t['last_reply_user_id'])) ?>"><?= h($t['last_reply_user']) ?></a><?php endif; ?>
              <span><?= h(time_ago($t['last_reply_at'])) ?></span>
            <?php endif; ?>
          </div>
        </div>
        <a class="cb-trow__count" href="<?= h(url('thread/' . $t['id'])) ?>" title="回复 <?= (int)($t['replies'] ?? 0) ?>">
          <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2"
               stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
          </svg>
          <span data-count-replies><?= (int)($t['replies'] ?? 0) ?></span>
        </a>
      </article>
    <?php endforeach; ?>
  <?php else: ?>
    <?php foreach ($threads as $t): ?>
      <?php $hideAuthor = !empty($t['is_anonymous']) && !$showIdentity; $hideLast = !empty($t['last_reply_hidden']) && !$showIdentity; ?>
      <div class="cb-thread" data-thread-id="<?= (int)$t['id'] ?>">
        <div class="cb-thread__avatar">
          <?php if ($hideAuthor): ?>
            <span><img class="cb-avatar cb-avatar-md" src="<?= h($anonAvatar) ?>" alt=""></span>
          <?php else: ?>
            <a href="<?= h(url('user/' . $t['user_id'])) ?>">
              <img class="cb-avatar cb-avatar-md" src="<?= h(avatar_url(['avatar' => $t['avatar'] ?? ''])) ?>" alt="">
            </a>
          <?php endif; ?>
        </div>
        <div class="cb-thread__main">
          <h3 class="cb-thread__title">
            <?php if ((int)($t['is_top'] ?? 0)): ?><span class="cb-badge-pill top"><?= L('置顶') ?></span><?php endif; ?>
            <?php if ((int)($t['is_announce'] ?? 0)): ?><span class="cb-badge-pill digest"><?= L('公告') ?></span><?php endif; ?>
            <?php if ((int)($t['is_essence'] ?? 0)): ?><span class="cb-badge-pill essence"><?= L('精华') ?></span><?php endif; ?>
            <?php if ((int)($t['is_digest'] ?? 0)): ?><span class="cb-badge-pill digest"><?= L('推荐') ?></span><?php endif; ?>
            <?php if ((int)($t['is_closed'] ?? 0)): ?><span class="cb-badge-pill closed"><?= L('已关闭') ?></span><?php endif; ?>
            <?php if (!empty($t['mark_id'])):
              $mark = null;
              foreach (($marks ?? []) as $mk) { if ((int)$mk['id'] === (int)$t['mark_id']) { $mark = $mk; break; } }
              if (!$mark) {
                $mark = \App\Core\Database::fetch('SELECT * FROM ' . \App\Core\Database::table('thread_marks') . ' WHERE id = ?', [$t['mark_id']]);
              }
              if ($mark): ?>
                <span class="cb-badge-pill" style="background:<?= h($mark['color'] . '1a') ?>;color:<?= h($mark['color']) ?>">
                  <?= h($mark['name']) ?>
                </span>
              <?php endif; ?>
            <?php endif; ?>
            <a href="<?= h(url('thread/' . $t['id'])) ?>"
               <?php if (!empty($t['title_color'])): ?>style="color:<?= h($t['title_color']) ?>"<?php endif; ?>>
              <?= highlight_keyword($t['title'], $highlight) ?>
            </a>
          </h3>

          <?php if (!empty($t['tags'])): ?>
            <div class="cb-thread__tags" style="margin-bottom:4px">
              <?php foreach ($t['tags'] as $tag): ?>
                <a class="cb-tag" href="<?= h(url('tag/' . $tag['id'])) ?>"
                   style="background:<?= h($tag['color'] . '1a') ?>;color:<?= h($tag['color']) ?>"><?= h($tag['name']) ?></a>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <?php if (!empty($t['content_text'])): ?>
            <div class="cb-thread__excerpt"><?= emoji_in_content(highlight_keyword(str_cut($t['content_text'], 90), $highlight)) ?></div>
          <?php endif; ?>

          <div class="cb-thread__meta">
            <?php if ($hideAuthor): ?><span>匿名用户</span><?php else: ?><a href="<?= h(url('user/' . $t['user_id'])) ?>"><?= h($t['nickname'] ?? $t['username'] ?? '') ?></a><?php endif; ?>
            <?php if (!empty($t['is_anonymous']) && $showIdentity): ?><span class="cb-badge-pill">匿名</span><?php endif; ?>
            <?php if (!empty($t['forum_name'])): ?>
              <a href="<?= h(url('forum/' . $t['forum_id'])) ?>"><?= h($t['forum_name']) ?></a>
            <?php endif; ?>
            <span><?= h(time_ago($t['created_at'])) ?></span>
            <?php if (!empty($t['last_reply_user'])): ?>
              <span class="cb-thread__last">最后回复 <?= $hideLast ? '匿名用户' : h($t['last_reply_user']) ?> · <?= h(time_ago($t['last_reply_at'])) ?></span>
            <?php endif; ?>
          </div>
        </div>
        <div class="cb-thread__stat">
          <b data-count-replies><?= (int)($t['replies'] ?? 0) ?></b><span><?= L('回复') ?></span>
        </div>
        <div class="cb-thread__stat">
          <b data-count-views><?= (int)($t['views'] ?? 0) ?></b><span><?= L('浏览') ?></span>
        </div>
        <div class="cb-thread__more">
          <button type="button" class="cb-thread__more-btn" data-thread-more aria-label="<?= L('更多操作') ?>">⋯</button>
          <div class="cb-thread-menu">
            <?php if (!empty($current_user)): ?>
              <button type="button" data-like data-type="thread" data-id="<?= (int)$t['id'] ?>" data-guest="0"><?= cb_icon('thumbs-up') ?> <?= L('点赞') ?></button>
            <?php else: ?>
              <a href="<?= h(url('login')) ?>"><?= cb_icon('thumbs-up') ?> <?= L('登录后点赞') ?></a>
            <?php endif; ?>
            <?php if (is_admin()): ?>
              <div class="cb-thread-menu__color">
                <input type="color" value="<?= h(!empty($t['title_color']) ? (string)$t['title_color'] : '#4D698E') ?>" data-thread-color aria-label="<?= L('标题颜色') ?>">
                <button type="button" data-thread-quick="color" data-id="<?= (int)$t['id'] ?>"><?= L('标题颜色') ?></button>
              </div>
              <button type="button" data-thread-quick="hide" data-id="<?= (int)$t['id'] ?>"><?= cb_icon('eye-off') ?> <?= L('隐藏') ?></button>
              <button type="button" data-thread-quick="move" data-id="<?= (int)$t['id'] ?>"><?= cb_icon('folder') ?> <?= L('移动板块') ?></button>
              <button type="button" data-thread-quick="tags" data-id="<?= (int)$t['id'] ?>"><?= cb_icon('tag') ?> <?= L('编辑标签') ?></button>
              <a href="<?= h(admin_url('threads?kw=' . urlencode((string)$t['title']))) ?>" target="_blank" rel="noopener noreferrer"><?= cb_icon('tools') ?> <?= L('后台编辑') ?> ↗</a>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
