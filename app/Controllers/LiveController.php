<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Settings;
use App\Core\View;
use App\Models\Forum;
use App\Models\Like;
use App\Models\Notification;
use App\Models\Post;
use App\Models\Thread;

/**
 * 准实时增量接口（短轮询）
 *
 * 设计目标：不整页刷新，只返回"变化了什么"，由前端局部更新 DOM。
 * - scope=thread：帖子详情页的新回复 + 楼层点赞数 + 主题统计
 * - scope=list  ：帖子列表页的新帖 + 已列出帖子的计数变化
 * - scope=counters：全局未读角标（与 ApiController::counters 一致，集中在此便于前端单次请求）
 *
 * 所有输出一律 JSON；无变化则返回 changed=0 的极小响应，尽量省流量。
 */
class LiveController extends BaseController
{
    protected function success($data = null, string $msg = '操作成功'): void
    {
        Response::success($data, $msg);
    }

    protected function fail(string $msg = '操作失败', $data = null, int $code = 200): void
    {
        Response::fail($msg, $data, $code);
    }

    /**
     * 统一入口：GET /api/live?scope=...
     */
    public function index(): void
    {
        $scope = (string)Request::get('scope', '');
        $uid = $this->userId();

        $data = ['scope' => $scope, 'counters' => $this->counters($uid)];

        switch ($scope) {
            case 'thread':
                $data = array_merge($data, $this->threadScope($uid));
                break;
            case 'list':
                $data = array_merge($data, $this->listScope($uid));
                break;
            case 'counters':
                // 仅角标，data 里已有
                break;
            default:
                $this->fail('未知的 scope');
                return;
        }
        // 通知增量：任何 scope 都可顺带携带（前端只在登录且有通知入口时传 notif_target）
        $notif = $this->notificationsScope($uid);
        if ($notif !== null) {
            $data['notifications'] = $notif;
        }
        $this->success($data);
    }

    /* ==================== 帖子详情页 ==================== */

