<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class ShopReview
{
    public static function byItem(int $itemId, int $limit = 20): array
    {
        return Database::fetchAll(
            'SELECT r.*, u.avatar, u.nickname FROM ' . Database::table('shop_reviews') . ' r
             LEFT JOIN ' . Database::table('users') . ' u ON u.id = r.user_id
             WHERE r.item_id = ? AND r.status = 1 ORDER BY r.id DESC LIMIT ' . max(1, $limit),
            [$itemId]
        );
    }

    public static function adminList(int $page = 1, int $perPage = 20): array
    {
        $total = (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('shop_reviews'), [], 0);
        $offset = max(0, ($page - 1) * $perPage);
        $items = Database::fetchAll(
            'SELECT r.*, i.title AS item_title FROM ' . Database::table('shop_reviews') . ' r
             LEFT JOIN ' . Database::table('shop_items') . ' i ON i.id = r.item_id
             ORDER BY r.id DESC LIMIT ' . $offset . ',' . $perPage
        );
        return ['total' => $total, 'items' => $items];
    }

    /**
     * 商家中心：属于当前卖家的评价
     */
    public static function bySeller(int $userId, int $page = 1, int $perPage = 20): array
    {
        $where = 'o.seller_id = ?';
        $total = (int)Database::value(
            'SELECT COUNT(*) FROM ' . Database::table('shop_reviews') . ' r
             INNER JOIN ' . Database::table('shop_orders') . ' o ON o.id = r.order_id
             WHERE ' . $where,
            [$userId], 0
        );
        $offset = max(0, ($page - 1) * $perPage);
        $items = Database::fetchAll(
            'SELECT r.*, i.title AS item_title, o.order_no
             FROM ' . Database::table('shop_reviews') . ' r
             INNER JOIN ' . Database::table('shop_orders') . ' o ON o.id = r.order_id
             LEFT JOIN ' . Database::table('shop_items') . ' i ON i.id = r.item_id
             WHERE ' . $where . ' ORDER BY r.id DESC LIMIT ' . $offset . ',' . $perPage,
            [$userId]
        );
        return ['total' => $total, 'items' => $items];
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM ' . Database::table('shop_reviews') . ' WHERE id = ?', [$id]);
    }

    public static function findByOrderItem(int $orderItemId): ?array
    {
        return Database::fetch('SELECT * FROM ' . Database::table('shop_reviews') . ' WHERE order_item_id = ?', [$orderItemId]);
    }

    /**
     * 解析 JSON / 换行文本图片列表
     *
     * @return string[]
     */
    public static function images($raw): array
    {
        $raw = is_array($raw) ? $raw : trim((string)$raw);
        if ($raw === '' || $raw === []) {
            return [];
        }
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $raw = $decoded;
            } else {
                $raw = preg_split('/[\r\n,]+/', $raw) ?: [];
            }
        }
        $out = [];
        foreach ((array)$raw as $u) {
            $u = trim((string)$u);
            if ($u !== '') {
                $out[] = $u;
            }
        }
        return array_values(array_unique($out));
    }

    /**
     * 追评（每条评价仅可追评一次）
     */
    public static function append(int $reviewId, int $userId, string $content, array $images = []): array
    {
        $r = self::find($reviewId);
        if (!$r || (int)$r['user_id'] !== $userId) {
            return [false, '评价不存在'];
        }
        if (!empty($r['append_at'])) {
            return [false, '该评价已追评过了'];
        }
        $content = trim($content);
        if (mb_strlen($content) > 500) {
            $content = mb_substr($content, 0, 500);
        }
        $images = array_slice(array_values(array_filter(array_map('trim', $images))), 0, 3);
        if ($content === '' && !$images) {
            return [false, '请填写追评内容或上传图片'];
        }
        Database::update('shop_reviews', [
            'append_content' => $content,
            'append_images' => $images ? json_encode($images, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            'append_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', ['i' => $reviewId]);
        return [true, '追评已发布'];
    }

    /**
     * 商家回复评价
     */
    public static function reply(int $reviewId, string $reply): array
    {
        $r = self::find($reviewId);
        if (!$r) {
            return [false, '评价不存在'];
        }
        $reply = trim($reply);
        if ($reply === '') {
            return [false, '回复内容不能为空'];
        }
        if (mb_strlen($reply) > 500) {
            $reply = mb_substr($reply, 0, 500);
        }
        Database::update('shop_reviews', [
            'reply' => $reply,
            'reply_at' => date('Y-m-d H:i:s'),
        ], 'id = ?', ['i' => $reviewId]);
        return [true, '回复已保存'];
    }

    public static function create(array $data): int
    {
        return Database::insert('shop_reviews', array_merge(['created_at' => date('Y-m-d H:i:s')], $data));
    }
}
