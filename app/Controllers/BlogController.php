<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Schema;
use App\Core\Settings;
use App\Models\Blog;
use App\Services\Content;

/**
 * 前台博客
 */
class BlogController extends BaseController
{
    public function index(): string
    {
        $categoryId = Request::int('category', 0);
        $latest = Blog::posts(5, $categoryId);
        $categories = Blog::categories();
        $counts = [];
        foreach (\App\Core\Database::fetchAll(
            'SELECT category_id, COUNT(*) AS c FROM ' . \App\Core\Database::table('blog_posts')
            . ' WHERE status = 1 GROUP BY category_id',
            []
        ) as $r) {
            $counts[(int)$r['category_id']] = (int)$r['c'];
        }
        foreach ($categories as &$c) {
            $c['count'] = $counts[(int)$c['id']] ?? 0;
        }
        unset($c);
        $tags = [];
        foreach (Blog::posts(500) as $p) {
            foreach (array_filter(array_map('trim', explode(',', (string)$p['tags']))) as $t) {
                $tags[$t] = ($tags[$t] ?? 0) + 1;
            }
        }
        arsort($tags);
        return $this->render('blog/index', [
            'title' => L('博客'),
            'latest' => $latest,
            'categories' => $categories,
            'tags' => $tags,
            'intro' => (string)Settings::get('blog_intro', ''),
            'category_id' => $categoryId,
        ]);
    }

    public function view(int $id): string
    {
        $post = Blog::find($id);
        if (!$post || (int)$post['status'] !== 1) {
            \App\Core\Router::notFound();
            exit;
        }
        Blog::view($id);
        $cat = null;
        if ((int)$post['category_id'] > 0) {
            $cat = \App\Core\Database::fetch('SELECT * FROM ' . \App\Core\Database::table('blog_categories') . ' WHERE id = ?', [(int)$post['category_id']]);
        }
        return $this->render('blog/view', [
            'title' => (string)$post['title'],
            'post' => $post,
            'category' => $cat,
        ]);
    }

    public function my(): string
    {
        $this->requireLogin();
        return $this->render('blog/my', [
            'title' => L('我的博客'),
            'posts' => Blog::posts(200, 0, (int)$this->userId()),
            'categories' => Blog::categories((int)$this->userId()),
        ]);
    }

    public function createForm(): string
    {
        $this->requireLogin();
        return $this->render('blog/create', [
            'title' => L('写文章'),
            'post' => null,
            'categories' => Blog::categories((int)$this->userId()),
        ]);
    }

    public function store(): void
    {
        $this->requireLogin();
        $title = trim((string)Request::post('title', ''));
        if ($title === '' || mb_strlen($title) > 200) {
            Request::captureInput();
            $this->back('标题不能为空且不超过 200 字');
        }
        [$html, $text, $md, $format] = self::readContent();
        if (self::isEmptyContent($html, $text)) {
            Request::captureInput();
            $this->back('内容不能为空');
        }
        $uid = (int)$this->userId();
        $user = $this->user();
        $catName = trim((string)Request::post('category', ''));
        $categoryId = $catName !== '' ? Blog::categoryId($uid, $catName) : 0;
        $slug = 'b' . substr(md5($title . microtime(true) . $uid), 0, 10);
        $data = [
            'user_id' => $uid,
            'username' => (string)($user['username'] ?? ''),
            'title' => mb_substr($title, 0, 200),
            'slug' => $slug,
            'content' => $html,
            'content_text' => mb_substr($text, 0, 5000),
            'content_format' => $format,
            'content_md' => $md,
            'category_id' => $categoryId,
            'tags' => mb_substr(trim((string)Request::post('tags', '')), 0, 255),
            'status' => 1,
        ];
        $id = Blog::create(Schema::onlyExisting('blog_posts', $data));
        \App\Core\Session::flash('success', '文章已发布');
        \redirect('blog/' . $id);
    }

    public function editForm(int $id): string
    {
        $this->requireLogin();
        $post = Blog::find($id);
        if (!$post) {
            \App\Core\Router::notFound();
            exit;
        }
        if (!$this->canManage($post)) {
            \App\Core\Session::flash('error', '无权编辑这篇文章');
            \redirect('blog/' . $id);
        }
        $catName = '';
        if ((int)$post['category_id'] > 0) {
            $cat = \App\Core\Database::fetch(
                'SELECT name FROM ' . \App\Core\Database::table('blog_categories') . ' WHERE id = ?',
                [(int)$post['category_id']]
            );
            $catName = (string)($cat['name'] ?? '');
        }
        return $this->render('blog/create', [
            'title' => L('编辑文章'),
            'post' => $post,
            'category_name' => $catName,
            'categories' => Blog::categories((int)$this->userId()),
        ]);
    }

    public function update(int $id): void
    {
        $this->requireLogin();
        $post = Blog::find($id);
        if (!$post) {
            \App\Core\Router::notFound();
            exit;
        }
        if (!$this->canManage($post)) {
            \App\Core\Session::flash('error', '无权编辑这篇文章');
            \redirect('blog/' . $id);
        }
        $title = trim((string)Request::post('title', ''));
        if ($title === '' || mb_strlen($title) > 200) {
            Request::captureInput();
            $this->back('标题不能为空且不超过 200 字');
        }
        [$html, $text, $md, $format] = self::readContent();
        if (self::isEmptyContent($html, $text)) {
            Request::captureInput();
            $this->back('内容不能为空');
        }
        $uid = (int)$post['user_id'];
        $catName = trim((string)Request::post('category', ''));
        $categoryId = $catName !== '' ? Blog::categoryId($uid, $catName) : 0;
        $data = [
            'title' => mb_substr($title, 0, 200),
            'content' => $html,
            'content_text' => mb_substr($text, 0, 5000),
            'content_format' => $format,
            'content_md' => $md,
            'category_id' => $categoryId,
            'tags' => mb_substr(trim((string)Request::post('tags', '')), 0, 255),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        Blog::update($id, Schema::onlyExisting('blog_posts', $data));
        \App\Core\Session::flash('success', '文章已更新');
        \redirect('blog/' . $id);
    }

    public function destroy(int $id): void
    {
        $this->requireLogin();
        $post = Blog::find($id);
        if (!$post) {
            $this->back('文章不存在');
        }
        if (!$this->canManage($post)) {
            \App\Core\Session::flash('error', '无权删除这篇文章');
            \redirect('blog/' . $id);
        }
        Blog::delete($id);
        \App\Core\Session::flash('success', '文章已删除');
        \redirect('blog/my');
    }

    /**
     * 当前登录用户是否可管理该文章（作者本人或管理员）
     */
    private function canManage(array $post): bool
    {
        $uid = (int)$this->userId();
        return $uid > 0 && ($uid === (int)($post['user_id'] ?? 0) || Auth::isAdmin());
    }

    /**
     * 正文是否为空（允许仅含图片 / 视频等媒体）
     */
    private static function isEmptyContent(string $html, string $text): bool
    {
        if (trim($html) === '') {
            return true;
        }
        if (trim($text) !== '') {
            return false;
        }
        return !preg_match('/<(img|video|audio|hr)\b/i', $html);
    }

    /**
     * 读取并解析正文（富文本 / Markdown），返回 [html, text, md, format]
     *
     * @return array{0:string,1:string,2:string,3:string}
     */
    private static function readContent(): array
    {
        $raw = (string)Request::post('content', '');
        $format = (string)Request::post('content_format', '') === 'markdown' ? 'markdown' : 'rich';
        [$html, $text, $md] = Content::process($raw, $format);
        return [$html, $text, $md, $format];
    }
}
