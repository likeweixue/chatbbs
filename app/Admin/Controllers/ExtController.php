<?php

declare(strict_types=1);

namespace App\Admin\Controllers;

use App\Admin\AdminUI;
use App\Admin\BaseAdmin;
use App\Core\Cache;
use App\Core\Database;
use App\Core\Request;
use App\Core\Settings;
use App\Services\Island;

/**
 * 扩展管理：插件 / 主题 / 语言包
 */
class ExtController extends BaseAdmin
{
    /* ================== 插件 ================== */
    /** 安装上传的 zip 包（主题 / 插件 / 语言包） */
    private function installZip(string $kind): void
    {
        $file = $_FILES['package'] ?? null;
        if (!$file || (int)($file['error'] ?? 1) !== UPLOAD_ERR_OK) {
            $this->back('请选择要上传的压缩包', 'error');
        }
        if ((int)$file['size'] > 30 * 1024 * 1024) {
            $this->back('压缩包不能超过 30MB', 'error');
        }
        $name = (string)($file['name'] ?? '');
        if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'zip') {
            $this->back('只支持 .zip 压缩包', 'error');
        }
        if (!class_exists('ZipArchive')) {
            $this->back('服务器未启用 ZipArchive 扩展', 'error');
        }
        $tmp = CB_ROOT . '/data/tmp/install_' . bin2hex(random_bytes(4));
        if (!is_dir(dirname($tmp))) {
            @mkdir(dirname($tmp), 0775, true);
        }
        @mkdir($tmp, 0775, true);
        $zip = new \ZipArchive();
        if ($zip->open((string)$file['tmp_name']) !== true) {
            $this->back('压缩包无法读取', 'error');
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = (string)$zip->getNameIndex($i);
            if (str_contains($entry, '..') || str_starts_with($entry, '/')) {
                $zip->close();
                $this->back('压缩包路径不合法', 'error');
            }
        }
        $zip->extractTo($tmp);
        $zip->close();

