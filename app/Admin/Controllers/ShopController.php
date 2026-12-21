<?php

declare(strict_types=1);

namespace App\Admin\Controllers;

use App\Admin\AdminUI;
use App\Admin\BaseAdmin;
use App\Core\Auth;
use App\Core\Cache;
use App\Core\Database;
use App\Core\Request;
use App\Core\Settings;
use App\Core\Upload;
use App\Models\Notification;
use App\Models\ShopCategory;
use App\Models\ShopComplaint;
use App\Models\ShopCoupon;
use App\Models\ShopItem;
use App\Models\ShopOrder;
use App\Models\ShopReview;
use App\Models\ShopShop;
use App\Services\Content;
use App\Services\ShopService;

/**
 * 商城后台：商品 / 分类 / SKU / 优惠券 / 评价 / 商家 / 提现 / 运费模板 / 设置
 */
class ShopController extends BaseAdmin
{
    /* ==================== 商品管理 ==================== */

    public function index(): string
    {
        $filters = [
            'kw' => (string)Request::get('kw', ''),
            'audit' => (string)Request::get('audit', 'all'),
            'category' => (string)Request::get('category', ''),
        ];
        $page = max(1, Request::int('page', 1));
        $p = ShopItem::listAdmin([
            'kw' => $filters['kw'],
            'audit' => $filters['audit'] === 'all' ? '' : $filters['audit'],
            'category' => $filters['category'],
            'page' => $page,
            'per_page' => 20,
        ]);
        $cats = ShopCategory::all();
        $catOpts = ['' => '全部分类'];
        foreach ($cats as $c) {
            $catOpts[(string)$c['id']] = (string)$c['name'];
        }
        $pendingAudit = (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('shop_items') . ' WHERE audit_status = 0', [], 0);
        $pendingOrders = (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('shop_orders') . " WHERE status = 'paid'", [], 0);
        $pendingRefunds = (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('shop_refunds') . ' WHERE status = 0', [], 0);
        $pendingShops = (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('shop_shops') . ' WHERE status = 0', [], 0);

        $html = AdminUI::statCards([
            ['label' => '待审核商品', 'value' => (string)$pendingAudit, 'color' => $pendingAudit ? '#e67e22' : ''],
            ['label' => '待发货订单', 'value' => (string)$pendingOrders, 'color' => $pendingOrders ? '#2980b9' : ''],
            ['label' => '待处理退款', 'value' => (string)$pendingRefunds, 'color' => $pendingRefunds ? '#c0392b' : ''],
            ['label' => '待审核商家', 'value' => (string)$pendingShops, 'color' => $pendingShops ? '#8e44ad' : ''],
        ]);
        $html .= AdminUI::filter([
            'action' => admin_url('shops'),
            'fields' => [
                ['name' => 'kw', 'label' => '商品名称 / 发布者', 'value' => $filters['kw']],
                ['name' => 'audit', 'label' => '全部审核状态', 'type' => 'select', 'value' => $filters['audit'], 'options' => ['all' => '全部', '1' => '已通过', '0' => '待审核', '2' => '已拒绝']],
                ['name' => 'category', 'label' => '全部分类', 'type' => 'select', 'value' => $filters['category'], 'options' => $catOpts],
            ],
        ]);
        $html .= AdminUI::table([
            'primary' => 'id',
            'rows' => $p['items'],
            'columns' => [
                ['key' => 'id', 'label' => 'ID', 'width' => '56px'],
                ['key' => 'title', 'label' => '商品', 'render' => function ($r) {
                    $img = ShopItem::primaryImage($r);
                    $thumb = $img !== '' ? '<img src="' . h($img) . '" alt="" style="width:40px;height:40px;object-fit:cover;border-radius:4px;vertical-align:middle;margin-right:8px">' : '';
                    return $thumb . '<a href="' . h(admin_url('shops/edit/' . (int)$r['id'])) . '">' . h((string)$r['title']) . '</a>'
                        . '<div class="adm-form-tip" style="margin:2px 0 0">' . h((string)($r['category_name'] ?? '')) . '</div>';
                }],
                ['key' => 'price', 'label' => '价格', 'width' => '100px', 'render' => fn($r) => money((float)$r['price'])],
                ['key' => 'stock', 'label' => '库存', 'width' => '70px'],
                ['key' => 'sales', 'label' => '销量', 'width' => '70px'],
                ['key' => 'username', 'label' => '发布者 / 店铺', 'width' => '140px', 'render' => fn($r) => h((string)$r['username'])
                    . ((int)$r['shop_id'] > 0 ? '<div class="adm-form-tip" style="margin:0">' . h((string)($r['shop_name'] ?? ('店铺#' . $r['shop_id']))) . '</div>' : '<div class="adm-form-tip" style="margin:0">平台自营</div>')],
                ['key' => 'audit_status', 'label' => '审核', 'width' => '86px', 'render' => fn($r) => match ((int)$r['audit_status']) {
                    1 => '<span class="adm-tag green">已通过</span>',
                    2 => '<span class="adm-tag red">已拒绝</span>',
                    default => '<span class="adm-tag orange">待审核</span>',
                }],
                ['key' => 'status', 'label' => '上架', 'width' => '76px', 'render' => fn($r) => (int)$r['status'] === 1
                    ? '<span class="adm-tag blue">上架</span>' : '<span class="adm-tag gray">下架</span>'],
                ['key' => 'created_at', 'label' => '发布时间', 'width' => '130px', 'render' => fn($r) => format_date($r['created_at'])],
            ],
            'actions' => [
                ['label' => '编辑', 'url' => admin_url('shops/edit/{id}')],
                ['label' => fn($r) => (int)$r['status'] === 1 ? '下架' : '上架', 'url' => admin_url('shops/toggle/{id}'), 'type' => 'post'],
                ['label' => '通过', 'url' => admin_url('shops/audit/{id}/1'), 'type' => 'post', 'show' => fn($r) => (int)$r['audit_status'] !== 1],
                ['label' => '拒绝', 'url' => admin_url('shops/audit/{id}/2'), 'type' => 'post', 'class' => 'danger', 'confirm' => '确定拒绝该商品？', 'show' => fn($r) => (int)$r['audit_status'] === 0],
                ['label' => '删除', 'url' => admin_url('shops/delete/{id}'), 'type' => 'post', 'class' => 'danger', 'confirm' => '确定删除该商品？'],
            ],
        ]);
        $html .= '<div class="adm-pager">' . \App\Core\View::paginate($p['total'], $p['per_page'], $p['page'], $this->baseUrl('shops', array_filter($filters, fn($v) => $v !== '' && $v !== 'all'))) . '</div>';

        return $this->pageView('商品管理（共 ' . $p['total'] . ' 件）', 'shops', $html, [
            ['label' => '+ 新增商品', 'url' => admin_url('shops/form'), 'class' => 'primary'],
        ]);
    }

    public function itemForm(int $id = 0): string
    {
        $item = $id > 0 ? ShopItem::find($id) : null;
        if ($id > 0 && !$item) {
            return $this->pageView('商品不存在', 'shops', '<div class="adm-alert error">商品不存在</div>');
        }
        $catOpts = [0 => '未分类'];
        foreach (ShopCategory::all() as $c) {
            $catOpts[(int)$c['id']] = (string)$c['name'];
        }
        $shopOpts = [0 => '平台自营'];
        foreach (ShopShop::all() as $s) {
            $shopOpts[(int)$s['id']] = (string)$s['name'] . '（' . ((int)$s['status'] === 1 ? '正常' : '未通过/禁用') . '）';
        }
        $tplOpts = [0 => '不使用模板（按商品固定运费）'];
        foreach (Database::fetchAll('SELECT * FROM ' . Database::table('shop_shipping_templates') . ' ORDER BY id ASC') as $t) {
            $tplOpts[(int)$t['id']] = (string)$t['name'] . '（基础运费 ' . money((float)$t['base_fee']) . '）';
        }
        $fields = [
            ['name' => 'title', 'label' => '商品名称'],
            ['name' => 'category_id', 'label' => '商品分类', 'type' => 'select', 'options' => $catOpts],
            ['name' => 'shop_id', 'label' => '所属店铺', 'type' => 'select', 'options' => $shopOpts, 'tip' => '平台自营商品不参与商家结算'],
            ['name' => 'description', 'label' => '商品简介', 'type' => 'textarea', 'rows' => 3],
            ['name' => 'content', 'label' => '商品详情', 'type' => 'textarea', 'rows' => 10, 'tip' => '支持基础 HTML 标签（p / br / strong / img / ul / ol / table 等），保存时自动安全过滤'],
            ['name' => 'price', 'label' => '售价', 'type' => 'number', 'step' => '0.01'],
            ['name' => 'stock', 'label' => '库存', 'type' => 'number'],
            ['name' => 'image', 'label' => '商品主图', 'type' => 'image', 'tip' => '可直接粘贴图片地址，或选择本地图片上传'],
            ['name' => 'images', 'label' => '商品图集', 'type' => 'textarea', 'rows' => 4, 'tip' => '每行一个图片地址，主图会自动包含在图集中'],
            ['name' => 'shipping_template_id', 'label' => '运费模板', 'type' => 'select', 'options' => $tplOpts],
            ['name' => 'shipping_fee', 'label' => '固定运费', 'type' => 'number', 'step' => '0.01', 'tip' => '未选择运费模板时使用；包邮填 0'],
            ['name' => 'audit_status', 'label' => '审核状态', 'type' => 'select', 'options' => [1 => '通过', 0 => '待审核', 2 => '拒绝']],
            ['name' => 'reject_reason', 'label' => '拒绝原因'],
            ['name' => 'status', 'label' => '上架销售', 'type' => 'switch'],
        ];
        $html = AdminUI::form([
            'action' => admin_url('shops/save'),
            'data' => $item ?? ['status' => 1, 'audit_status' => 1, 'price' => '0', 'stock' => '0'],
            'hidden' => ['id' => $id],
            'submit' => '保存商品',
            'back' => admin_url('shops'),
            'fields' => $fields,
        ]);

        if ($item) {
            $skus = ShopItem::allSkus($id);
            $rows = [];
            foreach ($skus as $s) {
                $rows[] = [
                    'id' => $s['id'], 'name' => $s['name'], 'price' => $s['price'], 'stock' => $s['stock'],
                    'image' => $s['image'], 'sales' => $s['sales'], 'sort_order' => $s['sort_order'], 'status' => $s['status'],
                ];
            }
            $html .= '<div class="adm-panel" style="margin-top:16px"><div class="adm-panel-head">商品规格（SKU）</div><div class="adm-panel-body">'
                . '<div class="adm-alert info">配置规格后，前台将按规格选择购买，商品价格取最低规格价、库存为各规格库存之和。已有订单记录不受影响。</div>'
                . AdminUI::table([
                    'primary' => 'id',
                    'rows' => $rows,
                    'columns' => [
                        ['key' => 'id', 'label' => 'ID', 'width' => '56px'],
                        ['key' => 'name', 'label' => '规格名称'],
                        ['key' => 'image', 'label' => '规格图', 'width' => '80px', 'render' => fn($r) => (string)$r['image'] !== ''
                            ? '<img src="' . h((string)$r['image']) . '" alt="" style="width:36px;height:36px;object-fit:cover;border-radius:4px">' : '-'],
                        ['key' => 'price', 'label' => '价格', 'width' => '100px', 'render' => fn($r) => money((float)$r['price'])],
                        ['key' => 'stock', 'label' => '库存', 'width' => '80px'],
                        ['key' => 'sales', 'label' => '销量', 'width' => '70px'],
                        ['key' => 'status', 'label' => '启用', 'width' => '70px', 'render' => fn($r) => (int)$r['status'] === 1
                            ? '<span class="adm-tag green">启用</span>' : '<span class="adm-tag gray">停用</span>'],
                    ],
                    'actions' => [
                        ['label' => '删除', 'url' => admin_url('shops/sku/delete/{id}'), 'type' => 'post', 'class' => 'danger', 'confirm' => '确定删除该规格？'],
                    ],
                ])
                . AdminUI::form([
                    'action' => admin_url('shops/sku/save'),
                    'data' => ['status' => 1],
                    'hidden' => ['item_id' => $id],
                    'submit' => '新增规格',
                    'fields' => [
                        ['name' => 'name', 'label' => '规格名称', 'placeholder' => '如：红色 / 256G'],
                        ['name' => 'price', 'label' => '价格', 'type' => 'number', 'step' => '0.01'],
                        ['name' => 'stock', 'label' => '库存', 'type' => 'number'],
                        ['name' => 'image', 'label' => '规格图片地址'],
                        ['name' => 'sort_order', 'label' => '排序（越小越靠前）', 'type' => 'number'],
                        ['name' => 'status', 'label' => '启用该规格', 'type' => 'switch'],
                    ],
                ])
                . '</div></div>';
        } else {
            $html .= '<div class="adm-alert info" style="margin-top:12px">保存商品后，可在编辑页继续添加多规格（SKU）。</div>';
        }
        return $this->pageView($item ? '编辑商品' : '新增商品', 'shops', $html);
    }

