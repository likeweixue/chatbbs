<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class ShopAddress
{
    public static function byUser(int $userId): array
    {
        return Database::fetchAll(
            'SELECT * FROM ' . Database::table('shop_addresses')
            . ' WHERE user_id = ? ORDER BY is_default DESC, id DESC',
            [$userId]
        );
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM ' . Database::table('shop_addresses') . ' WHERE id = ?', [$id]);
    }

    public static function create(array $data): int
    {
        return Database::insert('shop_addresses', array_merge(['created_at' => date('Y-m-d H:i:s')], $data));
    }

    public static function update(int $id, array $data): int
    {
        return Database::update('shop_addresses', $data, 'id = ?', ['i' => $id]);
    }

    public static function delete(int $id, int $userId): void
    {
        Database::delete('shop_addresses', 'id = ? AND user_id = ?', ['i' => $id, 'u' => $userId]);
    }

    public static function setDefault(int $userId, int $id): void
    {
        Database::update('shop_addresses', ['is_default' => 0], 'user_id = ?', ['u' => $userId]);
        Database::update('shop_addresses', ['is_default' => 1], 'id = ? AND user_id = ?', ['i' => $id, 'u' => $userId]);
    }

    public static function text(array $a): string
    {
        return trim(implode(' ', array_filter([
            (string)($a['province'] ?? ''), (string)($a['city'] ?? ''), (string)($a['district'] ?? ''), (string)($a['address'] ?? ''),
        ])));
    }
}
