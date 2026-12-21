<?php
declare(strict_types=1);

/*
 * Long-term conditions in Care: epilepsy, GLP-1 injections, adrenal insufficiency, heart, stopping
 * smoking and alcohol, kidneys, cancer treatment, bowel, bones, sexual health and later life, and
 * (in specialist.php, neuro_areas.php, fatigue_pain.php, reproductive.php, body_areas.php and
 * life_events.php) twenty more, from Parkinson's to caring for a child.
 *
 * They share one engine, so each area only describes what is particular to it:
 * - care_profiles: one JSON row per person and area (a quit date, a 24-hour line, a care plan).
 *   The fields are in CONDITION_PROFILES, and one form saves them ('<prefix>_profile').
 * - care_events: diary entries (seizures, falls, drinks, flares, injections, sick days). Each kind's
 *   form is described in CONDITION_EVENTS; the values go in `details` (JSON), the main number in
 *   `amount` (minutes, units, stools) so it can be added up. Posted as '<prefix>_event'.
 * - Anything else ('<prefix>_...') goes to the area's own <prefix>_handle_post(), and the page is
 *   drawn by <prefix>_sections(), both in the area's file (epilepsy.php and so on).
 * Advice follows the NHS, MHRA, DVLA and NICE (checked December 2026).
 */

// Care area => action prefix (and the prefix of its functions).
const CONDITION_MODULES = ['epilepsy' => 'ep', 'glp1' => 'glp', 'adrenal' => 'ai', 'heart' => 'hf', 'quit' => 'quit', 'kidney' => 'ckd',
    'cancer' => 'onc', 'bowel' => 'bowel', 'bone' => 'bone', 'sexual_health' => 'sh', 'later_life' => 'll',
    'parkinsons' => 'pd', 'transplant' => 'tx', 'arthritis' => 'ra', 'hiv' => 'hiv', 'sickle_cell' => 'scd', 'ms' => 'ms', 'stroke' => 'stroke', 'dementia' => 'dem',
    'fatigue' => 'mecfs', 'pain' => 'pain', 'gout' => 'gout', 'endo_pcos' => 'endo', 'fertility' => 'ivf', 'prostate' => 'prost', 'liver' => 'liver', 'bladder' => 'bladder',
    'lymphoedema' => 'lymph', 'surgery' => 'surg', 'travel_health' => 'trav', 'child' => 'child'];

