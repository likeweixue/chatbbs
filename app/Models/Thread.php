<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class Thread
{
    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM ' . Database::table('threads') . ' WHERE id = ?', [$id]);
    }

    public static function detail(int $id): ?array
    {
        $t = self::find($id);
        if (!$t) {
            return null;
        }
        $t['user'] = User::withMeta(User::find((int)$t['user_id']));
        $t['forum'] = Forum::find((int)$t['forum_id']);
        $t['tags'] = self::tags($id);
        $t['mark'] = (int)$t['mark_id'] > 0
            ? Database::fetch('SELECT * FROM ' . Database::table('thread_marks') . ' WHERE id = ?', [$t['mark_id']])
            : null;
        return $t;
    }

    public static function tags(int $threadId): array
    {
        return Database::fetchAll(
            'SELECT t.* FROM ' . Database::table('thread_tags') . ' tt
             JOIN ' . Database::table('tags') . ' t ON t.id = tt.tag_id
             WHERE tt.thread_id = ? ORDER BY t.hot DESC',
            [$threadId]
        );
    }

    /**
     * 帖子列表
     */
    public static function list(array $opt = []): array
    {
        $forumId = (int)($opt['forum_id'] ?? 0);
        $userId = (int)($opt['user_id'] ?? 0);
        $tagId = (int)($opt['tag_id'] ?? 0);
        $keyword = (string)($opt['keyword'] ?? '');
        $status = $opt['status'] ?? 1;
        $page = max(1, (int)($opt['page'] ?? 1));
        $perPage = (int)($opt['per_page'] ?? 20);
        $order = (string)($opt['order'] ?? 'default');
        $essence = (int)($opt['essence'] ?? 0);
        $recommend = (int)($opt['recommend'] ?? 0);
        $recommendKind = (int)($opt['recommend_kind'] ?? 0);
        $markId = (int)($opt['mark_id'] ?? 0);
        $digest = (int)($opt['digest'] ?? 0);
        $announce = (int)($opt['announce'] ?? 0);
        $excludeAnnounce = (int)($opt['exclude_announce'] ?? 0);
        $positive = (string)($opt['positive'] ?? '');

        $where = 't.status = ?';
        $params = [$status];

        if ($forumId > 0) {
            $where .= ' AND t.forum_id = ?';
            $params[] = $forumId;
        }
        if ($userId > 0) {
            $where .= ' AND t.user_id = ?';
            $params[] = $userId;
        }
        if ($tagId > 0) {
            $where .= ' AND EXISTS (SELECT 1 FROM ' . Database::table('thread_tags') . ' tt WHERE tt.thread_id = t.id AND tt.tag_id = ?)';
            $params[] = $tagId;
        }
        if ($keyword !== '') {
            $where .= ' AND (t.title LIKE ? OR t.content_text LIKE ?)';
            $params[] = '%' . $keyword . '%';
            $params[] = '%' . $keyword . '%';
        }
        if ($essence) {
            $where .= ' AND t.is_essence = 1';
        }
        if ($announce) {
            $where .= ' AND t.forum_id IN (SELECT af.id FROM ' . Database::table('forums') . " af WHERE af.slug = 'notice' OR af.name LIKE '%公告%')";
        }
        if ($excludeAnnounce) {
            $where .= ' AND t.is_announce = 0';
        }
        if ($recommendKind === 1 || $recommendKind === -1) {
            $where .= ' AND EXISTS (SELECT 1 FROM ' . Database::table('recommendations') . ' rec WHERE rec.thread_id = t.id AND rec.kind = ?)';
            $params[] = $recommendKind;
        } elseif ($recommend) {
            $where .= ' AND t.recommends > 0';
        }
        if ($markId > 0) {
            $where .= ' AND t.mark_id = ?';
            $params[] = $markId;
        }
        if ($digest) {
            $where .= ' AND t.is_digest = 1';
        }
        // 排行榜 / 最新回复只展示真正有对应数据的主题，0 回复 / 0 赞 / 0 浏览不占位
        if ($positive === 'replies') {
            // 置顶帖即使暂时没有回复，也继续出现在最新回复页
            $where .= ' AND (t.replies > 0 OR t.is_top = 1)';
        } elseif ($positive === 'likes') {
            $where .= ' AND t.likes > 0';
        } elseif ($positive === 'views') {
            $where .= ' AND t.views > 0';
        }

        $orderBy = match ($order) {
            'new' => 't.is_top DESC, t.is_announce DESC, t.topped_at DESC, t.created_at DESC',
            'hot' => 't.is_top DESC, t.is_announce DESC, t.topped_at DESC, t.views DESC, t.replies DESC',
            'replies' => 't.is_top DESC, t.is_announce DESC, t.topped_at DESC, t.replies DESC, t.last_reply_at DESC',
            'essence' => 't.is_top DESC, t.is_announce DESC, t.topped_at DESC, (t.replies > 0) DESC, t.last_reply_at DESC, t.id DESC',
            default => 't.is_top DESC, t.is_announce DESC, t.topped_at DESC, (t.replies > 0) DESC, t.last_reply_at DESC, t.id DESC',
            'likes' => 't.is_top DESC, t.is_announce DESC, t.topped_at DESC, t.likes DESC, t.replies DESC, t.id DESC',
            'views' => 't.is_top DESC, t.is_announce DESC, t.topped_at DESC, t.views DESC, t.replies DESC, t.id DESC',
        };

        $total = (int)Database::value(
            'SELECT COUNT(*) FROM ' . Database::table('threads') . ' t WHERE ' . $where,
            $params,
            0
        );
        $offset = ($page - 1) * $perPage;
        $sql = 'SELECT t.*, u.nickname, u.avatar, f.name AS forum_name, f.force_anonymous
                FROM ' . Database::table('threads') . ' t
                LEFT JOIN ' . Database::table('users') . ' u ON u.id = t.user_id
                LEFT JOIN ' . Database::table('forums') . ' f ON f.id = t.forum_id
                WHERE ' . $where . ' ORDER BY ' . $orderBy . ' LIMIT ' . $offset . ',' . $perPage;
        $items = Database::fetchAll($sql, $params);
        foreach ($items as &$it) {
            $it['tags'] = self::tags((int)$it['id']);
            $it['is_anonymous'] = ((int)($it['force_anonymous'] ?? 0) === 1 || (int)($it['anonymous'] ?? 0) === 1) ? 1 : 0;
            $it['last_reply_hidden'] = (int)($it['force_anonymous'] ?? 0) === 1 && (string)($it['last_reply_user'] ?? '') !== '' ? 1 : 0;
        }
        return ['total' => $total, 'items' => $items, 'page' => $page, 'per_page' => $perPage];
    }

    public static function create(array $data): int
    {
        $now = date('Y-m-d H:i:s');
        $data = array_merge([
            'status' => 1,
            'created_at' => $now,
            'updated_at' => $now,
            'last_reply_at' => $now,
        ], $data);
        $id = Database::insert('threads', $data);
        Database::insert('posts', [
            'thread_id' => $id,
            'user_id' => $data['user_id'],
            'username' => $data['username'],
            'content' => $data['content'],
            'content_text' => $data['content_text'] ?? '',
            'floor' => 1,
            'is_first' => 1,
            'status' => $data['status'],
            'anonymous' => $data['anonymous'] ?? 0,
            'ip' => client_ip(),
            'created_at' => $now,
        ]);
        Database::query('UPDATE ' . Database::table('users') . ' SET threads = threads + 1 WHERE id = ?', [$data['user_id']]);
        Forum::incrementThreads((int)$data['forum_id']);
        Forum::syncStats((int)$data['forum_id']);
        return $id;
    }

    public static function update(int $id, array $data): int
    {
        return Database::update('threads', self::existing($data), 'id = ?', ['id' => $id]);
    }

    /** 某板块的公告 */
    public static function announcements(int $forumId, int $limit = 10): array
    {
        return Database::fetchAll(
            'SELECT id, title, created_at, username FROM ' . Database::table('threads')
            . ' WHERE forum_id = ? AND is_announce = 1 AND status = 1 ORDER BY id DESC LIMIT ' . (int)$limit,
            [$forumId]
        );
    }

    /**
     * 物理删除（仅后台回收站的「彻底删除」允许调用）
     *
     * 前台作者删除、管理员隐藏/处理举报一律使用 softDelete()。
     */
    public static function delete(int $id): int
    {
        Database::delete('posts', 'thread_id = ?', ['tid' => $id]);
        Database::delete('thread_tags', 'thread_id = ?', ['tid' => $id]);
        Database::delete('likes', 'target_type = ? AND target_id = ?', ['t' => 'thread', 'id' => $id]);
        Database::delete('recommendations', 'thread_id = ?', ['tid' => $id]);
        $t = self::find($id);
        if ($t) {
            Database::query('UPDATE ' . Database::table('users') . ' SET threads = GREATEST(threads-1,0) WHERE id = ?', [$t['user_id']]);
        }
        return Database::delete('threads', 'id = ?', ['id' => $id]);
    }

    /**
     * 软删除：移入回收站（status = 2），并记录是谁删的
     *
     * @param int $operatorId 操作者用户 ID（作者本人 / 管理员 / 版主）
     */
    public static function softDelete(int $id, int $operatorId = 0): int
    {
        $data = ['status' => 2];
        if ($operatorId > 0) {
            $data['deleted_by'] = $operatorId;
            $data['deleted_at'] = date('Y-m-d H:i:s');
        }
        self::markFirstPost($id, 2);
        return self::update($id, self::existing($data));
    }

    /**
     * 从回收站恢复为正常
     */
    public static function restore(int $id): int
    {
        self::markFirstPost($id, 1);
        return self::update($id, self::existing([
            'status' => 1,
            'deleted_by' => 0,
            'deleted_at' => null,
        ]));
    }

    /**
     * 主题首楼（正文）跟随主题状态，保证列表与搜索一致
     */
    private static function markFirstPost(int $threadId, int $status): void
    {
        $data = ['status' => $status];
        foreach ($data as $k => $v) {
            if (!\App\Core\Schema::hasColumn('posts', (string)$k)) {
                unset($data[$k]);
            }
        }
        if ($data) {
            Database::update('posts', $data, 'thread_id = ? AND is_first = 1', ['tid' => $threadId]);
        }
    }

    /**
     * 该主题是否允许 $userId 自助恢复
     *
     * 只有作者自己删的才允许作者恢复；管理员/版主处理的内容必须由管理员恢复，
     * 避免"被管理员移入回收站的帖子，作者点一下恢复就又上线了"。
     */
    public static function canRestoreBy(array $thread, int $userId, bool $isStaff = false): bool
    {
        if ($isStaff) {
            return true;
        }
        if ((int)$thread['status'] !== 2) {
            return false;
        }
        if ((int)$thread['user_id'] !== $userId) {
            return false;
        }
        // 缺 deleted_by 字段（结构未升级）时按旧行为：作者可以恢复自己的帖子
        $by = (int)($thread['deleted_by'] ?? 0);
        return $by === 0 || $by === $userId;
    }

    /**
     * 只保留表中真实存在的字段（结构未升级时自动跳过新增列）
     */
    private static function existing(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            if (\App\Core\Schema::hasColumn('threads', (string)$k)) {
                $out[$k] = $v;
            }
        }
        return $out;
    }

    public static function view(int $id): void
    {
        Database::query('UPDATE ' . Database::table('threads') . ' SET views = views + 1 WHERE id = ?', [$id]);
    }

    public static function syncReplies(int $threadId): void
    {
        $count = (int)Database::value(
            'SELECT COUNT(*) FROM ' . Database::table('posts') . ' WHERE thread_id = ? AND status = 1',
            [$threadId], 0
        );
        $last = Database::fetch(
            'SELECT p.user_id, p.username, p.created_at FROM ' . Database::table('posts') . ' p
             WHERE p.thread_id = ? AND p.status = 1 ORDER BY p.id DESC LIMIT 1',
            [$threadId]
        );
        Database::update('threads', [
            'replies' => max(0, $count - 1),
            'last_reply_at' => $last['created_at'] ?? date('Y-m-d H:i:s'),
            'last_reply_user_id' => $last['user_id'] ?? 0,
            'last_reply_user' => $last['username'] ?? '',
        ], 'id = ?', ['id' => $threadId]);
    }

    public static function setTags(int $threadId, array $tagIds): void
    {
        Database::delete('thread_tags', 'thread_id = ?', ['tid' => $threadId]);
        foreach ($tagIds as $tid) {
            $tid = (int)$tid;
            if ($tid <= 0) {
                continue;
            }
            Database::insert('thread_tags', ['thread_id' => $threadId, 'tag_id' => $tid]);
            Database::query('UPDATE ' . Database::table('tags') . ' SET threads = threads + 1, hot = hot + 1 WHERE id = ?', [$tid]);
        }
    }

    public static function setTop(int $id, int $top, int $scope = 0): void
    {
        self::update($id, [
            'is_top' => $top,
            'top_scope' => $scope,
            'topped_at' => $top ? date('Y-m-d H:i:s') : null,
        ]);
    }

    public static function marks(): array
    {
        return Database::fetchAll('SELECT * FROM ' . Database::table('thread_marks') . ' ORDER BY sort_order, id');
    }

    /**
     * 指定用户可用的帖子标记（发帖时下拉选择用）
     *
     * 标记的 groups 是逗号分隔的用户组 ID；留空表示不限。
     * 管理员始终可见全部标记，方便后台代设。
     *
     * @param array $user 当前用户（含 group_id / is_admin）
     */
    public static function availableMarks(array $user): array
    {
        $all = self::marks();
        $isAdmin = (int)($user['is_admin'] ?? 0) === 1 || in_array((int)($user['group_id'] ?? 0), [1, 2], true);
        if ($isAdmin) {
            return $all;
        }
        $gid = (int)($user['group_id'] ?? 0);
        $out = [];
        foreach ($all as $m) {
            $ids = array_filter(array_map('intval', explode(',', (string)($m['groups'] ?? ''))));
            if (!$ids || in_array($gid, $ids, true)) {
                $out[] = $m;
            }
        }
        return $out;
    }

    /**
     * 指定版块 + 用户可用的帖子标记（发帖表单用）
     *
     * 版块需开启 thread_mark_enable 才有标记；thread_mark_ids 限定可用标记范围；
     * 再叠加标记自身 groups 的用户组限制。
     *
     * @param int   $forumId 版块 ID
     * @param array $user    当前用户
     * @return array [enabled=>bool, marks=>array]
     */
    public static function forumMarks(int $forumId, array $user): array
    {
        $forum = \App\Models\Forum::find($forumId);
        if (!$forum || (int)($forum['thread_mark_enable'] ?? 0) !== 1) {
            return ['enabled' => false, 'marks' => []];
        }
        $allowed = array_filter(array_map('intval', explode(',', (string)($forum['thread_mark_ids'] ?? ''))));
        $marks = [];
        foreach (self::availableMarks($user) as $m) {
            if (!$allowed || in_array((int)$m['id'], $allowed, true)) {
                $marks[] = $m;
            }
        }
        return ['enabled' => true, 'marks' => $marks];
    }

    /**
     * 校验标记能否用于指定版块（发帖/编辑提交时用，防伪造）
     * 条件：版块启用标记 + 标记在版块允许范围内 + 用户组可用
     */
    public static function validMarkForForum(int $markId, int $forumId, array $user): bool
    {
        if ($markId <= 0) {
            return true;
        }
        $cfg = self::forumMarks($forumId, $user);
        if (!$cfg['enabled']) {
            return false;
        }
        $allowedIds = array_map(static fn($m): int => (int)$m['id'], $cfg['marks']);
        return in_array($markId, $allowedIds, true);
    }

    /** 校验某用户是否有权使用指定标记 */
    public static function canUseMark(int $markId, array $user): bool
    {
        if ($markId <= 0) {
            return true;
        }
        $mark = Database::fetch('SELECT * FROM ' . Database::table('thread_marks') . ' WHERE id = ?', [$markId]);
        if (!$mark) {
            return false;
        }
        $isAdmin = (int)($user['is_admin'] ?? 0) === 1 || in_array((int)($user['group_id'] ?? 0), [1, 2], true);
        if ($isAdmin) {
            return true;
        }
        $ids = array_filter(array_map('intval', explode(',', (string)($mark['groups'] ?? ''))));
        return !$ids || in_array((int)($user['group_id'] ?? 0), $ids, true);
    }

    public static function move(int $id, int $forumId): void
    {
        $old = self::find($id);
        self::update($id, ['forum_id' => $forumId]);
        if ($old) {
            Forum::syncStats((int)$old['forum_id']);
        }
        Forum::syncStats($forumId);
    }

    public static function latest(int $limit = 10, int $forumId = 0): array
    {
        $where = 't.status = 1';
        $params = [];
        if ($forumId > 0) {
            $where .= ' AND t.forum_id = ?';
            $params[] = $forumId;
        }
        return Database::fetchAll(
            'SELECT t.id,t.title,t.title_color,t.created_at,t.views,t.replies,u.nickname,u.username
             FROM ' . Database::table('threads') . ' t
             LEFT JOIN ' . Database::table('users') . ' u ON u.id = t.user_id
             WHERE ' . $where . ' ORDER BY t.created_at DESC LIMIT ' . (int)$limit,
            $params
        );
    }

    public static function hot(int $limit = 10): array
    {
        return Database::fetchAll(
            'SELECT t.id,t.title,t.views,t.replies,t.likes FROM ' . Database::table('threads') . ' t
             WHERE t.status = 1 ORDER BY t.views DESC, t.replies DESC LIMIT ' . (int)$limit
        );
    }
}