    public function save(): void
    {
        $id = Request::int('id', 0);
        $existing = $id > 0 ? ShopItem::find($id) : null;
        $title = trim((string)Request::post('title', ''));
        if ($title === '') {
            $this->back('商品名称不能为空', 'error');
        }
        $image = trim((string)Request::post('image', ''));
        $file = Request::file('image_file');
        if ($file) {
            [$ok, $res] = Upload::save($file, 'shop', (int)(Auth::id() ?? 0));
            if ($ok) {
                $image = (string)$res['url'];
            } else {
                $this->back('主图上传失败：' . $res, 'error');
            }
        }
        $images = [];
        foreach (preg_split('/[\r\n]+/', (string)Request::post('images', '')) ?: [] as $u) {
            $u = trim($u);
            if ($u !== '') {
                $images[] = $u;
            }
        }
        if ($image === '' && $images) {
            $image = $images[0];
        }
        $images = array_values(array_unique(array_filter($images, static fn($u) => $u !== $image)));
        $rawContent = (string)Request::post('content', '');
        [$contentHtml, $contentText] = Content::process($rawContent, 'rich');
        $data = [
            'title' => mb_substr($title, 0, 120),
            'category_id' => Request::int('category_id', 0),
            'shop_id' => Request::int('shop_id', 0),
            'description' => trim((string)Request::post('description', '')),
            'content' => $contentHtml,
            'content_text' => mb_substr($contentText, 0, 20000),
            'price' => max(0, round((float)Request::post('price', 0), 2)),
            'stock' => max(0, Request::int('stock', 0)),
            'image' => mb_substr($image, 0, 500),
            'images' => $images ? json_encode($images, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '',
            'shipping_template_id' => Request::int('shipping_template_id', 0),
            'shipping_fee' => max(0, round((float)Request::post('shipping_fee', 0), 2)),
            'audit_status' => in_array(Request::int('audit_status', 1), [0, 1, 2], true) ? Request::int('audit_status', 1) : 1,
            'reject_reason' => $this->pure('reject_reason', 255),
            'status' => Request::bool('status') ? 1 : 0,
        ];
        if ($existing) {
            ShopItem::update($id, $data);
            if (ShopItem::allSkus($id)) {
                ShopItem::syncSkuSummary($id);
            }
            $this->log('编辑商品', $title . ' #' . $id);
        } else {
            $op = Auth::user();
            $data['user_id'] = (int)($op['id'] ?? 0);
            $data['username'] = (string)($op['username'] ?? '');
            $data['sales'] = 0;
            $data['views'] = 0;
            $data['created_at'] = date('Y-m-d H:i:s');
            $id = ShopItem::create($data);
            $this->log('新增商品', $title . ' #' . $id);
        }
        $this->back('商品已保存');
    }

    public function delete(int $id): void
    {
        ShopItem::delete($id);
        $this->log('删除商品', 'ID:' . $id);
        $this->back('商品已删除');
    }

    public function toggle(int $id): void
    {
        $item = ShopItem::find($id);
        if ($item) {
            ShopItem::update($id, ['status' => (int)$item['status'] === 1 ? 0 : 1]);
            $this->log('切换商品上架', (string)$item['title']);
        }
        $this->back('已更新');
    }

    public function audit(int $id, int $status): void
    {
        $item = ShopItem::find($id);
        if (!$item) {
            $this->back('商品不存在', 'error');
        }
        $status = (int)$status === 1 ? 1 : 2;
        $reason = $status === 2 ? ($this->pure('reject_reason', 255) ?: '商品信息不符合发布规范') : '';
        ShopItem::update($id, ['audit_status' => $status, 'reject_reason' => $reason]);
        $this->log($status === 1 ? '审核通过商品' : '拒绝商品', (string)$item['title']);
        Notification::safe((int)$item['user_id'], 'shop_audit', $status === 1 ? '商品已通过审核' : '商品未通过审核',
            '「' . mb_substr((string)$item['title'], 0, 40) . '」' . ($status === 1 ? '已通过审核并上架' : '被拒绝：' . $reason),
            url('shop/' . $id), (int)(Auth::id() ?? 0));
        $this->back($status === 1 ? '已通过审核' : '已拒绝该商品');
    }

    public function skuSave(): void
    {
        $itemId = Request::int('item_id', 0);
        if (!ShopItem::find($itemId)) {
            $this->back('商品不存在', 'error');
        }
        $name = trim((string)Request::post('name', ''));
        if ($name === '') {
            $this->back('规格名称不能为空', 'error');
        }
        Database::insert('shop_item_skus', [
            'item_id' => $itemId,
            'name' => mb_substr($name, 0, 120),
            'price' => max(0, round((float)Request::post('price', 0), 2)),
            'stock' => max(0, Request::int('stock', 0)),
            'image' => mb_substr(trim((string)Request::post('image', '')), 0, 500),
            'sort_order' => Request::int('sort_order', 0),
            'status' => Request::bool('status') ? 1 : 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        ShopItem::syncSkuSummary($itemId);
        $this->log('新增商品规格', (string)ShopItem::find($itemId)['title'] . ' / ' . $name);
        $this->back('规格已添加');
    }

    public function skuDelete(int $id): void
    {
        $sku = ShopItem::findSku($id);
        if ($sku) {
            Database::delete('shop_item_skus', 'id = ?', ['i' => $id]);
            Database::delete('shop_carts', 'sku_id = ?', ['i' => $id]);
            ShopItem::syncSkuSummary((int)$sku['item_id']);
            $this->log('删除商品规格', 'SKU #' . $id);
        }
        $this->back('规格已删除');
    }

    /* ==================== 分类 ==================== */

    public function categories(): string
    {
        $rows = ShopCategory::all();
        $editId = Request::int('edit', 0);
        $edit = $editId > 0 ? ShopCategory::find($editId) : null;
        $counts = [];
        foreach (Database::fetchAll('SELECT category_id, COUNT(*) c FROM ' . Database::table('shop_items') . ' GROUP BY category_id') as $r) {
            $counts[(int)$r['category_id']] = (int)$r['c'];
        }
        $html = AdminUI::table([
            'primary' => 'id',
            'rows' => $rows,
            'columns' => [
                ['key' => 'id', 'label' => 'ID', 'width' => '60px'],
                ['key' => 'name', 'label' => '分类名称'],
                ['key' => 'slug', 'label' => '别名', 'width' => '140px'],
                ['key' => 'sort_order', 'label' => '排序', 'width' => '80px'],
                ['key' => 'visible', 'label' => '显示', 'width' => '80px', 'render' => fn($r) => (int)$r['visible'] === 1
                    ? '<span class="adm-tag green">显示</span>' : '<span class="adm-tag gray">隐藏</span>'],
                ['key' => 'id', 'label' => '商品数', 'width' => '80px', 'render' => fn($r) => (string)($counts[(int)$r['id']] ?? 0)],
            ],
            'actions' => [
                ['label' => '编辑', 'url' => admin_url('shop-categories?edit={id}')],
                ['label' => '删除', 'url' => admin_url('shop-categories/delete/{id}'), 'type' => 'post', 'class' => 'danger', 'confirm' => '删除分类后商品会变为未分类，确定删除？'],
            ],
        ]);
        $html .= '<div class="adm-panel" style="margin-top:16px"><div class="adm-panel-head">' . ($edit ? '编辑分类' : '新增分类') . '</div><div class="adm-panel-body">'
            . AdminUI::form([
                'action' => admin_url('shop-categories/save'),
                'data' => $edit ?? ['sort_order' => 0, 'visible' => 1],
                'hidden' => ['id' => $edit['id'] ?? 0],
                'submit' => '保存分类',
                'fields' => [
                    ['name' => 'name', 'label' => '分类名称'],
                    ['name' => 'slug', 'label' => '别名（可留空自动生成）'],
                    ['name' => 'icon', 'label' => '图标地址 / 文字'],
                    ['name' => 'sort_order', 'label' => '排序（越小越靠前）', 'type' => 'number'],
                    ['name' => 'visible', 'label' => '前台显示', 'type' => 'switch'],
                ],
            ]) . '</div></div>';
        return $this->pageView('商品分类', 'shop_categories', $html);
    }

    public function categorySave(): void
    {
        $id = Request::int('id', 0);
        $name = trim((string)Request::post('name', ''));
        if ($name === '') {
            $this->back('分类名称不能为空', 'error');
        }
        $slug = trim((string)Request::post('slug', ''));
        if ($slug === '') {
            $slug = 'cat' . substr(md5($name . microtime(true)), 0, 8);
        } else {
            $slug = preg_replace('/[^a-zA-Z0-9_\-]/', '', $slug) ?: ('cat' . substr(md5($name), 0, 8));
        }
        $data = [
            'name' => mb_substr($name, 0, 80),
            'slug' => mb_substr($slug, 0, 80),
            'icon' => mb_substr(trim((string)Request::post('icon', '')), 0, 255),
            'sort_order' => Request::int('sort_order', 0),
            'visible' => Request::bool('visible') ? 1 : 0,
        ];
        if ($id > 0) {
            ShopCategory::update($id, $data);
            $this->log('编辑商品分类', $name);
        } else {
            ShopCategory::create($data);
            $this->log('新增商品分类', $name);
        }
        $this->back('分类已保存');
    }

    public function categoryDelete(int $id): void
    {
        ShopCategory::delete($id);
        $this->log('删除商品分类', 'ID:' . $id);
        $this->back('分类已删除');
    }

    /* ==================== 优惠券 ==================== */

    public function coupons(): string
    {
        $rows = ShopCoupon::all();
        $editId = Request::int('edit', 0);
        $edit = $editId > 0 ? ShopCoupon::find($editId) : null;
        $shopOpts = [0 => '全平台通用'];
        foreach (ShopShop::all() as $s) {
            $shopOpts[(int)$s['id']] = (string)$s['name'];
        }
        $html = AdminUI::table([
            'primary' => 'id',
            'rows' => $rows,
            'columns' => [
                ['key' => 'id', 'label' => 'ID', 'width' => '56px'],
                ['key' => 'title', 'label' => '优惠券'],
                ['key' => 'shop_name', 'label' => '适用店铺', 'width' => '120px', 'render' => fn($r) => (int)$r['shop_id'] === 0 ? '全平台' : h((string)($r['shop_name'] ?? ('#' . $r['shop_id'])))],
                ['key' => 'type', 'label' => '规则', 'width' => '180px', 'render' => fn($r) => h(ShopCoupon::label($r))],
                ['key' => 'claimed', 'label' => '已领 / 总量', 'width' => '110px', 'render' => fn($r) => (int)$r['claimed'] . ' / ' . ((int)$r['total'] > 0 ? (int)$r['total'] : '不限')],
                ['key' => 'per_user', 'label' => '每人限领', 'width' => '90px'],
                ['key' => 'end_at', 'label' => '有效期至', 'width' => '150px', 'render' => fn($r) => (string)($r['end_at'] ?: '长期')],
                ['key' => 'status', 'label' => '状态', 'width' => '76px', 'render' => fn($r) => (int)$r['status'] === 1
                    ? '<span class="adm-tag green">启用</span>' : '<span class="adm-tag gray">停用</span>'],
            ],
            'actions' => [
                ['label' => '编辑', 'url' => admin_url('shop-coupons?edit={id}')],
                ['label' => '删除', 'url' => admin_url('shop-coupons/delete/{id}'), 'type' => 'post', 'class' => 'danger', 'confirm' => '确定删除该优惠券？'],
            ],
        ]);
        $html .= '<div class="adm-panel" style="margin-top:16px"><div class="adm-panel-head">' . ($edit ? '编辑优惠券' : '新增优惠券') . '</div><div class="adm-panel-body">'
            . AdminUI::form([
                'action' => admin_url('shop-coupons/save'),
                'data' => $edit ?? ['type' => 'fixed', 'status' => 1, 'per_user' => 1, 'total' => 0],
                'hidden' => ['id' => $edit['id'] ?? 0],
                'submit' => '保存优惠券',
                'fields' => [
                    ['name' => 'title', 'label' => '优惠券名称', 'placeholder' => '如：新人满减券'],
                    ['name' => 'shop_id', 'label' => '适用店铺', 'type' => 'select', 'options' => $shopOpts, 'tip' => '全平台通用券可抵任意店铺订单'],
                    ['name' => 'type', 'label' => '类型', 'type' => 'select', 'options' => ['fixed' => '满减（固定金额）', 'percent' => '百分比减免（如 10 = 减 10%）']],
                    ['name' => 'value', 'label' => '面额 / 减免百分比', 'type' => 'number', 'step' => '0.01'],
                    ['name' => 'min_amount', 'label' => '最低使用金额', 'type' => 'number', 'step' => '0.01'],
                    ['name' => 'total', 'label' => '发行总量（0 不限）', 'type' => 'number'],
                    ['name' => 'per_user', 'label' => '每人限领', 'type' => 'number'],
                    ['name' => 'start_at', 'label' => '开始时间（可留空）', 'placeholder' => '2026-01-01 00:00:00'],
                    ['name' => 'end_at', 'label' => '结束时间（可留空）', 'placeholder' => '2026-12-31 23:59:59'],
                    ['name' => 'status', 'label' => '启用', 'type' => 'switch'],
                ],
            ]) . '</div></div>';

        // 定向 / 批量发券
        $grantOpts = [];
        foreach ($rows as $c) {
            if ((int)$c['status'] === 1) {
                $grantOpts[(string)$c['id']] = '#' . (int)$c['id'] . ' ' . (string)$c['title'] . '（' . ShopCoupon::label($c) . '）';
            }
        }
        if ($grantOpts) {
            $html .= '<div class="adm-panel" style="margin-top:16px"><div class="adm-panel-head">发放优惠券（定向 / 批量 / 全员）</div><div class="adm-panel-body">'
                . AdminUI::form([
                    'action' => admin_url('shop-coupons/grant'),
                    'data' => [],
                    'submit' => '立即发放',
                    'fields' => [
                        ['name' => 'coupon_id', 'label' => '选择优惠券', 'type' => 'select', 'options' => $grantOpts],
                        ['name' => 'targets', 'label' => '发放对象', 'type' => 'textarea', 'rows' => 4,
                            'tip' => '填写用户名或用户 ID，每行一个；留空表示发放给全部正常状态的用户。每人限领数量、发行总量仍会生效。'],
                    ],
                ]) . '</div></div>';
        }
        return $this->pageView('优惠券管理', 'shop_coupons', $html, [
            ['label' => '+ 新增优惠券', 'url' => admin_url('shop-coupons'), 'class' => 'primary'],
            ['label' => '领取记录', 'url' => admin_url('shop-coupons/claims')],
        ]);
    }

    public function couponClaims(): string
    {
        $filters = [
            'coupon_id' => Request::int('coupon_id', 0),
            'status' => (string)Request::get('status', ''),
            'kw' => trim((string)Request::get('kw', '')),
        ];
        $page = max(1, Request::int('page', 1));
        $res = ShopCoupon::claims($filters, $page, 20);
        $couponOpts = ['' => '全部优惠券'];
        foreach (ShopCoupon::all() as $c) {
            $couponOpts[(string)$c['id']] = '#' . (int)$c['id'] . ' ' . (string)$c['title'];
        }
        $statusOpts = ['' => '全部状态', '0' => '未使用', '1' => '已使用', '2' => '已作废'];
        $html = AdminUI::filter([
            'action' => admin_url('shop-coupons/claims'),
            'fields' => [
                ['name' => 'coupon_id', 'label' => '优惠券', 'type' => 'select', 'options' => $couponOpts, 'value' => (string)$filters['coupon_id'] ?: ''],
                ['name' => 'status', 'label' => '状态', 'type' => 'select', 'options' => $statusOpts, 'value' => $filters['status']],
                ['name' => 'kw', 'label' => '用户名 / 券名 / 订单号', 'value' => $filters['kw']],
            ],
        ]);
        $html .= AdminUI::table([
            'primary' => 'id',
            'rows' => $res['items'],
            'columns' => [
                ['key' => 'id', 'label' => 'ID', 'width' => '56px'],
                ['key' => 'title', 'label' => '优惠券', 'width' => '220px', 'render' => fn($r) => '#' . (int)$r['coupon_id'] . ' ' . h((string)($r['title'] ?? '已删除')) . '<div class="adm-form-tip" style="margin:0">' . h((string)($r['type'] ?? '') === 'percent' ? '减' . (float)($r['value'] ?? 0) . '%' : '减 ' . money((float)($r['value'] ?? 0))) . '</div>'],
                ['key' => 'username', 'label' => '用户', 'width' => '130px', 'render' => fn($r) => h((string)($r['username'] ?? ('#' . $r['user_id'])))],
                ['key' => 'status', 'label' => '状态', 'width' => '90px', 'render' => fn($r) => match ((int)$r['status']) {
                    1 => '<span class="adm-tag green">已使用</span>',
                    2 => '<span class="adm-tag gray">已作废</span>',
                    default => '<span class="adm-tag orange">未使用</span>',
                }],
                ['key' => 'order_no', 'label' => '关联订单', 'width' => '160px', 'render' => fn($r) => (int)$r['order_id'] > 0
                    ? '<a href="' . h(admin_url('shop-orders/view/' . (int)$r['order_id'])) . '">' . h((string)($r['order_no'] ?? ('#' . $r['order_id']))) . '</a>' : '-'],
                ['key' => 'created_at', 'label' => '领取时间', 'width' => '140px', 'render' => fn($r) => format_date((string)$r['created_at'])],
                ['key' => 'used_at', 'label' => '使用时间', 'width' => '140px', 'render' => fn($r) => !empty($r['used_at']) ? format_date((string)$r['used_at']) : '-'],
            ],
            'actions' => [
                ['label' => '删除记录', 'url' => admin_url('shop-coupons/claims/delete/{id}'), 'type' => 'post', 'class' => 'danger', 'confirm' => '确定删除该领取记录？未使用的记录会释放已领数量。'],
            ],
        ]);
        $html .= '<div class="adm-pager">' . \App\Core\View::paginate($res['total'], 20, $page, $this->baseUrl('shop-coupons/claims', array_filter($filters, fn($v) => $v !== '' && $v !== 0))) . '</div>';
        return $this->pageView('优惠券领取记录（共 ' . $res['total'] . ' 条）', 'shop_coupons', $html, [
            ['label' => '返回优惠券', 'url' => admin_url('shop-coupons')],
        ]);
    }

    public function couponGrant(): void
    {
        $couponId = Request::int('coupon_id', 0);
        $title = (string)(ShopCoupon::find($couponId)['title'] ?? '');
        if ($couponId <= 0) {
            $this->back('请选择要发放的优惠券', 'error');
        }
        $targets = trim((string)Request::post('targets', ''));
        $userIds = [];
        if ($targets === '') {
            $userIds = array_map('intval', array_column(Database::fetchAll(
                'SELECT id FROM ' . Database::table('users') . ' WHERE status = 1 ORDER BY id ASC'
            ), 'id'));
        } else {
            foreach (preg_split('/[\r\n,，\s]+/', $targets) ?: [] as $t) {
                $t = trim($t);
                if ($t === '') {
                    continue;
                }
                if (ctype_digit($t)) {
                    $uid = (int)Database::value('SELECT id FROM ' . Database::table('users') . ' WHERE id = ?', [(int)$t], 0);
                } else {
                    $uid = (int)Database::value('SELECT id FROM ' . Database::table('users') . ' WHERE username = ?', [$t], 0);
                }
                if ($uid > 0) {
                    $userIds[$uid] = $uid;
                }
            }
        }
        if (!$userIds) {
            $this->back('没有找到可发放的用户', 'error');
        }
        $ok = 0;
        $fail = 0;
        $lastMsg = '';
        foreach ($userIds as $uid) {
            [$res, $msg] = ShopCoupon::grant($couponId, (int)$uid, 'admin');
            if ($res) {
                $ok++;
            } else {
                $fail++;
                $lastMsg = (string)$msg;
            }
        }
        $this->log('发放优惠券', $title . ' 成功 ' . $ok . ' 人 / 跳过 ' . $fail . ' 人');
        $msg = '已发放给 ' . $ok . ' 位用户' . ($fail > 0 ? '，' . $fail . ' 位跳过（' . $lastMsg . '）' : '');
        $this->back($msg, $ok > 0 ? 'success' : 'error');
    }

    public function couponClaimDelete(int $id): void
    {
        ShopCoupon::deleteClaim($id);
        $this->log('删除优惠券领取记录', 'ID:' . $id);
        $this->back('领取记录已删除');
    }

    public function couponSave(): void
    {
        $id = Request::int('id', 0);
        $title = trim((string)Request::post('title', ''));
        if ($title === '') {
            $this->back('优惠券名称不能为空', 'error');
        }
        $type = (string)Request::post('type', 'fixed') === 'percent' ? 'percent' : 'fixed';
        $value = max(0, round((float)Request::post('value', 0), 2));
        if ($type === 'percent' && $value > 100) {
            $value = 100;
        }
        $start = trim((string)Request::post('start_at', ''));
        $end = trim((string)Request::post('end_at', ''));
        $data = [
            'title' => mb_substr($title, 0, 100),
            'shop_id' => Request::int('shop_id', 0),
            'type' => $type,
            'value' => $value,
            'min_amount' => max(0, round((float)Request::post('min_amount', 0), 2)),
            'total' => max(0, Request::int('total', 0)),
            'per_user' => max(1, Request::int('per_user', 1)),
            'start_at' => $start !== '' && strtotime($start) ? date('Y-m-d H:i:s', (int)strtotime($start)) : null,
            'end_at' => $end !== '' && strtotime($end) ? date('Y-m-d H:i:s', (int)strtotime($end)) : null,
            'status' => Request::bool('status') ? 1 : 0,
        ];
        if ($id > 0) {
            ShopCoupon::update($id, $data);
            $this->log('编辑优惠券', $title);
        } else {
            ShopCoupon::create($data);
            $this->log('新增优惠券', $title);
        }
        $this->back('优惠券已保存');
    }

    public function couponDelete(int $id): void
    {
        ShopCoupon::delete($id);
        $this->log('删除优惠券', 'ID:' . $id);
        $this->back('优惠券已删除');
    }

    /* ==================== 评价 ==================== */

    public function reviews(): string
    {
        $page = max(1, Request::int('page', 1));
        $res = ShopReview::adminList($page, 20);
        $html = $this->buildReviewTable($res['items']);
        $html .= '<div class="adm-pager">' . \App\Core\View::paginate($res['total'], 20, $page, admin_url('shop-reviews')) . '</div>';
        return $this->pageView('商品评价（共 ' . $res['total'] . ' 条）', 'shop_reviews', $html);
    }

    private function buildReviewTable(array $rows): string
    {
        return AdminUI::table([
            'primary' => 'id',
            'rows' => $rows,
            'columns' => [
                ['key' => 'id', 'label' => 'ID', 'width' => '56px'],
                ['key' => 'item_title', 'label' => '商品', 'width' => '180px', 'render' => fn($r) => '<a href="' . h(url('shop/' . (int)$r['item_id'])) . '" target="_blank" rel="noopener">' . h((string)($r['item_title'] ?? ('#' . $r['item_id']))) . '</a>'],
                ['key' => 'username', 'label' => '用户', 'width' => '110px'],
                ['key' => 'rating', 'label' => '评分', 'width' => '80px', 'render' => fn($r) => str_repeat('★', max(1, min(5, (int)$r['rating'])))],
                ['key' => 'content', 'label' => '评价内容', 'render' => function ($r) {
                    $html = nl2br(h((string)$r['content']));
                    $imgs = ShopReview::images($r['images'] ?? '');
                    if ($imgs) {
                        $html .= '<div class="adm-form-tip" style="margin:4px 0 0">晒图 ' . count($imgs) . ' 张：';
                        foreach ($imgs as $u) {
                            $html .= '<a href="' . h($u) . '" target="_blank" rel="noopener"><img src="' . h($u) . '" alt="" style="width:30px;height:30px;object-fit:cover;border-radius:4px;margin-right:4px;vertical-align:middle"></a>';
                        }
                        $html .= '</div>';
                    }
                    if (!empty($r['append_at'])) {
                        $html .= '<div class="adm-form-tip" style="margin:4px 0 0">追评（' . h(format_date((string)$r['append_at'])) . '）：' . h(str_cut((string)$r['append_content'], 60)) . '</div>';
                    }
                    if (trim((string)($r['reply'] ?? '')) !== '') {
                        $html .= '<div class="adm-form-tip" style="margin:4px 0 0;color:#2980b9">商家回复：' . h(str_cut((string)$r['reply'], 60)) . '</div>';
                    }
                    return $html;
                }],
                ['key' => 'status', 'label' => '显示', 'width' => '76px', 'render' => fn($r) => (int)$r['status'] === 1
                    ? '<span class="adm-tag green">显示</span>' : '<span class="adm-tag gray">隐藏</span>'],
                ['key' => 'created_at', 'label' => '时间', 'width' => '130px', 'render' => fn($r) => format_date($r['created_at'])],
            ],
            'actions' => [
                ['label' => fn($r) => (int)$r['status'] === 1 ? '隐藏' : '显示',
                    'url' => fn($r) => admin_url('shop-reviews/status/' . (int)$r['id'] . '/' . ((int)$r['status'] === 1 ? 0 : 1)), 'type' => 'post'],
                ['label' => '删除', 'url' => admin_url('shop-reviews/delete/{id}'), 'type' => 'post', 'class' => 'danger', 'confirm' => '确定删除该评价？'],
            ],
        ]);
    }

    public function reviewStatus(int $id, int $status): void
    {
        Database::update('shop_reviews', ['status' => (int)$status === 1 ? 1 : 0], 'id = ?', ['i' => $id]);
        $this->back('已更新');
    }

    public function reviewDelete(int $id): void
    {
        Database::delete('shop_reviews', 'id = ?', ['i' => $id]);
        $this->back('评价已删除');
    }

    /* ==================== 商家管理 ==================== */

    public function merchants(): string
    {
        $rows = ShopShop::all();
        $editId = Request::int('edit', 0);
        $edit = $editId > 0 ? ShopShop::find($editId) : null;
        if ($edit) {
            $edit['username'] = (string)($edit['username'] ?? '');
        }
        $html = AdminUI::table([
            'primary' => 'id',
            'rows' => $rows,
            'columns' => [
                ['key' => 'id', 'label' => 'ID', 'width' => '56px'],
                ['key' => 'name', 'label' => '店铺', 'render' => fn($r) => '<b>' . h((string)$r['name']) . '</b>'
                    . ((string)($r['description'] ?? '') !== '' ? '<div class="adm-form-tip" style="margin:2px 0 0">' . h(str_cut((string)$r['description'], 50)) . '</div>' : '')],
                ['key' => 'username', 'label' => '店主', 'width' => '120px'],
                ['key' => 'contact', 'label' => '联系方式', 'width' => '140px'],
                ['key' => 'balance', 'label' => '可提现余额', 'width' => '110px', 'render' => fn($r) => money((float)$r['balance'])],
                ['key' => 'total_sales', 'label' => '累计销售', 'width' => '110px', 'render' => fn($r) => money((float)$r['total_sales'])],
                ['key' => 'commission_rate', 'label' => '抽成', 'width' => '80px', 'render' => fn($r) => (float)$r['commission_rate'] < 0 ? '默认' : rtrim(rtrim(number_format((float)$r['commission_rate'], 2, '.', ''), '0'), '.') . '%'],
                ['key' => 'status', 'label' => '状态', 'width' => '90px', 'render' => fn($r) => match ((int)$r['status']) {
                    1 => '<span class="adm-tag green">正常</span>',
                    2 => '<span class="adm-tag red">已禁用</span>',
                    default => '<span class="adm-tag orange">待审核</span>',
                }],
                ['key' => 'created_at', 'label' => '申请时间', 'width' => '130px', 'render' => fn($r) => format_date($r['created_at'])],
            ],
            'actions' => [
                ['label' => '设置', 'url' => admin_url('shop-merchants?edit={id}')],
                ['label' => '通过', 'url' => admin_url('shop-merchants/audit/{id}/1'), 'type' => 'post', 'show' => fn($r) => (int)$r['status'] !== 1],
                ['label' => '禁用', 'url' => admin_url('shop-merchants/audit/{id}/2'), 'type' => 'post', 'class' => 'danger', 'confirm' => '确定禁用该店铺？', 'show' => fn($r) => (int)$r['status'] === 1],
            ],
        ]);
        $html .= '<div class="adm-panel" style="margin-top:16px"><div class="adm-panel-head">' . ($edit ? '店铺设置：' . h((string)$edit['name']) : '店铺设置') . '</div><div class="adm-panel-body">';
        if ($edit) {
            $html .= AdminUI::form([
                'action' => admin_url('shop-merchants/save/' . (int)$edit['id']),
                'data' => $edit,
                'submit' => '保存店铺设置',
                'fields' => [
                    ['name' => 'name', 'label' => '店铺名称'],
                    ['name' => 'logo', 'label' => '店铺 Logo 地址'],
                    ['name' => 'description', 'label' => '店铺简介', 'type' => 'textarea', 'rows' => 3],
                    ['name' => 'contact', 'label' => '联系方式'],
                    ['name' => 'commission_rate', 'label' => '抽成比例（%）', 'type' => 'number', 'step' => '0.01', 'tip' => '填 -1 使用平台默认抽成'],
                    ['name' => 'status', 'label' => '状态', 'type' => 'select', 'options' => [1 => '正常营业', 0 => '待审核', 2 => '禁用']],
                    ['name' => 'reject_reason', 'label' => '审核备注 / 禁用原因'],
                ],
            ]);
        } else {
            $html .= '<div class="adm-alert info">点击上方列表中的「设置」可编辑店铺资料与抽成比例。</div>';
        }
        $html .= '</div></div>';
        return $this->pageView('商家管理', 'shop_merchants', $html);
    }

    public function merchantAudit(int $id, int $status): void
    {
        $shop = ShopShop::find($id);
        if (!$shop) {
            $this->back('店铺不存在', 'error');
        }
        $status = (int)$status === 1 ? 1 : 2;
        $reason = $status === 2 ? ($this->pure('reject_reason', 255) ?: '店铺不符合入驻要求') : '';
        ShopShop::update($id, ['status' => $status, 'reject_reason' => $reason]);
        $this->log($status === 1 ? '通过商家入驻' : '禁用商家', (string)$shop['name']);
        Notification::safe((int)$shop['user_id'], 'shop_merchant', $status === 1 ? '店铺审核通过' : '店铺未通过审核',
            '「' . $shop['name'] . '」' . ($status === 1 ? '已通过审核，可以开始发布商品了' : '：' . $reason),
            url('shop/seller'), (int)(Auth::id() ?? 0));
        $this->back($status === 1 ? '已通过审核' : '已更新店铺状态');
    }

    public function merchantSave(int $id): void
    {
        $shop = ShopShop::find($id);
        if (!$shop) {
            $this->back('店铺不存在', 'error');
        }
        $data = [
            'name' => mb_substr(trim((string)Request::post('name', $shop['name'])), 0, 100) ?: (string)$shop['name'],
            'logo' => mb_substr(trim((string)Request::post('logo', '')), 0, 500),
            'description' => mb_substr(trim((string)Request::post('description', '')), 0, 500),
            'contact' => mb_substr(trim((string)Request::post('contact', '')), 0, 120),
            'commission_rate' => min(100, max(-1, round((float)Request::post('commission_rate', -1), 2))),
            'status' => in_array(Request::int('status', 1), [0, 1, 2], true) ? Request::int('status', 1) : 1,
            'reject_reason' => $this->pure('reject_reason', 255),
        ];
        ShopShop::update($id, $data);
        $this->log('编辑店铺设置', $data['name']);
        $this->back('店铺设置已保存');
    }

    public function withdraws(): string
    {
        $status = (string)Request::get('status', '');
        $rows = ShopShop::withdrawsAll($status);
        $statusMap = [0 => ['待处理', 'orange'], 1 => ['已打款', 'green'], 2 => ['已拒绝', 'red']];
        $html = '<div class="adm-alert info">商家申请提现时金额会先从店铺余额扣除；拒绝后会退回店铺余额。请线下打款后点击「已打款」。</div>';
        $html .= '<div class="adm-toolbar"><div class="flex gap-8 items-center">'
            . '<a class="adm-btn' . ($status === '' ? ' primary' : '') . '" href="' . h(admin_url('shop-withdraws')) . '">全部</a>'
            . '<a class="adm-btn' . ($status === '0' ? ' primary' : '') . '" href="' . h(admin_url('shop-withdraws?status=0')) . '">待处理</a>'
            . '<a class="adm-btn' . ($status === '1' ? ' primary' : '') . '" href="' . h(admin_url('shop-withdraws?status=1')) . '">已打款</a>'
            . '<a class="adm-btn' . ($status === '2' ? ' primary' : '') . '" href="' . h(admin_url('shop-withdraws?status=2')) . '">已拒绝</a>'
            . '</div></div>';
        $html .= AdminUI::table([
            'primary' => 'id',
            'rows' => $rows,
            'columns' => [
                ['key' => 'id', 'label' => 'ID', 'width' => '56px'],
                ['key' => 'shop_name', 'label' => '店铺', 'width' => '140px', 'render' => fn($r) => h((string)($r['shop_name'] ?? ('#' . $r['shop_id'])))],
                ['key' => 'username', 'label' => '店主', 'width' => '110px'],
                ['key' => 'amount', 'label' => '申请金额', 'width' => '100px', 'render' => fn($r) => money((float)$r['amount'])],
                ['key' => 'account_type', 'label' => '收款方式 / 账号', 'render' => function ($r) {
                    $t = ['alipay' => '支付宝', 'wechat' => '微信', 'bank' => '银行卡'][$r['account_type']] ?? (string)$r['account_type'];
                    return h($t . ' · ' . (string)$r['account'] . ' · ' . (string)$r['account_name']);
                }],
                ['key' => 'status', 'label' => '状态', 'width' => '90px', 'render' => function ($r) use ($statusMap) {
                    [$t, $c] = $statusMap[(int)$r['status']] ?? ['未知', 'gray'];
                    return '<span class="adm-tag ' . $c . '">' . $t . '</span>';
                }],
                ['key' => 'note', 'label' => '备注'],
                ['key' => 'created_at', 'label' => '申请时间', 'width' => '130px', 'render' => fn($r) => format_date($r['created_at'])],
            ],
            'actions' => [
                ['label' => '已打款', 'url' => admin_url('shop-withdraws/handle/{id}/approve'), 'type' => 'post', 'confirm' => fn($r) => '确认已向 ' . $r['account'] . ' 打款 ' . money((float)$r['amount']) . '？', 'show' => fn($r) => (int)$r['status'] === 0],
                ['label' => '拒绝', 'url' => admin_url('shop-withdraws/handle/{id}/reject'), 'type' => 'post', 'class' => 'danger', 'confirm' => '拒绝后金额将退回店铺余额，确定拒绝？', 'show' => fn($r) => (int)$r['status'] === 0],
            ],
        ]);
        return $this->pageView('商家提现', 'shop_withdraws', $html);
    }

    public function withdrawHandle(int $id, string $act): void
    {
        $note = $this->pure('note', 255);
        [$ok, $msg] = \App\Services\ShopService::handleWithdraw($id, $act, $note, (int)(Auth::id() ?? 0));
        if ($ok) {
            $this->log($act === 'approve' ? '确认商家提现打款' : '拒绝商家提现', 'ID:' . $id);
        }
        $this->back($msg, $ok ? 'success' : 'error');
    }

    /* ==================== 运费模板 ==================== */

    public function templates(): string
    {
        $rows = Database::fetchAll(
            'SELECT t.*, s.name AS shop_name FROM ' . Database::table('shop_shipping_templates') . ' t
             LEFT JOIN ' . Database::table('shop_shops') . ' s ON s.id = t.shop_id ORDER BY t.id ASC'
        );
        $editId = Request::int('edit', 0);
        $edit = $editId > 0 ? Database::fetch(
            'SELECT * FROM ' . Database::table('shop_shipping_templates') . ' WHERE id = ?', [$editId]
        ) : null;
        $regionText = '';
        if ($edit) {
            $regions = json_decode((string)($edit['regions'] ?? ''), true);
            if (is_array($regions)) {
                $lines = [];
                foreach ($regions as $r) {
                    $lines[] = (string)($r['areas'] ?? '') . '|' . (string)($r['fee'] ?? '');
                }
                $regionText = implode("\n", $lines);
            }
        }
        $editData = $edit ?? ['base_fee' => 0, 'free_threshold' => 0];
        $editData['regions_text'] = $regionText;
        $shopOpts = [0 => '全平台通用'];
        foreach (ShopShop::all() as $s) {
            $shopOpts[(int)$s['id']] = (string)$s['name'];
        }
        $html = AdminUI::table([
            'primary' => 'id',
            'rows' => $rows,
            'columns' => [
                ['key' => 'id', 'label' => 'ID', 'width' => '56px'],
                ['key' => 'name', 'label' => '模板名称'],
                ['key' => 'shop_name', 'label' => '适用店铺', 'width' => '120px', 'render' => fn($r) => (int)$r['shop_id'] === 0 ? '全平台' : h((string)($r['shop_name'] ?? ('#' . $r['shop_id'])))],
                ['key' => 'base_fee', 'label' => '基础运费', 'width' => '100px', 'render' => fn($r) => money((float)$r['base_fee'])],
                ['key' => 'free_threshold', 'label' => '满额包邮', 'width' => '110px', 'render' => fn($r) => (float)$r['free_threshold'] > 0 ? '满 ' . money((float)$r['free_threshold']) : '不包邮'],
                ['key' => 'regions', 'label' => '地区加价规则'],
            ],
            'actions' => [
                ['label' => '编辑', 'url' => admin_url('shop-templates?edit={id}')],
                ['label' => '删除', 'url' => admin_url('shop-templates/delete/{id}'), 'type' => 'post', 'class' => 'danger', 'confirm' => '确定删除该运费模板？'],
            ],
        ]);
        $html .= '<div class="adm-panel" style="margin-top:16px"><div class="adm-panel-head">' . ($edit ? '编辑运费模板' : '新增运费模板') . '</div><div class="adm-panel-body">'
            . AdminUI::form([
                'action' => admin_url('shop-templates/save'),
                'data' => $editData,
                'hidden' => ['id' => $edit['id'] ?? 0],
                'submit' => '保存模板',
                'fields' => [
                    ['name' => 'name', 'label' => '模板名称'],
                    ['name' => 'shop_id', 'label' => '适用店铺', 'type' => 'select', 'options' => $shopOpts],
                    ['name' => 'base_fee', 'label' => '基础运费', 'type' => 'number', 'step' => '0.01'],
                    ['name' => 'free_threshold', 'label' => '满额包邮金额（0 不包邮）', 'type' => 'number', 'step' => '0.01'],
                    ['name' => 'regions_text', 'label' => '地区加价', 'type' => 'textarea', 'rows' => 4,
                        'tip' => '每行一条：省份关键词1,省份关键词2|加价运费，例如「广东,广西,福建|6」。匹配收货省份时使用该费用替代基础运费。'],
                ],
            ]) . '</div></div>';
        return $this->pageView('运费模板', 'shop_templates', $html);
    }

    public function templateSave(): void
    {
        $id = Request::int('id', 0);
        $name = trim((string)Request::post('name', ''));
        if ($name === '') {
            $this->back('模板名称不能为空', 'error');
        }
        $regions = [];
        foreach (preg_split('/[\r\n]+/', (string)Request::post('regions_text', '')) ?: [] as $ln) {
            $ln = trim($ln);
            if ($ln === '' || !str_contains($ln, '|')) {
                continue;
            }
            [$areas, $fee] = array_map('trim', explode('|', $ln, 2));
            if ($areas !== '') {
                $regions[] = ['areas' => $areas, 'fee' => max(0, round((float)$fee, 2))];
            }
        }
        $data = [
            'shop_id' => Request::int('shop_id', 0),
            'name' => mb_substr($name, 0, 60),
            'base_fee' => max(0, round((float)Request::post('base_fee', 0), 2)),
            'free_threshold' => max(0, round((float)Request::post('free_threshold', 0), 2)),
            'regions' => $regions ? json_encode($regions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '',
        ];
        if ($id > 0) {
            Database::update('shop_shipping_templates', $data, 'id = ?', ['i' => $id]);
        } else {
            $data['created_at'] = date('Y-m-d H:i:s');
            Database::insert('shop_shipping_templates', $data);
        }
        $this->log('保存运费模板', $name);
        $this->back('运费模板已保存');
    }

    public function templateDelete(int $id): void
    {
        Database::delete('shop_shipping_templates', 'id = ?', ['i' => $id]);
        Database::update('shop_items', ['shipping_template_id' => 0], 'shipping_template_id = ?', ['i' => $id]);
        $this->back('模板已删除');
    }

    /* ==================== 商城概览 ==================== */

    public function dashboard(): string
    {
        try {
            \App\Services\ShopService::expireOrders();
        } catch (\Throwable $e) {
        }
        $T = static fn(string $name): string => Database::table($name);
        $todayStart = date('Y-m-d 00:00:00');
        $monthStart = date('Y-m-01 00:00:00');
        $valid = "('paid','shipped','completed')";
        $ordersT = $T('shop_orders');

        // 待办
        $pendingAudit = (int)Database::value('SELECT COUNT(*) FROM ' . $T('shop_items') . ' WHERE audit_status = 0', [], 0);
        $pendingOrders = (int)Database::value('SELECT COUNT(*) FROM ' . $ordersT . " WHERE status = 'paid'", [], 0);
        $pendingRefunds = (int)Database::value('SELECT COUNT(*) FROM ' . $T('shop_refunds') . ' WHERE status = 0', [], 0);
        $pendingShops = (int)Database::value('SELECT COUNT(*) FROM ' . $T('shop_shops') . ' WHERE status = 0', [], 0);
        $pendingWithdraws = (int)Database::value('SELECT COUNT(*) FROM ' . $T('shop_withdraws') . ' WHERE status = 0', [], 0);
        $pendingComplaints = (int)Database::value('SELECT COUNT(*) FROM ' . $T('shop_complaints') . ' WHERE status IN (0,1)', [], 0);

        // 核心指标
        $gmvTotal = (float)Database::value("SELECT COALESCE(SUM(pay_amount),0) FROM {$ordersT} WHERE status IN {$valid}", [], 0);
        $gmvToday = (float)Database::value("SELECT COALESCE(SUM(pay_amount),0) FROM {$ordersT} WHERE status IN {$valid} AND paid_at >= ?", [$todayStart], 0);
        $gmvMonth = (float)Database::value("SELECT COALESCE(SUM(pay_amount),0) FROM {$ordersT} WHERE status IN {$valid} AND paid_at >= ?", [$monthStart], 0);
        $ordersTotal = (int)Database::value('SELECT COUNT(*) FROM ' . $ordersT, [], 0);
        $ordersToday = (int)Database::value('SELECT COUNT(*) FROM ' . $ordersT . ' WHERE created_at >= ?', [$todayStart], 0);
        $refundTotal = (float)Database::value('SELECT COALESCE(SUM(amount),0) FROM ' . $T('shop_refunds') . ' WHERE status = 1', [], 0);
        $itemsTotal = (int)Database::value('SELECT COUNT(*) FROM ' . $T('shop_items'), [], 0);
        $shopsTotal = (int)Database::value('SELECT COUNT(*) FROM ' . $T('shop_shops') . ' WHERE status = 1', [], 0);

        $html = '<div class="adm-panel"><div class="adm-panel-head">待办事项</div><div class="adm-panel-body">'
            . AdminUI::statCards([
                ['label' => '待审核商品', 'value' => (string)$pendingAudit, 'color' => $pendingAudit ? '#e67e22' : '', 'sub' => '点击左侧「商品管理」处理'],
                ['label' => '待发货订单', 'value' => (string)$pendingOrders, 'color' => $pendingOrders ? '#2980b9' : ''],
                ['label' => '待处理退款', 'value' => (string)$pendingRefunds, 'color' => $pendingRefunds ? '#c0392b' : ''],
                ['label' => '待审核商家', 'value' => (string)$pendingShops, 'color' => $pendingShops ? '#8e44ad' : ''],
                ['label' => '待处理提现', 'value' => (string)$pendingWithdraws, 'color' => $pendingWithdraws ? '#16a085' : ''],
                ['label' => '待处理投诉', 'value' => (string)$pendingComplaints, 'color' => $pendingComplaints ? '#c0392b' : '', 'sub' => '商家欺诈 / 退款纠纷 / 平台介入'],
            ])
            . '<div style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap">'
            . ($pendingOrders > 0 ? '<a class="adm-btn primary" href="' . h(admin_url('shop-orders?status=paid')) . '">处理待发货 ' . $pendingOrders . '</a>' : '')
            . ($pendingAudit > 0 ? '<a class="adm-btn" href="' . h(admin_url('shops?audit=0')) . '">审核商品 ' . $pendingAudit . '</a>' : '')
            . ($pendingRefunds > 0 ? '<a class="adm-btn" href="' . h(admin_url('shop-refunds?status=0')) . '">处理退款 ' . $pendingRefunds . '</a>' : '')
            . ($pendingComplaints > 0 ? '<a class="adm-btn danger" href="' . h(admin_url('shop-complaints?status=0')) . '">处理投诉 ' . $pendingComplaints . '</a>' : '')
            . ($pendingShops > 0 ? '<a class="adm-btn" href="' . h(admin_url('shop-merchants')) . '">审核商家 ' . $pendingShops . '</a>' : '')
            . ($pendingWithdraws > 0 ? '<a class="adm-btn" href="' . h(admin_url('shop-withdraws?status=0')) . '">处理提现 ' . $pendingWithdraws . '</a>' : '')
            . '</div>'
            . '</div></div>';

        $html .= '<div class="adm-panel" style="margin-top:16px"><div class="adm-panel-head">经营数据</div><div class="adm-panel-body">'
            . AdminUI::statCards([
                ['label' => '累计成交额', 'value' => money($gmvTotal), 'sub' => '已支付且未退款订单（' . $ordersTotal . ' 单）'],
                ['label' => '今日成交额', 'value' => money($gmvToday), 'color' => '#c0392b'],
                ['label' => '本月成交额', 'value' => money($gmvMonth)],
                ['label' => '今日订单', 'value' => (string)$ordersToday],
                ['label' => '累计退款', 'value' => money($refundTotal)],
                ['label' => '在售商品 / 正常店铺', 'value' => $itemsTotal . ' / ' . $shopsTotal],
            ])
            . '</div></div>';

        // 近 14 天趋势
        $days = [];
        for ($i = 13; $i >= 0; $i--) {
            $ts = strtotime("-{$i} day");
            $days[date('Y-m-d', $ts)] = ['label' => date('m-d', $ts), 'orders' => 0, 'gmv' => 0.0];
        }
        $startDay = date('Y-m-d 00:00:00', strtotime('-13 day'));
        $trendRows = Database::fetchAll(
            "SELECT DATE(created_at) AS d, COUNT(*) AS c, COALESCE(SUM(pay_amount),0) AS s
             FROM {$ordersT} WHERE status IN {$valid} AND created_at >= ? GROUP BY DATE(created_at)",
            [$startDay]
        );
        foreach ($trendRows as $tr) {
            $d = (string)$tr['d'];
            if (isset($days[$d])) {
                $days[$d]['orders'] = (int)$tr['c'];
                $days[$d]['gmv'] = (float)$tr['s'];
            }
        }
        $maxGmv = 0.0;
        foreach ($days as $d) {
            $maxGmv = max($maxGmv, $d['gmv']);
        }
        $bars = '';
        foreach ($days as $d) {
            $hpx = $maxGmv > 0 ? (int)round($d['gmv'] / $maxGmv * 96) : 0;
            if ($hpx < ($d['gmv'] > 0 ? 3 : 0)) {
                $hpx = 3;
            }
            $title = $d['label'] . '：' . money($d['gmv']) . ' / ' . $d['orders'] . ' 单';
            $bars .= '<div style="flex:1;min-width:0;display:flex;flex-direction:column;align-items:center;gap:4px" title="' . h($title) . '">'
                . '<div style="height:100px;width:100%;display:flex;align-items:flex-end;justify-content:center">'
                . '<div style="width:60%;max-width:26px;border-radius:4px 4px 0 0;background:#3b82f6;height:' . $hpx . 'px"></div></div>'
                . '<div style="font-size:11px;color:#8492a6;white-space:nowrap">' . h($d['label']) . '</div>'
                . '<div style="font-size:11px;color:#606266">' . $d['orders'] . '</div>'
                . '</div>';
        }
        $html .= '<div class="adm-panel" style="margin-top:16px"><div class="adm-panel-head">近 14 天成交趋势（柱高 = 成交额，下方数字 = 订单数）</div><div class="adm-panel-body">'
            . '<div style="display:flex;align-items:flex-end;gap:4px;overflow-x:auto">' . $bars . '</div>'
            . '</div></div>';

        // 订单状态分布 + 热销商品 + 最近订单
        $stCounts = [];
        foreach (Database::fetchAll("SELECT status, COUNT(*) AS c FROM {$ordersT} GROUP BY status") as $r) {
            $stCounts[(string)$r['status']] = (int)$r['c'];
        }
        $dist = '';
        foreach (\App\Models\ShopOrder::STATUS as $k => $label) {
            $dist .= '<span class="adm-tag ' . ($k === 'completed' ? 'green' : ($k === 'cancelled' || $k === 'refunded' ? 'gray' : ($k === 'refunding' ? 'red' : 'blue'))) . '" style="margin:0 6px 6px 0;display:inline-block">'
                . h($label) . ' ' . (int)($stCounts[$k] ?? 0) . '</span>';
        }

        $topItems = Database::fetchAll(
            'SELECT oi.item_id, MAX(oi.title) AS title, SUM(oi.quantity) AS qty, COALESCE(SUM(oi.subtotal),0) AS amount
             FROM ' . $T('shop_order_items') . ' oi
             INNER JOIN ' . $ordersT . " o ON o.id = oi.order_id
             WHERE o.status IN {$valid}
             GROUP BY oi.item_id ORDER BY qty DESC, amount DESC LIMIT 8"
        );
        $topHtml = '';
        if ($topItems) {
            $topHtml = AdminUI::table([
                'primary' => 'item_id',
                'rows' => $topItems,
                'columns' => [
                    ['key' => 'title', 'label' => '商品', 'render' => fn($r) => '<a href="' . h(admin_url('shops/edit/' . (int)$r['item_id'])) . '">' . h((string)$r['title']) . '</a>'],
                    ['key' => 'qty', 'label' => '销量', 'width' => '80px'],
                    ['key' => 'amount', 'label' => '成交额', 'width' => '120px', 'render' => fn($r) => money((float)$r['amount'])],
                ],
            ]);
        } else {
            $topHtml = '<div class="adm-alert info">暂无成交数据</div>';
        }

        $recent = Database::fetchAll(
            'SELECT o.*, u.username AS buyer_name FROM ' . $ordersT . ' o
             LEFT JOIN ' . $T('users') . ' u ON u.id = o.user_id
             ORDER BY o.id DESC LIMIT 8'
        );
        $recentRows = [];
        foreach ($recent as $r) {
            $recentRows[] = [
                'id' => $r['id'],
                'order_no' => $r['order_no'],
                'buyer_name' => (string)($r['buyer_name'] ?? ('#' . $r['user_id'])),
                'pay_amount' => $r['pay_amount'],
                'status' => \App\Models\ShopOrder::statusName((string)$r['status']),
                'created_at' => $r['created_at'],
            ];
        }
        $recentHtml = $recentRows ? AdminUI::table([
            'primary' => 'id',
            'rows' => $recentRows,
            'columns' => [
                ['key' => 'order_no', 'label' => '订单号', 'render' => fn($r) => '<a href="' . h(admin_url('shop-orders/view/' . (int)$r['id'])) . '">' . h((string)$r['order_no']) . '</a>'],
                ['key' => 'buyer_name', 'label' => '买家', 'width' => '120px'],
                ['key' => 'pay_amount', 'label' => '实付', 'width' => '110px', 'render' => fn($r) => money((float)$r['pay_amount'])],
                ['key' => 'status', 'label' => '状态', 'width' => '90px'],
                ['key' => 'created_at', 'label' => '下单时间', 'width' => '150px', 'render' => fn($r) => format_date((string)$r['created_at'])],
            ],
        ]) : '<div class="adm-alert info">暂无订单</div>';

        $html .= '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;margin-top:16px">'
            . '<div class="adm-panel"><div class="adm-panel-head">订单状态分布</div><div class="adm-panel-body">' . $dist . '</div></div>'
            . '<div class="adm-panel"><div class="adm-panel-head">热销商品 Top 8</div><div class="adm-panel-body tight">' . $topHtml . '</div></div>'
            . '</div>'
            . '<div class="adm-panel" style="margin-top:16px"><div class="adm-panel-head">最近订单</div><div class="adm-panel-body tight">' . $recentHtml . '</div></div>';

        return $this->pageView('商城概览', 'shop_dashboard', $html);
    }

    /* ==================== 投诉与平台介入 ==================== */

    public function complaints(): string
    {
        $filters = [
            'status' => (string)Request::get('status', ''),
            'type' => (string)Request::get('type', ''),
            'kw' => (string)Request::get('kw', ''),
        ];
        $page = max(1, Request::int('page', 1));
        $p = ShopComplaint::adminList([
            'status' => $filters['status'],
            'type' => $filters['type'],
            'kw' => $filters['kw'],
            'page' => $page,
            'per_page' => 20,
        ]);
        $statusOpts = ['' => '全部状态'];
        foreach (ShopComplaint::STATUS as $k => $v) {
            $statusOpts[(string)$k] = $v;
        }
        $typeOpts = ['' => '全部类型'];
        foreach (ShopComplaint::TYPES as $k => $v) {
            $typeOpts[$k] = $v;
        }
        $html = AdminUI::filter([
            'action' => admin_url('shop-complaints'),
            'fields' => [
                ['name' => 'status', 'label' => '全部状态', 'type' => 'select', 'options' => $statusOpts, 'value' => $filters['status']],
                ['name' => 'type', 'label' => '全部类型', 'type' => 'select', 'options' => $typeOpts, 'value' => $filters['type']],
                ['name' => 'kw', 'label' => '投诉内容 / 订单号 / 店铺 / 用户', 'value' => $filters['kw']],
            ],
        ]);
        $colorMap = [0 => 'orange', 1 => 'blue', 2 => 'green', 3 => 'gray'];
        $html .= AdminUI::table([
            'primary' => 'id',
            'rows' => $p['items'],
            'columns' => [
                ['key' => 'id', 'label' => 'ID', 'width' => '56px'],
                ['key' => 'title', 'label' => '投诉', 'render' => function ($r) {
                    return '<a href="' . h(admin_url('shop-complaints/view/' . (int)$r['id'])) . '"><b>' . h((string)$r['title']) . '</b></a>'
                        . '<div class="adm-form-tip" style="margin:2px 0 0">' . h(mb_substr(str_replace(["\r", "\n"], ' ', (string)$r['content']), 0, 60)) . '</div>';
                }],
                ['key' => 'username', 'label' => '投诉人', 'width' => '110px', 'render' => fn($r) => h((string)($r['username'] ?? ('#' . $r['user_id'])))],
                ['key' => 'shop_name', 'label' => '店铺', 'width' => '120px', 'render' => fn($r) => (int)$r['shop_id'] > 0 ? h((string)($r['shop_name'] ?? ('#' . $r['shop_id']))) : '非店铺投诉'],
                ['key' => 'order_no', 'label' => '关联订单', 'width' => '160px', 'render' => fn($r) => (int)$r['order_id'] > 0
                    ? '<a href="' . h(admin_url('shop-orders/view/' . (int)$r['order_id'])) . '">' . h((string)($r['order_no'] ?? ('#' . $r['order_id']))) . '</a>' : '-'],
                ['key' => 'status', 'label' => '状态', 'width' => '80px', 'render' => fn($r) => '<span class="adm-tag ' . ($colorMap[(int)$r['status']] ?? 'gray') . '">' . h(ShopComplaint::statusName((int)$r['status'])) . '</span>'],
                ['key' => 'created_at', 'label' => '提交时间', 'width' => '140px', 'render' => fn($r) => format_date((string)$r['created_at'])],
            ],
            'actions' => [
                ['label' => '查看 / 处理', 'url' => admin_url('shop-complaints/view/{id}')],
            ],
        ]);
        $html .= '<div class="adm-pager">' . \App\Core\View::paginate($p['total'], $p['per_page'], $p['page'], $this->baseUrl('shop-complaints', array_filter($filters, static fn($v) => $v !== ''))) . '</div>';
        return $this->pageView('投诉与平台介入（共 ' . $p['total'] . ' 条）', 'shop_complaints', $html);
    }

    public function complaintView(int $id): string
    {
        $c = ShopComplaint::find($id);
        if (!$c) {
            return $this->pageView('投诉不存在', 'shop_complaints', '<div class="adm-alert error">投诉不存在</div>');
        }
        $user = Database::fetch('SELECT id,username,nickname FROM ' . Database::table('users') . ' WHERE id = ?', [(int)$c['user_id']]);
        $shop = (int)$c['shop_id'] > 0 ? ShopShop::find((int)$c['shop_id']) : null;
        $order = (int)$c['order_id'] > 0 ? ShopOrder::find((int)$c['order_id']) : null;
        $item = (int)$c['item_id'] > 0 ? ShopItem::find((int)$c['item_id']) : null;
        $refunds = (int)$c['order_id'] > 0
            ? Database::fetchAll('SELECT * FROM ' . Database::table('shop_refunds') . ' WHERE order_id = ? ORDER BY id DESC', [(int)$c['order_id']])
            : [];
        $evid = ShopComplaint::images($c['evidence'] ?? '');
        $status = (int)$c['status'];
        $latestRefund = $refunds[0] ?? null;

        $html = '<div class="adm-panel"><div class="adm-panel-head">投诉信息</div><div class="adm-panel-body">';
        $html .= '<table class="adm-table"><tbody>'
            . '<tr><th style="width:140px">投诉编号</th><td>#' . (int)$c['id'] . '</td><th style="width:140px">状态</th><td>' . h(ShopComplaint::statusName($status)) . '</td></tr>'
            . '<tr><th>投诉人</th><td>' . h((string)($user['username'] ?? ('#' . $c['user_id']))) . (($user['nickname'] ?? '') !== '' ? '（' . h((string)$user['nickname']) . '）' : '') . '</td><th>联系方式</th><td>' . h((string)($c['contact'] ?: '-')) . '</td></tr>'
            . '<tr><th>问题类型</th><td>' . h(ShopComplaint::typeLabel((string)$c['type'])) . '</td><th>提交时间</th><td>' . format_date((string)$c['created_at']) . '</td></tr>'
            . '<tr><th>被投诉店铺</th><td>' . ($shop ? h((string)$shop['name']) . '（' . ((int)$shop['status'] === 1 ? '正常营业' : ((int)$shop['status'] === 2 ? '<b style="color:#c0392b">已禁用</b>' : '待审核')) . '）' : '无 / 平台自营') . '</td><th>关联订单</th><td>'
            . ($order ? '<a href="' . h(admin_url('shop-orders/view/' . (int)$order['id'])) . '">' . h((string)$order['order_no']) . '</a>（' . h(ShopOrder::statusName((string)$order['status'])) . '，实付 ' . money((float)$order['pay_amount']) . '）' : '-') . '</td></tr>'
            . ($item ? '<tr><th>关联商品</th><td colspan="3"><a href="' . h(admin_url('shops/edit/' . (int)$item['id'])) . '">' . h((string)$item['title']) . '</a></td></tr>' : '')
            . '<tr><th>投诉标题</th><td colspan="3">' . h((string)$c['title']) . '</td></tr>'
            . '<tr><th>问题描述</th><td colspan="3">' . nl2br(h((string)$c['content'])) . '</td></tr>'
            . '</tbody></table>';
        if ($evid) {
            $html .= '<div style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap">';
            foreach ($evid as $u) {
                $html .= '<a href="' . h($u) . '" target="_blank" rel="noopener"><img src="' . h($u) . '" alt="" style="width:96px;height:96px;object-fit:cover;border-radius:4px;border:1px solid #eee"></a>';
            }
            $html .= '</div>';
        }
        $html .= '</div></div>';

        if ($latestRefund) {
            $rStatus = [0 => '待处理', 1 => '已同意退款', 2 => '已拒绝', 3 => '已撤销'];
            $html .= '<div class="adm-panel" style="margin-top:16px"><div class="adm-panel-head">关联售后记录（最近一条）</div><div class="adm-panel-body">'
                . '<table class="adm-table"><tbody>'
                . '<tr><th style="width:140px">类型</th><td>' . ((string)$latestRefund['type'] === 'return' ? '退货退款' : '仅退款') . '</td><th style="width:140px">状态</th><td>' . h($rStatus[(int)$latestRefund['status']] ?? '') . '</td></tr>'
                . '<tr><th>退款金额</th><td>' . money((float)$latestRefund['amount']) . '</td><th>申请原因</th><td>' . h((string)$latestRefund['reason']) . '</td></tr>'
                . ($latestRefund['seller_note'] !== '' ? '<tr><th>处理说明</th><td colspan="3">' . h((string)$latestRefund['seller_note']) . '</td></tr>' : '')
                . '</tbody></table>'
                . '<div class="adm-form-tip" style="margin-top:8px">如需同意退款，请前往「退款售后」处理；处理后会同步回滚库存与商家结算款。</div>'
                . '</div></div>';
        }

        if ($shop) {
            $disabling = (int)$shop['status'] !== 2;
            $act = $disabling ? 'disable_shop' : 'enable_shop';
            $label = $disabling ? '禁用该店铺（暂停营业）' : '恢复该店铺营业';
            $html .= '<div class="adm-panel" style="margin-top:16px"><div class="adm-panel-head">商家处置</div><div class="adm-panel-body">'
                . '<form method="post" action="' . h(admin_url('shop-complaints/punish/' . $id . '/' . $act)) . '" style="display:inline" data-confirm="' . h($label . '，确定继续？') . '">' . csrf_field()
                . '<button class="adm-btn ' . ($disabling ? 'danger' : '') . '" type="submit">' . h($label) . '</button></form>'
                . '<div class="adm-form-tip" style="margin-top:6px">禁用后该店铺商品将无法下单，商家会收到通知；查清无问题可随时恢复。</div>'
                . '</div></div>';
        }

        $defaultAct = $status === 0 ? 'process' : ($status === 1 ? 'resolve' : ($status === 2 ? 'resolve' : 'reject'));
        $html .= '<div class="adm-panel" style="margin-top:16px"><div class="adm-panel-head">处理投诉</div><div class="adm-panel-body">'
            . AdminUI::form([
                'action' => admin_url('shop-complaints/handle/' . $id),
                'data' => $c,
                'submit' => '保存处理结果',
                'fields' => [
                    ['name' => 'act', 'label' => '处理动作', 'type' => 'select', 'value' => $defaultAct, 'options' => [
                        'process' => '标记处理中',
                        'resolve' => '已处理（结案）',
                        'reject' => '驳回投诉',
                    ]],
                    ['name' => 'reply', 'label' => '回复用户', 'type' => 'textarea', 'rows' => 4,
                        'tip' => '结案或驳回时必须填写，会通过站内通知发送给投诉人，并展示在投诉记录和订单详情中'],
                ],
            ])
            . '</div></div>';

        $actions = [['label' => '返回投诉列表', 'url' => admin_url('shop-complaints')]];
        if ($order) {
            $actions[] = ['label' => '查看订单', 'url' => admin_url('shop-orders/view/' . (int)$order['id'])];
        }
        return $this->pageView('投诉详情 #' . $id, 'shop_complaints', $html, $actions);
    }

    public function complaintHandle(int $id): void
    {
        $act = (string)Request::post('act', 'process');
        $reply = trim((string)Request::post('reply', ''));
        [$ok, $msg] = ShopService::handleComplaint($id, $act, $reply, (int)(Auth::id() ?? 0));
        if ($ok) {
            $this->log('处理商城投诉', '投诉#' . $id . ' → ' . $act);
        }
        $this->back($msg, $ok ? 'success' : 'error');
    }

    public function complaintPunish(int $id, string $act): void
    {
        $c = ShopComplaint::find($id);
        if (!$c || (int)$c['shop_id'] <= 0) {
            $this->back('投诉或关联店铺不存在', 'error');
        }
        $shop = ShopShop::find((int)$c['shop_id']);
        if (!$shop) {
            $this->back('店铺不存在', 'error');
        }
        if (!in_array($act, ['disable_shop', 'enable_shop'], true)) {
            $this->back('无效操作', 'error');
        }
        $status = $act === 'disable_shop' ? 2 : 1;
        ShopShop::update((int)$shop['id'], ['status' => $status]);
        $adminId = (int)(Auth::id() ?? 0);
        Notification::safe(
            (int)$shop['user_id'],
            'shop_shop',
            $status === 2 ? '店铺已被平台暂停营业' : '店铺已恢复正常营业',
            '投诉 #' . $id . ' 处理结果：' . ($status === 2 ? '你的店铺已被暂停营业，请等待平台进一步通知或联系平台客服说明情况。' : '你的店铺已恢复营业。'),
            url('shop/seller'),
            $adminId
        );
        $this->log('商城投诉处置店铺', '投诉#' . $id . ' 店铺#' . $shop['id'] . ' → ' . ($status === 2 ? '禁用' : '恢复'));
        $this->back($status === 2 ? '已禁用该店铺' : '已恢复该店铺营业');
    }

    /* ==================== 商城设置 ==================== */

    public function settingsPage(): string
    {
        $couponOpts = [0 => '不发放'];
        foreach (ShopCoupon::all() as $c) {
            $couponOpts[(string)$c['id']] = '#' . (int)$c['id'] . ' ' . (string)$c['title'];
        }
        $html = '<div class="adm-alert info">这里集中管理商城开关、审核、抽成、订单超时、新人券、物流查询、评价、在线客服 / 聊天、平台客服联系方式与第三方支付。站内货币名称请到「货币规则」修改（当前：' . h(currency_name()) . '）。商品 / 订单 / 退款 / 投诉 / 客服会话在左侧「商城」分组。</div>';
        $html .= AdminUI::form([
            'action' => admin_url('shops/settings'),
            'data' => Settings::all(),
            'submit' => '保存商城设置',
            'fields' => [
                ['name' => 'shop_enable', 'label' => '启用商城', 'type' => 'switch'],
                ['name' => 'shop_user_post', 'label' => '允许普通用户发布商品', 'type' => 'switch', 'tip' => '关闭后只有管理员和已通过审核的商家可发布'],
                ['name' => 'shop_item_audit', 'label' => '普通用户发布商品需要审核', 'type' => 'switch'],
                ['name' => 'shop_merchant_enable', 'label' => '启用多商户（申请开店）', 'type' => 'switch'],
                ['name' => 'shop_commission_rate', 'label' => '平台抽成比例（%）', 'type' => 'number', 'step' => '0.01', 'tip' => '订单完成后按商品金额抽成，商家获得订单实付减去抽成（含运费）'],
                ['name' => 'shop_order_timeout', 'label' => '未支付订单超时自动取消（分钟）', 'type' => 'number', 'tip' => '下单后超过该时间未支付将自动取消并释放库存和优惠券；填 0 表示不自动取消'],
                ['name' => 'shop_newcomer_coupon', 'label' => '新用户注册自动发放优惠券', 'type' => 'select', 'options' => $couponOpts, 'tip' => '用户注册成功后自动领取所选优惠券（需开启优惠券并处于可领取状态）'],
                ['name' => 'shop_logistics_query', 'label' => '启用物流轨迹查询', 'type' => 'switch', 'tip' => '查看订单物流时调用快递100公开查询接口，查询不到时仍显示物流公司与单号'],
                ['name' => 'shop_review_enable', 'label' => '启用商品评价', 'type' => 'switch'],
                ['name' => 'shop_withdraw_min', 'label' => '最低提现金额', 'type' => 'number', 'step' => '0.01'],
                ['name' => 'shop_withdraw_fee', 'label' => '提现手续费（%）', 'type' => 'number', 'step' => '0.01'],
                ['name' => 'shop_epay_enable', 'label' => '启用第三方支付（易支付兼容）', 'type' => 'switch', 'tip' => '关闭时仅支持余额支付；开启需填写下方商户信息'],
                ['name' => 'shop_epay_url', 'label' => '易支付网关地址', 'placeholder' => 'https://pay.example.com/'],
                ['name' => 'shop_epay_pid', 'label' => '商户 PID'],
                ['name' => 'shop_epay_key', 'label' => '商户密钥', 'type' => 'password'],
                ['name' => 'shop_epay_type', 'label' => '默认支付方式', 'type' => 'select', 'options' => ['alipay' => '支付宝', 'wxpay' => '微信支付', 'qqpay' => 'QQ 钱包']],
                ['name' => 'shop_service_qq', 'label' => '平台客服 QQ / QQ 群', 'placeholder' => '如：123456789'],
                ['name' => 'shop_service_wechat', 'label' => '平台客服微信', 'placeholder' => '如：chatbbs_kf'],
                ['name' => 'shop_service_email', 'label' => '平台客服邮箱', 'placeholder' => '如：support@example.com'],
                ['name' => 'shop_service_phone', 'label' => '客服电话 / 工作时间', 'placeholder' => '如：400-000-0000（工作日 9:00-18:00）'],
                ['name' => 'shop_service_note', 'label' => '客服说明', 'type' => 'textarea', 'rows' => 3, 'tip' => '展示在用户端「客服 / 投诉」页，如受理范围、处理时效等'],
                ['name' => 'shop_service_url', 'label' => '在线客服 / 工单链接', 'placeholder' => 'https://...'],
                ['name' => 'shop_im_enable', 'label' => '启用站内在线消息（买卖聊天 + 在线客服）', 'type' => 'switch', 'tip' => '开启后商品详情、店铺主页、订单页出现「联系卖家 / 联系买家」，用户也可在「消息」页与平台客服实时聊天；未读消息会在顶栏与后台显示红点提醒'],
                ['name' => 'shop_im_welcome', 'label' => '平台客服欢迎语', 'type' => 'textarea', 'rows' => 3, 'tip' => '用户首次打开与平台客服的会话时自动发送，可留空使用默认欢迎语'],
                ['name' => 'shop_im_poll_ms', 'label' => '消息轮询间隔（毫秒）', 'type' => 'number', 'tip' => '前端每隔多久拉取一次新消息，范围 1500–10000，建议 2000–5000；过小会增加服务器压力'],
            ],
        ]);
        return $this->pageView('商城设置', 'shop_settings', $html);
    }

    public function settings(): void
    {
        $data = [
            'shop_enable' => Request::bool('shop_enable') ? 1 : 0,
            'shop_user_post' => Request::bool('shop_user_post') ? 1 : 0,
            'shop_item_audit' => Request::bool('shop_item_audit') ? 1 : 0,
            'shop_merchant_enable' => Request::bool('shop_merchant_enable') ? 1 : 0,
            'shop_commission_rate' => max(0, min(100, round((float)Request::post('shop_commission_rate', 0), 2))),
            'shop_order_timeout' => max(0, min(10080, Request::int('shop_order_timeout', 30))),
            'shop_newcomer_coupon' => max(0, Request::int('shop_newcomer_coupon', 0)),
            'shop_logistics_query' => Request::bool('shop_logistics_query') ? 1 : 0,
            'shop_review_enable' => Request::bool('shop_review_enable') ? 1 : 0,
            'shop_withdraw_min' => max(0, round((float)Request::post('shop_withdraw_min', 0), 2)),
            'shop_withdraw_fee' => max(0, min(100, round((float)Request::post('shop_withdraw_fee', 0), 2))),
            'shop_epay_enable' => Request::bool('shop_epay_enable') ? 1 : 0,
            'shop_epay_url' => $this->pure('shop_epay_url', 255),
            'shop_epay_pid' => $this->pure('shop_epay_pid', 80),
            'shop_epay_key' => $this->pure('shop_epay_key', 160),
            'shop_epay_type' => in_array((string)Request::post('shop_epay_type', 'alipay'), ['alipay', 'wxpay', 'qqpay'], true)
                ? (string)Request::post('shop_epay_type', 'alipay') : 'alipay',
            'shop_service_qq' => $this->pure('shop_service_qq', 80),
            'shop_service_wechat' => $this->pure('shop_service_wechat', 80),
            'shop_service_email' => $this->pure('shop_service_email', 120),
            'shop_service_phone' => $this->pure('shop_service_phone', 120),
            'shop_service_note' => $this->pure('shop_service_note', 500),
            'shop_service_url' => $this->pure('shop_service_url', 255),
            'shop_im_enable' => Request::bool('shop_im_enable') ? 1 : 0,
            'shop_im_welcome' => $this->pure('shop_im_welcome', 500),
            'shop_im_poll_ms' => max(1500, min(10000, Request::int('shop_im_poll_ms', 3000))),
        ];
        // 密钥留空不覆盖
        if ($data['shop_epay_key'] === '') {
            unset($data['shop_epay_key']);
        }
        Settings::setMany($data);
        Cache::forget('settings');
        $this->log('修改商城设置');
        $this->back('商城设置已保存');
    }
}