// Medicines spotted by name for warnings. (Brand names as sold in the UK.)
const VALPROATE_PATTERN = '/\b(valpro\w*|epilim|depakote|episenta|epival|convulex|dyzantil|belvo)\b/i';
const ENZYME_AED_PATTERN = '/\b(carbamazepine|tegretol|carbagen|oxcarbazepine|trileptal|eslicarbazepine|zebinix|phenytoin|epanutin|phenobarbital|phenobarbitone|primidone|mysoline|topiramate|topamax|perampanel|fycompa|rufinamide|inovelon|cenobamate|ontozry)\b/i';
const LAMOTRIGINE_PATTERN = '/\b(lamotrigine|lamictal)\b/i';
const AED_PATTERN = '/\b(lamotrigine|lamictal|levetiracetam|keppra|desitrend|brivaracetam|briviact|lacosamide|vimpat|zonisamide|zonegran|clobazam|frisium|clonazepam|ethosuximide|zarontin|valpro\w*|epilim|episenta|carbamazepine|tegretol|oxcarbazepine|trileptal|eslicarbazepine|zebinix|phenytoin|epanutin|phenobarbital|primidone|topiramate|topamax|perampanel|fycompa|rufinamide|cenobamate|ontozry|fenfluramine|fintepla|cannabidiol|epidyolex|stiripentol|vigabatrin|sabril)\b/i';
const RESCUE_PATTERN = '/\b(buccolam|midazolam|epistatus|diazepam|stesolid|rectal diazepam|nayzilam)\b/i';
const PILL_PATTERN = '/\b(pill|ethinylestradiol|microgynon|rigevidon|levest|ovranette|maexeni|yasmin|lucette|cilest|marvelon|gedarel|femodene|katya|millinette|eloine|zoely|qlaira|desogestrel|cerazette|cerelle|hana|lovima|feanolla|norgeston|noriday|norethisterone|slynd|drospirenone)\b/i';
const TIRZEPATIDE_PATTERN = '/\b(tirzepatide|mounjaro)\b/i';
const SEMAGLUTIDE_PATTERN = '/\b(semaglutide|wegovy|ozempic|rybelsus)\b/i';
const GLP1_PATTERN = '/\b(tirzepatide|mounjaro|semaglutide|wegovy|ozempic|rybelsus|liraglutide|saxenda|victoza|dulaglutide|trulicity|exenatide|byetta|bydureon)\b/i';
const SULFONYLUREA_PATTERN = '/\b(gliclazide|diamicron|glimepiride|amaryl|glipizide|glibenclamide|tolbutamide)\b/i';
const INSULIN_PATTERN = '/\b(insulin|novorapid|humalog|fiasp|lyumjev|apidra|levemir|lantus|abasaglar|toujeo|tresiba|semglee|humulin|insuman|actrapid|novomix|awiqli)\b/i';
const STEROID_PATTERN = '/\b(prednisolone|prednisone|hydrocortisone|plenadren|efmody|dexamethasone|methylprednisolone|medrone|deflazacort|calcort|fludrocortisone|betamethasone|budesonide)\b/i';
const DOAC_PATTERN = '/\b(apixaban|eliquis|rivaroxaban|xarelto|edoxaban|lixiana|dabigatran|pradaxa)\b/i';
const ANTICOAGULANT_PATTERN = '/\b(apixaban|eliquis|rivaroxaban|xarelto|edoxaban|lixiana|dabigatran|pradaxa|warfarin|acenocoumarol|sinthrome|phenindione)\b/i';
const NSAID_PATTERN = '/\b(ibuprofen|nurofen|brufen|naproxen|naprosyn|diclofenac|voltarol|celecoxib|celebrex|etoricoxib|arcoxia|meloxicam|mefenamic|indometacin|ketoprofen|aspirin)\b/i';
const BISPHOSPHONATE_PATTERN = '/\b(alendron\w*|fosamax|binosto|risedronate|actonel|ibandron\w*|bonviva|zoledronic|aclasta)\b/i';
const DENOSUMAB_PATTERN = '/\b(denosumab|prolia|xgeva)\b/i';
// "Sick day" medicines (Think Kidneys / NICE): paused during a dehydrating illness, if a clinician has said so.
const SADMANS_PATTERN = '/\b(\w+pril|\w+sartan|entresto|furosemide|bumetanide|\w*thiazide|indapamide|spironolactone|eplerenone|metformin|glucophage|ibuprofen|naproxen|diclofenac|\w+gliflozin|forxiga|jardiance|invokana)\b/i';
// Medicines that make falls more likely (NICE NG249 lists these among others).
const FALLS_RISK_PATTERN = '/\b(diazepam|lorazepam|temazepam|nitrazepam|clonazepam|zopiclone|zolpidem|amitriptyline|nortriptyline|mirtazapine|trazodone|quetiapine|olanzapine|risperidone|haloperidol|codeine|co-?codamol|tramadol|morphine|oxycodone|gabapentin|pregabalin|doxazosin|tamsulosin|oxybutynin|tolterodine|chlorphenamine|promethazine)\b/i';

/** A person's settings for an area (missing keys mean not filled in). */
function care_profile(int $userId, string $area): array
{
    $json = q('SELECT data FROM care_profiles WHERE user_id = ? AND area = ?', [$userId, $area])->fetchColumn();
    $data = $json ? json_decode((string) $json, true) : [];
    return is_array($data) ? $data : [];
}

function care_profile_save(int $userId, string $area, array $data): void
{
    q('INSERT INTO care_profiles (user_id, area, data) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE data = VALUES(data)',
        [$userId, $area, json_encode($data, JSON_UNESCAPED_UNICODE)]);
}

/** Diary entries in an area (of one kind, or all), newest first, with details decoded. */
function care_events(int $userId, string $area, ?string $kind = null, ?string $fromUtc = null, int $limit = 1000): array
{
    $sql = 'SELECT * FROM care_events WHERE user_id = ? AND area = ?' . ($kind !== null ? ' AND kind = ?' : '') . ($fromUtc !== null ? ' AND happened_at >= ?' : '')
        . ' ORDER BY happened_at DESC, id DESC LIMIT ' . max(1, $limit);
    $rows = q($sql, array_values(array_filter([$userId, $area, $kind, $fromUtc], fn ($v) => $v !== null)))->fetchAll();
    foreach ($rows as &$r) {
        $d = json_decode((string) $r['details'], true);
        $r['details'] = is_array($d) ? $d : [];
    }
    return $rows;
}

