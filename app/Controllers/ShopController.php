<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Core\Settings;
use App\Core\Upload;
use App\Models\Notification;
use App\Models\ShopAddress;
use App\Models\ShopCart;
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
 * 前台商城
 */
class ShopController extends BaseController
{
    /* ==================== 公共 ==================== */

    private function ensureEnabled(): bool
    {
        if ((int)Settings::get('shop_enable', 1) !== 1) {
            Session::flash('error', '商城功能已关闭');
            return false;
        }
        // 顺手回收超时未支付订单，释放库存与优惠券
        try {
            ShopService::expireOrders();
        } catch (\Throwable $e) {
        }
        return true;
    }

    private function canPost(): bool
    {
        if (Auth::isAdmin()) {
            return true;
        }
        if (!Auth::check()) {
            return false;
        }
        // 已通过审核的商家可以直接发布商品
        $shop = ShopShop::findByUser($this->userId());
        if ($shop && (int)$shop['status'] === 1 && (int)Settings::get('shop_merchant_enable', 1) === 1) {
            return true;
        }
        return (int)Settings::get('shop_user_post', 0) === 1;
    }

    private function canManageItem(array $item): bool
    {
        if (Auth::isAdmin()) {
            return true;
        }
        return (int)$item['user_id'] === $this->userId();
    }

