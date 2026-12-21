<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class Say
{
    public static function list(int $page = 1, int $perPage = 15, int $userId = 0): array
    {
        $where = 's.status = 1';
        $params = [];
        if ($userId > 0) {
            $where .= ' AND s.user_id = ?';
            $params[] = $userId;
        }
        $total = (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('says') . ' s WHERE ' . $where, $params, 0);
        $offset = ($page - 1) * $perPage;
        $items = Database::fetchAll(
            'SELECT s.*, u.nickname, u.username, u.avatar FROM ' . Database::table('says') . ' s
             LEFT JOIN ' . Database::table('users') . ' u ON u.id = s.user_id
             WHERE ' . $where . ' ORDER BY s.id DESC LIMIT ' . $offset . ',' . $perPage,
            $params
        );
        return ['total' => $total, 'items' => $items];
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM ' . Database::table('says') . ' WHERE id = ?', [$id]);
    }

    public static function create(int $userId, string $content, array $images = []): int
    {
        return Database::insert('says', [
            'user_id' => $userId,
            'content' => $content,
            'images' => json_encode($images, JSON_UNESCAPED_UNICODE),
            'status' => (int)\App\Core\Settings::get('say_audit', 0) ? 0 : 1,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * 物理删除（仅后台回收站「彻底删除」允许调用）
     */
    public static function delete(int $id, int $userId = 0): int
    {
        $where = 'id = ?';
        $params = ['id' => $id];
        if ($userId > 0) {
            $where .= ' AND user_id = ?';
            $params['uid'] = $userId;
        }
        Database::delete('say_comments', 'say_id = ?', ['sid' => $id]);
        Database::delete('likes', "target_type = 'say' AND target_id = ?", ['id' => $id]);
        return Database::delete('says', $where, $params);
    }

    /**
     * 软删除：说说进入回收站（status = 2）
     */
    public static function softDelete(int $id, int $operatorId = 0): int
    {
        $data = ['status' => 2];
        if ($operatorId > 0) {
            $data['deleted_by'] = $operatorId;
            $data['deleted_at'] = date('Y-m-d H:i:s');
        }
        return Database::update('says', self::existing($data), 'id = ?', ['id' => $id]);
    }

    /**
     * 从回收站恢复（恢复为正常显示，是否需重新审核由后台决定）
     */
    public static function restore(int $id): int
    {
        return Database::update('says', self::existing([
            'status' => 1,
            'deleted_by' => 0,
            'deleted_at' => null,
        ]), 'id = ?', ['id' => $id]);
    }

    /**
     * 只保留表中真实存在的字段
     */
    private static function existing(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            if (\App\Core\Schema::hasColumn('says', (string)$k)) {
                $out[$k] = $v;
            }
        }
        return $out;
    }

    public static function comments(int $sayId): array
    {
        return Database::fetchAll(
            'SELECT c.*, u.avatar FROM ' . Database::table('say_comments') . ' c
             LEFT JOIN ' . Database::table('users') . ' u ON u.id = c.user_id
             WHERE c.say_id = ? ORDER BY c.id ASC',
            [$sayId]
        );
    }

    public static function addComment(int $sayId, int $userId, string $username, string $content, int $replyTo = 0): int
    {
        $id = Database::insert('say_comments', [
            'say_id' => $sayId,
            'user_id' => $userId,
            'username' => $username,
            'content' => $content,
            'reply_to' => $replyTo,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        Database::query('UPDATE ' . Database::table('says') . ' SET comments = comments + 1 WHERE id = ?', [$sayId]);
        return $id;
    }

    public static function deleteComment(int $id): int
    {
        $c = Database::fetch('SELECT * FROM ' . Database::table('say_comments') . ' WHERE id = ?', [$id]);
        $n = Database::delete('say_comments', 'id = ?', ['id' => $id]);
        if ($c) {
            Database::query('UPDATE ' . Database::table('says') . ' SET comments = GREATEST(comments-1,0) WHERE id = ?', [$c['say_id']]);
        }
        return $n;
    }
}
