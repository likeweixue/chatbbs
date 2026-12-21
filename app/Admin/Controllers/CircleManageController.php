<?php

declare(strict_types=1);

namespace App\Admin\Controllers;

use App\Admin\AdminUI;
use App\Admin\BaseAdmin;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Models\Circle;
use App\Models\Forum;
use App\Models\Notification;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;

/**
 * 圈子管理中心：成员管理 / 帖子管理 / 回复管理 / 申请管理
 */
class CircleManageController extends BaseAdmin
{
    /**
     * 圈子管理中心顶部子导航（概览 / 成员管理 / 帖子管理 / 回复管理 / 申请管理）
     */
    public static function tabs(array $circle, string $active): string
    {
        $cid = (int)$circle['id'];
        $forumId = (int)($circle['forum_id'] ?? 0);
        $tt = Database::table('threads');
        $pt = Database::table('posts');
        $rt = Database::table('circle_requests');

        $threadCount = $forumId > 0
            ? (int)Database::value('SELECT COUNT(*) FROM ' . $tt . ' WHERE forum_id = ?', [$forumId], 0)
            : 0;
        $replyCount = $forumId > 0
            ? (int)Database::value(
                'SELECT COUNT(*) FROM ' . $pt . ' p INNER JOIN ' . $tt . ' t ON t.id = p.thread_id WHERE t.forum_id = ?',
                [$forumId],
                0
            )
            : 0;
        $requestCount = (int)Database::value('SELECT COUNT(*) FROM ' . $rt . ' WHERE circle_id = ?', [$cid], 0);

        $items = [
            'overview' => ['概览', admin_url('circles/detail/' . $cid), 0],
            'members' => ['成员管理', admin_url('circles/members/' . $cid), (int)$circle['member_count']],
            'threads' => ['帖子管理', admin_url('circles/threads/' . $cid), $threadCount],
            'replies' => ['回复管理', admin_url('circles/replies/' . $cid), $replyCount],
            'requests' => ['申请管理', admin_url('circles/requests/' . $cid), $requestCount],
        ];
        $html = '<div class="adm-tabs adm-tabs--circle">';
        foreach ($items as $key => [$label, $url, $count]) {
            $html .= '<a class="adm-tab' . ($active === $key ? ' on' : '') . '" href="' . h($url) . '">'
                . h($label)
                . ($key !== 'overview' ? ' <span class="adm-tab__count">' . (int)$count . '</span>' : '')
                . '</a>';
        }
        $html .= '<a class="adm-tab adm-tab--push" href="' . h(admin_url('circles?edit=' . $cid)) . '">✎ 编辑圈子</a>';
        $html .= '</div>';
        return $html;
    }

