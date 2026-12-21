<?php

declare(strict_types=1);

namespace App\Admin\Controllers;

use App\Admin\AdminUI;
use App\Admin\BaseAdmin;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Models\ShopOrder;
use App\Services\ShopService;

/**
 * 商城后台：订单 / 退款售后
 */
class ShopOrderController extends BaseAdmin
{
    public function index(): string
    {
        // 惰性回收超时未支付订单
        try {
            ShopService::expireOrders();
        } catch (\Throwable $e) {
        }
        $filters = [
            'status' => (string)Request::get('status', ''),
            'kw' => (string)Request::get('kw', ''),
            'shop_id' => (string)Request::get('shop_id', ''),
        ];
        $page = max(1, Request::int('page', 1));
        $p = ShopOrder::adminList([
            'status' => $filters['status'],
            'kw' => $filters['kw'],
            'shop_id' => $filters['shop_id'],
            'page' => $page,
            'per_page' => 20,
        ]);
        $statusOpts = ['' => '全部状态'];
        foreach (ShopOrder::STATUS as $k => $v) {
            $statusOpts[$k] = $v;
        }
        $colorMap = [
            'pending' => 'orange', 'paid' => 'blue', 'shipped' => 'blue', 'completed' => 'green',
            'cancelled' => 'gray', 'refunding' => 'red', 'refunded' => 'red',
        ];
        $html = AdminUI::filter([
            'action' => admin_url('shop-orders'),
            'fields' => [
                ['name' => 'status', 'label' => '全部状态', 'type' => 'select', 'options' => $statusOpts, 'value' => $filters['status']],
                ['name' => 'kw', 'label' => '订单号 / 收货人 / 手机 / 运单号', 'value' => $filters['kw']],
            ],
        ]);
        $exportQuery = http_build_query(array_filter($filters, static fn($v) => $v !== '' && $v !== '0'));
        $html .= '<div class="adm-toolbar"><div class="flex gap-8 items-center">'
            . '<a class="adm-btn" href="' . h(admin_url('shop-orders/export' . ($exportQuery !== '' ? '?' . $exportQuery : ''))) . '">' . L('导出 CSV') . '</a>'
            . '</div></div>';
        $html .= AdminUI::table([
            'primary' => 'id',
            'rows' => $p['items'],
            'columns' => [
                ['key' => 'order_no', 'label' => '订单号', 'width' => '180px', 'render' => fn($r) => '<a href="' . h(admin_url('shop-orders/view/' . (int)$r['id'])) . '"><b>' . h((string)$r['order_no']) . '</b></a>'],
                ['key' => 'buyer_name', 'label' => '买家 / 收货人', 'width' => '150px', 'render' => fn($r) => h((string)($r['buyer_name'] ?? '')) . '<div class="adm-form-tip" style="margin:0">' . h((string)$r['contact_name']) . ' ' . h((string)$r['contact_phone']) . '</div>'],
                ['key' => 'shop_name', 'label' => '店铺', 'width' => '120px', 'render' => fn($r) => (int)$r['shop_id'] === 0 ? '平台自营' : h((string)($r['shop_name'] ?? ('#' . $r['shop_id'])))],
                ['key' => 'pay_amount', 'label' => '实付', 'width' => '100px', 'render' => fn($r) => money((float)$r['pay_amount'])],
                ['key' => 'status', 'label' => '状态', 'width' => '90px', 'render' => function ($r) use ($colorMap) {
                    return '<span class="adm-tag ' . ($colorMap[$r['status']] ?? 'gray') . '">' . h(ShopOrder::statusName((string)$r['status'])) . '</span>';
                }],
                ['key' => 'created_at', 'label' => '下单时间', 'width' => '140px', 'render' => fn($r) => format_date($r['created_at'])],
            ],
            'actions' => [
                ['label' => '查看 / 处理', 'url' => admin_url('shop-orders/view/{id}')],
            ],
        ]);
        $html .= '<div class="adm-pager">' . \App\Core\View::paginate($p['total'], $p['per_page'], $p['page'], $this->baseUrl('shop-orders', array_filter($filters, fn($v) => $v !== ''))) . '</div>';
        return $this->pageView('订单管理（共 ' . $p['total'] . ' 单）', 'shop_orders', $html);
    }

