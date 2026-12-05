<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-pages
 * Project: https://nomenid.org/w/plugin-pages
 */

namespace Nomen\Plugin\Pages;

use Nomen\Src\Gate;
use Nomen\Src\Plugins;
use Nomen\Src\Session;

/**
 * 站点私有配置：config/plugins/pages.json。
 * editing 决定谁能改，moderation 决定非管理员的改动要不要先审。
 */
class Settings
{
    private const DEFAULTS = [
        'editing' => 'admin',
        'delete' => 'admin',
        'moderation' => false,
        'revisions' => 100,
    ];

    private static ?array $config = null;

    public static function get(): array
    {
        if (self::$config === null) {
            $config = Plugins::config('pages', self::DEFAULTS);
            $config['editing'] = in_array($config['editing'] ?? '', ['admin', 'users', 'public'], true)
                ? (string)$config['editing']
                : 'admin';
            $config['delete'] = in_array($config['delete'] ?? '', ['admin', 'editors'], true)
                ? (string)$config['delete']
                : 'admin';
            $config['moderation'] = (bool)($config['moderation'] ?? false);
            $config['revisions'] = max(0, min(1000, (int)($config['revisions'] ?? 100)));
            self::$config = $config;
        }

        return self::$config;
    }

    public static function isAdmin(?int $userId = null): bool
    {
        $userId ??= (int)Session::get('user_id');

        return $userId > 0 && Gate::userCan($userId, 'admin.access');
    }

    /** 谁能新建 / 编辑页面 */
    public static function canEdit(?int $userId = null): bool
    {
        $userId ??= (int)Session::get('user_id');
        if (self::isAdmin($userId)) {
            return true;
        }

        return match ((string)self::get()['editing']) {
            'public' => true,
            'users' => $userId > 0,
            default => false,
        };
    }

    /** 谁能删页面；默认只有管理员 */
    public static function canDelete(?int $userId = null): bool
    {
        $userId ??= (int)Session::get('user_id');
        if (self::isAdmin($userId)) {
            return true;
        }

        return self::get()['delete'] === 'editors' && self::canEdit($userId);
    }

    /** 这次保存要不要进待审队列 */
    public static function needsReview(?int $userId = null): bool
    {
        return (bool)self::get()['moderation'] && !self::isAdmin($userId);
    }

    public static function revisionLimit(): int
    {
        return (int)self::get()['revisions'];
    }
}
