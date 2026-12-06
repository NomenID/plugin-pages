<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-pages
 * Project: https://nomenid.org/w/plugin-pages
 */

namespace Nomen\Plugin\Pages;

use Nomen\Src\Admin as AdminRegistry;
use Nomen\Src\Csrf;
use Nomen\Src\Hooks;
use Nomen\Src\Session;

class Admin
{
    public static function register(): void
    {
        AdminRegistry::page('content', [
            'title'       => 'Content',
            'description' => 'Site documentation pages: find, edit, review and organize.',
            'menu'        => 'Content',
            'group'       => 'Content',
            'order'       => 15,
            'tabs'        => [
                ['id' => 'all', 'label' => 'Pages', 'handler' => static fn(): string => self::renderTab('all')],
                ['id' => 'drafts', 'label' => 'Drafts', 'handler' => static fn(): string => self::renderTab('drafts')],
                ['id' => 'pending', 'label' => 'Pending changes', 'handler' => static fn(): string => self::renderTab('pending')],
                ['id' => 'nav', 'label' => 'Navigation', 'handler' => static fn(): string => self::renderNav()],
            ],
        ]);
    }

    private static function renderTab(string $tab): string
    {
        $edit = isset($_GET['edit']) ? (string)$_GET['edit'] : '';
        if ($edit === 'new') {
            $slug = $_GET['slug'] ?? '';
            return self::renderEditor([
                'id' => 0,
                'slug' => is_string($slug) ? Store::makeSlug($slug) : '',
                'title' => '',
                'summary' => '',
                'body' => '',
                'status' => 1,
                'sort_order' => 0,
                'updated_at' => '',
            ], true);
        }
        if ($edit !== '') {
            $page = Store::find($edit, true);
            if ($page !== null) {
                return self::renderEditor($page);
            }
        }

        return $tab === 'pending'
            ? self::renderPending()
            : ($tab === 'drafts' ? self::renderDrafts() : self::renderOverview());
    }

    public static function renderOverview(): string
    {
        $all = Store::all(true);
        $query = trim((string)($_GET['q'] ?? ''));

        return self::view('admin-overview', [
            'counts' => [
                'all' => count($all),
                'published' => count(array_filter($all, static fn(array $p): bool => (int)$p['status'] === 1)),
                'draft' => count(array_filter($all, static fn(array $p): bool => (int)$p['status'] !== 1)),
                'pending' => Store::pendingCount(),
            ],
            'query' => $query,
            'results' => $query !== '' ? Store::search($query, true, 50) : [],
            'recent' => Store::recentRevisions(20),
            'base' => Plugin::basePath(),
            'notice' => (string)(Session::getFlash('pages_success') ?: ''),
            'showNotFoundHint' => Store::find(Store::NOT_FOUND_SLUG, true) === null,
        ]);
    }

    public static function renderDrafts(): string
    {
        $all = Store::all(true);
        $pages = array_values(array_filter($all, static fn(array $p): bool => (int)$p['status'] !== 1));

        return self::view('admin-list', [
            'pages'  => $pages,
            'counts' => [
                'all'       => count($all),
                'published' => count(array_filter($all, static fn(array $p): bool => (int)$p['status'] === 1)),
                'draft'     => count($pages),
                'pending'   => Store::pendingCount(),
            ],
            'status' => 'drafts',
            'notice' => (string)(Session::getFlash('pages_success') ?: ''),
            'base'   => Plugin::basePath(),
            'showNotFoundHint' => false,
        ]);
    }

    public static function renderPending(): string
    {
        return self::view('admin-pending', [
            'items' => Store::pendingRevisions(),
            'base' => Plugin::basePath(),
            'csrf' => Csrf::field(),
            'notice' => (string)(Session::getFlash('pages_success') ?: ''),
        ]);
    }

    /** 全站共用一份文档导航；条目顺序就是页面左侧的顺序 */
    public static function renderNav(): string
    {
        $items = Store::manualNav();

        return self::view('admin-nav', [
            'items'  => $items,
            'text'   => implode(PHP_EOL, array_map(
                static fn(array $item): string => $item['label'] . ' | ' . $item['href'],
                $items
            )),
            'base'   => Plugin::basePath(),
            'csrf'   => Csrf::field(),
            'notice' => (string)(Session::getFlash('pages_success') ?: ''),
        ]);
    }

    private static function renderEditor(array $page, bool $isNew = false): string
    {
        $revisions = $isNew ? [] : Store::revisions((int)$page['id']);
        $pending = null;
        foreach ($revisions as $revision) {
            if ((string)$revision['review_status'] === 'pending') {
                $pending = $revision;
                break;
            }
        }

        return self::view('admin-edit', [
            'page'  => $page,
            'isNew' => $isNew,
            'base'  => Plugin::basePath(),
            'csrf'  => Csrf::field(),
            'error' => (string)(Session::getFlash('pages_error') ?: ''),
            'extras' => self::tabExtras($page),
            'historyUrl' => $isNew ? '' : Plugin::basePath() . '/' . $page['slug'] . '/history',
            'pending' => $pending,
            'canDelete' => Settings::canDelete(),
        ]);
    }

    private static function view(string $template, array $data): string
    {
        extract($data);
        ob_start();
        require __DIR__ . '/../templates/' . $template . '.php';
        return (string)ob_get_clean();
    }

    /** 供其它插件/主题在内容后台里追加一块区域 */
    public static function tabExtras(array $page): string
    {
        return (string)Hooks::filter('pages.admin.editor.extras', '', $page);
    }
}
