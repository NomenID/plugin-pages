<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-pages
 * Project: https://nomenid.org/w/plugin-pages
 */

namespace Nomen\Plugin\Pages;

/** 行级差异：够看文档改了什么，长文退化成整段删除 / 新增，不把内存打爆。 */
class Diff
{
    private const MAX_LINES = 1500;

    /**
     * @return array<int, array{type: string, text: string}>
     */
    public static function lines(string $old, string $new): array
    {
        $a = self::split($old);
        $b = self::split($new);

        if (count($a) > self::MAX_LINES || count($b) > self::MAX_LINES) {
            $out = [];
            foreach ($a as $line) {
                $out[] = ['type' => 'del', 'text' => $line];
            }
            foreach ($b as $line) {
                $out[] = ['type' => 'add', 'text' => $line];
            }

            return $out;
        }

        $n = count($a);
        $m = count($b);
        $dp = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));

        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $dp[$i][$j] = $a[$i] === $b[$j]
                    ? $dp[$i + 1][$j + 1] + 1
                    : max($dp[$i + 1][$j], $dp[$i][$j + 1]);
            }
        }

        $out = [];
        $i = 0;
        $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $out[] = ['type' => 'same', 'text' => $a[$i]];
                $i++;
                $j++;
            } elseif ($dp[$i + 1][$j] >= $dp[$i][$j + 1]) {
                $out[] = ['type' => 'del', 'text' => $a[$i]];
                $i++;
            } else {
                $out[] = ['type' => 'add', 'text' => $b[$j]];
                $j++;
            }
        }
        while ($i < $n) {
            $out[] = ['type' => 'del', 'text' => $a[$i]];
            $i++;
        }
        while ($j < $m) {
            $out[] = ['type' => 'add', 'text' => $b[$j]];
            $j++;
        }

        return $out;
    }

    /** @return array{add: int, del: int} */
    public static function stat(string $old, string $new): array
    {
        $add = 0;
        $del = 0;
        foreach (self::lines($old, $new) as $line) {
            if ($line['type'] === 'add') {
                $add++;
            } elseif ($line['type'] === 'del') {
                $del++;
            }
        }

        return ['add' => $add, 'del' => $del];
    }

    /**
     * 把长段未改动的行折起来，只留改动附近的上下文。
     *
     * @param array<int, array{type: string, text: string}> $lines
     * @return array<int, array{type: string, text?: string, count?: int}>
     */
    public static function compact(array $lines, int $context = 3): array
    {
        $out = [];
        $n = count($lines);

        for ($i = 0; $i < $n;) {
            if ($lines[$i]['type'] !== 'same') {
                $out[] = $lines[$i];
                $i++;
                continue;
            }

            $start = $i;
            while ($i < $n && $lines[$i]['type'] === 'same') {
                $i++;
            }
            $run = $i - $start;

            if ($run > $context * 2 + 1) {
                for ($k = 0; $k < $context; $k++) {
                    $out[] = $lines[$start + $k];
                }
                $out[] = ['type' => 'skip', 'count' => $run - $context * 2];
                for ($k = $run - $context; $k < $run; $k++) {
                    $out[] = $lines[$start + $k];
                }
            } else {
                for ($k = $start; $k < $i; $k++) {
                    $out[] = $lines[$k];
                }
            }
        }

        return $out;
    }

    /** @return string[] */
    private static function split(string $text): array
    {
        $text = str_replace(["\r\n", "\r", "\x00"], ["\n", "\n", ''], $text);
        if ($text === '') {
            return [];
        }

        return explode("\n", $text);
    }
}
