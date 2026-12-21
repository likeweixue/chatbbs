<?php
/**
 * 单条楼中楼（知乎式评论）——递归渲染，支持层层嵌套
 *
 * 详情页首屏与实时插入新回复共用，保证四个主题下样式与交互完全一致。
 * 依赖变量：$sp, $forumAnon, $showIdentity, $anonAvatar, $uid, $canManage
 * 可选：$subParent（被回复者）、$extraClass（折叠类）、$depth（嵌套层级）、$likedPosts
 */
$su = ['avatar' => $sp['avatar'] ?? '', 'nickname' => $sp['nickname'] ?? $sp['username'] ?? ''];
$subAnon = $forumAnon || !empty($sp['anonymous']);
$subShowIdentity = !$subAnon || $showIdentity;
$subId = (int)$sp['id'];
$subName = $subShowIdentity ? $su['nickname'] : L('匿名用户');
$subParent = $subParent ?? ($sp['_parent'] ?? null);
$extraClass = trim((string)($extraClass ?? ''));
$depth = max(0, (int)($depth ?? 0));
$likedPosts = $likedPosts ?? [];
$children = $sp['children'] ?? [];
$uid = $uid ?? 0;
$canManage = $canManage ?? false;
?>
<div class="cb-subpost<?= $extraClass !== '' ? ' ' . h($extraClass) : '' ?><?= $depth > 0 ? ' cb-subpost--nested' : '' ?>"
     id="post-<?= $subId ?>" data-post-id="<?= $subId ?>"<?= $depth > 0 ? ' data-depth="' . $depth . '"' : '' ?>>
  <div class="cb-subpost__line">
    <?php if ($subShowIdentity): ?>
      <a class="cb-subpost__user" href="<?= h(url('user/' . (int)$sp['user_id'])) ?>">
        <img class="cb-avatar cb-avatar-sm" src="<?= h(avatar_url($su)) ?>" alt="">
        <?= h($su['nickname']) ?>
      </a>
      <?php if ($subAnon && $showIdentity): ?><span class="cb-badge-pill"><?= L('匿名') ?></span><?php endif; ?>
    <?php else: ?>
      <span class="cb-subpost__user"><img class="cb-avatar cb-avatar-sm" src="<?= h($anonAvatar) ?>" alt=""><?= L('匿名用户') ?></span>
    <?php endif; ?>
    <?php if ($subParent): ?>
      <span class="cb-subpost__tore"><?= L('回复') ?> <b>@<?= h((string)($subParent['name'] ?? '')) ?></b></span>
    <?php endif; ?>
    <span class="cb-subpost__meta"><?= h(time_ago($sp['created_at'])) ?></span>
  </div>
  <div class="cb-content-html cb-subpost__body"><?= emoji_in_content($sp['content']) ?></div>
  <div class="cb-subpost__acts">
    <button type="button" class="cb-subpost__act" data-reply-to="<?= $subId ?>" data-reply-name="<?= h($subName) ?>">
      <?= cb_icon('comment') ?> <span><?= L('回复') ?></span>
    </button>
    <button type="button" class="cb-subpost__act<?= in_array($subId, $likedPosts, true) ? ' on' : '' ?>"
            data-like data-type="post" data-id="<?= $subId ?>" data-guest="<?= $uid > 0 ? 0 : 1 ?>">
      <?= cb_icon('thumbs-up') ?> <span><?= L('喜欢') ?></span>
      <?php if ((int)($sp['likes'] ?? 0) > 0): ?><span class="count"><?= (int)$sp['likes'] ?></span><?php endif; ?>
    </button>
    <?php if ($uid > 0 && $uid !== (int)$sp['user_id']): ?>
      <button type="button" class="cb-subpost__act" data-report
              data-report-type="post" data-report-id="<?= $subId ?>"
              data-report-title="<?= h(str_cut($sp['content_text'] ?? '', 40)) ?>"><?= L('举报') ?></button>
    <?php endif; ?>
    <?php if ($canManage || $uid === (int)$sp['user_id']): ?>
      <form method="post" action="<?= h(url('post/' . $subId . '/delete')) ?>" style="display:inline"
            data-confirm="<?= L('确定删除这条回复？将移入回收站，可在回收站恢复。') ?>">
        <?= csrf_field() ?>
        <button type="submit" class="cb-subpost__act"><?= L('删除') ?></button>
      </form>
    <?php endif; ?>
  </div>
  <?php if (!empty($children)): ?>
    <div class="cb-subpost__children">
      <?php foreach ($children as $child): ?>
        <?= \App\Core\View::partial('partials/subpost_item', [
          'sp' => $child,
          'forumAnon' => $forumAnon,
          'showIdentity' => $showIdentity,
          'anonAvatar' => $anonAvatar,
          'uid' => $uid,
          'canManage' => $canManage,
          'likedPosts' => $likedPosts,
          'depth' => $depth + 1,
        ]) ?>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
