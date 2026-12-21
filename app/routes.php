<?php
/**
 * 前台路由
 */

declare(strict_types=1);

use App\Core\Router;

Router::get('/', \App\Controllers\HomeController::class . '@index');
// 导读：独立的帖子流地址，首页设置为板块时仍可访问
Router::get('/guide', \App\Controllers\HomeController::class . '@guide');

// 界面语言切换（只切换界面名词，不影响帖子内容）
Router::get('/lang/{code}', \App\Controllers\HomeController::class . '@switchLang');
// 前台布局切换（双栏 / 单栏 / 三栏），需后台允许用户自定义
Router::get('/layout/{layout}', \App\Controllers\HomeController::class . '@switchLayout');
// 授权证书（自动识别当前站点域名为被授权方）
Router::get('/license', \App\Controllers\HomeController::class . '@license');
// 小黑屋：展示封禁 / 禁言记录
Router::get('/jail', \App\Controllers\HomeController::class . '@jail');

// 认证
Router::get('/login', \App\Controllers\AuthController::class . '@loginForm');
Router::post('/login', \App\Controllers\AuthController::class . '@login', ['csrf']);
Router::get('/register', \App\Controllers\AuthController::class . '@registerForm');
Router::post('/register', \App\Controllers\AuthController::class . '@register', ['csrf']);
Router::get('/forgot', \App\Controllers\AuthController::class . '@forgotForm');
Router::post('/forgot', \App\Controllers\AuthController::class . '@sendReset', ['csrf']);
Router::get('/reset', \App\Controllers\AuthController::class . '@resetForm');
Router::post('/reset', \App\Controllers\AuthController::class . '@reset', ['csrf']);
Router::get('/verify', \App\Controllers\AuthController::class . '@verify');
Router::any('/logout', \App\Controllers\AuthController::class . '@logout');
Router::get('/captcha', \App\Controllers\AuthController::class . '@captcha');

// 圈子
Router::get('/circles', \App\Controllers\CircleController::class . '@index');
Router::get('/circle/create', \App\Controllers\CircleController::class . '@createForm', ['auth']);
Router::post('/circle/create', \App\Controllers\CircleController::class . '@store', ['auth', 'csrf']);
Router::get('/circle/{id}', \App\Controllers\CircleController::class . '@view');
Router::post('/circle/{id}/join', \App\Controllers\CircleController::class . '@join', ['auth', 'csrf']);
Router::post('/circle/{id}/leave', \App\Controllers\CircleController::class . '@leave', ['auth', 'csrf']);
// 圈子管理中心
Router::get('/circle/{id}/manage', \App\Controllers\CircleController::class . '@manage', ['auth']);
Router::post('/circle/{id}/manage/profile', \App\Controllers\CircleController::class . '@manageProfile', ['auth', 'csrf']);
Router::post('/circle/{id}/manage/member/role', \App\Controllers\CircleController::class . '@memberRole', ['auth', 'csrf']);
Router::post('/circle/{id}/manage/member/remove', \App\Controllers\CircleController::class . '@removeMember', ['auth', 'csrf']);
Router::post('/circle/{id}/manage/member/transfer', \App\Controllers\CircleController::class . '@transferOwner', ['auth', 'csrf']);
Router::post('/circle/{id}/manage/request/approve', \App\Controllers\CircleController::class . '@approveRequest', ['auth', 'csrf']);
Router::post('/circle/{id}/manage/request/reject', \App\Controllers\CircleController::class . '@rejectRequest', ['auth', 'csrf']);
Router::post('/circle/{id}/manage/thread', \App\Controllers\CircleController::class . '@manageThread', ['auth', 'csrf']);
// 兼容旧链接
Router::post('/circle/{id}/update', \App\Controllers\CircleController::class . '@manageProfile', ['auth', 'csrf']);
Router::post('/circle/{id}/member/remove', \App\Controllers\CircleController::class . '@removeMember', ['auth', 'csrf']);
Router::post('/circle/{id}/dissolve', \App\Controllers\CircleController::class . '@dissolve', ['auth', 'csrf']);
Router::get('/circle/{id}/post', \App\Controllers\CircleController::class . '@postForm', ['auth']);
Router::post('/circle/{id}/post', \App\Controllers\CircleController::class . '@storePost', ['auth', 'csrf']);