    /**
     * 成员管理
     */
    public function members(int $id): string
    {
        $circle = $this->loadCircle($id);
        if ($circle === null) {
            return $this->missing();
        }
        $cid = (int)$circle['id'];
        $ownerId = (int)($circle['owner_id'] ?? 0);
        $filters = [
            'kw' => trim((string)Request::get('kw', '')),
            'role' => (string)Request::get('role', ''),
            'sort' => (string)Request::get('sort', ''),
        ];

        $mt = Database::table('circle_members');
        $ut = Database::table('users');
        $where = 'm.circle_id = ?';
        $params = [$cid];
        if ($filters['kw'] !== '') {
            $kw = '%' . addcslashes($filters['kw'], '%_\\') . '%';
            $where .= ' AND (u.username LIKE ? OR u.nickname LIKE ? OR CAST(m.user_id AS CHAR) = ?)';
            array_push($params, $kw, $kw, $filters['kw']);
        }
        if ($filters['role'] === 'owner') {
            $where .= ' AND (m.user_id = ? OR m.role = 1)';
            $params[] = $ownerId;
        } elseif ($filters['role'] === 'admin') {
            $where .= ' AND m.user_id <> ? AND m.role >= 2';
            $params[] = $ownerId;
        } elseif ($filters['role'] === 'member') {
            $where .= ' AND m.user_id <> ? AND m.role < 2';
            $params[] = $ownerId;
        }
        $orders = [
            '' => 'm.role DESC, m.id ASC',
            'new' => 'm.joined_at DESC, m.id DESC',
            'old' => 'm.joined_at ASC, m.id ASC',
            'name' => 'u.username ASC',
        ];
        $order = $orders[$filters['sort']] ?? $orders[''];

        $from = ' FROM ' . $mt . ' m LEFT JOIN ' . $ut . ' u ON u.id = m.user_id WHERE ' . $where;
        $p = $this->queryPage(
            'SELECT m.*, u.username, u.nickname, u.avatar' . $from . ' ORDER BY ' . $order,
            'SELECT COUNT(*) ' . $from,
            $params,
            20,
            $this->baseUrl('circles/members/' . $cid, $filters)
        );

        // 统计
        $stat = Database::fetch(
            'SELECT COUNT(*) AS total,'
            . ' SUM(CASE WHEN m.user_id = ? OR m.role = 1 THEN 1 ELSE 0 END) AS owners,'
            . ' SUM(CASE WHEN m.user_id <> ? AND m.role >= 2 THEN 1 ELSE 0 END) AS admins,'
            . ' SUM(CASE WHEN m.user_id <> ? AND m.role < 2 THEN 1 ELSE 0 END) AS regulars,'
            . ' SUM(CASE WHEN m.joined_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS recent'
            . ' FROM ' . $mt . ' m WHERE m.circle_id = ?',
            [$ownerId, $ownerId, $ownerId, $cid]
        ) ?: [];
        $total = (int)($stat['total'] ?? 0);
        $owners = (int)($stat['owners'] ?? 0);
        $admins = (int)($stat['admins'] ?? 0);
        $regulars = (int)($stat['regulars'] ?? 0);
        $recent = (int)($stat['recent'] ?? 0);
        $pending = Circle::pendingRequestCount($cid);

        $html = self::tabs($circle, 'members');
        $html .= AdminUI::statCards([
            ['label' => '成员总数', 'value' => $total],
            ['label' => '圈主', 'value' => $owners, 'color' => $owners > 0 ? '#c0392b' : ''],
            ['label' => '圈子管理员', 'value' => $admins, 'color' => $admins > 0 ? '#2563eb' : ''],
            ['label' => '普通成员', 'value' => $regulars],
            ['label' => '近 7 日新增', 'value' => $recent, 'color' => $recent > 0 ? '#2f9e44' : ''],
            ['label' => '待处理申请', 'value' => $pending, 'color' => $pending > 0 ? '#b46b1a' : ''],
        ]);

        // 添加成员
        $html .= '<div class="adm-panel"><div class="adm-panel-head">添加成员<span class="spacer"></span>'
            . '<span class="adm-form-tip" style="margin:0;font-weight:400">可直接把站内已有用户加入圈子，无需经过入圈申请</span></div>'
            . '<div class="adm-panel-body"><form method="post" action="' . h(admin_url('circles/member-add/' . $cid)) . '"'
            . ' style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">'
            . csrf_field()
            . '<input class="adm-input" type="text" name="account" required placeholder="用户名 / 昵称 / 用户ID" style="width:240px" autocomplete="off">'
            . '<select class="adm-input" name="role" style="width:150px">'
            . '<option value="0">普通成员</option><option value="2">圈子管理员</option></select>'
            . '<button class="adm-btn primary" type="submit">添加进圈子</button>'
            . '<a class="adm-btn" href="' . h(admin_url('circles/requests/' . $cid)) . '">查看入圈申请</a>'
            . '</form></div></div>';

        $html .= AdminUI::filter([
            'action' => admin_url('circles/members/' . $cid),
            'fields' => [
                ['name' => 'kw', 'label' => '搜索用户名 / 昵称 / UID', 'value' => $filters['kw']],
                ['name' => 'role', 'label' => '全部角色', 'type' => 'select', 'options' => [
                    'owner' => '圈主', 'admin' => '圈子管理员', 'member' => '普通成员',
                ], 'value' => $filters['role']],
                ['name' => 'sort', 'label' => '默认排序（角色优先）', 'type' => 'select', 'options' => [
                    'new' => '最新加入', 'old' => '最早加入', 'name' => '按用户名',
                ], 'value' => $filters['sort']],
            ],
        ]);

        $html .= AdminUI::table([
            'primary' => 'user_id',
            'rows' => $p['items'],
            'bulk_action' => admin_url('circles/members-bulk/' . $cid),
            'bulk' => [
                ['label' => '设为管理员', 'value' => 'admin', 'class' => 'success'],
                ['label' => '取消管理员', 'value' => 'cancel'],
                ['label' => '移出圈子', 'value' => 'remove', 'class' => 'danger', 'confirm' => '确定把选中的成员移出该圈子？（圈主会被自动跳过，其发布的内容不受影响）'],
            ],
            'actions_width' => '230px',
            'columns' => [
                ['key' => 'user_id', 'label' => '成员', 'render' => function ($r) {
                    $uid = (int)$r['user_id'];
                    $name = trim((string)($r['username'] ?? ''));
                    if ($name === '') {
                        $name = '用户#' . $uid;
                    }
                    $nick = trim((string)($r['nickname'] ?? ''));
                    $avatar = $uid > 0
                        ? '<img class="thumb" src="' . h(avatar_url($r)) . '" alt="">'
                        : '<span class="adm-circle-logo">' . h(mb_substr($name, 0, 1)) . '</span>';
                    return '<div class="adm-circle-cell">' . $avatar . '<div class="adm-circle-meta">'
                        . ($uid > 0
                            ? '<a class="adm-circle-name" href="' . h(admin_url('users/edit/' . $uid)) . '">' . h($name) . '</a>'
                            : '<span class="adm-circle-name">' . h($name) . '</span>')
                        . ($nick !== '' && $nick !== $name ? ' <span class="muted">' . h($nick) . '</span>' : '')
                        . '<div class="adm-circle-sub">UID ' . $uid . '</div>'
                        . '</div></div>';
                }],
                ['key' => 'role', 'label' => '圈子角色', 'width' => '110px', 'render' => function ($r) use ($ownerId) {
                    $uid = (int)$r['user_id'];
                    $role = (int)($r['role'] ?? 0);
                    if ($uid === $ownerId || $role === 1) {
                        return '<span class="adm-tag red">圈主</span>';
                    }
                    return $role >= 2
                        ? '<span class="adm-tag blue">管理员</span>'
                        : '<span class="adm-tag gray">普通成员</span>';
                }],
                ['key' => 'joined_at', 'label' => '加入时间', 'width' => '150px', 'render' => fn($r) => format_date((string)$r['joined_at'])],
            ],
            'actions' => [
                [
                    'label' => fn($r) => (int)($r['role'] ?? 0) >= 2 ? '取消管理员' : '设为管理员',
                    'url' => fn($r) => admin_url('circles/member-role/' . $cid . '/' . (int)$r['user_id'] . '/' . ((int)($r['role'] ?? 0) >= 2 ? 0 : 2)),
                    'type' => 'post',
                    'class' => 'success',
                    'show' => fn($r) => (int)$r['user_id'] !== $ownerId && (int)($r['role'] ?? 0) !== 1,
                ],
                [
                    'label' => '转让圈主',
                    'url' => fn($r) => admin_url('circles/transfer/' . $cid . '/' . (int)$r['user_id']),
                    'type' => 'post',
                    'show' => fn($r) => (int)$r['user_id'] !== $ownerId && (int)($r['role'] ?? 0) !== 1,
                    'confirm' => fn($r) => '确定把圈主转让给 ' . (string)($r['username'] ?? ('用户#' . (int)$r['user_id'])) . '？原圈主将变为圈子管理员。',
                ],
                [
                    'label' => '移出圈子',
                    'url' => fn($r) => admin_url('circles/member/' . $cid . '/' . (int)$r['user_id']),
                    'type' => 'post',
                    'class' => 'danger',
                    'show' => fn($r) => (int)$r['user_id'] !== $ownerId && (int)($r['role'] ?? 0) !== 1,
                    'confirm' => fn($r) => '确定将 ' . (string)($r['username'] ?? ('用户#' . (int)$r['user_id'])) . ' 移出该圈子？其圈子身份会被移除，已发布内容保留。',
                ],
            ],
        ]);
        $html .= '<div class="adm-pager">' . $p['pager'] . '</div>';

        return $this->pageView('成员管理：' . (string)$circle['name'] . '（共 ' . $total . ' 人）', 'circles', $html, $this->headActions($cid));
    }

