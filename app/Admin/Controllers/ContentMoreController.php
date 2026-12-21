<?php

declare(strict_types=1);

namespace App\Admin\Controllers;

use App\Admin\AdminUI;
use App\Admin\BaseAdmin;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Security;
use App\Core\Settings;
use App\Models\Attachment;
use App\Models\Notification;
use App\Models\Report;
use App\Models\Say;
use App\Models\Tag;
use App\Models\Thread;
use App\Models\User;

/**
 * 内容管理：标签 / 标记 / 说说 / 推荐 / 附件 / 举报
 */
class ContentMoreController extends BaseAdmin
{
    /* ================== 标签 ================== */
    public function tags(): string
    {
        $kw = (string)Request::get('kw', '');
        $where = '1=1';
        $params = [];
        if ($kw !== '') {
            $where .= ' AND (name LIKE ? OR alias LIKE ?)';
            $params[] = '%' . $kw . '%';
            $params[] = '%' . $kw . '%';
        }
        $t = $this->queryPage(
            'SELECT * FROM ' . Database::table('tags') . ' WHERE ' . $where . ' ORDER BY threads DESC, id DESC',
            'SELECT COUNT(*) FROM ' . Database::table('tags') . ' WHERE ' . $where,
            $params,
            20,
            $this->baseUrl('tags', ['kw' => $kw])
        );

        $html = '<div class="adm-panel"><div class="adm-panel-head">用户标签权限</div><div class="adm-panel-body">'
            . AdminUI::form([
                'action' => admin_url('tags/settings'),
                'data' => Settings::all(),
                'submit' => '保存标签权限',
                'fields' => [
                    ['name' => 'allow_user_tag', 'label' => '允许普通用户自建标签', 'type' => 'switch',
                        'tip' => '关闭后只有管理员可以创建新标签；已有标签仍可正常选择'],
                    ['name' => 'max_tags', 'label' => '每帖最多标签数', 'type' => 'number', 'tip' => '建议 3 - 8'],
                ],
            ]) . '</div></div>';

        $html .= AdminUI::filter([
            'action' => admin_url('tags'),
            'fields' => [['name' => 'kw', 'label' => '标签关键词', 'value' => $kw]],
        ]);
        $html .= AdminUI::table([
            'primary' => 'id',
            'rows' => $t['items'],
            'bulk_action' => admin_url('tags/bulk'),
            'bulk' => [
                ['label' => '通过', 'value' => 'pass', 'class' => 'success'],
                ['label' => '删除', 'value' => 'delete', 'class' => 'danger', 'confirm' => '确定删除选中标签？'],
            ],
            'columns' => [
                ['key' => 'id', 'label' => 'ID', 'width' => '60px'],
                ['key' => 'name', 'label' => '标签', 'render' => fn($r) => '<span class="adm-tag" style="background:' . h((string)$r['color']) . '22;color:' . h((string)$r['color']) . '">'
                    . h((string)$r['name']) . '</span>'
                    . ((int)($r['admin_only'] ?? 0) === 1 ? ' <span class="adm-tag orange" title="仅管理员可用">管理员专属</span>' : '')],
                ['key' => 'alias', 'label' => '别名', 'width' => '160px'],
                ['key' => 'description', 'label' => '描述', 'render' => fn($r) => h(str_cut((string)$r['description'], 40))],
                ['key' => 'threads', 'label' => '主题数', 'width' => '80px'],
                ['key' => 'hot', 'label' => '热度', 'width' => '70px'],
                ['key' => 'status', 'label' => '状态', 'width' => '80px', 'render' => fn($r) => (int)$r['status'] === 1
                    ? '<span class="adm-tag green">通过</span>' : '<span class="adm-tag orange">待审</span>'],
            ],
            'actions' => [
                ['label' => '编辑', 'url' => admin_url('tags/edit/{id}')],
                ['label' => '删除', 'url' => admin_url('tags/delete/{id}'), 'type' => 'post', 'class' => 'danger', 'confirm' => '确定删除该标签？'],
            ],
        ]);
        $html .= '<div class="adm-pager">' . $t['pager'] . '</div>';

        $tagOpts = [];
        foreach (Database::fetchAll('SELECT id, name FROM ' . Database::table('tags') . ' ORDER BY id DESC LIMIT 200') as $tg) {
            $tagOpts[(int)$tg['id']] = (string)$tg['name'];
        }
        $html .= '<div class="adm-panel"><div class="adm-panel-head">新增标签</div><div class="adm-panel-body">'
            . AdminUI::form([
                'action' => admin_url('tags/save'),
                'submit' => '新增',
                'fields' => [
                    ['name' => 'name', 'label' => '标签名', 'placeholder' => '多个可用逗号分隔批量新增'],
                    ['name' => 'alias', 'label' => '别名', 'tip' => '多个别名用逗号分隔'],
                    ['name' => 'color', 'label' => '颜色', 'type' => 'color', 'value' => '#4D698E'],
                    ['name' => 'description', 'label' => '描述', 'type' => 'textarea'],
                    ['name' => 'admin_only', 'label' => '管理员专属', 'type' => 'switch',
                        'tip' => '开启后普通用户发帖时看不到、也不能使用或自建该标签（如「公告」）'],
                    ['name' => 'status', 'label' => '状态', 'type' => 'select', 'options' => [1 => '通过', 0 => '待审']],
                ],
            ]) . '</div></div>';

        $html .= '<div class="adm-panel"><div class="adm-panel-head">标签合并</div><div class="adm-panel-body">'
            . AdminUI::form([
                'action' => admin_url('tags/merge'),
                'submit' => '合并',
                'fields' => [
                    ['name' => 'source_id', 'label' => '源标签', 'type' => 'select', 'options' => $tagOpts, 'tip' => '将被合并并删除'],
                    ['name' => 'target_id', 'label' => '目标标签', 'type' => 'select', 'options' => $tagOpts],
                ],
            ]) . '</div></div>';

        return $this->pageView('标签管理（共 ' . $t['total'] . ' 个）', 'tags', $html);
    }

    public function tagSettings(): void
    {
        Settings::setMany([
            'allow_user_tag' => Request::bool('allow_user_tag') ? 1 : 0,
            'max_tags' => (string)max(1, min(20, Request::int('max_tags', 5))),
        ]);
        \App\Core\Cache::forget('settings');
        $this->log('修改标签权限');
        $this->back('标签权限已保存');
    }

    public function tagEdit(int $id): string
    {
        $tag = Tag::find($id);
        if (!$tag) {
            return $this->pageView('标签不存在', 'tags', '<div class="adm-alert error">标签不存在</div>');
        }
        $html = AdminUI::form([
            'action' => admin_url('tags/save'),
            'data' => $tag,
            'hidden' => ['id' => $id],
            'submit' => '保存',
            'back' => admin_url('tags'),
            'fields' => [
                ['name' => 'name', 'label' => '标签名'],
                ['name' => 'alias', 'label' => '别名'],
                ['name' => 'slug', 'label' => '标识'],
                ['name' => 'color', 'label' => '颜色', 'type' => 'color'],
                ['name' => 'icon', 'label' => '图标'],
                ['name' => 'description', 'label' => '描述', 'type' => 'textarea'],
                ['name' => 'admin_only', 'label' => '管理员专属', 'type' => 'switch',
                    'tip' => '开启后仅管理员可用；普通用户不可见、不可选'],
                ['name' => 'status', 'label' => '状态', 'type' => 'select', 'options' => [1 => '通过', 0 => '待审']],
            ],
        ]);
        return $this->pageView('编辑标签：' . (string)$tag['name'], 'tags', $html);
    }

