<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

final class KeywordSeeder
{
    /**
     * Create the minimal starter library for a brand-new tenant.
     * Each tenant owns its rows via user_id; nothing is shared.
     */
    public function seedForUser(int $userId): int
    {
        if ($userId <= 0) return 0;
        $pdo = Database::connection();

        // Only seed a completely empty library. Existing tenants must never
        // receive extra examples when the seeder is re-run.
        $existing = $pdo->prepare('SELECT COUNT(*) FROM keywords WHERE user_id = ?');
        $existing->execute([$userId]);
        if ((int) $existing->fetchColumn() > 0) return 0;

        $examples = [
            ['en', 'food distributors', '示例关键词，可修改或删除'],
            ['en', 'freight forwarders', '示例关键词，可修改或删除'],
        ];
        $insert = $pdo->prepare('INSERT INTO keywords (user_id, language_code, keyword, is_active, notes, created_at) VALUES (?,?,?,1,?,?)');
        $added = 0;
        foreach ($examples as [$lang, $keyword, $notes]) {
            $insert->execute([$userId, $lang, $keyword, $notes, now_utc()]);
            $added++;
        }
        return $added;
    }
}
