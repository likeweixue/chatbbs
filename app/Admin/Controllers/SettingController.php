<?php

declare(strict_types=1);

namespace App\Admin\Controllers;

use App\Admin\AdminUI;
use App\Admin\BaseAdmin;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Mailer;
use App\Core\Request;
use App\Core\Security;
use App\Core\Session;
use App\Core\Settings;
use App\Models\Forum;
use App\Services\Island;
use App\Models\Notification;
use App\Models\User;

/**
 * 论坛设置：站点 / 功能 / 货币 / 权限 / 菜单 / 邮箱 / 通知
 */
class SettingController extends BaseAdmin
{
    /* ================== 站点设置 ================== */
    public function settings(): string
    {
        $themes = self::scanThemes();
        $html = '<div class="adm-panel"><div class="adm-panel-head">站点设置</div><div class="adm-panel-body">'
            . AdminUI::form([
            'action' => admin_url('settings/save'),
            'data' => Settings::all(),
            'hidden' => ['scope' => 'base'],
            'submit' => '保存设置',
            'fields' => [
                ['name' => 'site_name', 'label' => '站点名称'],
                ['name' => 'site_url', 'label' => '站点地址', 'tip' => '留空自动识别，如 https://bbs.example.com（结尾不要带 /）'],
                ['name' => 'site_description', 'label' => '站点描述', 'type' => 'textarea'],
                ['name' => 'site_keywords', 'label' => '关键词', 'tip' => '多个用英文逗号分隔'],
                ['name' => 'home_seo_title', 'label' => '首页 SEO 标题', 'tip' => '留空使用站点名称'],
                ['name' => 'logo_type', 'label' => 'Logo 类型', 'type' => 'select', 'options' => [
                    'text' => '仅文字（推荐，简洁）',
                    'image' => '自定义 Logo 图片',
                ], 'tip' => '选择"自定义 Logo 图片"时，下方上传或填写的图片会替换站点名称位置'],
                ['name' => 'logo_text', 'label' => 'Logo 文字', 'tip' => '留空使用站点名称；配合上方可自定义成任意字样'],
                ['name' => 'site_logo', 'label' => 'Logo 图片', 'type' => 'image', 'tip' => '可直接填写图片地址，也可以选择本地文件上传（上传后自动填入）'],
                ['name' => 'site_favicon', 'label' => '站点图标（Favicon）', 'type' => 'image',
                    'accept' => 'image/*,.ico', 'tip' => '建议 32×32 或 64×64 的 png / ico；留空使用内置复古图标'],
                ['name' => 'site_icp', 'label' => 'ICP 备案号'],
                ['name' => 'site_footer', 'label' => '页脚信息', 'type' => 'textarea', 'tip' => '支持 HTML'],
                ['name' => 'theme', 'label' => '前台主题', 'type' => 'select', 'options' => $themes],
                ['name' => 'url_mode', 'label' => 'URL 模式', 'type' => 'select', 'options' => [
                    'auto' => '自动探测（推荐，不会 404）',
                    'rewrite' => '伪静态（需服务器已配置 rewrite 规则）',
                    'query' => '强制兼容模式（?r=xxx）',
                ], 'tip' => '自动探测：服务器配了伪静态就用简洁地址，没配就自动降级为兼容模式，永远不会出现链接 404。若已按 README 配置好 Nginx/Apache 规则，可手动指定"伪静态"以获得统一美观的地址'],
                ['name' => 'language', 'label' => '语言', 'type' => 'select', 'options' => ['zh-CN' => '简体中文', 'en-US' => 'English']],
                ['name' => 'site_access', 'label' => '访问模式', 'type' => 'select', 'options' => [
                    'all_rw' => '开放浏览与发帖',
                    'all_r_login_w' => '开放浏览，登录后可发帖',
                    'login_rw' => '仅登录用户可访问',
                    'admin_only' => '仅管理员可访问',
                ]],
                ['name' => 'allow_guest_view', 'label' => '游客可浏览', 'type' => 'switch'],
                ['name' => 'site_closed', 'label' => '关闭站点', 'type' => 'switch', 'tip' => '开启后前台显示维护提示'],
                ['name' => 'closed_reason', 'label' => '关闭原因', 'type' => 'textarea'],
                ['name' => 'threads_per_page', 'label' => '每页主题数', 'type' => 'number'],
                ['name' => 'posts_per_page', 'label' => '每页回复数', 'type' => 'number'],
                ['name' => 'sidebar_default_hidden', 'label' => '默认隐藏侧边栏', 'type' => 'switch',
                    'tip' => '开启后，首页、板块页与个人中心默认只显示内容区；访客可点顶栏的侧栏按钮展开，选择会记录在浏览器中'],
                ['name' => 'lang_switch', 'label' => '顶栏语言切换', 'type' => 'switch',
                    'tip' => '开启后前台顶栏显示 🌐 语言切换下拉；关闭则全站固定使用设定的「语言」'],
                ['name' => 'list_compact', 'label' => '帖子列表简洁模式', 'type' => 'switch',
                    'tip' => '开启后首页/板块页的帖子列表不再显示正文摘要，改为紧凑单行显示，列表更清爽'],
                ['name' => 'thread_actions_display', 'label' => '帖子操作按钮显示方式', 'type' => 'select', 'options' => [
                    'hover' => '鼠标悬停时显示（默认）',
                    'always' => '始终显示',
                ], 'tip' => '控制帖子底部操作栏、快速回复框、楼层引用/回复按钮的显示时机：悬停才显示，或一直显示'],
                ['name' => 'forum_layout', 'label' => '板块页布局', 'type' => 'select', 'options' => [
                    'list' => '列表（Discuz 风格，简介 + 最后发表）',
                    'grid' => '网格（一行多个，紧凑）',
                ], 'tip' => '板块总览页（/forums）的展示方式'],
                ['name' => 'forum_grid_cols', 'label' => '网格每行板块数', 'type' => 'number', 'tip' => '仅"网格"布局生效，建议 3 - 5'],
            ],
        ]) . '</div></div>';

        $html .= '<div class="adm-panel"><div class="adm-panel-head">注册协议</div><div class="adm-panel-body">'
            . AdminUI::form([
                'action' => admin_url('settings/save'),
                'data' => Settings::all(),
                'hidden' => ['scope' => 'agreement'],
                'submit' => '保存注册协议',
                'fields' => [
                    ['name' => 'register_agreement', 'label' => '注册时需同意协议', 'type' => 'switch',
                        'tip' => '开启后，注册页会展示用户协议，未勾选则无法注册'],
                    ['name' => 'register_agreement_title', 'label' => '协议名称', 'type' => 'text',
                        'tip' => '展示在注册页勾选框的链接文字上，如《用户协议》'],
                    ['name' => 'register_agreement_text', 'label' => '协议内容', 'type' => 'textarea', 'rows' => 14,
                        'tip' => '支持换行与常见 HTML（加粗、列表、链接等）；留空则注册页只显示勾选框不出弹窗'],
                ],
            ]) . '</div></div>';

        $forumOpts = [0 => '全部板块'] + Forum::options(false);
        $tagOpts = [0 => '全部标签'];
        foreach (Database::fetchAll('SELECT id, name FROM ' . Database::table('tags') . ' ORDER BY threads DESC, id ASC LIMIT 100') as $tg) {
            $tagOpts[(int)$tg['id']] = (string)$tg['name'];
        }
        $html .= '<div class="adm-panel"><div class="adm-panel-head">RSS 订阅</div><div class="adm-panel-body">'
            . AdminUI::form([
                'action' => admin_url('settings/rss'),
                'data' => Settings::all(),
                'submit' => '保存 RSS 设置',
                'fields' => [
                    ['name' => 'rss_enable', 'label' => '启用 RSS', 'type' => 'switch'],
                    ['name' => 'rss_title', 'label' => 'RSS 标题', 'tip' => '留空使用「站点名称 - 最新主题」'],
                    ['name' => 'rss_limit', 'label' => '每次输出条数', 'type' => 'number', 'tip' => '1 - 100，默认 20'],
                    ['name' => 'rss_forum', 'label' => '默认板块', 'type' => 'select', 'options' => $forumOpts,
                        'tip' => '只推送该板块的主题；也可以在订阅地址加 ?forum=ID 临时指定'],
                    ['name' => 'rss_tag', 'label' => '默认标签', 'type' => 'select', 'options' => $tagOpts,
                        'tip' => '只推送该标签的主题；也可以在订阅地址加 ?tag=ID 临时指定'],
                    ['name' => 'reader_enable', 'label' => '启用 RSS 阅读', 'type' => 'switch'],
                    ['name' => 'reader_title', 'label' => '阅读页标题', 'type' => 'text'],
                    ['name' => 'reader_limit', 'label' => '每个源显示条数', 'type' => 'number', 'tip' => '1 - 50'],
                    ['name' => 'reader_sources', 'label' => '订阅源', 'type' => 'textarea', 'tip' => '每行一个：名称|RSS地址；例如：少数派|https://sspai.com/feed'],
                ],
            ])
            . '<div class="adm-form-tip">阅读页：<code>' . h(url('reader')) . '</code><br>订阅地址：<code>' . h(url('rss')) . '</code><br>按板块：<code>' . h(url('rss?forum=1')) . '</code>　按标签：<code>' . h(url('rss?tag=1')) . '</code></div>'
            . '</div></div>';

        return $this->pageView('站点设置', 'settings', $html);
    }

