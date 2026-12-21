<?php
/**
 * 单个楼层渲染（详情页首屏与实时插入新回复共用，保证样式与交互完全一致）
 * 依赖变量：$p, $thread, $forumAnon, $threadAnon, $showIdentity, $anonAvatar,
 *           $subpostsForItem, $replyPreview, $likedPosts, $current_user, $canManage
 */
$pu = [
    'avatar' => $p['avatar'] ?? '',
    'nickname' => $p['nickname'] ?? $p['username'] ?? '',
];
$postAnon = $forumAnon || !empty($p['anonymous']);
$postShowIdentity = !$postAnon || $showIdentity;
$isFirst = (int)($p['is_first'] ?? 0) === 1;
$postId = (int)$p['id'];
$uid = (int)($current_user['id'] ?? 0);
// 自己的内容不显示举报；未登录不显示
$canReport = $uid > 0 && $uid !== (int)$p['user_id'];
?>
<div class="cb-post" id="post-<?= $postId ?>" data-post-id="<?= $postId ?>">
  <div class="cb-post__main">
    <?php if (!$isFirst): ?>
      <div class="cb-post__head">
        <img class="cb-avatar cb-avatar-sm cb-post__avatar" src="<?= h($postShowIdentity ? avatar_url($pu) : $anonAvatar) ?>" alt="">
        <?php if ($postShowIdentity): ?>
          <a class="cb-post__author" href="<?= h(url('user/' . (int)$p['user_id'])) ?>"><?= h($pu['nickname']) ?></a>
          <?php if ($postAnon && $showIdentity): ?><span class="cb-badge-pill"><?= L('匿名') ?></span><?php endif; ?>
        <?php else: ?>
          <span class="cb-post__author"><?= L('匿名用户') ?></span>
        <?php endif; ?>
        <span class="cb-post__floor"><?= (int)$p['floor'] ?> 楼</span>
        <button type="button" class="cb-btn sm" data-quote="<?= h(str_cut($p['content_text'] ?? '', 60)) ?>"
                data-quote-url="<?= h(url('thread/' . (int)$thread['id'] . '#post-' . $postId)) ?>"><?= L('引用') ?></button>
        <button type="button" class="cb-btn sm" data-reply-to="<?= $postId ?>"
                data-reply-name="<?= h($postShowIdentity ? $pu['nickname'] : L('匿名用户')) ?>"><?= L('回复') ?></button>
        <?php if ($canReport): ?>
          <button type="button" class="cb-btn sm" data-report
                  data-report-type="post" data-report-id="<?= $postId ?>"
                  data-report-title="<?= h(str_cut($p['content_text'] ?? '', 40)) ?>"><?= L('举报') ?></button>
        <?php endif; ?>
        <?php if ($canManage || $uid === (int)$p['user_id']): ?>
          <form method="post" action="<?= h(url('post/' . $postId . '/delete')) ?>" style="display:inline"
                data-confirm="<?= L('确定删除这条回复？将移入回收站，可在回收站恢复。') ?>">
            <?= csrf_field() ?>
            <button type="submit" class="cb-btn sm"><?= L('删除') ?></button>
          </form>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if ($isFirst && !empty($thread['edited_at'])): ?>
      <div class="cb-post__edited">
        <?= $threadAnon && !$showIdentity ? L('匿名用户') : h((string)($thread['edited_username'] ?? L('用户'))) ?> 编辑于 <?= h(format_date($thread['edited_at'])) ?>
      </div>
    <?php endif; ?>

    <div class="cb-content-html"><?= emoji_in_content($p['content']) ?></div>

    <?php if (!$isFirst): ?>
      <div class="cb-post__actions">
        <button type="button" data-like data-type="post" data-id="<?= $postId ?>"
                data-guest="<?= $current_user ? 0 : 1 ?>"
                class="<?= in_array($postId, $likedPosts ?? [], true) ? 'on' : '' ?>">
          <?= cb_icon('thumbs-up') ?> <?= L('赞') ?> <span class="count"><?= (int)$p['likes'] ?></span>
        </button>
      </div>
    <?php endif; ?>

    <?php if (!empty($subpostsForItem)): ?>
      <?php $subs = $subpostsForItem; $hidden = count($subs) - $replyPreview; ?>
      <div class="cb-subposts" data-count="<?= count($subs) ?>">
        <?php foreach ($subs as $k => $sp): ?>
          <?= \App\Core\View::partial('partials/subpost_item', [
            'sp' => $sp,
            'forumAnon' => $forumAnon,
            'showIdentity' => $showIdentity,
            'anonAvatar' => $anonAvatar,
            'uid' => $uid,
            'canManage' => $canManage,
            'likedPosts' => $likedPosts ?? [],
            'depth' => 0,
            'extraClass' => $k >= $replyPreview ? 'is-extra hide' : '',
          ]) ?>
        <?php endforeach; ?>
        <?php if ($hidden > 0): ?>
          <button type="button" class="cb-subposts__more" data-more>
            展开其余 <?= (int)$hidden ?> 条回复
          </button>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
