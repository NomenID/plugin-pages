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
use Nomen\Src\NomenCode;
use Nomen\Src\Response;
use Nomen\Src\Session;

class Controller
{
    private static bool $noindexActive = false;

    public static function index(): void
    {
        Store::ensureMainPage();

        $main = Store::find(Store::MAIN_PAGE_SLUG, Settings::canEdit());
        if ($main !== null) {
            if (self::wantsRaw()) {
                self::raw($main);
                return;
            }
            self::display($main);
            return;
        }

        $canEdit = Settings::canEdit();
        $base = Plugin::basePath();

        self::render('index', [
            'groups' => Store::indexGroups($canEdit),
            'nav' => Store::nav(),
            'base' => $base,
            'isAdmin' => Settings::isAdmin(),
            'canEdit' => $canEdit,
            'allPagesUrl' => '/special/pages/allpages',
            'notice' => Session::getFlash('pages_success'),
        ], t('Docs'));
    }

    public static function show(string $slug): void
    {
        $path = trim(rawurldecode($slug), '/');
        if ($path === '') {
            self::index();
            return;
        }

        $canEdit = Settings::canEdit();
        $canonical = Store::makeSlug($path);
        if ($canonical !== '' && $canonical !== $path && Store::find($canonical, $canEdit) !== null) {
            $query = (string)($_SERVER['QUERY_STRING'] ?? '');
            Response::redirect(Plugin::basePath() . '/' . $canonical . ($query !== '' ? '?' . $query : ''), 301);
            return;
        }

        $page = Store::find($path, $canEdit);

        if ($page === null) {
            // 目录地址：先认 <目录>/index，再回退到目录第一条
            $page = Store::find($path . '/index', $canEdit);
            if ($page === null) {
                $first = Store::firstInDirectory($path, $canEdit);
                if ($first !== null && $first !== $path) {
                    Response::redirect(Plugin::basePath() . '/' . $first);
                    return;
                }
                self::notFound($path, true);
                return;
            }
        }

        if (self::wantsRaw()) {
            self::raw($page);
            return;
        }

        self::display($page);
    }

    private static function wantsRaw(): bool
    {
        return (string)($_GET['view'] ?? '') === 'nomenpagesraw';
    }

    /** 源代码视图：不渲染，按 text/plain 原样输出；草稿只有能编辑的人拿得到 */
    private static function raw(array $page): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');

