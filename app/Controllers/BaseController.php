<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Core\Settings;
use App\Services\Island;

abstract class BaseController
{
    /**
     * 渲染前台模板
     */
    protected function render(string $view, array $data = [], ?string $layout = 'layouts/main'): string
    {
        $data = array_merge($this->globalData(), $data);
        // 局部模板（View::partial）不会继承控制器的渲染数据，
        // 统一把当前登录用户放进 View 共享变量，列表页 / 帖子楼层等片段才能拿到 current_user。
        View::share('current_user', $data['current_user'] ?? null);
        // 兼容控制器在 $data['layout'] 中指定布局的写法（登录 / 注册页使用独立的认证布局）
        if (array_key_exists('layout', $data)) {
            $layout = $data['layout'];
        }
        if ($layout === null) {
            return View::make($view, $data);
        }
        return View::render($view, array_merge($data, ['layout' => $layout]));
    }

    protected function globalData(): array
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }
        $user = Auth::user();
        if ($user) {
            $user = \App\Models\User::withMeta($user);
        }
        $layout = \App\Services\LayoutPreference::current();
        // 移动端与 PC 端布局解耦：移动端固定使用双栏（classic），不受后台布局设置、
        // 用户 cookie 或 PC 端切换影响。移动端 UI 一直是按双栏基线开发的。
        if (\is_mobile()) {
            $layout = 'classic';
        }
        $island = $layout === 'island';
        $menus = self::menus();
        $cached = [
            'site_name' => Settings::get('site_name', 'ChatBBS'),
            'site_layout' => $layout,
            'island_menu' => $island ? Island::menu() : [],
            'island_forums' => $island ? Island::forums() : [],
            'island_tags' => $island ? Island::tags() : [],
            'current_user' => $user,
            'unread_notifications' => $user ? \App\Models\Notification::unreadCount((int)$user['id']) : 0,
            // 顶栏「聊天」角标 = 单聊未读 + 群聊未读
            'unread_messages' => $user ? (\App\Models\Message::unreadTotal((int)$user['id']) + self::chatUnread((int)$user['id'])) : 0,
            'unread_shop_messages' => $user ? \App\Models\ShopIm::unreadTotal((int)$user['id']) : 0,
            'current_page_title' => self::currentPageTitle($menus),
            'menus' => $menus,
            'admin_menu' => self::adminMenu(),
            'is_home_page' => self::isHomePage(),
            'sidebar_enable' => 1,
            'sidebar_side' => Settings::get('sidebar_side', 'right'),
        ];
        return $cached;
    }

    /**
     * 群聊未读：聊天表缺失时降级为 0，避免整站 500
     */
    protected static function chatUnread(int $uid): int
    {
        if (!\App\Models\ChatGroup::installed()) {
            return 0;
        }
        try {
            return \App\Models\ChatGroup::unreadTotal($uid);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * 列表筛选栏：读取后台「列表筛选」配置
     *
     * @return array [ ['key','title','url'] ]  url 为空表示"当前页的筛选参数"
     */
    protected static function listTabs(string $basePath = ''): array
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
        $out = [];
        foreach ($items as $it) {
            if ((int)($it['on'] ?? 1) !== 1) {
                continue;
            }
            $t = (string)($it['t'] ?? '');
            $title = (string)($it['title'] ?? '');
            if ($title === '') {
                continue;
            }
            if ($t === 'link') {
                $url = (string)($it['url'] ?? '');
                if (str_starts_with($url, '/')) {
                    $url = site_base() . $url;
                }
                $out[] = ['key' => 'link:' . $url, 'title' => $title, 'url' => $url, 'link' => true];
            } else {
                $out[] = ['key' => $t, 'title' => $title, 'url' => '', 'link' => false];
            }
        }
        if ((int)Settings::get('rank_tabs_enable', 0) === 1) {
            $hasRank = false;
            foreach ($out as $o) {
                if (($o['key'] ?? '') === 'rank') { $hasRank = true; break; }
            }
            if (!$hasRank) {
                $out[] = ['key' => 'rank', 'title' => '排行榜', 'url' => '', 'link' => false];
            }
        }
        // 「我的帖子」：登录后显示，只筛选自己发布的主题
        if (Auth::check()) {
            $out[] = ['key' => 'mine', 'title' => '我的帖子', 'url' => '', 'link' => false];
        }
        return $out;
    }

    /**
     * 解析当前筛选参数，返回 Thread::list 所需的查询选项
     *
     * @return array ['tab' => string, 'order' => string, 'essence' => int, 'mark_id' => int, 'digest' => int, 'recommend_kind' => int]
     */
    protected function resolveTab(): array
    {
        $tabs = self::listTabs();
        $tab = (string)Request::get('tab', '');
        $legacy = (string)Request::get('order', '');

        $res = ['tab' => $tab, 'order' => 'default', 'essence' => 0, 'mark_id' => 0, 'digest' => 0, 'recommend_kind' => 0, 'user_id' => 0];

        // 兼容旧的 ?order=xxx
        if ($tab === '' && in_array($legacy, ['default', 'new', 'hot', 'replies', 'essence', 'recommend', 'avoid'], true)) {
            $tab = $legacy;
        }
        if ($tab === '' && $tabs) {
            $tab = (string)$tabs[0]['key'];
        }

        if ($tab === 'rank') {
            $sort = (string)Request::get('sort', 'replies');
            $res['order'] = in_array($sort, ['replies', 'likes', 'views'], true) ? $sort : 'replies';
        } elseif (str_starts_with($tab, 'mark:')) {
            $res['mark_id'] = (int)substr($tab, 5);
        } elseif ($tab === 'essence') {
            $res['essence'] = 1;
            $res['order'] = 'default';
        } elseif ($tab === 'digest') {
            $res['digest'] = 1;
            $res['order'] = 'default';
        } elseif ($tab === 'recommend') {
            $res['recommend_kind'] = 1;
            $res['order'] = 'default';
        } elseif ($tab === 'avoid') {
            $res['recommend_kind'] = -1;
            $res['order'] = 'default';
        } elseif ($tab === 'mine') {
            $res['user_id'] = (int)Auth::id();
            $res['order'] = 'new';
        } elseif (in_array($tab, ['new', 'hot', 'replies', 'default'], true)) {
            $res['order'] = $tab;
        }
        $res['tab'] = $tab;
        return $res;
    }

    /**
     * 当前请求是否是后台设置的「首页」（用于通知横幅）
     */
    protected static function isHomePage(): bool
    {
        if (Request::get('tab', '') !== '' || Request::int('page', 1) !== 1) {
            return false;
        }
        $route = (string)Request::get('r', '');
        $id = (int)Settings::get('home_menu_id', 0);
        if ($id > 0) {
            $url = trim((string)\App\Core\Database::value(
                'SELECT url FROM ' . \App\Core\Database::table('menus') . ' WHERE id = ?',
                [$id],
                ''
            ));
            if (str_starts_with($url, '?r=')) {
                $url = substr($url, 3);
            }
            $url = trim($url, '/');
            return $url !== '' && $route === $url;
        }
        return $route === '';
    }

    protected static function menus(): array
    {
        static $menus = null;
        if ($menus !== null) {
            return $menus;
        }
        try {
            $rows = \App\Core\Database::fetchAll(
                'SELECT * FROM ' . \App\Core\Database::table('menus') . ' WHERE visible = 1 ORDER BY sort_order, id'
            );
        } catch (\Throwable $e) {
            $rows = [];
        }
        // 「推荐」已合并为首页筛选标签，隐藏菜单表里遗留的旧推荐页入口；
        // 说说功能关闭时同样隐藏入口。
        $rows = array_values(array_filter($rows, static function ($m): bool {
            $u = (string)($m['url'] ?? '');
            // 后台入口不进入顶部主导航（头像下拉里已有独立入口），
            // 因此这里统一剔除，所有主题的导航都会自动生效。
            if (self::isAdminMenuUrl($u)) {
                return false;
            }
            if (preg_match('#(^|/)recommend($|[/?])#i', $u) || str_contains($u, 'r=recommend')) {
                return false;
            }
            if ((int)\App\Core\Settings::get('say_enable', 0) !== 1
                && (preg_match('#(^|/)say($|[/?])#i', $u) || str_contains($u, 'r=say'))) {
                return false;
            }
            // 扩展模块：商城 / 博客 / 圈子 / 维基，对应开关关闭时隐藏菜单入口
            $moduleSwitches = [
                'shop_enable' => '#(^|/)shops?($|[/?])#i',
                'blog_enable' => '#(^|/)blog($|[/?])#i',
                'circle_enable' => '#(^|/)circles?($|[/?])#i',
                'wiki_enable' => '#(^|/)wiki($|[/?])#i',
            ];
            foreach ($moduleSwitches as $key => $pattern) {
                if ((int)\App\Core\Settings::get($key, 0) !== 1 && preg_match($pattern, $u)) {
                    return false;
                }
            }
            return true;
        }));

        $childrenOf = [];
        foreach ($rows as $r) {
            $r['children'] = [];
            $childrenOf[(int)$r['parent_id']][] = $r;
        }
        $build = static function (int $pid) use (&$build, &$childrenOf): array {
            $out = [];
            foreach ($childrenOf[$pid] ?? [] as $r) {
                $r['children'] = $build((int)$r['id']);
                $out[] = $r;
            }
            return $out;
        };
        $menus = $build(0);
        // 排行榜是系统入口：老站点菜单表里没有时也保证有导航，关闭榜单则自动隐藏
        if ((int)\App\Core\Settings::get('leaderboard_enable', 1) === 1) {
            $exists = false;
            foreach ($rows as $r) {
                $u = (string)($r['url'] ?? '');
                if (preg_match('#(^|/)(rank|leaderboard)($|[/?])#i', $u)
                    || str_contains($u, 'r=rank') || str_contains($u, 'r=leaderboard')) {
                    $exists = true;
                    break;
                }
            }
            if (!$exists) {
                $menus[] = [
                    'id' => -9, 'title' => '排行榜', 'url' => '/rank', 'icon' => 'star',
                    'target' => '_self', 'parent_id' => 0, 'visible' => 1, 'sort_order' => 15,
                    'children' => [],
                ];
            }
        }
        return $menus;
    }

    /**
     * 判断菜单地址是否指向管理后台（/admin、?r=admin 等）
     */
    protected static function isAdminMenuUrl(string $url): bool
    {
        return is_admin_menu_url($url);
    }

    /**
     * 后台入口（固定项，不依赖「菜单管理」数据）
     *
     * 只要当前用户是管理员就恒定返回，管理员在菜单管理里删掉 /admin 菜单项、
     * 或把菜单表清空，头像下拉里的入口都不会消失。
     * 该入口只在头像下拉显示，不进入顶部主导航。
     */
    protected static function adminMenu(): ?array
    {
        if (!is_admin()) {
            return null;
        }
        return [
            'id' => 0,
            'title' => '管理后台',
            'url' => 'admin',
            'target' => '_blank',
            'icon' => 'lock',
        ];
    }

    /**
     * 顶栏左侧显示的名称：优先取当前菜单名（例如首页菜单「帖子」），
     * 详情页没有对应菜单时由布局回退到控制器传入的 $title。
     */
    protected static function currentPageTitle(array $menus): string
    {
        $flat = [];
        self::flattenMenus($menus, $flat);

        $uri = trim((string)(\App\Core\Router::$current['uri'] ?? ''), '/');
        if ($uri === '' || $uri === '/') {
            $homeId = (int)Settings::get('home_menu_id', 0);
            foreach ($flat as $m) {
                if ((int)($m['id'] ?? 0) === $homeId) {
                    return trim((string)($m['title'] ?? ''));
                }
            }
            return '';
        }

        // /thread/{id} → thread，避免把占位符当成菜单路径
        $route = trim((string)preg_replace('#\{[^}]+\}#', '', $uri), '/');
        $route = (string)strtok($route, '?');

        $best = null;
        $bestLen = -1;
        foreach ($flat as $m) {
            $menuRoute = self::menuRoute((string)($m['url'] ?? ''));
            if ($menuRoute === '' || str_starts_with($menuRoute, 'http')) {
                continue;
            }
            if ($route === $menuRoute || str_starts_with($route, $menuRoute . '/')) {
                if (strlen($menuRoute) > $bestLen) {
                    $best = $m;
                    $bestLen = strlen($menuRoute);
                }
            }
        }
        if ($best !== null) {
            return trim((string)($best['title'] ?? ''));
        }

        // 内容页沿用所属频道菜单：帖子详情 → 帖子，板块详情 → 板块，标签详情 → 标签
        $aliases = [
            'thread' => ['guide'],
            'trash' => ['guide'],
            'forum' => ['forums'],
            'tag' => ['tags'],
        ];
        foreach ($aliases as $prefix => $targets) {
            if ($route !== $prefix && !str_starts_with($route, $prefix . '/')) {
                continue;
            }
            foreach ($targets as $target) {
                foreach ($flat as $m) {
                    if (self::menuRoute((string)($m['url'] ?? '')) === $target) {
                        return trim((string)($m['title'] ?? ''));
                    }
                }
            }
        }
        return '';
    }

    /** 菜单 URL 归一化为可比较的路由前缀 */
    private static function menuRoute(string $url): string
    {
        $url = trim($url);
        if ($url === '' || str_starts_with($url, 'http')) {
            return '';
        }
        if (str_starts_with($url, '?r=')) {
            $url = substr($url, 3);
        }
        $url = ltrim($url, '/');
        $url = explode('?', $url, 2)[0];
        $url = trim($url, '/');
        return (string)preg_replace('#\.php$#', '', $url);
    }

    /** 展开菜单树，便于按 id / url 查找 */
    private static function flattenMenus(array $menus, array &$flat): void
    {
        foreach ($menus as $m) {
            $flat[] = $m;
            if (!empty($m['children'])) {
                self::flattenMenus($m['children'], $flat);
            }
        }
    }

    protected function json(array $data): void
    {
        Response::json($data);
    }

    /**
     * 成功响应：
     * - Ajax 请求返回 JSON；
     * - 普通表单提交（如通知页的"全部已读"、帖子页的"删除"）改为提示后跳回，
     *   避免浏览器直接把 JSON 打印到页面上。
     */
    protected function success($data = null, string $msg = '操作成功'): void
    {
        if (!Request::isAjax()) {
            Session::flash('success', $msg);
            Response::back();
        }
        Response::success($data, $msg);
    }

    protected function fail(string $msg = '操作失败', $data = null): void
    {
        if (!Request::isAjax()) {
            Session::flash('error', $msg);
            Response::back();
        }
        Response::fail($msg, $data);
    }


    protected function back(string $msg = '', string $type = 'error'): void
    {
        Response::back($msg, $type);
    }

    protected function requireLogin(): void
    {
        Auth::requireLogin();
    }

    protected function user(): ?array
    {
        return Auth::user();
    }

    protected function userId(): int
    {
        return (int)(Auth::id() ?? 0);
    }

    /**
     * 校验失败：保留输入并返回
     */
    protected function backWithErrors(array $errors, string $msg = ''): void
    {
        Request::captureInput();
        Session::flash('errors', $errors);
        if ($msg !== '') {
            Session::flash('error', $msg);
        }
        $this->back();
    }

    /**
     * 站点关闭 / 访问限制检查
     */
    public static function siteGuard(): bool
    {
        $closed = (int)Settings::get('site_closed', 0);
        if ($closed && !Auth::isAdmin()) {
            echo View::render('errors/closed', ['title' => '站点维护中']);
            return false;
        }
        // 访问模式：all_rw 开放浏览与发帖 / all_r_login_w 开放浏览登录可发帖
        //          login_rw 仅登录用户可访问 / admin_only 仅管理员可访问
        $mode = (string)Settings::get('site_access', 'all_rw');
        if (in_array($mode, ['login_rw', 'admin_only'], true)) {
            $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
            $r = (string)($_GET['r'] ?? '');
            // 登录 / 注册等认证页永远放行，否则会出现重定向死循环
            $path = rtrim((string)(parse_url($uri, PHP_URL_PATH) ?: '/'), '/');
            $probe = strtolower($path . ($r !== '' ? '/' . strtolower($r) : ''));
            $isAuthPage = false;
            foreach (['login', 'register', 'forgot', 'reset', 'captcha', 'verify', 'logout'] as $k) {
                if (str_contains($probe, $k)) {
                    $isAuthPage = true;
                    break;
                }
            }
            if (!$isAuthPage) {
                if (!Auth::check()) {
                    header('Location: ' . url('login?back=' . urlencode($uri)));
                    exit;
                }
                if ($mode === 'admin_only' && !Auth::isAdmin()) {
                    http_response_code(403);
                    echo View::render('errors/notice', ['title' => '无权访问', 'message' => '本站当前仅管理员可访问。']);
                    return false;
                }
            }
        }
        return true;
    }
}
