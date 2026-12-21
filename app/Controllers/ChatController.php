<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Security;
use App\Core\Settings;
use App\Models\ChatGroup;
use App\Models\Lan;
use App\Models\Message;
use App\Models\Tag;
use App\Models\Thread;
use App\Models\User;
use App\Services\Stats;

/**
 * 聊天：单聊（原私信）+ 群聊 + 附近的人
 * 消息采用轮询拉取（零依赖，不引入 WebSocket / 长连接）
 */
class ChatController extends BaseController
{
    /* ==================== 页面 ==================== */

    public function index(): string
    {
        $this->requireLogin();
        $uid = $this->userId();
        $ip = client_ip();
        Lan::touchIp($uid, $ip);

        $with = Request::int('user');
        $groupId = Request::int('group');

        return $this->render('chat/index', [
            'title' => '聊天',
            'conversations' => Message::conversations($uid),
            'with' => $with > 0 ? User::find($with) : null,
            'messages' => $with > 0 ? Message::thread($uid, $with) : [],
            'groups' => ChatGroup::myGroups($uid),
            'group' => $groupId > 0 && ChatGroup::isMember($groupId, $uid) ? ChatGroup::find($groupId) : null,
            'group_messages' => [],
            'group_members' => [],
            'nearby' => Lan::nearby($uid, $ip),
            'open_groups' => Lan::openGroups($uid),
            'pending_groups' => ChatGroup::pendingGroupIds($uid),
            'my_ip' => $ip,
            'my_segment' => Lan::segment($ip),
            'discover_on' => Lan::discoverOn($uid),
            'lan_enable' => Lan::enabled(),
            'poll_interval' => max(2000, (int)Settings::get('chat_poll_interval', 5000)),
            'hide_sidebar' => true,
            'stats_site' => Stats::forum(),
            'hot_tags' => Tag::hot(15),
            'new_users' => User::newest(8),
            'latest_threads' => Thread::latest(8),
        ]);
    }

    /**
     * 群聊会话页
     */
    public function group(int $id): string
    {
        $this->requireLogin();
        $uid = $this->userId();
        $group = ChatGroup::find($id);
        if (!$group) {
            $this->fail('群不存在');
        }
        // 非成员：不直接弹回会话列表，改为显示群资料预览页（可查看公告并申请加入）
        if (!ChatGroup::isMember($id, $uid)) {
            $owner = User::find((int)$group['owner_id']);
            return $this->render('chat/group_preview', [
                'title' => '群聊 · ' . (string)$group['name'],
                'group' => $group,
                'owner' => $owner,
                'req_status' => ChatGroup::requestStatus($id, $uid),
                'hide_sidebar' => true,
            ]);
        }
        ChatGroup::markRead($id, $uid);
        $ip = client_ip();
        Lan::touchIp($uid, $ip);

        return $this->render('chat/index', [
            'title' => '聊天 · ' . (string)$group['name'],
            'conversations' => Message::conversations($uid),
            'with' => null,
            'messages' => [],
            'groups' => ChatGroup::myGroups($uid),
            'group' => $group,
            'group_messages' => ChatGroup::messages($id, 0, 100),
            'group_members' => ChatGroup::members($id),
            'is_owner' => (int)$group['owner_id'] === $uid,
            'pending_requests' => (int)$group['owner_id'] === $uid ? ChatGroup::pendingCount($id) : 0,
            'nearby' => Lan::nearby($uid, $ip),
            'open_groups' => Lan::openGroups($uid),
            'pending_groups' => ChatGroup::pendingGroupIds($uid),
            'my_ip' => $ip,
            'my_segment' => Lan::segment($ip),
            'discover_on' => Lan::discoverOn($uid),
            'lan_enable' => Lan::enabled(),
            'poll_interval' => max(2000, (int)Settings::get('chat_poll_interval', 5000)),
            'hide_sidebar' => true,
            'stats_site' => Stats::forum(),
            'hot_tags' => Tag::hot(15),
            'new_users' => User::newest(8),
            'latest_threads' => Thread::latest(8),
        ]);
    }

    /* ==================== 动作 ==================== */

