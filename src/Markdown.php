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
use Nomen\Src\NomenCode\Html;

/**
 * 够用就行的 Markdown：标题、段落、列表、引用、代码块、表格、链接、图片、强调。
 * 原始 HTML 走 NomenCode\Html 的白名单，链接只放行 http(s)、mailto、站内相对地址。
 */
class Markdown
{
    // 渲染规则改了就把版本 +1，别让旧 HTML 继续命中
    private const CACHE_VERSION = '5';

    private const DOC_CACHE_VERSION = '5';

    private const CACHE_TTL = 7 * 24 * 3600;

    /** @var array<int, array{level:int,id:string,text:string}> 最近一次 render 收集到的标题 */
    private static array $toc = [];

    /** @var array<string, true> 本次渲染里已用过的锚点，重名标题加 -1 / -2 */
    private static array $anchors = [];

    /**
     * @param array<int, array{level:int,id:string,text:string}>|null $toc 传变量进来就填本页的 h2 / h3
     */
    public static function render(string $text, ?array &$toc = null): string
    {
        $text = str_replace(["\r\n", "\r", "\x00"], ["\n", "\n", ''], $text);
        $key = 'pages:md:v' . self::CACHE_VERSION . ':' . (Settings::html() ? 'html' : 'text') . ':' . sha1($text);

        $cached = Cache::remember($key, self::CACHE_TTL, static function () use ($text): array {
            $built = [];
            $html = self::renderNow($text, $built);

            return ['html' => $html, 'toc' => $built];
        });

        if (is_array($cached) && isset($cached['html'])) {
            if ($toc !== null) {
                $toc = is_array($cached['toc'] ?? null) ? $cached['toc'] : [];
            }

            return (string)$cached['html'];
        }

        return self::renderNow($text, $toc);
    }

    /**
     * 文档页专用：把 h2 切成可以折叠的 section，正文首段留在 section 外面。
     * 普通 Markdown 渲染（首页、许可页）继续用 render()，不会多出包裹层。
     *
     * @param array<int, array{level:int,id:string,text:string}>|null $toc
     */
    public static function renderDocument(string $text, ?array &$toc = null): string
    {
        $text = str_replace(["\r\n", "\r", "\x00"], ["\n", "\n", ''], $text);
        $key = 'pages:doc:v' . self::DOC_CACHE_VERSION . ':' . (Settings::html() ? 'html' : 'text') . ':'
            . \Nomen\Src\I18n::locale() . ':' . sha1($text);

        $cached = Cache::remember($key, self::CACHE_TTL, static function () use ($text): array {
            $built = [];
            $html = self::renderDocumentNow($text, $built);

            return ['html' => $html, 'toc' => $built];
        });

        if (is_array($cached) && isset($cached['html'])) {
            if ($toc !== null) {
                $toc = is_array($cached['toc'] ?? null) ? $cached['toc'] : [];
            }

            return (string)$cached['html'];
        }

        return self::renderDocumentNow($text, $toc);
    }

    /** @param array<int, array{level:int,id:string,text:string}>|null $toc */
    private static function renderDocumentNow(string $text, ?array &$toc = null): string
    {
        self::$toc = [];
        self::$anchors = [];

        $html = self::blocks(explode("\n", $text), true);

        if ($toc !== null) {
            $toc = self::$toc;
        }

        return $html;
    }

    /** @param array<int, array{level:int,id:string,text:string}>|null $toc */
    private static function renderNow(string $text, ?array &$toc = null): string
    {
        self::$toc = [];
        self::$anchors = [];

        $html = self::blocks(explode("\n", $text));

        if ($toc !== null) {
            $toc = self::$toc;
        }

        return $html;
    }

