<?php
/*
 * Copyright (c) 2025-2026 Yunyun (Wang Yaoze)
 * Licensed under the Apache License, Version 2.0.
 * See the LICENSE file in this repository for the full text.
 * Source: https://github.com/NomenID/plugin-pages
 * Project: https://nomenid.org/w/plugin-pages
 */


namespace Nomen\Plugin\Pages;

use Nomen\Src\ActivityLog;
use Nomen\Src\Cache;
use Nomen\Src\Cli\Sql;
use Nomen\Src\Database;
use Nomen\Src\NomenCode;
use Nomen\Src\Time;
use PDO;
use PDOException;

class Store
{
    /** 站内 404 页面固定用这个地址 */
    public const NOT_FOUND_SLUG = '404';

    /** 文档首页：/w 显示这一页，和别的页面一样存在 pages 表里 */
    public const MAIN_PAGE_SLUG = 'nomenpages:main_page';

    public const MAIN_PAGE_TITLE = 'NomenPages:Main Page';

    private const CACHE_TTL = 600;

    private static bool $ready = false;

    public static function db(): PDO
    {
        $db = Database::getInstance();

        if (self::$ready) {
            return $db;
        }

        $dialect = Database::dialectFor($db);
        $exists = $dialect->tableExists($db, 'pages');

        $ddl = $dialect->isSqlite()
            ? "CREATE TABLE IF NOT EXISTS pages (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                slug TEXT NOT NULL COLLATE NOCASE,
                title TEXT NOT NULL,
                summary TEXT NOT NULL DEFAULT '',
                body TEXT NOT NULL,
                status INTEGER NOT NULL DEFAULT 1,
                sort_order INTEGER NOT NULL DEFAULT 0,
                updated_by INTEGER DEFAULT NULL,
                created_at TEXT NOT NULL DEFAULT '',
                updated_at TEXT NOT NULL DEFAULT ''
            );
            CREATE UNIQUE INDEX IF NOT EXISTS idx_pages_slug ON pages (slug);
            CREATE INDEX IF NOT EXISTS idx_pages_status_order ON pages (status, sort_order);
            CREATE TRIGGER IF NOT EXISTS pages__insert_defaults AFTER INSERT ON pages
            BEGIN
              UPDATE pages SET
                created_at = CASE WHEN NEW.created_at IS NULL OR NEW.created_at = '' THEN datetime('now','localtime') ELSE NEW.created_at END,
                updated_at = CASE WHEN NEW.updated_at IS NULL OR NEW.updated_at = '' THEN datetime('now','localtime') ELSE NEW.updated_at END
              WHERE rowid = NEW.rowid;
            END;
            CREATE TRIGGER IF NOT EXISTS pages__updated_at AFTER UPDATE ON pages
            WHEN NEW.updated_at = OLD.updated_at
            BEGIN
              UPDATE pages SET updated_at = datetime('now','localtime') WHERE rowid = NEW.rowid;
            END;"
            : 'CREATE TABLE IF NOT EXISTS `pages` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `slug` VARCHAR(191) NOT NULL,
                `title` VARCHAR(255) NOT NULL,
                `summary` VARCHAR(500) NOT NULL DEFAULT \'\',
                `body` MEDIUMTEXT NOT NULL,
                `status` TINYINT UNSIGNED NOT NULL DEFAULT 1,
                `sort_order` INT NOT NULL DEFAULT 0,
                `updated_by` INT UNSIGNED DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_pages_slug` (`slug`),
                KEY `idx_pages_status_order` (`status`, `sort_order`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        foreach (Sql::splitStatements($ddl) as $statement) {
            $db->exec($statement);
        }

        $menuDdl = $dialect->isSqlite()
            ? 'CREATE TABLE IF NOT EXISTS page_menus (
                path TEXT PRIMARY KEY,
                title TEXT NOT NULL DEFAULT \'\',
                summary TEXT NOT NULL DEFAULT \'\',
                sort_order INTEGER DEFAULT NULL,
                mode TEXT NOT NULL DEFAULT \'manual\',
                items TEXT NOT NULL DEFAULT \'\',
                enabled INTEGER NOT NULL DEFAULT 1,
                updated_at TEXT NOT NULL DEFAULT \'\'
            )'
            : 'CREATE TABLE IF NOT EXISTS `page_menus` (
                `path` VARCHAR(191) NOT NULL,
                `title` VARCHAR(255) NOT NULL DEFAULT \'\',
                `summary` VARCHAR(500) NOT NULL DEFAULT \'\',
                `sort_order` INT DEFAULT NULL,
                `mode` VARCHAR(10) NOT NULL DEFAULT \'manual\',
                `items` MEDIUMTEXT NOT NULL,
                `enabled` TINYINT UNSIGNED NOT NULL DEFAULT 1,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`path`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        $db->exec($menuDdl);
        self::ensureMenuColumns($db, $dialect);

        $navDdl = $dialect->isSqlite()
            ? 'CREATE TABLE IF NOT EXISTS page_nav (
                id INTEGER PRIMARY KEY,
                items TEXT NOT NULL DEFAULT \'\',
                updated_at TEXT NOT NULL DEFAULT \'\'
            )'
            : 'CREATE TABLE IF NOT EXISTS `page_nav` (
                `id` TINYINT UNSIGNED NOT NULL,
                `items` MEDIUMTEXT NOT NULL,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        $db->exec($navDdl);
        self::seedNav($db);

        $metaDdl = $dialect->isSqlite()
            ? 'CREATE TABLE IF NOT EXISTS page_meta (
                name TEXT PRIMARY KEY,
                value TEXT NOT NULL DEFAULT \'\'
            )'
            : 'CREATE TABLE IF NOT EXISTS `page_meta` (
                `name` VARCHAR(64) NOT NULL,
                `value` VARCHAR(255) NOT NULL DEFAULT \'\',
                PRIMARY KEY (`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        $db->exec($metaDdl);

