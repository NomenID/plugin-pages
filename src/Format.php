<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-pages
 * Project: https://nomenid.org/w/plugin-pages
 */

namespace Nomen\Plugin\Pages;

use Nomen\Src\NomenCode;
use Nomen\Src\NomenCode\Html;

class Format
{
    private const SHARED_DIRECTIVES = ['redirect', 'nav', 'pages', 'nomencode'];

    /** @param array{text?: string, directives?: array}|null $parsed */
    public static function isNomenCode(string $body, ?array $parsed = null): bool
    {
        return self::detect($body, $parsed) === 'nomencode';
    }

    /** @param array{text?: string, directives?: array}|null $parsed */
    public static function detect(string $body, ?array $parsed = null): string
    {
        $body = str_replace(["\r\n", "\r", "\x00"], ["\n", "\n", ''], $body);
        $parsed ??= NomenCode::parse($body);
        if (NomenCode::first($parsed, 'nomencode') !== null) {
            return 'nomencode';
        }

        $body = (string)preg_replace_callback(
            '/<offnomen\b[^>]*>.*?<\/offnomen>/is',
            static fn(array $m): string => (string)preg_replace('/[^\n]/', ' ', $m[0]),
            $body
        );

        $inHtml = null;
        foreach (explode("\n", $body) as $line) {
            $trimmed = trim($line);

            if ($inHtml !== null) {
                if (($inHtml === 'blank' && $trimmed === '')
                    || ($inHtml === 'pre' && preg_match('/<\/pre\s*>/i', $line) === 1)
                    || ($inHtml === 'comment' && str_contains($line, '-->'))) {
                    $inHtml = null;
                }
                continue;
            }

            $block = Html::block($line);
            if ($block !== null) {
                $inHtml = $block['end'] === 'line' ? null : $block['end'];
                continue;
            }

            $directive = self::directiveName($line);
            if ($directive === 'nomencode') {
                return 'nomencode';
            }

            $nc = self::firstOffset([
                '/^\s*:{2,6}\s+\S/',
                '/^\s*::---+\s*$/',
                '/^\s*::>\s?/',
                '/^\s*::[*#]+\s+.*/',
                '/^\s*::table\s*$/',
                '/^\s*::html\s*$/',
                '/^\s*::code(?:\s+[\w#+.-]+)?\s*$/',
                '/^\s*::end\s*$/',
                self::inlineTagPattern(),
                self::inlineFunctionPattern(),
                '/\{br\}/i',
                '/\{\{\{?\s*[A-Za-z_][A-Za-z0-9_.:-]*(?:\|[^}\n]*)?\}\}\}?/',
            ], $line);

            if ($nc === null && $directive !== null && !in_array($directive, self::SHARED_DIRECTIVES, true)) {
                $nc = 0;
            }

            $md = self::firstOffset([
                '/^ {0,3}#{1,6}\s+\S/',
                '/^ {0,3}(?:```|~~~)/',
                '/^ {0,3}>\s?/',
                '/^ {0,3}(?:[-*+]\s+\S|\d+[.)]\s+\S)/',
                '/^ {0,3}(?:(?:\*\s*){3,}|(?:-\s*){3,}|(?:_\s*){3,})$/',
                '/^ {0,3}\[[^\]]+\]:\s+\S+/',
                '/^ {0,3}\|.*\|\s*$/',
                '/!?\[[^\]\n]+\]\([^)\n]+\)/',
                '/(?:\*\*[^*\n]+\*\*|__[^_\n]+__)/',
                '/(?<!~)~~[^~\n]+~~/',
                '/`[^`\n]+`/',
            ], $line);

            if ($nc === null && $md === null) {
                continue;
            }
            if ($nc === null) {
                return 'markdown';
            }
            if ($md === null) {
                return 'nomencode';
            }

            return $nc <= $md ? 'nomencode' : 'markdown';
        }

        return 'markdown';
    }

    private static function directiveName(string $line): ?string
    {
        if (preg_match('/^( {4}|\t)/', $line) === 1) {
            return null;
        }

        $trimmed = trim($line);
        $defs = NomenCode::directives();
        $name = null;
        $rawArgs = '';

        if (preg_match('/^@([a-z][a-z0-9_.-]*)(.*)$/i', $trimmed, $m) === 1) {
            $name = strtolower($m[1]);
            $rawArgs = $m[2];
        } else {
            foreach ($defs as $defName => $options) {
                if (empty($options['bare'])) {
                    continue;
                }
                if (preg_match('/^' . preg_quote($defName, '/') . '(\||$)/i', $trimmed) === 1) {
                    $name = $defName;
                    $rawArgs = substr($trimmed, strlen($defName));
                    break;
                }
            }
        }

        if ($name === null
            || !isset($defs[$name])
            || !($rawArgs === '' || str_starts_with($rawArgs, '|'))) {
            return null;
        }

        return $name;
    }

    /** @param array<int, string> $patterns */
    private static function firstOffset(array $patterns, string $line): ?int
    {
        $best = null;
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $line, $m, PREG_OFFSET_CAPTURE) === 1) {
                $pos = (int)$m[0][1];
                if ($best === null || $pos < $best) {
                    $best = $pos;
                }
            }
        }

        return $best;
    }

    private static function inlineTagPattern(): string
    {
        static $pattern = null;
        if ($pattern !== null) {
            return $pattern;
        }

        $names = ['b', 'strong', 'i', 'em', 'u', 's', 'del', 'code', 'sub', 'sup', 'mark', 'small'];
        foreach (array_keys(NomenCode::tags()) as $name) {
            $name = strtolower((string)$name);
            if ($name !== '' && preg_match('/^[a-z][a-z0-9-]*$/', $name) === 1 && !in_array($name, $names, true)) {
                $names[] = $name;
            }
        }

        $alt = implode('|', array_map(static fn(string $name): string => preg_quote($name, '/'), $names));

        return $pattern = '/\{(' . $alt . ')\}.*?\{\/\1\}/is';
    }

    private static function inlineFunctionPattern(): string
    {
        static $pattern = null;
        if ($pattern !== null) {
            return $pattern;
        }

        $names = ['link', 'url', 'img'];
        foreach (array_keys(NomenCode::functions()) as $name) {
            $name = strtolower((string)$name);
            if ($name !== '' && preg_match('/^[a-z][a-z0-9-]*$/', $name) === 1 && !in_array($name, $names, true)) {
                $names[] = $name;
            }
        }

        $alt = implode('|', array_map(static fn(string $name): string => preg_quote($name, '/'), $names));

        return $pattern = '/\{(' . $alt . ')\s*:/i';
    }
}