function care_event_add(int $userId, string $area, string $kind, string $atUtc, ?float $amount, array $details, ?string $notes): int
{
    q('INSERT INTO care_events (user_id, area, kind, happened_at, amount, details, notes) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$userId, $area, $kind, $atUtc, $amount, $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null, $notes]);
    return (int) db()->lastInsertId();
}

/** Medicines (from a list) whose name or reason matches. */
function meds_matching(array $meds, string $pattern): array
{
    return array_values(array_filter($meds, fn ($m) => preg_match($pattern, $m['name'] . ' ' . ($m['brand'] ?? '') . ' ' . ($m['reason'] ?? ''))));
}

function med_names(array $meds): string
{
    return implode(', ', array_unique(array_map(fn ($m) => trim($m['name'] . ' ' . ($m['strength'] ?? '')), $meds)));
}

/** Could this person become pregnant, as far as we know? (Unknown counts as yes, so warnings aren't missed.) */
function could_be_pregnant(array $user): bool
{
    $uterus = body_has($user, 'uterus');
    if ($uterus !== null) {
        return $uterus && (user_age($user) ?? 30) < 56;
    }
    return ($user['sex'] ?? null) !== 'male' && (user_age($user) ?? 30) < 56;
}

/** Might this person father a child? (Testes in the body inventory, or male on the GP record if it isn't filled in.) */
function could_father(array $user): bool
{
    $testes = body_has($user, 'testes');
    return $testes ?? (($user['sex'] ?? null) === 'male');
}

/** Days between a date and today (negative: in the future). */
function days_since(string $ymd, DateTimeImmutable $today): int
{
    return (int) (new DateTimeImmutable($ymd, $today->getTimezone()))->diff($today)->format('%r%a');
}

/** Where to go after a form: the page it came from (Today's quick log), or the area. */
function condition_return(string $fallback): string
{
    return safe_return(post('return'), $fallback);
}

/** When a diary entry happened, from the posted date and time (UTC), or null if missing or in the future. */
function condition_posted_time(DateTimeImmutable $today): ?string
{
    $day = parse_date(post('date')) ?: $today;
    if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', post('time'))) {
        $at = local_to_utc($day->format('Y-m-d') . ' ' . post('time'));
    } else { // a whole day (or no time given): midday, or now if that's still to come today
        $at = local_to_utc($day->format('Y-m-d') . ' 12:00');
        $at = $at !== null && $day->format('Y-m-d') === $today->format('Y-m-d') ? min($at, utc_now()) : $at;
    }
    return $at === null || $at > gmdate('Y-m-d H:i:s', time() + 300) ? null : $at;
}

/** The main number of an entry (minutes, units, stools), from its values. */
function condition_event_amount(string $area, string $kind, array $details): ?float
{
    $spec = CONDITION_EVENTS[$area][$kind];
    $amount = isset($spec['amount']) && isset($details[$spec['amount']]) ? (float) $details[$spec['amount']] : null;
    $hook = CONDITION_MODULES[$area] . '_event_amount';
    return function_exists($hook) ? $hook($kind, $details, $amount) : $amount;
}

/** One of the person's own diary entries, with details decoded. */
function find_care_event(int $userId, string $area, int $id): ?array
{
    $e = q('SELECT * FROM care_events WHERE id = ? AND user_id = ? AND area = ?', [$id, $userId, $area])->fetch();
    if (!$e || !isset(CONDITION_EVENTS[$area][$e['kind']])) {
        return null;
    }
    $d = json_decode((string) $e['details'], true);
    $e['details'] = is_array($d) ? $d : [];
    return $e;
}

/** The values for "Same again": the last entry's, changed where the area says so (the next injection site). */
function condition_repeat_details(int $userId, string $area, array $event): array
{
    $hook = CONDITION_MODULES[$area] . '_repeat_details';
    return function_exists($hook) ? $hook($userId, $event['kind'], $event['details']) : $event['details'];
}

/** Save a new diary entry, run the area's follow-up, and flash what it says. */
function condition_save_event(array $user, string $area, string $kind, string $at, array $details, ?string $notes): void
{
    $spec = CONDITION_EVENTS[$area][$kind];
    $amount = condition_event_amount($area, $kind, $details);
    care_event_add((int) $user['id'], $area, $kind, $at, $amount, $details, $notes);
    $hook = CONDITION_MODULES[$area] . '_after_event';
    $message = function_exists($hook) ? $hook($user, $kind, $details, $amount) : null;
    flash($message ? 'warning' : 'success', $message ?? ($spec['saved'] ?? 'Saved.'));
}

