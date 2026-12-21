<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Cache;
use App\Core\Database;
use App\Core\Settings;

/**
 * 用户排行榜
 *
 * 榜单直接基于 users 表已有的统计字段计算，不新增业务表、不改写发帖/回帖主流程：
 * 主题数 / 回复数 / 获赞数 / 签到天数 / 经验 / 金币。
 * 综合分权重、榜单开关、展示条数、屏蔽管理员与排除名单全部由后台「用户管理 → 排行榜」配置。
 */
class Leaderboard
{
    /** 榜单维度：key => [名称, 数值单位] */
    public const TABS = [
        'overall' => ['label' => '综合榜', 'unit' => '活跃指数'],
        'threads' => ['label' => '发帖榜', 'unit' => '主题'],
        'posts' => ['label' => '回复榜', 'unit' => '回复'],
        'likes' => ['label' => '人气榜', 'unit' => '获赞'],
        'checkin' => ['label' => '签到榜', 'unit' => '签到天'],
        'money' => ['label' => '财富榜', 'unit' => '金币'],
    ];

    public const DEFAULT_TABS = 'overall,threads,posts,likes,checkin,money';

    /** 后台配置（全部走 Settings，改完 Cache::flush() 立即生效） */
    public static function settings(): array
    {
        $def = Settings::$defaults;
        return [
            'enable' => (int)Settings::get('leaderboard_enable', $def['leaderboard_enable'] ?? 1) === 1,
            'tabs' => self::enabledTabs(),
            'limit' => max(10, min(100, (int)Settings::get('leaderboard_limit', $def['leaderboard_limit'] ?? 50))),
            'weights' => self::weights(),
            'hide_admin' => (int)Settings::get('leaderboard_hide_admin', $def['leaderboard_hide_admin'] ?? 1) === 1,
            'exclude' => self::excludedIds(),
            'sidebar' => (int)Settings::get('leaderboard_sidebar', $def['leaderboard_sidebar'] ?? 1) === 1,
        ];
    }

    public static function enabledTabs(): array
    {
        // 默认值取自 Settings::defaults，避免配置源与代码里各写一份导致后台改了没效果
        $default = (string)(Settings::$defaults['leaderboard_tabs'] ?? self::DEFAULT_TABS);
        $raw = trim((string)Settings::get('leaderboard_tabs', $default));
        $valid = array_keys(self::TABS);
        $keys = array_values(array_intersect(array_values(array_filter(array_map('trim', explode(',', $raw)))), $valid));
        if (!$keys) {
            $keys = array_values(array_intersect(array_values(array_filter(array_map('trim', explode(',', $default)))), $valid));
        }
        return $keys ?: ['overall'];
    }

    public static function weights(): array
    {
        $def = Settings::$defaults;
        $out = [];
        foreach (['threads', 'posts', 'likes', 'checkin', 'exp'] as $key) {
            $k = 'leaderboard_w_' . $key;
            $out[$key] = max(0, (float)Settings::get($k, $def[$k] ?? 0));
        }
        return $out;
    }

    /** 前台展示的综合分公式（跟后台权重实时一致，禁止写死） */
    public static function formula(array $weights = []): string
    {
        $w = $weights ?: self::weights();
        $labels = [
            'threads' => '主题', 'posts' => '回复', 'likes' => '获赞',
            'checkin' => '签到', 'exp' => '经验',
        ];
        $parts = [];
        foreach ($labels as $key => $label) {
            $v = (float)($w[$key] ?? 0);
            if ($v <= 0) {
                continue;
            }
            $num = (floor($v) === $v) ? (string)(int)$v : rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
            $parts[] = $label . '×' . $num;
        }
        return $parts ? implode(' + ', $parts) : '（后台未设置权重）';
    }

    public static function excludedIds(): array
    {
        $raw = (string)Settings::get('leaderboard_exclude', '');
        $ids = array_filter(array_map('intval', preg_split('/[,\s]+/', $raw) ?: []));
        return array_values(array_unique($ids));
    }

    /**
     * 榜单规则说明：严格跟随后台配置生成，禁止在模板写死。
     * 管理员是否参与、是否有排除名单都据实描述。
     */
    public static function ruleTip(array $cfg = []): string
    {
        $cfg = $cfg ?: self::settings();
        $parts = ['数据每 5 分钟更新一次'];
        if (!empty($cfg['hide_admin'])) {
            $parts[] = '管理员不参与排行';
        } else {
            $parts[] = '管理员也参与排行';
        }
        if (!empty($cfg['exclude'])) {
            $parts[] = '已排除成员不参与排行';
        }
        return implode('；', $parts) . '。';
    }

    public static function tabLabel(string $tab): string
    {
        return self::TABS[$tab]['label'] ?? '综合榜';
    }

    public static function tabUnit(string $tab): string
    {
        return self::TABS[$tab]['unit'] ?? '活跃指数';
    }

    public static function normalizeTab(string $tab): string
    {
        $tab = in_array($tab, array_keys(self::TABS), true) ? $tab : 'overall';
        if (!in_array($tab, self::enabledTabs(), true)) {
            $enabled = self::enabledTabs();
            $tab = $enabled[0] ?? 'overall';
        }
        return $tab;
    }

