<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Security;
use App\Core\Session;
use App\Core\Settings;
use App\Core\View;
use App\Models\Currency;
use App\Models\Forum;
use App\Models\Like;
use App\Models\Notification;
use App\Models\Post;
use App\Models\Recommend;
use App\Models\Tag;
use App\Models\Thread;
use App\Services\Content;
use App\Services\Level;
use App\Services\Stats;

class ThreadController extends BaseController
{
    public function view(int $id): string
    {
        $thread = Thread::detail($id);
        if (!$thread || (int)$thread['status'] === 2) {
            \App\Core\Router::notFound();
            exit;
        }
        // 编辑信息（编辑人昵称）
        if (!empty($thread['edited_by'])) {
            $editor = \App\Core\Database::fetch(
                'SELECT username, nickname FROM ' . \App\Core\Database::table('users') . ' WHERE id = ?',
                [(int)$thread['edited_by']]
            );
            $thread['edited_username'] = $editor ? ($editor['nickname'] ?: $editor['username']) : '用户';
        }
        $user = $this->user();
        $forum = $thread['forum'];
        if ($forum && !Forum::canView($forum, $user)) {
            return $this->render('errors/notice', ['title' => '无权访问', 'message' => '你没有权限查看该内容。']);
        }
        if ((int)$thread['status'] === 0 && !($user && ((int)$user['id'] === (int)$thread['user_id'] || \App\Core\Auth::isAdmin()))) {
            return $this->render('errors/notice', ['title' => '待审核', 'message' => '该帖正在审核中，暂不可见。']);
        }

        $page = max(1, Request::int('page', 1));
        $perPage = max(5, (int)Settings::get('posts_per_page', 15));
        $isThreadOwner = $user && (int)$user['id'] === (int)$thread['user_id'];
        $isStaff = \App\Core\Auth::isAdmin() || ($forum && Forum::isModerator($forum, $user));
        $repliesHidden = !empty($forum['private_replies']) && !$isThreadOwner && !$isStaff;
        if ($repliesHidden) {
            $page = 1;
        }
        /*
         * 知乎式树形楼中楼：主题正文是唯一主体，所有回复以"评论流"挂在它下面，
         * 且回复的回复会层层嵌套缩进（像知乎评论区）。所有外观主题共用同一份数据，
         * 因此四个主题的展示形态天然一致。
         *
         * 实现：
         *  - posts 只保留首楼（正文）；
         *  - 首楼下一级是所有"顶层回复"（reply_to=0 或指向首楼）；
         *  - 每条回复的 reply_to 指向另一条回复时，挂到那条回复的 children 下递归显示；
         *  - 前端按树渲染，每层缩进，超出预览条数的顶层回复折叠。
         */
        $replyPreview = max(1, (int)Settings::get('reply_preview_count', 5));
        $subposts = [];

        // 首楼（正文楼层）：有的老帖没有 is_first 行，此时用 0 作为虚拟挂载点
        $firstPost = Database::fetch(
            'SELECT p.*, u.nickname, u.avatar, u.signature, u.level_id, u.cert_id, u.group_id,'
            . ' u.threads AS user_threads, u.posts AS user_posts'
            . ' FROM ' . Database::table('posts') . ' p
             LEFT JOIN ' . Database::table('users') . ' u ON u.id = p.user_id
             WHERE p.thread_id = ? AND p.status = 1 AND p.is_first = 1 ORDER BY p.id ASC LIMIT 1',
            [$id]
        );
        $firstId = $firstPost ? (int)$firstPost['id'] : 0;

        // 回复总数（不含首楼），用于分页
        $replyTotal = (int)Database::value(
            'SELECT COUNT(*) FROM ' . Database::table('posts')
            . ' WHERE thread_id = ? AND status = 1 AND is_first = 0',
            [$id], 0
        );
        $offset = ($page - 1) * $perPage;

        // 知乎式评论流：一次取当前页的顶层回复 + 本帖全部回复，
        // 在本地按 reply_to 组装成树（分页按顶层回复计，子回复随父显示不单独占页）。
        $replyRows = [];
        if (!$repliesHidden && $replyTotal > 0) {
            $replyRows = Database::fetchAll(
                'SELECT p.*, u.nickname, u.avatar, u.signature, u.level_id, u.cert_id, u.group_id,'
                . ' u.threads AS user_threads, u.posts AS user_posts'
                . ' FROM ' . Database::table('posts') . ' p
                 LEFT JOIN ' . Database::table('users') . ' u ON u.id = p.user_id
                 WHERE p.thread_id = ? AND p.status = 1 AND p.is_first = 0
                 ORDER BY p.id ASC',
                [$id]
            );
        }

        // 构建 id => 昵称 映射：用于"回复 @某某"（层间显示被回复者）
        $nameById = [];
        $allNames = Database::fetchAll(
            'SELECT p.id, COALESCE(NULLIF(u.nickname, \'\'), p.username) AS nm'
            . ' FROM ' . Database::table('posts') . ' p
             LEFT JOIN ' . Database::table('users') . ' u ON u.id = p.user_id
             WHERE p.thread_id = ?',
            [$id]
        );
        foreach ($allNames as $nr) {
            $nameById[(int)$nr['id']] = (string)($nr['nm'] ?? '');
        }

        // 首楼缺失时（老帖正文只在 threads 表）：构造一个虚拟首楼
        if (!$firstPost) {
            $firstPost = [
                'id' => 0,
                'is_first' => 1,
                'user_id' => (int)$thread['user_id'],
                'username' => (string)$thread['username'],
                'content' => (string)$thread['content'],
                'content_text' => (string)($thread['content_text'] ?? ''),
                'anonymous' => (int)($thread['anonymous'] ?? 0),
                'floor' => 1,
                'likes' => 0,
                'created_at' => (string)$thread['created_at'],
                'nickname' => (string)($thread['user']['nickname'] ?? $thread['username']),
                'avatar' => (string)($thread['user']['avatar'] ?? ''),
            ];
            $firstId = 0;
        }

        // 组装树形评论（回复的回复嵌套在父节点下，层层缩进）
        $tree = self::buildReplyTree($replyRows, $firstId, $nameById);
        $subposts[$firstId] = $tree;

        // 顶层评论数（用于分页与折叠），子回复不计入
        $topCount = count($tree);
        $result = [
            'items' => [$firstPost],
            'total' => $topCount,
            'page' => $page,
            'per_page' => $perPage,
        ];

        // 统计在线时长 / 活跃
        if ($user) {
            \App\Models\User::touch((int)$user['id']);
        }
        Database::query('UPDATE ' . Database::table('threads') . ' SET views = views + 1 WHERE id = ?', [$id]);

        $liked = false;
        $recommend = null;
        if ($user) {
            $liked = Like::has((int)$user['id'], 'thread', $id);
            $recommend = Recommend::exists((int)$user['id'], $id);
            // 楼中楼也要能点赞：把所有回复 id 一起查点赞状态
            $allPostIds = array_column($result['items'], 'id');
            foreach ($subposts as $subs) {
                foreach ($subs as $sp) {
                    $allPostIds[] = (int)$sp['id'];
                }
            }
            $likedPosts = Like::likedIds((int)$user['id'], 'post', $allPostIds);
        } else {
            $likedPosts = [];
        }

        $paidPrice = (float)($thread['paid_price'] ?? 0);
        $paidContent = trim((string)($thread['paid_content'] ?? ''));
        $paidShow = $paidPrice > 0 || $paidContent !== '';
        $paidUnlocked = $paidPrice <= 0 || $isThreadOwner || $isStaff;
        if (!$paidUnlocked && $user) {
            $paidUnlocked = (bool)Database::value(
                'SELECT id FROM ' . Database::table('thread_purchases') . ' WHERE user_id = ? AND thread_id = ?',
                [(int)$user['id'], $id]
            );
        }

        return $this->render('thread/view', [
            'title' => (string)$thread['title'],
            'paid_show' => $paidShow,
            'paid_unlocked' => $paidUnlocked,
            'paid_price' => $paidPrice,
            'paid_content' => $paidContent,
            'thread' => $thread,
            'posts' => $result['items'],
            'subposts' => $subposts,
            'first_post_present' => $firstId > 0,
            'replies_hidden' => $repliesHidden,
            'reply_preview' => $replyPreview,
            // 帖子页侧边栏只保留「发布主题 + 目录」
            'show_toc' => true,
            'back_url' => $forum ? url('forum/' . (int)$forum['id']) : url('forums'),
            'liked' => $liked,
            'liked_posts' => $likedPosts,
            'recommend' => $recommend,
            'total' => $result['total'],
            // 知乎式评论流一次加载全部回复，靠"展开其余 N 条"折叠，不再按楼层翻页
            'pager' => '',
            'can_reply' => $user && (int)$thread['is_closed'] === 0 && Forum::canPost($forum, $user),
            'is_moderator' => \App\Core\Auth::isAdmin() || ($forum && Forum::isModerator($forum, $user)),
            'stats' => Stats::forum(),
            'hot_tags' => Tag::hot(15),
            'new_users' => \App\Models\User::newest(8),
            'latest_threads' => Thread::latest(8),
        ]);
    }