    private static function blocks(array $lines, bool $sections = false): string
    {
        $out = [];
        $i = 0;
        $n = count($lines);
        $openSection = false;

        while ($i < $n) {
            $line = $lines[$i];

            if (trim($line) === '') {
                $i++;
                continue;
            }

            if (preg_match('/^\s{0,3}```([\w#+.-]*)\s*$/', $line, $m)) {
                $lang = $m[1];
                $i++;
                $code = [];
                while ($i < $n && !preg_match('/^\s{0,3}```\s*$/', $lines[$i])) {
                    $code[] = $lines[$i];
                    $i++;
                }
                if ($i < $n) {
                    $i++;
                }
                $out[] = '<pre><code' . ($lang !== '' ? ' class="language-' . self::e($lang) . '"' : '') . '>'
                    . self::e(implode("\n", $code)) . '</code></pre>';
                continue;
            }

            if (Settings::html() && ($block = Html::block($line)) !== null) {
                $out[] = self::htmlBlock($lines, $i, $block);
                continue;
            }

            if (preg_match('/^\s{0,3}([-*_])(?:\s*\1){2,}\s*$/', $line)) {
                $out[] = '<hr>';
                $i++;
                continue;
            }

            if (preg_match('/^\s{0,3}(#{1,6})\s+(.*?)\s*#*\s*$/', $line, $m)) {
                $level = strlen($m[1]);
                $plain = self::plain($m[2]);
                $id = self::anchor($plain);
                if ($level === 2 || $level === 3) {
                    self::$toc[] = ['level' => $level, 'id' => $id, 'text' => $plain];
                }

                if ($sections && $level === 2) {
                    if ($openSection) {
                        $out[] = '</div></section>';
                    }
                    $out[] = '<section class="docs-section" data-section="' . $id . '">'
                        . '<div class="docs-section__head"><h2 id="' . $id . '">' . self::inline($m[2]) . '</h2>'
                        . '<button type="button" class="docs-section__toggle" aria-expanded="true"'
                        . ' aria-controls="' . $id . '-body" aria-label="' . self::e(t('Toggle section')) . '">'
                        . '<svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false">'
                        . '<path d="M4 6l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.5"'
                        . ' stroke-linecap="round" stroke-linejoin="round"/></svg></button></div>'
                        . '<div class="docs-section__body" id="' . $id . '-body">';
                    $openSection = true;
                } else {
                    $out[] = '<h' . $level . ' id="' . $id . '">' . self::inline($m[2]) . '</h' . $level . '>';
                }
                $i++;
                continue;
            }

            if (preg_match('/^\s{0,3}>\s?(.*)$/', $line, $m)) {
                $quote = [];
                while ($i < $n && preg_match('/^\s{0,3}>\s?(.*)$/', $lines[$i], $m)) {
                    $quote[] = $m[1];
                    $i++;
                }
                $out[] = '<blockquote>' . self::blocks($quote) . '</blockquote>';
                continue;
            }

            if (self::isTableStart($lines, $i)) {
                $out[] = self::table($lines, $i);
                continue;
            }

            if (self::isListLine($line)) {
                $out[] = self::listBlock($lines, $i);
                continue;
            }

            $para = [];
            while ($i < $n && trim($lines[$i]) !== '' && !self::startsBlock($lines, $i)) {
                $para[] = ltrim($lines[$i]);
                $i++;
            }
            if ($para === []) {
                $para[] = trim($line);
                $i++;
            }
            $out[] = '<p>' . self::inline(implode("\n", $para)) . '</p>';
        }

        if ($sections && $openSection) {
            $out[] = '</div></section>';
        }

        return implode("\n", $out);
    }

