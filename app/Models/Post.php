<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class Post
{
    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM ' . Database::table('posts') . ' WHERE id = ?', [$id]);
    }

    public static function listByThread(int $threadId, int $page = 1, int $perPage = 15): array
    {
        $total = (int)Database::value(
            'SELECT COUNT(*) FROM ' . Database::table('posts') . ' WHERE thread_id = ? AND status = 1',
            [$threadId], 0
        );
        $offset = ($page - 1) * $perPage;
        $items = Database::fetchAll(
            'SELECT p.*, u.nickname, u.avatar, u.signature, u.level_id, u.cert_id, u.group_id, u.threads AS user_threads, u.posts AS user_posts
             FROM ' . Database::table('posts') . ' p
             LEFT JOIN ' . Database::table('users') . ' u ON u.id = p.user_id
             WHERE p.thread_id = ? AND p.status = 1
             ORDER BY p.floor ASC, p.id ASC LIMIT ' . $offset . ',' . $perPage,
            [$threadId]
        );
        return ['total' => $total, 'items' => $items, 'page' => $page, 'per_page' => $perPage];
    }

    public static function create(array $data): int
    {
        $threadId = (int)$data['thread_id'];
        $floor = (int)Database::value(
            'SELECT MAX(floor) FROM ' . Database::table('posts') . ' WHERE thread_id = ?',
            [$threadId], 0
        ) + 1;
        $data['floor'] = $floor;
        $data['created_at'] = date('Y-m-d H:i:s');
        $data['ip'] = client_ip();
        $data['is_first'] = 0;
        // 结构未升级时自动跳过 reply_root / reply_to_name / content_md 等新增列
        $data = self::existing($data);
        $id = Database::insert('posts', $data);
        Database::query('UPDATE ' . Database::table('users') . ' SET posts = posts + 1 WHERE id = ?', [$data['user_id']]);
        Thread::syncReplies($threadId);
        $t = Thread::find($threadId);
        if ($t) {
            Forum::syncStats((int)$t['forum_id']);
        }
        return $id;
    }

    public static function update(int $id, array $data): int
    {
        return Database::update('posts', self::existing($data), 'id = ?', ['id' => $id]);
    }

    public static function delete(int $id): int
    {
        $p = self::find($id);
        if (!$p) {
            return 0;
        }
        $n = Database::delete('posts', 'id = ?', ['id' => $id]);
        Database::query('UPDATE ' . Database::table('users') . ' SET posts = GREATEST(posts-1,0) WHERE id = ?', [$p['user_id']]);
        Thread::syncReplies((int)$p['thread_id']);
        return $n;
    }

    /**
     * 隐藏（管理员处理：内容不可见，但不算"删除"，不进回收站、不占回收站名额）
     */
    public static function hide(int $id): int
    {
        $p = self::find($id);
        $n = Database::update('posts', self::existing(['status' => 0]), 'id = ?', ['id' => $id]);
        if ($p) {
            Thread::syncReplies((int)$p['thread_id']);
        }
        return $n;
    }

    /**
     * 软删除：回复进入回收站（status = 2）
     *
     * 全站只有后台回收站的「彻底删除」才允许物理删除（Post::delete），
     * 作者自删、管理员处理举报、后台列表的「删除」一律走这里。
     *
     * @param int $operatorId 执行删除的用户 ID（作者本人或管理员），用于判定谁能恢复
     */
    public static function softDelete(int $id, int $operatorId = 0): int
    {
        $p = self::find($id);
        $data = ['status' => 2];
        if ($operatorId > 0) {
            $data['deleted_by'] = $operatorId;
            $data['deleted_at'] = date('Y-m-d H:i:s');
        }
        $n = Database::update('posts', self::existing($data), 'id = ?', ['id' => $id]);
        if ($p) {
            Thread::syncReplies((int)$p['thread_id']);
        }
        return $n;
    }

    /**
     * 从回收站恢复
     */
    public static function restore(int $id): int
    {
        $p = self::find($id);
        $n = Database::update('posts', self::existing([
            'status' => 1,
            'deleted_by' => 0,
            'deleted_at' => null,
        ]), 'id = ?', ['id' => $id]);
        if ($p) {
            Thread::syncReplies((int)$p['thread_id']);
        }
        return $n;
    }

    /**
     * 帖子是否在回收站
     */
    public static function inTrash(int $id): bool
    {
        $p = self::find($id);
        return $p && (int)$p['status'] === 2;
    }

    /**
     * 该回复是否允许 $userId 自助恢复
     *
     * 规则：只有"作者自己删的"才允许作者恢复；管理员/版主处理的内容必须由管理员恢复。
     */
    public static function canRestoreBy(array $post, int $userId, bool $isStaff = false): bool
    {
        if ($isStaff) {
            return true;
        }
        if ((int)$post['status'] !== 2) {
            return false;
        }
        // 缺 deleted_by 字段（结构未升级）时按作者本人处理，保持旧行为
        $by = (int)($post['deleted_by'] ?? 0);
        if ($by === 0) {
            return (int)$post['user_id'] === $userId;
        }
        return $by === $userId && (int)$post['user_id'] === $userId;
    }

    /**
     * 只保留表中真实存在的字段（结构未升级时自动跳过新增列，避免写入报错）
     */
    private static function existing(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            if (\App\Core\Schema::hasColumn('posts', (string)$k)) {
                $out[$k] = $v;
            }
        }
        return $out;
    }

    public static function listByUser(int $userId, int $limit = 10): array
    {
        return Database::fetchAll(
            'SELECT p.id,p.thread_id,p.content_text,p.created_at,t.title
             FROM ' . Database::table('posts') . ' p
             LEFT JOIN ' . Database::table('threads') . ' t ON t.id = p.thread_id
             WHERE p.user_id = ? AND p.status = 1 AND t.status = 1
             ORDER BY p.id DESC LIMIT ' . (int)$limit,
            [$userId]
        );
    }
}
