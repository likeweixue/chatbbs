<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class Report
{
    public static function create(int $userId, string $type, int $targetId, string $reason, string $detail = ''): int
    {
        $exists = Database::value(
            'SELECT id FROM ' . Database::table('reports') . ' WHERE user_id = ? AND target_type = ? AND target_id = ? AND status = 0',
            [$userId, $type, $targetId]
        );
        if ($exists) {
            return 0;
        }
        $id = Database::insert('reports', [
            'user_id' => $userId, 'target_type' => $type, 'target_id' => $targetId,
            'reason' => $reason, 'detail' => $detail, 'status' => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        if ($id > 0) {
            self::notifyAdmins($id, $userId);
        }
        return $id;
    }

    /**
     * 内置默认举报原因（按类型）
     * 用户可在后台「举报审核 → 举报原因设置」里覆盖。
     */
    public static function defaultReasons(): array
    {
        return [
            'thread' => ['垃圾广告', '色情低俗', '人身攻击', '违法违规', '文不对题', '其他'],
            'post' => ['垃圾广告', '色情低俗', '人身攻击', '违法违规', '灌水刷屏', '其他'],
            'user' => ['虚假资料', '头像昵称违规', '冒充他人', '广告营销号', '恶意骚扰', '其他'],
            'say' => ['垃圾广告', '色情低俗', '人身攻击', '违法违规', '其他'],
            'pm' => ['垃圾广告', '人身攻击', '恶意骚扰', '违法违规', '其他'],
            'group_message' => ['垃圾广告', '人身攻击', '恶意骚扰', '违法违规', '其他'],
            'circle' => ['垃圾广告', '色情低俗', '违法违规', '圈名/头像违规', '恶意骚扰', '其他'],
        ];
    }

    /** 所有举报类型（后台配置用） */
    public static function types(): array
    {
        return ['thread' => '主题', 'post' => '回复', 'user' => '用户', 'say' => '说说', 'circle' => '圈子', 'pm' => '私信', 'group_message' => '群消息'];
    }

    /**
     * 某类型的举报原因列表（后台配置优先，缺省回退内置默认）
     */
    public static function reasonsFor(string $type): array
    {
        $raw = (string)\App\Core\Settings::get('report_reasons', '');
        $configured = [];
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $configured = $decoded;
            }
        }
        $defaults = self::defaultReasons();
        $reasons = $configured[$type] ?? ($defaults[$type] ?? ['其他']);
        if (!is_array($reasons)) { $reasons = [$reasons]; }
        $reasons = array_values(array_filter(array_map('trim', $reasons), static fn($v) => $v !== ''));
        return $reasons ?: ['其他'];
    }

    /**
     * 所有类型的举报原因映射（type => [原因...]）
     * 供前台布局注入 window.CB_REPORT_REASONS，举报框按类型动态加载。
     */
    public static function reasonsMap(): array
    {
        $out = [];
        foreach (self::types() as $type => $label) {
            $out[(string)$type] = self::reasonsFor((string)$type);
        }
        return $out;
    }

    /** 举报类型中文名 */
    public static function typeLabel(string $type): string
    {
        return match ($type) {
            'thread' => '主题',
            'post' => '回复',
            'say' => '说说',
            'user' => '用户',
            'circle' => '圈子',
            'pm' => '私信',
            'group_message' => '群消息',
            default => '内容',
        };
    }

    /** 举报涉及的板块版主（管理员之外一并通知）；圈子举报则不额外通知圈主/圈子管理员 */
    private static function extraModeratorIds(string $type, int $targetId): array
    {
        if (!in_array($type, ['thread', 'post', 'circle'], true)) {
            return [];
        }
        if ($type === 'circle') {
            // 圈子没有独立版主概念，交由站点管理员处理
            return [];
        }
        $forumId = 0;
        if ($type === 'thread') {
            $t = Thread::find($targetId);
            $forumId = (int)($t['forum_id'] ?? 0);
        } else {
            $p = Post::find($targetId);
            if ($p) {
                $t = Thread::find((int)$p['thread_id']);
                $forumId = (int)($t['forum_id'] ?? 0);
            }
        }
        if ($forumId <= 0) {
            return [];
        }
        $forum = Database::fetch(
            'SELECT moderators FROM ' . Database::table('forums') . ' WHERE id = ?',
            [$forumId]
        );
        $mods = array_filter(array_map('trim', preg_split('/[,\s]+/', (string)($forum['moderators'] ?? ''))));
        if (!$mods) {
            return [];
        }
        $ids = [];
        $names = [];
        foreach ($mods as $m) {
            if (ctype_digit($m)) {
                $ids[] = (int)$m;
            } else {
                $names[] = $m;
            }
        }
        if ($names) {
            $in = implode(',', array_fill(0, count($names), '?'));
            $rows = Database::fetchAll(
                'SELECT id FROM ' . Database::table('users') . ' WHERE username IN (' . $in . ') AND status = 1',
                $names
            );
            foreach ($rows as $r) {
                $ids[] = (int)$r['id'];
            }
        }
        return $ids;
    }

    /** 新举报：站内通知管理员与相关版主，避免必须等人翻后台才发现 */
    private static function notifyAdmins(int $reportId, int $reporterId): void
    {
        try {
            $report = self::find($reportId);
            if (!$report) {
                return;
            }
            $title = mb_substr(trim((string)self::targetTitle($report)), 0, 40);
            $reason = trim((string)($report['reason'] ?? ''));
            $content = '举报了' . self::typeLabel((string)$report['target_type'])
                . ($title !== '' ? '「' . $title . '」' : '')
                . ($reason !== '' ? '：' . mb_substr($reason, 0, 60) : '');
            $extra = self::extraModeratorIds((string)$report['target_type'], (int)$report['target_id']);
            // 直达该条举报详情，方便管理员点击即处理
            \App\Models\Notification::notifyAdmins(
                'report',
                '有新的举报待处理',
                $content,
                admin_url('reports/view/' . $reportId),
                $reporterId,
                $extra
            );
        } catch (\Throwable $e) {
            // 通知失败不影响举报提交
        }
    }

    /**
     * 举报处理后同步把管理员收到的对应通知标记为已读（兼容旧通知的通用列表链接）
     */
    public static function markAdminNotificationsRead(array $report): int
    {
        try {
            $title = mb_substr(trim((string)self::targetTitle($report)), 0, 40);
            $prefix = '举报了' . self::typeLabel((string)($report['target_type'] ?? ''))
                . ($title !== '' ? '「' . $title . '」' : '');
            return Notification::markHandledRead(
                'report',
                [admin_url('reports/view/' . (int)($report['id'] ?? 0))],
                admin_url('reports'),
                $prefix
            );
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public static function list(int $page = 1, int $perPage = 20, int $status = -1): array
    {
        $where = '1=1';
        $params = [];
        if ($status >= 0) {
            $where .= ' AND status = ?';
            $params[] = $status;
        }
        $total = (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('reports') . ' WHERE ' . $where, $params, 0);
        $offset = ($page - 1) * $perPage;
        $items = Database::fetchAll(
            'SELECT r.*, u.username FROM ' . Database::table('reports') . ' r
             LEFT JOIN ' . Database::table('users') . ' u ON u.id = r.user_id
             WHERE ' . $where . ' ORDER BY r.status ASC, r.id DESC LIMIT ' . $offset . ',' . $perPage,
            $params
        );
        return ['total' => $total, 'items' => $items];
    }

    public static function find(int $id): ?array
    {
        return Database::fetch(
            'SELECT r.*, u.username, u.nickname FROM ' . Database::table('reports') . ' r
             LEFT JOIN ' . Database::table('users') . ' u ON u.id = r.user_id
             WHERE r.id = ?',
            [$id]
        );
    }

    /**
     * 举报对象在前台对应的可访问地址；对象已不存在（或类型没有前台页面）时返回空串。
     * 私信 / 群消息没有独立页面，由调用方回退到后台举报详情（内含完整消息内容）。
     */
    public static function targetUrl(array $report): string
    {
        $id = (int)($report['target_id'] ?? 0);
        if ($id <= 0) {
            return '';
        }
        switch ((string)($report['target_type'] ?? '')) {
            case 'thread':
                return Thread::find($id) ? url('thread/' . $id) : '';
            case 'post':
                $p = Post::find($id);
                return ($p && (int)$p['thread_id'] > 0)
                    ? url('thread/' . (int)$p['thread_id'] . '#post-' . $id)
                    : '';
            case 'say':
                return Say::find($id) ? url('say#say-' . $id) : '';
            case 'user':
                return User::find($id) ? url('user/' . $id) : '';
            case 'circle':
                return Circle::find($id) ? url('circle/' . $id) : '';
        }
        return '';
    }

    public static function handle(int $id, int $status, int $adminId, string $note = ''): void
    {
        Database::update('reports', [
            'status' => $status,
            'handle_user' => $adminId,
            'handle_note' => $note,
            'handled_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', ['id' => $id]);
    }

    public static function pending(): int
    {
        return (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('reports') . ' WHERE status = 0', [], 0);
    }

    public static function targetTitle(array $report): string
    {
        switch ($report['target_type']) {
            case 'thread':
                $t = Thread::find((int)$report['target_id']);
                return $t ? (string)$t['title'] : '(已删除)';
            case 'post':
                $p = Post::find((int)$report['target_id']);
                return $p ? mb_substr(strip_tags((string)$p['content_text']), 0, 40) : '(已删除)';
            case 'say':
                $s = Say::find((int)$report['target_id']);
                return $s ? mb_substr(strip_tags((string)$s['content']), 0, 40) : '(已删除)';
            case 'user':
                $u = User::find((int)$report['target_id']);
                return $u ? (string)$u['username'] : '(已删除)';
            case 'circle':
                $c = Circle::find((int)$report['target_id']);
                return $c ? (string)$c['name'] : '(已删除)';
            case 'pm':
                $m = Database::fetch(
                    'SELECT content FROM ' . Database::table('private_messages') . ' WHERE id = ?',
                    [(int)$report['target_id']]
                );
                return $m ? mb_substr(strip_tags((string)$m['content']), 0, 40) : '(已删除)';
            case 'group_message':
                $m = Database::fetch(
                    'SELECT content FROM ' . Database::table('chat_group_messages') . ' WHERE id = ?',
                    [(int)$report['target_id']]
                );
                return $m ? mb_substr(strip_tags((string)$m['content']), 0, 40) : '(已删除)';
        }
        return '(未知)';
    }

    /**
     * 举报对象详情（供后台审核展示完整内容）
     *
     * @return array{label:string,content:string,author:string,extra:string}
     */
    public static function targetDetail(array $report): array
    {
        $id = (int)$report['target_id'];
        $none = ['label' => '(未知)', 'content' => '', 'author' => '', 'extra' => ''];
        switch ($report['target_type']) {
            case 'circle':
                $c = Circle::find($id);
                if (!$c) {
                    return ['label' => '圈子（已删除）', 'content' => '', 'author' => '', 'extra' => ''];
                }
                $owner = User::find((int)($c['owner_id'] ?? 0));
                return [
                    'label' => '圈子：' . (string)$c['name'],
                    'content' => trim((string)($c['description'] ?? '')) !== ''
                        ? (string)$c['description']
                        : (string)($c['notice'] ?? ''),
                    'author' => '圈主：' . (string)($owner['username'] ?? ('UID ' . (int)($c['owner_id'] ?? 0))),
                    'extra' => '成员 ' . (int)($c['member_count'] ?? 0) . ' · 状态：'
                        . ((int)($c['status'] ?? 1) === 1 ? '正常' : '隐藏/待审'),
                ];
            case 'pm':
                $m = Database::fetch(
                    'SELECT m.*, f.username AS from_name, f.nickname AS from_nick, t.username AS to_name, t.nickname AS to_nick
                     FROM ' . Database::table('private_messages') . ' m
                     LEFT JOIN ' . Database::table('users') . ' f ON f.id = m.from_id
                     LEFT JOIN ' . Database::table('users') . ' t ON t.id = m.to_id
                     WHERE m.id = ?',
                    [$id]
                );
                if (!$m) {
                    return ['label' => '私信（已删除）', 'content' => '', 'author' => '', 'extra' => ''];
                }
                return [
                    'label' => '私信消息 #' . $id,
                    'content' => (string)$m['content'],
                    'author' => (string)($m['from_nick'] ?: $m['from_name'] ?: '?'),
                    'extra' => '接收人：' . (string)($m['to_nick'] ?: $m['to_name'] ?: '?')
                        . ' · ' . (string)$m['created_at'],
                ];
            case 'group_message':
                $m = Database::fetch(
                    'SELECT gm.*, u.username, u.nickname, g.name AS group_name
                     FROM ' . Database::table('chat_group_messages') . ' gm
                     LEFT JOIN ' . Database::table('users') . ' u ON u.id = gm.user_id
                     LEFT JOIN ' . Database::table('chat_groups') . ' g ON g.id = gm.group_id
                     WHERE gm.id = ?',
                    [$id]
                );
                if (!$m) {
                    return ['label' => '群消息（已删除）', 'content' => '', 'author' => '', 'extra' => ''];
                }
                return [
                    'label' => '群消息 #' . $id,
                    'content' => (string)$m['content'],
                    'author' => (string)($m['nickname'] ?: $m['username'] ?: '?'),
                    'extra' => '群：' . (string)($m['group_name'] ?: '?')
                        . (isset($m['group_id']) ? '（ID:' . (int)$m['group_id'] . '）' : '')
                        . ' · ' . (string)$m['created_at'],
                ];
        }
        return $none;
    }

    /**
     * 删除被举报的聊天消息（审核通过后调用）
     */
    public static function deleteTarget(string $type, int $targetId): bool
    {
        if ($type === 'pm') {
            return Database::delete('private_messages', 'id = ?', [$targetId]) > 0;
        }
        if ($type === 'group_message') {
            return Database::delete('chat_group_messages', 'id = ?', [$targetId]) > 0;
        }
        return false;
    }
}
