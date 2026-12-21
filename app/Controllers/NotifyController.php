<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\View;
use App\Models\Notification;
use App\Models\Tag;
use App\Models\Thread;
use App\Models\User;
use App\Services\Stats;

class NotifyController extends BaseController
{
    public function index(): string
    {
        $this->requireLogin();
        $uid = $this->userId();
        $page = max(1, Request::int('page', 1));
        $filter = (string)Request::get('filter', 'all');
        $result = Notification::list($uid, $page, 20, $filter === 'unread' ? true : null);
        return $this->render('notification/index', [
            'title' => '通知',
            'items' => $result['items'],
            'total' => $result['total'],
            'filter' => $filter,
            // 实时轮询基线签名：首页列表未被改动时不重复下发 HTML
            'sig' => Notification::stateSignature($uid, $filter === 'unread' ? 'unread' : 'all', 20),
            'pager' => View::paginate($result['total'], 20, $page, url('notifications?filter=' . $filter)),
            'stats_site' => Stats::forum(),
            'hot_tags' => Tag::hot(15),
            'new_users' => User::newest(8),
            'latest_threads' => Thread::latest(8),
        ]);
    }

    public function readAll(): void
    {
        $this->requireLogin();
        Notification::markRead($this->userId());
        $this->success(null, '已全部标记为已读');
    }

    public function read(int $id): void
    {
        $this->requireLogin();
        Notification::markRead($this->userId(), $id);
        $this->success(null, '已读');
    }

    /**
     * 点击通知查看：先标为已读，再跳转到通知目标地址。
     * 下拉菜单 / 通知中心 / 管理后台通知都走这里，避免“点开看过了红点还在”。
     */
    public function open(int $id): void
    {
        $this->requireLogin();
        $uid = $this->userId();
        $row = Notification::findForUser($uid, $id);
        if (!$row) {
            redirect(url('notifications'));
        }
        if ((int)$row['is_read'] === 0) {
            Notification::markRead($uid, $id);
        }
        redirect($this->safeTarget((string)($row['link'] ?? '')));
    }

    /**
     * 仅允许跳转站内地址，防止通知链接被写入外部地址造成开放重定向
     */
    private function safeTarget(string $link): string
    {
        $link = trim($link);
        if ($link === '') {
            return url('notifications');
        }
        $host = parse_url($link, PHP_URL_HOST);
        if ($host !== null && $host !== '') {
            $scheme = strtolower((string)(parse_url($link, PHP_URL_SCHEME) ?? ''));
            $siteHost = (string)(parse_url(site_base(), PHP_URL_HOST) ?? '');
            if (in_array($scheme, ['http', 'https'], true)
                && $siteHost !== ''
                && strcasecmp((string)$host, $siteHost) === 0
            ) {
                return $link;
            }
            return url('notifications');
        }
        // 站内绝对路径；禁止 //evil.com 这种协议相对地址
        if (str_starts_with($link, '/') && !str_starts_with($link, '//')) {
            return rtrim(site_base(), '/') . $link;
        }
        if (str_starts_with($link, '//')) {
            return url('notifications');
        }
        return url($link);
    }

    public function delete(int $id): void
    {
        $this->requireLogin();
        Notification::delete($this->userId(), $id);
        $this->success(null, '已删除');
    }

    public function count(): void
    {
        $uid = $this->userId();
        $this->success([
            'notifications' => $uid ? Notification::unreadCount($uid) : 0,
            'messages' => $uid ? \App\Models\Message::unreadTotal($uid) : 0,
        ]);
    }

    public static function typeIcon(string $type): string
    {
        $icons = [
            'system' => 'bell', 'like' => 'thumbs-up', 'reply' => 'comment', 'mention' => 'reply',
            'pm' => 'mail', 'audit' => 'shield', 'level' => 'star', 'checkin' => 'calendar',
            'follow' => 'user', 'friend' => 'user', 'recommend' => 'star', 'say' => 'comment', 'guestbook' => 'comment',
            // 圈子 / 群聊 / 勋章 / 账号安全 / 交易 / 举报
            'circle' => 'globe', 'group' => 'mail', 'medal' => 'star',
            'security' => 'shield', 'purchase' => 'package', 'report' => 'flag', 'wiki' => 'edit',
            'friend_link' => 'link', 'rank' => 'star',
        ];
        return cb_icon($icons[$type] ?? 'bell');
    }
}
