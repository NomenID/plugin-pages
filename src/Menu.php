<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-pages
 * Project: https://nomenid.org/w/plugin-pages
 */

namespace Nomen\Plugin\Pages;

/**
 * 全站共享的文档导航。条目由后台排好顺序；目标可以是页面 slug、
 * 站内绝对路径或完整网址，渲染时按这几种形态分别处理。
 */
final class Menu
{
    /** @param array<int, array{label:string, href:string, hidden?:bool, children?:array}> $items */
    public static function render(array $items, string $current, string $base): string
    {
        if ($items === []) {
            return '';
        }

        $currentPath = rtrim($base, '/') . '/' . ltrim($current, '/');
        $html = '<ul class="docs-nav__list">';

        foreach ($items as $item) {
            if (!empty($item['hidden'])) {
                continue;
            }

            $href = (string)$item['href'];
            $isUrl = preg_match('#^(https?:)?//#i', $href) === 1;
            if ($isUrl) {
                $url = $href;
            } elseif (str_starts_with($href, '/')) {
                $url = $href;
            } else {
                $url = $base . '/' . ltrim($href, '/');
            }

            $slug = $isUrl || str_starts_with($href, '/') ? '' : ltrim($href, '/');
            $isCurrent = ($slug !== '' && $slug === trim($current, '/')) || $href === $currentPath;
            $class = $isCurrent ? ' class="is-current" aria-current="page"' : '';

            $html .= '<li' . $class . '><a href="' . htmlspecialchars($url) . '">'
                . htmlspecialchars((string)$item['label']) . '</a>'
                . self::render($item['children'] ?? [], $current, $base)
                . '</li>';
        }

        return $html . '</ul>';
    }
}
