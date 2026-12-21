<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Core\Settings;
use App\Core\View;
use App\Models\Circle;
use App\Models\Thread;
use App\Services\Stats;

/**
 * 前台圈子（含圈子管理中心）
 *
 * 角色约定：
 *  - 站内管理员（Auth::isAdmin）可管理所有圈子；
 *  - 圈主（circles.owner_id / role=1）可管理全部，含资料、成员、任命管理员、转让、解散；
 *  - 圈子管理员（circle_members.role=2）可审核成员、移除普通成员、管理圈内帖子。
 */
class CircleController extends BaseController
{
    public function index(): string
    {
        $circles = Circle::all();
        $myId = (int)(Auth::id() ?? 0);
        $isSiteAdmin = Auth::isAdmin();
        $canManage = [];
        $myRoles = [];
        if ($myId > 0) {
            $rows = Database::fetchAll(
                'SELECT circle_id, role FROM ' . Database::table('circle_members') . ' WHERE user_id = ?',
                [$myId]
            );
            foreach ($rows as $r) {
                $myRoles[(int)$r['circle_id']] = (int)$r['role'];
            }
        }
        foreach ($circles as $c) {
            $cid = (int)$c['id'];
            $role = $myRoles[$cid] ?? 0;
            $canManage[$cid] = $isSiteAdmin
                || (int)($c['owner_id'] ?? 0) === $myId
                || $role >= 2;
        }
        return $this->render('circle/index', [
            'title' => L('圈子'),
            'circles' => $circles,
            'can_manage_ids' => $canManage,
            'my_id' => $myId,
            'can_create' => $this->canCreate(),
        ]);
    }

    public function createForm(): string
    {
        $this->requireLogin();
        if (!$this->canCreate()) {
            $this->back('当前未开放用户创建圈子');
        }
        return $this->render('circle/create', ['title' => '创建圈子']);
    }

    public function store(): void
    {
        $this->requireLogin();
        if (!$this->canCreate()) {
            $this->back('当前未开放用户创建圈子');
        }
        $name = trim((string)Request::post('name', ''));
        if ($name === '') {
            $this->back('圈子名称不能为空');
        }
        $slug = 'c' . substr(md5($name . microtime(true) . (string)Auth::id()), 0, 8);
        $needAudit = (int)Settings::get('circle_need_audit', 1) === 1 && !Auth::isAdmin();
        $uid = (int)$this->userId();
        $id = Circle::create([
            'name' => mb_substr($name, 0, 80),
            'slug' => $slug,
            'description' => mb_substr(trim((string)Request::post('description', '')), 0, 500),
            'icon' => circle_icon_url(trim((string)Request::post('icon', ''))),
            'color' => trim((string)Request::post('color', '#4D698E')) ?: '#4D698E',
            'owner_id' => $uid,
            'is_open' => 1,
            'status' => $needAudit ? 0 : 1,
            'member_count' => 0,
        ]);
        // 创建者自动成为成员（role=1 表示圈主）
        Database::insert('circle_members', [
            'circle_id' => $id,
            'user_id' => $uid,
            'role' => 1,
            'joined_at' => date('Y-m-d H:i:s'),
        ]);
        // 为圈子创建独立隐藏板块，圈内帖子只落在这里（否则 forum_id=0 会把全站帖子都列出来）
        $forumId = \App\Models\Forum::create([
            'parent_id' => 0,
            'name' => mb_substr($name, 0, 80),
            'slug' => 'circle-' . $slug,
            'description' => '',
            'icon' => '',
            'color' => trim((string)Request::post('color', '#4D698E')) ?: '#4D698E',
            'type' => 2,
            'sort_order' => 999,
            'visible' => 0,
        ]);
        if ($forumId > 0) {
            Circle::update($id, ['forum_id' => (int)$forumId]);
        }
        Circle::syncCount($id);
        if ($needAudit) {
            // 待审核圈子：通知管理员审核
            $creator = $this->user();
            $creatorName = trim((string)($creator['nickname'] ?? '')) !== '' ? (string)$creator['nickname'] : (string)($creator['username'] ?? '');
            \App\Models\Notification::notifyAdmins(
                'audit',
                '有新的圈子待审核',
                '「' . mb_substr($name, 0, 40) . '」 · ' . $creatorName,
                admin_url('circles'),
                $uid
            );
        }
        Session::flash('success', $needAudit ? '圈子已提交，等待管理员审核' : '圈子已创建');
        \redirect('circle/' . $id);
    }