// 博客
Router::get('/blog', \App\Controllers\BlogController::class . '@index');
Router::get('/blog/my', \App\Controllers\BlogController::class . '@my', ['auth']);
Router::get('/blog/create', \App\Controllers\BlogController::class . '@createForm', ['auth']);
Router::post('/blog/create', \App\Controllers\BlogController::class . '@store', ['auth', 'csrf']);
Router::get('/blog/{id}/edit', \App\Controllers\BlogController::class . '@editForm', ['auth']);
Router::post('/blog/{id}/edit', \App\Controllers\BlogController::class . '@update', ['auth', 'csrf']);
Router::post('/blog/{id}/delete', \App\Controllers\BlogController::class . '@destroy', ['auth', 'csrf']);
Router::get('/blog/{id}', \App\Controllers\BlogController::class . '@view');

// 商城
Router::get('/shops', \App\Controllers\ShopController::class . '@index');
Router::get('/shop/create', \App\Controllers\ShopController::class . '@createForm', ['auth']);
Router::post('/shop/create', \App\Controllers\ShopController::class . '@store', ['auth', 'csrf']);
Router::get('/shop/my-items', \App\Controllers\ShopController::class . '@myItems', ['auth']);
Router::get('/shop/cart', \App\Controllers\ShopController::class . '@cart', ['auth']);
Router::post('/shop/cart/add', \App\Controllers\ShopController::class . '@cartAdd', ['auth', 'csrf']);
Router::post('/shop/cart/update', \App\Controllers\ShopController::class . '@cartUpdate', ['auth', 'csrf']);
Router::post('/shop/cart/remove', \App\Controllers\ShopController::class . '@cartRemove', ['auth', 'csrf']);
Router::get('/shop/orders', \App\Controllers\ShopController::class . '@orders', ['auth']);
Router::get('/shop/orders/{id}', \App\Controllers\ShopController::class . '@orderView', ['auth']);
Router::get('/shop/logistics/{id}', \App\Controllers\ShopController::class . '@logisticsApi', ['auth']);
Router::post('/shop/quote', \App\Controllers\ShopController::class . '@quoteApi', ['auth', 'csrf']);
Router::post('/shop/checkout', \App\Controllers\ShopController::class . '@checkout', ['auth', 'csrf']);
Router::get('/shop/pay/notify', \App\Controllers\ShopController::class . '@payNotify');
Router::post('/shop/pay/notify', \App\Controllers\ShopController::class . '@payNotify');
Router::get('/shop/pay/return', \App\Controllers\ShopController::class . '@payReturn');
Router::get('/shop/pay/{id}', \App\Controllers\ShopController::class . '@pay', ['auth']);
Router::post('/shop/pay/{id}', \App\Controllers\ShopController::class . '@paySubmit', ['auth', 'csrf']);
Router::post('/shop/order/{id}/cancel', \App\Controllers\ShopController::class . '@orderCancel', ['auth', 'csrf']);
Router::post('/shop/order/{id}/confirm', \App\Controllers\ShopController::class . '@orderConfirm', ['auth', 'csrf']);
Router::post('/shop/order/{id}/refund', \App\Controllers\ShopController::class . '@refundApply', ['auth', 'csrf']);
Router::post('/shop/refund/{id}/cancel', \App\Controllers\ShopController::class . '@refundCancel', ['auth', 'csrf']);
Router::get('/shop/favorites', \App\Controllers\ShopController::class . '@favorites', ['auth']);
Router::get('/shop/coupons', \App\Controllers\ShopController::class . '@coupons', ['auth']);
Router::post('/shop/coupons/{id}/claim', \App\Controllers\ShopController::class . '@couponClaim', ['auth', 'csrf']);
Router::get('/shop/service', \App\Controllers\ShopController::class . '@service');
Router::post('/shop/service', \App\Controllers\ShopController::class . '@serviceSubmit', ['auth', 'csrf']);
// 商城在线消息（买卖双方 IM + 平台客服会话）
Router::get('/shop/messages', \App\Controllers\ShopImController::class . '@index', ['auth']);
Router::get('/shop/messages/{id}', \App\Controllers\ShopImController::class . '@thread', ['auth']);
Router::post('/shop/im/start', \App\Controllers\ShopImController::class . '@start', ['auth', 'csrf']);
Router::post('/shop/im/send', \App\Controllers\ShopImController::class . '@send', ['auth', 'csrf']);
Router::get('/shop/im/poll', \App\Controllers\ShopImController::class . '@poll', ['auth']);
Router::get('/shop/addresses', \App\Controllers\ShopController::class . '@addresses', ['auth']);
Router::post('/shop/addresses/save', \App\Controllers\ShopController::class . '@addressSave', ['auth', 'csrf']);
Router::post('/shop/addresses/delete/{id}', \App\Controllers\ShopController::class . '@addressDelete', ['auth', 'csrf']);
Router::post('/shop/addresses/default/{id}', \App\Controllers\ShopController::class . '@addressDefault', ['auth', 'csrf']);
Router::get('/shop/seller', \App\Controllers\ShopController::class . '@seller', ['auth']);
Router::post('/shop/seller/apply', \App\Controllers\ShopController::class . '@sellerApply', ['auth', 'csrf']);
Router::post('/shop/seller/withdraw', \App\Controllers\ShopController::class . '@sellerWithdraw', ['auth', 'csrf']);
Router::get('/shop/seller/orders', \App\Controllers\ShopController::class . '@sellerOrders', ['auth']);
Router::get('/shop/seller/reviews', \App\Controllers\ShopController::class . '@sellerReviews', ['auth']);
Router::post('/shop/seller/review/{id}/reply', \App\Controllers\ShopController::class . '@sellerReply', ['auth', 'csrf']);
Router::post('/shop/seller/order/{id}/ship', \App\Controllers\ShopController::class . '@sellerShip', ['auth', 'csrf']);
Router::post('/shop/review', \App\Controllers\ShopController::class . '@reviewSave', ['auth', 'csrf']);
Router::post('/shop/review/append', \App\Controllers\ShopController::class . '@reviewAppend', ['auth', 'csrf']);
Router::post('/shop/{id}/favorite', \App\Controllers\ShopController::class . '@favorite', ['auth', 'csrf']);
Router::get('/shop/{id}/buy', \App\Controllers\ShopController::class . '@buyForm', ['auth']);
Router::post('/shop/{id}/buy', \App\Controllers\ShopController::class . '@buyForm', ['auth', 'csrf']);
Router::get('/shop/{id}/edit', \App\Controllers\ShopController::class . '@editForm', ['auth']);
Router::get('/shop/store/{id}', \App\Controllers\ShopController::class . '@storeHome');
Router::post('/shop/{id}/edit', \App\Controllers\ShopController::class . '@update', ['auth', 'csrf']);
Router::post('/shop/{id}/delete', \App\Controllers\ShopController::class . '@destroy', ['auth', 'csrf']);
Router::get('/shop/{id}', \App\Controllers\ShopController::class . '@view');

