<?php

declare(strict_types=1);

namespace App\Core;

/**
 * 版本升级后的表结构自愈
 *
 * 覆盖安装后：每次版本号变化会自动补齐新增的表 / 字段（幂等，成功与否都记录版本号），
 * 避免出现「文件更新了但表没建 → 访问整站 500」的情况。
 * 后台「系统工具 → 数据库管理 → 检查并修复表结构」仍然可以手动再跑一次。
 */
class Schema
{
    /** 当前是否需要同步的判断键（存在 settings 表） */
    private const KEY = 'schema_version';

    /**
     * 版本号不一致时自动补齐一次结构
     */
    public static function maybeSync(): void
    {
        try {
            if (!Database::connected()) {
                return;
            }
            $done = (string)Settings::get(self::KEY, '');
            if ($done === CB_VERSION) {
                return;
            }
            self::ensure();
            self::upgradeSettings();
            Settings::set(self::KEY, CB_VERSION);
            Cache::forget('settings');
        } catch (\Throwable $e) {
            Logger::error('表结构自检失败：' . $e->getMessage());
        }
    }

    /**
     * 版本升级时的一次性设置迁移
     *
     * beta23：推荐 / 避雷页面合并为首页筛选标签，把两个标签追加到已有「列表筛选」配置里。
     * beta24：默认主题主色由 #0b87fd 调整为 #4D698E（仅替换仍是旧默认值的站点）。
     */
    private static function upgradeSettings(): void
    {
        // RC49：横幅默认开启并填默认文案；老站数据库里已存空字符串，需补写覆盖默认值
        if ((int)Settings::get('migration_rc49_banner_default', 0) !== 1) {
            try {
                if (trim((string)Settings::get('notice_banner_title', '')) === '') {
                    Settings::set('notice_banner_title', '欢迎来到 ChatBBS！');
                }
                if (trim((string)Settings::get('notice_banner_text', '')) === '') {
                    Settings::set('notice_banner_text', '欢迎回到 ChatBBS，祝你玩得开心！');
                }
                Settings::set('notice_banner_enable', '1');
            } catch (\Throwable $e) {
                Logger::error('RC49 横幅默认文案迁移失败：' . $e->getMessage());
            }
            Settings::set('migration_rc49_banner_default', 1);
        }

        // RC49：导航「导读」改名为「帖子」，并默认设为首页（覆盖旧版把「板块」设为首页的设置）
        if ((int)Settings::get('migration_rc49_post_home', 0) !== 1) {
            try {
                Database::query(
                    'UPDATE ' . Database::table('menus') . " SET title = '帖子' WHERE title = '导读'"
                );
                $postId = (int)Database::value(
                    'SELECT id FROM ' . Database::table('menus') . " WHERE title = '帖子' AND url IN ('/guide','/') ORDER BY id LIMIT 1",
                    [],
                    0
                );
                if ($postId > 0) {
                    Settings::set('home_menu_id', (string)$postId);
                }
            } catch (\Throwable $e) {
                Logger::error('RC49 帖子菜单改名/首页迁移失败：' . $e->getMessage());
            }
            Settings::set('migration_rc49_post_home', 1);
        }

        // RC49：扩展模块（商城 / 博客 / 圈子 / 维基）默认关闭——老站若没有该键则显式写入 0
        if ((int)Settings::get('migration_rc49_module_defaults', 0) !== 1) {
            foreach (['shop_enable', 'blog_enable', 'circle_enable', 'wiki_enable'] as $modKey) {
                if (Settings::get($modKey, null) === null) {
                    Settings::set($modKey, '0');
                }
            }
            Settings::set('migration_rc49_module_defaults', 1);
        }

        if ((int)Settings::get('migration_beta23_tabs', 0) !== 1) {
            $items = json_decode((string)Settings::get('thread_tabs', ''), true);
            if (is_array($items)) {
                $has = [];
                foreach ($items as $it) {
                    if (is_array($it)) {
                        $has[(string)($it['t'] ?? '')] = true;
                    }
                }
                $changed = false;
                if (!isset($has['recommend'])) {
                    $items[] = ['t' => 'recommend', 'title' => '推荐', 'url' => '', 'on' => 1];
                    $changed = true;
                }
                if (!isset($has['avoid'])) {
                    $items[] = ['t' => 'avoid', 'title' => '避雷', 'url' => '', 'on' => 1];
                    $changed = true;
                }
                if ($changed) {
                    Settings::set('thread_tabs', json_encode(array_values($items), JSON_UNESCAPED_UNICODE));
                }
            }
            Settings::set('migration_beta23_tabs', 1);
        }

        if ((int)Settings::get('migration_beta24_primary', 0) !== 1) {
            $primary = strtoupper(trim((string)Settings::get('theme_primary', '')));
            if ($primary === '' || $primary === '#0B87FD') {
                Settings::set('theme_primary', '#4D698E');
            }
            Settings::set('migration_beta24_primary', 1);
        }

        // RC45：为没有独立板块的圈子补建隐藏板块（修复圈子页显示全站帖子）
        if ((int)Settings::get('migration_rc45_circle_forum', 0) !== 1) {
            try {
                $rows = Database::fetchAll(
                    'SELECT id, name, slug, color FROM ' . Database::table('circles') . ' WHERE forum_id <= 0'
                );
                foreach ($rows as $c) {
                    $slug = trim((string)$c['slug']);
                    if ($slug === '') {
                        $slug = 'c' . substr(md5((string)$c['id'] . (string)$c['name']), 0, 8);
                    }
                    $forum = \App\Models\Forum::findBySlug('circle-' . $slug);
                    $forumId = $forum ? (int)$forum['id'] : (int)\App\Models\Forum::create([
                        'parent_id' => 0,
                        'name' => mb_substr((string)$c['name'], 0, 80),
                        'slug' => 'circle-' . $slug,
                        'description' => '',
                        'icon' => '',
                        'color' => (string)($c['color'] ?: '#4D698E'),
                        'type' => 2,
                        'sort_order' => 999,
                        'visible' => 0,
                    ]);
                    if ($forumId > 0) {
                        Database::update('circles', ['forum_id' => $forumId, 'slug' => $slug], 'id = ?', ['i' => (int)$c['id']]);
                    }
                }
            } catch (\Throwable $e) {
                Logger::error('RC45 圈子板块补建失败：' . $e->getMessage());
            }
            Settings::set('migration_rc45_circle_forum', 1);
        }

        // RC35：经典皮肤升级为独立主题；原 theme_skin=classic 的站点自动切到 classic 主题
        if ((int)Settings::get('migration_rc35_classic_theme', 0) !== 1) {
            try {
                if ((string)Settings::get('theme_skin', 'default') === 'classic' && is_dir(CB_THEME_DIR . '/classic')) {
                    Settings::set('theme', 'classic');
                }
            } catch (\Throwable $e) {
                Logger::error('RC35 经典主题迁移失败：' . $e->getMessage());
            }
            Settings::set('migration_rc35_classic_theme', 1);
        }

        // RC33：单栏统计 / 友情链接面板拆成两个开关
        if ((int)Settings::get('migration_rc33_single_panels', 0) !== 1) {
            try {
                $old = (string)Settings::get('single_footer_panels', '1') === '0' ? '0' : '1';
                Settings::set('single_stats_panel', $old);
                Settings::set('single_links_panel', $old);
            } catch (\Throwable $e) {
                Logger::error('RC33 单栏面板开关迁移失败：' . $e->getMessage());
            }
            Settings::set('migration_rc33_single_panels', 1);
        }

        // RC32：导读改为独立地址 /guide，避免首页设为板块后无法访问导读
        if ((int)Settings::get('migration_rc32_guide_url', 0) !== 1) {
            try {
                Database::query(
                    'UPDATE ' . Database::table('menus') . " SET url = '/guide' WHERE title = '导读' AND (url = '/' OR url = '')"
                );
            } catch (\Throwable $e) {
                Logger::error('RC32 导读地址迁移失败：' . $e->getMessage());
            }
            Settings::set('migration_rc32_guide_url', 1);
        }

        // RC30：默认把「板块」设为首页（若当前首页为空 / 指向导读）
        if ((int)Settings::get('migration_rc30_home_forums', 0) !== 1) {
            try {
                $forumsId = (int)Database::value('SELECT id FROM ' . Database::table('menus') . " WHERE url = '/forums' LIMIT 1", [], 0);
                if ($forumsId > 0) {
                    $curId = (int)Settings::get('home_menu_id', 0);
                    $curUrl = $curId > 0
                        ? (string)Database::value('SELECT url FROM ' . Database::table('menus') . ' WHERE id = ?', [$curId], '')
                        : '';
                    if ($curUrl === '' || $curUrl === '/') {
                        Settings::set('home_menu_id', (string)$forumsId);
                    }
                }
            } catch (\Throwable $e) {
                Logger::error('RC30 首页板块迁移失败：' . $e->getMessage());
            }
            Settings::set('migration_rc30_home_forums', 1);
        }

        // RC26：新增维基导航菜单（仅当不存在时）
        if ((int)Settings::get('migration_rc26_wiki_menu', 0) !== 1) {
            try {
                foreach ([['维基', '/wiki', 'book'], ['博客', '/blog', 'edit']] as [$title, $url, $icon]) {
                    $exists = Database::value('SELECT id FROM ' . Database::table('menus') . ' WHERE url = ?', [$url]);
                    if (!$exists) {
                        $max = (int)Database::value('SELECT MAX(sort_order) FROM ' . Database::table('menus'), [], 0);
                        Database::insert('menus', [
                            'title' => $title, 'url' => $url, 'icon' => $icon, 'target' => '_self',
                            'parent_id' => 0, 'visible' => 1, 'sort_order' => $max + 1,
                        ]);
                    }
                }
            } catch (\Throwable $e) {
                Logger::error('RC26 维基菜单迁移失败：' . $e->getMessage());
            }
            Settings::set('migration_rc26_wiki_menu', 1);
        }

        // RC23：新增圈子 / 商城导航菜单（仅当不存在时）
        if ((int)Settings::get('migration_rc23_circle_shop_menus', 0) !== 1) {
            try {
                $max = (int)Database::value('SELECT MAX(sort_order) FROM ' . Database::table('menus'), [], 0);
                foreach ([['圈子', '/circles', 'group'], ['商城', '/shops', 'cart']] as [$title, $url, $icon]) {
                    $exists = Database::value('SELECT id FROM ' . Database::table('menus') . ' WHERE url = ?', [$url]);
                    if (!$exists) {
                        $max++;
                        Database::insert('menus', [
                            'title' => $title, 'url' => $url, 'icon' => $icon, 'target' => '_self',
                            'parent_id' => 0, 'visible' => 1, 'sort_order' => $max,
                        ]);
                    }
                }
            } catch (\Throwable $e) {
                Logger::error('RC23 圈子/商城菜单迁移失败：' . $e->getMessage());
            }
            Settings::set('migration_rc23_circle_shop_menus', 1);
        }

        // RC20：导航「首页」改名为「导读」，并初始化首页菜单设置
        if ((int)Settings::get('migration_rc20_guide_home', 0) !== 1) {
            try {
                Database::query(
                    'UPDATE ' . Database::table('menus') . " SET title = '导读' WHERE url = '/' AND title = '首页'"
                );
                if (Settings::get('home_menu_id', '') === '') {
                    Settings::set('home_menu_id', '0');
                }
            } catch (\Throwable $e) {
                Logger::error('RC20 导读迁移失败：' . $e->getMessage());
            }
            Settings::set('migration_rc20_guide_home', 1);
        }

        // RC18：说说功能默认关闭（老站升级一次；之后可在功能开关中重新开启）
        if ((int)Settings::get('migration_rc18_say_default_off', 0) !== 1) {
            try {
                Settings::set('say_enable', '0');
            } catch (\Throwable $e) {
                Logger::error('RC18 说说默认关闭迁移失败：' . $e->getMessage());
            }
            Settings::set('migration_rc18_say_default_off', 1);
        }

        // RC17：侧边栏新增「快速发帖」模块，老站默认补上且仅迁移一次
        if ((int)Settings::get('migration_rc17_sidebar_newthread', 0) !== 1) {
            try {
                $mods = trim((string)Settings::get('sidebar_modules', ''));
                $list = $mods === '' ? [] : array_values(array_filter(array_map('trim', explode(',', $mods))));
                if (!in_array('newthread', $list, true)) {
                    array_unshift($list, 'newthread');
                }
                Settings::set('sidebar_modules', implode(',', $list));
            } catch (\Throwable $e) {
                Logger::error('RC17 侧栏快速发帖迁移失败：' . $e->getMessage());
            }
            Settings::set('migration_rc17_sidebar_newthread', 1);
        }

        if ((int)Settings::get('migration_rc7_single_layout', 0) !== 1) {
            try {
                $activeTheme = (string)Settings::get('theme', 'default');
                if (in_array($activeTheme, ['nexus', 'flarum'], true)) {
                    Settings::set('theme', 'default');
                    Settings::set('site_layout', 'single');
                }
                Database::query('DELETE FROM ' . Database::table('themes') . " WHERE slug IN ('nexus', 'flarum')");
                Database::query(
                    'UPDATE ' . Database::table('themes') . ' SET version = ?, description = ? WHERE slug = ?',
                    ['1.1.0', '默认主题：4px 圆角，支持经典 / 岛屿 / 单栏布局', 'default']
                );
                $radius = (string)Settings::get('theme_radius', '4');
                if (!in_array($radius, ['1', '2', '3', '4', '5', '6'], true)) {
                    Settings::set('theme_radius', '4');
                }
            } catch (\Throwable $e) {
                Logger::error('RC6 单栏布局迁移失败：' . $e->getMessage());
            }
            Settings::set('migration_rc7_single_layout', 1);
        }

        if ((int)Settings::get('migration_rc5_stats', 0) !== 1) {
            try {
                foreach (Database::fetchAll('SELECT id FROM ' . Database::table('forums')) as $f) {
                    \App\Models\Forum::syncStats((int)$f['id']);
                }
                \App\Core\Cache::forget('stats_forum');
            } catch (\Throwable $e) {
                \App\Core\Logger::error('RC5 统计修复失败：' . $e->getMessage());
            }
            Settings::set('migration_rc5_stats', 1);
        }
    }

