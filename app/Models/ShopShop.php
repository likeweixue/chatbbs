<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * 商家店铺 / 余额流水 / 提现
 */
class ShopShop
{
    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM ' . Database::table('shop_shops') . ' WHERE id = ?', [$id]);
    }

    public static function findByUser(int $userId): ?array
    {
        return Database::fetch('SELECT * FROM ' . Database::table('shop_shops') . ' WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$userId]);
    }

    public static function all(): array
    {
        return Database::fetchAll(
            'SELECT s.*, u.username, u.nickname FROM ' . Database::table('shop_shops') . ' s
             LEFT JOIN ' . Database::table('users') . ' u ON u.id = s.user_id ORDER BY s.id DESC'
        );
    }

    public static function create(array $data): int
    {
        return Database::insert('shop_shops', array_merge(['created_at' => date('Y-m-d H:i:s')], $data));
    }

    public static function update(int $id, array $data): int
    {
        return Database::update('shop_shops', $data, 'id = ?', ['i' => $id]);
    }

    public static function isActive(int $shopId): bool
    {
        $s = self::find($shopId);
        return $s && (int)$s['status'] === 1;
    }

    /**
     * 商家余额变动（失败返回 false）
     */
    public static function changeBalance(int $shopId, float $amount, string $type, string $note = '', int $relatedId = 0, bool $allowNegative = false): bool
    {
        if ($shopId <= 0 || round($amount, 2) == 0.0) {
            return false;
        }
        $shop = self::find($shopId);
        if (!$shop) {
            return false;
        }
        $newBalance = round((float)$shop['balance'] + $amount, 2);
        if ($newBalance < 0 && !$allowNegative) {
            return false;
        }
        Database::update('shop_shops', ['balance' => $newBalance], 'id = ?', ['i' => $shopId]);
        Database::insert('shop_balance_logs', [
            'shop_id' => $shopId,
            'amount' => round($amount, 2),
            'balance' => $newBalance,
            'type' => $type,
            'note' => mb_substr($note, 0, 250),
            'related_id' => $relatedId,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        return true;
    }

    public static function balanceLogs(int $shopId, int $limit = 50): array
    {
        return Database::fetchAll(
            'SELECT * FROM ' . Database::table('shop_balance_logs') . ' WHERE shop_id = ? ORDER BY id DESC LIMIT ' . max(1, $limit),
            [$shopId]
        );
    }

    public static function withdrawsByShop(int $shopId, int $limit = 50): array
    {
        return Database::fetchAll(
            'SELECT * FROM ' . Database::table('shop_withdraws') . ' WHERE shop_id = ? ORDER BY id DESC LIMIT ' . max(1, $limit),
            [$shopId]
        );
    }

    public static function withdrawsAll(string $status = ''): array
    {
        $where = '1=1';
        $params = [];
        if ($status !== '' && in_array($status, ['0', '1', '2'], true)) {
            $where .= ' AND w.status = ?';
            $params[] = (int)$status;
        }
        return Database::fetchAll(
            'SELECT w.*, s.name AS shop_name, u.username FROM ' . Database::table('shop_withdraws') . ' w
             LEFT JOIN ' . Database::table('shop_shops') . ' s ON s.id = w.shop_id
             LEFT JOIN ' . Database::table('users') . ' u ON u.id = w.user_id
             WHERE ' . $where . ' ORDER BY w.id DESC LIMIT 200',
            $params
        );
    }

    public static function findWithdraw(int $id): ?array
    {
        return Database::fetch('SELECT * FROM ' . Database::table('shop_withdraws') . ' WHERE id = ?', [$id]);
    }

    public static function createWithdraw(array $data): int
    {
        return Database::insert('shop_withdraws', array_merge(['created_at' => date('Y-m-d H:i:s')], $data));
    }

    public static function updateWithdraw(int $id, array $data): int
    {
        return Database::update('shop_withdraws', $data, 'id = ?', ['i' => $id]);
    }
}
