<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

final class KeywordSeeder
{
    /**
     * Copy the B2B starter taxonomy into one tenant's own keyword library.
     * Each inserted row carries that tenant's user_id; no rows are shared.
     */
    public function seedForUser(int $userId): int
    {
        if ($userId <= 0) return 0;
        $taxonomy = require base_path('database/b2b_taxonomy.php');
        $pdo = Database::connection();

        // Keywords are flat now: no category, no country. Taxonomy rows only
        // contribute the phrase and its language; duplicates collapse to one
        // row per phrase + language.
        $exists = $pdo->prepare('SELECT COUNT(*) FROM keywords WHERE user_id = ? AND lower(keyword) = lower(?) AND language_code = ?');
        $insert = $pdo->prepare('INSERT INTO keywords (user_id, language_code, keyword, is_active, notes, created_at) VALUES (?,?,?,1,?,?)');
        $added = 0;
        $seen = [];
        foreach ($taxonomy['keywords'] as $row) {
            [, , $lang, $keyword, $notes] = $row;
            $key = mb_strtolower(trim((string) $keyword)) . '|' . strtolower((string) $lang);
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            $exists->execute([$userId, $keyword, $lang]);
            if ((int) $exists->fetchColumn() > 0) continue;
            $insert->execute([$userId, $lang, $keyword, $notes, now_utc()]);
            $added++;
        }
        return $added;
    }
}