    /**
     * 发送消息：单聊（to_id）或群聊（group_id）
     */
    public function send(): void
    {
        $this->requireLogin();
        $uid = $this->userId();
        $content = trim(Security::text((string)Request::post('content', ''), 2000));
        if ($content === '') {
            $this->fail('消息不能为空');
        }
        // 违禁词前置拦截：与发帖共用同一词库，命中即拒绝发送并累计命中统计
        if (\App\Models\Forbidden::enabled()) {
            $hits = \App\Models\Forbidden::check($content);
            if ($hits) {
                \App\Models\Forbidden::countHits($hits);
                $this->fail('消息包含违禁内容，请修改后再发送');
            }
        }

        $groupId = Request::int('group_id');
        if ($groupId > 0) {
            if (!ChatGroup::isMember($groupId, $uid)) {
                $this->fail('你不是该群成员');
            }
            if (!(int)Settings::get('chat_enable', 1)) {
                $this->fail('聊天功能已关闭');
            }
            $id = ChatGroup::send($groupId, $uid, $content);
            if (!$id) {
                $this->fail('发送失败');
            }
            ChatGroup::markRead($groupId, $uid);
            $this->success(['id' => $id, 'scope' => 'group', 'group_id' => $groupId], '已发送');
        }

        $toId = Request::int('to_id');
        if ($toId <= 0) {
            $this->fail('参数不完整');
        }
        if ($toId === $uid) {
            $this->fail('不能给自己发消息');
        }
        if (!User::find($toId)) {
            $this->fail('用户不存在');
        }
        $id = Message::send($uid, $toId, $content);
        if (!$id) {
            $this->fail('发送失败，对方可能已屏蔽你');
        }
        $this->success(['id' => $id, 'scope' => 'pm', 'to_id' => $toId], '已发送');
    }

    /**
     * 建群
     */
    public function createGroup(): void
    {
        $this->requireLogin();
        if (!(int)Settings::get('chat_enable', 1)) {
            $this->fail('聊天功能已关闭');
        }
        $uid = $this->userId();
        $name = trim(Security::text((string)Request::post('name', ''), 60));
        if ($name === '') {
            $this->fail('请填写群名称');
        }
        $notice = trim(Security::text((string)Request::post('notice', ''), 255));
        $isOpen = Request::bool('is_open') ? 1 : 0;

        $mine = ChatGroup::myGroups($uid);
        if (count($mine) >= max(1, (int)Settings::get('chat_group_max', 30))) {
            $this->fail('你创建的群已达上限');
        }
        $gid = ChatGroup::create($uid, $name, $notice, $isOpen);
        if (!$gid) {
            $this->fail('创建失败');
        }
        $this->success(['id' => $gid, 'url' => url('chat/group/' . $gid)], '群聊已创建');
    }

    public function joinGroup(int $id): void
    {
        $this->requireLogin();
        $uid = $this->userId();
        $group = ChatGroup::find($id);
        if (!$group) {
            $this->fail('群不存在');
        }
        if (ChatGroup::isMember($id, $uid)) {
            $this->success(['id' => $id, 'url' => url('chat/group/' . $id)], '你已在群里');
        }
        if (!(int)$group['is_open']) {
            $this->fail('该群未公开，无法直接加入');
        }
        if (!ChatGroup::request($id, $uid)) {
            $this->fail('申请失败');
        }
        \App\Models\Notification::send(
            (int)$group['owner_id'],
            'group',
            '群申请',
            (string)(\App\Core\Auth::user()['nickname'] ?? '') . ' 申请加入群聊「' . (string)$group['name'] . '」',
            url('chat/group/' . $id),
            $uid
        );
        $this->success(['pending' => 1], '已提交申请，等待群主同意');
    }

    public function leaveGroup(int $id): void
    {
        $this->requireLogin();
        $uid = $this->userId();
        $group = ChatGroup::find($id);
        if ($group && (int)$group['owner_id'] === $uid) {
            $this->fail('群主不能退群，请先转让或解散');
        }
        ChatGroup::removeMember($id, $uid);
        ChatGroup::clearRequest($id, $uid);
        $this->success([], '已退出群聊');
    }

    public function invite(int $id): void
    {
        $this->requireLogin();
        $uid = $this->userId();
        if (!ChatGroup::isMember($id, $uid)) {
            $this->fail('你不是该群成员');
        }
        $target = Request::int('user_id');
        if ($target <= 0 || !User::find($target)) {
            $this->fail('用户不存在');
        }
        if (!ChatGroup::addMember($id, $target)) {
            $this->fail('对方已在群里');
        }
        // 通知被邀请人（否则对方只有在群列表里才会发现被拉进群）
        $group = ChatGroup::find($id);
        $inviter = $this->user();
        $inviterName = trim((string)($inviter['nickname'] ?? '')) !== ''
            ? (string)$inviter['nickname']
            : (string)($inviter['username'] ?? '');
        \App\Models\Notification::safe(
            $target,
            'group',
            '你被邀请加入群聊',
            $inviterName . ' 邀请你加入群聊「' . (string)($group['name'] ?? '') . '」',
            url('chat/group/' . $id),
            $uid
        );
        $this->success([], '已邀请');
    }