    public function tagSave(): void
    {
        $id = Request::int('id');
        $name = $this->pure('name', 50);
        if ($name === '') {
            $this->back('标签名不能为空', 'error');
        }
        if ($id > 0) {
            Tag::update($id, [
                'name' => $name,
                'alias' => $this->pure('alias', 255),
                'slug' => $this->pure('slug', 80),
                'color' => $this->pure('color', 20),
                'icon' => $this->pure('icon', 255),
                'description' => $this->pure('description', 255),
                'admin_only' => Request::bool('admin_only') ? 1 : 0,
                'status' => Request::int('status', 1),
            ]);
            $this->log('编辑标签', $name);
            $this->back('标签已保存');
        }
        $names = array_filter(array_map('trim', preg_split('/[,，]/u', $name)));
        foreach ($names as $n) {
            if (Tag::findByName($n)) {
                continue;
            }
            Tag::create($n, [
                'color' => $this->pure('color', 20),
                'alias' => $this->pure('alias', 255),
                'description' => $this->pure('description', 255),
                'admin_only' => Request::bool('admin_only') ? 1 : 0,
                'status' => Request::int('status', 1),
            ]);
        }
        $this->log('新增标签', $name);
        $this->back('标签已新增');
    }

    public function tagDelete(int $id): void
    {
        Tag::delete($id);
        $this->log('删除标签', 'ID:' . $id);
        $this->back('标签已删除');
    }

    public function tagMerge(): void
    {
        $source = Request::int('source_id');
        $target = Request::int('target_id');
        if ($source <= 0 || $target <= 0 || $source === $target) {
            $this->back('请选择不同的源标签与目标标签', 'error');
        }
        Tag::merge($source, $target);
        $this->log('合并标签', $source . '→' . $target);
        $this->back('标签已合并');
    }

    public function tagBulk(): void
    {
        $ids = $this->ids();
        $act = (string)Request::post('act', '');
        if (!$ids) {
            $this->back('请先选择标签', 'error');
        }
        foreach ($ids as $id) {
            if ($act === 'delete') {
                Tag::delete($id);
            } elseif ($act === 'pass') {
                Tag::update($id, ['status' => 1]);
            }
        }
        $this->log('标签批量操作', $act);
        $this->back('操作完成');
    }

    /* ================== 帖子标记 ================== */
    public function marks(): string
    {
        $rows = Database::fetchAll('SELECT * FROM ' . Database::table('thread_marks') . ' ORDER BY sort_order ASC, id ASC');
        $groupOpts = [];
        foreach (User::groups() as $g) {
            $groupOpts[(int)$g['id']] = (string)$g['name'];
        }
        $html = AdminUI::table([
            'primary' => 'id',
            'rows' => $rows,
            'columns' => [
                ['key' => 'id', 'label' => 'ID', 'width' => '60px'],
                ['key' => 'name', 'label' => '标记名称', 'render' => fn($r) => '<span class="adm-tag" style="background:' . h((string)$r['color']) . '22;color:' . h((string)$r['color']) . '">'
                    . h((string)$r['name']) . '</span>'],
                ['key' => 'icon', 'label' => '图标', 'width' => '80px'],
                ['key' => 'groups', 'label' => '可用用户组', 'width' => '200px', 'render' => function ($r) use ($groupOpts) {
                    $ids = array_filter(array_map('intval', explode(',', (string)$r['groups'])));
                    if (!$ids) {
                        return '<span class="muted">不限</span>';
                    }
                    $out = [];
                    foreach ($ids as $i) {
                        $out[] = h($groupOpts[$i] ?? ('#' . $i));
                    }
                    return implode('、', $out);
                }],
                ['key' => 'sort_order', 'label' => '排序', 'width' => '80px'],
            ],
            'actions' => [
                ['label' => '编辑', 'url' => admin_url('marks?edit={id}')],
                ['label' => '删除', 'url' => admin_url('marks/delete/{id}'), 'type' => 'post', 'class' => 'danger', 'confirm' => '确定删除该标记？'],
            ],
        ]);

        $edit = null;
        $editId = Request::int('edit');
        if ($editId > 0) {
            $edit = Database::fetch('SELECT * FROM ' . Database::table('thread_marks') . ' WHERE id = ?', [$editId]) ?: null;
        }
        $html .= '<div class="adm-panel"><div class="adm-panel-head">' . ($edit ? '编辑标记' : '新增标记') . '</div><div class="adm-panel-body">'
            . AdminUI::form([
                'action' => admin_url('marks/save'),
                'data' => $edit ?? [],
                'hidden' => ['id' => $edit['id'] ?? 0],
                'submit' => '保存',
                'fields' => [
                    ['name' => 'name', 'label' => '标记名称', 'placeholder' => '如：精华、公告、活动'],
                    ['name' => 'color', 'label' => '颜色', 'type' => 'color'],
                    ['name' => 'icon', 'label' => '图标', 'tip' => 'emoji 或图标 class'],
                    ['name' => 'groups', 'label' => '可用用户组', 'type' => 'checkboxes', 'options' => $groupOpts, 'tip' => '不勾选表示所有用户组可用'],
                    ['name' => 'sort_order', 'label' => '排序', 'type' => 'number'],
                ],
            ]) . '</div></div>';

        return $this->pageView('帖子标记', 'marks', $html, [
            ['label' => '+ 新增标记', 'url' => admin_url('marks'), 'class' => 'primary'],
        ]);
    }

    public function markSave(): void
    {
        $id = Request::int('id');
        $data = [
            'name' => $this->pure('name', 50),
            'color' => $this->pure('color', 20),
            'icon' => $this->pure('icon', 50),
            'groups' => implode(',', array_map('intval', (array)Request::post('groups', []))),
            'sort_order' => Request::int('sort_order'),
        ];
        if ($data['name'] === '') {
            $this->back('标记名称不能为空', 'error');
        }
        if ($id > 0) {
            Database::update('thread_marks', $data, 'id = ?', ['i' => $id]);
        } else {
            Database::insert('thread_marks', $data);
        }
        $this->log('保存帖子标记', $data['name']);
        $this->back('标记已保存');
    }

    public function markDelete(int $id): void
    {
        Database::update('threads', ['mark_id' => 0], 'mark_id = ?', ['m' => $id]);
        Database::delete('thread_marks', 'id = ?', ['i' => $id]);
        $this->log('删除帖子标记', 'ID:' . $id);
        $this->back('标记已删除');
    }

