<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * 私信 / 好友 / 关注 / 黑名单
 */
class Message
{
    /** 按主键查一条私信（用于举报校验） */
    public static function find(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        return Database::fetch('SELECT * FROM ' . Database::table('private_messages') . ' WHERE id = ? LIMIT 1', [$id]);
    }

    /**
     * 撤回私信：仅发送者本人、发送 2 分钟内可撤回（清空内容并记录 recalled_at）
     * @return array{0:bool,1:string}
     */
    public static function recall(int $id, int $userId): array
    {
        $m = self::find($id);
        if (!$m || (int)($m['deleted'] ?? 0) === 1) {
            return [false, '消息不存在或已删除'];
        }
        if ((int)$m['from_id'] !== $userId) {
            return [false, '只能撤回自己发送的消息'];
        }
        if (!empty($m['recalled_at'])) {
            return [false, '消息已撤回'];
        }
        if (time() - (int)strtotime((string)$m['created_at']) > 120) {
            return [false, '发送超过 2 分钟的消息不能撤回'];
        }
        Database::update('private_messages', [
            'recalled_at' => date('Y-m-d H:i:s'),
            'content' => '',
        ], 'id = ?', [$id]);
        return [true, '已撤回'];
    }

    /**
     * 删除私信：仅发送者本人可删除自己的消息（双方都不再显示）
     * @return array{0:bool,1:string}
     */
    public static function deleteOwn(int $id, int $userId): array
    {
        $m = self::find($id);
        if (!$m || (int)($m['deleted'] ?? 0) === 1) {
            return [false, '消息不存在或已删除'];
        }
        if ((int)$m['from_id'] !== $userId) {
            return [false, '只能删除自己发送的消息'];
        }
        Database::update('private_messages', ['deleted' => 1], 'id = ?', [$id]);
        return [true, '已删除'];
    }

    /**
     * 当前私聊会话里已撤回 / 已删除的消息 ID（供轮询实时同步到对方界面）
     * @return array{deleted_ids:int[],recalled_ids:int[]}
     */
    public static function stateChanges(int $userId, int $otherId): array
    {
        $deleted = [];
        $recalled = [];
        try {
            $rows = Database::fetchAll(
                'SELECT id, deleted, recalled_at FROM ' . Database::table('private_messages')
                . ' WHERE ((from_id = ? AND to_id = ?) OR (from_id = ? AND to_id = ?))
                      AND (deleted = 1 OR recalled_at IS NOT NULL)
                    ORDER BY id DESC LIMIT 200',
                [$userId, $otherId, $otherId, $userId]
            );
            foreach ($rows as $r) {
                if ((int)$r['deleted'] === 1) {
                    $deleted[] = (int)$r['id'];
                } elseif (!empty($r['recalled_at'])) {
                    $recalled[] = (int)$r['id'];
                }
            }
        } catch (\Throwable $e) {
            // 缺列等异常时不阻塞轮询
        }
        return ['deleted_ids' => $deleted, 'recalled_ids' => $recalled];
    }

