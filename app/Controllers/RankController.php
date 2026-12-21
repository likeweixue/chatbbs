<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Services\Leaderboard;

/**
 * 前台用户排行榜：让不常发帖的成员也有被看见的机会
 */
class RankController extends BaseController
{
    public function index(): string
    {
        $cfg = Leaderboard::settings();
        $tab = Leaderboard::normalizeTab((string)Request::get('tab', 'overall'));
        $list = $cfg['enable'] ? Leaderboard::rows($tab) : ['rows' => [], 'total' => 0];
        $uid = (int)(Auth::id() ?? 0);
        $tabs = [];
        foreach ($cfg['tabs'] as $key) {
            $tabs[$key] = Leaderboard::tabLabel($key);
        }
        return $this->render('rank/index', [
            'title' => L('用户排行榜'),
            'cfg' => $cfg,
            'tab' => $tab,
            'tabs' => $tabs,
            'rows' => $list['rows'],
            'total' => $list['total'],
            'my_rank' => ($cfg['enable'] && $uid > 0) ? Leaderboard::myRank($uid, $tab) : null,
            'names' => Leaderboard::levelNames(),
            'formula' => Leaderboard::formula($cfg['weights']),
            'rule_tip' => Leaderboard::ruleTip($cfg),
            'current_uid' => $uid,
        ]);
    }
}