    /**
     * 切换「允许附近的人发现我」
     */
    /** 群主处理加入申请 */
    public function handleRequest(int $id): void
    {
        $this->requireLogin();
        $uid = $this->userId();
        $approve = Request::post('approve', '1') === '1';
        if (!ChatGroup::handleRequest($id, $approve, $uid)) {
            $this->fail('操作失败或没有权限');
        }
        $this->success([], $approve ? '已通过申请' : '已拒绝申请');
    }

    /** 群主查看待处理申请 */
    public function requests(int $id): void
    {
        $this->requireLogin();
        $uid = $this->userId();
        $group = ChatGroup::find($id);
        if (!$group || (int)$group['owner_id'] !== $uid) {
            $this->fail('只有群主可以查看申请');
        }
        $rows = ChatGroup::pendingRequests($id);
        $list = [];
        foreach ($rows as $r) {
            $list[] = [
                'id' => (int)$r['id'],
                'user_id' => (int)$r['user_id'],
                'username' => (string)($r['nickname'] ?: $r['username']),
                'url' => url('user/' . (int)$r['user_id']),
                'time' => (string)$r['created_at'],
            ];
        }
        $this->success($list);
    }

    public function toggleDiscover(): void
    {
        $this->requireLogin();
        $uid = $this->userId();
        $on = Request::bool('on');
        Lan::setDiscover($uid, $on);
        $this->success(['on' => $on], $on ? '已开启：附近的人可以发现你' : '已关闭：附近的人看不到你');
    }

    /**
     * 举报聊天消息：私信（pm）或群消息（group_message）
     * POST /chat/report
     */
    public function report(): void
    {
        $this->requireLogin();
        $uid = $this->userId();
        $type = (string)Request::post('type', '');
        $messageId = Request::int('id');
        $reason = trim(Security::text((string)Request::post('reason', ''), 100));
        if ($reason === '') {
            $reason = '违规内容';
        }
        $detail = trim(Security::text((string)Request::post('detail', ''), 500));

        if ($type === 'pm') {
            $m = \App\Models\Message::find($messageId);
            if (!$m || ((int)$m['from_id'] !== $uid && (int)$m['to_id'] !== $uid)) {
                $this->fail('消息不存在或无权举报');
            }
            // 不能举报自己发的消息
            if ((int)$m['from_id'] === $uid) {
                $this->fail('不能举报自己发送的消息');
            }
        } elseif ($type === 'group_message') {
            $m = \App\Models\ChatGroup::findMessage($messageId);
            if (!$m || !\App\Models\ChatGroup::isMember((int)$m['group_id'], $uid)) {
                $this->fail('消息不存在或无权举报');
            }
            if ((int)$m['user_id'] === $uid) {
                $this->fail('不能举报自己发送的消息');
            }
        } else {
            $this->fail('举报类型无效');
        }

        \App\Models\Report::create($uid, $type, $messageId, $reason, $detail);
        $this->success(null, '举报已提交，感谢你的反馈');
    }

    /**
     * 撤回消息：POST /chat/recall（scope=pm|group, id）
     * 仅发送者本人、发送 2 分钟内可撤回
     */
    public function recall(): void
    {
        $this->requireLogin();
        $uid = $this->userId();
        $id = Request::int('id');
        $scope = (string)Request::post('scope', 'pm');
        if ($id <= 0) {
            $this->fail('参数错误');
        }
        if ($scope === 'group') {
            $m = ChatGroup::findMessage($id);
            if (!$m || !ChatGroup::isMember((int)$m['group_id'], $uid)) {
                $this->fail('消息不存在或无权操作');
            }
            [$ok, $msg] = ChatGroup::recall($id, $uid);
        } else {
            $m = Message::find($id);
            if (!$m || ((int)$m['from_id'] !== $uid && (int)$m['to_id'] !== $uid)) {
                $this->fail('消息不存在或无权操作');
            }
            [$ok, $msg] = Message::recall($id, $uid);
        }
        if (!$ok) {
            $this->fail($msg);
        }
        $this->success(['id' => $id, 'recalled' => true], $msg);
    }

