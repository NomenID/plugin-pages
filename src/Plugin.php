<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-pages
 * Project: https://nomenid.org/w/plugin-pages
 */

namespace Nomen\Plugin\Pages;

use Nomen\Src\Cache;
use Nomen\Src\Hooks;
use Nomen\Src\NomenCode;
use Nomen\Src\Plugins;
use Nomen\Src\SpecialPages;

class Plugin
{
    public static function boot(): void
    {
        $base = self::basePath();

        // @redirect 由核心注册，Pages 只负责交付
        NomenCode::register('nav');
        NomenCode::register('nomencode');
        // @pages 由 Controller 换成目录列表，行本身留着，渲染后再替换
        NomenCode::register('pages', ['strip' => false]);

        // Pages 页面可以当模板用：{{Name}} 找 templates/name 的已发布页面
        Hooks::add('nomencode.template', [Store::class, 'templateSource'], 10, 'pages');
        Hooks::add('nomencode.template.signature', static fn (): string => Cache::generation('pages'), 10, 'pages');

        Plugins::route('GET', $base, [Controller::class, 'index']);
        Plugins::route('GET', $base . '/new', [Controller::class, 'create']);
        Plugins::route('POST', $base . '/new', [Controller::class, 'store']);
        Plugins::route('GET', $base . '/sitemap', [Controller::class, 'sitemap']);
        Plugins::route('GET', $base . '/sitemap.xml', [Controller::class, 'sitemap']);
        Plugins::route('GET', $base . '/assets/pages', [Controller::class, 'css']);
        Plugins::route('GET', $base . '/-/search', [Controller::class, 'search'], ['auth']);
        Plugins::route('GET', $base . '/-/chunk/{slug:.*}', [Controller::class, 'chunk']);
        Plugins::route('POST', $base . '/-/review/{rev:\d+}', [Controller::class, 'review'], ['auth', 'admin']);
        Plugins::route('GET', $base . '/{slug:.*}/history', [Controller::class, 'history']);
        Plugins::route('GET', $base . '/{slug:.*}/history/{rev:\d+}', [Controller::class, 'revision']);
        Plugins::route('POST', $base . '/{slug:.*}/history/{rev:\d+}/restore', [Controller::class, 'restore'], ['auth']);
        Plugins::route('POST', $base . '/{slug:.*}/history/{rev:\d+}/delete', [Controller::class, 'destroyRevision'], ['auth']);
        Plugins::route('POST', $base . '/{slug:.*}/history/clear', [Controller::class, 'clearHistory'], ['auth']);
        Plugins::route('GET', $base . '/{slug:.*}/edit', [Controller::class, 'edit']);
        Plugins::route('POST', $base . '/{slug:.*}/edit', [Controller::class, 'update']);
        Plugins::route('POST', $base . '/{slug:.*}/delete', [Controller::class, 'destroy'], ['auth']);
        // 侧边栏保存：slug 以 - 开头，和普通页面地址不会撞
        Plugins::route('POST', $base . '/-/nav', [Controller::class, 'saveNav'], ['auth', 'admin']);
        // 页面地址支持层级（local-docs/install），目录地址回退到 index / 第一条
        Plugins::route('GET', $base . '/{slug:.*}', [Controller::class, 'show']);

        SpecialPages::add('pages/allpages', [
            'title' => 'All pages',
            'handler' => [Special::class, 'allPages'],
            'styles' => [Controller::cssUrl()],
        ]);

        Plugins::command('pages:sync', [Store::class, 'sync'], '把 content/ 里还没进库的文档页导入');
        Plugins::command('pages:import', [Store::class, 'importCommand'], '从目录导入 Markdown：pages:import <目录> [--prefix=local-docs]');

        // 页面级 noindex 由 Controller 决定，这里接核心的 meta.robots 钩子
        Hooks::add('meta.robots', [Controller::class, 'metaRobots'], 10, 'pages');

        // 站点其它地址没命中时也走 404 页面；静态资源和接口在 Controller 里过滤掉
        Hooks::add('route.not_found', [Controller::class, 'siteNotFound'], 10, 'pages');

        // 机器人密钥：只有管理员 / 配置放开后才允许通过本站密钥改页面
        Hooks::add('bot.scopes', [Bot::class, 'scopes'], 10, 'pages');
        Bot::registerActions();

        // 关掉文档 sitemap 时，核心的 /sitemap.xml 也不再指向一个 404
        Hooks::add('sitemap.xml', static function (string $xml): string {
            if (Settings::sitemap()) {
                return $xml;
            }

            return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
                . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"></urlset>' . "\n";
        }, 10, 'pages');

        // sitemap 定时预生成：频率由 sitemap_interval 决定；关掉 sitemap 就不注册任务
        Hooks::add('schedule.tasks', static function (array $tasks): array {
            if (!Settings::sitemap()) {
                return $tasks;
            }

            $tasks[] = [
                'id'    => 'pages.sitemap',
                'label' => 'Sitemap',
                'owner' => 'pages',
                'every' => Settings::sitemapInterval(),
                'run'   => static function (): void {
                    Cache::put(Sitemap::cacheKey(), Sitemap::xml(), Settings::sitemapInterval());
                },
            ];

            return $tasks;
        });

        Api::boot();
        Admin::register();

        $request = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '');
        $page = (string)($_GET['page'] ?? '');
        if (str_starts_with($request, '/admin/content') || $page === 'admin/content') {
            $site = Assets::file('site');
            if ($site !== '') {
                Plugins::script('pages', 'dist/' . $site);
            }
        }
    }

    /**
     * 文档挂载点。默认值由 plugin.json 的 mounts 声明，站长在后台「接入点」
     * 或 config/plugins/pages.json 里改；这里统一走挂载点，路径变了不用改代码。
     */
    public static function basePath(): string
    {
        $base = trim((string)Plugins::mountUrl('pages'));

        if ($base === '' || $base === '/') {
            $base = '/w';
        }

        return '/' . trim($base, '/');
    }
}
