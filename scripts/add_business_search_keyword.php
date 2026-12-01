<?php
declare(strict_types=1);

/**
 * 给商家资料库补充“搜索关键词”字段。
 *
 * - businesses.search_keyword：导入时记录该商家来自哪个采集关键词的快照；
 * - 历史数据从 business_sources -> scrape_jobs.keyword_text 回填，
 *   同一商家被多个任务命中时取最早一次（first_seen_at）。
 *
 * 脚本幂等：字段/索引已存在时只做回填，可重复执行。
 * 用法：php scripts/add_business_search_keyword.php
 */

require __DIR__ . '/../app/bootstrap.php';

$pdo = db();

$columnExists = static function () use ($pdo): bool {
    $stmt = $pdo->query("SHOW COLUMNS FROM businesses LIKE 'search_keyword'");
    return (bool) $stmt->fetch();
};

$indexExists = static function () use ($pdo): bool {
    $stmt = $pdo->query("SHOW INDEX FROM businesses WHERE Key_name = 'idx_businesses_user_keyword'");
    return (bool) $stmt->fetch();
};

if (!$columnExists()) {
    $pdo->exec('ALTER TABLE businesses ADD COLUMN search_keyword VARCHAR(255) NULL AFTER industry_id');
    echo "businesses.search_keyword added.\n";
} else {
    echo "businesses.search_keyword already exists.\n";
}

if (!$indexExists()) {
    $pdo->exec('ALTER TABLE businesses ADD KEY idx_businesses_user_keyword (user_id, search_keyword)');
    echo "idx_businesses_user_keyword created.\n";
} else {
    echo "idx_businesses_user_keyword already exists.\n";
}

// 回填：取该商家最早一次来源任务的关键词文本。
$rows = $pdo->query(
    "SELECT b.id, (
                SELECT j.keyword_text
                FROM business_sources bs
                JOIN scrape_jobs j ON j.id = bs.job_id
                WHERE bs.business_id = b.id AND j.keyword_text <> ''
                ORDER BY bs.first_seen_at ASC, bs.id ASC
                LIMIT 1
            ) AS kw
     FROM businesses b
     WHERE (b.search_keyword IS NULL OR b.search_keyword = '')"
)->fetchAll();

$update = $pdo->prepare('UPDATE businesses SET search_keyword = ? WHERE id = ? AND (search_keyword IS NULL OR search_keyword = "")');
$filled = 0;
foreach ($rows as $row) {
    $kw = trim((string) ($row['kw'] ?? ''));
    if ($kw === '') continue;
    $update->execute([mb_substr($kw, 0, 255), (int) $row['id']]);
    $filled += (int) $update->rowCount();
}

echo "Backfilled search_keyword for {$filled} business rows.\n";
echo "Done.\n";