    /**
     * 删除消息：POST /chat/delete（scope=pm|group, id）
     * 私聊：仅发送者本人可删自己的消息；群聊：本人可删自己的，群主可删任意群消息
     */
    public function deleteMessage(): void
    {
        $this->requireLogin();
        $uid = $this->userId();
        $id = Request::int('id');
        $scope = (string)Request::post('scope', 'pm');
        if ($id <= 0) {
            $this->fail('参数错误');
        }
        if ($scope === 'group') {
            $m = ChatGroup::findMessage($id);
            if (!$m || !ChatGroup::isMember((int)$m['group_id'], $uid)) {
                $this->fail('消息不存在或无权操作');
            }
            [$ok, $msg] = ChatGroup::deleteMessage($id, $uid);
        } else {
            $m = Message::find($id);
            if (!$m || ((int)$m['from_id'] !== $uid && (int)$m['to_id'] !== $uid)) {
                $this->fail('消息不存在或无权操作');
            }
            [$ok, $msg] = Message::deleteOwn($id, $uid);
        }
        if (!$ok) {
            $this->fail($msg);
        }
        $this->success(['id' => $id, 'deleted' => true], $msg);
    }

    /* ==================== 轮询接口 ==================== */

    /**
     * GET /api/chat/poll?scope=pm|group&id=&after=
     * 返回 after 之后的新消息 + 当前未读总数
     */
    public function poll(): void
    {
        $this->requireLogin();
        $uid = $this->userId();
        $scope = (string)Request::get('scope', 'pm');
        $id = Request::int('id');
        $after = Request::int('after');

        $messages = [];
        if ($scope === 'group' && $id > 0 && ChatGroup::isMember($id, $uid)) {
            $messages = ChatGroup::messages($id, $after, 100);
            ChatGroup::markRead($id, $uid);
        } elseif ($scope === 'pm' && $id > 0) {
            $all = Message::thread($uid, $id, 100);
            foreach ($all as $m) {
                if ((int)$m['id'] > $after) {
                    $messages[] = $m;
                }
            }
        }

        // 轮询返回的新消息直接交给前端拼 <img src="avatar">，这里必须把数据库头像值
        // （202612/xxx.png 这样的相对路径）转成完整 URL，否则轮询新消息头像会 404 裂图，
        // 只有刷新后由 PHP 端 avatar_url() 拼好才正常显示。
        $pmAvatars = [];
        $pmSenders = [];
        $me = null;
        $other = null;
        if ($scope === 'pm') {
            $me = Auth::user();
            $other = $id > 0 ? User::find($id) : null;
            $pmAvatars[(int)$uid] = avatar_url($me ?? ['avatar' => '']);
            $pmAvatars[(int)$id] = avatar_url($other ?? ['avatar' => '']);
            // 轮询渲染新消息时需要发送者昵称 / 用户名与用户 id（点击进入个人资料页）
            $pmSenders[(int)$uid] = $me ?? [];
            $pmSenders[(int)$id] = $other ?? [];
        }
        foreach ($messages as &$m) {
            if (!is_array($m)) {
                continue;
            }
            if ($scope === 'pm') {
                $senderId = (int)($m['from_id'] ?? 0);
                // private_messages 表本身没有 avatar 列，按发送者补全（不能回落到当前登录用户）
                $m['avatar'] = $pmAvatars[$senderId] ?? avatar_url(['avatar' => '']);
                $sender = $pmSenders[$senderId] ?? ($senderId > 0 ? (User::find($senderId) ?? []) : []);
                $m['user_id'] = $senderId;
                $m['username'] = (string)($sender['username'] ?? '');
                $m['nickname'] = (string)($sender['nickname'] ?? '');
            } else {
                $m['avatar'] = avatar_url(['avatar' => $m['avatar'] ?? '']);
            }
            // 是否仍处于可撤回窗口（本人消息、未撤回未删除、2 分钟内）
            $sender = (int)($m['from_id'] ?? $m['user_id'] ?? 0);
            $m['can_recall'] = empty($m['recalled_at'])
                && $sender === $uid
                && (time() - (int)strtotime((string)($m['created_at'] ?? '')) <= 120);
        }
        unset($m);

        // 已撤回 / 已删除的消息状态：轮询时同步给当前页面，实时更新对方界面
        $state = ['deleted_ids' => [], 'recalled_ids' => []];
        if ($scope === 'group' && $id > 0 && ChatGroup::isMember($id, $uid)) {
            $state = ChatGroup::stateChanges($id);
        } elseif ($scope === 'pm' && $id > 0) {
            $state = Message::stateChanges($uid, $id);
        }

        $this->success([
            'messages' => array_values($messages),
            'unread_pm' => Message::unreadTotal($uid),
            'unread_group' => ChatGroup::unreadTotal($uid),
            'server_time' => date('Y-m-d H:i:s'),
            'deleted_ids' => $state['deleted_ids'],
            'recalled_ids' => $state['recalled_ids'],
        ]);
    }
}
