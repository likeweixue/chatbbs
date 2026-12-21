<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * 群聊：群 / 成员 / 群消息
 */
class ChatGroup
{
    /** 成员角色 */
    public const ROLE_MEMBER = 0;
    public const ROLE_ADMIN = 1;
    public const ROLE_OWNER = 2;

    /* ==================== 表结构自检（升级后自动补齐） ==================== */

    /**
     * 安全执行：聊天表缺失时自动尝试建表并重试一次；仍失败则返回默认值，
     * 保证「表没建好」只会让聊天不可用，不会把整站打成 500。
     *
     * @param callable $fn 真正要执行的查询
     * @param mixed $default 失败时的返回值
     */
    private static function attempt(callable $fn, $default)
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            if (!self::heal($e)) {
                return $default;
            }
            try {
                return $fn();
            } catch (\Throwable $e2) {
                return $default;
            }
        }
    }

    /**
     * 只在「表不存在 / 缺字段」这类错误时补一次结构（每个请求最多一次）
     */
    private static function heal(\Throwable $e): bool
    {
        static $tried = false;
        if ($tried) {
            return false;
        }
        $msg = $e->getMessage();
        $code = method_exists($e, 'getCode') ? (string)$e->getCode() : '';
        if (stripos($msg, "doesn't exist") === false
            && stripos($msg, 'Unknown column') === false
            && $code !== '42S02' && $code !== '42S22') {
            return false;
        }
        $tried = true;
        return self::install();
    }

    /**
     * 聊天三表是否已就绪：不存在则自动尝试创建（每个请求最多检测一次）
     */
    public static function installed(): bool
    {
        static $ok = null;
        if ($ok !== null) {
            return $ok;
        }
        try {
            $exists = (int)Database::value(
                'SELECT COUNT(*) FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (?, ?, ?)',
                [
                    Database::table('chat_groups'),
                    Database::table('chat_group_members'),
                    Database::table('chat_group_messages'),
                ],
                0
            );
            if ($exists === 3) {
                return $ok = true;
            }
        } catch (\Throwable $e) {
            return $ok = false;
        }
        return $ok = self::install();
    }

    /**
     * 幂等建表 + 补齐 users.lan_discover（与后台「检查并修复表结构」保持一致）
     */
    public static function install(): bool
    {
        try {
            foreach (self::ddl() as $table => $body) {
                Database::query(
                    'CREATE TABLE IF NOT EXISTS ' . Database::table($table) . ' (' . $body . ')'
                    . ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci'
                );
            }
            $has = (int)Database::value(
                'SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [Database::table('users'), 'lan_discover'], 0
            );
            if ($has === 0) {
                Database::query('ALTER TABLE ' . Database::table('users')
                    . ' ADD COLUMN `lan_discover` tinyint(1) NOT NULL DEFAULT 0 COMMENT \'允许附近的人发现我\'');
            }
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * 聊天三表建表语句
     *
     * @return array<string, string>
     */
    private static function ddl(): array
    {
        return [
            'chat_groups' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `name` varchar(60) NOT NULL DEFAULT \'\',
                  `avatar` varchar(255) NOT NULL DEFAULT \'\',
                  `owner_id` int unsigned NOT NULL DEFAULT 0,
                  `notice` varchar(255) NOT NULL DEFAULT \'\',
                  `member_count` int unsigned NOT NULL DEFAULT 1,
                  `is_open` tinyint(1) NOT NULL DEFAULT 1,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`), KEY `idx_owner` (`owner_id`), KEY `idx_open` (`is_open`)',
            'chat_group_members' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `group_id` int unsigned NOT NULL DEFAULT 0,
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `role` tinyint(1) NOT NULL DEFAULT 0,
                  `last_read_id` int unsigned NOT NULL DEFAULT 0,
                  `joined_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`), UNIQUE KEY `uk_group_user` (`group_id`,`user_id`), KEY `idx_user` (`user_id`)',
            'chat_group_messages' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `group_id` int unsigned NOT NULL DEFAULT 0,
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `content` text,
                  `recalled_at` datetime DEFAULT NULL,
                  `deleted` tinyint(1) NOT NULL DEFAULT 0,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`), KEY `idx_group` (`group_id`,`id`)',
        ];
    }

    /* ==================== 群 ==================== */

    public static function find(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        return self::attempt(
            static fn() => Database::fetch('SELECT * FROM ' . Database::table('chat_groups') . ' WHERE id = ? LIMIT 1', [$id]),
            null
        );
    }

    /**
     * 我加入的群（带最后一条消息与未读数）
     */
    public static function myGroups(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }
        return self::attempt(static function () use ($userId) {
            $rows = Database::fetchAll(
                'SELECT g.*, m.role, m.last_read_id,
                    (SELECT COUNT(*) FROM ' . Database::table('chat_group_messages') . ' gm
                      WHERE gm.group_id = g.id AND gm.id > m.last_read_id AND gm.user_id <> ? AND gm.deleted = 0) AS unread
             FROM ' . Database::table('chat_group_members') . ' m
             INNER JOIN ' . Database::table('chat_groups') . ' g ON g.id = m.group_id
             WHERE m.user_id = ?
             ORDER BY g.updated_at DESC, g.id DESC',
                [$userId, $userId]
            );
            foreach ($rows as &$g) {
                $g['last'] = Database::fetch(
                    'SELECT gm.content, gm.recalled_at, gm.created_at, u.username, u.nickname
                 FROM ' . Database::table('chat_group_messages') . ' gm
                 LEFT JOIN ' . Database::table('users') . ' u ON u.id = gm.user_id
                 WHERE gm.group_id = ? AND gm.deleted = 0 ORDER BY gm.id DESC LIMIT 1',
                    [(int)$g['id']]
                );
            }
            unset($g);
            return $rows;
        }, []);
    }

    /**
     * 建群（创建者自动成为群主）
     */
    public static function create(int $ownerId, string $name, string $notice = '', int $isOpen = 1): int
    {
        $name = trim($name);
        if ($ownerId <= 0 || $name === '') {
            return 0;
        }
        Database::begin();
        try {
            $gid = Database::insert('chat_groups', [
                'name' => mb_substr($name, 0, 60),
                'owner_id' => $ownerId,
                'notice' => mb_substr($notice, 0, 255),
                'member_count' => 1,
                'is_open' => $isOpen ? 1 : 0,
            ]);
            Database::insert('chat_group_members', [
                'group_id' => $gid,
                'user_id' => $ownerId,
                'role' => self::ROLE_OWNER,
                'last_read_id' => 0,
            ]);
            Database::commit();
            return $gid;
        } catch (\Throwable $e) {
            Database::rollback();
            return 0;
        }
    }

    /* ==================== 成员 ==================== */

    public static function member(int $groupId, int $userId): ?array
    {
        return self::attempt(
            static fn() => Database::fetch(
                'SELECT * FROM ' . Database::table('chat_group_members') . ' WHERE group_id = ? AND user_id = ? LIMIT 1',
                [$groupId, $userId]
            ),
            null
        );
    }

    public static function isMember(int $groupId, int $userId): bool
    {
        return self::member($groupId, $userId) !== null;
    }

    public static function members(int $groupId): array
    {
        return self::attempt(
            static fn() => Database::fetchAll(
                'SELECT m.*, u.username, u.nickname, u.avatar, u.group_id AS role_group
             FROM ' . Database::table('chat_group_members') . ' m
             LEFT JOIN ' . Database::table('users') . ' u ON u.id = m.user_id
             WHERE m.group_id = ? ORDER BY m.role DESC, m.id ASC',
                [$groupId]
            ),
            []
        );
    }

    public static function addMember(int $groupId, int $userId, int $role = self::ROLE_MEMBER): bool
    {
        if ($groupId <= 0 || $userId <= 0 || self::isMember($groupId, $userId)) {
            return false;
        }
        try {
            Database::insert('chat_group_members', [
                'group_id' => $groupId,
                'user_id' => $userId,
                'role' => $role,
                'last_read_id' => (int)Database::value(
                    'SELECT IFNULL(MAX(id),0) FROM ' . Database::table('chat_group_messages') . ' WHERE group_id = ?',
                    [$groupId], 0
                ),
            ]);
            self::syncCount($groupId);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function removeMember(int $groupId, int $userId): bool
    {
        $n = Database::delete('chat_group_members', 'group_id = ? AND user_id = ?', [$groupId, $userId]);
        if ($n > 0) {
            self::syncCount($groupId);
        }
        return $n > 0;
    }

    public static function syncCount(int $groupId): void
    {
        self::attempt(static function () use ($groupId) {
            $n = (int)Database::value(
                'SELECT COUNT(*) FROM ' . Database::table('chat_group_members') . ' WHERE group_id = ?',
                [$groupId], 0
            );
            Database::update('chat_groups', ['member_count' => $n], 'id = ?', [$groupId]);
            return true;
        }, false);
    }

    /* ==================== 消息 ==================== */

    /** 按主键查一条群消息（用于举报校验与后台审核） */
    public static function findMessage(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        return self::attempt(
            static fn() => Database::fetch(
                'SELECT * FROM ' . Database::table('chat_group_messages') . ' WHERE id = ? LIMIT 1',
                [$id]
            ),
            null
        );
    }

    public static function messages(int $groupId, int $afterId = 0, int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        return self::attempt(static function () use ($groupId, $afterId, $limit) {
            $sql = 'SELECT gm.*, u.username, u.nickname, u.avatar
                FROM ' . Database::table('chat_group_messages') . ' gm
                LEFT JOIN ' . Database::table('users') . ' u ON u.id = gm.user_id
                WHERE gm.group_id = ? AND gm.deleted = 0';
            $params = [$groupId];
            if ($afterId > 0) {
                $sql .= ' AND gm.id > ?';
                $params[] = $afterId;
            }
            $sql .= ' ORDER BY gm.id DESC LIMIT ' . $limit;
            $rows = Database::fetchAll($sql, $params);
            return array_reverse($rows);
        }, []);
    }

    /**
     * 撤回群消息：仅发送者本人、发送 2 分钟内可撤回
     * @return array{0:bool,1:string}
     */
    public static function recall(int $id, int $userId): array
    {
        $m = self::findMessage($id);
        if (!$m || (int)($m['deleted'] ?? 0) === 1) {
            return [false, '消息不存在或已删除'];
        }
        if ((int)$m['user_id'] !== $userId) {
            return [false, '只能撤回自己发送的消息'];
        }
        if (!empty($m['recalled_at'])) {
            return [false, '消息已撤回'];
        }
        if (time() - (int)strtotime((string)$m['created_at']) > 120) {
            return [false, '发送超过 2 分钟的消息不能撤回'];
        }
        Database::update('chat_group_messages', [
            'recalled_at' => date('Y-m-d H:i:s'),
            'content' => '',
        ], 'id = ?', [$id]);
        return [true, '已撤回'];
    }

    /**
     * 删除群消息：本人可删自己的消息；群主可删群内任何人的消息
     * @return array{0:bool,1:string}
     */
    public static function deleteMessage(int $id, int $actorId): array
    {
        $m = self::findMessage($id);
        if (!$m || (int)($m['deleted'] ?? 0) === 1) {
            return [false, '消息不存在或已删除'];
        }
        $groupId = (int)$m['group_id'];
        $isOwner = self::isOwner($groupId, $actorId);
        if ((int)$m['user_id'] !== $actorId && !$isOwner) {
            return [false, '只能删除自己发送的消息，群主可删除群内任意消息'];
        }
        Database::update('chat_group_messages', ['deleted' => 1], 'id = ?', [$id]);
        return [true, '已删除'];
    }

    /**
     * 当前群聊已撤回 / 已删除的消息 ID（供轮询同步）
     * @return array{deleted_ids:int[],recalled_ids:int[]}
     */
    public static function stateChanges(int $groupId): array
    {
        $deleted = [];
        $recalled = [];
        try {
            $rows = Database::fetchAll(
                'SELECT id, deleted, recalled_at FROM ' . Database::table('chat_group_messages')
                . ' WHERE group_id = ? AND (deleted = 1 OR recalled_at IS NOT NULL)
                    ORDER BY id DESC LIMIT 200',
                [$groupId]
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

    public static function send(int $groupId, int $userId, string $content): int
    {
        $content = trim($content);
        if ($groupId <= 0 || $userId <= 0 || $content === '') {
            return 0;
        }
        Database::begin();
        try {
            $id = Database::insert('chat_group_messages', [
                'group_id' => $groupId,
                'user_id' => $userId,
                'content' => mb_substr($content, 0, 2000),
            ]);
            Database::update('chat_groups', ['updated_at' => date('Y-m-d H:i:s')], 'id = ?', [$groupId]);
            Database::commit();
            return $id;
        } catch (\Throwable $e) {
            Database::rollback();
            return 0;
        }
    }

    public static function markRead(int $groupId, int $userId): void
    {
        self::attempt(static function () use ($groupId, $userId) {
            $max = (int)Database::value(
                'SELECT IFNULL(MAX(id),0) FROM ' . Database::table('chat_group_messages') . ' WHERE group_id = ?',
                [$groupId], 0
            );
            Database::update(
                'chat_group_members',
                ['last_read_id' => $max],
                'group_id = ? AND user_id = ?',
                [$groupId, $userId]
            );
            return true;
        }, false);
    }

    public static function unreadTotal(int $userId): int
    {
        return (int)self::attempt(
            static fn() => (int)Database::value(
                'SELECT COUNT(*) FROM ' . Database::table('chat_group_messages') . ' gm
             INNER JOIN ' . Database::table('chat_group_members') . ' m
                ON m.group_id = gm.group_id AND m.user_id = ?
             WHERE gm.id > m.last_read_id AND gm.user_id <> ? AND gm.deleted = 0',
                [$userId, $userId], 0
            ),
            0
        );
    }

    /* ==================== 后台管理 ==================== */

    public static function adminList(int $limit = 50, int $offset = 0): array
    {
        $limit = max(1, min(200, $limit));
        return self::attempt(
            static fn() => Database::fetchAll(
                'SELECT g.*, u.username, u.nickname
             FROM ' . Database::table('chat_groups') . ' g
             LEFT JOIN ' . Database::table('users') . ' u ON u.id = g.owner_id
             ORDER BY g.id DESC LIMIT ' . $limit . ' OFFSET ' . max(0, $offset)
            ),
            []
        );
    }

    public static function deleteGroup(int $groupId, bool $notify = true): void
    {
        try {
            $group = self::find($groupId);
            $memberIds = $notify
                ? array_map('intval', array_column(Database::fetchAll(
                    'SELECT user_id FROM ' . Database::table('chat_group_members') . ' WHERE group_id = ?',
                    [$groupId]
                ), 'user_id'))
                : [];
            Database::delete('chat_group_messages', 'group_id = ?', [$groupId]);
            Database::delete('chat_group_members', 'group_id = ?', [$groupId]);
            Database::delete('chat_groups', 'id = ?', [$groupId]);
            if ($memberIds) {
                \App\Models\Notification::safeMany(
                    $memberIds,
                    'group',
                    '群聊已解散',
                    '群聊「' . (string)($group['name'] ?? '') . '」已被管理员解散',
                    'chat'
                );
            }
        } catch (\Throwable $e) {
            // 表缺失时忽略，避免后台解散群把整站打成 500
        }
    }

    /* ---------------- 加入申请 ---------------- */

    /**
     * 申请加入群聊
     * - 已有待审核申请（status=0）直接视为成功（幂等）
     * - 之前被拒绝（status=2）时把原记录重置为待审核，避免唯一键冲突
     */
    public static function request(int $groupId, int $userId): bool
    {
        if ($groupId <= 0 || $userId <= 0 || self::isMember($groupId, $userId)) {
            return false;
        }
        try {
            $row = Database::fetch(
                'SELECT id, status FROM ' . Database::table('chat_group_requests') . ' WHERE group_id = ? AND user_id = ? LIMIT 1',
                [$groupId, $userId]
            );
            if ($row) {
                $status = (int)$row['status'];
                if ($status === 0) {
                    return true;
                }
                if ($status === 2) {
                    Database::update(
                        'chat_group_requests',
                        ['status' => 0, 'created_at' => date('Y-m-d H:i:s')],
                        'id = ?',
                        [(int)$row['id']]
                    );
                    return true;
                }
                return false; // 已通过但未在成员表，属异常数据
            }
            Database::insert('chat_group_requests', [
                'group_id' => $groupId,
                'user_id' => $userId,
                'status' => 0,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * 清理某用户对某群的申请记录（退群后重新申请时可再次提交）
     */
    public static function clearRequest(int $groupId, int $userId): void
    {
        try {
            Database::delete('chat_group_requests', 'group_id = ? AND user_id = ?', [$groupId, $userId]);
        } catch (\Throwable $e) {
            // 表缺失时忽略
        }
    }

    /**
     * 某用户对某群的申请状态：-1 未申请 / 0 待审核 / 1 已通过 / 2 已拒绝
     */
    public static function requestStatus(int $groupId, int $userId): int
    {
        if ($groupId <= 0 || $userId <= 0) {
            return -1;
        }
        $row = self::attempt(
            static fn() => Database::fetch(
                'SELECT status FROM ' . Database::table('chat_group_requests') . ' WHERE group_id = ? AND user_id = ? LIMIT 1',
                [$groupId, $userId]
            ),
            null
        );
        return $row ? (int)$row['status'] : -1;
    }

    /**
     * 我申请中（待审核）的群 ID 列表
     *
     * @return int[]
     */
    public static function pendingGroupIds(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }
        $rows = self::attempt(
            static fn() => Database::fetchAll(
                'SELECT group_id FROM ' . Database::table('chat_group_requests') . ' WHERE user_id = ? AND status = 0',
                [$userId]
            ),
            []
        );
        return array_map('intval', array_column($rows, 'group_id'));
    }

    public static function pendingRequests(int $groupId): array
    {
        return self::attempt(
            static fn() => Database::fetchAll(
                'SELECT r.*, u.username, u.nickname, u.avatar FROM ' . Database::table('chat_group_requests') . ' r'
                . ' LEFT JOIN ' . Database::table('users') . ' u ON u.id = r.user_id'
                . ' WHERE r.group_id = ? AND r.status = 0 ORDER BY r.id ASC',
                [$groupId]
            ),
            []
        );
    }

    public static function pendingCount(int $groupId): int
    {
        return (int)self::attempt(
            static fn() => Database::value(
                'SELECT COUNT(*) FROM ' . Database::table('chat_group_requests') . ' WHERE group_id = ? AND status = 0',
                [$groupId],
                0
            ),
            0
        );
    }

    /** 通过 / 拒绝申请 */
    public static function handleRequest(int $requestId, bool $approve, int $actorId): bool
    {
        $row = self::attempt(
            static fn() => Database::fetch('SELECT * FROM ' . Database::table('chat_group_requests') . ' WHERE id = ?', [$requestId]),
            null
        );
        if (!$row || (int)$row['status'] !== 0) {
            return false;
        }
        $group = self::find((int)$row['group_id']);
        if (!$group || ((int)$group['owner_id'] !== $actorId && !\App\Core\Auth::isAdmin())) {
            return false;
        }
        Database::update('chat_group_requests', ['status' => $approve ? 1 : 2], 'id = ?', [$requestId]);
        if ($approve) {
            self::addMember((int)$row['group_id'], (int)$row['user_id']);
            \App\Models\Notification::send(
                (int)$row['user_id'],
                'group',
                '群申请已通过',
                '你已加入群聊「' . (string)$group['name'] . '」',
                url('chat/group/' . (int)$row['group_id']),
                $actorId
            );
        } else {
            \App\Models\Notification::safe(
                (int)$row['user_id'],
                'group',
                '群申请未通过',
                '你申请加入的群聊「' . (string)$group['name'] . '」未通过',
                url('chat/group/' . (int)$row['group_id']),
                $actorId
            );
        }
        return true;
    }

    public static function isOwner(int $groupId, int $userId): bool
    {
        $group = self::find($groupId);
        return $group && (int)$group['owner_id'] === $userId;
    }

    /* ==================== 后台管理 ==================== */

    /** 后台：按关键词搜索群（带消息数） */
    public static function adminGroups(string $kw = '', int $limit = 30, int $offset = 0): array
    {
        $where = '1=1';
        $params = [];
        if ($kw !== '') {
            $where .= ' AND (g.name LIKE ? OR u.username LIKE ? OR u.nickname LIKE ?)';
            $like = '%' . $kw . '%';
            $params = [$like, $like, $like];
        }
        return self::attempt(
            static fn() => Database::fetchAll(
                'SELECT g.*, u.username AS owner_username, u.nickname AS owner_nickname,
                    (SELECT COUNT(*) FROM ' . Database::table('chat_group_messages') . ' gm WHERE gm.group_id = g.id) AS msg_count
                 FROM ' . Database::table('chat_groups') . ' g
                 LEFT JOIN ' . Database::table('users') . ' u ON u.id = g.owner_id
                 WHERE ' . $where . '
                 ORDER BY g.id DESC LIMIT ' . max(1, min(200, $limit)) . ' OFFSET ' . max(0, $offset),
                $params
            ),
            []
        );
    }

    public static function adminGroupCount(string $kw = ''): int
    {
        $where = '1=1';
        $params = [];
        if ($kw !== '') {
            $where .= ' AND (g.name LIKE ? OR u.username LIKE ? OR u.nickname LIKE ?)';
            $like = '%' . $kw . '%';
            $params = [$like, $like, $like];
        }
        return (int)self::attempt(
            static fn() => (int)Database::value(
                'SELECT COUNT(*) FROM ' . Database::table('chat_groups') . ' g
                 LEFT JOIN ' . Database::table('users') . ' u ON u.id = g.owner_id
                 WHERE ' . $where,
                $params, 0
            ),
            0
        );
    }

    /** 后台：某群的消息（分页，正序） */
    public static function adminMessages(int $groupId, int $limit = 100, int $offset = 0): array
    {
        return self::attempt(static function () use ($groupId, $limit, $offset) {
            $rows = Database::fetchAll(
                'SELECT gm.*, u.username, u.nickname, u.avatar
                 FROM ' . Database::table('chat_group_messages') . ' gm
                 LEFT JOIN ' . Database::table('users') . ' u ON u.id = gm.user_id
                 WHERE gm.group_id = ? ORDER BY gm.id DESC LIMIT ' . max(1, min(500, $limit)) . ' OFFSET ' . max(0, $offset),
                [$groupId]
            );
            return array_reverse($rows);
        }, []);
    }

    public static function adminMessageCount(int $groupId): int
    {
        return (int)self::attempt(
            static fn() => (int)Database::value(
                'SELECT COUNT(*) FROM ' . Database::table('chat_group_messages') . ' WHERE group_id = ?',
                [$groupId], 0
            ),
            0
        );
    }

    /** 后台：删除单条群消息 */
    public static function adminDeleteMessage(int $id): bool
    {
        return Database::delete('chat_group_messages', 'id = ?', [$id]) > 0;
    }
}
