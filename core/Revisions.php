<?php
declare(strict_types=1);

/** Version history for pages and collection items: one snapshot per save, plus a single rolling autosave. */
final class Revisions
{
    private const KEEP = 30;
    private const FIELDS = ['title', 'slug', 'status', 'is_home', 'sections', 'data', 'meta_title', 'meta_description', 'seo'];

    public static function snapshot(string $kind, int $refId, array $row, bool $autosave = false): void
    {
        if ($refId < 1) {
            return;
        }
        $data = array_intersect_key($row, array_flip(self::FIELDS));
        if ($autosave) {
            DB::query('DELETE FROM {revisions} WHERE kind = ? AND ref_id = ? AND autosave = 1', [$kind, $refId]);
        } else {
            // a real save makes the pending autosave obsolete; skip identical consecutive snapshots
            DB::query('DELETE FROM {revisions} WHERE kind = ? AND ref_id = ? AND autosave = 1', [$kind, $refId]);
            $last = DB::value('SELECT data FROM {revisions} WHERE kind = ? AND ref_id = ? AND autosave = 0 ORDER BY id DESC LIMIT 1', [$kind, $refId]);
            if ($last === json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) {
                return;
            }
        }
        DB::insert('revisions', [
            'kind' => $kind, 'ref_id' => $refId, 'autosave' => $autosave ? 1 : 0, 'user_id' => Auth::user()['id'] ?? null,
            'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'created_at' => date('Y-m-d H:i:s'),
        ]);
        if (!$autosave) {
            $ids = DB::all('SELECT id FROM {revisions} WHERE kind = ? AND ref_id = ? AND autosave = 0 ORDER BY id DESC LIMIT 1000 OFFSET ' . self::KEEP, [$kind, $refId]);
            foreach ($ids as $r) {
                DB::delete('revisions', ['id' => $r['id']]);
            }
        }
    }

    public static function list(string $kind, int $refId): array
    {
        return DB::all('SELECT r.id, r.autosave, r.created_at, u.name AS user FROM {revisions} r LEFT JOIN {users} u ON u.id = r.user_id
                        WHERE r.kind = ? AND r.ref_id = ? ORDER BY r.autosave DESC, r.id DESC', [$kind, $refId]);
    }

    public static function get(string $kind, int $refId, int $id): ?array
    {
        $r = DB::one('SELECT * FROM {revisions} WHERE id = ? AND kind = ? AND ref_id = ?', [$id, $kind, $refId]);
        if (!$r) {
            return null;
        }
        $r['data'] = json_decode($r['data'], true) ?: [];
        return $r;
    }

    /** Pending (unsaved) autosave, if any. */
    public static function pendingAutosave(string $kind, int $refId, string $updatedAt): ?array
    {
        // every real save deletes the autosave, so any remaining autosave is newer than the stored row
        return DB::one('SELECT id, created_at FROM {revisions} WHERE kind = ? AND ref_id = ? AND autosave = 1', [$kind, $refId]);
    }
}