    /** 标题的纯文本：去掉链接、图片、行内代码和强调符号，给锚点和目录当文字 */
    private static function plain(string $text): string
    {
        $text = strip_tags($text);
        $text = preg_replace('/!\[([^\]]*)\]\([^)]*\)/u', '$1', $text) ?? $text;
        $text = preg_replace('/\[([^\]]+)\]\([^)]*\)/u', '$1', $text) ?? $text;
        $text = preg_replace('/`([^`]*)`/u', '$1', $text) ?? $text;
        $text = preg_replace('/\*\*(.+?)\*\*|__(.+?)__/u', '$1$2', $text) ?? $text;
        $text = preg_replace('/\*(.+?)\*|_(.+?)_/u', '$1$2', $text) ?? $text;
        $text = preg_replace('/~~(.+?)~~/u', '$1', $text) ?? $text;

        return trim(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** 锚点：小写、去标点、空白转连字符，重名的按 -1 / -2 递增 */
    private static function anchor(string $text): string
    {
        $id = mb_strtolower($text, 'UTF-8');
        $id = preg_replace('/[^\p{L}\p{N}\s_-]+/u', '', $id) ?? $id;
        $id = preg_replace('/[\s_-]+/u', '-', $id) ?? $id;
        $id = trim($id, '-');
        if ($id === '') {
            $id = 'section';
        }

        $base = $id;
        $n = 0;
        while (isset(self::$anchors[$id])) {
            $n++;
            $id = $base . '-' . $n;
        }
        self::$anchors[$id] = true;

        return $id;
    }

    private static function startsBlock(array $lines, int $i): bool
    {
        $line = $lines[$i];

        return (bool)(
            preg_match('/^\s{0,3}```/', $line)
            || preg_match('/^\s{0,3}(#{1,6})\s+/', $line)
            || preg_match('/^\s{0,3}([-*_])(?:\s*\1){2,}\s*$/', $line)
            || preg_match('/^\s{0,3}>\s?/', $line)
            || self::isListLine($line)
            || self::isTableStart($lines, $i)
            || (Settings::html() && Html::block($line) !== null)
        );
    }

    private static function isListLine(string $line): bool
    {
        return (bool)preg_match('/^\s{0,3}([-*+]|\d+[.)])\s+\S/', $line);
    }

    private static function isTableStart(array $lines, int $i): bool
    {
        if (!isset($lines[$i + 1]) || !str_contains($lines[$i], '|') || !str_contains($lines[$i + 1], '|')) {
            return false;
        }

        $head = self::row($lines[$i]);
        $sep = self::row($lines[$i + 1]);
        if ($head === [] || count($head) !== count($sep)) {
            return false;
        }

        foreach ($sep as $cell) {
            if (!preg_match('/^:?-{3,}:?$/', $cell)) {
                return false;
            }
        }

        return true;
    }

    private static function table(array $lines, int &$i): string
    {
        $head = self::row($lines[$i]);
        $i += 2;

        $body = [];
        $n = count($lines);
        while ($i < $n && trim($lines[$i]) !== '' && str_contains($lines[$i], '|')) {
            $body[] = self::row($lines[$i]);
            $i++;
        }

        $html = '<div class="md-table"><table><thead><tr>';
        foreach ($head as $cell) {
            $html .= '<th>' . self::inline($cell) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($body as $row) {
            $html .= '<tr>';
            foreach ($head as $idx => $_) {
                $html .= '<td>' . self::inline($row[$idx] ?? '') . '</td>';
            }
            $html .= '</tr>';
        }

        return $html . '</tbody></table></div>';
    }

    /**
     * @param array<int, string> $lines
     * @param array{tag: string, end: string} $block
     */
    private static function htmlBlock(array $lines, int &$i, array $block): string
    {
        $raw = [];
        $n = count($lines);

        if ($block['end'] === 'line') {
            $raw[] = $lines[$i];
            $i++;
        } elseif ($block['end'] === 'pre') {
            while ($i < $n) {
                $raw[] = $lines[$i];
                $done = preg_match('/<\/pre\s*>/i', $lines[$i]) === 1;
                $i++;
                if ($done) {
                    break;
                }
            }
        } elseif ($block['end'] === 'comment') {
            while ($i < $n) {
                $raw[] = $lines[$i];
                $done = str_contains($lines[$i], '-->');
                $i++;
                if ($done) {
                    break;
                }
            }
        } else {
            while ($i < $n && trim($lines[$i]) !== '') {
                $raw[] = $lines[$i];
                $i++;
            }
        }

        return Html::sanitize(implode("\n", $raw));
    }

    /** @return string[] */
    private static function row(string $line): array
    {
        $line = trim($line);
        $line = preg_replace('/^\|/', '', $line) ?? $line;
        $line = preg_replace('/\|$/', '', $line) ?? $line;

        $cells = [];
        $current = '';
        $inCode = false;
        $len = strlen($line);

        for ($i = 0; $i < $len; $i++) {
            $char = $line[$i];

            if ($char === '`') {
                $inCode = !$inCode;
                $current .= $char;
                continue;
            }
            if ($char === '\\' && $i + 1 < $len && $line[$i + 1] === '|') {
                $current .= '|';
                $i++;
                continue;
            }
            if ($char === '|' && !$inCode) {
                $cells[] = trim($current);
                $current = '';
                continue;
            }

            $current .= $char;
        }

        $cells[] = trim($current);

        return $cells;
    }

    private static function listBlock(array $lines, int &$i): string
    {
        $n = count($lines);
        $ordered = (bool)preg_match('/^\s{0,3}\d+[.)]\s+/', $lines[$i]);
        $tag = $ordered ? 'ol' : 'ul';
        $items = [];

        while ($i < $n && preg_match('/^(\s{0,3})([-*+]|\d+[.)])\s+(.*)$/', $lines[$i], $m)) {
            if (ctype_digit($m[2][0]) !== $ordered) {
                break;
            }

            $markerIndent = strlen($m[1]);
            $contentIndent = $markerIndent + strlen($m[2]) + 1;
            $item = [$m[3]];
            $i++;

            while ($i < $n) {
                $next = $lines[$i];

                if (trim($next) === '') {
                    if ($i + 1 < $n && preg_match('/^\s{2,}\S/', $lines[$i + 1])) {
                        $item[] = '';
                        $i++;
                        continue;
                    }
                    break;
                }

                if (preg_match('/^(\s*)([-*+]|\d+[.)])\s+/', $next, $nm)) {
                    $indent = strlen($nm[1]);
                    if ($indent <= $markerIndent) {
                        break;
                    }
                    $item[] = substr($next, $indent);
                    $i++;
                    continue;
                }

                if (preg_match('/^\s{2,}\S/', $next)) {
                    $leading = strlen($next) - strlen(ltrim($next));
                    $item[] = substr($next, min($leading, $contentIndent));
                    $i++;
                    continue;
                }

                $item[] = trim($next);
                $i++;
            }

            $items[] = '<li>' . self::blocks($item) . '</li>';
        }

        return '<' . $tag . '>' . implode('', $items) . '</' . $tag . '>';
    }

    private static function inline(string $text): string
    {
        $tokens = [];
        $stash = static function (string $html) use (&$tokens): string {
            $key = "\x01" . count($tokens) . "\x01";
            $tokens[$key] = $html;

            return $key;
        };

        // 行内代码优先，代码里的 <tag> 不当作 HTML
        $text = preg_replace_callback(
            '/`([^`\n]+)`/',
            static fn(array $m): string => $stash(
                '<code>' . htmlspecialchars($m[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</code>'
            ),
            $text
        ) ?? $text;

        $stack = [];
        if (Settings::html()) {
            $text = self::protectHtml($text, $stash, $stack);
        }

        $text = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $text = preg_replace_callback(
            '/!\[([^\]]*)\]\(([^)\s]+)(?:\s+&quot;(.*?)&quot;)?\)/',
            static function (array $m) use ($stash): string {
                $url = self::url($m[2]);
                if ($url === null) {
                    return '![' . $m[1] . '](' . $m[2] . ')';
                }
                $title = isset($m[3]) && $m[3] !== '' ? ' title="' . $m[3] . '"' : '';

                return $stash('<img src="' . $url . '" alt="' . $m[1] . '"' . $title . '>');
            },
            $text
        ) ?? $text;

        $text = preg_replace_callback(
            '/\[([^\]]+)\]\(([^)\s]+)(?:\s+&quot;(.*?)&quot;)?\)/',
            static function (array $m) use ($stash): string {
                $url = self::url($m[2]);
                if ($url === null) {
                    return '[' . $m[1] . '](' . $m[2] . ')';
                }
                $title = isset($m[3]) && $m[3] !== '' ? ' title="' . $m[3] . '"' : '';

                return $stash('<a href="' . $url . '"' . $title . ' rel="noopener">' . $m[1] . '</a>');
            },
            $text
        ) ?? $text;

        // <https://example.com> 标准自动链接
        $text = preg_replace_callback(
            '/&lt;((?:https?|mailto):[^\s<>]+?)&gt;/',
            static function (array $m) use ($stash): string {
                $href = self::url($m[1]);

                return $href === null
                    ? $m[0]
                    : $stash('<a href="' . $href . '" rel="noopener">' . $m[1] . '</a>');
            },
            $text
        ) ?? $text;

        $text = preg_replace_callback(
            '~(?<![\w"/])(https?://[A-Za-z0-9\-._\~:/?#\[\]@!$&\'()*+,;=%]+)~',
            static function (array $m) use ($stash): string {
                $tail = '';
                $raw = $m[1];
                // 收尾的 HTML 实体（&gt; 等）不属于地址
                if (preg_match('/^(.*?)((?:&(?:[a-z]+|#\d+|#x[0-9a-f]+);)+)$/i', $raw, $parts)) {
                    $raw = $parts[1];
                    $tail = $parts[2];
                }
                $url = rtrim($raw, '.,!?)。，；：！？');
                $tail = substr($raw, strlen($url)) . $tail;
                $href = self::url($url);

                return $href === null
                    ? $m[1]
                    : $stash('<a href="' . $href . '" rel="noopener">' . $url . '</a>') . $tail;
            },
            $text
        ) ?? $text;

        $text = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $text) ?? $text;
        $text = preg_replace('/(?<!\*)\*(?!\s)(.+?)(?<!\s)\*(?!\*)/s', '<em>$1</em>', $text) ?? $text;
        $text = preg_replace('/~~(.+?)~~/s', '<del>$1</del>', $text) ?? $text;

        $text = preg_replace('/ {2,}\n[ \t]*/', '<br>', $text) ?? $text;
        $text = str_replace("\n", ' ', $text);

        foreach (array_reverse($stack) as $tag) {
            $text .= '</' . $tag . '>';
        }

        return self::restoreTokens($text, $tokens);
    }

    /** @param array<string, string> $tokens */
    private static function restoreTokens(string $text, array $tokens): string
    {
        for ($i = 0; $i < 10; $i++) {
            $next = strtr($text, $tokens);
            if ($next === $text) {
                break;
            }
            $text = $next;
        }

        return $text;
    }

    /** @param array<int, string> $stack 当前还没闭合的行内标签 */
    private static function protectHtml(string $text, callable $stash, array &$stack): string
    {
        $pattern = '/<!-->|<!--->|<!--.*?-->|<\?.*?\?>|<!\[CDATA\[.*?\]\]>'
            . '|<![A-Za-z][^>]*>|<\/[A-Za-z][A-Za-z0-9-]*\s*>'
            . '|<[A-Za-z][A-Za-z0-9-]*(?:\s+[A-Za-z_:][A-Za-z0-9_.:-]*'
            . '(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'=<>`]+))?)*\s*\/?>/s';

        return (string)preg_replace_callback(
            $pattern,
            static function (array $m) use ($stash, &$stack): string {
                $raw = $m[0];

                // 注释、声明、处理指令和 CDATA 直接丢掉
                if ($raw[1] === '!' || $raw[1] === '?') {
                    return '';
                }

                $info = Html::tag($raw);
                if ($info === null) {
                    return $stash(htmlspecialchars($raw, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
                }

                if ($info['kind'] === 'close') {
                    if (end($stack) !== $info['name']) {
                        return $stash(htmlspecialchars($raw, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
                    }
                    array_pop($stack);
                } elseif ($info['kind'] === 'open') {
                    $stack[] = $info['name'];
                }

                return $stash($info['html']);
            },
            $text
        );
    }

    private static function url(string $url): ?string
    {
        $url = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $url = trim((string)preg_replace('/[\x00-\x1F\x7F]/', '', $url));

        if ($url === '' || preg_match('#^[\\\\/]{2}#', $url) === 1) {
            return null;
        }

        if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $url)) {
            if (!preg_match('/^(https?|mailto):/i', $url)) {
                return null;
            }
        }

        return htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
