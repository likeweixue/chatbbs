<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Core\Upload;
use App\Models\Attachment;
use App\Models\Currency;

class AttachmentController extends BaseController
{
    /**
     * 附件下载（走权限校验，私人空间不直接暴露 URL）
     */
    public function download(int $id): void
    {
        $att = Attachment::find($id);
        if (!$att) {
            http_response_code(404);
            echo '附件不存在';
            exit;
        }
        $user = $this->user();
        $isAdmin = Auth::isAdmin();

        // 私人空间：仅本人与管理员
        if ((string)$att['space'] === 'private'
            && (!$user || ((int)$att['user_id'] !== (int)$user['id'] && !$isAdmin))) {
            http_response_code(403);
            echo '无权访问该文件';
            exit;
        }

        [$ok, $msg, $need] = Attachment::canDownload($att, $user);
        if (!$ok) {
            if (($need ?? '') === 'pay' && Request::isAjax()) {
                Response::fail($msg, ['pay' => true, 'fee' => (float)$att['fee'], 'id' => $id]);
            }
            if (($need ?? '') === 'pay' && $user) {
                \redirect('attachment/' . $id . '/buy');
            }
            http_response_code(403);
            echo h((string)$msg);
            exit;
        }

        $file = Upload::filePath((string)$att['space'], (string)$att['path']);
        if (!is_file($file)) {
            http_response_code(404);
            echo '文件已被清理';
            exit;
        }
        Attachment::recordDownload($id, (int)($user['id'] ?? 0), (float)$att['fee'] > 0 ? (float)$att['fee'] : 0);
        if ($att['space'] === 'private') {
            Logger::admin('下载私人附件', '#' . $id . ' ' . $att['name']);
        }
        Response::download($file, (string)$att['name']);
    }

