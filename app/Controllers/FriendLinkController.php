<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Session;
use App\Core\Upload;
use App\Models\Notification;
use App\Services\FriendLinks;

/**
 * 前台友情链接：展示已上线友链 + 提交友链申请
 */
class FriendLinkController extends BaseController
{
    public function index(): string
    {
        $user = $this->user();
        return $this->render('links/friend', [
            'title' => '友情链接',
            'links' => FriendLinks::links(),
            'my_applies' => $user ? FriendLinks::appliesOfUser((int)$user['id']) : [],
        ]);
    }

    /** POST /friend-links/apply 提交友情链接申请 */
    public function apply(): void
    {
        $this->requireLogin();
        $user = $this->user();
        // 网站图标上传（选填）：上传成功则以文件地址为准，否则沿用输入的图标地址
        $icon = (string)Request::post('icon', '');
        $file = Request::file('icon_file');
        if ($file) {
            $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'ico'], true)) {
                $this->fail('网站图标仅支持 JPG / PNG / GIF / WEBP / BMP / ICO 图片');
            }
            if ((int)($file['size'] ?? 0) > 2 * 1024 * 1024) {
                $this->fail('网站图标不能超过 2MB');
            }
            // 只接受真实图片内容，避免把伪装成图片的可执行文件上传到站点目录
            $info = @getimagesize((string)($file['tmp_name'] ?? ''));
            if (!$info || empty($info['mime']) || !str_starts_with((string)$info['mime'], 'image/')) {
                $this->fail('网站图标文件内容不是有效图片');
            }
            [$ok, $res] = Upload::save($file, 'site', (int)($user['id'] ?? 0));
            if (!$ok) {
                $this->fail('图标上传失败：' . (string)$res);
            }
            $icon = (string)($res['url'] ?? '');
        }
        [$ok, $msg] = FriendLinks::submit([
            'name' => (string)Request::post('name', ''),
            'url' => (string)Request::post('url', ''),
            'desc' => (string)Request::post('desc', ''),
            'icon' => $icon,
            'contact' => (string)Request::post('contact', ''),
            'user_id' => (int)($user['id'] ?? 0),
            'username' => (string)($user['nickname'] ?: ($user['username'] ?? '')),
        ]);
        if (!$ok) {
            $this->fail($msg);
        }
        try {
            $applyName = (string)Request::post('name', '');
            $applyUrl = (string)Request::post('url', '');
            $applyContact = (string)Request::post('contact', '');
            Notification::notifyAdmins(
                'friend_link',
                '有新的友情链接申请：' . mb_substr($applyName, 0, 20),
                mb_substr($applyName, 0, 30) . '（' . mb_substr($applyUrl, 0, 60) . '）申请加入友情链接，联系方式：'
                . mb_substr($applyContact, 0, 40) . '。点击前往后台审核。',
                admin_url('friend-links'),
                (int)($user['id'] ?? 0)
            );
        } catch (\Throwable $e) {
            // 通知失败不影响申请提交
        }
        if (!Request::isAjax()) {
            Session::flash('success', $msg);
            \redirect('friend-links');
        }
        $this->success(null, $msg);
    }
}
