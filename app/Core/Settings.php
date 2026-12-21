<?php

declare(strict_types=1);

namespace App\Core;

/**
 * 站点设置：从 settings 表读取并缓存
 */
class Settings
{
    private static array $items = [];
    private static bool $loaded = false;

    public static array $defaults = [
        'site_name' => 'ChatBBS',
        'site_url' => '',
        'site_description' => '简洁轻量的现代化社区论坛系统',
        'site_keywords' => '论坛,社区,ChatBBS',
        'site_logo' => '',
        // Logo 展示方式：text（仅站点文字）/ image（自定义 Logo 图片）
        'logo_type' => 'text',
        'logo_text' => '',
        // 站点图标（favicon），留空使用内置复古图标
        'site_favicon' => '',
        'site_icp' => '',
        'site_footer' => '',
        'site_access' => 'all_rw',
        'site_closed' => '0',
        'closed_reason' => '站点维护中，请稍后再来。',
        'open_register' => '1',
        'email_verify' => '0',
        'open_forgot' => '1',
        'theme' => 'default',
        'language' => 'zh-CN',
        // 前台顶栏是否显示语言切换（关闭则全站固定为上方默认语言）
        'lang_switch' => '1',
        'sidebar_enable' => '1',
        // 侧边栏默认折叠：未手动切换过的访客先看到完整内容区，需要时点顶栏按钮展开
        'sidebar_default_hidden' => '1',
        'sidebar_side' => 'right',
        'sidebar_modules' => 'newthread,stats,calendar,rank,newest_users,newest_threads,checkin,recommend,links',
        // 楼层下「楼中楼」回复默认展示条数，超出部分点击「展开更多回复」
        'reply_preview_count' => '5',
        // 聊天（单聊 / 群聊 / 附近的人）
        'chat_enable' => '1',
        'chat_poll_interval' => '5000',
        // 准实时：新帖 / 新回复 / 点赞数 / 未读角标的短轮询刷新
        'live_enable' => '1',
        'live_poll_interval' => '3000',
        'chat_group_max' => '30',
        'lan_enable' => '1',
        'lan_discover_default' => '0',
        // 编辑器默认模式：rich（富文本）/ markdown
        'editor_default_mode' => 'rich',
        'threads_per_page' => '20',
        'posts_per_page' => '15',
        'currency_name' => '金币',
        'currency_unit' => '枚',
        // 货币符号（留空则显示"数字 + 货币名称"，如 Y12.00 或 12.00 软妹币）
        'currency_symbol' => '',
        'reward_thread' => '5',
        'reward_post' => '2',
        'reward_checkin' => '3',
        'reward_checkin_extra' => '1',
        'reward_register' => '50',
        'allow_user_tag' => '1',
        'max_tags' => '5',
        'thread_audit' => '0',
        // 按举报类型区分的举报原因（JSON），空则用 Report::defaultReasons() 内置默认
        'report_reasons' => '',
        // 前台提交的待审核友情链接申请（JSON）
        'friend_link_applies' => '',
        'say_enable' => '0',
        'say_audit' => '0',
        'say_allow_image' => '1',
        'say_allow_comment' => '1',
        'say_allow_like' => '1',
        'say_on_home' => '1',
        'say_reward' => '1',
        'recommend_enable' => '1',
        'checkin_enable' => '1',
        // 扩展模块开关：商城 / 博客 / 圈子 / 维基，默认全部关闭（关闭后不显示菜单入口，减少查询与加载）
        'shop_enable' => '0',
        'blog_enable' => '0',
        'circle_enable' => '0',
        'wiki_enable' => '0',
        'upload_max_size' => '5',
        'upload_allow_ext' => \App\Core\Upload::RECOMMEND_EXT,
        'sensitive_words' => '',
        // 违禁词库开关（词库内容见「内容管理 → 违禁词库」，命中即禁止发布）
        'forbidden_words_enable' => '1',
        'admin_captcha' => '0',
        'login_fail_limit' => '5',
        // 前台注册验证码默认关闭：未安装 GD 扩展时验证码无法生成，关闭后普通用户也能正常注册
        'register_captcha' => '0',
        // 后台独立密码：开启后，管理员账号登录成功还需再输入一次独立密码才能进后台
        'admin_pass_enable' => '0',
        'admin_pass_hash' => '',
        // 后台无操作自动退出（分钟），0 关闭；需开启超级密码才生效
        'admin_timeout' => '10',
        // 注册必须勾选同意《用户协议》：0 关闭 / 1 开启
        'register_agreement' => '0',
        // 用户协议：勾选开关开启后，注册页展示并要求勾选才能注册
        'register_agreement_title' => '《用户协议》',
        'register_agreement_text' => '',
        'smtp_host' => '',
        'smtp_port' => '465',
        'smtp_user' => '',
        'smtp_pass' => '',
        'smtp_ssl' => '1',
        'smtp_from' => '',
        'smtp_from_name' => '',
        'friend_links' => '',
        'home_seo_title' => '',
        'allow_guest_view' => '1',
        // 外观微调
        'theme_radius' => '4',
        'theme_primary' => '#4D698E',
        // URL 模式：auto（自动探测，默认，未配置伪静态也不会 404）
        //            rewrite（伪静态，需先在服务器配置 rewrite 规则）
        //            query（强制 ?r= 兼容模式）
        'url_mode' => 'auto',
        // 列表简洁模式：1 为紧凑单行（不显示正文摘要），0 为标准卡片
        'list_compact' => '0',
        // 帖子操作按钮显示方式：hover（悬停才显示，默认）/ always（始终显示）
        'thread_actions_display' => 'hover',
        // 板块页布局：list（Discuz 风格列表）/ grid（网格，一行多个）
        'forum_layout' => 'list',
        // 网格布局每行显示的板块数（2 - 6）
        'forum_grid_cols' => '4',
        // 全局通知横幅（默认开启，仅在首页显示）
        'notice_banner_enable' => '1',
        'notice_banner_title' => '欢迎来到 ChatBBS！',
        'notice_banner_text' => '欢迎回到 ChatBBS，祝你玩得开心！',
        'notice_banner_bg' => '',
        'notice_banner_color' => '',
        'notice_banner_auto_close' => '0',
        // 主题 DIY 装饰图
        'diy_image' => '',
        'diy_position' => 'top',
        'diy_opacity' => '20',
        'diy_feather' => '60',
        // 全局颜色（顶栏 / 岛屿侧栏 / 页脚）
        'theme_header_bg' => '#ffffff',
        'theme_header_text' => '#1f2329',
        'theme_header_opacity' => '100',
        'theme_island_bg' => '#ffffff',
        'theme_island_text' => '#1f2329',
        'theme_island_opacity' => '100',
        'theme_footer_bg' => '#ffffff',
        'theme_forum_header_bg' => '#f7f8fa',
        // 后台圆角（与前台圆角分开控制）
        'admin_radius' => '0',
        // 头像形状：circle 圆形 / square 圆角方形
        'avatar_shape' => 'circle',
        // 友链在双栏页脚上方展示
        'links_in_footer' => '1',
        // 允许访客自行切换前台布局（双栏 / 单栏 / 三栏）
        'layout_user_switch' => '1',
        // 单栏布局内容宽度（px）
        'single_width' => '',
        // 单栏底部统计 / 友情链接面板（两个独立开关）
        'single_stats_panel' => '1',
        'single_links_panel' => '1',
        'single_footer_panels' => '1',
        'theme_footer_text' => '#4e5969',
        'theme_footer_opacity' => '100',
        // 博客介绍 / 公告
        'blog_intro' => '',
        // 商城：是否启用 / 是否允许普通用户发布商品
        'shop_enable' => '1',
        'shop_user_post' => '0',
        // 商城：商品发布是否需要管理员审核
        'shop_item_audit' => '0',
        // 商城：是否启用多商户（用户申请开店，管理员审核）
        'shop_merchant_enable' => '1',
        // 商城：平台抽成比例（%），商家结算时扣除
        'shop_commission_rate' => '10',
        // 商城：未支付订单超时自动取消（分钟，0 表示不限制）
        'shop_order_timeout' => '30',
        // 商城：新用户注册自动发放的新人券 ID（0 不发放）
        'shop_newcomer_coupon' => '0',
        // 商城：是否启用物流轨迹查询（调用快递100公开查询接口）
        'shop_logistics_query' => '1',
        // 商城：是否启用商品评价
        'shop_review_enable' => '1',
        // 商城：最低提现金额 / 提现手续费（%）
        'shop_withdraw_min' => '10',
        'shop_withdraw_fee' => '0',
        // 商城：第三方支付（易支付兼容接口），默认关闭，仅余额支付
        'shop_epay_enable' => '0',
        'shop_epay_url' => '',
        'shop_epay_pid' => '',
        'shop_epay_key' => '',
        'shop_epay_type' => 'alipay',
        // 商城：平台客服联系方式（展示在商城「客服 / 投诉」页与订单售后入口）
        'shop_service_qq' => '',
        'shop_service_wechat' => '',
        'shop_service_email' => '',
        'shop_service_phone' => '',
        'shop_service_note' => '',
        'shop_service_url' => '',
        // 商城：在线消息（买卖双方 IM + 平台客服会话）
        'shop_im_enable' => '1',
        'shop_im_welcome' => '您好，这里是平台在线客服。请描述你遇到的问题（如订单号、商品、退款纠纷等），客服会尽快回复你。',
        'shop_im_poll_ms' => '3000',
        // 圈子：是否允许普通用户创建 / 创建后是否需要审核
        'circle_user_create' => '0',
        'circle_need_audit' => '1',
        // 页脚右侧链接显示开关
        'footer_show_github' => '1',
        'footer_show_rss' => '1',
        'footer_show_jail' => '1',
        'footer_show_license' => '1',
        'footer_show_time' => '1',
        'footer_show_icp' => '1',
        // 网站导航页
        'nav_title' => '网站导航',
        'nav_slug' => 'nav',
        'nav_description' => '收集一些值得访问的站点，欢迎推荐。',
        // RSS 订阅：总开关 / 条数 / 默认板块 / 默认标签
        'rss_enable' => '1',
        'rss_limit' => '20',
        'rss_forum' => '0',
        'rss_tag' => '0',
        'rss_title' => '',
        'reader_enable' => '1',
        'reader_title' => 'RSS 阅读',
        'reader_limit' => '20',
        'reader_sources' => '',
        // 前台布局：classic 经典 / island 岛屿（左侧菜单 + 内容区，预览）
        'site_layout' => 'island',
        // 首页指向的菜单 ID：0 表示默认首页（最新帖子），>0 表示跳转到该菜单链接
        // 默认首页：菜单 id=1「帖子」（/guide 帖子流）
        'home_menu_id' => '1',
        // 岛屿布局左侧菜单：每行「类型|标题|链接」，类型 posts/forums/tags/link/divider
        'island_menu' => "posts|帖子\nforums|板块分区\ntags|标签",
        // 三栏布局右侧栏模块（与双栏侧边栏互相独立）
        'island_sidebar_modules' => 'newthread,about,calendar,stats,rank,checkin,newest_users,newest_threads,tags,links',
        'island_sidebar_side' => 'left',
        'island_sidebar_width' => '240',
        'island_sidebar_default_hidden' => '0',
        // 板块页顶部聚合"链路"：总开关 + 四个格子类型（JSON）
        'forum_spotlight_enable' => '0',
        'forum_spotlight_items' => '[{"t":"new","title":"最新帖子"},{"t":"reply","title":"最新回复"},{"t":"essence","title":"精华帖"},{"t":"announce","title":"公告"}]',
        'forum_spotlight_limit' => '5',
        'forum_spotlight_ttl' => '60',
        // 列表筛选栏（首页 / 板块页顶部标签）：JSON 数组
        // [{t:'类型', title:'标题', url:'链接（仅 link 类型）', on:1|0}]
        // 类型：new(最新发布) default(最新回复) hot(热门) replies(最多回复) essence(精华)
        //       recommend(推荐帖) avoid(避雷帖) digest(首页推荐) mark:{id}(按帖子标记筛选) link(自定义链接)
        'rank_tabs_enable' => '0',
        'thread_tabs' => '[{"t":"new","title":"最新发布","on":1},{"t":"default","title":"最新回复","on":1},{"t":"hot","title":"热门","on":1},{"t":"replies","title":"最多回复","on":0},{"t":"essence","title":"精华","on":1},{"t":"recommend","title":"推荐","on":1},{"t":"avoid","title":"避雷","on":1}]',
        // 用户排行榜：开关 / 榜单维度 / 展示人数 / 综合权重 / 排除项 / 侧栏卡片
        'leaderboard_enable' => '1',
        'leaderboard_tabs' => 'overall,threads,posts,likes,checkin,money',
        'leaderboard_limit' => '50',
        'leaderboard_hide_admin' => '1',
        'leaderboard_exclude' => '',
        'leaderboard_sidebar' => '1',
        'leaderboard_w_threads' => '10',
        'leaderboard_w_posts' => '3',
        'leaderboard_w_likes' => '2',
        'leaderboard_w_checkin' => '5',
        'leaderboard_w_exp' => '0.1',
        // 侧边栏"关于本站"面板（留空则不显示）
        'about_title' => 'ChatBBS',
        'about_text' => '轻量、快速、无依赖的现代化社区论坛系统，让每一次交流都简单自然。',
        'about_team' => 'WorkBuddy · likeweixue',
    ];