    /* ================== 说说 ================== */
    public function says(): string
    {
        $filters = ['status' => Request::input('status', ''), 'kw' => (string)Request::get('kw', '')];
        $where = '1=1';
        $params = [];
        if ($filters['status'] !== '') {
            $where .= ' AND s.status = ?';
            $params[] = (int)$filters['status'];
        }
        if ($filters['kw'] !== '') {
            $where .= ' AND s.content LIKE ?';
            $params[] = '%' . $filters['kw'] . '%';
        }
        $st = Database::table('says');
        $ut = Database::table('users');
        $p = $this->queryPage(
            'SELECT s.*, u.username FROM ' . $st . ' s LEFT JOIN ' . $ut . ' u ON u.id = s.user_id
             WHERE ' . $where . ' ORDER BY s.id DESC',
            'SELECT COUNT(*) FROM ' . $st . ' s WHERE ' . $where,
            $params,
            20,
            $this->baseUrl('says', $filters)
        );

        $html = AdminUI::filter([
            'action' => admin_url('says'),
            'fields' => [
                ['name' => 'status', 'label' => '全部状态', 'type' => 'select', 'options' => ['1' => '正常', '0' => '待审核'], 'value' => $filters['status']],
                ['name' => 'kw', 'label' => '内容关键词', 'value' => $filters['kw']],
            ],
        ]);
        $html .= AdminUI::table([
            'primary' => 'id',
            'rows' => $p['items'],
            'bulk_action' => admin_url('says/bulk'),
            'bulk' => [
                ['label' => '通过', 'value' => 'pass', 'class' => 'success'],
                ['label' => '隐藏', 'value' => 'hide', 'class' => 'warn'],
                ['label' => '删除', 'value' => 'delete', 'class' => 'danger', 'confirm' => '确定删除选中说说？将移入回收站，可在回收站恢复。'],
            ],
            'columns' => [
                ['key' => 'id', 'label' => 'ID', 'width' => '60px'],
                ['key' => 'content', 'label' => '内容', 'render' => function ($r) {
                    $imgs = json_decode((string)$r['images'], true);
                    $n = is_array($imgs) ? count($imgs) : 0;
                    return h(str_cut(strip_tags((string)$r['content']), 70)) . ($n > 0 ? ' <span class="adm-tag blue">' . $n . '图</span>' : '');
                }],
                ['key' => 'username', 'label' => '作者', 'width' => '110px'],
                ['key' => 'likes', 'label' => '点赞', 'width' => '70px'],
                ['key' => 'comments', 'label' => '评论', 'width' => '70px'],
                ['key' => 'status', 'label' => '状态', 'width' => '80px', 'render' => fn($r) => (int)$r['status'] === 1
                    ? '<span class="adm-tag green">正常</span>' : '<span class="adm-tag orange">待审</span>'],
                ['key' => 'created_at', 'label' => '时间', 'width' => '130px', 'render' => fn($r) => format_date($r['created_at'])],
            ],
            'actions' => [
                ['label' => '删除', 'url' => admin_url('says/delete/{id}'), 'type' => 'post', 'class' => 'danger', 'confirm' => '确定删除该说说？将移入回收站，可在回收站恢复。'],
            ],
        ]);
        $html .= '<div class="adm-pager">' . $p['pager'] . '</div>';

        return $this->pageView('说说管理（共 ' . $p['total'] . ' 条）', 'says', $html, [
            ['label' => '待审 ' . (int)Database::count('says', 'status = 0'), 'url' => admin_url('says?status=0'), 'class' => 'warn'],
        ]);
    }

    /**
     * 说说被删除 / 隐藏 / 恢复时通知作者
     */
    private function notifySayAction(array $say, string $act): void
    {
        $authorId = (int)($say['user_id'] ?? 0);
        $adminId = (int)(Auth::id() ?? 0);
        if ($authorId <= 0 || $authorId === $adminId) {
            return;
        }
        $snippet = mb_substr(strip_tags((string)($say['content'] ?? '')), 0, 50);
        $map = [
            'delete' => ['你的说说已被移入回收站', '被管理员移入回收站'],
            'hide' => ['你的说说已被隐藏', '被管理员隐藏'],
            'pass' => ['你的说说已通过审核', '已通过审核，正常显示'],
        ];
        if (!isset($map[$act])) {
            return;
        }
        [$title, $tail] = $map[$act];
        $link = $act === 'delete' ? 'say' : url('say') . '#say-' . (int)($say['id'] ?? 0);
        Notification::safe($authorId, 'audit', $title, '「' . $snippet . '」' . $tail, $link, $adminId);
    }

    public function sayDelete(int $id): void
    {
        $say = Say::find($id);
        // 软删除进回收站，彻底删除只在回收站里做
        Say::softDelete($id, (int)(Auth::id() ?? 0));
        if ($say) {
            $this->notifySayAction($say, 'delete');
        }
        $this->log('说说移入回收站', 'ID:' . $id);
        $this->back('说说已移入回收站');
    }

    public function sayBulk(): void
    {
        $ids = $this->ids();
        $act = (string)Request::post('act', '');
        if (!$ids) {
            $this->back('请先选择说说', 'error');
        }
        $in = implode(',', array_map('intval', $ids));
        $rows = Database::fetchAll('SELECT id, user_id, content, status FROM ' . Database::table('says') . ' WHERE id IN (' . $in . ')');
        $adminId = (int)(Auth::id() ?? 0);
        if ($act === 'pass') {
            Database::query('UPDATE ' . Database::table('says') . ' SET status = 1 WHERE id IN (' . $in . ')');
        } elseif ($act === 'hide') {
            Database::query('UPDATE ' . Database::table('says') . ' SET status = 0 WHERE id IN (' . $in . ')');
        } elseif ($act === 'delete') {
            // 软删除进回收站（不物理删除内容，保留可追溯记录）
            foreach ($ids as $sid) {
                Say::softDelete((int)$sid, $adminId);
            }
        }
        foreach ($rows as $row) {
            // 仅状态确实变化时通知，避免重复点击刷通知
            if ($act === 'pass' && (int)$row['status'] === 1) {
                continue;
            }
            if ($act === 'hide' && (int)$row['status'] === 0) {
                continue;
            }
            $this->notifySayAction($row, $act);
        }
        $this->log('说说批量操作', $act);
        $this->back('操作完成');
    }