    public static function send(int $fromId, int $toId, string $content): int
    {
        if ($toId <= 0 || $content === '') {
            return 0;
        }
        if (self::isBlocked($toId, $fromId)) {
            return 0;
        }
        $id = Database::insert('private_messages', [
            'from_id' => $fromId, 'to_id' => $toId, 'content' => $content,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        // 私信只用顶栏「未读红点」提醒，不写通知中心，避免重复打扰
        return $id;
    }

    /**
     * 会话列表
     */
    public static function conversations(int $userId): array
    {
        $rows = Database::fetchAll(
            'SELECT * FROM ' . Database::table('private_messages')
            . ' WHERE ((from_id = ? AND from_deleted = 0) OR (to_id = ? AND to_deleted = 0)) AND deleted = 0
               ORDER BY id DESC LIMIT 500',
            [$userId, $userId]
        );
        $list = [];
        foreach ($rows as $r) {
            $other = (int)$r['from_id'] === $userId ? (int)$r['to_id'] : (int)$r['from_id'];
            if (!isset($list[$other])) {
                $list[$other] = [
                    'user_id' => $other,
                    'user' => User::find($other),
                    'last' => $r,
                    'unread' => 0,
                ];
            }
            if ((int)$r['to_id'] === $userId && !(int)$r['is_read']) {
                $list[$other]['unread']++;
            }
        }
        return array_values($list);
    }

    public static function thread(int $userId, int $otherId, int $limit = 100): array
    {
        $rows = Database::fetchAll(
            'SELECT * FROM ' . Database::table('private_messages')
            . ' WHERE ((from_id = ? AND to_id = ? AND from_deleted = 0)
                  OR (from_id = ? AND to_id = ? AND to_deleted = 0)) AND deleted = 0
               ORDER BY id DESC LIMIT ' . (int)$limit,
            [$userId, $otherId, $otherId, $userId]
        );
        Database::update('private_messages', ['is_read' => 1], 'from_id = ? AND to_id = ?', ['f' => $otherId, 't' => $userId]);
        return array_reverse($rows);
    }

    public static function unreadTotal(int $userId): int
    {
        return (int)Database::value(
            'SELECT COUNT(*) FROM ' . Database::table('private_messages') . ' WHERE to_id = ? AND is_read = 0 AND to_deleted = 0 AND deleted = 0',
            [$userId], 0
        );
    }

    public static function deleteConversation(int $userId, int $otherId): void
    {
        Database::update('private_messages', ['from_deleted' => 1], 'from_id = ? AND to_id = ?', ['f' => $userId, 't' => $otherId]);
        Database::update('private_messages', ['to_deleted' => 1], 'from_id = ? AND to_id = ?', ['f' => $otherId, 't' => $userId]);
    }

    // ---------- 好友 ----------
    public static function addFriend(int $userId, int $friendId, string $note = ''): array
    {
        if ($userId === $friendId) {
            return ['ok' => false, 'msg' => '不能添加自己'];
        }
        $exists = Database::fetch('SELECT * FROM ' . Database::table('friends') . ' WHERE user_id = ? AND friend_id = ?', [$userId, $friendId]);
        if ($exists) {
            return ['ok' => false, 'msg' => '已发送过申请'];
        }
        Database::insert('friends', [
            'user_id' => $userId, 'friend_id' => $friendId, 'note' => $note, 'status' => 1,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        Database::insert('friends', [
            'user_id' => $friendId, 'friend_id' => $userId, 'note' => '', 'status' => 1,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        Notification::send($friendId, 'friend', '新增好友', '', url('user/' . $userId), $userId);
        return ['ok' => true, 'msg' => '已添加好友'];
    }

    public static function removeFriend(int $userId, int $friendId): void
    {
        Database::delete('friends', 'user_id = ? AND friend_id = ?', ['u' => $userId, 'f' => $friendId]);
        Database::delete('friends', 'user_id = ? AND friend_id = ?', ['u' => $friendId, 'f' => $userId]);
    }

    public static function friends(int $userId): array
    {
        return Database::fetchAll(
            'SELECT f.*, u.username, u.nickname, u.avatar, u.signature
             FROM ' . Database::table('friends') . ' f
             JOIN ' . Database::table('users') . ' u ON u.id = f.friend_id
             WHERE f.user_id = ? AND f.status = 1 ORDER BY f.id DESC',
            [$userId]
        );
    }

    // ---------- 关注 ----------
    public static function toggleFollow(int $userId, int $followId): array
    {
        $exists = Database::fetch('SELECT id FROM ' . Database::table('follows') . ' WHERE user_id = ? AND follow_id = ?', [$userId, $followId]);
        if ($exists) {
            Database::delete('follows', 'id = ?', ['id' => $exists['id']]);
            return ['following' => false, 'msg' => '已取消关注'];
        }
        Database::insert('follows', [
            'user_id' => $userId, 'follow_id' => $followId, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        Notification::send($followId, 'follow', '新的粉丝', '', url('user/' . $userId), $userId);
        return ['following' => true, 'msg' => '关注成功'];
    }

    public static function followers(int $userId): array
    {
        return Database::fetchAll(
            'SELECT f.*, u.username, u.nickname, u.avatar
             FROM ' . Database::table('follows') . ' f
             JOIN ' . Database::table('users') . ' u ON u.id = f.user_id
             WHERE f.follow_id = ? ORDER BY f.id DESC',
            [$userId]
        );
    }

    public static function following(int $userId): array
    {
        return Database::fetchAll(
            'SELECT f.*, u.username, u.nickname, u.avatar
             FROM ' . Database::table('follows') . ' f
             JOIN ' . Database::table('users') . ' u ON u.id = f.follow_id
             WHERE f.user_id = ? ORDER BY f.id DESC',
            [$userId]
        );
    }

    // ---------- 黑名单 ----------
    public static function toggleBlock(int $userId, int $blockId): array
    {
        $exists = Database::fetch('SELECT id FROM ' . Database::table('blacklists') . ' WHERE user_id = ? AND block_id = ?', [$userId, $blockId]);
        if ($exists) {
            Database::delete('blacklists', 'id = ?', ['id' => $exists['id']]);
            return ['blocked' => false, 'msg' => '已解除屏蔽'];
        }
        Database::insert('blacklists', [
            'user_id' => $userId, 'block_id' => $blockId, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        return ['blocked' => true, 'msg' => '已加入黑名单'];
    }

    public static function isBlocked(int $userId, int $blockId): bool
    {
        return (bool)Database::value(
            'SELECT id FROM ' . Database::table('blacklists') . ' WHERE user_id = ? AND block_id = ?',
            [$userId, $blockId]
        );
    }

    public static function blacklist(int $userId): array
    {
        return Database::fetchAll(
            'SELECT b.*, u.username, u.nickname, u.avatar
             FROM ' . Database::table('blacklists') . ' b
             JOIN ' . Database::table('users') . ' u ON u.id = b.block_id
             WHERE b.user_id = ? ORDER BY b.id DESC',
            [$userId]
        );
    }

    /* ==================== 后台管理 ==================== */

    /**
     * 后台：私信会话聚合列表（每个用户对一行，含最后一条与消息数）
     */
    public static function adminConversations(string $kw = '', int $limit = 30, int $offset = 0): array
    {
        $mt = Database::table('private_messages');
        $ut = Database::table('users');
        // 用 LEAST/GREATEST 把 A→B 与 B→A 归一为同一个会话键
        $where = '1=1';
        $params = [];
        if ($kw !== '') {
            $where .= ' AND (m.content LIKE ? OR fa.username LIKE ? OR fb.username LIKE ? OR fa.nickname LIKE ? OR fb.nickname LIKE ?)';
            $like = '%' . $kw . '%';
            $params = [$like, $like, $like, $like, $like];
        }
        $sql = 'SELECT LEAST(m.from_id, m.to_id) AS uid_a, GREATEST(m.from_id, m.to_id) AS uid_b,
                    COUNT(*) AS msg_count, MAX(m.id) AS last_id, MAX(m.created_at) AS last_at,
                    fa.username AS a_username, fa.nickname AS a_nickname, fa.avatar AS a_avatar,
                    fb.username AS b_username, fb.nickname AS b_nickname, fb.avatar AS b_avatar
                FROM ' . $mt . ' m
                LEFT JOIN ' . $ut . ' fa ON fa.id = LEAST(m.from_id, m.to_id)
                LEFT JOIN ' . $ut . ' fb ON fb.id = GREATEST(m.from_id, m.to_id)
                WHERE ' . $where . '
                GROUP BY LEAST(m.from_id, m.to_id), GREATEST(m.from_id, m.to_id)
                ORDER BY last_id DESC LIMIT ' . max(1, min(200, $limit)) . ' OFFSET ' . max(0, $offset);
        $rows = Database::fetchAll($sql, $params);
        foreach ($rows as &$r) {
            $last = Database::fetch(
                'SELECT from_id, content, created_at FROM ' . $mt . ' WHERE id = ?',
                [(int)$r['last_id']]
            );
            $r['last_content'] = $last ? (string)$last['content'] : '';
            $r['last_from'] = $last ? (int)$last['from_id'] : 0;
            $r['preview'] = mb_substr(strip_tags((string)$r['last_content']), 0, 60);
        }
        unset($r);
        return $rows;
    }

    public static function adminConversationCount(string $kw = ''): int
    {
        $mt = Database::table('private_messages');
        $ut = Database::table('users');
        $where = '1=1';
        $params = [];
        if ($kw !== '') {
            $where .= ' AND (m.content LIKE ? OR fa.username LIKE ? OR fb.username LIKE ? OR fa.nickname LIKE ? OR fb.nickname LIKE ?)';
            $like = '%' . $kw . '%';
            $params = [$like, $like, $like, $like, $like];
        }
        $sql = 'SELECT COUNT(*) FROM (
                    SELECT LEAST(m.from_id, m.to_id) AS x
                    FROM ' . $mt . ' m
                    LEFT JOIN ' . $ut . ' fa ON fa.id = LEAST(m.from_id, m.to_id)
                    LEFT JOIN ' . $ut . ' fb ON fb.id = GREATEST(m.from_id, m.to_id)
                    WHERE ' . $where . '
                    GROUP BY LEAST(m.from_id, m.to_id), GREATEST(m.from_id, m.to_id)
                ) t';
        return (int)Database::value($sql, $params, 0);
    }

    /** 后台：查看某两个用户之间的完整私信（按时间正序） */
    public static function adminThread(int $uidA, int $uidB, int $limit = 100, int $offset = 0): array
    {
        $mt = Database::table('private_messages');
        $rows = Database::fetchAll(
            'SELECT m.*, f.username AS from_name, f.nickname AS from_nick
             FROM ' . $mt . ' m
             LEFT JOIN ' . Database::table('users') . ' f ON f.id = m.from_id
             WHERE (m.from_id = ? AND m.to_id = ?) OR (m.from_id = ? AND m.to_id = ?)
             ORDER BY m.id ASC LIMIT ' . max(1, min(500, $limit)) . ' OFFSET ' . max(0, $offset),
            [$uidA, $uidB, $uidB, $uidA]
        );
        return $rows;
    }

    public static function adminThreadCount(int $uidA, int $uidB): int
    {
        return (int)Database::value(
            'SELECT COUNT(*) FROM ' . Database::table('private_messages')
            . ' WHERE (from_id = ? AND to_id = ?) OR (from_id = ? AND to_id = ?)',
            [$uidA, $uidB, $uidB, $uidA], 0
        );
    }

    /** 后台：删除单条私信 */
    public static function adminDeleteById(int $id): bool
    {
        return Database::delete('private_messages', 'id = ?', [$id]) > 0;
    }

    /** 后台：删除两个用户之间的全部私信 */
    public static function adminDeleteThread(int $uidA, int $uidB): int
    {
        return Database::delete(
            'private_messages',
            '(from_id = ? AND to_id = ?) OR (from_id = ? AND to_id = ?)',
            [$uidA, $uidB, $uidB, $uidA]
        );
    }
}
