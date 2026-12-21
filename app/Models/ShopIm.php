<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Settings;

/**
 * 商城在线消息（买卖双方 IM + 平台客服会话）
 *
 * 会话表 shop_conversations：type=item 买卖咨询（user_id 买家 / target_id 卖家 / shop_id），
 * type=service 平台客服（user_id 咨询用户 / target_id=0）。一个 buy-sell/客服 组合只有一条会话。
 * 消息表 shop_messages：sender_role = user（买家）/ seller（卖家）/ admin（平台客服）/ system（系统提示）。
 */
class ShopIm
{
    /** 单条消息最大长度（字符） */
    public const MSG_MAX = 1000;

    private static function t(string $name): string
    {
        return Database::table($name);
    }

    public static function enabled(): bool
    {
        return (int)Settings::get('shop_enable', 1) === 1
            && (int)Settings::get('shop_im_enable', 1) === 1;
    }

    public static function pollMs(): int
    {
        return max(1500, min(10000, (int)Settings::get('shop_im_poll_ms', 3000)));
    }

    public static function find(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        try {
            return Database::fetch('SELECT * FROM ' . self::t('shop_conversations') . ' WHERE id = ? LIMIT 1', [$id]);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /* ==================== 会话 ==================== */

    /**
     * 查找或创建会话；创建 / 上下文变化时写入一条系统提示。
     * item 会话：user_id 始终是买家、target_id 始终是卖家（任何一方发起都一样）。
     */
    public static function startConversation(int $buyerId, int $sellerId, int $shopId = 0, string $type = 'item', int $itemId = 0, int $orderId = 0): ?array
    {
        $type = $type === 'service' ? 'service' : 'item';
        if ($type === 'service') {
            $sellerId = 0;
            $shopId = 0;
            $itemId = 0;
            $orderId = 0;
        }
        if ($buyerId <= 0) {
            return null;
        }
        if ($type === 'item' && ($sellerId <= 0 || $sellerId === $buyerId)) {
            return null;
        }
        $t = self::t('shop_conversations');
        $find = static function () use ($t, $type, $buyerId, $sellerId, $shopId): ?array {
            return Database::fetch(
                'SELECT * FROM ' . $t . ' WHERE type = ? AND user_id = ? AND target_id = ? AND shop_id = ? LIMIT 1',
                [$type, $buyerId, $sellerId, $shopId]
            );
        };
        $conv = $find();
        $created = false;
        if (!$conv) {
            $now = date('Y-m-d H:i:s');
            try {
                Database::insert('shop_conversations', [
                    'type' => $type,
                    'user_id' => $buyerId,
                    'target_id' => $sellerId,
                    'shop_id' => $shopId,
                    'item_id' => $itemId,
                    'order_id' => $orderId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $created = true;
            } catch (\Throwable $e) {
                // 唯一键冲突（并发同时发起）时重新读取已有会话
            }
            $conv = $find();
            if (!$conv) {
                return null;
            }
        }
        if ($type === 'service') {
            if ($created) {
                $welcome = trim((string)Settings::get('shop_im_welcome', '您好，这里是平台在线客服。请描述你遇到的问题（如订单号、商品、退款纠纷等），客服会尽快回复你。'));
                if ($welcome === '') {
                    $welcome = '您好，这里是平台在线客服，请描述你遇到的问题，客服会尽快回复你。';
                }
                self::postSystem((int)$conv['id'], $welcome);
            }
            return self::find((int)$conv['id']);
        }

        $patch = [];
        if ($itemId > 0 && (int)$conv['item_id'] !== $itemId) {
            $patch['item_id'] = $itemId;
        }
        if ($orderId > 0 && (int)$conv['order_id'] !== $orderId) {
            $patch['order_id'] = $orderId;
        }
        $changed = false;
        if ($patch) {
            $patch['updated_at'] = date('Y-m-d H:i:s');
            Database::update('shop_conversations', $patch, 'id = ?', [(int)$conv['id']]);
            $conv = self::find((int)$conv['id']) ?? $conv;
            $changed = true;
        }
        if ($created || $changed) {
            $ctx = self::contextText((int)$conv['item_id'], (int)$conv['order_id'], (int)$conv['shop_id']);
            if ($ctx !== '') {
                self::postSystem((int)$conv['id'], ($created ? '' : '更新咨询：') . $ctx);
            }
        }
        return self::find((int)$conv['id']);
    }

    private static function contextText(int $itemId, int $orderId, int $shopId): string
    {
        $parts = [];
        if ($orderId > 0) {
            $o = ShopOrder::find($orderId);
            if ($o) {
                $parts[] = '关联订单 ' . (string)$o['order_no'];
            }
        }
        if ($itemId > 0) {
            $it = ShopItem::find($itemId);
            if ($it) {
                $parts[] = '咨询商品 ' . (string)$it['title'];
            }
        }
        if (!$parts && $shopId > 0) {
            $s = ShopShop::find($shopId);
            if ($s) {
                $parts[] = '咨询店铺 ' . (string)$s['name'];
            }
        }
        return implode(' · ', $parts);
    }

    public static function postSystem(int $convId, string $content): int
    {
        $content = trim($content);
        if ($convId <= 0 || $content === '') {
            return 0;
        }
        $now = date('Y-m-d H:i:s');
        $text = mb_substr($content, 0, 500);
        $mid = Database::insert('shop_messages', [
            'conversation_id' => $convId,
            'sender_id' => 0,
            'receiver_id' => 0,
            'sender_role' => 'system',
            'content' => $text,
            'is_read' => 1,
            'created_at' => $now,
        ]);
        Database::update('shop_conversations', [
            'last_message_id' => $mid,
            'last_message' => mb_substr($text, 0, 200),
            'last_sender_id' => 0,
            'last_at' => $now,
        ], 'id = ?', [$convId]);
        return $mid;
    }

    /* ==================== 消息 ==================== */

    public static function fetchMessage(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        return Database::fetch('SELECT * FROM ' . self::t('shop_messages') . ' WHERE id = ? LIMIT 1', [$id]);
    }

    /**
     * 发送消息
     * @return array{0:bool,1:string,2:?array}
     */
    public static function sendMessage(int $convId, int $senderId, string $content, string $role): array
    {
        $conv = self::find($convId);
        if (!$conv) {
            return [false, '会话不存在', null];
        }
        $content = trim($content);
        if ($content === '') {
            return [false, '消息内容不能为空', null];
        }
        if (mb_strlen($content) > self::MSG_MAX) {
            $content = mb_substr($content, 0, self::MSG_MAX);
        }
        if ($role === 'user') {
            if ($senderId !== (int)$conv['user_id']) {
                return [false, '无权在该会话发言', null];
            }
        } elseif ($role === 'seller') {
            if ((string)$conv['type'] !== 'item' || $senderId !== (int)$conv['target_id']) {
                return [false, '无权在该会话发言', null];
            }
        } elseif ($role === 'admin') {
            if ((string)$conv['type'] !== 'service') {
                return [false, '该会话不支持平台客服直接回复', null];
            }
        } else {
            return [false, '消息角色无效', null];
        }
        if ($role === 'user' && (int)$conv['target_id'] > 0) {
            try {
                if (Message::isBlocked((int)$conv['target_id'], $senderId)) {
                    return [false, '对方已将你加入黑名单，无法发送消息', null];
                }
            } catch (\Throwable $e) {
            }
        }

        $isService = (string)$conv['type'] === 'service';
        $receiver = 0;
        if (!$isService) {
            $receiver = $role === 'user' ? (int)$conv['target_id'] : (int)$conv['user_id'];
        } elseif ($role === 'admin') {
            $receiver = (int)$conv['user_id'];
        }

        $prevTargetUnread = (int)$conv['target_unread'];
        $prevUserUnread = (int)$conv['user_unread'];
        $now = date('Y-m-d H:i:s');
        $preview = self::previewText($content);
        $mid = Database::insert('shop_messages', [
            'conversation_id' => $convId,
            'sender_id' => $senderId,
            'receiver_id' => $receiver,
            'sender_role' => $role,
            'content' => $content,
            'is_read' => 0,
            'created_at' => $now,
        ]);

        $unreadSql = $role === 'user' ? 'target_unread = target_unread + 1' : 'user_unread = user_unread + 1';
        Database::query(
            'UPDATE ' . self::t('shop_conversations')
            . ' SET last_message_id = ?, last_message = ?, last_sender_id = ?, last_at = ?, ' . $unreadSql . ' WHERE id = ?',
            [$mid, mb_substr($preview, 0, 180), $senderId, $now, $convId]
        );
        // 发送方自己这一侧已读清零（管理员 / 卖家在别处查看后回复同理）
        if ($role === 'user') {
            Database::update('shop_conversations', ['user_unread' => 0], 'id = ?', [$convId]);
        } else {
            Database::update('shop_conversations', ['target_unread' => 0], 'id = ?', [$convId]);
        }

        $short = mb_substr($preview, 0, 60);
        $buyer = User::find((int)$conv['user_id']);
        $buyerName = self::nameOf($buyer, (int)$conv['user_id']);
        try {
            if ($isService) {
                if ($role === 'user') {
                    // 客服侧此前没有待回复时才提醒管理员，避免连续追发反复刷通知
                    if ($prevTargetUnread === 0) {
                        Notification::notifyAdmins(
                            'shop_im',
                            '新的客服咨询',
                            $buyerName . '：' . $short,
                            url('admin/shop-im/view/' . $convId),
                            $senderId
                        );
                    }
                } elseif ($role === 'admin') {
                    if ($prevUserUnread === 0) {
                        Notification::safe(
                            (int)$conv['user_id'],
                            'shop_im',
                            '平台客服回复了你',
                            $short,
                            url('shop/messages/' . $convId),
                            $senderId
                        );
                    }
                }
            } elseif ($role === 'user') {
                if ($prevTargetUnread === 0) {
                    Notification::safe(
                        (int)$conv['target_id'],
                        'shop_im',
                        '收到新的商品咨询',
                        $buyerName . '：' . $short,
                        url('shop/messages/' . $convId),
                        $senderId
                    );
                }
            } elseif ($role === 'seller') {
                if ($prevUserUnread === 0) {
                    Notification::safe(
                        (int)$conv['user_id'],
                        'shop_im',
                        '卖家给你发来消息',
                        $short,
                        url('shop/messages/' . $convId),
                        $senderId
                    );
                }
            }
        } catch (\Throwable $e) {
        }

        return [true, '已发送', self::fetchMessage($mid)];
    }

    /**
     * 读取会话消息（afterId>0 时只取更新的，用于轮询）；返回按 id 升序
     */
    public static function messagesFor(int $convId, int $afterId = 0, int $limit = 200): array
    {
        $limit = max(1, min(500, $limit));
        try {
            if ($afterId > 0) {
                return Database::fetchAll(
                    'SELECT * FROM ' . self::t('shop_messages') . ' WHERE conversation_id = ? AND id > ? ORDER BY id ASC LIMIT ' . $limit,
                    [$convId, $afterId]
                );
            }
            $rows = Database::fetchAll(
                'SELECT * FROM ' . self::t('shop_messages') . ' WHERE conversation_id = ? ORDER BY id DESC LIMIT ' . $limit,
                [$convId]
            );
            return array_reverse($rows);
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * 标记已读：普通用户 / 卖家只清自己一侧的未读；$asAdmin 用于后台客服查看
     */
    public static function markRead(int $convId, int $viewerId, bool $asAdmin = false): void
    {
        $conv = self::find($convId);
        if (!$conv) {
            return;
        }
        try {
            if ($asAdmin) {
                if ((string)$conv['type'] === 'service') {
                    Database::update('shop_conversations', ['target_unread' => 0], 'id = ?', [$convId]);
                }
                Database::query(
                    'UPDATE ' . self::t('shop_messages') . " SET is_read = 1 WHERE conversation_id = ? AND sender_role = 'user' AND is_read = 0",
                    [$convId]
                );
                return;
            }
            if ((int)$conv['user_id'] === $viewerId) {
                Database::update('shop_conversations', ['user_unread' => 0], 'id = ?', [$convId]);
                Database::query(
                    'UPDATE ' . self::t('shop_messages') . " SET is_read = 1 WHERE conversation_id = ? AND sender_id <> ? AND sender_role <> 'system' AND is_read = 0",
                    [$convId, $viewerId]
                );
            } elseif ((int)$conv['target_id'] === $viewerId) {
                Database::update('shop_conversations', ['target_unread' => 0], 'id = ?', [$convId]);
                Database::query(
                    'UPDATE ' . self::t('shop_messages') . " SET is_read = 1 WHERE conversation_id = ? AND sender_id <> ? AND sender_role <> 'system' AND is_read = 0",
                    [$convId, $viewerId]
                );
            }
        } catch (\Throwable $e) {
        }
    }

    /* ==================== 未读 / 在线状态 ==================== */

    /** 用户总未读（买家未读 + 作为卖家的未读） */
    public static function unreadTotal(int $uid): int
    {
        if ($uid <= 0) {
            return 0;
        }
        try {
            return (int)Database::value(
                'SELECT COALESCE(SUM(CASE WHEN user_id = ? THEN user_unread ELSE target_unread END), 0) FROM ' . self::t('shop_conversations')
                . ' WHERE user_id = ? OR target_id = ?',
                [$uid, $uid, $uid],
                0
            );
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** 后台：平台客服会话待回复数（所有用户发来且未被客服查看的消息） */
    public static function serviceUnread(): int
    {
        try {
            return (int)Database::value(
                'SELECT COALESCE(SUM(target_unread), 0) FROM ' . self::t('shop_conversations') . " WHERE type = 'service'",
                [],
                0
            );
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** 是否有管理员 5 分钟内活跃，用于客服在线状态 */
    public static function serviceOnline(): bool
    {
        try {
            $c = (int)Database::value(
                'SELECT COUNT(*) FROM ' . self::t('users') . ' WHERE status = 1 AND last_active_at >= ? AND (group_id IN (1,2) OR is_admin = 1)',
                [date('Y-m-d H:i:s', time() - 300)],
                0
            );
            return $c > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /* ==================== 前台数据 ==================== */

    /** 我的会话列表（买家 + 卖家 + 平台客服） */
    public static function conversations(int $uid, int $limit = 80): array
    {
        if ($uid <= 0) {
            return [];
        }
        $limit = max(1, min(200, $limit));
        try {
            $rows = Database::fetchAll(
                'SELECT * FROM ' . self::t('shop_conversations')
                . ' WHERE user_id = ? OR target_id = ? ORDER BY COALESCE(last_at, created_at) DESC, id DESC LIMIT ' . $limit,
                [$uid, $uid]
            );
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows as $r) {
            $out[] = self::enrich($r, $uid, false);
        }
        return $out;
    }

    /** 前台会话详情（含上下文商品 / 订单 / 店铺） */
    public static function threadFor(int $id, int $uid): ?array
    {
        $conv = self::find($id);
        if (!$conv) {
            return null;
        }
        if ((int)$conv['user_id'] !== $uid && (int)$conv['target_id'] !== $uid) {
            return null;
        }
        $conv = self::enrich($conv, $uid, true);
        $conv['service_online'] = self::serviceOnline();
        return $conv;
    }

    public static function enrich(array $conv, int $viewerId, bool $withContext = false): array
    {
        $isService = (string)$conv['type'] === 'service';
        $isBuyer = (int)$conv['user_id'] === $viewerId;
        $conv['is_service'] = $isService;
        $conv['is_buyer'] = $isBuyer;
        $conv['my_role'] = $isBuyer ? 'user' : 'seller';
        $conv['unread'] = $isBuyer ? (int)$conv['user_unread'] : (int)$conv['target_unread'];
        $conv['href'] = url('shop/messages/' . (int)$conv['id']);
        $conv['last_preview'] = (string)($conv['last_message'] ?? '');
        $conv['last_time'] = !empty($conv['last_at']) ? time_ago((string)$conv['last_at']) : '';
        if ($isService) {
            $online = self::serviceOnline();
            $conv['title'] = '平台客服';
            $conv['subtitle'] = $online ? '在线 · 官方客服' : '离线留言 · 客服上线后回复';
            $conv['peer'] = null;
            $conv['peer_id'] = 0;
            $conv['peer_name'] = '平台客服';
            $conv['avatar'] = '';
            $conv['avatar_text'] = '客';
            $conv['service_online'] = $online;
        } else {
            $peerId = $isBuyer ? (int)$conv['target_id'] : (int)$conv['user_id'];
            $peer = $peerId > 0 ? User::find($peerId) : null;
            $peerName = self::nameOf($peer, $peerId);
            $conv['peer'] = $peer;
            $conv['peer_id'] = $peerId;
            $conv['peer_name'] = $peerName;
            $conv['title'] = $peerName;
            $conv['subtitle'] = $isBuyer ? '卖家' : '买家咨询';
            $conv['avatar'] = avatar_url($peer ?: ['avatar' => '']);
            $conv['avatar_text'] = mb_substr($peerName, 0, 1);
            $conv['service_online'] = false;
        }
        if ($withContext) {
            $shop = (int)$conv['shop_id'] > 0 ? ShopShop::find((int)$conv['shop_id']) : null;
            $item = (int)$conv['item_id'] > 0 ? ShopItem::find((int)$conv['item_id']) : null;
            $order = (int)$conv['order_id'] > 0 ? ShopOrder::find((int)$conv['order_id']) : null;
            $conv['shop'] = $shop;
            $conv['item'] = $item;
            $conv['order'] = $order;
            $conv['shop_name'] = (string)($shop['name'] ?? '');
            $conv['item_title'] = (string)($item['title'] ?? '');
            $conv['item_image'] = $item ? ShopItem::primaryImage($item) : '';
            $conv['item_price'] = $item ? (float)$item['price'] : 0.0;
            $conv['order_no'] = (string)($order['order_no'] ?? '');
            $conv['order_status'] = (string)($order['status'] ?? '');
            $conv['buyer'] = $isBuyer ? null : User::find((int)$conv['user_id']);
            $conv['seller'] = User::find((int)$conv['target_id']);
        }
        return $conv;
    }

    /* ==================== 后台数据 ==================== */

    private static function adminBaseQuery(): string
    {
        $T = static fn(string $n): string => self::t($n);
        return 'SELECT c.*,'
            . ' u.username AS buyer_username, u.nickname AS buyer_nickname, u.avatar AS buyer_avatar,'
            . ' su.username AS seller_username, su.nickname AS seller_nickname, su.avatar AS seller_avatar,'
            . ' sh.name AS shop_name, i.title AS item_title, o.order_no AS order_no, o.status AS order_status'
            . ' FROM ' . $T('shop_conversations') . ' c'
            . ' LEFT JOIN ' . $T('users') . ' u ON u.id = c.user_id'
            . ' LEFT JOIN ' . $T('users') . ' su ON su.id = c.target_id'
            . ' LEFT JOIN ' . $T('shop_shops') . ' sh ON sh.id = c.shop_id'
            . ' LEFT JOIN ' . $T('shop_items') . ' i ON i.id = c.item_id'
            . ' LEFT JOIN ' . $T('shop_orders') . ' o ON o.id = c.order_id';
    }

    public static function adminConversations(string $type = '', string $kw = '', int $limit = 200): array
    {
        $where = '1=1';
        $params = [];
        if ($type === 'service' || $type === 'item') {
            $where .= ' AND c.type = ?';
            $params[] = $type;
        }
        $kw = trim($kw);
        if ($kw !== '') {
            $like = '%' . $kw . '%';
            $where .= ' AND (u.username LIKE ? OR u.nickname LIKE ? OR c.last_message LIKE ? OR o.order_no LIKE ? OR sh.name LIKE ? OR i.title LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like, $like);
        }
        try {
            $rows = Database::fetchAll(
                self::adminBaseQuery() . ' WHERE ' . $where . ' ORDER BY COALESCE(c.last_at, c.created_at) DESC, c.id DESC LIMIT ' . max(1, min(500, $limit)),
                $params
            );
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($rows as $r) {
            $out[] = self::adminEnrich($r);
        }
        return $out;
    }

    public static function adminFind(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        try {
            $row = Database::fetch(self::adminBaseQuery() . ' WHERE c.id = ? LIMIT 1', [$id]);
        } catch (\Throwable $e) {
            return null;
        }
        return $row ? self::adminEnrich($row) : null;
    }

    private static function adminEnrich(array $row): array
    {
        $isService = (string)$row['type'] === 'service';
        $buyerName = trim((string)($row['buyer_nickname'] ?? '')) !== ''
            ? (string)$row['buyer_nickname']
            : ((string)($row['buyer_username'] ?? '') !== '' ? (string)$row['buyer_username'] : ('用户#' . (int)$row['user_id']));
        $sellerName = trim((string)($row['seller_nickname'] ?? '')) !== ''
            ? (string)$row['seller_nickname']
            : ((string)($row['seller_username'] ?? '') !== '' ? (string)$row['seller_username'] : ('用户#' . (int)$row['target_id']));
        $row['is_service'] = $isService;
        $row['buyer_name'] = $buyerName;
        $row['buyer_avatar_url'] = avatar_url(['avatar' => (string)($row['buyer_avatar'] ?? '')]);
        $row['seller_name'] = $sellerName;
        $row['title'] = $buyerName;
        $row['subtitle'] = $isService
            ? '平台客服会话'
            : ('卖家：' . $sellerName . ((string)($row['shop_name'] ?? '') !== '' ? ' · ' . (string)$row['shop_name'] : ''));
        $row['unread'] = $isService ? (int)$row['target_unread'] : 0;
        $row['avatar'] = $row['buyer_avatar_url'];
        $row['avatar_text'] = mb_substr($buyerName, 0, 1);
        $row['href'] = admin_url('shop-im/view/' . (int)$row['id']);
        $row['last_preview'] = (string)($row['last_message'] ?? '');
        $row['last_time'] = !empty($row['last_at']) ? time_ago((string)$row['last_at']) : '';
        return $row;
    }

    /* ==================== 消息渲染数据（前后台共用） ==================== */

    /**
     * 会话参与者（买家 / 卖家）用于消息展示
     * @return array{user:?array,seller:?array}
     */
    public static function participants(array $conv): array
    {
        $out = ['user' => null, 'seller' => null];
        if ((int)($conv['user_id'] ?? 0) > 0) {
            $out['user'] = User::find((int)$conv['user_id']);
        }
        if ((int)($conv['target_id'] ?? 0) > 0) {
            $out['seller'] = User::find((int)$conv['target_id']);
        }
        return $out;
    }

    /**
     * 把一条消息转为前端渲染所需数据（html 已做安全转义与表情 / 图片渲染）
     *
     * @param array{user:?array,seller:?array}|null $users
     */
    public static function payload(array $m, array $conv, int $viewerId, ?array $users = null): array
    {
        $role = (string)($m['sender_role'] ?? 'user');
        $time = format_date((string)($m['created_at'] ?? 'now'));
        $html = nl2br(chat_content_html((string)($m['content'] ?? '')), false);
        if ($role === 'system') {
            return [
                'id' => (int)($m['id'] ?? 0),
                'role' => 'system',
                'is_system' => true,
                'mine' => false,
                'name' => '',
                'tag' => '',
                'avatar' => '',
                'html' => $html,
                'time' => $time,
            ];
        }
        $users = $users ?? self::participants($conv);
        $name = '';
        $tag = '';
        $avatar = avatar_url(['avatar' => '']);
        if ($role === 'user') {
            $u = $users['user'] ?? null;
            $name = self::nameOf($u, (int)$conv['user_id']);
            $tag = '买家';
            $avatar = avatar_url($u ?: ['avatar' => '']);
        } elseif ($role === 'seller') {
            $u = $users['seller'] ?? null;
            $name = self::nameOf($u, (int)$conv['target_id']);
            $tag = '卖家';
            $avatar = avatar_url($u ?: ['avatar' => '']);
        } else {
            $name = '平台客服';
            $tag = '官方客服';
        }
        return [
            'id' => (int)($m['id'] ?? 0),
            'role' => $role,
            'is_system' => false,
            'mine' => (int)($m['sender_id'] ?? 0) === $viewerId && $viewerId > 0,
            'name' => $name,
            'tag' => $tag,
            'avatar' => $avatar,
            'html' => $html,
            'time' => $time,
        ];
    }

    /* ==================== 工具 ==================== */

    public static function nameOf(?array $user, int $fallbackId = 0): string
    {
        if ($user) {
            $n = trim((string)($user['nickname'] ?? ''));
            if ($n !== '') {
                return $n;
            }
            $u = trim((string)($user['username'] ?? ''));
            if ($u !== '') {
                return $u;
            }
        }
        return $fallbackId > 0 ? ('用户#' . $fallbackId) : '用户';
    }

    /** 列表预览文本：去掉 Markdown 图片语法与换行 */
    public static function previewText(string $content): string
    {
        $c = preg_replace('/!\[[^\]]*\]\([^)]*\)/u', '[图片]', $content) ?? $content;
        $c = strip_tags($c);
        $c = preg_replace('/\s+/u', ' ', $c) ?? $c;
        return trim($c);
    }
}