    /** 添加成员 */
    public function memberAdd(int $id): void
    {
        $circle = $this->loadCircle($id);
        if ($circle === null) {
            $this->back('圈子不存在', 'error');
        }
        $cid = (int)$circle['id'];
        $account = trim((string)Request::post('account', ''));
        if ($account === '') {
            $this->back('请输入要添加的用户名、昵称或用户ID', 'error');
        }
        $user = null;
        if (ctype_digit($account)) {
            $user = User::find((int)$account);
        }
        if (!$user) {
            $user = User::findByUsername($account);
        }
        if (!$user) {
            $user = Database::fetch(
                'SELECT * FROM ' . Database::table('users') . ' WHERE nickname = ? LIMIT 1',
                [$account]
            );
        }
        if (!$user) {
            $this->back('未找到该用户：' . $account, 'error');
        }
        $uid = (int)$user['id'];
        if (Circle::isMember($cid, $uid)) {
            $this->back('该用户已经是圈子成员', 'error');
        }
        $role = (int)Request::post('role', 0) === 2 ? 2 : 0;
        Database::insert('circle_members', [
            'circle_id' => $cid,
            'user_id' => $uid,
            'role' => $role,
            'joined_at' => date('Y-m-d H:i:s'),
        ]);
        Circle::syncCount($cid);
        try {
            Notification::send(
                $uid,
                'circle',
                '你已被加入圈子',
                '管理员已将你加入圈子「' . (string)$circle['name'] . '」' . ($role >= 2 ? '，并设为圈子管理员。' : '。'),
                'circle/' . $cid,
                (int)(Auth::id() ?? 0)
            );
        } catch (\Throwable $e) {
        }
        $this->log('添加圈子成员', (string)$circle['name'] . '：用户ID ' . $uid . '（' . (string)$user['username'] . '）');
        $this->back('已添加成员 ' . (string)$user['username'] . ($role >= 2 ? '（圈子管理员）' : ''));
    }

    /** 成员批量操作：设为管理员 / 取消管理员 / 移出圈子 */
    public function membersBulk(int $id): void
    {
        $circle = $this->loadCircle($id);
        if ($circle === null) {
            $this->back('圈子不存在', 'error');
        }
        $cid = (int)$circle['id'];
        $ownerId = (int)($circle['owner_id'] ?? 0);
        $ids = array_values(array_filter(array_map('intval', $this->ids()), static fn($v) => $v > 0));
        if (!$ids) {
            $this->back('请先选择成员', 'error');
        }
        $act = (string)Request::post('act', '');
        if (!in_array($act, ['admin', 'cancel', 'remove'], true)) {
            $this->back('未知操作', 'error');
        }
        $skipped = 0;
        $done = 0;
        // removeMember / setMemberRole 内部都会通知当事人，这里无需重复发送
        foreach ($ids as $uid) {
            if ($uid === $ownerId) {
                $skipped++;
                continue;
            }
            if ($act === 'remove') {
                if (Circle::removeMember($cid, $uid)) {
                    $done++;
                } else {
                    $skipped++;
                }
                continue;
            }
            $targetRole = $act === 'admin' ? 2 : 0;
            if (Circle::setMemberRole($cid, $uid, $targetRole)) {
                $done++;
            } else {
                $skipped++;
            }
        }
        Circle::syncCount($cid);
        $label = ['admin' => '设为圈子管理员', 'cancel' => '取消圈子管理员', 'remove' => '移出圈子'][$act];
        $this->log('圈子成员批量操作：' . $label, (string)$circle['name'] . '：ID ' . implode(',', $ids));
        $this->back('已' . $label . ' ' . $done . ' 人' . ($skipped > 0 ? '，跳过 ' . $skipped . ' 人（圈主或非成员）' : ''));
    }

