<?php
/**
 * 全局助手函数
 */

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Settings;
use App\Core\Request;

if (!function_exists('h')) {
    /**
     * HTML 转义
     */
    function h(?string $str): string
    {
        return htmlspecialchars($str ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('e')) {
    function e(?string $str): string
    {
        return h($str);
    }
}

if (!function_exists('config')) {
    /**
     * 读取站点配置
     */
    function config(?string $key = null, $default = null)
    {
        return Settings::get($key, $default);
    }
}

if (!function_exists('cb_url_mode')) {
    /**
     * 当前应使用的 URL 模式
     * auto：探测本次请求是否经由伪静态进入，是则用 rewrite，否则用 query（保证永远不 404）
     */
    function cb_url_mode(): string
    {
        $mode = (string)config('url_mode', 'auto');
        if ($mode === 'rewrite' || $mode === 'query') {
            return $mode;
        }
        $uri = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $script = (string)($_SERVER['SCRIPT_NAME'] ?? '');
        if ($uri === '' || $uri === '/' || str_contains($uri, '.php')) {
            return 'query';
        }
        if ($script !== '' && rtrim($uri, '/') === rtrim($script, '/')) {
            return 'query';
        }
        if (is_file(CB_ROOT . $uri) || is_dir(CB_ROOT . $uri)) {
            return 'query';
        }
        // 非真实文件路径且不是 php 文件 → 说明请求交给了 index.php，伪静态生效
        return 'rewrite';
    }
}

if (!function_exists('url')) {
    /**
     * 生成站内 URL
     * url_mode = query 时输出 ?r=xxx（服务器未配置伪静态时的兼容模式）
     */
    function url(string $path = ''): string
    {
        $path = ltrim($path, '/');
        // 后台地址交给 admin_url 处理
        if ($path === 'admin' || str_starts_with($path, 'admin/')) {
            return admin_url(substr($path, 5));
        }
        $base = site_base();
        if ($path === '') {
            return $base . '/';
        }
        if (cb_url_mode() === 'query') {
            $query = '';
            $pos = strpos($path, '?');
            if ($pos !== false) {
                $query = substr($path, $pos + 1);
                $path = substr($path, 0, $pos);
            }
            if ($path === '') {
                return $base . '/' . ($query !== '' ? '?' . $query : '');
            }
            $u = $base . '/?r=' . $path;
            return $query !== '' ? $u . '&' . $query : $u;
        }
        return $base . '/' . $path;
    }
}

if (!function_exists('asset')) {
    /**
     * 静态资源地址（真实文件路径，不受 URL 模式影响）
     */
    function asset(string $path): string
    {
        return site_base() . '/static/' . ltrim($path, '/');
    }
}

if (!function_exists('site_base')) {
    /**
     * 站点根地址（在后台目录下也能正确推导）
     */
    function site_base(): string
    {
        $base = rtrim((string)config('site_url', ''), '/');
        if ($base !== '') {
            return $base;
        }
        $bp = App\Core\Request::basePath();
        $bp = preg_replace('#/admin$#', '', $bp);
        $scheme = is_https() ? 'https' : 'http';
        return $scheme . '://' . ((string)($_SERVER['HTTP_HOST'] ?? 'localhost')) . rtrim((string)$bp, '/');
    }
}

if (!function_exists('admin_url')) {
    /**
     * 后台地址（query 模式下输出 /admin/index.php?r=xxx 以兼容未配置伪静态的服务器）
     */
    function admin_url(string $path = ''): string
    {
        $path = ltrim($path, '/');
        // 后台统一走 /admin/index.php?r=...，不参与前台伪静态，避免 /admin/xxx 404
        $query = '';
        $pos = strpos($path, '?');
        if ($pos !== false) {
            $query = substr($path, $pos + 1);
            $path = substr($path, 0, $pos);
        }
        $u = site_base() . '/admin/index.php' . ($path === '' ? '' : '?r=' . $path);
        return $query !== '' ? $u . ($path === '' ? '?' : '&') . $query : $u;
    }
}

if (!function_exists('is_admin_link')) {
    /**
     * 判断链接是否指向本站后台：前台进入后台统一新开窗口，避免覆盖当前浏览页。
     */
    function is_admin_link(string $url): bool
    {
        $u = trim($url);
        if ($u === '') {
            return false;
        }
        // 后台统一入口：/admin/index.php?r=...
        if (stripos($u, rtrim(site_base(), '/') . '/admin/index.php') === 0) {
            return true;
        }
        if (preg_match('~[?&]r=admin(?:[/?&#=]|$)~i', $u) === 1) {
            return true;
        }
        $path = (string)(parse_url($u, PHP_URL_PATH) ?: '');
        return preg_match('#/admin/?$#i', $path) === 1 || stripos($path, '/admin/') !== false;
    }
}

if (!function_exists('is_admin_menu_url')) {
    /**
     * 判断菜单链接是否指向本站管理后台（/admin、admin/index.php?r=...、完整站点地址等）。
     *
     * 管理后台入口固定在头像下拉菜单里（不依赖「菜单管理」数据），
     * 因此导航菜单 / 菜单管理中都不应再出现「管理后台」这一项。
     */
    function is_admin_menu_url(string $url): bool
    {
        $u = trim($url);
        if ($u === '') {
            return false;
        }
        $base = rtrim(site_base(), '/');
        if ($base !== '' && stripos($u, $base) === 0) {
            $u = substr($u, strlen($base));
        } elseif (preg_match('#^[a-z][a-z0-9+.-]*://#i', $u) || str_starts_with($u, '//')) {
            return false;
        }
        $u = strtolower(ltrim($u, '/'));
        if (str_starts_with($u, 'index.php')) {
            $u = ltrim(substr($u, 9), '?&');
        }
        if (str_starts_with($u, '?r=')) {
            $u = substr($u, 3);
        } elseif (str_starts_with($u, 'r=')) {
            $u = substr($u, 2);
        }
        $u = ltrim($u, '/');
        return $u === 'admin' || str_starts_with($u, 'admin/') || str_starts_with($u, 'admin?');
    }
}

if (!function_exists('admin_asset')) {
    /**
     * 后台静态资源（真实文件路径，不走 ?r= 兼容模式，否则 CSS/JS 会被当成页面返回）
     */
    function admin_asset(string $path): string
    {
        return site_base() . '/admin/assets/' . ltrim($path, '/');
    }
}

if (!function_exists('theme_asset')) {
    function theme_asset(string $path): string
    {
        $theme = (string)config('theme', 'default');
        $path = ltrim($path, '/');
        // 子主题缺失的静态资源回退到 default
        if (!is_file(CB_THEME_DIR . '/' . $theme . '/assets/' . $path)) {
            $theme = 'default';
        }
        return site_base() . '/themes/' . $theme . '/assets/' . $path;
    }
}

if (!function_exists('theme_asset_v')) {
    /** 带文件修改时间戳的静态资源地址：改了 css/js 浏览器立刻拿新文件，不用手动改版本号 */
    function theme_asset_v(string $path): string
    {
        $theme = (string)config('theme', 'default');
        $path = ltrim($path, '/');
        $file = CB_THEME_DIR . '/' . $theme . '/assets/' . $path;
        if (!is_file($file)) {
            $file = CB_THEME_DIR . '/default/assets/' . $path;
        }
        $ver = is_file($file) ? (string)@filemtime($file) : CB_VERSION;
        return theme_asset($path) . '?v=' . rawurlencode($ver);
    }
}

if (!function_exists('redirect')) {
    function redirect(string $to): void
    {
        if (strpos($to, 'http') !== 0) {
            $to = url($to);
        }
        header('Location: ' . $to);
        exit;
    }
}

if (!function_exists('user')) {
    function user(): ?array
    {
        return Auth::user();
    }
}

if (!function_exists('uid')) {
    function uid(): int
    {
        return (int)(Auth::id() ?? 0);
    }
}

if (!function_exists('is_admin')) {
    function is_admin(): bool
    {
        return Auth::isAdmin();
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . h(App\Core\CSRF::token()) . '">';
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return App\Core\CSRF::token();
    }
}

if (!function_exists('old')) {
    function old(string $key, $default = '')
    {
        return Request::old($key, $default);
    }
}

if (!function_exists('time_ago')) {
    /**
     * 人类可读时间
     */
    function time_ago($time): string
    {
        if (is_string($time)) {
            $time = strtotime($time);
        }
        $diff = time() - (int)$time;
        if ($diff < 60) {
            return '刚刚';
        }
        if ($diff < 3600) {
            return floor($diff / 60) . ' 分钟前';
        }
        if ($diff < 86400) {
            return floor($diff / 3600) . ' 小时前';
        }
        if ($diff < 2592000) {
            return floor($diff / 86400) . ' 天前';
        }
        if ($diff < 31536000) {
            return floor($diff / 2592000) . ' 个月前';
        }
        return floor($diff / 31536000) . ' 年前';
    }
}

if (!function_exists('format_date')) {
    function format_date($time, string $format = 'Y-m-d H:i'): string
    {
        if (is_string($time)) {
            $time = strtotime($time);
        }
        return date($format, (int)$time);
    }
}

if (!function_exists('format_size')) {
    function format_size($bytes): string
    {
        $bytes = (float)$bytes;
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }
        return round($bytes, 2) . ' ' . $units[$i];
    }
}

if (!function_exists('str_cut')) {
    function str_cut(?string $str, int $len = 100, string $suffix = '...'): string
    {
        $str = trim(strip_tags($str ?? ''));
        if (mb_strlen($str) <= $len) {
            return $str;
        }
        return mb_substr($str, 0, $len) . $suffix;
    }
}

if (!function_exists('avatar_url')) {
    /**
     * 用户头像地址
     */
    function avatar_url($user): string
    {
        $avatar = '';
        if (is_array($user)) {
            $avatar = (string)($user['avatar'] ?? '');
        } else {
            $avatar = (string)$user;
        }
        if ($avatar !== '') {
            if (preg_match('#^https?://#i', $avatar)) {
                return $avatar;
            }
            return site_base() . '/data/uploads/avatars/' . $avatar;
        }
        return site_base() . '/static/images/default-avatar.svg';
    }
}

if (!function_exists('money')) {
    function money($amount): string
    {
        $num = number_format((float)$amount, 2);
        $symbol = trim((string)config('currency_symbol', ''));
        return $symbol !== '' ? $symbol . $num : $num . ' ' . currency_name();
    }
}

if (!function_exists('cb_icon')) {
    /**
     * 输出一个复古图标 <svg><use href="#i-xxx"/></svg>
     *
     * 同时把图标名登记进本次请求的使用清单；cb_sprite() 据此只输出真正
     * 用到的 symbol。42 个图标全量内联会让每个页面平白多出约 14KB。
     */
    function cb_icon(string $name, string $class = ''): string
    {
        $name = (string)preg_replace('/[^a-z0-9\-]/i', '', $name);
        if ($name !== '') {
            if (!isset($GLOBALS['_cb_icons']) || !is_array($GLOBALS['_cb_icons'])) {
                $GLOBALS['_cb_icons'] = [];
            }
            $GLOBALS['_cb_icons']['i-' . $name] = true;
        }
        $cls = trim('cb-ico ' . $class);
        $use = '#i-' . $name;
        // 图标集为 24x24 网格（viewBox 与 sprite 保持一致，否则图形会被裁切）
        return '<svg class="' . h($cls) . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
            . '<use href="' . h($use) . '" xlink:href="' . h($use) . '"></use></svg>';
    }
}

if (!function_exists('cb_icon_preload')) {
    /**
     * 预登记一批图标：供 JS 运行时动态生成的图标使用（如编辑器工具栏）
     */
    function cb_icon_preload(array $names): void
    {
        if (!isset($GLOBALS['_cb_icons']) || !is_array($GLOBALS['_cb_icons'])) {
            $GLOBALS['_cb_icons'] = [];
        }
        foreach ($names as $n) {
            $n = (string)preg_replace('/[^a-z0-9\-]/i', '', (string)$n);
            if ($n !== '') {
                $GLOBALS['_cb_icons']['i-' . $n] = true;
            }
        }
    }
}

if (!function_exists('cb_sprite')) {
    /**
     * 输出 <symbol> sprite —— 只含本页实际用到的图标
     *
     * 必须在页面末尾调用（此时所有 cb_icon() 都已完成登记）。
     * 现代浏览器中 <use> 引用文档后方才定义的 <symbol> 会正常渲染。
     */
    function cb_sprite(): string
    {
        static $symbols = null;
        if ($symbols === null) {
            $symbols = [];
            $file = CB_ROOT . '/static/images/retro/icons.svg';
            if (is_file($file)) {
                // 解析结果按文件内容指纹缓存：避免每个请求都读一遍 18KB 的 sprite 再跑正则
                $sig = md5($file . '|' . (string)@filemtime($file) . '|' . (string)@filesize($file));
                $parsed = \App\Core\Cache::remember('cb_icons_' . $sig, 86400, static function () use ($file): array {
                    $out = [];
                    $src = (string)@file_get_contents($file);
                    if (preg_match_all('/<symbol\b[^>]*id="([^"]+)"[^>]*>.*?<\/symbol>/s', $src, $m, PREG_SET_ORDER)) {
                        foreach ($m as $g) {
                            $out[$g[1]] = $g[0];
                        }
                    }
                    return $out;
                });
                $symbols = is_array($parsed) ? $parsed : [];
            }
        }
        $used = $GLOBALS['_cb_icons'] ?? [];
        if (!is_array($used) || !$used || !$symbols) {
            return '';
        }
        $out = '';
        foreach ($symbols as $id => $markup) {
            if (isset($used[$id])) {
                $out .= $markup;
            }
        }
        return $out === ''
            ? ''
            : '<svg xmlns="http://www.w3.org/2000/svg" style="display:none" aria-hidden="true">' . $out . '</svg>';
    }
}

if (!function_exists('emoji_categories')) {
    /**
     * 读取表情清单：static/emoji/emoji.json
     * 结构：{"categories":[{"key":"face","name":"笑脸","items":[{"file":"1f600.svg","char":"😀","name":"微笑"}]}]}
     * 所有表情图片统一放在 static/emoji/ 文件夹里（文件本身是 SVG，中文名登记在清单中）
     */
    function emoji_categories(): array
    {
        static $cats = null;
        if ($cats !== null) {
            return $cats;
        }
        $cats = [];
        $file = CB_ROOT . '/static/emoji/emoji.json';
        if (is_file($file)) {
            $data = json_decode((string)@file_get_contents($file), true);
            if (is_array($data) && !empty($data['categories']) && is_array($data['categories'])) {
                $cats = $data['categories'];
            }
        }
        return $cats;
    }
}

if (!function_exists('emoji_url')) {
    /**
     * 表情图片地址：统一指向站点 static/emoji/ 目录
     */
    function emoji_url(string $file): string
    {
        return site_base() . '/static/emoji/' . rawurlencode($file);
    }
}

if (!function_exists('emoji_picker_html')) {
    /**
     * 渲染表情选择面板的内部结构
     * - 按分类分组展示（分类名与每个表情的中文名来自 emoji.json）
     * - 按钮上的 data-emoji 仍是真实表情字符，发送消息时直接写入内容，不影响后端存储
     * - 底部 label 在鼠标悬停时显示表情中文名（由页面脚本更新）
     */
    function emoji_picker_html(string $placeholder = '把鼠标移到表情上查看名称'): string
    {
        $cats = emoji_categories();
        if (!$cats) {
            return '<div class="cb-emoji-empty">' . h(L('未找到表情文件：static/emoji/emoji.json')) . '</div>';
        }
        $html = '<div class="cb-emoji-scroll">';
        foreach ($cats as $cat) {
            $items = is_array($cat['items'] ?? null) ? $cat['items'] : [];
            if (!$items) {
                continue;
            }
            $html .= '<div class="cb-emoji-group">'
                . '<div class="cb-emoji-group__title">' . h((string)($cat['name'] ?? '')) . '</div>'
                . '<div class="cb-emoji-grid">';
            foreach ($items as $it) {
                $char = (string)($it['char'] ?? '');
                $name = (string)($it['name'] ?? '');
                $file = (string)($it['file'] ?? '');
                if ($char === '' || $file === '') {
                    continue;
                }
                $html .= '<button type="button" data-emoji="' . h($char) . '" data-emoji-name="' . h($name) . '"'
                    . ' title="' . h($name) . '" aria-label="' . h($name) . '">'
                    . '<img src="' . h(emoji_url($file)) . '" alt="' . h($name) . '" loading="lazy" draggable="false">'
                    . '</button>';
            }
            $html .= '</div></div>';
        }
        $html .= '</div><div class="cb-emoji-label" data-emoji-label>' . h($placeholder) . '</div>';
        return $html;
    }
}

if (!function_exists('emoji_map')) {
    /**
     * 表情字符 → 文件/中文名 映射（按字符长度从长到短排序，保证组合表情先匹配）
     *
     * @return array<string, array{file:string, name:string}>
     */
    function emoji_map(): array
    {
        static $map = null;
        if ($map !== null) {
            return $map;
        }
        $map = [];
        foreach (emoji_categories() as $cat) {
            foreach ((is_array($cat['items'] ?? null) ? $cat['items'] : []) as $it) {
                $char = (string)($it['char'] ?? '');
                $file = (string)($it['file'] ?? '');
                if ($char === '' || $file === '') {
                    continue;
                }
                $map[$char] = ['file' => $file, 'name' => (string)($it['name'] ?? '')];
            }
        }
        // 长的字符（带变体选择符 / 组合序列）排前面
        uksort($map, static fn(string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a) ?: strcmp($a, $b));
        return $map;
    }
}

if (!function_exists('emoji_inline')) {
    /**
     * 把（已转义的）文本里的表情字符换成带中文名称的内联图片
     * 图片来自 static/emoji；data-emoji-name 中文名 + data-emoji-char 原始字符，页面脚本据此显示「名称 + 字符」提示
     */
    function emoji_inline(string $escaped): string
    {
        $map = emoji_map();
        if (!$map) {
            return $escaped;
        }
        $pairs = [];
        foreach ($map as $char => $meta) {
            $name = h($meta['name']);
            $charAttr = h($char);
            $pairs[$char] = '<img class="cb-emoji-inline" src="' . h(emoji_url($meta['file'])) . '"'
                . ' alt="' . $charAttr . '" data-emoji-char="' . $charAttr . '"'
                . ' data-emoji-name="' . $name . '" title="' . $name . '"'
                . ' loading="lazy" draggable="false">';
        }
        return strtr($escaped, $pairs);
    }
}

if (!function_exists('emoji_in_content')) {
    /**
     * 把已渲染的富文本 HTML 正文里的表情字符换成内联图片（带中文名 title）。
     * 只处理标签之间的文本节点，跳过标签本身，避免把 href / alt 等属性里的字符误替换成 <img>。
     * 用于帖子正文 / 回复 / 楼中楼等展示：入库存的是原始字符，展示时统一渲染成 static/emoji 图片，
     * 与编辑器所见保持一致，并在鼠标悬停时显示中文名。
     */
    function emoji_in_content(string $html): string
    {
        if ($html === '') {
            return $html;
        }
        if (strpos($html, '<') === false) {
            return emoji_inline($html);
        }
        $out = preg_replace_callback('/(<[^>]*>)|([^<]+)/s', static function (array $m): string {
            if (!empty($m[1])) {
                return $m[1]; // HTML 标签：原样保留
            }
            return emoji_inline($m[2] ?? ''); // 文本节点：替换表情字符
        }, $html);
        return $out === null ? $html : $out;
    }
}

if (!function_exists('chat_content_html')) {
    /**
     * 聊天内容渲染（前台 / 后台统一）：先转义，再把图片 Markdown 转成缩略图，最后把表情字符换成带中文名的内联图片。
     * 返回已安全的 HTML；换行交由调用处按需 nl2br。
     */
    function chat_content_html(string $raw): string
    {
        $safe = h($raw);
        $html = preg_replace_callback(
            '/!\[([^\]]*)\]\((https?:\/\/[^\s)]+\.(?:png|jpe?g|gif|webp|bmp))\)/i',
            static fn(array $m): string => '<a href="' . h($m[2]) . '" target="_blank" rel="noopener">'
                . '<img class="cb-chat__img" src="' . h($m[2]) . '" alt="' . h($m[1]) . '" loading="lazy"></a>',
            $safe
        ) ?? $safe;
        return emoji_inline($html);
    }
}

if (!function_exists('emoji_js_data')) {
    /**
     * 给前端脚本用的表情清单：[[字符, 图片地址, 中文名], ...]（长的字符在前）
     */
    function emoji_js_data(): array
    {
        $out = [];
        foreach (emoji_map() as $char => $meta) {
            $out[] = [$char, emoji_url($meta['file']), $meta['name']];
        }
        return $out;
    }
}

if (!function_exists('highlight_keyword')) {
    /**
     * 搜索结果关键词高亮：先转义，再插入 <mark>
     */
    function highlight_keyword(string $text, string $keyword): string
    {
        $safe = h($text);
        $keyword = trim($keyword);
        if ($keyword === '') {
            return $safe;
        }
        $needle = h($keyword);
        return preg_replace('/' . preg_quote($needle, '/') . '/iu', '<mark>$0</mark>', $safe) ?? $safe;
    }
}

if (!function_exists('forum_icon_html')) {
    /**
     * 板块头像：支持图片 URL / 本地上传地址 / emoji / 文本
     */
    function forum_icon_html(array $forum, string $class = ''): string
    {
        $icon = trim((string)($forum['icon'] ?? ''));
        $cls = trim('cb-forum-icon ' . $class);
        if ($icon === '') {
            // 默认板块图标：有新帖用 forum_new，否则 forum_old
            $isNew = (int)($forum['today_threads'] ?? 0) > 0
                || (!empty($forum['last_post_at']) && strtotime((string)$forum['last_post_at']) >= time() - 86400);
            $img = $isNew ? 'images/forum_new.webp' : 'images/forum_old.webp';
            return '<img class="' . h($cls) . ' cb-forum-icon--' . ($isNew ? 'new' : 'old') . '" src="' . h(asset($img)) . '" alt="" loading="lazy" decoding="async">';
        }
        if (preg_match('#^(https?://|/|data:image/)#i', $icon)) {
            return '<img class="' . h($cls) . '" src="' . h($icon) . '" alt="" loading="lazy" decoding="async">';
        }
        return '<span class="' . h($cls) . ' cb-forum-icon--text">' . h($icon) . '</span>';
    }
}

if (!function_exists('imgpick_field')) {
    /**
     * 图片选择框：4:3 预览框，点击后弹出「上传 / 附件库 / 链接」；已有图片时右上角显示操作按钮
     */
    function imgpick_field(string $name, string $value = '', array $opt = []): string
    {
        $value = trim($value);
        $isImg = $value !== '' && preg_match('#^(https?://|/|data:image/)#i', $value);
        $align = (string)($opt['align'] ?? 'left');
        $html = '<div class="cb-imgpick' . ($isImg ? ' has-image' : '') . '">'
            . '<input type="hidden" name="' . h($name) . '" value="' . h($value) . '">'
            . '<div class="cb-imgpick-box" data-imgpick title="' . L('点击选择图片') . '">'
            . '<img class="cb-imgpick-img" src="' . ($isImg ? h($value) : '') . '"' . ($isImg ? '' : ' hidden') . ' alt="">'
            . '<span class="cb-imgpick-empty"' . ($isImg ? ' hidden' : '') . '>'
            . '<span class="cb-imgpick-plus" aria-hidden="true">+</span>'
            . '<span class="cb-imgpick-label">' . L('选择图片') . '</span>'
            . '</span>'
            . '<button class="cb-imgpick-more" type="button" data-imgpick-more title="' . L('更换或删除') . '"' . ($isImg ? '' : ' hidden') . '>⋯</button>'
            . '</div>'
            . '<div class="cb-imgpick-hint">' . L('支持本地上传 · 附件库 · 图片链接') . '</div>'
            . '<input class="cb-imgpick-file" type="file" accept="image/*">'
            . '<div class="cb-imgpick-pop' . ($align === 'right' ? ' align-right' : '') . '">'
            . '<div class="cb-imgpick-pop-title">' . L('选择图片来源') . '</div>'
            . '<button type="button" data-imgpick-act="upload">' . L('上传') . ' · ' . L('从本地上传图片') . '</button>'
            . '<button type="button" data-imgpick-act="library">' . L('附件库') . ' · ' . L('从已上传文件中选择') . '</button>'
            . '<button type="button" data-imgpick-act="link">' . L('链接') . ' · ' . L('粘贴图片网址') . '</button>'
            . ($isImg ? '<button type="button" class="danger" data-imgpick-act="clear">' . L('删除') . '</button>' : '')
            . '</div></div>';
        return $html;
    }
}

if (!function_exists('circle_icon_url')) {
    /**
     * 校验圈子图标地址：本地 data/uploads 下文件已不存在时返回空串，页面回退为文字头像，避免裂图
     */
    function circle_icon_url(string $icon): string
    {
        $icon = trim($icon);
        if ($icon === '' || !preg_match('#^(https?://|/)#i', $icon)) {
            return '';
        }
        $path = (string)(parse_url($icon, PHP_URL_PATH) ?? '');
        $pos = strpos($path, '/data/uploads/');
        if ($pos === false) {
            // 非站内上传目录（外链、静态图等）交给浏览器加载
            return $icon;
        }
        if (preg_match('#^https?://#i', $icon)) {
            $host = strtolower((string)(parse_url($icon, PHP_URL_HOST) ?? ''));
            $selfHosts = [];
            foreach ([site_base(), (string)config('site_url', ''), isset($_SERVER['HTTP_HOST']) ? 'http://' . $_SERVER['HTTP_HOST'] : ''] as $u) {
                $h = strtolower((string)(parse_url($u, PHP_URL_HOST) ?? ''));
                if ($h !== '') {
                    $selfHosts[$h] = true;
                }
            }
            if ($host !== '' && $selfHosts && !isset($selfHosts[$host])) {
                return $icon;
            }
        }
        $rel = rawurldecode(substr($path, $pos + strlen('/data/uploads/')));
        $rel = str_replace(['..', "\0", '\\'], '', ltrim($rel, '/'));
        if ($rel === '' || !is_file(CB_UPLOAD . '/' . $rel)) {
            return '';
        }
        return $icon;
    }
}

if (!function_exists('cb_editor_icons')) {
    /**
     * 编辑器 JS 运行时可能用到的图标清单（加载 editor.js 时预登记）
     */
    function cb_editor_icons(): array
    {
        return [
            'h', 'bold', 'italic', 'underline', 'strike', 'ul', 'ol', 'quote', 'hr',
            'code', 'fold', 'table', 'link', 'image', 'attach', 'emoji', 'undo', 'redo',
            'clear', 'md', 'preview', 'bgimage',
            'align-left', 'align-center', 'align-right', 'float-left', 'float-none',
            'attachment-file', 'close', 'panel-right', 'columns', 'expand', 'collapse', 'sup', 'sub', 'task', 'toc', 'sample', 'layout',
        ];
    }
}

if (!function_exists('currency_name')) {
    /**
     * 站点自定义货币名称（后台「货币规则」可改，如：软妹币、美刀、金币）
     */
    function currency_name(): string
    {
        $name = trim((string)config('currency_name', '金币'));
        return $name !== '' ? $name : '金币';
    }
}

if (!function_exists('license_options')) {
    /**
     * 版权许可证预设：key => [名称, 说明]
     * 自定义版权（license=custom）的内容存 threads.license_custom
     */
    function license_options(): array
    {
        return [
            '' => ['默认（未声明）', '转载前请先联系作者'],
            'cc0' => ['CC0 1.0 公共领域', '可自由转载、修改与商用，无需署名'],
            'cc-by' => ['CC BY 4.0 署名', '可转载、修改与商用，需注明作者与出处'],
            'cc-by-sa' => ['CC BY-SA 4.0 署名-相同方式共享', '可转载与修改，需署名并以相同协议共享'],
            'cc-by-nd' => ['CC BY-ND 4.0 署名-禁止演绎', '可转载，需署名，但不得修改原文'],
            'cc-by-nc' => ['CC BY-NC 4.0 署名-非商业', '可转载与修改，需署名，不得用于商业用途'],
            'cc-by-nc-sa' => ['CC BY-NC-SA 4.0 署名-非商业-相同方式共享', '可转载与修改，需署名，非商业且相同协议共享'],
            'all' => ['禁止转载', '版权归作者所有，未经许可不得转载'],
            'custom' => ['自定义', ''],
        ];
    }
}

if (!function_exists('license_text')) {
    /**
     * 帖子的版权说明文案（选了预设返回「名称：说明」，自定义返回其内容）
     */
    function license_text(array $thread): string
    {
        $key = (string)($thread['license'] ?? '');
        if ($key === '') {
            return '';
        }
        $opts = license_options();
        if ($key === 'custom') {
            return trim((string)($thread['license_custom'] ?? ''));
        }
        return ($opts[$key][0] ?? '') . '：' . ($opts[$key][1] ?? '');
    }
}

if (!function_exists('is_https')) {
    function is_https(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if ((($_SERVER['SERVER_PORT'] ?? '') == 443)) {
            return true;
        }
        if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
            return true;
        }
        return false;
    }
}

