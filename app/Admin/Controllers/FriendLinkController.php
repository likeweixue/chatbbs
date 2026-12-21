<?php

declare(strict_types=1);

namespace App\Admin\Controllers;

use App\Admin\AdminUI;
use App\Admin\BaseAdmin;
use App\Core\Request;
use App\Core\Upload;
use App\Models\Notification;
use App\Services\FriendLinks;

/**
 * 友情链接管理：统一维护，自动同步到单栏 / 双栏 / 三栏
 * 同时审核前台用户提交的友情链接申请
 */
class FriendLinkController extends BaseAdmin
{
    public static function links(): array
    {
        return FriendLinks::links();
    }

    public function index(): string
    {
        // ---------- 前台申请待审核 ----------
        $applies = FriendLinks::applies();
        $html = '';
        if ($applies) {
            $rows = [];
            foreach ($applies as $a) {
                $rows[] = [
                    'id' => (int)($a['id'] ?? 0),
                    'name' => (string)($a['name'] ?? ''),
                    'url' => (string)($a['url'] ?? ''),
                    'desc' => (string)($a['desc'] ?? ''),
                    'icon' => (string)($a['icon'] ?? ''),
                    'contact' => (string)($a['contact'] ?? ''),
                    'username' => (string)($a['username'] ?? ''),
                    'created_at' => (string)($a['created_at'] ?? ''),
                ];
            }
            $html .= '<div class="adm-alert warn">有 ' . count($applies) . ' 条前台提交的友情链接申请等待审核，通过后将自动出现在前台友情链接中。</div>';
            $html .= AdminUI::table([
                'primary' => 'id',
                'rows' => $rows,
                'columns' => [
                    ['key' => 'name', 'label' => '网站名称', 'render' => fn($r) => '<b>' . h((string)$r['name']) . '</b>'],
                    ['key' => 'url', 'label' => '网址', 'render' => fn($r) => '<a href="' . h((string)$r['url']) . '" target="_blank" rel="noopener" class="adm-link">' . h(str_cut((string)$r['url'], 50)) . '</a>'],
                    ['key' => 'desc', 'label' => '简介', 'render' => fn($r) => h(str_cut((string)($r['desc'] ?? ''), 30))],
                    ['key' => 'contact', 'label' => '联系方式', 'width' => '140px', 'render' => fn($r) => h((string)$r['contact'])],
                    ['key' => 'username', 'label' => '申请人', 'width' => '100px', 'render' => fn($r) => h((string)($r['username'] ?: '—'))],
                    ['key' => 'created_at', 'label' => '申请时间', 'width' => '140px', 'render' => fn($r) => h(format_date((string)$r['created_at']))],
                ],
                'actions' => [
                    ['label' => '通过', 'url' => admin_url('friend-links/apply/{id}/approve'), 'type' => 'post', 'confirm' => '通过后该链接将直接显示在前台友情链接中，确定通过？'],
                    ['label' => '拒绝', 'url' => admin_url('friend-links/apply/{id}/reject'), 'type' => 'post', 'class' => 'danger', 'confirm' => '确定拒绝并删除这条申请？'],
                ],
            ]);
        }

        // ---------- 已上线友链 ----------
        $links = self::links();
        $html .= '<div class="adm-alert info">友情链接统一在这里维护，单栏、双栏、三栏布局会自动同步；前台「申请友链」提交的申请也会出现在本页顶部。</div>';
        $rows = [];
        foreach ($links as $i => $l) {
            $rows[] = ['id' => $i, 'name' => $l['name'], 'url' => $l['url'], 'desc' => $l['desc'] ?? '', 'icon' => $l['icon'] ?? ''];
        }
        $html .= AdminUI::table([
            'primary' => 'id',
            'rows' => $rows,
            'columns' => [
                ['key' => 'id', 'label' => '序号', 'width' => '60px', 'render' => fn($r) => (string)((int)$r['id'] + 1)],
                ['key' => 'name', 'label' => '名称'],
                ['key' => 'url', 'label' => '网址', 'render' => fn($r) => '<a href="' . h((string)$r['url']) . '" target="_blank" rel="noopener">' . h((string)$r['url']) . '</a>'],
                ['key' => 'desc', 'label' => '介绍', 'render' => fn($r) => h(str_cut((string)($r['desc'] ?? ''), 40))],
            ],
            'actions' => [
                ['label' => '编辑', 'url' => admin_url('friend-links/edit/{id}')],
                ['label' => '删除', 'url' => admin_url('friend-links/delete/{id}'), 'type' => 'post', 'class' => 'danger', 'confirm' => '确定删除该友情链接？'],
            ],
        ]);

        $html .= '<div class="adm-panel"><div class="adm-panel-head">新增友情链接</div><div class="adm-panel-body">'
            . $this->formHtml(0) . '</div></div>';

        return $this->pageView('友情链接', 'friend_links', $html);
    }