        echo (string)($page['body'] ?? '');
        exit;
    }

    /**
     * 挂载点下没有命中的地址（主要是 HEAD 请求）也交给这里：有 404 页面就用它，
     * 没有就用带文档外壳的缺页视图。挂载点之外属于站点自己的地址空间，
     * 一律不接管，让核心返回它自己的 404。接口和静态资源同样留给核心。
     */
    public static function siteNotFound(string $method, string $path): ?bool
    {
        if (!in_array(strtoupper($method), ['GET', 'HEAD'], true)) {
            return null;
        }

        $path = '/' . trim($path, '/');
        $base = Plugin::basePath();
        if ($path !== $base && !str_starts_with($path, $base . '/')) {
            return null;
        }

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

    public static function metaRobots(array $directives, string $layout = 'default', string $path = ''): array
    {
        if (self::$noindexActive) {
            $directives[] = 'noindex';
            $directives = array_values(array_unique(array_filter(array_map(
                static fn($directive): string => strtolower(trim((string)$directive)),
                $directives
            ))));
        }

        return $directives;
    }

    public static function chunk(string $slug): void
    {
        $path = trim(rawurldecode($slug), '/');
        $page = Store::find($path, Settings::canEdit());
        if ($page === null) {
            Response::json(['error' => 'not_found'], 404);
            return;
        }

        $index = $_GET['chunk'] ?? null;
        if (!is_string($index) || preg_match('/^\d+$/', $index) !== 1) {
            Response::json(['error' => 'bad_request'], 400);
            return;
        }
        $index = (int)$index;

        $extracted = IndexPolicy::extract((string)$page['body']);
        $parsed = NomenCode::parse($extracted['body'], ['slug' => (string)$page['slug']]);
        $doc = self::prepareArticle($page, $extracted['body'], $extracted['magic'], $parsed, Settings::canEdit(), false, '');
        $chunks = Chunks::split($doc['article']);
        if (!isset($chunks[$index])) {
            Response::json(['error' => 'not_found'], 404);
            return;
        }

        header('Cache-Control: private, no-store');
        Response::json([
            'html' => $chunks[$index],
            'next' => isset($chunks[$index + 1]) ? $index + 1 : null,
        ]);
    }

    private static function display(array $page, bool $isNotFound = false, string $missingPath = ''): void
    {
        if ($isNotFound) {
            http_response_code(404);
            $page['updated_at'] = '';
        }

        $canEdit = Settings::canEdit();
        $canDelete = Settings::canDelete();
        $canViewHistory = Settings::canViewHistory();
        $pages = Store::all($canEdit);
        $nav = Store::nav();

        $extracted = IndexPolicy::extract((string)$page['body']);
        $parsed = NomenCode::parse($extracted['body'], ['slug' => (string)$page['slug']]);
        $redirect = NomenCode::redirect($parsed);
        if ($redirect !== null) {
            $target = $redirect['target'];
            $status = $redirect['status'];
            if (self::safeRedirect($target)) {
                self::logRedirect((string)$page['slug'], $target);
                Response::redirect($target, $status);
                return;
            }
            error_log('[pages] ' . $page['slug'] . ' 的 redirect 目标不合法：' . $target);
        }

        $doc = self::prepareArticle($page, $extracted['body'], $extracted['magic'], $parsed, $canEdit, $isNotFound, $missingPath);
        self::$noindexActive = $doc['noindex'];

        $isMain = (string)$page['slug'] === Store::MAIN_PAGE_SLUG;
        $base = Plugin::basePath();
        $chunks = Chunks::split($doc['article']);
        $chunked = count($chunks) > 1;

        self::render('page', [
            'page' => $page,
            'pages' => $pages,
            'nav' => $nav,
            'base' => $base,
            'isAdmin' => Settings::isAdmin(),
            'canEdit' => $canEdit,
            'canDelete' => $canDelete,
            'canViewHistory' => $canViewHistory,
            'article' => $chunked ? $chunks[0] : $doc['article'],
            'chunked' => $chunked,
            'chunkUrl' => $chunked ? $base . '/-/chunk/' . $page['slug'] : '',
            'chunkNext' => $chunked ? 1 : null,
            'toc' => $doc['toc'],
            'panes' => self::hiddenPanes(),
            'crumbs' => $isMain ? [['label' => t('Docs'), 'href' => $base]] : Nav::crumbs($page, $base),
            'pager' => $isNotFound || $isMain
                ? ['prev' => null, 'next' => null]
                : Nav::pager($nav, (string)$page['slug'], $pages),
            'notice' => Session::getFlash('pages_success'),
        ], (string)$page['title']);
    }

    /**
     * @param array{text?: string, directives?: array} $parsed
     * @return array{article: string, toc: array, noindex: bool}
     */
    private static function prepareArticle(
        array $page,
        string $source,
        ?string $magic,
        array $parsed,
        bool $canEdit,
        bool $isNotFound,
        string $missingPath
    ): array {
        $toc = [];
        $text = self::pagesDirectiveText((string)($parsed['text'] ?? $source), $parsed);
        $isNomenCode = Format::isNomenCode($source, $parsed);
        if ($isNomenCode) {
            $article = NomenCode::render($text, ['slug' => (string)$page['slug']]);
            $toc = method_exists(NomenCode::class, 'outline')
                ? NomenCode::outline($text, ['slug' => (string)$page['slug']])
                : [];
        } else {
            $article = Markdown::renderDocument($text, $toc);
        }
        $article = self::replacePagesDirective($article, $canEdit);

        if ($isNotFound && $missingPath !== '' && $canEdit) {
            $article .= '<p><a href="' . htmlspecialchars(Plugin::basePath() . '/new?slug=' . rawurlencode(trim($missingPath, '/'))) . '">'
                . t('Create this page') . '</a></p>';
        }

        return [
            'article' => $article,
            'toc' => $toc,
            'noindex' => IndexPolicy::resolve($page, $magic, $isNotFound, $isNomenCode ? 'nomencode' : 'markdown'),
        ];
    }

    private const PAGES_TOKEN = 'NOMENPAGESLISTTOKEN';

    /** @param array{text?: string, directives?: array} $parsed */
    private static function pagesDirectiveText(string $text, array $parsed): string
    {
        $hasDirective = false;
        foreach ((array)($parsed['directives'] ?? []) as $directive) {
            if (is_array($directive) && (string)($directive['name'] ?? '') === 'pages') {
                $hasDirective = true;
                break;
            }
        }

        if (!$hasDirective) {
            return $text;
        }

        $rows = explode("\n", $text);
        $inFence = false;
        $inOffnomen = false;

        foreach ($rows as $index => $line) {
            $trimmed = trim($line);

            if ($inFence) {
                if (preg_match('/^(```|~~~)/', $trimmed)) {
                    $inFence = false;
                }
                continue;
            }
            if (!$inOffnomen && preg_match('/^(```|~~~)/', $trimmed)) {
                $inFence = true;
                continue;
            }
            if (!$inOffnomen && str_contains($line, '<offnomen')) {
                $inOffnomen = true;
            }
            if ($inOffnomen) {
                if (str_contains($line, '</offnomen>')) {
                    $inOffnomen = false;
                }
                continue;
            }
            // 四格缩进是代码块，NomenCode 不当指令
            if (preg_match('/^( {4}|\t)/', $line)) {
                continue;
            }
            if (preg_match('/^@pages(?:\s*\||\s*$)/i', $trimmed)) {
                $rows[$index] = self::PAGES_TOKEN;
            }
        }

        return implode("\n", $rows);
    }

    private static function replacePagesDirective(string $html, bool $canEdit): string
    {
        if (!str_contains($html, self::PAGES_TOKEN)) {
            return $html;
        }

        return str_replace(
            ['<p>' . self::PAGES_TOKEN . '</p>', self::PAGES_TOKEN],
            self::pagesList($canEdit),
            $html
        );
    }

    private static function pagesList(bool $canEdit): string
    {
        $groups = Store::indexGroups($canEdit);
        if ($groups === []) {
            return '<p class="docs-empty">' . t('No pages yet.') . '</p>';
        }

        $base = Plugin::basePath();
        $html = '<ul class="docs-list">';
        foreach ($groups as $item) {
            $html .= '<li>'
                . '<a class="docs-list__title" href="' . htmlspecialchars($base . '/' . $item['href']) . '">'
                . htmlspecialchars((string)$item['title']) . '</a>';
            if ($item['type'] === 'dir') {
                $html .= ' <span class="docs-list__count">(' . (int)$item['count'] . ')</span>';
            }
            if ((int)$item['status'] === 0) {
                $html .= ' <span class="docs-badge">' . t('Draft') . '</span>';
            }
            if ((string)$item['summary'] !== '') {
                $html .= '<span class="docs-list__summary">' . htmlspecialchars((string)$item['summary']) . '</span>';
            }
            $html .= '</li>';
        }

        return $html . '</ul>';
    }

    private static function renderMissing(string $path, bool $docsPath): void
    {
        http_response_code(404);
        self::$noindexActive = true;

        $path = trim($path, '/');
        $base = Plugin::basePath();
        $canEdit = Settings::canEdit();

        $article = '<p>' . t('The page you are looking for does not exist.') . '</p>';
        if ($path !== '') {
            $article .= '<p><code>' . htmlspecialchars(mb_substr($path, 0, 200)) . '</code></p>';
        }
        $article .= '<p><a href="' . htmlspecialchars($base) . '">' . t('All docs') . '</a></p>';
        if ($canEdit && $docsPath && $path !== '') {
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
            'canEdit' => false,
            'canDelete' => false,
            'canViewHistory' => false,
            'article' => $article,
            'chunked' => false,
            'chunkUrl' => '',
            'chunkNext' => null,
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

        $before = Store::manualNav();
        Store::saveNav($items);

        ActivityLog::record([
            'action'      => 'pages.nav',
            'category'    => ActivityLog::CAT_PAGES,
            'target_type' => 'pages',
            'target_id'   => 'nav',
            'target_name' => 'docs navigation',
            'summary'     => '更新文档导航（' . count($before) . ' → ' . count(Store::manualNav()) . ' 项）',
        ]);

        Session::flash('pages_success', t('Navigation saved'));
        Response::redirect('/admin/content?tab=nav');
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
        self::requireEditor();

        $slug = $_GET['slug'] ?? '';
        $editor = \Nomen\Src\NomenCode\Editor::available();

        self::form([
            'id' => 0,
            'slug' => is_string($slug) ? Store::makeSlug($slug) : '',
            'title' => '',
            'summary' => '',
            'body' => $editor ? "@nomencode\n\n" : '',
            'status' => 1,
            'sort_order' => 0,
            'updated_at' => '',
        ], true, null);
    }

    public static function store(): void
    {
        self::requireCsrf();
        self::requireEditor();

        [$data, $error] = self::input();
        if ($error === null && Store::slugExists($data['slug'])) {
            $error = t('That address is already taken');
        }

        if ($error !== null) {
            http_response_code(422);
            self::form($data, true, $error);
            return;
        }

        $result = Content::save(null, $data, (int)Session::get('user_id'), self::post('note'));

        Session::flash(
            'pages_success',
            $result['status'] === 'pending' ? t('Saved for review') : t('Page created')
        );
        Response::redirect(self::afterSaveUrl($data['slug'], $result['status'] === 'pending'));
    }

    public static function edit(string $slug): void
    {
        self::requireEditor();
        $slug = rawurldecode($slug);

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
        self::requireEditor();
        $slug = rawurldecode($slug);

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

        $result = Content::save($page, $data, (int)Session::get('user_id'), self::post('note'));

        Session::flash(
            'pages_success',
            $result['status'] === 'pending' ? t('Saved for review') : t('Page saved')
        );
        Response::redirect(self::afterSaveUrl($data['slug'], $result['status'] === 'pending'));
    }

    public static function destroy(string $slug): void
    {
        self::requireCsrf();
        self::requireDeleter();
        $slug = rawurldecode($slug);

        $page = Store::find($slug, true);
        if ($page === null) {
            Response::error(404);
            return;
        }

        Content::delete($page, (int)Session::get('user_id'), self::post('note'));

        Session::flash('pages_success', t('Page deleted'));
        Response::redirect(($_POST['_return'] ?? '') === 'admin' ? '/admin/content?tab=all' : Plugin::basePath());
    }

    /** 后台待审队列的批准 / 拒绝 */
    public static function review(string $rev): void
    {
        self::requireCsrf();
        if (!Settings::isAdmin()) {
            Response::error(403);
            return;
        }

        $id = (int)$rev;
        $decision = self::post('decision');
        $adminId = (int)Session::get('user_id');
        $ok = $decision === 'reject'
            ? Content::reject($id, $adminId)
            : Content::approve($id, $adminId);

        Session::flash(
            'pages_success',
            $ok
                ? ($decision === 'reject' ? t('Change rejected') : t('Change approved'))
                : t('That change is no longer pending')
        );
        Response::redirect('/admin/content?tab=pending');
    }

    /** 后台导航编辑器和编辑器链接选择器用：按标题 / 地址找页面，最多 20 条 */
    public static function search(): void
    {
        self::requireEditor();

        $query = trim((string)($_GET['q'] ?? ''));
        $items = array_map(static fn(array $page): array => [
            'slug' => (string)$page['slug'],
            'title' => (string)$page['title'],
        ], Store::search($query, true, 20));

        Response::json(['pages' => $items]);
    }

    public static function history(string $slug): void
    {
        if (!Settings::canViewHistory()) {
            Response::error(404);
            return;
        }

        $slug = rawurldecode($slug);
        $page = Store::find($slug, true);
        if ($page === null || ((int)$page['status'] !== 1 && !Settings::canEdit())) {
            Response::error(404);
            return;
        }

        $canEdit = Settings::canEdit();
        $revisions = Store::revisions((int)$page['id']);
        if (!$canEdit) {
            $revisions = array_values(array_filter(
                $revisions,
                static fn(array $row): bool => (string)$row['review_status'] === 'approved'
            ));
        }

        self::render('history', [
            'page' => $page,
            'revisions' => $revisions,
            'currentId' => Store::latestRevisionId((int)$page['id']),
            'isAdmin' => Settings::isAdmin(),
            'base' => Plugin::basePath(),
            'canEdit' => $canEdit,
            'canDeleteHistory' => Settings::canDeleteHistory(),
            'notice' => Session::getFlash('pages_success'),
        ], t('Page history'));
    }

    public static function revision(string $slug, string $rev): void
    {
        if (!Settings::canViewHistory()) {
            Response::error(404);
            return;
        }

        $slug = rawurldecode($slug);
        $page = Store::find($slug, true);
        if ($page === null || ((int)$page['status'] !== 1 && !Settings::canEdit())) {
            Response::error(404);
            return;
        }

        $canEdit = Settings::canEdit();
        $revision = Store::revision((int)$rev);
        if ($revision === null || (int)$revision['page_id'] !== (int)$page['id']) {
            Response::error(404);
            return;
        }
        if (!$canEdit && (string)$revision['review_status'] !== 'approved') {
            Response::error(404);
            return;
        }

        $baseRevision = (int)($revision['base_revision_id'] ?? 0) > 0
            ? Store::revision((int)$revision['base_revision_id'])
            : null;

        self::render('revision', [
            'page' => $page,
            'revision' => $revision,
            'baseRevision' => $baseRevision,
            'diff' => Diff::lines((string)($baseRevision['body'] ?? ''), (string)$revision['body']),
            'stat' => Diff::stat((string)($baseRevision['body'] ?? ''), (string)$revision['body']),
            'isCurrent' => (int)$revision['id'] === Store::latestRevisionId((int)$page['id']),
            'base' => Plugin::basePath(),
            'canEdit' => Settings::canEdit(),
            'canDeleteHistory' => Settings::canDeleteHistory(),
            'notice' => Session::getFlash('pages_success'),
        ], t('Version {:id}', ['id' => (int)$revision['id']]));
    }

    public static function restore(string $slug, string $rev): void
    {
        self::requireCsrf();
        self::requireEditor();
        $slug = rawurldecode($slug);

        $page = Store::find($slug, true);
        $revision = Store::revision((int)$rev);
        if ($page === null || $revision === null || (int)$revision['page_id'] !== (int)$page['id']) {
            Response::error(404);
            return;
        }

        $result = Content::restore((int)$rev, (int)Session::get('user_id'), self::post('note'));

        Session::flash(
            'pages_success',
            $result['status'] === 'pending' ? t('Saved for review') : t('Version restored')
        );
        Response::redirect(Plugin::basePath() . '/' . $page['slug'] . '/history');
    }

    public static function destroyRevision(string $slug, string $rev): void
    {
        self::requireCsrf();
        self::requireHistoryDeleter();
        $slug = rawurldecode($slug);

        $page = Store::find($slug, true);
        $revision = Store::revision((int)$rev);
        if ($page === null || $revision === null || (int)$revision['page_id'] !== (int)$page['id']) {
            Response::error(404);
            return;
        }

        Store::deleteRevision((int)$rev);

        ActivityLog::record([
            'action'      => 'pages.history.delete',
            'category'    => ActivityLog::CAT_PAGES,
            'target_type' => 'page',
            'target_id'   => (string)$page['id'],
            'target_name' => (string)$page['slug'],
            'summary'     => '删除页面「' . $page['title'] . '」的历史版本 #' . (int)$rev,
        ]);

        Session::flash('pages_success', t('Version deleted'));
        Response::redirect(Plugin::basePath() . '/' . $page['slug'] . '/history');
    }

    public static function clearHistory(string $slug): void
    {
        self::requireCsrf();
        self::requireHistoryDeleter();
        $slug = rawurldecode($slug);

        $page = Store::find($slug, true);
        if ($page === null) {
            Response::error(404);
            return;
        }

        $count = Store::clearRevisions((int)$page['id']);

        ActivityLog::record([
            'action'      => 'pages.history.clear',
            'category'    => ActivityLog::CAT_PAGES,
            'target_type' => 'page',
            'target_id'   => (string)$page['id'],
            'target_name' => (string)$page['slug'],
            'summary'     => '清空页面「' . $page['title'] . '」的历史（' . $count . ' 条）',
        ]);

        Session::flash('pages_success', t('History cleared'));
        Response::redirect(Plugin::basePath() . '/' . $page['slug'] . '/history');
    }

    private static function afterSaveUrl(string $slug, bool $pending = false): string
    {
        if (($_POST['_return'] ?? '') === 'admin' && !$pending) {
            return '/admin/content?tab=all';
        }

        return Plugin::basePath() . '/' . $slug;
    }

    private static function requireEditor(): void
    {
        if (Settings::canEdit()) {
            return;
        }

        if (!Session::get('user_id')) {
            Response::redirect('/login?redirect_to=' . urlencode((string)($_SERVER['REQUEST_URI'] ?? '/')));
            return;
        }

        Response::error(403);
    }

    private static function requireDeleter(): void
    {
        if (Settings::canDelete()) {
            return;
        }

        Response::error(403);
    }

    private static function requireHistoryDeleter(): void
    {
        if (Settings::canDeleteHistory()) {
            return;
        }

        Response::error(403);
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

    public static function sitemap(): void
    {
        if (!Settings::sitemap()) {
            http_response_code(404);
            header('Cache-Control: no-store');
            return;
        }

        // 定时任务按 sitemap_interval 预生成；页面一变缓存键就换，不会继续用旧条目
        $key = Sitemap::cacheKey();
        $xml = Cache::get($key);
        if (!is_string($xml) || $xml === '') {
            $xml = Sitemap::xml();
            Cache::put($key, $xml, Settings::sitemapInterval());
        }
        $etag = '"' . md5($xml) . '"';

        header('Content-Type: application/xml; charset=utf-8');
        header('Cache-Control: public, max-age=' . min(3600, Settings::sitemapInterval()));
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
        $revisions = $isNew ? [] : Store::revisions((int)$page['id']);
        $pending = null;
        foreach ($revisions as $revision) {
            if ((string)$revision['review_status'] === 'pending') {
                $pending = $revision;
                break;
            }
        }

        $body = (string)($page['body'] ?? '');
        $isNomenCode = Format::isNomenCode($body);
        $editorAvailable = \Nomen\Src\NomenCode\Editor::available();
        $editorAttrs = '';
        $editorJs = '';
        $editorCss = '';
        if ($editorAvailable && $isNomenCode) {
            $editorAttrs = \Nomen\Src\NomenCode\Editor::attributes([
                'linkSearch' => [
                    'url'  => Plugin::basePath() . '/-/search',
                    'base' => Plugin::basePath() . '/',
                ],
                'startSource' => ($_GET['source'] ?? '') === '1',
            ]);
            $editorJs = \Nomen\Src\NomenCode\Editor::jsUrl();
            $editorCss = \Nomen\Src\NomenCode\Editor::cssUrl();
        }

        self::render('edit', [
            'page' => $page,
            'isNew' => $isNew,
            'error' => $error,
            'base' => Plugin::basePath(),
            'canDelete' => Settings::canDelete(),
            'historyUrl' => $isNew || !Settings::canViewHistory()
                ? ''
                : Plugin::basePath() . '/' . $page['slug'] . '/history',
            'pending' => $pending,
            'isNomenCode' => $isNomenCode,
            'editorAvailable' => $editorAvailable,
            'editorAttrs' => $editorAttrs,
            'editorJs' => $editorJs,
            'editorCss' => $editorCss,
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

    /** @return array{0: array, 1: string|null} */
    private static function input(): array
    {
        return Content::normalize([
            'title' => self::post('title'),
            'slug' => self::post('slug'),
            'summary' => self::post('summary'),
            'body' => self::post('body'),
            'status' => self::post('status', '1'),
            'sort_order' => self::post('sort_order', '0'),
        ]);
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

    public static function cssUrl(): string
    {
        $file = __DIR__ . '/../assets/pages.css';
        $v = is_file($file) ? substr(md5_file($file), 0, 8) : '0';

        return Plugin::basePath() . '/assets/pages?v=' . $v;
    }

    private static function jsUrl(): string
    {
        return Assets::url('site');
    }
}