    /**
     * 保存上传的图集文件（支持多文件）
     *
     * @return string[]
     */
    private function uploadMany(string $field, int $uid): array
    {
        $f = $_FILES[$field] ?? null;
        if (!$f || !isset($f['name'])) {
            return [];
        }
        $out = [];
        $files = [];
        if (is_array($f['name'])) {
            $count = count($f['name']);
            for ($i = 0; $i < $count; $i++) {
                if ((int)($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || (string)($f['name'][$i] ?? '') === '') {
                    continue;
                }
                $files[] = [
                    'name' => (string)$f['name'][$i], 'type' => (string)($f['type'][$i] ?? ''),
                    'tmp_name' => (string)($f['tmp_name'][$i] ?? ''), 'error' => (int)$f['error'][$i],
                    'size' => (int)($f['size'][$i] ?? 0),
                ];
            }
        } elseif ((int)($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && (string)$f['name'] !== '') {
            $files[] = $f;
        }
        foreach ($files as $one) {
            [$ok, $res] = Upload::save($one, 'shop', $uid);
            if ($ok) {
                $out[] = (string)$res['url'];
            }
        }
        return $out;
    }

    /** 平台客服联系方式（后台「商城设置」配置） */
    private function serviceInfo(): array
    {
        $out = ['configured' => false];
        foreach (['qq', 'wechat', 'email', 'phone', 'note', 'url'] as $k) {
            $v = trim((string)Settings::get('shop_service_' . $k, ''));
            $out[$k] = $v;
            if ($v !== '') {
                $out['configured'] = true;
            }
        }
        return $out;
    }

    /* ==================== 商品浏览 ==================== */

    public function index(): string
    {
        if ((int)Settings::get('shop_enable', 0) !== 1) {
            return $this->render('errors/notice', ['title' => '商城未开启', 'message' => '商城功能已关闭。']);
        }
        $minPrice = max(0, (float)Request::get('min_price', 0));
        $maxPrice = max(0, (float)Request::get('max_price', 0));
        $inStock = (string)Request::get('in_stock', '') === '1';
        $opt = [
            'category' => Request::int('category', 0),
            'kw' => (string)Request::get('kw', ''),
            'sort' => (string)Request::get('sort', 'new'),
            'min_price' => $minPrice,
            'max_price' => $maxPrice,
            'in_stock' => $inStock,
            'page' => max(1, Request::int('page', 1)),
            'per_page' => 12,
        ];
        $res = ShopItem::listFront($opt);
        $cats = ShopCategory::all(true);
        $counts = [];
        foreach (Database::fetchAll(
            'SELECT category_id, COUNT(*) AS c FROM ' . Database::table('shop_items')
            . ' WHERE status = 1 AND audit_status = 1 GROUP BY category_id'
        ) as $r) {
            $counts[(int)$r['category_id']] = (int)$r['c'];
        }
        $base = url('shops') . '?';
        $q = array_filter([
            'category' => $opt['category'] ?: '',
            'kw' => $opt['kw'],
            'sort' => $opt['sort'] !== 'new' ? $opt['sort'] : '',
            'min_price' => $minPrice > 0 ? $minPrice : '',
            'max_price' => $maxPrice > 0 ? $maxPrice : '',
            'in_stock' => $inStock ? '1' : '',
        ], static fn($v) => $v !== '' && $v !== 0);
        $base .= ($q ? http_build_query($q) . '&' : '');
        $pager = \App\Core\View::paginate($res['total'], $res['per_page'], $res['page'], rtrim($base, '?&'));
        return $this->render('shop/index', [
            'title' => L('商城'),
            'items' => $res['items'],
            'total' => $res['total'],
            'page' => $res['page'],
            'categories' => $cats,
            'counts' => $counts,
            'category_id' => $opt['category'],
            'kw' => $opt['kw'],
            'sort' => $opt['sort'],
            'min_price' => $minPrice,
            'max_price' => $maxPrice,
            'in_stock' => $inStock,
            'pager' => $pager,
            'can_post' => $this->canPost(),
            'cart_count' => Auth::check() ? ShopCart::count($this->userId()) : 0,
        ]);
    }

    /**
     * 店铺主页
     */
    public function storeHome(int $id): string
    {
        $shop = ShopShop::find($id);
        if (!$shop || (int)$shop['status'] !== 1) {
            return $this->render('errors/notice', ['title' => '店铺不存在', 'message' => '店铺不存在或已关闭。']);
        }
        $opt = [
            'shop_id' => $id,
            'category' => Request::int('category', 0),
            'kw' => (string)Request::get('kw', ''),
            'sort' => (string)Request::get('sort', 'new'),
            'page' => max(1, Request::int('page', 1)),
            'per_page' => 12,
        ];
        $res = ShopItem::listFront($opt);
        $base = url('shop/store/' . $id) . '?';
        $q = array_filter(['kw' => $opt['kw'], 'sort' => $opt['sort'] !== 'new' ? $opt['sort'] : ''], static fn($v) => $v !== '');
        $base .= ($q ? http_build_query($q) . '&' : '');
        $pager = \App\Core\View::paginate($res['total'], $res['per_page'], $res['page'], rtrim($base, '?&'));
        return $this->render('shop/store', [
            'title' => (string)$shop['name'],
            'shop' => $shop,
            'items' => $res['items'],
            'total' => $res['total'],
            'kw' => $opt['kw'],
            'sort' => $opt['sort'],
            'pager' => $pager,
            'cart_count' => Auth::check() ? ShopCart::count($this->userId()) : 0,
            'can_post' => false,
        ]);
    }

    public function view(int $id): string
    {
        $item = ShopItem::find($id);
        if (!$item || (int)$item['status'] !== 1) {
            Router::notFound();
            exit;
        }
        if ((int)$item['audit_status'] !== 1 && !$this->canManageItem($item)) {
            return $this->render('errors/notice', ['title' => '商品审核中', 'message' => '该商品尚未通过审核或已下架。']);
        }
        ShopItem::incrementViews($id);
        $skus = ShopItem::skus($id);
        $shop = (int)$item['shop_id'] > 0 ? ShopShop::find((int)$item['shop_id']) : null;
        $reviews = ShopReview::byItem($id, 30);
        $related = Database::fetchAll(
            'SELECT * FROM ' . Database::table('shop_items')
            . ' WHERE status = 1 AND audit_status = 1 AND id <> ?' . ((int)$item['category_id'] > 0 ? ' AND category_id = ?' : '')
            . ' ORDER BY id DESC LIMIT 4',
            (int)$item['category_id'] > 0 ? [$id, (int)$item['category_id']] : [$id]
        );
        if (!$related) {
            $related = Database::fetchAll(
                'SELECT * FROM ' . Database::table('shop_items') . ' WHERE status = 1 AND audit_status = 1 AND id <> ? ORDER BY sales DESC, id DESC LIMIT 4',
                [$id]
            );
        }
        $uid = (int)($this->userId());
        $cat = (int)$item['category_id'] > 0 ? ShopCategory::find((int)$item['category_id']) : null;
        return $this->render('shop/view', [
            'title' => (string)$item['title'],
            'item' => $item,
            'skus' => $skus,
            'images' => ShopItem::images($item),
            'shop' => $shop,
            'category' => $cat,
            'reviews' => $reviews,
            'rating' => ShopItem::averageRating($id),
            'related' => $related,
            'is_favorite' => $uid > 0 && ShopItem::isFavorite($uid, $id),
            'can_manage' => $this->canManageItem($item),
            'can_buy' => !$uid || (int)$item['user_id'] !== $uid,
            'review_enable' => (int)Settings::get('shop_review_enable', 1) === 1,
            'cart_count' => $uid > 0 ? ShopCart::count($uid) : 0,
        ]);
    }

    /* ==================== 发布 / 编辑商品 ==================== */

    public function createForm(): string
    {
        if (!$this->ensureEnabled()) {
            return $this->render('errors/notice', ['title' => '商城未开启', 'message' => '商城功能已关闭。']);
        }
        $this->requireLogin();
        if (!$this->canPost()) {
            return $this->render('errors/notice', ['title' => '无发布权限', 'message' => '你没有发布商品的权限。']);
        }
        $shop = ShopShop::findByUser($this->userId());
        return $this->render('shop/create', [
            'title' => L('发布商品'),
            'item' => null,
            'skus_text' => '',
            'categories' => ShopCategory::all(true),
            'images_text' => '',
            'shop' => $shop && (int)$shop['status'] === 1 ? $shop : null,
            'need_audit' => (int)Settings::get('shop_item_audit', 0) === 1 && !Auth::isAdmin(),
            'cart_count' => ShopCart::count($this->userId()),
        ]);
    }

    public function editForm(int $id): string
    {
        $this->requireLogin();
        $item = ShopItem::find($id);
        if (!$item) {
            Router::notFound();
            exit;
        }
        if (!$this->canManageItem($item)) {
            Session::flash('error', '无权编辑该商品');
            \redirect('shop/' . $id);
        }
        $skus = ShopItem::allSkus($id);
        $skuLines = [];
        foreach ($skus as $s) {
            $skuLines[] = $s['name'] . '|' . $s['price'] . '|' . $s['stock'];
        }
        $images = ShopItem::images($item);
        $cover = trim((string)$item['image']);
        if ($cover !== '' && ($images[0] ?? '') === $cover) {
            array_shift($images);
        }
        return $this->render('shop/create', [
            'title' => L('编辑商品'),
            'item' => $item,
            'skus_text' => implode("\n", $skuLines),
            'categories' => ShopCategory::all(true),
            'images_text' => implode("\n", $images),
            'shop' => (int)$item['shop_id'] > 0 ? ShopShop::find((int)$item['shop_id']) : null,
            'need_audit' => (int)Settings::get('shop_item_audit', 0) === 1 && !Auth::isAdmin(),
            'cart_count' => ShopCart::count($this->userId()),
        ]);
    }

    public function store(): void
    {
        $this->requireLogin();
        if (!$this->canPost()) {
            $this->back('你没有发布商品的权限');
        }
        $this->saveItem(null);
    }

    public function update(int $id): void
    {
        $this->requireLogin();
        $item = ShopItem::find($id);
        if (!$item) {
            Router::notFound();
            exit;
        }
        if (!$this->canManageItem($item)) {
            $this->back('无权编辑该商品');
        }
        $this->saveItem($item);
    }

    private function saveItem(?array $existing): void
    {
        $uid = $this->userId();
        $isAdmin = Auth::isAdmin();
        $title = trim((string)Request::post('title', ''));
        $desc = trim((string)Request::post('description', ''));
        if ($title === '' || mb_strlen($title) > 120) {
            Request::captureInput();
            $this->back('商品名称不能为空且不超过 120 字');
        }
        if (mb_strlen($desc) > 2000) {
            $desc = mb_substr($desc, 0, 2000);
        }
        $price = max(0, round((float)Request::post('price', 0), 2));
        $stock = max(0, Request::int('stock', 0));
        $categoryId = Request::int('category_id', 0);
        if ($categoryId > 0 && !ShopCategory::find($categoryId)) {
            $categoryId = 0;
        }

        // 图集：主图 + 文本多图 + 上传图集
        $mainImage = trim((string)Request::post('image', ''));
        $gallery = [];
        $rawImages = trim((string)Request::post('images', ''));
        if ($rawImages !== '') {
            foreach (preg_split('/[\r\n]+/', $rawImages) ?: [] as $u) {
                $u = trim($u);
                if ($u !== '' && preg_match('#^(https?://|/|data:image/)#i', $u)) {
                    $gallery[] = $u;
                }
            }
        }
        foreach ($this->uploadMany('gallery_files', $uid) as $u) {
            $gallery[] = $u;
        }
        if ($mainImage === '' && $gallery) {
            $mainImage = $gallery[0];
        }
        $gallery = array_values(array_unique(array_filter($gallery, static fn($u) => $u !== $mainImage)));

        // 详情富文本
        $rawContent = (string)Request::post('content', '');
        if (trim((string)Request::post('content_format', 'rich')) === 'markdown') {
            [$contentHtml, $contentText] = Content::process($rawContent, 'markdown');
        } else {
            [$contentHtml, $contentText] = Content::process($rawContent, 'rich');
        }
        if (mb_strlen($contentText) > 20000) {
            $contentText = mb_substr($contentText, 0, 20000);
        }

        $shop = ShopShop::findByUser($uid);
        $shopId = $existing ? (int)$existing['shop_id'] : 0;
        if (!$existing) {
            $shopId = ($shop && (int)$shop['status'] === 1 && (int)Settings::get('shop_merchant_enable', 1) === 1) ? (int)$shop['id'] : 0;
        }

        $shippingFee = max(0, round((float)Request::post('shipping_fee', 0), 2));
        $auditStatus = $existing ? (int)$existing['audit_status'] : ((int)Settings::get('shop_item_audit', 0) === 1 && !$isAdmin ? 0 : 1);
        $rejectReason = $existing ? (string)($existing['reject_reason'] ?? '') : '';
        if (!$isAdmin && (int)Settings::get('shop_item_audit', 0) === 1 && $existing && (int)$existing['audit_status'] === 2) {
            $auditStatus = 0;
            $rejectReason = '';
        }

        $data = [
            'title' => mb_substr($title, 0, 120),
            'description' => $desc,
            'content' => $contentHtml,
            'content_text' => $contentText,
            'price' => $price,
            'stock' => $stock,
            'image' => mb_substr($mainImage, 0, 500),
            'images' => $gallery ? json_encode($gallery, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '',
            'category_id' => $categoryId,
            'shipping_fee' => $shippingFee,
            'status' => Request::has('status') ? (Request::bool('status') ? 1 : 0) : ($existing ? (int)$existing['status'] : 1),
            'audit_status' => $auditStatus,
            'reject_reason' => $rejectReason,
        ];

        if ($existing) {
            ShopItem::update((int)$existing['id'], $data);
            $id = (int)$existing['id'];
            $this->logUserAction('编辑商品', $id, $title);
        } else {
            $data['user_id'] = $uid;
            $data['username'] = (string)($this->user()['username'] ?? '');
            $data['shop_id'] = $shopId;
            $data['created_at'] = date('Y-m-d H:i:s');
            $id = ShopItem::create($data);
            $this->logUserAction('发布商品', $id, $title);
        }

        // SKU：表单以「规格名|价格|库存」每行一条，提交即整体替换
        if (Request::has('skus_text')) {
            $this->saveSkusFromText($id, (string)Request::post('skus_text', ''));
        }

        // 审核通知
        if ($auditStatus === 0 && !$existing) {
            Notification::notifyAdmins('shop_audit', '有新的商品待审核', '「' . mb_substr($title, 0, 40) . '」等待审核', admin_url('shops'), $uid);
            Session::flash('success', '商品已提交，等待管理员审核');
            \redirect('shop/my-items');
        }
        Session::flash('success', $existing ? '商品已更新' : '商品已发布');
        \redirect('shop/' . $id);
    }

    private function saveSkusFromText(int $itemId, string $text): bool
    {
        $lines = preg_split('/[\r\n]+/', trim($text)) ?: [];
        $rows = [];
        foreach ($lines as $ln) {
            $ln = trim($ln);
            if ($ln === '') {
                continue;
            }
            $parts = preg_split('/\s*[|｜]\s*/u', $ln);
            if (!$parts || count($parts) < 1) {
                continue;
            }
            $name = trim((string)$parts[0]);
            if ($name === '') {
                continue;
            }
            $price = isset($parts[1]) ? max(0, round((float)$parts[1], 2)) : 0;
            $stock = isset($parts[2]) ? max(0, (int)$parts[2]) : 0;
            $rows[] = ['name' => mb_substr($name, 0, 120), 'price' => $price, 'stock' => $stock];
            if (count($rows) >= 50) {
                break;
            }
        }
        Database::delete('shop_item_skus', 'item_id = ?', ['i' => $itemId]);
        Database::delete('shop_carts', 'item_id = ?', ['i' => $itemId]);
        if (!$rows) {
            return false;
        }
        foreach ($rows as $i => $r) {
            Database::insert('shop_item_skus', [
                'item_id' => $itemId,
                'name' => $r['name'],
                'price' => $r['price'],
                'stock' => $r['stock'],
                'status' => 1,
                'sort_order' => $i,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
        ShopItem::syncSkuSummary($itemId);
        return true;
    }

    public function destroy(int $id): void
    {
        $this->requireLogin();
        $item = ShopItem::find($id);
        if (!$item) {
            $this->back('商品不存在');
        }
        if (!$this->canManageItem($item)) {
            $this->back('无权删除该商品');
        }
        ShopItem::delete($id);
        $this->logUserAction('删除商品', $id, (string)$item['title']);
        Session::flash('success', '商品已删除');
        \redirect('shop/my-items');
    }

    public function myItems(): string
    {
        $this->requireLogin();
        $items = ShopItem::byUser($this->userId());
        return $this->render('shop/my_items', [
            'title' => L('我的商品'),
            'items' => $items,
            'shop' => ShopShop::findByUser($this->userId()),
            'can_post' => $this->canPost(),
            'cart_count' => ShopCart::count($this->userId()),
        ]);
    }

    /* ==================== 购物车 ==================== */

    public function cart(): string
    {
        $this->requireLogin();
        if (!$this->ensureEnabled()) {
            return $this->render('errors/notice', ['title' => '商城未开启', 'message' => '商城功能已关闭。']);
        }
        $uid = $this->userId();
        $rows = ShopCart::byUser($uid);
        $validLines = [];
        foreach ($rows as &$r) {
            $price = (int)$r['sku_id'] > 0 ? (float)$r['sku_price'] : (float)$r['item_price'];
            $stock = (int)$r['sku_id'] > 0 ? (int)$r['sku_stock'] : (int)$r['item_stock'];
            $r['unit_price'] = $price;
            $r['stock_avail'] = $stock;
            $r['available'] = (int)($r['item_status'] ?? 0) === 1 && (int)($r['audit_status'] ?? 0) === 1
                && ((int)$r['sku_id'] === 0 || (int)($r['sku_status'] ?? 0) === 1)
                && $price >= 0 && $stock > 0;
            $r['image_url'] = (int)$r['sku_id'] > 0 && trim((string)($r['sku_image'] ?? '')) !== ''
                ? (string)$r['sku_image'] : ShopItem::primaryImage($r);
            if ($r['available']) {
                $validLines[] = ['item_id' => (int)$r['item_id'], 'sku_id' => (int)$r['sku_id'], 'quantity' => min((int)$r['quantity'], $stock)];
            }
        }
        unset($r);
        $addresses = ShopAddress::byUser($uid);
        $defaultProvince = $addresses ? (string)$addresses[0]['province'] : '';
        $claims = ShopCoupon::mine($uid, true);
        $quote = $validLines ? ShopService::quote($validLines, $uid, 0, $defaultProvince) : null;
        return $this->render('shop/cart', [
            'title' => L('购物车'),
            'rows' => $rows,
            'addresses' => $addresses,
            'claims' => $claims,
            'quote' => $quote,
            'cart_count' => count($rows),
        ]);
    }

    public function cartAdd(): void
    {
        $this->requireLogin();
        if (!$this->ensureEnabled()) {
            $this->back('商城已关闭');
        }
        $itemId = Request::int('item_id', 0);
        $skuId = Request::int('sku_id', 0);
        $qty = max(1, min(999, Request::int('quantity', 1)));
        [$ok, $res] = ShopService::resolveLine($itemId, $skuId, $qty, $this->userId());
        if (!$ok) {
            $this->back((string)$res);
        }
        ShopCart::add($this->userId(), $itemId, $skuId, $qty);
        if (Request::isAjax()) {
            $this->success(['count' => ShopCart::count($this->userId())], '已加入购物车');
        }
        Session::flash('success', '已加入购物车');
        $this->back();
    }

    public function cartUpdate(): void
    {
        $this->requireLogin();
        $id = Request::int('cart_id', 0);
        $row = ShopCart::find($id);
        if (!$row || (int)$row['user_id'] !== $this->userId()) {
            $this->back('购物车条目不存在');
        }
        ShopCart::updateQty($id, max(1, min(999, Request::int('quantity', 1))));
        $this->back();
    }

    public function cartRemove(): void
    {
        $this->requireLogin();
        $id = Request::int('cart_id', 0);
        ShopCart::remove($id, $this->userId());
        $this->back();
    }

    /* ==================== 下单 / 支付 ==================== */

    public function quoteApi(): void
    {
        $this->requireLogin();
        $lines = [];
        if ((string)Request::post('mode', '') === 'cart') {
            $ids = Request::post('cart_ids', []);
            if (is_array($ids)) {
                foreach ($ids as $cid) {
                    $row = ShopCart::find((int)$cid);
                    if ($row && (int)$row['user_id'] === $this->userId()) {
                        $lines[] = ['item_id' => (int)$row['item_id'], 'sku_id' => (int)$row['sku_id'], 'quantity' => max(1, (int)$row['quantity'])];
                    }
                }
            }
        } else {
            $lines[] = [
                'item_id' => Request::int('item_id', 0),
                'sku_id' => Request::int('sku_id', 0),
                'quantity' => max(1, Request::int('quantity', 1)),
            ];
        }
        $coupon = Request::int('coupon_claim_id', 0);
        $province = trim((string)Request::post('province', ''));
        $q = ShopService::quote($lines, $this->userId(), $coupon, $province);
        if (!$q['ok']) {
            Response::fail((string)$q['msg']);
        }
        Response::success(['groups' => $q['groups'], 'totals' => $q['totals']]);
    }

    public function buyForm(int $id): string
    {
        $this->requireLogin();
        if (!$this->ensureEnabled()) {
            return $this->render('errors/notice', ['title' => '商城未开启', 'message' => '商城功能已关闭。']);
        }
        $item = ShopItem::find($id);
        if (!$item || (int)$item['status'] !== 1 || (int)$item['audit_status'] !== 1) {
            return $this->render('errors/notice', ['title' => '商品不可购买', 'message' => '商品不存在或已下架。']);
        }
        $uid = $this->userId();
        if ((int)$item['user_id'] === $uid) {
            return $this->render('errors/notice', ['title' => '无法购买', 'message' => '不能购买自己发布的商品。']);
        }
        $skus = ShopItem::skus($id);
        $skuId = Request::int('sku_id', 0);
        if ($skus && $skuId <= 0) {
            $skuId = (int)$skus[0]['id'];
        }
        if (!$skus) {
            $skuId = 0;
        }
        $qty = max(1, min(999, Request::int('quantity', 1)));
        $addresses = ShopAddress::byUser($uid);
        $province = $addresses ? (string)$addresses[0]['province'] : '';
        $quote = ShopService::quote([['item_id' => $id, 'sku_id' => $skuId, 'quantity' => $qty]], $uid, 0, $province);
        // 该商品可用的优惠券（平台券 + 所属店铺券）
        $claims = array_values(array_filter(ShopCoupon::mine($uid, true), static function ($c) use ($item) {
            $sid = (int)$item['shop_id'];
            return (int)$c['shop_id'] === 0 || (int)$c['shop_id'] === $sid;
        }));
        return $this->render('shop/buy', [
            'title' => L('确认订单'),
            'item' => $item,
            'skus' => $skus,
            'sku_id' => $skuId,
            'quantity' => $qty,
            'addresses' => $addresses,
            'claims' => $claims,
            'quote' => $quote,
            'cart_count' => ShopCart::count($uid),
        ]);
    }

    public function checkout(): void
    {
        $this->requireLogin();
        if (!$this->ensureEnabled()) {
            $this->back('商城功能已关闭');
        }
        $uid = $this->userId();
        $mode = (string)Request::post('mode', 'single');
        $lines = [];
        $cartIds = [];
        if ($mode === 'cart') {
            $ids = Request::post('cart_ids', []);
            if (!is_array($ids) || !$ids) {
                Session::flash('error', '请勾选要结算的商品');
                \redirect('shop/cart');
            }
            foreach ($ids as $cid) {
                $cid = (int)$cid;
                $row = ShopCart::find($cid);
                if (!$row || (int)$row['user_id'] !== $uid) {
                    continue;
                }
                $cartIds[] = $cid;
                $lines[] = ['item_id' => (int)$row['item_id'], 'sku_id' => (int)$row['sku_id'], 'quantity' => max(1, (int)$row['quantity'])];
            }
            if (!$lines) {
                Session::flash('error', '请选择有效的购物车商品');
                \redirect('shop/cart');
            }
        } else {
            $lines[] = [
                'item_id' => Request::int('item_id', 0),
                'sku_id' => Request::int('sku_id', 0),
                'quantity' => max(1, Request::int('quantity', 1)),
            ];
        }

        // 地址
        $addressId = Request::int('address_id', 0);
        $addr = null;
        if ($addressId > 0) {
            $a = ShopAddress::find($addressId);
            if (!$a || (int)$a['user_id'] !== $uid) {
                $this->back('收货地址不存在');
            }
            $addr = $a;
        } else {
            $addr = [
                'name' => trim((string)Request::post('name', '')),
                'phone' => trim((string)Request::post('phone', '')),
                'province' => trim((string)Request::post('province', '')),
                'city' => trim((string)Request::post('city', '')),
                'district' => trim((string)Request::post('district', '')),
                'address' => trim((string)Request::post('address', '')),
                'zip' => trim((string)Request::post('zip', '')),
            ];
            if ($addr['name'] === '' || $addr['phone'] === '' || $addr['address'] === '') {
                $this->back('请填写完整的收货人、手机号和详细地址');
            }
            // 顺手保存到地址簿
            $aid = ShopAddress::create([
                'user_id' => $uid, 'name' => mb_substr($addr['name'], 0, 60), 'phone' => mb_substr($addr['phone'], 0, 30),
                'province' => mb_substr($addr['province'], 0, 40), 'city' => mb_substr($addr['city'], 0, 40),
                'district' => mb_substr($addr['district'], 0, 40), 'address' => mb_substr($addr['address'], 0, 255),
                'zip' => mb_substr($addr['zip'], 0, 20), 'is_default' => ShopAddress::byUser($uid) ? 0 : 1,
            ]);
            $addr['id'] = $aid;
        }

        $couponClaimId = Request::int('coupon_claim_id', 0);
        $remark = trim((string)Request::post('remark', ''));
        $res = ShopService::createOrders($uid, $lines, $addr, $couponClaimId, $remark, $cartIds);
        if (!$res['ok']) {
            Session::flash('error', (string)$res['msg']);
            $back = $mode === 'cart' ? 'shop/cart' : ('shop/' . Request::int('item_id', 0) . '/buy');
            \redirect($back);
        }
        $orderIds = $res['order_ids'] ?? [];
        if (count($orderIds) === 1) {
            \redirect('shop/pay/' . (int)$orderIds[0]);
        }
        Session::flash('success', '订单已创建，请分别付款');
        \redirect('shop/orders?status=pending');
    }

    public function pay(int $id): string
    {
        $this->requireLogin();
        $uid = $this->userId();
        ShopService::expireOrders($uid);
        $order = ShopOrder::find($id);
        if (!$order || (int)$order['user_id'] !== $uid) {
            return $this->render('errors/notice', ['title' => '订单不存在', 'message' => '订单不存在或无权查看。']);
        }
        if ((string)$order['status'] !== 'pending') {
            Session::flash('error', (string)$order['status'] === 'cancelled' ? '订单已取消（超时未支付）' : '订单当前状态无需支付');
            \redirect('shop/orders/' . $id);
        }
        return $this->render('shop/pay', [
            'title' => L('订单支付'),
            'order' => $order,
            'items' => ShopOrder::items($id),
            'balance' => \App\Models\Currency::balance($uid),
            'epay_enable' => ShopService::epayEnabled() && (float)$order['pay_amount'] > 0,
            'expire_ts' => !empty($order['expire_at']) ? (int)strtotime((string)$order['expire_at']) : 0,
            'cart_count' => ShopCart::count($uid),
        ]);
    }

    public function paySubmit(int $id): void
    {
        $this->requireLogin();
        $uid = $this->userId();
        ShopService::expireOrders($uid);
        $order = ShopOrder::find($id);
        if (!$order || (int)$order['user_id'] !== $uid) {
            $this->back('订单不存在');
        }
        if ((string)$order['status'] !== 'pending') {
            Session::flash('error', (string)$order['status'] === 'cancelled' ? '订单已超时取消，请重新下单' : '订单当前状态无需支付');
            \redirect('shop/orders/' . $id);
        }
        $method = (string)Request::post('method', 'balance');
        if ((float)$order['pay_amount'] <= 0.001) {
            // 0 元订单（全额抵扣）直接标记已支付
            [$ok, $msg] = ShopService::markPaid($id, 'free', 'FREE' . $order['order_no'], ['free' => 1]);
            Session::flash($ok ? 'success' : 'error', $msg);
            \redirect('shop/orders/' . $id);
        }
        if ($method === 'epay') {
            if (!ShopService::epayEnabled()) {
                $this->back('在线支付未开启，请使用' . currency_name() . '支付');
            }
            Database::insert('shop_payments', [
                'order_id' => $id,
                'trade_no' => 'EP' . $order['order_no'],
                'gateway' => 'epay',
                'amount' => (float)$order['pay_amount'],
                'status' => 0,
                'raw' => '',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            header('Location: ' . ShopService::epayUrl($order));
            exit;
        }
        [$ok, $msg] = ShopService::payWithBalance($id, $uid);
        Session::flash($ok ? 'success' : 'error', $msg);
        if ($ok) {
            \redirect('shop/orders/' . $id);
        }
        \redirect('shop/pay/' . $id);
    }

    /**
     * 易支付异步回调
     */
    public function payNotify(): void
    {
        $params = array_merge($_GET, $_POST);
        if (!ShopService::epayEnabled() || !ShopService::epayVerify($params)) {
            echo 'fail';
            exit;
        }
        $orderNo = (string)($params['out_trade_no'] ?? '');
        $order = ShopOrder::findByNo($orderNo);
        if (!$order) {
            echo 'fail';
            exit;
        }
        if ((string)($params['trade_status'] ?? '') !== 'TRADE_SUCCESS') {
            echo 'fail';
            exit;
        }
        $money = (float)($params['money'] ?? 0);
        if (abs($money - (float)$order['pay_amount']) > 0.01) {
            echo 'fail';
            exit;
        }
        $tradeNo = (string)($params['trade_no'] ?? ('EP' . $orderNo));
        [$ok] = ShopService::markPaid((int)$order['id'], 'epay', $tradeNo, $params);
        echo $ok ? 'success' : 'fail';
        exit;
    }

    public function payReturn(): void
    {
        $orderNo = (string)Request::get('out_trade_no', '');
        $order = $orderNo !== '' ? ShopOrder::findByNo($orderNo) : null;
        if (!$order) {
            \redirect('shop/orders');
        }
        if ($this->userId() !== (int)$order['user_id']) {
            \redirect('shop/orders');
        }
        if ((string)$order['status'] === 'pending') {
            Session::flash('error', '支付结果确认中，请稍后刷新订单页');
        } else {
            Session::flash('success', '支付成功');
        }
        \redirect('shop/orders/' . (int)$order['id']);
    }

    public function orderCancel(int $id): void
    {
        $this->requireLogin();
        [$ok, $msg] = ShopService::cancelOrder($id, $this->userId(), false);
        Session::flash($ok ? 'success' : 'error', $msg);
        $this->back();
    }

    public function orderConfirm(int $id): void
    {
        $this->requireLogin();
        [$ok, $msg] = ShopService::completeOrder($id, $this->userId(), false);
        Session::flash($ok ? 'success' : 'error', $msg);
        $this->back();
    }

    /**
     * 订单物流轨迹（AJAX）
     */
    public function logisticsApi(int $id): void
    {
        $this->requireLogin();
        $order = ShopOrder::find($id);
        if (!$order) {
            Response::fail('订单不存在');
        }
        $uid = $this->userId();
        if ((int)$order['user_id'] !== $uid && (int)$order['seller_id'] !== $uid && !Auth::isAdmin()) {
            Response::fail('无权查看该订单物流');
        }
        $company = trim((string)$order['tracking_company']);
        $no = trim((string)$order['tracking_no']);
        if ($no === '') {
            Response::fail('订单尚未发货或暂无物流单号');
        }
        $res = ShopService::trackPackage($company, $no);
        Response::success([
            'company' => $company,
            'no' => $no,
            'state' => (string)($res['state'] ?? ''),
            'list' => $res['list'] ?? [],
            'available' => !empty($res['ok']),
        ], !empty($res['ok']) ? '' : (string)($res['msg'] ?? '暂无物流信息'));
    }

    public function refundApply(int $id): void
    {
        $this->requireLogin();
        $type = (string)Request::post('type', 'refund');
        $reason = trim((string)Request::post('reason', ''));
        $desc = trim((string)Request::post('description', ''));
        [$ok, $msg] = ShopService::applyRefund($id, $this->userId(), $type, $reason, $desc);
        Session::flash($ok ? 'success' : 'error', $msg);
        $this->back();
    }

    public function refundCancel(int $id): void
    {
        $this->requireLogin();
        [$ok, $msg] = ShopService::cancelRefund($id, $this->userId());
        Session::flash($ok ? 'success' : 'error', $msg);
        $this->back();
    }

    /* ==================== 我的订单 ==================== */

    public function orders(): string
    {
        $this->requireLogin();
        $uid = $this->userId();
        ShopService::expireOrders($uid);
        $status = (string)Request::get('status', '');
        if ($status !== '' && !isset(ShopOrder::STATUS[$status])) {
            $status = '';
        }
        $page = max(1, Request::int('page', 1));
        $res = ShopOrder::byUser($uid, $status, $page, 10);
        $base = url('shop/orders') . ($status !== '' ? '?status=' . rawurlencode($status) : '');
        $pager = \App\Core\View::paginate($res['total'], $res['per_page'], $res['page'], $base);
        $counts = [];
        foreach (array_keys(ShopOrder::STATUS) as $st) {
            $counts[$st] = ShopOrder::countByUserStatus($uid, $st);
        }
        return $this->render('shop/orders', [
            'title' => L('我的订单'),
            'orders' => $res['items'],
            'status' => $status,
            'counts' => $counts,
            'pager' => $pager,
            'cart_count' => ShopCart::count($uid),
        ]);
    }

    public function orderView(int $id): string
    {
        $this->requireLogin();
        $uid = $this->userId();
        ShopService::expireOrders($uid);
        $order = ShopOrder::find($id);
        if (!$order) {
            return $this->render('errors/notice', ['title' => '订单不存在', 'message' => '订单不存在。']);
        }
        $isOwner = (int)$order['user_id'] === $uid;
        $isSeller = (int)$order['seller_id'] === $uid;
        if (!$isOwner && !$isSeller && !Auth::isAdmin()) {
            return $this->render('errors/notice', ['title' => '无权查看', 'message' => '无权查看该订单。']);
        }
        $items = ShopOrder::items($id);
        $refund = Database::fetch('SELECT * FROM ' . Database::table('shop_refunds') . ' WHERE order_id = ? ORDER BY id DESC LIMIT 1', [$id]);
        $shop = (int)$order['shop_id'] > 0 ? ShopShop::find((int)$order['shop_id']) : null;
        $reviewed = [];
        $reviewsByItem = [];
        foreach ($items as $it) {
            if ((int)$it['reviewed'] === 1) {
                $reviewed[(int)$it['id']] = true;
            }
            $rv = ShopReview::findByOrderItem((int)$it['id']);
            if ($rv) {
                $reviewsByItem[(int)$it['id']] = $rv;
            }
        }
        return $this->render('shop/order', [
            'title' => '订单详情',
            'order' => $order,
            'items' => $items,
            'logs' => ShopOrder::logs($id),
            'refund' => $refund,
            'shop' => $shop,
            'is_owner' => $isOwner,
            'is_seller' => $isSeller || Auth::isAdmin(),
            'reviewed' => $reviewed,
            'reviews_by_item' => $reviewsByItem,
            'review_enable' => (int)Settings::get('shop_review_enable', 1) === 1,
            'complaint' => ShopComplaint::latestByOrder($id),
            'service' => $this->serviceInfo(),
            'cart_count' => ShopCart::count($uid),
        ]);
    }

    /* ==================== 收藏 / 评价 / 优惠券 / 地址 ==================== */

    public function favorite(int $id): void
    {
        $this->requireLogin();
        $item = ShopItem::find($id);
        if (!$item) {
            $this->fail('商品不存在');
        }
        $on = ShopItem::toggleFavorite($this->userId(), $id);
        if (Request::isAjax()) {
            $this->success(['favorited' => $on], $on ? '已收藏' : '已取消收藏');
        }
        Session::flash('success', $on ? '已收藏' : '已取消收藏');
        $this->back();
    }

    public function favorites(): string
    {
        $this->requireLogin();
        $uid = $this->userId();
        $rows = Database::fetchAll(
            'SELECT i.*, f.created_at AS fav_at FROM ' . Database::table('shop_favorites') . ' f
             INNER JOIN ' . Database::table('shop_items') . ' i ON i.id = f.item_id
             WHERE f.user_id = ? ORDER BY f.id DESC',
            [$uid]
        );
        return $this->render('shop/favorites', [
            'title' => L('我的收藏'),
            'items' => $rows,
            'cart_count' => ShopCart::count($uid),
        ]);
    }

    public function reviewSave(): void
    {
        $this->requireLogin();
        if ((int)Settings::get('shop_review_enable', 1) !== 1) {
            $this->back('评价功能已关闭');
        }
        $orderItemId = Request::int('order_item_id', 0);
        $orderItem = ShopOrder::findItem($orderItemId);
        if (!$orderItem) {
            $this->back('订单商品不存在');
        }
        $order = ShopOrder::find((int)$orderItem['order_id']);
        if (!$order || (int)$order['user_id'] !== $this->userId()) {
            $this->back('无权评价该订单');
        }
        if ((string)$order['status'] !== 'completed') {
            $this->back('订单完成后才能评价');
        }
        if ((int)$orderItem['reviewed'] === 1 || ShopReview::findByOrderItem($orderItemId)) {
            $this->back('该商品已评价过了');
        }
        $rating = max(1, min(5, Request::int('rating', 5)));
        $content = trim((string)Request::post('content', ''));
        if (mb_strlen($content) > 500) {
            $content = mb_substr($content, 0, 500);
        }
        if ($content === '' && $rating >= 4) {
            $content = '此用户没有填写评价内容';
        }
        $images = array_slice($this->uploadMany('review_files', $this->userId()), 0, 3);
        $user = $this->user();
        ShopReview::create([
            'order_id' => (int)$order['id'],
            'order_item_id' => $orderItemId,
            'item_id' => (int)$orderItem['item_id'],
            'user_id' => $this->userId(),
            'username' => (string)($user['username'] ?? ''),
            'rating' => $rating,
            'content' => $content,
            'images' => $images ? json_encode($images, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            'anonymous' => Request::bool('anonymous') ? 1 : 0,
            'status' => 1,
        ]);
        Database::update('shop_order_items', ['reviewed' => 1], 'id = ?', ['i' => $orderItemId]);
        ShopOrder::addLog((int)$order['id'], 'review', '买家评价了「' . $orderItem['title'] . '」', $this->userId());
        Session::flash('success', '评价已发布');
        $this->back();
    }

    /**
     * 追评（每条评价一次，可带图）
     */
    public function reviewAppend(): void
    {
        $this->requireLogin();
        if ((int)Settings::get('shop_review_enable', 1) !== 1) {
            $this->back('评价功能已关闭');
        }
        $reviewId = Request::int('review_id', 0);
        $content = trim((string)Request::post('append_content', ''));
        $images = array_slice($this->uploadMany('append_files', $this->userId()), 0, 3);
        [$ok, $msg] = ShopReview::append($reviewId, $this->userId(), $content, $images);
        Session::flash($ok ? 'success' : 'error', $msg);
        $this->back();
    }

    public function coupons(): string
    {
        $this->requireLogin();
        $uid = $this->userId();
        $available = ShopCoupon::available();
        $mine = ShopCoupon::mine($uid);
        $claimedCounts = [];
        foreach ($mine as $c) {
            $claimedCounts[(int)$c['coupon_id']] = ($claimedCounts[(int)$c['coupon_id']] ?? 0) + 1;
        }
        return $this->render('shop/coupons', [
            'title' => L('优惠券'),
            'available' => $available,
            'mine' => $mine,
            'claimed_counts' => $claimedCounts,
            'cart_count' => ShopCart::count($uid),
        ]);
    }

    public function couponClaim(int $id): void
    {
        $this->requireLogin();
        [$ok, $msg] = ShopCoupon::claim($id, $this->userId());
        Session::flash($ok ? 'success' : 'error', $msg);
        $this->back();
    }

    /* ==================== 客服 / 投诉 / 平台介入 ==================== */

    public function service(): string
    {
        if (!$this->ensureEnabled()) {
            return $this->render('errors/notice', ['title' => '商城未开启', 'message' => '商城功能已关闭。']);
        }
        $uid = (int)($this->userId()); // 未登录时为 0
        $orders = [];
        if ($uid > 0) {
            $orders = Database::fetchAll(
                'SELECT o.id, o.order_no, o.status, o.shop_id, o.pay_amount, o.created_at, s.name AS shop_name
                 FROM ' . Database::table('shop_orders') . ' o
                 LEFT JOIN ' . Database::table('shop_shops') . ' s ON s.id = o.shop_id
                 WHERE o.user_id = ? ORDER BY o.id DESC LIMIT 50',
                [$uid]
            );
        }
        $selOrder = null;
        $orderParam = Request::int('order', 0);
        if ($orderParam > 0) {
            foreach ($orders as $o) {
                if ((int)$o['id'] === $orderParam) {
                    $selOrder = $o;
                    break;
                }
            }
        }
        $shopParam = Request::int('shop', 0);
        $selShop = $shopParam > 0 ? ShopShop::find($shopParam) : null;
        $itemParam = Request::int('item', 0);
        $selItem = $itemParam > 0 ? ShopItem::find($itemParam) : null;
        if ($selShop === null && $selItem && (int)$selItem['shop_id'] > 0) {
            $selShop = ShopShop::find((int)$selItem['shop_id']);
        }
        return $this->render('shop/service', [
            'title' => '客服 / 投诉',
            'service' => $this->serviceInfo(),
            'orders' => $orders,
            'sel_order' => $selOrder,
            'sel_shop' => $selShop,
            'sel_item' => $selItem,
            'my_complaints' => $uid > 0 ? ShopComplaint::byUser($uid) : [],
            'types' => ShopComplaint::TYPES,
            'status_map' => ShopComplaint::STATUS,
            'logged_in' => $uid > 0,
            'cart_count' => $uid > 0 ? ShopCart::count($uid) : 0,
        ]);
    }

    public function serviceSubmit(): void
    {
        $this->requireLogin();
        $uid = $this->userId();
        if ((int)Settings::get('shop_enable', 1) !== 1) {
            $this->back('商城功能已关闭');
        }
        $orderId = Request::int('order_id', 0);
        $shopId = Request::int('shop_id', 0);
        $itemId = Request::int('item_id', 0);
        $type = (string)Request::post('type', 'other');
        $content = trim((string)Request::post('content', ''));
        $contact = trim((string)Request::post('contact', ''));
        $evidence = array_slice($this->uploadMany('evidence_files', $uid), 0, 3);

        [$ok, $msg] = ShopService::submitComplaint($uid, [
            'type' => $type,
            'content' => $content,
            'contact' => $contact,
            'order_id' => $orderId,
            'shop_id' => $shopId,
            'item_id' => $itemId,
            'evidence' => $evidence,
        ]);
        Session::flash($ok ? 'success' : 'error', $msg);
        if ($ok) {
            \redirect($orderId > 0 ? 'shop/orders/' . $orderId : 'shop/service');
            return;
        }
        $this->back();
    }

    public function addresses(): string
    {
        $this->requireLogin();
        $uid = $this->userId();
        $editId = Request::int('edit', 0);
        $edit = $editId > 0 ? ShopAddress::find($editId) : null;
        if ($edit && (int)$edit['user_id'] !== $uid) {
            $edit = null;
        }
        return $this->render('shop/addresses', [
            'title' => L('收货地址'),
            'addresses' => ShopAddress::byUser($uid),
            'edit' => $edit,
            'cart_count' => ShopCart::count($uid),
        ]);
    }

    public function addressSave(): void
    {
        $this->requireLogin();
        $uid = $this->userId();
        $id = Request::int('id', 0);
        $data = [
            'name' => mb_substr(trim((string)Request::post('name', '')), 0, 60),
            'phone' => mb_substr(trim((string)Request::post('phone', '')), 0, 30),
            'province' => mb_substr(trim((string)Request::post('province', '')), 0, 40),
            'city' => mb_substr(trim((string)Request::post('city', '')), 0, 40),
            'district' => mb_substr(trim((string)Request::post('district', '')), 0, 40),
            'address' => mb_substr(trim((string)Request::post('address', '')), 0, 255),
            'zip' => mb_substr(trim((string)Request::post('zip', '')), 0, 20),
        ];
        if ($data['name'] === '' || $data['phone'] === '' || $data['address'] === '') {
            $this->back('请填写完整的收货人、电话和详细地址');
        }
        $isDefault = Request::bool('is_default') ? 1 : 0;
        if ($id > 0) {
            $a = ShopAddress::find($id);
            if (!$a || (int)$a['user_id'] !== $uid) {
                $this->back('地址不存在');
            }
            ShopAddress::update($id, $data);
            if ($isDefault) {
                ShopAddress::setDefault($uid, $id);
            }
        } else {
            $data['user_id'] = $uid;
            $data['is_default'] = ($isDefault || !ShopAddress::byUser($uid)) ? 1 : 0;
            $id = ShopAddress::create($data);
            if ($data['is_default'] === 1) {
                ShopAddress::setDefault($uid, $id);
            }
        }
        Session::flash('success', '地址已保存');
        \redirect('shop/addresses');
    }

    public function addressDelete(int $id): void
    {
        $this->requireLogin();
        ShopAddress::delete($id, $this->userId());
        Session::flash('success', '地址已删除');
        $this->back();
    }

    public function addressDefault(int $id): void
    {
        $this->requireLogin();
        $a = ShopAddress::find($id);
        if ($a && (int)$a['user_id'] === $this->userId()) {
            ShopAddress::setDefault($this->userId(), $id);
        }
        $this->back();
    }

    /* ==================== 商家中心 ==================== */

    public function seller(): string
    {
        $this->requireLogin();
        $uid = $this->userId();
        $shop = ShopShop::findByUser($uid);
        $stats = ['items' => 0, 'orders' => 0, 'pending' => 0, 'sales' => 0.0];
        $logs = [];
        $withdraws = [];
        if ($shop) {
            $stats['items'] = (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('shop_items') . ' WHERE shop_id = ?', [(int)$shop['id']], 0);
            $stats['orders'] = (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('shop_orders') . ' WHERE shop_id = ?', [(int)$shop['id']], 0);
            $stats['pending'] = (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('shop_orders') . " WHERE shop_id = ? AND status = 'paid'", [(int)$shop['id']], 0);
            $stats['sales'] = (float)Database::value('SELECT COALESCE(SUM(pay_amount),0) FROM ' . Database::table('shop_orders') . " WHERE shop_id = ? AND status IN ('paid','shipped','completed')", [(int)$shop['id']], 0);
            $logs = ShopShop::balanceLogs((int)$shop['id'], 30);
            $withdraws = ShopShop::withdrawsByShop((int)$shop['id'], 20);
        }
        $templates = [];
        if ($shop) {
            $templates = Database::fetchAll('SELECT * FROM ' . Database::table('shop_shipping_templates') . ' WHERE shop_id IN (0, ?) ORDER BY id ASC', [(int)$shop['id']]);
        } else {
            $templates = Database::fetchAll('SELECT * FROM ' . Database::table('shop_shipping_templates') . ' WHERE shop_id = 0 ORDER BY id ASC');
        }
        return $this->render('shop/seller', [
            'title' => L('商家中心'),
            'shop' => $shop,
            'stats' => $stats,
            'logs' => $logs,
            'withdraws' => $withdraws,
            'templates' => $templates,
            'merchant_enable' => (int)Settings::get('shop_merchant_enable', 1) === 1,
            'withdraw_min' => max(0, (float)Settings::get('shop_withdraw_min', 10)),
            'cart_count' => ShopCart::count($uid),
        ]);
    }

    public function sellerReviews(): string
    {
        $this->requireLogin();
        $uid = $this->userId();
        $page = max(1, Request::int('page', 1));
        $res = ShopReview::bySeller($uid, $page, 15);
        $base = url('shop/seller/reviews');
        $pager = \App\Core\View::paginate($res['total'], 15, $page, $base);
        return $this->render('shop/seller_reviews', [
            'title' => L('评价管理'),
            'reviews' => $res['items'],
            'total' => $res['total'],
            'pager' => $pager,
            'cart_count' => ShopCart::count($uid),
        ]);
    }

    public function sellerReply(int $id): void
    {
        $this->requireLogin();
        $r = ShopReview::find($id);
        if (!$r) {
            $this->back('评价不存在');
        }
        $order = ShopOrder::find((int)$r['order_id']);
        if (!$order || ((int)$order['seller_id'] !== $this->userId() && !Auth::isAdmin())) {
            $this->back('无权回复该评价');
        }
        [$ok, $msg] = ShopReview::reply($id, (string)Request::post('reply', ''));
        Session::flash($ok ? 'success' : 'error', $msg);
        $this->back();
    }

    public function sellerApply(): void
    {
        $this->requireLogin();
        if ((int)Settings::get('shop_merchant_enable', 1) !== 1) {
            $this->back('商城未开放商家入驻');
        }
        $uid = $this->userId();
        if (ShopShop::findByUser($uid)) {
            $this->back('你已提交过开店申请');
        }
        $name = trim((string)Request::post('name', ''));
        if ($name === '' || mb_strlen($name) > 100) {
            $this->back('店铺名称不能为空且不超过 100 字');
        }
        $logo = trim((string)Request::post('logo', ''));
        $data = [
            'user_id' => $uid,
            'username' => (string)($this->user()['username'] ?? ''),
            'name' => $name,
            'logo' => mb_substr($logo, 0, 500),
            'description' => mb_substr(trim((string)Request::post('description', '')), 0, 500),
            'contact' => mb_substr(trim((string)Request::post('contact', '')), 0, 120),
            'status' => 0,
            'commission_rate' => -1,
        ];
        ShopShop::create($data);
        Notification::notifyAdmins('shop_merchant', '有新的商家入驻申请', '「' . mb_substr($name, 0, 40) . '」申请开店', admin_url('shop-merchants'), $uid);
        Session::flash('success', '开店申请已提交，等待管理员审核');
        \redirect('shop/seller');
    }

    public function sellerOrders(): string
    {
        $this->requireLogin();
        $uid = $this->userId();
        $shop = ShopShop::findByUser($uid);
        $status = (string)Request::get('status', '');
        if ($status !== '' && !isset(ShopOrder::STATUS[$status])) {
            $status = '';
        }
        $page = max(1, Request::int('page', 1));
        $res = ShopOrder::bySeller($uid, $shop ? (int)$shop['id'] : 0, $status, $page, 15);
        $base = url('shop/seller/orders') . ($status !== '' ? '?status=' . rawurlencode($status) : '');
        $pager = \App\Core\View::paginate($res['total'], $res['per_page'], $res['page'], $base);
        return $this->render('shop/seller_orders', [
            'title' => L('店铺订单'),
            'orders' => $res['items'],
            'status' => $status,
            'pager' => $pager,
            'shop' => $shop,
            'cart_count' => ShopCart::count($uid),
        ]);
    }

    public function sellerShip(int $id): void
    {
        $this->requireLogin();
        $order = ShopOrder::find($id);
        if (!$order) {
            $this->back('订单不存在');
        }
        if ((int)$order['seller_id'] !== $this->userId() && !Auth::isAdmin()) {
            $this->back('无权操作该订单');
        }
        [$ok, $msg] = ShopService::shipOrder(
            $id,
            trim((string)Request::post('tracking_company', '')),
            trim((string)Request::post('tracking_no', '')),
            $this->userId(),
            Auth::isAdmin()
        );
        Session::flash($ok ? 'success' : 'error', $msg);
        $this->back();
    }

    public function sellerWithdraw(): void
    {
        $this->requireLogin();
        [$ok, $msg] = ShopService::applyWithdraw(
            $this->userId(),
            (float)Request::post('amount', 0),
            (string)Request::post('account_type', 'alipay'),
            trim((string)Request::post('account', '')),
            trim((string)Request::post('account_name', ''))
        );
        Session::flash($ok ? 'success' : 'error', $msg);
        $this->back();
    }

    private function logUserAction(string $action, int $id, string $title): void
    {
        try {
            \App\Core\Logger::log('info', '商城：' . $action . ' #' . $id . ' ' . $title . '（用户 #' . $this->userId() . '）');
        } catch (\Throwable $e) {
        }
    }
}
