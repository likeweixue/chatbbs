<?php
$currentUser = $current_user ?? null;
$siteName = $site_name ?? config('site_name', 'ChatBBS');
$unread = $unread_notifications ?? 0;
$unreadMsg = $unread_messages ?? 0;
$menus = $menus ?? [];
$adminMenu = $admin_menu ?? null;
$sidebarOn = ($sidebar_enable ?? 1) && (!isset($hide_sidebar) || !$hide_sidebar);
// 单栏布局不渲染侧栏
if (($site_layout ?? config('site_layout', 'island')) === 'single') { $sidebarOn = false; }
$side = $sidebar_side ?? 'right';
// 侧边栏默认折叠：未手动切换过的访客先看到完整内容区
$sidebarDefaultHidden = (int)config('sidebar_default_hidden', 1) === 1;
$sidebarCollapsed = !$sidebarOn || $sidebarDefaultHidden;
$layoutMode = (string)($site_layout ?? config('site_layout', 'island'));
$island = $layoutMode === 'island';
$single = $layoutMode === 'single';
$islandSide = (string)config('island_sidebar_side', 'left') === 'right' ? 'right' : 'left';
$islandWidth = max(200, min(360, (int)config('island_sidebar_width', 240)));
$islandDefaultHidden = (int)config('island_sidebar_default_hidden', 0) === 1;
$diyImage = trim((string)config('diy_image', ''));
$diyPos = (string)config('diy_position', 'top');
$diyPos = in_array($diyPos, ['top', 'bottom', 'global'], true) ? $diyPos : 'top';
$diyOpacity = max(0, min(100, (int)config('diy_opacity', 20))) / 100;
$diyOpacityCss = number_format($diyOpacity, 2, '.', '');
$diyFeather = max(0, min(300, (int)config('diy_feather', 60)));
$noticeTitle = trim((string)config('notice_banner_title', ''));
$noticeText = trim((string)config('notice_banner_text', ''));
$isHomePage = !empty($is_home_page);
$noticeOn = $isHomePage && (int)config('notice_banner_enable', 1) === 1 && ($noticeTitle !== '' || $noticeText !== '');
$noticeAuto = max(0, min(3600, (int)config('notice_banner_auto_close', 0)));
$noticeBg = trim((string)config('notice_banner_bg', ''));
$noticeColor = trim((string)config('notice_banner_color', ''));
$noticeStyle = '';
if (preg_match('/^#[0-9a-fA-F]{6}$/', $noticeBg)) { $noticeStyle .= 'background:' . $noticeBg . ';'; }
if (preg_match('/^#[0-9a-fA-F]{6}$/', $noticeColor)) { $noticeStyle .= 'color:' . $noticeColor . ';'; }
$theme = \App\Core\View::theme();
// 发布主题页采用 Flarum 风格全屏写作界面（隐藏站点名、汉堡换 X、右上改为发布）
$composing = (($editing_page ?? '') === 'create');
$mainClass = 'container cb-main';
if ($single) {
    $mainClass = 'container cb-main cb-main--single';
} elseif ($island) {
    $mainClass .= ' cb-main--island';
    if ($islandSide === 'right') {
        $mainClass .= ' island-side-right';
    }
    if ($islandDefaultHidden) {
        $mainClass .= ' island-primary-hidden island-aside-hidden';
    }
} else {
    if ($side === 'left') {
        $mainClass .= ' sidebar-left';
    }
    if ($sidebarCollapsed) {
        $mainClass .= ' sidebar-hidden';
    }
}

