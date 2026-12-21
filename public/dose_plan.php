<?php
/*
 * Plan a dose change for one medicine (src/dose_plan.php): describe it ("up 25 mg every 2 weeks to
 * 200 mg") or fill in the steps, check the dates, then save it as the medicine's schedule.
 */
require __DIR__ . '/../src/bootstrap.php';

$user = require_login();
$uid = (int) $user['id'];
$today = local_today();
$todayYmd = $today->format('Y-m-d');
$med = find_medication((int) get('id'), $uid);
if (!$med || !share_can('doses', 'edit')) {
    not_found();
}
$back = 'medication_edit.php?id=' . (int) $med['id'];
[$perUnit, $planUnit] = dose_plan_unit($med);
$quantum = dose_plan_quantum($med);
$current = $med['as_needed'] ? null : dose_plan_current($med, $todayYmd);
$currentPerDay = $current ? round($current['per_day'] * $perUnit, 4) : null;

// The form, with sensible starting values: from tomorrow, at the current dose times.
$f = ['text' => '', 'start' => '', 'step' => '', 'every' => '2', 'every_unit' => 'weeks', 'target' => '', 'from' => $today->modify('+1 day')->format('Y-m-d'),
      'times' => $current['times'] ?? ['08:00'], 'reason' => ''];