    /**
     * 把扁平的回复列表组装成知乎式评论树
     *
     * 规则：
     *  - reply_to 指向首楼 / 0 / 不存在的回复 → 顶层评论
     *  - reply_to 指向另一条回复 → 挂到该回复的 children 下（层层嵌套）
     *  - 防御脏数据成环：只挂到 id 更小的节点（回复总是回更早的层）
     *
     * @param array $rows     回复行（含 id / reply_to / reply_to_name）
     * @param int   $firstId  首楼 id（0 表示虚拟首楼）
     * @param array $nameById id => 昵称
     * @return array 树形结构，每个节点带 children[] 和可选的 _parent
     */
    private static function buildReplyTree(array $rows, int $firstId, array $nameById): array
    {
        // 先建 parent => [子节点...] 映射（按 id 升序，保证父先于子）
        usort($rows, static fn($a, $b): int => (int)$a['id'] <=> (int)$b['id']);
        $childrenOf = [];
        $topRows = [];
        foreach ($rows as $row) {
            $id = (int)$row['id'];
            $parentId = (int)($row['reply_to'] ?? 0);
            // 只有指向"更早存在的回复"才算有效嵌套，防环
            if ($parentId > 0 && $parentId !== $firstId && $parentId < $id) {
                $row['_parent'] = [
                    'id' => $parentId,
                    'name' => (string)($nameById[$parentId] ?? ($row['reply_to_name'] ?? '')),
                ];
                $childrenOf[$parentId][] = $row;
            } else {
                $topRows[] = $row;
            }
        }
        // 递归挂载：children 里的节点继续带自己的 children
        $attach = function (array $node) use (&$attach, $childrenOf): array {
            $id = (int)$node['id'];
            $kids = $childrenOf[$id] ?? [];
            $node['children'] = [];
            foreach ($kids as $kid) {
                $node['children'][] = $attach($kid);
            }
            return $node;
        };
        $tree = [];
        foreach ($topRows as $top) {
            $tree[] = $attach($top);
        }
        return $tree;
    }