// 板块
Router::get('/forums', \App\Controllers\ForumController::class . '@index');
Router::get('/forum/{id}', \App\Controllers\ForumController::class . '@view');
Router::get('/forum/{id}/{slug}', \App\Controllers\ForumController::class . '@view');

// 主题
Router::get('/thread/{id}', \App\Controllers\ThreadController::class . '@view');
Router::get('/thread/create', \App\Controllers\ThreadController::class . '@createForm', ['auth']);
Router::post('/thread/create', \App\Controllers\ThreadController::class . '@store', ['auth', 'csrf']);
Router::post('/thread/{id}/buy', \App\Controllers\ThreadController::class . '@buyPaid', ['auth', 'csrf']);
// 回收站（前台）：只放"自己删的"内容，管理员处理的内容必须由管理员恢复
Router::get('/trash', \App\Controllers\ThreadController::class . '@trash', ['auth']);
Router::post('/trash/restore/{id}', \App\Controllers\ThreadController::class . '@trashRestore', ['auth', 'csrf']);
Router::post('/trash/post/restore/{id}', \App\Controllers\ThreadController::class . '@trashRestorePost', ['auth', 'csrf']);
Router::get('/thread/{id}/edit', \App\Controllers\ThreadController::class . '@editForm', ['auth']);
Router::post('/thread/{id}/edit', \App\Controllers\ThreadController::class . '@update', ['auth', 'csrf']);
Router::post('/thread/{id}/reply', \App\Controllers\ThreadController::class . '@reply', ['auth', 'csrf']);
Router::post('/thread/{id}/quick', \App\Controllers\ThreadController::class . '@quick', ['auth', 'csrf']);
Router::get('/thread/{id}/quick-options', \App\Controllers\ThreadController::class . '@quickOptions', ['auth']);
Router::post('/thread/{id}/delete', \App\Controllers\ThreadController::class . '@delete', ['auth', 'csrf']);
Router::post('/post/{id}/delete', \App\Controllers\ThreadController::class . '@deletePost', ['auth', 'csrf']);
Router::post('/user/{id}/report', \App\Controllers\ThreadController::class . '@reportUser', ['auth', 'csrf']);
Router::post('/post/{id}/report', \App\Controllers\ThreadController::class . '@reportPost', ['auth', 'csrf']);
Router::post('/thread/{id}/report', \App\Controllers\ThreadController::class . '@report', ['auth', 'csrf']);
Router::post('/circle/{id}/report', \App\Controllers\CircleController::class . '@report', ['auth', 'csrf']);
Router::post('/draft/save', \App\Controllers\ThreadController::class . '@saveDraft', ['auth', 'csrf']);

