<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-pages
 * Project: https://nomenid.org/w/plugin-pages
 */

namespace Nomen\Plugin\Pages;

use Nomen\Src\Plugins;

/**
 * Vite 产物清单。JS 都在 assets/src，构建后带 hash 落到 assets/dist；
 * 这里只把入口名换成带 hash 的文件名，再交给核心的插件资源地址。
 */
final class Assets
{
    /** @var array<string, array<string, mixed>>|null */
    private static ?array $manifest = null;

    public static function file(string $entry): string
    {
        $manifest = self::manifest();
        $file = self::entry($manifest, $entry)['file'] ?? null;

        if (!is_string($file) || $file === '') {
            error_log('[pages] Vite manifest 里找不到入口：' . $entry);

            return '';
        }

        return $file;
    }

    public static function url(string $entry): string
    {
        $file = self::file($entry);

        return $file === '' ? '' : Plugins::assetUrl('pages', 'dist/' . $file);
    }

    /** @return array<int, string> */
    public static function css(string $entry): array
    {
        $manifest = self::manifest();
        $files = self::entry($manifest, $entry)['css'] ?? [];

        return array_values(array_map(
            static fn (string $file): string => Plugins::assetUrl('pages', 'dist/' . $file),
            array_filter((array)$files, 'is_string')
        ));
    }

    /**
     * @param array<string, array<string, mixed>> $manifest
     * @return array<string, mixed>
     */
    private static function entry(array $manifest, string $name): array
    {
        if (isset($manifest[$name])) {
            return $manifest[$name];
        }

        foreach ($manifest as $key => $item) {
            if (!($item['isEntry'] ?? false)) {
                continue;
            }
            if (($item['name'] ?? '') === $name || basename($key, '.js') === $name) {
                return $item;
            }
        }

        return [];
    }

    /** @return array<string, array<string, mixed>> */
    private static function manifest(): array
    {
        if (self::$manifest !== null) {
            return self::$manifest;
        }

        $path = __DIR__ . '/../assets/dist/.vite/manifest.json';
        $data = is_file($path) ? json_decode((string)file_get_contents($path), true) : null;

        return self::$manifest = is_array($data) ? $data : [];
    }
}
