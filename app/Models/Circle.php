<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * 圈子（兴趣小组）
 */
class Circle
{
    public static function all(bool $onlyVisible = true): array
    {
        $where = $onlyVisible ? ' WHERE status = 1' : '';
        return Database::fetchAll(
            'SELECT * FROM ' . Database::table('circles') . $where
            . ' ORDER BY is_recommend DESC, sort_order DESC, member_count DESC, id DESC'
        );
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM ' . Database::table('circles') . ' WHERE id = ?', [$id]);
    }

    public static function findBySlug(string $slug): ?array
    {
        return Database::fetch('SELECT * FROM ' . Database::table('circles') . ' WHERE slug = ?', [$slug]);
    }

    public static function create(array $data): int
    {
        return Database::insert('circles', array_merge(['created_at' => date('Y-m-d H:i:s')], $data));
    }

    public static function update(int $id, array $data): int
    {
        return Database::update('circles', $data, 'id = ?', ['i' => $id]);
    }

    public static function delete(int $id): void
    {
        Database::delete('circle_members', 'circle_id = ?', ['c' => $id]);
        Database::delete('circles', 'id = ?', ['i' => $id]);
    }

    public static function isMember(int $circleId, int $userId): bool
    {
        if ($circleId <= 0 || $userId <= 0) {
            return false;
        }
        return (bool)Database::value(
            'SELECT id FROM ' . Database::table('circle_members') . ' WHERE circle_id = ? AND user_id = ?',
            [$circleId, $userId]
        );
    }

    public static function join(int $circleId, int $userId): bool
    {
        if ($circleId <= 0 || $userId <= 0 || self::isMember($circleId, $userId)) {
            return false;
        }
        $circle = self::find($circleId);
        if (!$circle || (int)$circle['is_open'] !== 1) {
            return false;
        }
        Database::insert('circle_members', [
            'circle_id' => $circleId,
            'user_id' => $userId,
            'role' => 0,
            'joined_at' => date('Y-m-d H:i:s'),
        ]);
        self::syncCount($circleId);
        return true;
    }

    public static function leave(int $circleId, int $userId): bool
    {
        $deleted = Database::delete(
            'circle_members',
            'circle_id = ? AND user_id = ? AND role = 0',
            ['c' => $circleId, 'u' => $userId]
        );
        if ($deleted) {
            self::syncCount($circleId);
            return true;
        }
        return false;
    }

    /** 成员在圈子内的角色：0 非成员 / 1 圈主 / 2 管理员 / 3 普通成员 */
    public static function roleOf(int $circleId, int $userId): int
    {
        if ($circleId <= 0 || $userId <= 0) {
            return 0;
        }
        $circle = self::find($circleId);
        if (!$circle) {
            return 0;
        }
        if ((int)($circle['owner_id'] ?? 0) === $userId) {
            return 1;
        }
        $row = Database::fetch(
            'SELECT role FROM ' . Database::table('circle_members') . ' WHERE circle_id = ? AND user_id = ?',
            [$circleId, $userId]
        );
        if (!$row) {
            return 0;
        }
        return (int)$row['role'] === 1 ? 1 : ((int)$row['role'] >= 2 ? 2 : 3);
    }

    /** 是否可管理圈子（圈主 / 圈子管理员 / 站点管理员） */
    public static function canManage(int $circleId, int $userId, bool $isSiteAdmin = false): bool
    {
        if ($isSiteAdmin) {
            return true;
        }
        $role = self::roleOf($circleId, $userId);
        return $role === 1 || $role === 2;
    }

