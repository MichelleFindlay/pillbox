<?php
/*
 * A condition area's diary as a spreadsheet (CSV): condition_export.php?area=epilepsy downloads it;
 * posting a CSV file imports one. The import reads Pillbox's own download, and other diaries by their
 * column names (a date, a time, a type, a duration, triggers, notes), such as a seizure diary
 * exported from another app. Rows already in the diary (same entry at the same minute) are skipped.
 */
require __DIR__ . '/../src/bootstrap.php';

$user = require_login();
$uid = (int) $user['id'];
$area = isset(CONDITION_EVENTS[get('area')]) ? get('area') : null;
if ($area === null || !share_area_allowed($area)) {
    redirect('care.php');
}
$kinds = CONDITION_EVENTS[$area];

/** Stop spreadsheet apps from treating text as a formula. */
function condition_csv_safe(mixed $v): string
{
    $v = (string) $v;
    return ($v !== '' && strpbrk($v[0], '=+-@') !== false && !is_numeric($v)) ? "'" . $v : $v;
}

/** Every field of every kind in the area, once: key => field. */
function condition_csv_fields(array $kinds): array
{
    $fields = [];
    foreach ($kinds as $spec) {
        $fields += $spec['fields'];
    }
    return $fields;
}

// Other apps' column names => ours.
const CONDITION_CSV_ALIASES = [
    'minutes'  => ['how long', 'duration', 'length', 'duration (minutes)', 'minutes', 'duration (mins)'],
    'type'     => ['seizure type', 'event type', 'type'],
    'triggers' => ['possible triggers', 'triggers', 'trigger'],
    'notes'    => ['notes', 'note', 'comments', 'comment', 'description'],
];
// Seizure types from other diaries (older names included) => ours.
const SEIZURE_TYPE_WORDS = [
    'tonic_clonic' => ['tonic-clonic', 'tonic clonic', 'convulsive', 'grand mal', 'generalised', 'generalized'],
    'focal_impaired' => ['impaired', 'complex partial', 'unaware'],
    'focal_aware' => ['focal aware', 'simple partial', 'aware', 'focal'],
    'absence' => ['absence', 'petit mal'], 'myoclonic' => ['myoclonic', 'jerk'], 'atonic' => ['atonic', 'drop'], 'tonic' => ['tonic'],
    'aura' => ['aura', 'warning'], 'cluster' => ['cluster'],
];

/** A value from a CSV cell, in the form condition_values_from() expects. */
function condition_csv_value(string $key, array $field, string $cell): mixed
{
    $cell = trim($cell);
    if ($cell === '') {
        return null;
    }
    $type = $field[1];
    $opt = $field[2] ?? null;
    $match = function (string $text) use ($opt): ?string {
        foreach ($opt as $k => $label) {
            if (strcasecmp($text, (string) $k) === 0 || strcasecmp($text, $label) === 0) {
                return (string) $k;
            }
        }
        return null;
    };
    switch ($type) {
        case 'bool':
            return in_array(mb_strtolower($cell), ['1', 'yes', 'y', 'true', 'x'], true) ? '1' : null;
        case 'number':
            if (preg_match('/^(\d+):(\d{1,2})(?::(\d{1,2}))?$/', $cell, $m)) { // mm:ss, or hh:mm:ss
                $mins = isset($m[3]) && $m[3] !== '' ? $m[1] * 60 + $m[2] + $m[3] / 60 : $m[1] + $m[2] / 60;
                return (string) round($mins, 2);
            }
            if (preg_match('/^(\d+(?:\.\d+)?)\s*(s|sec|secs|seconds)$/i', $cell, $m)) {
                return (string) round($m[1] / 60, 2);
            }
            return is_numeric(preg_replace('/\s*(mins?|minutes|units|kg|°c)$/i', '', $cell)) ? preg_replace('/\s*(mins?|minutes|units|kg|°c)$/i', '', $cell) : null;
        case 'select':
            if (($k = $match($cell)) !== null) {
                return $k;
            }
            if ($key === 'type' && $opt === SEIZURE_TYPES) {
                $lower = mb_strtolower($cell);
                foreach (SEIZURE_TYPE_WORDS as $k => $words) {
                    foreach ($words as $w) {
                        if (str_contains($lower, $w)) {
                            return $k;
                        }
                    }
                }
                return 'unknown';
            }
            return null;
        case 'checks':
            // Pillbox writes "a; b"; other apps may use commas (but some of our labels have commas in them).
            return array_values(array_filter(array_map(fn ($part) => $match(trim($part)), preg_split(preg_match('/[;|]/', $cell) ? '/\s*[;|]\s*/' : '/\s*,\s*/', $cell))));
        case 'date':
            return export_date($cell);
        default:
            return $cell;
    }
}

