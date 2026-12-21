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

    /** 列存在性缓存（表名.列名 => bool） */
    private static array $colCache = [];

    /** 整表列清单缓存（表名 => [列名 => true]），一次查询拿全表，避免逐列查 information_schema */
    private static array $tableCols = [];

    /**
     * 某表是否已经加载过列清单
     */
    private static function loadColumns(string $table): void
    {
        if (isset(self::$tableCols[$table])) {
            return;
        }
        self::$tableCols[$table] = [];
        try {
            $rows = Database::fetchAll(
                'SELECT COLUMN_NAME FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                [Database::table($table)]
            );
            foreach ($rows as $r) {
                self::$tableCols[$table][(string)$r['COLUMN_NAME']] = true;
            }
        } catch (\Throwable $e) {
            self::$tableCols[$table] = [];
        }
    }

    /**
     * 某表是否存在指定列
     *
     * 用于「新增字段但站点还没跑过结构升级」的场景：写入前先探测，缺列则自动降级，
     * 避免整个请求因为一个未知字段 500。
     */
    public static function hasColumn(string $table, string $col): bool
    {
        $key = $table . '.' . $col;
        if (isset(self::$colCache[$key])) {
            return self::$colCache[$key];
        }
        self::loadColumns($table);
        // 列清单为空说明表还没建 / 查询失败：按"不存在"处理，让调用方跳过该字段
        self::$colCache[$key] = !empty(self::$tableCols[$table]) && isset(self::$tableCols[$table][$col]);
        return self::$colCache[$key];
    }

    /**
     * 过滤出该表真实存在的字段（缺列时自动跳过）
     *
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public static function onlyExisting(string $table, array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            if (self::hasColumn($table, (string)$k)) {
                $out[$k] = $v;
            }
        }
        return $out;
    }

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
        // RC52：菜单管理不再内置「签到 / 聊天 / 通知 / 用户中心」这 4 个菜单
        // 它们在其他地方已有固定入口（签到、私信、通知、用户中心页），重复放在导航菜单里多余。
        // 只按「标题 + 链接」精确匹配，每个目标最多删一条，绝不影响其它菜单。
        if ((int)Settings::get('migration_rc52_remove_site_menus', 0) !== 1) {
            try {
                $targets = [
                    ['签到', '/checkin'],
                    ['聊天', '/pm'],
                    ['通知', '/notifications'],
                    ['用户中心', '/user'],
                ];
                $removed = [];
                foreach ($targets as [$title, $url]) {
                    $mid = (int)Database::value(
                        'SELECT id FROM ' . Database::table('menus') . ' WHERE title = ? AND url IN (?, ?) ORDER BY id ASC LIMIT 1',
                        [$title, $url, ltrim($url, '/')],
                        0
                    );
                    if ($mid > 0 && !in_array($mid, $removed, true)) {
                        $removed[] = $mid;
                    }
                }
                if ($removed) {
                    $in = implode(',', array_fill(0, count($removed), '?'));
                    Database::query(
                        'UPDATE ' . Database::table('menus') . " SET parent_id = 0 WHERE parent_id IN ($in)",
                        $removed
                    );
                    Database::query(
                        'DELETE FROM ' . Database::table('menus') . " WHERE id IN ($in)",
                        $removed
                    );
                    $homeId = (int)Settings::get('home_menu_id', 0);
                    if ($homeId > 0 && in_array($homeId, $removed, true)) {
                        Settings::set('home_menu_id', '0');
                    }
                }
            } catch (\Throwable $e) {
                Logger::error('RC52 移除冗余菜单失败：' . $e->getMessage());
            }
            Settings::set('migration_rc52_remove_site_menus', 1);
        }

        // RC51：从「菜单管理」中移除内置的「管理后台」菜单项
        // 后台入口固定在头像下拉菜单（is_admin() 时恒定显示），无需也不应再占一条导航菜单；
        // 新安装已不再写入该菜单，这里清理老站点历史数据。
        if ((int)Settings::get('migration_rc51_remove_admin_menu', 0) !== 1) {
            try {
                $rows = Database::fetchAll('SELECT id, url, parent_id FROM ' . Database::table('menus'));
                $removed = [];
                foreach ($rows as $r) {
                    if (is_admin_menu_url((string)($r['url'] ?? ''))) {
                        $removed[] = (int)$r['id'];
                    }
                }
                if ($removed) {
                    $in = implode(',', array_fill(0, count($removed), '?'));
                    // 若它下面挂了子菜单，先提升为顶级菜单，避免子菜单跟着失联
                    Database::query(
                        'UPDATE ' . Database::table('menus') . " SET parent_id = 0 WHERE parent_id IN ($in)",
                        $removed
                    );
                    Database::query(
                        'DELETE FROM ' . Database::table('menus') . " WHERE id IN ($in)",
                        $removed
                    );
                    $homeId = (int)Settings::get('home_menu_id', 0);
                    if ($homeId > 0 && in_array($homeId, $removed, true)) {
                        Settings::set('home_menu_id', '0');
                    }
                }
            } catch (\Throwable $e) {
                Logger::error('RC51 移除管理后台菜单失败：' . $e->getMessage());
            }
            Settings::set('migration_rc51_remove_admin_menu', 1);
        }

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

        // 管理员专属标签：把内置的「公告」标签标记为仅管理员可用（一次性，不覆盖管理员后续改动）
        if ((int)Settings::get('migration_admin_only_tags', 0) !== 1) {
            try {
                if (self::hasColumn('tags', 'admin_only')) {
                    foreach (['公告', 'announcement'] as $tagName) {
                        Database::update(
                            'tags',
                            ['admin_only' => 1],
                            'name = ?',
                            ['n' => $tagName]
                        );
                    }
                }
            } catch (\Throwable $e) {
                Logger::error('管理员专属标签迁移失败：' . $e->getMessage());
            }
            Settings::set('migration_admin_only_tags', 1);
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
                  `recalled_at` datetime DEFAULT NULL,
                  `deleted` tinyint(1) NOT NULL DEFAULT 0,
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
            // 圈子加入申请（is_open = 0 时需圈主审核）
            'circle_requests' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `circle_id` int unsigned NOT NULL DEFAULT 0,
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `note` varchar(200) NOT NULL DEFAULT \'\',
                  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT \'0待处理 1已通过 2已拒绝\',
                  `handled_by` int unsigned NOT NULL DEFAULT 0,
                  `handled_at` datetime DEFAULT NULL,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uk_circle_user` (`circle_id`,`user_id`),
                  KEY `idx_circle_status` (`circle_id`,`status`)',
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
                  `content_md` mediumtext COMMENT \'Markdown 源码\',
                  `content_format` varchar(16) NOT NULL DEFAULT \'rich\' COMMENT \'rich 富文本 / markdown\',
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

            // ---------- 商城 ----------
            // 商品分类
            'shop_categories' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `name` varchar(80) NOT NULL DEFAULT \'\',
                  `slug` varchar(80) NOT NULL DEFAULT \'\',
                  `icon` varchar(255) NOT NULL DEFAULT \'\',
                  `sort_order` int NOT NULL DEFAULT 0,
                  `visible` tinyint(1) NOT NULL DEFAULT 1,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uk_slug` (`slug`),
                  KEY `idx_visible` (`visible`,`sort_order`)',
            // 商家店铺（多商户）
            'shop_shops' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `username` varchar(80) NOT NULL DEFAULT \'\',
                  `name` varchar(100) NOT NULL DEFAULT \'\',
                  `logo` varchar(500) NOT NULL DEFAULT \'\',
                  `description` varchar(500) NOT NULL DEFAULT \'\',
                  `contact` varchar(120) NOT NULL DEFAULT \'\',
                  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT \'0待审核 1正常 2禁用\',
                  `reject_reason` varchar(255) NOT NULL DEFAULT \'\',
                  `commission_rate` decimal(5,2) NOT NULL DEFAULT -1.00 COMMENT \'-1 使用平台默认\',
                  `balance` decimal(12,2) NOT NULL DEFAULT 0.00,
                  `total_sales` decimal(12,2) NOT NULL DEFAULT 0.00,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `idx_user` (`user_id`),
                  KEY `idx_status` (`status`)',
            // 商品 SKU（规格）
            'shop_item_skus' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `item_id` int unsigned NOT NULL DEFAULT 0,
                  `name` varchar(120) NOT NULL DEFAULT \'\',
                  `price` decimal(10,2) NOT NULL DEFAULT 0.00,
                  `stock` int NOT NULL DEFAULT 0,
                  `image` varchar(500) NOT NULL DEFAULT \'\',
                  `sales` int unsigned NOT NULL DEFAULT 0,
                  `sort_order` int NOT NULL DEFAULT 0,
                  `status` tinyint(1) NOT NULL DEFAULT 1,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `idx_item` (`item_id`,`status`)',
            // 运费模板
            'shop_shipping_templates' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `shop_id` int unsigned NOT NULL DEFAULT 0,
                  `name` varchar(60) NOT NULL DEFAULT \'\',
                  `base_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
                  `free_threshold` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT \'满额包邮，0 不包邮\',
                  `regions` text COMMENT \'按地区加价 JSON: [{"areas":"广东,北京","fee":5}]\',
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `idx_shop` (`shop_id`)',
            // 购物车
            'shop_carts' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `item_id` int unsigned NOT NULL DEFAULT 0,
                  `sku_id` int unsigned NOT NULL DEFAULT 0,
                  `quantity` int unsigned NOT NULL DEFAULT 1,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uk_user_sku` (`user_id`,`item_id`,`sku_id`),
                  KEY `idx_user` (`user_id`)',
            // 收货地址
            'shop_addresses' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `name` varchar(60) NOT NULL DEFAULT \'\',
                  `phone` varchar(30) NOT NULL DEFAULT \'\',
                  `province` varchar(40) NOT NULL DEFAULT \'\',
                  `city` varchar(40) NOT NULL DEFAULT \'\',
                  `district` varchar(40) NOT NULL DEFAULT \'\',
                  `address` varchar(255) NOT NULL DEFAULT \'\',
                  `zip` varchar(20) NOT NULL DEFAULT \'\',
                  `is_default` tinyint(1) NOT NULL DEFAULT 0,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `idx_user` (`user_id`)',
            // 订单
            'shop_orders' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `order_no` varchar(40) NOT NULL DEFAULT \'\',
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `shop_id` int unsigned NOT NULL DEFAULT 0,
                  `seller_id` int unsigned NOT NULL DEFAULT 0,
                  `status` varchar(20) NOT NULL DEFAULT \'pending\' COMMENT \'pending/paid/shipped/completed/cancelled/refunding/refunded\',
                  `goods_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
                  `shipping_fee` decimal(12,2) NOT NULL DEFAULT 0.00,
                  `discount_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
                  `pay_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
                  `coupon_id` int unsigned NOT NULL DEFAULT 0,
                  `coupon_claim_id` int unsigned NOT NULL DEFAULT 0,
                  `payment_method` varchar(20) NOT NULL DEFAULT \'\',
                  `pay_trade_no` varchar(80) NOT NULL DEFAULT \'\',
                  `contact_name` varchar(60) NOT NULL DEFAULT \'\',
                  `contact_phone` varchar(30) NOT NULL DEFAULT \'\',
                  `address_text` varchar(500) NOT NULL DEFAULT \'\',
                  `address_json` text,
                  `remark` varchar(255) NOT NULL DEFAULT \'\',
                  `tracking_company` varchar(60) NOT NULL DEFAULT \'\',
                  `tracking_no` varchar(80) NOT NULL DEFAULT \'\',
                  `paid_at` datetime DEFAULT NULL,
                  `shipped_at` datetime DEFAULT NULL,
                  `completed_at` datetime DEFAULT NULL,
                  `cancelled_at` datetime DEFAULT NULL,
                  `expire_at` datetime DEFAULT NULL COMMENT \'未支付超时时间\',
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uk_order_no` (`order_no`),
                  KEY `idx_user` (`user_id`,`id`),
                  KEY `idx_shop` (`shop_id`,`id`),
                  KEY `idx_status` (`status`,`id`),
                  KEY `idx_expire` (`status`,`expire_at`)',
            // 订单商品明细
            'shop_order_items' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `order_id` int unsigned NOT NULL DEFAULT 0,
                  `item_id` int unsigned NOT NULL DEFAULT 0,
                  `sku_id` int unsigned NOT NULL DEFAULT 0,
                  `title` varchar(150) NOT NULL DEFAULT \'\',
                  `sku_name` varchar(120) NOT NULL DEFAULT \'\',
                  `image` varchar(500) NOT NULL DEFAULT \'\',
                  `price` decimal(10,2) NOT NULL DEFAULT 0.00,
                  `quantity` int unsigned NOT NULL DEFAULT 1,
                  `subtotal` decimal(12,2) NOT NULL DEFAULT 0.00,
                  `reviewed` tinyint(1) NOT NULL DEFAULT 0,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `idx_order` (`order_id`)',
            // 订单日志
            'shop_order_logs' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `order_id` int unsigned NOT NULL DEFAULT 0,
                  `action` varchar(30) NOT NULL DEFAULT \'\',
                  `note` varchar(255) NOT NULL DEFAULT \'\',
                  `operator_id` int unsigned NOT NULL DEFAULT 0,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `idx_order` (`order_id`,`id`)',
            // 支付记录
            'shop_payments' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `order_id` int unsigned NOT NULL DEFAULT 0,
                  `trade_no` varchar(64) NOT NULL DEFAULT \'\',
                  `gateway` varchar(20) NOT NULL DEFAULT \'\',
                  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
                  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT \'0待支付 1已支付\',
                  `raw` text,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  `paid_at` datetime DEFAULT NULL,
                  PRIMARY KEY (`id`),
                  KEY `idx_order` (`order_id`),
                  KEY `idx_trade` (`trade_no`)',
            // 优惠券
            'shop_coupons' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `shop_id` int unsigned NOT NULL DEFAULT 0,
                  `title` varchar(100) NOT NULL DEFAULT \'\',
                  `type` varchar(10) NOT NULL DEFAULT \'fixed\' COMMENT \'fixed 满减 / percent 百分比减免\',
                  `value` decimal(10,2) NOT NULL DEFAULT 0.00,
                  `min_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
                  `total` int NOT NULL DEFAULT 0 COMMENT \'发行量，0 不限\',
                  `claimed` int NOT NULL DEFAULT 0,
                  `per_user` int NOT NULL DEFAULT 1,
                  `start_at` datetime DEFAULT NULL,
                  `end_at` datetime DEFAULT NULL,
                  `status` tinyint(1) NOT NULL DEFAULT 1,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `idx_status` (`status`,`id`)',
            'shop_coupon_claims' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `coupon_id` int unsigned NOT NULL DEFAULT 0,
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT \'0未使用 1已使用 2作废\',
                  `order_id` int unsigned NOT NULL DEFAULT 0,
                  `used_at` datetime DEFAULT NULL,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `idx_user` (`user_id`,`status`),
                  KEY `idx_coupon` (`coupon_id`)',
            // 收藏
            'shop_favorites' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `item_id` int unsigned NOT NULL DEFAULT 0,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uk_user_item` (`user_id`,`item_id`),
                  KEY `idx_item` (`item_id`)',
            // 评价
            'shop_reviews' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `order_id` int unsigned NOT NULL DEFAULT 0,
                  `order_item_id` int unsigned NOT NULL DEFAULT 0,
                  `item_id` int unsigned NOT NULL DEFAULT 0,
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `username` varchar(80) NOT NULL DEFAULT \'\',
                  `rating` tinyint(1) NOT NULL DEFAULT 5,
                  `content` varchar(500) NOT NULL DEFAULT \'\',
                  `images` text,
                  `anonymous` tinyint(1) NOT NULL DEFAULT 0,
                  `status` tinyint(1) NOT NULL DEFAULT 1,
                  `reply` varchar(500) NOT NULL DEFAULT \'\',
                  `reply_at` datetime DEFAULT NULL,
                  `append_content` varchar(500) NOT NULL DEFAULT \'\',
                  `append_images` text,
                  `append_at` datetime DEFAULT NULL,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uk_order_item` (`order_item_id`),
                  KEY `idx_item` (`item_id`,`status`)',
            // 退款 / 售后
            'shop_refunds' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `order_id` int unsigned NOT NULL DEFAULT 0,
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `shop_id` int unsigned NOT NULL DEFAULT 0,
                  `type` varchar(10) NOT NULL DEFAULT \'refund\' COMMENT \'refund 仅退款 / return 退货退款\',
                  `reason` varchar(100) NOT NULL DEFAULT \'\',
                  `description` varchar(500) NOT NULL DEFAULT \'\',
                  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
                  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT \'0待处理 1已同意并退款 2已拒绝 3已撤销\',
                  `order_status_before` varchar(20) NOT NULL DEFAULT \'\',
                  `seller_note` varchar(255) NOT NULL DEFAULT \'\',
                  `handled_by` int unsigned NOT NULL DEFAULT 0,
                  `handled_at` datetime DEFAULT NULL,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `idx_order` (`order_id`),
                  KEY `idx_status` (`status`,`id`)',
            // 商家提现
            'shop_withdraws' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `shop_id` int unsigned NOT NULL DEFAULT 0,
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
                  `account_type` varchar(20) NOT NULL DEFAULT \'alipay\',
                  `account` varchar(120) NOT NULL DEFAULT \'\',
                  `account_name` varchar(80) NOT NULL DEFAULT \'\',
                  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT \'0待处理 1已打款 2已拒绝\',
                  `note` varchar(255) NOT NULL DEFAULT \'\',
                  `handled_by` int unsigned NOT NULL DEFAULT 0,
                  `handled_at` datetime DEFAULT NULL,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `idx_shop` (`shop_id`),
                  KEY `idx_status` (`status`,`id`)',
            // 商家余额流水
            'shop_balance_logs' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `shop_id` int unsigned NOT NULL DEFAULT 0,
                  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
                  `balance` decimal(12,2) NOT NULL DEFAULT 0.00,
                  `type` varchar(20) NOT NULL DEFAULT \'other\',
                  `note` varchar(255) NOT NULL DEFAULT \'\',
                  `related_id` int unsigned NOT NULL DEFAULT 0,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `idx_shop` (`shop_id`,`id`)',
            // 商城投诉 / 平台介入
            'shop_complaints' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `user_id` int unsigned NOT NULL DEFAULT 0,
                  `shop_id` int unsigned NOT NULL DEFAULT 0,
                  `seller_id` int unsigned NOT NULL DEFAULT 0,
                  `order_id` int unsigned NOT NULL DEFAULT 0,
                  `item_id` int unsigned NOT NULL DEFAULT 0,
                  `type` varchar(20) NOT NULL DEFAULT \'other\' COMMENT \'fraud 欺诈 / refund 退款纠纷 / quality 商品问题 / service 服务态度 / other 其他\',
                  `title` varchar(120) NOT NULL DEFAULT \'\',
                  `content` text,
                  `evidence` text,
                  `contact` varchar(120) NOT NULL DEFAULT \'\',
                  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT \'0待处理 1处理中 2已处理 3已驳回\',
                  `reply` text,
                  `handled_by` int unsigned NOT NULL DEFAULT 0,
                  `handled_at` datetime DEFAULT NULL,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `idx_user` (`user_id`,`id`),
                  KEY `idx_shop` (`shop_id`,`id`),
                  KEY `idx_order` (`order_id`),
                  KEY `idx_status` (`status`,`id`)',
            // 商城在线消息：会话（item 买卖咨询 / service 平台客服）
            'shop_conversations' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `type` varchar(16) NOT NULL DEFAULT \'item\' COMMENT \'item 买卖咨询 / service 平台客服\',
                  `user_id` int unsigned NOT NULL DEFAULT 0 COMMENT \'买家 / 咨询用户\',
                  `target_id` int unsigned NOT NULL DEFAULT 0 COMMENT \'卖家；平台客服为 0\',
                  `shop_id` int unsigned NOT NULL DEFAULT 0,
                  `item_id` int unsigned NOT NULL DEFAULT 0,
                  `order_id` int unsigned NOT NULL DEFAULT 0,
                  `last_message_id` int unsigned NOT NULL DEFAULT 0,
                  `last_message` varchar(500) NOT NULL DEFAULT \'\',
                  `last_sender_id` int unsigned NOT NULL DEFAULT 0,
                  `last_at` datetime DEFAULT NULL,
                  `user_unread` int unsigned NOT NULL DEFAULT 0,
                  `target_unread` int unsigned NOT NULL DEFAULT 0,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `uk_pair` (`type`,`user_id`,`target_id`,`shop_id`),
                  KEY `idx_user` (`user_id`,`last_at`),
                  KEY `idx_target` (`target_id`,`last_at`),
                  KEY `idx_type` (`type`,`last_at`)',
            // 商城在线消息：消息明细
            'shop_messages' => '`id` int unsigned NOT NULL AUTO_INCREMENT,
                  `conversation_id` int unsigned NOT NULL DEFAULT 0,
                  `sender_id` int unsigned NOT NULL DEFAULT 0,
                  `receiver_id` int unsigned NOT NULL DEFAULT 0,
                  `sender_role` varchar(16) NOT NULL DEFAULT \'user\' COMMENT \'user 买家 / seller 卖家 / admin 平台客服 / system 系统\',
                  `content` text,
                  `is_read` tinyint(1) NOT NULL DEFAULT 0,
                  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `idx_conv` (`conversation_id`,`id`),
                  KEY `idx_conv_read` (`conversation_id`,`is_read`)',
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
            ['blog_posts', 'content_md', 'mediumtext COMMENT \'Markdown 源码\''],
            ['blog_posts', 'content_format', 'varchar(16) NOT NULL DEFAULT \'rich\' COMMENT \'rich 富文本 / markdown\''],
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
            // 楼中楼的根楼层（主楼层 ID）：支持"对回复的回复"无限套娃，展示时仍归到最外层楼层下
            ['posts', 'reply_root', 'int NOT NULL DEFAULT 0 COMMENT \'楼中楼所属主楼层 ID\''],
            ['posts', 'reply_to_name', 'varchar(80) NOT NULL DEFAULT \'\' COMMENT \'被回复者昵称快照\''],
            // 帖子版权许可证（license_options() 预设 key；custom 时内容存 license_custom）
            ['threads', 'is_announce', 'tinyint(1) NOT NULL DEFAULT 0 COMMENT \'板块公告\''],
            ['threads', 'paid_price', 'decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT \'付费面板价格\''],
            ['threads', 'paid_content', 'text COMMENT \'付费面板内容\''],
            ['threads', 'license', 'varchar(20) NOT NULL DEFAULT \'\' COMMENT \'版权许可证 key，空为未声明\''],
            ['threads', 'license_custom', 'varchar(500) NOT NULL DEFAULT \'\' COMMENT \'自定义版权说明\''],
            // 圈子管理中心：公告 / 圈规
            ['circles', 'notice', 'varchar(500) NOT NULL DEFAULT \'\' COMMENT \'圈子公告\''],
            ['circles', 'rules', 'text COMMENT \'入圈须知 / 圈规\''],
            // 圈子运营：审核拒绝原因 / 推荐位 / 排序权重
            ['circles', 'reject_reason', 'varchar(255) NOT NULL DEFAULT \'\' COMMENT \'审核拒绝原因\''],
            ['circles', 'is_recommend', 'tinyint(1) NOT NULL DEFAULT 0 COMMENT \'是否推荐圈子\''],
            ['circles', 'sort_order', 'int NOT NULL DEFAULT 0 COMMENT \'排序权重，越大越靠前\''],
            // 软删除追踪：谁删的 / 什么时候删的
            // 作者自删时 deleted_by = 作者本人；管理员/版主处理时为操作者 ID。
            // 前台回收站只允许"自己删的内容"自助恢复，管理员处理的内容必须由管理员恢复。
            ['threads', 'deleted_by', 'int unsigned NOT NULL DEFAULT 0 COMMENT \'删除操作者 ID（软删除）\''],
            ['threads', 'deleted_at', 'datetime DEFAULT NULL COMMENT \'移入回收站时间\''],
            ['posts', 'deleted_by', 'int unsigned NOT NULL DEFAULT 0 COMMENT \'删除操作者 ID（软删除）\''],
            ['posts', 'deleted_at', 'datetime DEFAULT NULL COMMENT \'移入回收站时间\''],
            ['says', 'deleted_by', 'int unsigned NOT NULL DEFAULT 0 COMMENT \'删除操作者 ID（软删除）\''],
            ['says', 'deleted_at', 'datetime DEFAULT NULL COMMENT \'移入回收站时间\''],
            // 帖子标记按版块启用：问答类版块才让用户发帖时选"已解决/待解决"等状态标记
            ['forums', 'thread_mark_enable', 'tinyint(1) NOT NULL DEFAULT 0 COMMENT \'是否允许发帖时选择帖子标记\''],
            ['forums', 'thread_mark_ids', 'varchar(255) NOT NULL DEFAULT \'\' COMMENT \'可用帖子标记ID列表，逗号分隔，空为不限\''],
            // 聊天消息撤回 / 删除（QQ 机制：2 分钟内撤回；群主可删任意群消息）
            ['private_messages', 'recalled_at', 'datetime DEFAULT NULL COMMENT \'撤回时间\''],
            ['private_messages', 'deleted', 'tinyint(1) NOT NULL DEFAULT 0 COMMENT \'是否已删除\''],
            ['chat_group_messages', 'recalled_at', 'datetime DEFAULT NULL COMMENT \'撤回时间\''],
            ['chat_group_messages', 'deleted', 'tinyint(1) NOT NULL DEFAULT 0 COMMENT \'是否已删除\''],
            // 标签：管理员专属（公告等），仅管理员可用；普通用户发帖时不可选、不可自建同名
            ['tags', 'admin_only', 'tinyint(1) NOT NULL DEFAULT 0 COMMENT \'仅管理员可用：1 是 / 0 否\''],
            // ---------- 商城商品扩展 ----------
            ['shop_items', 'category_id', 'int unsigned NOT NULL DEFAULT 0 COMMENT \'分类 ID\''],
            ['shop_items', 'shop_id', 'int unsigned NOT NULL DEFAULT 0 COMMENT \'所属商家店铺，0 为平台自营\''],
            ['shop_items', 'images', 'text COMMENT \'商品图集 JSON 数组\''],
            ['shop_items', 'content', 'mediumtext COMMENT \'商品详情富文本\''],
            ['shop_items', 'content_text', 'text COMMENT \'详情纯文本\''],
            ['shop_items', 'sales', 'int unsigned NOT NULL DEFAULT 0 COMMENT \'已售数量\''],
            ['shop_items', 'views', 'int unsigned NOT NULL DEFAULT 0 COMMENT \'浏览量\''],
            ['shop_items', 'audit_status', 'tinyint(1) NOT NULL DEFAULT 1 COMMENT \'0待审核 1通过 2拒绝\''],
            ['shop_items', 'reject_reason', 'varchar(255) NOT NULL DEFAULT \'\' COMMENT \'审核拒绝原因\''],
            ['shop_items', 'shipping_template_id', 'int unsigned NOT NULL DEFAULT 0 COMMENT \'运费模板 ID\''],
            ['shop_items', 'shipping_fee', 'decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT \'固定运费\''],
            // ---------- 商城订单超时 / 评价增强 ----------
            ['shop_orders', 'expire_at', 'datetime DEFAULT NULL COMMENT \'未支付超时时间\''],
            ['shop_reviews', 'reply_at', 'datetime DEFAULT NULL COMMENT \'商家回复时间\''],
            ['shop_reviews', 'append_content', 'varchar(500) NOT NULL DEFAULT \'\' COMMENT \'追评内容\''],
            ['shop_reviews', 'append_images', 'text COMMENT \'追评图片\''],
            ['shop_reviews', 'append_at', 'datetime DEFAULT NULL COMMENT \'追评时间\''],
        ];
    }
}