    /**
     * 判断某表是否存在指定字段（带静态缓存，升级前不报错）
     */
    private static function hasColumn(string $table, string $col): bool
    {
        static $cache = [];
        if (!isset($cache[$table])) {
            // MySQL 不支持 `SHOW COLUMNS ... LIKE ?` 的原生预处理（prepare 就会 1064），
            // 改为一次性取回列名在 PHP 侧比对，避免列检查恒为 false 导致字段被丢弃
            $cache[$table] = [];
            try {
                $rows = \App\Core\Database::fetchAll(
                    'SHOW COLUMNS FROM ' . \App\Core\Database::table($table)
                );
                foreach ($rows as $r) {
                    $cache[$table][strtolower((string)($r['Field'] ?? ''))] = true;
                }
            } catch (\Throwable $e) {
                $cache[$table] = [];
            }
        }
        return isset($cache[$table][strtolower($col)]);
    }

    /**
     * Markdown 源码 / 正文格式字段：表结构未升级时自动忽略，避免写入报错
     */
    private static function mdFields(string $table, string $md, string $format): array
    {
        $out = [];
        if (self::hasColumn($table, 'content_md')) {
            // 富文本模式写空串，避免从 Markdown 切回后再次编辑仍进入 Markdown
            $out['content_md'] = $md;
        }
        if (self::hasColumn($table, 'content_format')) {
            $out['content_format'] = $format;
        }
        return $out;
    }

    /**
     * 标题颜色：仅管理员可设置；表结构未升级时自动忽略
     */
    private static function titleFields(string $table): array
    {
        if (!\App\Core\Auth::isAdmin() || !self::hasColumn($table, 'title_color')) {
            return [];
        }
        $color = trim((string)Request::post('title_color', ''));
        if ($color !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            $color = '';
        }
        return ['title_color' => strtolower($color)];
    }

    /**
     * 版权许可证字段：表结构未升级时自动忽略，避免写入报错
     */
    private static function licenseFields(string $table): array
    {
        $key = (string)Request::post('license', '');
        if (!array_key_exists($key, \license_options())) {
            $key = '';
        }
        $out = ['license' => $key, 'license_custom' => ''];
        if ($key === 'custom') {
            $out['license_custom'] = mb_substr(trim(strip_tags((string)Request::post('license_custom', ''))), 0, 500);
        }
        if (!self::hasColumn($table, 'license')) {
            unset($out['license'], $out['license_custom']);
        }
        return $out;
    }

    /**
     * 违禁词拦截：命中则直接报错，并告诉用户具体是哪些词
     *
     * 前端编辑器会用同一份词表做实时检测并高亮，这里做最终兜底。
     */
    private static function guardForbidden(string $text): void
    {
        if (!\App\Models\Forbidden::enabled()) {
            return;
        }
        $hits = \App\Models\Forbidden::check($text);
        if (!$hits) {
            return;
        }
        \App\Models\Forbidden::countHits($hits);
        $list = implode('、', array_slice($hits, 0, 10));
        $msg = '内容包含违禁词，无法发布：' . $list;
        if (count($hits) > 10) {
            $msg .= ' 等 ' . count($hits) . ' 个词';
        }
        if (\App\Core\Request::isAjax()) {
            \App\Core\Response::fail($msg, ['forbidden' => $hits]);
        }
        \App\Core\Session::flash('forbidden_words', $hits);
        \App\Core\Session::flash('error', $msg);
        \App\Core\Response::back();
    }

    /**
     * 读取并解析正文（支持 富文本 / Markdown 双模式）
     *
     * @return array [html, text, md, format]
     */
    private static function readContent(): array
    {
        $raw = (string)Request::post('content', '');
        $format = (string)Request::post('content_format', '') === 'markdown' ? 'markdown' : 'rich';
        [$html, $text, $md] = Content::process($raw, $format);
        return [$html, $text, $md, $format];
    }

    public function createForm(): string
    {
        $this->requireLogin();
        $forumId = Request::int('forum', 0);
        $draft = Database::fetch(
            'SELECT * FROM ' . Database::table('drafts') . ' WHERE user_id = ? AND thread_id = 0 AND (forum_id = ? OR forum_id = 0) ORDER BY updated_at DESC LIMIT 1',
            [(int)$this->userId(), $forumId]
        );
        if ($draft && $forumId === 0) {
            $forumId = (int)$draft['forum_id'];
        }
        $forums = Forum::tree();
        $user = $this->user();
        foreach ($forums as &$cat) {
            foreach ($cat['children'] as &$b) {
                $b['can_post'] = Forum::canPost($b, $user);
            }
        }
        return $this->render('thread/edit', [
            'title' => '发布主题',
            // 发帖页侧栏显示「目录」面板（由编辑器内容实时生成），不再显示关于 / 日历等模块
            'show_toc' => true,
            // 侧栏「发布主题」按钮在编辑页改为直接提交当前表单，而不是跳转到新建页
            'editing_page' => 'create',
            'forums' => $forums,
            'forum_id' => $forumId,
            'announce' => Request::bool('announce') ? 1 : 0,
            'thread' => null,
            'draft' => $draft,
            'tags' => Tag::all(50, \App\Core\Auth::isAdmin()),
            'admin_only_tags' => \App\Core\Auth::isAdmin() ? [] : Tag::adminOnlyNames(),
            'max_tags' => (int)Settings::get('max_tags', 5),
            'allow_user_tag' => (int)Settings::get('allow_user_tag', 1),
            'available_marks' => Thread::forumMarks($forumId, $user),
            'stats' => Stats::forum(),
            'hot_tags' => Tag::hot(15),
            'new_users' => \App\Models\User::newest(8),
            'latest_threads' => Thread::latest(8),
        ]);
    }

