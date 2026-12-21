<?php

declare(strict_types=1);

namespace App\Admin\Controllers;

use App\Admin\AdminUI;
use App\Admin\BaseAdmin;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Upload;
use App\Models\Circle;
use App\Models\Forum;
use App\Models\Notification;
use App\Models\User;

/**
 * 圈子（兴趣小组）管理
 */
class CircleController extends BaseAdmin
{
    public function index(): string
    {
        // 独立编辑页 / 新建页 / 圈子设置页，不再挤在列表里
        $editId = Request::int('edit');
        $creating = (string)Request::get('new', '') === '1';
        if ($editId > 0 || $creating) {
            $edit = $editId > 0 ? Circle::find($editId) : null;
            if ($editId > 0 && !$edit) {
                return $this->pageView('圈子不存在', 'circles', '<div class="adm-alert error">圈子不存在或已被删除</div>', [
                    ['label' => '← 返回圈子管理', 'url' => admin_url('circles')],
                ]);
            }
            return $this->pageView($edit ? '编辑圈子：' . (string)$edit['name'] : '新增圈子', 'circles', $this->formPanel($edit), [
                ['label' => '← 返回圈子管理', 'url' => admin_url('circles')],
            ]);
        }
        if ((string)Request::get('tab', '') === 'settings') {
            return $this->pageView('圈子设置', 'circles', $this->settingsPanel(), [
                ['label' => '← 返回圈子管理', 'url' => admin_url('circles')],
            ]);
        }

        $filters = [
            'kw' => trim((string)Request::get('kw', '')),
            'status' => (string)Request::get('status', ''),
            'join' => (string)Request::get('join', ''),
            'sort' => (string)Request::get('sort', ''),
            'recommend' => (string)Request::get('recommend', ''),
        ];
        $ct = Database::table('circles');
        $rt = Database::table('circle_requests');
        $tt = Database::table('threads');
        $ut = Database::table('users');

        $stats = [
            'total' => (int)Database::value('SELECT COUNT(*) FROM ' . $ct, [], 0),
            'visible' => (int)Database::value('SELECT COUNT(*) FROM ' . $ct . ' WHERE status = 1', [], 0),
            'pending' => (int)Database::value('SELECT COUNT(*) FROM ' . $ct . ' WHERE status = 0', [], 0),
            'rejected' => (int)Database::value('SELECT COUNT(*) FROM ' . $ct . ' WHERE status = 3', [], 0),
            'hidden' => (int)Database::value('SELECT COUNT(*) FROM ' . $ct . ' WHERE status = 2', [], 0),
            'recommend' => (int)Database::value('SELECT COUNT(*) FROM ' . $ct . ' WHERE is_recommend = 1', [], 0),
            'requests' => (int)Database::value('SELECT COUNT(*) FROM ' . $rt . ' WHERE status = 0', [], 0),
        ];

        $where = '1=1';
        $params = [];
        if ($filters['kw'] !== '') {
            $kw = '%' . addcslashes($filters['kw'], '%_\\') . '%';
            $where .= ' AND (c.name LIKE ? OR c.slug LIKE ? OR c.description LIKE ? OR u.username LIKE ? OR u.nickname LIKE ?)';
            array_push($params, $kw, $kw, $kw, $kw, $kw);
        }
        if (in_array($filters['status'], ['0', '1', '2', '3'], true)) {
            $where .= ' AND c.status = ?';
            $params[] = (int)$filters['status'];
        }
        if (in_array($filters['join'], ['0', '1'], true)) {
            $where .= ' AND c.is_open = ?';
            $params[] = (int)$filters['join'];
        }
        if ($filters['recommend'] === '1') {
            $where .= ' AND c.is_recommend = 1';
        }
        $orders = [
            '' => 'c.is_recommend DESC, c.sort_order DESC, c.member_count DESC, c.id DESC',
            'new' => 'c.id DESC',
            'requests' => 'pending_requests DESC, c.id DESC',
            'threads' => 'threads_count DESC, c.id DESC',
        ];
        $order = $orders[$filters['sort']] ?? $orders[''];
        $select = 'SELECT c.*, u.username AS owner_username, u.nickname AS owner_nickname,'
            . ' (SELECT COUNT(*) FROM ' . $tt . ' t WHERE t.forum_id = c.forum_id AND t.status = 1) AS threads_count,'
            . ' (SELECT COUNT(*) FROM ' . $rt . ' r WHERE r.circle_id = c.id AND r.status = 0) AS pending_requests'
            . ' FROM ' . $ct . ' c LEFT JOIN ' . $ut . ' u ON u.id = c.owner_id'
            . ' WHERE ' . $where . ' ORDER BY ' . $order;
        $countSql = 'SELECT COUNT(*) FROM ' . $ct . ' c LEFT JOIN ' . $ut . ' u ON u.id = c.owner_id WHERE ' . $where;
        $p = $this->queryPage($select, $countSql, $params, 15, $this->baseUrl('circles', $filters));

        // 主状态标签页（带数量），右侧固定「圈子设置」
        $tabState = $filters['recommend'] === '1' ? 'recommend' : $filters['status'];
        $tabs = [
            '' => ['全部圈子', $stats['total'], []],
            '1' => ['显示中', $stats['visible'], ['status' => '1']],
            '0' => ['待审核', $stats['pending'], ['status' => '0']],
            '3' => ['已拒绝', $stats['rejected'], ['status' => '3']],
            '2' => ['已隐藏', $stats['hidden'], ['status' => '2']],
            'recommend' => ['推荐圈子', $stats['recommend'], ['recommend' => '1']],
        ];
        $html = '<div class="adm-tabs">';
        foreach ($tabs as $key => [$label, $count, $query]) {
            $url = admin_url('circles' . ($query ? '?' . http_build_query($query) : ''));
            $html .= '<a class="adm-tab' . ($tabState === (string)$key ? ' on' : '') . '" href="' . h($url) . '">'
                . h($label) . ' <span class="adm-tab__count">' . (int)$count . '</span></a>';
        }
        $html .= '<a class="adm-tab adm-tab--push" href="' . h(admin_url('circles?tab=settings')) . '">⚙ 圈子设置</a>';
        $html .= '</div>';

        $html .= AdminUI::statCards([
            ['label' => '圈子总数', 'value' => $stats['total']],
            ['label' => '显示中', 'value' => $stats['visible'], 'color' => '#2f9e44'],
            ['label' => '待审核', 'value' => $stats['pending'], 'color' => $stats['pending'] > 0 ? '#b46b1a' : ''],
            ['label' => '已拒绝', 'value' => $stats['rejected'], 'color' => $stats['rejected'] > 0 ? '#c0392b' : ''],
            ['label' => '已隐藏', 'value' => $stats['hidden']],
            ['label' => '待处理申请', 'value' => $stats['requests'], 'color' => $stats['requests'] > 0 ? '#c0392b' : ''],
        ]);

        $html .= AdminUI::filter([
            'action' => admin_url('circles'),
            'fields' => [
                ['name' => 'kw', 'label' => '搜索名称 / 标识 / 简介 / 圈主', 'value' => $filters['kw']],
                ['name' => 'status', 'label' => '全部状态', 'type' => 'select', 'options' => [1 => '显示', 0 => '待审核', 3 => '已拒绝', 2 => '隐藏'], 'value' => $filters['status']],
                ['name' => 'join', 'label' => '全部加入方式', 'type' => 'select', 'options' => [1 => '开放加入', 0 => '申请审核'], 'value' => $filters['join']],
                ['name' => 'sort', 'label' => '默认排序（推荐/权重/成员）', 'type' => 'select', 'options' => ['new' => '最新创建', 'requests' => '待处理申请最多', 'threads' => '主题最多'], 'value' => $filters['sort']],
            ],
        ]);

        $html .= AdminUI::table([
            'primary' => 'id',
            'rows' => $p['items'],
            'bulk_action' => admin_url('circles/bulk'),
            'bulk' => [
                ['label' => '通过审核', 'value' => 'approve', 'class' => 'success'],
                ['label' => '显示', 'value' => 'show'],
                ['label' => '隐藏', 'value' => 'hide', 'class' => 'warn'],
                ['label' => '设为推荐', 'value' => 'recommend'],
                ['label' => '取消推荐', 'value' => 'unrecommend'],
                ['label' => '解散圈子', 'value' => 'delete', 'class' => 'danger', 'confirm' => '确定解散选中圈子？圈内主题、成员关系与加入申请将一并删除，不可恢复！'],
            ],
            'actions_width' => '300px',
            'columns' => [
                ['key' => 'id', 'label' => 'ID', 'width' => '60px'],
                ['key' => 'name', 'label' => '圈子', 'render' => function ($r) {
                    $name = (string)$r['name'];
                    $icon = circle_icon_url(trim((string)$r['icon']));
                    $color = (string)($r['color'] ?: '#4D698E');
                    $logo = '<span class="adm-circle-logo" style="background:' . h($color) . '">';
                    if ($icon !== '') {
                        $logo .= '<img src="' . h($icon) . '" alt="">';
                    } else {
                        $logo .= h(mb_substr($name !== '' ? $name : '圈', 0, 1));
                    }
                    $logo .= '</span>';
                    $desc = trim((string)$r['description']);
                    $sub = '#' . (int)$r['id'] . ' · ' . (string)$r['slug'] . ($desc !== '' ? ' · ' . str_cut($desc, 46) : '');
                    $badges = '';
                    if ((int)($r['is_recommend'] ?? 0) === 1) {
                        $badges .= ' <span class="adm-tag blue">推荐</span>';
                    }
                    if ((int)$r['status'] === 3 && trim((string)($r['reject_reason'] ?? '')) !== '') {
                        $badges .= '<div class="adm-circle-sub" style="color:#c0392b">拒绝原因：' . h(str_cut((string)$r['reject_reason'], 40)) . '</div>';
                    }
                    return '<div class="adm-circle-cell">' . $logo . '<div class="adm-circle-meta">'
                        . '<a class="adm-circle-name" href="' . h(admin_url('circles/detail/' . (int)$r['id'])) . '">' . h($name) . '</a>' . $badges
                        . '<div class="adm-circle-sub">' . h($sub) . '</div>'
                        . '</div></div>';
                }],
                ['key' => 'owner_username', 'label' => '圈主', 'width' => '130px', 'render' => function ($r) {
                    $ownerId = (int)($r['owner_id'] ?? 0);
                    $ownerName = trim((string)($r['owner_username'] ?? ''));
                    if ($ownerId > 0 && $ownerName !== '') {
                        $nick = trim((string)($r['owner_nickname'] ?? ''));
                        return '<div class="adm-circle-owner"><a href="' . h(admin_url('users/edit/' . $ownerId)) . '">' . h($ownerName) . '</a>'
                            . ($nick !== '' && $nick !== $ownerName ? '<small>' . h($nick) . '</small>' : '')
                            . '</div>';
                    }
                    return $ownerId > 0 ? '<span class="muted">用户 #' . $ownerId . '</span>' : '<span class="muted">未设置</span>';
                }],
                ['key' => 'member_count', 'label' => '成员', 'width' => '70px'],
                ['key' => 'threads_count', 'label' => '主题', 'width' => '70px', 'render' => fn($r) => (string)(int)($r['threads_count'] ?? 0)],
                ['key' => 'pending_requests', 'label' => '待审申请', 'width' => '85px', 'render' => function ($r) {
                    $n = (int)($r['pending_requests'] ?? 0);
                    if ($n <= 0) {
                        return '<span class="muted">0</span>';
                    }
                    return '<a href="' . h(admin_url('circles/detail/' . (int)$r['id'])) . '"><span class="adm-tag orange">' . $n . '</span></a>';
                }],
                ['key' => 'is_open', 'label' => '加入方式', 'width' => '90px', 'render' => fn($r) => (int)$r['is_open'] === 1
                    ? '<span class="adm-tag green">开放</span>' : '<span class="adm-tag blue">审核</span>'],
                ['key' => 'status', 'label' => '状态', 'width' => '80px', 'render' => fn($r) => match ((int)$r['status']) {
                    0 => '<span class="adm-tag orange">待审核</span>',
                    1 => '<span class="adm-tag green">显示</span>',
                    3 => '<span class="adm-tag red">已拒绝</span>',
                    default => '<span class="adm-tag gray">隐藏</span>',
                }],
                ['key' => 'created_at', 'label' => '创建时间', 'width' => '110px', 'render' => fn($r) => format_date($r['created_at'], 'Y-m-d')],
            ],
            'actions' => [
                ['label' => '管理', 'url' => admin_url('circles/detail/{id}'), 'class' => 'primary'],
                ['label' => '编辑', 'url' => admin_url('circles?edit={id}')],
                ['label' => '通过', 'url' => admin_url('circles/approve/{id}'), 'type' => 'post', 'class' => 'success', 'show' => fn($r) => in_array((int)$r['status'], [0, 3], true)],
                ['label' => '拒绝', 'url' => admin_url('circles/reject/{id}'), 'type' => 'post', 'class' => 'danger', 'show' => fn($r) => (int)$r['status'] === 0, 'confirm' => fn($r) => '确定拒绝「' . (string)$r['name'] . '」的创建申请？圈主会收到通知，可稍后重新通过。'],
                [
                    'label' => fn($r) => (int)$r['status'] === 1 ? '隐藏' : '显示',
                    'url' => admin_url('circles/toggle/{id}'),
                    'type' => 'post',
                    'class' => 'warn',
                    'show' => fn($r) => in_array((int)$r['status'], [1, 2], true),
                    'confirm' => fn($r) => (int)$r['status'] === 1 ? '确定隐藏该圈子？隐藏后前台不可见。' : '',
                ],
                [
                    'label' => fn($r) => (int)($r['is_recommend'] ?? 0) === 1 ? '取消推荐' : '推荐',
                    'url' => admin_url('circles/recommend/{id}'),
                    'type' => 'post',
                    'class' => 'primary',
                    'show' => fn($r) => (int)$r['status'] === 1,
                ],
                [
                    'label' => '解散',
                    'url' => admin_url('circles/delete/{id}'),
                    'type' => 'post',
                    'class' => 'danger',
                    'confirm' => fn($r) => '确定解散「' . (string)$r['name'] . '」？圈内 ' . (int)($r['threads_count'] ?? 0) . ' 个主题、成员关系与加入申请将一并删除，不可恢复！',
                ],
            ],
        ]);
        $html .= '<div class="adm-pager">' . $p['pager'] . '</div>';

        return $this->pageView('圈子管理（共 ' . $stats['total'] . ' 个）', 'circles', $html, [
            ['label' => '+ 新建圈子', 'url' => admin_url('circles?new=1'), 'class' => 'primary'],
        ]);
    }