    /**
     * 帖子（主题）管理
     */
    public function threads(int $id): string
    {
        $circle = $this->loadCircle($id);
        if ($circle === null) {
            return $this->missing();
        }
        $cid = (int)$circle['id'];
        $forumId = (int)($circle['forum_id'] ?? 0);
        if ($forumId <= 0) {
            $html = self::tabs($circle, 'threads')
                . '<div class="adm-panel"><div class="adm-panel-body"><div class="adm-alert error">该圈子尚未关联专属板块，无法管理帖子。请先编辑圈子资料，保存时会自动补建专属隐藏板块。</div>'
                . '<a class="adm-btn primary" href="' . h(admin_url('circles?edit=' . $cid)) . '">编辑圈子</a></div></div>';
            return $this->pageView('帖子管理：' . (string)$circle['name'], 'circles', $html, $this->headActions($cid));
        }

        $filters = [
            'kw' => trim((string)Request::get('kw', '')),
            'status' => (string)Request::get('status', ''),
            'flag' => (string)Request::get('flag', ''),
            'author' => trim((string)Request::get('author', '')),
            'sort' => (string)Request::get('sort', ''),
        ];
        $tt = Database::table('threads');
        $where = 'forum_id = ?';
        $params = [$forumId];
        if ($filters['kw'] !== '') {
            $where .= ' AND title LIKE ?';
            $params[] = '%' . addcslashes($filters['kw'], '%_\\') . '%';
        }
        if (in_array($filters['status'], ['0', '1', '2'], true)) {
            $where .= ' AND status = ?';
            $params[] = (int)$filters['status'];
        }
        if ($filters['flag'] === 'essence') {
            $where .= ' AND is_essence = 1';
        } elseif ($filters['flag'] === 'top') {
            $where .= ' AND is_top = 1';
        } elseif ($filters['flag'] === 'closed') {
            $where .= ' AND is_closed = 1';
        }
        if ($filters['author'] !== '') {
            $where .= ' AND username LIKE ?';
            $params[] = '%' . addcslashes($filters['author'], '%_\\') . '%';
        }
        $orders = [
            '' => 'is_top DESC, id DESC',
            'new' => 'id DESC',
            'replies' => 'replies DESC, id DESC',
            'views' => 'views DESC, id DESC',
            'last' => 'last_reply_at DESC, id DESC',
        ];
        $order = $orders[$filters['sort']] ?? $orders[''];

        $p = $this->queryPage(
            'SELECT * FROM ' . $tt . ' WHERE ' . $where . ' ORDER BY ' . $order,
            'SELECT COUNT(*) FROM ' . $tt . ' WHERE ' . $where,
            $params,
            20,
            $this->baseUrl('circles/threads/' . $cid, $filters)
        );

        $stat = Database::fetch(
            'SELECT COUNT(*) AS total,'
            . ' SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) AS normal,'
            . ' SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END) AS pending,'
            . ' SUM(CASE WHEN status = 2 THEN 1 ELSE 0 END) AS trash,'
            . ' SUM(CASE WHEN status = 1 AND is_essence = 1 THEN 1 ELSE 0 END) AS essence,'
            . ' SUM(CASE WHEN status = 1 AND is_top = 1 THEN 1 ELSE 0 END) AS top'
            . ' FROM ' . $tt . ' WHERE forum_id = ?',
            [$forumId]
        ) ?: [];

        $html = self::tabs($circle, 'threads');
        $html .= AdminUI::statCards([
            ['label' => '主题总数', 'value' => (int)($stat['total'] ?? 0)],
            ['label' => '正常显示', 'value' => (int)($stat['normal'] ?? 0), 'color' => '#2f9e44'],
            ['label' => '待审核', 'value' => (int)($stat['pending'] ?? 0), 'color' => (int)($stat['pending'] ?? 0) > 0 ? '#b46b1a' : ''],
            ['label' => '精华', 'value' => (int)($stat['essence'] ?? 0), 'color' => (int)($stat['essence'] ?? 0) > 0 ? '#ea580c' : ''],
            ['label' => '置顶', 'value' => (int)($stat['top'] ?? 0), 'color' => (int)($stat['top'] ?? 0) > 0 ? '#c0392b' : ''],
            ['label' => '回收站', 'value' => (int)($stat['trash'] ?? 0)],
        ]);

        $html .= AdminUI::filter([
            'action' => admin_url('circles/threads/' . $cid),
            'fields' => [
                ['name' => 'kw', 'label' => '标题关键词', 'value' => $filters['kw']],
                ['name' => 'status', 'label' => '全部状态', 'type' => 'select', 'options' => [
                    1 => '正常显示', 0 => '待审核', 2 => '回收站',
                ], 'value' => $filters['status']],
                ['name' => 'flag', 'label' => '全部标记', 'type' => 'select', 'options' => [
                    'essence' => '精华', 'top' => '置顶', 'closed' => '已关闭',
                ], 'value' => $filters['flag']],
                ['name' => 'author', 'label' => '作者用户名', 'value' => $filters['author']],
                ['name' => 'sort', 'label' => '默认排序（置顶优先）', 'type' => 'select', 'options' => [
                    'new' => '最新发布', 'replies' => '回复最多', 'views' => '浏览最多', 'last' => '最后回复',
                ], 'value' => $filters['sort']],
            ],
        ]);

        $html .= AdminUI::table([
            'primary' => 'id',
            'rows' => $p['items'],
            'bulk_action' => admin_url('circles/threads-bulk/' . $cid),
            'bulk' => [
                ['label' => '通过审核', 'value' => 'approve', 'class' => 'success'],
                ['label' => '置顶', 'value' => 'top'],
                ['label' => '取消置顶', 'value' => 'untop'],
                ['label' => '加精华', 'value' => 'essence', 'class' => 'primary'],
                ['label' => '取消精华', 'value' => 'unessence'],
                ['label' => '移入回收站', 'value' => 'trash', 'class' => 'warn'],
                ['label' => '恢复', 'value' => 'restore'],
                ['label' => '彻底删除', 'value' => 'delete', 'class' => 'danger', 'confirm' => '确定永久删除选中的主题及其全部回复？仅对回收站内的主题生效，不可恢复！'],
            ],
            'actions_width' => '300px',
            'columns' => [
                ['key' => 'id', 'label' => 'ID', 'width' => '60px'],
                ['key' => 'title', 'label' => '标题', 'render' => function ($r) {
                    $badges = '';
                    if ((int)$r['status'] === 0) {
                        $badges .= ' <span class="adm-tag orange">待审核</span>';
                    } elseif ((int)$r['status'] === 2) {
                        $badges .= ' <span class="adm-tag gray">回收站</span>';
                    }
                    if ((int)($r['is_top'] ?? 0) === 1) {
                        $badges .= ' <span class="adm-tag red">置顶</span>';
                    }
                    if ((int)($r['is_essence'] ?? 0) === 1) {
                        $badges .= ' <span class="adm-tag orange">精华</span>';
                    }
                    if ((int)($r['is_closed'] ?? 0) === 1) {
                        $badges .= ' <span class="adm-tag gray">关闭</span>';
                    }
                    return '<a href="' . h(url('thread/' . (int)$r['id'])) . '" target="_blank" rel="noopener">'
                        . h(str_cut((string)$r['title'], 50)) . '</a>' . $badges;
                }],
                ['key' => 'username', 'label' => '作者', 'width' => '110px', 'render' => function ($r) {
                    $uid = (int)($r['user_id'] ?? 0);
                    $name = (string)($r['username'] ?? '');
                    if ($name === '') {
                        $name = '用户#' . $uid;
                    }
                    return $uid > 0
                        ? '<a href="' . h(admin_url('users/edit/' . $uid)) . '">' . h($name) . '</a>'
                        : h($name);
                }],
                ['key' => 'replies', 'label' => '回复', 'width' => '60px'],
                ['key' => 'views', 'label' => '浏览', 'width' => '60px'],
                ['key' => 'created_at', 'label' => '发布时间', 'width' => '150px', 'render' => fn($r) => format_date((string)$r['created_at'])],
            ],
            'actions' => [
                ['label' => '查看', 'url' => fn($r) => url('thread/' . (int)$r['id']), 'target' => '_blank'],
                ['label' => '编辑', 'url' => fn($r) => admin_url('threads/edit/' . (int)$r['id'])],
                [
                    'label' => '通过',
                    'url' => fn($r) => admin_url('circles/thread/' . (int)$r['id'] . '/approve'),
                    'type' => 'post',
                    'class' => 'success',
                    'show' => fn($r) => (int)$r['status'] === 0,
                ],
                [
                    'label' => fn($r) => (int)($r['is_top'] ?? 0) === 1 ? '取消置顶' : '置顶',
                    'url' => fn($r) => admin_url('circles/thread/' . (int)$r['id'] . '/' . ((int)($r['is_top'] ?? 0) === 1 ? 'untop' : 'top')),
                    'type' => 'post',
                    'show' => fn($r) => (int)$r['status'] !== 2,
                ],
                [
                    'label' => fn($r) => (int)($r['is_essence'] ?? 0) === 1 ? '取消精华' : '加精华',
                    'url' => fn($r) => admin_url('circles/thread/' . (int)$r['id'] . '/' . ((int)($r['is_essence'] ?? 0) === 1 ? 'unessence' : 'essence')),
                    'type' => 'post',
                    'class' => 'success',
                    'show' => fn($r) => (int)$r['status'] !== 2,
                ],
                [
                    'label' => fn($r) => (int)($r['is_closed'] ?? 0) === 1 ? '打开' : '关闭',
                    'url' => fn($r) => admin_url('circles/thread/' . (int)$r['id'] . '/' . ((int)($r['is_closed'] ?? 0) === 1 ? 'open' : 'close')),
                    'type' => 'post',
                    'show' => fn($r) => (int)$r['status'] === 1,
                ],
                [
                    'label' => fn($r) => (int)$r['status'] === 2 ? '恢复' : '回收站',
                    'url' => fn($r) => admin_url('circles/thread/' . (int)$r['id'] . '/' . ((int)$r['status'] === 2 ? 'restore' : 'trash')),
                    'type' => 'post',
                    'class' => fn($r) => (int)$r['status'] === 2 ? 'success' : 'warn',
                ],
                [
                    'label' => '彻底删除',
                    'url' => fn($r) => admin_url('circles/thread/' . (int)$r['id'] . '/delete'),
                    'type' => 'post',
                    'class' => 'danger',
                    'show' => fn($r) => (int)$r['status'] === 2,
                    'confirm' => fn($r) => '确定永久删除主题「' . str_cut((string)$r['title'], 30) . '」及其全部回复？不可恢复！',
                ],
            ],
        ]);
        $html .= '<div class="adm-pager">' . $p['pager'] . '</div>';

        return $this->pageView('帖子管理：' . (string)$circle['name'] . '（共 ' . (int)$p['total'] . ' 条）', 'circles', $html, $this->headActions($cid));
    }