// 说说
Router::get('/say', \App\Controllers\SayController::class . '@index');
Router::post('/say/publish', \App\Controllers\SayController::class . '@publish', ['auth', 'csrf']);
Router::post('/say/{id}/delete', \App\Controllers\SayController::class . '@delete', ['auth', 'csrf']);
Router::post('/say/{id}/comment', \App\Controllers\SayController::class . '@comment', ['auth', 'csrf']);
Router::post('/say/{id}/report', \App\Controllers\ThreadController::class . '@reportSay', ['auth', 'csrf']);
Router::post('/say/comment/{id}/delete', \App\Controllers\SayController::class . '@deleteComment', ['auth', 'csrf']);

// 推荐
Router::get('/recommend', \App\Controllers\RecommendController::class . '@index');
Router::post('/recommend/toggle', \App\Controllers\RecommendController::class . '@toggle', ['auth', 'csrf']);

// 标签
Router::get('/tags', \App\Controllers\TagController::class . '@index');
Router::get('/tag/{id}', \App\Controllers\TagController::class . '@view');

// 签到
Router::get('/checkin', \App\Controllers\CheckinController::class . '@index');
Router::post('/checkin/do', \App\Controllers\CheckinController::class . '@do', ['auth', 'csrf']);
Router::post('/checkin/makeup', \App\Controllers\CheckinController::class . '@makeup', ['auth', 'csrf']);
Router::post('/checkin/buy-card', \App\Controllers\CheckinController::class . '@buyCard', ['auth', 'csrf']);

// 聊天（单聊 / 群聊 / 附近的人）
Router::get('/chat', \App\Controllers\ChatController::class . '@index', ['auth']);
Router::get('/chat/group/{id}', \App\Controllers\ChatController::class . '@group', ['auth']);
Router::post('/chat/send', \App\Controllers\ChatController::class . '@send', ['auth', 'csrf']);
Router::post('/chat/report', \App\Controllers\ChatController::class . '@report', ['auth', 'csrf']);
Router::post('/chat/recall', \App\Controllers\ChatController::class . '@recall', ['auth', 'csrf']);
Router::post('/chat/delete', \App\Controllers\ChatController::class . '@deleteMessage', ['auth', 'csrf']);
Router::post('/chat/create', \App\Controllers\ChatController::class . '@createGroup', ['auth', 'csrf']);
Router::post('/chat/join/{id}', \App\Controllers\ChatController::class . '@joinGroup', ['auth', 'csrf']);
Router::post('/chat/request/{id}', \App\Controllers\ChatController::class . '@handleRequest', ['auth', 'csrf']);
Router::get('/api/chat/requests/{id}', \App\Controllers\ChatController::class . '@requests', ['auth']);
Router::post('/chat/leave/{id}', \App\Controllers\ChatController::class . '@leaveGroup', ['auth', 'csrf']);
Router::post('/chat/invite/{id}', \App\Controllers\ChatController::class . '@invite', ['auth', 'csrf']);
Router::post('/chat/discover', \App\Controllers\ChatController::class . '@toggleDiscover', ['auth', 'csrf']);
Router::get('/api/chat/poll', \App\Controllers\ChatController::class . '@poll', ['auth']);

