<?php
$marks = \App\Models\Thread::marks();
$threadUser = $thread['user'] ?? [];
$canManage = $is_moderator ?? false;
$isOwner = ($current_user['id'] ?? 0) === (int)$thread['user_id'];
$forumAnon = !empty($thread['forum']['force_anonymous']);
$threadAnon = $forumAnon || !empty($thread['anonymous']);
$showIdentity = is_admin();
$showThreadIdentity = !$threadAnon || $showIdentity;
$anonAvatar = avatar_url(['avatar' => '']);
$subpostsAll = $subposts ?? [];
$replyPreview = max(1, (int)($reply_preview ?? 5));
// 帖子详情页在侧边栏展示「发布主题 + 目录」两个面板
$show_toc = true;
?>
<div class="cb-thread-detail" data-live-thread data-thread-id="<?= (int)$thread['id'] ?>">
  <div class="cb-thread-detail__head">
    <h1 class="cb-thread-detail__title">
      <?php if ((int)$thread['is_top']): ?><span class="cb-badge-pill top"><?= L('置顶') ?></span><?php endif; ?>
      <?php if ((int)$thread['is_essence']): ?><span class="cb-badge-pill essence"><?= L('精华') ?></span><?php endif; ?>
      <?php if ((int)$thread['is_closed']): ?><span class="cb-badge-pill closed"><?= L('已关闭') ?></span><?php endif; ?>
      <?php if (!empty($thread['mark'])): ?>
        <span class="cb-badge-pill" style="background:<?= h($thread['mark']['color'] . '1a') ?>;color:<?= h($thread['mark']['color']) ?>">
          <?= h($thread['mark']['name']) ?>
        </span>
      <?php endif; ?>
      <span <?php if (!empty($thread['title_color'])): ?>style="color:<?= h($thread['title_color']) ?>"<?php endif; ?>><?= h($thread['title']) ?></span>
    </h1>
    <div class="cb-thread-detail__meta">
      <?php if ($showThreadIdentity): ?>
        <a href="<?= h(url('user/' . $thread['user_id'])) ?>">
          <img class="cb-avatar cb-avatar-sm" src="<?= h(avatar_url($threadUser)) ?>" alt="">
          <?= h($threadUser['nickname'] ?? $thread['username']) ?>
        </a>
        <?php if ($threadAnon && $showIdentity): ?><span class="cb-badge-pill"><?= L('匿名') ?></span><?php endif; ?>
        <?php if (!empty($threadUser['level']['name'])): ?>
          <span class="cb-badge-pill" style="background:var(--color-primary-light);color:var(--color-primary)"><?= h($threadUser['level']['name']) ?></span>
        <?php endif; ?>
        <?php if (!empty($threadUser['cert'])): ?>
          <span class="cb-badge-pill" style="background:<?= h($threadUser['cert']['color'] . '1a') ?>;color:<?= h($threadUser['cert']['color']) ?>">
            <?php if (!empty($threadUser['cert']['image'])): ?><img class="cb-cert-img" src="<?= h((string)$threadUser['cert']['image']) ?>" alt=""><?php endif; ?>
            <?= h($threadUser['cert']['name']) ?>
          </span>
        <?php endif; ?>
      <?php else: ?>
        <span class="cb-post__author"><img class="cb-avatar cb-avatar-sm" src="<?= h($anonAvatar) ?>" alt=""> <?= L('匿名用户') ?></span>
      <?php endif; ?>
      <span>发布于 <?= h(format_date($thread['created_at'])) ?></span>
      <span><span data-live-stat="views"><?= (int)$thread['views'] ?></span> 浏览</span>
      <span><span data-live-stat="replies"><?= (int)$thread['replies'] ?></span> 回复</span>
      <span><span data-live-stat="likes"><?= (int)$thread['likes'] ?></span> 赞</span>
      <a href="<?= h(url('forum/' . $thread['forum_id'])) ?>"><?= h($thread['forum']['name'] ?? '') ?></a>
    </div>

    <?php if (!empty($thread['tags'])): ?>
      <div style="margin-top:10px">
        <?php foreach ($thread['tags'] as $tag): ?>
          <a class="cb-tag" href="<?= h(url('tag/' . $tag['id'])) ?>" style="background:<?= h($tag['color'] . '1a') ?>;color:<?= h($tag['color']) ?>"><?= h($tag['name']) ?></a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php $licText = license_text($thread); ?>
    <?php if ($licText !== ''): ?>
      <div class="cb-license" style="margin-top:10px;font-size:12px;color:var(--color-text-2,#6b7280)">
        © <?= L('版权') ?>：<?= h($licText) ?>
      </div>
    <?php endif; ?>
  </div>


  <?php if (!empty($replies_hidden)): ?>
    <div class="cb-alert" style="margin:12px 0"><?= L('该板块的回复仅楼主可见，你暂时只能看到主题正文。') ?></div>
  <?php endif; ?>

  <?php foreach ($posts as $i => $p): ?>
    <?= \App\Core\View::partial('partials/post_item', [
      'p' => $p,
      'thread' => $thread,
      'forumAnon' => $forumAnon,
      'threadAnon' => $threadAnon,
      'showIdentity' => $showIdentity,
      'anonAvatar' => $anonAvatar,
      'subpostsForItem' => $subpostsAll[$p['id']] ?? [],
      'replyPreview' => $replyPreview,
      'likedPosts' => $liked_posts ?? [],
      'current_user' => $current_user,
      'canManage' => $canManage,
    ]) ?>
  <?php endforeach; ?>