    public function view(int $id): string
    {
        $order = ShopOrder::find($id);
        if (!$order) {
            return $this->pageView('订单不存在', 'shop_orders', '<div class="adm-alert error">订单不存在</div>');
        }
        $items = ShopOrder::items($id);
        $logs = ShopOrder::logs($id);
        $shop = (int)$order['shop_id'] > 0 ? Database::fetch('SELECT * FROM ' . Database::table('shop_shops') . ' WHERE id = ?', [(int)$order['shop_id']]) : null;
        $buyer = Database::fetch('SELECT id,username,nickname FROM ' . Database::table('users') . ' WHERE id = ?', [(int)$order['user_id']]);
        $refunds = Database::fetchAll('SELECT * FROM ' . Database::table('shop_refunds') . ' WHERE order_id = ? ORDER BY id DESC', [$id]);

        $html = '<div class="adm-panel"><div class="adm-panel-head">订单信息</div><div class="adm-panel-body">'
            . '<table class="adm-table"><tbody>'
            . '<tr><th style="width:140px">订单号</th><td>' . h((string)$order['order_no']) . '</td><th style="width:140px">状态</th><td>' . h(ShopOrder::statusName((string)$order['status'])) . '</td></tr>'
            . '<tr><th>买家</th><td>' . h((string)($buyer['username'] ?? ('#' . $order['user_id']))) . '</td><th>店铺</th><td>' . ((int)$order['shop_id'] === 0 ? '平台自营' : h((string)($shop['name'] ?? ('#' . $order['shop_id'])))) . '</td></tr>'
            . '<tr><th>收货人</th><td>' . h((string)$order['contact_name']) . ' ' . h((string)$order['contact_phone']) . '</td><th>支付方式</th><td>' . h((string)($order['payment_method'] ?: '-')) . ' ' . h((string)($order['pay_trade_no'] ?: '')) . '</td></tr>'
            . '<tr><th>收货地址</th><td colspan="3">' . h((string)$order['address_text']) . '</td></tr>'
            . '<tr><th>商品金额</th><td>' . money((float)$order['goods_amount']) . '</td><th>运费</th><td>' . money((float)$order['shipping_fee']) . '</td></tr>'
            . '<tr><th>优惠券减免</th><td>' . money((float)$order['discount_amount']) . '</td><th>实付金额</th><td><b style="color:#c0392b">' . money((float)$order['pay_amount']) . '</b></td></tr>'
            . '<tr><th>下单时间</th><td>' . format_date($order['created_at']) . '</td><th>' . ((string)$order['status'] === 'pending' && !empty($order['expire_at']) ? '支付截止' : '更新时间') . '</th><td>'
            . ((string)$order['status'] === 'pending' && !empty($order['expire_at']) ? h(format_date((string)$order['expire_at'])) : h(format_date((string)$order['updated_at']))) . '</td></tr>'
            . '<tr><th>买家备注</th><td colspan="3">' . h((string)($order['remark'] ?: '-')) . '</td></tr>'
            . '<tr><th>物流</th><td colspan="3">' . h((string)(trim((string)$order['tracking_company'] . ' ' . (string)$order['tracking_no']) ?: '未发货')) . '</td></tr>'
            . '</tbody></table></div></div>';

        // 操作区
        $ops = '';
        if ((string)$order['status'] === 'paid') {
            $ops .= AdminUI::form([
                'action' => admin_url('shop-orders/ship/' . $id),
                'data' => $order,
                'submit' => '确认发货',
                'fields' => [
                    ['name' => 'tracking_company', 'label' => '物流公司', 'placeholder' => '如：顺丰速运'],
                    ['name' => 'tracking_no', 'label' => '运单号'],
                ],
            ]);
        }
        $btn = '';
        if (in_array((string)$order['status'], ['pending', 'paid'], true)) {
            $btn .= '<form method="post" action="' . h(admin_url('shop-orders/cancel/' . $id)) . '" style="display:inline" data-confirm="确定取消该订单？已付款订单会自动退回余额。">' . csrf_field()
                . '<button class="adm-btn danger" type="submit">取消订单</button></form> ';
        }
        if ((string)$order['status'] === 'shipped') {
            $btn .= '<form method="post" action="' . h(admin_url('shop-orders/complete/' . $id)) . '" style="display:inline" data-confirm="确认买家已收货？货款在付款时已结算给商家，这里只完成订单。">' . csrf_field()
                . '<button class="adm-btn primary" type="submit">确认收货</button></form> ';
        }
        if ($btn !== '') {
            $ops .= '<div class="adm-panel" style="margin-top:16px"><div class="adm-panel-head">订单操作</div><div class="adm-panel-body">' . $btn . '</div></div>';
        }
        if ($ops !== '') {
            $html .= $ops;
        }

        // 商品明细
        $rows = [];
        foreach ($items as $it) {
            $rows[] = [
                'id' => $it['id'],
                'title' => $it['title'] . ((string)$it['sku_name'] !== '' ? '（' . $it['sku_name'] . '）' : ''),
                'price' => $it['price'],
                'quantity' => $it['quantity'],
                'subtotal' => $it['subtotal'],
                'reviewed' => $it['reviewed'],
            ];
        }
        $html .= '<div class="adm-panel" style="margin-top:16px"><div class="adm-panel-head">商品明细</div><div class="adm-panel-body tight">'
            . AdminUI::table([
                'primary' => 'id',
                'rows' => $rows,
                'columns' => [
                    ['key' => 'title', 'label' => '商品'],
                    ['key' => 'price', 'label' => '单价', 'width' => '100px', 'render' => fn($r) => money((float)$r['price'])],
                    ['key' => 'quantity', 'label' => '数量', 'width' => '80px'],
                    ['key' => 'subtotal', 'label' => '小计', 'width' => '110px', 'render' => fn($r) => money((float)$r['subtotal'])],
                    ['key' => 'reviewed', 'label' => '已评价', 'width' => '80px', 'render' => fn($r) => (int)$r['reviewed'] === 1 ? '是' : '否'],
                ],
            ]) . '</div></div>';

        if ($refunds) {
            $rrows = [];
            foreach ($refunds as $r) {
                $rrows[] = [
                    'id' => $r['id'], 'type' => (string)$r['type'] === 'return' ? '退货退款' : '仅退款',
                    'amount' => $r['amount'], 'reason' => $r['reason'], 'description' => $r['description'],
                    'status' => ['待处理', '已退款', '已拒绝', '已撤销'][(int)$r['status']] ?? '',
                    'created_at' => $r['created_at'],
                ];
            }
            $html .= '<div class="adm-panel" style="margin-top:16px"><div class="adm-panel-head">售后记录</div><div class="adm-panel-body tight">'
                . AdminUI::table([
                    'primary' => 'id',
                    'rows' => $rrows,
                    'columns' => [
                        ['key' => 'id', 'label' => 'ID', 'width' => '56px'],
                        ['key' => 'type', 'label' => '类型', 'width' => '90px'],
                        ['key' => 'amount', 'label' => '退款金额', 'width' => '100px', 'render' => fn($r) => money((float)$r['amount'])],
                        ['key' => 'reason', 'label' => '原因'],
                        ['key' => 'description', 'label' => '说明'],
                        ['key' => 'status', 'label' => '状态', 'width' => '90px'],
                        ['key' => 'created_at', 'label' => '时间', 'width' => '140px', 'render' => fn($r) => format_date($r['created_at'])],
                    ],
                ]) . '</div></div>';
        }

        // 关联投诉 / 平台介入
        $complaints = Database::fetchAll(
            'SELECT * FROM ' . Database::table('shop_complaints') . ' WHERE order_id = ? ORDER BY id DESC',
            [$id]
        );
        if ($complaints) {
            $crows = [];
            foreach ($complaints as $cc) {
                $crows[] = [
                    'id' => $cc['id'],
                    'title' => $cc['title'],
                    'content' => mb_substr((string)$cc['content'], 0, 60),
                    'status' => \App\Models\ShopComplaint::statusName((int)$cc['status']),
                    'created_at' => $cc['created_at'],
                ];
            }
            $html .= '<div class="adm-panel" style="margin-top:16px"><div class="adm-panel-head">投诉 / 平台介入</div><div class="adm-panel-body tight">'
                . AdminUI::table([
                    'primary' => 'id',
                    'rows' => $crows,
                    'columns' => [
                        ['key' => 'id', 'label' => 'ID', 'width' => '56px'],
                        ['key' => 'title', 'label' => '投诉', 'render' => fn($r) => '<a href="' . h(admin_url('shop-complaints/view/' . (int)$r['id'])) . '">' . h((string)$r['title']) . '</a><div class="adm-form-tip" style="margin:0">' . h((string)$r['content']) . '</div>'],
                        ['key' => 'status', 'label' => '状态', 'width' => '90px'],
                        ['key' => 'created_at', 'label' => '时间', 'width' => '140px', 'render' => fn($r) => format_date($r['created_at'])],
                    ],
                ]) . '</div></div>';
        }

        // 日志
        $lrows = [];
        foreach ($logs as $l) {
            $lrows[] = ['action' => $l['action'], 'note' => $l['note'], 'created_at' => $l['created_at']];
        }
        $html .= '<div class="adm-panel" style="margin-top:16px"><div class="adm-panel-head">订单日志</div><div class="adm-panel-body tight">'
            . AdminUI::table([
                'primary' => 'action',
                'rows' => $lrows,
                'columns' => [
                    ['key' => 'created_at', 'label' => '时间', 'width' => '160px', 'render' => fn($r) => format_date($r['created_at'])],
                    ['key' => 'action', 'label' => '动作', 'width' => '120px'],
                    ['key' => 'note', 'label' => '说明'],
                ],
            ]) . '</div></div>';

        // 物流轨迹（有运单号时展示）
        if (trim((string)$order['tracking_no']) !== '') {
            $html .= '<div class="adm-panel" style="margin-top:16px"><div class="adm-panel-head">物流轨迹'
                . ' <button type="button" class="adm-btn" id="adm-logi-btn" data-url="' . h(admin_url('shop-orders/logistics/' . $id)) . '" style="margin-left:8px">查看物流轨迹</button>'
                . '</div><div class="adm-panel-body"><div id="adm-logi-box" style="font-size:13px;color:#606266" hidden></div></div></div>';
        }

        $html .= '<script>
(function(){
  var btn=document.getElementById("adm-logi-btn");
  if(!btn) return;
  var box=document.getElementById("adm-logi-box");
  function esc(s){return String(s==null?"":s).replace(/[&<>"\']/g,function(c){return {"&":"&amp;","<":"&lt;",">":"&gt;","\\"":"&quot;","\'":"&#39;"}[c];});}
  btn.addEventListener("click",function(){
    if(btn.getAttribute("data-loaded")==="1"){box.hidden=!box.hidden;return;}
    box.hidden=false;box.textContent="正在查询物流轨迹...";
    fetch(btn.getAttribute("data-url"),{headers:{"X-Requested-With":"XMLHttpRequest"}}).then(function(r){return r.json();}).then(function(res){
      btn.setAttribute("data-loaded","1");
      if(!res||!res.ok){box.textContent=(res&&res.msg)||"暂无物流信息";return;}
      var d=res.data||{};
      if(!d.list||!d.list.length){box.textContent=res.msg||"暂无物流信息";return;}
      var h="";
      d.list.forEach(function(it){h+="<div style=\\"padding:6px 0;border-bottom:1px dashed #eee\\"><div>"+esc(it.context)+"</div><div style=\\"color:#909399;font-size:12px\\">"+esc(it.time)+"</div></div>";});
      box.innerHTML=h;
    }).catch(function(){box.textContent="物流查询失败，请稍后再试";});
  });
})();
</script>';

        return $this->pageView('订单详情 #' . $order['order_no'], 'shop_orders', $html, [
            ['label' => '打印发货单', 'url' => admin_url('shop-orders/print/' . $id)],
            ['label' => '返回订单列表', 'url' => admin_url('shop-orders')],
        ]);
    }

    public function ship(int $id): void
    {
        [$ok, $msg] = ShopService::shipOrder(
            $id,
            trim((string)Request::post('tracking_company', '')),
            trim((string)Request::post('tracking_no', '')),
            (int)(Auth::id() ?? 0),
            true
        );
        if ($ok) {
            $this->log('订单发货', '订单 #' . $id);
        }
        $this->back($msg, $ok ? 'success' : 'error');
    }

    public function cancel(int $id): void
    {
        [$ok, $msg] = ShopService::cancelOrder($id, (int)(Auth::id() ?? 0), true, '管理员取消订单');
        if ($ok) {
            $this->log('取消订单', '订单 #' . $id);
        }
        $this->back($msg, $ok ? 'success' : 'error');
    }

    public function complete(int $id): void
    {
        [$ok, $msg] = ShopService::completeOrder($id, (int)(Auth::id() ?? 0), true);
        if ($ok) {
            $this->log('确认收货', '订单 #' . $id);
        }
        $this->back($msg, $ok ? 'success' : 'error');
    }

    public function refunds(): string
    {
        $status = (string)Request::get('status', '');
        $where = '1=1';
        $params = [];
        if ($status !== '' && in_array($status, ['0', '1', '2', '3'], true)) {
            $where .= ' AND r.status = ?';
            $params[] = (int)$status;
        }
        $rows = Database::fetchAll(
            'SELECT r.*, o.order_no, o.pay_amount, o.status AS order_status, u.username AS buyer_name, s.name AS shop_name
             FROM ' . Database::table('shop_refunds') . ' r
             LEFT JOIN ' . Database::table('shop_orders') . ' o ON o.id = r.order_id
             LEFT JOIN ' . Database::table('users') . ' u ON u.id = r.user_id
             LEFT JOIN ' . Database::table('shop_shops') . ' s ON s.id = r.shop_id
             WHERE ' . $where . ' ORDER BY r.status ASC, r.id DESC LIMIT 200',
            $params
        );
        $map = [0 => ['待处理', 'orange'], 1 => ['已退款', 'green'], 2 => ['已拒绝', 'red'], 3 => ['已撤销', 'gray']];
        $tabs = '<div class="adm-toolbar"><div class="flex gap-8 items-center">'
            . '<a class="adm-btn' . ($status === '' ? ' primary' : '') . '" href="' . h(admin_url('shop-refunds')) . '">全部</a>'
            . '<a class="adm-btn' . ($status === '0' ? ' primary' : '') . '" href="' . h(admin_url('shop-refunds?status=0')) . '">待处理</a>'
            . '<a class="adm-btn' . ($status === '1' ? ' primary' : '') . '" href="' . h(admin_url('shop-refunds?status=1')) . '">已退款</a>'
            . '<a class="adm-btn' . ($status === '2' ? ' primary' : '') . '" href="' . h(admin_url('shop-refunds?status=2')) . '">已拒绝</a>'
            . '</div></div>';
        $html = '<div class="adm-alert info">买家申请退款后状态为待处理；同意后自动把退款金额退回买家站内余额并恢复库存、扣回销量（已完成订单会同步扣回商家结算）。</div>'
            . $tabs
            . AdminUI::table([
                'primary' => 'id',
                'rows' => $rows,
                'columns' => [
                    ['key' => 'id', 'label' => 'ID', 'width' => '56px'],
                    ['key' => 'order_no', 'label' => '订单号', 'width' => '170px', 'render' => fn($r) => '<a href="' . h(admin_url('shop-orders/view/' . (int)$r['order_id'])) . '">' . h((string)($r['order_no'] ?? ('#' . $r['order_id']))) . '</a>'],
                    ['key' => 'buyer_name', 'label' => '买家', 'width' => '100px'],
                    ['key' => 'shop_name', 'label' => '店铺', 'width' => '110px', 'render' => fn($r) => (int)$r['shop_id'] === 0 ? '平台自营' : h((string)($r['shop_name'] ?? '-'))],
                    ['key' => 'type', 'label' => '类型', 'width' => '86px', 'render' => fn($r) => (string)$r['type'] === 'return' ? '退货退款' : '仅退款'],
                    ['key' => 'amount', 'label' => '金额', 'width' => '96px', 'render' => fn($r) => money((float)$r['amount'])],
                    ['key' => 'reason', 'label' => '原因 / 说明', 'render' => fn($r) => h((string)$r['reason']) . ((string)$r['description'] !== '' ? '<div class="adm-form-tip" style="margin:0">' . h(str_cut((string)$r['description'], 40)) . '</div>' : '')],
                    ['key' => 'status', 'label' => '状态', 'width' => '86px', 'render' => function ($r) use ($map) {
                        [$t, $c] = $map[(int)$r['status']] ?? ['', 'gray'];
                        return '<span class="adm-tag ' . $c . '">' . $t . '</span>';
                    }],
                    ['key' => 'created_at', 'label' => '申请时间', 'width' => '130px', 'render' => fn($r) => format_date($r['created_at'])],
                ],
                'actions' => [
                    ['label' => '同意退款', 'url' => admin_url('shop-refunds/handle/{id}/approve'), 'type' => 'post', 'confirm' => '确认同意退款？款项将退回买家余额。', 'show' => fn($r) => (int)$r['status'] === 0],
                    ['label' => '拒绝', 'url' => admin_url('shop-refunds/handle/{id}/reject'), 'type' => 'post', 'class' => 'danger', 'confirm' => '确定拒绝该退款申请？', 'show' => fn($r) => (int)$r['status'] === 0],
                ],
            ]);
        return $this->pageView('退款 / 售后', 'shop_refunds', $html);
    }

    public function logistics(int $id): void
    {
        $order = ShopOrder::find($id);
        if (!$order) {
            Response::fail('订单不存在');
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

    public function export(): void
    {
        $filters = [
            'status' => (string)Request::get('status', ''),
            'kw' => (string)Request::get('kw', ''),
            'shop_id' => (string)Request::get('shop_id', ''),
        ];
        $rows = ShopOrder::adminExport($filters, 5000);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="shop-orders-' . date('Ymd-His') . '.csv"');
        header('X-Content-Type-Options: nosniff');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['订单号', '下单时间', '状态', '买家', '店铺', '商品明细', '收货人', '手机号', '收货地址', '商品金额', '运费', '优惠券减免', '实付金额', '支付方式', '物流公司', '物流单号', '买家备注'], ',', '"', '');
        foreach ($rows as $r) {
            fputcsv($out, [
                (string)$r['order_no'],
                (string)$r['created_at'],
                ShopOrder::statusName((string)$r['status']),
                (string)($r['buyer_name'] ?? ''),
                (int)$r['shop_id'] === 0 ? '平台自营' : (string)($r['shop_name'] ?? ''),
                (string)($r['items_text'] ?? ''),
                (string)$r['contact_name'],
                (string)$r['contact_phone'],
                (string)$r['address_text'],
                number_format((float)$r['goods_amount'], 2, '.', ''),
                number_format((float)$r['shipping_fee'], 2, '.', ''),
                number_format((float)$r['discount_amount'], 2, '.', ''),
                number_format((float)$r['pay_amount'], 2, '.', ''),
                (string)$r['payment_method'],
                (string)$r['tracking_company'],
                (string)$r['tracking_no'],
                (string)$r['remark'],
            ], ',', '"', '');
        }
        fclose($out);
        exit;
    }

    public function printOrder(int $id): void
    {
        $order = ShopOrder::find($id);
        header('Content-Type: text/html; charset=utf-8');
        if (!$order) {
            http_response_code(404);
            echo '订单不存在';
            exit;
        }
        $items = ShopOrder::items($id);
        $shop = (int)$order['shop_id'] > 0
            ? Database::fetch('SELECT * FROM ' . Database::table('shop_shops') . ' WHERE id = ?', [(int)$order['shop_id']])
            : null;
        $buyer = Database::fetch('SELECT username,nickname FROM ' . Database::table('users') . ' WHERE id = ?', [(int)$order['user_id']]);
        $shopName = $shop ? (string)$shop['name'] : '平台自营';
        $buyerName = (string)($buyer['username'] ?? ('#' . $order['user_id']));
        $rowsHtml = '';
        $i = 0;
        foreach ($items as $it) {
            $i++;
            $rowsHtml .= '<tr><td>' . $i . '</td><td>' . h((string)$it['title']) . ((string)$it['sku_name'] !== '' ? '<div class="spec">' . h((string)$it['sku_name']) . '</div>' : '') . '</td>'
                . '<td class="num">' . money((float)$it['price']) . '</td><td class="num">' . (int)$it['quantity'] . '</td><td class="num">' . money((float)$it['subtotal']) . '</td></tr>';
        }
        echo '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><title>发货单 ' . h((string)$order['order_no']) . '</title>'
            . '<style>'
            . 'body{font-family:"Microsoft YaHei",Arial,sans-serif;color:#222;margin:0;padding:24px;background:#f5f6f8}'
            . '.sheet{max-width:800px;margin:0 auto;background:#fff;padding:28px 32px;border:1px solid #ddd}'
            . 'h1{font-size:22px;margin:0 0 4px;text-align:center;letter-spacing:4px}'
            . '.sub{text-align:center;color:#888;font-size:12px;margin-bottom:18px}'
            . '.meta{display:grid;grid-template-columns:1fr 1fr;gap:6px 24px;font-size:13px;margin-bottom:16px}'
            . '.meta div span{color:#888;display:inline-block;min-width:64px}'
            . 'table{width:100%;border-collapse:collapse;font-size:13px;margin:10px 0}'
            . 'th,td{border:1px solid #bbb;padding:7px 8px;text-align:left;vertical-align:top}'
            . 'th{background:#f0f2f5}'
            . '.num{text-align:right;white-space:nowrap}'
            . '.spec{color:#888;font-size:12px}'
            . '.totals{font-size:13px;text-align:right;line-height:1.9}'
            . '.foot{display:flex;justify-content:space-between;margin-top:28px;font-size:13px;color:#444}'
            . '.bar{max-width:800px;margin:0 auto 14px;text-align:right}'
            . '.bar button{padding:8px 20px;border:0;border-radius:4px;background:#2563eb;color:#fff;cursor:pointer;font-size:14px}'
            . '.bar a{color:#666;margin-left:12px;font-size:13px}'
            . '@media print{body{background:#fff;padding:0}.bar{display:none}.sheet{border:0;padding:0}}'
            . '</style></head><body>'
            . '<div class="bar"><button onclick="window.print()">打印发货单</button><a href="javascript:window.close()">关闭</a></div>'
            . '<div class="sheet">'
            . '<h1>发 货 单</h1><div class="sub">打印时间：' . h(date('Y-m-d H:i:s')) . '</div>'
            . '<div class="meta">'
            . '<div><span>订单号：</span>' . h((string)$order['order_no']) . '</div>'
            . '<div><span>下单时间：</span>' . h(format_date((string)$order['created_at'])) . '</div>'
            . '<div><span>店铺：</span>' . h($shopName) . '</div>'
            . '<div><span>买家：</span>' . h($buyerName) . '</div>'
            . '<div><span>收货人：</span>' . h((string)$order['contact_name']) . ' ' . h((string)$order['contact_phone']) . '</div>'
            . '<div><span>支付方式：</span>' . h((string)($order['payment_method'] ?: '-')) . '</div>'
            . '<div style="grid-column:1/-1"><span>收货地址：</span>' . h((string)$order['address_text']) . '</div>'
            . '<div style="grid-column:1/-1"><span>买家备注：</span>' . h((string)($order['remark'] ?: '-')) . '</div>'
            . '</div>'
            . '<table><thead><tr><th style="width:42px">序号</th><th>商品</th><th style="width:96px">单价</th><th style="width:60px">数量</th><th style="width:100px">小计</th></tr></thead><tbody>'
            . ($rowsHtml !== '' ? $rowsHtml : '<tr><td colspan="5" style="text-align:center">无商品</td></tr>')
            . '</tbody></table>'
            . '<div class="totals">商品金额：' . money((float)$order['goods_amount']) . '　运费：' . money((float)$order['shipping_fee'])
            . '　优惠券：- ' . money((float)$order['discount_amount']) . '<br><strong>实付金额：' . money((float)$order['pay_amount']) . '</strong></div>'
            . '<div class="foot"><div>物流公司：' . h((string)($order['tracking_company'] ?: '____________')) . '</div><div>运单号：' . h((string)($order['tracking_no'] ?: '______________')) . '</div></div>'
            . '<div class="foot"><div>发货人签字：____________</div><div>发货日期：____________</div></div>'
            . '</div></body></html>';
        exit;
    }

    public function refundHandle(int $id, string $act): void
    {
        $note = trim((string)Request::post('note', ''));
        if ($note === '') {
            $note = $act === 'approve' ? '管理员同意退款' : '管理员拒绝退款';
        }
        [$ok, $msg] = ShopService::handleRefund($id, $act, $note, (int)(Auth::id() ?? 0));
        if ($ok) {
            $this->log('处理退款申请', 'ID:' . $id . ' ' . $act);
        }
        $this->back($msg, $ok ? 'success' : 'error');
    }
}
