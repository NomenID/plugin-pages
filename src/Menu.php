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
 * 全站共享的文档导航。目标可以是页面 slug、站内绝对路径或完整网址；
 * 有子条目的节点折成 details，当前页所在的分类默认展开。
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
            $children = (array)($item['children'] ?? []);
            $link = '<a href="' . htmlspecialchars($url) . '">'
                . htmlspecialchars((string)$item['label']) . '</a>';

            $html .= '<li' . $class . '>';
            if ($children !== []) {
                $open = $isCurrent || self::contains($children, trim($current, '/'), $currentPath) ? ' open' : '';
                $html .= '<details class="docs-nav__group"' . $open . '><summary>' . $link . '</summary>'
                    . self::render($children, $current, $base)
                    . '</details>';
            } else {
                $html .= $link;
            }
            $html .= '</li>';
        }

        return $html . '</ul>';
    }

    /** 当前页在某个子分支里时，把这一层展开。 */
    private static function contains(array $items, string $slug, string $currentPath): bool
    {
        foreach ($items as $item) {
            $href = (string)($item['href'] ?? '');
            if ($href === '') {
                continue;
            }

            $isExternal = preg_match('#^(https?:)?//#i', $href) === 1 || str_starts_with($href, '/');
            $isCurrent = $isExternal ? $href === $currentPath : ltrim($href, '/') === $slug;
            if ($isCurrent) {
                return true;
            }
            if (self::contains((array)($item['children'] ?? []), $slug, $currentPath)) {
                return true;
            }
        }

        return false;
    }
}