if (!function_exists('client_ip')) {
    function client_ip(): string
    {
        $keys = ['HTTP_X_FORWARDED_FOR', 'HTTP_CLIENT_IP', 'REMOTE_ADDR'];
        foreach ($keys as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = trim(explode(',', (string)$_SERVER[$key])[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }
        return '0.0.0.0';
    }
}

if (!function_exists('lang')) {
    /**
     * 界面文案翻译（键为中文原文）
     *
     * 中文环境直接返回原文（零字典开销）；其它语言查语言包，
     * 未收录的词条优雅降级为中文原文，界面永不出现空白。
     * 注意：只翻译界面文案，切勿用于用户产生的内容。
     */
    function lang(string $key, array $replace = []): string
    {
        return \App\Core\Lang::t($key, $replace);
    }
}

if (!function_exists('L')) {
    /** lang() 的简短别名，便于模板中书写 */
    function L(string $key, array $replace = []): string
    {
        return \App\Core\Lang::t($key, $replace);
    }
}

if (!function_exists('flash')) {
    function flash(string $key, $value = null)
    {
        return App\Core\Session::flash($key, $value);
    }
}

if (!function_exists('is_mobile')) {
    function is_mobile(): bool
    {
        $ua = strtolower((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
        return (bool)preg_match('/(android|iphone|ipad|ipod|mobile|windows phone)/i', $ua);
    }
}

if (!function_exists('cb_hex_rgba')) {
    /**
     * 十六进制颜色 + 0-100 透明度 → rgba()。
     */
    function cb_hex_rgba(string $hex, int $alpha = 100): string
    {
        $hex = ltrim(trim($hex), '#');
        if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
            $hex = 'ffffff';
        }
        $alpha = max(0, min(100, $alpha));
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
        return 'rgba(' . $r . ',' . $g . ',' . $b . ',' . number_format($alpha / 100, 2, '.', '') . ')';
    }
}