    public function store(): void
    {
        $this->requireLogin();
        $user = $this->user();
        $forumId = Request::int('forum_id');
        $title = trim((string)Request::post('title', ''));
        $raw = (string)Request::post('content', '');
        $forum = Forum::find($forumId);

        if (mb_strlen($title) < 2 || mb_strlen($title) > 100) {
            $this->backWithErrors(['title' => '标题长度需在 2 - 100 字之间']);
        }
        if (!$forum) {
            $this->backWithErrors(['forum_id' => '请选择板块']);
        }
        if (!Forum::canPost($forum, $user)) {
            $this->back('你没有在该板块发帖的权限');
        }
        $isAnnounce = Request::bool('announce') ? 1 : 0;
        if ($isAnnounce && !\App\Core\Auth::isModerator()) {
            $this->back('只有管理员或版主可以发布公告');
        }

        [$html, $text, $md, $format] = self::readContent();
        if (mb_strlen($text) < 2) {
            $this->backWithErrors(['content' => '内容太短了']);
        }
        // 违禁词：命中即禁止发布（区别于敏感词，敏感词只是替换 / 转审核）
        self::guardForbidden($title . ' ' . $text);
        if (Security::hasSensitive($title . $text) && (int)Settings::get('thread_audit', 0) === 0) {
            // 命中敏感词按发帖审核处理
            $status = 0;
        } else {
            $status = (int)Settings::get('thread_audit', 0) ? 0 : 1;
        }

        $tagNames = array_filter(array_map('trim', explode(',', (string)Request::post('tags', ''))));
        $allowCreateTag = (int)Settings::get('allow_user_tag', 1) === 1 || \App\Core\Auth::isAdmin();
        $tagIds = Tag::resolve(array_slice($tagNames, 0, (int)Settings::get('max_tags', 5)), $allowCreateTag, \App\Core\Auth::isAdmin());

        // 帖子标记：必须在版块允许范围内且用户组可用，防伪造
        $markId = Request::int('mark_id', 0);
        if ($markId > 0 && !Thread::validMarkForForum($markId, $forumId, $user)) {
            $markId = 0;
        }

        $id = Thread::create([
            'mark_id' => $markId,
            'forum_id' => $forumId,
            'user_id' => (int)$user['id'],
            'username' => (string)$user['username'],
            'title' => $title,
            'content' => Content::renderMentions(Content::highlight(Content::lazyImages($html))),
            'content_text' => $text,
            'status' => $status,
            'is_announce' => $isAnnounce,
            'anonymous' => ((int)($forum['force_anonymous'] ?? 0) === 1 || Request::bool('anonymous')) ? 1 : 0,
            'paid_price' => max(0, (float)Request::post('paid_price', 0)),
            'paid_content' => trim((string)Request::post('paid_content', '')),
            'last_reply_user' => (string)$user['username'],
            'last_reply_user_id' => (int)$user['id'],
        ] + self::mdFields('threads', $md, $format) + self::licenseFields('threads') + self::titleFields('threads'));
        Thread::setTags($id, $tagIds);
        Content::bindAttachments($html, $id, (int)$user['id']);
        Database::delete('drafts', 'user_id = ? AND thread_id = 0 AND forum_id = ?', ['uid' => (int)$user['id'], 'fid' => $forumId]);

        // @ 提及通知（待审核内容先不发，审核通过后再发，避免通知点进去看不到）
        if ($status === 1) {
            Content::mentions($text, (int)$user['id'], 'thread', $id, url('thread/' . $id));
        } else {
            // 待审核主题：通知管理员及时处理，避免帖子卡在审核队列没人知道
            $authorName = trim((string)($user['nickname'] ?? '')) !== '' ? (string)$user['nickname'] : (string)$user['username'];
            Notification::notifyAdmins(
                'audit',
                '有新的帖子待审核',
                mb_substr($title, 0, 60) . ' · ' . $authorName,
                admin_url('threads?status=0'),
                (int)$user['id']
            );
        }

        Currency::reward((int)$user['id'], 'thread');
        Level::addExp((int)$user['id'], Level::EXP_THREAD);
        Stats::clearCache();

        if ($status === 0) {
            Session::flash('success', '发布成功，等待管理员审核');
        } else {
            Session::flash('success', '发布成功');
        }
        \redirect('thread/' . $id);
    }

    public function editForm(int $id): string
    {
        $this->requireLogin();
        $thread = Thread::find($id);
        if (!$thread) {
            \App\Core\Router::notFound();
            exit;
        }
        $user = $this->user();
        if ((int)$thread['user_id'] !== (int)$user['id'] && !\App\Core\Auth::isAdmin()) {
            $this->back('无权编辑');
        }
        $forums = Forum::tree();
        foreach ($forums as &$cat) {
            foreach ($cat['children'] as &$b) {
                $b['can_post'] = Forum::canPost($b, $user);
            }
        }
        $currentTags = Thread::tags($id);
        return $this->render('thread/edit', [
            'title' => '编辑主题',
            'show_toc' => true,
            'editing_page' => 'edit',
            'forums' => $forums,
            'forum_id' => (int)$thread['forum_id'],
            'thread' => $thread,
            'current_tags' => $currentTags,
            'tags' => Tag::all(50, \App\Core\Auth::isAdmin()),
            'admin_only_tags' => \App\Core\Auth::isAdmin() ? [] : Tag::adminOnlyNames(),
            'max_tags' => (int)Settings::get('max_tags', 5),
            'allow_user_tag' => (int)Settings::get('allow_user_tag', 1),
            'available_marks' => Thread::forumMarks((int)$thread['forum_id'], $user),
            'stats' => Stats::forum(),
            'hot_tags' => Tag::hot(15),
            'new_users' => \App\Models\User::newest(8),
            'latest_threads' => Thread::latest(8),
        ]);
    }