    /**
     * 幂等补齐：缺表建表、缺字段加字段
     */
    public static function ensure(): void
    {
        foreach (self::tables() as $table => $body) {
            try {
                Database::query(
                    'CREATE TABLE IF NOT EXISTS ' . Database::table($table) . ' (' . $body . ')'
                    . ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci'
                );
            } catch (\Throwable $e) {
                Logger::error('自动建表失败：' . $table . ' ' . $e->getMessage());
            }
        }
        foreach (self::columns() as [$table, $col, $def]) {
            try {
                $exists = Database::fetch(
                    'SELECT COUNT(*) AS c FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                    [Database::table($table), $col]
                );
                if ($exists && (int)$exists['c'] > 0) {
                    continue;
                }
                Database::query('ALTER TABLE ' . Database::table($table) . ' ADD COLUMN `' . $col . '` ' . $def);
            } catch (\Throwable $e) {
                Logger::error('自动补字段失败：' . $table . '.' . $col . ' ' . $e->getMessage());
            }
        }

        // 补列完成后再补索引：部分索引依赖新增字段（如 attachments.is_image）
        foreach (self::indexes() as [$table, $name, $cols]) {
            try {
                $has = Database::fetch(
                    'SELECT COUNT(*) AS c FROM information_schema.STATISTICS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
                    [Database::table($table), $name]
                );
                if ($has && (int)$has['c'] > 0) {
                    continue;
                }
                Database::query(
                    'ALTER TABLE ' . Database::table($table) . ' ADD INDEX `' . $name . '` (' . $cols . ')'
                );
            } catch (\Throwable $e) {
                Logger::error('自动补索引失败：' . $table . '.' . $name . ' ' . $e->getMessage());
            }
        }

    }

