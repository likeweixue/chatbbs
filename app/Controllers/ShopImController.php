<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\View;
use App\Models\Forbidden;
use App\Models\ShopCart;
use App\Models\ShopIm;
use App\Models\ShopItem;
use App\Models\ShopOrder;
use App\Models\ShopShop;

/**
 * 商城在线消息：买卖双方聊天 + 平台客服会话（页面 / 发送 / 轮询）
 */
class ShopImController extends BaseController
{
    private function renderList(array $conversations, int $activeId): string
    {
        return View::partial('shop/_im_list', [
            'conversations' => $conversations,
            'active_id' => $activeId,
        ]);
    }

    /** 会话列表签名：变化时前端才替换左侧列表 HTML */
    private function listSig(array $conversations, int $activeId): string
    {
        $parts = ['a' . $activeId];
        foreach ($conversations as $c) {
            $parts[] = (int)$c['id'] . ':' . (int)$c['unread'] . ':' . (int)($c['last_message_id'] ?? 0) . ':' . (string)($c['last_at'] ?? '');
        }
        return md5(implode('|', $parts));
    }

    private function cleanContent(string $raw): string
    {
        $s = str_replace(["\r\n", "\r"], "\n", $raw);
        $s = strip_tags($s);
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $s) ?? $s;
        $s = trim($s);
        if (mb_strlen($s) > ShopIm::MSG_MAX) {
            $s = mb_substr($s, 0, ShopIm::MSG_MAX);
        }
        return $s;
    }

    private function noticeClosed(): string
    {
        return $this->render('errors/notice', [
            'title' => '消息功能未开启',
            'message' => '商城在线客服 / 买卖聊天功能暂未开启，请稍后再试。',
        ]);
    }

    /* ==================== 页面 ==================== */

    /** 消息中心（会话列表） */
    public function index(): string
    {
        $this->requireLogin();
        if (!ShopIm::enabled()) {
            return $this->noticeClosed();
        }
        $uid = $this->userId();
        $convs = ShopIm::conversations($uid);
        return $this->render('shop/im', [
            'title' => L('消息'),
            'conversations' => $convs,
            'active' => null,
            'messages' => [],
            'payloads' => [],
            'list_sig' => $this->listSig($convs, 0),
            'poll_ms' => ShopIm::pollMs(),
            'cart_count' => ShopCart::count($uid),
        ]);
    }

    /** 会话详情 */
    public function thread(int $id): string
    {
        $this->requireLogin();
        if (!ShopIm::enabled()) {
            return $this->noticeClosed();
        }
        $uid = $this->userId();
        $conv = ShopIm::find($id);
        if (!$conv) {
            return $this->render('errors/notice', ['title' => '会话不存在', 'message' => '该会话不存在或已被删除。']);
        }
        if ((int)$conv['user_id'] !== $uid && (int)$conv['target_id'] !== $uid) {
            return $this->render('errors/notice', ['title' => '无权查看', 'message' => '无权查看该会话。']);
        }
        ShopIm::markRead($id, $uid);
        $active = ShopIm::threadFor($id, $uid);
        if (!$active) {
            return $this->render('errors/notice', ['title' => '会话不存在', 'message' => '该会话不存在或已被删除。']);
        }
        $rows = ShopIm::messagesFor($id, 0, 200);
        $users = ShopIm::participants($conv);
        $payloads = [];
        foreach ($rows as $m) {
            $payloads[] = ShopIm::payload($m, $conv, $uid, $users);
        }
        $convs = ShopIm::conversations($uid);
        return $this->render('shop/im', [
            'title' => $active['is_service'] ? '平台客服' : ('与 ' . $active['title'] . ' 的对话'),
            'conversations' => $convs,
            'active' => $active,
            'messages' => $rows,
            'payloads' => $payloads,
            'list_sig' => $this->listSig($convs, $id),
            'poll_ms' => ShopIm::pollMs(),
            'cart_count' => ShopCart::count($uid),
        ]);
    }

    /* ==================== 动作 ==================== */

    /** 发起 / 打开会话 */
    public function start(): void
    {
        $this->requireLogin();
        if (!ShopIm::enabled()) {
            $this->fail('在线消息功能已关闭');
        }
        $uid = $this->userId();
        $type = (string)Request::post('type', 'item') === 'service' ? 'service' : 'item';

        if ($type === 'service') {
            $conv = ShopIm::startConversation($uid, 0, 0, 'service');
            if (!$conv) {
                $this->fail('创建客服会话失败');
            }
            $target = url('shop/messages/' . (int)$conv['id']);
            if (Request::isAjax()) {
                $this->success(['id' => (int)$conv['id'], 'url' => $target], '已打开客服会话');
            }
            redirect('shop/messages/' . (int)$conv['id']);
        }

        $itemId = Request::int('item_id', 0);
        $orderId = Request::int('order_id', 0);
        $shopId = Request::int('shop_id', 0);
        $sellerId = 0;
        $buyerId = $uid;

        if ($itemId > 0) {
            $item = ShopItem::find($itemId);
            if (!$item) {
                $this->fail('商品不存在或已下架');
            }
            if ((int)$item['user_id'] === $uid && $orderId <= 0) {
                $this->fail('不能联系自己发布的商品');
            }
            $sellerId = (int)$item['user_id'];
            if ($shopId <= 0) {
                $shopId = (int)$item['shop_id'];
            }
            if ($orderId <= 0 && $shopId <= 0) {
                $shopId = 0;
            }
        }
        if ($orderId > 0) {
            $order = ShopOrder::find($orderId);
            if (!$order) {
                $this->fail('订单不存在');
            }
            if ((int)$order['user_id'] !== $uid && (int)$order['seller_id'] !== $uid) {
                $this->fail('只能针对自己的订单发起沟通');
            }
            $buyerId = (int)$order['user_id'];
            $sellerId = (int)$order['seller_id'];
            $shopId = (int)$order['shop_id'];
            $first = ShopOrder::items($orderId)[0] ?? null;
            if ($itemId <= 0 && $first) {
                $itemId = (int)($first['item_id'] ?? 0);
            }
            if ($sellerId <= 0 && $itemId > 0) {
                $it = ShopItem::find($itemId);
                if ($it) {
                    $sellerId = (int)$it['user_id'];
                }
            }
        }
        if ($sellerId <= 0 && $shopId > 0) {
            $shop = ShopShop::find($shopId);
            if ($shop) {
                $sellerId = (int)$shop['user_id'];
            }
        }
        if ($sellerId <= 0) {
            $this->fail('找不到卖家信息');
        }
        if ($buyerId === $sellerId) {
            $this->fail('不能和自己聊天');
        }
        $conv = ShopIm::startConversation($buyerId, $sellerId, $shopId, 'item', $itemId, $orderId);
        if (!$conv) {
            $this->fail('创建会话失败');
        }
        if (Request::isAjax()) {
            $this->success(['id' => (int)$conv['id'], 'url' => url('shop/messages/' . (int)$conv['id'])], '已打开会话');
        }
        redirect('shop/messages/' . (int)$conv['id']);
    }

    /** 发送消息（AJAX；普通表单提交则闪存提示并返回） */
    public function send(): void
    {
        $this->requireLogin();
        if (!ShopIm::enabled()) {
            $this->fail('在线消息功能已关闭');
        }
        $uid = $this->userId();
        $convId = Request::int('conversation_id', Request::int('id', 0));
        $conv = ShopIm::find($convId);
        if (!$conv) {
            $this->fail('会话不存在');
        }
        if ((int)$conv['user_id'] !== $uid && (int)$conv['target_id'] !== $uid) {
            $this->fail('无权在该会话发言');
        }
        $content = $this->cleanContent((string)Request::post('content', ''));
        if ($content === '') {
            $this->fail('消息内容不能为空');
        }
        if (Forbidden::enabled()) {
            $hits = Forbidden::check($content);
            if ($hits) {
                Forbidden::countHits($hits);
                $this->fail('消息包含违禁内容，请修改后再发送');
            }
        }
        $role = (int)$conv['user_id'] === $uid ? 'user' : 'seller';
        [$ok, $msg, $row] = ShopIm::sendMessage($convId, $uid, $content, $role);
        if (!$ok || !$row) {
            $this->fail($msg);
        }
        $convs = ShopIm::conversations($uid);
        if (!Request::isAjax()) {
            $this->back('已发送', 'success');
        }
        $fresh = ShopIm::find($convId) ?? $conv;
        $this->success([
            'message' => ShopIm::payload($row, $fresh, $uid, ShopIm::participants($fresh)),
            'list_html' => $this->renderList($convs, $convId),
            'list_sig' => $this->listSig($convs, $convId),
            'unread' => ShopIm::unreadTotal($uid),
            'server_time' => date('Y-m-d H:i:s'),
        ], '已发送');
    }

    /** 轮询新消息 / 会话列表（页面不可见时前端不请求） */
    public function poll(): void
    {
        $this->requireLogin();
        if (!ShopIm::enabled()) {
            $this->success(['messages' => [], 'list_html' => '', 'list_sig' => '', 'unread' => 0]);
        }
        $uid = $this->userId();
        $convId = Request::int('conversation_id', Request::int('id', 0));
        $after = max(0, Request::int('after', 0));
        $messages = [];
        $conv = null;
        $rows = [];
        if ($convId > 0) {
            $conv = ShopIm::find($convId);
            if ($conv && ((int)$conv['user_id'] === $uid || (int)$conv['target_id'] === $uid)) {
                $rows = ShopIm::messagesFor($convId, $after, 100);
                $unread = (int)$conv['user_id'] === $uid ? (int)$conv['user_unread'] : (int)$conv['target_unread'];
                if ($rows || $unread > 0) {
                    ShopIm::markRead($convId, $uid);
                }
                if ($rows) {
                    $users = ShopIm::participants($conv);
                    foreach ($rows as $m) {
                        $messages[] = ShopIm::payload($m, $conv, $uid, $users);
                    }
                }
            } else {
                $convId = 0;
            }
        }
        $convs = ShopIm::conversations($uid);
        $this->success([
            'messages' => $messages,
            'list_html' => $this->renderList($convs, $convId),
            'list_sig' => $this->listSig($convs, $convId),
            'unread' => ShopIm::unreadTotal($uid),
            'active_id' => $convId,
            'server_time' => date('Y-m-d H:i:s'),
        ]);
    }
}
