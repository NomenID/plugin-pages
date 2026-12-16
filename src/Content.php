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
use Nomen\Src\Hooks;

/**
 * 页面写入都从这里走：保存 / 审核 / 删除 / 回滚，保证版本记录和缓存只有一套逻辑。
 */
class Content
{
    /**
     * @return array{status: string, page_id: int, revision_id: int, page: ?array}
     */
    public static function save(?array $existing, array $data, int $userId, string $note = '', ?string $action = null, bool $skipReview = false): array
    {
        $isNew = $existing === null;
        $action ??= $isNew ? 'create' : 'update';
        $review = !$skipReview && Settings::needsReview($userId);
        $data = Hooks::filter('pages.content.before_save', $data, $existing, $isNew);

        if ($isNew) {
            $pageData = $data;
            if ($review) {
                // 待审的新页面先以草稿存在，批准后才按提交的状态发布
                $pageData['status'] = 0;
            }
            $pageId = Store::create($pageData, $userId);
            $page = Store::findById($pageId);
            $revisionId = Store::recordRevision(
                $page ?? ['id' => $pageId],
                $data,
                $userId,
                $note,
                $action,
                $review ? 'pending' : 'approved'
            );

            ActivityLog::record(self::actor($userId) + [
                'action'      => 'pages.create',
                'category'    => ActivityLog::CAT_PAGES,
                'target_type' => 'page',
                'target_id'   => (string)$pageId,
                'target_name' => $data['slug'],
                'summary'     => ($review ? '提交待审页面「' : '创建页面「') . $data['title'] . '」',
            ]);

            if (!$review) {
                Hooks::run('pages.content.saved', [$pageId, $data, true, $userId]);
            }

            return [
                'status' => $review ? 'pending' : 'saved',
                'page_id' => $pageId,
                'revision_id' => $revisionId,
                'page' => Store::findById($pageId),
            ];
        }

        $pageId = (int)$existing['id'];
        $base = Store::latestRevisionId($pageId);

        if ($review) {
            $revisionId = Store::recordRevision($existing, $data, $userId, $note, $action, 'pending', $base ?: null);

            ActivityLog::record(self::actor($userId) + [
                'action'      => 'pages.update',
                'category'    => ActivityLog::CAT_PAGES,
                'target_type' => 'page',
                'target_id'   => (string)$pageId,
                'target_name' => $data['slug'],
                'summary'     => '提交待审修改「' . $data['title'] . '」',
            ]);

            return [
                'status' => 'pending',
                'page_id' => $pageId,
                'revision_id' => $revisionId,
                'page' => $existing,
            ];
        }

        Store::update($pageId, $data, $userId);
        Store::rejectPending($pageId);
        $revisionId = Store::recordRevision($existing, $data, $userId, $note, $action, 'approved', $base ?: null);

        ActivityLog::record(self::actor($userId) + [
            'action'      => 'pages.update',
            'category'    => ActivityLog::CAT_PAGES,
            'target_type' => 'page',
            'target_id'   => (string)$pageId,
            'target_name' => $data['slug'],
            'summary'     => '编辑页面「' . $data['title'] . '」',
            'changes'     => ActivityLog::diff(
                self::fields($existing),
                self::fields($data),
                array_keys(self::fields($existing))
            ),
        ]);

        Hooks::run('pages.content.saved', [$pageId, $data, false, $userId]);

        return [
            'status' => 'saved',
            'page_id' => $pageId,
            'revision_id' => $revisionId,
            'page' => Store::findById($pageId),
        ];
    }

    public static function delete(array $page, int $userId, string $note = ''): void
    {
        $pageId = (int)$page['id'];
        Hooks::run('pages.content.deleted', [$pageId, $page, $userId]);

        Store::delete($pageId);
        Store::recordRevision(
            $page,
            self::fields($page),
            $userId,
            $note,
            'delete',
            'approved',
            Store::latestRevisionId($pageId) ?: null
        );

        ActivityLog::record(self::actor($userId) + [
            'action'      => 'pages.delete',
            'category'    => ActivityLog::CAT_PAGES,
            'target_type' => 'page',
            'target_id'   => (string)$pageId,
            'target_name' => (string)$page['slug'],
            'summary'     => '删除页面「' . $page['title'] . '」',
            'changes'     => ActivityLog::diff(self::fields($page), [], array_keys(self::fields($page))),
        ]);
    }