    /**
     * 新增表的建表语句
     *
     * @return array<string, string>
     */
    private static function tables(): array
    {
        return [
            // 违禁词库
            'forbidden_words' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `word` varchar(100) NOT NULL DEFAULT \'\',
                  `remark` varchar(200) NOT NULL DEFAULT \'\',
                  `hits` int unsigned NOT NULL DEFAULT 0 COMMENT \'拦截命中次数\',
                  `enabled` tinyint(1) NOT NULL DEFAULT 1,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uk_word` (`word`),
                  KEY `idx_enabled` (`enabled`)',
            // Wiki 词条
            'wiki_pages' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `slug` varchar(100) NOT NULL DEFAULT \'\',
                  `title` varchar(200) NOT NULL DEFAULT \'\',
                  `content_html` mediumtext,
                  `content_text` text,
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `status` tinyint(1) NOT NULL DEFAULT 1,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uk_slug` (`slug`),
                  KEY `idx_status` (`status`)',
            // 勋章
            'medals' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `name` varchar(80) NOT NULL DEFAULT \'\',
                  `image` varchar(500) NOT NULL DEFAULT \'\',
                  `description` varchar(255) NOT NULL DEFAULT \'\',
                  `sort_order` int NOT NULL DEFAULT 0,
                  `visible` tinyint(1) NOT NULL DEFAULT 1,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`)',
            'user_medals' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `medal_id` int unsigned NOT NULL DEFAULT 0,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uk_user_medal` (`user_id`,`medal_id`),
                  KEY `idx_medal` (`medal_id`)',
            // 小黑屋：封禁 / 禁言记录
            'user_bans' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `username` varchar(80) NOT NULL DEFAULT \'\',
                  `action` varchar(20) NOT NULL DEFAULT \'ban\' COMMENT \'ban 禁用 / mute 禁言\',
                  `note` varchar(255) NOT NULL DEFAULT \'\',
                  `operator_id` int unsigned NOT NULL DEFAULT 0,
                  `operator_name` varchar(80) NOT NULL DEFAULT \'\',
                  `expire_at` datetime DEFAULT NULL,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `idx_user` (`user_id`),
                  KEY `idx_expire` (`expire_at`)',
            // 网站导航页的推荐链接
            'nav_links' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `title` varchar(100) NOT NULL DEFAULT \'\',
                  `url` varchar(500) NOT NULL DEFAULT \'\',
                  `description` varchar(255) NOT NULL DEFAULT \'\',
                  `icon` varchar(500) NOT NULL DEFAULT \'\',
                  `sort_order` int NOT NULL DEFAULT 0,
                  `visible` tinyint(1) NOT NULL DEFAULT 1,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `idx_visible` (`visible`,`sort_order`)',
            // 个人主页留言板
            'guestbook' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `profile_user_id` int unsigned NOT NULL DEFAULT 0,
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `content` varchar(500) NOT NULL DEFAULT \'\',
                  `status` tinyint(1) NOT NULL DEFAULT 1,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `idx_profile` (`profile_user_id`,`id`),
                  KEY `idx_user` (`user_id`)',
            // 群聊
            'chat_groups' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `name` varchar(60) NOT NULL DEFAULT \'\',
                  `avatar` varchar(255) NOT NULL DEFAULT \'\',
                  `owner_id` int unsigned NOT NULL DEFAULT 0,
                  `notice` varchar(255) NOT NULL DEFAULT \'\',
                  `member_count` int unsigned NOT NULL DEFAULT 1,
                  `is_open` tinyint(1) NOT NULL DEFAULT 1,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`), KEY `idx_owner` (`owner_id`), KEY `idx_open` (`is_open`)',
            'chat_group_members' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `group_id` int unsigned NOT NULL DEFAULT 0,
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `role` tinyint(1) NOT NULL DEFAULT 0,
                  `last_read_id` int unsigned NOT NULL DEFAULT 0,
                  `joined_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`), UNIQUE KEY `uk_group_user` (`group_id`,`user_id`), KEY `idx_user` (`user_id`)',
            'chat_group_requests' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `group_id` int unsigned NOT NULL DEFAULT 0,
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `status` tinyint(1) NOT NULL DEFAULT 0,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`), UNIQUE KEY `uk_group_user` (`group_id`,`user_id`), KEY `idx_status` (`status`)',
            'chat_group_messages' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `group_id` int unsigned NOT NULL DEFAULT 0,
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `content` text,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`), KEY `idx_group` (`group_id`,`id`)',
            // 圈子：兴趣小组（每个圈子对应一个隐藏板块存放讨论帖）
            'circles' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `name` varchar(80) NOT NULL DEFAULT \'\',
                  `slug` varchar(80) NOT NULL DEFAULT \'\',
                  `description` varchar(500) NOT NULL DEFAULT \'\',
                  `icon` varchar(500) NOT NULL DEFAULT \'\',
                  `color` varchar(20) NOT NULL DEFAULT \'#4D698E\',
                  `forum_id` int unsigned NOT NULL DEFAULT 0,
                  `owner_id` int unsigned NOT NULL DEFAULT 0,
                  `member_count` int unsigned NOT NULL DEFAULT 0,
                  `is_open` tinyint(1) NOT NULL DEFAULT 1,
                  `status` tinyint(1) NOT NULL DEFAULT 1,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uk_slug` (`slug`),
                  KEY `idx_status` (`status`)',
            'circle_members' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `circle_id` int unsigned NOT NULL DEFAULT 0,
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `role` tinyint(1) NOT NULL DEFAULT 0,
                  `joined_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uk_circle_user` (`circle_id`,`user_id`),
                  KEY `idx_user` (`user_id`)',
            // 帖子付费面板购买记录
            'thread_purchases' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `thread_id` int unsigned NOT NULL DEFAULT 0,
                  `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uk_user_thread` (`user_id`,`thread_id`),
                  KEY `idx_thread` (`thread_id`)',
            // 博客：用户文章 + 分类
            'blog_posts' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `username` varchar(80) NOT NULL DEFAULT \'\',
                  `title` varchar(200) NOT NULL DEFAULT \'\',
                  `slug` varchar(200) NOT NULL DEFAULT \'\',
                  `content` mediumtext,
                  `content_text` text,
                  `category_id` int unsigned NOT NULL DEFAULT 0,
                  `tags` varchar(255) NOT NULL DEFAULT \'\',
                  `status` tinyint(1) NOT NULL DEFAULT 1,
                  `views` int NOT NULL DEFAULT 0,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uk_slug` (`slug`),
                  KEY `idx_status` (`status`,`id`),
                  KEY `idx_user` (`user_id`)',
            'blog_categories' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `name` varchar(80) NOT NULL DEFAULT \'\',
                  `slug` varchar(80) NOT NULL DEFAULT \'\',
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `idx_user` (`user_id`)',
            // 商城商品
            'shop_items' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `username` varchar(80) NOT NULL DEFAULT \'\',
                  `title` varchar(120) NOT NULL DEFAULT \'\',
                  `description` text,
                  `price` decimal(10,2) NOT NULL DEFAULT 0.00,
                  `stock` int NOT NULL DEFAULT 0,
                  `image` varchar(500) NOT NULL DEFAULT \'\',
                  `status` tinyint(1) NOT NULL DEFAULT 1,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `idx_status` (`status`,`id`),
                  KEY `idx_user` (`user_id`)',
        ];
    }

    /**
     * 性能索引：[表名, 索引名, 列清单]
     *
     * 列表页 / 帖子页 / 侧栏的查询全部走这几个复合条件，单列索引在小数据量下还能凑合，
     * 数据一多就会退化成 filesort。老站升级时自动补齐（幂等）。
     *
     * @return array<int, array{0:string,1:string,2:string}>
     */
    private static function indexes(): array
    {
        return [
            ['threads', 'idx_status_forum_last', '`status`,`forum_id`,`last_reply_at`,`id`'],
            ['threads', 'idx_status_created', '`status`,`created_at`,`id`'],
            ['threads', 'idx_user_status', '`user_id`,`status`,`created_at`'],
            ['posts', 'idx_thread_status_id', '`thread_id`,`status`,`id`'],
            ['posts', 'idx_user_status', '`user_id`,`status`,`created_at`'],
            ['attachments', 'idx_user_image', '`user_id`,`is_image`,`id`'],
        ];
    }

    /**
     * 新增字段：[表名, 字段名, 定义]
     *
     * @return array<int, array{0:string,1:string,2:string}>
     */
    private static function columns(): array
    {
        return [
            // 帖子标题颜色 / 加粗（后台与前台管理员编辑页使用）
            ['threads', 'title_color', 'varchar(20) NOT NULL DEFAULT \'\' COMMENT \'标题颜色\''],
            ['threads', 'title_bold', 'tinyint(1) NOT NULL DEFAULT 0 COMMENT \'标题加粗\''],
            ['threads', 'edited_at', 'datetime DEFAULT NULL COMMENT \'最后编辑时间\''],
            ['threads', 'edited_by', 'int unsigned NOT NULL DEFAULT 0 COMMENT \'最后编辑人\''],
            ['threads', 'edited_count', 'int NOT NULL DEFAULT 0 COMMENT \'编辑次数\''],
            ['threads', 'content_md', 'mediumtext COMMENT \'Markdown 源码\''],
            ['posts', 'content_md', 'mediumtext COMMENT \'Markdown 源码\''],
            ['threads', 'content_format', 'varchar(16) NOT NULL DEFAULT \'rich\' COMMENT \'rich 富文本 / markdown\''],
            ['posts', 'content_format', 'varchar(16) NOT NULL DEFAULT \'rich\' COMMENT \'rich 富文本 / markdown\''],
            ['users', 'lan_discover', 'tinyint(1) NOT NULL DEFAULT 0 COMMENT \'允许附近的人发现我\''],
            ['users', 'guestbook_enable', 'tinyint(1) NOT NULL DEFAULT 1 COMMENT \'允许他人在个人主页留言\''],
            ['user_certifications', 'image', 'varchar(500) NOT NULL DEFAULT \'\' COMMENT \'认证图片\''],
            // 附件空间：shared 共享 / private 私人（编辑器附件库与共享空间依赖，缺列会导致「加载失败」）
            ['attachments', 'space', 'varchar(20) NOT NULL DEFAULT \'shared\' COMMENT \'shared 共享 / private 私人\''],
            ['attachments', 'is_image', 'tinyint(1) NOT NULL DEFAULT 0 COMMENT \'是否图片\''],
            // 板块隐私：回复仅楼主可见 / 全板块匿名
            ['forums', 'private_replies', 'tinyint(1) NOT NULL DEFAULT 0 COMMENT \'回复仅楼主可见\''],
            ['forums', 'force_anonymous', 'tinyint(1) NOT NULL DEFAULT 0 COMMENT \'全板块匿名\''],
            ['forums', 'forum_columns', 'tinyint NOT NULL DEFAULT 0 COMMENT \'子板块每行列数，0 为列表\''],
            // 帖子回复楼中楼
            ['posts', 'reply_to', 'int NOT NULL DEFAULT 0 COMMENT \'楼中楼：回复的目标楼层 ID\''],
            // 帖子版权许可证（license_options() 预设 key；custom 时内容存 license_custom）
            ['threads', 'is_announce', 'tinyint(1) NOT NULL DEFAULT 0 COMMENT \'板块公告\''],
            ['threads', 'paid_price', 'decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT \'付费面板价格\''],
            ['threads', 'paid_content', 'text COMMENT \'付费面板内容\''],
            ['threads', 'license', 'varchar(20) NOT NULL DEFAULT \'\' COMMENT \'版权许可证 key，空为未声明\''],
            ['threads', 'license_custom', 'varchar(500) NOT NULL DEFAULT \'\' COMMENT \'自定义版权说明\''],
        ];
    }
}
