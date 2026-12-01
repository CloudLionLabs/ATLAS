<?php
declare(strict_types=1);

namespace App\Modules\Admin\Keywords\Controller;

use App\Core\Controller;
use PDOException;

final class KeywordController extends Controller
{
    public function index(): string
    {
        $lang = trim((string) ($_GET['lang'] ?? ''));
        $status = $_GET['status'] ?? 'active';
        $q = trim((string) ($_GET['q'] ?? ''));
        $editId = (int) ($_GET['edit'] ?? 0);

        $uid = $this->userId();
        $where = ['k.user_id = ?'];
        $params = [$uid];
        if ($lang !== '') { $where[] = 'k.language_code = ?'; $params[] = $lang; }
        if ($status === 'active') { $where[] = 'k.is_active = 1'; }
        if ($status === 'inactive') { $where[] = 'k.is_active = 0'; }
        if ($q !== '') { $where[] = 'k.keyword LIKE ?'; $params[] = "%{$q}%"; }
        // Keywords are only grouped by language now: no country, no category.
        $sql = "SELECT k.*
                FROM keywords k
                " . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . "
                ORDER BY k.language_code, k.is_active DESC, k.created_at DESC";
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $keywords = $stmt->fetchAll();

        // Language buckets power the "按语言" tabs above the list. They must
        // reflect the current status/search filters, otherwise an active-only
        // view would still advertise languages that only have inactive rows.
        $languageWhere = ['user_id = ?'];
        $languageParams = [$uid];
        if ($status === 'active') { $languageWhere[] = 'is_active = 1'; }
        if ($status === 'inactive') { $languageWhere[] = 'is_active = 0'; }
        if ($q !== '') { $languageWhere[] = 'keyword LIKE ?'; $languageParams[] = "%{$q}%"; }
        $languageStmt = db()->prepare('SELECT language_code, COUNT(*) AS total, SUM(is_active = 1) AS active_total FROM keywords WHERE ' . implode(' AND ', $languageWhere) . ' GROUP BY language_code ORDER BY total DESC, language_code');
        $languageStmt->execute($languageParams);
        $languageStats = $languageStmt->fetchAll();
        if ($lang !== '' && !array_filter($languageStats, static fn (array $row): bool => $row['language_code'] === $lang)) {
            array_unshift($languageStats, ['language_code' => $lang, 'total' => 0, 'active_total' => 0]);
        }
        $languages = array_map(static fn ($row) => ['language_code' => $row['language_code']], $languageStats);

        $editing = null;
        if ($editId > 0) {
            $editStmt = db()->prepare('SELECT * FROM keywords WHERE id = ? AND user_id = ?');
            $editStmt->execute([$editId, $uid]);
            $editing = $editStmt->fetch() ?: null;
        }

        return $this->view('Admin/Keywords/View/index', [
            'pageTitle' => 'B2B 关键词库',
            'active' => 'keywords',
            'keywords' => $keywords,
            'languages' => $languages,
            'languageStats' => $languageStats,
            'filters' => compact('lang', 'status', 'q'),
            'editing' => $editing,
            'activeCount' => (int) (static function () use ($uid): int { $s = db()->prepare('SELECT COUNT(*) FROM keywords WHERE user_id = ? AND is_active = 1'); $s->execute([$uid]); return (int) $s->fetchColumn(); })(),
            'totalCount' => (int) (static function () use ($uid): int { $s = db()->prepare('SELECT COUNT(*) FROM keywords WHERE user_id = ?'); $s->execute([$uid]); return (int) $s->fetchColumn(); })(),
        ]);
    }

    public function store(): string
    {
        $keyword = trim((string) $this->input('keyword'));
        $lang = $this->languageInput();
        if (mb_strlen($keyword) < 2) {
            $this->flashError('关键词至少需要 2 个字符。');
            $this->redirect('/keywords');
        }
        if ($this->duplicateExists($keyword, $lang)) {
            $this->flashError('已存在相同的语言 / 关键词组合。');
            $this->redirect('/keywords');
        }
        $stmt = db()->prepare('INSERT INTO keywords (user_id, language_code, keyword, is_active, notes, created_at) VALUES (?,?,?,?,?,?)');
        $stmt->execute([$this->userId(), $lang, $keyword, $this->boolean('is_active') ? 1 : 0, $this->input('notes') ?: null, now_utc()]);
        audit('keyword.create', 'keyword', (string) db()->lastInsertId(), ['keyword' => $keyword]);
        $this->flashSuccess('关键词已加入词库。');
        $this->redirect('/keywords');
    }