    public static function approve(int $revisionId, int $adminId): bool
    {
        $revision = Store::revision($revisionId);
        if ($revision === null || (string)$revision['review_status'] !== 'pending') {
            return false;
        }

        $data = [
            'slug' => (string)$revision['slug'],
            'title' => (string)$revision['title'],
            'summary' => (string)$revision['summary'],
            'body' => (string)$revision['body'],
            'status' => (int)$revision['status'],
            'sort_order' => (int)$revision['sort_order'],
        ];

        $page = (int)$revision['page_id'] > 0 ? Store::findById((int)$revision['page_id']) : null;
        if ((int)$revision['page_id'] > 0 && $page === null && (string)$revision['action'] !== 'create') {
            return false;
        }
        if (Store::slugExists($data['slug'], $page !== null ? (int)$page['id'] : null)) {
            return false;
        }

        if ($page === null) {
            $pageId = Store::create($data, $adminId);
            $page = Store::findById($pageId);
        } else {
            $pageId = (int)$page['id'];
            Store::update($pageId, $data, $adminId);
        }

        Store::markRevision($revisionId, 'approved');
        Store::rejectPending($pageId, $revisionId);

        ActivityLog::record(self::actor($adminId) + [
            'action'      => 'pages.approve',
            'category'    => ActivityLog::CAT_PAGES,
            'target_type' => 'page',
            'target_id'   => (string)$pageId,
            'target_name' => $data['slug'],
            'summary'     => '批准页面修改「' . $data['title'] . '」',
        ]);

        Hooks::run('pages.content.saved', [$pageId, $data, false, $adminId]);

        return true;
    }

    public static function reject(int $revisionId, int $adminId): bool
    {
        $revision = Store::revision($revisionId);
        if ($revision === null || (string)$revision['review_status'] !== 'pending') {
            return false;
        }

        Store::markRevision($revisionId, 'rejected');
        $pageId = (int)$revision['page_id'];
        if ($pageId > 0
            && (string)$revision['action'] === 'create'
            && Store::latestRevisionId($pageId) === 0) {
            // 只有「随这条待审版本一起建出来的新页面」在拒绝后才删掉；
            // 老页面的待审修改不能碰页面本身。
            $others = array_filter(
                Store::revisions($pageId),
                static fn(array $row): bool => (int)$row['id'] !== $revisionId
                    && (string)$row['review_status'] === 'pending'
            );
            if ($others === []) {
                Store::delete($pageId);
            }
        }

        ActivityLog::record(self::actor($adminId) + [
            'action'      => 'pages.reject',
            'category'    => ActivityLog::CAT_PAGES,
            'target_type' => 'page',
            'target_id'   => (string)$pageId,
            'target_name' => (string)$revision['slug'],
            'summary'     => '拒绝页面修改「' . (string)$revision['title'] . '」',
        ]);

        return true;
    }

    /** 回滚到某个版本：走正常的保存流程，审核开着时同样要审 */
    public static function restore(int $revisionId, int $userId, string $note = ''): array
    {
        $revision = Store::revision($revisionId);
        if ($revision === null) {
            throw new \InvalidArgumentException('版本不存在');
        }

        $data = [
            'slug' => (string)$revision['slug'],
            'title' => (string)$revision['title'],
            'summary' => (string)$revision['summary'],
            'body' => (string)$revision['body'],
            'status' => (int)$revision['status'],
            'sort_order' => (int)$revision['sort_order'],
        ];

        $page = (int)$revision['page_id'] > 0 ? Store::findById((int)$revision['page_id']) : null;
        $note = $note !== '' ? $note : '回滚到版本 #' . $revisionId;

        return self::save($page, $data, $userId, $note, 'restore');
    }

    /** @return array{0: array, 1: string|null} */
    public static function normalize(array $raw): array
    {
        $title = trim((string)($raw['title'] ?? ''));
        $slug = Store::makeSlug((string)($raw['slug'] ?? ''));
        if ($slug === '') {
            $slug = Store::makeSlug($title);
        }

        $data = [
            'slug' => $slug,
            'title' => mb_substr($title, 0, 255),
            'summary' => mb_substr(trim((string)($raw['summary'] ?? '')), 0, 500),
            'body' => (string)($raw['body'] ?? ''),
            'status' => (int)($raw['status'] ?? 1) === 0 ? 0 : 1,
            'sort_order' => (int)($raw['sort_order'] ?? 0),
        ];

        if ($title === '') {
            return [$data, t('Title is required')];
        }
        if (!preg_match('#^[a-z0-9][a-z0-9._:/-]{0,190}$#', $slug) || str_contains($slug, '..')) {
            return [$data, t('The address may only use lowercase letters, digits, and hyphens')];
        }
        if (in_array($slug, ['new', 'assets', 'sitemap'], true)) {
            return [$data, t('That address is reserved')];
        }

        return [$data, null];
    }

    /** @return array<string, mixed> BotKey 调用时没有会话，执行者要显式带上 */
    private static function actor(int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }

        return [
            'actor_type' => Settings::isAdmin($userId) ? 'admin' : 'user',
            'actor_id' => $userId,
            'actor_username' => Store::userName($userId),
        ];
    }

    /** @return array<string, string> */
    private static function fields(array $page): array
    {
        return [
            'title' => (string)($page['title'] ?? ''),
            'slug' => (string)($page['slug'] ?? ''),
            'summary' => (string)($page['summary'] ?? ''),
            'status' => (int)($page['status'] ?? 0) === 1 ? '已发布' : '草稿',
            'sort_order' => (string)($page['sort_order'] ?? 0),
            'body' => (string)($page['body'] ?? ''),
        ];
    }
}
