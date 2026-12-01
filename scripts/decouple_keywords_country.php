<?php
declare(strict_types=1);

/**
 * Decouple the keyword library from countries.
 *
 * Keywords are now global search phrases: they only carry industry, language
 * and an owner. This migration:
 *   1. exports every keyword row to storage/backups as JSON;
 *   2. merges duplicate rows that only differed by country (jobs referencing a
 *      removed row are re-pointed to the kept row);
 *   3. drops fk_keywords_country / the old country indexes / country_id;
 *   4. recreates the industry+language indexes.
 *
 * Safe to run twice.
 *
 * Usage: php scripts/decouple_keywords_country.php
 */

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/bootstrap.php';

$pdo = db();

$column = $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'keywords' AND column_name = 'country_id'")->fetchColumn();
if ((int) $column === 0) {
    echo "keywords.country_id already removed; nothing to do.\n";
    exit(0);
}

$rows = $pdo->query('SELECT * FROM keywords ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$backupDir = base_path('storage/backups');
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0775, true);
}
$backupPath = $backupDir . '/keywords-before-decouple-' . gmdate('Ymd-His') . '.json';
file_put_contents($backupPath, json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
echo 'Backed up ' . count($rows) . " keyword rows to {$backupPath}\n";

$pdo->beginTransaction();
try {
    // Merge duplicates: same owner + industry + language + phrase.
    $groups = $pdo->query(
        'SELECT user_id, COALESCE(industry_id, 0) AS industry_key, language_code, lower(keyword) AS keyword_key,
                MIN(id) AS keep_id, COUNT(*) AS total
         FROM keywords
         GROUP BY user_id, COALESCE(industry_id, 0), language_code, lower(keyword)
         HAVING total > 1'
    )->fetchAll(PDO::FETCH_ASSOC);

    $dupes = $pdo->prepare(
        'SELECT id FROM keywords
         WHERE user_id = ? AND COALESCE(industry_id, 0) = ? AND language_code = ? AND lower(keyword) = ? AND id <> ?'
    );
    $remap = $pdo->prepare('UPDATE scrape_jobs SET keyword_id = ? WHERE keyword_id = ?');
    $delete = $pdo->prepare('DELETE FROM keywords WHERE id = ?');
    $merged = 0;
    foreach ($groups as $group) {
        $dupes->execute([$group['user_id'], $group['industry_key'], $group['language_code'], $group['keyword_key'], $group['keep_id']]);
        foreach ($dupes->fetchAll(PDO::FETCH_COLUMN) as $dupId) {
            $remap->execute([$group['keep_id'], $dupId]);
            $delete->execute([$dupId]);
            $merged++;
        }
    }
    echo "Merged {$merged} duplicate rows.\n";
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Keyword merge failed: ' . $e->getMessage() . "\n");
    exit(1);
}

// DDL commits implicitly in MySQL, so it runs outside the merge transaction.
try {
    $fk = $pdo->query("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'keywords' AND COLUMN_NAME = 'country_id' AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchColumn();
    if ($fk) {
        $pdo->exec('ALTER TABLE keywords DROP FOREIGN KEY `' . str_replace('`', '``', (string) $fk) . '`');
    }
    foreach (['idx_keywords_filters', 'idx_keywords_picker'] as $index) {
        $exists = $pdo->query("SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'keywords' AND index_name = '" . $index . "'")->fetchColumn();
        if ((int) $exists > 0) {
            $pdo->exec("ALTER TABLE keywords DROP INDEX `{$index}`");
        }
    }
    $pdo->exec('ALTER TABLE keywords DROP COLUMN country_id');
    // 分类列可能已在 remove_keyword_category.php 中删除，存在时再建组合索引。
    $hasIndustry = (bool) $pdo->query("SHOW COLUMNS FROM keywords LIKE 'industry_id'")->fetch();
    if ($hasIndustry) {
        $pdo->exec('ALTER TABLE keywords ADD INDEX idx_keywords_filters (industry_id, language_code, is_active), ADD INDEX idx_keywords_picker (user_id, is_active, industry_id, language_code)');
        echo "keywords.country_id dropped; industry+language indexes recreated.\n";
    } else {
        $pdo->exec('ALTER TABLE keywords ADD INDEX idx_keywords_filters (language_code, is_active), ADD INDEX idx_keywords_picker (user_id, is_active, language_code)');
        echo "keywords.country_id dropped; language indexes recreated.\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Schema migration failed: ' . $e->getMessage() . "\n");
    exit(1);
}