    /** 帖子批量操作（仅作用于当前圈子所属板块的主题） */
    public function threadsBulk(int $id): void
    {
        $circle = $this->loadCircle($id);
        if ($circle === null) {
            $this->back('圈子不存在', 'error');
        }
        $forumId = (int)($circle['forum_id'] ?? 0);
        if ($forumId <= 0) {
            $this->back('该圈子尚未关联专属板块', 'error');
        }
        $ids = array_values(array_filter(array_map('intval', $this->ids()), static fn($v) => $v > 0));
        if (!$ids) {
            $this->back('请先选择主题', 'error');
        }
        $act = (string)Request::post('act', '');
        $allowedActs = ['approve', 'top', 'untop', 'essence', 'unessence', 'trash', 'restore', 'delete'];
        if (!in_array($act, $allowedActs, true)) {
            $this->back('未知操作', 'error');
        }
        $in = implode(',', $ids);
        $rows = Database::fetchAll(
            'SELECT id FROM ' . Database::table('threads') . ' WHERE id IN (' . $in . ') AND forum_id = ?',
            [$forumId]
        );
        if (!$rows) {
            $this->back('选中的主题不属于该圈子', 'error');
        }
        $authorRows = Database::fetchAll(
            'SELECT id, user_id, title, status FROM ' . Database::table('threads') . ' WHERE id IN (' . $in . ') AND forum_id = ?',
            [$forumId]
        );
        // 批量彻底删除需要有当前状态可判断，先建立 id => 行 的映射
        $authorRowsMap = [];
        foreach ($authorRows as $ar) {
            $authorRowsMap[(int)$ar['id']] = $ar;
        }
        foreach ($rows as $row) {
            $tid = (int)$row['id'];
            switch ($act) {
                case 'approve':
                    Thread::update($tid, ['status' => 1]);
                    break;
                case 'top':
                    Thread::setTop($tid, 1, 1);
                    break;
                case 'untop':
                    Thread::setTop($tid, 0, 0);
                    break;
                case 'essence':
                    Thread::update($tid, ['is_essence' => 1]);
                    break;
                case 'unessence':
                    Thread::update($tid, ['is_essence' => 0]);
                    break;
                case 'trash':
                    Thread::softDelete($tid, (int)(Auth::id() ?? 0));
                    break;
                case 'restore':
                    Thread::restore($tid);
                    break;
                case 'delete':
                    // 彻底删除只允许对回收站里的主题操作（先回收站，再彻底删除）
                    if ((int)($authorRowsMap[$tid]['status'] ?? 0) !== 2) {
                        continue 2;
                    }
                    Thread::delete($tid);
                    break;
            }
        }
        Forum::syncStats($forumId);
        // 审核 / 下架 / 删除结果通知作者
        $adminId = (int)(Auth::id() ?? 0);
        foreach ($authorRows as $t) {
            $authorId = (int)$t['user_id'];
            if ($authorId <= 0 || $authorId === $adminId) {
                continue;
            }
            $tTitle = mb_substr((string)$t['title'], 0, 50);
            $tLink = url('thread/' . (int)$t['id']);
            if ($act === 'approve' && (int)$t['status'] !== 1) {
                Notification::safe($authorId, 'audit', '你的帖子已通过审核', '「' . $tTitle . '」已正常显示', $tLink, $adminId);
            } elseif ($act === 'trash' && (int)$t['status'] !== 2) {
                Notification::safe($authorId, 'audit', '你的帖子已被移入回收站', '「' . $tTitle . '」被管理员移入回收站，可在回收站自助恢复', url('trash'), $adminId);
            } elseif ($act === 'delete') {
                Notification::safe($authorId, 'audit', '你的帖子已被删除', '「' . $tTitle . '」被管理员删除，你的积分与等级不受影响', url('forums'), $adminId);
            } elseif ($act === 'essence') {
                Notification::safe($authorId, 'audit', '你的帖子被设为精华', '「' . $tTitle . '」被设为精华', $tLink, $adminId);
            }
        }
        $label = [
            'approve' => '通过审核', 'top' => '置顶', 'untop' => '取消置顶',
            'essence' => '加精华', 'unessence' => '取消精华',
            'trash' => '移入回收站', 'restore' => '恢复', 'delete' => '彻底删除',
        ][$act];
        $this->log('圈子帖子批量操作：' . $label, (string)$circle['name'] . '：主题ID ' . $in);
        $this->back('已对 ' . count($rows) . ' 个主题执行「' . $label . '」');
    }