    public function update(int $id): void
    {
        $this->requireLogin();
        $thread = Thread::find($id);
        if (!$thread) {
            \App\Core\Router::notFound();
            exit;
        }
        $user = $this->user();
        if ((int)$thread['user_id'] !== (int)$user['id'] && !\App\Core\Auth::isAdmin()) {
            $this->back('无权编辑');
        }
        $title = trim((string)Request::post('title', ''));
        $raw = (string)Request::post('content', '');
        [$html, $text, $md, $format] = self::readContent();
        if (mb_strlen($title) < 2 || mb_strlen($text) < 2) {
            $this->backWithErrors(['title' => '标题或内容不合法']);
        }

        // 违禁词：命中即禁止发布
        self::guardForbidden($title . ' ' . $text);
        $forumId = Request::int('forum_id', (int)$thread['forum_id']);
        $forum = Forum::find($forumId);
        $forceAnon = $forum && (int)($forum['force_anonymous'] ?? 0) === 1;
        // 帖子标记：沿用已有标记，提交的值必须在版块允许范围内且用户组可用
        $markId = Request::int('mark_id', (int)($thread['mark_id'] ?? 0));
        if ($markId > 0 && !Thread::validMarkForForum($markId, $forumId, $user)) {
            $markId = (int)($thread['mark_id'] ?? 0);
        }
        $base = [
            'title' => $title,
            'mark_id' => $markId,
            'anonymous' => ($forceAnon || Request::bool('anonymous')) ? 1 : 0,
            'content' => Content::renderMentions(Content::highlight(Content::lazyImages($html))),
            'content_text' => $text,
            'forum_id' => $forumId,
            'paid_price' => max(0, (float)Request::post('paid_price', 0)),
            'paid_content' => trim((string)Request::post('paid_content', '')),
        ] + self::mdFields('threads', $md, $format) + self::licenseFields('threads') + self::titleFields('threads');
        try {
            // 记录编辑痕迹（前台帖子正文上方显示"XX 编辑于 …"）
            Thread::update($id, $base + [
                'edited_at' => date('Y-m-d H:i:s'),
                'edited_by' => (int)$user['id'],
                'edited_count' => (int)($thread['edited_count'] ?? 0) + 1,
            ]);
        } catch (\Throwable $e) {
            // 表结构尚未升级（缺少 edited_* 字段）时回退，不影响正常编辑
            Thread::update($id, $base);
        }
        Database::update('posts', [
            'content' => Content::renderMentions(Content::highlight(Content::lazyImages($html))),
            'content_text' => $text,
        ], 'thread_id = ? AND is_first = 1', ['tid' => $id]);

        $tagNames = array_filter(array_map('trim', explode(',', (string)Request::post('tags', ''))));
        $allowCreateTag = (int)Settings::get('allow_user_tag', 1) === 1 || \App\Core\Auth::isAdmin();
        $tagIds = Tag::resolve(array_slice($tagNames, 0, (int)Settings::get('max_tags', 5)), $allowCreateTag, \App\Core\Auth::isAdmin());
        Thread::setTags($id, $tagIds);
        Content::bindAttachments($html, $id, (int)$user['id']);
        Database::delete('drafts', 'user_id = ? AND thread_id = ?', ['uid' => (int)$user['id'], 'tid' => $id]);

        // @ 提及通知：只对本次新增的提及发，避免每次编辑都重复打扰
        if ((int)$thread['status'] === 1) {
            Content::mentions(
                $text,
                (int)$user['id'],
                'thread',
                $id,
                url('thread/' . $id),
                Content::mentionedNames((string)($thread['content_text'] ?? ''))
            );
        }

        Session::flash('success', '已保存');
        \redirect('thread/' . $id);
    }

    /**
     * 列表「更多」快捷操作（管理员）
     */
    public function quickOptions(int $id): void
    {
        $this->requireLogin();
        if (!\App\Core\Auth::isAdmin()) {
            $this->fail('没有权限');
        }
        $thread = Thread::find($id);
        if (!$thread) {
            $this->fail('主题不存在');
        }
        $forums = [];
        foreach (Forum::options(false) as $fid => $label) {
            $forums[] = ['id' => (int)$fid, 'label' => (string)$label];
        }
        $tags = [];
        foreach (Tag::all() as $tg) {
            $tags[] = ['id' => (int)$tg['id'], 'name' => (string)$tg['name'], 'color' => (string)($tg['color'] ?? '')];
        }
        $current = [];
        foreach (Thread::tags($id) as $tg) {
            $current[] = (string)$tg['name'];
        }
        $this->json([
            'forums' => $forums,
            'tags' => $tags,
            'forum_id' => (int)$thread['forum_id'],
            'tags_text' => implode(',', $current),
        ]);
    }

    public function quick(int $id): void
    {
        $this->requireLogin();
        if (!\App\Core\Auth::isAdmin()) {
            $this->fail('没有权限');
        }
        $thread = Thread::find($id);
        if (!$thread) {
            $this->fail('主题不存在');
        }
        $action = (string)Request::post('action', '');
        if ($action === 'color') {
            $color = trim((string)Request::post('title_color', ''));
            if ($color !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
                $this->fail('颜色格式不正确');
            }
            Thread::update($id, ['title_color' => strtolower($color)]);
            $this->success(null, '标题颜色已更新');
        }
        if ($action === 'hide') {
            Thread::update($id, ['status' => 0]);
            Forum::syncStats((int)$thread['forum_id']);
            $this->success(null, '主题已隐藏');
        }
        if ($action === 'move') {
            $forumId = Request::int('forum_id');
            $forum = Forum::find($forumId);
            if (!$forum) {
                $this->fail('目标板块不存在');
            }
            Thread::update($id, ['forum_id' => $forumId]);
            Forum::syncStats((int)$thread['forum_id']);
            Forum::syncStats($forumId);
            $this->success(null, '主题已移动');
        }
        if ($action === 'tags') {
            $names = array_filter(array_map('trim', explode(',', (string)Request::post('tags', ''))));
            $tagIds = Tag::resolve(array_slice($names, 0, 20), true);
            Thread::setTags($id, $tagIds);
            $this->success(null, '标签已更新');
        }
        $this->fail('未知操作');
    }