    private function threadScope(int $uid): array
    {
        $threadId = Request::int('thread_id');
        if ($threadId <= 0) {
            return ['changed' => 0];
        }
        $thread = Thread::detail($threadId);
        if (!$thread || (int)$thread['status'] === 2) {
            return ['changed' => 0, 'gone' => 1];
        }
        $user = $this->user();
        $forum = $thread['forum'];
        if ($forum && !Forum::canView($forum, $user)) {
            return ['changed' => 0, 'gone' => 1];
        }
        if ((int)$thread['status'] === 0
            && !($user && ((int)$user['id'] === (int)$thread['user_id'] || Auth::isAdmin()))) {
            return ['changed' => 0, 'gone' => 1];
        }

        $isThreadOwner = $user && (int)$user['id'] === (int)$thread['user_id'];
        $isStaff = Auth::isAdmin() || ($forum && Forum::isModerator($forum, $user));
        $repliesHidden = !empty($forum['private_replies']) && !$isThreadOwner && !$isStaff;

        // 主题统计
        $stats = [
            'replies' => (int)($thread['replies'] ?? 0),
            'likes' => (int)($thread['likes'] ?? 0),
            'views' => (int)($thread['views'] ?? 0),
            'recommends' => (int)($thread['recommends'] ?? 0),
        ];

        // 客户端已有楼层签名：id=>likes 的映射（用于发现点赞数变化 / 删除）
        $known = $this->parseKnown(Request::get('known', ''));
        $maxPostId = $this->maxIntKey(array_keys($known));

        // 知乎式楼中楼：所有新回复都以 .cb-subpost 渲染，实时插入首楼的楼中楼容器。
        $newPosts = [];
        if (!$repliesHidden) {
            // 首楼 id（正文挂载点），新回复统一挂在它下面
            $firstRow = Database::fetch(
                'SELECT id FROM ' . Database::table('posts')
                . ' WHERE thread_id = ? AND status = 1 AND is_first = 1 ORDER BY id ASC LIMIT 1',
                [$threadId]
            );
            $firstId = $firstRow ? (int)$firstRow['id'] : 0;
            // 查 status=1 且 id > 客户端最大回复 id 的所有回复（含原 reply_to=0 的，现在都是楼中楼）
            $newRows = Database::fetchAll(
                'SELECT p.*, u.nickname, u.avatar
                 FROM ' . Database::table('posts') . ' p
                 LEFT JOIN ' . Database::table('users') . ' u ON u.id = p.user_id
                 WHERE p.thread_id = ? AND p.status = 1 AND p.is_first = 0 AND p.id > ?
                 ORDER BY p.id ASC LIMIT 50',
                [$threadId, $maxPostId]
            );
            if ($newRows) {
                $forumAnon = !empty($forum['force_anonymous']);
                $showIdentity = Auth::isAdmin();
                $anonAvatar = avatar_url(['avatar' => '']);
                $canManage = $isStaff;
                // 建全帖昵称映射，用于"回复 @某某"（父回复可能是旧回复，不在 newRows 里）
                $nameById = [];
                $allNames = Database::fetchAll(
                    'SELECT p.id, COALESCE(NULLIF(u.nickname, \'\'), p.username) AS nm'
                    . ' FROM ' . Database::table('posts') . ' p
                     LEFT JOIN ' . Database::table('users') . ' u ON u.id = p.user_id
                     WHERE p.thread_id = ?',
                    [$threadId]
                );
                foreach ($allNames as $nr) {
                    $nameById[(int)$nr['id']] = (string)($nr['nm'] ?? '');
                }
                // depth 映射：父回复的嵌套层级 + 1
                $depthById = [];
                foreach ($allNames as $nr) {
                    $depthById[(int)$nr['id']] = 0;
                }
                $parentRows = Database::fetchAll(
                    'SELECT id, reply_to FROM ' . Database::table('posts') . ' WHERE thread_id = ?',
                    [$threadId]
                );
                $parentOf = [];
                foreach ($parentRows as $pr) {
                    $parentOf[(int)$pr['id']] = (int)($pr['reply_to'] ?? 0);
                }
                $calcDepth = function (int $id) use (&$calcDepth, $parentOf): int {
                    $d = 0;
                    $seen = [];
                    $pid = $parentOf[$id] ?? 0;
                    while ($pid > 0 && !isset($seen[$pid]) && $d < 10) {
                        $seen[$pid] = 1;
                        $d++;
                        $pid = $parentOf[$pid] ?? 0;
                    }
                    return $d;
                };

                foreach ($newRows as $p) {
                    $parentId = (int)($p['reply_to'] ?? 0);
                    $isNested = $parentId > 0 && $parentId !== $firstId && isset($parentOf[$parentId]);
                    $subParent = null;
                    if ($isNested) {
                        $subParent = ['id' => $parentId, 'name' => $nameById[$parentId] ?? ''];
                    }
                    // 挂载点：嵌套回复挂到父回复的 children 容器；顶层挂首楼
                    $mount = $isNested ? $parentId : $firstId;
                    $depth = $isNested ? $calcDepth($parentId) + 1 : 0;
                    $newPosts[] = [
                        'id' => (int)$p['id'],
                        'mount' => $mount,
                        'nested' => $isNested ? 1 : 0,
                        'html' => View::partial('partials/subpost_item', [
                            'sp' => $p,
                            'forumAnon' => $forumAnon,
                            'showIdentity' => $showIdentity,
                            'anonAvatar' => $anonAvatar,
                            'uid' => $uid,
                            'canManage' => $canManage,
                            'likedPosts' => [],
                            'subParent' => $subParent,
                            'depth' => $depth,
                        ]),
                    ];
                }
            }
        }

        // 已列出楼层的点赞数变化 / 被删除
        $changedLikes = [];
        $removedIds = [];
        if ($known) {
            $ids = array_keys($known);
            $in = implode(',', array_fill(0, count($ids), '?'));
            $rows = Database::fetchAll(
                'SELECT id, likes FROM ' . Database::table('posts')
                . ' WHERE id IN (' . $in . ') AND status = 1',
                $ids
            );
            $live = [];
            foreach ($rows as $r) {
                $live[(int)$r['id']] = (int)$r['likes'];
            }
            foreach ($known as $id => $meta) {
                if (!isset($live[$id])) {
                    // 楼中楼不属于主楼层列表，不能据此判定删除；仅当该 id 曾作为主楼层且整帖都查不到时才算删除
                    continue;
                } elseif ($live[$id] !== $meta['likes']) {
                    $changedLikes[(string)$id] = $live[$id];
                }
            }
            // 删除检测：知乎模式下页面只显示首楼 + 楼中楼，
            // 只要某 id 在本帖 posts 表里已不存在，就是被删了（无论 reply_to 值）。
            if ($known) {
                $in = implode(',', array_fill(0, count($known), '?'));
                $existing = Database::fetchAll(
                    'SELECT id FROM ' . Database::table('posts')
                    . ' WHERE status = 1 AND id IN (' . $in . ')',
                    array_keys($known)
                );
                $existIds = [];
                foreach ($existing as $r) { $existIds[(int)$r['id']] = true; }
                foreach ($known as $id => $meta) {
                    if (!isset($existIds[(int)$id])) { $removedIds[] = $id; }
                }
            }
        }

        // 知乎式楼中楼：页面上只有首楼有 .cb-subposts，统计它的回复总数。
        // 所有 is_first=0 的回复（含 reply_to=0）都算首楼的子回复。
        $subCounts = [];
        if ($known && !$repliesHidden) {
            $firstRow = Database::fetch(
                'SELECT id FROM ' . Database::table('posts')
                . ' WHERE thread_id = ? AND status = 1 AND is_first = 1 ORDER BY id ASC LIMIT 1',
                [$threadId]
            );
            $firstId = $firstRow ? (int)$firstRow['id'] : 0;
            if ($firstId > 0 && isset($known[$firstId])) {
                $now = (int)Database::value(
                    'SELECT COUNT(*) FROM ' . Database::table('posts')
                    . ' WHERE thread_id = ? AND status = 1 AND is_first = 0',
                    [$threadId], 0
                );
                if ($now !== (int)($known[$firstId]['sub'] ?? 0)) {
                    $subCounts[(string)$firstId] = $now;
                }
            }
        }

        $changed = !empty($newPosts) || !empty($changedLikes) || !empty($removedIds) || !empty($subCounts);
        return [
            'changed' => $changed ? 1 : 0,
            'thread_id' => $threadId,
            'stats' => $stats,
            'new_posts' => $newPosts,
            'like_changes' => $changedLikes,
            'removed_ids' => $removedIds,
            'sub_counts' => $subCounts,
        ];
    }

