<?php

declare(strict_types=1);

namespace App\Admin\Controllers;

use App\Admin\BaseAdmin;
use App\Core\Database;
use App\Core\Request;
use App\Models\ChatGroup;
use App\Models\Message;
use App\Models\User;

/**
 * 后台：聊天管理（三栏式：会话列表 / 消息记录 / 详情操作）
 *
 * 把原先割裂的「私信管理」与「群聊管理」合并为一个工作台：
 * 左栏按 scope=pm|group 列出会话，中栏展示选中会话的消息，右栏给出对象资料与操作。
 */
class ChatManageController extends BaseAdmin
{
    public function index(): string
    {
        $scope = (string)Request::get('scope', 'pm');
        if ($scope !== 'group') {
            $scope = 'pm';
        }
        $kw = trim((string)Request::get('kw', ''));
        // 会话列表用 sp 分页，消息列表用 mp 分页，互不干扰
        $page = max(1, Request::int('sp', 1));

        // 会话列表分页（两种 scope 共用 sp 参数）
        $perPage = 30;
        $listTotal = $scope === 'group'
            ? ChatGroup::adminGroupCount($kw)
            : Message::adminConversationCount($kw);
        $offset = ($page - 1) * $perPage;
        $conversations = $scope === 'group'
            ? ChatGroup::adminGroups($kw, $perPage, $offset)
            : Message::adminConversations($kw, $perPage, $offset);

        $base = $this->baseUrl('chat-manage', ['scope' => $scope, 'kw' => $kw]);
        $pager = $this->chatPager($listTotal, $perPage, $page, $base, 'sp');

        // 当前选中的会话：私聊用 a/b，群聊用 gid
        $a = Request::int('a');
        $b = Request::int('b');
        $gid = Request::int('gid');
        $thread = [];
        $threadTotal = 0;
        $threadPager = '';
        $peer = null;
        $group = null;
        $members = [];
        $threadPage = 1;

        if ($scope === 'pm' && $a > 0 && $b > 0 && $a !== $b) {
            $threadPage = max(1, Request::int('mp', 1));
            $perThread = 100;
            $threadTotal = Message::adminThreadCount($a, $b);
            $thread = Message::adminThread($a, $b, $perThread, ($threadPage - 1) * $perThread);
            $threadPager = $this->chatPager($threadTotal, $perThread, $threadPage,
                $this->baseUrl('chat-manage', ['scope' => 'pm', 'a' => $a, 'b' => $b, 'kw' => $kw]), 'mp');
            // 对方 = 非当前查看视角的一方，默认取 b；资料卡两个都列
            $peer = User::find($b);
            // 审计：查看私信内容留痕（记昵称而不是裸 ID，事后能看懂是谁）
            $this->log('查看私信会话', $this->logUser($a) . ' <-> ' . $this->logUser($b));
        } elseif ($scope === 'group' && $gid > 0) {
            $threadPage = max(1, Request::int('mp', 1));
            $perThread = 100;
            $group = ChatGroup::find($gid);
            if ($group) {
                $threadTotal = ChatGroup::adminMessageCount($gid);
                $thread = ChatGroup::adminMessages($gid, $perThread, ($threadPage - 1) * $perThread);
                $members = ChatGroup::members($gid);
                $threadPager = $this->chatPager($threadTotal, $perThread, $threadPage,
                    $this->baseUrl('chat-manage', ['scope' => 'group', 'gid' => $gid, 'kw' => $kw]), 'mp');
                $owner = User::find((int)$group['owner_id']);
                $group['owner_name'] = $owner ? (string)($owner['nickname'] ?: $owner['username']) : '-';
                $this->log('查看群聊消息', '群 ' . $gid . ' ' . (string)$group['name']);
            }
        }

        $stats = [
            'pm_conversations' => (int)Database::value(
                'SELECT COUNT(*) FROM (SELECT LEAST(from_id,to_id),GREATEST(from_id,to_id) FROM '
                . Database::table('private_messages') . ' GROUP BY LEAST(from_id,to_id),GREATEST(from_id,to_id)) t', [], 0),
            'pm_messages' => (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('private_messages'), [], 0),
            'groups' => (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('chat_groups'), [], 0),
            'group_messages' => (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('chat_group_messages'), [], 0),
        ];

        return $this->render('chat_manage', [
            'title' => '聊天管理',
            'current_key' => 'chat_manage',
            'scope' => $scope,
            'kw' => $kw,
            'conversations' => $conversations,
            'listTotal' => $listTotal,
            'pager' => $pager,
            'a' => $a,
            'b' => $b,
            'gid' => $gid,
            'thread' => $thread,
            'threadTotal' => $threadTotal,
            'threadPager' => $threadPager,
            'threadPage' => $threadPage,
            'peer' => $peer,
            'group' => $group,
            'members' => $members,
            'stats' => $stats,
        ]);
    }

    /** 删除单条私信 */
    public function deleteMessage(): void
    {
        $id = Request::int('id');
        if (Message::adminDeleteById($id)) {
            $this->log('删除私信', 'ID:' . $id);
            $this->back('私信已删除');
        }
        $this->back('删除失败', 'error');
    }

    /** 删除两个用户之间的全部私信 */
    public function deleteThread(): void
    {
        $a = Request::int('a');
        $b = Request::int('b');
        if ($a <= 0 || $b <= 0 || $a === $b) {
            $this->back('参数无效', 'error');
        }
        $n = Message::adminDeleteThread($a, $b);
        $this->log('删除私信会话', $this->logUser($a) . ' <-> ' . $this->logUser($b) . '，共 ' . $n . ' 条');
        $this->back('已删除 ' . $n . ' 条私信');
    }

    /** 删除单条群消息 */
    public function deleteGroupMessage(): void
    {
        $id = Request::int('id');
        if (ChatGroup::adminDeleteMessage($id)) {
            $this->log('删除群消息', 'ID:' . $id);
            $this->back('群消息已删除');
        }
        $this->back('删除失败', 'error');
    }

    /**
     * 自定义分页：支持指定页码参数名（会话列表用 sp，消息列表用 mp）
     */
    private function chatPager(int $total, int $perPage, int $page, string $baseUrl, string $param): string
    {
        $pages = (int)ceil($total / max(1, $perPage));
        if ($pages <= 1) {
            return '';
        }
        $page = max(1, min($page, $pages));
        $link = static function (int $p) use ($baseUrl, $param): string {
            return h($baseUrl . (str_contains($baseUrl, '?') ? '&' : '?') . $param . '=' . $p);
        };
        $html = '<div class="cb-pagination">';
        if ($page > 1) {
            $html .= '<a class="page" href="' . $link($page - 1) . '">上一页</a>';
        }
        $start = max(1, $page - 2);
        $end = min($pages, $page + 2);
        if ($start > 1) {
            $html .= '<a class="page" href="' . $link(1) . '">1</a>';
            if ($start > 2) {
                $html .= '<span class="page dots">…</span>';
            }
        }
        for ($i = $start; $i <= $end; $i++) {
            $html .= '<a class="page' . ($i === $page ? ' active' : '') . '" href="' . $link($i) . '">' . $i . '</a>';
        }
        if ($end < $pages) {
            if ($end < $pages - 1) {
                $html .= '<span class="page dots">…</span>';
            }
            $html .= '<a class="page" href="' . $link($pages) . '">' . $pages . '</a>';
        }
        if ($page < $pages) {
            $html .= '<a class="page" href="' . $link($page + 1) . '">下一页</a>';
        }
        return $html . '</div>';
    }
}