</div>

<?php if (!empty($paid_show)): ?>
<div class="cb-card cb-paid-panel mt-16" id="paid-panel">
  <div class="cb-card__header"><?= L('下载面板') ?></div>
  <div class="cb-card__body">
    <?php if ($paid_unlocked): ?>
      <div class="cb-paid-content"><?= nl2br(h((string)$paid_content)) ?></div>
    <?php else: ?>
      <div class="cb-paid-lock">
        <p><?= L('该内容需要付费后查看') ?></p>
        <div class="cb-paid-price"><?= money((float)$paid_price) ?></div>
        <form method="post" action="<?= h(url('thread/' . (int)$thread['id'] . '/buy')) ?>" style="margin:10px 0 0">
          <?= csrf_field() ?>
          <button class="cb-btn cb-btn-newthread" type="submit"><?= L('购买并查看') ?></button>
        </form>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<div class="cb-card cb-thread-actions-card mt-16">
  <div class="cb-card__body">
    <div class="flex gap-12 cb-thread-actions" style="flex-wrap:wrap;align-items:center">
      <div class="cb-thread-actions__sheet-head">
        <span><?= L('更多操作') ?></span>
        <button type="button" class="cb-thread-actions__close" aria-label="<?= L('关闭') ?>"><?= L('关闭') ?></button>
      </div>
      <button type="button" class="cb-btn cb-thread-actions__like <?= ($liked ?? false) ? 'primary' : '' ?>"
              data-like data-type="thread" data-id="<?= (int)$thread['id'] ?>" data-guest="<?= $current_user ? 0 : 1 ?>">
        <?= cb_icon('thumbs-up') ?> <?= ($liked ?? false) ? L('已赞') : L('点赞') ?> <span class="count"><?= (int)$thread['likes'] ?></span>
      </button>

      <?php if ($can_reply ?? false): ?>
        <a class="cb-btn cb-thread-actions__reply" href="#reply-card"><?= cb_icon('comment') ?> <?= L('回复') ?></a>
      <?php endif; ?>

      <?php if ((int)config('recommend_enable', 1)): ?>
        <button type="button" class="cb-btn" data-recommend="1" data-id="<?= (int)$thread['id'] ?>">
          <?= cb_icon('star') ?> <?= L('推荐') ?> <span><?= (int)$thread['recommends'] ?></span>
        </button>
        <button type="button" class="cb-btn" data-recommend="-1" data-id="<?= (int)$thread['id'] ?>"><?= cb_icon('bolt') ?> <?= L('避雷') ?></button>
      <?php endif; ?>

      <?php if ($current_user): ?>
        <button type="button" class="cb-btn" data-report data-report-type="thread"
                data-report-id="<?= (int)$thread['id'] ?>"
                data-report-title="<?= h(str_cut((string)$thread['title'], 40)) ?>"><?= cb_icon('flag') ?> <?= L('举报') ?></button>
      <?php endif; ?>

      <button type="button" class="cb-btn" id="cb-share-btn"
              data-title="<?= h((string)$thread['title']) ?>"
              data-link="<?= h(url('thread/' . (int)$thread['id'])) ?>"
              data-site="<?= h((string)config('site_name', 'ChatBBS')) ?>"><?= cb_icon('link') ?> <?= L('分享') ?></button>

      <?php if ($isOwner || $canManage): ?>
        <a class="cb-btn" href="<?= h(url('thread/' . $thread['id'] . '/edit')) ?>"><?= cb_icon('edit') ?> <?= L('编辑') ?></a>
        <form method="post" action="<?= h(url('thread/' . (int)$thread['id'] . '/delete')) ?>" style="display:inline"
              data-confirm="<?= L('确定删除该主题？将移入回收站，可在「回收站」恢复。') ?>">
          <?= csrf_field() ?>
          <button type="submit" class="cb-btn" title="<?= L('删除主题') ?>"><?= cb_icon('trash') ?> <?= L('删除') ?></button>
        </form>
      <?php endif; ?>

      <?php if ($canManage): ?>
        <a class="cb-btn" href="<?= h(url('admin/threads?keyword=' . urlencode((string)$thread['title']))) ?>" target="_blank" rel="noopener noreferrer"><?= cb_icon('tools') ?> <?= L('后台管理') ?> ↗</a>
      <?php endif; ?>

      <button type="button" class="cb-btn cb-thread-actions__more" aria-expanded="false" aria-controls="cb-actions-mask"><?= L('更多') ?></button>
    </div>
    <div class="cb-sheet-mask" id="cb-actions-mask"></div>

    <?php if ($current_user): ?>
      <!-- 举报弹窗：主题与楼层共用，按 data-report-* 动态填充（楼层按钮见 partials/post_item） -->
      <div id="report-box" class="hide mt-16">
        <form method="post" action="<?= h(url('thread/' . $thread['id'] . '/report')) ?>" id="report-form">
          <?= csrf_field() ?>
          <div class="cb-form-item">
            <label><?= L('举报对象') ?></label>
            <div class="text-sm" id="report-target" style="padding:6px 0"><?= h(str_cut((string)$thread['title'], 60)) ?></div>
          </div>
          <div class="cb-form-item">
            <label><?= L('举报原因') ?></label>
            <select class="cb-select" name="reason" id="report-reason" required>
              <?php foreach (\App\Models\Report::reasonsFor('thread') as $rs): ?>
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
  </div>