    public function saveNotice(): void
    {
        Settings::setMany([
            'notice_banner_enable' => Request::bool('notice_banner_enable') ? 1 : 0,
            'notice_banner_title' => $this->pure('notice_banner_title', 120),
            'notice_banner_text' => $this->pure('notice_banner_text', 2000),
            'notice_banner_bg' => $this->colorOrEmpty('notice_banner_bg'),
            'notice_banner_color' => $this->colorOrEmpty('notice_banner_color'),
            'notice_banner_auto_close' => (string)max(0, min(3600, Request::int('notice_banner_auto_close', 0))),
        ]);
        \App\Core\Cache::forget('settings');
        $this->log('修改全局通知横幅');
        $this->back('通知横幅已保存');
    }

    /**
     * 保存 RSS 设置
     */
    public function saveRss(): void
    {
        Settings::setMany([
            'rss_enable' => Request::bool('rss_enable') ? 1 : 0,
            'rss_title' => $this->pure('rss_title', 100),
            'rss_limit' => (string)max(1, min(100, Request::int('rss_limit', 20))),
            'rss_forum' => (string)max(0, Request::int('rss_forum')),
            'rss_tag' => (string)max(0, Request::int('rss_tag')),
            'reader_enable' => Request::bool('reader_enable') ? 1 : 0,
            'reader_title' => $this->pure('reader_title', 100) ?: 'RSS 阅读',
            'reader_limit' => (string)max(1, min(50, Request::int('reader_limit', 20))),
            'reader_sources' => $this->pure('reader_sources', 10000),
        ]);
        \App\Core\Cache::forget('settings');
        $this->log('修改 RSS 设置');
        $this->back('RSS 设置已保存');
    }

    /* ================== 安全设置（独立菜单） ================== */
    public function security(): string
    {
        $gdOk = Security::captchaSupported();
        $html = '<div class="adm-alert info">这里集中管理后台登录安全：超级密码（后台独立密码）、无操作自动退出、注册与上传限制等。</div>';
        $html .= $gdOk
            ? '<div class="adm-alert success">图形验证码：已检测到 PHP GD 扩展，可按需开启下方「验证码」选项（默认关闭）。</div>'
            : '<div class="adm-alert error">图形验证码：未检测到 PHP GD 扩展，验证码无法生成与显示。下方验证码选项即使开启也会自动跳过校验，建议保持关闭。</div>';
        $html .= AdminUI::form([
            'action' => admin_url('settings/security/save'),
            'data' => Settings::all(),
            'submit' => '保存安全设置',
            'fields' => [
                ['name' => 'admin_captcha', 'label' => '后台登录验证码', 'type' => 'switch',
                    'tip' => '默认关闭；开启后后台登录需输入图形验证码（需要 PHP GD 扩展，未安装时自动跳过）'],
                ['name' => 'admin_pass_enable', 'label' => '超级密码（进后台二次验证）', 'type' => 'switch',
                    'tip' => '开启后，管理员账号登录成功还需输入一次下方设置的超级密码才能进入后台；即使账号密码泄露也进不了后台'],
                ['name' => 'admin_pass_new', 'label' => '设置超级密码', 'type' => 'password',
                    'tip' => '输入新密码即修改；留空保持原密码不变。若尚未设置过密码，开启开关后必须在此填一次。忘记密码可在数据库 settings 表删除 admin_pass_hash 重置'],
                ['name' => 'admin_pass_confirm', 'label' => '确认超级密码', 'type' => 'password'],
                ['name' => 'admin_timeout', 'label' => '后台无操作退出(分钟)', 'type' => 'number',
                    'tip' => '后台超过该分钟数没有任何操作，就要求重新输入超级密码才能继续（不影响前台登录状态）；填 0 关闭。需先开启超级密码才生效'],
                ['name' => 'login_fail_limit', 'label' => '登录失败上限', 'type' => 'number', 'tip' => '超过后锁定 15 分钟，0 不限制'],
                ['name' => 'register_captcha', 'label' => '前台注册验证码', 'type' => 'switch',
                    'tip' => '默认关闭；开启后注册页需输入图形验证码（需要 PHP GD 扩展，未安装时自动跳过，普通用户仍可正常注册）'],
                ['name' => 'open_register', 'label' => '开放注册', 'type' => 'switch'],
                ['name' => 'email_verify', 'label' => '邮箱验证', 'type' => 'switch'],
                ['name' => 'open_forgot', 'label' => '开放找回密码', 'type' => 'switch'],
                ['name' => 'upload_max_size', 'label' => '上传大小限制(MB)', 'type' => 'number'],
                ['name' => 'upload_allow_ext', 'label' => '允许的后缀', 'type' => 'textarea', 'tip' => '英文逗号分隔，如 jpg,png,zip'],
            ],
        ]);
        return $this->pageView('安全设置', 'settings.security', $html);
    }

    public function saveSecurity(): void
    {
        $data = [];
        foreach (['upload_max_size', 'login_fail_limit'] as $k) {
            $data[$k] = Request::int($k);
        }
        $data['admin_timeout'] = max(0, min(1440, Request::int('admin_timeout', 10)));
        $data['upload_allow_ext'] = $this->pure('upload_allow_ext', 500);
        foreach (['admin_captcha', 'register_captcha', 'open_register', 'email_verify', 'open_forgot'] as $k) {
            $data[$k] = Request::bool($k) ? 1 : 0;
        }
        // 未安装 GD 扩展时验证码无法生成：即使勾选也强制关闭，避免前台用户被卡住
        if (!Security::captchaSupported() && ($data['admin_captcha'] === 1 || $data['register_captcha'] === 1)) {
            $data['admin_captcha'] = 0;
            $data['register_captcha'] = 0;
            Session::flash('error', '未检测到 PHP GD 扩展，验证码无法使用，已自动关闭验证码选项');
        }
        // 超级密码（后台独立密码）
        $data['admin_pass_enable'] = Request::bool('admin_pass_enable') ? 1 : 0;
        $new = (string)Request::raw('admin_pass_new');
        $confirm = (string)Request::raw('admin_pass_confirm');
        $oldHash = (string)Settings::get('admin_pass_hash', '');
        if ($new !== '' || $confirm !== '') {
            if ($new !== $confirm) {
                // 密码不一致时不改动开关，避免误锁
                Session::flash('error', '两次输入的超级密码不一致，其他设置已保存');
                unset($data['admin_pass_enable']);
            } elseif (mb_strlen($new) < 6) {
                Session::flash('error', '超级密码至少 6 位，其他设置已保存');
                unset($data['admin_pass_enable']);
            } else {
                $data['admin_pass_hash'] = password_hash($new, PASSWORD_DEFAULT);
                Session::set('admin_pass_ok', true); // 设置成功后本会话免再次验证
                Session::set('admin_last_active', time());
                Logger::admin('设置后台超级密码');
            }
        } elseif ($data['admin_pass_enable'] === 1 && $oldHash === '') {
            Session::flash('error', '已开启超级密码但未设置密码，请填写并重新保存');
            $data['admin_pass_enable'] = 0;
        }
        Settings::setMany($data);
        \App\Core\Cache::forget('settings');
        $this->log('修改安全设置', implode(',', array_keys($data)));
        $this->back('安全设置已保存');
    }

    public function save(): void
    {
        $scope = (string)Request::post('scope', 'base');
        $data = [];
        if ($scope === 'agreement') {
            $data['register_agreement'] = Request::bool('register_agreement') ? 1 : 0;
            $data['register_agreement_title'] = $this->pure('register_agreement_title', 60);
            if ($data['register_agreement_title'] === '') {
                $data['register_agreement_title'] = '《用户协议》';
            }
            $data['register_agreement_text'] = Security::cleanHtml(Request::raw('register_agreement_text'));
        } elseif ($scope === 'security') {
            // 兼容旧版站点设置页提交的安全设置表单：转发到新的保存逻辑
            $this->saveSecurity();
            return;
        } else {
            foreach (['threads_per_page', 'posts_per_page'] as $k) {
                $data[$k] = max(1, Request::int($k, 20));
            }
            foreach (['site_name', 'site_url', 'site_description', 'site_keywords', 'home_seo_title',
                'logo_type', 'logo_text', 'site_icp', 'theme', 'language', 'site_access',
                'closed_reason', 'url_mode',
                'forum_layout', 'forum_grid_cols', 'thread_actions_display',
            ] as $k) {
                $data[$k] = $this->pure($k, 0);
            }
            // 显示方式只允许 hover / always，非法值回退默认
            if (!in_array($data['thread_actions_display'], ['hover', 'always'], true)) {
                $data['thread_actions_display'] = 'hover';
            }
            $data['site_footer'] = Security::cleanHtml(Request::raw('site_footer'));
            foreach (['allow_guest_view', 'site_closed', 'sidebar_default_hidden', 'list_compact', 'lang_switch'] as $k) {
                $data[$k] = Request::bool($k) ? 1 : 0;
            }
            // Logo / 站点图标上传（保存到 data/uploads/site 下）
            foreach (['site_logo' => 'site_logo_file', 'site_favicon' => 'site_favicon_file'] as $key => $fileKey) {
                $file = Request::file($fileKey);
                if (!$file || empty($file['name']) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                    continue;
                }
                [$ok, $res] = \App\Core\Upload::save($file, 'site', (int)(\App\Core\Auth::id() ?? 0));
                if ($ok) {
                    $data[$key] = (string)$res['url'];
                } else {
                    \App\Core\Session::flash('error', (string)$res);
                }
            }
            // 未被本次上传覆盖时保留原值
            if (!isset($data['site_logo'])) {
                $data['site_logo'] = $this->pure('site_logo', 255);
            }
            if (!isset($data['site_favicon'])) {
                $data['site_favicon'] = $this->pure('site_favicon', 255);
            }
        }
        Settings::setMany($data);
        \App\Core\Cache::forget('settings');
        $this->log('修改站点设置(' . $scope . ')', implode(',', array_keys($data)));
        $this->back('设置已保存');
    }


