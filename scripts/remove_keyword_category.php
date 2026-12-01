<?php
declare(strict_types=1);

/**
 * 彻底移除关键词分类（行业）维度。
 *
 * - 备份现有 keywords 行到 storage/backups；
 * - 同一用户 + 同一语言 + 同一关键词的重复行合并（保留最早 id，任务引用重指向）；
 * - 删除 keywords.industry_id、外键与含该列的索引；
 * - 重建仅按语言的索引。
 *
 * 幂等：列已删除时只做重复行合并和索引检查。
 * 用法：php scripts/remove_keyword_category.php
 */

require __DIR__ . '/../app/bootstrap.php';

$pdo = db();

$columnExists = static function () use ($pdo): bool {
    return (bool) $pdo->query("SHOW COLUMNS FROM keywords LIKE 'industry_id'")->fetch();
};

$backupDir = base_path('storage/backups');
if (!is_dir($backupDir)) mkdir($backupDir, 0775, true);
$backupFile = $backupDir . '/keywords-before-remove-category-' . gmdate('Ymd-His') . '.json';

if ($columnExists()) {
    $rows = $pdo->query('SELECT * FROM keywords ORDER BY id')->fetchAll();
    file_put_contents($backupFile, json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    echo 'Backed up ' . count($rows) . " keyword rows to {$backupFile}\n";
} else {
    echo "keywords.industry_id already removed; skipping backup.\n";
}

// 合并重复：同用户 + 同语言 + 同关键词（忽略大小写）。
$groups = $pdo->query(
    "SELECT user_id, language_code, LOWER(keyword) AS kw, COUNT(*) AS n, MIN(id) AS keep_id
     FROM keywords
     GROUP BY user_id, language_code, LOWER(keyword)
     HAVING n > 1"
)->fetchAll();

$merged = 0;
$delete = $pdo->prepare('DELETE FROM keywords WHERE id = ?');
$repoint = $pdo->prepare('UPDATE scrape_jobs SET keyword_id = ? WHERE keyword_id = ?');
foreach ($groups as $group) {
    $stmt = $pdo->prepare('SELECT id FROM keywords WHERE user_id = ? AND language_code = ? AND LOWER(keyword) = ? AND id <> ?');
    $stmt->execute([$group['user_id'], $group['language_code'], $group['kw'], $group['keep_id']]);
    foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $dupId) {
        $repoint->execute([(int) $group['keep_id'], (int) $dupId]);
        $delete->execute([(int) $dupId]);
        $merged++;
    }
}
echo "Merged {$merged} duplicate keyword rows.\n";

if ($columnExists()) {
    // 先摘外键（名称固定，但容错查询一次）。
    $fk = $pdo->query(
        "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'keywords'
           AND COLUMN_NAME = 'industry_id' AND REFERENCED_TABLE_NAME IS NOT NULL"
    )->fetchColumn();
    if ($fk) {
        $pdo->exec("ALTER TABLE keywords DROP FOREIGN KEY `{$fk}`");
        echo "Dropped foreign key {$fk}.\n";
    }

    $indexes = $pdo->query("SHOW INDEX FROM keywords WHERE Column_name = 'industry_id'")->fetchAll();
    $names = array_values(array_unique(array_map(static fn ($row) => (string) $row['Key_name'], $indexes)));
    foreach ($names as $name) {
        if ($name === 'PRIMARY') continue;
        $pdo->exec("ALTER TABLE keywords DROP INDEX `{$name}`");
        echo "Dropped index {$name}.\n";
    }

    $pdo->exec('ALTER TABLE keywords DROP COLUMN industry_id');
    echo "keywords.industry_id dropped.\n";
}

// 重建只按语言的索引。
$hasIndex = static function (string $name) use ($pdo): bool {
    $stmt = $pdo->prepare('SHOW INDEX FROM keywords WHERE Key_name = ?');
    $stmt->execute([$name]);
    return (bool) $stmt->fetch();
};
if (!$hasIndex('idx_keywords_filters')) {
    $pdo->exec('ALTER TABLE keywords ADD INDEX idx_keywords_filters (language_code, is_active)');
    echo "idx_keywords_filters recreated.\n";
}
if (!$hasIndex('idx_keywords_picker')) {
    $pdo->exec('ALTER TABLE keywords ADD INDEX idx_keywords_picker (user_id, is_active, language_code)');
    echo "idx_keywords_picker recreated.\n";
}

echo "Done.\n";
