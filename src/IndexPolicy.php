<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-pages
 * Project: https://nomenid.org/w/plugin-pages
 */

namespace Nomen\Plugin\Pages;

use Nomen\Src\Hooks;
use Nomen\Src\NomenCode\Html;

/**
 * 页面索引策略：正文里的 __NOINDEX__ / __INDEX__ 由这里解析，
 * 其他插件可以通过 pages.noindex 过滤器按页面接管最终结果。
 */
final class IndexPolicy
{
    /**
     * @return array{body: string, magic: ?string}
     */
    public static function extract(string $body): array
    {
        $body = str_replace(["\r\n", "\r", "\x00"], ["\n", "\n", ''], $body);
        $lines = explode("\n", $body);
        $out = [];
        $magic = null;
        $fence = false;
        $block = false;
        $html = null;
        $offnomen = false;

        foreach ($lines as $line) {
            $trimmed = trim($line);

            if ($offnomen) {
                if (str_contains($line, '</offnomen>')) {
                    $offnomen = false;
                }
                $out[] = $line;
                continue;
            }

            if ($html !== null) {
                if (($html === 'blank' && $trimmed === '')
                    || ($html === 'pre' && preg_match('/<\/pre\s*>/i', $line) === 1)
                    || ($html === 'comment' && str_contains($line, '-->'))) {
                    $html = null;
                }
                $out[] = $line;
                continue;
            }

            if ($block) {
                if (preg_match('/^::end\s*$/', $trimmed) === 1) {
                    $block = false;
                }
                $out[] = $line;
                continue;
            }

            if (preg_match('/^(```|~~~)/', $trimmed) === 1) {
                $fence = !$fence;
                $out[] = $line;
                continue;
            }
            if ($fence) {
                $out[] = $line;
                continue;
            }

            if (preg_match('/^::(?:code|html|table)(?:\s|$)/', $trimmed) === 1) {
                $block = true;
                $out[] = $line;
                continue;
            }

            if (preg_match('/^( {4}|\t)/', $line) === 1) {
                $out[] = $line;
                continue;
            }

            if (preg_match('/<offnomen\b/i', $line) === 1) {
                if (preg_match('/<offnomen\b[^>]*>.*<\/offnomen>/is', $line) !== 1) {
                    $offnomen = true;
                }
                $out[] = $line;
                continue;
            }

            if (($info = Html::block($line)) !== null) {
                $end = $info['end'];
                if ($end === 'comment' && str_contains($line, '-->')) {
                    $end = null;
                } elseif ($end === 'pre' && preg_match('/<\/pre\s*>/i', $line) === 1) {
                    $end = null;
                } elseif ($end === 'line') {
                    $end = null;
                }
                $html = $end;
                $out[] = $line;
                continue;
            }

            $found = null;
            $line = self::stripMagicWords($line, $found);
            if ($found === 'noindex') {
                $magic = 'noindex';
            } elseif ($found === 'index' && $magic !== 'noindex') {
                $magic = 'index';
            }
            $out[] = $line;
        }

        return ['body' => implode("\n", $out), 'magic' => $magic];
    }

    public static function resolve(array $page, ?string $magic, bool $isNotFound = false, ?string $format = null): bool
    {
        $noindex = $magic === 'noindex'
            || ($magic === null && ($isNotFound || (int)($page['status'] ?? 1) === 0));

        $filtered = Hooks::filter('pages.noindex', $noindex, $page, [
            'magic'      => $magic,
            'isNotFound' => $isNotFound,
            'format'     => $format,
            'slug'       => (string)($page['slug'] ?? ''),
        ]);

        return (bool)$filtered;
    }

    public static function isNoIndex(array $page): bool
    {
        $extracted = self::extract((string)($page['body'] ?? ''));

        return self::resolve($page, $extracted['magic']);
    }

    private static function stripMagicWords(string $line, ?string &$found): string
    {
        $parts = preg_split(
            '/(`[^`]*`|\{code\}.*?\{\/code\}|<code\b[^>]*>.*?<\/code>)/is',
            $line,
            -1,
            PREG_SPLIT_DELIM_CAPTURE
        );
        if (!is_array($parts)) {
            return $line;
        }

        foreach ($parts as $index => $part) {
            if ($index % 2 === 1) {
                continue;
            }
            $parts[$index] = (string)preg_replace_callback(
                '/__(NOINDEX|INDEX)__/i',
                static function (array $match) use (&$found): string {
                    $word = strtolower($match[1]);
                    if ($word === 'noindex' || $found === null) {
                        $found = $word;
                    }

                    return '';
                },
                $part
            );
        }

        return implode('', $parts);
    }
}
