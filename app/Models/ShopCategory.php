<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class ShopCategory
{
    public static function all(bool $onlyVisible = false): array
    {
        return Database::fetchAll(
            'SELECT * FROM ' . Database::table('shop_categories')
            . ($onlyVisible ? ' WHERE visible = 1' : '') . ' ORDER BY sort_order ASC, id ASC'
        );
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM ' . Database::table('shop_categories') . ' WHERE id = ?', [$id]);
    }

    public static function create(array $data): int
    {
        return Database::insert('shop_categories', array_merge(['created_at' => date('Y-m-d H:i:s')], $data));
    }

    public static function update(int $id, array $data): int
    {
        return Database::update('shop_categories', $data, 'id = ?', ['i' => $id]);
    }

    public static function delete(int $id): void
    {
        Database::update('shop_items', ['category_id' => 0], 'category_id = ?', ['i' => $id]);
        Database::delete('shop_categories', 'id = ?', ['i' => $id]);
    }
}
