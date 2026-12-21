<?php

declare(strict_types=1);

namespace App\Admin\Controllers;

use App\Admin\AdminUI;
use App\Admin\BaseAdmin;
use App\Core\Cache;
use App\Core\Request;
use App\Core\Settings;
use App\Services\Leaderboard;

/**
 * 用户排行榜：榜单开关、维度、综合权重、排除名单
 */
class LeaderboardController extends BaseAdmin
{
    public function index(): string
    {
        $tabs = [];
        foreach (Leaderboard::TABS as $key => $meta) {
            $tabs[$key] = $meta['label'];
        }
        $html = '<div class="adm-alert info">'
            . '榜单基于用户已有的主题 / 回复 / 获赞 / 签到 / 经验 / 金币统计生成，无需人工录入数据。'
            . '保存后前台「用户排行榜」、顶栏入口和侧栏卡片立即按新配置生效。'
            . '</div>';

        $html .= '<div class="adm-panel"><div class="adm-panel-head">榜单设置</div><div class="adm-panel-body">'
            . AdminUI::form([
                'action' => admin_url('leaderboard/save'),
                'data' => Settings::all(),
                'submit' => '保存排行榜设置',
                'fields' => [
                    ['name' => 'leaderboard_enable', 'label' => '启用排行榜', 'type' => 'switch',
                        'tip' => '关闭后前台入口、侧栏卡片和榜单页面均不再展示数据'],
                    ['name' => 'leaderboard_tabs', 'label' => '启用的榜单', 'type' => 'checkboxes',
                        'options' => $tabs, 'tip' => '前台按这里勾选的顺序展示榜单'],
                    ['name' => 'leaderboard_limit', 'label' => '榜单展示人数', 'type' => 'number',
                        'tip' => '10 - 100 名；只影响展示条数，不影响名次计算'],
                    ['name' => 'leaderboard_hide_admin', 'label' => '管理员不参与排行', 'type' => 'switch'],
                    ['name' => 'leaderboard_exclude', 'label' => '排除用户 ID',
                        'placeholder' => '如 3,18,25', 'tip' => '逗号分隔；被排除的用户不参与任何榜单'],
                    ['name' => 'leaderboard_sidebar', 'label' => '侧栏显示榜单卡片', 'type' => 'switch',
                        'tip' => '在双栏 / 三栏侧栏展示综合榜 TOP5，关闭后只保留顶栏入口'],
                    ['name' => 'leaderboard_w_threads', 'label' => '综合权重 · 主题', 'type' => 'number',
                        'tip' => '综合活跃指数 = 各项数值 × 对应权重之和'],
                    ['name' => 'leaderboard_w_posts', 'label' => '综合权重 · 回复', 'type' => 'number'],
                    ['name' => 'leaderboard_w_likes', 'label' => '综合权重 · 获赞', 'type' => 'number'],
                    ['name' => 'leaderboard_w_checkin', 'label' => '综合权重 · 签到', 'type' => 'number'],
                    ['name' => 'leaderboard_w_exp', 'label' => '综合权重 · 经验', 'type' => 'number', 'step' => '0.1'],
                ],
            ]) . '</div></div>';

        // 实时预览：保存前也能看到当前榜单结果，便于核对权重是否合适
        $list = Leaderboard::rows('overall', 10);
        $rows = [];
        foreach ($list['rows'] as $u) {
            $rows[] = [
                'id' => (int)$u['id'],
                'rank' => (int)($u['rank'] ?? 0),
                'name' => (string)($u['name'] ?? ''),
                'threads' => (int)$u['threads'],
                'posts' => (int)$u['posts'],
                'likes' => (int)$u['likes_received'],
                'checkin' => (int)$u['checkin_days'],
                'score' => number_format((float)$u['score'], 1),
            ];
        }
        $html .= '<div class="adm-panel"><div class="adm-panel-head">当前综合榜 TOP10（实时预览）</div><div class="adm-panel-body tight">'
            . AdminUI::table([
                'primary' => 'id',
                'rows' => $rows,
                'columns' => [
                    ['key' => 'rank', 'label' => '名次', 'width' => '60px'],
                    ['key' => 'name', 'label' => '用户'],
                    ['key' => 'threads', 'label' => '主题', 'width' => '80px'],
                    ['key' => 'posts', 'label' => '回复', 'width' => '80px'],
                    ['key' => 'likes', 'label' => '获赞', 'width' => '80px'],
                    ['key' => 'checkin', 'label' => '签到', 'width' => '80px'],
                    ['key' => 'score', 'label' => '活跃指数', 'width' => '110px'],
                ],
                'empty' => '暂无上榜用户',
            ])
            . '</div></div>';

        return $this->pageView('排行榜', 'leaderboard', $html);
    }

    public function save(): void
    {
        $tabsRaw = Request::post('leaderboard_tabs', []);
        $tabs = is_array($tabsRaw) ? array_values(array_intersect(
            array_map('strval', $tabsRaw),
            array_keys(Leaderboard::TABS)
        )) : [];
        if (!$tabs) {
            $tabs = array_keys(Leaderboard::TABS);
        }
        $weights = [
            'leaderboard_w_threads' => max(0, (float)Request::post('leaderboard_w_threads', 10)),
            'leaderboard_w_posts' => max(0, (float)Request::post('leaderboard_w_posts', 3)),
            'leaderboard_w_likes' => max(0, (float)Request::post('leaderboard_w_likes', 2)),
            'leaderboard_w_checkin' => max(0, (float)Request::post('leaderboard_w_checkin', 5)),
            'leaderboard_w_exp' => max(0, (float)Request::post('leaderboard_w_exp', 0.1)),
        ];
        $excludeRaw = (string)Request::post('leaderboard_exclude', '');
        $exclude = array_values(array_unique(array_filter(array_map('intval', preg_split('/[,\s]+/', $excludeRaw) ?: []))));
        $data = [
            'leaderboard_enable' => Request::bool('leaderboard_enable') ? 1 : 0,
            'leaderboard_tabs' => implode(',', $tabs),
            'leaderboard_limit' => max(10, min(100, Request::int('leaderboard_limit', 50))),
            'leaderboard_hide_admin' => Request::bool('leaderboard_hide_admin') ? 1 : 0,
            'leaderboard_exclude' => implode(',', $exclude),
            'leaderboard_sidebar' => Request::bool('leaderboard_sidebar') ? 1 : 0,
        ] + $weights;
        Settings::setMany($data);
        Cache::forget('settings');
        Leaderboard::clearCache();
        $this->log('修改用户排行榜设置', implode(',', $tabs));
        $this->back('排行榜设置已保存');
    }
}
