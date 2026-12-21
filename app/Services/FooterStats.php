<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Settings;

/**
 * 双栏页脚上方的统计 / 友情链接面板
 */
class FooterStats
{
    /** 友情链接面板数据（已通过审核的友链） */
    public static function links(): array
    {
        return FriendLinks::links();
    }

    /** 论坛统计：帖子 / 会员 / 最新会员等 */
    public static function stats(): array
    {
        $stats = Stats::forum();
        $newest = Database::fetch(
            'SELECT id, username, nickname FROM ' . Database::table('users') . ' WHERE status = 1 ORDER BY id DESC LIMIT 1'
        );
        return [
            'threads' => (int)($stats['threads'] ?? 0),
            'posts' => (int)($stats['posts'] ?? 0),
            'users' => (int)($stats['users'] ?? 0),
            'today_threads' => (int)($stats['today_threads'] ?? 0),
            'today_posts' => (int)($stats['today_posts'] ?? 0),
            'today_users' => (int)($stats['today_users'] ?? 0),
            'newest' => $newest ? ['id' => (int)$newest['id'], 'name' => (string)($newest['nickname'] ?: $newest['username'])] : null,
        ];
    }
}