    public function bulk(): string
    {
        $raw = trim((string) $this->input('keywords', ''));
        $lang = $this->languageInput();
        if ($raw === '') {
            $this->flashError('请粘贴至少一个关键词。');
            $this->redirect('/keywords');
        }
        $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
        $added = 0;
        $skipped = 0;
        $stmt = db()->prepare('INSERT INTO keywords (user_id, language_code, keyword, is_active, notes, created_at) VALUES (?,?,?,1,?,?)');
        foreach ($lines as $line) {
            $keyword = trim($line);
            if ($keyword === '') continue;
            if (mb_strlen($keyword) < 2 || mb_strlen($keyword) > 300) { $skipped++; continue; }
            if ($this->duplicateExists($keyword, $lang)) { $skipped++; continue; }
            try {
                $stmt->execute([$this->userId(), $lang, $keyword, '批量导入', now_utc()]);
                $added++;
            } catch (PDOException) {
                $skipped++;
            }
        }
        audit('keyword.bulk', 'keyword', null, ['added' => $added, 'skipped' => $skipped]);
        $this->flashSuccess("批量导入完成：新增 {$added} 条，跳过 {$skipped} 条重复或无效记录。");
        $this->redirect('/keywords');
    }

    public function update(array $params): string
    {
        $id = (int) $params['id'];
        $uid = $this->userId();
        $exists = db()->prepare('SELECT COUNT(*) FROM keywords WHERE id = ? AND user_id = ?');
        $exists->execute([$id, $uid]);
        if ((int) $exists->fetchColumn() === 0) {
            $this->flashError('关键词不存在或无权修改。');
            $this->redirect('/keywords');
        }
        $keyword = trim((string) $this->input('keyword'));
        $lang = $this->languageInput();
        if (mb_strlen($keyword) < 2 || mb_strlen($keyword) > 300) {
            $this->flashError('关键词需要 2–300 个字符。');
            $this->redirect('/keywords?edit=' . $id);
        }
        if ($this->duplicateExists($keyword, $lang, $id)) {
            $this->flashError('已存在相同的语言 / 关键词组合。');
            $this->redirect('/keywords?edit=' . $id);
        }
        $stmt = db()->prepare('UPDATE keywords SET language_code = ?, keyword = ?, is_active = ?, notes = ? WHERE id = ? AND user_id = ?');
        $stmt->execute([
            $lang,
            $keyword,
            $this->boolean('is_active') ? 1 : 0,
            $this->input('notes') ?: null,
            $id,
            $uid,
        ]);
        audit('keyword.update', 'keyword', (string) $id);
        $this->flashSuccess('关键词已更新。');
        $this->redirect('/keywords');
    }

    public function delete(array $params): string
    {
        $id = (int) $params['id'];
        $stmt = db()->prepare('DELETE FROM keywords WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $this->userId()]);
        if ($stmt->rowCount() === 0) {
            $this->flashError('关键词不存在或无权删除。');
        } else {
            audit('keyword.delete', 'keyword', (string) $id);
            $this->flashSuccess('关键词已删除。');
        }
        $this->redirect('/keywords');
    }

    public function toggle(array $params): string
    {
        $id = (int) $params['id'];
        db()->prepare('UPDATE keywords SET is_active = CASE is_active WHEN 1 THEN 0 ELSE 1 END WHERE id = ? AND user_id = ?')->execute([$id, $this->userId()]);
        $this->flashSuccess('关键词状态已切换。');
        $this->redirect('/keywords');
    }

    private function languageInput(): string
    {
        return preg_replace('/[^a-zA-Z-]/', '', (string) $this->input('language_code', 'en')) ?: 'en';
    }

    private function duplicateExists(string $keyword, string $lang, int $excludeId = 0): bool
    {
        $sql = 'SELECT COUNT(*) FROM keywords WHERE user_id = ? AND lower(keyword) = lower(?) AND language_code = ?';
        $params = [$this->userId(), $keyword, $lang];
        if ($excludeId > 0) {
            $sql .= ' AND id <> ?';
            $params[] = $excludeId;
        }
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn() > 0;
    }
}