    /* ================== 功能开关 ================== */
    public function features(): string
    {
        $html = AdminUI::form([
            'action' => admin_url('settings/features/save'),
            'data' => Settings::all(),
            'submit' => '保存功能开关',
            'fields' => [
                ['name' => 'thread_audit', 'label' => '主题需审核', 'type' => 'switch'],
                ['name' => 'allow_user_tag', 'label' => '允许用户自建标签', 'type' => 'switch'],
                ['name' => 'say_enable', 'label' => '启用说说', 'type' => 'switch'],
                ['name' => 'say_audit', 'label' => '说说需审核', 'type' => 'switch'],
                ['name' => 'say_allow_image', 'label' => '说说支持图片', 'type' => 'switch'],
                ['name' => 'say_allow_comment', 'label' => '说说支持评论', 'type' => 'switch'],
                ['name' => 'say_allow_like', 'label' => '说说支持点赞', 'type' => 'switch'],
                ['name' => 'say_on_home', 'label' => '首页展示说说', 'type' => 'switch'],
                ['name' => 'recommend_enable', 'label' => '启用推荐/避雷', 'type' => 'switch'],
                ['name' => 'checkin_enable', 'label' => '启用签到', 'type' => 'switch'],
                ['name' => 'shop_enable', 'label' => '启用商城', 'type' => 'switch',
                    'tip' => '关闭后前台不显示商城菜单入口，访问 /shops 会提示未启用'],
                ['name' => 'blog_enable', 'label' => '启用博客', 'type' => 'switch',
                    'tip' => '关闭后前台不显示博客菜单入口，访问 /blog 会提示未启用'],
                ['name' => 'circle_enable', 'label' => '启用圈子', 'type' => 'switch',
                    'tip' => '关闭后前台不显示圈子菜单入口，访问 /circles 会提示未启用'],
                ['name' => 'wiki_enable', 'label' => '启用维基', 'type' => 'switch',
                    'tip' => '关闭后前台不显示维基菜单入口，访问 /wiki 会提示未启用'],
                ['name' => 'reply_preview_count', 'label' => '楼层回复默认展示条数', 'type' => 'number',
                    'tip' => '帖子详情页每层楼下的"楼中楼"回复默认显示几条，超出的部分由"展开其余 N 条回复"按钮展开（例如填 5，则第 6 条起需要展开）'],
                ['name' => 'editor_default_mode', 'label' => '编辑器默认模式', 'type' => 'select',
                    'options' => ['rich' => '富文本（站点自带，默认）', 'markdown' => 'Markdown'],
                    'tip' => '用户仍可在编辑器右上角自行切换富文本 / Markdown'],
                ['name' => 'chat_enable', 'label' => '启用聊天（群聊）', 'type' => 'switch',
                    'tip' => '关闭后用户仍可单聊，但不能建群 / 加群'],
                ['name' => 'lan_enable', 'label' => '启用「附近的人」', 'type' => 'switch',
                    'tip' => '按 IP 网段判定同一局域网（IPv4 取 /24）；关闭后聊天页不再显示「附近的人」'],
                ['name' => 'lan_discover_default', 'label' => '新用户默认可被发现', 'type' => 'switch',
                    'tip' => '开启后新注册用户默认出现在「附近的人」里（用户可自行关闭）'],
                ['name' => 'chat_poll_interval', 'label' => '聊天轮询间隔(ms)', 'type' => 'number',
                    'tip' => '客户端拉取新消息的间隔，默认 5000 毫秒；越小越实时、请求越多（下限 2000）'],
                ['name' => 'chat_group_max', 'label' => '每人最多加入群数', 'type' => 'number'],
                ['name' => 'live_enable', 'label' => '准实时刷新', 'type' => 'switch',
                    'tip' => '开启后，首页/板块页的新帖、帖子页的新回复与点赞数、未读角标会自动刷新，无需手动按 F5；关闭则恢复为需刷新页面才能看到更新'],
                ['name' => 'live_poll_interval', 'label' => '准实时刷新间隔(ms)', 'type' => 'number',
                    'tip' => '客户端检查新内容的间隔，默认 3000 毫秒（约 3 秒）；越小越接近实时、服务器请求越多，建议 2000 - 10000（下限 1500）'],
            ],
        ]);
        return $this->pageView('功能开关', 'settings.features', $html);
    }

    public function saveFeatures(): void
    {
        $switches = [
            'thread_audit', 'allow_user_tag', 'say_enable', 'say_audit', 'say_allow_image',
            'say_allow_comment', 'say_allow_like', 'say_on_home', 'recommend_enable', 'checkin_enable',
            'shop_enable', 'blog_enable', 'circle_enable', 'wiki_enable',
            'chat_enable', 'lan_enable', 'lan_discover_default', 'live_enable',
        ];
        $data = [];
        foreach ($switches as $k) {
            $data[$k] = Request::bool($k) ? 1 : 0;
        }
        $data['reply_preview_count'] = max(1, Request::int('reply_preview_count', 5));
        $data['editor_default_mode'] = Request::post('editor_default_mode', 'rich') === 'markdown' ? 'markdown' : 'rich';
        $data['chat_poll_interval'] = max(2000, min(30000, Request::int('chat_poll_interval', 5000) ?: 5000));
        $data['chat_group_max'] = max(1, min(500, Request::int('chat_group_max', 30) ?: 30));
        $data['live_poll_interval'] = max(1500, min(60000, Request::int('live_poll_interval', 3000) ?: 3000));
        Settings::setMany($data);
        \App\Core\Cache::forget('settings');
        $this->log('修改功能开关');
        $this->back('功能开关已保存');
    }

    /* ================== 货币规则 ================== */
    public function currency(): string
    {
        $html = '<div class="adm-panel"><div class="adm-panel-head">货币规则</div><div class="adm-panel-body">'
            . AdminUI::form([
            'action' => admin_url('settings/currency/save'),
            'data' => Settings::all(),
            'submit' => '保存货币规则',
            'fields' => [
                ['name' => 'currency_name', 'label' => '货币名称',
                    'tip' => '可自定义成任意叫法，例如：金币、积分、软妹币、美刀、银两…（全站「我的余额 / 发帖奖励 / 附件售价」等处统一显示）'],
                ['name' => 'currency_symbol', 'label' => '货币符号（可选）',
                    'tip' => '留空显示「数字 + 货币名称」（如 12.00 软妹币）；填写后显示「符号 + 数字」（如 ¥12.00）'],
                ['name' => 'currency_unit', 'label' => '货币单位', 'tip' => '如：枚、分'],
                ['name' => 'reward_thread', 'label' => '发帖奖励', 'type' => 'number', 'step' => '0.01'],
                ['name' => 'reward_post', 'label' => '回复奖励', 'type' => 'number', 'step' => '0.01'],
                ['name' => 'reward_checkin', 'label' => '签到基础奖励', 'type' => 'number', 'step' => '0.01'],
                ['name' => 'reward_checkin_extra', 'label' => '签到递增奖励', 'type' => 'number', 'step' => '0.01',
                    'tip' => '每连续 7 天额外增加的奖励'],
                ['name' => 'reward_register', 'label' => '注册赠送', 'type' => 'number', 'step' => '0.01'],
                ['name' => 'say_reward', 'label' => '发布说说奖励', 'type' => 'number', 'step' => '0.01'],
            ],
        ]) . '</div></div>';
        $html .= '<div class="adm-panel"><div class="adm-panel-head">连续签到奖励预览</div><div class="adm-panel-body tight">'
            . '<table class="adm-table"><thead><tr><th>连续天数</th><th>当日奖励</th><th>额外奖励</th><th>合计</th></tr></thead><tbody>';
        foreach ([1, 3, 7, 15, 30] as $c) {
            $base = (float)Settings::get('reward_checkin', 3);
            $extra = (float)Settings::get('reward_checkin_extra', 1);
            $bonus = $c >= 30 ? 20 : ($c >= 7 ? 10 : ($c >= 3 ? 5 : 0));
            $total = $base + floor($c / 7) * $extra + $bonus;
            $html .= '<tr><td>第 ' . $c . ' 天</td><td>' . ($base + floor($c / 7) * $extra) . '</td>'
                . '<td>' . ($bonus ? '<span class="adm-tag orange">+' . $bonus . '</span>' : '-') . '</td>'
                . '<td><b>' . $total . '</b></td></tr>';
        }
        $html .= '</tbody></table></div></div>';
        return $this->pageView('货币规则', 'settings.currency', $html);
    }