    public function reply(int $id): void
    {
        $this->requireLogin();
        $thread = Thread::find($id);
        if (!$thread) {
            \App\Core\Router::notFound();
            exit;
        }
        if ((int)$thread['is_closed']) {
            $this->fail('该帖已关闭，无法回复');
        }
        $user = $this->user();
        $forum = Forum::find((int)$thread['forum_id']);
        if (!Forum::canPost($forum, $user)) {
            $this->fail('没有回复权限');
        }
        [$html, $text, $md, $format] = self::readContent();
        if (mb_strlen($text) < 1) {
            $this->fail('回复内容不能为空');
        }
        // 违禁词：命中即禁止发布
        self::guardForbidden($text);
        $status = (int)Settings::get('thread_audit', 0) ? 0 : 1;

        // 楼中楼：reply_to 可能指向主楼层，也可能指向另一条子回复（对回复的回复）
        $replyTo = max(0, Request::int('reply_to'));
        $replyRoot = 0;
        $replyToName = '';
        if ($replyTo > 0) {
            $target = Post::find($replyTo);
            if (!$target || (int)$target['thread_id'] !== $id || (int)$target['status'] === 2) {
                $replyTo = 0;
            } else {
                // 目标本身就是子回复时，取它所属的主楼层作为折叠挂载点
                $targetRoot = (int)($target['reply_root'] ?? 0);
                if ($targetRoot > 0) {
                    $replyRoot = $targetRoot;
                } elseif ((int)$target['reply_to'] > 0) {
                    $replyRoot = (int)$target['reply_to'];
                } elseif ((int)($target['is_first'] ?? 0) === 0) {
                    $replyRoot = (int)$target['id'];
                }
                $targetName = trim((string)($target['nickname'] ?? '')) !== ''
                    ? (string)$target['nickname']
                    : (string)($target['username'] ?? '');
                $replyToName = mb_substr($targetName, 0, 80);
            }
        }

        $postId = Post::create([
            'thread_id' => $id,
            'user_id' => (int)$user['id'],
            'username' => (string)$user['username'],
            'content' => Content::renderMentions(Content::highlight(Content::lazyImages($html))),
            'content_text' => $text,
            'status' => $status,
            'anonymous' => ((int)($forum['force_anonymous'] ?? 0) === 1 || Request::bool('anonymous')) ? 1 : 0,
            'reply_to' => $replyTo,
            'reply_root' => $replyRoot,
            'reply_to_name' => $replyToName,
        ] + self::mdFields('posts', $md, $format));

        $postLink = url('thread/' . $id . '#post-' . $postId);
        // 待审核回复不通知任何人（点进去看不到内容）
        if ($status === 1) {
            Content::mentions($text, (int)$user['id'], 'post', $postId, $postLink);
            $notified = [];
            if ((int)$thread['user_id'] !== (int)$user['id']) {
                Notification::safe((int)$thread['user_id'], 'reply', '你的帖子有了新回复',
                    mb_substr($text, 0, 60), $postLink, (int)$user['id']);
                $notified[(int)$thread['user_id']] = true;
            }
            if ($replyTo > 0) {
                $p = Post::find($replyTo);
                // 楼层作者就是帖主时不重复发第二条
                if ($p && !isset($notified[(int)$p['user_id']])) {
                    $isSubReply = $replyRoot > 0;
                    Notification::safe(
                        (int)$p['user_id'],
                        'reply',
                        $isSubReply ? '有人回复了你的评论' : '有人回复了你的楼层',
                        mb_substr($text, 0, 60),
                        $postLink,
                        (int)$user['id']
                    );
                }
            }
        } else {
            // 待审核回复：通知管理员处理
            $authorName = trim((string)($user['nickname'] ?? '')) !== '' ? (string)$user['nickname'] : (string)$user['username'];
            Notification::notifyAdmins(
                'audit',
                '有新的回复待审核',
                mb_substr($text, 0, 60) . ' · ' . $authorName . ' · ' . mb_substr((string)$thread['title'], 0, 30),
                admin_url('posts'),
                (int)$user['id']
            );
        }

        Currency::reward((int)$user['id'], 'post');
        Level::addExp((int)$user['id'], Level::EXP_POST);
        Stats::clearCache();

        $target = 'thread/' . $id . '#post-' . $postId;
        // 异步提交返回 JSON；普通表单提交则提示后跳回帖子页，避免页面直接显示 JSON
        if (Request::isAjax()) {
            $this->success(['post_id' => $postId, 'url' => url($target)], '回复成功');
        }
        if ($status === 0) {
            Session::flash('success', '回复成功，等待管理员审核');
        } else {
            Session::flash('success', '回复成功');
        }
        \redirect($target);
    }

    public function delete(int $id): void
    {
        $this->requireLogin();
        $thread = Thread::find($id);
        if (!$thread) {
            $this->fail('帖子不存在');
        }
        $user = $this->user();
        if ((int)$thread['user_id'] !== (int)$user['id'] && !\App\Core\Auth::isAdmin()) {
            $this->fail('无权删除');
        }
        // 一律软删除（进回收站），只有后台回收站的「彻底删除」才物理删除
        Thread::softDelete($id, (int)$user['id']);
        Stats::clearCache();
        // 帖子已删除（移入回收站），非 Ajax 提交时跳回首页（否则会停在已失效的详情页）
        if (!Request::isAjax()) {
            Session::flash('success', '已移入回收站，可在回收站恢复');
            \redirect('trash');
        }
        $this->success(null, '已移入回收站');
    }