/** Actions posted from a condition area's page (or Today's quick log); always redirects. */
function condition_handle_post(array $user, string $area, DateTimeImmutable $today): never
{
    $uid = (int) $user['id'];
    $prefix = CONDITION_MODULES[$area];
    $back = 'care.php?area=' . $area;
    switch (substr(post('action'), strlen($prefix) + 1)) {
        case 'event':
            $kind = post('kind');
            $spec = CONDITION_EVENTS[$area][$kind] ?? null;
            if ($spec === null) {
                redirect($back);
            }
            $at = condition_posted_time($today);
            if ($at === null) {
                flash('error', 'Choose when it happened (not in the future).');
                redirect(condition_return($back . '#' . $area . '-' . $kind));
            }
            condition_save_event($user, $area, $kind, $at, condition_values_from_post($spec['fields']), trim(mb_substr(post('notes'), 0, 1000)) ?: null);
            redirect(condition_return($back . '#' . $area . '-' . $kind));
        case 'event_repeat': // "Same again": the last entry's values, now
            $event = find_care_event($uid, $area, (int) post('event_id'));
            if ($event === null) {
                redirect(condition_return($back));
            }
            condition_save_event($user, $area, $event['kind'], offline_time() ?? utc_now(), condition_repeat_details($uid, $area, $event), null);
            redirect(condition_return($back . '#' . $area . '-' . $event['kind']));
        case 'event_update':
            $event = find_care_event($uid, $area, (int) post('event_id'));
            if ($event === null) {
                redirect($back);
            }
            $kind = $event['kind'];
            $at = condition_posted_time($today);
            if ($at === null) {
                flash('error', 'Choose when it happened (not in the future).');
                redirect($back . '#' . $area . '-' . $kind);
            }
            $details = condition_values_from_post(CONDITION_EVENTS[$area][$kind]['fields']);
            q('UPDATE care_events SET happened_at = ?, amount = ?, details = ?, notes = ? WHERE id = ? AND user_id = ?',
                [$at, condition_event_amount($area, $kind, $details), $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
                    trim(mb_substr(post('notes'), 0, 1000)) ?: null, $event['id'], $uid]);
            flash('success', 'Entry changed.');
            redirect($back . '#' . $area . '-' . $kind);
        case 'event_delete': // no "are you sure?": the next page offers Undo
            $row = q('SELECT * FROM care_events WHERE id = ? AND user_id = ? AND area = ?', [(int) post('event_id'), $uid, $area])->fetch();
            if ($row) {
                undo_keep($uid, 'Diary entry (' . local_time($row['happened_at'], 'j M, H:i') . ')', [['care_events', $row]]);
                q('DELETE FROM care_events WHERE id = ?', [$row['id']]);
            }
            redirect($back . '#' . $area . '-' . post('kind'));
        case 'profile':
            $fields = CONDITION_PROFILES[$area] ?? [];
            $old = care_profile($uid, $area);
            $new = condition_values_from_post($fields) + array_diff_key($old, $fields);
            care_profile_save($uid, $area, $new);
            $added = condition_auto_checks($user, $area, $new);
            flash('success', 'Saved.' . ($added ? ' Added to your checks: ' . implode(', ', $added) . '.' : ''));
            redirect($back . '#' . $area . '-profile');
    }
    $fn = $prefix . '_handle_post';
    if (function_exists($fn)) {
        $fn($user, $today);
    }
    redirect($back);
}

/**
 * Field specs: key => [label, type, options]. Types: text (options: max length), textarea, number ([min, max, step, unit]),
 * date, time, bool, select ([value => label]), checks ([value => label], several), tel.
 */
function condition_values_from_post(array $fields): array
{
    return condition_values_from(is_array($_POST) ? $_POST : [], $fields);
}