    /* ================== 推荐 / 避雷 ================== */
    public function recommends(): string
    {
        $kind = Request::int('kind', 1);
        if (!in_array($kind, [1, -1], true)) {
            $kind = 1;
        }
        $rt = Database::table('recommendations');
        $tt = Database::table('threads');
        $ut = Database::table('users');
        $p = $this->queryPage(
            'SELECT r.*, t.title, u.username FROM ' . $rt . ' r
             LEFT JOIN ' . $tt . ' t ON t.id = r.thread_id
             LEFT JOIN ' . $ut . ' u ON u.id = r.user_id
             WHERE r.kind = ? ORDER BY r.id DESC',
            'SELECT COUNT(*) FROM ' . $rt . ' r WHERE r.kind = ?',
            [$kind],
            20,
            $this->baseUrl('recommends', ['kind' => $kind])
        );

        $html = AdminUI::filter([
            'action' => admin_url('recommends'),
            'fields' => [
                ['name' => 'kind', 'label' => '类型', 'type' => 'select', 'options' => [1 => '推荐', -1 => '避雷'], 'value' => $kind],
            ],
        ]);
        $html .= AdminUI::table([
            'primary' => 'id',
            'rows' => $p['items'],
            'columns' => [
                ['key' => 'id', 'label' => 'ID', 'width' => '60px'],
                ['key' => 'title', 'label' => '主题', 'render' => fn($r) => '<a href="' . h(url('thread/' . (int)$r['thread_id'])) . '" target="_blank">'
                    . h(str_cut((string)($r['title'] ?? ('#' . (int)$r['thread_id'])), 40)) . '</a>'],
                ['key' => 'username', 'label' => '操作人', 'width' => '110px'],
                ['key' => 'kind', 'label' => '类型', 'width' => '80px', 'render' => fn($r) => (int)$r['kind'] === 1
                    ? '<span class="adm-tag green">推荐</span>' : '<span class="adm-tag red">避雷</span>'],
                ['key' => 'reason', 'label' => '理由', 'render' => fn($r) => h(str_cut((string)$r['reason'], 40))],
                ['key' => 'created_at', 'label' => '时间', 'width' => '130px', 'render' => fn($r) => format_date($r['created_at'])],
            ],
            'actions' => [
                ['label' => '删除', 'url' => admin_url('recommends/delete/{id}'), 'type' => 'post', 'class' => 'danger', 'confirm' => '确定删除该记录？'],
            ],
        ]);
        $html .= '<div class="adm-pager">' . $p['pager'] . '</div>';
        return $this->pageView('推荐 / 避雷管理（共 ' . $p['total'] . ' 条）', 'recommends', $html);
    }

    public function recommendDelete(int $id): void
    {
        $row = Database::fetch('SELECT * FROM ' . Database::table('recommendations') . ' WHERE id = ?', [$id]);
        Database::delete('recommendations', 'id = ?', ['i' => $id]);
        if ($row) {
            \App\Models\Recommend::sync((int)$row['thread_id']);
        }
        $this->log('删除推荐记录', 'ID:' . $id);
        $this->back('记录已删除');
    }