    /**
     * 回复管理（圈内主题下的回复）
     */
    public function replies(int $id): string
    {
        $circle = $this->loadCircle($id);
        if ($circle === null) {
            return $this->missing();
        }
        $cid = (int)$circle['id'];
        $forumId = (int)($circle['forum_id'] ?? 0);
        if ($forumId <= 0) {
            $html = self::tabs($circle, 'replies')
                . '<div class="adm-panel"><div class="adm-panel-body"><div class="adm-alert error">该圈子尚未关联专属板块，暂无回复可管理。</div></div></div>';
            return $this->pageView('回复管理：' . (string)$circle['name'], 'circles', $html, $this->headActions($cid));
        }

        $filters = [
            'kw' => trim((string)Request::get('kw', '')),
            'author' => trim((string)Request::get('author', '')),
            'status' => (string)Request::get('status', ''),
        ];
        $pt = Database::table('posts');
        $tt = Database::table('threads');
        $where = 't.forum_id = ?';
        $params = [$forumId];
        if ($filters['kw'] !== '') {
            $where .= ' AND p.content_text LIKE ?';
            $params[] = '%' . addcslashes($filters['kw'], '%_\\') . '%';
        }
        if ($filters['author'] !== '') {
            $where .= ' AND p.username LIKE ?';
            $params[] = '%' . addcslashes($filters['author'], '%_\\') . '%';
        }
        if (in_array($filters['status'], ['0', '1'], true)) {
            $where .= ' AND p.status = ?';
            $params[] = (int)$filters['status'];
        }
        $from = ' FROM ' . $pt . ' p INNER JOIN ' . $tt . ' t ON t.id = p.thread_id WHERE ' . $where;
        $p = $this->queryPage(
            'SELECT p.id, p.thread_id, p.user_id, p.username, p.content_text, p.floor, p.status, p.created_at, t.title AS thread_title'
            . $from . ' ORDER BY p.id DESC',
            'SELECT COUNT(*)' . $from,
            $params,
            20,
            $this->baseUrl('circles/replies/' . $cid, $filters)
        );

        $stat = Database::fetch(
            'SELECT COUNT(*) AS total,'
            . ' SUM(CASE WHEN p.status = 1 THEN 1 ELSE 0 END) AS normal,'
            . ' SUM(CASE WHEN p.status = 0 THEN 1 ELSE 0 END) AS hidden,'
            . ' COUNT(DISTINCT p.thread_id) AS threads'
            . $from,
            $params
        ) ?: [];

        $html = self::tabs($circle, 'replies');
        $html .= AdminUI::statCards([
            ['label' => '回复总数', 'value' => (int)($stat['total'] ?? 0)],
            ['label' => '正常显示', 'value' => (int)($stat['normal'] ?? 0), 'color' => '#2f9e44'],
            ['label' => '已隐藏', 'value' => (int)($stat['hidden'] ?? 0), 'color' => (int)($stat['hidden'] ?? 0) > 0 ? '#b46b1a' : ''],
            ['label' => '涉及主题', 'value' => (int)($stat['threads'] ?? 0)],
        ]);
        $html .= AdminUI::filter([
            'action' => admin_url('circles/replies/' . $cid),
            'fields' => [
                ['name' => 'kw', 'label' => '回复内容关键词', 'value' => $filters['kw']],
                ['name' => 'author', 'label' => '回复者用户名', 'value' => $filters['author']],
                ['name' => 'status', 'label' => '全部状态', 'type' => 'select', 'options' => [
                    1 => '正常显示', 0 => '已隐藏',
                ], 'value' => $filters['status']],
            ],
        ]);
        $html .= AdminUI::table([
            'primary' => 'id',
            'rows' => $p['items'],
            'bulk_action' => admin_url('circles/replies-bulk/' . $cid),
            'bulk' => [
                ['label' => '隐藏', 'value' => 'hide', 'class' => 'warn'],
                ['label' => '恢复显示', 'value' => 'show'],
                ['label' => '移入回收站', 'value' => 'delete', 'class' => 'danger', 'confirm' => '确定把选中的回复移入回收站？可在回收站恢复。'],
            ],
            'actions_width' => '150px',
            'columns' => [
                ['key' => 'id', 'label' => 'ID', 'width' => '60px'],
                ['key' => 'content_text', 'label' => '回复内容', 'render' => fn($r) => h(str_cut((string)$r['content_text'], 70))],
                ['key' => 'username', 'label' => '作者', 'width' => '110px', 'render' => function ($r) {
                    $uid = (int)($r['user_id'] ?? 0);
                    $name = (string)($r['username'] ?? '');
                    if ($name === '') {
                        $name = '用户#' . $uid;
                    }
                    return $uid > 0
                        ? '<a href="' . h(admin_url('users/edit/' . $uid)) . '">' . h($name) . '</a>'
                        : h($name);
                }],
                ['key' => 'thread_title', 'label' => '所属主题', 'width' => '220px', 'render' => fn($r) =>
                    '<a href="' . h(url('thread/' . (int)$r['thread_id'])) . '" target="_blank" rel="noopener">'
                    . h(str_cut((string)$r['thread_title'], 26)) . '</a>'],
                ['key' => 'floor', 'label' => '楼层', 'width' => '60px'],
                ['key' => 'status', 'label' => '状态', 'width' => '80px', 'render' => fn($r) => (int)$r['status'] === 1
                    ? '<span class="adm-tag green">正常</span>'
                    : '<span class="adm-tag gray">已隐藏</span>'],
                ['key' => 'created_at', 'label' => '回复时间', 'width' => '150px', 'render' => fn($r) => format_date((string)$r['created_at'])],
            ],
            'actions' => [
                [
                    'label' => fn($r) => (int)$r['status'] === 1 ? '隐藏' : '恢复',
                    'url' => fn($r) => admin_url('circles/reply/' . (int)$r['id'] . '/' . ((int)$r['status'] === 1 ? 'hide' : 'show')),
                    'type' => 'post',
                    'class' => 'warn',
                ],
                [
                    'label' => '删除',
                    'url' => fn($r) => admin_url('circles/reply/' . (int)$r['id'] . '/delete'),
                    'type' => 'post',
                    'class' => 'danger',
                    'confirm' => '确定把该回复移入回收站？可在回收站恢复。',
                    'confirm' => fn($r) => '确定永久删除该回复？不可恢复！',
                ],
            ],
        ]);
        $html .= '<div class="adm-pager">' . $p['pager'] . '</div>';

        return $this->pageView('回复管理：' . (string)$circle['name'] . '（共 ' . $p['total'] . ' 条）', 'circles', $html, $this->headActions($cid));
    }

    /** 回复被隐藏 / 恢复 / 删除时通知作者 */
    private function notifyPostAuthor(array $post, string $act): void
    {
        $authorId = (int)($post['user_id'] ?? 0);
        $adminId = (int)(Auth::id() ?? 0);
        if ($authorId <= 0 || $authorId === $adminId) {
            return;
        }
        $snippet = mb_substr(strip_tags((string)($post['content_text'] ?? '')), 0, 50);
        $link = url('thread/' . (int)$post['thread_id'] . '#post-' . (int)$post['id']);
        $map = [
            'hide' => ['你的回复已被隐藏', '被管理员隐藏', $link],
            'show' => ['你的回复已恢复显示', '已恢复显示', $link],
            'delete' => ['你的回复已被移入回收站', '被管理员移入回收站', url('thread/' . (int)$post['thread_id'])],
        ];
        if (!isset($map[$act])) {
            return;
        }
        [$title, $tail, $url] = $map[$act];
        Notification::safe($authorId, 'audit', $title, '「' . $snippet . '」' . $tail, $url, $adminId);
    }

