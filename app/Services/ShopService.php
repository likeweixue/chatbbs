<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Session;
use App\Core\Settings;
use App\Models\Currency;
use App\Models\Notification;
use App\Models\ShopComplaint;
use App\Models\ShopCoupon;
use App\Models\ShopItem;
use App\Models\ShopOrder;
use App\Models\ShopShop;

/**
 * 商城核心业务：下单、库存、支付、发货、收货、结算、退款、提现
 */
class ShopService
{
    /* ==================== 商品行解析与运费 ==================== */

    /**
     * 解析一条购买行（商品 + 规格 + 数量），返回单价/库存/标题等
     *
     * @return array{0:bool,1:mixed}
     */
    public static function resolveLine(int $itemId, int $skuId, int $qty, int $buyerId): array
    {
        $item = ShopItem::find($itemId);
        if (!$item) {
            return [false, '商品不存在'];
        }
        if ((int)$item['status'] !== 1 || (int)$item['audit_status'] !== 1) {
            return [false, '「' . $item['title'] . '」已下架或未通过审核'];
        }
        if ((int)$item['user_id'] === $buyerId) {
            return [false, '不能购买自己发布的商品'];
        }
        if ((int)$item['shop_id'] > 0) {
            $shop = ShopShop::find((int)$item['shop_id']);
            if (!$shop || (int)$shop['status'] !== 1) {
                return [false, '「' . $item['title'] . '」所属店铺已暂停营业'];
            }
        }
        $skus = ShopItem::skus($itemId);
        $sku = null;
        if ($skus) {
            if ($skuId <= 0) {
                return [false, '请选择「' . $item['title'] . '」的规格'];
            }
            foreach ($skus as $s) {
                if ((int)$s['id'] === $skuId) {
                    $sku = $s;
                    break;
                }
            }
            if (!$sku) {
                return [false, '所选商品规格不存在或已下架'];
            }
            $price = (float)$sku['price'];
            $stock = (int)$sku['stock'];
            $skuName = (string)$sku['name'];
            $image = trim((string)$sku['image']) !== '' ? (string)$sku['image'] : ShopItem::primaryImage($item);
        } else {
            if ($skuId > 0) {
                return [false, '商品规格已失效'];
            }
            $price = (float)$item['price'];
            $stock = (int)$item['stock'];
            $skuName = '';
            $image = ShopItem::primaryImage($item);
        }
        $qty = max(1, min(9999, $qty));
        if ($stock < $qty) {
            return [false, '「' . $item['title'] . '」库存不足（剩余 ' . max(0, $stock) . ' 件）'];
        }
        return [true, [
            'item' => $item,
            'item_id' => (int)$item['id'],
            'sku_id' => $sku ? (int)$sku['id'] : 0,
            'title' => (string)$item['title'],
            'sku_name' => $skuName,
            'image' => $image,
            'price' => round($price, 2),
            'quantity' => $qty,
            'subtotal' => round($price * $qty, 2),
            'shop_id' => (int)$item['shop_id'],
            'seller_id' => (int)$item['user_id'],
        ]];
    }

    /**
     * 单条商品运费（按运费模板或商品固定运费）
     */
    public static function lineShipping(array $item, float $subtotal, string $province): float
    {
        $tplId = (int)($item['shipping_template_id'] ?? 0);
        if ($tplId > 0) {
            $tpl = Database::fetch('SELECT * FROM ' . Database::table('shop_shipping_templates') . ' WHERE id = ?', [$tplId]);
            if ($tpl) {
                $free = (float)$tpl['free_threshold'];
                if ($free > 0 && $subtotal >= $free) {
                    return 0.0;
                }
                $fee = (float)$tpl['base_fee'];
                $regions = json_decode((string)($tpl['regions'] ?? ''), true);
                if (is_array($regions) && $province !== '') {
                    foreach ($regions as $r) {
                        $areas = (string)($r['areas'] ?? '');
                        if ($areas !== '' && str_contains($areas, $province)) {
                            $fee = (float)($r['fee'] ?? $fee);
                            break;
                        }
                    }
                }
                return round(max(0, $fee), 2);
            }
        }
        return round(max(0, (float)($item['shipping_fee'] ?? 0)), 2);
    }

    /* ==================== 报价 ==================== */

    /**
     * 计算订单金额（不落库）
     *
     * @param array<int, array{item_id:int,sku_id?:int,quantity?:int}> $lines
     * @return array{ok:bool,msg:string,groups?:array,totals?:array}
     */
    public static function quote(array $lines, int $userId, int $couponClaimId = 0, string $province = ''): array
    {
        if (!$lines) {
            return ['ok' => false, 'msg' => '请选择要购买的商品'];
        }
        $groups = [];
        foreach ($lines as $ln) {
            $itemId = (int)($ln['item_id'] ?? 0);
            $skuId = (int)($ln['sku_id'] ?? 0);
            $qty = max(1, (int)($ln['quantity'] ?? 1));
            [$ok, $res] = self::resolveLine($itemId, $skuId, $qty, $userId);
            if (!$ok) {
                return ['ok' => false, 'msg' => (string)$res];
            }
            $sid = (int)$res['shop_id'];
            if (!isset($groups[$sid])) {
                $groups[$sid] = [
                    'shop_id' => $sid,
                    'seller_id' => (int)$res['seller_id'],
                    'items' => [],
                    'goods_amount' => 0.0,
                    'shipping_fee' => 0.0,
                    'discount_amount' => 0.0,
                    'pay_amount' => 0.0,
                    'coupon_id' => 0,
                    'coupon_claim_id' => 0,
                    'coupon_title' => '',
                ];
            }
            $lineShipping = self::lineShipping($res['item'], (float)$res['subtotal'], $province);
            $res['shipping_fee'] = $lineShipping;
            $groups[$sid]['items'][] = $res;
            $groups[$sid]['goods_amount'] = round($groups[$sid]['goods_amount'] + (float)$res['subtotal'], 2);
            $groups[$sid]['shipping_fee'] = round($groups[$sid]['shipping_fee'] + $lineShipping, 2);
        }

        // 优惠券
        if ($couponClaimId > 0) {
            $claim = ShopCoupon::findClaim($couponClaimId);
            if (!$claim || (int)$claim['user_id'] !== $userId || (int)$claim['status'] !== 0 || (int)$claim['coupon_status'] !== 1) {
                return ['ok' => false, 'msg' => '优惠券不可用或已使用'];
            }
            $now = time();
            if (!empty($claim['start_at']) && strtotime((string)$claim['start_at']) > $now) {
                return ['ok' => false, 'msg' => '优惠券尚未生效'];
            }
            if (!empty($claim['end_at']) && strtotime((string)$claim['end_at']) < $now) {
                return ['ok' => false, 'msg' => '优惠券已过期'];
            }
            $couponShopId = (int)$claim['shop_id'];
            $targetSid = 0;
            if ($couponShopId > 0) {
                if (!isset($groups[$couponShopId])) {
                    return ['ok' => false, 'msg' => '该优惠券仅限对应店铺商品使用'];
                }
                $targetSid = $couponShopId;
            } else {
                // 平台券作用于金额最大的一组
                $max = -1;
                foreach ($groups as $sid => $g) {
                    if ($g['goods_amount'] > $max) {
                        $max = $g['goods_amount'];
                        $targetSid = (int)$sid;
                    }
                }
            }
            if (!isset($groups[$targetSid])) {
                return ['ok' => false, 'msg' => '优惠券不可用'];
            }
            if ($groups[$targetSid]['goods_amount'] < (float)$claim['min_amount']) {
                return ['ok' => false, 'msg' => '未达到优惠券使用门槛（满 ' . money((float)$claim['min_amount']) . ' 可用）'];
            }
            $discount = ShopCoupon::discountFor($claim, (float)$groups[$targetSid]['goods_amount']);
            if ($discount <= 0) {
                return ['ok' => false, 'msg' => '优惠券不可用'];
            }
            $groups[$targetSid]['discount_amount'] = $discount;
            $groups[$targetSid]['coupon_id'] = (int)$claim['coupon_id'];
            $groups[$targetSid]['coupon_claim_id'] = (int)$claim['id'];
            $groups[$targetSid]['coupon_title'] = (string)$claim['title'];
        }

        $totals = ['goods_amount' => 0.0, 'shipping_fee' => 0.0, 'discount_amount' => 0.0, 'pay_amount' => 0.0];
        foreach ($groups as &$g) {
            $g['pay_amount'] = round(max(0, $g['goods_amount'] + $g['shipping_fee'] - $g['discount_amount']), 2);
            $totals['goods_amount'] += $g['goods_amount'];
            $totals['shipping_fee'] += $g['shipping_fee'];
            $totals['discount_amount'] += $g['discount_amount'];
            $totals['pay_amount'] += $g['pay_amount'];
        }
        unset($g);
        foreach ($totals as $k => $v) {
            $totals[$k] = round($v, 2);
        }
        return ['ok' => true, 'msg' => '', 'groups' => array_values($groups), 'totals' => $totals];
    }