    /* ================== 附件库 ================== */
    public function attachments(): string
    {
        $filters = ['space' => (string)Request::get('space', ''), 'kw' => (string)Request::get('kw', '')];
        $where = '1=1';
        $params = [];
        if ($filters['space'] !== '') {
            $where .= ' AND a.space = ?';
            $params[] = $filters['space'];
        }
        if ($filters['kw'] !== '') {
            $where .= ' AND a.name LIKE ?';
            $params[] = '%' . $filters['kw'] . '%';
        }
        $at = Database::table('attachments');
        $ut = Database::table('users');
        $p = $this->queryPage(
            'SELECT a.*, u.username FROM ' . $at . ' a LEFT JOIN ' . $ut . ' u ON u.id = a.user_id
             WHERE ' . $where . ' ORDER BY a.id DESC',
            'SELECT COUNT(*) FROM ' . $at . ' a WHERE ' . $where,
            $params,
            20,
            $this->baseUrl('attachments', $filters)
        );
        $total = (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('attachments'), [], 0);
        $size = (float)Database::value('SELECT SUM(size) FROM ' . Database::table('attachments'), [], 0);

        // 附件是否按图片展示：is_image 标记或后缀命中图片白名单（兼容历史数据）
        $attIsImage = static function (array $r): bool {
            if ((int)($r['is_image'] ?? 0) === 1) {
                return true;
            }
            $ext = strtolower((string)($r['ext'] ?? ''));
            return $ext !== '' && in_array($ext, \App\Core\Upload::$imageExt, true);
        };
        // 「查看」弹层所需的行数据（属性值全部转义）
        $attViewAttrs = static function (array $r) use ($attIsImage): string {
            $ext = strtolower((string)($r['ext'] ?? ''));
            $id = (int)$r['id'];
            return 'data-att-view'
                . ' data-att-kind="' . ($attIsImage($r) ? 'image' : 'file') . '"'
                . ' data-att-name="' . h((string)($r['name'] ?? '')) . '"'
                . ' data-att-ext="' . h(strtoupper($ext !== '' ? $ext : 'FILE')) . '"'
                . ' data-att-size="' . h(format_size((float)($r['size'] ?? 0))) . '"'
                . ' data-att-space="' . h((string)($r['space'] ?? '')) . '"'
                . ' data-att-uploader="' . h((string)($r['username'] ?? '')) . '"'
                . ' data-att-time="' . h(format_date((string)($r['created_at'] ?? ''))) . '"'
                . ' data-att-src="' . h(url('attachment/' . $id . '/preview')) . '"'
                . ' data-att-url="' . h(url('attachment/' . $id . '/download')) . '"';
        };

        $html = '<div class="adm-panel"><div class="adm-panel-head">附件数据</div><div class="adm-panel-body">'
            . '<div class="adm-stats">'
            . '<div class="adm-stat"><div class="adm-stat__label">附件总数</div><div class="adm-stat__value">' . $total . '</div></div>'
            . '<div class="adm-stat"><div class="adm-stat__label">占用空间</div><div class="adm-stat__value">' . format_size($size) . '</div></div>'
            . '</div></div></div>';
        $html .= AdminUI::filter([
            'action' => admin_url('attachments'),
            'fields' => [
                ['name' => 'space', 'label' => '全部空间', 'type' => 'select', 'options' => ['shared' => '共享空间', 'private' => '私人空间', 'avatars' => '头像', 'covers' => '封面'], 'value' => $filters['space']],
                ['name' => 'kw', 'label' => '文件名', 'value' => $filters['kw']],
            ],
        ]);
        $html .= AdminUI::table([
            'primary' => 'id',
            'rows' => $p['items'],
            'bulk_action' => admin_url('attachments/bulk'),
            'bulk' => [
                ['label' => '删除', 'value' => 'delete', 'class' => 'danger', 'confirm' => '确定删除选中附件？文件将一并删除！'],
            ],
            'columns' => [
                ['key' => 'id', 'label' => 'ID', 'width' => '60px'],
                ['key' => 'preview', 'label' => '预览', 'width' => '72px', 'render' => function ($r) use ($attIsImage, $attViewAttrs) {
                    $attrs = $attViewAttrs($r);
                    if ($attIsImage($r)) {
                        $src = url('attachment/' . (int)$r['id'] . '/preview');
                        return '<button type="button" class="adm-att-thumb" ' . $attrs . ' title="点击查看大图">'
                            . '<img src="' . h($src) . '" alt="" loading="lazy"></button>';
                    }
                    $ext = strtoupper((string)($r['ext'] ?? '')) ?: 'FILE';
                    return '<button type="button" class="adm-att-thumb adm-att-thumb--file" ' . $attrs . ' title="点击查看">'
                        . '<span>' . h(mb_substr($ext, 0, 5)) . '</span></button>';
                }],
                ['key' => 'name', 'label' => '文件名', 'render' => function ($r) use ($attViewAttrs) {
                    return '<button type="button" class="adm-att-name" ' . $attViewAttrs($r) . ' title="点击查看：' . h((string)$r['name']) . '">'
                        . h(str_cut((string)$r['name'], 40)) . '</button>';
                }],
                ['key' => 'space', 'label' => '空间', 'width' => '90px', 'render' => fn($r) => match ((string)$r['space']) {
                    'private' => '<span class="adm-tag orange">私人</span>',
                    'avatars' => '<span class="adm-tag blue">头像</span>',
                    'covers' => '<span class="adm-tag blue">封面</span>',
                    default => '<span class="adm-tag green">共享</span>',
                }],
                ['key' => 'size', 'label' => '大小', 'width' => '90px', 'render' => fn($r) => format_size((float)$r['size'])],
                ['key' => 'username', 'label' => '上传者', 'width' => '110px'],
                ['key' => 'downloads', 'label' => '下载', 'width' => '70px'],
                ['key' => 'fee', 'label' => '收费', 'width' => '90px', 'render' => fn($r) => (float)$r['fee'] > 0 ? money((float)$r['fee']) : '免费'],
                ['key' => 'created_at', 'label' => '时间', 'width' => '130px', 'render' => fn($r) => format_date($r['created_at'])],
            ],
            'actions' => [
                ['label' => '查看', 'url' => '#', 'attrs' => $attViewAttrs],
                ['label' => '删除', 'url' => admin_url('attachments/delete/{id}'), 'type' => 'post', 'class' => 'danger', 'confirm' => '确定删除该附件？'],
            ],
        ]);
        $html .= '<div class="adm-pager">' . $p['pager'] . '</div>';

        // 附件查看弹层（图片大图预览 / 非图片文件信息 + 下载）
        $html .= <<<'HTML'
<div class="adm-att-viewer" id="adm-att-viewer" hidden>
  <div class="adm-att-viewer__dialog" role="dialog" aria-modal="true" aria-labelledby="adm-att-viewer-title">
    <div class="adm-att-viewer__head">
      <div class="adm-att-viewer__title" id="adm-att-viewer-title"></div>
      <button type="button" class="adm-att-viewer__x" data-att-close aria-label="关闭">&times;</button>
    </div>
    <div class="adm-att-viewer__body">
      <img id="adm-att-viewer-img" src="" alt="" hidden>
      <div class="adm-att-viewer__file" id="adm-att-viewer-file" hidden></div>
    </div>
    <div class="adm-att-viewer__meta" id="adm-att-viewer-meta"></div>
    <div class="adm-att-viewer__foot">
      <a class="adm-btn primary" id="adm-att-viewer-dl" href="#" target="_blank" rel="noopener">下载文件</a>
      <a class="adm-btn" id="adm-att-viewer-open" href="#" target="_blank" rel="noopener" hidden>新窗口打开</a>
      <button type="button" class="adm-btn" data-att-close>关闭</button>
    </div>
  </div>
</div>
<script>
(function () {
  var modal = document.getElementById('adm-att-viewer');
  if (!modal) return;
  var img = document.getElementById('adm-att-viewer-img');
  var fileBox = document.getElementById('adm-att-viewer-file');
  var title = document.getElementById('adm-att-viewer-title');
  var meta = document.getElementById('adm-att-viewer-meta');
  var dl = document.getElementById('adm-att-viewer-dl');
  var openBtn = document.getElementById('adm-att-viewer-open');
  var lastFocus = null;
  var spaceMap = { shared: '共享空间', private: '私人空间', avatars: '头像', covers: '封面' };

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function showFileFallback(text) {
    img.hidden = true;
    fileBox.hidden = false;
    fileBox.innerHTML = '<span class="adm-att-viewer__ext">' + esc(modal.getAttribute('data-ext') || 'FILE')
      + '</span><p>' + esc(text) + '</p>';
  }

  function openViewer(el) {
    var d = el.dataset;
    var kind = d.attKind || 'file';
    var ext = d.attExt || 'FILE';
    lastFocus = el;
    title.textContent = d.attName || '附件';
    modal.setAttribute('data-ext', ext);
    meta.innerHTML = '类型：' + esc(ext)
      + ' · 大小：' + esc(d.attSize || '-')
      + ' · 空间：' + esc(spaceMap[d.attSpace] || d.attSpace || '-')
      + (d.attUploader ? ' · 上传者：' + esc(d.attUploader) : '')
      + (d.attTime ? ' · 时间：' + esc(d.attTime) : '');
    dl.href = d.attUrl || '#';
    if (kind === 'image') {
      fileBox.hidden = true;
      openBtn.hidden = false;
      openBtn.href = d.attSrc || '#';
      img.onerror = function () { showFileFallback('图片加载失败，文件可能已被清理或无权访问。'); };
      img.src = d.attSrc || '';
      img.alt = d.attName || '';
      img.hidden = false;
    } else {
      img.hidden = true;
      img.removeAttribute('src');
      openBtn.hidden = true;
      fileBox.hidden = false;
      fileBox.innerHTML = '<span class="adm-att-viewer__ext">' + esc(ext)
        + '</span><p>该附件不是图片，无法在线预览，请下载后查看。</p>';
    }
    modal.hidden = false;
    document.body.classList.add('adm-att-viewer-open');
  }

  function closeViewer() {
    modal.hidden = true;
    document.body.classList.remove('adm-att-viewer-open');
    img.removeAttribute('src');
    if (lastFocus && lastFocus.focus) lastFocus.focus();
    lastFocus = null;
  }

  document.addEventListener('click', function (e) {
    var trigger = e.target.closest('[data-att-view]');
    if (trigger) {
      e.preventDefault();
      openViewer(trigger);
      return;
    }
    if (e.target.closest('[data-att-close]')) {
      e.preventDefault();
      closeViewer();
      return;
    }
    if (e.target === modal && !modal.hidden) closeViewer();
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !modal.hidden) closeViewer();
  });
})();
</script>
HTML;

