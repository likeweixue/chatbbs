<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * 商城商品（含 SKU、图集、分类、收藏）
 */
class ShopItem
{
    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM ' . Database::table('shop_items') . ' WHERE id = ?', [$id]);
    }

    /**
     * 商品图集（含封面图）
     *
     * @return string[]
     */
    public static function images(array $item): array
    {
        $list = [];
        $raw = trim((string)($item['images'] ?? ''));
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                foreach ($decoded as $u) {
                    $u = trim((string)$u);
                    if ($u !== '') {
                        $list[] = $u;
                    }
                }
            } else {
                foreach (preg_split('/[\r\n,]+/', $raw) ?: [] as $u) {
                    $u = trim($u);
                    if ($u !== '') {
                        $list[] = $u;
                    }
                }
            }
        }
        $cover = trim((string)($item['image'] ?? ''));
        if ($cover !== '' && !in_array($cover, $list, true)) {
            array_unshift($list, $cover);
        }
        return array_values(array_unique($list));
    }

    public static function primaryImage(array $item): string
    {
        $images = self::images($item);
        return $images[0] ?? '';
    }

    /**
     * 上架可售的 SKU
     */
    public static function skus(int $itemId): array
    {
        return Database::fetchAll(
            'SELECT * FROM ' . Database::table('shop_item_skus')
            . ' WHERE item_id = ? AND status = 1 ORDER BY sort_order ASC, id ASC',
            [$itemId]
        );
    }

    public static function allSkus(int $itemId): array
    {
        return Database::fetchAll(
            'SELECT * FROM ' . Database::table('shop_item_skus')
            . ' WHERE item_id = ? ORDER BY sort_order ASC, id ASC',
            [$itemId]
        );
    }

    public static function findSku(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        return Database::fetch('SELECT * FROM ' . Database::table('shop_item_skus') . ' WHERE id = ?', [$id]);
    }

    /**
     * SKU 汇总回商品：价格取最低、库存求和
     */
    public static function syncSkuSummary(int $itemId): void
    {
        $skus = self::skus($itemId);
        if (!$skus) {
            return;
        }
        $stock = 0;
        $minPrice = null;
        foreach ($skus as $s) {
            $stock += max(0, (int)$s['stock']);
            $p = (float)$s['price'];
            if ($minPrice === null || $p < $minPrice) {
                $minPrice = $p;
            }
        }
        $data = ['stock' => $stock];
        if ($minPrice !== null) {
            $data['price'] = $minPrice;
        }
        Database::update('shop_items', $data, 'id = ?', ['i' => $itemId]);
    }

    /**
     * 前台商品列表（分类 / 搜索 / 排序 / 分页）
     *
     * @param array{category?:int,kw?:string,sort?:string,shop_id?:int,min_price?:float,max_price?:float,in_stock?:bool,page?:int,per_page?:int,all?:bool} $opt
     */
    public static function listFront(array $opt = []): array
    {
        $where = 'i.status = 1' . (empty($opt['all']) ? ' AND i.audit_status = 1' : '');
        $params = [];
        if (!empty($opt['category'])) {
            $where .= ' AND i.category_id = ?';
            $params[] = (int)$opt['category'];
        }
        if (!empty($opt['shop_id'])) {
            $where .= ' AND i.shop_id = ?';
            $params[] = (int)$opt['shop_id'];
        }
        if (isset($opt['kw']) && trim((string)$opt['kw']) !== '') {
            $kw = '%' . trim((string)$opt['kw']) . '%';
            $where .= ' AND (i.title LIKE ? OR i.description LIKE ?)';
            $params[] = $kw;
            $params[] = $kw;
        }
        if (!empty($opt['min_price'])) {
            $where .= ' AND i.price >= ?';
            $params[] = round((float)$opt['min_price'], 2);
        }
        if (!empty($opt['max_price'])) {
            $where .= ' AND i.price <= ?';
            $params[] = round((float)$opt['max_price'], 2);
        }
        if (!empty($opt['in_stock'])) {
            $where .= ' AND i.stock > 0';
        }
        $sort = (string)($opt['sort'] ?? 'new');
        $order = match ($sort) {
            'price_asc' => 'i.price ASC, i.id DESC',
            'price_desc' => 'i.price DESC, i.id DESC',
            'sales' => 'i.sales DESC, i.id DESC',
            'hot' => 'i.views DESC, i.sales DESC, i.id DESC',
            default => 'i.id DESC',
        };
        $perPage = max(1, min(60, (int)($opt['per_page'] ?? 12)));
        $page = max(1, (int)($opt['page'] ?? 1));
        $total = (int)Database::value(
            'SELECT COUNT(*) FROM ' . Database::table('shop_items') . ' i WHERE ' . $where,
            $params,
            0
        );
        $offset = ($page - 1) * $perPage;
        $items = Database::fetchAll(
            'SELECT i.*, c.name AS category_name, s.name AS shop_name
             FROM ' . Database::table('shop_items') . ' i
             LEFT JOIN ' . Database::table('shop_categories') . ' c ON c.id = i.category_id
             LEFT JOIN ' . Database::table('shop_shops') . ' s ON s.id = i.shop_id
             WHERE ' . $where . ' ORDER BY ' . $order . ' LIMIT ' . $offset . ',' . $perPage,
            $params
        );
        return ['total' => $total, 'items' => $items, 'page' => $page, 'per_page' => $perPage];
    }

    /**
     * 后台商品列表
     */
    public static function listAdmin(array $opt = []): array
    {
        $where = '1=1';
        $params = [];
        if (!empty($opt['kw'])) {
            $kw = '%' . trim((string)$opt['kw']) . '%';
            $where .= ' AND (i.title LIKE ? OR i.username LIKE ?)';
            $params[] = $kw;
            $params[] = $kw;
        }
        if (!empty($opt['audit']) && $opt['audit'] !== 'all') {
            $where .= ' AND i.audit_status = ?';
            $params[] = (int)$opt['audit'];
        }
        if (!empty($opt['category'])) {
            $where .= ' AND i.category_id = ?';
            $params[] = (int)$opt['category'];
        }
        if (!empty($opt['shop_id'])) {
            $where .= ' AND i.shop_id = ?';
            $params[] = (int)$opt['shop_id'];
        }
        $perPage = max(1, min(100, (int)($opt['per_page'] ?? 20)));
        $page = max(1, (int)($opt['page'] ?? 1));
        $total = (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('shop_items') . ' i WHERE ' . $where, $params, 0);
        $offset = ($page - 1) * $perPage;
        $items = Database::fetchAll(
            'SELECT i.*, c.name AS category_name, s.name AS shop_name
             FROM ' . Database::table('shop_items') . ' i
             LEFT JOIN ' . Database::table('shop_categories') . ' c ON c.id = i.category_id
             LEFT JOIN ' . Database::table('shop_shops') . ' s ON s.id = i.shop_id
             WHERE ' . $where . ' ORDER BY i.id DESC LIMIT ' . $offset . ',' . $perPage,
            $params
        );
        return ['total' => $total, 'items' => $items, 'page' => $page, 'per_page' => $perPage];
    }

    public static function all(bool $onlyVisible = true): array
    {
        $where = $onlyVisible ? ' WHERE status = 1 AND audit_status = 1' : '';
        return Database::fetchAll(
            'SELECT * FROM ' . Database::table('shop_items') . $where . ' ORDER BY id DESC'
        );
    }

    public static function byUser(int $userId): array
    {
        return Database::fetchAll(
            'SELECT i.*, c.name AS category_name, s.name AS shop_name
             FROM ' . Database::table('shop_items') . ' i
             LEFT JOIN ' . Database::table('shop_categories') . ' c ON c.id = i.category_id
             LEFT JOIN ' . Database::table('shop_shops') . ' s ON s.id = i.shop_id
             WHERE i.user_id = ? ORDER BY i.id DESC',
            [$userId]
        );
    }

    public static function create(array $data): int
    {
        return Database::insert('shop_items', array_merge([
            'created_at' => date('Y-m-d H:i:s'),
            'audit_status' => 1,
            'status' => 1,
        ], $data));
    }

    public static function update(int $id, array $data): int
    {
        return Database::update('shop_items', $data, 'id = ?', ['i' => $id]);
    }

    public static function delete(int $id): void
    {
        Database::delete('shop_item_skus', 'item_id = ?', ['i' => $id]);
        Database::delete('shop_carts', 'item_id = ?', ['i' => $id]);
        Database::delete('shop_favorites', 'item_id = ?', ['i' => $id]);
        Database::delete('shop_items', 'id = ?', ['i' => $id]);
    }

    public static function incrementViews(int $id): void
    {
        Database::query('UPDATE ' . Database::table('shop_items') . ' SET views = views + 1 WHERE id = ?', [$id]);
    }

    public static function averageRating(int $itemId): array
    {
        $row = Database::fetch(
            'SELECT COUNT(*) AS c, AVG(rating) AS a FROM ' . Database::table('shop_reviews')
            . ' WHERE item_id = ? AND status = 1',
            [$itemId]
        );
        return ['count' => (int)($row['c'] ?? 0), 'avg' => round((float)($row['a'] ?? 0), 1)];
    }

    public static function isFavorite(int $userId, int $itemId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        return (bool)Database::value(
            'SELECT id FROM ' . Database::table('shop_favorites') . ' WHERE user_id = ? AND item_id = ?',
            [$userId, $itemId]
        );
    }

    /**
     * @return bool 当前是否已收藏
     */
    public static function toggleFavorite(int $userId, int $itemId): bool
    {
        $row = Database::fetch(
            'SELECT id FROM ' . Database::table('shop_favorites') . ' WHERE user_id = ? AND item_id = ?',
            [$userId, $itemId]
        );
        if ($row) {
            Database::delete('shop_favorites', 'id = ?', ['i' => (int)$row['id']]);
            return false;
        }
        Database::insert('shop_favorites', [
            'user_id' => $userId, 'item_id' => $itemId, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        return true;
    }
}
