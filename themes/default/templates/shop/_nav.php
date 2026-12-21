<?php
/**
 * 商城二级导航
 * 变量：$active 当前栏目键、$cart_count 购物车数量、$can_post 是否可发布商品
 */
$active = (string)($active ?? '');
$cartCount = (int)($cart_count ?? 0);
$imUnread = 0;
if (\App\Core\Auth::check()) {
    $imUnread = \App\Models\ShopIm::unreadTotal((int)\App\Core\Auth::id());
}
$navItems = [
    'index' => ['label' => L('商城首页'), 'url' => url('shops')],
    'cart' => ['label' => L('购物车'), 'url' => url('shop/cart'), 'badge' => $cartCount],
    'orders' => ['label' => L('我的订单'), 'url' => url('shop/orders')],
    'my_items' => ['label' => L('我的商品'), 'url' => url('shop/my-items')],
    'favorites' => ['label' => L('我的收藏'), 'url' => url('shop/favorites')],
    'coupons' => ['label' => L('优惠券'), 'url' => url('shop/coupons')],
    'addresses' => ['label' => L('收货地址'), 'url' => url('shop/addresses')],
    'im' => ['label' => L('消息'), 'url' => url('shop/messages'), 'badge' => $imUnread],
    'service' => ['label' => L('客服 / 投诉'), 'url' => url('shop/service')],
    'seller' => ['label' => L('商家中心'), 'url' => url('shop/seller')],
];
?>
<div class="cb-shop-nav">
  <div class="cb-shop-nav__links">
    <?php foreach ($navItems as $key => $nav): ?>
      <a class="cb-shop-nav__item<?= $active === $key ? ' on' : '' ?>" href="<?= h($nav['url']) ?>">
        <?= h($nav['label']) ?><?php if (!empty($nav['badge'])): ?><span class="cb-shop-nav__badge"><?= (int)$nav['badge'] ?></span><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </div>
  <?php if (!empty($can_post)): ?>
    <a class="cb-btn cb-btn-newthread sm" href="<?= h(url('shop/create')) ?>"><?= L('发布商品') ?></a>
  <?php endif; ?>
</div>