    /* ==================== 帖子列表页 ==================== */

    private function listScope(int $uid): array
    {
        $forumId = Request::int('forum_id');
        $page = max(1, Request::int('page', 1));
        $perPage = max(5, Request::int('per_page', (int)Settings::get('threads_per_page', 20)));
        $existing = $this->parseIdList(Request::get('ids', ''));

        // 直接复用前台页面的 tab 解析，保证接口查询条件与当前页面完全一致
        $tabRes = $this->resolveTab();
        $positive = '';
        if (in_array($tabRes['tab'], ['default', 'replies'], true)) {
            $positive = 'replies';
        } elseif ($tabRes['tab'] === 'rank') {
            $positive = $tabRes['order'];
        }
        $opt = [
            'forum_id' => $forumId,
            'page' => $page,
            'per_page' => $perPage,
            'order' => $tabRes['order'],
            'status' => 1,
            'positive' => $positive,
            'essence' => (int)$tabRes['essence'],
            'mark_id' => (int)$tabRes['mark_id'],
            'digest' => (int)$tabRes['digest'],
            'recommend_kind' => (int)$tabRes['recommend_kind'],
        ];
        if (!empty($tabRes['user_id'])) { $opt['user_id'] = (int)$tabRes['user_id']; }
        if ($forumId > 0) { $opt['exclude_announce'] = 1; }
        $result = Thread::list($opt);
        $items = $result['items'] ?? [];

        // 新增主题：当前页里客户端还没有的（仅第一页把新帖插到顶部，翻页后只同步计数）
        $newThreads = [];
        if ($page === 1) {
            foreach ($items as $t) {
                if (!in_array((int)$t['id'], $existing, true)) {
                    $newThreads[] = $t;
                }
            }
        }

        // 已列出主题的计数变化（只比较列表真切展示的 回复数 / 浏览数）
        $countChanges = [];
        if ($existing) {
            $in = implode(',', array_fill(0, count($existing), '?'));
            $rows = Database::fetchAll(
                'SELECT id, replies, views FROM ' . Database::table('threads')
                . ' WHERE id IN (' . $in . ') AND status = 1',
                $existing
            );
            $knownCounts = $this->parseKnownCounts(Request::get('counts', ''));
            foreach ($rows as $r) {
                $id = (int)$r['id'];
                $liveReplies = (int)$r['replies'];
                $liveViews = (int)$r['views'];
                $known = $knownCounts[$id] ?? null;
                $diff = false;
                if ($known === null) {
                    $diff = true;
                } else {
                    $parts = explode(',', $known, 2);
                    if ((int)($parts[0] ?? '0') !== $liveReplies) { $diff = true; }
                    elseif (isset($parts[1]) && $parts[1] !== '' && (int)$parts[1] !== $liveViews) { $diff = true; }
                }
                if ($diff) {
                    $countChanges[(string)$id] = [
                        'replies' => $liveReplies,
                        'views' => $liveViews,
                    ];
                }
            }
        }

        // 新主题渲染成与列表一致的 HTML（复用同一 partial）
        $newHtml = '';
        if ($newThreads) {
            $compact = (int)Settings::get('list_compact', 0) === 1;
            $newHtml = View::partial('partials/thread_list', [
                'threads' => $newThreads,
                'marks' => Thread::marks(),
                'boxed' => false,
                'compact' => $compact,
                'current_user' => $this->user(),
                'live' => true,
            ]);
        }

        $changed = !empty($newThreads) || !empty($countChanges);
        return [
            'changed' => $changed ? 1 : 0,
            'new_html' => $newHtml,
            'new_ids' => array_map(static fn($t) => (int)$t['id'], $newThreads),
            'count_changes' => $countChanges,
        ];
    }