    private function canCreate(): bool
    {
        return Auth::isAdmin() || (Auth::check() && (int)Settings::get('circle_user_create', 0) === 1);
    }

    /** 举报圈子：与主题/说说举报共用同一套原因配置与通知闭环 */
    public function report(int $id): void
    {
        $this->requireLogin();
        $circle = Circle::find($id);
        if (!$circle) {
            $this->fail('圈子不存在或已删除');
        }
        $uid = (int)$this->userId();
        if ((int)($circle['owner_id'] ?? 0) === $uid) {
            $this->fail('不能举报自己创建的圈子');
        }
        $reason = trim((string)Request::post('reason', ''));
        if ($reason === '') {
            $this->fail('请选择举报原因');
        }
        $rid = \App\Models\Report::create($uid, 'circle', $id, $reason, (string)Request::post('detail', ''));
        if ($rid === 0) {
            $this->fail('你已经举报过了，管理员正在处理');
        }
        $this->success(null, '举报已提交，感谢你的反馈');
    }

    public function view(int $id): string
    {
        $circle = Circle::find($id);
        $uid = (int)(Auth::id() ?? 0);
        $isSiteAdmin = Auth::isAdmin();
        $isManager = $circle ? Circle::canManage($id, $uid, $isSiteAdmin) : false;
        if (!$circle || ((int)$circle['status'] !== 1 && !$isManager)) {
            Router::notFound();
            exit;
        }
        // 兼容旧链接 ?edit=1：统一跳到圈子管理中心
        if (Request::get('edit', '') === '1' && $isManager) {
            \redirect('circle/' . $id . '/manage?tab=profile');
        }
        $page = max(1, Request::int('page', 1));
        $perPage = max(5, (int)Settings::get('threads_per_page', 20));
        $circleForumId = (int)($circle['forum_id'] ?? 0);
        $result = $circleForumId > 0
            ? Thread::list([
                'forum_id' => $circleForumId,
                'page' => $page,
                'per_page' => $perPage,
                'order' => 'new',
            ])
            : ['items' => [], 'total' => 0];
        $isMember = $uid > 0 && Circle::isMember($id, $uid);
        return $this->render('circle/view', [
            'title' => (string)$circle['name'],
            'circle' => $circle,
            'threads' => $result['items'],
            'total' => $result['total'],
            'pager' => View::paginate($result['total'], $perPage, $page, url('circle/' . $id)),
            'is_member' => $isMember,
            'members' => Circle::members($id, 24),
            'can_post' => $uid > 0 && ($isMember || Auth::isModerator()),
            'can_manage' => $isManager,
            'current_user' => $uid > 0 ? $this->user() : null,
            'has_pending_request' => $uid > 0 && !$isMember && Circle::hasPendingRequest($id, $uid),
            'pending_count' => $isManager ? Circle::pendingRequestCount($id) : 0,
        ]);
    }

    /* ======================= 圈子管理中心 ======================= */

    /** 校验管理权限：返回 [圈子, 是否圈主/站点管理员, 是否圈子管理员] */
    private function guardManage(int $id): array
    {
        $this->requireLogin();
        $circle = Circle::find($id);
        if (!$circle) {
            Session::flash('error', '圈子不存在');
            \redirect('circles');
        }
        $uid = (int)$this->userId();
        $isOwnerAdmin = (bool)Auth::isAdmin() || (int)($circle['owner_id'] ?? 0) === $uid;
        $role = Circle::roleOf($id, $uid);
        if (!$isOwnerAdmin && $role !== 2) {
            Session::flash('error', '无权管理该圈子');
            \redirect('circle/' . $id);
        }
        return [$circle, $isOwnerAdmin];
    }

    private function manageUrl(int $id, string $tab = 'overview', array $extra = []): string
    {
        $q = http_build_query(array_merge(['tab' => $tab], $extra));
        return 'circle/' . $id . '/manage?' . $q;
    }