if (is_post()) {
    require_post();
    demo_blocked('Importing a diary');
    if (!share_can('care', 'edit')) {
        not_found();
    }
    $back = 'care.php?area=' . $area . '#diary-tools';
    $file = $_FILES['file'] ?? null;
    if (!$file || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size'] > 5 * 1024 * 1024) {
        flash('error', 'Choose a CSV file (up to 5 MB).');
        redirect($back);
    }
    $rows = array_slice(csv_records((string) file_get_contents($file['tmp_name'])), 0, 5000);
    $fields = condition_csv_fields($kinds);
    $defaultKind = post('kind') !== '' && isset($kinds[post('kind')]) ? post('kind') : array_key_first($kinds);
    [$added, $skipped] = [0, 0];
    foreach ($rows as $row) {
        // When: a date column (perhaps with a time), and a time column.
        $dateCell = $row['date'] ?? $row['date & time'] ?? $row['date and time'] ?? $row['datetime'] ?? $row['start'] ?? $row['start time'] ?? $row['when'] ?? '';
        $date = export_date(preg_replace('/[ T].*$/', '', trim($dateCell)));
        $timeCell = ($row['time'] ?? '') !== '' ? $row['time'] : (preg_match('/[ T](\d{1,2}:\d{2})/', $dateCell, $m) ? $m[1] : '');
        $time = preg_match('/^(\d{1,2}):(\d{2})/', trim($timeCell), $m) && (int) $m[1] < 24 && (int) $m[2] < 60 ? sprintf('%02d:%02d', $m[1], $m[2]) : '12:00';
        if ($date === null) {
            $skipped++;
            continue;
        }
        // Which kind of entry: Pillbox's own "Entry" column, or the one chosen on the form.
        $kind = $defaultKind;
        foreach ($kinds as $k => $spec) {
            $entry = mb_strtolower(trim($row['entry'] ?? ''));
            if ($entry !== '' && ($entry === $k || $entry === mb_strtolower(preg_replace('/^(Log|Note) (a |an )?/', '', $spec['label'])))) {
                $kind = $k;
            }
        }
        $spec = $kinds[$kind];
        $raw = [];
        foreach ($spec['fields'] as $key => $field) {
            $names = [$key, mb_strtolower($field[0]), ...(CONDITION_CSV_ALIASES[$key] ?? [])];
            foreach ($names as $name) {
                if (isset($row[$name]) && trim($row[$name]) !== '') {
                    $raw[$key] = condition_csv_value($key, $field, $row[$name]);
                    break;
                }
            }
        }
        if (!isset($raw['minutes']) && isset($spec['fields']['minutes']) && is_numeric($row['duration (seconds)'] ?? $row['seconds'] ?? null)) {
            $raw['minutes'] = (string) round((float) ($row['duration (seconds)'] ?? $row['seconds']) / 60, 2);
        }
        $details = condition_values_from($raw, $spec['fields']);
        $at = local_to_utc("$date $time");
        if ($at === null || $at > utc_now()) {
            $skipped++;
            continue;
        }
        if (q('SELECT 1 FROM care_events WHERE user_id = ? AND area = ? AND kind = ? AND happened_at = ?', [$uid, $area, $kind, $at])->fetchColumn()) {
            $skipped++;
            continue;
        }
        $notes = null;
        foreach (CONDITION_CSV_ALIASES['notes'] as $name) {
            if (trim($row[$name] ?? '') !== '') {
                $notes = mb_substr(trim($row[$name]), 0, 1000);
                break;
            }
        }
        care_event_add($uid, $area, $kind, $at, condition_event_amount($area, $kind, $details), $details, $notes);
        $added++;
    }
    flash($added ? 'success' : 'warning', $added ? "Imported $added entr" . ($added === 1 ? 'y' : 'ies') . ($skipped ? ", skipped $skipped (already there, in the future, or without a date)." : '.')
        : 'Nothing imported. The file needs a header row with a Date column' . ($skipped ? " ($skipped rows were skipped: already there, in the future, or without a date)." : '.'));
    redirect($back);
}

// Download: one row per entry, a column per field (in the order of the forms), oldest first.
$fields = condition_csv_fields($kinds);
$events = array_reverse(care_events($uid, $area, null, null, 100000));
header('Content-Type: text/csv; charset=utf-8');
header(sprintf('Content-Disposition: attachment; filename="pillbox-%s-diary-%s.csv"', str_replace('_', '-', $area), local_today()->format('Y-m-d')));
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // so spreadsheet apps read £ and ° correctly
fputcsv($out, ['Date', 'Time', 'Entry', ...array_map(fn ($f) => $f[0], array_values($fields)), 'Notes'], ',', '"', '\\');
foreach ($events as $e) {
    $spec = $kinds[$e['kind']] ?? null;
    if ($spec === null) {
        continue;
    }
    $cells = [local_time($e['happened_at'], 'Y-m-d'), empty($spec['day_only']) ? local_time($e['happened_at'], 'H:i') : '', preg_replace('/^(Log|Note) (a |an )?/', '', $spec['label'])];
    foreach ($fields as $key => $field) {
        $v = $e['details'][$key] ?? null;
        $cells[] = $v === null || !isset($spec['fields'][$key]) ? '' : ($field[1] === 'checks' ? implode('; ', array_map(fn ($k) => $field[2][$k] ?? $k, (array) $v))
            : ($field[1] === 'bool' ? ($v ? 'Yes' : '') : ($field[1] === 'select' ? ($field[2][$v] ?? $v) : $v)));
    }
    $cells[] = $e['notes'] ?? '';
    fputcsv($out, array_map('condition_csv_safe', $cells), ',', '"', '\\');
}
fclose($out);