    /**
     * 回收站：列出已删除（status = 2）的帖子
     *
     * 普通用户只看到"自己删的"（deleted_by = 自己），管理员/版主处理的内容
     * 只有管理员/版主能看到并可恢复，避免作者把管理员下架的帖子一键恢复上线。
     */
    public function trash(): string
    {
        $this->requireLogin();
        $user = $this->user();
        $isMod = \App\Core\Auth::isModerator();
        $forumId = Request::int('forum', 0);
        $where = 't.status = 2';
        $params = [];
        if (!$isMod) {
            // 只列出自己删的：deleted_by = 本人（结构未升级时退化为 user_id = 本人）
            $where .= ' AND t.user_id = ?';
            $params[] = (int)$user['id'];
            if (\App\Core\Schema::hasColumn('threads', 'deleted_by')) {
                $where .= ' AND (t.deleted_by = 0 OR t.deleted_by = ?)';
                $params[] = (int)$user['id'];
            }
        }
        if ($forumId > 0) {
            $where .= ' AND t.forum_id = ?';
            $params[] = $forumId;
        }
        $rows = Database::fetchAll(
            'SELECT t.id, t.title, t.forum_id, t.user_id, t.username, t.created_at,'
            . ' t.deleted_by, t.deleted_at, f.name AS forum_name'
            . ' FROM ' . Database::table('threads') . ' t'
            . ' LEFT JOIN ' . Database::table('forums') . ' f ON f.id = t.forum_id'
            . ' WHERE ' . $where . ' ORDER BY t.id DESC LIMIT 200',
            $params
        );

        // 回复回收站：本人在帖子里被删的楼层（进回收站的），可自助恢复
        $postWhere = 'p.status = 2 AND p.is_first = 0 AND p.user_id = ?';
        $postParams = [(int)$user['id']];
        if (\App\Core\Schema::hasColumn('posts', 'deleted_by')) {
            $postWhere .= ' AND (p.deleted_by = 0 OR p.deleted_by = ?)';
            $postParams[] = (int)$user['id'];
        }
        $posts = Database::fetchAll(
            'SELECT p.id, p.thread_id, p.content_text, p.created_at, p.deleted_at,'
            . ' t.title AS thread_title'
            . ' FROM ' . Database::table('posts') . ' p'
            . ' LEFT JOIN ' . Database::table('threads') . ' t ON t.id = p.thread_id'
            . ' WHERE ' . $postWhere . ' ORDER BY p.id DESC LIMIT 200',
            $postParams
        );

        return $this->render('thread/trash', [
            'title' => L('回收站'),
            'threads' => $rows,
            'posts' => $posts,
            'is_moderator' => $isMod,
        ]);
    }

    public function trashRestore(int $id): void
    {
        $this->requireLogin();
        $thread = Thread::find($id);
        if (!$thread || (int)$thread['status'] !== 2) {
            $this->fail('帖子不存在或不在回收站');
        }
        $user = $this->user();
        $isStaff = \App\Core\Auth::isModerator();
        // 关键：管理员处理的内容，作者不能自己恢复
        if (!Thread::canRestoreBy($thread, (int)$user['id'], $isStaff)) {
            $this->fail('该帖子是管理员处理的，需要联系管理员恢复');
        }
        Thread::restore($id);
        Stats::clearCache();
        if (!Request::isAjax()) {
            Session::flash('success', '已恢复');
            \redirect('trash');
        }
        $this->success(null, '已恢复');
    }

    /**
     * 回收站：恢复自己被删的回复
     */
    public function trashRestorePost(int $id): void
    {
        $this->requireLogin();
        $post = Post::find($id);
        if (!$post || (int)$post['status'] !== 2) {
            $this->fail('回复不存在或不在回收站');
        }
        $user = $this->user();
        $isStaff = \App\Core\Auth::isModerator();
        if (!Post::canRestoreBy($post, (int)$user['id'], $isStaff)) {
            $this->fail('该回复是管理员处理的，需要联系管理员恢复');
        }
        // 主题本身还在回收站时不允许单独恢复楼层
        $thread = Thread::find((int)$post['thread_id']);
        if (!$thread || (int)$thread['status'] === 2) {
            $this->fail('原帖已删除，无法恢复该回复');
        }
        Post::restore($id);
        if (!Request::isAjax()) {
            Session::flash('success', '回复已恢复');
            \redirect('trash');
        }
        $this->success(null, '回复已恢复');
    }

