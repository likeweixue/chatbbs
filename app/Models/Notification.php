<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class Notification
{
    /**
     * 发送通知
     */
    public static function send(int $userId, string $type, string $title, string $content = '', string $link = '', int $fromId = 0): int
    {
        if ($userId <= 0 || $userId === $fromId) {
            return 0;
        }
        return Database::insert('notifications', [
            'user_id' => $userId,
            'from_id' => $fromId,
            'type' => $type,
            'title' => $title,
            'content' => $content,
            'link' => self::normalizeLink($link),
            'is_read' => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * 规范化通知链接：调用方可能写裸路径（circle/1、chat），
     * 也可能写完整地址或带锚点地址，此处统一补全，避免点击 404。
     */
    public static function normalizeLink(string $link): string
    {
        $link = trim($link);
        if ($link === '') {
            return '';
        }
        // 已是完整地址
        if (preg_match('#^https?://#i', $link) === 1) {
            return $link;
        }
        // 站点根路径（/xxx）直接拼接域名
        if (str_starts_with($link, '/')) {
            return rtrim(site_base(), '/') . $link;
        }
        // 裸路径：拆出锚点后交给 url()，再把锚点拼回（query 模式下锚点必须在 url 之外）
        $hash = '';
        $pos = strpos($link, '#');
        if ($pos !== false) {
            $hash = substr($link, $pos);
            $link = substr($link, 0, $pos);
        }
        if ($link === '') {
            return url('') . $hash;
        }
        return url($link) . $hash;
    }

    /**
     * 静默发送：通知失败不应阻断主流程（表缺失 / 字段异常等）
     */
    public static function safe(int $userId, string $type, string $title, string $content = '', string $link = '', int $fromId = 0): int
    {
        try {
            return self::send($userId, $type, $title, $content, $link, $fromId);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * 批量发送（自动去重、跳过非正数用户；自己给自己不发由 send 内部处理）
     *
     * @param int[] $userIds
     */
    public static function safeMany(array $userIds, string $type, string $title, string $content = '', string $link = '', int $fromId = 0): int
    {
        $n = 0;
        foreach (array_unique(array_map('intval', $userIds)) as $uid) {
            if ($uid <= 0) {
                continue;
            }
            if (self::safe($uid, $type, $title, $content, $link, $fromId) > 0) {
                $n++;
            }
        }
        return $n;
    }

    /**
     * 管理员 / 版主的用户 ID 列表
     *
     * @return int[]
     */
    public static function adminIds(bool $includeMods = true): array
    {
        try {
            $roles = $includeMods ? '1,2,3' : '1,2';
            $rows = Database::fetchAll(
                'SELECT id FROM ' . Database::table('users')
                . ' WHERE status = 1 AND (is_admin = 1 OR group_id IN (' . $roles . '))'
            );
            return array_map('intval', array_column($rows, 'id'));
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * 通知所有管理员（可追加其它处理人，例如对应板块版主）
     *
     * @param int[] $extraIds
     */
    public static function notifyAdmins(string $type, string $title, string $content = '', string $link = '', int $fromId = 0, array $extraIds = []): int
    {
        $ids = array_merge(self::adminIds(), $extraIds);
        return self::safeMany($ids, $type, $title, $content, $link, $fromId);
    }

    public static function list(int $userId, int $page = 1, int $perPage = 20, ?bool $unread = null): array
    {
        $where = 'user_id = ?';
        $params = [$userId];
        if ($unread === true) {
            $where .= ' AND is_read = 0';
        }
        $total = (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('notifications') . ' WHERE ' . $where, $params, 0);
        $offset = ($page - 1) * $perPage;
        $items = Database::fetchAll(
            'SELECT n.*, u.nickname AS from_name, u.avatar AS from_avatar
             FROM ' . Database::table('notifications') . ' n
             LEFT JOIN ' . Database::table('users') . ' u ON u.id = n.from_id
             WHERE ' . $where . ' ORDER BY n.is_read ASC, n.id DESC LIMIT ' . $offset . ',' . $perPage,
            $params
        );
        return ['total' => $total, 'items' => $items];
    }

    /**
     * 找到属于指定用户的单条通知（点击跳转前校验归属 + 读取目标链接）
     */
    public static function findForUser(int $userId, int $id): ?array
    {
        if ($userId <= 0 || $id <= 0) {
            return null;
        }
        $row = Database::fetch(
            'SELECT * FROM ' . Database::table('notifications') . ' WHERE id = ? AND user_id = ? LIMIT 1',
            [$id, $userId]
        );
        return $row ?: null;
    }

    public static function unreadCount(int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }
        return (int)Database::value(
            'SELECT COUNT(*) FROM ' . Database::table('notifications') . ' WHERE user_id = ? AND is_read = 0',
            [$userId], 0
        );
    }

    /**
     * 通知列表状态签名：实时轮询据此判断「有没有变化」，避免无变化时重复输出 HTML。
     * 覆盖未读数、列表总数与当前可见条目的 id/已读状态（已读、删除、新增都会变）。
     *
     * @param string $filter all | unread | unread-menu（下拉只看未读）
     */
    public static function stateSignature(int $userId, string $filter = 'all', int $limit = 20): string
    {
        if ($userId <= 0) {
            return '';
        }
        $unreadOnly = $filter === 'unread' || $filter === 'unread-menu';
        $where = 'user_id = ?' . ($unreadOnly ? ' AND is_read = 0' : '');
        $total = (int)Database::value(
            'SELECT COUNT(*) FROM ' . Database::table('notifications') . ' WHERE ' . $where,
            [$userId], 0
        );
        $rows = Database::fetchAll(
            'SELECT id, is_read FROM ' . Database::table('notifications')
            . ' WHERE ' . $where . ' ORDER BY is_read ASC, id DESC LIMIT ' . max(1, $limit),
            [$userId]
        );
        $parts = [self::unreadCount($userId), $total];
        foreach ($rows as $r) {
            $parts[] = (int)$r['id'] . ':' . (int)$r['is_read'];
        }
        return md5(implode('|', $parts));
    }

    public static function markRead(int $userId, int $id = 0): void
    {
        if ($id > 0) {
            Database::update('notifications', ['is_read' => 1], 'id = ? AND user_id = ?', ['id' => $id, 'uid' => $userId]);
        } else {
            Database::update('notifications', ['is_read' => 1], 'user_id = ?', ['uid' => $userId]);
        }
    }

    /**
     * 业务对象（如举报）处理后，把所有管理员对应的通知标记为已读，
     * 避免已处理完但前台通知里仍一直挂着未读。
     *
     * @param string   $type          通知类型（如 report / friend_link）
     * @param string[] $links         新格式精确链接（带对象 ID）
     * @param string   $legacyLink    旧格式通用列表链接（配合内容前缀，避免误伤其它待处理通知）
     * @param string   $contentPrefix 通知内容前缀
     */
    public static function markHandledRead(string $type, array $links, string $legacyLink = '', string $contentPrefix = ''): int
    {
        $conds = [];
        $params = [];
        foreach (array_unique(array_filter(array_map('strval', $links))) as $link) {
            $conds[] = 'link = ?';
            $params[] = $link;
        }
        if ($legacyLink !== '' && $contentPrefix !== '') {
            $conds[] = '(link = ? AND content LIKE ?)';
            $params[] = $legacyLink;
            $params[] = $contentPrefix . '%';
        }
        if (!$conds) {
            return 0;
        }
        try {
            $sql = 'UPDATE ' . Database::table('notifications') . ' SET is_read = 1'
                . ' WHERE is_read = 0 AND type = ? AND (' . implode(' OR ', $conds) . ')';
            array_unshift($params, $type);
            return Database::query($sql, $params)->rowCount();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public static function delete(int $userId, int $id): void
    {
        Database::delete('notifications', 'id = ? AND user_id = ?', ['id' => $id, 'uid' => $userId]);
    }

    /**
     * 全站系统通知
     */
    public static function broadcast(string $title, string $content, string $link = ''): int
    {
        $n = 0;
        $users = Database::fetchAll('SELECT id FROM ' . Database::table('users') . ' WHERE status = 1');
        foreach ($users as $u) {
            self::send((int)$u['id'], 'system', $title, $content, $link);
            $n++;
        }
        return $n;
    }
}
