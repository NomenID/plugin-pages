<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-pages
 * Project: https://nomenid.org/w/plugin-pages
 */

namespace Nomen\Plugin\Pages;

/** /special/pages/allpages：全站页面索引，管理员每行直接进编辑 / 历史。 */
class Special
{
    private const PER_PAGE = 100;

    public static function allPages(): string
    {
        $canEdit = Settings::canEdit();
        $includeDrafts = $canEdit && (string)($_GET['drafts'] ?? '') === '1';
        $query = trim((string)($_GET['q'] ?? ''));
        $prefix = trim((string)($_GET['prefix'] ?? ''));
        $from = trim((string)($_GET['from'] ?? ''));

        $pages = Store::all($includeDrafts);
        usort($pages, static function (array $a, array $b): int {
            return strcasecmp((string)$a['title'], (string)$b['title'])
                ?: strcasecmp((string)$a['slug'], (string)$b['slug']);
        });

        $filtered = [];
        foreach ($pages as $page) {
            $title = (string)$page['title'];
            $slug = (string)$page['slug'];
            if ($slug === Store::NOT_FOUND_SLUG) {
                continue;
            }

            if ($query !== '' && mb_stripos($title, $query) === false && stripos($slug, $query) === false) {
                continue;
            }
            if ($prefix !== ''
                && mb_stripos($title, $prefix) !== 0
                && stripos($slug, $prefix) !== 0) {
                continue;
            }
            $filtered[] = $page;
        }

        if ($from !== '') {
            $filtered = array_values(array_filter($filtered, static function (array $page) use ($from): bool {
                return strcasecmp((string)$page['title'], $from) >= 0;
            }));
        }

        $total = count($filtered);
        $slice = array_slice($filtered, 0, self::PER_PAGE);
        $hasNext = $total > count($slice);
        $nextFrom = $hasNext && $slice !== [] ? (string)end($slice)['title'] : '';

        $base = Plugin::basePath();
        $e = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $html = '<div class="docs-allpages">';
        $html .= '<p class="docs-allpages__lead">'
            . $e(t('Every page in this site’s documentation.')) . ' '
            . '<a href="' . $e($base) . '">' . $e(t('All docs')) . '</a>'
            . ($canEdit ? ' · <a href="' . $e($base) . '/new">' . $e(t('New page')) . '</a>' : '')
            . '</p>';

        $html .= '<form class="docs-allpages__search" method="get" action="/special/pages/allpages" role="search">';
        $html .= '<input type="search" name="q" value="' . $e($query) . '" placeholder="' . $e(t('Search pages')) . '" aria-label="' . $e(t('Search pages')) . '">';
        if ($includeDrafts) {
            $html .= '<input type="hidden" name="drafts" value="1">';
        }
        $html .= '<button type="submit">' . $e(t('Search')) . '</button>';
        if ($canEdit) {
            $draftsUrl = '/special/pages/allpages?' . http_build_query($includeDrafts
                ? array_filter(['q' => $query])
                : array_filter(['q' => $query, 'drafts' => '1']));
            $html .= '<a class="docs-allpages__toggle" href="' . $e($draftsUrl) . '">'
                . $e($includeDrafts ? t('Hide drafts') : t('Include drafts')) . '</a>';
        }
        $html .= '</form>';

        $html .= '<p class="docs-allpages__count">' . $e(t('{:count} pages', ['count' => $total])) . '</p>';

        if ($slice === []) {
            $html .= '<p class="docs-allpages__empty">' . $e(t('No pages match that search.')) . '</p>';
        } else {
            $html .= '<ul class="docs-allpages__list">';
            foreach ($slice as $page) {
                $slug = (string)$page['slug'];
                $url = $base . '/' . $slug;
                $html .= '<li class="docs-allpages__row">';
                $html .= '<div class="docs-allpages__main">';
                $html .= '<a class="docs-allpages__title" href="' . $e($url) . '">' . $e((string)$page['title']) . '</a>';
                $html .= ' <code class="docs-allpages__slug">' . $e($slug) . '</code>';
                if ((int)$page['status'] !== 1) {
                    $html .= ' <span class="docs-badge">' . $e(t('Draft')) . '</span>';
                }
                if ((string)$page['summary'] !== '') {
                    $html .= '<div class="docs-allpages__summary">' . $e((string)$page['summary']) . '</div>';
                }
                $html .= '</div>';
                if ($canEdit) {
                    $html .= '<div class="docs-allpages__actions">';
                    $html .= '<a href="' . $e($url . '/edit') . '">' . $e(t('Edit')) . '</a>';
                    $html .= '<a href="' . $e($url . '/history') . '">' . $e(t('History')) . '</a>';
                    $html .= '</div>';
                } elseif ((int)$page['status'] === 1) {
                    $html .= '<div class="docs-allpages__actions"><a href="' . $e($url . '/history') . '">'
                        . $e(t('History')) . '</a></div>';
                }
                $html .= '</li>';
            }
            $html .= '</ul>';

            if ($hasNext) {
                $next = '/special/pages/allpages?' . http_build_query(array_filter([
                    'q' => $query,
                    'prefix' => $prefix,
                    'from' => $nextFrom,
                    'drafts' => $includeDrafts ? '1' : '',
                ]));
                $html .= '<p class="docs-allpages__next"><a href="' . $e($next) . '">' . $e(t('Next page')) . ' →</a></p>';
            }
        }

        $html .= '</div>';

        return $html;
    }
}