$logoType = (string)config('logo_type', 'text');
$logoImg = (string)config('site_logo', '');
$logoText = trim((string)config('logo_text', ''));
if ($logoText === '') {
    $logoText = $siteName;
}
// 顶栏左侧显示当前页面名（如首页菜单「帖子」），没有对应菜单时退回页面标题
$pageTitle = trim((string)($current_page_title ?? ''));
if ($pageTitle === '' && isset($title)) {
    $pageTitle = trim((string)$title);
}
if ($pageTitle === '') {
    $pageTitle = $logoText;
}
$favicon = (string)config('site_favicon', '');
// 友链条：放在主内容网格内、紧贴三栏底部，避免页脚上方出现两块空白
$footerLinks = ((int)config('single_links_panel', 1) === 1) ? \App\Services\FooterStats::links() : [];
?>
<!DOCTYPE html>
<html lang="<?= h(\App\Core\Lang::current()) ?>" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h(($title ?? '') !== '' ? $title . ' - ' . $siteName : $siteName) ?></title>
<meta name="description" content="<?= h(config('site_description', '')) ?>">
<meta name="keywords" content="<?= h(config('site_keywords', '')) ?>">
<link rel="icon" type="image/svg+xml" href="<?= h(($favicon !== '' ? $favicon : asset('images/logo.svg')) . '?v=' . CB_VERSION) ?>">
<?php if ((int)config('rss_enable', 1) === 1): ?>
<link rel="alternate" type="application/rss+xml" title="<?= h($siteName) ?> RSS" href="<?= h(url('rss')) ?>">
<?php endif; ?>
<?php
// CSS 内容变更时自动刷新浏览器 / CDN 缓存，无需改动版本号
$cbCssFile = CB_THEME_DIR . '/' . \App\Core\View::theme() . '/assets/css/style.css';
if (!is_file($cbCssFile)) { $cbCssFile = CB_THEME_DIR . '/default/assets/css/style.css'; }
?>
<link rel="stylesheet" href="<?= h(theme_asset('css/style.css') . '?v=' . CB_VERSION . '&cb=' . (int)@filemtime($cbCssFile)) ?>">
<?php if (\App\Core\View::theme() === 'classic'): ?>
<link rel="stylesheet" href="<?= h(theme_asset('css/skin-classic.css') . '?v=' . CB_VERSION) ?>">
<?php endif; ?>
<link rel="stylesheet" href="<?= h(theme_asset('css/yitext.css') . '?v=' . CB_VERSION) ?>">
<?php
// 外观微调：圆角大小 / 主题主色（后台「扩展管理 → 主题 → 外观微调」设置）
$radius = (int)config('theme_radius', 4);
$radius = max(0, min(24, $radius));
$radiusSm = $radius;
$radiusLg = $radius;
$primary = (string)config('theme_primary', '#4D698E');
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $primary)) {
    $primary = '#4D698E';
}
$headerBg = (string)config('theme_header_bg', '#ffffff');
$headerText = (string)config('theme_header_text', '#1f2329');
$headerOpacity = max(0, min(100, (int)config('theme_header_opacity', 100)));
$islandBg = (string)config('theme_island_bg', '#ffffff');
$islandText = (string)config('theme_island_text', '#1f2329');
$islandOpacity = max(0, min(100, (int)config('theme_island_opacity', 100)));
$footerBg = (string)config('theme_footer_bg', '#ffffff');
$footerText = (string)config('theme_footer_text', '#4e5969');
$footerOpacity = max(0, min(100, (int)config('theme_footer_opacity', 100)));
$forumHeaderBg = (string)config('theme_forum_header_bg', '#f7f8fa');
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $headerBg)) { $headerBg = '#ffffff'; }
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $headerText)) { $headerText = '#1f2329'; }
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $islandBg)) { $islandBg = '#ffffff'; }
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $islandText)) { $islandText = '#1f2329'; }
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $footerBg)) { $footerBg = '#ffffff'; }
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $footerText)) { $footerText = '#4e5969'; }
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $forumHeaderBg)) { $forumHeaderBg = '#f7f8fa'; }
$vars = "--radius-sm:{$radiusSm}px;--radius:{$radius}px;--radius-lg:{$radiusLg}px;"
    . "--color-primary:{$primary};--color-link:{$primary};";
