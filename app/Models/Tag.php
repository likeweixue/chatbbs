<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Schema;

class Tag
{
    /**
     * 标签列表
     * @param bool $includeAdminOnly 是否包含"仅管理员可用"标签；前台用户选标签时必须传 false
     */
    public static function all(int $limit = 0, bool $includeAdminOnly = true): array
    {
        $sql = 'SELECT * FROM ' . Database::table('tags') . ' WHERE status = 1';
        if (Schema::hasColumn('tags', 'admin_only') && !$includeAdminOnly) {
            $sql .= ' AND admin_only = 0';
        }
        $sql .= ' ORDER BY hot DESC, threads DESC, id DESC';
        if ($limit > 0) {
            $sql .= ' LIMIT ' . (int)$limit;
        }
        return Database::fetchAll($sql);
    }

    /** 是否管理员专属标签（缺列时一律视为普通标签） */
    public static function isAdminOnly(array $tag): bool
    {
        return Schema::hasColumn('tags', 'admin_only') && (int)($tag['admin_only'] ?? 0) === 1;
    }

    /**
     * 全部管理员专属标签名（小写用于前端比对）
     * 普通用户发帖时传入模板，输入同名标签直接拦截，避免"先显示为可创建、提交后被后端静默丢弃"
     *
     * @return string[]
     */
    public static function adminOnlyNames(): array
    {
        if (!Schema::hasColumn('tags', 'admin_only')) {
            return [];
        }
        $rows = Database::fetchAll('SELECT name FROM ' . Database::table('tags') . ' WHERE admin_only = 1');
        return array_values(array_unique(array_map(static fn($r) => (string)$r['name'], $rows)));
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM ' . Database::table('tags') . ' WHERE id = ?', [$id]);
    }

    public static function findByName(string $name): ?array
    {
        return Database::fetch('SELECT * FROM ' . Database::table('tags') . ' WHERE name = ?', [$name]);
    }

    public static function create(string $name, array $extra = []): int
    {
        $name = mb_substr(trim($name), 0, 50);
        // slug 列只有 50 字符：中文 / 特殊字符不能直接 urlencode 后截断，
        // 否则 %E5%... 会把字段撑爆（SQLSTATE 1406）。
        $base = strtolower(trim((string)preg_replace('/[^a-zA-Z0-9_-]+/', '-', $name), '-'));
        if ($base === '' || strlen($base) > 40) {
            $base = 'tag-' . substr(md5($name . '|' . microtime(true)), 0, 10);
        }
        $slug = $base;
        $i = 2;
        while (Database::value('SELECT id FROM ' . Database::table('tags') . ' WHERE slug = ?', [$slug])) {
            $suffix = '-' . $i++;
            $slug = substr($base, 0, 49 - strlen($suffix)) . $suffix;
        }
        return Database::insert('tags', array_merge([
            'name' => $name,
            'slug' => $slug,
            'status' => 1,
            'created_at' => date('Y-m-d H:i:s'),
        ], $extra));
    }

    public static function update(int $id, array $data): int
    {
        return Database::update('tags', $data, 'id = ?', ['id' => $id]);
    }

    public static function delete(int $id): int
    {
        Database::delete('thread_tags', 'tag_id = ?', ['tid' => $id]);
        return Database::delete('tags', 'id = ?', ['id' => $id]);
    }

    /**
     * 解析用户输入的标签（支持逗号分隔），自动创建不存在的
     *
     * @param bool $isAdmin 是否管理员：false 时跳过"仅管理员可用"标签（含已存在的同名标签），
     *                      防止普通用户手动构造请求带上「公告」等专属标签。
     */
    public static function resolve(array $names, bool $allowCreate = false, bool $isAdmin = false): array
    {
        $ids = [];
        foreach ($names as $name) {
            // 与前端一致：去掉首尾空白与开头的 #，防止用 "#公告" 绕过管理员专属校验
            $name = trim(ltrim(mb_substr(trim((string)$name), 0, 50), '#'));
            if ($name === '') {
                continue;
            }
            $tag = self::findByName($name);
            if ($tag) {
                if (!$isAdmin && self::isAdminOnly($tag)) {
                    continue;
                }
                $id = (int)$tag['id'];
            } else {
                if (!$allowCreate) {
                    continue;
                }
                $id = self::create($name, ['status' => 1]);
            }
            if (!in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        return $ids;
    }

    /**
     * 标签合并：把 source 合并到 target
     */
    public static function merge(int $sourceId, int $targetId): void
    {
        $rows = Database::fetchAll('SELECT thread_id FROM ' . Database::table('thread_tags') . ' WHERE tag_id = ?', [$sourceId]);
        foreach ($rows as $r) {
            $exists = Database::value(
                'SELECT 1 FROM ' . Database::table('thread_tags') . ' WHERE thread_id = ? AND tag_id = ?',
                [$r['thread_id'], $targetId]
            );
            if (!$exists) {
                Database::insert('thread_tags', ['thread_id' => $r['thread_id'], 'tag_id' => $targetId]);
            }
        }
        self::delete($sourceId);
    }

    public static function hot(int $limit = 20): array
    {
        return Database::fetchAll(
            'SELECT * FROM ' . Database::table('tags') . ' WHERE status = 1 ORDER BY threads DESC, hot DESC LIMIT ' . (int)$limit
        );
    }
}