    /** 排行字段 SQL 与绑定参数 */
    private static function scoreExpr(string $tab, array $weights): array
    {
        if ($tab === 'overall') {
            return [
                '(u.threads * ? + u.posts * ? + u.likes_received * ? + u.checkin_days * ? + u.exp * ?)',
                [
                    $weights['threads'], $weights['posts'], $weights['likes'],
                    $weights['checkin'], $weights['exp'],
                ],
            ];
        }
        $cols = [
            'threads' => 'u.threads', 'posts' => 'u.posts', 'likes' => 'u.likes_received',
            'checkin' => 'u.checkin_days', 'money' => 'u.money',
        ];
        return [$cols[$tab] ?? 'u.threads', []];
    }

    /** 参与排名的用户过滤条件 */
    private static function where(array $cfg): string
    {
        $where = 'u.status = 1';
        if (!empty($cfg['hide_admin'])) {
            $where .= ' AND u.is_admin = 0';
        }
        if (!empty($cfg['exclude'])) {
            $ids = implode(',', array_map('intval', $cfg['exclude']));
            $where .= ' AND u.id NOT IN (' . $ids . ')';
        }
        return $where;
    }

    /**
     * 榜单列表
     * @return array{0:array,1:int} [rows, total]
     */
    public static function rows(string $tab, int $limit = 0): array
    {
        $cfg = self::settings();
        $tab = self::normalizeTab($tab);
        $limit = $limit > 0 ? max(1, min(100, $limit)) : $cfg['limit'];
        return Cache::remember('leaderboard_' . $tab . '_' . $limit, 300, static function () use ($tab, $limit, $cfg) {
            try {
                [$expr, $params] = self::scoreExpr($tab, $cfg['weights']);
                $where = self::where($cfg);
                $rows = Database::fetchAll(
                    'SELECT u.id, u.username, u.nickname, u.avatar, u.level_id, u.group_id,'
                    . ' u.threads, u.posts, u.likes_received, u.checkin_days, u.exp, u.money,'
                    . ' ' . $expr . ' AS score'
                    . ' FROM ' . Database::table('users') . ' u WHERE ' . $where
                    . ' ORDER BY score DESC, u.exp DESC, u.id ASC LIMIT ' . $limit,
                    $params
                );
                $total = (int)Database::value(
                    'SELECT COUNT(*) FROM ' . Database::table('users') . ' u WHERE ' . $where, [], 0
                );
                // 并列同名次（竞争排名），与「我的排名」口径一致
                $rank = 0;
                $prev = null;
                foreach ($rows as $i => $row) {
                    $score = (float)($row['score'] ?? 0);
                    if ($prev === null || $score < $prev) {
                        $rank = $i + 1;
                    }
                    $rows[$i]['rank'] = $rank;
                    $rows[$i]['score'] = $score;
                    $rows[$i]['name'] = (string)($row['nickname'] ?: $row['username']);
                    $prev = $score;
                }
                return ['rows' => $rows, 'total' => $total];
            } catch (\Throwable $e) {
                return ['rows' => [], 'total' => 0];
            }
        });
    }

    /**
     * 当前用户的名次（不在榜单前 N 名也能查到）
     * @return array|null ['rank'=>int,'score'=>float,'row'=>array]
     */
    public static function myRank(int $userId, string $tab): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        $cfg = self::settings();
        $tab = self::normalizeTab($tab);
        try {
            [$expr, $params] = self::scoreExpr($tab, $cfg['weights']);
            $self = Database::fetch(
                'SELECT u.id, u.username, u.nickname, u.threads, u.posts, u.likes_received,'
                . ' u.checkin_days, u.exp, u.money, ' . $expr . ' AS score'
                . ' FROM ' . Database::table('users') . ' u WHERE u.id = ? AND ' . self::where($cfg),
                array_merge($params, [$userId])
            );
            if (!$self) {
                return null;
            }
            $score = (float)($self['score'] ?? 0);
            $higher = (int)Database::value(
                'SELECT COUNT(*) FROM ' . Database::table('users') . ' u WHERE ' . self::where($cfg)
                . ' AND (' . $expr . ') > ?',
                array_merge($params, [$score]), 0
            );
            return ['rank' => $higher + 1, 'score' => $score, 'row' => $self];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** 等级 / 用户组名称（一次查完，避免列表逐行查询） */
    public static function levelNames(): array
    {
        return Cache::remember('leaderboard_levels', 600, static function () {
            try {
                $levels = Database::fetchAll('SELECT id, name FROM ' . Database::table('user_levels'));
                $groups = Database::fetchAll('SELECT id, name FROM ' . Database::table('user_groups'));
                return [
                    'level' => array_column($levels, 'name', 'id'),
                    'group' => array_column($groups, 'name', 'id'),
                ];
            } catch (\Throwable $e) {
                return ['level' => [], 'group' => []];
            }
        });
    }

    public static function clearCache(): void
    {
        Cache::flush();
    }
}
