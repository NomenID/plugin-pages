<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-pages
 * Project: https://nomenid.org/w/plugin-pages
 */

namespace Nomen\Plugin\Pages;

use Nomen\Src\Api as CoreApi;
use Nomen\Src\Brand;

/**
 * 把文档页面接到 /nomen-api：list=allpages、prop=info、prop=content、prop=revisions。
 * 草稿默认不出去，带 drafts=1 时要管理员。
 */
final class Api
{
    public static function boot(): void
    {
        CoreApi::list('allpages', [self::class, 'allPages'], 'public', 'List pages (limit / offset / drafts)', [
            'limit' => 'Maximum number of pages (1-500, default 50)',
            'offset' => 'Number of pages to skip (default 0)',
            'drafts' => '1 to include drafts; requires an administrator',
        ]);
        CoreApi::prop('info', [self::class, 'info'], 'public', 'Page metadata (titles / drafts)', [
            'drafts' => '1 to include drafts; requires an administrator',
        ]);
        CoreApi::prop('content', [self::class, 'content'], 'public', 'Page body and content model (titles / drafts)', [
            'drafts' => '1 to include drafts; requires an administrator',
        ]);
        CoreApi::prop('revisions', [self::class, 'revisions'], 'public', 'Page history (limit / offset / content)', [
            'limit' => 'Maximum number of revisions per page (1-100, default 20)',
            'offset' => 'Number of revisions to skip (default 0)',
            'content' => '1 to include each revision body and content model',
        ]);
    }

    public static function allPages(array $params): array
    {
        $limit = self::intParam($params, 'limit', 50, 1, 500);
        $offset = self::intParam($params, 'offset', 0, 0, 1000000);
        $drafts = self::drafts($params);

        if ($drafts) {
            CoreApi::requireAdmin();
        }

        $pages = Store::all($drafts);
        $total = count($pages);
        $items = [];

        foreach (array_slice($pages, $offset, $limit) as $page) {
            $items[] = self::item($page);
        }

        $result = ['allpages' => $items];
        if ($offset + $limit < $total) {
            $result['continue'] = ['offset' => $offset + $limit];
        }

        return $result;
    }

    public static function info(array $titles, array $params): array
    {
        $drafts = self::drafts($params);

        if ($drafts) {
            CoreApi::requireAdmin();
        }

        $out = [];
        foreach ($titles as $slug) {
            $page = Store::find($slug, $drafts);
            if ($page !== null) {
                $out[$slug] = self::item($page);
            }
        }

        return $out;
    }

    public static function content(array $titles, array $params): array
    {
        $drafts = self::drafts($params);

        if ($drafts) {
            CoreApi::requireAdmin();
        }

        $out = [];
        foreach ($titles as $slug) {
            $page = Store::find($slug, $drafts);
            if ($page !== null) {
                $out[$slug] = [
                    'content' => (string)$page['body'],
                    'contentmodel' => Format::detect((string)$page['body']),
                ];
            }
        }

        return $out;
    }

    public static function revisions(array $titles, array $params): array
    {
        if (!Settings::canViewHistory() && !CoreApi::isAdmin()) {
            CoreApi::error(403, 'permissiondenied', 'Page history is not public on this site.');
        }

        $limit = self::intParam($params, 'limit', 20, 1, 100);
        $offset = self::intParam($params, 'offset', 0, 0, 1000000);
        $withContent = (string)($params['content'] ?? '0') === '1';
        $canEdit = CoreApi::isAdmin() || Settings::canEdit();

        $out = [];
        foreach ($titles as $slug) {
            $page = Store::find($slug, $canEdit);
            if ($page === null) {
                continue;
            }

            $revisions = Store::revisions((int)$page['id']);
            if (!$canEdit) {
                $revisions = array_values(array_filter(
                    $revisions,
                    static fn(array $row): bool => (string)$row['review_status'] === 'approved'
                ));
            }

            $total = count($revisions);
            $items = [];
            foreach (array_slice($revisions, $offset, $limit) as $revision) {
                $item = [
                    'id' => (int)$revision['id'],
                    'title' => (string)$revision['title'],
                    'summary' => (string)$revision['summary'],
                    'note' => (string)$revision['note'],
                    'action' => (string)$revision['action'],
                    'editor' => (string)$revision['editor_name'],
                    'created_at' => (string)$revision['created_at'],
                    'review_status' => (string)$revision['review_status'],
                ];
                if ($withContent) {
                    $item['content'] = (string)$revision['body'];
                    $item['contentmodel'] = Format::detect((string)$revision['body']);
                }
                $items[] = $item;
            }

            $data = ['revisions' => $items];
            if ($offset + $limit < $total) {
                $data['continue'] = ['offset' => $offset + $limit];
            }
            $out[$slug] = $data;
        }

        return $out;
    }

    private static function item(array $page): array
    {
        return [
            'slug' => (string)$page['slug'],
            'title' => (string)$page['title'],
            'summary' => (string)($page['summary'] ?? ''),
            'url' => rtrim((string)Brand::get('base_url'), '/')
                . Plugin::basePath() . '/' . (string)$page['slug'],
            'status' => (int)($page['status'] ?? 1) === 1 ? 'published' : 'draft',
            'sort_order' => (int)($page['sort_order'] ?? 0),
            'created_at' => (string)($page['created_at'] ?? ''),
            'updated_at' => (string)($page['updated_at'] ?? ''),
        ];
    }

    private static function drafts(array $params): bool
    {
        $value = (string)($params['drafts'] ?? '0');
        if (!in_array($value, ['0', '1'], true)) {
            CoreApi::error(400, 'badvalue', 'drafts must be 0 or 1.');
        }

        return $value === '1';
    }

    private static function intParam(array $params, string $key, int $default, int $min, int $max): int
    {
        if (!isset($params[$key]) || $params[$key] === '') {
            return $default;
        }

        $value = filter_var($params[$key], FILTER_VALIDATE_INT);
        if ($value === false || $value < $min || $value > $max) {
            CoreApi::error(400, 'badvalue', $key . ' must be an integer between ' . $min . ' and ' . $max . '.');
        }

        return $value;
    }
}