    /** 申请加入（is_open = 0 的圈子）：写入 / 重置申请记录 */
    public static function requestJoin(int $circleId, int $userId, string $note = ''): bool
    {
        if ($circleId <= 0 || $userId <= 0 || self::isMember($circleId, $userId)) {
            return false;
        }
        $circle = self::find($circleId);
        if (!$circle || (int)$circle['status'] !== 1 || (int)$circle['is_open'] === 1) {
            return false;
        }
        $note = mb_substr(trim($note), 0, 200);
        $exists = Database::fetch(
            'SELECT id, status FROM ' . Database::table('circle_requests') . ' WHERE circle_id = ? AND user_id = ?',
            [$circleId, $userId]
        );
        if ($exists) {
            if ((int)$exists['status'] === 0) {
                return true;
            }
            Database::update('circle_requests', [
                'note' => $note,
                'status' => 0,
                'handled_by' => 0,
                'handled_at' => null,
                'created_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', ['i' => (int)$exists['id']]);
            return true;
        }
        Database::insert('circle_requests', [
            'circle_id' => $circleId,
            'user_id' => $userId,
            'note' => $note,
            'status' => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        // 通知圈主与圈子管理员，避免他们不翻管理页就漏掉申请
        $applicant = Database::fetch(
            'SELECT username, nickname FROM ' . Database::table('users') . ' WHERE id = ?',
            [$userId]
        );
        $name = trim((string)($applicant['nickname'] ?? '')) !== ''
            ? (string)$applicant['nickname']
            : (string)($applicant['username'] ?? ('用户#' . $userId));
        self::notifyManagers(
            $circleId,
            '新的入圈申请',
            $name . ' 申请加入「' . (string)$circle['name'] . '」' . ($note !== '' ? '：' . mb_substr($note, 0, 60) : ''),
            'circle/' . $circleId . '/manage?tab=members',
            $userId
        );
        return true;
    }

    /**
     * 通知圈子管理层（圈主 + 圈子管理员）
     */
    public static function notifyManagers(int $circleId, string $title, string $content, string $link = '', int $fromId = 0): int
    {
        $circle = self::find($circleId);
        if (!$circle) {
            return 0;
        }
        $ids = [(int)($circle['owner_id'] ?? 0)];
        $rows = Database::fetchAll(
            'SELECT user_id FROM ' . Database::table('circle_members') . ' WHERE circle_id = ? AND role >= 2',
            [$circleId]
        );
        foreach ($rows as $r) {
            $ids[] = (int)$r['user_id'];
        }
        return Notification::safeMany($ids, 'circle', $title, $content, $link, $fromId);
    }

    /** 待处理的加入申请 */
    public static function pendingRequests(int $circleId, int $limit = 50): array
    {
        return Database::fetchAll(
            'SELECT r.*, u.username, u.nickname, u.avatar, u.signature FROM ' . Database::table('circle_requests') . ' r'
            . ' LEFT JOIN ' . Database::table('users') . ' u ON u.id = r.user_id'
            . ' WHERE r.circle_id = ? AND r.status = 0 ORDER BY r.id DESC LIMIT ' . (int)$limit,
            [$circleId]
        );
    }

    public static function pendingRequestCount(int $circleId): int
    {
        return (int)Database::value(
            'SELECT COUNT(*) FROM ' . Database::table('circle_requests') . ' WHERE circle_id = ? AND status = 0',
            [$circleId],
            0
        );
    }

    /** 当前用户对该圈子是否有待处理申请 */
    public static function hasPendingRequest(int $circleId, int $userId): bool
    {
        if ($circleId <= 0 || $userId <= 0) {
            return false;
        }
        return (bool)Database::value(
            'SELECT id FROM ' . Database::table('circle_requests') . ' WHERE circle_id = ? AND user_id = ? AND status = 0',
            [$circleId, $userId]
        );
    }

    /** 通过加入申请，返回被通过的用户 ID（失败返回 null） */
    public static function approveRequest(int $circleId, int $requestId, int $operatorId): ?int
    {
        $req = Database::fetch(
            'SELECT * FROM ' . Database::table('circle_requests') . ' WHERE id = ? AND circle_id = ? AND status = 0',
            [$requestId, $circleId]
        );
        if (!$req) {
            return null;
        }
        $userId = (int)$req['user_id'];
        if ($userId > 0 && !self::isMember($circleId, $userId)) {
            Database::insert('circle_members', [
                'circle_id' => $circleId,
                'user_id' => $userId,
                'role' => 0,
                'joined_at' => date('Y-m-d H:i:s'),
            ]);
            self::syncCount($circleId);
        }
        Database::update('circle_requests', [
            'status' => 1,
            'handled_by' => $operatorId,
            'handled_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', ['i' => $requestId]);
        return $userId;
    }

    /** 拒绝加入申请 */
    public static function rejectRequest(int $circleId, int $requestId, int $operatorId): bool
    {
        $req = Database::fetch(
            'SELECT id FROM ' . Database::table('circle_requests') . ' WHERE id = ? AND circle_id = ? AND status = 0',
            [$requestId, $circleId]
        );
        if (!$req) {
            return false;
        }
        $row = Database::fetch(
            'SELECT user_id FROM ' . Database::table('circle_requests') . ' WHERE id = ?',
            [$requestId]
        );
        Database::update('circle_requests', [
            'status' => 2,
            'handled_by' => $operatorId,
            'handled_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', ['i' => $requestId]);
        $circle = self::find($circleId);
        if ($circle && $row) {
            Notification::safe(
                (int)$row['user_id'],
                'circle',
                '你的入圈申请未通过',
                '「' . (string)$circle['name'] . '」未通过你的加入申请',
                'circle/' . $circleId,
                $operatorId
            );
        }
        return true;
    }

    /** 设置成员角色：2 管理员 / 0 普通成员（不能操作圈主） */
    public static function setMemberRole(int $circleId, int $userId, int $role): bool
    {
        $role = $role >= 2 ? 2 : 0;
        $circle = self::find($circleId);
        if (!$circle || $userId <= 0 || (int)($circle['owner_id'] ?? 0) === $userId) {
            return false;
        }
        $row = Database::fetch(
            'SELECT id, role FROM ' . Database::table('circle_members') . ' WHERE circle_id = ? AND user_id = ?',
            [$circleId, $userId]
        );
        if (!$row || (int)$row['role'] === 1) {
            return false;
        }
        Database::update('circle_members', ['role' => $role], 'id = ?', ['i' => (int)$row['id']]);
        Notification::safe(
            $userId,
            'circle',
            $role === 2 ? '你已被设为圈子管理员' : '你的圈子管理员身份已被取消',
            '圈子「' . (string)$circle['name'] . '」',
            'circle/' . $circleId,
            0
        );
        return true;
    }

    /** 转让圈主：新圈主必须是成员；原圈主降为管理员 */
    public static function transferOwner(int $circleId, int $newOwnerId): bool
    {
        $circle = self::find($circleId);
        if (!$circle || $newOwnerId <= 0) {
            return false;
        }
        $oldOwner = (int)($circle['owner_id'] ?? 0);
        if ($oldOwner === $newOwnerId || !self::isMember($circleId, $newOwnerId)) {
            return false;
        }
        Database::update('circles', ['owner_id' => $newOwnerId], 'id = ?', ['i' => $circleId]);
        Database::update('circle_members', ['role' => 1], 'circle_id = ? AND user_id = ?', ['c' => $circleId, 'u' => $newOwnerId]);
        if ($oldOwner > 0) {
            Database::update('circle_members', ['role' => 2], 'circle_id = ? AND user_id = ?', ['c' => $circleId, 'u' => $oldOwner]);
            Notification::safe(
                $oldOwner,
                'circle',
                '圈子已转让',
                '你已将「' . (string)$circle['name'] . '」转让给他人，现在身份为圈子管理员',
                'circle/' . $circleId
            );
        }
        Notification::safe(
            $newOwnerId,
            'circle',
            '你已成为圈子圈主',
            '你已成为「' . (string)$circle['name'] . '」的新圈主',
            'circle/' . $circleId
        );
        return true;
    }

    /** 成员总数（成员表） */
    public static function adminCount(int $circleId): int
    {
        return (int)Database::value(
            'SELECT COUNT(*) FROM ' . Database::table('circle_members') . ' WHERE circle_id = ? AND role >= 2',
            [$circleId],
            0
        );
    }

    public static function syncCount(int $circleId): void
    {
        $n = (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('circle_members') . ' WHERE circle_id = ?', [$circleId], 0);
        Database::update('circles', ['member_count' => $n], 'id = ?', ['i' => $circleId]);
    }

    public static function members(int $circleId, int $limit = 20): array
    {
        return Database::fetchAll(
            'SELECT m.*, u.username, u.nickname, u.avatar FROM ' . Database::table('circle_members') . ' m'
            . ' LEFT JOIN ' . Database::table('users') . ' u ON u.id = m.user_id'
            . ' WHERE m.circle_id = ? ORDER BY m.role DESC, m.id ASC LIMIT ' . (int)$limit,
            [$circleId]
        );
    }

    /** 移除成员（不能移除圈主，管理员与普通成员可移除） */
    public static function removeMember(int $circleId, int $userId): bool
    {
        $circle = self::find($circleId);
        if (!$circle || $userId <= 0 || (int)($circle['owner_id'] ?? 0) === $userId) {
            return false;
        }
        $deleted = Database::delete(
            'circle_members',
            'circle_id = ? AND user_id = ? AND role <> 1',
            ['c' => $circleId, 'u' => $userId]
        );
        if ($deleted) {
            self::syncCount($circleId);
            Notification::safe(
                $userId,
                'circle',
                '你已被移出圈子',
                '你已被移出圈子「' . (string)$circle['name'] . '」',
                'circle/' . $circleId
            );
        }
        return (bool)$deleted;
    }

    /** 解散圈子：同时清理成员与独立板块 */
    public static function dissolve(int $id): bool
    {
        $circle = self::find($id);
        if (!$circle) {
            return false;
        }
        $forumId = (int)($circle['forum_id'] ?? 0);
        $memberIds = array_map('intval', array_column(Database::fetchAll(
            'SELECT user_id FROM ' . Database::table('circle_members') . ' WHERE circle_id = ?',
            [$id]
        ), 'user_id'));
        Database::delete('circle_members', 'circle_id = ?', ['c' => $id]);
        Database::delete('circle_requests', 'circle_id = ?', ['c' => $id]);
        Database::delete('circles', 'id = ?', ['i' => $id]);
        // 逐个清理圈内主题（连带回复、标签、点赞、推荐与用户发帖计数），避免残留孤儿数据
        if ($forumId > 0) {
            $threadIds = Database::fetchAll(
                'SELECT id FROM ' . Database::table('threads') . ' WHERE forum_id = ?',
                [$forumId]
            );
            foreach ($threadIds as $t) {
                Thread::delete((int)$t['id']);
            }
            Database::delete('forums', 'id = ?', ['i' => $forumId]);
        }
        // 解散后通知成员，避免他们的帖子无声消失
        if ($memberIds) {
            Notification::safeMany(
                $memberIds,
                'circle',
                '圈子已解散',
                '圈子「' . (string)$circle['name'] . '」已被解散，圈内内容不再展示',
                'circles'
            );
        }
        return true;
    }
}
