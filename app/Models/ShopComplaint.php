<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * 商城投诉 / 平台介入
 */
class ShopComplaint
{
    public const TYPES = [
        'fraud' => '商家欺诈 / 收款不发货',
        'refund' => '退款纠纷 / 对售后处理不满',
        'quality' => '商品质量问题 / 与描述不符',
        'service' => '商家服务态度 / 拒绝沟通',
        'other' => '其他问题',
    ];

    public const STATUS = [
        0 => '待处理',
        1 => '处理中',
        2 => '已处理',
        3 => '已驳回',
    ];

    public static function typeLabel(string $type): string
    {
        return self::TYPES[$type] ?? '其他问题';
    }

    public static function statusName(int $status): string
    {
        return self::STATUS[$status] ?? '未知';
    }

    /** 解析证据图片（JSON 数组 / 换行 / 逗号分隔文本） */
    public static function images($raw): array
    {
        if (is_array($raw)) {
            $list = $raw;
        } else {
            $raw = trim((string)$raw);
            if ($raw === '') {
                return [];
            }
            $decoded = json_decode($raw, true);
            $list = is_array($decoded) ? $decoded : preg_split('/[\r\n,]+/', $raw);
        }
        $out = [];
        foreach ((array)$list as $u) {
            $u = trim((string)$u);
            if ($u !== '' && !in_array($u, $out, true)) {
                $out[] = $u;
            }
        }
        return $out;
    }

    public static function create(array $data): int
    {
        $now = date('Y-m-d H:i:s');
        return Database::insert('shop_complaints', array_merge([
            'status' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ], $data));
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM ' . Database::table('shop_complaints') . ' WHERE id = ?', [$id]);
    }

    public static function update(int $id, array $data): int
    {
        $data['updated_at'] = date('Y-m-d H:i:s');
        return Database::update('shop_complaints', $data, 'id = ?', ['i' => $id]);
    }

    /** 我的投诉记录 */
    public static function byUser(int $userId, int $limit = 50): array
    {
        return Database::fetchAll(
            'SELECT c.*, s.name AS shop_name, o.order_no, o.status AS order_status
             FROM ' . Database::table('shop_complaints') . ' c
             LEFT JOIN ' . Database::table('shop_shops') . ' s ON s.id = c.shop_id
             LEFT JOIN ' . Database::table('shop_orders') . ' o ON o.id = c.order_id
             WHERE c.user_id = ? ORDER BY c.id DESC LIMIT ' . max(1, $limit),
            [$userId]
        );
    }

    /** 订单下最近的投诉 */
    public static function latestByOrder(int $orderId): ?array
    {
        if ($orderId <= 0) {
            return null;
        }
        return Database::fetch(
            'SELECT * FROM ' . Database::table('shop_complaints') . ' WHERE order_id = ? ORDER BY id DESC LIMIT 1',
            [$orderId]
        );
    }

    /** 同一订单/店铺是否已有未结案的投诉 */
    public static function hasPending(int $userId, int $orderId, int $shopId): bool
    {
        if ($orderId > 0) {
            $n = Database::value(
                'SELECT COUNT(*) FROM ' . Database::table('shop_complaints')
                . ' WHERE user_id = ? AND order_id = ? AND status IN (0,1)',
                [$userId, $orderId],
                0
            );
        } elseif ($shopId > 0) {
            $n = Database::value(
                'SELECT COUNT(*) FROM ' . Database::table('shop_complaints')
                . ' WHERE user_id = ? AND shop_id = ? AND order_id = 0 AND status IN (0,1)',
                [$userId, $shopId],
                0
            );
        } else {
            return false;
        }
        return (int)$n > 0;
    }

    public static function pendingCount(): int
    {
        return (int)Database::value(
            'SELECT COUNT(*) FROM ' . Database::table('shop_complaints') . ' WHERE status IN (0,1)',
            [],
            0
        );
    }

    /** 后台列表 */
    public static function adminList(array $opt = []): array
    {
        $where = '1=1';
        $params = [];
        $status = $opt['status'] ?? '';
        if ($status !== '' && in_array((string)$status, ['0', '1', '2', '3'], true)) {
            $where .= ' AND c.status = ?';
            $params[] = (int)$status;
        }
        $type = (string)($opt['type'] ?? '');
        if ($type !== '' && isset(self::TYPES[$type])) {
            $where .= ' AND c.type = ?';
            $params[] = $type;
        }
        $kw = trim((string)($opt['kw'] ?? ''));
        if ($kw !== '') {
            $like = '%' . $kw . '%';
            $where .= ' AND (c.title LIKE ? OR c.content LIKE ? OR o.order_no LIKE ? OR s.name LIKE ? OR u.username LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like);
        }
        $page = max(1, (int)($opt['page'] ?? 1));
        $perPage = max(1, (int)($opt['per_page'] ?? 20));
        $offset = ($page - 1) * $perPage;
        $base = 'FROM ' . Database::table('shop_complaints') . ' c
             LEFT JOIN ' . Database::table('shop_shops') . ' s ON s.id = c.shop_id
             LEFT JOIN ' . Database::table('shop_orders') . ' o ON o.id = c.order_id
             LEFT JOIN ' . Database::table('users') . ' u ON u.id = c.user_id
             WHERE ' . $where;
        $total = (int)Database::value('SELECT COUNT(*) ' . $base, $params, 0);
        $items = Database::fetchAll(
            'SELECT c.*, s.name AS shop_name, o.order_no, u.username ' . $base
            . ' ORDER BY c.status ASC, c.id DESC LIMIT ' . $offset . ',' . $perPage,
            $params
        );
        return ['total' => $total, 'items' => $items, 'page' => $page, 'per_page' => $perPage];
    }
}
