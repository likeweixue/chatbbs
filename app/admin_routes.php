<?php
/**
 * 后台路由（相对 /admin 目录）
 */

declare(strict_types=1);

use App\Admin\BaseAdmin;
use App\Core\Router;

$C = '\\App\\Admin\\Controllers\\';

/* 登录 / 登出 / 验证码（无需登录） */
Router::get('/login', $C . 'AdminAuthController@form');
Router::post('/login', $C . 'AdminAuthController@login', ['csrf']);
Router::post('/logout', $C . 'AdminAuthController@logout', ['csrf']);
Router::get('/captcha', $C . 'AdminAuthController@captcha');

/* 后台独立密码（二次验证）：需已登录管理员，但不走完整 guard，避免验证死循环 */
Router::get('/password', $C . 'AdminAuthController@passwordForm');
Router::post('/password', $C . 'AdminAuthController@passwordVerify', ['csrf']);

/* 需要管理员权限的路由 */
$guard = [BaseAdmin::middleware()];

Router::group('', function () use ($C): void {

    /* ---------- 仪表盘 ---------- */
    Router::get('/', $C . 'DashboardController@index');

    /* ---------- 内容管理 ---------- */
    Router::get('/forums', $C . 'ContentController@forums');
    Router::get('/forums/create', $C . 'ContentController@forumForm');
    Router::get('/forums/edit/{id}', $C . 'ContentController@forumForm');
    Router::post('/forums/save', $C . 'ContentController@forumSave', ['csrf']);
    Router::post('/forums/delete/{id}', $C . 'ContentController@forumDelete', ['csrf']);
    Router::post('/forums/clear/{id}', $C . 'ContentController@forumClear', ['csrf']);
    Router::post('/forums/bulk', $C . 'ContentController@forumBulk', ['csrf']);
    Router::post('/forums/resync', $C . 'ContentController@forumResync', ['csrf']);
    Router::post('/forums/spotlight', $C . 'ContentController@forumSpotlightSave', ['csrf']);
    Router::post('/forums/sort', $C . 'ContentController@forumSort', ['csrf']);
    Router::post('/forums/rename', $C . 'ContentController@forumRename', ['csrf']);
    Router::post('/forums/quick-add', $C . 'ContentController@forumQuickAdd', ['csrf']);

    Router::get('/threads', $C . 'ContentController@threads');
    Router::get('/threads/edit/{id}', $C . 'ContentController@threadEdit');
    Router::post('/threads/save', $C . 'ContentController@threadSave', ['csrf']);
    Router::post('/threads/act/{id}/{act}', $C . 'ContentController@threadAct', ['csrf']);
    Router::post('/threads/bulk', $C . 'ContentController@threadBulk', ['csrf']);

    Router::get('/posts', $C . 'ContentController@posts');
    Router::post('/posts/delete/{id}', $C . 'ContentController@postDelete', ['csrf']);
    Router::post('/posts/bulk', $C . 'ContentController@postBulk', ['csrf']);

    Router::get('/tags', $C . 'ContentMoreController@tags');
    Router::get('/tags/edit/{id}', $C . 'ContentMoreController@tagEdit');
    Router::post('/tags/save', $C . 'ContentMoreController@tagSave', ['csrf']);
Router::post('/tags/settings', $C . 'ContentMoreController@tagSettings', ['csrf']);
    Router::post('/tags/delete/{id}', $C . 'ContentMoreController@tagDelete', ['csrf']);
    Router::post('/tags/merge', $C . 'ContentMoreController@tagMerge', ['csrf']);
    Router::post('/tags/bulk', $C . 'ContentMoreController@tagBulk', ['csrf']);

    Router::get('/marks', $C . 'ContentMoreController@marks');
    Router::post('/marks/save', $C . 'ContentMoreController@markSave', ['csrf']);
    Router::post('/marks/delete/{id}', $C . 'ContentMoreController@markDelete', ['csrf']);

    Router::get('/says', $C . 'ContentMoreController@says');
    Router::post('/says/delete/{id}', $C . 'ContentMoreController@sayDelete', ['csrf']);
    Router::post('/says/bulk', $C . 'ContentMoreController@sayBulk', ['csrf']);

    Router::get('/recommends', $C . 'ContentMoreController@recommends');
    Router::post('/recommends/delete/{id}', $C . 'ContentMoreController@recommendDelete', ['csrf']);

    Router::get('/attachments', $C . 'ContentMoreController@attachments');
    Router::post('/attachments/delete/{id}', $C . 'ContentMoreController@attachmentDelete', ['csrf']);
    Router::post('/attachments/bulk', $C . 'ContentMoreController@attachmentBulk', ['csrf']);

    Router::get('/reports', $C . 'ContentMoreController@reports');
    Router::get('/reports/view/{id}', $C . 'ContentMoreController@reportView');
    Router::post('/reports/reasons', $C . 'ContentMoreController@reportReasons', ['csrf']);
    Router::post('/reports/handle', $C . 'ContentMoreController@reportHandle', ['csrf']);
    Router::post('/reports/act/{id}/{status}', $C . 'ContentMoreController@reportAct', ['csrf']);

    /* 违禁词库 */
    Router::get('/forbidden-words', $C . 'ForbiddenWordController@index');
    Router::post('/forbidden-words/add', $C . 'ForbiddenWordController@add', ['csrf']);
    Router::post('/forbidden-words/sensitive', $C . 'ForbiddenWordController@saveSensitive', ['csrf']);
    Router::get('/forbidden-words/toggle/{id}', $C . 'ForbiddenWordController@toggle');
    Router::get('/forbidden-words/delete/{id}', $C . 'ForbiddenWordController@delete');

    /* 聊天管理（三栏式工作台：私信 + 群消息统一审查） */
    Router::get('/chat-manage', $C . 'ChatManageController@index');
    Router::post('/chat-manage/delete-message', $C . 'ChatManageController@deleteMessage', ['csrf']);
    Router::post('/chat-manage/delete-thread', $C . 'ChatManageController@deleteThread', ['csrf']);
    Router::post('/chat-manage/delete-group-message', $C . 'ChatManageController@deleteGroupMessage', ['csrf']);

    /* 群聊管理（保留原入口，设置项仍在此处） */
    Router::get('/chat-groups', $C . 'ChatGroupController@index');
    Router::get('/chat-groups/delete/{id}', $C . 'ChatGroupController@delete');
    Router::post('/chat-groups/settings', $C . 'ChatGroupController@saveSettings', ['csrf']);

    /* ---------- 圈子 / 商城 ---------- */
    Router::get('/global', $C . 'ExtController@global');
    Router::post('/global/footer', $C . 'ExtController@globalFooterSave', ['csrf']);
    Router::post('/global/layout', $C . 'ExtController@globalLayoutSave', ['csrf']);

    Router::get('/blog', $C . 'BlogController@index');
    Router::post('/blog/toggle/{id}', $C . 'BlogController@toggle', ['csrf']);
    Router::post('/blog/delete/{id}', $C . 'BlogController@delete', ['csrf']);
    Router::post('/blog/settings', $C . 'BlogController@settings', ['csrf']);

    Router::get('/friend-links', $C . 'FriendLinkController@index');
    Router::get('/friend-links/edit/{id}', $C . 'FriendLinkController@edit');
    Router::post('/friend-links/save', $C . 'FriendLinkController@save', ['csrf']);
    Router::post('/friend-links/delete/{id}', $C . 'FriendLinkController@delete', ['csrf']);
    Router::post('/friend-links/apply/{id}/approve', $C . 'FriendLinkController@approveApply', ['csrf']);
    Router::post('/friend-links/apply/{id}/reject', $C . 'FriendLinkController@rejectApply', ['csrf']);

    /* ---------- 用户排行榜 ---------- */
    Router::get('/leaderboard', $C . 'LeaderboardController@index');
    Router::post('/leaderboard/save', $C . 'LeaderboardController@save', ['csrf']);

    Router::get('/wiki', $C . 'WikiAdminController@index');
    Router::post('/wiki/save', $C . 'WikiAdminController@save', ['csrf']);
    Router::post('/wiki/delete/{id}', $C . 'WikiAdminController@delete', ['csrf']);

    Router::get('/circles', $C . 'CircleController@index');
    Router::get('/circles/detail/{id}', $C . 'CircleController@detail');
    // 圈子管理中心：成员 / 帖子 / 回复 / 入圈申请
    Router::get('/circles/members/{id}', $C . 'CircleManageController@members');
    Router::post('/circles/member-add/{id}', $C . 'CircleManageController@memberAdd', ['csrf']);
    Router::post('/circles/members-bulk/{id}', $C . 'CircleManageController@membersBulk', ['csrf']);
    Router::get('/circles/threads/{id}', $C . 'CircleManageController@threads');
    Router::post('/circles/threads-bulk/{id}', $C . 'CircleManageController@threadsBulk', ['csrf']);
    Router::get('/circles/replies/{id}', $C . 'CircleManageController@replies');
    Router::post('/circles/reply/{pid}/{act}', $C . 'CircleManageController@replyAct', ['csrf']);
    Router::post('/circles/replies-bulk/{id}', $C . 'CircleManageController@repliesBulk', ['csrf']);
    Router::get('/circles/requests/{id}', $C . 'CircleManageController@requests');
    Router::post('/circles/requests-bulk/{id}', $C . 'CircleManageController@requestsBulk', ['csrf']);
    Router::post('/circles/save', $C . 'CircleController@save', ['csrf']);
    Router::post('/circles/delete/{id}', $C . 'CircleController@delete', ['csrf']);
    Router::post('/circles/settings', $C . 'CircleController@settings', ['csrf']);
    Router::post('/circles/approve/{id}', $C . 'CircleController@approve', ['csrf']);
    Router::post('/circles/reject/{id}', $C . 'CircleController@reject', ['csrf']);
    Router::post('/circles/recommend/{id}', $C . 'CircleController@recommend', ['csrf']);
    Router::post('/circles/notify/{id}', $C . 'CircleController@notify', ['csrf']);
    Router::post('/circles/toggle/{id}', $C . 'CircleController@toggle', ['csrf']);
    Router::post('/circles/bulk', $C . 'CircleController@bulk', ['csrf']);
    Router::post('/circles/request/{rid}/{act}', $C . 'CircleController@requestAct', ['csrf']);
    Router::post('/circles/member/{cid}/{uid}', $C . 'CircleController@memberRemove', ['csrf']);
    Router::post('/circles/member-role/{cid}/{uid}/{role}', $C . 'CircleController@memberRole', ['csrf']);
    Router::post('/circles/transfer/{cid}/{uid}', $C . 'CircleController@transferOwner', ['csrf']);
    Router::post('/circles/thread/{tid}/{act}', $C . 'CircleController@threadAct', ['csrf']);
    Router::get('/shop-dashboard', $C . 'ShopController@dashboard');
    Router::get('/shop-settings', $C . 'ShopController@settingsPage');
    Router::get('/shops', $C . 'ShopController@index');
    Router::get('/shops/form', $C . 'ShopController@itemForm');
    Router::get('/shops/edit/{id}', $C . 'ShopController@itemForm');
    Router::post('/shops/save', $C . 'ShopController@save', ['csrf']);
    Router::post('/shops/delete/{id}', $C . 'ShopController@delete', ['csrf']);
    Router::post('/shops/audit/{id}/{status}', $C . 'ShopController@audit', ['csrf']);
    Router::post('/shops/toggle/{id}', $C . 'ShopController@toggle', ['csrf']);
    Router::post('/shops/settings', $C . 'ShopController@settings', ['csrf']);
    Router::post('/shops/sku/save', $C . 'ShopController@skuSave', ['csrf']);
    Router::post('/shops/sku/delete/{id}', $C . 'ShopController@skuDelete', ['csrf']);
    Router::get('/shop-categories', $C . 'ShopController@categories');
    Router::post('/shop-categories/save', $C . 'ShopController@categorySave', ['csrf']);
    Router::post('/shop-categories/delete/{id}', $C . 'ShopController@categoryDelete', ['csrf']);
    Router::get('/shop-orders', $C . 'ShopOrderController@index');
    Router::get('/shop-orders/export', $C . 'ShopOrderController@export');
    Router::get('/shop-orders/view/{id}', $C . 'ShopOrderController@view');
    Router::get('/shop-orders/print/{id}', $C . 'ShopOrderController@printOrder');
    Router::get('/shop-orders/logistics/{id}', $C . 'ShopOrderController@logistics');
    Router::post('/shop-orders/ship/{id}', $C . 'ShopOrderController@ship', ['csrf']);
    Router::post('/shop-orders/cancel/{id}', $C . 'ShopOrderController@cancel', ['csrf']);
    Router::post('/shop-orders/complete/{id}', $C . 'ShopOrderController@complete', ['csrf']);
    Router::get('/shop-refunds', $C . 'ShopOrderController@refunds');
    Router::post('/shop-refunds/handle/{id}/{act}', $C . 'ShopOrderController@refundHandle', ['csrf']);
    Router::get('/shop-complaints', $C . 'ShopController@complaints');
    Router::get('/shop-complaints/view/{id}', $C . 'ShopController@complaintView');
    Router::post('/shop-complaints/handle/{id}', $C . 'ShopController@complaintHandle', ['csrf']);
    Router::post('/shop-complaints/punish/{id}/{act}', $C . 'ShopController@complaintPunish', ['csrf']);
    Router::get('/shop-im', $C . 'ShopImController@index');
    Router::get('/shop-im/view/{id}', $C . 'ShopImController@view');
    Router::post('/shop-im/send', $C . 'ShopImController@send', ['csrf']);
    Router::get('/shop-im/poll', $C . 'ShopImController@poll');
    Router::get('/shop-coupons', $C . 'ShopController@coupons');
    Router::post('/shop-coupons/save', $C . 'ShopController@couponSave', ['csrf']);
    Router::post('/shop-coupons/delete/{id}', $C . 'ShopController@couponDelete', ['csrf']);
    Router::get('/shop-coupons/claims', $C . 'ShopController@couponClaims');
    Router::post('/shop-coupons/grant', $C . 'ShopController@couponGrant', ['csrf']);
    Router::post('/shop-coupons/claims/delete/{id}', $C . 'ShopController@couponClaimDelete', ['csrf']);
    Router::get('/shop-reviews', $C . 'ShopController@reviews');
    Router::post('/shop-reviews/status/{id}/{status}', $C . 'ShopController@reviewStatus', ['csrf']);
    Router::post('/shop-reviews/delete/{id}', $C . 'ShopController@reviewDelete', ['csrf']);
    Router::get('/shop-merchants', $C . 'ShopController@merchants');
    Router::post('/shop-merchants/audit/{id}/{status}', $C . 'ShopController@merchantAudit', ['csrf']);
    Router::post('/shop-merchants/save/{id}', $C . 'ShopController@merchantSave', ['csrf']);
    Router::get('/shop-withdraws', $C . 'ShopController@withdraws');
    Router::post('/shop-withdraws/handle/{id}/{act}', $C . 'ShopController@withdrawHandle', ['csrf']);
    Router::get('/shop-templates', $C . 'ShopController@templates');
    Router::post('/shop-templates/save', $C . 'ShopController@templateSave', ['csrf']);
    Router::post('/shop-templates/delete/{id}', $C . 'ShopController@templateDelete', ['csrf']);

    /* ---------- 小黑屋 ---------- */
    Router::get('/bans', $C . 'BanController@index');
    Router::post('/bans/save', $C . 'BanController@save', ['csrf']);
    Router::post('/bans/unban/{id}', $C . 'BanController@unban', ['csrf']);

    /* ---------- 用户管理 ---------- */
    Router::get('/users', $C . 'UserAdminController@users');
    Router::get('/users/create', $C . 'UserAdminController@userForm');
    Router::get('/users/edit/{id}', $C . 'UserAdminController@userForm');
    Router::post('/users/save', $C . 'UserAdminController@userSave', ['csrf']);
    Router::post('/users/password', $C . 'UserAdminController@userPassword', ['csrf']);
    Router::get('/users/money/{id}', $C . 'UserAdminController@userMoney');
    Router::post('/users/money/save', $C . 'UserAdminController@userMoneySave', ['csrf']);
    Router::post('/users/delete/{id}', $C . 'UserAdminController@userDelete', ['csrf']);
    Router::post('/users/bulk', $C . 'UserAdminController@userBulk', ['csrf']);

    Router::get('/groups', $C . 'UserAdminController@groups');
    Router::post('/groups/save', $C . 'UserAdminController@groupSave', ['csrf']);
    Router::post('/groups/delete/{id}', $C . 'UserAdminController@groupDelete', ['csrf']);

    Router::get('/certs', $C . 'UserAdminController@certs');
    Router::post('/certs/save', $C . 'UserAdminController@certSave', ['csrf']);
    Router::post('/certs/delete/{id}', $C . 'UserAdminController@certDelete', ['csrf']);

    Router::get('/levels', $C . 'UserAdminController@levels');
    Router::post('/levels/save', $C . 'UserAdminController@levelSave', ['csrf']);
    Router::post('/levels/delete/{id}', $C . 'UserAdminController@levelDelete', ['csrf']);

    Router::get('/checkins', $C . 'UserAdminController@checkins');
    Router::get('/currency', $C . 'UserAdminController@currency');

    Router::get('/messages', $C . 'UserAdminController@messages');
    Router::post('/messages/delete/{id}', $C . 'UserAdminController@messageDelete', ['csrf']);
    Router::post('/messages/bulk', $C . 'UserAdminController@messageBulk', ['csrf']);

    /* ---------- 论坛设置 ---------- */
    Router::get('/settings', $C . 'SettingController@settings');
    Router::post('/settings/save', $C . 'SettingController@save', ['csrf']);
Router::post('/settings/rss', $C . 'SettingController@saveRss', ['csrf']);
Router::post('/settings/notice', $C . 'SettingController@saveNotice', ['csrf']);
Router::get('/nav-links', $C . 'NavLinkController@index');
Router::post('/nav-links/save', $C . 'NavLinkController@save', ['csrf']);
Router::post('/nav-links/delete/{id}', $C . 'NavLinkController@delete', ['csrf']);
Router::post('/nav-links/settings', $C . 'NavLinkController@saveSettings', ['csrf']);
    Router::get('/settings/features', $C . 'SettingController@features');
    Router::post('/settings/features/save', $C . 'SettingController@saveFeatures', ['csrf']);
    Router::get('/settings/currency', $C . 'SettingController@currency');
    Router::post('/settings/currency/save', $C . 'SettingController@saveCurrency', ['csrf']);
    Router::get('/settings/permissions', $C . 'SettingController@permissions');
    Router::post('/settings/permissions/save', $C . 'SettingController@savePermissions', ['csrf']);
    Router::get('/settings/security', $C . 'SettingController@security');
    Router::post('/settings/security/save', $C . 'SettingController@saveSecurity', ['csrf']);

    Router::get('/list-tabs', $C . 'SettingController@listTabs');
    Router::post('/list-tabs/save', $C . 'SettingController@saveListTabs', ['csrf']);
Router::post('/list-tabs/rank', $C . 'SettingController@saveRankTabs', ['csrf']);

    Router::get('/sidebar', $C . 'SettingController@sidebar');
    Router::post('/sidebar/save', $C . 'SettingController@saveSidebar', ['csrf']);
Router::post('/sidebar/island-menu', $C . 'SettingController@saveIslandMenu', ['csrf']);

    Router::get('/menus', $C . 'SettingController@menus');
    Router::post('/menus/save', $C . 'SettingController@menuSave', ['csrf']);
    Router::post('/menus/home', $C . 'SettingController@menuHome', ['csrf']);
    Router::post('/menus/move', $C . 'SettingController@menuMove', ['csrf']);
    Router::post('/menus/delete/{id}', $C . 'SettingController@menuDelete', ['csrf']);

    /* ---------- 界面设置 ---------- */
    Router::get('/interface/single', $C . 'UiController@single');
    Router::post('/interface/single/save', $C . 'UiController@saveSingle', ['csrf']);
    Router::get('/interface/double', $C . 'UiController@double');
    Router::post('/interface/double/save', $C . 'UiController@saveDouble', ['csrf']);
    Router::post('/interface/double/modules', $C . 'UiController@saveDoubleModules', ['csrf']);
    Router::get('/interface/triple', $C . 'UiController@triple');
    Router::post('/interface/triple/save', $C . 'UiController@saveTriple', ['csrf']);
    Router::post('/interface/triple/modules', $C . 'UiController@saveTripleModules', ['csrf']);
    Router::post('/interface/triple/menu', $C . 'UiController@saveTripleMenu', ['csrf']);

    Router::get('/mail', $C . 'SettingController@mail');
    Router::post('/mail/save', $C . 'SettingController@mailSave', ['csrf']);
    Router::post('/mail/test', $C . 'SettingController@mailTest', ['csrf']);

    Router::get('/notifications', $C . 'SettingController@notifications');
    Router::post('/notifications/broadcast', $C . 'SettingController@broadcast', ['csrf']);
    Router::post('/notifications/delete/{id}', $C . 'SettingController@notifyDelete', ['csrf']);
    Router::post('/notifications/bulk', $C . 'SettingController@notifyBulk', ['csrf']);

    /* ---------- 扩展管理 ---------- */
    Router::get('/plugins', $C . 'ExtController@plugins');
    Router::post('/plugins/install/{id}', $C . 'ExtController@pluginInstall', ['csrf']);
    Router::post('/plugins/upload', $C . 'ExtController@pluginUpload', ['csrf']);
    Router::post('/plugins/toggle/{id}/{enable}', $C . 'ExtController@pluginToggle', ['csrf']);
    Router::post('/plugins/remove/{id}', $C . 'ExtController@pluginRemove', ['csrf']);

    Router::get('/themes', $C . 'ExtController@themes');
    Router::post('/themes/enable/{id}', $C . 'ExtController@themeEnable', ['csrf']);
    Router::post('/themes/upload', $C . 'ExtController@themeUpload', ['csrf']);
    Router::post('/themes/appearance', $C . 'ExtController@themeAppearance', ['csrf']);
Router::post('/themes/layout', $C . 'ExtController@themeLayoutSave', ['csrf']);
Router::post('/themes/default-layout', $C . 'ExtController@themeDefaultLayoutSave', ['csrf']);
Router::post('/themes/diy', $C . 'ExtController@themeDiySave', ['csrf']);
Router::post('/themes/colors', $C . 'ExtController@themeColorsSave', ['csrf']);
Router::get('/medals', $C . 'MedalController@index');
Router::post('/medals/save', $C . 'MedalController@save', ['csrf']);
Router::post('/medals/delete/{id}', $C . 'MedalController@delete', ['csrf']);

    Router::get('/languages', $C . 'ExtController@languages');
    Router::post('/languages/enable/{id}', $C . 'ExtController@languageEnable', ['csrf']);
    Router::post('/languages/upload', $C . 'ExtController@languageUpload', ['csrf']);

    /* ---------- 系统工具 ---------- */
    Router::get('/cache', $C . 'SystemController@cache');
    Router::post('/cache/clear', $C . 'SystemController@cacheClear', ['csrf']);

    Router::get('/logs', $C . 'SystemController@logs');
    Router::post('/logs/clear', $C . 'SystemController@logsClear', ['csrf']);

    Router::get('/adminlogs', $C . 'SystemController@adminlogs');
    Router::post('/adminlogs/clear', $C . 'SystemController@adminlogsClear', ['csrf']);

    Router::get('/backup', $C . 'SystemController@backup');
    Router::post('/backup/create', $C . 'SystemController@backupCreate', ['csrf']);
    Router::get('/backup/download', $C . 'SystemController@backupDownload');
    Router::post('/backup/restore', $C . 'SystemController@backupRestore', ['csrf']);
    Router::post('/backup/delete', $C . 'SystemController@backupDelete', ['csrf']);

    Router::get('/database', $C . 'SystemController@database');
    Router::post('/database/optimize', $C . 'SystemController@databaseOptimize', ['csrf']);
    Router::post('/database/fix', $C . 'SystemController@databaseFix', ['csrf']);

    Router::get('/upgrade', $C . 'SystemController@upgrade');
    Router::post('/upgrade/check', $C . 'SystemController@upgradeCheck', ['csrf']);
    Router::post('/upgrade/apply', $C . 'SystemController@upgradeApply', ['csrf']);

    Router::get('/system', $C . 'SystemController@system');
}, $guard);