/** The same, from any array of raw values (a CSV row being imported). */
function condition_values_from(array $input, array $fields): array
{
    $out = [];
    foreach ($fields as $key => [$label, $type]) {
        $opt = $fields[$key][2] ?? null;
        $raw = $input[$key] ?? null;
        if ($type !== 'checks' && is_array($raw)) {
            $raw = null;
        }
        $value = match ($type) {
            'bool'   => ($raw ?? '') === '1',
            'number' => is_numeric($raw) && (float) $raw >= $opt[0] && (float) $raw <= $opt[1] ? (float) $raw : null,
            'date'   => ($d = parse_date((string) $raw)) ? $d->format('Y-m-d') : null,
            'time'   => is_string($raw) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $raw) ? $raw : null,
            'select' => is_string($raw) && isset($opt[$raw]) ? $raw : null,
            'checks' => array_values(array_intersect(array_map('strval', array_keys($opt)), array_map('strval', (array) ($raw ?? [])))),
            'textarea' => trim(mb_substr((string) $raw, 0, 2000)),
            default  => trim(mb_substr((string) $raw, 0, (int) ($opt ?? 150))),
        };
        if ($value !== null && $value !== '' && $value !== [] && $value !== false) { // an unticked box is left out, like an empty field
            $out[$key] = $value;
        }
    }
    return $out;
}

/** The inputs for a set of fields, filled in from $values. */
function condition_fields(array $fields, array $values = []): void
{
    foreach ($fields as $key => [$label, $type]) {
        $opt = $fields[$key][2] ?? null;
        $v = $values[$key] ?? null;
        $name = h($key);
        switch ($type) {
            case 'bool':
                echo '<label class="check"><input type="checkbox" name="' . $name . '" value="1"' . checked((bool) $v) . '> ' . h($label) . '</label>';
                break;
            case 'checks':
                echo '<fieldset><legend>' . h($label) . '</legend><div class="checks">';
                foreach ($opt as $k => $l) {
                    echo '<label class="check"><input type="checkbox" name="' . $name . '[]" value="' . h((string) $k) . '"' . checked(in_array((string) $k, array_map('strval', (array) $v), true)) . '> ' . h($l) . '</label>';
                }
                echo '</div></fieldset>';
                break;
            case 'select':
                echo '<label>' . h($label) . ' <select name="' . $name . '"><option value="">&ndash;</option>';
                foreach ($opt as $k => $l) {
                    echo '<option value="' . h((string) $k) . '"' . selected($v !== null && (string) $v === (string) $k) . '>' . h($l) . '</option>';
                }
                echo '</select></label>';
                break;
            case 'number':
                [$min, $max, $step] = $opt;
                echo '<label><span>' . h($label) . (isset($opt[3]) ? ' <span class="muted small">(' . h($opt[3]) . ')</span>' : '') . '</span> <input type="number" name="' . $name . '" min="' . $min . '" max="' . $max . '" step="' . $step . '" inputmode="decimal" value="' . h($v === null ? '' : num($v)) . '"></label>';
                break;
            case 'textarea':
                echo '<label>' . h($label) . ' <textarea name="' . $name . '" rows="3" maxlength="2000">' . h((string) $v) . '</textarea></label>';
                break;
            case 'date':
            case 'time':
            case 'tel':
                echo '<label>' . h($label) . ' <input type="' . $type . '" name="' . $name . '" value="' . h((string) $v) . '"></label>';
                break;
            default:
                echo '<label>' . h($label) . ' <input name="' . $name . '" maxlength="' . (int) ($opt ?? 150) . '" value="' . h((string) $v) . '"></label>';
        }
    }
}

/** The settings card for an area: a summary of what's filled in, and the form to change it. */
function condition_profile_card(string $area, string $title, array $profile, bool $canEdit, string $intro = ''): void
{
    $fields = CONDITION_PROFILES[$area];
    $prefix = CONDITION_MODULES[$area];
    $filled = array_intersect_key($fields, $profile);
    ?>
<section class="card" id="<?= h($area) ?>-profile">
    <h2><?= h($title) ?></h2>
    <?php if ($intro !== ''): ?><p class="small"><?= $intro ?></p><?php endif; ?>
    <p class="muted small"><?= count($filled) ?> of <?= count($fields) ?> filled in<?= count($filled) < count($fields) ? '. Only fill in what helps you: empty ones are simply left out.' : '.' ?></p>
    <?php if ($filled): ?><dl class="stats"><?php foreach ($filled as $key => [$label, $type]): ?>
        <div><dt><?= h($label) ?></dt><dd><?= nl2br(h(condition_value_text($fields[$key], $profile[$key]))) ?></dd></div>
    <?php endforeach; ?></dl><?php endif; ?>
    <?php if ($canEdit): ?>
    <details class="q-edit"<?= $filled ? '' : ' open' ?>><summary><?= $filled ? 'Change' : 'Fill in' ?></summary>
        <form method="post" class="stack"><?= csrf_field() ?><input type="hidden" name="action" value="<?= h($prefix) ?>_profile">
            <div class="grid-2"><?php condition_fields(array_filter($fields, fn ($f) => !in_array($f[1], ['bool', 'checks', 'textarea'], true)), $profile); ?></div>
            <?php condition_fields(array_filter($fields, fn ($f) => in_array($f[1], ['checks', 'textarea'], true)), $profile); ?>
            <div class="checks"><?php condition_fields(array_filter($fields, fn ($f) => $f[1] === 'bool'), $profile); ?></div>
            <span class="inline-actions"><button class="btn btn-primary" type="submit">Save</button></span>
        </form>
    </details>
    <?php endif; ?>
</section>
    <?php
}

