<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class ShopCart
{
    public static function byUser(int $userId): array
    {
        $rows = Database::fetchAll(
            'SELECT c.*, i.title, i.image, i.price AS item_price, i.stock AS item_stock, i.status AS item_status,
                    i.audit_status, i.images, i.shop_id, i.user_id AS seller_uid, s.name AS shop_name,
                    k.name AS sku_name, k.price AS sku_price, k.stock AS sku_stock, k.image AS sku_image, k.status AS sku_status
             FROM ' . Database::table('shop_carts') . ' c
             LEFT JOIN ' . Database::table('shop_items') . ' i ON i.id = c.item_id
             LEFT JOIN ' . Database::table('shop_item_skus') . ' k ON k.id = c.sku_id
             LEFT JOIN ' . Database::table('shop_shops') . ' s ON s.id = i.shop_id
             WHERE c.user_id = ? ORDER BY c.id DESC',
            [$userId]
        );
        return $rows;
    }

    public static function add(int $userId, int $itemId, int $skuId, int $qty): void
    {
        $qty = max(1, $qty);
        $row = Database::fetch(
            'SELECT * FROM ' . Database::table('shop_carts') . ' WHERE user_id = ? AND item_id = ? AND sku_id = ?',
            [$userId, $itemId, $skuId]
        );
        if ($row) {
            Database::update('shop_carts', ['quantity' => (int)$row['quantity'] + $qty], 'id = ?', ['i' => (int)$row['id']]);
            return;
        }
        Database::insert('shop_carts', [
            'user_id' => $userId, 'item_id' => $itemId, 'sku_id' => $skuId, 'quantity' => $qty,
            'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM ' . Database::table('shop_carts') . ' WHERE id = ?', [$id]);
    }

    public static function updateQty(int $id, int $qty): void
    {
        Database::update('shop_carts', ['quantity' => max(1, $qty)], 'id = ?', ['i' => $id]);
    }

    public static function remove(int $id, int $userId): void
    {
        Database::delete('shop_carts', 'id = ? AND user_id = ?', ['i' => $id, 'u' => $userId]);
    }

    public static function clear(int $userId): void
    {
        Database::delete('shop_carts', 'user_id = ?', ['u' => $userId]);
    }

    public static function count(int $userId): int
    {
        return (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('shop_carts') . ' WHERE user_id = ?', [$userId], 0);
    }
}