    public function manage(int $id): string
    {
        $circle = Circle::find($id);
        if (!$circle) {
            Session::flash('error', '圈子不存在');
            \redirect('circles');
        }
        $this->requireLogin();
        $uid = (int)$this->userId();
        $isSiteAdmin = Auth::isAdmin();
        $isOwnerAdmin = $isSiteAdmin || (int)($circle['owner_id'] ?? 0) === $uid;
        $role = Circle::roleOf($id, $uid);
        if (!$isOwnerAdmin && $role !== 2) {
            Session::flash('error', '无权管理该圈子');
            \redirect('circle/' . $id);
        }
        $tab = (string)Request::get('tab', 'overview');
        if (!in_array($tab, ['overview', 'profile', 'members', 'content'], true)) {
            $tab = 'overview';
        }
        $forumId = (int)($circle['forum_id'] ?? 0);
        $tbl = Database::table('threads');
        $stats = [
            'members' => (int)$circle['member_count'],
            'threads' => $forumId > 0 ? (int)Database::value('SELECT COUNT(*) FROM ' . $tbl . ' WHERE forum_id = ? AND status = 1', [$forumId], 0) : 0,
            'essence' => $forumId > 0 ? (int)Database::value('SELECT COUNT(*) FROM ' . $tbl . ' WHERE forum_id = ? AND status = 1 AND is_essence = 1', [$forumId], 0) : 0,
            'pending_threads' => $forumId > 0 ? (int)Database::value('SELECT COUNT(*) FROM ' . $tbl . ' WHERE forum_id = ? AND status = 0', [$forumId], 0) : 0,
            'requests' => Circle::pendingRequestCount($id),
            'admins' => Circle::adminCount($id),
        ];
        $data = [
            'title' => $circle['name'] . ' · ' . L('圈子管理'),
            'circle' => $circle,
            'tab' => $tab,
            'manage_stats' => $stats,
            'is_owner_admin' => $isOwnerAdmin,
            'my_role' => $role,
            'members' => [],
            'pending_requests' => [],
            'content_threads' => [],
            'content_total' => 0,
            'content_q' => '',
            'pager' => '',
            'recent_threads' => [],
            'recent_members' => [],
        ];
        if ($tab === 'overview') {
            if ($forumId > 0) {
                $data['recent_threads'] = Database::fetchAll(
                    'SELECT id,title,user_id,username,status,is_top,is_essence,is_closed,replies,created_at FROM ' . $tbl
                    . ' WHERE forum_id = ? AND status IN (0,1) ORDER BY is_top DESC, id DESC LIMIT 5',
                    [$forumId]
                );
            }
            $data['recent_members'] = Circle::members($id, 8);
            $data['pending_requests'] = Circle::pendingRequests($id, 5);
        } elseif ($tab === 'members') {
            $data['members'] = Circle::members($id, 500);
            $data['pending_requests'] = Circle::pendingRequests($id, 200);
        } elseif ($tab === 'content') {
            $page = max(1, Request::int('page', 1));
            $perPage = 15;
            $q = trim((string)Request::get('q', ''));
            $where = 'forum_id = ? AND status IN (0,1)';
            $params = [$forumId];
            if ($q !== '') {
                $where .= ' AND title LIKE ?';
                $params[] = '%' . addcslashes($q, '%_\\') . '%';
            }
            $total = $forumId > 0 ? (int)Database::value('SELECT COUNT(*) FROM ' . $tbl . ' WHERE ' . $where, $params, 0) : 0;
            $data['content_threads'] = $forumId > 0 ? Database::fetchAll(
                'SELECT id,title,user_id,username,status,is_top,is_essence,is_closed,replies,views,created_at FROM ' . $tbl
                . ' WHERE ' . $where . ' ORDER BY is_top DESC, id DESC LIMIT ' . (($page - 1) * $perPage) . ',' . $perPage,
                $params
            ) : [];
            $data['content_total'] = $total;
            $data['content_q'] = $q;
            $base = url('circle/' . $id . '/manage?tab=content' . ($q !== '' ? '&q=' . rawurlencode($q) : ''));
            $data['pager'] = View::paginate($total, $perPage, $page, $base);
        }
        return $this->render('circle/manage', $data);
    }