/** A stored value as text. */
function condition_value_text(array $field, mixed $value): string
{
    [, $type] = $field;
    $opt = $field[2] ?? null;
    return match ($type) {
        'bool'   => $value ? 'Yes' : 'No',
        'select' => (string) ($opt[$value] ?? $value),
        'checks' => implode(', ', array_map(fn ($k) => $opt[$k] ?? $k, (array) $value)),
        'number' => num($value) . (isset($opt[3]) ? ' ' . $opt[3] : ''),
        'date'   => (new DateTimeImmutable((string) $value))->format('j M Y'),
        default  => (string) $value,
    };
}

/** One diary entry as a line of text: its values, in the order of the form. */
function condition_event_text(string $area, array $event): string
{
    $fields = CONDITION_EVENTS[$area][$event['kind']]['fields'] ?? [];
    $parts = [];
    foreach ($fields as $key => $field) {
        if (!array_key_exists($key, $event['details'])) {
            continue;
        }
        $v = $event['details'][$key];
        $parts[] = match ($field[1]) {
            'bool'   => mb_strtolower($field[0]),
            'number' => num($v) . ' ' . ($field[2][3] ?? mb_strtolower($field[0])),
            'select' => mb_strtolower(condition_value_text($field, $v)),
            'checks' => mb_strtolower(condition_value_text($field, $v)),
            default  => (string) $v,
        };
    }
    return implode(' · ', $parts);
}

/** The form to add a diary entry, or (with $event) to change one. $return: where to go afterwards (Today). */
function condition_event_form(string $area, string $kind, ?array $event = null, string $return = ''): void
{
    $spec = CONDITION_EVENTS[$area][$kind];
    $prefix = CONDITION_MODULES[$area];
    $todayYmd = local_time(utc_now(), 'Y-m-d');
    $values = $event['details'] ?? [];
    $date = $event ? local_time($event['happened_at'], 'Y-m-d') : $todayYmd;
    $time = $event ? local_time($event['happened_at'], 'H:i') : local_time(utc_now(), 'H:i');
    ?>
        <form method="post" class="stack"<?= $return !== '' ? ' action="' . h(url('care.php?area=' . $area)) . '"' : '' ?>><?= csrf_field() ?><input type="hidden" name="action" value="<?= h($prefix) ?>_event<?= $event ? '_update' : '' ?>"><?php
            if ($event): ?><input type="hidden" name="event_id" value="<?= (int) $event['id'] ?>"><?php else: ?><input type="hidden" name="kind" value="<?= h($kind) ?>"><?php endif;
            if ($return !== ''): ?><input type="hidden" name="return" value="<?= h($return) ?>"><?php endif; ?>
            <div class="grid-2">
                <label>When <span class="range-pair"><input type="date" name="date" max="<?= h($todayYmd) ?>" value="<?= h($date) ?>"><?php if (empty($spec['day_only'])): ?><input type="time" name="time" value="<?= h($time) ?>"><?php endif; ?></span></label>
                <?php condition_fields(array_filter($spec['fields'], fn ($f) => !in_array($f[1], ['bool', 'checks'], true)), $values); ?>
            </div>
            <?php condition_fields(array_filter($spec['fields'], fn ($f) => $f[1] === 'checks'), $values); ?>
            <div class="checks"><?php condition_fields(array_filter($spec['fields'], fn ($f) => $f[1] === 'bool'), $values); ?></div>
            <label>Notes <input name="notes" maxlength="1000" value="<?= h((string) ($event['notes'] ?? '')) ?>"></label>
            <span class="inline-actions"><button class="btn btn-primary" type="submit"><?= $event ? 'Save changes' : 'Save' ?></button></span>
        </form>
    <?php
}

