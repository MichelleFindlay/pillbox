<?php
/*
 * A one-page summary of a long-term condition area for a clinician (condition_summary.php?area=epilepsy):
 * seizures for neurology, weights and symptoms for the heart failure nurse, falls and medicines for a
 * medication review, and so on. The settings, the diary counted by month and listed, the medicines,
 * the readings and results that go with the area, and its checks. Printable.
 */
require __DIR__ . '/../src/bootstrap.php';

$user = require_login();
$uid = (int) $user['id'];
$today = local_today();
$area = isset(CONDITION_MODULES[get('area')]) ? get('area') : null;
if ($area === null || !share_area_allowed($area)) {
    redirect('care.php');
}
$months = in_array((int) get('months'), [3, 6, 12, 24], true) ? (int) get('months') : 6;
$from = $today->modify('first day of this month')->modify('-' . ($months - 1) . ' months');
$fromUtc = local_to_utc($from->format('Y-m-d') . ' 00:00') ?? gmdate('Y-m-d H:i:s', $from->getTimestamp());
$a = CARE_AREAS[$area];
$profileFields = CONDITION_PROFILES[$area];
$profile = array_intersect_key(care_profile($uid, $area), $profileFields);
$kinds = CONDITION_EVENTS[$area] ?? [];
$events = [];
foreach (array_keys($kinds) as $kind) {
    $events[$kind] = $area === 'glp1' && $kind === 'injection'
        ? array_filter(glp_injections($uid, user_medications($uid)), fn ($e) => $e['happened_at'] >= $fromUtc)
        : care_events($uid, $area, $kind, $fromUtc);
}
$allMeds = user_medications($uid);
$meds = match ($area) {
    'later_life' => $allMeds, // a medication review (or an operation, a trip, a carer) looks at all of them
    'epilepsy'   => array_merge(meds_matching($allMeds, AED_PATTERN), meds_matching($allMeds, RESCUE_PATTERN)),
    'kidney'     => array_merge(meds_matching($allMeds, CARE_AREA_MED_PATTERNS['kidney']), meds_matching($allMeds, SADMANS_PATTERN)),
    'heart'      => array_merge(meds_matching($allMeds, CARE_AREA_MED_PATTERNS['heart']), meds_matching($allMeds, '/\b(\w+olol|\w+pril|\w+sartan|furosemide|bumetanide|spironolactone|eplerenone|\w+gliflozin|amiodarone|statin|\w+statin)\b/i')),
    'parkinsons' => meds_matching($allMeds, PD_MED_PATTERN),
    'transplant' => meds_matching($allMeds, TX_MED_PATTERN),
    'arthritis'  => array_merge(meds_matching($allMeds, DMARD_PATTERN), meds_matching($allMeds, BIOLOGIC_PATTERN), meds_matching($allMeds, FOLIC_PATTERN)),
    'hiv'        => meds_matching($allMeds, ART_PATTERN),
    'sickle_cell' => array_merge(meds_matching($allMeds, HYDROXYCARBAMIDE_PATTERN), meds_matching($allMeds, PENICILLIN_V_PATTERN), meds_matching($allMeds, FOLIC_PATTERN), meds_matching($allMeds, OPIOID_ANY_PATTERN)),
    'stroke'     => array_merge(meds_matching($allMeds, ANTIPLATELET_PATTERN), meds_matching($allMeds, ANTICOAGULANT_PATTERN), meds_matching($allMeds, STATIN_PATTERN), meds_matching($allMeds, '/\b(\w+pril|\w+sartan|amlodipine|indapamide)\b/i')),
    'dementia', 'surgery', 'travel_health' => $allMeds,
    'pain'       => array_merge(meds_matching($allMeds, OPIOID_ANY_PATTERN), meds_matching($allMeds, GABAPENTINOID_PATTERN), meds_matching($allMeds, NSAID_PATTERN), meds_matching($allMeds, PARACETAMOL_PATTERN), meds_matching($allMeds, '/\b(amitriptyline|duloxetine|nortriptyline)\b/i')),
    'gout'       => array_merge(meds_matching($allMeds, ALLOPURINOL_PATTERN), meds_matching($allMeds, COLCHICINE_PATTERN), meds_matching($allMeds, NSAID_PATTERN)),
    'fertility'  => meds_matching($allMeds, IVF_MED_PATTERN),
    'prostate'   => array_merge(meds_matching($allMeds, ALPHA_BLOCKER_PATTERN), meds_matching($allMeds, FIVE_ARI_PATTERN), meds_matching($allMeds, PROSTATE_CANCER_MED_PATTERN)),
    'liver'      => array_merge(meds_matching($allMeds, CARE_AREA_MED_PATTERNS['liver']), meds_matching($allMeds, LACTULOSE_PATTERN), meds_matching($allMeds, '/\b(propranolol|carvedilol|spironolactone|furosemide)\b/i')),
    'bladder'    => meds_matching($allMeds, BLADDER_MED_PATTERN),
    default      => meds_matching($allMeds, CARE_AREA_MED_PATTERNS[$area] ?? '/(?!)/'),
};
$meds = array_values(array_column($meds, null, 'id'));
$schedules = $meds ? schedules_by_medication(array_column($meds, 'id'), $today->format('Y-m-d')) : [];
$readingMetrics = ['heart' => ['weight' => 'kg'], 'glp1' => ['weight' => 'kg'], 'cancer' => ['temperature' => '°C'], 'kidney' => ['weight' => 'kg'],
    'transplant' => ['temperature' => '°C'], 'sickle_cell' => ['temperature' => '°C'], 'fatigue' => ['heart_rate' => 'bpm']][$area] ?? [];