        // 找到包根目录（可能多包一层文件夹）
        $find = static function (string $dir, string $target): ?string {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile() && $f->getFilename() === $target) {
                    return $f->getPathname();
                }
            }
            return null;
        };

        try {
            if ($kind === 'theme') {
                $json = $find($tmp, 'theme.json');
                if (!$json) {
                    throw new \RuntimeException('压缩包里没有 theme.json');
                }
                $meta = json_decode((string)file_get_contents($json), true);
                $slug = basename((string)($meta['slug'] ?? dirname($json)));
                $slug = preg_replace('/[^a-zA-Z0-9_-]/', '', $slug) ?: '';
                if ($slug === '') {
                    throw new \RuntimeException('主题标识不合法');
                }
                $target = CB_THEME_DIR . '/' . $slug;
                if (is_dir($target)) {
                    throw new \RuntimeException('主题已存在：' . $slug);
                }
                if (!@rename(dirname($json), $target)) {
                    throw new \RuntimeException('主题移动失败，请检查目录权限');
                }
            } elseif ($kind === 'plugin') {
                $json = $find($tmp, 'plugin.json');
                if (!$json) {
                    throw new \RuntimeException('压缩包里没有 plugin.json');
                }
                $meta = json_decode((string)file_get_contents($json), true);
                $slug = basename((string)($meta['slug'] ?? dirname($json)));
                $slug = preg_replace('/[^a-zA-Z0-9_-]/', '', $slug) ?: '';
                if ($slug === '') {
                    throw new \RuntimeException('插件标识不合法');
                }
                $target = CB_PLUGIN_DIR . '/' . $slug;
                if (is_dir($target)) {
                    throw new \RuntimeException('插件已存在：' . $slug);
                }
                if (!@rename(dirname($json), $target)) {
                    throw new \RuntimeException('插件移动失败，请检查目录权限');
                }
            } else {
                $php = $find($tmp, '');
                $langFile = null;
                $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($tmp, \FilesystemIterator::SKIP_DOTS));
                foreach ($it as $f) {
                    if ($f->isFile() && strtolower($f->getExtension()) === 'php') {
                        $langFile = $f->getPathname();
                        break;
                    }
                }
                if (!$langFile) {
                    throw new \RuntimeException('压缩包里没有语言包 .php 文件');
                }
                $target = CB_ROOT . '/config/lang/' . basename($langFile);
                if (file_exists($target)) {
                    throw new \RuntimeException('语言包已存在：' . basename($langFile));
                }
                if (!@copy($langFile, $target)) {
                    throw new \RuntimeException('语言包复制失败');
                }
            }
        } catch (\Throwable $e) {
            $this->back($e->getMessage(), 'error');
        } finally {
            $this->removeDir($tmp);
        }
        \App\Core\Cache::forget('settings');
        $this->log('安装' . $kind, $name);
        $this->back('安装成功');
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) return;
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }

    private function installForm(string $kind, string $action, string $tip): string
    {
        return '<div id="install-box" class="hide" style="margin-bottom:12px">'
            . '<form method="post" action="' . h($action) . '" enctype="multipart/form-data" class="adm-form">'
            . csrf_field()
            . '<div class="adm-form-item"><label>安装' . h($kind) . '</label><div class="adm-field">'
            . '<input class="adm-input" type="file" name="package" accept=".zip" required>'
            . '<div class="adm-form-tip">' . h($tip) . '</div></div></div>'
            . '<button class="adm-btn primary" type="submit">上传并安装</button>'
            . '</form></div>';
    }

    public function themeUpload(): void { $this->installZip('theme'); }
    public function pluginUpload(): void { $this->installZip('plugin'); }
    public function languageUpload(): void { $this->installZip('lang'); }

    public function plugins(): string
    {
        $rows = Database::fetchAll('SELECT * FROM ' . Database::table('plugins') . ' ORDER BY id ASC');
        $installed = [];
        foreach ($rows as $r) {
            $installed[(string)$r['slug']] = $r;
        }
        // 扫描目录
        foreach (glob(CB_PLUGIN_DIR . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $slug = basename($dir);
            if (isset($installed[$slug])) {
                continue;
            }
            $meta = self::readJson($dir . '/plugin.json');
            $rows[] = [
                'id' => 0,
                'name' => (string)($meta['name'] ?? $slug),
                'slug' => $slug,
                'version' => (string)($meta['version'] ?? '1.0.0'),
                'author' => (string)($meta['author'] ?? '-'),
                'description' => (string)($meta['description'] ?? '目录中发现，未安装'),
                'enabled' => 0,
                '_found' => true,
            ];
        }

        $html = '<div class="adm-alert info">插件目录：<code>' . h(CB_PLUGIN_DIR) . '</code>，将插件文件夹放入后点击"安装"即可识别；本版本插件仅登记与开关，具体行为由插件自身实现。</div>';
        $html .= '<div class="adm-panel"><div class="adm-panel-head">插件管理'
            . '<button class="adm-btn sm" type="button" style="float:right" onclick="document.getElementById(\'install-box\').classList.toggle(\'hide\')">安装</button>'
            . '</div><div class="adm-panel-body">'
            . $this->installForm('插件', admin_url('plugins/upload'), '支持 .zip 压缩包，包内需包含 plugin.json。')
            . AdminUI::table([
            'primary' => 'id',
            'rows' => $rows,
            'columns' => [
                ['key' => 'name', 'label' => '插件名称', 'render' => fn($r) => '<b>' . h((string)$r['name']) . '</b>'
                    . ' <span class="muted">v' . h((string)$r['version']) . '</span>'],
                ['key' => 'slug', 'label' => '标识', 'width' => '140px'],
                ['key' => 'author', 'label' => '作者', 'width' => '120px'],
                ['key' => 'description', 'label' => '说明', 'render' => fn($r) => h(str_cut((string)$r['description'], 50))],
                ['key' => 'enabled', 'label' => '状态', 'width' => '90px', 'render' => fn($r) => (int)$r['enabled'] === 1
                    ? '<span class="adm-tag green">已启用</span>' : '<span class="adm-tag gray">已禁用</span>'],
            ],
            'actions' => [
                ['label' => '安装', 'url' => admin_url('plugins/install/0'), 'type' => 'post', 'hidden' => ['slug' => 'slug']],
                ['label' => '启用', 'url' => admin_url('plugins/toggle/{id}/1'), 'type' => 'post'],
                ['label' => '禁用', 'url' => admin_url('plugins/toggle/{id}/0'), 'type' => 'post'],
                ['label' => '卸载', 'url' => admin_url('plugins/remove/{id}'), 'type' => 'post', 'class' => 'danger', 'confirm' => '确定卸载该插件？'],
            ],
        ]) . '</div></div>';
        return $this->pageView('插件管理', 'plugins', $html);
    }

    public function pluginInstall(int $id): void
    {
        // id 为 0 时按目录安装：暂以 slug 兜底
        $slug = trim((string)Request::post('slug', ''));
        if ($id <= 0 && $slug === '') {
            $this->back('缺少插件标识', 'error');
        }
        $dir = CB_PLUGIN_DIR . '/' . basename($slug);
        $meta = is_dir($dir) ? self::readJson($dir . '/plugin.json') : [];
        $exists = Database::value('SELECT id FROM ' . Database::table('plugins') . ' WHERE slug = ?', [$slug]);
        if ($exists) {
            $this->back('该插件已安装');
        }
        Database::insert('plugins', [
            'name' => (string)($meta['name'] ?? $slug),
            'slug' => $slug,
            'version' => (string)($meta['version'] ?? '1.0.0'),
            'author' => (string)($meta['author'] ?? ''),
            'description' => (string)($meta['description'] ?? ''),
            'enabled' => 0,
        ]);
        $this->log('安装插件', $slug);
        $this->back('插件已安装');
    }

    public function pluginToggle(int $id, int $enable): void
    {
        Database::update('plugins', ['enabled' => $enable > 0 ? 1 : 0], 'id = ?', ['i' => $id]);
        $this->log(($enable > 0 ? '启用' : '禁用') . '插件', 'ID:' . $id);
        $this->back('插件状态已更新');
    }

    public function pluginRemove(int $id): void
    {
        Database::delete('plugins', 'id = ?', ['i' => $id]);
        $this->log('卸载插件', 'ID:' . $id);
        $this->back('插件已卸载');
    }

    /* ================== 主题 ================== */
    public function themes(): string
    {
        if ((string)Request::get('edit', '') !== '') {
            return $this->themeEdit();
        }
        $current = (string)Settings::get('theme', 'default');
        $rows = Database::fetchAll('SELECT * FROM ' . Database::table('themes') . ' ORDER BY id ASC');
        $known = [];
        foreach ($rows as $r) {
            $known[(string)$r['slug']] = $r;
        }
        foreach (glob(CB_THEME_DIR . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $slug = basename($dir);
            if (isset($known[$slug])) {
                continue;
            }
            $meta = self::readJson($dir . '/theme.json');
            $rows[] = [
                'id' => 0,
                'name' => (string)($meta['name'] ?? $slug),
                'slug' => $slug,
                'version' => (string)($meta['version'] ?? '1.0.0'),
                'author' => (string)($meta['author'] ?? '-'),
                'description' => (string)($meta['description'] ?? '主题目录中发现'),
                'enabled' => $slug === $current ? 1 : 0,
            ];
        }

        $html = '<div class="adm-alert info">当前启用主题：<b>' . h($current) . '</b>；主题目录：<code>' . h(CB_THEME_DIR) . '</code></div>';
        $html .= '<div class="adm-panel"><div class="adm-panel-head">主题管理'
            . '<button class="adm-btn sm" type="button" style="float:right" onclick="document.getElementById(\'install-box\').classList.toggle(\'hide\')">安装</button>'
            . '</div><div class="adm-panel-body">'
            . $this->installForm('主题', admin_url('themes/upload'), '支持 .zip 压缩包，包内需包含 theme.json；安装后自动出现在主题列表。')
            . AdminUI::table([
            'primary' => 'id',
            'rows' => $rows,
            'columns' => [
                ['key' => 'name', 'label' => '主题名称', 'render' => fn($r) => '<b>' . h((string)$r['name']) . '</b> <span class="muted">v' . h((string)$r['version']) . '</span>'],
                ['key' => 'slug', 'label' => '目录', 'width' => '140px'],
                ['key' => 'author', 'label' => '作者', 'width' => '120px'],
                ['key' => 'description', 'label' => '说明', 'render' => fn($r) => h(str_cut((string)$r['description'], 50))],
                ['key' => 'enabled', 'label' => '状态', 'width' => '100px', 'render' => fn($r) => ((int)$r['enabled'] === 1 || (string)$r['slug'] === (string)Settings::get('theme', 'default'))
                    ? '<span class="adm-tag green">使用中</span>' : '<span class="adm-tag gray">未启用</span>'],
            ],
            'actions' => [
                ['label' => '启用', 'url' => admin_url('themes/enable/{id}'), 'type' => 'post', 'confirm' => '确定启用该主题？',
                    'hidden' => ['slug' => 'slug']],
                ['label' => '编辑', 'url' => admin_url('themes?edit={slug}')],
            ],
        ]) . '</div></div>';

        return $this->pageView('主题管理', 'themes', $html);
    }


    public function global(): string
    {
        $html = '';

        // 默认布局设置（经典两栏）
        $html .= '<div class="adm-panel js-default-layout"><div class="adm-panel-head">默认布局设置</div><div class="adm-panel-body">'
            . AdminUI::form([
                'action' => admin_url('themes/default-layout'),
                'data' => Settings::all(),
                'submit' => '保存默认布局设置',
                'fields' => [
                    ['name' => 'about_title', 'label' => '侧边栏面板标题', 'tip' => '显示在侧边栏“关于本站”卡片顶部，留空则不显示该卡片'],
                    ['name' => 'about_text', 'label' => '侧边栏介绍文案', 'type' => 'textarea'],
                    ['name' => 'about_team', 'label' => '开发 / 运营团队', 'tip' => '显示在介绍卡片底部'],
                ],
            ])
            . '<div class="adm-form-tip">这些设置只在“默认布局”下显示；切换到工作台布局后本面板会自动禁用，但配置会保留。</div>'
            . '</div></div>';

        // 站点布局
        $islandWidth = max(200, min(360, (int)Settings::get('island_sidebar_width', 240)));
        $curLayout = (string)Settings::get('site_layout', 'classic');
        $layoutData = [
            'site_layout' => in_array($curLayout, ['classic', 'island', 'single'], true) ? $curLayout : 'classic',
            'island_sidebar_side' => (string)Settings::get('island_sidebar_side', 'left') === 'right' ? 'right' : 'left',
            'island_sidebar_width' => $islandWidth,
            'island_sidebar_default_hidden' => (int)Settings::get('island_sidebar_default_hidden', 0),
            'layout_user_switch' => (int)Settings::get('layout_user_switch', 1),
            'single_width' => (string)Settings::get('single_width', ''),
        ];
        $html .= '<div class="adm-panel"><div class="adm-panel-head">站点布局</div><div class="adm-panel-body">'
            . AdminUI::form([
                'action' => admin_url('themes/layout'),
                'data' => $layoutData,
                'submit' => '保存布局设置',
                'fields' => [
                    ['name' => 'site_layout', 'label' => '布局样式', 'type' => 'select', 'options' => [
                        'classic' => '默认布局（经典两栏）',
                        'island' => '三栏',
                        'single' => '单栏布局（无侧边栏，整站一块面板）',
                    ], 'tip' => '单栏布局使用默认主题的配色和组件，不再显示侧边栏'],
                    ['name' => 'island_sidebar_side', 'label' => '侧栏默认位置', 'type' => 'select', 'options' => [
                        'left' => '左侧', 'right' => '右侧',
                    ], 'tip' => '访客也可以在前台顶栏自行切换，选择会记录在浏览器中'],
                    ['name' => 'island_sidebar_width', 'label' => '侧栏默认宽度', 'type' => 'number',
                        'tip' => '200 - 360 px；访客拖拽分隔线后使用自己的宽度'],
                    ['name' => 'island_sidebar_default_hidden', 'label' => '默认隐藏侧栏', 'type' => 'switch',
                        'tip' => '开启后访客首次进入三栏布局时先看到全宽内容区，可点顶栏按钮展开'],
                    ['name' => 'layout_user_switch', 'label' => '允许用户切换布局', 'type' => 'switch',
                        'tip' => '开启后前台顶栏显示布局切换按钮，访客可在双栏 / 单栏 / 三栏之间选择；关闭后按钮变灰不可点'],
                    ['name' => 'single_width', 'label' => '单栏模式宽度(px)', 'type' => 'number',
                        'tip' => '留空或 0 使用默认 1200px；可设置 960 - 1800，例如 1400 让单栏更宽'],
                ],
            ])
            . '<div class="adm-form-tip">三栏布局的布局方向参考 <a href="https://github.com/nagisa77/OpenIsle" target="_blank" rel="noopener">OpenIsle</a>（MIT License）；本项目的 PHP / HTML / CSS / JS 为独立实现。详见根目录 THIRD_PARTY_NOTICES.md。</div>'
            . '</div></div>';

        $html .= '<div class="adm-panel"><div class="adm-panel-head">DIY 装饰图</div><div class="adm-panel-body">'
            . AdminUI::form([
                'action' => admin_url('themes/diy'),
                'data' => Settings::all(),
                'submit' => '保存 DIY 设置',
                'fields' => [
                    ['name' => 'diy_image', 'label' => '装饰图片', 'type' => 'image',
                        'tip' => '支持本地上传或图床地址；留空关闭装饰图'],
                    ['name' => 'diy_position', 'label' => '显示位置', 'type' => 'select', 'options' => [
                        'top' => '顶部横幅（顶栏下方）',
                        'bottom' => '底部横幅（页脚上方）',
                        'global' => '全局背景（固定铺满）',
                    ]],
                    ['name' => 'diy_opacity', 'label' => '透明度', 'type' => 'number',
                        'tip' => '0 - 100；数值越小越透明，建议 10 - 30'],
                    ['name' => 'diy_feather', 'label' => '羽化过渡', 'type' => 'number',
                        'tip' => '0 - 300 px；图片与内容交接处的渐变宽度，默认 60'],
                ],
            ]) . '</div></div>';

        // 全局布局设置
        $html .= '<div class="adm-panel"><div class="adm-panel-head">全局布局设置</div><div class="adm-panel-body">'
            . AdminUI::form([
                'action' => admin_url('global/layout'),
                'data' => Settings::all(),
                'submit' => '保存全局布局设置',
                'fields' => [
                    ['name' => 'layout_user_switch', 'label' => '允许用户切换布局', 'type' => 'switch',
                        'tip' => '开启后前台顶栏显示布局切换按钮，访客可在双栏 / 单栏 / 三栏之间选择；关闭后按钮变灰不可点'],
                ],
            ])
            . '<div class="adm-form-tip">这里控制「访客能否自行切换布局」，单栏 / 双栏 / 三栏的具体参数请到各自设置页调整。</div>'
            . '</div></div>';

        // 页脚显示控制
        $html .= '<div class="adm-panel"><div class="adm-panel-head">页脚显示</div><div class="adm-panel-body">'
            . AdminUI::form([
                'action' => admin_url('global/footer'),
                'data' => Settings::all(),
                'submit' => '保存页脚设置',
                'fields' => [
                    ['name' => 'footer_show_github', 'label' => '显示 GitHub 链接', 'type' => 'switch'],
                    ['name' => 'footer_show_rss', 'label' => '显示 RSS 链接', 'type' => 'switch'],
                    ['name' => 'footer_show_jail', 'label' => '显示小黑屋链接', 'type' => 'switch'],
                    ['name' => 'footer_show_license', 'label' => '显示授权链接', 'type' => 'switch'],
                    ['name' => 'footer_show_icp', 'label' => '显示 ICP 备案号', 'type' => 'switch'],
                    ['name' => 'footer_show_time', 'label' => '显示页面耗时', 'type' => 'switch'],
                ],
            ])
            . '<div class="adm-form-tip">默认全部显示；关闭后前台页脚对应链接隐藏。</div>'
            . '</div></div>';

        $html .= '<script>
        (function () {
          var sel = document.getElementById("f-site_layout");
          var panel = document.querySelector(".js-default-layout");
          if (!sel || !panel) return;
          function sync() {
            var off = sel.value !== "classic";
            panel.classList.toggle("adm-layout-disabled", off);
            panel.querySelectorAll("input, textarea, select, button").forEach(function (el) {
              el.disabled = off;
            });
          }
          sync();
          sel.addEventListener("change", sync);
        })();
        </script>';

        return $this->pageView('全局控制', 'global', $html);
    }

    public function globalLayoutSave(): void
    {
        Settings::set('layout_user_switch', Request::bool('layout_user_switch') ? 1 : 0);
        \App\Core\Cache::forget('settings');
        $this->log('修改全局布局设置');
        $this->back('全局布局设置已保存');
    }

    public function globalFooterSave(): void
    {
        $keys = ['footer_show_github', 'footer_show_rss', 'footer_show_jail', 'footer_show_license', 'footer_show_icp', 'footer_show_time'];
        $data = [];
        foreach ($keys as $k) {
            $data[$k] = Request::bool($k) ? 1 : 0;
        }
        Settings::setMany($data);
        \App\Core\Cache::forget('settings');
        $this->log('修改页脚显示');
        $this->back('页脚设置已保存');
    }

    /**
     * 默认主题编辑页：外观 / 顶栏 / 工作台侧栏 / 页脚 / 分区标题颜色
     */
    public function themeEdit(): string
    {
        $slug = trim((string)Request::get('edit', 'default'));
        $row = Database::fetch('SELECT * FROM ' . Database::table('themes') . ' WHERE slug = ?', [$slug]);
        if (!$row && is_dir(CB_THEME_DIR . '/' . $slug)) {
            $row = ['name' => $slug, 'slug' => $slug, 'version' => '1.0.0'];
        }
        if (!$row) {
            $this->back('主题不存在', 'error');
        }
        $data = Settings::all();
        $html = '<div class="adm-alert info">正在编辑主题：<b>' . h((string)$row['name']) . '</b>'
            . ' <a class="adm-link" href="' . h(admin_url('themes')) . '">返回主题列表</a></div>';
        $html .= '<div class="adm-panel"><div class="adm-panel-head">外观</div><div class="adm-panel-body">'
            . AdminUI::form([
                'action' => admin_url('themes/appearance'),
                'data' => $data,
                'submit' => '保存外观',
                'fields' => [
                    ['name' => 'theme_radius', 'label' => '圆角大小', 'type' => 'select', 'options' => [
                        '0' => '0 px（完全直角）', '2' => '2 px', '4' => '4 px（偏方正）', '6' => '6 px',
                        '8' => '8 px', '10' => '10 px', '12' => '12 px', '16' => '16 px', '20' => '20 px',
                    ], 'tip' => '控制卡片、按钮、输入框等圆角'],
                    ['name' => 'theme_primary', 'label' => '主题主色', 'type' => 'color', 'tip' => '影响链接、按钮、标签等主色调，同时同步后台主色'],
                    ['name' => 'avatar_shape', 'label' => '头像形状', 'type' => 'select', 'options' => ['circle' => '圆形（默认）', 'square' => '圆角方形']],
                    ['name' => 'admin_radius', 'label' => '后台圆角', 'type' => 'select', 'options' => [
                        '0' => '0 px（直角，默认）', '2' => '2 px', '4' => '4 px', '6' => '6 px', '8' => '8 px',
                    ], 'tip' => '只影响管理后台'],
                ],
            ]) . '</div></div>';
        $html .= '<div class="adm-panel"><div class="adm-panel-head">顶栏 / 侧栏 / 页脚 / 分区颜色</div><div class="adm-panel-body">'
            . AdminUI::form([
                'action' => admin_url('themes/colors'),
                'data' => $data,
                'submit' => '保存颜色',
                'fields' => [
                    ['name' => 'theme_header_bg', 'label' => '顶栏背景', 'type' => 'color'],
                    ['name' => 'theme_header_text', 'label' => '顶栏文字', 'type' => 'color'],
                    ['name' => 'theme_header_opacity', 'label' => '顶栏透明度', 'type' => 'number', 'tip' => '0 - 100'],
                    ['name' => 'theme_island_bg', 'label' => '三栏侧栏背景', 'type' => 'color'],
                    ['name' => 'theme_island_text', 'label' => '三栏侧栏文字', 'type' => 'color'],
                    ['name' => 'theme_island_opacity', 'label' => '三栏侧栏透明度', 'type' => 'number', 'tip' => '0 - 100'],
                    ['name' => 'theme_footer_bg', 'label' => '页脚背景', 'type' => 'color'],
                    ['name' => 'theme_footer_text', 'label' => '页脚文字', 'type' => 'color'],
                    ['name' => 'theme_footer_opacity', 'label' => '页脚透明度', 'type' => 'number', 'tip' => '0 - 100'],
                    ['name' => 'theme_forum_header_bg', 'label' => '分区标题背景', 'type' => 'color', 'tip' => '板块页每个分区标题栏背景'],
                ],
            ]) . '</div></div>';
        return $this->pageView('编辑主题：' . (string)$row['name'], 'themes', $html);
    }

    /**
     * 保存外观微调（圆角 / 主色）
     */
    public function themeAppearance(): void
    {
        $radius = Request::int('theme_radius', 4);
        $radius = max(0, min(24, $radius));
        $primary = trim((string)Request::post('theme_primary', '#4D698E'));
        if (!preg_match('/^#[0-9a-fA-F]{6}$/i', $primary)) {
            $primary = '#4D698E';
        }
        $adminRadius = max(0, min(8, Request::int('admin_radius', 0)));
        $avatarShape = Request::post('avatar_shape', 'circle') === 'square' ? 'square' : 'circle';
        Settings::setMany([
            'theme_radius' => (string)$radius,
            'theme_primary' => $primary,
            'admin_radius' => (string)$adminRadius,
            'avatar_shape' => $avatarShape,
        ]);
        \App\Core\Cache::forget('settings');
        $this->log('修改主题外观', '圆角:' . $radius . ' 主色:' . $primary);
        $this->back('外观设置已保存（圆角 ' . $radius . 'px）');
    }

    /**
     * 保存站点布局（默认 / 工作台）与工作台侧栏默认值
     */
    public function themeLayoutSave(): void
    {
        $layout = (string)Request::post('site_layout', 'classic');
        if (!in_array($layout, ['classic', 'island', 'single'], true)) {
            $layout = 'classic';
        }
        $side = (string)Request::post('island_sidebar_side', 'left') === 'right' ? 'right' : 'left';
        $width = max(200, min(360, Request::int('island_sidebar_width', 240)));
        Settings::setMany([
            'site_layout' => $layout,
            'island_sidebar_side' => $side,
            'island_sidebar_width' => (string)$width,
            'island_sidebar_default_hidden' => Request::bool('island_sidebar_default_hidden') ? 1 : 0,
            'layout_user_switch' => Request::bool('layout_user_switch') ? 1 : 0,
            'single_width' => (string)max(0, min(1800, Request::int('single_width', 0))),
        ]);
        Cache::forget('settings');
        $this->log('修改站点布局', $layout . ' / ' . $side . ' / ' . $width . 'px');
        $this->back('布局设置已保存');
    }

    /**
     * 保存主题 DIY 装饰图
     */
    public function themeDiySave(): void
    {
        $image = trim((string)Request::post('diy_image', ''));
        $file = Request::file('diy_image_file');
        if ($file && !empty($file['name']) && (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            [$ok, $res] = \App\Core\Upload::save($file, 'site', (int)(\App\Core\Auth::id() ?? 0));
            if ($ok) {
                $image = (string)$res['url'];
            } else {
                $this->back('图片上传失败：' . (string)$res, 'error');
            }
        }
        if ($image !== '' && !preg_match('#^https?://#i', $image) && !str_starts_with($image, '/')) {
            $image = '';
        }
        Settings::setMany([
            'diy_image' => $image,
            'diy_position' => in_array(Request::post('diy_position', 'top'), ['top', 'bottom', 'global'], true)
                ? (string)Request::post('diy_position', 'top') : 'top',
            'diy_opacity' => (string)max(0, min(100, Request::int('diy_opacity', 20))),
            'diy_feather' => (string)max(0, min(300, Request::int('diy_feather', 60))),
        ]);
        Cache::forget('settings');
        $this->log('保存主题 DIY 装饰');
        $this->back('DIY 装饰设置已保存');
    }

    /**
     * 保存默认布局（经典两栏）的侧栏关于面板
     */
    public function themeDefaultLayoutSave(): void
    {
        Settings::setMany([
            'about_title' => $this->pure('about_title', 100),
            'about_text' => $this->pure('about_text', 2000),
            'about_team' => $this->pure('about_team', 255),
        ]);
        Cache::forget('settings');
        $this->log('保存默认布局设置');
        $this->back('默认布局设置已保存');
    }

    /**
     * 保存顶栏 / 工作台侧栏 / 页脚颜色
     */
    public function themeColorsSave(): void
    {
        $colors = ['theme_header_bg', 'theme_header_text', 'theme_island_bg', 'theme_island_text', 'theme_footer_bg', 'theme_footer_text', 'theme_forum_header_bg'];
        $data = [];
        foreach ($colors as $key) {
            $c = trim((string)Request::post($key, '#ffffff'));
            $data[$key] = preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? strtolower($c) : '#ffffff';
        }
        foreach (['theme_header_opacity', 'theme_island_opacity', 'theme_footer_opacity'] as $key) {
            $data[$key] = (string)max(0, min(100, Request::int($key, 100)));
        }
        Settings::setMany($data);
        Cache::forget('settings');
        $this->log('修改全局颜色');
        $this->back('颜色设置已保存');
    }

    public function themeEnable(int $id): void
    {
        $row = (int)$id > 0
            ? Database::fetch('SELECT * FROM ' . Database::table('themes') . ' WHERE id = ?', [$id])
            : null;
        $slug = $row ? (string)$row['slug'] : trim((string)Request::post('slug', ''));
        if ($slug === '') {
            $this->back('缺少主题标识', 'error');
        }
        if (!is_dir(CB_THEME_DIR . '/' . basename($slug))) {
            $this->back('主题目录不存在：' . $slug, 'error');
        }
        Database::query('UPDATE ' . Database::table('themes') . ' SET enabled = 0');
        if ($row) {
            Database::update('themes', ['enabled' => 1], 'id = ?', ['i' => $id]);
        } else {
            $exists = Database::value('SELECT id FROM ' . Database::table('themes') . ' WHERE slug = ?', [$slug]);
            if ($exists) {
                Database::update('themes', ['enabled' => 1], 'id = ?', ['i' => (int)$exists]);
            }
        }
        Settings::set('theme', $slug);
        \App\Core\Cache::forget('settings');
        $this->log('启用主题', $slug);
        $this->back('主题已启用');
    }

    /* ================== 语言包 ================== */
    public function languages(): string
    {
        $current = (string)Settings::get('language', 'zh-CN');
        $rows = [];
        foreach (glob(CB_ROOT . '/config/lang/*.php') ?: [] as $file) {
            $code = basename($file, '.php');
            $pack = @require $file;
            $rows[] = [
                'id' => 0,
                'code' => $code,
                'name' => is_array($pack) ? (string)($pack['_name'] ?? $code) : $code,
                'count' => is_array($pack) ? count($pack) : 0,
                'enabled' => $code === $current ? 1 : 0,
            ];
        }
        if (!$rows) {
            $rows[] = ['id' => 0, 'code' => 'zh-CN', 'name' => '简体中文（内置）', 'count' => 0, 'enabled' => 1];
        }

        $html = '<div class="adm-alert info">语言包目录：<code>' . h(CB_ROOT . '/config/lang') . '</code>，新增语言包后在此切换。</div>';
        $html .= '<div class="adm-panel"><div class="adm-panel-head">语言包管理'
            . '<button class="adm-btn sm" type="button" style="float:right" onclick="document.getElementById(\'install-box\').classList.toggle(\'hide\')">安装</button>'
            . '</div><div class="adm-panel-body">'
            . $this->installForm('语言包', admin_url('languages/upload'), '支持 .zip 压缩包，包内为 config/lang 风格的 .php 语言文件。')
            . AdminUI::table([
            'primary' => 'id',
            'rows' => $rows,
            'columns' => [
                ['key' => 'name', 'label' => '语言'],
                ['key' => 'code', 'label' => '代码', 'width' => '140px'],
                ['key' => 'count', 'label' => '词条数', 'width' => '100px'],
                ['key' => 'enabled', 'label' => '状态', 'width' => '100px', 'render' => fn($r) => (int)$r['enabled'] === 1
                    ? '<span class="adm-tag green">使用中</span>' : '<span class="adm-tag gray">未启用</span>'],
            ],
            'actions' => [
                ['label' => '启用', 'url' => admin_url('languages/enable/{id}'), 'type' => 'post',
                    'hidden' => ['code' => 'code']],
            ],
        ]) . '</div></div>';
        return $this->pageView('语言包管理', 'languages', $html);
    }

    public function languageEnable(int $id): void
    {
        $code = trim((string)Request::post('code', ''));
        if ($code === '') {
            $this->back('缺少语言代码', 'error');
        }
        $code = basename($code);
        Settings::set('language', $code);
        \App\Core\Cache::forget('settings');
        $this->log('切换语言', $code);
        $this->back('语言已切换为 ' . $code);
    }

    private static function readJson(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }
        $data = json_decode((string)file_get_contents($file), true);
        return is_array($data) ? $data : [];
    }
}