    /** 保存圈子资料（圈主 / 站点管理员） */
    public function manageProfile(int $id): void
    {
        [$circle, $isOwnerAdmin] = $this->guardManage($id);
        if (!$isOwnerAdmin) {
            Session::flash('error', '只有圈主可以修改圈子资料');
            \redirect($this->manageUrl($id, 'profile'));
        }
        $name = trim((string)Request::post('name', ''));
        if ($name === '') {
            Session::flash('error', '圈子名称不能为空');
            \redirect($this->manageUrl($id, 'profile'));
        }
        $data = [
            'name' => mb_substr($name, 0, 80),
            'description' => mb_substr(trim((string)Request::post('description', '')), 0, 5000),
            'icon' => mb_substr(circle_icon_url(trim((string)Request::post('icon', ''))), 0, 500),
            'notice' => mb_substr(trim((string)Request::post('notice', '')), 0, 500),
            'rules' => mb_substr(trim((string)Request::post('rules', '')), 0, 5000),
            'is_open' => Request::bool('is_open') ? 1 : 0,
        ];
        $color = trim((string)Request::post('color', ''));
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            $data['color'] = strtoupper($color);
        }
        Database::update('circles', $data, 'id = ?', ['i' => $id]);
        // 隐藏板块名称/颜色同步，保证板块后台可见一致
        $forumId = (int)($circle['forum_id'] ?? 0);
        if ($forumId > 0) {
            Database::update('forums', [
                'name' => $data['name'],
                'color' => $data['color'] ?? (string)$circle['color'],
            ], 'id = ?', ['i' => $forumId]);
        }
        Session::flash('success', '圈子资料已保存');
        \redirect($this->manageUrl($id, 'profile'));
    }

    /** 任命 / 取消圈子管理员（圈主 / 站点管理员） */
    public function memberRole(int $id): void
    {
        [$circle, $isOwnerAdmin] = $this->guardManage($id);
        $tab = 'members';
        if (!$isOwnerAdmin) {
            Session::flash('error', '只有圈主可以任命管理员');
            \redirect($this->manageUrl($id, $tab));
        }
        $target = Request::int('user_id');
        $role = Request::int('role', 0) >= 2 ? 2 : 0;
        $ok = Circle::setMemberRole($id, $target, $role);
        Session::flash($ok ? 'success' : 'error', $ok
            ? ($role === 2 ? '已设为圈子管理员' : '已取消管理员身份')
            : '操作失败：不能对圈主操作');
        \redirect($this->manageUrl($id, $tab));
    }

    /** 移除成员（圈主 / 圈子管理员） */
    public function removeMember(int $id): void
    {
        [$circle, $isOwnerAdmin] = $this->guardManage($id);
        $target = Request::int('user_id');
        $uid = (int)$this->userId();
        if ($target <= 0 || $target === (int)($circle['owner_id'] ?? 0)) {
            Session::flash('error', '不能移除圈主');
            \redirect($this->manageUrl($id, 'members'));
        }
        if ($target === $uid) {
            Session::flash('error', '不能移除自己');
            \redirect($this->manageUrl($id, 'members'));
        }
        if (!$isOwnerAdmin && Circle::roleOf($id, $target) === 2) {
            Session::flash('error', '只有圈主可以移除管理员');
            \redirect($this->manageUrl($id, 'members'));
        }
        $ok = Circle::removeMember($id, $target);
        Session::flash($ok ? 'success' : 'error', $ok ? '成员已移除' : '移除失败');
        \redirect($this->manageUrl($id, 'members'));
    }

    /** 转让圈主（圈主 / 站点管理员） */
    public function transferOwner(int $id): void
    {
        [$circle, $isOwnerAdmin] = $this->guardManage($id);
        if (!$isOwnerAdmin) {
            Session::flash('error', '只有圈主可以转让圈子');
            \redirect($this->manageUrl($id, 'members'));
        }
        $target = Request::int('user_id');
        $ok = Circle::transferOwner($id, $target);
        Session::flash($ok ? 'success' : 'error', $ok ? '已转让圈主，你已成为圈子管理员' : '转让失败：目标必须是圈内成员');
        \redirect($this->manageUrl($id, 'members'));
    }

    /** 审核通过加入申请（圈主 / 圈子管理员） */
    public function approveRequest(int $id): void
    {
        [$circle, $isOwnerAdmin] = $this->guardManage($id);
        $rid = Request::int('request_id');
        $userId = Circle::approveRequest($id, $rid, (int)$this->userId());
        if ($userId === null) {
            Session::flash('error', '申请不存在或已处理');
        } else {
            // 站内通知申请人
            try {
                \App\Models\Notification::send($userId, 'circle', '你的入圈申请已通过', '「' . $circle['name'] . '」已同意你的加入申请', 'circle/' . $id, (int)$this->userId());
            } catch (\Throwable $e) {
            }
            Session::flash('success', '已通过加入申请');
        }
        \redirect($this->manageUrl($id, (string)Request::post('from', 'members') === 'overview' ? 'overview' : 'members'));
    }

    /** 拒绝加入申请（圈主 / 圈子管理员） */
    public function rejectRequest(int $id): void
    {
        [$circle, $isOwnerAdmin] = $this->guardManage($id);
        $rid = Request::int('request_id');
        $ok = Circle::rejectRequest($id, $rid, (int)$this->userId());
        Session::flash($ok ? 'success' : 'error', $ok ? '已拒绝该申请' : '申请不存在或已处理');
        \redirect($this->manageUrl($id, (string)Request::post('from', 'members') === 'overview' ? 'overview' : 'members'));
    }

    /** 圈内帖子管理：审核 / 置顶 / 精华 / 锁定 / 删除 */
    public function manageThread(int $id): void
    {
        [$circle, $isOwnerAdmin] = $this->guardManage($id);
        $tid = Request::int('thread_id');
        $action = (string)Request::post('action', '');
        $thread = $tid > 0 ? Thread::find($tid) : null;
        $back = $this->manageUrl($id, 'content');
        $from = (string)Request::post('from', '');
        if ($from === 'overview') {
            $back = $this->manageUrl($id, 'overview');
        }
        if (!$thread || (int)$thread['forum_id'] !== (int)($circle['forum_id'] ?? 0) || (int)$thread['status'] === 2) {
            Session::flash('error', '帖子不存在或不属于该圈子');
            \redirect($back);
        }
        $done = true;
        $msg = '操作成功';
        switch ($action) {
            case 'approve':
                Thread::update($tid, ['status' => 1]);
                $msg = '已通过审核';
                break;
            case 'essence':
                Thread::update($tid, ['is_essence' => 1]);
                $msg = '已设为精华';
                break;
            case 'unessence':
                Thread::update($tid, ['is_essence' => 0]);
                $msg = '已取消精华';
                break;
            case 'top':
                Thread::setTop($tid, 1, 0);
                $msg = '已置顶';
                break;
            case 'untop':
                Thread::setTop($tid, 0, 0);
                $msg = '已取消置顶';
                break;
            case 'lock':
                Thread::update($tid, ['is_closed' => 1]);
                $msg = '已锁定，成员不能再回复';
                break;
            case 'unlock':
                Thread::update($tid, ['is_closed' => 0]);
                $msg = '已解除锁定';
                break;
            case 'delete':
                Thread::softDelete($tid);
                $msg = '帖子已移入回收站';
                break;
            default:
                $done = false;
                $msg = '未知操作';
        }
        if ($done) {
            Stats::clearCache();
            \App\Models\Forum::syncStats((int)($circle['forum_id'] ?? 0));
            // 审核 / 下架结果通知作者，避免帖子无声消失或迟迟不出现
            $authorId = (int)$thread['user_id'];
            $tLink = url('thread/' . $tid);
            $tTitle = mb_substr((string)$thread['title'], 0, 50);
            if ($action === 'approve' && $authorId !== (int)$this->userId()) {
                \App\Models\Notification::safe($authorId, 'circle', '你的帖子已通过审核', '「' . $tTitle . '」已在圈子「' . (string)$circle['name'] . '」显示', $tLink);
            } elseif ($action === 'delete' && $authorId !== (int)$this->userId()) {
                \App\Models\Notification::safe($authorId, 'circle', '你的帖子已被删除', '「' . $tTitle . '」被圈子管理员删除', 'circle/' . $id);
            } elseif ($action === 'essence' && $authorId !== (int)$this->userId()) {
                \App\Models\Notification::safe($authorId, 'circle', '你的帖子被设为精华', '「' . $tTitle . '」被圈子管理员设为精华', $tLink);
            }
        }
        Session::flash($done ? 'success' : 'error', $msg);
        \redirect($back);
    }

    /** 圈主 / 站点管理员解散圈子 */
    public function dissolve(int $id): void
    {
        [$circle, $isOwnerAdmin] = $this->guardManage($id);
        if (!$isOwnerAdmin) {
            Session::flash('error', '只有圈主可以解散圈子');
            \redirect($this->manageUrl($id, 'profile'));
        }
        Circle::dissolve($id);
        Session::flash('success', '圈子已解散');
        \redirect('circles');
    }

    /* ======================= 加入 / 退出 / 发帖 ======================= */

    public function join(int $id): void
    {
        $this->requireLogin();
        $circle = Circle::find($id);
        if (!$circle) {
            Session::flash('error', '圈子不存在');
            \redirect('circles');
        }
        $uid = (int)$this->userId();
        if (Circle::isMember($id, $uid)) {
            Session::flash('success', '你已经是圈子成员');
            \redirect('circle/' . $id);
        }
        if ((int)$circle['is_open'] === 1) {
            $ok = Circle::join($id, $uid);
            Session::flash($ok ? 'success' : 'error', $ok ? '已加入圈子' : '加入失败');
        } else {
            $ok = Circle::requestJoin($id, $uid, (string)Request::post('note', ''));
            Session::flash($ok ? 'success' : 'error', $ok ? '入圈申请已提交，等待圈主审核' : '申请失败');
        }
        \redirect('circle/' . $id);
    }

    public function leave(int $id): void
    {
        $this->requireLogin();
        $ok = Circle::leave($id, (int)$this->userId());
        Session::flash($ok ? 'success' : 'error', $ok ? '已退出圈子' : '退出失败');
        \redirect('circle/' . $id);
    }

    public function postForm(int $id): string
    {
        $this->requireLogin();
        $circle = Circle::find($id);
        if (!$circle || (int)$circle['status'] !== 1) {
            Router::notFound();
            exit;
        }
        $uid = (int)$this->userId();
        if (!Circle::isMember($id, $uid) && !Auth::isModerator()) {
            $this->back('请先加入圈子再发帖');
        }
        return $this->render('circle/post', [
            'title' => '在「' . $circle['name'] . '」发帖',
            'circle' => $circle,
        ]);
    }

    public function storePost(int $id): void
    {
        $this->requireLogin();
        $circle = Circle::find($id);
        if (!$circle || (int)$circle['status'] !== 1) {
            $this->back('圈子不存在');
        }
        $uid = (int)$this->userId();
        if (!Circle::isMember($id, $uid) && !Auth::isModerator()) {
            $this->back('请先加入圈子再发帖');
        }
        $title = trim((string)Request::post('title', ''));
        $raw = trim((string)Request::post('content', ''));
        if (mb_strlen($title) < 2 || mb_strlen($title) > 100) {
            $this->back('标题长度需在 2 - 100 字之间');
        }
        // 高级模式提交的是 HTML，简洁模式是纯文本，统一走内容处理（清洗 / 替换敏感词 / 提取纯文本）
        [$html, $body] = \App\Services\Content::process($raw, 'rich');
        $body = trim((string)$body);
        if (mb_strlen($body) < 2) {
            $this->back('内容太短了');
        }
        $status = (int)Settings::get('thread_audit', 0) ? 0 : 1;
        $tid = Thread::create([
            'forum_id' => (int)$circle['forum_id'],
            'user_id' => $uid,
            'username' => (string)($this->user()['username'] ?? ''),
            'title' => $title,
            'content' => $html,
            'content_text' => $body,
            'status' => $status,
            'last_reply_user' => (string)($this->user()['username'] ?? ''),
            'last_reply_user_id' => $uid,
        ]);
        Stats::clearCache();
        if ($status === 1) {
            \App\Services\Content::mentions($body, $uid, 'thread', $tid, url('thread/' . $tid));
        } else {
            // 待审核圈子帖子：通知圈主 / 圈子管理员以及站点管理员
            $poster = $this->user();
            $posterName = trim((string)($poster['nickname'] ?? '')) !== '' ? (string)$poster['nickname'] : (string)($poster['username'] ?? '');
            Circle::notifyManagers(
                $id,
                '有新的圈子帖子待审核',
                '「' . mb_substr($title, 0, 50) . '」 · ' . $posterName,
                'circle/' . $id . '/manage?tab=content',
                $uid
            );
            \App\Models\Notification::notifyAdmins(
                'audit',
                '有新的圈子帖子待审核',
                '「' . mb_substr($title, 0, 50) . '」 · 圈子「' . (string)$circle['name'] . '」 · ' . $posterName,
                admin_url('circles/threads/' . $id),
                $uid
            );
        }
        Session::flash('success', $status === 0 ? '发布成功，等待审核' : '发布成功');
        \redirect('thread/' . $tid);
    }
}
