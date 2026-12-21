<?php
declare(strict_types=1);

/*
 * Undo instead of "Are you sure?": deleting a diary entry, a dose record or a check keeps a copy of
 * the rows for a short while, and the next page shows "Undo" in its message. undo.php puts them back
 * exactly as they were (same ids, so links to them still work), and any stock taken back is
 * taken off again. Only the session that deleted something can undo it.
 */

const UNDO_MINUTES = 15;
// Tables whose rows can be put back, in the order they must be (parents first).
const UNDO_TABLES = ['care_events', 'dose_logs', 'health_checks', 'check_results'];

/**
 * Keep deleted rows so they can be put back. $rows: [[table, row], ...] in restore order;
 * $stock: [[medication id, amount], ...] to add back to stock on undo (negative takes it off).
 */
function undo_keep(int $userId, string $label, array $rows, array $stock = []): void
{
    q('DELETE FROM undo_items WHERE created_at < ?', [gmdate('Y-m-d H:i:s', time() - 86400)]);
    q('INSERT INTO undo_items (user_id, label, payload, created_at) VALUES (?, ?, ?, UTC_TIMESTAMP())',
        [$userId, mb_substr($label, 0, 150), json_encode(['rows' => $rows, 'stock' => $stock], JSON_UNESCAPED_UNICODE)]);
    $id = (int) db()->lastInsertId();
    $_SESSION['undo_offer'] = ['id' => $id, 'label' => $label];
    $_SESSION['undo_ids'] = array_slice([...($_SESSION['undo_ids'] ?? []), $id], -20);
}

/** Put back what was deleted. Returns its label, or null if it can't be (too late, or not this session's). */
function undo_restore(int $userId, int $id): ?string
{
    if (!in_array($id, $_SESSION['undo_ids'] ?? [], true)) {
        return null;
    }
    $item = q('SELECT * FROM undo_items WHERE id = ? AND user_id = ? AND created_at >= ?', [$id, $userId, gmdate('Y-m-d H:i:s', time() - UNDO_MINUTES * 60)])->fetch();
    $payload = $item ? json_decode((string) $item['payload'], true) : null;
    if (!is_array($payload)) {
        return null;
    }
    transaction(function () use ($payload, $userId, $id) {
        $restored = 0;
        foreach ($payload['rows'] ?? [] as [$table, $row]) {
            // Only known tables, only this person's rows (or rows of one of their checks).
            if (!in_array($table, UNDO_TABLES, true) || !is_array($row) || (isset($row['user_id']) && (int) $row['user_id'] !== $userId)) {
                continue;
            }
            $cols = array_keys($row);
            if (array_filter($cols, fn ($c) => !preg_match('/^[a-z_0-9]+$/', (string) $c))) {
                continue;
            }
            $restored += q('INSERT IGNORE INTO ' . $table . ' (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')', array_values($row))->rowCount();
        }
        // Stock only changes back if the record did come back (not if the dose was logged again meanwhile).
        foreach ($restored ? ($payload['stock'] ?? []) : [] as [$medId, $amount]) {
            if (find_medication((int) $medId, $userId)) {
                adjust_stock((int) $medId, (float) $amount);
            }
        }
        q('DELETE FROM undo_items WHERE id = ?', [$id]);
    });
    $_SESSION['undo_ids'] = array_values(array_diff($_SESSION['undo_ids'] ?? [], [$id]));
    return (string) $item['label'];
}

/** The "Undo" message, once, on the page after something was deleted (layout.php). */
function undo_offer_html(): string
{
    $offer = $_SESSION['undo_offer'] ?? null;
    unset($_SESSION['undo_offer']);
    if (!$offer) {
        return '';
    }
    $return = basename(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: 'index.php') . (($q = $_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $q : '');
    return '<div class="flash flash-success notice-row undo-row" role="status"><span>' . h($offer['label']) . ' deleted.</span>'
        . '<form method="post" action="' . h(url('undo.php')) . '">' . csrf_field() . '<input type="hidden" name="id" value="' . (int) $offer['id'] . '">'
        . '<input type="hidden" name="return" value="' . h(safe_return($return)) . '"><button class="btn btn-small" type="submit">Undo</button></form></div>';
}