    /** 圈子详情：资料、申请审核、成员与最近主题 */
    public function detail(int $id): string
    {
        $circle = Circle::find($id);
        if (!$circle) {
            return $this->pageView('圈子不存在', 'circles', '<div class="adm-alert error">圈子不存在或已被删除</div>', [
                ['label' => '← 返回圈子管理', 'url' => admin_url('circles')],
            ]);
        }
        $cid = (int)$circle['id'];
        $forumId = (int)($circle['forum_id'] ?? 0);
        $tt = Database::table('threads');
        $stats = [
            'members' => (int)$circle['member_count'],
            'threads' => $forumId > 0 ? (int)Database::value('SELECT COUNT(*) FROM ' . $tt . ' WHERE forum_id = ? AND status = 1', [$forumId], 0) : 0,
            'essence' => $forumId > 0 ? (int)Database::value('SELECT COUNT(*) FROM ' . $tt . ' WHERE forum_id = ? AND status = 1 AND is_essence = 1', [$forumId], 0) : 0,
            'pending_threads' => $forumId > 0 ? (int)Database::value('SELECT COUNT(*) FROM ' . $tt . ' WHERE forum_id = ? AND status = 0', [$forumId], 0) : 0,
            'requests' => Circle::pendingRequestCount($cid),
            'admins' => Circle::adminCount($cid),
        ];
        $ownerId = (int)($circle['owner_id'] ?? 0);
        $owner = $ownerId > 0 ? User::find($ownerId) : null;
        if ($owner) {
            $ownerHtml = '<a href="' . h(admin_url('users/edit/' . $ownerId)) . '">' . h((string)$owner['username']) . '</a>'
                . (trim((string)($owner['nickname'] ?? '')) !== '' ? ' <span class="muted">（' . h((string)$owner['nickname']) . '）</span>' : '');
        } elseif ($ownerId > 0) {
            $ownerHtml = '<span class="muted">用户 #' . $ownerId . '（已不存在）</span>';
        } else {
            $ownerHtml = '<span class="muted">未设置</span>';
        }
        $statusHtml = match ((int)$circle['status']) {
            0 => '<span class="adm-tag orange">待审核</span>',
            1 => '<span class="adm-tag green">显示</span>',
            3 => '<span class="adm-tag red">已拒绝</span>',
            default => '<span class="adm-tag gray">隐藏</span>',
        };
        $frontUrl = url('circle/' . $cid);
        $icon = circle_icon_url(trim((string)$circle['icon']));
        $color = (string)($circle['color'] ?: '#4D698E');
        $iconHtml = $icon !== ''
            ? '<img src="' . h($icon) . '" alt="" style="width:44px;height:44px;border-radius:8px;object-fit:cover;vertical-align:middle">'
            : '<span class="adm-circle-logo" style="background:' . h($color) . '">' . h(mb_substr((string)$circle['name'], 0, 1)) . '</span>';

        $html = CircleManageController::tabs($circle, 'overview');
        $html .= AdminUI::statCards([
            ['label' => '成员', 'value' => $stats['members']],
            ['label' => '主题', 'value' => $stats['threads']],
            ['label' => '精华', 'value' => $stats['essence']],
            ['label' => '待审主题', 'value' => $stats['pending_threads'], 'color' => $stats['pending_threads'] > 0 ? '#b46b1a' : ''],
            ['label' => '待处理申请', 'value' => $stats['requests'], 'color' => $stats['requests'] > 0 ? '#c0392b' : ''],
            ['label' => '圈子管理员', 'value' => $stats['admins']],
        ]);

        $notice = trim((string)($circle['notice'] ?? ''));
        $rules = trim((string)($circle['rules'] ?? ''));
        $desc = trim((string)($circle['description'] ?? ''));

        // 待审核 / 已拒绝：顶部直接给出审核操作与拒绝原因
        if ((int)$circle['status'] === 0) {
            $html .= '<div class="adm-panel"><div class="adm-panel-head">圈子创建审核</div><div class="adm-panel-body">'
                . '<form method="post" action="' . h(admin_url('circles/approve/' . $cid)) . '" style="display:inline-block;margin-right:10px">'
                . csrf_field()
                . '<button class="adm-btn success" type="submit">通过并在前台显示</button></form>'
                . '<form method="post" action="' . h(admin_url('circles/reject/' . $cid)) . '" style="display:flex;gap:8px;align-items:flex-start;margin-top:10px">'
                . csrf_field()
                . '<textarea class="adm-input" name="reason" rows="2" maxlength="200" placeholder="拒绝原因（选填，会通知圈主）" style="flex:1"></textarea>'
                . '<button class="adm-btn danger" type="submit">拒绝申请</button></form>'
                . '</div></div>';
        } elseif ((int)$circle['status'] === 3) {
            $reason = trim((string)($circle['reject_reason'] ?? ''));
            $html .= '<div class="adm-alert error">该圈子创建申请已被拒绝'
                . ($reason !== '' ? '，原因：' . h($reason) : '') . '。可在右上角点击「通过审核」恢复显示。</div>';
        }

        $html .= '<div class="adm-grid-2">';
        $html .= '<div class="adm-panel"><div class="adm-panel-head">圈子资料</div><div class="adm-panel-body"><dl class="adm-kv">'
            . '<dt>图标</dt><dd>' . $iconHtml . '</dd>'
            . '<dt>名称</dt><dd><b>' . h((string)$circle['name']) . '</b></dd>'
            . '<dt>ID / URL 标识</dt><dd>#' . $cid . ' · <code>' . h((string)$circle['slug']) . '</code></dd>'
            . '<dt>圈主</dt><dd>' . $ownerHtml . '</dd>'
            . '<dt>加入方式</dt><dd>' . ((int)$circle['is_open'] === 1
                ? '<span class="adm-tag green">开放加入</span>' : '<span class="adm-tag blue">申请审核</span>') . '</dd>'
            . '<dt>显示状态</dt><dd>' . $statusHtml . '</dd>'
            . '<dt>推荐 / 排序权重</dt><dd>'
            . ((int)($circle['is_recommend'] ?? 0) === 1 ? '<span class="adm-tag blue">推荐圈子</span>' : '<span class="muted">未推荐</span>')
            . ' · 权重 ' . (int)($circle['sort_order'] ?? 0) . '</dd>'
            . '<dt>创建时间</dt><dd>' . h(format_date((string)$circle['created_at'])) . '</dd>'
            . '<dt>专属隐藏板块</dt><dd>' . ($forumId > 0
                ? '已关联 <span class="muted">#forum-' . $forumId . '（仅在圈子内使用）</span>'
                : '<span class="adm-tag orange">未关联</span> <span class="muted">保存圈子资料时会自动补建</span>') . '</dd>'
            . '<dt>前台主页</dt><dd><a href="' . h($frontUrl) . '" target="_blank" rel="noopener">' . h($frontUrl) . '</a></dd>'
            . '</dl></div></div>';

        $html .= '<div class="adm-panel"><div class="adm-panel-head">简介 / 公告 / 圈规</div><div class="adm-panel-body"><dl class="adm-kv">'
            . '<dt>简介</dt><dd>' . ($desc !== '' ? nl2br(h($desc)) : '<span class="muted">未填写</span>') . '</dd>'
            . '<dt>圈子公告</dt><dd>' . ($notice !== '' ? nl2br(h($notice)) : '<span class="muted">未填写</span>')
            . ($notice !== '' ? '<form method="post" action="' . h(admin_url('circles/notify/' . $cid)) . '" style="margin-top:8px">' . csrf_field()
                . '<button class="adm-btn sm" type="submit" data-confirm="确定把圈子公告以站内通知发送给全部成员？">公告通知全部成员</button></form>' : '')
            . '</dd>'
            . '<dt>入圈须知 / 圈规</dt><dd>' . ($rules !== '' ? nl2br(h($rules)) : '<span class="muted">未填写</span>') . '</dd>'
            . '</dl></div></div>';
        $html .= '</div>';

        // 待处理入圈申请
        $requests = Circle::pendingRequests($cid, 200);
        $html .= '<div class="adm-panel"><div class="adm-panel-head">待处理入圈申请（' . count($requests) . '）<span class="spacer"></span>'
            . '<a class="adm-link" href="' . h(admin_url('circles/requests/' . $cid)) . '">全部申请记录</a>'
            . '<a class="adm-link" href="' . h(url('circle/' . $cid . '/manage?tab=members')) . '" style="margin-left:12px">前台审核入口</a></div><div class="adm-panel-body">';
        if ($requests) {
            $html .= AdminUI::table([
                'primary' => 'id',
                'rows' => $requests,
                'actions_width' => '150px',
                'columns' => [
                    ['key' => 'username', 'label' => '申请人', 'render' => function ($r) {
                        $uid = (int)($r['user_id'] ?? 0);
                        return '<img class="thumb" src="' . h(avatar_url($r)) . '" alt=""> '
                            . ($uid > 0 ? '<a href="' . h(admin_url('users/edit/' . $uid)) . '">' . h((string)($r['username'] ?? ('用户#' . $uid))) . '</a>' : '<span class="muted">用户#' . $uid . '</span>')
                            . (trim((string)($r['nickname'] ?? '')) !== '' ? ' <span class="muted">' . h((string)$r['nickname']) . '</span>' : '');
                    }],
                    ['key' => 'note', 'label' => '申请留言', 'render' => fn($r) => trim((string)($r['note'] ?? '')) !== '' ? nl2br(h((string)$r['note'])) : '<span class="muted">—</span>'],
                    ['key' => 'created_at', 'label' => '申请时间', 'width' => '150px', 'render' => fn($r) => format_date((string)$r['created_at'])],
                ],
                'actions' => [
                    ['label' => '通过', 'url' => admin_url('circles/request/{id}/approve'), 'type' => 'post', 'class' => 'success'],
                    ['label' => '拒绝', 'url' => admin_url('circles/request/{id}/reject'), 'type' => 'post', 'class' => 'danger', 'confirm' => '确定拒绝该入圈申请？'],
                ],
            ]);
        } else {
            $html .= '<div class="adm-empty">暂无待处理申请</div>';
        }
        $html .= '</div></div>';

        // 最近主题
        $recentThreads = $forumId > 0 ? Database::fetchAll(
            'SELECT id, title, username, status, is_essence, is_top, replies, created_at FROM ' . $tt
            . ' WHERE forum_id = ? ORDER BY id DESC LIMIT 10',
            [$forumId]
        ) : [];
        $html .= '<div class="adm-panel"><div class="adm-panel-head">最近主题（最新 10 条）<span class="spacer"></span>'
            . '<a class="adm-link" href="' . h(admin_url('circles/threads/' . $cid)) . '">帖子管理</a>'
            . '<a class="adm-link" href="' . h(admin_url('circles/replies/' . $cid)) . '" style="margin-left:12px">回复管理</a>'
            . '<a class="adm-link" href="' . h(admin_url('threads?forum_id=' . $forumId)) . '" style="margin-left:12px">主题管理</a></div><div class="adm-panel-body">';
        if ($recentThreads) {
            $html .= AdminUI::table([
                'primary' => 'id',
                'rows' => $recentThreads,
                'actions_width' => '200px',
                'columns' => [
                    ['key' => 'title', 'label' => '标题', 'render' => function ($r) {
                        $badges = '';
                        if ((int)$r['status'] === 0) {
                            $badges .= ' <span class="adm-tag orange">待审核</span>';
                        } elseif ((int)$r['status'] === 2) {
                            $badges .= ' <span class="adm-tag gray">回收站</span>';
                        }
                        if ((int)($r['is_top'] ?? 0) === 1) {
                            $badges .= ' <span class="adm-tag blue">置顶</span>';
                        }
                        if ((int)($r['is_essence'] ?? 0) === 1) {
                            $badges .= ' <span class="adm-tag orange">精华</span>';
                        }
                        return '<a href="' . h(url('thread/' . (int)$r['id'])) . '" target="_blank" rel="noopener">'
                            . h(str_cut((string)$r['title'], 50)) . '</a>' . $badges;
                    }],
                    ['key' => 'username', 'label' => '作者', 'width' => '110px'],
                    ['key' => 'replies', 'label' => '回复', 'width' => '60px'],
                    ['key' => 'created_at', 'label' => '发布时间', 'width' => '145px', 'render' => fn($r) => format_date((string)$r['created_at'])],
                ],
                'actions' => [
                    ['label' => fn($r) => (int)($r['is_top'] ?? 0) === 1 ? '取消置顶' : '置顶',
                        'url' => fn($r) => admin_url('circles/thread/' . (int)$r['id'] . '/' . ((int)($r['is_top'] ?? 0) === 1 ? 'untop' : 'top')),
                        'type' => 'post'],
                    ['label' => fn($r) => (int)($r['is_essence'] ?? 0) === 1 ? '取消精华' : '加精华',
                        'url' => fn($r) => admin_url('circles/thread/' . (int)$r['id'] . '/' . ((int)($r['is_essence'] ?? 0) === 1 ? 'unessence' : 'essence')),
                        'type' => 'post', 'class' => 'success'],
                    ['label' => '删除', 'url' => admin_url('circles/thread/{id}/delete'), 'type' => 'post', 'class' => 'danger',
                        'confirm' => fn($r) => '确定永久删除主题「' . str_cut((string)$r['title'], 30) . '」及其全部回复？不可恢复！'],
                ],
            ]);
        } else {
            $html .= '<div class="adm-empty">圈内还没有主题</div>';
        }
        $html .= '</div></div>';

        // 成员列表
        $members = Circle::members($cid, 100);
        $html .= '<div class="adm-panel"><div class="adm-panel-head">成员（' . (int)$circle['member_count'] . '）<span class="spacer"></span>'
            . '<a class="adm-link" href="' . h(admin_url('circles/members/' . $cid)) . '">成员管理</a>'
            . '<a class="adm-link" href="' . h(url('circle/' . $cid . '/manage?tab=members')) . '" style="margin-left:12px">前台圈子管理中心</a></div><div class="adm-panel-body">';
        if ($members) {
            $html .= AdminUI::table([
                'primary' => 'user_id',
                'rows' => $members,
                'actions_width' => '210px',
                'columns' => [
                    ['key' => 'username', 'label' => '成员', 'render' => function ($r) {
                        $uid = (int)($r['user_id'] ?? 0);
                        $name = (string)($r['username'] ?? ('用户#' . $uid));
                        return '<img class="thumb" src="' . h(avatar_url($r)) . '" alt=""> '
                            . ($uid > 0 ? '<a href="' . h(admin_url('users/edit/' . $uid)) . '">' . h($name) . '</a>' : h($name))
                            . (trim((string)($r['nickname'] ?? '')) !== '' ? ' <span class="muted">' . h((string)$r['nickname']) . '</span>' : '');
                    }],
                    ['key' => 'role', 'label' => '圈子角色', 'width' => '110px', 'render' => function ($r) use ($ownerId) {
                        $uid = (int)($r['user_id'] ?? 0);
                        $role = (int)($r['role'] ?? 0);
                        if ($uid === $ownerId || $role === 1) {
                            return '<span class="adm-tag red">圈主</span>';
                        }
                        return $role >= 2 ? '<span class="adm-tag blue">管理员</span>' : '<span class="adm-tag gray">普通成员</span>';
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
                        'label' => '移除',
                        'url' => fn($r) => admin_url('circles/member/' . $cid . '/' . (int)$r['user_id']),
                        'type' => 'post',
                        'class' => 'danger',
                        'show' => fn($r) => (int)$r['user_id'] !== $ownerId && (int)($r['role'] ?? 0) !== 1,
                        'confirm' => fn($r) => '确定将 ' . (string)($r['username'] ?? ('用户#' . (int)$r['user_id'])) . ' 移出该圈子？',
                    ],
                ],
            ]);
            if ((int)$circle['member_count'] > count($members)) {
                $html .= '<div class="adm-form-tip" style="margin-top:8px">仅显示前 ' . count($members) . ' 位成员，完整成员管理请前往圈子管理中心。</div>';
            }
        } else {
            $html .= '<div class="adm-empty">暂无成员</div>';
        }
        $html .= '</div></div>';

        $pageActions = [['label' => '← 圈子管理', 'url' => admin_url('circles')]];
        if ((int)$circle['status'] === 0 || (int)$circle['status'] === 3) {
            $pageActions[] = ['label' => '通过审核', 'url' => admin_url('circles/approve/' . $cid), 'type' => 'post', 'class' => 'success'];
        } elseif ((int)$circle['status'] === 1) {
            $pageActions[] = ['label' => '隐藏圈子', 'url' => admin_url('circles/toggle/' . $cid), 'type' => 'post', 'class' => 'warn',
                'confirm' => '确定隐藏该圈子？隐藏后前台不可见。'];
        } else {
            $pageActions[] = ['label' => '恢复显示', 'url' => admin_url('circles/toggle/' . $cid), 'type' => 'post', 'class' => 'success'];
        }
        if ((int)$circle['status'] === 1) {
            $pageActions[] = [
                'label' => (int)($circle['is_recommend'] ?? 0) === 1 ? '取消推荐' : '设为推荐',
                'url' => admin_url('circles/recommend/' . $cid), 'type' => 'post',
            ];
        }
        $pageActions[] = ['label' => '编辑圈子', 'url' => admin_url('circles?edit=' . $cid)];
        $pageActions[] = ['label' => '前台主页', 'url' => $frontUrl];
        return $this->pageView('圈子详情：' . (string)$circle['name'], 'circles', $html, $pageActions);
    }

    public function save(): void
    {
        $id = Request::int('id');
        $name = $this->pure('name', 80);
        if ($name === '') {
            $this->back('圈子名称不能为空', 'error');
        }
        $slug = trim((string)Request::post('slug', ''));
        if ($slug === '') {
            $slug = preg_match('/^[a-z0-9\-_]+$/i', $name) ? strtolower(str_replace([' ', '_'], '-', $name)) : 'c' . substr(md5($name . microtime(true)), 0, 8);
        }
        $slug = preg_replace('/[^a-z0-9\-_]/i', '-', $slug) ?: ('c' . substr(md5($name), 0, 8));
        $exists = Circle::findBySlug($slug);
        if ($exists && (int)$exists['id'] !== $id) {
            $this->back('URL 标识已被占用', 'error');
        }
        $icon = circle_icon_url($this->pure('icon', 500));
        $file = Request::file('icon_file');
        if ($file) {
            [$ok, $res] = Upload::save($file, 'site', (int)(Auth::id() ?? 0));
            if (!$ok) {
                $this->back('图标上传失败：' . (string)$res, 'error');
            }
            $icon = (string)$res['url'];
        }
        $color = trim((string)Request::post('color', '#4D698E'));
        if (!preg_match('/^#[0-9a-fA-F]{3,8}$/', $color)) {
            $color = '#4D698E';
        }
        $statusRaw = (string)Request::post('status', '1');
        $status = in_array($statusRaw, ['0', '1', '2'], true) ? (int)$statusRaw : 1;
        $data = [
            'name' => $name,
            'slug' => $slug,
            'description' => $this->pure('description', 500),
            'icon' => $icon,
            'color' => $color,
            'notice' => $this->pure('notice', 500),
            'rules' => $this->pure('rules', 5000),
            'is_open' => Request::bool('is_open') ? 1 : 0,
            'is_recommend' => Request::bool('is_recommend') ? 1 : 0,
            'sort_order' => max(0, (int)Request::post('sort_order', 0)),
            'status' => $status,
        ];
        if ($status !== 3) {
            $data['reject_reason'] = '';
        }
        if ($id > 0) {
            $circle = Circle::find($id);
            if (!$circle) {
                $this->back('圈子不存在或已被删除', 'error');
            }
            Circle::update($id, $data);
            $this->ensureOwnerMember($id, (int)($circle['owner_id'] ?? 0));
            $this->ensureForum($id, $name, $slug, $color);
            $this->log('编辑圈子', $name);
            \App\Core\Session::flash('success', '圈子已保存');
            header('Location: ' . admin_url('circles/detail/' . $id));
            exit;
        }
        $data['owner_id'] = (int)(Auth::id() ?? 0);
        $data['member_count'] = 0;
        $id = Circle::create($data);
        $this->ensureOwnerMember($id, (int)$data['owner_id']);
        $this->ensureForum($id, $name, $slug, $color);
        $this->log('新增圈子', $name);
        \App\Core\Session::flash('success', '圈子已创建');
        header('Location: ' . admin_url('circles/detail/' . $id));
        exit;
    }

    public function approve(int $id): void
    {
        $circle = Circle::find($id);
        if (!$circle) {
            $this->back('圈子不存在', 'error');
        }
        Circle::update($id, ['status' => 1, 'reject_reason' => '']);
        $this->notifyOwner($circle, '圈子审核已通过', '你创建的圈子「' . (string)$circle['name'] . '」已通过审核，现已在圈子列表显示。');
        $this->log('通过圈子审核', (string)$circle['name']);
        $this->back('圈子已通过审核并显示');
    }

    /** 拒绝圈子创建申请（可填写原因，通知圈主） */
    public function reject(int $id): void
    {
        $circle = Circle::find($id);
        if (!$circle) {
            $this->back('圈子不存在', 'error');
        }
        $reason = $this->pure('reason', 200);
        if ($reason === '') {
            $reason = '不符合圈子创建规范';
        }
        Circle::update($id, ['status' => 3, 'reject_reason' => $reason]);
        $this->notifyOwner($circle, '圈子审核未通过', '你创建的圈子「' . (string)$circle['name'] . '」未通过审核，原因：' . $reason);
        $this->log('拒绝圈子创建申请', (string)$circle['name'] . '：' . $reason);
        $this->back('已拒绝该圈子申请，并通知圈主');
    }

    /** 推荐 / 取消推荐圈子（推荐圈子在前台圈子列表优先展示并带推荐标记） */
    public function recommend(int $id): void
    {
        $circle = Circle::find($id);
        if (!$circle) {
            $this->back('圈子不存在', 'error');
        }
        $new = (int)($circle['is_recommend'] ?? 0) === 1 ? 0 : 1;
        Circle::update($id, ['is_recommend' => $new]);
        $this->log($new === 1 ? '推荐圈子' : '取消推荐圈子', (string)$circle['name']);
        $this->back($new === 1 ? '已设为推荐圈子' : '已取消推荐');
    }

    /** 把圈子公告以站内通知发送给全部成员 */
    public function notify(int $id): void
    {
        $circle = Circle::find($id);
        if (!$circle) {
            $this->back('圈子不存在', 'error');
        }
        $notice = trim((string)($circle['notice'] ?? ''));
        if ($notice === '') {
            $this->back('圈子还没有填写公告', 'error');
        }
        $rows = Database::fetchAll(
            'SELECT user_id FROM ' . Database::table('circle_members') . ' WHERE circle_id = ?',
            [$id]
        );
        $fromId = (int)(Auth::id() ?? 0);
        $sent = 0;
        foreach ($rows as $row) {
            $uid = (int)$row['user_id'];
            if ($uid <= 0) {
                continue;
            }
            $insertId = (int)\App\Models\Notification::send(
                $uid,
                'circle',
                '圈子公告：' . (string)$circle['name'],
                str_cut($notice, 180),
                'circle/' . $id,
                $fromId
            );
            if ($insertId > 0) {
                $sent++;
            }
        }
        $this->log('发送圈子公告通知', (string)$circle['name'] . '，成功通知 ' . $sent . ' 人');
        $this->back('公告已发送给 ' . $sent . ' 位成员');
    }

    /** 圈内主题处理结果通知作者 */
    private function notifyThreadAuthor(array $thread, string $act): void
    {
        $authorId = (int)($thread['user_id'] ?? 0);
        $adminId = (int)(Auth::id() ?? 0);
        if ($authorId <= 0 || $authorId === $adminId) {
            return;
        }
        $title = mb_substr((string)($thread['title'] ?? ''), 0, 50);
        $link = url('thread/' . (int)$thread['id']);
        if ($act === 'approve' && (int)($thread['status'] ?? 1) !== 1) {
            Notification::safe($authorId, 'audit', '你的帖子已通过审核', '「' . $title . '」已正常显示', $link, $adminId);
        } elseif ($act === 'trash' && (int)($thread['status'] ?? 1) !== 2) {
            Notification::safe($authorId, 'audit', '你的帖子已被移入回收站', '「' . $title . '」被管理员移入回收站，可在回收站自助恢复', url('trash'), $adminId);
        } elseif ($act === 'delete') {
            Notification::safe($authorId, 'audit', '你的帖子已被删除', '「' . $title . '」被管理员删除，你的积分与等级不受影响', url('forums'), $adminId);
        } elseif ($act === 'essence') {
            Notification::safe($authorId, 'audit', '你的帖子被设为精华', '「' . $title . '」被设为精华', $link, $adminId);
        }
    }

    /** 圈内主题快捷管理：置顶 / 精华 / 删除（仅限该圈子所属板块的主题） */
    public function threadAct(int $tid, string $act): void
    {
        $thread = Database::fetch('SELECT * FROM ' . Database::table('threads') . ' WHERE id = ?', [$tid]);
        if (!$thread) {
            $this->back('主题不存在', 'error');
        }
        $allowedForumIds = array_map(
            'intval',
            array_column(Database::fetchAll('SELECT forum_id FROM ' . Database::table('circles') . ' WHERE forum_id > 0'), 'forum_id')
        );
        if (!in_array((int)$thread['forum_id'], $allowedForumIds, true)) {
            $this->back('该主题不属于任何圈子', 'error');
        }
        switch ($act) {
            case 'approve':
                \App\Models\Thread::update($tid, ['status' => 1]);
                $msg = '主题已通过审核';
                break;
            case 'top':
                \App\Models\Thread::setTop($tid, 1, 1);
                $msg = '主题已置顶';
                break;
            case 'untop':
                \App\Models\Thread::setTop($tid, 0, 0);
                $msg = '已取消置顶';
                break;
            case 'essence':
                \App\Models\Thread::update($tid, ['is_essence' => 1]);
                $msg = '已设为精华';
                break;
            case 'unessence':
                \App\Models\Thread::update($tid, ['is_essence' => 0]);
                $msg = '已取消精华';
                break;
            case 'close':
                \App\Models\Thread::update($tid, ['is_closed' => 1]);
                $msg = '主题已关闭回复';
                break;
            case 'open':
                \App\Models\Thread::update($tid, ['is_closed' => 0]);
                $msg = '主题已重新开放回复';
                break;
            case 'trash':
                \App\Models\Thread::softDelete($tid);
                $msg = '主题已移入回收站';
                break;
            case 'restore':
                \App\Models\Thread::restore($tid);
                $msg = '主题已恢复显示';
                break;
            case 'delete':
                // 彻底删除只允许对回收站里的主题操作（先移入回收站再彻底删除）
                if ((int)$thread['status'] !== 2) {
                    $this->back('请先把主题移入回收站，再从回收站彻底删除', 'error');
                }
                \App\Models\Thread::delete($tid);
                $msg = '主题已永久删除';
                break;
            default:
                $this->back('未知操作', 'error');
        }
        \App\Models\Forum::syncStats((int)$thread['forum_id']);
        $this->notifyThreadAuthor($thread, $act);
        $this->log('圈子主题操作：' . $act, '主题ID:' . $tid);
        $this->back($msg);
    }

    /** 任命 / 取消圈子管理员 */
    public function memberRole(int $cid, int $uid, int $role): void
    {
        // setMemberRole 内部已通知当事人
        $ok = Circle::setMemberRole($cid, $uid, $role === 2 ? 2 : 0);
        $this->log($ok ? ($role === 2 ? '任命圈子管理员' : '取消圈子管理员') : '圈子成员角色修改失败', '圈子ID:' . $cid . ' ' . $this->logUser($uid));
        $this->back($ok ? ($role === 2 ? '已设为圈子管理员' : '已取消管理员身份') : '操作失败：不能修改圈主或该用户不是成员', $ok ? 'success' : 'error');
    }

    /** 转让圈主 */
    public function transferOwner(int $cid, int $uid): void
    {
        $circle = Circle::find($cid);
        if (!$circle) {
            $this->back('圈子不存在', 'error');
        }
        $ok = Circle::transferOwner($cid, $uid);
        if ($ok) {
            // Circle::transferOwner 内部已通知新圈主与原圈主，此处不再重复发送
            $this->log('转让圈子圈主', (string)$circle['name'] . ' → ' . $this->logUser($uid));
        }
        $this->back($ok ? '已转让圈主，原圈主变为圈子管理员' : '转让失败：目标用户不是该圈成员或已是圈主', $ok ? 'success' : 'error');
    }

    private function notifyOwner(array $circle, string $title, string $content): void
    {
        $ownerId = (int)($circle['owner_id'] ?? 0);
        if ($ownerId <= 0) {
            return;
        }
        try {
            \App\Models\Notification::send($ownerId, 'circle', $title, $content, 'circle/' . (int)$circle['id'], (int)(Auth::id() ?? 0));
        } catch (\Throwable $e) {
        }
    }

    public function toggle(int $id): void
    {
        $circle = Circle::find($id);
        if (!$circle) {
            $this->back('圈子不存在', 'error');
        }
        $new = (int)$circle['status'] === 1 ? 2 : 1;
        Circle::update($id, ['status' => $new]);
        $this->log($new === 1 ? '显示圈子' : '隐藏圈子', (string)$circle['name']);
        $this->back($new === 1 ? '圈子已设为显示' : '圈子已隐藏，前台不可见');
    }

    public function settings(): void
    {
        \App\Core\Settings::setMany([
            'circle_user_create' => Request::bool('circle_user_create') ? 1 : 0,
            'circle_need_audit' => Request::bool('circle_need_audit') ? 1 : 0,
        ]);
        \App\Core\Cache::forget('settings');
        $this->log('修改圈子设置');
        $this->back('圈子设置已保存');
    }

    public function delete(int $id): void
    {
        $circle = Circle::find($id);
        if (!$circle) {
            $this->back('圈子不存在', 'error');
        }
        // Circle::dissolve 内部已通知全体成员
        Circle::dissolve($id);
        $this->log('解散圈子', (string)$circle['name']);
        $this->back('圈子已解散，圈内主题、成员与申请已一并清理');
    }

    /** 批量操作：通过审核 / 显示 / 隐藏 / 解散 */
    public function bulk(): void
    {
        $ids = $this->ids();
        if (!$ids) {
            $this->back('请先选择圈子', 'error');
        }
        $act = (string)Request::post('act', '');
        $in = implode(',', array_map('intval', $ids));
        if ($act === 'approve') {
            $rows = Database::fetchAll('SELECT * FROM ' . Database::table('circles') . ' WHERE id IN (' . $in . ')');
            foreach ($rows as $circle) {
                Circle::update((int)$circle['id'], ['status' => 1, 'reject_reason' => '']);
                $this->notifyOwner($circle, '圈子审核已通过', '你创建的圈子「' . (string)$circle['name'] . '」已通过审核，现已在圈子列表显示。');
            }
            $this->log('圈子批量审核通过', $in);
            $this->back('已通过选中圈子审核');
        }
        if (in_array($act, ['show', 'hide', 'recommend', 'unrecommend'], true)) {
            if ($act === 'recommend' || $act === 'unrecommend') {
                $sql = 'UPDATE ' . Database::table('circles') . ' SET is_recommend = ? WHERE id IN (' . $in . ')';
                Database::query($sql, [$act === 'recommend' ? 1 : 0]);
                $msg = $act === 'recommend' ? '已设为推荐圈子' : '已取消推荐';
            } else {
                $status = $act === 'hide' ? 2 : 1;
                Database::query(
                    'UPDATE ' . Database::table('circles') . ' SET status = ? WHERE id IN (' . $in . ')',
                    [$status]
                );
                if ($status === 1) {
                    Database::query('UPDATE ' . Database::table('circles') . ' SET reject_reason = \'\' WHERE id IN (' . $in . ')');
                }
                $msg = $act === 'hide' ? '已隐藏选中圈子' : '已显示选中圈子';
            }
            $this->log('圈子批量操作', $act . ':' . $in);
            $this->back($msg);
        }
        if ($act === 'delete') {
            foreach ($ids as $cid) {
                Circle::dissolve((int)$cid);
            }
            $this->log('圈子批量解散', 'ID:' . $in);
            $this->back('已解散选中圈子');
        }
        $this->back('未知操作', 'error');
    }

    /** 审核入圈申请（通过 / 拒绝） */
    public function requestAct(int $rid, string $act): void
    {
        $req = Database::fetch('SELECT * FROM ' . Database::table('circle_requests') . ' WHERE id = ?', [$rid]);
        if (!$req) {
            $this->back('申请不存在', 'error');
        }
        if ((int)$req['status'] !== 0) {
            $this->back('该申请已处理', 'error');
        }
        $cid = (int)$req['circle_id'];
        if ($act === 'approve') {
            $uid = Circle::approveRequest($cid, $rid, (int)(Auth::id() ?? 0));
            if ($uid === null) {
                $this->back('处理失败：申请不存在或已处理', 'error');
            }
            $circle = Circle::find($cid);
            if ($circle) {
                try {
                    \App\Models\Notification::send(
                        (int)$uid,
                        'circle',
                        '你的入圈申请已通过',
                        '「' . $circle['name'] . '」已同意你的加入申请',
                        'circle/' . $cid,
                        (int)(Auth::id() ?? 0)
                    );
                } catch (\Throwable $e) {
                }
            }
            $this->log('通过圈子入圈申请', '圈子ID:' . $cid . ' ' . $this->logUser((int)$uid));
            $this->back('已通过入圈申请');
        }
        if ($act === 'reject') {
            $ok = Circle::rejectRequest($cid, $rid, (int)(Auth::id() ?? 0));
            if (!$ok) {
                $this->back('处理失败：申请不存在或已处理', 'error');
            }
            // rejectRequest 内部已通知申请人，这里只补日志
            $this->log('拒绝圈子入圈申请', '圈子ID:' . $cid . ' ' . $this->logUser((int)$req['user_id']));
            $this->back('已拒绝入圈申请');
        }
        $this->back('未知操作', 'error');
    }

    /** 将成员移出圈子（圈主不可移除） */
    public function memberRemove(int $cid, int $uid): void
    {
        // Circle::removeMember 内部已通知被移除者
        $ok = Circle::removeMember($cid, $uid);
        $this->log($ok ? '移除圈子成员' : '移除圈子成员失败', '圈子ID:' . $cid . ' ' . $this->logUser($uid));
        $this->back($ok ? '已将该成员移出圈子' : '移除失败：不能移除圈主或成员不存在', $ok ? 'success' : 'error');
    }

    /** 新增 / 编辑圈子表单面板 */
    private function formPanel(?array $edit): string
    {
        $isEdit = $edit !== null;
        $data = $isEdit ? $edit : [
            'name' => '', 'slug' => '', 'description' => '', 'icon' => '',
            'color' => '#4D698E', 'is_open' => 1, 'status' => 1,
            'notice' => '', 'rules' => '',
        ];
        // 本地图标文件已丢失时不把失效地址带进编辑表单，避免预览裂图
        $data['icon'] = circle_icon_url((string)($data['icon'] ?? ''));
        $form = AdminUI::form([
            'action' => admin_url('circles/save'),
            'data' => $data,
            'hidden' => ['id' => $isEdit ? (int)$edit['id'] : 0],
            'submit' => $isEdit ? '保存修改' : '创建圈子',
            'back' => admin_url('circles'),
            'fields' => [
                ['name' => 'name', 'label' => '圈子名称'],
                ['name' => 'slug', 'label' => 'URL 标识', 'tip' => '留空自动生成；仅字母、数字、-、_。修改标识会同步更新圈子专属隐藏板块的标识'],
                ['name' => 'description', 'label' => '简介', 'type' => 'textarea', 'rows' => 3],
                ['name' => 'icon', 'label' => '圈子图标', 'type' => 'image', 'tip' => '支持本地上传图片，或填写图片地址 / emoji'],
                ['name' => 'color', 'label' => '主题色', 'type' => 'color'],
                ['name' => 'status', 'label' => '显示状态', 'type' => 'select', 'options' => [
                    0 => '待审核（前台不显示）',
                    1 => '显示（正常开放）',
                    2 => '隐藏（前台不显示）',
                    3 => '已拒绝（审核未通过，前台不显示）',
                ]],
                ['name' => 'is_open', 'label' => '开放加入', 'type' => 'switch', 'tip' => '开启后成员可直接加入；关闭后需提交申请，由圈主或管理员审核'],
                ['name' => 'is_recommend', 'label' => '推荐圈子', 'type' => 'switch', 'tip' => '推荐圈子会在前台圈子列表优先展示，并显示「推荐」标记'],
                ['name' => 'sort_order', 'label' => '排序权重', 'type' => 'number', 'tip' => '数字越大越靠前；推荐圈子始终优先于普通圈子'],
                ['name' => 'notice', 'label' => '圈子公告', 'type' => 'textarea', 'rows' => 3, 'tip' => '显示在圈子主页，最多 500 字'],
                ['name' => 'rules', 'label' => '入圈须知 / 圈规', 'type' => 'textarea', 'rows' => 5, 'tip' => '显示在圈子主页与圈子管理中心'],
            ],
        ]);
        return '<div class="adm-panel"><div class="adm-panel-head">'
            . ($isEdit ? '编辑圈子：' . h((string)$edit['name']) : '新增圈子')
            . '<span class="spacer"></span><a class="adm-link" href="' . h(admin_url('circles')) . '">取消并返回列表</a>'
            . '</div><div class="adm-panel-body">' . $form . '</div></div>';
    }

    /** 圈子权限设置面板 */
    private function settingsPanel(): string
    {
        return '<div class="adm-panel"><div class="adm-panel-head">圈子设置</div><div class="adm-panel-body">'
            . AdminUI::form([
                'action' => admin_url('circles/settings'),
                'data' => \App\Core\Settings::all(),
                'submit' => '保存圈子设置',
                'fields' => [
                    ['name' => 'circle_user_create', 'label' => '允许普通用户创建圈子', 'type' => 'switch',
                        'tip' => '关闭时只有管理员可以创建圈子'],
                    ['name' => 'circle_need_audit', 'label' => '用户创建的圈子需审核', 'type' => 'switch',
                        'tip' => '开启后用户创建的圈子进入待审核，管理员通过后才在前台显示'],
                ],
            ]) . '</div></div>';
    }

    /** 确保圈主在成员表中（role=1）并同步成员数 */
    private function ensureOwnerMember(int $circleId, int $ownerId): void
    {
        if ($circleId <= 0 || $ownerId <= 0) {
            return;
        }
        if (!Circle::isMember($circleId, $ownerId)) {
            Database::insert('circle_members', [
                'circle_id' => $circleId,
                'user_id' => $ownerId,
                'role' => 1,
                'joined_at' => date('Y-m-d H:i:s'),
            ]);
        } else {
            Database::update(
                'circle_members',
                ['role' => 1],
                'circle_id = ? AND user_id = ?',
                ['c' => $circleId, 'u' => $ownerId]
            );
        }
        Circle::syncCount($circleId);
    }

    /** 为圈子创建 / 同步一个隐藏板块用于存放帖子 */
    private function ensureForum(int $circleId, string $name, string $slug, string $color): void
    {
        $circle = Circle::find($circleId);
        $existingId = (int)($circle['forum_id'] ?? 0);
        $forum = $existingId > 0 ? Forum::find($existingId) : null;
        $forumSlug = 'circle-' . $slug;
        if (!$forum) {
            $forum = Forum::findBySlug($forumSlug);
        }
        if ($forum) {
            $update = [
                'name' => mb_substr($name, 0, 80),
                'color' => $color,
            ];
            if ((string)($forum['slug'] ?? '') !== $forumSlug) {
                $conflict = Forum::findBySlug($forumSlug);
                if (!$conflict || (int)$conflict['id'] === (int)$forum['id']) {
                    $update['slug'] = $forumSlug;
                }
            }
            Forum::update((int)$forum['id'], $update);
            $forumId = (int)$forum['id'];
        } else {
            $forumId = Forum::create([
                'parent_id' => 0,
                'name' => mb_substr($name, 0, 80),
                'slug' => $forumSlug,
                'description' => '',
                'icon' => '',
                'color' => $color,
                'type' => 2,
                'sort_order' => 999,
                'visible' => 0,
            ]);
        }
        Circle::update($circleId, ['forum_id' => (int)$forumId]);
    }
}
