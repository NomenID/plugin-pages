<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-pages
 * Project: https://nomenid.org/w/plugin-pages
 */

namespace Nomen\Plugin\Pages;

use Nomen\Src\ActivityLog;
use Nomen\Src\Brand;
use Nomen\Src\Cache;
use Nomen\Src\Csrf;
use Nomen\Src\Hooks;
use Nomen\Src\NomenCode;
use Nomen\Src\Response;
use Nomen\Src\Router;
use Nomen\Src\Session;

class Controller
{
    public static function index(): void
    {
        $isAdmin = Router::isAdmin();
        $base = Plugin::basePath();

        self::render('index', [
            'groups' => Store::indexGroups($isAdmin),
            'nav' => Store::nav(),
            'base' => $base,
            'isAdmin' => $isAdmin,
            'notice' => Session::getFlash('pages_success'),
        ], t('Docs'));
    }

    public static function show(string $slug): void
    {
        $path = trim($slug, '/');
        if ($path === '') {
            self::index();
            return;
        }

        $isAdmin = Router::isAdmin();
        $page = Store::find($path, $isAdmin);

        if ($page === null) {
            // 目录地址：先认 <目录>/index，再回退到目录第一条
            $page = Store::find($path . '/index', $isAdmin);
            if ($page === null) {
                $first = Store::firstInDirectory($path, $isAdmin);
                if ($first !== null && $first !== $path) {
                    Response::redirect(Plugin::basePath() . '/' . $first);
                    return;
                }
                self::notFound($path, true);
                return;
            }
        }

        self::display($page);
    }

    /**
     * 站点其它没有命中的地址也交给这里：有 404 页面就用它，没有就用带文档外壳的缺页视图。
     * 接口和静态资源留给核心，别让 JSON 客户端收到一页 HTML。
     */
    public static function siteNotFound(string $method, string $path): ?bool
    {
        if (!in_array(strtoupper($method), ['GET', 'HEAD'], true)) {
            return null;
        }

        $path = '/' . trim($path, '/');
        if (preg_match('#\.[A-Za-z0-9]{1,8}$#', $path)) {
            return null;
        }

        foreach (['/api', '/nomen-api', '/bot-api', '/oidc', '/.well-known'] as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return null;
            }
        }

        self::notFound($path, false);