    public static function load(bool $force = false): void
    {
        if (self::$loaded && !$force) {
            return;
        }
        self::$items = self::$defaults;
        if (!Database::connected()) {
            self::$loaded = true;
            return;
        }
        $cache = Cache::get('settings');
        if ($cache && !$force) {
            self::$items = array_merge(self::$items, $cache);
            self::$loaded = true;
            return;
        }
        try {
            $rows = Database::fetchAll('SELECT `key`,`value` FROM ' . Database::table('settings'));
            $data = [];
            foreach ($rows as $row) {
                $data[$row['key']] = $row['value'];
            }
            self::$items = array_merge(self::$items, $data);
            Cache::set('settings', $data, 3600);
        } catch (\Throwable $e) {
            Logger::error('settings load failed: ' . $e->getMessage());
        }
        self::$loaded = true;
    }

    public static function get(?string $key = null, $default = null)
    {
        self::load();
        if ($key === null) {
            return self::$items;
        }
        return self::$items[$key] ?? $default;
    }

    public static function set(string $key, $value): void
    {
        self::load();
        self::$items[$key] = $value;
        $exists = Database::value(
            'SELECT id FROM ' . Database::table('settings') . ' WHERE `key` = ?',
            [$key]
        );
        if ($exists) {
            Database::update('settings', ['value' => (string)$value], '`key` = ?', ['k' => $key]);
        } else {
            Database::insert('settings', ['key' => $key, 'value' => (string)$value]);
        }
        Cache::forget('settings');
    }

    public static function setMany(array $data): void
    {
        foreach ($data as $k => $v) {
            self::set($k, $v);
        }
        Cache::forget('settings');
    }

    public static function all(): array
    {
        self::load();
        return self::$items;
    }

    public static function sensitiveWords(): array
    {
        $raw = (string)self::get('sensitive_words', '');
        $raw = str_replace(["\r", "\n", '，'], ["", "\n", ','], $raw);
        $words = array_filter(array_map('trim', preg_split('/[,\n]/', $raw)));
        return array_values($words);
    }
}