/** A one-tap "Same again" button that repeats the latest entry (now), or nothing if there isn't one. */
function condition_repeat_button(string $area, array $events, string $return = ''): void
{
    $events = array_values(array_filter($events, fn ($e) => empty($e['source']))); // not doses ticked off in Meds
    if (!$events) {
        return;
    }
    $last = $events[0];
    $text = condition_event_text($area, ['kind' => $last['kind'], 'details' => condition_repeat_details((int) $last['user_id'], $area, $last)]);
    ?>
    <form method="post" class="inline-form"<?= $return !== '' ? ' action="' . h(url('care.php?area=' . $area)) . '"' : '' ?>><?= csrf_field() ?><input type="hidden" name="action" value="<?= h(CONDITION_MODULES[$area]) ?>_event_repeat"><input type="hidden" name="event_id" value="<?= (int) $last['id'] ?>"><?php
        if ($return !== ''): ?><input type="hidden" name="return" value="<?= h($return) ?>"><?php endif; ?>
        <button class="btn btn-small" type="submit">Same again<?= $text !== '' ? ': ' . h($text) : '' ?></button></form>
    <?php
}

/** The form to add a diary entry, "Same again", and the latest entries with Change and Delete. */
function condition_diary(string $area, string $kind, array $events, bool $canEdit, int $show = 12, bool $open = false): void
{
    $spec = CONDITION_EVENTS[$area][$kind];
    $prefix = CONDITION_MODULES[$area];
    if ($canEdit): ?>
    <details class="q-edit"<?= $open || !$events ? ' open' : '' ?>><summary><?= h($spec['label']) ?></summary>
        <?php condition_event_form($area, $kind); ?>
    </details>
    <?php condition_repeat_button($area, $events);
    endif;
    if ($events): ?>
    <ul class="plain"><?php foreach (array_slice($events, 0, $show) as $e): ?>
        <li class="logline"><span><strong><?= h(local_time($e['happened_at'], empty($spec['day_only']) ? 'D j M Y H:i' : 'D j M Y')) ?></strong>
            <?= ($t = condition_event_text($area, $e)) !== '' ? ' · ' . h($t) : '' ?><?= $e['notes'] ? ' <span class="muted small">· ' . h($e['notes']) . '</span>' : '' ?></span>
            <?php if (!empty($e['source'])): ?><span class="muted small">from Meds</span>
            <?php elseif ($canEdit): ?><details class="q-edit"><summary class="small">Change</summary><?php condition_event_form($area, $kind, $e); ?></details>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="<?= h($prefix) ?>_event_delete"><input type="hidden" name="kind" value="<?= h($kind) ?>"><input type="hidden" name="event_id" value="<?= (int) $e['id'] ?>"><button class="btn-link danger small" type="submit">Delete</button></form><?php endif; ?></li>
    <?php endforeach; ?></ul>
    <?php if (count($events) > $show): ?><p class="muted small">Showing the latest <?= $show ?> of <?= count($events) ?>. All of them are in "Download all my data", or <a href="<?= h(url('condition_export.php?area=' . $area)) ?>">download this diary as a spreadsheet (CSV)</a>.</p><?php endif; ?>
    <?php endif;
}

/** Warnings as flash boxes: [level, text] with level bad | warn | info. */
function condition_warnings(array $warnings): void
{
    foreach ($warnings as [$level, $text]) {
        echo '<p class="flash flash-' . ($level === 'bad' ? 'error' : ($level === 'warn' ? 'warning' : 'info')) . '">' . h($text) . '</p>';
    }
}

/** The red "get help" box at the top of an area. */
function condition_help_box(string $title, string $html): void
{
    echo '<section class="card preg-call"><h2>' . h($title) . '</h2><p class="small">' . $html . '</p></section>';
}

/** Entries per calendar month for the last few months, oldest first: [label => [count, amount]]. */
function condition_months(array $events, DateTimeImmutable $today, int $months = 6): array
{
    $out = [];
    for ($i = $months - 1; $i >= 0; $i--) {
        $out[$today->modify('first day of this month')->modify("-$i months")->format('M Y')] = [0, 0.0];
    }
    foreach ($events as $e) {
        $label = local_time($e['happened_at'], 'M Y');
        if (isset($out[$label])) {
            $out[$label][0]++;
            $out[$label][1] += (float) $e['amount'];
        }
    }
    return $out;
}

