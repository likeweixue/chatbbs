<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Cache;
use App\Core\Settings;

/**
 * 友情链接：已上线的展示列表 + 前台提交的待审核申请
 *
 * 已上线列表沿用 Settings.friend_links（每行：名称|网址|简介|图标），
 * 待审核申请存 Settings.friend_link_applies（JSON 数组），审核通过后合并进 friend_links。
 */
class FriendLinks
{
    /** 已通过审核的友情链接 */
    public static function links(): array
    {
        return self::parseLinks((string)Settings::get('friend_links', ''));
    }

    /** 解析 friend_links 行文本 */
    public static function parseLinks(string $raw): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = preg_split('/\s*\|\s*/', $line);
            $name = trim((string)($parts[0] ?? ''));
            $url = trim((string)($parts[1] ?? ''));
            $desc = trim((string)($parts[2] ?? ''));
            $icon = trim((string)($parts[3] ?? ''));
            if ($url === '') {
                continue;
            }
            if (!preg_match('#^https?://#i', $url)) {
                $url = 'https://' . $url;
            }
            $out[] = ['name' => $name !== '' ? $name : $url, 'url' => $url, 'desc' => $desc, 'icon' => $icon];
        }
        return $out;
    }

    /** 保存已上线列表（数组形式，字段 name/url/desc/icon） */
    public static function saveLinks(array $links): void
    {
        $lines = [];
        foreach ($links as $l) {
            $name = self::cleanLine((string)($l['name'] ?? ''), 80);
            $url = self::cleanLine((string)($l['url'] ?? ''), 500);
            $desc = self::cleanLine((string)($l['desc'] ?? ''), 255);
            $icon = self::cleanLine((string)($l['icon'] ?? ''), 500);
            if ($name === '' && $url === '') {
                continue;
            }
            $lines[] = $name . '|' . $url . '|' . $desc . ($icon !== '' ? '|' . $icon : '');
        }
        Settings::set('friend_links', implode("\n", $lines));
        Cache::forget('settings');
    }

    /** 待审核的申请列表 */
    public static function applies(): array
    {
        $raw = (string)Settings::get('friend_link_applies', '');
        if ($raw === '') {
            return [];
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return [];
        }
        return array_values(array_filter($data, 'is_array'));
    }

    private static function saveApplies(array $items): void
    {
        Settings::set('friend_link_applies', $items ? json_encode(array_values($items), JSON_UNESCAPED_UNICODE) : '');
        Cache::forget('settings');
    }

    public static function pendingCount(): int
    {
        return count(self::applies());
    }

    /** 某个用户自己提交的申请（前台展示审核状态） */
    public static function appliesOfUser(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }
        return array_values(array_filter(self::applies(), static fn($a) => (int)($a['user_id'] ?? 0) === $userId));
    }

    /**
     * 前台提交友链申请
     * @return array{0:bool,1:string}
     */
    public static function submit(array $data): array
    {
        $name = trim((string)($data['name'] ?? ''));
        $url = trim((string)($data['url'] ?? ''));
        $desc = trim((string)($data['desc'] ?? ''));
        $icon = trim((string)($data['icon'] ?? ''));
        $contact = trim((string)($data['contact'] ?? ''));
        $userId = (int)($data['user_id'] ?? 0);

        if ($name === '') {
            return [false, '请填写网站名称'];
        }
        if (mb_strlen($name) > 40) {
            return [false, '网站名称不能超过 40 个字'];
        }
        if ($url === '') {
            return [false, '请填写网站地址'];
        }
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . ltrim($url, '/');
        }
        if (!filter_var($url, FILTER_VALIDATE_URL) || (string)parse_url($url, PHP_URL_HOST) === '') {
            return [false, '网站地址格式不正确，请填写完整网址'];
        }
        if (mb_strlen($url) > 200) {
            return [false, '网站地址过长'];
        }
        $host = strtolower((string)parse_url($url, PHP_URL_HOST));
        $selfHost = strtolower((string)parse_url(site_base(), PHP_URL_HOST));
        if ($host !== '' && $selfHost !== '' && $host === $selfHost) {
            return [false, '不能将本站地址作为友情链接申请'];
        }
        if ($desc !== '' && mb_strlen($desc) > 120) {
            $desc = mb_substr($desc, 0, 120);
        }
        if ($icon !== '' && (!preg_match('#^https?://#i', $icon) || mb_strlen($icon) > 300)) {
            $icon = '';
        }
        if ($contact === '') {
            return [false, '请填写联系方式（邮箱 / QQ 等），方便审核结果通知'];
        }
        if (mb_strlen($contact) > 60) {
            $contact = mb_substr($contact, 0, 60);
        }

        // 去重：已上线的、已申请待审核的都不允许重复提交
        foreach (self::links() as $l) {
            if (strtolower((string)parse_url($l['url'], PHP_URL_HOST)) === $host) {
                return [false, '该网站已在友情链接中'];
            }
        }
        $items = self::applies();
        $nextId = 1;
        foreach ($items as $it) {
            $nextId = max($nextId, (int)($it['id'] ?? 0) + 1);
            if (strtolower((string)parse_url((string)($it['url'] ?? ''), PHP_URL_HOST)) === $host) {
                return [false, '该网站已提交过申请，请等待审核'];
            }
        }

        $items[] = [
            'id' => $nextId,
            'name' => self::cleanLine($name, 40),
            'url' => self::cleanLine($url, 200),
            'desc' => self::cleanLine($desc, 120),
            'icon' => self::cleanLine($icon, 300),
            'contact' => self::cleanLine($contact, 60),
            'user_id' => $userId,
            'username' => self::cleanLine((string)($data['username'] ?? ''), 60),
            'created_at' => date('Y-m-d H:i:s'),
        ];
        self::saveApplies($items);
        return [true, '申请已提交，请等待管理员审核'];
    }

    /** 通过申请：合并进已上线列表并移出待审核 */
    public static function approve(int $id): ?array
    {
        $found = null;
        $rest = [];
        foreach (self::applies() as $it) {
            if ($found === null && (int)($it['id'] ?? 0) === $id) {
                $found = $it;
                continue;
            }
            $rest[] = $it;
        }
        if ($found === null) {
            return null;
        }
        $links = self::links();
        $links[] = [
            'name' => (string)($found['name'] ?? ''),
            'url' => (string)($found['url'] ?? ''),
            'desc' => (string)($found['desc'] ?? ''),
            'icon' => (string)($found['icon'] ?? ''),
        ];
        self::saveLinks($links);
        self::saveApplies($rest);
        return $found;
    }

    /** 拒绝申请：直接从待审核移除 */
    public static function reject(int $id): ?array
    {
        $found = null;
        $rest = [];
        foreach (self::applies() as $it) {
            if ($found === null && (int)($it['id'] ?? 0) === $id) {
                $found = $it;
                continue;
            }
            $rest[] = $it;
        }
        if ($found === null) {
            return null;
        }
        self::saveApplies($rest);
        return $found;
    }

    private static function cleanLine(string $v, int $max): string
    {
        $v = trim(str_replace(['|', "\r", "\n"], ' ', $v));
        $v = preg_replace('/\s+/u', ' ', $v) ?? $v;
        return mb_substr($v, 0, $max);
    }
}