$readings = [];
foreach ($readingMetrics as $metric => $unit) {
    $readings[$metric] = recent_readings($uid, $metric, (int) $from->diff($today)->days + 1);
}
$labs = recent_labs($uid, ['kidney' => ['egfr', 'creatinine', 'potassium', 'acr', 'haemoglobin'], 'heart' => ['egfr', 'potassium', 'sodium', 'inr'],
    'bowel' => ['calprotectin', 'haemoglobin', 'crp', 'ferritin'], 'bone' => ['vitamin_d', 'calcium'], 'later_life' => ['egfr', 'sodium'],
    'transplant' => ['tacrolimus', 'ciclosporin', 'creatinine', 'egfr', 'alt', 'wbc'], 'arthritis' => ['wbc', 'neutrophils', 'alt', 'egfr', 'crp', 'esr'], 'hiv' => ['viral_load', 'cd4', 'egfr'],
    'sickle_cell' => ['haemoglobin', 'neutrophils', 'platelets', 'ferritin'], 'ms' => ['wbc', 'neutrophils', 'alt'], 'stroke' => ['ldl', 'cholesterol', 'hba1c'], 'gout' => ['urate', 'egfr'],
    'endo_pcos' => ['hba1c', 'testosterone', 'haemoglobin'], 'prostate' => ['psa'], 'liver' => ['alt', 'alp', 'ggt', 'bilirubin', 'albumin', 'platelets', 'inr']][$area] ?? [], 30);
$labs = array_filter($labs, fn ($l) => isset(LAB_TESTS[$l['test']]));
$checks = [];
foreach (health_checks($uid, $area) as $c) {
    [$due] = check_next_due($c, $user, $today);
    $checks[] = [$c, $due];
}

render_header($a['title'] . ' summary', 'care');
?>
<div class="filters no-print card">
    <form method="get" class="inline-form"><input type="hidden" name="area" value="<?= h($area) ?>">
        <label>Period <select name="months"><?php foreach ([3, 6, 12, 24] as $m): ?><option value="<?= $m ?>"<?= selected($m === $months) ?>>Last <?= $m ?> months</option><?php endforeach; ?></select></label>
        <button class="btn" type="submit">Show</button></form>
    <button class="btn btn-primary" type="button" data-print>Print / save as PDF</button>
    <?php if (CONDITION_EVENTS[$area] ?? null): ?><a class="btn" href="<?= h(url('condition_export.php?area=' . $area)) ?>">Diary as CSV</a><?php endif; ?>
    <a class="btn" href="<?= h(url('care.php?area=' . $area)) ?>">&larr; <?= h($a['short']) ?></a>