        $revisionDdl = $dialect->isSqlite()
            ? "CREATE TABLE IF NOT EXISTS page_revisions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                page_id INTEGER NOT NULL DEFAULT 0,
                slug TEXT NOT NULL DEFAULT '',
                title TEXT NOT NULL DEFAULT '',
                summary TEXT NOT NULL DEFAULT '',
                body TEXT NOT NULL DEFAULT '',
                status INTEGER NOT NULL DEFAULT 1,
                sort_order INTEGER NOT NULL DEFAULT 0,
                editor_id INTEGER DEFAULT NULL,
                editor_name TEXT NOT NULL DEFAULT '',
                note TEXT NOT NULL DEFAULT '',
                action TEXT NOT NULL DEFAULT 'update',
                review_status TEXT NOT NULL DEFAULT 'approved',
                base_revision_id INTEGER DEFAULT NULL,
                created_at TEXT NOT NULL DEFAULT ''
            );
            CREATE INDEX IF NOT EXISTS idx_page_revisions_page ON page_revisions (page_id, id);
            CREATE INDEX IF NOT EXISTS idx_page_revisions_review ON page_revisions (review_status, id);"
            : 'CREATE TABLE IF NOT EXISTS `page_revisions` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `page_id` INT UNSIGNED NOT NULL DEFAULT 0,
                `slug` VARCHAR(191) NOT NULL DEFAULT \'\',
                `title` VARCHAR(255) NOT NULL DEFAULT \'\',
                `summary` VARCHAR(500) NOT NULL DEFAULT \'\',
                `body` MEDIUMTEXT NOT NULL,
                `status` TINYINT UNSIGNED NOT NULL DEFAULT 1,
                `sort_order` INT NOT NULL DEFAULT 0,
                `editor_id` INT UNSIGNED DEFAULT NULL,
                `editor_name` VARCHAR(64) NOT NULL DEFAULT \'\',
                `note` VARCHAR(255) NOT NULL DEFAULT \'\',
                `action` VARCHAR(16) NOT NULL DEFAULT \'update\',
                `review_status` VARCHAR(16) NOT NULL DEFAULT \'approved\',
                `base_revision_id` INT UNSIGNED DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_page_revisions_page` (`page_id`, `id`),
                KEY `idx_page_revisions_review` (`review_status`, `id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        foreach (Sql::splitStatements($revisionDdl) as $statement) {
            $db->exec($statement);
        }

        self::$ready = true;

        if (!$exists) {
            self::seed($db);
        }

        return $db;
    }

    /** @return array<int, array> */
    public static function all(bool $includeDrafts = false): array
    {
        $sql = 'SELECT id, slug, title, summary, status, sort_order, updated_at FROM pages';
        if (!$includeDrafts) {
            $sql .= ' WHERE status = 1';
        }
        $sql .= ' ORDER BY sort_order ASC, id ASC';

        $key = 'pages:v' . Cache::generation('pages') . ':all:' . ($includeDrafts ? 'drafts' : 'public');

        return Cache::remember($key, self::CACHE_TTL, static fn(): array => self::db()->query($sql)->fetchAll());
    }

    public static function find(string $slug, bool $includeDrafts = false): ?array
    {
        $key = 'pages:v' . Cache::generation('pages') . ':find:' . ($includeDrafts ? 'drafts' : 'public') . ':' . md5($slug);

        return Cache::remember($key, self::CACHE_TTL, static function () use ($slug, $includeDrafts): ?array {
            $stmt = self::db()->prepare(
                'SELECT * FROM pages WHERE slug = :slug' . ($includeDrafts ? '' : ' AND status = 1') . ' LIMIT 1'
            );
            $stmt->execute([':slug' => $slug]);
            $page = $stmt->fetch();

            return $page ?: null;
        });
    }

    public static function findById(int $id): ?array
    {
        $stmt = self::db()->prepare('SELECT * FROM pages WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $page = $stmt->fetch();

        return $page ?: null;
    }

    /** 后台按标题 / 地址找人，最多 50 条 */
    public static function search(string $query, bool $includeDrafts = true, int $limit = 50): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $key = 'pages:v' . Cache::generation('pages') . ':search:'
            . ($includeDrafts ? 'drafts' : 'public') . ':' . md5($query) . ':' . $limit;

        return Cache::remember($key, 300, static function () use ($query, $includeDrafts, $limit): array {
            $like = '%' . $query . '%';
            $sql = 'SELECT id, slug, title, summary, status, sort_order, updated_at FROM pages
                    WHERE (slug LIKE :slug OR title LIKE :title)';
            if (!$includeDrafts) {
                $sql .= ' AND status = 1';
            }
            $sql .= ' ORDER BY title ASC, id ASC LIMIT ' . max(1, min(100, $limit));

            $stmt = self::db()->prepare($sql);
            $stmt->execute([':slug' => $like, ':title' => $like]);

            return $stmt->fetchAll();
        });
    }

    public static function slugExists(string $slug, ?int $ignoreId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM pages WHERE slug = :slug';
        $params = [':slug' => $slug];

        if ($ignoreId !== null) {
            $sql .= ' AND id != :id';
            $params[':id'] = $ignoreId;
        }

        $stmt = self::db()->prepare($sql);
        $stmt->execute($params);

        return (int)$stmt->fetchColumn() > 0;
    }

    public static function create(array $data, int $userId): int
    {
        $stmt = self::db()->prepare(
            'INSERT INTO pages (slug, title, summary, body, status, sort_order, updated_by)
             VALUES (:slug, :title, :summary, :body, :status, :sort_order, :updated_by)'
        );
        $stmt->execute([
            ':slug' => $data['slug'],
            ':title' => $data['title'],
            ':summary' => $data['summary'],
            ':body' => $data['body'],
            ':status' => $data['status'],
            ':sort_order' => $data['sort_order'],
            ':updated_by' => $userId,
        ]);

        $id = (int)self::db()->lastInsertId();
        self::bump();

        return $id;
    }

    public static function update(int $id, array $data, int $userId): void
    {
        $stmt = self::db()->prepare(
            'UPDATE pages
             SET slug = :slug, title = :title, summary = :summary, body = :body,
                 status = :status, sort_order = :sort_order, updated_by = :updated_by, updated_at = NOW()
             WHERE id = :id'
        );
        $stmt->execute([
            ':slug' => $data['slug'],
            ':title' => $data['title'],
            ':summary' => $data['summary'],
            ':body' => $data['body'],
            ':status' => $data['status'],
            ':sort_order' => $data['sort_order'],
            ':updated_by' => $userId,
            ':id' => $id,
        ]);

        self::bump();
    }

    public static function delete(int $id): void
    {
        $stmt = self::db()->prepare('DELETE FROM pages WHERE id = :id');
        $stmt->execute([':id' => $id]);

        self::bump();
    }

    /** 页面或目录变了，列表 / 侧边栏 / 版本的旧缓存整体作废 */
    private static function bump(): void
    {
        Cache::bump('pages');
    }

    /** @return array<int, array> 最近的版本在前 */
    public static function revisions(int $pageId): array
    {
        $key = 'pages:v' . Cache::generation('pages') . ':revs:' . $pageId;

        return Cache::remember($key, self::CACHE_TTL, static function () use ($pageId): array {
            $stmt = self::db()->prepare(
                'SELECT * FROM page_revisions WHERE page_id = :id ORDER BY id DESC LIMIT 500'
            );
            $stmt->execute([':id' => $pageId]);

            return $stmt->fetchAll();
        });
    }

    /** @return array<int, array> 所有待审改动，新的在前 */
    public static function pendingRevisions(): array
    {
        $key = 'pages:v' . Cache::generation('pages') . ':pending';

        return Cache::remember($key, self::CACHE_TTL, static function (): array {
            $stmt = self::db()->query(
                "SELECT * FROM page_revisions WHERE review_status = 'pending' ORDER BY id DESC LIMIT 200"
            );

            return $stmt->fetchAll();
        });
    }

    public static function pendingCount(): int
    {
        $key = 'pages:v' . Cache::generation('pages') . ':pending-count';

        return (int)Cache::remember($key, self::CACHE_TTL, static function (): int {
            return (int)self::db()->query(
                "SELECT COUNT(*) FROM page_revisions WHERE review_status = 'pending'"
            )->fetchColumn();
        });
    }

    /** @return array<int, array> 全站最近的修改，后台概览用 */
    public static function recentRevisions(int $limit = 20): array
    {
        $limit = max(1, min(100, $limit));
        $key = 'pages:v' . Cache::generation('pages') . ':recent:' . $limit;

        return Cache::remember($key, 300, static function () use ($limit): array {
            $stmt = self::db()->query(
                "SELECT * FROM page_revisions WHERE review_status != 'rejected' ORDER BY id DESC LIMIT " . $limit
            );

            return $stmt->fetchAll();
        });
    }

    public static function revision(int $id): ?array
    {
        $stmt = self::db()->prepare('SELECT * FROM page_revisions WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $revision = $stmt->fetch();

        return $revision ?: null;
    }

    public static function latestRevisionId(int $pageId): int
    {
        $stmt = self::db()->prepare(
            "SELECT id FROM page_revisions WHERE page_id = :id AND review_status = 'approved' ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute([':id' => $pageId]);

        return (int)($stmt->fetchColumn() ?: 0);
    }

    public static function recordRevision(
        array $page,
        array $data,
        int $userId,
        string $note,
        string $action,
        string $reviewStatus,
        ?int $baseRevisionId = null
    ): int {
        $stmt = self::db()->prepare(
            'INSERT INTO page_revisions
             (page_id, slug, title, summary, body, status, sort_order, editor_id, editor_name, note,
              action, review_status, base_revision_id, created_at)
             VALUES (:page, :slug, :title, :summary, :body, :status, :sort, :uid, :uname, :note,
                     :action, :review, :base, :created)'
        );
        $stmt->execute([
            ':page' => (int)($page['id'] ?? 0),
            ':slug' => (string)$data['slug'],
            ':title' => (string)$data['title'],
            ':summary' => (string)$data['summary'],
            ':body' => (string)$data['body'],
            ':status' => (int)$data['status'],
            ':sort' => (int)$data['sort_order'],
            ':uid' => $userId > 0 ? $userId : null,
            ':uname' => self::userName($userId),
            ':note' => mb_substr($note, 0, 255),
            ':action' => $action,
            ':review' => $reviewStatus,
            ':base' => $baseRevisionId,
            ':created' => Time::now(),
        ]);

        $id = (int)self::db()->lastInsertId();
        self::bump();
        self::pruneRevisions((int)($page['id'] ?? 0));

        return $id;
    }

    public static function markRevision(int $id, string $reviewStatus): void
    {
        $stmt = self::db()->prepare('UPDATE page_revisions SET review_status = :status WHERE id = :id');
        $stmt->execute([':status' => $reviewStatus, ':id' => $id]);
        self::bump();
    }

    /** 页面已经直接保存 / 批准了，同一页剩下的待审版本作废，避免之后又盖回去 */
    public static function rejectPending(int $pageId, ?int $exceptId = null): void
    {
        $sql = "UPDATE page_revisions SET review_status = 'rejected'
                WHERE page_id = :id AND review_status = 'pending'";
        $params = [':id' => $pageId];
        if ($exceptId !== null) {
            $sql .= ' AND id != :except';
            $params[':except'] = $exceptId;
        }

        $stmt = self::db()->prepare($sql);
        $stmt->execute($params);
        self::bump();
    }

    /** 只裁剪已审 / 已拒的旧版本，待审改动一条都不删 */
    private static function pruneRevisions(int $pageId): void
    {
        $keep = Settings::revisionLimit();
        if ($pageId <= 0 || $keep <= 0) {
            return;
        }

        $stmt = self::db()->prepare(
            "SELECT id FROM page_revisions WHERE page_id = :id AND review_status != 'pending' ORDER BY id DESC"
        );
        $stmt->execute([':id' => $pageId]);
        $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (count($ids) <= $keep) {
            return;
        }

        $old = array_slice($ids, $keep);
        foreach (array_chunk($old, 500) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            $delete = self::db()->prepare('DELETE FROM page_revisions WHERE id IN (' . $in . ')');
            $delete->execute(array_map('intval', $chunk));
        }
    }

    /** 管理员删掉一条版本记录；页面正文不受影响 */
    public static function deleteRevision(int $id): bool
    {
        $stmt = self::db()->prepare('DELETE FROM page_revisions WHERE id = :id');
        $stmt->execute([':id' => $id]);
        if ($stmt->rowCount() < 1) {
            return false;
        }

        self::bump();

        return true;
    }

    /** 清空一页的全部历史，返回实际删掉的条数 */
    public static function clearRevisions(int $pageId): int
    {
        $stmt = self::db()->prepare('DELETE FROM page_revisions WHERE page_id = :id');
        $stmt->execute([':id' => $pageId]);
        $count = $stmt->rowCount();
        if ($count > 0) {
            self::bump();
        }

        return $count;
    }

    public static function userName(int $userId): string
    {
        if ($userId <= 0) {
            return '';
        }

        $stmt = self::db()->prepare('SELECT username FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);

        return (string)($stmt->fetchColumn() ?: '');
    }

    public static function makeSlug(string $value): string
    {
        $value = strtolower(trim($value));
        $segments = [];

        foreach (explode('/', $value) as $segment) {
            // 标题里的空格写成下划线；冒号留给 NomenPages:Main Page 这种前缀
            $segment = preg_replace('/\s+/u', '_', $segment) ?? '';
            $segment = preg_replace('/[^a-z0-9._:-]+/', '-', $segment) ?? '';
            $segment = trim($segment, '.-_:');
            if ($segment !== '') {
                $segments[] = $segment;
            }
        }

        return substr(implode('/', $segments), 0, 191);
    }

    public static function meta(string $name): ?string
    {
        $stmt = self::db()->prepare('SELECT value FROM page_meta WHERE name = :name LIMIT 1');
        $stmt->execute([':name' => $name]);
        $value = $stmt->fetchColumn();

        return $value === false ? null : (string)$value;
    }

    public static function setMeta(string $name, string $value): void
    {
        $db = self::db();
        $sql = 'INSERT INTO page_meta (name, value) VALUES (:name, :value) '
            . Database::dialectFor($db)->upsert(['name'], 'value = :updated');
        $stmt = $db->prepare($sql);
        $stmt->execute([':name' => $name, ':value' => $value, ':updated' => $value]);
    }

    /**
     * 文档首页按普通页面存在库里。装好 / 升级后第一次打开 /w 时补建；
     * 建过一次就记进 page_meta，之后删掉首页也不会再自己长回来。
     */
    public static function ensureMainPage(): bool
    {
        self::db();

        if (self::meta('main_page_seeded') !== null) {
            return false;
        }

        $created = false;

        try {
            if (self::find(self::MAIN_PAGE_SLUG, true) === null) {
                $page = self::pageFromSeedFile(__DIR__ . '/../content/main-page.md');
                if ($page === null) {
                    return false;
                }

                $page['slug'] = self::MAIN_PAGE_SLUG;
                $page['title'] = self::MAIN_PAGE_TITLE;
                self::create($page, 0);
                $created = true;
            }

            self::setMeta('main_page_seeded', Time::now());
        } catch (\Throwable $e) {
            error_log('[pages] 创建文档首页失败：' . $e->getMessage());

            return false;
        }

        return $created;
    }

    /** 只补缺，不覆盖已经在库里改过的页面。 */
    public static function sync(): int
    {
        $inserted = self::seed(self::db());
        if ($inserted > 0) {
            self::bump();
        }

        return $inserted;
    }

    private static function seed(PDO $db): int
    {
        $files = glob(__DIR__ . '/../content/*.md') ?: [];
        sort($files);
        $inserted = 0;
        $sql = Database::dialectFor($db)->insertIgnore(
            'INSERT IGNORE INTO pages (slug, title, summary, body, status, sort_order)
             VALUES (:slug, :title, :summary, :body, 1, :sort_order)'
        );

        foreach ($files as $file) {
            $page = self::pageFromSeedFile($file);
            if ($page === null) {
                continue;
            }
            // 首页建过一次就不再补；站长删掉它是有意的
            if ($page['slug'] === self::MAIN_PAGE_SLUG && self::meta('main_page_seeded') !== null) {
                continue;
            }

            $stmt = $db->prepare($sql);
            $stmt->execute([
                ':slug' => $page['slug'],
                ':title' => $page['title'],
                ':summary' => $page['summary'],
                ':body' => $page['body'],
                ':sort_order' => $page['sort_order'],
            ]);
            $inserted += $stmt->rowCount();
        }

        return $inserted;
    }

    /** @return array{slug:string,title:string,summary:string,body:string,status:int,sort_order:int}|null */
    private static function pageFromSeedFile(string $file): ?array
    {
        if (!is_file($file)) {
            return null;
        }

        $raw = (string)file_get_contents($file);
        [$meta, $body] = self::frontmatter($raw);

        $slug = self::makeSlug((string)($meta['slug'] ?? basename($file, '.md')));
        if ($slug === '') {
            return null;
        }

        $title = trim((string)($meta['title'] ?? str_replace('-', ' ', ucfirst($slug))));
        if ($title === '') {
            return null;
        }

        return [
            'slug' => $slug,
            'title' => $title,
            'summary' => trim((string)($meta['summary'] ?? '')),
            'body' => $body,
            'status' => 1,
            'sort_order' => (int)($meta['sort'] ?? 0),
        ];
    }

    /**
     * 文档首页的条目：顶层页面各自一项，子目录合成一项（优先用目录记录，其次用 index 页当标题）。
     *
     * @return array<int, array{type: string, title: string, summary: string, status: int, count: int, href: string}>
     */
    public static function indexGroups(bool $includeDrafts = false): array
    {
        $groups = [];

        foreach (self::all($includeDrafts) as $page) {
            $slug = (string)$page['slug'];
            if ($slug === self::NOT_FOUND_SLUG || self::isInternal($slug)) {
                continue;
            }

            $pos = strpos($slug, '/');

            if ($pos === false) {
                $groups['p:' . $slug] = [
                    'type' => 'page',
                    'title' => (string)$page['title'],
                    'summary' => (string)$page['summary'],
                    'status' => (int)$page['status'],
                    'count' => 1,
                    'href' => $slug,
                    'sort' => (int)$page['sort_order'],
                ];
                continue;
            }

            $dir = substr($slug, 0, $pos);
            $key = 'd:' . $dir;
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'type' => 'dir', 'title' => self::humanize($dir), 'summary' => '', 'status' => 1,
                    'count' => 0, 'href' => $dir, 'sort' => PHP_INT_MAX,
                ];
            }
            $groups[$key]['count']++;

            if ($slug === $dir . '/index') {
                $groups[$key]['title'] = (string)$page['title'];
                $groups[$key]['summary'] = (string)$page['summary'];
                $groups[$key]['status'] = (int)$page['status'];
                $groups[$key]['sort'] = (int)$page['sort_order'];
            } else {
                $groups[$key]['sort'] = min($groups[$key]['sort'], (int)$page['sort_order']);
            }
        }

        foreach ($groups as $key => $group) {
            if ($group['type'] !== 'dir') {
                continue;
            }
            $row = self::menuRow(substr($key, 2));
            if ($row === null) {
                continue;
            }
            if (trim((string)$row['title']) !== '') {
                $groups[$key]['title'] = (string)$row['title'];
            }
            if (trim((string)$row['summary']) !== '') {
                $groups[$key]['summary'] = (string)$row['summary'];
            }
            if ($row['sort_order'] !== null) {
                $groups[$key]['sort'] = (int)$row['sort_order'];
            }
        }

        $out = array_values($groups);
        usort($out, static fn(array $a, array $b): int => [$a['sort'], $a['title']] <=> [$b['sort'], $b['title']]);

        return $out;
    }

    /** @return array{0: array<string, string>, 1: string} */
    private static function frontmatter(string $raw): array
    {
        if (!preg_match('/^---\R(.*?)\R---\R?(.*)$/su', $raw, $m)) {
            return [[], $raw];
        }

        $meta = [];
        foreach (preg_split('/\R/u', $m[1]) ?: [] as $line) {
            if (preg_match('/^([A-Za-z0-9_-]+):\s*(.*)$/u', $line, $kv)) {
                $meta[$kv[1]] = trim($kv[2], " \t\"'");
            }
        }

        return [$meta, $m[2]];
    }

    /** 某个目录挂了菜单就返回条目树，没挂返回 null */
    public static function menu(string $path): ?array
    {
        $row = self::menuRow($path);
        if ($row === null || (int)$row['enabled'] !== 1) {
            return null;
        }

        $items = json_decode((string)$row['items'], true);

        return is_array($items) ? $items : null;
    }

    /**
     * 全站文档共用的导航条目。顺序就是后台排好的顺序，
     * 条目形状 ['label' => ..., 'href' => ...]；href 是页面 slug、站内路径或完整网址。
     *
     * @return array<int, array{label: string, href: string}>
     */
    public static function nav(): array
    {
        $key = 'pages:v' . Cache::generation('pages') . ':nav';

        return Cache::remember($key, 600, static function (): array {
            $page = self::find('_nav');
            if ($page !== null) {
                $items = self::navFromText((string)$page['body']);
                if ($items !== []) {
                    return $items;
                }
            }

            $out = self::savedNav();

            return $out !== [] ? $out : self::autoNav();
        });
    }

    /** 后台保存的条目，不含自动生成，也不看 _nav 页面。 */
    public static function manualNav(): array
    {
        return self::savedNav();
    }

    /** @return array<int, array{label: string, href: string}> */
    private static function savedNav(): array
    {
        $key = 'pages:v' . Cache::generation('pages') . ':nav-manual';

        return Cache::remember($key, 600, static function (): array {
            try {
                $stmt = self::db()->query('SELECT items FROM page_nav WHERE id = 1 LIMIT 1');
                $raw = $stmt->fetchColumn();
            } catch (PDOException $e) {
                error_log('[pages] 读取导航失败：' . $e->getMessage());
                $raw = null;
            }

            $items = is_string($raw) ? json_decode($raw, true) : [];
            $out = [];
            foreach ((array)$items as $item) {
                if (!is_array($item)) {
                    continue;
                }

                $label = trim((string)($item['label'] ?? ''));
                $href = trim((string)($item['href'] ?? ''));
                if ($label === '' || $href === '') {
                    continue;
                }

                $out[] = ['label' => mb_substr($label, 0, 120), 'href' => mb_substr($href, 0, 500)];
            }

            return $out;
        });
    }

    /** 模板页只认 templates/ 下的已发布页面。 */
    public static function templateSource(mixed $value, string $name, array $context = []): ?string
    {
        $name = preg_replace('/^template\s*:\s*/i', '', trim($name)) ?? $name;
        $name = strtolower(trim($name, "/ \t"));

        if ($name === '' || str_contains($name, '..') || !preg_match('#^[a-z0-9][a-z0-9_./-]*$#', $name)) {
            return null;
        }

        $page = self::find('templates/' . $name);

        return $page === null ? null : (string)$page['body'];
    }

    /** 站内保留页：下划线开头的配置页、templates/ 模板和文档首页，不进索引、导航和 sitemap。 */
    public static function isInternal(string $slug): bool
    {
        $slug = strtolower(trim($slug, '/'));

        return $slug !== '' && ($slug[0] === '_'
            || str_starts_with($slug, 'templates/')
            || str_starts_with($slug, 'template:')
            || $slug === self::MAIN_PAGE_SLUG);
    }

    /**
     * 站长在 _nav 页面里用 @nav 指令排导航：
     * @nav|label=入门|href=/w/install
     * @nav|label=Windows|href=/w/install/windows|level=2
     *
     * @return array<int, array<string, mixed>>
     */
    private static function navFromText(string $text): array
    {
        $parsed = NomenCode::parse($text, ['nav' => true]);
        $flat = [];

        foreach ((array)($parsed['directives'] ?? []) as $directive) {
            if (!is_array($directive) || ($directive['name'] ?? '') !== 'nav') {
                continue;
            }

            $args = (array)($directive['args'] ?? []);
            $label = trim((string)($args['label'] ?? ($directive['positional'][0] ?? '')));
            $href = trim((string)($args['href'] ?? ($directive['positional'][1] ?? '')));
            if ($label === '' || $href === '') {
                continue;
            }

            $flat[] = [
                'level' => max(1, min(4, (int)($args['level'] ?? 1))),
                'label' => mb_substr($label, 0, 120),
                'href'  => mb_substr($href, 0, 500),
            ];
        }

        if ($flat === []) {
            return [];
        }

        $index = 0;

        return self::navTree($flat, $index, 1);
    }

    /**
     * @param array<int, array{level:int,label:string,href:string}> $flat
     * @return array<int, array<string, mixed>>
     */
    private static function navTree(array $flat, int &$index, int $level): array
    {
        $items = [];
        $count = count($flat);

        while ($index < $count) {
            $row = $flat[$index];
            if ($row['level'] < $level) {
                break;
            }
            if ($row['level'] > $level) {
                $index++;
                continue;
            }

            $index++;
            $items[] = [
                'label'    => $row['label'],
                'href'     => $row['href'],
                'children' => self::navTree($flat, $index, $level + 1),
            ];
        }

        return $items;
    }

    /** 没有手写导航时按页面树生成；目录标题取 <目录>/index 页的标题。 */
    private static function autoNav(): array
    {
        $nodes = [];

        foreach (self::all() as $page) {
            $slug = trim((string)$page['slug'], '/');
            if ($slug === '' || $slug === self::NOT_FOUND_SLUG || self::isInternal($slug)) {
                continue;
            }

            $segments = explode('/', $slug);
            $last = count($segments) - 1;
            $path = '';
            $ref = &$nodes;

            foreach ($segments as $index => $segment) {
                $path = $path === '' ? $segment : $path . '/' . $segment;
                if (!isset($ref[$path])) {
                    $ref[$path] = [
                        'label'    => self::humanize($segment),
                        'href'     => $path,
                        'children' => [],
                    ];
                }

                if ($index === $last) {
                    $ref[$path]['label'] = (string)$page['title'];
                    $ref[$path]['href'] = $path;
                } else {
                    $ref = &$ref[$path]['children'];
                }
            }
            unset($ref);
        }

        foreach ($nodes as $path => &$node) {
            $indexSlug = $path . '/index';
            if (isset($node['children'][$indexSlug])) {
                $node['label'] = (string)$node['children'][$indexSlug]['label'];
            }
        }
        unset($node);

        return array_values($nodes);
    }

    /** @param array<int, array{label: string, href: string}> $items */
    public static function saveNav(array $items): void
    {
        $clean = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $label = trim((string)($item['label'] ?? ''));
            $href = trim((string)($item['href'] ?? ''));
            if ($label === '' || $href === '') {
                continue;
            }
            $clean[] = [
                'label' => mb_substr($label, 0, 120),
                'href'  => mb_substr($href, 0, 500),
            ];
        }

        $encoded = (string)json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $db = self::db();

        if (self::navRowExists()) {
            $stmt = $db->prepare('UPDATE page_nav SET items = :items, updated_at = ' . Database::dialectFor($db)->now() . ' WHERE id = 1');
            $stmt->execute([':items' => $encoded]);
        } else {
            $stmt = $db->prepare('INSERT INTO page_nav (id, items) VALUES (1, :items)');
            $stmt->execute([':items' => $encoded]);
        }

        self::bump();
    }

    private static function navRowExists(): bool
    {
        try {
            $stmt = self::db()->query('SELECT 1 FROM page_nav WHERE id = 1');

            return (bool)$stmt->fetchColumn();
        } catch (PDOException) {
            return false;
        }
    }

    /** 第一次升级到全局导航时，把根目录那份手动菜单摊平搬过来，别让老站突然没有侧栏 */
    private static function seedNav(PDO $db): void
    {
        try {
            if ($db->query('SELECT 1 FROM page_nav WHERE id = 1')->fetchColumn()) {
                return;
            }

            $row = $db->query("SELECT items, enabled FROM page_menus WHERE path = '' LIMIT 1")->fetch();
            if (!$row || (int)$row['enabled'] !== 1) {
                return;
            }

            $items = json_decode((string)$row['items'], true);
            if (!is_array($items)) {
                return;
            }

            $flat = [];
            self::flattenNav($items, $flat);
            if ($flat === []) {
                return;
            }

            $stmt = $db->prepare('INSERT INTO page_nav (id, items) VALUES (1, :items)');
            $stmt->execute([':items' => (string)json_encode($flat, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        } catch (PDOException $e) {
            error_log('[pages] 迁移旧导航失败：' . $e->getMessage());
        }
    }

    /** @param array<int, array{label:string, href:string}> $out */
    private static function flattenNav(array $items, array &$out): void
    {
        foreach ($items as $item) {
            if (!is_array($item) || !empty($item['hidden'])) {
                continue;
            }

            $label = trim((string)($item['label'] ?? ''));
            $href = trim((string)($item['href'] ?? ''));
            if ($label !== '' && $href !== '') {
                $out[] = ['label' => $label, 'href' => $href];
            }

            $children = $item['children'] ?? [];
            if (is_array($children) && $children !== []) {
                self::flattenNav($children, $out);
            }
        }
    }

    /** 后台编辑用：不管启用与否都取出来 */
    public static function menuRow(string $path): ?array
    {
        $stmt = self::db()->prepare('SELECT * FROM page_menus WHERE path = :p LIMIT 1');
        $stmt->execute([':p' => $path]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /** 目录首页：先找 <目录>/index，再按排序取第一条 */
    public static function firstInDirectory(string $dir, bool $includeDrafts = false): ?string
    {
        $dir = trim($dir, '/');
        $prefix = $dir === '' ? '' : $dir . '/';

        if (self::find($prefix . 'index', $includeDrafts) !== null) {
            return $prefix . 'index';
        }

        $menu = $dir === '' ? null : self::menu($dir);
        if ($menu !== null) {
            foreach (self::menuHrefs($menu) as $href) {
                if (str_starts_with($href, $prefix) && self::find($href, $includeDrafts) !== null) {
                    return $href;
                }
            }
        }

        foreach (self::all($includeDrafts) as $page) {
            $slug = (string)$page['slug'];
            if (!str_starts_with($slug, $prefix)) {
                continue;
            }
            $rest = substr($slug, strlen($prefix));
            if ($rest !== '' && !str_contains($rest, '/')) {
                return $slug;
            }
        }

        return null;
    }

    /** 目录的显示名：目录记录 > 目录的 index 页标题 > slug 连字符转空格 */
    public static function labelFor(string $path, bool $includeDrafts = false): string
    {
        $path = trim($path, '/');
        if ($path === '') {
            return t('Docs');
        }

        $row = self::menuRow($path);
        if ($row !== null && trim((string)$row['title']) !== '') {
            return trim((string)$row['title']);
        }

        $index = self::find($path . '/index', $includeDrafts);
        if ($index !== null) {
            return (string)$index['title'];
        }

        return self::humanize(basename($path));
    }

    private static function humanize(string $segment): string
    {
        return ucfirst(str_replace(['-', '_'], ' ', $segment));
    }

    /** @return array<int, string> */
    private static function menuHrefs(array $items): array
    {
        $out = [];
        foreach ($items as $item) {
            $href = (string)($item['href'] ?? '');
            if ($href !== '' && !preg_match('#^https?://#i', $href)) {
                $out[] = ltrim($href, '/');
            }
            $out = array_merge($out, self::menuHrefs($item['children'] ?? []));
        }

        return $out;
    }

    private static function ensureMenuColumns(PDO $db, \Nomen\Src\Db\Dialect $dialect): void
    {
        $existing = self::columnsOf($db, $dialect, 'page_menus');
        $columns = [
            'title' => "VARCHAR(255) NOT NULL DEFAULT ''",
            'summary' => "VARCHAR(500) NOT NULL DEFAULT ''",
            'sort_order' => 'INT DEFAULT NULL',
            'mode' => "VARCHAR(10) NOT NULL DEFAULT 'manual'",
        ];

        foreach ($columns as $name => $definition) {
            if (in_array($name, $existing, true)) {
                continue;
            }
            $db->exec('ALTER TABLE page_menus ADD COLUMN ' . $name . ' ' . $definition);
        }
    }

    /** @return array<int, string> */
    private static function columnsOf(PDO $db, \Nomen\Src\Db\Dialect $dialect, string $table): array
    {
        if ($dialect->isSqlite()) {
            $rows = $db->query('PRAGMA table_info(' . $table . ')')->fetchAll();

            return array_map(static fn(array $col): string => (string)($col['name'] ?? ''), $rows);
        }

        $stmt = $db->prepare(
            'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
        );
        $stmt->execute([$table]);

        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * 从目录导入 Markdown：`install.md` → `<prefix>/install`，
     * 目录根的 README.md → `<prefix>/index`。只补缺，不覆盖库里改过的页面。
     */
    public static function import(string $dir, string $prefix, bool $update = false, int $userId = 0): int
    {
        $base = realpath($dir);
        if ($base === false || !is_dir($base)) {
            return -1;
        }

        $prefix = trim($prefix, '/');
        $files = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->isFile() && strtolower($file->getExtension()) === 'md') {
                $files[] = str_replace('\\', '/', substr($file->getPathname(), strlen($base) + 1));
            }
        }
        sort($files);

        $inserted = 0;
        foreach ($files as $rel) {
            $slug = strtolower(preg_replace('/\.md$/i', '', $rel) ?? $rel);
            $slug = $slug === 'readme' ? 'index' : $slug;
            $slug = self::makeSlug($prefix . '/' . $slug);
            if ($slug === '' || $slug === $prefix) {
                continue;
            }

            [$meta, $body] = self::frontmatter((string)file_get_contents($base . '/' . $rel));
            $title = trim((string)($meta['title'] ?? ''));
            if ($title === '' && preg_match('/\A\s*#\s+(.+?)\s*(?:\R+|\z)/u', $body, $m)) {
                $title = trim($m[1]);
                $body = substr($body, strlen($m[0]));
            }
            if ($title === '') {
                $title = trim(basename($rel, '.md'));
            }
            $body = self::rewriteLinks($body, $prefix, $rel);
            if ($title === '') {
                continue;
            }

            $hasSort = isset($meta['sort']) && $meta['sort'] !== '';
            // 页面存在就跳过，--update 才覆盖；两边都走 Content::save()，历史记录才有出处
            $existing = self::find($slug, true);
            if ($existing !== null && !$update) {
                continue;
            }

            $data = [
                'slug' => $slug,
                'title' => $title,
                'summary' => trim((string)($meta['summary'] ?? '')),
                'body' => $body,
                // 文件里没写 sort 就别动站内排好的顺序；新建页面保持原来的 status=1
                'status' => $existing !== null ? (int)$existing['status'] : 1,
                'sort_order' => $hasSort
                    ? (int)($meta['sort'] ?? 0)
                    : ($existing !== null ? (int)$existing['sort_order'] : 0),
            ];

            if ($existing !== null) {
                $unchanged = $data['title'] === (string)$existing['title']
                    && $data['summary'] === (string)$existing['summary']
                    && $data['body'] === (string)$existing['body']
                    && $data['sort_order'] === (int)$existing['sort_order'];
                if ($unchanged) {
                    continue;
                }
            }

            // CLI 导入不进待审队列（原来是直接写库）；操作者由命令的 --user 决定
            Content::save($existing, $data, $userId, '导入：' . trim($prefix, '/'), null, true);
            $inserted++;
        }

        if ($inserted > 0) {
            self::bump();

            ActivityLog::record([
                'action'      => 'pages.import',
                'category'    => ActivityLog::CAT_PAGES,
                'target_type' => 'pages',
                'target_id'   => trim($prefix, '/'),
                'target_name' => trim($prefix, '/'),
                'summary'     => '导入文档 ' . $inserted . ' 篇（' . trim($prefix, '/') . '）',
            ]);
        }

        return $inserted;
    }

    /** 把 Markdown 里的相对 .md 链接改成站内地址，导入后不会变成死链 */
    /**
     * 相对链接按导入后的真实路径改写：链接是相对「源文件所在目录」的，
     * 导入后 slug 拍平到 <前缀>/<源目录>/<文件>，所以先把 ../ 收敛掉再拼前缀。
     */
    private static function rewriteLinks(string $markdown, string $prefix, string $rel = ''): string
    {
        $base = Plugin::basePath() . '/' . trim($prefix, '/') . '/';

        return (string)preg_replace_callback(
            '/\]\((?!https?:|\/|#|mailto:)([^)\s#]+?)\.md(#[^)\s]*)?\)/u',
            static function (array $m) use ($base, $rel): string {
                $dir = trim(str_replace('\\', '/', dirname($rel)), '/');
                $parts = ($dir === '' || $dir === '.') ? [] : explode('/', $dir);

                foreach (explode('/', $m[1]) as $segment) {
                    if ($segment === '..') {
                        array_pop($parts);
                    } elseif ($segment !== '' && $segment !== '.') {
                        $parts[] = $segment;
                    }
                }

                return '](' . $base . implode('/', $parts) . ($m[2] ?? '') . ')';
            },
            $markdown
        );
    }

    /** bin/nomen plugins pages:import <目录> [--prefix=local-docs] [--update] [--user=<用户名或 id>] */
    public static function importCommand(): int
    {
        $argv = $_SERVER['argv'] ?? [];
        $args = [];
        foreach ($argv as $i => $value) {
            if ($value === 'pages:import') {
                $args = array_slice($argv, $i + 1);
                break;
            }
        }

        $dir = '';
        $prefix = 'local-docs';
        $update = false;
        $userId = 0;
        foreach ($args as $arg) {
            if (str_starts_with($arg, '--prefix=')) {
                $prefix = substr($arg, 9);
            } elseif (str_starts_with($arg, '--user=')) {
                $value = trim(substr($arg, 7));
                $userId = self::importOperatorId($value);
                if ($userId <= 0) {
                    fwrite(STDERR, '找不到用户：' . $value . PHP_EOL);
                    return 1;
                }
            } elseif ($arg === '--update') {
                $update = true;
            } elseif (!str_starts_with($arg, '-')) {
                $dir = $arg;
            }
        }

        if ($dir === '') {
            fwrite(STDERR, '用法：php bin/nomen plugins pages:import <目录> [--prefix=local-docs] [--update] [--user=<用户名或 id>]' . PHP_EOL);
            return 1;
        }

        $count = self::import($dir, $prefix, $update, $userId);
        if ($count < 0) {
            fwrite(STDERR, '目录不存在：' . $dir . PHP_EOL);
            return 1;
        }

        echo '导入 ' . $count . ' 篇（前缀 ' . trim($prefix, '/') . '）' . PHP_EOL;

        return 0;
    }

    private static function importOperatorId(string $value): int
    {
        if ($value === '') {
            return 0;
        }
        $db = self::db();
        if (ctype_digit($value)) {
            $stmt = $db->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
            $stmt->execute([(int)$value]);
        } else {
            $stmt = $db->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
            $stmt->execute([$value]);
        }

        return (int)($stmt->fetchColumn() ?: 0);
    }
}