        return $this->pageView('附件库（共 ' . $p['total'] . ' 个）', 'attachments', $html);
    }

    public function attachmentDelete(int $id): void
    {
        Attachment::delete($id);
        $this->log('删除附件', 'ID:' . $id);
        $this->back('附件已删除');
    }

    public function attachmentBulk(): void
    {
        $ids = $this->ids();
        $act = (string)Request::post('act', '');
        if (!$ids) {
            $this->back('请先选择附件', 'error');
        }
        foreach ($ids as $id) {
            if ($act === 'delete') {
                Attachment::delete($id);
            }
        }
        $this->log('附件批量删除', implode(',', $ids));
        $this->back('操作完成');
    }

    /* ================== 举报审核 ================== */
    public function reports(): string
    {
        $status = Request::input('status', '0');
        $where = '1=1';
        $params = [];
        if ($status !== '') {
            $where .= ' AND r.status = ?';
            $params[] = (int)$status;
        }
        $rpt = Database::table('reports');
        $ut = Database::table('users');
        $p = $this->queryPage(
            'SELECT r.*, u.username FROM ' . $rpt . ' r LEFT JOIN ' . $ut . ' u ON u.id = r.user_id
             WHERE ' . $where . ' ORDER BY r.status ASC, r.id DESC',
            'SELECT COUNT(*) FROM ' . $rpt . ' r WHERE ' . $where,
            $params,
            20,
            $this->baseUrl('reports', ['status' => $status])
        );
        $html = AdminUI::filter([
            'action' => admin_url('reports'),
            'fields' => [
                ['name' => 'status', 'label' => '全部状态', 'type' => 'select', 'options' => ['0' => '待处理', '1' => '已处理', '2' => '已驳回'], 'value' => $status],
            ],
        ]);
        $html .= AdminUI::table([
            'primary' => 'id',
            'rows' => $p['items'],
            'columns' => [
                ['key' => 'id', 'label' => 'ID', 'width' => '60px'],
                ['key' => 'target_type', 'label' => '类型', 'width' => '90px', 'render' => fn($r) => h(Report::typeLabel((string)$r['target_type']))],
                ['key' => 'target_id', 'label' => '举报对象', 'width' => '260px', 'render' => function ($r) {
                    $title = str_cut((string)Report::targetTitle($r), 34);
                    $url = Report::targetUrl($r);
                    // 私信 / 群消息没有前台单条页面，点进举报详情看完整上下文
                    if ($url === '' && in_array((string)$r['target_type'], ['pm', 'group_message'], true)) {
                        $url = admin_url('reports/view/' . (int)$r['id']);
                    }
                    if ($url === '') {
                        return h($title);
                    }
                    return '<a class="adm-link" href="' . h($url) . '" target="_blank" rel="noopener" title="查看举报对象">' . h($title) . '</a>';
                }],
                ['key' => 'username', 'label' => '举报人', 'width' => '110px', 'render' => function ($r) {
                    $uid = (int)($r['user_id'] ?? 0);
                    $name = trim((string)($r['username'] ?? ''));
                    if ($name === '') {
                        $name = $uid > 0 ? '用户#' . $uid : '匿名用户';
                    }
                    if ($uid <= 0) {
                        return h($name);
                    }
                    return '<a class="adm-link" href="' . h(url('user/' . $uid)) . '" target="_blank" rel="noopener" title="查看举报人主页">' . h($name) . '</a>';
                }],
                ['key' => 'reason', 'label' => '原因', 'render' => fn($r) => h(str_cut((string)$r['reason'], 30))],
                ['key' => 'status', 'label' => '状态', 'width' => '90px', 'render' => fn($r) => match ((int)$r['status']) {
                    1 => '<span class="adm-tag green">已处理</span>',
                    2 => '<span class="adm-tag gray">已驳回</span>',
                    default => '<span class="adm-tag red">待处理</span>',
                }],
                ['key' => 'created_at', 'label' => '时间', 'width' => '130px', 'render' => fn($r) => format_date($r['created_at'])],
            ],
            'actions' => [
                ['label' => '详情', 'url' => admin_url('reports/view/{id}')],
                ['label' => '通过', 'url' => admin_url('reports/act/{id}/1'), 'type' => 'post', 'confirm' => '标记为已处理？'],
                ['label' => '驳回', 'url' => admin_url('reports/act/{id}/2'), 'type' => 'post', 'class' => 'danger'],
            ],
        ]);
        $html .= '<div class="adm-pager">' . $p['pager'] . '</div>';

        // 举报原因配置：按举报类型分组维护，前台举报框据此动态加载
        $typeLabels = Report::types();
        $typeTabs = '';
        $typePanels = '';
        $firstType = (string)array_key_first($typeLabels);
        foreach ($typeLabels as $type => $label) {
            $type = (string)$type;
            $reasons = Report::reasonsFor($type);
            $active = $type === $firstType;
            $typeTabs .= '<button type="button" class="adm-rp-tab' . ($active ? ' is-active' : '') . '" data-rp-tab="' . h($type) . '" role="tab">'
                . h((string)$label) . '<span class="adm-rp-tab__count">' . count($reasons) . '</span></button>';
            $chips = '';
            foreach ($reasons as $rs) {
                $chips .= '<span class="adm-rp-chip" draggable="true" title="拖动可调整显示顺序"><span class="adm-rp-chip__grip" aria-hidden="true">⋮⋮</span>'
                    . '<span class="adm-rp-chip__text">' . h((string)$rs) . '</span>'
                    . '<input type="hidden" name="reasons[' . h($type) . '][]" value="' . h((string)$rs) . '">'
                    . '<button type="button" class="adm-rp-chip__x" data-rp-del title="删除此选项" aria-label="删除此选项">&times;</button></span>';
            }
            $typePanels .= '<div class="adm-rp-panel' . ($active ? ' is-active' : '') . '" data-rp-panel="' . h($type) . '" data-rp-label="' . h((string)$label) . '" role="tabpanel">'
                . '<div class="adm-rp-chips" data-rp-chips>' . $chips . '</div>'
                . '<div class="adm-rp-add">'
                . '<input class="adm-input" type="text" maxlength="20" placeholder="输入举报原因，回车或点击「添加选项」" data-rp-input>'
                . '<button type="button" class="adm-btn" data-rp-add>+ 添加选项</button>'
                . '</div></div>';
        }
        $html .= '<div class="adm-panel" id="adm-reason-panel"><div class="adm-panel-head">举报原因设置</div><div class="adm-panel-body">'
            . '<div class="adm-alert info">前台举报框的「举报原因」按举报类型分别维护：先选择举报类型，再在下方添加、删除原因选项；按住选项左右拖动可调整展示顺序，顺序会随保存生效。某类型的原因全部删空并保存后，将恢复系统默认原因。前台每次打开举报框都会实时读取最新配置，无需刷新页面。</div>'
            . '<form method="post" action="' . h(admin_url('reports/reasons')) . '" id="adm-reason-form">' . csrf_field()
            . '<div class="adm-rp-label">举报类型</div>'
            . '<div class="adm-rp-tabs" role="tablist">' . $typeTabs . '</div>'
            . '<div class="adm-rp-label">原因选项<span class="adm-rp-label__cur" data-rp-cur>' . h((string)$typeLabels[$firstType]) . '</span></div>'
            . $typePanels
            . '<div class="adm-form-actions"><button class="adm-btn primary" type="submit">保存举报原因</button></div>'
            . '</form></div></div>';
        $html .= <<<'HTML'
<script>
(function () {
  var form = document.getElementById('adm-reason-form');
  if (!form) return;
  var tabs = form.querySelectorAll('[data-rp-tab]');
  var panels = form.querySelectorAll('[data-rp-panel]');
  var cur = form.querySelector('[data-rp-cur]');

  function refresh(panel) {
    var n = panel.querySelectorAll('.adm-rp-chip').length;
    var type = panel.getAttribute('data-rp-panel');
    var tab = form.querySelector('[data-rp-tab="' + type + '"]');
    if (tab) { var c = tab.querySelector('.adm-rp-tab__count'); if (c) c.textContent = String(n); }
    panel.classList.toggle('is-empty', n === 0);
  }

  function setTab(type) {
    Array.prototype.forEach.call(tabs, function (t) {
      t.classList.toggle('is-active', t.getAttribute('data-rp-tab') === type);
    });
    Array.prototype.forEach.call(panels, function (p) {
      var on = p.getAttribute('data-rp-panel') === type;
      p.classList.toggle('is-active', on);
      if (on) {
        if (cur) cur.textContent = p.getAttribute('data-rp-label') || '';
        var inp = p.querySelector('[data-rp-input]');
        if (inp) inp.focus();
      }
    });
  }

  function addReason(panel, text) {
    var input = panel.querySelector('[data-rp-input]');
    var raw = String(text || '').trim();
    if (!raw) { if (input) input.focus(); return; }
    if (raw.length > 20) raw = raw.slice(0, 20);
    var chips = panel.querySelector('[data-rp-chips]');
    var dup = false;
    Array.prototype.forEach.call(chips.querySelectorAll('.adm-rp-chip__text'), function (el) {
      if (el.textContent === raw) dup = true;
    });
    if (dup) {
      if (input) { input.classList.add('is-dup'); input.select(); setTimeout(function () { input.classList.remove('is-dup'); }, 1200); }
      return;
    }
    var type = panel.getAttribute('data-rp-panel');
    var chip = document.createElement('span');
    chip.className = 'adm-rp-chip';
    chip.setAttribute('draggable', 'true');
    chip.title = '拖动可调整显示顺序';
    var grip = document.createElement('span');
    grip.className = 'adm-rp-chip__grip';
    grip.setAttribute('aria-hidden', 'true');
    grip.textContent = '⋮⋮';
    var txt = document.createElement('span');
    txt.className = 'adm-rp-chip__text';
    txt.textContent = raw;
    var hid = document.createElement('input');
    hid.type = 'hidden';
    hid.name = 'reasons[' + type + '][]';
    hid.value = raw;
    var del = document.createElement('button');
    del.type = 'button';
    del.className = 'adm-rp-chip__x';
    del.setAttribute('data-rp-del', '');
    del.title = '删除此选项';
    del.innerHTML = '&times;';
    chip.appendChild(grip); chip.appendChild(txt); chip.appendChild(hid); chip.appendChild(del);
    chips.appendChild(chip);
    if (input) { input.value = ''; input.focus(); }
    refresh(panel);
  }

  Array.prototype.forEach.call(tabs, function (t) {
    t.addEventListener('click', function () { setTab(t.getAttribute('data-rp-tab')); });
  });

  Array.prototype.forEach.call(panels, function (panel) {
    refresh(panel);
    var input = panel.querySelector('[data-rp-input]');
    var btn = panel.querySelector('[data-rp-add]');
    var chips = panel.querySelector('[data-rp-chips]');
    if (btn) btn.addEventListener('click', function () { addReason(panel, input ? input.value : ''); });
    if (input) input.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); addReason(panel, input.value); }
    });
    panel.addEventListener('click', function (e) {
      var del = e.target.closest('[data-rp-del]');
      if (!del) return;
      var chip = del.closest('.adm-rp-chip');
      if (chip) { chip.remove(); refresh(panel); }
    });
    // 鼠标拖拽调整原因选项顺序：DOM 顺序即提交顺序
    if (chips) {
      var dragChip = null;
      var clearDropMarks = function () {
        Array.prototype.forEach.call(chips.querySelectorAll('.is-drag-before, .is-drag-after'), function (el) {
          el.classList.remove('is-drag-before', 'is-drag-after');
        });
      };
      chips.addEventListener('dragstart', function (e) {
        var chip = e.target.closest ? e.target.closest('.adm-rp-chip') : null;
        if (!chip || chip.parentNode !== chips) return;
        dragChip = chip;
        chip.classList.add('is-dragging');
        e.dataTransfer.effectAllowed = 'move';
        try { e.dataTransfer.setData('text/plain', (chip.querySelector('.adm-rp-chip__text') || {}).textContent || ''); } catch (err) {}
      });
      chips.addEventListener('dragend', function () {
        if (dragChip) dragChip.classList.remove('is-dragging');
        dragChip = null;
        clearDropMarks();
      });
      chips.addEventListener('dragover', function (e) {
        if (!dragChip || dragChip.parentNode !== chips) return;
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
        var target = e.target.closest ? e.target.closest('.adm-rp-chip') : null;
        clearDropMarks();
        if (!target || target === dragChip) return;
        var r = target.getBoundingClientRect();
        target.classList.add(e.clientX < r.left + r.width / 2 ? 'is-drag-before' : 'is-drag-after');
      });
      chips.addEventListener('drop', function (e) {
        if (!dragChip || dragChip.parentNode !== chips) return;
        e.preventDefault();
        var target = e.target.closest ? e.target.closest('.adm-rp-chip') : null;
        clearDropMarks();
        if (!target || target === dragChip) return;
        var r = target.getBoundingClientRect();
        if (e.clientX < r.left + r.width / 2) chips.insertBefore(dragChip, target);
        else chips.insertBefore(dragChip, target.nextSibling);
        refresh(panel);
      });
    }
  });

  form.addEventListener('submit', function () {
    // 输入框里已输入但没点「添加」的内容自动补入，避免丢失
    Array.prototype.forEach.call(panels, function (panel) {
      var input = panel.querySelector('[data-rp-input]');
      if (input && input.value.trim() !== '') addReason(panel, input.value);
    });
  });
})();
</script>
HTML;
        return $this->pageView('举报审核（待处理 ' . (int)Report::pending() . '）', 'reports', $html);
    }

    /** 保存按类型区分的举报原因 */
    public function reportReasons(): void
    {
        $input = Request::post('reasons', []);
        $map = [];
        foreach (array_keys(Report::types()) as $type) {
            $list = is_array($input) ? ($input[$type] ?? []) : [];
            if (!is_array($list)) { $list = [$list]; }
            $items = [];
            foreach ($list as $v) {
                if (!is_scalar($v)) { continue; }
                $v = trim((string)$v);
                if ($v === '') { continue; }
                if (mb_strlen($v) > 20) { $v = mb_substr($v, 0, 20); }
                if (!in_array($v, $items, true)) { $items[] = $v; }
            }
            if ($items) { $map[$type] = $items; }
        }
        \App\Core\Settings::set('report_reasons', $map ? json_encode($map, JSON_UNESCAPED_UNICODE) : '');
        \App\Core\Cache::forget('settings');
        $this->log('保存举报原因配置');
        $this->back('举报原因已保存');
    }

    public function reportView(int $id): string
    {
        $report = Report::find($id);
        if (!$report) {
            return $this->pageView('举报不存在', 'reports', '<div class="adm-alert error">举报记录不存在</div>');
        }
        $targetUrl = Report::targetUrl($report);
        $targetTitle = (string)Report::targetTitle($report);
        $targetHtml = $targetUrl !== ''
            ? '<a class="adm-link" href="' . h($targetUrl) . '" target="_blank" rel="noopener">' . h($targetTitle) . '</a>'
            : h($targetTitle);
        $reporterId = (int)($report['user_id'] ?? 0);
        $reporterName = trim((string)($report['nickname'] ?? '')) ?: trim((string)($report['username'] ?? ''));
        if ($reporterName === '') {
            $reporterName = $reporterId > 0 ? '用户#' . $reporterId : '匿名用户';
        }
        $reporterHtml = $reporterId > 0
            ? '<a class="adm-link" href="' . h(url('user/' . $reporterId)) . '" target="_blank" rel="noopener">' . h($reporterName) . '</a>'
            : h($reporterName);
        $html = '<div class="adm-panel"><div class="adm-panel-head">举报详情 #' . $id . '</div><div class="adm-panel-body">';
        $html .= '<dl class="adm-kv">'
            . '<dt>举报类型</dt><dd>' . h(Report::typeLabel((string)$report['target_type'])) . '</dd>'
            . '<dt>举报对象</dt><dd>' . $targetHtml . '（ID:' . (int)$report['target_id'] . '）</dd>'
            . '<dt>举报人</dt><dd>' . $reporterHtml . '</dd>'
            . '<dt>举报原因</dt><dd>' . h((string)$report['reason']) . '</dd>'
            . '<dt>详细说明</dt><dd>' . nl2br(h((string)$report['detail'])) . '</dd>'
            . '<dt>当前状态</dt><dd>' . ((int)$report['status'] === 0 ? '待处理' : ((int)$report['status'] === 1 ? '已处理' : '已驳回')) . '</dd>'
            . '<dt>举报时间</dt><dd>' . h(format_date($report['created_at'])) . '</dd>'
            . '</dl>';
        // 聊天类 / 圈子举报：展示被举报对象的完整内容
        $tt = (string)$report['target_type'];
        if ($tt === 'pm' || $tt === 'group_message' || $tt === 'circle') {
            $detail = Report::targetDetail($report);
            $html .= '<div class="adm-alert info" style="margin-top:12px">'
                . '<b>' . h($detail['label']) . '</b>'
                . ($detail['author'] !== '' ? ' · 发送人：' . h($detail['author']) : '')
                . ($detail['extra'] !== '' ? '<div class="adm-hint">' . h($detail['extra']) . '</div>' : '')
                . '<div style="margin-top:8px;padding:10px 12px;background:var(--adm-bg);border-radius:4px;white-space:pre-wrap;word-break:break-all">'
                . h($detail['content'] !== '' ? $detail['content'] : '（内容已不存在）')
                . '</div></div>';
        }
        $html .= '</div></div>';

        $html .= '<div class="adm-panel"><div class="adm-panel-head">处理举报</div><div class="adm-panel-body">'
            . AdminUI::form([
                'action' => admin_url('reports/handle'),
                'hidden' => ['id' => $id],
                'submit' => '提交处理',
                'fields' => [
                    ['name' => 'status', 'label' => '处理结果', 'type' => 'select', 'options' => [1 => '已处理（违规成立）', 2 => '已驳回']],
                    ['name' => 'note', 'label' => '处理备注', 'type' => 'textarea', 'tip' => '将记录到操作日志'],
                    ['name' => 'punish', 'label' => '同时处理', 'type' => 'select', 'options' => [
                        0 => '仅记录，不处理内容',
                        1 => '删除被举报内容（移入回收站）',
                        2 => '隐藏被举报内容',
                    ]],
                ],
            ]) . '</div></div>';

        return $this->pageView('举报详情', 'reports', $html, [
            ['label' => '返回列表', 'url' => admin_url('reports')],
        ]);
    }

    public function reportHandle(): void
    {
        $adminId = (int)(Auth::id() ?? 0);
        $id = Request::int('id');
        $status = Request::int('status', 1);
        $note = $this->pure('note', 255);
        $punish = Request::int('punish');
        $report = Report::find($id);
        if (!$report) {
            $this->back('举报记录不存在', 'error');
        }
        Report::handle($id, $status, $adminId, $note);
        // 处理后立即清除管理员对应的未读举报通知（在删除对象前取标题，保证匹配准确）
        Report::markAdminNotificationsRead($report);

        if ($status === 1 && $punish > 0) {
            $tid = (int)$report['target_id'];
            // 全站统一：这里的「删除」一律软删除进回收站，
            // 只有后台回收站的「彻底删除」才物理删除，避免管理员误操作不可逆。
            if ($report['target_type'] === 'thread' && $punish === 1) {
                Thread::softDelete($tid, $adminId);
            } elseif ($report['target_type'] === 'thread' && $punish === 2) {
                Thread::update($tid, ['status' => 0]);
            } elseif ($report['target_type'] === 'post') {
                if ($punish === 1) {
                    \App\Models\Post::softDelete($tid, $adminId);
                } else {
                    \App\Models\Post::hide($tid);
                }
            } elseif ($report['target_type'] === 'say') {
                // 说说没有"隐藏"以外的处置，违规一律软删除进回收站
                Say::softDelete($tid, $adminId);
            } elseif ($report['target_type'] === 'circle') {
                // 圈子处置：punish=1 直接解散，punish=2 隐藏（status=0，前台不可见但数据保留）
                if ($punish === 1) {
                    \App\Models\Circle::delete($tid);
                } else {
                    \App\Models\Circle::update($tid, ['status' => 0]);
                }
            } elseif ($report['target_type'] === 'pm' || $report['target_type'] === 'group_message') {
                // 聊天消息没有"隐藏"状态，删除即处理（punish>0 一律删除）
                \App\Models\Report::deleteTarget((string)$report['target_type'], $tid);
            }
        }
        $this->notifyReporter($report, $status, $note);
        $this->log('处理举报', 'ID:' . $id . ' 结果:' . $status);
        $this->back('举报已处理');
    }

    public function reportAct(int $id, int $status): void
    {
        $report = Report::find($id);
        Report::handle($id, $status, (int)(Auth::id() ?? 0), '');
        if ($report) {
            Report::markAdminNotificationsRead($report);
            $this->notifyReporter($report, $status, '');
        }
        $this->log('处理举报', 'ID:' . $id . ' 结果:' . $status);
        $this->back('举报已处理');
    }

    /** 举报处理结果通知举报人 */
    private function notifyReporter(array $report, int $status, string $note): void
    {
        $reporterId = (int)($report['user_id'] ?? 0);
        if ($reporterId <= 0) {
            return;
        }
        $handled = $status === 1;
        $title = $handled ? '你的举报已处理' : '你的举报已驳回';
        $typeName = match ((string)$report['target_type']) {
            'thread' => '主题', 'post' => '回复', 'say' => '说说', 'user' => '用户',
            'circle' => '圈子', 'pm' => '私信', 'group_message' => '群消息', default => '内容',
        };
        $content = '你举报的' . $typeName . '「' . mb_substr((string)Report::targetTitle($report), 0, 40) . '」'
            . ($handled ? '，管理员已核实处理。' : '，经核查未违规。')
            . ($note !== '' ? '备注：' . $note : '');
        Notification::safe($reporterId, 'report', $title, $content, 'notifications', (int)(Auth::id() ?? 0));
    }
}
