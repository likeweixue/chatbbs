<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class Forum
{
    /**
     * 分区 + 下属板块
     */
    /**
     * 论坛树（支持无限层级：分区下可有板块，板块下也可再建分区或板块）
     */
    public static function tree(bool $onlyVisible = true): array
    {
        $where = $onlyVisible ? 'WHERE visible = 1' : '';
        $all = Database::fetchAll('SELECT * FROM ' . Database::table('forums') . ' ' . $where . ' ORDER BY sort_order, id');
        $map = [];
        $childrenOf = [];
        foreach ($all as $f) {
            // 圈子专用隐藏板块只用于存放圈内帖子，不属于站点板块，不进入板块树 / 选项
            if (self::isCircleForum($f)) {
                continue;
            }
            $id = (int)$f['id'];
            $f['children'] = [];
            $map[$id] = $f;
            $childrenOf[(int)$f['parent_id']][] = $id;
        }
        $build = function (int $pid) use (&$build, &$childrenOf, &$map): array {
            $out = [];
            foreach ($childrenOf[$pid] ?? [] as $id) {
                if (!isset($map[$id])) {
                    continue;
                }
                $node = $map[$id];
                $node['children'] = $build($id);
                $out[] = $node;
            }
            return $out;
        };
        return $build(0);
    }

    /**
     * 带层级缩进的下拉选项（后台选择上级时使用）
     *
     * @return array [id => '　└ 名称']
     */
    public static function options(bool $onlyVisible = false): array
    {
        $opts = [0 => '（作为顶级）'];
        $walk = function (array $nodes, int $level) use (&$walk, &$opts): void {
            foreach ($nodes as $n) {
                $prefix = $level > 0 ? str_repeat('　', $level) . '└ ' : '';
                $opts[(int)$n['id']] = $prefix . (string)$n['name'];
                if (!empty($n['children'])) {
                    $walk($n['children'], $level + 1);
                }
            }
        };
        $walk(self::tree($onlyVisible), 0);
        return $opts;
    }

    /**
     * 判断某论坛是否为 $forumId 的后代（防止把父级移到自己的子级下）
     */
    public static function isDescendant(int $forumId, int $ancestorId): bool
    {
        if ($forumId <= 0 || $ancestorId <= 0) {
            return false;
        }
        $guard = 0;
        $pid = (int)(Database::value(
            'SELECT parent_id FROM ' . Database::table('forums') . ' WHERE id = ?',
            [$forumId], 0
        ) ?? 0);
        while ($pid > 0 && $guard++ < 50) {
            if ($pid === $ancestorId) {
                return true;
            }
            $pid = (int)(Database::value(
                'SELECT parent_id FROM ' . Database::table('forums') . ' WHERE id = ?',
                [$pid], 0
            ) ?? 0);
        }
        return false;
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM ' . Database::table('forums') . ' WHERE id = ?', [$id]);
    }

    public static function findBySlug(string $slug): ?array
    {
        return Database::fetch('SELECT * FROM ' . Database::table('forums') . ' WHERE slug = ?', [$slug]);
    }

    public static function all(): array
    {
        return Database::fetchAll('SELECT * FROM ' . Database::table('forums') . ' ORDER BY sort_order, id');
    }

    public static function boards(): array
    {
        $rows = Database::fetchAll(
            'SELECT * FROM ' . Database::table('forums') . ' WHERE type = 2 ORDER BY sort_order, id'
        );
        return array_values(array_filter($rows, static fn(array $f): bool => !self::isCircleForum($f)));
    }

    /**
     * 是否为圈子专用的隐藏板块（仅用于存放圈内帖子，不属于站点板块）
     */
    public static function isCircleForum(array $forum): bool
    {
        return str_starts_with((string)($forum['slug'] ?? ''), 'circle-');
    }

    /** 某个分区 / 板块的直接子级 */
    public static function children(int $parentId, bool $onlyVisible = true): array
    {
        $where = 'parent_id = ?' . ($onlyVisible ? ' AND visible = 1' : '');
        return Database::fetchAll(
            'SELECT * FROM ' . Database::table('forums') . ' WHERE ' . $where . ' ORDER BY sort_order, id',
            [$parentId]
        );
    }

    public static function create(array $data): int
    {
        return Database::insert('forums', array_merge(['created_at' => date('Y-m-d H:i:s')], $data));
    }

    public static function update(int $id, array $data): int
    {
        return Database::update('forums', $data, 'id = ?', ['id' => $id]);
    }

    public static function delete(int $id): int
    {
        Database::update('forums', ['parent_id' => 0], 'parent_id = ?', ['pid' => $id]);
        return Database::delete('forums', 'id = ?', ['id' => $id]);
    }

    public static function canView(?array $forum, ?array $user): bool
    {
        if (!$forum) {
            return false;
        }
        // 圈子对应的隐藏板块：允许正常浏览圈内帖子
        if (!(int)$forum['visible'] && !str_starts_with((string)($forum['slug'] ?? ''), 'circle-')) {
            return false;
        }
        if ((int)$forum['need_login'] && !$user) {
            return false;
        }
        $allow = self::groupIds((string)($forum['view_groups'] ?? ''));
        if ($allow) {
            if ($allow && (!$user || !in_array((int)$user['group_id'], $allow, true))) {
                return false;
            }
        }
        return true;
    }

    public static function canPost(?array $forum, ?array $user): bool
    {
        if (!$forum || !(int)$forum['allow_post']) {
            return false;
        }
        if (!$user) {
            return false;
        }
        if ((int)$user['status'] !== 1) {
            return false;
        }
        if (in_array((int)$user['group_id'], [6], true)) {
            return false;
        }
        $allow = self::groupIds((string)($forum['post_groups'] ?? ''));
        if ($allow) {
            if ($allow && !in_array((int)$user['group_id'], $allow, true)) {
                return false;
            }
        }
        if ((int)$forum['need_level'] > 0 && (int)$user['level_id'] < (int)$forum['need_level']) {
            return false;
        }
        return true;
    }

    /**
     * 兼容旧版 JSON 数组和逗号分隔的用户组字段
     */
    private static function groupIds(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }
        if ($raw[0] === '[' || $raw[0] === '{') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return array_values(array_filter(array_map('intval', $decoded)));
            }
        }
        if (str_starts_with($raw, 'a:')) {
            $decoded = @unserialize($raw, ['allowed_classes' => false]);
            if (is_array($decoded)) {
                return array_values(array_filter(array_map('intval', $decoded)));
            }
        }
        return array_values(array_filter(array_map('intval', explode(',', $raw))));
    }

    public static function isModerator(array $forum, ?array $user): bool
    {
        if (!$user) {
            return false;
        }
        if (in_array((int)$user['group_id'], [1, 2], true)) {
            return true;
        }
        $mods = array_filter(array_map('trim', preg_split('/[,\s]+/', (string)$forum['moderators'])));
        foreach ($mods as $m) {
            if (is_numeric($m) && (int)$m === (int)$user['id']) {
                return true;
            }
            if (strtolower($m) === strtolower((string)$user['username'])) {
                return true;
            }
        }
        return false;
    }

    public static function incrementThreads(int $forumId): void
    {
        Database::query(
            'UPDATE ' . Database::table('forums') . ' SET threads = threads + 1, today_threads = today_threads + 1 WHERE id = ?',
            [$forumId]
        );
    }

    public static function syncStats(int $forumId): void
    {
        $threads = (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('threads') . ' WHERE forum_id = ? AND status = 1', [$forumId], 0);
        $posts = (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('posts') . ' WHERE is_first = 0 AND thread_id IN (SELECT id FROM ' . Database::table('threads') . ' WHERE forum_id = ? AND status = 1)', [$forumId], 0);
        $last = Database::fetch(
            'SELECT t.id,t.title,t.last_reply_user,t.last_reply_at FROM ' . Database::table('threads') . ' t WHERE t.forum_id = ? AND t.status = 1 ORDER BY t.last_reply_at DESC LIMIT 1',
            [$forumId]
        );
        Database::update('forums', [
            'threads' => $threads,
            'posts' => $posts,
            'last_thread_id' => $last['id'] ?? 0,
            'last_thread_title' => $last['title'] ?? '',
            'last_post_user' => $last['last_reply_user'] ?? '',
            'last_post_at' => $last['last_reply_at'] ?? null,
        ], 'id = ?', ['id' => $forumId]);
    }
}