// 只在用户真正改过颜色时输出覆盖变量，避免默认白色把暗色模式顶栏/页脚刷白
if ($headerBg !== '#ffffff' || $headerText !== '#1f2329' || $headerOpacity !== 100) {
    $vars .= "--cb-header-bg:" . cb_hex_rgba($headerBg, $headerOpacity) . ";--cb-header-text:{$headerText};";
}
if ($islandBg !== '#ffffff' || $islandText !== '#1f2329' || $islandOpacity !== 100) {
    $vars .= "--cb-island-bg:" . cb_hex_rgba($islandBg, $islandOpacity) . ";--cb-island-text:{$islandText};";
}
if ($footerBg !== '#ffffff' || $footerText !== '#4e5969' || $footerOpacity !== 100) {
    $vars .= "--cb-footer-bg:" . cb_hex_rgba($footerBg, $footerOpacity) . ";--cb-footer-text:{$footerText};";
}
if ($forumHeaderBg !== '#f7f8fa') { $vars .= "--cb-forum-head-bg:{$forumHeaderBg};"; }
?>
<style>:root{<?= $vars ?>}html[data-theme="dark"]{<?= $vars ?>}</style>
<script>
  window.CB_SITE_URL = '<?= h(site_base() . '/') ?>';
  window.CB_URL_MODE = '<?= h(cb_url_mode()) ?>';
  /* 接口 / 页面地址前缀：兼容模式下为 /?r= ，伪静态模式下为 / */
  window.CB_API_BASE = '<?= h(cb_url_mode() === 'query' ? site_base() . '/?r=' : site_base() . '/') ?>';
  window.CB_PAGE_BASE = window.CB_API_BASE;
  window.CB_CSRF = '<?= h(csrf_token()) ?>';
  window.CB_REPLY_PREVIEW = <?= (int)config('reply_preview_count', 5) ?>;
  /* 按举报类型的举报原因（后台可配置），供举报框动态加载 */
  window.CB_REPORT_REASONS = <?= json_encode(\App\Models\Report::reasonsMap(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  /* 准实时刷新配置 */
  window.CB_LIVE = {
    enable: <?= (int)config('live_enable', 1) === 1 ? 'true' : 'false' ?>,
    interval: <?= max(2000, (int)config('live_poll_interval', 3000)) ?>
  };
  /* 界面文案字典：中文为空对象（直接返回原文），其它语言才有内容。
     只翻译界面名词，用户产生的内容不走这里。 */
  window.CB_LANG = <?= json_encode(\App\Core\Lang::jsMap(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  window.cbT = function (s) {
    var m = window.CB_LANG;
    return (m && Object.prototype.hasOwnProperty.call(m, s)) ? m[s] : s;
  };
  <?php
  // 只有带编辑器的页面才内联表情清单，编辑器据此把正文表情渲染成与面板一致的 Twemoji 图片
  $needEmojiData = !empty($load_editor) || str_contains((string)($content ?? ''), 'data-editor');
  if ($needEmojiData) {
      echo 'window.CB_EMOJI_DATA = '
          . json_encode(emoji_js_data(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)
          . ';';
  }
  ?>
</script>
</head>
<body class="cb-body<?= $composing ? ' cb-composing' : '' ?><?= $island ? ' cb-island' : '' ?><?= $single ? ' cb-single' : '' ?><?= $diyImage !== '' ? ' cb-has-diy' : '' ?><?= (string)config('avatar_shape', 'circle') === 'square' ? ' cb-avatar-square' : '' ?><?= (string)config('thread_actions_display', 'hover') === 'always' ? ' cb-actions-always' : '' ?>"<?php if ($single): ?><?php $singleW = max(0, min(1800, (int)config('single_width', 0))); ?> style="--single-width:<?= (int)($singleW > 0 ? $singleW : 1200) ?>px"<?php endif; ?>>
<?php if ($diyImage !== '' && $diyPos === 'global'): ?>
<div class="cb-diy-global" style="background-image:url('<?= h($diyImage) ?>');opacity:<?= $diyOpacityCss ?>" aria-hidden="true"></div>
<?php endif; ?>

<!-- 莱因：工程图纸式系统状态条 -->
<div class="wl-strip" aria-hidden="true">
  <div class="wl-strip__inner">
    <span><b>RHINE</b> / <?= h($siteName) ?></span>
    <span class="wl-strip__mid">PUBLIC ARCHIVE &middot; FORUM SYSTEM</span>
    <span><i class="wl-dot"></i> ONLINE<span class="wl-strip__sep">/</span><?= date('Y.m.d') ?></span>
  </div>
</div>

<header class="cb-header" id="cb-header">
  <div class="cb-header__inner">
    <?php if ($composing): ?>
      <a class="cb-burger cb-compose-exit" href="<?= h(url('')) ?>" aria-label="<?= L('退出写作') ?>" title="<?= L('退出写作') ?>">
        <?= cb_icon('close') ?>
      </a>
    <?php elseif (!empty($back_url)): ?>
      <a class="cb-burger cb-back-btn" href="<?= h($back_url) ?>" aria-label="<?= L('返回') ?>" title="<?= L('返回') ?>">
        <?= cb_icon('arrow-left') ?>
      </a>
    <?php else: ?>
      <button class="cb-burger" id="cb-burger" type="button" aria-label="<?= L('展开菜单') ?>" aria-expanded="false">
        <span></span><span></span><span></span>
      </button>
    <?php endif; ?>

    <?php if ($composing): ?>
      <span class="cb-compose-title"><?= L('发布主题') ?></span>
    <?php else: ?>
    <a class="cb-logo" href="<?= h(url('')) ?>">
      <?php if ($logoType === 'image' && $logoImg !== ''): ?>
        <img src="<?= h($logoImg) ?>" alt="<?= h($siteName) ?>">
      <?php else: ?>
        <span class="wl-logo-wrap">
          <span class="cb-logo__text"><?= h($pageTitle) ?></span>
          <span class="wl-logo-sub">RHINE / FORUM SYSTEM</span>
        </span>
      <?php endif; ?>
    </a>
    <?php endif; ?>

    <div class="cb-header__main" id="cb-drawer">
      <div class="cb-drawer__head">
        <span class="cb-drawer__title"><?= h($siteName) ?></span>
        <button class="cb-drawer__close" id="cb-drawer-close" type="button" aria-label="<?= L('关闭菜单') ?>"><?= cb_icon('close') ?></button>
      </div>

      <form class="cb-search cb-drawer-search" action="<?= h(url('search')) ?>" method="get">
        <input type="text" name="q" placeholder="<?= L('搜索…') ?>" autocomplete="off"
               value="<?= h(\App\Core\Request::get('q', '')) ?>">
      </form>

      <?php if ($noticeOn): ?>
        <div class="cb-notice-banner cb-notice-banner--drawer" data-notice-banner data-auto-close="<?= (int)$noticeAuto ?>"<?= $noticeStyle !== '' ? ' style="' . h($noticeStyle) . '"' : '' ?>>
          <div class="cb-notice-banner__inner">
            <div class="cb-notice-banner__text">
              <?php if ($noticeTitle !== ''): ?><b><?= h($noticeTitle) ?></b><?php endif; ?>
              <?php if ($noticeText !== ''): ?><span><?= nl2br(h($noticeText)) ?></span><?php endif; ?>
            </div>
            <button type="button" class="cb-notice-banner__close" data-notice-close aria-label="<?= L('关闭通知') ?>"><?= cb_icon('close') ?></button>
          </div>
        </div>
      <?php endif; ?>

      <nav class="cb-nav">
        <?php foreach ($menus as $m):
          $mUrl = str_starts_with((string)$m['url'], 'http') ? (string)$m['url'] : url(ltrim((string)$m['url'], '/'));
          $hasSub = !empty($m['children']);
        ?>
          <?php if ($hasSub): ?>
            <div class="cb-nav-item has-sub">
              <a href="<?= h($mUrl) ?>" target="<?= h($m['target']) ?>" class="cb-nav-item__main" data-nav-sub-toggle="nav-sub-<?= (int)$m['id'] ?>">
                <?= h($m['title']) ?><span class="cb-nav-caret" aria-hidden="true">▾</span>
              </a>
            </div>
          <?php else: ?>
            <a href="<?= h($mUrl) ?>" target="<?= h($m['target']) ?>"><?= h($m['title']) ?></a>
          <?php endif; ?>
        <?php endforeach; ?>
      </nav>

      <?php if ($island): ?>
        <div class="cb-drawer__island">
          <?= \App\Core\View::partial('partials/island_nav', array_merge(get_defined_vars(), ['island_nav_drawer' => true])) ?>
        </div>
      <?php endif; ?>

      <div class="cb-header__right">
        <?php if ($island): ?>
        <div class="cb-header-search" data-header-search>
          <button type="button" class="cb-icon-btn cb-header-search__toggle" aria-label="<?= L('搜索') ?>" title="<?= L('搜索') ?>">
            <?= cb_icon('search') ?>
          </button>
          <form class="cb-search" action="<?= h(url('search')) ?>" method="get">
            <input type="text" name="q" placeholder="<?= L('搜索…') ?>" autocomplete="off"
                   value="<?= h(\App\Core\Request::get('q', '')) ?>">
          </form>
        </div>
        <?php else: ?>
        <form class="cb-search" action="<?= h(url('search')) ?>" method="get">
          <input type="text" name="q" placeholder="<?= L('搜索…') ?>" autocomplete="off"
                 value="<?= h(\App\Core\Request::get('q', '')) ?>">
        </form>
        <?php endif; ?>

        <?php
        $layoutOptions = \App\Services\LayoutPreference::options();
        $layoutSwitchable = \App\Services\LayoutPreference::userSwitchable();
        ?>
        <div class="cb-dropdown cb-layout-menu">
          <button class="cb-icon-btn<?= $layoutSwitchable ? '' : ' off' ?>" id="btn-layout" type="button"
                  title="<?= $layoutSwitchable ? L('布局') : L('站点未开放布局自定义') ?>"
                  aria-haspopup="true" aria-expanded="false"<?= $layoutSwitchable ? '' : ' disabled' ?>>
            <?= cb_icon('layout') ?>
          </button>
          <?php if ($layoutSwitchable): ?>
          <div class="cb-dropdown__menu" id="menu-layout">
            <div class="head"><span><?= cb_icon('layout') ?> <?= L('布局') ?></span></div>
            <div class="cb-theme-menu__list">
              <?php foreach ($layoutOptions as $lk => $ln): ?>
                <a class="cb-theme-choice <?= $layoutMode === $lk ? 'on' : '' ?>"
                   href="<?= h(url('layout/' . rawurlencode($lk) . '?back=' . rawurlencode((string)($_SERVER['REQUEST_URI'] ?? '/')))) ?>"><?= h($ln) ?></a>
              <?php endforeach; ?>
            </div>
          </div>
          <?php endif; ?>
        </div>

        <div class="cb-dropdown cb-theme-menu">
          <button class="cb-icon-btn" id="btn-theme" type="button" title="<?= L('外观 / 色调') ?>" aria-haspopup="true">
            <?= cb_icon('shirt') ?>
          </button>
          <div class="cb-dropdown__menu" id="menu-theme">
            <div class="head"><span><?= cb_icon('shirt') ?> <?= L('外观 / 色调') ?></span></div>
            <div class="cb-theme-menu__list">
              <div class="cb-theme-menu__label"><?= L('明暗') ?></div>
              <button type="button" class="cb-theme-choice" data-theme-mode="light">☀ <?= L('明亮') ?></button>
              <button type="button" class="cb-theme-choice" data-theme-mode="dark">☾ <?= L('暗色') ?></button>
              <button type="button" class="cb-theme-choice" data-theme-mode="auto">◐ <?= L('跟随系统') ?></button>
              <div class="cb-theme-menu__label"><?= L('色调') ?></div>
              <button type="button" class="cb-theme-choice" data-palette="default"><?= L('默认') ?></button>
              <button type="button" class="cb-theme-choice" data-palette="green"><?= L('绿色护眼纸') ?></button>
              <button type="button" class="cb-theme-choice" data-palette="retro"><?= L('黄色复古') ?></button>
              <button type="button" class="cb-theme-choice" data-palette="blackgold"><?= L('黑金') ?></button>
              <button type="button" class="cb-theme-choice" data-palette="orange"><?= L('橙黄') ?></button>
            </div>
          </div>
        </div>

        <?php
        // 语言切换：下拉列出可用语言，切换后回到当前页
        $langList = \App\Core\Lang::available();
        $curLang  = \App\Core\Lang::current();
        $langOn   = count($langList) > 1 && (int)config('lang_switch', 1) === 1;
        $reqUri   = (string)($_SERVER['REQUEST_URI'] ?? '');
        $backPath = trim((string)parse_url($reqUri, PHP_URL_PATH), '/');
        $backQry  = (string)parse_url($reqUri, PHP_URL_QUERY);
        if ($backQry !== '') {
            $backPath .= '?' . $backQry;
        }
        if (strlen($backPath) > 300) {
            $backPath = '';
        }
        ?>
        <?php if ($langOn): ?>
        <div class="cb-dropdown cb-lang-select">
          <button class="cb-icon-btn cb-lang-icon-btn" id="btn-lang" title="Language / <?= L('语言') ?>" aria-haspopup="listbox" aria-expanded="false">
            <svg class="cb-lang-icon" viewBox="0 0 512 512" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
              <path fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="32" d="M48 112h288M192 64v48m80 336l96-224 96 224m-162.5-64h133M281.3 112S257 206 199 277 80 384 80 384"/>
              <path fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="32" d="M256 336s-35-27-72-75-56-85-56-85"/>
            </svg>
          </button>
          <div class="cb-dropdown__menu cb-lang-menu" id="menu-lang">
            <div class="head"><span><?= cb_icon('globe') ?> <?= L('语言') ?> / Language</span></div>
            <div class="list">
              <?php foreach ($langList as $code => $name): ?>
                <a class="item <?= $curLang === $code ? 'on' : '' ?>"
                   href="<?= h(url('lang/' . rawurlencode((string)$code)) . ($backPath !== '' ? '?back=' . rawurlencode($backPath) : '')) ?>">
                  <span class="cb-lang-menu__code"><?= h(strtoupper(substr((string)$code, 0, 2))) ?></span>
                  <span style="flex:1"><?= h($name) ?></span>
                  <?php if ($curLang === $code): ?><span class="cb-lang-menu__tick">✓</span><?php endif; ?>
                </a>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
        <?php endif; ?>

        <?php if ($currentUser): ?>
          <div class="cb-dropdown">
            <button class="cb-icon-btn" id="btn-notifications" title="<?= L('通知') ?>">
              <?= cb_icon('bell') ?>
              <?php if ($unread > 0): ?><span class="cb-badge"><?= (int)$unread ?></span><?php endif; ?>
            </button>
            <div class="cb-dropdown__menu" id="menu-notifications">
              <div class="head"><span><?= L('通知') ?></span><a href="<?= h(url('notifications')) ?>" class="text-sm"><?= L('全部') ?></a></div>
              <div class="list"><div class="cb-empty" style="padding:24px"><?= L('加载中…') ?></div></div>
              <div class="foot">
                <form method="post" action="<?= h(url('notifications/read-all')) ?>" style="margin:0">
                  <?= csrf_field() ?>
                  <button class="cb-btn sm" type="submit"><?= L('全部标记为已读') ?></button>
                </form>
              </div>
            </div>
          </div>

          <a class="cb-icon-btn" id="btn-messages" href="<?= h(url('chat')) ?>" title="<?= L('聊天') ?>">
            <?= cb_icon('mail') ?>
            <?php if ($unreadMsg > 0): ?><span class="cb-badge"><?= (int)$unreadMsg ?></span><?php endif; ?>
          </a>

          <div class="cb-dropdown cb-user-menu">
            <button type="button" class="cb-icon-btn cb-user-menu__btn" id="btn-user-menu" title="<?= L('我的主页') ?>" aria-haspopup="true" aria-expanded="false">
              <img class="cb-avatar cb-avatar-sm" src="<?= h(avatar_url($currentUser)) ?>" alt="">
            </button>
            <div class="cb-dropdown__menu cb-user-menu__panel" id="menu-user">
              <div class="head"><span><?= h((string)($currentUser['nickname'] ?: $currentUser['username'])) ?></span></div>
              <a class="cb-user-menu__item" href="<?= h(url('user/' . $currentUser['id'])) ?>"><?= L('个人主页') ?></a>
              <?php if (!empty($adminMenu)): ?>
                <a class="cb-user-menu__item" href="<?= h(url('admin')) ?>" target="_blank" rel="noopener noreferrer"><?= h(L((string)$adminMenu['title'])) ?> ↗</a>
              <?php endif; ?>
              <a class="cb-user-menu__item cb-user-menu__logout" href="<?= h(url('logout')) ?>"><?= L('退出登录') ?></a>
            </div>
          </div>
        <?php else: ?>
          <a class="cb-btn sm" href="<?= h(url('login')) ?>"><?= L('登录') ?></a>
          <a class="cb-btn sm primary" href="<?= h(url('register')) ?>"><?= L('注册') ?></a>
        <?php endif; ?>

        <?php if ($island): ?>
          <button class="cb-icon-btn" id="island-nav-toggle" data-island-hide type="button"
                  aria-expanded="<?= $islandDefaultHidden ? 'false' : 'true' ?>" title="<?= L('显示 / 隐藏侧栏') ?>" aria-label="<?= L('显示 / 隐藏侧栏') ?>">
            <?= cb_icon('panel-left') ?>
          </button>
          <button class="cb-icon-btn" id="island-nav-side" data-island-side type="button" title="<?= L('切换侧栏位置') ?>" aria-label="<?= L('切换侧栏位置') ?>">
            <?= cb_icon('panel-right') ?>
          </button>
        <?php endif; ?>

        <?php if ($sidebarOn && !$island): ?>
          <button class="cb-icon-btn cb-sidebar-toggle-btn <?= $sidebarCollapsed ? 'off' : '' ?>" id="btn-sidebar-toggle" title="<?= L('显示 / 隐藏侧边栏') ?>">
            <?= cb_icon('panel-right') ?>
          </button>
          <button class="cb-icon-btn" id="btn-sidebar-side" title="<?= L('切换侧边栏到左侧 / 右侧') ?>">
            <?= cb_icon('panel-left') ?>
          </button>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($composing): ?>
      <div class="cb-compose-tools">
        <button class="cb-icon-btn" id="btn-editor-fullscreen" type="button" title="<?= L('全屏编辑') ?>" aria-label="<?= L('全屏编辑') ?>"><?= cb_icon('expand') ?></button>
        <button class="cb-compose-mode" id="btn-thread-mode" type="button"><?= L('高级模式') ?></button>
      </div>
      <button type="button" class="cb-header__publish cb-compose-publish" id="btn-compose-publish" aria-label="<?= L('发布') ?>" title="<?= L('发布') ?>"><?= cb_icon('send') ?></button>
    <?php else: ?>
    <a class="cb-header__publish" href="<?= h(url('thread/create')) ?>" aria-label="<?= L('发布主题') ?>" title="<?= L('发布主题') ?>">
      <?= cb_icon('edit') ?>
    </a>
    <?php endif; ?>
  </div>

  <?php foreach ($menus as $m): if (empty($m['children'])) continue; ?>
    <div class="cb-nav-sub" id="nav-sub-<?= (int)$m['id'] ?>" data-nav-sub-panel>
      <?php foreach ($m['children'] as $sub):
        $subUrl = str_starts_with((string)$sub['url'], 'http') ? (string)$sub['url'] : url(ltrim((string)$sub['url'], '/'));
      ?>
        <a href="<?= h($subUrl) ?>" target="<?= h($sub['target']) ?>"><?= h($sub['title']) ?></a>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>
</header>
<div class="cb-drawer-mask" id="cb-drawer-mask"></div>

<?php if ($noticeOn): ?>
<div class="cb-notice-banner cb-notice-banner--desktop" data-notice-banner data-auto-close="<?= (int)$noticeAuto ?>"<?= $noticeStyle !== '' ? ' style="' . h($noticeStyle) . '"' : '' ?>>
  <div class="cb-notice-banner__inner">
    <div class="cb-notice-banner__text">
      <?php if ($noticeTitle !== ''): ?><b><?= h($noticeTitle) ?></b><?php endif; ?>
      <?php if ($noticeText !== ''): ?><span><?= nl2br(h($noticeText)) ?></span><?php endif; ?>
    </div>
    <button type="button" class="cb-notice-banner__close" data-notice-close aria-label="<?= L('关闭通知') ?>"><?= cb_icon('close') ?></button>
  </div>
</div>
<?php endif; ?>

<?php if ($diyImage !== '' && $diyPos === 'top'): ?>
<div class="cb-diy-banner cb-diy-banner--top" aria-hidden="true" style="--diy-feather:<?= (int)$diyFeather ?>px"><img src="<?= h($diyImage) ?>" alt="" style="opacity:<?= $diyOpacityCss ?>"></div>
<?php endif; ?>

<?php $flashSuccess = flash('success'); $flashError = flash('error'); $flashErrors = flash('errors'); ?>
<div class="container">
  <?php if ($flashSuccess): ?><div class="cb-alert success cb-flash" style="margin-top:16px"><?= h((string)$flashSuccess) ?></div><?php endif; ?>
  <?php if ($flashError): ?><div class="cb-alert error cb-flash" style="margin-top:16px"><?= h((string)$flashError) ?></div><?php endif; ?>
  <?php if (is_array($flashErrors) && $flashErrors): ?>
    <div class="cb-alert error cb-flash" style="margin-top:16px">
      <?php foreach ($flashErrors as $f => $m): ?><div><?= h((string)$m) ?></div><?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<main class="<?= h($mainClass) ?>"
      data-sidebar-default="<?= $sidebarDefaultHidden ? 'hidden' : 'visible' ?>"
      <?php if ($island): ?>style="--island-nav-width:<?= (int)$islandWidth ?>px"
      data-island-default-width="<?= (int)$islandWidth ?>"
      data-island-aside-default-width="280"<?php endif; ?>>
  <?php if ($island): ?>
  <script>
    // 岛屿布局：优先恢复访客本地偏好，避免服务端默认值造成闪动
    (function () {
      var main = document.querySelector('.cb-main--island');
      if (!main) return;
      try {
        var side = localStorage.getItem('cb_island_side');
        if (side === 'right') { main.classList.add('island-side-right'); }
        else if (side === 'left') { main.classList.remove('island-side-right'); }
        var w = parseInt(localStorage.getItem('cb_island_width'), 10);
        if (w >= 200 && w <= 360) { main.style.setProperty('--island-nav-width', w + 'px'); }
        var aw = parseInt(localStorage.getItem('cb_island_aside_width'), 10);
        if (aw >= 200 && aw <= 360) { main.style.setProperty('--island-aside-width', aw + 'px'); }
        var h = localStorage.getItem('cb_island_hidden');
        if (h === '1') { main.classList.add('island-primary-hidden', 'island-aside-hidden'); }
        else if (h === '0') { main.classList.remove('island-primary-hidden', 'island-aside-hidden'); }
        var hp = localStorage.getItem('cb_island_primary_hidden');
        var ha = localStorage.getItem('cb_island_aside_hidden');
        if (hp === '1') main.classList.add('island-primary-hidden');
        else if (hp === '0') main.classList.remove('island-primary-hidden');
        if (ha === '1') main.classList.add('island-aside-hidden');
        else if (ha === '0') main.classList.remove('island-aside-hidden');
        var btn = document.getElementById('island-nav-toggle');
        if (btn) { btn.setAttribute('aria-expanded', (main.classList.contains('island-primary-hidden') && main.classList.contains('island-aside-hidden')) ? 'false' : 'true'); }
      } catch (e) {}
    })();
  </script>
  <?php endif; ?>
  <?php if ($sidebarOn && !$island): ?>
  <script>
    // 恢复访客上次手动选择的侧栏状态，避免服务端默认值与本地偏好不一致时闪动
    (function () {
      try {
        var main = document.querySelector('.cb-main');
        var v = localStorage.getItem('cb_sidebar_hidden');
        if (!main || v === null) { return; }
        main.classList.toggle('sidebar-hidden', v === '1');
        var btn = document.getElementById('btn-sidebar-toggle');
        if (btn) { btn.classList.toggle('off', v === '1'); }
      } catch (e) {}
    })();
  </script>
  <?php endif; ?>
  <?php if ($island): ?>
    <?= \App\Core\View::partial('partials/island_nav', get_defined_vars()) ?>
    <div class="cb-island-resizer" id="island-resizer" role="separator" aria-orientation="vertical"
         aria-label="<?= L('拖拽调整侧栏宽度') ?>" aria-valuemin="200" aria-valuemax="360"
         aria-valuenow="<?= (int)$islandWidth ?>" tabindex="0"></div>
  <?php endif; ?>

  <div class="cb-content">
    <?php $wlPageName = trim((string)($title ?? '')); ?>
    <div class="wl-runhead" aria-hidden="true">
      <span class="wl-runhead__code"><?= h($wlPageName !== '' ? $wlPageName : $siteName) ?></span>
      <span class="wl-runhead__rule"></span>
      <span class="wl-runhead__meta">REF <?= date('Ymd') ?> &middot; <b>RHINE</b></span>
    </div>
    <?php if ($island && !empty($island_tabs)): ?>
      <?= \App\Core\View::partial('partials/island_tabs', ['tabs' => $island_tabs]) ?>
    <?php endif; ?>
    <?= $content ?? '' ?>
    <?php if ($footerLinks): ?>
      <div class="cb-footer-links-strip">
        <span class="cb-footer-links-strip__label"><?= L('友情链接') ?></span>
        <div class="cb-friend-pills">
          <?php foreach ($footerLinks as $link):
            $host = (string)(parse_url($link['url'], PHP_URL_HOST) ?: '');
            $icon = trim((string)($link['icon'] ?? ''));
            $linkIcon = $icon !== '' ? $icon : ($host !== '' ? 'https://' . $host . '/favicon.ico' : '');
          ?>
            <a class="cb-friend-pill" href="<?= h($link['url']) ?>" target="_blank" rel="nofollow noopener" title="<?= h($link['name'] . (trim((string)($link['desc'] ?? '')) !== '' ? ' · ' . $link['desc'] : '')) ?>">
              <?php if ($linkIcon !== ''): ?><img class="cb-friend-pill__ico" src="<?= h($linkIcon) ?>" alt="" loading="lazy" onerror="this.style.display='none'"><?php endif; ?>
              <span><?= h($link['name']) ?></span>
            </a>
          <?php endforeach; ?>
          <a class="cb-friend-pill cb-friend-pill--apply" href="<?= h(url('friend-links')) ?>">+ <?= L('申请友链') ?></a>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <?php if ($sidebarOn && !$island): ?>
    <?= \App\Core\View::partial('partials/sidebar', get_defined_vars()) ?>
  <?php endif; ?>

  <?php if ($island): ?>
    <?= \App\Core\View::partial('partials/sidebar', array_merge(get_defined_vars(), [
      'show_toc' => false,
      'sidebar_class' => 'cb-island-sidebar',
      'sidebar_tools' => true,
      'mods_key' => 'island_sidebar_modules',
    ])) ?>
    <div class="cb-island-resizer cb-island-resizer--aside" id="island-aside-resizer" role="separator"
         aria-orientation="vertical" aria-label="<?= L('拖拽调整侧栏宽度') ?>" aria-valuemin="200" aria-valuemax="360"
         aria-valuenow="280" tabindex="0"></div>
  <?php endif; ?>
</main>

<?php
// 页脚上方面板：论坛统计只在单栏显示（双栏/三栏侧栏已有统计），友链条已放进主内容网格。
$footerStats = null;
if ($single && (int)config('single_stats_panel', 1) === 1) {
    $footerStats = \App\Services\FooterStats::stats();
}
?>
<?php if ($footerStats): ?>
<div class="cb-footer-panels">
  <?php if ($footerStats): ?>
  <div class="cb-card">
    <div class="cb-card__header"><?= L('论坛统计') ?><button class="cb-forum-toggle" type="button" title="<?= L('收起 / 展开') ?>" aria-label="<?= L('收起 / 展开') ?>" data-toggle-panel="footer-stats-body" aria-expanded="true"></button></div>
    <div class="cb-card__body" id="footer-stats-body">
      <div class="cb-footer-stats">
        <div class="cb-footer-stats__item"><b><?= (int)$footerStats['threads'] ?></b><span><?= L('主题') ?></span></div>
        <div class="cb-footer-stats__item"><b><?= (int)$footerStats['posts'] ?></b><span><?= L('回复') ?></span></div>
        <div class="cb-footer-stats__item"><b><?= (int)$footerStats['users'] ?></b><span><?= L('会员') ?></span></div>
        <div class="cb-footer-stats__item"><b><?= (int)$footerStats['today_threads'] ?></b><span><?= L('今日新帖') ?></span></div>
        <div class="cb-footer-stats__item"><b><?= (int)$footerStats['today_posts'] ?></b><span><?= L('今日回复') ?></span></div>
        <div class="cb-footer-stats__item"><b><?= (int)$footerStats['today_users'] ?></b><span><?= L('今日注册') ?></span></div>
      </div>
      <?php if (!empty($footerStats['newest'])): ?>
        <div class="cb-footer-stats__newest">
          <?= L('最新会员：') ?><a href="<?= h(url('user/' . (int)$footerStats['newest']['id'])) ?>"><?= h((string)$footerStats['newest']['name']) ?></a>
        </div>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<footer class="cb-footer<?= ($diyImage !== '' && $diyPos === 'bottom') ? ' cb-footer--diy' : '' ?>"
        <?php if ($diyImage !== '' && $diyPos === 'bottom'): ?>style="--diy-image:url('<?= h($diyImage) ?>');--diy-opacity:<?= $diyOpacityCss ?>;--diy-feather:<?= (int)$diyFeather ?>px"<?php endif; ?>>
  <div class="cb-footer__inner">
    <div>
      <div><?= h($siteName) ?> · ChatBBS v<?= CB_VERSION ?></div>
      <div class="text-xs" style="margin-top:4px"><?= h(config('site_footer', '')) ?></div>
    </div>
    <div class="cb-footer__meta">
      <?php if ((int)config('footer_show_icp', 1) === 1 && config('site_icp')): ?><span><?= h(config('site_icp')) ?></span><?php endif; ?>
      <?php if ((int)config('footer_show_github', 1) === 1): ?>
        <a class="cb-footer__github" href="https://github.com/likeweixue/chatbbs" target="_blank" rel="noopener"
           title="GitHub 仓库" aria-label="GitHub 仓库"><?= cb_icon('github') ?><span>GitHub</span></a>
      <?php endif; ?>
      <?php if ((int)config('footer_show_rss', 1) === 1 && (int)config('rss_enable', 1) === 1): ?>
        <a class="cb-footer__github cb-footer__rss" href="<?= h(url('rss')) ?>" title="RSS 订阅" aria-label="RSS 订阅">
          <?= cb_icon('rss') ?><span>RSS</span>
        </a>
      <?php endif; ?>
      <a class="cb-footer__license" href="<?= h(url('friend-links')) ?>"><?= L('申请友链') ?></a>
      <?php if ((int)config('footer_show_jail', 1) === 1): ?>
        <a class="cb-footer__license" href="<?= h(url('jail')) ?>"><?= L('小黑屋') ?></a>
      <?php endif; ?>
      <?php if ((int)config('footer_show_license', 1) === 1): ?>
        <a class="cb-footer__license" href="<?= h(url('license')) ?>"><?= L('授权') ?></a>
      <?php endif; ?>
      <?php if ((int)config('footer_show_time', 1) === 1): ?>
        <span>页面耗时 <?= number_format((microtime(true) - ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true))) * 1000, 1) ?> ms</span>
      <?php endif; ?>
    </div>
  </div>
</footer>

<?php
// 移动端底部导航：首页 / 信息 / 个人（桌面端由 CSS 隐藏）
$cbUri   = (string)($_SERVER['REQUEST_URI'] ?? '');
$cbRoute = trim((string)\App\Core\Request::get('r', ''), '/');
if ($cbRoute === '') {
    $cbRoute = trim((string)parse_url($cbUri, PHP_URL_PATH), '/');
    $cbBasePath = trim((string)parse_url(site_base(), PHP_URL_PATH), '/');
    if ($cbBasePath !== '' && str_starts_with($cbRoute, $cbBasePath)) {
        $cbRoute = ltrim(substr($cbRoute, strlen($cbBasePath)), '/');
    }
}
$cbHomeOn = ($cbRoute === '' || $cbRoute === 'forums' || $cbRoute === 'guide');
$cbInfoOn = ($cbRoute === 'notifications' || str_starts_with($cbRoute, 'notifications/')
    || $cbRoute === 'chat' || str_starts_with($cbRoute, 'chat/')
    || $cbRoute === 'message' || str_starts_with($cbRoute, 'message/'));
$cbMeOn = ($cbRoute === 'me' || str_starts_with($cbRoute, 'me/')
    || str_starts_with($cbRoute, 'user/settings') || $cbRoute === 'logout');
$cbInfoUnread = (int)$unread + (int)$unreadMsg;
?>
<nav class="cb-tabbar" aria-label="<?= L('底部导航') ?>">
  <a class="cb-tabbar__item<?= $cbHomeOn ? ' on' : '' ?>" href="<?= h(url('')) ?>">
    <?= cb_icon('home') ?><span class="cb-tabbar__label"><?= L('首页') ?></span>
  </a>
  <a class="cb-tabbar__item<?= $cbInfoOn ? ' on' : '' ?>" href="<?= h($currentUser ? url('notifications') : url('login')) ?>">
    <span class="cb-tabbar__ico"><?= cb_icon('bell') ?><?php if ($cbInfoUnread > 0): ?><i class="cb-tabbar__badge"><?= $cbInfoUnread > 99 ? '99+' : $cbInfoUnread ?></i><?php endif; ?></span>
    <span class="cb-tabbar__label"><?= L('信息') ?></span>
  </a>
  <a class="cb-tabbar__item<?= $cbMeOn ? ' on' : '' ?>" href="<?= h($currentUser ? url('me') : url('login')) ?>">
    <?= cb_icon('user') ?><span class="cb-tabbar__label"><?= L('个人') ?></span>
  </a>
</nav>

<script src="<?= h(theme_asset_v('js/app.js')) ?>"></script>
<script src="<?= h(theme_asset_v('js/live.js')) ?>"></script>
<?php
// 编辑器脚本：页面内容里出现 data-editor 即加载（模板内定义的 $load_editor 不会回传到这里）
$needEditor = !empty($load_editor) || str_contains((string)($content ?? ''), 'data-editor');
?>
<?php if ($needEditor): ?>
<?php cb_icon_preload(cb_editor_icons()); ?>
<script src="<?= h(theme_asset('js/yitext.js') . '?v=' . CB_VERSION) ?>"></script>
<script src="<?= h(theme_asset('js/editor.js') . '?v=' . CB_VERSION) ?>"></script>
<?php endif; ?>
<?= config('footer_code', '') ?>
<?php if ($currentUser): ?><?php cb_icon_preload(['bell', 'thumbs-up', 'comment', 'reply', 'mail', 'shield', 'star', 'calendar', 'user']); ?><?php endif; ?>
<!-- 图标 sprite：按需输出本页用到的 symbol（放在最后，此时所有图标已登记） -->
<?= cb_sprite() ?>

<div class="cb-modal-mask" id="cb-modal" hidden>
  <div class="cb-modal-box" role="dialog" aria-modal="true">
    <div class="cb-modal-title" id="cb-modal-title"></div>
    <div class="cb-modal-body" id="cb-modal-body"></div>
    <div class="cb-modal-actions" id="cb-modal-actions"></div>
  </div>
</div>
</body>
</html>
