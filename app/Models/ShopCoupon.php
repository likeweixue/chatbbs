<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class ShopCoupon
{
    public static function all(): array
    {
        return Database::fetchAll(
            'SELECT c.*, s.name AS shop_name FROM ' . Database::table('shop_coupons') . ' c
             LEFT JOIN ' . Database::table('shop_shops') . ' s ON s.id = c.shop_id
             ORDER BY c.id DESC'
        );
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM ' . Database::table('shop_coupons') . ' WHERE id = ?', [$id]);
    }

    public static function create(array $data): int
    {
        return Database::insert('shop_coupons', array_merge(['created_at' => date('Y-m-d H:i:s')], $data));
    }

    public static function update(int $id, array $data): int
    {
        return Database::update('shop_coupons', $data, 'id = ?', ['i' => $id]);
    }

    public static function delete(int $id): void
    {
        Database::delete('shop_coupon_claims', 'coupon_id = ?', ['i' => $id]);
        Database::delete('shop_coupons', 'id = ?', ['i' => $id]);
    }

    /**
     * 当前可领取的优惠券
     */
    public static function available(): array
    {
        $now = date('Y-m-d H:i:s');
        return Database::fetchAll(
            'SELECT c.*, s.name AS shop_name FROM ' . Database::table('shop_coupons') . ' c
             LEFT JOIN ' . Database::table('shop_shops') . ' s ON s.id = c.shop_id
             WHERE c.status = 1
               AND (c.start_at IS NULL OR c.start_at <= ?)
               AND (c.end_at IS NULL OR c.end_at >= ?)
               AND (c.total <= 0 OR c.claimed < c.total)
             ORDER BY c.id DESC',
            [$now, $now]
        );
    }

    public static function claim(int $couponId, int $userId): array
    {
        $c = self::find($couponId);
        if (!$c || (int)$c['status'] !== 1) {
            return [false, '优惠券不存在或已停用'];
        }
        $now = time();
        if (!empty($c['start_at']) && strtotime((string)$c['start_at']) > $now) {
            return [false, '优惠券尚未开始领取'];
        }
        if (!empty($c['end_at']) && strtotime((string)$c['end_at']) < $now) {
            return [false, '优惠券已过期'];
        }
        $mine = (int)Database::value(
            'SELECT COUNT(*) FROM ' . Database::table('shop_coupon_claims') . ' WHERE coupon_id = ? AND user_id = ?',
            [$couponId, $userId], 0
        );
        if ($mine >= max(1, (int)$c['per_user'])) {
            return [false, '你已领取过该优惠券'];
        }
        if ((int)$c['total'] > 0 && (int)$c['claimed'] >= (int)$c['total']) {
            return [false, '优惠券已被领完'];
        }
        Database::insert('shop_coupon_claims', [
            'coupon_id' => $couponId, 'user_id' => $userId, 'status' => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        Database::query('UPDATE ' . Database::table('shop_coupons') . ' SET claimed = claimed + 1 WHERE id = ?', [$couponId]);
        return [true, '领取成功'];
    }

    /**
     * 定向 / 自动发放优惠券（不校验开始时间，仅校验启用状态、过期与领取限额）
     */
    public static function grant(int $couponId, int $userId, string $source = 'admin'): array
    {
        if ($userId <= 0) {
            return [false, '用户不存在'];
        }
        $c = self::find($couponId);
        if (!$c || (int)$c['status'] !== 1) {
            return [false, '优惠券不存在或已停用'];
        }
        if (!empty($c['end_at']) && strtotime((string)$c['end_at']) < time()) {
            return [false, '优惠券已过期'];
        }
        $mine = (int)Database::value(
            'SELECT COUNT(*) FROM ' . Database::table('shop_coupon_claims') . ' WHERE coupon_id = ? AND user_id = ?',
            [$couponId, $userId], 0
        );
        if ($mine >= max(1, (int)$c['per_user'])) {
            return [false, '已达每人限领上限'];
        }
        if ((int)$c['total'] > 0 && (int)$c['claimed'] >= (int)$c['total']) {
            return [false, '优惠券已被发完'];
        }
        Database::insert('shop_coupon_claims', [
            'coupon_id' => $couponId, 'user_id' => $userId, 'status' => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        Database::query('UPDATE ' . Database::table('shop_coupons') . ' SET claimed = claimed + 1 WHERE id = ?', [$couponId]);
        return [true, '发放成功'];
    }

    /**
     * 领取记录（后台）
     *
     * @return array{total:int,items:array}
     */
    public static function claims(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $where = '1=1';
        $params = [];
        if (!empty($filters['coupon_id'])) {
            $where .= ' AND cl.coupon_id = ?';
            $params[] = (int)$filters['coupon_id'];
        }
        if (isset($filters['status']) && $filters['status'] !== '') {
            $where .= ' AND cl.status = ?';
            $params[] = (int)$filters['status'];
        }
        if (!empty($filters['kw'])) {
            $kw = '%' . trim((string)$filters['kw']) . '%';
            $where .= ' AND (u.username LIKE ? OR c.title LIKE ? OR o.order_no LIKE ?)';
            array_push($params, $kw, $kw, $kw);
        }
        $total = (int)Database::value(
            'SELECT COUNT(*) FROM ' . Database::table('shop_coupon_claims') . ' cl
             LEFT JOIN ' . Database::table('shop_coupons') . ' c ON c.id = cl.coupon_id
             LEFT JOIN ' . Database::table('users') . ' u ON u.id = cl.user_id
             LEFT JOIN ' . Database::table('shop_orders') . ' o ON o.id = cl.order_id
             WHERE ' . $where,
            $params,
            0
        );
        $perPage = max(1, min(100, $perPage));
        $offset = max(0, ($page - 1) * $perPage);
        $items = Database::fetchAll(
            'SELECT cl.*, c.title, c.type, c.value, c.min_amount, c.end_at, u.username, o.order_no
             FROM ' . Database::table('shop_coupon_claims') . ' cl
             LEFT JOIN ' . Database::table('shop_coupons') . ' c ON c.id = cl.coupon_id
             LEFT JOIN ' . Database::table('users') . ' u ON u.id = cl.user_id
             LEFT JOIN ' . Database::table('shop_orders') . ' o ON o.id = cl.order_id
             WHERE ' . $where . ' ORDER BY cl.id DESC LIMIT ' . $offset . ',' . $perPage,
            $params
        );
        return ['total' => $total, 'items' => $items];
    }

    public static function deleteClaim(int $id): void
    {
        $row = Database::fetch('SELECT * FROM ' . Database::table('shop_coupon_claims') . ' WHERE id = ?', [$id]);
        if (!$row) {
            return;
        }
        Database::delete('shop_coupon_claims', 'id = ?', ['i' => $id]);
        if ((int)$row['status'] === 0) {
            Database::query('UPDATE ' . Database::table('shop_coupons') . ' SET claimed = GREATEST(claimed - 1, 0) WHERE id = ?', [(int)$row['coupon_id']]);
        }
    }

    /**
     * 我的优惠券（含已过期）
     */
    public static function mine(int $userId, bool $onlyUsable = false): array
    {
        $now = date('Y-m-d H:i:s');
        $where = 'cl.user_id = ?';
        $params = [$userId];
        if ($onlyUsable) {
            $where .= ' AND cl.status = 0 AND c.status = 1 AND (c.start_at IS NULL OR c.start_at <= ?) AND (c.end_at IS NULL OR c.end_at >= ?)';
            $params[] = $now;
            $params[] = $now;
        }
        return Database::fetchAll(
            'SELECT cl.*, c.title, c.type, c.value, c.min_amount, c.start_at, c.end_at, c.shop_id, c.status AS coupon_status
             FROM ' . Database::table('shop_coupon_claims') . ' cl
             INNER JOIN ' . Database::table('shop_coupons') . ' c ON c.id = cl.coupon_id
             WHERE ' . $where . ' ORDER BY cl.status ASC, cl.id DESC',
            $params
        );
    }

    public static function findClaim(int $claimId): ?array
    {
        return Database::fetch(
            'SELECT cl.*, c.title, c.type, c.value, c.min_amount, c.shop_id, c.status AS coupon_status,
                    c.start_at, c.end_at
             FROM ' . Database::table('shop_coupon_claims') . ' cl
             INNER JOIN ' . Database::table('shop_coupons') . ' c ON c.id = cl.coupon_id
             WHERE cl.id = ?',
            [$claimId]
        );
    }

    /**
     * 计算某优惠券可减免金额
     */
    public static function discountFor(array $coupon, float $goodsAmount): float
    {
        if ($goodsAmount < (float)$coupon['min_amount']) {
            return 0.0;
        }
        $value = (float)$coupon['value'];
        if ((string)$coupon['type'] === 'percent') {
            $d = $goodsAmount * min(100, max(0, $value)) / 100;
        } else {
            $d = $value;
        }
        return round(min($goodsAmount, max(0, $d)), 2);
    }

    public static function label(array $c): string
    {
        $unit = (string)$c['type'] === 'percent'
            ? '减' . rtrim(rtrim(number_format((float)$c['value'], 2, '.', ''), '0'), '.') . '%'
            : '减' . money((float)$c['value']);
        $min = (float)($c['min_amount'] ?? 0);
        return '满' . rtrim(rtrim(number_format($min, 2, '.', ''), '0'), '.') . '可用 · ' . $unit;
    }
}