    /** 新增 / 编辑共用的表单 */
    private function formHtml(int $id): string
    {
        $links = self::links();
        $data = $id >= 0 && isset($links[$id]) ? $links[$id] : [];
        return AdminUI::form([
            'action' => admin_url('friend-links/save'),
            'data' => $data,
            // 新增页传 -1，避免 id=0 命中已有列表项而误判成编辑
            'hidden' => ['id' => isset($links[$id]) ? $id : -1],
            'submit' => $id >= 0 && isset($links[$id]) ? '保存修改' : '添加',
            'back' => admin_url('friend-links'),
            'fields' => [
                ['name' => 'name', 'label' => '名称'],
                ['name' => 'url', 'label' => '网址', 'tip' => '完整 http(s):// 地址'],
                ['name' => 'desc', 'label' => '介绍', 'type' => 'textarea', 'rows' => 2, 'tip' => '显示在友情链接面板里'],
                ['name' => 'icon', 'label' => '网站图标', 'type' => 'image', 'tip' => '可上传图片（建议正方形）或填写图片地址；留空自动读取网站 favicon'],
            ],
        ]);
    }

    /** 编辑表单页 */
    public function edit(int $id): string
    {
        $links = self::links();
        if (!isset($links[$id])) {
            return $this->pageView('友情链接', 'friend_links',
                '<div class="adm-alert error">该友情链接不存在</div><a class="adm-btn" href="' . h(admin_url('friend-links')) . '">返回列表</a>');
        }
        $html = '<div class="adm-panel"><div class="adm-panel-head">编辑友情链接</div><div class="adm-panel-body">'
            . $this->formHtml($id) . '</div></div>';
        return $this->pageView('编辑友情链接', 'friend_links', $html);
    }

    public function save(): void
    {
        $name = $this->pure('name', 80);
        $url = $this->pure('url', 500);
        $desc = $this->pure('desc', 255);
        $icon = $this->pure('icon', 500);
        // 上传网站图标：有文件时以新上传为准，否则沿用输入的地址
        $file = Request::file('icon_file');
        if ($file) {
            [$ok, $res] = Upload::save($file, 'site', (int)(\App\Core\Auth::id() ?? 0));
            if (!$ok) {
                $this->back('图标上传失败：' . (string)$res, 'error');
            }
            $icon = (string)($res['url'] ?? '');
        }
        $id = Request::int('id', -1);
        if ($name === '' || $url === '') {
            $this->back('名称和网址不能为空', 'error');
        }
        $links = self::links();
        $item = ['name' => $name, 'url' => $url, 'desc' => $desc, 'icon' => $icon];
        // id >= 0 表示编辑已有项；否则为新增
        if ($id >= 0 && isset($links[$id])) {
            $links[$id] = $item;
            FriendLinks::saveLinks($links);
            $this->log('编辑友情链接', $name);
            $this->back('友情链接已更新');
        }
        $links[] = $item;
        FriendLinks::saveLinks($links);
        $this->log('新增友情链接', $name);
        $this->back('友情链接已添加');
    }

    public function delete(int $id): void
    {
        $links = self::links();
        if (isset($links[$id])) {
            $name = $links[$id]['name'];
            unset($links[$id]);
            FriendLinks::saveLinks(array_values($links));
            $this->log('删除友情链接', $name);
        }
        $this->back('友情链接已删除');
    }

    /** 通过前台提交的友链申请 */
    public function approveApply(int $id): void
    {
        $item = FriendLinks::approve($id);
        if (!$item) {
            $this->back('申请不存在或已处理', 'error');
        }
        $this->log('通过友情链接申请', (string)($item['name'] ?? ''));
        $this->markApplyNotified($item);
        // 通知申请人：申请已通过
        if ((int)($item['user_id'] ?? 0) > 0) {
            Notification::safe(
                (int)$item['user_id'],
                'friend_link',
                '友情链接申请已通过',
                '你提交的「' . (string)($item['name'] ?? '') . '」已通过审核，现已展示在友情链接中',
                url('friend-links')
            );
        }
        $this->back('已通过申请，友情链接已上线');
    }

    /** 拒绝前台提交的友链申请 */
    public function rejectApply(int $id): void
    {
        $item = FriendLinks::reject($id);
        if (!$item) {
            $this->back('申请不存在或已处理', 'error');
        }
        $this->log('拒绝友情链接申请', (string)($item['name'] ?? ''));
        $this->markApplyNotified($item);
        // 通知申请人：申请未通过
        if ((int)($item['user_id'] ?? 0) > 0) {
            Notification::safe(
                (int)$item['user_id'],
                'friend_link',
                '友情链接申请未通过',
                '你提交的「' . (string)($item['name'] ?? '') . '」未通过审核，可完善站点后重新申请',
                url('friend-links')
            );
        }
        $this->back('已拒绝该申请');
    }

    /** 申请处理后，同步清除管理员收到的对应未读通知 */
    private function markApplyNotified(array $item): void
    {
        try {
            $titlePrefix = '有新的友情链接申请：' . mb_substr((string)($item['name'] ?? ''), 0, 20);
            \App\Core\Database::query(
                'UPDATE ' . \App\Core\Database::table('notifications')
                . ' SET is_read = 1 WHERE is_read = 0 AND type = ? AND title LIKE ? AND link = ?',
                ['friend_link', $titlePrefix . '%', admin_url('friend-links')]
            );
        } catch (\Throwable $e) {
            // 清理已读失败不影响审核结果
        }
    }
}