    /** 单条回复操作：隐藏 / 恢复 / 删除 */
    public function replyAct(int $pid, string $act): void
    {
        $post = Post::find($pid);
        if (!$post) {
            $this->back('回复不存在', 'error');
        }
        $thread = Thread::find((int)$post['thread_id']);
        if (!$thread || !$this->isCircleForum((int)$thread['forum_id'])) {
            $this->back('该回复不属于任何圈子', 'error');
        }
        switch ($act) {
            case 'hide':
                Database::update('posts', ['status' => 0], 'id = ?', ['i' => $pid]);
                Thread::syncReplies((int)$post['thread_id']);
                $msg = '回复已隐藏';
                break;
            case 'show':
                Database::update('posts', ['status' => 1], 'id = ?', ['i' => $pid]);
                Thread::syncReplies((int)$post['thread_id']);
                $msg = '回复已恢复显示';
                break;
            case 'delete':
                // 圈子回复的「删除」同样先进回收站，只有后台回收站的彻底删除才物理删除
                Post::softDelete($pid, (int)(Auth::id() ?? 0));
                $msg = '回复已移入回收站';
                break;
            default:
                $this->back('未知操作', 'error');
        }
        $this->notifyPostAuthor($post, $act);
        Forum::syncStats((int)$thread['forum_id']);
        $this->log('圈子回复操作：' . $act, '回复ID ' . $pid);
        $this->back($msg);
    }

    /** 回复批量操作：隐藏 / 恢复 / 删除（仅限当前圈子） */
    public function repliesBulk(int $id): void
    {
        $circle = $this->loadCircle($id);
        if ($circle === null) {
            $this->back('圈子不存在', 'error');
        }
        $forumId = (int)($circle['forum_id'] ?? 0);
        if ($forumId <= 0) {
            $this->back('该圈子尚未关联专属板块', 'error');
        }
        $ids = array_values(array_filter(array_map('intval', $this->ids()), static fn($v) => $v > 0));
        if (!$ids) {
            $this->back('请先选择回复', 'error');
        }
        $act = (string)Request::post('act', '');
        if (!in_array($act, ['hide', 'show', 'delete'], true)) {
            $this->back('未知操作', 'error');
        }
        $in = implode(',', $ids);
        $rows = Database::fetchAll(
            'SELECT p.id, p.thread_id FROM ' . Database::table('posts') . ' p'
            . ' INNER JOIN ' . Database::table('threads') . ' t ON t.id = p.thread_id'
            . ' WHERE p.id IN (' . $in . ') AND t.forum_id = ?',
            [$forumId]
        );
        if (!$rows) {
            $this->back('选中的回复不属于该圈子', 'error');
        }
        $threadIds = [];
        $adminId = (int)(Auth::id() ?? 0);
        $postRows = Database::fetchAll(
            'SELECT p.id, p.thread_id, p.user_id, p.content_text, p.status FROM ' . Database::table('posts') . ' p'
            . ' WHERE p.id IN (' . $in . ')'
        );
        foreach ($rows as $row) {
            $pid = (int)$row['id'];
            $tid = (int)$row['thread_id'];
            $threadIds[$tid] = true;
            if ($act === 'delete') {
                Post::softDelete($pid, $adminId);
            } else {
                Database::update('posts', ['status' => $act === 'show' ? 1 : 0], 'id = ?', ['i' => $pid]);
            }
        }
        foreach ($postRows as $pr) {
            if ($act === 'hide' && (int)$pr['status'] === 0) {
                continue;
            }
            if ($act === 'show' && (int)$pr['status'] === 1) {
                continue;
            }
            $this->notifyPostAuthor($pr, $act);
        }
        foreach (array_keys($threadIds) as $tid) {
            Thread::syncReplies((int)$tid);
        }
        Forum::syncStats($forumId);
        $label = ['hide' => '隐藏', 'show' => '恢复显示', 'delete' => '移入回收站'][$act];
        $this->log('圈子回复批量操作：' . $label, (string)$circle['name'] . '：回复ID ' . $in);
        $this->back('已对 ' . count($rows) . ' 条回复执行「' . $label . '」');
    }

