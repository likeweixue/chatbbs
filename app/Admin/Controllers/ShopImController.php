<?php

declare(strict_types=1);

namespace App\Admin\Controllers;

use App\Admin\BaseAdmin;
use App\Core\Auth;
use App\Core\Request;
use App\Core\View;
use App\Models\ShopIm;
use App\Models\User;

/**
 * 后台在线客服：查看客服 / 买卖会话，客服会话可直接回复买家
 */
class ShopImController extends BaseAdmin
{
    private function tabType(): string
    {
        $t = (string)Request::get('type', '');
        return in_array($t, ['service', 'item'], true) ? $t : '';
    }

    private function renderList(array $conversations, int $activeId, string $type): string
    {
        return View::renderFile(CB_ROOT . '/admin/templates/_shop_im_list.php', [
            'conversations' => $conversations,
            'active_id' => $activeId,
            'type' => $type,
        ]);
    }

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

    private function baseData(string $type, ?array $conversations = null, int $activeId = 0): array
    {
        $convs = $conversations ?? ShopIm::adminConversations($type, '');
        return [
            'title' => '在线客服',
            'current_key' => 'shop_im',
            'conversations' => $convs,
            'type' => $type,
            'list_sig' => $this->listSig($convs, $activeId),
            'poll_ms' => ShopIm::pollMs(),
            'service_unread' => ShopIm::serviceUnread(),
            'active' => null,
            'payloads' => [],
            'last_id' => 0,
            'error' => '',
        ];
    }

    /** 客服在后台查看消息时刷新活跃时间，前台据此显示客服在线 */
    private function touchOnline(): void
    {
        $aid = (int)(Auth::id() ?? 0);
        if ($aid > 0) {
            try {
                User::touch($aid);
            } catch (\Throwable $e) {
            }
        }
    }

    public function index(): string
    {
        $this->touchOnline();
        $type = $this->tabType();
        return $this->render('shop_im', $this->baseData($type));
    }

    public function view(int $id): string
    {
        $this->touchOnline();
        $type = $this->tabType();
        $conv = ShopIm::adminFind($id);
        if (!$conv) {
            $data = $this->baseData($type);
            $data['error'] = '会话不存在或已删除';
            return $this->render('shop_im', $data);
        }
        if ((string)$conv['type'] === 'service') {
            ShopIm::markRead($id, 0, true);
            $conv = ShopIm::adminFind($id) ?? $conv;
        }
        $viewerId = (int)(Auth::id() ?? 0);
        $rows = ShopIm::messagesFor($id, 0, 200);
        $users = ShopIm::participants($conv);
        $payloads = [];
        $lastId = 0;
        foreach ($rows as $m) {
            $payloads[] = ShopIm::payload($m, $conv, $viewerId, $users);
            $lastId = max($lastId, (int)$m['id']);
        }
        $convs = ShopIm::adminConversations($type, '');
        $data = $this->baseData($type, $convs, $id);
        $data['title'] = '在线客服 · ' . (string)$conv['buyer_name'];
        $data['active'] = $conv;
        $data['payloads'] = $payloads;
        $data['last_id'] = $lastId;
        $data['list_sig'] = $this->listSig($convs, $id);
        return $this->render('shop_im', $data);
    }

    public function send(): void
    {
        $this->touchOnline();
        $isAjax = Request::isAjax();
        $convId = Request::int('conversation_id', Request::int('id', 0));
        $conv = ShopIm::find($convId);
        if (!$conv) {
            if ($isAjax) {
                $this->fail('会话不存在');
            }
            $this->back('会话不存在', 'error');
        }
        if ((string)$conv['type'] !== 'service') {
            if ($isAjax) {
                $this->fail('买卖双方会话平台客服不可直接发言，请通过投诉与介入处理');
            }
            $this->back('买卖双方会话平台客服不可直接发言', 'error');
        }
        $content = $this->cleanContent((string)Request::post('content', ''));
        if ($content === '') {
            if ($isAjax) {
                $this->fail('回复内容不能为空');
            }
            $this->back('回复内容不能为空', 'error');
        }
        $adminId = (int)(Auth::id() ?? 0);
        [$ok, $msg, $row] = ShopIm::sendMessage($convId, $adminId, $content, 'admin');
        if (!$ok || !$row) {
            if ($isAjax) {
                $this->fail($msg);
            }
            $this->back($msg, 'error');
        }
        if (!$isAjax) {
            $this->back('已回复', 'success');
        }
        $fresh = ShopIm::find($convId) ?? $conv;
        $type = $this->tabType();
        $convs = ShopIm::adminConversations($type, '');
        $this->success([
            'message' => ShopIm::payload($row, $fresh, $adminId, ShopIm::participants($fresh)),
            'list_html' => $this->renderList($convs, $convId, $type),
            'list_sig' => $this->listSig($convs, $convId),
            'unread' => ShopIm::serviceUnread(),
        ], '已回复');
    }

    public function poll(): void
    {
        $this->touchOnline();
        $adminId = (int)(Auth::id() ?? 0);
        $convId = Request::int('conversation_id', Request::int('id', 0));
        $after = max(0, Request::int('after', 0));
        $type = $this->tabType();
        $messages = [];
        if ($convId > 0) {
            $conv = ShopIm::adminFind($convId);
            if ($conv) {
                $rows = ShopIm::messagesFor($convId, $after, 100);
                if ($rows && (string)$conv['type'] === 'service') {
                    ShopIm::markRead($convId, 0, true);
                }
                if ($rows) {
                    $users = ShopIm::participants($conv);
                    foreach ($rows as $m) {
                        $messages[] = ShopIm::payload($m, $conv, $adminId, $users);
                    }
                }
            }
        }
        $convs = ShopIm::adminConversations($type, '');
        $this->success([
            'messages' => $messages,
            'list_html' => $this->renderList($convs, $convId, $type),
            'list_sig' => $this->listSig($convs, $convId),
            'unread' => ShopIm::serviceUnread(),
        ]);
    }
}
