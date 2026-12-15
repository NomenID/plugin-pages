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

/**
 * 长文档按顶层章节切块：首屏只发第一块，剩下的由前端滚动到底部时按需取。
 */
final class Chunks
{
    private const CHUNK_SIZE = 49152;

    private const CACHE_TTL = 7 * 24 * 3600;

    /**
     * @return array<int, string>
     */
    public static function split(string $html): array
    {
        if (strlen($html) <= self::CHUNK_SIZE) {
            return [$html];
        }

        $key = 'pages:chunks:v1:' . sha1($html);
        $cached = Cache::get($key);
        if (is_array($cached) && $cached !== [] && is_string($cached[0] ?? null)) {
            return array_values($cached);
        }

        $chunks = self::splitNow($html);
        if (count($chunks) > 1) {
            Cache::put($key, $chunks, self::CACHE_TTL);
        }

        return $chunks;
    }

    /**
     * @return array<int, string>
     */
    private static function splitNow(string $html): array
    {
        $nodes = self::nodes($html);
        if ($nodes === null) {
            return [$html];
        }

        $units = [];
        $current = [];
        foreach ($nodes as $node) {
            if ($node['section']) {
                if ($current !== []) {
                    $units[] = $current;
                }
                $current = [$node];
                continue;
            }
            $current[] = $node;
        }
        if ($current !== []) {
            $units[] = $current;
        }

        $chunks = [];
        $buffer = '';
        $flush = static function () use (&$chunks, &$buffer): void {
            if ($buffer !== '') {
                $chunks[] = $buffer;
                $buffer = '';
            }
        };

        foreach ($units as $unit) {
            $unitHtml = implode('', array_map(static fn(array $node): string => $node['html'], $unit));
            if (strlen($unitHtml) <= self::CHUNK_SIZE) {
                if ($buffer !== '' && strlen($buffer) + strlen($unitHtml) > self::CHUNK_SIZE) {
                    $flush();
                }
                $buffer .= $unitHtml;
                continue;
            }

            foreach ($unit as $node) {
                $nodeHtml = $node['html'];
                if (strlen($nodeHtml) > self::CHUNK_SIZE) {
                    $flush();
                    $chunks[] = $nodeHtml;
                    continue;
                }
                if ($buffer !== '' && strlen($buffer) + strlen($nodeHtml) > self::CHUNK_SIZE) {
                    $flush();
                }
                $buffer .= $nodeHtml;
            }
        }
        $flush();

        return count($chunks) > 1 ? $chunks : [$html];
    }

    /**
     * 按顶层元素切开 HTML，每个节点带上「是不是新章节开头」的标记。
     * 结构不对时返回 null，调用方退回整页一块。
     *
     * @return array<int, array{html: string, section: bool}>|null
     */
    private static function nodes(string $html): ?array
    {
        static $void = [
            'area' => true, 'base' => true, 'br' => true, 'col' => true, 'embed' => true,
            'hr' => true, 'img' => true, 'input' => true, 'link' => true, 'meta' => true,
            'param' => true, 'source' => true, 'track' => true, 'wbr' => true,
        ];

        $len = strlen($html);
        $i = 0;
        $nodeStart = 0;
        $stack = [];
        $nodes = [];
        $nodeSection = false;

        while ($i < $len) {
            $lt = strpos($html, '<', $i);
            if ($lt === false) {
                break;
            }

            if (substr($html, $lt, 4) === '<!--') {
                $end = strpos($html, '-->', $lt + 4);
                if ($end === false) {
                    return null;
                }
                if ($stack === []) {
                    if (self::emitGap($html, $nodeStart, $lt, $nodes)) {
                        $nodeStart = $lt;
                    }
                    $i = $end + 3;
                    $nodes[] = ['html' => substr($html, $nodeStart, $i - $nodeStart), 'section' => false];
                    $nodeStart = $i;
                    $nodeSection = false;
                    continue;
                }
                $i = $end + 3;
                continue;
            }

            $gt = self::tagEnd($html, $lt + 1);
            if ($gt === null) {
                $i = $lt + 1;
                continue;
            }
            $raw = substr($html, $lt, $gt - $lt + 1);
            $i = $gt + 1;

            if (preg_match('/^<\s*\/\s*([A-Za-z][A-Za-z0-9-]*)\s*>$/', $raw, $match) === 1) {
                $tag = strtolower($match[1]);
                if ($stack === []) {
                    return null;
                }
                $position = array_search($tag, array_reverse($stack, true), true);
                if ($position === false) {
                    return null;
                }
                $stack = array_slice($stack, 0, $position);
                if ($stack === []) {
                    $nodes[] = ['html' => substr($html, $nodeStart, $i - $nodeStart), 'section' => $nodeSection];
                    $nodeStart = $i;
                    $nodeSection = false;
                }
                continue;
            }

            if (preg_match('/^<\s*([A-Za-z][A-Za-z0-9-]*)(?:\s|\/?>|$)/s', $raw, $match) !== 1) {
                $i = $lt + 1;
                continue;
            }

            $tag = strtolower($match[1]);
            if ($stack === []) {
                if (self::emitGap($html, $nodeStart, $lt, $nodes)) {
                    $nodeStart = $lt;
                }
                $nodeSection = self::isSectionStart($tag, $raw);
            }

            $selfClosing = str_ends_with(rtrim($raw), '/>') || isset($void[$tag]);
            if (!$selfClosing) {
                $stack[] = $tag;
                continue;
            }
            if ($stack === []) {
                $nodes[] = ['html' => substr($html, $nodeStart, $i - $nodeStart), 'section' => $nodeSection];
                $nodeStart = $i;
                $nodeSection = false;
            }
        }

        if ($stack !== []) {
            return null;
        }
        if ($nodeStart < $len) {
            $rest = substr($html, $nodeStart);
            if (trim($rest) !== '') {
                $nodes[] = ['html' => $rest, 'section' => false];
            }
        }
        if ($nodes === []) {
            return [['html' => $html, 'section' => false]];
        }

        return $nodes;
    }

    /**
     * @param array<int, array{html: string, section: bool}> $nodes
     */
    private static function emitGap(string $html, int &$nodeStart, int $lt, array &$nodes): bool
    {
        if ($lt <= $nodeStart) {
            return false;
        }
        $gap = substr($html, $nodeStart, $lt - $nodeStart);
        if (trim($gap) === '') {
            return false;
        }
        $nodes[] = ['html' => $gap, 'section' => false];

        return true;
    }

    private static function isSectionStart(string $tag, string $raw): bool
    {
        if ($tag === 'h2') {
            return true;
        }
        if ($tag !== 'section') {
            return false;
        }

        return preg_match('/\bclass\s*=\s*(?:"[^"]*\bdocs-section\b[^"]*"|\'[^\']*\bdocs-section\b[^\']*\')/i', $raw) === 1;
    }

    private static function tagEnd(string $html, int $start): ?int
    {
        $len = strlen($html);
        $quote = null;
        for ($i = $start; $i < $len; $i++) {
            $char = $html[$i];
            if ($quote !== null) {
                if ($char === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($char === '"' || $char === "'") {
                $quote = $char;
                continue;
            }
            if ($char === '>') {
                return $i;
            }
        }

        return null;
    }
}