        return false;
    }

    private static function notFound(string $path, bool $docsPath): void
    {
        $page = Store::find(Store::NOT_FOUND_SLUG);
        if ($page !== null) {
            self::display($page, true, $docsPath ? $path : '');
            return;
        }

        self::renderMissing($path, $docsPath);
    }

    private static function display(array $page, bool $isNotFound = false, string $missingPath = ''): void
    {
        if ($isNotFound) {
            http_response_code(404);
            $page['updated_at'] = '';
        }

        $isAdmin = Router::isAdmin();
        $pages = Store::all($isAdmin);
        $nav = Store::nav();

        $parsed = NomenCode::parse((string)$page['body'], ['slug' => (string)$page['slug']]);
        $redirect = NomenCode::first($parsed, 'redirect');
        if ($redirect !== null) {
            $target = (string)($redirect['args']['target'] ?? $redirect['positional'][0] ?? '');
            $status = self::redirectStatus((string)($redirect['args']['way'] ?? ''));
            if (self::safeRedirect($target)) {
                self::logRedirect((string)$page['slug'], $target);
                Response::redirect($target, $status);
                return;
            }
            error_log('[pages] ' . $page['slug'] . ' 的 redirect 目标不合法：' . $target);
        }

        $toc = [];
        $article = Markdown::renderDocument((string)($parsed['text'] ?? $page['body']), $toc);

        if ($isNotFound && $missingPath !== '' && $isAdmin) {
            $article .= '<p><a href="' . htmlspecialchars(Plugin::basePath() . '/new?slug=' . rawurlencode(trim($missingPath, '/'))) . '">'
                . t('Create this page') . '</a></p>';
        }

        self::render('page', [
            'page' => $page,
            'pages' => $pages,
            'nav' => $nav,
            'base' => Plugin::basePath(),
            'isAdmin' => $isAdmin,
            'article' => $article,
            'toc' => $toc,
            'panes' => self::hiddenPanes(),
            'crumbs' => Nav::crumbs($page, Plugin::basePath()),
            'pager' => $isNotFound ? ['prev' => null, 'next' => null] : Nav::pager($nav, (string)$page['slug'], $pages),
            'notice' => Session::getFlash('pages_success'),
        ], (string)$page['title']);
    }

    private static function renderMissing(string $path, bool $docsPath): void
    {
        http_response_code(404);

        $path = trim($path, '/');
        $base = Plugin::basePath();
        $isAdmin = Router::isAdmin();

        $article = '<p>' . t('The page you are looking for does not exist.') . '</p>';
        if ($path !== '') {
            $article .= '<p><code>' . htmlspecialchars(mb_substr($path, 0, 200)) . '</code></p>';
        }
        $article .= '<p><a href="' . htmlspecialchars($base) . '">' . t('All docs') . '</a></p>';
        if ($isAdmin && $docsPath && $path !== '') {
            $article .= '<p><a href="' . htmlspecialchars($base . '/new?slug=' . rawurlencode($path)) . '">'
                . t('Create this page') . '</a></p>';
        }

        self::render('page', [
            'page' => [
                'id' => 0,
                'slug' => '',
                'title' => t('Page not found'),
                'summary' => '',
                'status' => 1,
                'sort_order' => 0,
                'updated_at' => '',
            ],
            'pages' => Store::all(),
            'nav' => Store::nav(),
            'base' => $base,
            'isAdmin' => false,
            'article' => $article,
            'toc' => [],
            'panes' => self::hiddenPanes(),
            'crumbs' => [['label' => t('Docs'), 'href' => $base]],
            'pager' => ['prev' => null, 'next' => null],
            'notice' => '',
        ], t('Page not found'));
    }

    /** 后台保存全站文档导航 */
    public static function saveNav(): void
    {
        self::requireCsrf();

        $items = [];
        $decoded = ($_POST['nav_js'] ?? '') === '1'
            ? json_decode((string)($_POST['items'] ?? ''), true)
            : null;
        if (is_array($decoded)) {
            $items = $decoded;
        } else {
            foreach (preg_split('/\R/u', (string)($_POST['items_text'] ?? '')) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#')) {
                    continue;
                }
                [$label, $href] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
                $items[] = ['label' => $label, 'href' => $href];
            }
        }

        $before = Store::nav();
        Store::saveNav($items);

        ActivityLog::record([
            'action'      => 'pages.nav',
            'category'    => ActivityLog::CAT_PAGES,
            'target_type' => 'pages',
            'target_id'   => 'nav',
            'target_name' => 'docs navigation',
            'summary'     => '更新文档导航（' . count($before) . ' → ' . count(Store::nav()) . ' 项）',
        ]);

        Session::flash('pages_success', t('Navigation saved'));
        Response::redirect('/admin/content?tab=nav');
    }

    private static function redirectStatus(string $way): int
    {
        $way = strtolower(trim($way));

        return in_array($way, ['temporary', '302'], true) ? 302 : 301;
    }

    private static function safeRedirect(string $target): bool
    {
        $target = trim($target);
        if ($target === '' || preg_match('/[\x00-\x1F\\\\]/', $target)) {
            return false;
        }

        if (str_starts_with($target, '//')) {
            return false;
        }

        if (str_starts_with($target, '/')) {
            return true;
        }

        if (preg_match('#^https?://#i', $target) !== 1) {
            return false;
        }

        $host = parse_url($target, PHP_URL_HOST);
        $site = parse_url((string)Brand::get('base_url'), PHP_URL_HOST);

        return is_string($host) && is_string($site) && $host !== '' && strcasecmp($host, $site) === 0;
    }

    private static function logRedirect(string $slug, string $target): void
    {
        $key = 'pages:redirect-log:' . md5($slug . '|' . $target);
        if (Cache::get($key) !== null) {
            return;
        }
        Cache::put($key, 1, 3600);

        ActivityLog::record([
            'action'      => 'pages.redirect',
            'category'    => ActivityLog::CAT_PAGES,
            'target_type' => 'page',
            'target_id'   => $slug,
            'target_name' => $slug,
            'summary'     => '重定向到 ' . $target,
        ]);
    }

    public static function create(): void
    {
        $slug = $_GET['slug'] ?? '';

        self::form([
            'id' => 0,
            'slug' => is_string($slug) ? Store::makeSlug($slug) : '',
            'title' => '',
            'summary' => '',
            'body' => '',
            'status' => 1,
            'sort_order' => 0,
        ], true, null);
    }

    public static function store(): void
    {
        self::requireCsrf();

        [$data, $error] = self::input();
        if ($error === null && Store::slugExists($data['slug'])) {
            $error = t('That address is already taken');
        }

        if ($error !== null) {
            http_response_code(422);
            self::form($data, true, $error);
            return;
        }

        $data = Hooks::filter('pages.content.before_save', $data, null, true);

        $pageId = Store::create($data, (int)Session::get('user_id'));

        Hooks::run('pages.content.saved', [$pageId, $data, true, (int)Session::get('user_id')]);

        ActivityLog::record([
            'action'      => 'pages.create',
            'category'    => ActivityLog::CAT_PAGES,
            'target_type' => 'page',
            'target_id'   => (string)$pageId,
            'target_name' => $data['slug'],
            'summary'     => '创建页面「' . $data['title'] . '」',
        ]);

        Session::flash('pages_success', t('Page created'));
        Response::redirect(self::afterSaveUrl($data['slug']));
    }

    public static function edit(string $slug): void
    {
        $page = Store::find($slug, true);
        if ($page === null) {
            Response::error(404);
            return;
        }

        self::form($page, false, null);
    }

    public static function update(string $slug): void
    {
        self::requireCsrf();

        $page = Store::find($slug, true);
        if ($page === null) {
            Response::error(404);
            return;
        }

        [$data, $error] = self::input();
        if ($error === null && Store::slugExists($data['slug'], (int)$page['id'])) {
            $error = t('That address is already taken');
        }

        if ($error !== null) {
            $data['id'] = $page['id'];
            $data['action_slug'] = $page['slug'];
            http_response_code(422);
            self::form($data, false, $error);
            return;
        }

        $data = Hooks::filter('pages.content.before_save', $data, $page, false);

        Store::update((int)$page['id'], $data, (int)Session::get('user_id'));

        Hooks::run('pages.content.saved', [(int)$page['id'], $data, false, (int)Session::get('user_id')]);

        $before = self::pageFields($page);
        ActivityLog::record([
            'action'      => 'pages.update',
            'category'    => ActivityLog::CAT_PAGES,
            'target_type' => 'page',
            'target_id'   => (string)$page['id'],
            'target_name' => $data['slug'],
            'summary'     => '编辑页面「' . $data['title'] . '」',
            'changes'     => ActivityLog::diff($before, self::pageFields($data), array_keys($before)),
        ]);

        Session::flash('pages_success', t('Page saved'));
        Response::redirect(self::afterSaveUrl($data['slug']));
    }

    public static function destroy(string $slug): void
    {
        self::requireCsrf();

        $page = Store::find($slug, true);
        if ($page === null) {
            Response::error(404);
            return;
        }

        Hooks::run('pages.content.deleted', [(int)$page['id'], $page, (int)Session::get('user_id')]);

        Store::delete((int)$page['id']);

        $before = self::pageFields($page);
        ActivityLog::record([
            'action'      => 'pages.delete',
            'category'    => ActivityLog::CAT_PAGES,
            'target_type' => 'page',
            'target_id'   => (string)$page['id'],
            'target_name' => (string)$page['slug'],
            'summary'     => '删除页面「' . $page['title'] . '」',
            'changes'     => ActivityLog::diff($before, [], array_keys($before)),
        ]);

        Session::flash('pages_success', t('Page deleted'));
        Response::redirect(($_POST['_return'] ?? '') === 'admin' ? '/admin/content?tab=all' : Plugin::basePath());
    }

    private static function afterSaveUrl(string $slug): string
    {
        return ($_POST['_return'] ?? '') === 'admin'
            ? '/admin/content?tab=all'
            : Plugin::basePath() . '/' . $slug;
    }

    public static function css(): void
    {
        $file = __DIR__ . '/../assets/pages.css';
        if (!is_file($file)) {
            Response::error(404);
            return;
        }

        header('Content-Type: text/css; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        readfile($file);
        exit;
    }

    public static function js(): void
    {
        $file = __DIR__ . '/../assets/pages.js';
        if (!is_file($file)) {
            Response::error(404);
            return;
        }

        header('Content-Type: text/javascript; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        readfile($file);
        exit;
    }

    public static function sitemap(): void
    {
        // 定时任务每 10 分钟预生成一份；没配 cron 的站就在请求里现算，顺手短缓存
        $xml = Cache::get('pages:sitemap');
        if (!is_string($xml) || $xml === '') {
            $xml = Sitemap::xml();
            Cache::put('pages:sitemap', $xml, 300);
        }
        $etag = '"' . md5($xml) . '"';

        header('Content-Type: application/xml; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        header('ETag: ' . $etag);

        $ifNoneMatch = trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
        // nginx 开了 gzip 会把 ETag 改成弱校验值（W/"..."），比较前先去掉前缀
        if (str_starts_with($ifNoneMatch, 'W/')) {
            $ifNoneMatch = substr($ifNoneMatch, 2);
        }
        if ($ifNoneMatch !== '' && $ifNoneMatch === $etag) {
            http_response_code(304);
            return;
        }

        echo $xml;
        exit;
    }

    private static function form(array $page, bool $isNew, ?string $error): void
    {
        self::render('edit', [
            'page' => $page,
            'isNew' => $isNew,
            'error' => $error,
            'base' => Plugin::basePath(),
        ], $isNew
            ? t('New page')
            : t('Edit: {:title}', ['title' => (string)($page['title'] ?? '')]));
    }

    private static function render(string $template, array $data, string $title): void
    {
        extract($data);
        ob_start();
        require __DIR__ . '/../templates/' . $template . '.php';
        $body = (string)ob_get_clean();

        Response::view('special', [
            'title' => $title,
            'hideTitle' => true,
            'pageClass' => 'special-page--docs',
            'body' => $body,
            'extraCss' => [self::cssUrl()],
            'extraJs' => self::jsUrl(),
        ]);
    }

    /** @return array<string, string> */
    private static function pageFields(array $page): array
    {
        return [
            'title'      => (string)($page['title'] ?? ''),
            'slug'       => (string)($page['slug'] ?? ''),
            'summary'    => (string)($page['summary'] ?? ''),
            'status'     => (int)($page['status'] ?? 0) === 1 ? '已发布' : '草稿',
            'sort_order' => (string)($page['sort_order'] ?? 0),
            'body'       => (string)($page['body'] ?? ''),
        ];
    }

    /** @return array{0: array, 1: string|null} */
    private static function input(): array
    {
        $title = trim(self::post('title'));
        $slug = Store::makeSlug(self::post('slug'));
        if ($slug === '') {
            $slug = Store::makeSlug($title);
        }

        $summary = trim(self::post('summary'));
        $body = self::post('body');
        $status = self::post('status', '1') === '0' ? 0 : 1;
        $sortOrder = (int)self::post('sort_order', '0');

        $data = [
            'slug' => $slug,
            'title' => mb_substr($title, 0, 255),
            'summary' => mb_substr($summary, 0, 500),
            'body' => $body,
            'status' => $status,
            'sort_order' => $sortOrder,
        ];

        if ($title === '') {
            return [$data, t('Title is required')];
        }
        if (!preg_match('#^[a-z0-9][a-z0-9/-]{0,99}$#', $slug)) {
            return [$data, t('The address may only use lowercase letters, digits, and hyphens')];
        }
        if (in_array($slug, ['new', 'assets', 'sitemap'], true)) {
            return [$data, t('That address is reserved')];
        }

        return [$data, null];
    }

    private static function post(string $key, string $default = ''): string
    {
        $value = $_POST[$key] ?? $default;

        return is_string($value) ? $value : $default;
    }

    private static function requireCsrf(): void
    {
        $token = $_POST['_csrf'] ?? null;
        if (!is_string($token) || !Csrf::validate($token)) {
            Response::error(400, t('Invalid request, try again'));
        }
    }

    /**
     * 侧栏折叠状态由页面脚本写进 cookie，这里读回来先渲染好，避免刷新时闪一下。
     *
     * @return array{nav: bool, toc: bool}
     */
    private static function hiddenPanes(): array
    {
        $raw = $_COOKIE['nomen_docs_panes'] ?? '';
        $raw = is_string($raw) ? $raw : '';
        $hidden = explode('-', $raw);

        return [
            'nav' => in_array('nav', $hidden, true),
            'toc' => in_array('toc', $hidden, true),
        ];
    }

    private static function cssUrl(): string
    {
        $file = __DIR__ . '/../assets/pages.css';
        $v = is_file($file) ? substr(md5_file($file), 0, 8) : '0';

        return Plugin::basePath() . '/assets/pages?v=' . $v;
    }

    private static function jsUrl(): string
    {
        $file = __DIR__ . '/../assets/pages.js';
        $v = is_file($file) ? substr(md5_file($file), 0, 8) : '0';

        return Plugin::basePath() . '/assets/pages-js?v=' . $v;
    }
}