    /**
     * 图片扩展名 → 安全 MIME（上传时客户端给的 type 不可信，不能直接下发）
     */
    private const IMAGE_MIME = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'bmp' => 'image/bmp',
        'ico' => 'image/x-icon',
    ];

    /**
     * 可在线预览的文本类扩展名
     */
    private const TEXT_PREVIEW_EXT = [
        'txt', 'md', 'markdown', 'log', 'json', 'csv', 'tsv', 'xml', 'yml', 'yaml',
        'ini', 'conf', 'cfg', 'sh', 'bash', 'bat', 'cmd', 'ps1', 'sql', 'js', 'ts',
        'css', 'scss', 'less', 'html', 'htm', 'php', 'py', 'rb', 'go', 'rs', 'java',
        'c', 'h', 'cpp', 'hpp', 'cs', 'jsx', 'tsx', 'vue', 'svelte', 'env', 'properties',
        'toml', 'rst', 'tex', 'diff', 'patch', 'srt', 'vtt', 'gitignore',
    ];

    /**
     * 附件预览：图片 / PDF / 文本，其余格式提示下载
     * 走权限校验，私人空间不暴露静态地址
     */
    public function preview(int $id): void
    {
        $att = Attachment::find($id);
        if (!$att) {
            http_response_code(404);
            echo '附件不存在';
            exit;
        }
        $user = $this->user();
        $isAdmin = Auth::isAdmin();
        $isOwner = $user && (int)$att['user_id'] === (int)$user['id'];

        // 私人空间：仅本人与管理员
        if ((string)$att['space'] === 'private' && !$isOwner && !$isAdmin) {
            http_response_code(403);
            echo '无权访问该文件';
            exit;
        }
        // 付费 / 用户组 / 登录限制与下载一致（预览不计入下载次数）
        if (!$isOwner && !$isAdmin) {
            if ((float)$att['fee'] > 0) {
                http_response_code(403);
                echo '该附件为付费内容，购买后方可查看';
                exit;
            }
            $rule = (string)($att['download_rule'] ?? 'free');
            if ($rule === 'login' && !$user) {
                http_response_code(403);
                echo '请登录后查看';
                exit;
            }
            if ($rule === 'group') {
                $groups = array_filter(array_map('intval', explode(',', (string)($att['download_groups'] ?? ''))));
                if ($groups && (!$user || !in_array((int)$user['group_id'], $groups, true))) {
                    http_response_code(403);
                    echo '当前用户组无权查看';
                    exit;
                }
            }
        }

        $file = Upload::filePath((string)$att['space'], (string)$att['path']);
        if (!is_file($file)) {
            http_response_code(404);
            echo '文件已被清理';
            exit;
        }

        $ext = strtolower((string)($att['ext'] ?? ''));
        $name = (string)($att['name'] ?? 'attachment');
        $size = (int)filesize($file);
        $disposition = 'inline; filename="' . str_replace(['"', "\r", "\n"], '', $name) . '"'
            . "; filename*=UTF-8''" . rawurlencode($name);

        // 图片
        if ((int)$att['is_image'] === 1) {
            $type = self::IMAGE_MIME[$ext] ?? '';
            if ($type === '') {
                $detected = function_exists('mime_content_type') ? (string)@mime_content_type($file) : '';
                // svg 可执行脚本，不做内联预览
                $type = ($detected !== '' && str_starts_with($detected, 'image/') && $detected !== 'image/svg+xml')
                    ? $detected : 'application/octet-stream';
            }
            header('Content-Type: ' . $type);
            header('Content-Length: ' . (string)$size);
            header('Content-Disposition: ' . $disposition);
            header('Cache-Control: private, max-age=86400');
            header('X-Content-Type-Options: nosniff');
            readfile($file);
            exit;
        }

        // PDF：交给浏览器内置阅读器
        if ($ext === 'pdf') {
            header('Content-Type: application/pdf');
            header('Content-Length: ' . (string)$size);
            header('Content-Disposition: ' . $disposition);
            header('Cache-Control: private, max-age=3600');
            header('X-Content-Type-Options: nosniff');
            readfile($file);
            exit;
        }

        // 文本类：直接输出内容（限制体积，超出截断）
        if (in_array($ext, self::TEXT_PREVIEW_EXT, true)) {
            $max = 512 * 1024;
            $content = $size > $max
                ? (string)file_get_contents($file, false, null, 0, $max)
                : (string)file_get_contents($file);
            if (str_contains($content, "\0")) {
                http_response_code(415);
                echo '该文件为二进制内容，无法在线预览';
                exit;
            }
            // 非 UTF-8 文本（常见 GBK）转码，避免中文乱码
            if (!mb_check_encoding($content, 'UTF-8')) {
                $converted = @mb_convert_encoding($content, 'UTF-8', 'GB18030');
                if (is_string($converted) && $converted !== '') {
                    $content = $converted;
                }
            }
            if ($size > $max) {
                $content .= "\n\n……（文件较大，仅显示前 512KB）";
            }
            header('Content-Type: text/plain; charset=UTF-8');
            header('Cache-Control: private, max-age=3600');
            header('X-Content-Type-Options: nosniff');
            echo $content;
            exit;
        }

        http_response_code(415);
        echo '该格式不支持在线预览，请下载后查看';
        exit;
    }

    /**
     * 付费附件购买页
     */
    public function buyForm(int $id): string
    {
        $this->requireLogin();
        $att = Attachment::find($id);
        if (!$att) {
            \App\Core\Router::notFound();
            exit;
        }
        $user = $this->user();
        $paid = \App\Core\Database::value(
            'SELECT id FROM ' . \App\Core\Database::table('attachment_downloads')
            . ' WHERE attachment_id = ? AND user_id = ? AND paid > 0',
            [$id, $user['id']]
        );
        return $this->render('attachment/buy', [
            'title' => '购买附件',
            'att' => $att,
            'paid' => (bool)$paid,
            'balance' => Currency::balance((int)$user['id']),
        ]);
    }

    public function buy(int $id): void
    {
        $this->requireLogin();
        $att = Attachment::find($id);
        if (!$att) {
            $this->fail('附件不存在');
        }
        $fee = (float)$att['fee'];
        if ($fee <= 0) {
            $this->fail('该附件免费');
        }
        $uid = $this->userId();
        if (Currency::balance($uid) < $fee) {
            $this->fail('余额不足');
        }
        Currency::change($uid, -$fee, 'buy', '购买附件：' . $att['name'], $id);
        // 支付分成给作者
        Currency::change((int)$att['user_id'], $fee * 0.9, 'other', '附件售出：' . $att['name'], $id);
        Attachment::recordDownload($id, $uid, $fee);
        // 通知上传者：付费附件售出
        \App\Models\Notification::safe(
            (int)$att['user_id'],
            'purchase',
            '你的附件被购买',
            '「' . mb_substr((string)$att['name'], 0, 50) . '」被购买，收入 ' . money($fee * 0.9),
            url('attachment/' . $id . '/buy'),
            $uid
        );
        $this->success(['url' => url('attachment/' . $id . '/download')], '购买成功');
    }

    /**
     * 附件库浏览页（共享空间）
     */
    public function library(): string
    {
        $page = max(1, Request::int('page', 1));
        $result = Attachment::list(0, 'shared', $page, 24, (string)Request::get('kw', ''));
        return $this->render('attachment/library', [
            'title' => '附件库',
            'items' => $result['items'],
            'total' => $result['total'],
            'pager' => \App\Core\View::paginate($result['total'], 24, $page, url('attachments')),
        ]);
    }
}