    /**
     * 入圈申请管理
     */
    public function requests(int $id): string
    {
        $circle = $this->loadCircle($id);
        if ($circle === null) {
            return $this->missing();
        }
        $cid = (int)$circle['id'];
        $filters = [
            'kw' => trim((string)Request::get('kw', '')),
            'status' => (string)Request::get('status', ''),
        ];
        $rt = Database::table('circle_requests');
        $ut = Database::table('users');
        $where = 'r.circle_id = ?';
        $params = [$cid];
        if ($filters['kw'] !== '') {
            $kw = '%' . addcslashes($filters['kw'], '%_\\') . '%';
            $where .= ' AND (u.username LIKE ? OR u.nickname LIKE ? OR r.note LIKE ?)';
            array_push($params, $kw, $kw, $kw);
        }
        if (in_array($filters['status'], ['0', '1', '2'], true)) {
            $where .= ' AND r.status = ?';
            $params[] = (int)$filters['status'];
        }
        $from = ' FROM ' . $rt . ' r LEFT JOIN ' . $ut . ' u ON u.id = r.user_id WHERE ' . $where;
        $p = $this->queryPage(
            'SELECT r.*, u.username, u.nickname, u.avatar' . $from . ' ORDER BY r.id DESC',
            'SELECT COUNT(*)' . $from,
            $params,
            20,
            $this->baseUrl('circles/requests/' . $cid, $filters)
        );

        $stat = Database::fetch(
            'SELECT COUNT(*) AS total,'
            . ' SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END) AS pending,'
            . ' SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) AS approved,'
            . ' SUM(CASE WHEN status = 2 THEN 1 ELSE 0 END) AS rejected'
            . ' FROM ' . $rt . ' WHERE circle_id = ?',
            [$cid]
        ) ?: [];

        $html = self::tabs($circle, 'requests');
        $html .= AdminUI::statCards([
            ['label' => '申请总数', 'value' => (int)($stat['total'] ?? 0)],
            ['label' => '待处理', 'value' => (int)($stat['pending'] ?? 0), 'color' => (int)($stat['pending'] ?? 0) > 0 ? '#c0392b' : ''],
            ['label' => '已通过', 'value' => (int)($stat['approved'] ?? 0), 'color' => (int)($stat['approved'] ?? 0) > 0 ? '#2f9e44' : ''],
            ['label' => '已拒绝', 'value' => (int)($stat['rejected'] ?? 0), 'color' => (int)($stat['rejected'] ?? 0) > 0 ? '#b46b1a' : ''],
        ]);
        $html .= AdminUI::filter([
            'action' => admin_url('circles/requests/' . $cid),
            'fields' => [
                ['name' => 'kw', 'label' => '申请人 / 申请留言关键词', 'value' => $filters['kw']],
                ['name' => 'status', 'label' => '全部状态', 'type' => 'select', 'options' => [
                    0 => '待处理', 1 => '已通过', 2 => '已拒绝',
                ], 'value' => $filters['status']],
            ],
        ]);
        $html .= AdminUI::table([
            'primary' => 'id',
            'rows' => $p['items'],
            'bulk_action' => admin_url('circles/requests-bulk/' . $cid),
            'bulk' => [
                ['label' => '通过申请', 'value' => 'approve', 'class' => 'success'],
                ['label' => '拒绝申请', 'value' => 'reject', 'class' => 'danger', 'confirm' => '确定拒绝选中的入圈申请？'],
            ],
            'actions_width' => '140px',
            'columns' => [
                ['key' => 'username', 'label' => '申请人', 'render' => function ($r) {
                    $uid = (int)($r['user_id'] ?? 0);
                    $name = trim((string)($r['username'] ?? ''));
                    if ($name === '') {
                        $name = '用户#' . $uid;
                    }
                    $nick = trim((string)($r['nickname'] ?? ''));
                    return '<div class="adm-circle-cell">'
                        . ($uid > 0
                            ? '<img class="thumb" src="' . h(avatar_url($r)) . '" alt="">'
                            : '<span class="adm-circle-logo">' . h(mb_substr($name, 0, 1)) . '</span>')
                        . '<div class="adm-circle-meta">'
                        . ($uid > 0
                            ? '<a class="adm-circle-name" href="' . h(admin_url('users/edit/' . $uid)) . '">' . h($name) . '</a>'
                            : '<span class="adm-circle-name">' . h($name) . '</span>')
                        . ($nick !== '' && $nick !== $name ? ' <span class="muted">' . h($nick) . '</span>' : '')
                        . '<div class="adm-circle-sub">UID ' . $uid . '</div></div></div>';
                }],
                ['key' => 'note', 'label' => '申请留言', 'render' => function ($r) {
                    $note = trim((string)($r['note'] ?? ''));
                    return $note !== '' ? nl2br(h($note)) : '<span class="muted">—</span>';
                }],
                ['key' => 'status', 'label' => '状态', 'width' => '90px', 'render' => fn($r) => match ((int)$r['status']) {
                    1 => '<span class="adm-tag green">已通过</span>',
                    2 => '<span class="adm-tag gray">已拒绝</span>',
                    default => '<span class="adm-tag orange">待处理</span>',
                }],
                ['key' => 'created_at', 'label' => '申请时间', 'width' => '150px', 'render' => fn($r) => format_date((string)$r['created_at'])],
                ['key' => 'handled_at', 'label' => '处理时间', 'width' => '150px', 'render' => fn($r) => !empty($r['handled_at'])
                    ? format_date((string)$r['handled_at'])
                    : '<span class="muted">—</span>'],
            ],
            'actions' => [
                [
                    'label' => '通过',
                    'url' => fn($r) => admin_url('circles/request/' . (int)$r['id'] . '/approve'),
                    'type' => 'post',
                    'class' => 'success',
                    'show' => fn($r) => (int)$r['status'] === 0,
                ],
                [
                    'label' => '拒绝',
                    'url' => fn($r) => admin_url('circles/request/' . (int)$r['id'] . '/reject'),
                    'type' => 'post',
                    'class' => 'danger',
                    'show' => fn($r) => (int)$r['status'] === 0,
                    'confirm' => '确定拒绝该入圈申请？',
                ],
            ],
        ]);
        $html .= '<div class="adm-pager">' . $p['pager'] . '</div>';

        return $this->pageView('入圈申请：' . (string)$circle['name'] . '（共 ' . $p['total'] . ' 条）', 'circles', $html, $this->headActions($cid));
    }

    /** 入圈申请批量通过 / 拒绝 */
    public function requestsBulk(int $id): void
    {
        $circle = $this->loadCircle($id);
        if ($circle === null) {
            $this->back('圈子不存在', 'error');
        }
        $cid = (int)$circle['id'];
        $ids = array_values(array_filter(array_map('intval', $this->ids()), static fn($v) => $v > 0));
        if (!$ids) {
            $this->back('请先选择申请', 'error');
        }
        $act = (string)Request::post('act', '');
        if (!in_array($act, ['approve', 'reject'], true)) {
            $this->back('未知操作', 'error');
        }
        $in = implode(',', $ids);
        $rows = Database::fetchAll(
            'SELECT * FROM ' . Database::table('circle_requests') . ' WHERE id IN (' . $in . ') AND circle_id = ? AND status = 0',
            [$cid]
        );
        if (!$rows) {
            $this->back('选中的申请不存在或已处理', 'error');
        }
        $operator = (int)(Auth::id() ?? 0);
        $done = 0;
        foreach ($rows as $req) {
            $rid = (int)$req['id'];
            if ($act === 'approve') {
                $uid = Circle::approveRequest($cid, $rid, $operator);
                if ($uid === null) {
                    continue;
                }
                $done++;
                try {
                    Notification::send(
                        (int)$uid,
                        'circle',
                        '你的入圈申请已通过',
                        '「' . (string)$circle['name'] . '」已同意你的加入申请',
                        'circle/' . $cid,
                        $operator
                    );
                } catch (\Throwable $e) {
                }
            } else {
                // rejectRequest 内部会通知申请人
                if (Circle::rejectRequest($cid, $rid, $operator)) {
                    $done++;
                }
            }
        }
        $label = $act === 'approve' ? '通过' : '拒绝';
        $this->log('圈子入圈申请批量' . $label, (string)$circle['name'] . '：申请ID ' . $in);
        $this->back('已' . $label . ' ' . $done . ' 条入圈申请');
    }

    /** 当前圈子管理页顶部操作按钮 */
    private function headActions(int $cid): array
    {
        return [
            ['label' => '← 圈子概览', 'url' => admin_url('circles/detail/' . $cid)],
            ['label' => '← 圈子管理', 'url' => admin_url('circles')],
        ];
    }

    private function loadCircle(int $id): ?array
    {
        return Circle::find($id);
    }

    /** 圈子不存在时的提示页 */
    private function missing(): string
    {
        return $this->pageView('圈子不存在', 'circles', '<div class="adm-alert error">圈子不存在或已被删除</div>', [
            ['label' => '← 返回圈子管理', 'url' => admin_url('circles')],
        ]);
    }

    private function isCircleForum(int $forumId): bool
    {
        if ($forumId <= 0) {
            return false;
        }
        return (bool)Database::value(
            'SELECT id FROM ' . Database::table('circles') . ' WHERE forum_id = ? LIMIT 1',
            [$forumId]
        );
    }
}