    /* ==================== 下单 ==================== */

    /**
     * 创建订单（一个商家一组订单）
     *
     * @param array<int, array{item_id:int,sku_id?:int,quantity?:int}> $lines
     * @param array{name:string,phone:string,province?:string,city?:string,district?:string,address:string,zip?:string} $addr
     * @return array{ok:bool,msg:string,order_ids?:int[]}
     */
    public static function createOrders(int $userId, array $lines, array $addr, int $couponClaimId = 0, string $remark = '', array $cartIds = []): array
    {
        $name = trim((string)($addr['name'] ?? ''));
        $phone = trim((string)($addr['phone'] ?? ''));
        $address = trim((string)($addr['address'] ?? ''));
        if ($name === '' || $phone === '' || $address === '') {
            return ['ok' => false, 'msg' => '请填写完整的收货人、电话和地址'];
        }
        $province = trim((string)($addr['province'] ?? ''));
        $quote = self::quote($lines, $userId, $couponClaimId, $province);
        if (!$quote['ok']) {
            return ['ok' => false, 'msg' => (string)$quote['msg']];
        }
        $addressText = trim(implode(' ', array_filter([
            $province, trim((string)($addr['city'] ?? '')), trim((string)($addr['district'] ?? '')), $address,
        ])));
        $addressJson = json_encode([
            'name' => $name, 'phone' => $phone, 'province' => $province,
            'city' => trim((string)($addr['city'] ?? '')),
            'district' => trim((string)($addr['district'] ?? '')),
            'address' => $address,
            'zip' => trim((string)($addr['zip'] ?? '')),
        ], JSON_UNESCAPED_UNICODE);

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        $orderIds = [];
        try {
            // 先用条件更新扣库存（防超卖），任一失败回滚
            foreach ($quote['groups'] as $g) {
                foreach ($g['items'] as $ln) {
                    $qty = (int)$ln['quantity'];
                    if ((int)$ln['sku_id'] > 0) {
                        $st = Database::query(
                            'UPDATE ' . Database::table('shop_item_skus') . ' SET stock = stock - ? WHERE id = ? AND item_id = ? AND stock >= ?',
                            [$qty, (int)$ln['sku_id'], (int)$ln['item_id'], $qty]
                        );
                        if ($st->rowCount() < 1) {
                            throw new \RuntimeException('「' . $ln['title'] . '」库存不足');
                        }
                    }
                    $st2 = Database::query(
                        'UPDATE ' . Database::table('shop_items') . ' SET stock = stock - ? WHERE id = ? AND stock >= ?',
                        [$qty, (int)$ln['item_id'], $qty]
                    );
                    if ($st2->rowCount() < 1) {
                        throw new \RuntimeException('「' . $ln['title'] . '」库存不足');
                    }
                }
            }

            $orderNoBase = date('YmdHis') . str_pad((string)($userId % 1000), 3, '0', STR_PAD_LEFT);
            $timeoutMin = max(0, (int)Settings::get('shop_order_timeout', 30));
            $expireAt = $timeoutMin > 0 ? date('Y-m-d H:i:s', time() + $timeoutMin * 60) : null;
            foreach ($quote['groups'] as $g) {
                $orderNo = $orderNoBase . str_pad((string)random_int(0, 999), 3, '0', STR_PAD_LEFT);
                // 防极小概率重复
                if (Database::value('SELECT id FROM ' . Database::table('shop_orders') . ' WHERE order_no = ?', [$orderNo])) {
                    $orderNo .= random_int(0, 9);
                }
                $orderId = Database::insert('shop_orders', [
                    'order_no' => $orderNo,
                    'user_id' => $userId,
                    'shop_id' => (int)$g['shop_id'],
                    'seller_id' => (int)$g['seller_id'],
                    'status' => 'pending',
                    'goods_amount' => (float)$g['goods_amount'],
                    'shipping_fee' => (float)$g['shipping_fee'],
                    'discount_amount' => (float)$g['discount_amount'],
                    'pay_amount' => (float)$g['pay_amount'],
                    'coupon_id' => (int)$g['coupon_id'],
                    'coupon_claim_id' => (int)$g['coupon_claim_id'],
                    'contact_name' => $name,
                    'contact_phone' => $phone,
                    'address_text' => mb_substr($addressText, 0, 490),
                    'address_json' => $addressJson,
                    'remark' => mb_substr(trim($remark), 0, 250),
                    'expire_at' => $expireAt,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                foreach ($g['items'] as $ln) {
                    Database::insert('shop_order_items', [
                        'order_id' => $orderId,
                        'item_id' => (int)$ln['item_id'],
                        'sku_id' => (int)$ln['sku_id'],
                        'title' => (string)$ln['title'],
                        'sku_name' => (string)$ln['sku_name'],
                        'image' => (string)$ln['image'],
                        'price' => (float)$ln['price'],
                        'quantity' => (int)$ln['quantity'],
                        'subtotal' => (float)$ln['subtotal'],
                        'created_at' => date('Y-m-d H:i:s'),
                    ]);
                }
                ShopOrder::addLog($orderId, 'create', '创建订单，待付款', $userId);
                // 核销优惠券
                if ((int)$g['coupon_claim_id'] > 0) {
                    $up = Database::query(
                        'UPDATE ' . Database::table('shop_coupon_claims')
                        . ' SET status = 1, order_id = ?, used_at = ? WHERE id = ? AND user_id = ? AND status = 0',
                        [$orderId, date('Y-m-d H:i:s'), (int)$g['coupon_claim_id'], $userId]
                    );
                    if ($up->rowCount() < 1) {
                        throw new \RuntimeException('优惠券已被使用');
                    }
                }
                $orderIds[] = $orderId;
            }

            if ($cartIds) {
                foreach ($cartIds as $cid) {
                    Database::delete('shop_carts', 'id = ? AND user_id = ?', ['i' => (int)$cid, 'u' => $userId]);
                }
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'msg' => $e->getMessage() ?: '下单失败'];
        }
        return ['ok' => true, 'msg' => '下单成功', 'order_ids' => $orderIds];
    }

    /* ==================== 支付 ==================== */

    /**
     * 余额支付
     */
    public static function payWithBalance(int $orderId, int $userId): array
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $order = Database::fetch('SELECT * FROM ' . Database::table('shop_orders') . ' WHERE id = ? FOR UPDATE', [$orderId]);
            if (!$order || (int)$order['user_id'] !== $userId) {
                throw new \RuntimeException('订单不存在');
            }
            if ((string)$order['status'] !== 'pending') {
                throw new \RuntimeException('订单状态已变化，无法支付');
            }
            $pay = (float)$order['pay_amount'];
            if ($pay > 0) {
                $dec = Database::query(
                    'UPDATE ' . Database::table('users') . ' SET money = money - ? WHERE id = ? AND money >= ?',
                    [$pay, $userId, $pay]
                );
                if ($dec->rowCount() < 1) {
                    throw new \RuntimeException('账户余额不足');
                }
                $balance = (float)Database::value('SELECT money FROM ' . Database::table('users') . ' WHERE id = ?', [$userId], 0);
                Database::insert('currency_logs', [
                    'user_id' => $userId,
                    'amount' => -$pay,
                    'balance' => $balance,
                    'type' => 'shop',
                    'note' => '商城订单支付 ' . $order['order_no'],
                    'related_id' => $orderId,
                    'admin_id' => 0,
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
            }
            Database::update('shop_orders', [
                'status' => 'paid',
                'payment_method' => 'balance',
                'pay_trade_no' => 'BAL' . $order['order_no'],
                'paid_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', ['i' => $orderId]);
            Database::insert('shop_payments', [
                'order_id' => $orderId,
                'trade_no' => 'BAL' . $order['order_no'],
                'gateway' => 'balance',
                'amount' => $pay,
                'status' => 1,
                'raw' => '',
                'created_at' => date('Y-m-d H:i:s'),
                'paid_at' => date('Y-m-d H:i:s'),
            ]);
            ShopOrder::addLog($orderId, 'pay', '余额支付成功', $userId);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return [false, $e->getMessage() ?: '支付失败'];
        }
        self::afterPaid($orderId);
        return [true, '支付成功'];
    }

    /**
     * 标记订单已支付（第三方支付回调 / 0 元单），幂等
     */
    public static function markPaid(int $orderId, string $method, string $tradeNo, array $raw = []): array
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        $newlyPaid = false;
        try {
            $order = Database::fetch('SELECT * FROM ' . Database::table('shop_orders') . ' WHERE id = ? FOR UPDATE', [$orderId]);
            if (!$order) {
                throw new \RuntimeException('订单不存在');
            }
            if ((string)$order['status'] !== 'pending') {
                $pdo->commit();
                return [true, '订单已处理'];
            }
            Database::update('shop_orders', [
                'status' => 'paid',
                'payment_method' => $method,
                'pay_trade_no' => $tradeNo,
                'paid_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', ['i' => $orderId]);
            $exists = Database::value('SELECT id FROM ' . Database::table('shop_payments') . ' WHERE order_id = ? AND trade_no = ?', [$orderId, $tradeNo]);
            $payData = [
                'status' => 1,
                'gateway' => $method,
                'amount' => (float)$order['pay_amount'],
                'raw' => json_encode($raw, JSON_UNESCAPED_UNICODE),
                'paid_at' => date('Y-m-d H:i:s'),
            ];
            if ($exists) {
                Database::update('shop_payments', $payData, 'id = ?', ['i' => (int)$exists]);
            } else {
                Database::insert('shop_payments', array_merge($payData, [
                    'order_id' => $orderId, 'trade_no' => $tradeNo, 'created_at' => date('Y-m-d H:i:s'),
                ]));
            }
            ShopOrder::addLog($orderId, 'pay', '在线支付成功（' . $method . '）', (int)$order['user_id']);
            $pdo->commit();
            $newlyPaid = true;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return [false, $e->getMessage() ?: '处理失败'];
        }
        if ($newlyPaid) {
            self::afterPaid($orderId);
        }
        return [true, '支付成功'];
    }

    /* ==================== 商家结算（付款即到账，可退款 / 取消扣回） ==================== */

    /**
     * 计算订单商家应得货款（按店铺佣金比例抽成，未设置则用平台默认比例）
     *
     * @return array{income:float,commission:float,rate:float}
     */
    public static function settlementFor(array $order, ?array $shop): array
    {
        $pay = round((float)($order['pay_amount'] ?? 0), 2);
        if ($pay <= 0) {
            return ['income' => 0.0, 'commission' => 0.0, 'rate' => 0.0];
        }
        // 未归属店铺的个人卖家（shop_id=0）不抽成，全额结算
        if ($shop === null) {
            return ['income' => $pay, 'commission' => 0.0, 'rate' => 0.0];
        }
        $rate = (float)$shop['commission_rate'];
        if ($rate < 0) {
            $rate = (float)Settings::get('shop_commission_rate', 10);
        }
        $rate = max(0, min(100, $rate));
        $commission = round((float)($order['goods_amount'] ?? 0) * $rate / 100, 2);
        if ($commission > $pay) {
            $commission = $pay;
        }
        return ['income' => round($pay - $commission, 2), 'commission' => round($commission, 2), 'rate' => $rate];
    }

    /**
     * 解析订单卖家 / 店铺 / 结算状态（兼容历史只结算到店铺余额的订单）
     *
     * @return array{seller_id:int,shop:?array,income:float,user_settled:bool,shop_settled:bool}
     */
    private static function settlementState(array $order): array
    {
        $orderId = (int)$order['id'];
        $shopId = (int)$order['shop_id'];
        $shop = $shopId > 0 ? ShopShop::find($shopId) : null;
        $sellerId = $shop && (int)$shop['user_id'] > 0 ? (int)$shop['user_id'] : (int)$order['seller_id'];
        if ($sellerId <= 0) {
            $first = ShopOrder::items($orderId)[0] ?? null;
            if ($first && (int)$first['item_id'] > 0) {
                $it = ShopItem::find((int)$first['item_id']);
                if ($it) {
                    $sellerId = (int)$it['user_id'];
                }
            }
        }
        $calc = self::settlementFor($order, $shop);
        $userLogged = (float)Database::value(
            'SELECT COALESCE(SUM(amount), 0) FROM ' . Database::table('currency_logs')
            . ' WHERE user_id = ? AND type = ? AND related_id = ?',
            [$sellerId, 'shop_sale', $orderId],
            0
        );
        $shopLogged = $shop ? (int)Database::value(
            'SELECT COUNT(*) FROM ' . Database::table('shop_balance_logs')
            . ' WHERE shop_id = ? AND type = ? AND related_id = ?',
            [$shopId, 'sale', $orderId],
            0
        ) : 0;
        $income = $userLogged > 0 ? round($userLogged, 2) : $calc['income'];
        return [
            'seller_id' => $sellerId,
            'shop' => $shop,
            'income' => $income,
            'user_settled' => $userLogged > 0,
            'shop_settled' => $shopLogged > 0,
        ];
    }

    /**
     * 平台自营（无店铺且卖家为管理员）不参与结算
     */
    private static function isPlatformSeller(int $userId): bool
    {
        if ($userId <= 0) {
            return true;
        }
        $group = (int)Database::value('SELECT group_id FROM ' . Database::table('users') . ' WHERE id = ?', [$userId], 0);
        return in_array($group, [1, 2], true);
    }

    /**
     * 结算订单货款给商家（幂等）：
     * - 打入卖家账户货币余额（currency_logs.type = shop_sale），同时计入店铺可提现余额并写流水；
     * - 兼容历史订单：若旧逻辑只结算到店铺余额，则只补记账户货币与流水，不重复加店铺余额。
     *
     * @return array{ok:bool,msg:string,income:float,commission:float,credited:bool,seller_id:int}
     */
    public static function settleOrder(int $orderId): array
    {
        $order = ShopOrder::find($orderId);
        $empty = ['ok' => false, 'msg' => '订单不存在', 'income' => 0.0, 'commission' => 0.0, 'credited' => false, 'seller_id' => 0];
        if (!$order) {
            return $empty;
        }
        if (in_array((string)$order['status'], ['pending', 'cancelled', 'refunded'], true)) {
            return ['ok' => true, 'msg' => '订单未支付或已退款，无需结算', 'income' => 0.0, 'commission' => 0.0, 'credited' => false, 'seller_id' => 0];
        }
        $state = self::settlementState($order);
        $sellerId = (int)$state['seller_id'];
        $shop = $state['shop'];
        $income = (float)$state['income'];
        if ($sellerId <= 0 || (!$shop && self::isPlatformSeller($sellerId))) {
            return ['ok' => true, 'msg' => '平台自营订单不结算', 'income' => 0.0, 'commission' => 0.0, 'credited' => false, 'seller_id' => $sellerId];
        }
        $calc = self::settlementFor($order, $shop);
        $commission = (float)$calc['commission'];
        $shopId = $shop ? (int)$shop['id'] : 0;
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        $credited = false;
        try {
            $settledShop = $shopId > 0 && (int)Database::value(
                'SELECT COUNT(*) FROM ' . Database::table('shop_balance_logs') . ' WHERE shop_id = ? AND type = ? AND related_id = ?',
                [$shopId, 'sale', $orderId],
                0
            ) > 0;
            $settledUser = (int)Database::value(
                'SELECT COUNT(*) FROM ' . Database::table('currency_logs') . ' WHERE user_id = ? AND type = ? AND related_id = ?',
                [$sellerId, 'shop_sale', $orderId],
                0
            ) > 0;
            if ($income > 0 && !$settledUser) {
                $ok = Currency::change(
                    $sellerId,
                    $income,
                    'shop_sale',
                    '商城售出 ' . $order['order_no'] . ($commission > 0 ? '（平台佣金 ' . money($commission) . '）' : ''),
                    $orderId
                );
                if ($ok) {
                    $credited = true;
                }
            }
            if ($shop && $income > 0 && !$settledShop) {
                ShopShop::changeBalance(
                    $shopId,
                    $income,
                    'sale',
                    '订单结算 ' . $order['order_no'] . '（平台抽成 ' . money($commission) . '）',
                    $orderId
                );
            }
            if ($shop && !$settledShop) {
                Database::query(
                    'UPDATE ' . Database::table('shop_shops') . ' SET total_sales = total_sales + ? WHERE id = ?',
                    [round((float)$order['pay_amount'], 2), $shopId]
                );
            }
            if ($credited && !$settledShop && $shop) {
                ShopOrder::addLog($orderId, 'settle', '货款 ' . money($income) . ' 已到账商家余额' . ($commission > 0 ? '（平台抽成 ' . money($commission) . '）' : ''), 0);
            } elseif ($credited && !$settledShop && !$shop) {
                ShopOrder::addLog($orderId, 'settle', '货款 ' . money($income) . ' 已到账卖家余额', 0);
            } elseif ($credited && $settledShop) {
                ShopOrder::addLog($orderId, 'settle', '补记商家账户余额 ' . money($income), 0);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'msg' => $e->getMessage() ?: '结算失败', 'income' => 0.0, 'commission' => $commission, 'credited' => false, 'seller_id' => $sellerId];
        }
        if ($credited) {
            Notification::safe(
                $sellerId,
                'shop_order',
                '货款已到账',
                '订单 ' . $order['order_no'] . ' 货款 ' . money($income) . ' 已存入你的账户余额' . ($commission > 0 ? '（平台佣金 ' . money($commission) . '）' : ''),
                url('shop/seller'),
                0
            );
        }
        return ['ok' => true, 'msg' => '结算完成', 'income' => $income, 'commission' => $commission, 'credited' => $credited, 'seller_id' => $sellerId];
    }

    /**
     * 退款 / 取消已付款订单：扣回已结算给商家的货款（账户货币与店铺余额同步扣回，允许为负）
     */
    private static function clawbackSettlement(array $order, string $note): void
    {
        $state = self::settlementState($order);
        $sellerId = (int)$state['seller_id'];
        $shop = $state['shop'];
        $income = (float)$state['income'];
        if ($sellerId <= 0 || $income <= 0) {
            return;
        }
        $orderId = (int)$order['id'];
        if ($state['user_settled']) {
            Currency::change($sellerId, -$income, 'shop_refund', $note . ' ' . $order['order_no'], $orderId, 0, true);
        }
        if ($shop && $state['shop_settled']) {
            ShopShop::changeBalance((int)$shop['id'], -$income, 'refund', $note . ' ' . $order['order_no'], $orderId, true);
        }
        if ($state['user_settled'] || $state['shop_settled']) {
            ShopOrder::addLog($orderId, 'settle_reverse', '扣回商家结算款 ' . money($income) . '（' . $note . '）', 0);
        }
    }

    private static function afterPaid(int $orderId): void
    {
        $order = ShopOrder::find($orderId);
        if (!$order) {
            return;
        }
        // 累计销量
        foreach (ShopOrder::items($orderId) as $it) {
            Database::query('UPDATE ' . Database::table('shop_items') . ' SET sales = sales + ? WHERE id = ?', [(int)$it['quantity'], (int)$it['item_id']]);
            if ((int)$it['sku_id'] > 0) {
                Database::query('UPDATE ' . Database::table('shop_item_skus') . ' SET sales = sales + ? WHERE id = ?', [(int)$it['quantity'], (int)$it['sku_id']]);
            }
        }
        // 买家付款成功即结算货款给商家（不再等待确认收货）
        $settle = self::settleOrder($orderId);
        $income = (float)($settle['income'] ?? 0);
        $link = url('shop/orders/' . $orderId);
        $sellerId = (int)$order['seller_id'];
        if ($sellerId > 0) {
            Notification::safe($sellerId, 'shop_order', '你有一笔新订单，货款已到账',
                '订单 ' . $order['order_no'] . ' 已付款，金额 ' . money((float)$order['pay_amount'])
                    . ($income > 0 ? '，实收 ' . money($income) . ' 已存入账户余额' : '') . '，请尽快发货',
                $link, 0);
        } else {
            Notification::notifyAdmins('shop_order', '商城新订单待发货',
                '订单 ' . $order['order_no'] . ' 已付款，金额 ' . money((float)$order['pay_amount']), $link, 0);
        }
        if ((int)$order['shop_id'] > 0) {
            // 平台管理员也知情（可选）
            Notification::notifyAdmins('shop_order', '商家订单已付款',
                '订单 ' . $order['order_no'] . ' 已付款，金额 ' . money((float)$order['pay_amount']), admin_url('shop-orders/view/' . $orderId), 0);
        }
    }

    /* ==================== 取消 / 发货 / 收货 ==================== */

    /**
     * 取消订单：用户只能取消待付款；管理员可取消待付款与已付款（已付款自动退款）
     */
    public static function cancelOrder(int $orderId, int $operatorId, bool $isAdmin = false, string $note = '', bool $pendingOnly = false): array
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $order = Database::fetch('SELECT * FROM ' . Database::table('shop_orders') . ' WHERE id = ? FOR UPDATE', [$orderId]);
            if (!$order) {
                throw new \RuntimeException('订单不存在');
            }
            $status = (string)$order['status'];
            if (!$isAdmin && (int)$order['user_id'] !== $operatorId) {
                throw new \RuntimeException('无权操作该订单');
            }
            if ($pendingOnly) {
                if ($status !== 'pending') {
                    throw new \RuntimeException('订单状态已变化');
                }
                $expire = (string)($order['expire_at'] ?? '');
                if ($expire === '' || strtotime($expire) > time()) {
                    throw new \RuntimeException('订单尚未超时');
                }
            } elseif ($isAdmin) {
                if (!in_array($status, ['pending', 'paid'], true)) {
                    throw new \RuntimeException('当前状态不可取消，请走售后退款');
                }
            } elseif ($status !== 'pending') {
                throw new \RuntimeException('只有待付款订单可以取消');
            }
            $items = ShopOrder::items($orderId);
            // 恢复库存
            foreach ($items as $it) {
                $qty = (int)$it['quantity'];
                if ((int)$it['sku_id'] > 0) {
                    Database::query('UPDATE ' . Database::table('shop_item_skus') . ' SET stock = stock + ? WHERE id = ?', [$qty, (int)$it['sku_id']]);
                }
                Database::query('UPDATE ' . Database::table('shop_items') . ' SET stock = stock + ? WHERE id = ?', [$qty, (int)$it['item_id']]);
                if ($status !== 'pending') {
                    Database::query('UPDATE ' . Database::table('shop_items') . ' SET sales = GREATEST(sales - ?, 0) WHERE id = ?', [$qty, (int)$it['item_id']]);
                    if ((int)$it['sku_id'] > 0) {
                        Database::query('UPDATE ' . Database::table('shop_item_skus') . ' SET sales = GREATEST(sales - ?, 0) WHERE id = ?', [$qty, (int)$it['sku_id']]);
                    }
                }
            }
            // 管理员取消已付款订单：退款给买家，并扣回已结算给商家的货款
            $pay = (float)$order['pay_amount'];
            if ($isAdmin && $status === 'paid' && $pay > 0) {
                Currency::change((int)$order['user_id'], $pay, 'refund', '订单取消退款 ' . $order['order_no'], $orderId);
                self::clawbackSettlement($order, '订单取消扣回结算款');
            }
            // 退回优惠券
            if ((int)$order['coupon_claim_id'] > 0) {
                Database::query(
                    'UPDATE ' . Database::table('shop_coupon_claims') . ' SET status = 0, order_id = 0, used_at = NULL WHERE id = ? AND status = 1',
                    [(int)$order['coupon_claim_id']]
                );
            }
            Database::update('shop_orders', [
                'status' => 'cancelled',
                'cancelled_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', ['i' => $orderId]);
            ShopOrder::addLog($orderId, 'cancel', $note !== '' ? $note : '订单已取消', $operatorId);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return [false, $e->getMessage() ?: '取消失败'];
        }
        Notification::safe((int)$order['user_id'], 'shop_order', '订单已取消',
            '订单 ' . $order['order_no'] . ($pendingOnly ? ' 超时未支付，已自动取消' : ' 已取消'), url('shop/orders/' . $orderId), $operatorId);
        return [true, $pendingOnly ? '订单超时已取消' : '订单已取消'];
    }

    /**
     * 清理超时未支付的订单（惰性执行：访客访问商城页面 / 后台订单列表时触发）
     * 释放库存、回退优惠券并通知买家。
     */
    public static function expireOrders(?int $userId = null, int $limit = 30): int
    {
        $sql = 'SELECT id FROM ' . Database::table('shop_orders')
            . " WHERE status = 'pending' AND expire_at IS NOT NULL AND expire_at < ?";
        $params = [date('Y-m-d H:i:s')];
        if ($userId !== null) {
            $sql .= ' AND user_id = ?';
            $params[] = $userId;
        }
        $sql .= ' ORDER BY expire_at ASC LIMIT ' . max(1, $limit);
        $ids = Database::fetchAll($sql, $params);
        $done = 0;
        foreach ($ids as $row) {
            [$ok] = self::cancelOrder((int)$row['id'], 0, true, '超时未支付，系统自动取消', true);
            if ($ok) {
                $done++;
            }
        }
        return $done;
    }

    /**
     * 发货（管理员或商家）
     */
    public static function shipOrder(int $orderId, string $company, string $trackingNo, int $operatorId, bool $isAdmin = false): array
    {
        $company = trim($company);
        $trackingNo = trim($trackingNo);
        if ($company === '' || $trackingNo === '') {
            return [false, '请填写物流公司及运单号'];
        }
        $order = ShopOrder::find($orderId);
        if (!$order) {
            return [false, '订单不存在'];
        }
        if ((string)$order['status'] !== 'paid') {
            return [false, '当前状态不可发货'];
        }
        if (!$isAdmin && (int)$order['seller_id'] !== $operatorId) {
            return [false, '无权操作该订单'];
        }
        ShopOrder::update($orderId, [
            'status' => 'shipped',
            'tracking_company' => mb_substr($company, 0, 58),
            'tracking_no' => mb_substr($trackingNo, 0, 78),
            'shipped_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        ShopOrder::addLog($orderId, 'ship', '已发货：' . $company . ' ' . $trackingNo, $operatorId);
        Notification::safe((int)$order['user_id'], 'shop_order', '你的订单已发货',
            $company . ' ' . $trackingNo . '，请注意查收', url('shop/orders/' . $orderId), $operatorId);
        return [true, '发货成功'];
    }

    /**
     * 确认收货 + 完成订单 + 商家结算
     */
    public static function completeOrder(int $orderId, int $operatorId, bool $isAdmin = false): array
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $order = Database::fetch('SELECT * FROM ' . Database::table('shop_orders') . ' WHERE id = ? FOR UPDATE', [$orderId]);
            if (!$order) {
                throw new \RuntimeException('订单不存在');
            }
            if (!$isAdmin && (int)$order['user_id'] !== $operatorId) {
                throw new \RuntimeException('无权操作该订单');
            }
            if ((string)$order['status'] !== 'shipped') {
                throw new \RuntimeException('当前状态不可确认收货');
            }
            Database::update('shop_orders', [
                'status' => 'completed',
                'completed_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', ['i' => $orderId]);
            ShopOrder::addLog($orderId, 'complete', '确认收货，订单完成', $operatorId);
            // 货款已在买家付款时结算给商家；这里仅兜底处理升级前未结算的历史订单（幂等，不会重复入账）
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return [false, $e->getMessage() ?: '操作失败'];
        }
        self::settleOrder($orderId);
        Notification::safe((int)$order['user_id'], 'shop_order', '订单已完成',
            '订单 ' . $order['order_no'] . ' 已确认收货，欢迎评价商品', url('shop/orders/' . $orderId), $operatorId);
        return [true, '已确认收货'];
    }

    /* ==================== 售后退款 ==================== */

    public static function applyRefund(int $orderId, int $userId, string $type, string $reason, string $desc): array
    {
        $order = ShopOrder::find($orderId);
        if (!$order || (int)$order['user_id'] !== $userId) {
            return [false, '订单不存在'];
        }
        $status = (string)$order['status'];
        if (!in_array($status, ['paid', 'shipped', 'completed'], true)) {
            return [false, '当前订单状态不可申请售后'];
        }
        if (trim($reason) === '') {
            return [false, '请选择或填写退款原因'];
        }
        $type = $type === 'return' ? 'return' : 'refund';
        $exists = Database::value(
            'SELECT id FROM ' . Database::table('shop_refunds') . ' WHERE order_id = ? AND status = 0',
            [$orderId]
        );
        if ($exists) {
            return [false, '该订单已有处理中的退款申请'];
        }
        $amount = round((float)$order['pay_amount'], 2);
        $refundId = Database::insert('shop_refunds', [
            'order_id' => $orderId,
            'user_id' => $userId,
            'shop_id' => (int)$order['shop_id'],
            'type' => $type,
            'reason' => mb_substr(trim($reason), 0, 100),
            'description' => mb_substr(trim($desc), 0, 500),
            'amount' => $amount,
            'status' => 0,
            'order_status_before' => $status,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        ShopOrder::update($orderId, ['status' => 'refunding', 'updated_at' => date('Y-m-d H:i:s')]);
        ShopOrder::addLog($orderId, 'refund_apply', '申请' . ($type === 'return' ? '退货退款' : '仅退款') . '：' . $reason, $userId);
        $msg = '订单 ' . $order['order_no'] . ' 申请售后，金额 ' . money($amount) . '，原因：' . $reason;
        Notification::notifyAdmins('shop_refund', '有新的退款申请', $msg, admin_url('shop-refunds'), $userId);
        if ((int)$order['seller_id'] > 0) {
            Notification::safe((int)$order['seller_id'], 'shop_refund', '买家申请退款', $msg, url('shop/orders/' . $orderId), $userId);
        }
        return [true, '退款申请已提交，等待处理'];
    }

    public static function cancelRefund(int $refundId, int $userId): array
    {
        $r = Database::fetch('SELECT * FROM ' . Database::table('shop_refunds') . ' WHERE id = ?', [$refundId]);
        if (!$r || (int)$r['user_id'] !== $userId) {
            return [false, '退款申请不存在'];
        }
        if ((int)$r['status'] !== 0) {
            return [false, '退款申请已处理'];
        }
        Database::update('shop_refunds', ['status' => 3, 'handled_at' => date('Y-m-d H:i:s')], 'id = ?', ['i' => $refundId]);
        $order = ShopOrder::find((int)$r['order_id']);
        if ($order && (string)$order['status'] === 'refunding') {
            ShopOrder::update((int)$order['id'], [
                'status' => (string)$r['order_status_before'] ?: 'paid',
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            ShopOrder::addLog((int)$order['id'], 'refund_cancel', '买家撤销退款申请', $userId);
        }
        return [true, '已撤销退款申请'];
    }

    /**
     * 处理退款：approve 同意并退款 / reject 拒绝
     */
    public static function handleRefund(int $refundId, string $act, string $note, int $operatorId): array
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $r = Database::fetch('SELECT * FROM ' . Database::table('shop_refunds') . ' WHERE id = ? FOR UPDATE', [$refundId]);
            if (!$r) {
                throw new \RuntimeException('退款申请不存在');
            }
            if ((int)$r['status'] !== 0) {
                throw new \RuntimeException('该退款申请已处理');
            }
            $order = Database::fetch('SELECT * FROM ' . Database::table('shop_orders') . ' WHERE id = ? FOR UPDATE', [(int)$r['order_id']]);
            if (!$order) {
                throw new \RuntimeException('订单不存在');
            }
            $now = date('Y-m-d H:i:s');
            if ($act === 'reject') {
                if (trim($note) === '') {
                    throw new \RuntimeException('请填写拒绝原因');
                }
                Database::update('shop_refunds', [
                    'status' => 2, 'seller_note' => mb_substr(trim($note), 0, 250),
                    'handled_by' => $operatorId, 'handled_at' => $now,
                ], 'id = ?', ['i' => $refundId]);
                $restore = (string)$r['order_status_before'] ?: 'paid';
                Database::update('shop_orders', ['status' => $restore, 'updated_at' => $now], 'id = ?', ['i' => (int)$order['id']]);
                ShopOrder::addLog((int)$order['id'], 'refund_reject', '退款被拒绝：' . $note, $operatorId);
                $pdo->commit();
                Notification::safe((int)$order['user_id'], 'shop_refund', '退款申请被拒绝',
                    '订单 ' . $order['order_no'] . '：' . $note, url('shop/orders/' . (int)$order['id']), $operatorId);
                return [true, '已拒绝退款'];
            }
            if ($act !== 'approve') {
                throw new \RuntimeException('无效操作');
            }
            // 同意退款：退回余额
            $amount = round((float)$r['amount'], 2);
            if ($amount > 0) {
                Currency::change((int)$order['user_id'], $amount, 'refund', '售后退款 ' . $order['order_no'], (int)$order['id']);
            }
            // 恢复库存 + 扣回销量
            foreach (ShopOrder::items((int)$order['id']) as $it) {
                $qty = (int)$it['quantity'];
                if ((int)$it['sku_id'] > 0) {
                    Database::query('UPDATE ' . Database::table('shop_item_skus') . ' SET stock = stock + ? WHERE id = ?', [$qty, (int)$it['sku_id']]);
                    Database::query('UPDATE ' . Database::table('shop_item_skus') . ' SET sales = GREATEST(sales - ?, 0) WHERE id = ?', [$qty, (int)$it['sku_id']]);
                }
                Database::query('UPDATE ' . Database::table('shop_items') . ' SET stock = stock + ? WHERE id = ?', [$qty, (int)$it['item_id']]);
                Database::query('UPDATE ' . Database::table('shop_items') . ' SET sales = GREATEST(sales - ?, 0) WHERE id = ?', [$qty, (int)$it['item_id']]);
            }
            // 已完成订单已给商家结算，退款时扣回
            self::clawbackSettlement($order, '售后退款扣回结算款');
            Database::update('shop_refunds', [
                'status' => 1, 'seller_note' => mb_substr(trim($note), 0, 250),
                'handled_by' => $operatorId, 'handled_at' => $now,
            ], 'id = ?', ['i' => $refundId]);
            Database::update('shop_orders', ['status' => 'refunded', 'updated_at' => $now], 'id = ?', ['i' => (int)$order['id']]);
            ShopOrder::addLog((int)$order['id'], 'refund_ok', '退款成功，退回 ' . money($amount), $operatorId);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return [false, $e->getMessage() ?: '处理失败'];
        }
        Notification::safe((int)$order['user_id'], 'shop_refund', '退款成功',
            '订单 ' . $order['order_no'] . ' 已退款 ' . money((float)$r['amount']) . ' 至账户余额', url('shop/orders/' . (int)$order['id']), $operatorId);
        if ((int)$order['seller_id'] > 0) {
            Notification::safe((int)$order['seller_id'], 'shop_refund', '订单已退款',
                '订单 ' . $order['order_no'] . ' 已退款给买家', url('shop/seller/orders'), $operatorId);
        }
        return [true, '已同意退款'];
    }

    /* ==================== 商家提现 ==================== */

    public static function applyWithdraw(int $userId, float $amount, string $accountType, string $account, string $accountName): array
    {
        $shop = ShopShop::findByUser($userId);
        if (!$shop || (int)$shop['status'] !== 1) {
            return [false, '店铺尚未通过审核或已被禁用'];
        }
        $amount = round($amount, 2);
        $min = max(0, (float)Settings::get('shop_withdraw_min', 10));
        if ($amount <= 0 || $amount < $min) {
            return [false, '最低提现金额为 ' . money($min)];
        }
        if ($amount > (float)$shop['balance']) {
            return [false, '可提现余额不足'];
        }
        $accountType = in_array($accountType, ['alipay', 'wechat', 'bank'], true) ? $accountType : 'alipay';
        if (trim($account) === '' || trim($accountName) === '') {
            return [false, '请填写收款账号及姓名'];
        }
        $feeRate = max(0, min(100, (float)Settings::get('shop_withdraw_fee', 0)));
        $fee = round($amount * $feeRate / 100, 2);
        $actual = round($amount - $fee, 2);
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $fresh = Database::fetch('SELECT * FROM ' . Database::table('shop_shops') . ' WHERE id = ? FOR UPDATE', [(int)$shop['id']]);
            if (!$fresh || (float)$fresh['balance'] < $amount) {
                throw new \RuntimeException('可提现余额不足');
            }
            // 商家货款已进入账户货币余额，提现时同步从账户余额扣减（防止同一笔钱既消费又提现）
            if (Currency::balance($userId) + 0.001 < $amount) {
                throw new \RuntimeException('账户' . currency_name() . '余额不足（店铺货款可能已用于消费）');
            }
            $newBalance = round((float)$fresh['balance'] - $amount, 2);
            Database::update('shop_shops', ['balance' => $newBalance], 'id = ?', ['i' => (int)$shop['id']]);
            $wid = Database::insert('shop_withdraws', [
                'shop_id' => (int)$shop['id'],
                'user_id' => $userId,
                'amount' => $amount,
                'account_type' => $accountType,
                'account' => mb_substr(trim($account), 0, 118),
                'account_name' => mb_substr(trim($accountName), 0, 78),
                'status' => 0,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            $deducted = Currency::change(
                $userId,
                -$amount,
                'withdraw',
                '申请商家提现（手续费 ' . money($fee) . '，实际到账 ' . money($actual) . '）',
                $wid
            );
            if (!$deducted) {
                throw new \RuntimeException('账户' . currency_name() . '余额不足，无法提现');
            }
            Database::insert('shop_balance_logs', [
                'shop_id' => (int)$shop['id'],
                'amount' => -$amount,
                'balance' => $newBalance,
                'type' => 'withdraw',
                'note' => '申请提现（手续费 ' . money($fee) . '，实际到账 ' . money($actual) . '）',
                'related_id' => $wid,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return [false, $e->getMessage() ?: '申请失败'];
        }
        Notification::notifyAdmins('shop_withdraw', '有新的商家提现申请',
            $shop['name'] . ' 申请提现 ' . money($amount), admin_url('shop-withdraws'), $userId);
        return [true, '提现申请已提交'];
    }

    public static function handleWithdraw(int $id, string $act, string $note, int $operatorId): array
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $w = Database::fetch('SELECT * FROM ' . Database::table('shop_withdraws') . ' WHERE id = ? FOR UPDATE', [$id]);
            if (!$w) {
                throw new \RuntimeException('提现申请不存在');
            }
            if ((int)$w['status'] !== 0) {
                throw new \RuntimeException('该提现申请已处理');
            }
            $now = date('Y-m-d H:i:s');
            if ($act === 'approve') {
                Database::update('shop_withdraws', [
                    'status' => 1, 'note' => mb_substr(trim($note), 0, 250),
                    'handled_by' => $operatorId, 'handled_at' => $now,
                ], 'id = ?', ['i' => $id]);
                $msg = '你的提现申请已打款：' . money((float)$w['amount']);
            } elseif ($act === 'reject') {
                Database::update('shop_withdraws', [
                    'status' => 2, 'note' => mb_substr(trim($note), 0, 250),
                    'handled_by' => $operatorId, 'handled_at' => $now,
                ], 'id = ?', ['i' => $id]);
                // 退回冻结余额
                $shop = Database::fetch('SELECT * FROM ' . Database::table('shop_shops') . ' WHERE id = ? FOR UPDATE', [(int)$w['shop_id']]);
                if ($shop) {
                    $newBalance = round((float)$shop['balance'] + (float)$w['amount'], 2);
                    Database::update('shop_shops', ['balance' => $newBalance], 'id = ?', ['i' => (int)$shop['id']]);
                    Database::insert('shop_balance_logs', [
                        'shop_id' => (int)$shop['id'],
                        'amount' => (float)$w['amount'],
                        'balance' => $newBalance,
                        'type' => 'withdraw_refund',
                        'note' => '提现被拒绝，余额退回',
                        'related_id' => $id,
                        'created_at' => $now,
                    ]);
                }
                // 申请提现时已从账户货币余额扣除，拒绝时退回（老数据未扣过则不重复退）
                $wasDeducted = (int)Database::value(
                    'SELECT COUNT(*) FROM ' . Database::table('currency_logs') . ' WHERE user_id = ? AND type = ? AND related_id = ?',
                    [(int)$w['user_id'], 'withdraw', $id],
                    0
                ) > 0;
                if ($wasDeducted) {
                    Currency::change((int)$w['user_id'], (float)$w['amount'], 'withdraw_refund', '提现被拒绝，余额退回', $id);
                }
                $msg = '你的提现申请被拒绝：' . ($note !== '' ? $note : '请联系管理员');
            } else {
                throw new \RuntimeException('无效操作');
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return [false, $e->getMessage() ?: '处理失败'];
        }
        Notification::safe((int)$w['user_id'], 'shop_withdraw', '提现进度更新', $msg, url('shop/seller'), $operatorId);
        return [true, '处理成功'];
    }

    /* ==================== 投诉 / 平台介入 ==================== */

    /**
     * 用户提交投诉 / 申请平台介入
     *
     * @param array{type?:string,content?:string,contact?:string,order_id?:int,shop_id?:int,item_id?:int,evidence?:array} $data
     * @return array{0:bool,1:string,2?:int}
     */
    public static function submitComplaint(int $userId, array $data): array
    {
        if ($userId <= 0) {
            return [false, '请先登录'];
        }
        $type = (string)($data['type'] ?? 'other');
        if (!isset(ShopComplaint::TYPES[$type])) {
            $type = 'other';
        }
        $content = trim((string)($data['content'] ?? ''));
        if (mb_strlen($content) < 5) {
            return [false, '请详细描述投诉问题（至少 5 个字）'];
        }
        $content = mb_substr($content, 0, 1000);
        $contact = mb_substr(trim((string)($data['contact'] ?? '')), 0, 120);
        $evidence = array_values(array_filter(array_map('strval', (array)($data['evidence'] ?? [])), static fn($v) => trim($v) !== ''));
        $evidence = array_slice($evidence, 0, 3);

        $orderId = max(0, (int)($data['order_id'] ?? 0));
        $shopId = max(0, (int)($data['shop_id'] ?? 0));
        $itemId = max(0, (int)($data['item_id'] ?? 0));
        $sellerId = 0;
        $titleExtra = '';

        if ($orderId > 0) {
            $order = Database::fetch('SELECT * FROM ' . Database::table('shop_orders') . ' WHERE id = ?', [$orderId]);
            if (!$order || (int)$order['user_id'] !== $userId) {
                return [false, '关联的订单不存在或不属于你'];
            }
            if (in_array((string)$order['status'], ['cancelled'], true)) {
                return [false, '已取消的订单无需投诉，如有疑问请联系平台客服'];
            }
            $shopId = (int)$order['shop_id'];
            $sellerId = (int)$order['seller_id'];
            $titleExtra = '（订单 ' . $order['order_no'] . '）';
        } elseif ($shopId > 0) {
            $shop = ShopShop::find($shopId);
            if (!$shop) {
                return [false, '被投诉的店铺不存在'];
            }
            $sellerId = (int)$shop['user_id'];
            $titleExtra = '（店铺 ' . $shop['name'] . '）';
        } elseif ($itemId > 0) {
            $item = ShopItem::find($itemId);
            if ($item) {
                $shopId = (int)$item['shop_id'];
                $sellerId = (int)$item['user_id'];
            }
        }

        if (ShopComplaint::hasPending($userId, $orderId, $shopId)) {
            return [false, '你已提交过相同对象的投诉，平台正在处理中，请耐心等待'];
        }

        $title = mb_substr(ShopComplaint::typeLabel($type) . $titleExtra, 0, 120);
        $id = ShopComplaint::create([
            'user_id' => $userId,
            'shop_id' => $shopId,
            'seller_id' => $sellerId,
            'order_id' => $orderId,
            'item_id' => $itemId,
            'type' => $type,
            'title' => $title,
            'content' => $content,
            'evidence' => $evidence ? json_encode($evidence, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '',
            'contact' => $contact,
            'status' => 0,
        ]);
        if ($id <= 0) {
            return [false, '提交失败，请稍后重试'];
        }

        Notification::notifyAdmins(
            'shop_complaint',
            '收到新的商城投诉',
            '投诉 #' . $id . '：' . $title . '，请尽快处理',
            admin_url('shop-complaints/view/' . $id),
            $userId
        );
        if ($sellerId > 0) {
            Notification::safe(
                $sellerId,
                'shop_complaint',
                '买家发起投诉',
                '投诉 #' . $id . '：' . $title . '，平台已介入，请留意后台处理结果',
                url('shop/seller/orders'),
                $userId
            );
        }
        return [true, '投诉已提交，平台会尽快处理', $id];
    }

    /**
     * 后台处理投诉：process 处理中 / resolve 已处理 / reject 已驳回
     *
     * @return array{0:bool,1:string}
     */
    public static function handleComplaint(int $id, string $act, string $reply, int $operatorId): array
    {
        $c = ShopComplaint::find($id);
        if (!$c) {
            return [false, '投诉不存在'];
        }
        $reply = mb_substr(trim($reply), 0, 1000);
        $map = ['process' => 1, 'resolve' => 2, 'reject' => 3];
        if (!isset($map[$act])) {
            return [false, '无效操作'];
        }
        if (in_array($act, ['resolve', 'reject'], true) && $reply === '') {
            return [false, '请填写处理回复，让用户了解处理结果'];
        }
        $data = [
            'status' => $map[$act],
            'handled_by' => $operatorId,
            'handled_at' => date('Y-m-d H:i:s'),
        ];
        if ($reply !== '') {
            $data['reply'] = $reply;
        }
        ShopComplaint::update($id, $data);

        $statusText = ['process' => '处理中', 'resolve' => '已处理', 'reject' => '已驳回'][$act];
        $link = (int)$c['order_id'] > 0 ? url('shop/orders/' . (int)$c['order_id']) : url('shop/service');
        if ($act !== 'process' || $reply !== '') {
            Notification::safe(
                (int)$c['user_id'],
                'shop_complaint',
                '投诉 ' . $statusText,
                '你的投诉「' . $c['title'] . '」' . $statusText . ($reply !== '' ? '：' . $reply : ''),
                $link,
                $operatorId
            );
        }
        return [true, '已更新为：' . $statusText];
    }

    /* ==================== 物流轨迹查询 ==================== */

    /**
     * 物流公司名称 → 快递100 编码
     */
    public static function kuaidiCode(string $company): string
    {
        $c = trim($company);
        if ($c === '') {
            return '';
        }
        $map = [
            '顺丰' => 'shunfeng', '圆通' => 'yuantong', '中通' => 'zhongtong', '申通' => 'shentong',
            '韵达' => 'yunda', '百世' => 'huitongkuaidi', '汇通' => 'huitongkuaidi', '京东' => 'jd',
            'EMS' => 'ems', 'ems' => 'ems', '邮政' => 'youzhengguonei', '平邮' => 'youzhengguonei',
            '德邦' => 'debangkuaidi', '极兔' => 'jtexpress', '天天' => 'tiantian', '宅急送' => 'zhaijisong',
            '跨越' => 'kuayue', '优速' => 'yousuwuliu', '安能' => 'annengwuliu', '苏宁' => 'suning',
            '顺心' => 'shunxinjieda', '申通快递' => 'shentong', '全峰' => 'quanfeng', '国通' => 'guotong',
            '快捷' => 'kuaijiesudi', '速尔' => 'suer', '中铁' => 'zhongtiekuaiyun', '菜鸟' => 'cainiao',
        ];
        if (isset($map[$c])) {
            return $map[$c];
        }
        foreach ($map as $k => $v) {
            if (mb_stripos($c, $k) !== false) {
                return $v;
            }
        }
        // 允许直接填写快递公司编码（如 shunfeng）
        if (preg_match('/^[a-z0-9_-]+$/i', $c)) {
            return strtolower($c);
        }
        return '';
    }

    /**
     * 查询物流轨迹（快递100 公开接口，失败时降级返回提示）
     *
     * @return array{ok:bool,msg:string,state?:string,list?:array}
     */
    public static function trackPackage(string $company, string $trackingNo): array
    {
        $company = trim($company);
        $trackingNo = trim($trackingNo);
        if ($trackingNo === '') {
            return ['ok' => false, 'msg' => '暂无物流单号', 'list' => []];
        }
        if ((int)Settings::get('shop_logistics_query', 1) !== 1) {
            return ['ok' => false, 'msg' => '物流查询功能未开启', 'list' => []];
        }
        $code = self::kuaidiCode($company);
        if ($code === '') {
            return ['ok' => false, 'msg' => '暂不支持该物流公司自动查询，可复制单号自行查询', 'list' => []];
        }
        $url = 'https://www.kuaidi100.com/query?' . http_build_query([
            'type' => $code,
            'postid' => $trackingNo,
            'temp' => (string)random_int(100000, 999999999),
            'phone' => '',
        ]);
        $raw = '';
        try {
            if (function_exists('curl_init')) {
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT => 6,
                    CURLOPT_CONNECTTIMEOUT => 4,
                    CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; ChatBBS/1.0)',
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_SSL_VERIFYPEER => false,
                    CURLOPT_SSL_VERIFYHOST => 0,
                ]);
                $raw = (string)curl_exec($ch);
                curl_close($ch);
            } else {
                $ctx = stream_context_create([
                    'http' => ['timeout' => 6, 'header' => "User-Agent: Mozilla/5.0 (compatible; ChatBBS/1.0)\r\n"],
                    'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
                ]);
                $raw = (string)@file_get_contents($url, false, $ctx);
            }
        } catch (\Throwable $e) {
            $raw = '';
        }
        if ($raw === '') {
            return ['ok' => false, 'msg' => '物流查询服务暂时不可用，请稍后再试', 'list' => []];
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return ['ok' => false, 'msg' => '物流查询返回异常，请稍后再试', 'list' => []];
        }
        $msg = (string)($data['message'] ?? '');
        $list = [];
        foreach ((array)($data['data'] ?? []) as $it) {
            $list[] = [
                'time' => (string)($it['ftime'] ?? $it['time'] ?? ''),
                'context' => (string)($it['context'] ?? ''),
            ];
        }
        if ($msg === 'ok' && $list) {
            return ['ok' => true, 'msg' => '', 'state' => (string)($data['state'] ?? ''), 'list' => $list];
        }
        return ['ok' => false, 'msg' => $msg === 'ok' ? '暂无物流信息' : ($msg !== '' ? $msg : '暂无物流信息'), 'list' => []];
    }

    /* ==================== 易支付（第三方支付） ==================== */

    public static function epayEnabled(): bool
    {
        return (int)Settings::get('shop_epay_enable', 0) === 1
            && trim((string)Settings::get('shop_epay_url', '')) !== ''
            && trim((string)Settings::get('shop_epay_pid', '')) !== ''
            && trim((string)Settings::get('shop_epay_key', '')) !== '';
    }

    public static function epaySign(array $params, string $key): string
    {
        ksort($params);
        $pairs = [];
        foreach ($params as $k => $v) {
            if ($k === 'sign' || $k === 'sign_type' || $v === '' || $v === null) {
                continue;
            }
            $pairs[] = $k . '=' . $v;
        }
        return md5(implode('&', $pairs) . $key);
    }

    public static function epayUrl(array $order): string
    {
        $base = rtrim(trim((string)Settings::get('shop_epay_url', '')), '/');
        if (!preg_match('#/submit\.php$#i', $base)) {
            $base .= '/submit.php';
        }
        $params = [
            'pid' => trim((string)Settings::get('shop_epay_pid', '')),
            'type' => (string)Settings::get('shop_epay_type', 'alipay'),
            'out_trade_no' => (string)$order['order_no'],
            'notify_url' => url('shop/pay/notify'),
            'return_url' => url('shop/pay/return'),
            'name' => mb_substr((string)$order['order_no'] . ' 商城订单', 0, 60),
            'money' => number_format((float)$order['pay_amount'], 2, '.', ''),
        ];
        $params['sign'] = self::epaySign($params, trim((string)Settings::get('shop_epay_key', '')));
        $params['sign_type'] = 'MD5';
        return $base . '?' . http_build_query($params);
    }

    public static function epayVerify(array $params): bool
    {
        $sign = (string)($params['sign'] ?? '');
        if ($sign === '') {
            return false;
        }
        $expect = self::epaySign($params, trim((string)Settings::get('shop_epay_key', '')));
        return hash_equals($expect, strtolower($sign));
    }
}