    public function saveCurrency(): void
    {
        $data = [
            'currency_name' => $this->pure('currency_name', 20),
            'currency_symbol' => $this->pure('currency_symbol', 8),
            'currency_unit' => $this->pure('currency_unit', 20),
            'reward_thread' => (float)Request::input('reward_thread', 0),
            'reward_post' => (float)Request::input('reward_post', 0),
            'reward_checkin' => (float)Request::input('reward_checkin', 0),
            'reward_checkin_extra' => (float)Request::input('reward_checkin_extra', 0),
            'reward_register' => (float)Request::input('reward_register', 0),
            'say_reward' => (float)Request::input('say_reward', 0),
        ];
        Settings::setMany($data);
        \App\Core\Cache::forget('settings');
        $this->log('修改货币规则');
        $this->back('货币规则已保存');
    }

    /* ================== 权限设置 ================== */
    public function permissions(): string
    {
        $groups = User::groups();
        $perms = self::permissionList();

        $html = '<form method="post" action="' . h(admin_url('settings/permissions/save')) . '">';
        $html .= csrf_field();
        // 锚点字段：即使所有权限都被取消（POST 中没有 perm 键）也能识别为一次合法提交
        $html .= '<input type="hidden" name="perm_submitted" value="1">';
        $html .= '<div class="adm-table-wrap"><table class="adm-table"><thead><tr><th style="width:200px">权限</th>';
        foreach ($groups as $g) {
            $html .= '<th style="text-align:center">' . h((string)$g['name']) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($perms as $key => $label) {
            $html .= '<tr><td>' . h($label) . '<div class="muted" style="font-size:12px">' . h($key) . '</div></td>';
            foreach ($groups as $g) {
                $has = in_array($key, \App\Core\Auth::groupPerms((int)$g['id']), true);
                $checked = $has || (int)$g['id'] <= 2 ? ' checked' : '';
                $html .= '<td style="text-align:center"><input type="checkbox" name="perm[' . (int)$g['id'] . '][]" value="' . h($key) . '"' . $checked . '></td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table></div>';
        $html .= '<div class="adm-form-actions" style="padding-left:0">'
            . '<button class="adm-btn primary" type="submit">保存权限</button></div></form>';

        return $this->pageView('权限设置', 'settings.permissions', $html);
    }

    public function savePermissions(): void
    {
        $perm = Request::post('perm');
        if (!is_array($perm)) {
            if (Request::post('perm_submitted') !== '1') {
                $this->back('没有可保存的权限', 'error');
            }
            $perm = [];
        }
        $posted = [];
        foreach ($perm as $gid => $list) {
            $posted[(int)$gid] = is_array($list)
                ? array_values(array_unique(array_map('strval', $list)))
                : [];
        }
        // 必须遍历全部用户组：某组的权限被全部取消时，POST 里不会出现该组的 perm[gid]，
        // 只遍历提交数据会导致该组原权限无法清空（保存后刷新又恢复原状）。
        // 管理员 / 超级版主默认拥有全部权限（Auth::isAdmin 直接放行），跳过不改。
        foreach (User::groups() as $g) {
            $gid = (int)$g['id'];
            if ($gid <= 2) {
                continue;
            }
            $list = $posted[$gid] ?? [];
            Database::update(
                'user_groups',
                ['permissions' => json_encode($list, JSON_UNESCAPED_UNICODE)],
                'id = ?',
                ['i' => $gid]
            );
        }
        \App\Core\Cache::flush();
        $this->log('修改用户组权限');
        $this->back('权限已保存');
    }

    /* ================== 菜单管理 ================== */
    public function menus(): string
    {
        $all = Database::fetchAll('SELECT * FROM ' . Database::table('menus') . ' ORDER BY sort_order ASC, id ASC');
        // 管理后台入口固定在头像下拉菜单，不参与「菜单管理」，历史遗留的 /admin 行直接不展示
        $all = array_values(array_filter($all, static fn($r) => !is_admin_menu_url((string)($r['url'] ?? ''))));
        $homeMenuId = (int)Settings::get('home_menu_id', 0);

        // 按父子关系展开成带层级的列表（仅两级）
        $byParent = [];
        foreach ($all as $r) {
            $byParent[(int)$r['parent_id']][] = $r;
        }
        $flat = [];
        $walk = static function (int $pid, int $depth) use (&$walk, &$byParent, &$flat): void {
            foreach ($byParent[$pid] ?? [] as $r) {
                $r['_depth'] = $depth;
                $flat[] = $r;
                if ($depth < 1) {
                    $walk((int)$r['id'], $depth + 1);
                }
            }
        };
        $walk(0, 0);

        $html = '<form id="menu-home-form" method="post" action="' . h(admin_url('menus/home')) . '" style="margin:0">' . csrf_field() . '</form>'
            . '<div class="adm-toolbar"><span class="adm-form-tip" style="margin:0">点「＋」可给该菜单添加子菜单；也可以直接拖动菜单到另一个菜单上，把它变成子菜单。</span><div class="spacer"></div>'
            . '<button class="adm-btn primary" type="button" data-menu-add>新增菜单</button>'
            . '<button class="adm-btn" type="submit" form="menu-home-form">保存首页</button></div>';
        $html .= '<div id="menu-root-drop" class="adm-menu-root-drop">拖到这里 → 设为顶级菜单</div>';
        $html .= AdminUI::table([
            'primary' => 'id',
            'rows' => $flat,
            'row_attrs' => fn($r) => ' class="adm-menu-row' . ((int)($r['_depth'] ?? 0) > 0 ? ' is-child' : '') . '" draggable="true" data-menu-id="' . (int)$r['id'] . '" data-menu-parent="' . (int)$r['parent_id'] . '"',
            'columns' => [
                ['key' => 'id', 'label' => 'ID', 'width' => '60px'],
                ['key' => 'title', 'label' => '菜单名称', 'render' => function ($r) {
                    $depth = (int)($r['_depth'] ?? 0);
                    return ($depth > 0 ? '<span class="adm-menu-indent">└ </span>' : '') . h((string)$r['title']);
                }],
                ['key' => 'url', 'label' => '链接地址', 'width' => '220px'],
                ['key' => 'target', 'label' => '打开方式', 'width' => '80px'],
                ['key' => 'visible', 'label' => '显示', 'width' => '70px', 'render' => fn($r) => (int)$r['visible'] === 1
                    ? '<span class="adm-tag green">是</span>' : '<span class="adm-tag gray">否</span>'],
                ['key' => 'home', 'label' => '首页', 'width' => '60px', 'render' => fn($r) => '<input type="radio" name="home_menu_id" value="' . (int)$r['id'] . '" form="menu-home-form"' . ($homeMenuId === (int)$r['id'] ? ' checked' : '') . '>'],
                ['key' => 'add', 'label' => '子菜单', 'width' => '56px', 'render' => fn($r) => (int)($r['_depth'] ?? 0) === 0
                    ? '<button type="button" class="adm-link" data-menu-add-parent="' . (int)$r['id'] . '" title="添加子菜单">＋</button>' : ''],
                ['key' => 'sort_order', 'label' => '排序', 'width' => '60px'],
            ],
            'actions' => [
                ['label' => '编辑', 'url' => admin_url('menus?edit={id}')],
                ['label' => '删除', 'url' => admin_url('menus/delete/{id}'), 'type' => 'post', 'class' => 'danger', 'confirm' => '确定删除该菜单？'],
            ],
        ]);

        $edit = null;
        $editId = Request::int('edit');
        if ($editId > 0) {
            $edit = Database::fetch('SELECT * FROM ' . Database::table('menus') . ' WHERE id = ?', [$editId]) ?: null;
        }
        $presetParent = Request::int('parent');
        if ($edit) {
            $presetParent = (int)$edit['parent_id'];
        }
        $parentOpts = [0 => '（顶级菜单）'];
        foreach ($flat as $r) {
            if ((int)($r['_depth'] ?? 0) !== 0) continue;
            if ($edit && (int)$r['id'] === $editId) continue;
            $parentOpts[(int)$r['id']] = (string)$r['title'];
        }

        // 菜单编辑弹窗：把每行数据以 JSON 交给前端，点击「编辑 / 新增」直接弹窗填写，无需滚动到底部
        $menuMap = [];
        foreach ($all as $r) {
            $menuMap[(int)$r['id']] = [
                'id' => (int)$r['id'],
                'title' => (string)$r['title'],
                'url' => (string)$r['url'],
                'icon' => (string)($r['icon'] ?? ''),
                'target' => (string)($r['target'] ?? '_self'),
                'visible' => (int)$r['visible'],
                'sort_order' => (int)$r['sort_order'],
                'parent_id' => (int)$r['parent_id'],
            ];
        }
        $html .= '<div class="adm-modal-mask hide" id="menu-form-modal" role="dialog" aria-modal="true">'
            . '<div class="adm-modal" style="width:min(560px,calc(100vw - 32px));max-height:90vh;overflow:auto">'
            . '<h3 id="menu-modal-title">' . ($edit ? '编辑菜单' : '新增菜单') . '</h3>'
            . '<div id="menu-modal-body">'
            . AdminUI::form([
                'action' => admin_url('menus/save'),
                'data' => array_merge($edit ?? [], ['parent_id' => $presetParent]),
                'hidden' => ['id' => $edit['id'] ?? 0],
                'submit' => '保存',
                'fields' => [
                    ['name' => 'title', 'label' => '菜单名称'],
                    ['name' => 'parent_id', 'label' => '上级菜单', 'type' => 'select', 'options' => $parentOpts,
                        'tip' => '选择顶级菜单后，本菜单会变成它的二级菜单'],
                    ['name' => 'url', 'label' => '链接地址', 'tip' => '站内以 / 开头，外链需完整 http(s)://'],
                    ['name' => 'icon', 'label' => '图标', 'tip' => 'emoji 或图标 class'],
                    ['name' => 'target', 'label' => '打开方式', 'type' => 'select', 'options' => ['_self' => '当前窗口', '_blank' => '新窗口']],
                    ['name' => 'visible', 'label' => '显示', 'type' => 'switch'],
                    ['name' => 'sort_order', 'label' => '排序', 'type' => 'number'],
                ],
            ])
            . '</div><div class="adm-modal-actions"><button type="button" class="adm-btn" data-menu-modal-close>取消</button></div>'
            . '</div></div>'
            . '<script>window.CB_MENU_MAP=' . json_encode($menuMap, JSON_UNESCAPED_UNICODE) . ';window.CB_MENU_PARENT_OPTS=' . json_encode($parentOpts, JSON_UNESCAPED_UNICODE) . ';</script>';

        $initialEditId = (int)($edit['id'] ?? 0);
        $menuModalJs = <<<'JS'
<script>
(function () {
  // 菜单编辑 / 新增弹窗
  var modal = document.getElementById("menu-form-modal");
  var titleEl = document.getElementById("menu-modal-title");
  var form = modal ? modal.querySelector("form.adm-form") : null;
  function setVal(name, value) {
    if (!form) return;
    var el = form.querySelector('[name="' + name + '"]');
    if (!el) return;
    if (el.type === "checkbox") { el.checked = !!value; }
    else { el.value = (value == null ? "" : value); }
  }
  function fill(parentId, data) {
    if (!form) return;
    form.reset();
    var d = data || {};
    setVal("id", d.id || 0);
    setVal("title", d.title || "");
    setVal("url", d.url || "");
    setVal("icon", d.icon || "");
    setVal("target", d.target || "_self");
    setVal("visible", d.id ? (d.visible ? 1 : 0) : 1);
    setVal("sort_order", d.sort_order || 0);
    var sel = form.querySelector('[name="parent_id"]');
    if (sel) {
      var opts = window.CB_MENU_PARENT_OPTS || {};
      sel.innerHTML = "";
      Object.keys(opts).forEach(function (k) {
        if (d.id && parseInt(k, 10) === parseInt(d.id, 10)) return;
        var o = document.createElement("option");
        o.value = k; o.textContent = opts[k];
        if (String(k) === String(parentId)) o.selected = true;
        sel.appendChild(o);
      });
    }
    if (titleEl) titleEl.textContent = (d.id ? "编辑菜单" : "新增菜单");
    modal.classList.remove("hide");
  }
  document.addEventListener("click", function (e) {
    if (e.target.closest("[data-menu-modal-close]") || e.target === modal) {
      if (modal) modal.classList.add("hide");
      return;
    }
    var add = e.target.closest("[data-menu-add]");
    if (add) { e.preventDefault(); fill(0, null); return; }
    var addChild = e.target.closest("[data-menu-add-parent]");
    if (addChild) { e.preventDefault(); fill(parseInt(addChild.getAttribute("data-menu-add-parent"), 10) || 0, null); return; }
    var edit = e.target.closest('a[href*="edit="]');
    if (edit) {
      e.preventDefault();
      var m = String(edit.getAttribute("href") || "").match(/edit=(\d+)/);
      var id = m ? parseInt(m[1], 10) : 0;
      var row = (window.CB_MENU_MAP || {})[id] || {};
      fill(row.parent_id || 0, row);
    }
  });
  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape" && modal && !modal.classList.contains("hide")) modal.classList.add("hide");
  });
  // 直接以 ?edit= 打开时自动弹窗
  var initialId = __INITIAL_EDIT_ID__;
  if (initialId > 0 && form) {
    var row = (window.CB_MENU_MAP || {})[initialId] || {};
    fill(row.parent_id || 0, row);
  }
})();
</script>
JS;
        $menuModalJs = str_replace('__INITIAL_EDIT_ID__', (string)$initialEditId, $menuModalJs);
        $html .= $menuModalJs;
        $html .= '<script>
        (function () {
          var dragId = 0;
          var root = document.getElementById("menu-root-drop");
          function dropPos(tr, e) {
            var r = tr.getBoundingClientRect();
            var y = e.clientY - r.top;
            if (y < r.height * 0.32) return "before";
            if (y > r.height * 0.68) return "after";
            return "child";
          }
          function clearMarks(tr) {
            tr.classList.remove("is-drop-target", "is-drop-before", "is-drop-after");
          }
          document.querySelectorAll(".adm-menu-row").forEach(function (tr) {
            tr.addEventListener("dragstart", function (e) {
              dragId = tr.getAttribute("data-menu-id");
              e.dataTransfer.setData("text/plain", dragId);
              tr.classList.add("is-dragging");
            });
            tr.addEventListener("dragend", function () { tr.classList.remove("is-dragging"); dragId = 0; });
            tr.addEventListener("dragover", function (e) {
              e.preventDefault();
              var pos = dropPos(tr, e);
              clearMarks(tr);
              tr.classList.add(pos === "child" ? "is-drop-target" : (pos === "before" ? "is-drop-before" : "is-drop-after"));
            });
            tr.addEventListener("dragleave", function () { clearMarks(tr); });
            tr.addEventListener("drop", function (e) {
              e.preventDefault();
              var pos = dropPos(tr, e);
              clearMarks(tr);
              var id = dragId || e.dataTransfer.getData("text/plain");
              var target = tr.getAttribute("data-menu-id");
              if (!id || !target || id === target) return;
              move(id, target, pos);
            });
          });
          if (root) {
            root.addEventListener("dragover", function (e) { e.preventDefault(); root.classList.add("is-drop-target"); });
            root.addEventListener("dragleave", function () { root.classList.remove("is-drop-target"); });
            root.addEventListener("drop", function (e) {
              e.preventDefault(); root.classList.remove("is-drop-target");
              var id = dragId || e.dataTransfer.getData("text/plain");
              if (id) move(id, 0, "root");
            });
          }
          function move(id, target, position) {
            fetch("' . admin_url('menus/move') . '", {
              method: "POST",
              headers: { "Content-Type": "application/x-www-form-urlencoded", "X-Requested-With": "XMLHttpRequest" },
              body: "_csrf=" + encodeURIComponent(window.CB_ADMIN_CSRF || "") + "&id=" + encodeURIComponent(id) + "&target_id=" + encodeURIComponent(target) + "&position=" + encodeURIComponent(position)
            }).then(function (r) { return r.json(); }).then(function (res) {
              if (res.ok) location.reload(); else alert(res.msg || "移动失败");
            }).catch(function () { alert("网络异常"); });
          }
        })();
        </script>';

        return $this->pageView('菜单管理', 'menus', $html);
    }

    public function menuSave(): void
    {
        $id = Request::int('id');
        $parentId = Request::int('parent_id', 0);
        if ($parentId === $id) {
            $parentId = 0;
        }
        if ($parentId > 0) {
            $parent = Database::fetch('SELECT id, parent_id FROM ' . Database::table('menus') . ' WHERE id = ?', [$parentId]);
            if (!$parent || (int)$parent['parent_id'] !== 0) {
                $parentId = 0;
            }
        }
        $data = [
            'title' => $this->pure('title', 80),
            'url' => $this->pure('url', 255),
            'icon' => $this->pure('icon', 100),
            'target' => Request::post('target', '_self') === '_blank' ? '_blank' : '_self',
            'visible' => Request::bool('visible') ? 1 : 0,
            'sort_order' => Request::int('sort_order'),
            'parent_id' => $parentId,
        ];
        if ($data['title'] === '') {
            $this->back('菜单名称不能为空', 'error');
        }
        if (is_admin_menu_url($data['url'])) {
            $this->back('管理后台入口已固定在头像下拉菜单中，无需也不可添加为导航菜单', 'error');
        }
        if ($id > 0) {
            Database::update('menus', $data, 'id = ?', ['i' => $id]);
        } else {
            Database::insert('menus', $data);
        }
        $this->log('保存菜单', $data['title']);
        $this->back('菜单已保存');
    }

    /** 拖动菜单：排序（before / after）或挂为子菜单（child） */
    public function menuMove(): void
    {
        $id = Request::int('id');
        $targetId = Request::int('target_id', 0);
        $position = (string)Request::post('position', '');
        $row = $id > 0 ? Database::fetch('SELECT * FROM ' . Database::table('menus') . ' WHERE id = ?', [$id]) : null;
        if (!$row) {
            $this->json(['ok' => false, 'msg' => '菜单不存在']);
        }

        // 兼容旧参数：parent_id 直接挂载
        if ($position === '' && $targetId === 0) {
            $parentId = Request::int('parent_id', 0);
            if ($parentId === $id) {
                $this->json(['ok' => false, 'msg' => '不能挂到自己下面']);
            }
            if ($parentId > 0) {
                $parent = Database::fetch('SELECT id, parent_id FROM ' . Database::table('menus') . ' WHERE id = ?', [$parentId]);
                if (!$parent || (int)$parent['parent_id'] !== 0) {
                    $this->json(['ok' => false, 'msg' => '只能挂到顶级菜单下']);
                }
            }
            if ($parentId > 0 && (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('menus') . ' WHERE parent_id = ?', [$id])) {
                $this->json(['ok' => false, 'msg' => '该菜单还有子菜单，不能移动为二级菜单']);
            }
            Database::update('menus', ['parent_id' => $parentId, 'sort_order' => $this->nextSort($parentId)], 'id = ?', ['i' => $id]);
            $this->json(['ok' => true]);
        }

        // 拖到顶部空白：放到顶级菜单末尾
        if ($position === 'root' || ($targetId === 0 && $position === 'after')) {
            if ((int)Database::value('SELECT COUNT(*) FROM ' . Database::table('menus') . ' WHERE parent_id = ?', [$id])) {
                $this->json(['ok' => false, 'msg' => '该菜单还有子菜单，不能移动为顶级菜单']);
            }
            Database::update('menus', ['parent_id' => 0, 'sort_order' => $this->nextSort(0)], 'id = ?', ['i' => $id]);
            $this->json(['ok' => true]);
        }

        $target = Database::fetch('SELECT * FROM ' . Database::table('menus') . ' WHERE id = ?', [$targetId]);
        if (!$target) {
            $this->json(['ok' => false, 'msg' => '目标菜单不存在']);
        }

        if ($position === 'child') {
            if ((int)$target['parent_id'] !== 0) {
                $this->json(['ok' => false, 'msg' => '只能挂到顶级菜单下']);
            }
            if ((int)Database::value('SELECT COUNT(*) FROM ' . Database::table('menus') . ' WHERE parent_id = ?', [$id])) {
                $this->json(['ok' => false, 'msg' => '该菜单还有子菜单，不能移动为二级菜单']);
            }
            Database::update('menus', ['parent_id' => (int)$target['id'], 'sort_order' => $this->nextSort((int)$target['id'])], 'id = ?', ['i' => $id]);
            $this->json(['ok' => true]);
        }

        if (!in_array($position, ['before', 'after'], true)) {
            $this->json(['ok' => false, 'msg' => '未知的拖拽位置']);
        }
        if ($targetId === $id) {
            $this->json(['ok' => false, 'msg' => '不能拖到自己旁边']);
        }
        // 不能把父菜单拖到自己的子菜单旁边（会形成三级）
        if ((int)$target['parent_id'] === $id) {
            $this->json(['ok' => false, 'msg' => '不能移动到自己的子菜单下']);
        }
        if ($position === 'after' && (int)Database::value('SELECT COUNT(*) FROM ' . Database::table('menus') . ' WHERE parent_id = ?', [$id])) {
            $this->json(['ok' => false, 'msg' => '该菜单还有子菜单，不能移动为同级菜单']);
        }
        $parentId = (int)$target['parent_id'];
        $siblings = Database::fetchAll(
            'SELECT id FROM ' . Database::table('menus') . ' WHERE parent_id = ? AND id <> ? ORDER BY sort_order, id',
            [$parentId, $id]
        );
        $ids = array_map(static fn($r) => (int)$r['id'], $siblings);
        $idx = array_search($targetId, $ids, true);
        if ($idx === false) {
            $this->json(['ok' => false, 'msg' => '目标不在同一级']);
        }
        $insertAt = $position === 'before' ? (int)$idx : (int)$idx + 1;
        array_splice($ids, $insertAt, 0, [$id]);
        foreach ($ids as $i => $mid) {
            Database::update('menus', ['parent_id' => $parentId, 'sort_order' => ($i + 1) * 10], 'id = ?', ['i' => $mid]);
        }
        $this->json(['ok' => true]);
    }

    private function nextSort(int $parentId): int
    {
        $max = (int)Database::value('SELECT MAX(sort_order) FROM ' . Database::table('menus') . ' WHERE parent_id = ?', [$parentId]);
        return $max + 10;
    }

    public function menuHome(): void
    {
        $id = Request::int('home_menu_id', 0);
        if ($id === 0) {
            Settings::set('home_menu_id', '0');
            $this->log('取消首页菜单跳转');
            $this->back('已恢复默认首页');
        }
        $menu = Database::fetch('SELECT id FROM ' . Database::table('menus') . ' WHERE id = ?', [$id]);
        if (!$menu) {
            $this->back('菜单不存在', 'error');
        }
        Settings::set('home_menu_id', (string)$id);
        \App\Core\Cache::forget('settings');
        $this->log('设置首页菜单', 'ID:' . $id);
        $this->back('首页菜单已保存');
    }

    public function menuDelete(int $id): void
    {
        Database::update('menus', ['parent_id' => 0], 'parent_id = ?', ['p' => $id]);
        Database::delete('menus', 'id = ?', ['i' => $id]);
        $this->log('删除菜单', 'ID:' . $id);
        $this->back('菜单已删除');
    }

    /* ================== 列表筛选管理 ================== */
    /**
     * 可选的内置筛选类型
     */
    public static function tabTypes(): array
    {
        $types = [
            'new' => '最新发布（按发布时间）',
            'default' => '最新回复（按最后回复）',
            'hot' => '热门（按浏览量）',
            'replies' => '最多回复',
            'essence' => '精华帖',
            'recommend' => '推荐帖（被推荐过的帖子）',
            'avoid' => '避雷帖（被标记避雷的帖子）',
            'rank' => '排行榜（下拉：最多回复 / 点赞 / 浏览）',
            'digest' => '首页推荐帖',
            'link' => '自定义链接（跳转到任意地址）',
        ];
        foreach (Database::fetchAll('SELECT id, name FROM ' . Database::table('thread_marks') . ' ORDER BY sort_order, id') as $m) {
            $types['mark:' . (int)$m['id']] = '帖子标记：' . (string)$m['name'];
        }
        return $types;
    }

    private static function parseTabs(): array
    {
        $raw = (string)Settings::get('thread_tabs', '');
        $items = json_decode($raw, true);
        if (!is_array($items)) {
            $items = [
                ['t' => 'new', 'title' => '最新发布', 'on' => 1],
                ['t' => 'default', 'title' => '最新回复', 'on' => 1],
                ['t' => 'hot', 'title' => '热门', 'on' => 1],
                ['t' => 'essence', 'title' => '精华', 'on' => 1],
                ['t' => 'recommend', 'title' => '推荐', 'on' => 1],
                ['t' => 'avoid', 'title' => '避雷', 'on' => 1],
            ];
        }
        return array_values(array_filter($items, static fn($i) => is_array($i)));
    }

    public function listTabs(): string
    {
        $items = self::parseTabs();
        $types = self::tabTypes();

        $html = '<div class="adm-panel"><div class="adm-panel-head">排行榜入口</div><div class="adm-panel-body">'
            . AdminUI::form([
                'action' => admin_url('list-tabs/rank'),
                'data' => Settings::all(),
                'submit' => '保存排行榜开关',
                'fields' => [
                    ['name' => 'rank_tabs_enable', 'label' => '显示排行榜标签', 'type' => 'switch',
                        'tip' => '开启后筛选栏末尾出现「排行榜」，点击可选择最多回复 / 点赞 / 浏览'],
                ],
            ]) . '</div></div>';

        $html .= '<div class="adm-alert info">'
            . '控制首页与板块页顶部的筛选标签：可勾选显示、用 ↑↓ 调整顺序、修改标题，也可以新增自定义分类。'
            . '<br>「帖子标记」类型请在「内容管理 → 帖子标记」里先创建标记（例如：公告、归档、过时），这里就能把它作为筛选分类。'
            . '<br>「推荐帖 / 避雷帖」按帖子收到的推荐 / 避雷记录筛选，已替代原来独立的推荐页面。'
            . '</div>';

        $html .= '<form method="post" action="' . h(admin_url('list-tabs/save')) . '" id="tabs-form">';
        $html .= csrf_field();
        $html .= '<input type="hidden" name="tabs" id="tabs-data" value="">';
        $html .= '<div class="adm-panel"><div class="adm-panel-head">筛选标签</div><div class="adm-panel-body tight">'
            . '<table class="adm-table"><thead><tr><th style="width:56px">显示</th><th style="width:200px">标题</th>'
            . '<th>分类类型</th><th style="width:220px">跳转链接（仅自定义链接）</th><th style="width:170px">排序</th>'
            . '<th style="width:70px">删除</th></tr></thead><tbody id="tabs-list">';
        foreach ($items as $it) {
            $t = (string)($it['t'] ?? '');
            $opts = '';
            foreach ($types as $k => $label) {
                $sel = $k === $t ? ' selected' : '';
                $opts .= '<option value="' . h($k) . '"' . $sel . '>' . h($label) . '</option>';
            }
            $html .= '<tr>'
                . '<td><input type="checkbox" class="tb-on"' . ((int)($it['on'] ?? 1) === 1 ? ' checked' : '') . '></td>'
                . '<td><input class="adm-input tb-title" value="' . h((string)($it['title'] ?? '')) . '"></td>'
                . '<td><select class="adm-input tb-type">' . $opts . '</select></td>'
                . '<td><input class="adm-input tb-url" value="' . h((string)($it['url'] ?? '')) . '" placeholder="如 /forum/7 或 https://..."></td>'
                . '<td><div class="adm-row-actions">'
                . '<button type="button" class="adm-link tb-up">↑ 上移</button>'
                . '<button type="button" class="adm-link tb-down">↓ 下移</button></div></td>'
                . '<td><button type="button" class="adm-link danger tb-del">删除</button></td>'
                . '</tr>';
        }
        $html .= '</tbody></table></div></div>';
        $html .= '<div class="adm-toolbar" style="border:1px solid var(--adm-border);border-radius:var(--adm-radius,0)">'
            . '<button type="button" class="adm-btn" id="tb-add">+ 新增一行</button>'
            . '<div class="spacer"></div>'
            . '<button class="adm-btn primary" type="submit">保存筛选栏</button>'
            . '</div></form>';

        $html .= '<script>
        (function () {
          var list = document.getElementById("tabs-list");
          if (!list) return;
          function row(item) {
            var tr = document.createElement("tr");
            tr.innerHTML = "<td><input type=\'checkbox\' class=\'tb-on\'"
              + ((item && item.on === 0) ? "" : " checked") + "></td>"
              + "<td><input class=\'adm-input tb-title\' value=\'" + ((item && item.title) || "") + "\'></td>"
              + "<td>" + document.querySelector("#tabs-list select.tb-type").outerHTML + "</td>"
              + "<td><input class=\'adm-input tb-url\' value=\'" + ((item && item.url) || "") + "\'></td>"
              + "<td><div class=\'adm-row-actions\'>"
              + "<button type=\'button\' class=\'adm-link tb-up\'>↑ 上移</button>"
              + "<button type=\'button\' class=\'adm-link tb-down\'>↓ 下移</button></div></td>"
              + "<td><button type=\'button\' class=\'adm-link danger tb-del\'>删除</button></td>";
            if (item && item.t) {
              tr.querySelector(".tb-type").value = item.t;
            }
            return tr;
          }
          document.getElementById("tb-add").addEventListener("click", function () {
            list.appendChild(row({ title: "新分类", t: "new", on: 1 }));
          });
          list.addEventListener("click", function (e) {
            var tr = e.target.closest("tr");
            if (!tr) return;
            if (e.target.closest(".tb-del")) { tr.remove(); return; }
            var up = e.target.closest(".tb-up"), down = e.target.closest(".tb-down");
            if (!up && !down) return;
            var target = up ? tr.previousElementSibling : tr.nextElementSibling;
            if (!target) return;
            if (up) list.insertBefore(tr, target); else list.insertBefore(target, tr);
          });
          document.getElementById("tabs-form").addEventListener("submit", function () {
            var out = [];
            list.querySelectorAll("tr").forEach(function (tr) {
              out.push({
                t: tr.querySelector(".tb-type").value,
                title: tr.querySelector(".tb-title").value.trim(),
                url: tr.querySelector(".tb-url").value.trim(),
                on: tr.querySelector(".tb-on").checked ? 1 : 0
              });
            });
            document.getElementById("tabs-data").value = JSON.stringify(out);
          });
        })();
        </script>';

        return $this->pageView('列表筛选管理', 'list_tabs', $html);
    }

    public function saveRankTabs(): void
    {
        Settings::set('rank_tabs_enable', Request::bool('rank_tabs_enable') ? 1 : 0);
        \App\Core\Cache::forget('settings');
        $this->log('修改排行榜入口');
        $this->back('排行榜设置已保存');
    }

    public function saveListTabs(): void
    {
        $raw = (string)Request::post('tabs', '');
        $items = json_decode($raw, true);
        if (!is_array($items)) {
            $this->back('数据格式错误', 'error');
        }
        $valid = array_keys(self::tabTypes());
        $out = [];
        foreach ($items as $it) {
            if (!is_array($it)) {
                continue;
            }
            $t = (string)($it['t'] ?? '');
            $title = trim((string)($it['title'] ?? ''));
            if ($title === '' || !in_array($t, $valid, true)) {
                continue;
            }
            $out[] = [
                't' => $t,
                'title' => $title,
                'url' => trim((string)($it['url'] ?? '')),
                'on' => !empty($it['on']) ? 1 : 0,
            ];
        }
        Settings::set('thread_tabs', json_encode($out, JSON_UNESCAPED_UNICODE));
        \App\Core\Cache::forget('settings');
        $this->log('修改列表筛选栏', (string)count($out) . ' 项');
        $this->back('筛选栏已保存');
    }

    /* ================== 侧边栏管理 ================== */
    /**
     * 侧边栏可用模块
     */
    public static function sidebarModules(): array
    {
        return [
            'newthread' => '快速发帖',
            'about' => '关于本站',
            'stats' => '论坛统计',
            'checkin' => '每日签到',
            'calendar' => '日历',
            'newest_users' => '最新会员',
            'rank' => '用户排行榜 TOP5',
            'newest_threads' => '最新帖子',
            'tags' => '热门标签',
            'links' => '友情链接',
        ];
    }

    public function sidebar(): string
    {
        $all = self::sidebarModules();
        $enabled = array_values(array_filter(array_map('trim', explode(',', (string)Settings::get('sidebar_modules', '')))));
        // 未在配置中的模块默认靠后且未启用
        $rows = [];
        foreach ($enabled as $key) {
            if (isset($all[$key])) {
                $rows[] = ['key' => $key, 'name' => $all[$key], 'on' => 1];
                unset($all[$key]);
            }
        }
        foreach ($all as $key => $name) {
            $rows[] = ['key' => $key, 'name' => $name, 'on' => 0];
        }

        $html = '<div class="adm-alert info">勾选需要显示的模块，并用 ↑ ↓ 调整上下顺序；保存后前台侧边栏按此顺序渲染。</div>';
        $html .= '<div class="adm-panel"><div class="adm-panel-head">侧边栏模块（默认布局 / 工作台）</div><div class="adm-panel-body">'
            . '<form method="post" action="' . h(admin_url('sidebar/save')) . '" id="sidebar-form">';
        $html .= csrf_field();
        $html .= '<input type="hidden" name="modules" id="sidebar-modules" value="">';
        $html .= '<div class="adm-panel"><div class="adm-panel-body tight">'
            . '<table class="adm-table"><thead><tr><th style="width:60px">显示</th><th>模块</th><th style="width:180px">排序</th></tr></thead><tbody id="sidebar-list">';
        foreach ($rows as $r) {
            $html .= '<tr data-key="' . h($r['key']) . '">'
                . '<td><input type="checkbox" class="sb-on" ' . ((int)$r['on'] === 1 ? 'checked' : '') . '></td>'
                . '<td><b>' . h($r['name']) . '</b> <span class="muted">' . h($r['key']) . '</span></td>'
                . '<td><div class="adm-row-actions">'
                . '<button type="button" class="adm-link sb-up">↑ 上移</button>'
                . '<button type="button" class="adm-link sb-down">↓ 下移</button>'
                . '</div></td></tr>';
        }
        $html .= '</tbody></table></div></div>';
        $html .= '<div style="margin-top:12px"><button class="adm-btn primary" type="submit">保存侧边栏</button></div>';
        $html .= '</form></div></div>';

        // 岛屿布局侧栏菜单
        $html .= '<div class="adm-panel"><div class="adm-panel-head">工作台侧边栏菜单</div><div class="adm-panel-body">'
            . '<form method="post" action="' . h(admin_url('sidebar/island-menu')) . '">'
            . csrf_field()
            . '<div class="adm-field"><textarea class="adm-input" name="island_menu" rows="8">' . h((string)Settings::get('island_menu', Island::DEFAULT_MENU)) . '</textarea>'
            . '<div class="adm-form-tip">每行一项：类型|标题|链接。类型：posts（帖子入口）、forums（板块分区）、tags（标签）、link（自定义链接）、divider（分隔线）；例如 link|导航页|/nav</div></div>'
            . '<div style="margin-top:12px"><button class="adm-btn primary" type="submit">保存工作台菜单</button></div>'
            . '</form></div></div>';

        $html .= '<script>
        (function () {
          var list = document.getElementById("sidebar-list");
          if (!list) return;
          function move(tr, dir) {
            if (!tr) return;
            var target = dir < 0 ? tr.previousElementSibling : tr.nextElementSibling;
            if (!target) return;
            if (dir < 0) list.insertBefore(tr, target); else list.insertBefore(target, tr);
          }
          list.addEventListener("click", function (e) {
            var up = e.target.closest(".sb-up"), down = e.target.closest(".sb-down");
            if (!up && !down) return;
            var tr = (up || down).closest("tr");
            move(tr, up ? -1 : 1);
          });
          document.getElementById("sidebar-form").addEventListener("submit", function () {
            var out = [];
            list.querySelectorAll("tr").forEach(function (tr) {
              if (tr.querySelector(".sb-on").checked) out.push(tr.dataset.key);
            });
            document.getElementById("sidebar-modules").value = out.join(",");
          });
        })();
        </script>';

        return $this->pageView('侧边栏管理', 'sidebar', $html);
    }

    public function saveSidebar(): void
    {
        $modules = trim((string)Request::post('modules', ''));
        $valid = array_keys(self::sidebarModules());
        $list = array_values(array_intersect(
            array_filter(array_map('trim', explode(',', $modules))),
            $valid
        ));
        Settings::set('sidebar_modules', implode(',', $list));
        \App\Core\Cache::forget('settings');
        $this->log('修改侧边栏模块', $modules);
        $this->back('侧边栏已保存');
    }

    public function saveIslandMenu(): void
    {
        $menu = trim(strip_tags((string)Request::post('island_menu', '')));
        if ($menu === '') {
            $menu = Island::DEFAULT_MENU;
        }
        Settings::set('island_menu', $menu);
        \App\Core\Cache::forget('settings');
        $this->log('修改工作台侧栏菜单');
        $this->back('工作台侧栏菜单已保存');
    }

    /* ================== 邮箱配置 ================== */
    public function mail(): string
    {
        $html = AdminUI::form([
            'action' => admin_url('mail/save'),
            'data' => Settings::all(),
            'submit' => '保存邮箱配置',
            'fields' => [
                ['name' => 'smtp_host', 'label' => 'SMTP 服务器', 'placeholder' => 'smtp.qq.com'],
                ['name' => 'smtp_port', 'label' => '端口', 'type' => 'number', 'tip' => 'SSL 一般 465，TLS 一般 587'],
                ['name' => 'smtp_user', 'label' => '邮箱账号'],
                ['name' => 'smtp_pass', 'label' => '邮箱密码/授权码', 'type' => 'password'],
                ['name' => 'smtp_ssl', 'label' => '启用 SSL', 'type' => 'switch'],
                ['name' => 'smtp_from', 'label' => '发件地址', 'tip' => '留空同邮箱账号'],
                ['name' => 'smtp_from_name', 'label' => '发件人名称'],
            ],
        ]);

        $html .= '<div class="adm-panel"><div class="adm-panel-head">发送测试邮件</div><div class="adm-panel-body">'
            . AdminUI::form([
                'action' => admin_url('mail/test'),
                'submit' => '发送测试',
                'fields' => [['name' => 'to', 'label' => '收件邮箱', 'placeholder' => 'test@example.com']],
            ]) . '</div></div>';

        return $this->pageView('邮箱配置', 'mail', $html);
    }

    public function mailSave(): void
    {
        $data = [
            'smtp_host' => $this->pure('smtp_host', 120),
            'smtp_port' => Request::int('smtp_port', 465),
            'smtp_user' => $this->pure('smtp_user', 120),
            'smtp_ssl' => Request::bool('smtp_ssl') ? 1 : 0,
            'smtp_from' => $this->pure('smtp_from', 120),
            'smtp_from_name' => $this->pure('smtp_from_name', 80),
        ];
        $pass = Request::raw('smtp_pass');
        if ($pass !== '') {
            $data['smtp_pass'] = $pass;
        }
        Settings::setMany($data);
        \App\Core\Cache::forget('settings');
        $this->log('修改邮箱配置');
        $this->back('邮箱配置已保存');
    }

    public function mailTest(): void
    {
        $to = trim(strip_tags((string)Request::post('to', '')));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->back('请填写正确的收件邮箱', 'error');
        }
        $mailer = new Mailer();
        if (!$mailer->configured()) {
            $this->back('请先填写并保存 SMTP 配置', 'error');
        }
        $res = $mailer->send($to, 'ChatBBS 邮件测试', Mailer::template('邮件测试', '<p>这是一封来自 ChatBBS 的测试邮件，收到即表示配置正确。</p>'));
        $ok = (bool)($res[0] ?? false);
        $this->log('发送测试邮件', $to);
        $this->back($ok ? '测试邮件已发送，请查收' : '发送失败：' . (string)($res[1] ?? '未知错误'), $ok ? 'success' : 'error');
    }