</div>
<article class="report">
    <header class="report-head">
        <?= logo_svg(56) ?>
        <div>
            <h1><?= h($a['title']) ?>: summary</h1>
            <p><strong><?= h($user['display_name']) ?></strong><?= $user['pronouns'] ? ' (' . h($user['pronouns']) . ')' : '' ?><?= $user['date_of_birth'] ? ' · born ' . h(date('j M Y', strtotime($user['date_of_birth']))) : '' ?></p>
            <p class="muted"><?= h($from->format('j M Y')) ?> to <?= h($today->format('j M Y')) ?> · generated <?= h($today->format('j M Y')) ?></p>
        </div>
    </header>
    <?php if ($profile): ?>
    <section>
        <h2>About my condition and care</h2>
        <dl class="stats"><?php foreach ($profile as $key => $value): ?>
            <div><dt><?= h($profileFields[$key][0]) ?></dt><dd><?= nl2br(h(condition_value_text($profileFields[$key], $value))) ?></dd></div>
        <?php endforeach; ?></dl>
    </section>
    <?php endif; ?>
    <?php foreach ($kinds as $kind => $spec): $list = $events[$kind]; $byMonth = condition_months($list, $today, $months); ?>
    <section>
        <h2><?= h(preg_replace('/^(Log|Note) (a |an )?/', '', $spec['label'])) ?>: <?= count($list) ?></h2>
        <?php if ($list): ?>
        <table><thead><tr><th>Month</th><th class="num">Entries</th><?php if (isset($spec['amount']) || $area === 'quit'): ?><th class="num">Total</th><?php endif; ?></tr></thead><tbody>
        <?php foreach ($byMonth as $label => [$n, $total]): ?>
            <tr><td><?= h($label) ?></td><td class="num"><?= $n ?></td><?php if (isset($spec['amount']) || $area === 'quit'): ?><td class="num"><?= h(num(round($total, 1))) ?></td><?php endif; ?></tr>
        <?php endforeach; ?>
        </tbody></table>
        <ul class="small"><?php foreach (array_slice($list, 0, 60) as $e): ?>
            <li><?= h(local_time($e['happened_at'], empty($spec['day_only']) ? 'D j M Y H:i' : 'D j M Y')) ?><?= ($t = condition_event_text($area, $e)) !== '' ? ': ' . h($t) : '' ?><?= $e['notes'] ? ' (' . h($e['notes']) . ')' : '' ?></li>
        <?php endforeach; ?></ul>
        <?php if (count($list) > 60): ?><p class="muted small">The latest 60 are listed; all <?= count($list) ?> are in the CSV.</p><?php endif; ?>
        <?php else: ?><p class="muted small">None recorded in this period.</p><?php endif; ?>
    </section>
    <?php endforeach; ?>
    <?php if ($area === 'child'): foreach (child_list($uid) as $c): ?>
    <section>
        <h2><?= h($c['name']) ?><?= !empty($c['dob']) ? ' · born ' . h((new DateTimeImmutable($c['dob']))->format('j M Y')) : '' ?></h2>
        <dl class="stats"><?php foreach (CHILD_FIELDS as $key => $field): if ($key === 'name' || $key === 'dob' || empty($c[$key])) { continue; } ?>
            <div><dt><?= h($field[0]) ?></dt><dd><?= nl2br(h(condition_value_text($field, $c[$key]))) ?></dd></div>
        <?php endforeach; ?></dl>
    </section>
    <?php endforeach; endif; ?>
    <section>
        <h2>Medicines</h2>
        <?php if ($area === 'parkinsons' && $meds): ?><p><strong>Time-critical: these must be given at the times shown, within 30 minutes. Please don't stop them or delay them, including if I am nil by mouth: ask the Parkinson's team or pharmacist about another route.</strong></p><?php endif; ?>
        <?php if (!$meds): ?><p class="muted"><?= meds_not_shared() ? 'Not shared.' : 'None recorded that relate to this.' ?></p><?php endif; ?>
        <ul><?php foreach ($meds as $m): ?><li><strong><?= h($m['name']) ?></strong> <?= h((string) $m['strength']) ?> · <?= h(medication_regimen($m, $schedules[$m['id']] ?? [])) ?>
            <?= $area === 'later_life' && preg_match(FALLS_RISK_PATTERN, $m['name']) ? ' <em>(can make falls more likely)</em>' : '' ?></li><?php endforeach; ?></ul>
    </section>
    <?php foreach ($readings as $metric => $rows): if (!$rows) { continue; } ?>
    <section>
        <h2><?= h(ucfirst($metric)) ?></h2>
        <p class="small"><?= h(implode(' · ', array_map(fn ($r) => local_time($r['recorded_at'], 'j M') . ' ' . num($r['value1']) . ' ' . $readingMetrics[$metric], array_slice($rows, 0, 40)))) ?></p>
        <?php if (count($rows) > 1): $ts = fn ($r) => strtotime($r['recorded_at'] . ' UTC'); ?>
        <?= svg_line_chart([['label' => ucfirst($metric), 'unit' => $readingMetrics[$metric], 'points' => array_map(fn ($r) => [$ts($r), (float) $r['value1']], array_reverse($rows))]],
            $from->getTimestamp(), time(), ucfirst($metric)) ?>
        <?php endif; ?>
    </section>
    <?php endforeach; ?>
    <?php if ($labs): ?>
    <section>
        <h2>Results</h2>
        <p class="small"><?= h(implode(' · ', array_map(fn ($r) => LAB_TESTS[$r['test']][0] . ' ' . num($r['value']) . ' ' . $r['unit'] . ' (' . local_time($r['taken_at'], 'j M Y') . ')', $labs))) ?></p>
    </section>
    <?php endif; ?>
    <?php if ($checks): ?>
    <section>
        <h2>Checks</h2>
        <ul class="small"><?php foreach ($checks as [$c, $due]): ?>
            <li><?= h($c['label']) ?><?= $c['last_done'] ? ': last ' . h((new DateTimeImmutable($c['last_done']))->format('j M Y')) : '' ?><?= $due ? ' · next ' . h($due->format('j M Y')) : '' ?></li>
        <?php endforeach; ?></ul>
    </section>
    <?php endif; ?>
    <section>
        <h2>Questions and notes</h2>
        <div class="write-lines"></div>
    </section>
</article>
<?php render_footer();