$steps = [];
$errors = [];
$notes = [];
if (is_post() && $current) {
    require_post();
    foreach (['text', 'start', 'step', 'every', 'every_unit', 'target', 'from', 'reason'] as $k) {
        $f[$k] = post($k, $f[$k]);
    }
    $f['times'] = array_values(array_unique(array_filter(array_map(fn ($t) => is_string($t) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t) ? $t : null, (array) ($_POST['times'] ?? [])))));
    sort($f['times']);
    if (post('action') === 'read') {
        $parsed = dose_plan_parse($f['text']);
        if (!$parsed) {
            $errors[] = 'Pillbox couldn\'t read that. Try something like "up 25 mg every 2 weeks to 200 mg", or fill in the boxes.';
        }
        // "Up 25 mg" with no starting amount: the first step is from today's dose.
        if (!isset($parsed['start']) && isset($parsed['step']) && $currentPerDay) {
            $parsed['start'] = (string) max(0, $currentPerDay + (($parsed['direction'] ?? 'up') === 'up' ? 1 : -1) * (float) $parsed['step']);
        }
        unset($parsed['direction']);
        $f = array_merge($f, $parsed);
    }
    if (!$f['times']) {
        $errors[] = 'Add at least one dose time.';
    } elseif (count($f['times']) > 6) {
        $errors[] = 'Up to 6 dose times a day.';
    }
    $from = parse_date($f['from']);
    if (!$from || $from < $today) {
        $errors[] = 'Choose a start date from today on.';
    } elseif ($from == $today && q('SELECT 1 FROM dose_logs WHERE medication_id = ? AND scheduled_for >= ? LIMIT 1', [$med['id'], $today->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s')])->fetch()) {
        $from = $today->modify('+1 day');
        $f['from'] = $from->format('Y-m-d');
        $notes[] = 'Today\'s doses are already logged, so the plan starts tomorrow.';
    }
    $nums = [];
    foreach (['start', 'step', 'target'] as $k) {
        $nums[$k] = is_numeric($f[$k]) ? (float) $f[$k] : ($k === 'step' && $f[$k] === '' ? 0.0 : null);
        if ($nums[$k] === null && !(post('action') === 'read' && $errors)) {
            $errors[] = match ($k) { 'start' => 'Enter the amount a day to start with.', 'target' => 'Enter the amount to reach, or 0 to stop.', default => 'Enter how much to change it by each time.' };
        }
    }
    $everyDays = (int) $f['every'] * ($f['every_unit'] === 'weeks' ? 7 : 1);
    if (!$errors) {
        [$steps, $error] = dose_plan_steps($nums['start'], $nums['step'], $nums['target'], $everyDays, $from);
        if ($error) {
            $errors[] = $error;
            $steps = [];
        }
        foreach ($steps as $st) {
            if ($st['amount'] > 0 && dose_plan_split($st['amount'] / $perUnit, count($f['times']), $quantum) === null) {
                $errors[] = dose_plan_amount_text($st['amount'], $planUnit) . ' a day doesn\'t make ' . ($quantum < 1 ? 'whole or half ' : 'whole ') . $med['dose_unit'] . 's of ' . $med['strength']
                    . ' across ' . count($f['times']) . ' dose' . (count($f['times']) === 1 ? '' : 's') . '. Change the amounts or the number of doses a day.';
                $steps = [];
                break;
            }
        }
    }
    if (!$errors && post('action') === 'save' && $steps) {
        $last = end($steps);
        $summary = dose_plan_amount_text($steps[0]['amount'], $planUnit) . ' to ' . ($last['amount'] > 0 ? dose_plan_amount_text($last['amount'], $planUnit) : 'stopping')
            . (count($steps) > 1 ? ', ' . ($last['amount'] > $steps[0]['amount'] ? 'up' : 'down') . ' ' . dose_plan_amount_text($nums['step'], $planUnit) . ' every ' . ($f['every_unit'] === 'weeks' ? ($f['every'] === '1' ? 'week' : (int) $f['every'] . ' weeks') : ($f['every'] === '1' ? 'day' : (int) $f['every'] . ' days')) : '');
        dose_plan_apply($uid, $med, $steps, $f['times'], $perUnit, $planUnit, $quantum, $summary . ($f['reason'] !== '' ? ' (' . mb_substr($f['reason'], 0, 150) . ')' : ''));
        flash('success', $med['name'] . ': dose plan saved, ' . count($steps) . ' step' . (count($steps) === 1 ? '' : 's') . ' from ' . $from->format('j M') . '. Today and Meds follow it from each date.');
        redirect('medications.php#med-' . (int) $med['id']);
    }
}
render_header('Plan a dose change', 'meds');
?>
<div class="page-head">
    <h1>Plan a dose change: <?= h($med['name']) ?> <?= help_link('medicines', 'planning-a-dose-change', 'planning a dose change') ?></h1>
    <a class="btn" href="<?= h(url($back)) ?>">Cancel</a>
</div>
<?= form_errors($errors) ?>
<?php foreach ($notes as $n): ?><p class="flash flash-info"><?= h($n) ?></p><?php endforeach; ?>

<?php if (!$current): ?>
<section class="card"><p><?= $med['as_needed'] ? 'This medicine is taken as needed, so there is no schedule to plan.' : 'This medicine is taken every few days or weeks, or on cycle days. Change its dose in its own form instead.' ?></p>
    <a class="btn" href="<?= h(url($back)) ?>">Back</a></section>
<?php else: ?>
<form method="post" class="stack">
    <?= csrf_field() ?>
    <section class="card">
        <p class="small">Now: <strong><?= $currentPerDay ? h(dose_plan_amount_text($currentPerDay, $planUnit)) . ' a day' : 'no doses today' ?></strong><?= $med['strength'] ? ' (' . h($med['strength']) . ' ' . h($med['dose_unit']) . 's)' : '' ?>.
            Follow what your prescriber has told you: this writes their plan into Pillbox, it doesn't suggest one.</p>
        <label>Describe it <input name="text" maxlength="200" value="<?= h($f['text']) ?>" placeholder="e.g. up 25 mg every 2 weeks to 200 mg"></label>
        <span class="inline-actions"><button class="btn btn-small" name="action" value="read" type="submit">Fill in from this</button></span>
    </section>
    <section class="card">
        <h2>The plan</h2>
        <div class="grid-2">
            <label>From <input type="date" name="from" min="<?= h($todayYmd) ?>" value="<?= h($f['from']) ?>"></label>
            <label>Take a day, to start (<?= h($planUnit) ?>) <input type="number" name="start" min="0" step="any" inputmode="decimal" value="<?= h($f['start']) ?>"></label>
            <label>Then change it by (<?= h($planUnit) ?>) <input type="number" name="step" min="0" step="any" inputmode="decimal" value="<?= h($f['step']) ?>"></label>
            <label>Every <span class="inline-actions"><input type="number" name="every" min="1" max="365" value="<?= h($f['every']) ?>" class="narrow">
                <select name="every_unit"><option value="days"<?= selected($f['every_unit'] === 'days') ?>>days</option><option value="weeks"<?= selected($f['every_unit'] === 'weeks') ?>>weeks</option></select></span></label>
            <label>Until it reaches (<?= h($planUnit) ?>; 0 to stop) <input type="number" name="target" min="0" step="any" inputmode="decimal" value="<?= h($f['target']) ?>"></label>
            <label>Reason <span class="muted small">(optional)</span> <input name="reason" maxlength="150" value="<?= h($f['reason']) ?>" placeholder="e.g. Neurology letter, 3 March"></label>
        </div>
        <fieldset><legend>Dose times <span class="muted small">(each day's amount is split across them<?= $quantum < 1 ? ', in whole or half ' . h($med['dose_unit']) . 's' : '' ?>; any extra goes on the later ones)</span></legend>
            <span class="inline-actions"><?php for ($i = 0; $i < 4; $i++): ?>
                <input type="time" name="times[]" value="<?= h($f['times'][$i] ?? '') ?>" aria-label="Dose time <?= $i + 1 ?>">
            <?php endfor; ?></span>
        </fieldset>
        <span class="inline-actions"><button class="btn" name="action" value="preview" type="submit">Show the steps</button></span>
    </section>

    <?php if ($steps): ?>
    <section class="card" id="steps">
        <h2>The steps</h2>
        <div class="table-wrap"><table>
            <thead><tr><th>From</th><th>Until</th><th class="num">A day</th><th>Doses</th></tr></thead>
            <tbody><?php foreach ($steps as $st): $split = $st['amount'] > 0 ? dose_plan_split($st['amount'] / $perUnit, count($f['times']), $quantum) : []; ?>
                <tr><td><?= h($st['from']->format('D j M Y')) ?></td><td><?= $st['to'] ? h($st['to']->format('D j M Y')) : ($st['amount'] > 0 ? 'ongoing' : '') ?></td>
                    <td class="num"><?= $st['amount'] > 0 ? h(dose_plan_amount_text($st['amount'], $planUnit)) : 'Stop' ?></td>
                    <td class="small"><?= h(implode(', ', array_filter(array_map(fn ($t, $a) => $a > 0 ? $t . ': ' . dose_label($a, $med['dose_unit']) : null, $f['times'], $split)))) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <p class="small">Saving replaces <?= h($med['name']) ?>'s dose times from <?= h($steps[0]['from']->format('j M')) ?>; doses before then are kept as they are. Each step is added to its dose change history.<?= end($steps)['amount'] <= 0 ? ' The medicine stops after the last step.' : '' ?></p>
        <span class="inline-actions"><button class="btn btn-primary" name="action" value="save" type="submit">Save this plan</button></span>
    </section>
    <?php endif; ?>
</form>
<?php endif; ?>
<?php render_footer();
