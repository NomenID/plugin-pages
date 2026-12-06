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
 * editing 决定谁能改，delete 决定谁能删页面，history 决定历史对外可见范围，
 * moderation 决定非管理员的改动要不要先审。
 */
class Settings
{
    private const DEFAULTS = [
        'editing' => 'admin',
        'delete' => 'admin',
        'history' => 'public',
        'html' => true,
        'moderation' => false,
        'revisions' => 100,
        'sitemap' => true,
        'sitemap_interval' => 3600,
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
            $config['history'] = in_array($config['history'] ?? '', ['public', 'editors', 'admin'], true)
                ? (string)$config['history']
                : 'public';
            $config['html'] = (bool)($config['html'] ?? true);
            $config['moderation'] = (bool)($config['moderation'] ?? false);
            $config['revisions'] = max(0, min(1000, (int)($config['revisions'] ?? 100)));
            $config['sitemap'] = (bool)($config['sitemap'] ?? true);
            $config['sitemap_interval'] = max(60, min(86400, (int)($config['sitemap_interval'] ?? 3600)));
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

    /** 谁能看页面历史；history 设为 admin 时对外完全关闭 */
    public static function canViewHistory(?int $userId = null): bool
    {
        $userId ??= (int)Session::get('user_id');
        if (self::isAdmin($userId)) {
            return true;
        }

        return match ((string)self::get()['history']) {
            'admin' => false,
            'editors' => self::canEdit($userId),
            default => true,
        };
    }

    /** 历史删除只给管理员 */
    public static function canDeleteHistory(?int $userId = null): bool
    {
        return self::isAdmin($userId);
    }

    /** 页面正文里的 HTML 走白名单过滤；false 时全部按文本转义 */
    public static function html(): bool
    {
        return (bool)self::get()['html'];
    }

    /** 是否提供 sitemap；关掉后 /w/sitemap 返回 404 */
    public static function sitemap(): bool
    {
        return (bool)self::get()['sitemap'];
    }

    /** sitemap 重新生成的间隔（秒），60–86400 */
    public static function sitemapInterval(): int
    {
        return (int)self::get()['sitemap_interval'];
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