    /* ==================== 通知（下拉 + 通知中心） ==================== */

    /**
     * 通知增量：客户端带 notif_target=menu|page 时返回
     * - changed=0：签名一致，仅回传当前未读数
     * - changed=1：HTML 片段 + 新签名；new_count 表示比客户端已知最大 id 多出的新通知条数
     */
    private function notificationsScope(int $uid): ?array
    {
        if ($uid <= 0) {
            return null;
        }
        $target = (string)Request::get('notif_target', '');
        if ($target !== 'menu' && $target !== 'page') {
            return null;
        }
        $clientSig = (string)Request::get('notif_sig', '');
        $clientMax = Request::int('notif_max', 0);
        $force = Request::int('notif_force') === 1;
        $unreadCount = Notification::unreadCount($uid);

        if ($target === 'menu') {
            $filterKey = 'unread-menu';
            $limit = 8;
            $unreadOnly = true;
        } else {
            $filterKey = (string)Request::get('notif_filter', 'all') === 'unread' ? 'unread' : 'all';
            $limit = 20;
            $unreadOnly = $filterKey === 'unread';
        }

        $sig = Notification::stateSignature($uid, $filterKey, $limit);
        if (!$force && $clientSig !== '' && $clientSig === $sig) {
            return ['changed' => 0, 'sig' => $sig, 'count' => $unreadCount];
        }

        $res = Notification::list($uid, 1, $limit, $unreadOnly ? true : null);
        $items = $res['items'];
        $newCount = 0;
        $maxId = $clientMax;
        foreach ($items as $n) {
            $nid = (int)$n['id'];
            if ($nid > $maxId) {
                $maxId = $nid;
            }
            if ($clientMax > 0 && $nid > $clientMax) {
                $newCount++;
            }
        }

        $html = View::partial(
            $target === 'menu' ? 'partials/notification_menu_items' : 'partials/notification_list_items',
            ['items' => $items]
        );

        return [
            'changed' => 1,
            'html' => $html,
            'sig' => $sig,
            'count' => $unreadCount,
            'total' => (int)($res['total'] ?? count($items)),
            'new_count' => $newCount,
            'max_id' => $maxId,
        ];
    }

    /* ==================== 工具 ==================== */

    private function counters(int $uid): array
    {
        $pm = $uid ? \App\Models\Message::unreadTotal($uid) : 0;
        $grp = 0;
        if ($uid && \App\Models\ChatGroup::installed()) {
            try { $grp = \App\Models\ChatGroup::unreadTotal($uid); } catch (\Throwable $e) { $grp = 0; }
        }
        return [
            'notifications' => $uid ? Notification::unreadCount($uid) : 0,
            'messages' => $pm + $grp,
            'messages_pm' => $pm,
            'messages_group' => $grp,
            'shop_im' => $uid ? \App\Models\ShopIm::unreadTotal($uid) : 0,
        ];
    }

    /** 解析 "id:likes:subCount,..." 为 [id => ['likes'=>int,'sub'=>int]] */
    private function parseKnown(string $raw): array
    {
        $out = [];
        foreach (explode(',', $raw) as $seg) {
            if (strpos($seg, ':') === false) { continue; }
            $parts = explode(':', $seg);
            $id = (int)$parts[0];
            if ($id > 0) {
                $out[$id] = [
                    'likes' => (int)($parts[1] ?? 0),
                    'sub' => (int)($parts[2] ?? 0),
                ];
            }
        }
        return $out;
    }

    /** 解析逗号分隔的整数 id 列表 */
    private function parseIdList(string $raw): array
    {
        $out = [];
        foreach (explode(',', $raw) as $seg) {
            $id = (int)$seg;
            if ($id > 0) { $out[] = $id; }
        }
        return array_values(array_unique($out));
    }

    /** 解析 "id=replies,likes,views;id=..." 为 [id => sig] */
    private function parseKnownCounts(string $raw): array
    {
        $out = [];
        foreach (explode(';', $raw) as $seg) {
            if (strpos($seg, '=') === false) { continue; }
            [$id, $sig] = explode('=', $seg, 2);
            $id = (int)$id;
            if ($id > 0) { $out[$id] = $sig; }
        }
        return $out;
    }

    private function maxIntKey(array $keys): int
    {
        $max = 0;
        foreach ($keys as $k) {
            $k = (int)$k;
            if ($k > $max) { $max = $k; }
        }
        return $max;
    }
}