/** The latest readings of one metric (weight, temperature...), newest first; empty without Readings access. */
function recent_readings(int $userId, string $metric, int $days = 90): array
{
    return readings_q('SELECT * FROM health_readings WHERE user_id = ? AND metric = ? AND recorded_at >= ? ORDER BY recorded_at DESC',
        [$userId, $metric, gmdate('Y-m-d H:i:s', time() - $days * 86400)])->fetchAll();
}

/** Save a reading from a Care page (weight, temperature). False if readings can't be changed by whoever is signed in. */
function add_reading(int $userId, string $metric, float $value, ?string $context = null, ?string $notes = null): bool
{
    if (!readings_writable()) {
        return false;
    }
    q('INSERT INTO health_readings (user_id, metric, value1, context, notes, recorded_at) VALUES (?, ?, ?, ?, ?, ?)', [$userId, $metric, $value, $context, $notes, offline_time() ?? utc_now()]);
    return true;
}

/** Lab results of some tests, newest first (only if Blood tests is visible to whoever is looking). */
function recent_labs(int $userId, array $tests, int $limit = 20): array
{
    if (!share_area_allowed('bloods') || !$tests) {
        return [];
    }
    return q('SELECT * FROM lab_results WHERE user_id = ? AND test IN (' . implode(',', array_fill(0, count($tests), '?')) . ') ORDER BY taken_at DESC LIMIT ' . $limit,
        [$userId, ...$tests])->fetchAll();
}

// Each area's settings fields and diary kinds (from its own file, which bootstrap.php loads first).
const CONDITION_PROFILES = ['epilepsy' => EP_PROFILE, 'glp1' => GLP_PROFILE, 'adrenal' => AI_PROFILE, 'heart' => HF_PROFILE, 'quit' => QUIT_PROFILE, 'kidney' => CKD_PROFILE,
    'cancer' => ONC_PROFILE, 'bowel' => BOWEL_PROFILE, 'bone' => BONE_PROFILE, 'sexual_health' => SH_PROFILE, 'later_life' => LL_PROFILE,
    'parkinsons' => PD_PROFILE, 'transplant' => TX_PROFILE, 'arthritis' => RA_PROFILE, 'hiv' => HIV_PROFILE, 'sickle_cell' => SCD_PROFILE, 'ms' => MS_PROFILE, 'stroke' => STROKE_PROFILE,
    'dementia' => DEM_PROFILE, 'fatigue' => MECFS_PROFILE, 'pain' => PAIN_PROFILE, 'gout' => GOUT_PROFILE, 'endo_pcos' => ENDO_PROFILE, 'fertility' => IVF_PROFILE, 'prostate' => PROST_PROFILE,
    'liver' => LIVER_PROFILE, 'bladder' => BLADDER_PROFILE, 'lymphoedema' => LYMPH_PROFILE, 'surgery' => SURG_PROFILE, 'travel_health' => TRAV_PROFILE, 'child' => CHILD_PROFILE];
const CONDITION_EVENTS = ['epilepsy' => EP_EVENTS, 'glp1' => GLP_EVENTS, 'adrenal' => AI_EVENTS, 'heart' => HF_EVENTS, 'quit' => QUIT_EVENTS, 'kidney' => CKD_EVENTS,
    'cancer' => ONC_EVENTS, 'bowel' => BOWEL_EVENTS, 'later_life' => LL_EVENTS,
    'parkinsons' => PD_EVENTS, 'transplant' => TX_EVENTS, 'arthritis' => RA_EVENTS, 'hiv' => HIV_EVENTS, 'sickle_cell' => SCD_EVENTS, 'ms' => MS_EVENTS, 'stroke' => STROKE_EVENTS,
    'dementia' => DEM_EVENTS, 'fatigue' => MECFS_EVENTS, 'pain' => PAIN_EVENTS, 'gout' => GOUT_EVENTS, 'endo_pcos' => ENDO_EVENTS, 'fertility' => IVF_EVENTS, 'prostate' => PROST_EVENTS,
    'liver' => LIVER_EVENTS, 'bladder' => BLADDER_EVENTS, 'lymphoedema' => LYMPH_EVENTS, 'surgery' => SURG_EVENTS, 'child' => CHILD_EVENTS];