</div>

<?php if ($can_reply ?? false): ?>
  <div class="cb-card cb-card--editor cb-reply-card" id="reply-card">
    <div class="cb-card__header">
      <?= L('快速回复') ?>
      <a class="cb-btn sm" id="btn-reply-mode" href="javascript:void(0)"><?= L('高级模式') ?></a>
    </div>
    <div class="cb-card__body">
      <form id="reply-form" method="post" action="<?= h(url('thread/' . $thread['id'] . '/reply')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="reply_to" id="reply_to" value="0">

        <!-- 简洁模式 -->
        <div id="reply-simple">
          <textarea class="cb-textarea" name="content" id="reply_text" rows="4"
                    placeholder="<?= L('友善地写下你的回复…（Ctrl + Enter 提交）') ?>"></textarea>
        </div>

        <!-- 高级模式（富文本 / Markdown 可切换） -->
        <div id="reply-advanced" class="hide">
          <div id="reply-content" data-editor data-input="reply_html" data-placeholder="<?= L('写下你的回复…') ?>"></div>
          <input type="hidden" name="content" id="reply_html" disabled>
          <input type="hidden" name="content_format" id="reply_html_format" value="rich">
        </div>

        <div class="mt-8 flex justify-between items-center">
          <span class="text-xs text-muted">
            <span id="reply-to-tip" class="hide"><?= L('正在回复') ?> <b data-reply-who></b> · <a href="javascript:void(0)" id="reply-to-cancel"><?= L('取消') ?></a></span>
          </span>
          <button class="cb-btn primary" type="submit"><?= L('发表回复') ?></button>
        </div>
      </form>
    </div>
  </div>
  <script>
    (function () {
      var btn = document.getElementById('btn-reply-mode');
      var simple = document.getElementById('reply-simple');
      var adv = document.getElementById('reply-advanced');
      var text = document.getElementById('reply_text');
      var html = document.getElementById('reply_html');
      if (!btn || !simple || !adv || !text || !html) return;
      var advanced = false;
      function setFormat() {
        var fmt = document.getElementById('reply_html_format');
        if (!fmt) return;
        var ed = (document.getElementById('reply-content') || {}).__cbEditor;
        fmt.value = advanced ? ((ed && ed.mode) || 'rich') : 'rich';
      }
      btn.addEventListener('click', function () {
        advanced = !advanced;
        setFormat();
        simple.classList.toggle('hide', advanced);
        adv.classList.toggle('hide', !advanced);
        btn.textContent = advanced ? '简洁模式' : '高级模式';
        // 同一时刻只提交一个 content 字段
        if (advanced) {
          html.value = text.value.replace(/</g, '&lt;').replace(/\n/g, '<br>');
          html.disabled = false;
          text.disabled = true;
        } else {
          text.value = html.value.replace(/<br\s*\/?>/gi, '\n').replace(/<[^>]+>/g, '');
          text.disabled = false;
          html.disabled = true;
        }
      });
    })();
  </script>
<?php elseif ((int)$thread['is_closed']): ?>
  <div class="cb-alert info"><?= L('该主题已关闭，无法回复。') ?></div>
<?php elseif (!$current_user): ?>
  <div class="cb-alert info">请 <a href="<?= h(url('login?back=' . urlencode('thread/' . $thread['id']))) ?>"><?= L('登录') ?></a> 后参与讨论。</div>
<?php endif; ?>

<?= $pager ?? '' ?>

