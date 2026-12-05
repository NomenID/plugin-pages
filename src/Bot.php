<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-pages
 * Project: https://nomenid.org/w/plugin-pages
 */

namespace Nomen\Plugin\Pages;

use Nomen\Src\BotActions;
use Nomen\Src\BotScopes;

/** 本站 BotKey 的 Pages 能力：新建、编辑、删除。写操作默认走审批。 */
class Bot
{
    public static function scopes(array $audiences): array
    {
        if (!isset($audiences[BotScopes::LOCAL])) {
            return $audiences;
        }

        $audiences[BotScopes::LOCAL]['scopes']['pages.create'] = [
            'label' => 'Create pages',
            'description' => 'Create documentation pages on this site.',
            'risk' => 'write',
            'group' => 'Pages',
            'level' => 'write',
        ];
        $audiences[BotScopes::LOCAL]['scopes']['pages.update'] = [
            'label' => 'Edit pages',
            'description' => 'Edit documentation pages on this site.',
            'risk' => 'write',
            'group' => 'Pages',
            'level' => 'write',
        ];
        $audiences[BotScopes::LOCAL]['scopes']['pages.delete'] = [
            'label' => 'Delete pages',
            'description' => 'Delete documentation pages on this site.',
            'risk' => 'destructive',
            'group' => 'Pages',
            'level' => 'write',
        ];

        return $audiences;
    }

    public static function registerActions(): void
    {
        BotActions::register(
            'pages.create',
            'pages.create',
            'write',
            static function (array $key, array $input): array {
                self::requireEditor((int)$key['user_id']);
                [$data, $error] = Content::normalize($input);
                if ($error !== null) {
                    throw new \InvalidArgumentException($error);
                }
                if (Store::slugExists($data['slug'])) {
                    throw new \InvalidArgumentException('That address is already taken');
                }

                $result = Content::save(null, $data, (int)$key['user_id'], (string)($input['note'] ?? ''));

                return [
                    'status' => $result['status'],
                    'slug' => $data['slug'],
                    'revision_id' => $result['revision_id'],
                ];
            },
            static function (array $key, array $input): array {
                return [
                    'action' => 'Create page',
                    'title' => (string)($input['title'] ?? ''),
                    'slug' => Store::makeSlug((string)($input['slug'] ?? ($input['title'] ?? ''))),
                ];
            }
        );

        BotActions::register(
            'pages.update',
            'pages.update',
            'write',
            static function (array $key, array $input): array {
                self::requireEditor((int)$key['user_id']);
                $page = Store::find(trim((string)($input['slug'] ?? '')), true);
                if ($page === null) {
                    throw new \InvalidArgumentException('Page not found');
                }

                $data = [
                    'title' => $input['title'] ?? $page['title'],
                    'slug' => $input['new_slug'] ?? $page['slug'],
                    'summary' => $input['summary'] ?? $page['summary'],
                    'body' => $input['body'] ?? $page['body'],
                    'status' => $input['status'] ?? $page['status'],
                    'sort_order' => $input['sort_order'] ?? $page['sort_order'],
                ];
                [$data, $error] = Content::normalize($data);
                if ($error !== null) {
                    throw new \InvalidArgumentException($error);
                }
                if (Store::slugExists($data['slug'], (int)$page['id'])) {
                    throw new \InvalidArgumentException('That address is already taken');
                }

                $result = Content::save($page, $data, (int)$key['user_id'], (string)($input['note'] ?? ''));

                return [
                    'status' => $result['status'],
                    'slug' => $data['slug'],
                    'revision_id' => $result['revision_id'],
                ];
            },
            static function (array $key, array $input): array {
                return [
                    'action' => 'Edit page',
                    'slug' => (string)($input['slug'] ?? ''),
                    'new_slug' => (string)($input['new_slug'] ?? ''),
                ];
            }
        );

        BotActions::register(
            'pages.delete',
            'pages.delete',
            'destructive',
            static function (array $key, array $input): array {
                if (!Settings::canDelete((int)$key['user_id'])) {
                    throw new \InvalidArgumentException('This account cannot delete pages');
                }

                $page = Store::find(trim((string)($input['slug'] ?? '')), true);
                if ($page === null) {
                    throw new \InvalidArgumentException('Page not found');
                }

                Content::delete($page, (int)$key['user_id'], (string)($input['note'] ?? ''));

                return ['deleted' => true, 'slug' => (string)$page['slug']];
            },
            static function (array $key, array $input): array {
                return [
                    'action' => 'Delete page',
                    'slug' => (string)($input['slug'] ?? ''),
                ];
            }
        );
    }

    private static function requireEditor(int $userId): void
    {
        if (!Settings::canEdit($userId)) {
            throw new \InvalidArgumentException('This account cannot edit pages');
        }
    }
}