// 私信 / 社交（/pm 保留为 /chat 的别名，避免旧链接失效）
Router::get('/pm', \App\Controllers\ChatController::class . '@index', ['auth']);
Router::post('/pm/send', \App\Controllers\MessageController::class . '@send', ['auth', 'csrf']);
Router::post('/pm/{id}/delete', \App\Controllers\MessageController::class . '@deleteConversation', ['auth', 'csrf']);
Router::post('/user/follow', \App\Controllers\MessageController::class . '@follow', ['auth', 'csrf']);
Router::post('/user/friend', \App\Controllers\MessageController::class . '@friend', ['auth', 'csrf']);
Router::post('/user/unfriend', \App\Controllers\MessageController::class . '@unfriend', ['auth', 'csrf']);
Router::post('/user/block', \App\Controllers\MessageController::class . '@block', ['auth', 'csrf']);

// 通知
Router::get('/notifications', \App\Controllers\NotifyController::class . '@index', ['auth']);
Router::get('/notifications/{id}/open', \App\Controllers\NotifyController::class . '@open', ['auth']);
Router::post('/notifications/read-all', \App\Controllers\NotifyController::class . '@readAll', ['auth', 'csrf']);
Router::post('/notifications/{id}/read', \App\Controllers\NotifyController::class . '@read', ['auth', 'csrf']);
Router::post('/notifications/{id}/delete', \App\Controllers\NotifyController::class . '@delete', ['auth', 'csrf']);

// 搜索
Router::get('/search', \App\Controllers\SearchController::class . '@index');

// 用户中心
Router::get('/user', \App\Controllers\UserController::class . '@home', ['auth']);
// 移动端「个人」页：外观 / 语言 / 账号设置 / 退出登录
Router::get('/me', \App\Controllers\UserController::class . '@me', ['auth']);
Router::get('/user/settings', \App\Controllers\UserController::class . '@settings', ['auth']);
Router::post('/user/settings/profile', \App\Controllers\UserController::class . '@updateProfile', ['auth', 'csrf']);
Router::post('/user/settings/password', \App\Controllers\UserController::class . '@updatePassword', ['auth', 'csrf']);
Router::post('/user/settings/avatar', \App\Controllers\UserController::class . '@updateAvatar', ['auth', 'csrf']);
Router::post('/user/settings/avatar-url', \App\Controllers\UserController::class . '@updateAvatarUrl', ['auth', 'csrf']);
Router::post('/user/settings/guestbook', \App\Controllers\UserController::class . '@updateGuestbookSetting', ['auth', 'csrf']);
Router::post('/user/{id}/guestbook', \App\Controllers\UserController::class . '@guestbookAdd', ['auth', 'csrf']);
Router::post('/user/guestbook/{id}/delete', \App\Controllers\UserController::class . '@guestbookDelete', ['auth', 'csrf']);
Router::get('/user/threads', \App\Controllers\UserController::class . '@threads', ['auth']);
Router::get('/user/drafts', \App\Controllers\UserController::class . '@drafts', ['auth']);
Router::post('/user/draft/{id}/delete', \App\Controllers\UserController::class . '@deleteDraft', ['auth', 'csrf']);
Router::get('/user/friends', \App\Controllers\UserController::class . '@friends', ['auth']);
Router::get('/user/purchases', \App\Controllers\UserController::class . '@purchases', ['auth']);
Router::get('/user/attachments', \App\Controllers\UserController::class . '@attachments', ['auth']);
Router::post('/user/attachments/upload', \App\Controllers\UserController::class . '@uploadAttachment', ['auth', 'csrf']);
Router::post('/user/attachments/{id}/delete', \App\Controllers\UserController::class . '@deleteAttachment', ['auth', 'csrf']);
Router::get('/user/{id}', \App\Controllers\UserController::class . '@profile');
Router::get('/u/{id}', \App\Controllers\UserController::class . '@profile');

