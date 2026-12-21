<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class ShopOrder
{
    public const STATUS = [
        'pending' => '待付款',
        'paid' => '待发货',
        'shipped' => '待收货',
        'completed' => '已完成',
        'cancelled' => '已取消',
        'refunding' => '退款中',
        'refunded' => '已退款',
    ];

    public static function statusName(string $status): string
    {
        return self::STATUS[$status] ?? $status;
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM ' . Database::table('shop_orders') . ' WHERE id = ?', [$id]);
    }

    public static function findByNo(string $no): ?array
    {
        return Database::fetch('SELECT * FROM ' . Database::table('shop_orders') . ' WHERE order_no = ?', [$no]);
    }

    public static function items(int $orderId): array
    {
        return Database::fetchAll(
            'SELECT * FROM ' . Database::table('shop_order_items') . ' WHERE order_id = ? ORDER BY id ASC',
            [$orderId]
        );
    }

    public static function findItem(int $id): ?array
    {
        return Database::fetch('SELECT * FROM ' . Database::table('shop_order_items') . ' WHERE id = ?', [$id]);
    }

    public static function logs(int $orderId): array
    {
        return Database::fetchAll(
            'SELECT * FROM ' . Database::table('shop_order_logs') . ' WHERE order_id = ? ORDER BY id ASC',
            [$orderId]
        );
    }

    public static function addLog(int $orderId, string $action, string $note = '', int $operatorId = 0): void
    {
        Database::insert('shop_order_logs', [
            'order_id' => $orderId,
            'action' => $action,
            'note' => mb_substr($note, 0, 250),
            'operator_id' => $operatorId,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public static function update(int $id, array $data): int
    {
        return Database::update('shop_orders', $data, 'id = ?', ['i' => $id]);
    }

    /**
     * 用户订单（分页 + 状态筛选）
     */
    public static function byUser(int $userId, string $status = '', int $page = 1, int $perPage = 10): array
    {
        $where = 'o.user_id = ?';
        $params = [$userId];
        if ($status !== '' && isset(self::STATUS[$status])) {
            $where .= ' AND o.status = ?';
            $params[] = $status;
        }
        $total = (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('shop_orders') . ' o WHERE ' . $where, $params, 0);
        $offset = max(0, ($page - 1) * $perPage);
        $items = Database::fetchAll(
            'SELECT o.*, s.name AS shop_name
             FROM ' . Database::table('shop_orders') . ' o
             LEFT JOIN ' . Database::table('shop_shops') . ' s ON s.id = o.shop_id
             WHERE ' . $where . ' ORDER BY o.id DESC LIMIT ' . $offset . ',' . $perPage,
            $params
        );
        foreach ($items as &$o) {
            $o['items'] = self::items((int)$o['id']);
        }
        unset($o);
        return ['total' => $total, 'items' => $items, 'page' => $page, 'per_page' => $perPage];
    }

    /**
     * 商家订单
     */
    public static function bySeller(int $userId, int $shopId, string $status = '', int $page = 1, int $perPage = 15): array
    {
        $where = $shopId > 0 ? 'o.shop_id = ?' : 'o.seller_id = ? AND o.shop_id = 0';
        $params = [$shopId > 0 ? $shopId : $userId];
        if ($status !== '' && isset(self::STATUS[$status])) {
            $where .= ' AND o.status = ?';
            $params[] = $status;
        }
        $total = (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('shop_orders') . ' o WHERE ' . $where, $params, 0);
        $offset = max(0, ($page - 1) * $perPage);
        $items = Database::fetchAll(
            'SELECT o.*, u.username AS buyer_name FROM ' . Database::table('shop_orders') . ' o
             LEFT JOIN ' . Database::table('users') . ' u ON u.id = o.user_id
             WHERE ' . $where . ' ORDER BY o.id DESC LIMIT ' . $offset . ',' . $perPage,
            $params
        );
        foreach ($items as &$o) {
            $o['items'] = self::items((int)$o['id']);
        }
        unset($o);
        return ['total' => $total, 'items' => $items, 'page' => $page, 'per_page' => $perPage];
    }

    /**
     * 后台订单列表
     */
    public static function adminList(array $opt = []): array
    {
        $where = '1=1';
        $params = [];
        if (!empty($opt['status']) && isset(self::STATUS[$opt['status']])) {
            $where .= ' AND o.status = ?';
            $params[] = $opt['status'];
        }
        if (!empty($opt['kw'])) {
            $kw = '%' . trim((string)$opt['kw']) . '%';
            $where .= ' AND (o.order_no LIKE ? OR o.contact_name LIKE ? OR o.contact_phone LIKE ? OR o.tracking_no LIKE ?)';
            $params = array_merge($params, [$kw, $kw, $kw, $kw]);
        }
        if (!empty($opt['shop_id'])) {
            $where .= ' AND o.shop_id = ?';
            $params[] = (int)$opt['shop_id'];
        }
        $perPage = max(1, min(100, (int)($opt['per_page'] ?? 20)));
        $page = max(1, (int)($opt['page'] ?? 1));
        $total = (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('shop_orders') . ' o WHERE ' . $where, $params, 0);
        $offset = ($page - 1) * $perPage;
        $items = Database::fetchAll(
            'SELECT o.*, u.username AS buyer_name, s.name AS shop_name
             FROM ' . Database::table('shop_orders') . ' o
             LEFT JOIN ' . Database::table('users') . ' u ON u.id = o.user_id
             LEFT JOIN ' . Database::table('shop_shops') . ' s ON s.id = o.shop_id
             WHERE ' . $where . ' ORDER BY o.id DESC LIMIT ' . $offset . ',' . $perPage,
            $params
        );
        return ['total' => $total, 'items' => $items, 'page' => $page, 'per_page' => $perPage];
    }

    /**
     * 后台订单导出（不分页，附商品摘要）
     */
    public static function adminExport(array $opt = [], int $limit = 5000): array
    {
        $where = '1=1';
        $params = [];
        if (!empty($opt['status']) && isset(self::STATUS[$opt['status']])) {
            $where .= ' AND o.status = ?';
            $params[] = $opt['status'];
        }
        if (!empty($opt['kw'])) {
            $kw = '%' . trim((string)$opt['kw']) . '%';
            $where .= ' AND (o.order_no LIKE ? OR o.contact_name LIKE ? OR o.contact_phone LIKE ? OR o.tracking_no LIKE ?)';
            $params = array_merge($params, [$kw, $kw, $kw, $kw]);
        }
        if (!empty($opt['shop_id'])) {
            $where .= ' AND o.shop_id = ?';
            $params[] = (int)$opt['shop_id'];
        }
        return Database::fetchAll(
            'SELECT o.*, u.username AS buyer_name, s.name AS shop_name,
                    (SELECT GROUP_CONCAT(CONCAT(oi.title, IF(oi.sku_name <> \'\', CONCAT(\'（\', oi.sku_name, \'）\'), \'\'), \' ×\', oi.quantity) SEPARATOR \'; \')
                     FROM ' . Database::table('shop_order_items') . ' oi WHERE oi.order_id = o.id) AS items_text
             FROM ' . Database::table('shop_orders') . ' o
             LEFT JOIN ' . Database::table('users') . ' u ON u.id = o.user_id
             LEFT JOIN ' . Database::table('shop_shops') . ' s ON s.id = o.shop_id
             WHERE ' . $where . ' ORDER BY o.id DESC LIMIT ' . max(1, $limit),
            $params
        );
    }

    public static function countByUserStatus(int $userId, string $status): int
    {
        return (int)Database::value(
            'SELECT COUNT(*) FROM ' . Database::table('shop_orders') . ' WHERE user_id = ? AND status = ?',
            [$userId, $status], 0
        );
    }
}