    /* ================== 通知管理 ================== */
    public function notifications(): string
    {
        $nt = Database::table('notifications');
        $p = $this->queryPage(
            'SELECT n.*, u.username FROM ' . $nt . ' n LEFT JOIN ' . Database::table('users') . ' u ON u.id = n.user_id
             ORDER BY n.id DESC',
            'SELECT COUNT(*) FROM ' . $nt,
            [],
            20,
            admin_url('notifications')
        );
        $html = '<div class="adm-panel"><div class="adm-panel-head">发布全站通知</div><div class="adm-panel-body">'
            . AdminUI::form([
                'action' => admin_url('notifications/broadcast'),
                'submit' => '发布通知',
                'fields' => [
                    ['name' => 'title', 'label' => '通知标题'],
                    ['name' => 'content', 'label' => '通知内容', 'type' => 'textarea'],
                    ['name' => 'link', 'label' => '跳转链接', 'tip' => '留空则不跳转，站内以 / 开头'],
                ],
            ]) . '</div></div>';

        $html .= '<div class="adm-panel"><div class="adm-panel-head">全局通知横幅</div><div class="adm-panel-body">'
            . AdminUI::form([
                'action' => admin_url('settings/notice'),
                'data' => Settings::all(),
                'submit' => '保存通知横幅',
                'fields' => [
                    ['name' => 'notice_banner_enable', 'label' => '启用横幅', 'type' => 'switch'],
                    ['name' => 'notice_banner_title', 'label' => '标题', 'tip' => '留空且正文为空时不显示横幅'],
                    ['name' => 'notice_banner_text', 'label' => '正文', 'type' => 'textarea'],
                    ['name' => 'notice_banner_bg', 'label' => '背景色', 'tip' => '留空跟随主题色渐变；填写十六进制颜色，如 #4D698E'],
                    ['name' => 'notice_banner_color', 'label' => '字体颜色', 'tip' => '留空使用白色'],
                    ['name' => 'notice_banner_auto_close', 'label' => '自动关闭（秒）', 'type' => 'number',
                        'tip' => '0 表示永久显示、只能手动关闭；例如 3 表示 3 秒后自动收起'],
                ],
            ])
            . '<div class="adm-form-tip">横幅显示在桌面端顶栏下方；移动端在汉堡抽屉内。关闭时向上滑动收起。</div>'
            . '</div></div>';

        $html .= AdminUI::table([
            'primary' => 'id',
            'rows' => $p['items'],
            'bulk_action' => admin_url('notifications/bulk'),
            'bulk' => [['label' => '删除', 'value' => 'delete', 'class' => 'danger', 'confirm' => '确定删除选中通知？']],
            'columns' => [
                ['key' => 'id', 'label' => 'ID', 'width' => '60px'],
                ['key' => 'username', 'label' => '接收人', 'width' => '130px'],
                ['key' => 'type', 'label' => '类型', 'width' => '90px'],
                ['key' => 'title', 'label' => '标题', 'render' => fn($r) => h(str_cut((string)$r['title'], 40))],
                ['key' => 'is_read', 'label' => '状态', 'width' => '80px', 'render' => fn($r) => (int)$r['is_read'] === 1
                    ? '<span class="adm-tag gray">已读</span>' : '<span class="adm-tag green">未读</span>'],
                ['key' => 'created_at', 'label' => '时间', 'width' => '140px', 'render' => fn($r) => format_date($r['created_at'])],
            ],
            'actions' => [
                ['label' => '删除', 'url' => admin_url('notifications/delete/{id}'), 'type' => 'post', 'class' => 'danger', 'confirm' => '确定删除？'],
            ],
        ]);
        $html .= '<div class="adm-pager">' . $p['pager'] . '</div>';
        return $this->pageView('通知管理', 'notifications', $html);
    }