    /** 购买帖子付费面板 */
    public function buyPaid(int $id): void
    {
        $this->requireLogin();
        $thread = Thread::find($id);
        if (!$thread) {
            $this->back('帖子不存在');
        }
        $price = (float)($thread['paid_price'] ?? 0);
        $content = trim((string)($thread['paid_content'] ?? ''));
        if ($price <= 0 || $content === '') {
            $this->back('该帖子没有付费内容');
        }
        $user = $this->user();
        if ((int)$thread['user_id'] === (int)$user['id'] || \App\Core\Auth::isModerator()) {
            \redirect('thread/' . $id);
        }
        $already = (bool)Database::value(
            'SELECT id FROM ' . Database::table('thread_purchases') . ' WHERE user_id = ? AND thread_id = ?',
            [(int)$user['id'], $id]
        );
        if ($already) {
            $this->back('你已经购买过了');
        }
        if ((float)$user['money'] < $price) {
            $this->back('余额不足');
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $dec = Database::query(
                'UPDATE ' . Database::table('users') . ' SET money = money - ? WHERE id = ? AND money >= ?',
                [$price, (int)$user['id'], $price]
            );
            if ($dec->rowCount() < 1) {
                throw new \RuntimeException('余额不足');
            }
            Database::insert('thread_purchases', [
                'user_id' => (int)$user['id'],
                'thread_id' => $id,
                'amount' => $price,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            $pdo->commit();
            // 作者分成（与付费附件一致：90%）+ 站内通知
            $authorId = (int)$thread['user_id'];
            if ($authorId > 0) {
                Currency::change($authorId, $price * 0.9, 'other', '帖子付费内容售出：' . mb_substr((string)$thread['title'], 0, 60), $id);
                Notification::safe(
                    $authorId,
                    'purchase',
                    '你的付费内容被购买',
                    '「' . mb_substr((string)$thread['title'], 0, 50) . '」被购买，收入 ' . money($price * 0.9),
                    url('thread/' . $id),
                    (int)$user['id']
                );
            }
        } catch (\Throwable $e) {
            $pdo->rollBack();
            $this->back($e->getMessage() ?: '购买失败');
        }
        \App\Core\Session::flash('success', '购买成功');
        \redirect('thread/' . $id . '#paid-panel');
    }

    public function deletePost(int $id): void
    {
        $this->requireLogin();
        $post = Post::find($id);
        if (!$post) {
            $this->fail('回复不存在');
        }
        $user = $this->user();
        $thread = Thread::find((int)$post['thread_id']);
        $isOwner = (int)$post['user_id'] === (int)$user['id'];
        $isThreadOwner = $thread && (int)$thread['user_id'] === (int)$user['id'];
        if (!$isOwner && !$isThreadOwner && !\App\Core\Auth::isAdmin()) {
            $this->fail('无权删除');
        }
        // 一律软删除（进回收站）；首楼删除等价于整帖进回收站
        if ((int)$post['is_first'] === 1) {
            Post::softDelete($id, (int)$user['id']);
            Thread::softDelete((int)$post['thread_id'], (int)$user['id']);
            $back = 'trash';
        } else {
            Post::softDelete($id, (int)$user['id']);
            $back = 'thread/' . (int)$post['thread_id'];
        }
        Stats::clearCache();
        if (!Request::isAjax()) {
            Session::flash('success', '已移入回收站');
            \redirect($back);
        }
        $this->success(null, '已移入回收站');
    }

    /**
     * 举报主题：POST /thread/{id}/report
     */
    public function report(int $id): void
    {
        $this->doReport('thread', $id);
    }

    /**
     * 举报楼层 / 楼中楼子回复：POST /post/{id}/report
     */
    public function reportPost(int $id): void
    {
        $this->doReport('post', $id);
    }

    /**
     * 举报用户：POST /user/{id}/report
     */
    public function reportUser(int $id): void
    {
        $this->doReport('user', $id);
    }

    /**
     * 举报说说：POST /say/{id}/report
     */
    public function reportSay(int $id): void
    {
        $this->doReport('say', $id);
    }

    /**
     * 提交举报的统一实现
     *
     * 只接受 thread / post 两种类型（由调用方写死），避免前端随便传 target_type 污染举报表。
     */
    private function doReport(string $type, int $id): void
    {
        $this->requireLogin();
        $reason = trim((string)Request::post('reason', ''));
        if ($reason === '') {
            $this->fail('请选择举报原因');
        }
        $uid = (int)$this->userId();

        if ($type === 'thread') {
            $target = Thread::find($id);
            if (!$target || (int)$target['status'] === 2) {
                $this->fail('帖子不存在或已删除');
            }
            if ((int)$target['user_id'] === $uid) {
                $this->fail('不能举报自己的帖子');
            }
        } elseif ($type === 'user') {
            $target = \App\Models\User::find($id);
            if (!$target) {
                $this->fail('用户不存在');
            }
            if ((int)$id === $uid) {
                $this->fail('不能举报自己');
            }
            // 只有"被举报人"是管理员/版主时不可举报，与举报人身份无关
            if ((int)($target['is_admin'] ?? 0) === 1 || in_array((int)($target['group_id'] ?? 0), [1, 2], true)) {
                $this->fail('该用户不可举报');
            }
        } elseif ($type === 'say') {
            $target = \App\Models\Say::find($id);
            if (!$target || (int)($target['status'] ?? 1) !== 1) {
                $this->fail('说说不存在或已删除');
            }
            if ((int)$target['user_id'] === $uid) {
                $this->fail('不能举报自己的说说');
            }
        } else {
            $target = Post::find($id);
            if (!$target || (int)$target['status'] === 2) {
                $this->fail('回复不存在或已删除');
            }
            if ((int)$target['user_id'] === $uid) {
                $this->fail('不能举报自己的回复');
            }
        }

        $rid = \App\Models\Report::create($uid, $type, $id, $reason, (string)Request::post('detail', ''));
        if ($rid === 0) {
            $this->fail('你已经举报过了，管理员正在处理');
        }
        $this->success(null, '举报已提交，感谢你的反馈');
    }

    /**
     * 自动保存草稿
     */
    public function saveDraft(): void
    {
        $this->requireLogin();
        $uid = (int)$this->userId();
        $threadId = Request::int('thread_id');
        $forumId = Request::int('forum_id');
        $title = (string)Request::post('title', '');
        $content = (string)Request::post('content', '');
        if ($title === '' && $content === '') {
            $this->fail('内容为空');
        }
        $exists = Database::fetch(
            'SELECT id FROM ' . Database::table('drafts') . ' WHERE user_id = ? AND thread_id = ? AND forum_id = ?',
            [$uid, $threadId, $forumId]
        );
        if ($exists) {
            Database::update('drafts', ['title' => $title, 'content' => $content, 'tags' => (string)Request::post('tags', '')],
                'id = ?', ['id' => $exists['id']]);
            $this->success(['id' => $exists['id']], '草稿已更新');
        }
        $id = Database::insert('drafts', [
            'user_id' => $uid, 'thread_id' => $threadId, 'forum_id' => $forumId,
            'title' => $title, 'content' => $content, 'tags' => (string)Request::post('tags', ''),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $this->success(['id' => $id], '草稿已保存');
    }
}