// 附件
Router::get('/attachments', \App\Controllers\AttachmentController::class . '@library');
Router::get('/attachment/{id}/download', \App\Controllers\AttachmentController::class . '@download');
Router::get('/attachment/{id}/preview', \App\Controllers\AttachmentController::class . '@preview');
Router::get('/attachment/{id}/buy', \App\Controllers\AttachmentController::class . '@buyForm', ['auth']);
Router::post('/attachment/{id}/buy', \App\Controllers\AttachmentController::class . '@buy', ['auth', 'csrf']);

// Wiki 词条
Router::get('/wiki', \App\Controllers\WikiController::class . '@index');
Router::get('/wiki/create', \App\Controllers\WikiController::class . '@createForm', ['auth']);
Router::post('/wiki/create', \App\Controllers\WikiController::class . '@store', ['auth', 'csrf']);
Router::get('/wiki/{slug}/edit', \App\Controllers\WikiController::class . '@editForm', ['auth']);
Router::post('/wiki/{slug}/edit', \App\Controllers\WikiController::class . '@update', ['auth', 'csrf']);
Router::get('/wiki/{slug}', \App\Controllers\WikiController::class . '@view');

// RSS 阅读
Router::get('/reader', \App\Controllers\ReaderController::class . '@index');

// 网站导航
Router::get('/nav', \App\Controllers\LinksController::class . '@index');
$navSlug = trim((string)\App\Core\Settings::get('nav_slug', 'nav'), '/');
if ($navSlug !== '' && $navSlug !== 'nav' && preg_match('/^[a-z0-9\-_]+$/', $navSlug)) {
    Router::get('/' . $navSlug, \App\Controllers\LinksController::class . '@index');
}

// 友情链接（展示 + 申请）
Router::get('/friend-links', \App\Controllers\FriendLinkController::class . '@index');
Router::post('/friend-links/apply', \App\Controllers\FriendLinkController::class . '@apply', ['auth', 'csrf']);

// 用户排行榜（/leaderboard 为别名）
Router::get('/rank', \App\Controllers\RankController::class . '@index');
Router::get('/leaderboard', \App\Controllers\RankController::class . '@index');

// RSS 订阅
Router::get('/rss', \App\Controllers\RssController::class . '@index');
Router::get('/rss.xml', \App\Controllers\RssController::class . '@index');

// 异步接口
Router::post('/api/like', \App\Controllers\ApiController::class . '@like', ['csrf']);
Router::get('/api/counters', \App\Controllers\ApiController::class . '@counters');
/* 准实时增量轮询：新帖 / 新回复 / 计数变化 / 未读角标 */
Router::get('/api/live', \App\Controllers\LiveController::class . '@index');
Router::get('/api/notifications', \App\Controllers\ApiController::class . '@notifications');
Router::get('/api/report-reasons', \App\Controllers\ApiController::class . '@reportReasons');
Router::get('/api/mentions', \App\Controllers\ApiController::class . '@mentions');
Router::post('/api/upload', \App\Controllers\ApiController::class . '@uploadImage', ['csrf']);
/* Markdown 渲染（编辑器「切换回富文本」/「预览排版」使用，前后端共用同一解析器） */
Router::post('/api/markdown', \App\Controllers\ApiController::class . '@markdownPreview', ['csrf']);
// 违禁词列表（编辑器实时检测用）
Router::get('/api/forbidden-words', \App\Controllers\ApiController::class . '@forbiddenWords');
Router::get('/api/forum-marks', \App\Controllers\ApiController::class . '@forumMarks');
Router::get('/api/my-files', \App\Controllers\ApiController::class . '@myFiles');
/* 兼容旧调用：编辑器早期版本请求的是 api/my-images（否则返回 404 → 附件库"加载失败"） */
Router::get('/api/my-images', \App\Controllers\ApiController::class . '@myImages');