    public function broadcast(): void
    {
        $title = $this->pure('title', 200);
        $content = Security::cleanHtml(Request::raw('content'));
        $link = $this->pure('link', 255);
        if ($title === '') {
            $this->back('通知标题不能为空', 'error');
        }
        $n = Notification::broadcast($title, $content, $link);
        $this->log('发布全站通知', $title . '（' . $n . ' 人）');
        $this->back('通知已发布，共 ' . $n . ' 位用户');
    }

    public function notifyDelete(int $id): void
    {
        Database::delete('notifications', 'id = ?', ['i' => $id]);
        $this->back('通知已删除');
    }

    public function notifyBulk(): void
    {
        $ids = $this->ids();
        if (!$ids) {
            $this->back('请先选择通知', 'error');
        }
        if ((string)Request::post('act', '') === 'delete') {
            $in = implode(',', array_map('intval', $ids));
            Database::query('DELETE FROM ' . Database::table('notifications') . ' WHERE id IN (' . $in . ')');
        }
        $this->back('操作完成');
    }

    /* ================== 辅助 ================== */
    private function colorOrEmpty(string $key): string
    {
        $v = trim((string)Request::post($key, ''));
        return preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtolower($v) : '';
    }

    public static function scanThemes(): array
    {
        $out = [];
        foreach (glob(CB_THEME_DIR . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $slug = basename($dir);
            $out[$slug] = $slug;
        }
        return $out ?: ['default' => 'default'];
    }
}
