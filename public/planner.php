<?php
/*
 * The year ahead on one printable page: every check, screening and vaccination, certificate
 * renewal and review from Care (repeating ones as often as they come round), appointments, and
 * medicines that go out of date, month by month for the next 12 months. Overdue things come first,
 * and checks without a date are listed at the end so they can be filled in.
 */
require __DIR__ . '/../src/bootstrap.php';

$user = require_login();
$uid = (int) $user['id'];
$today = local_today();
$end = $today->modify('+12 months');
$areas = array_values(array_filter(routine_areas($user), fn ($a) => $a !== 'mind' && empty(CARE_AREAS[$a]['private'])));
if (in_array('screening', $areas, true)) {
    sync_screening($user);
}
$items = [];    // [date, icon, title, detail, url]
$overdue = [];
$undated = [];
foreach (health_checks($uid) as $c) {
    if (!in_array($c['area'], $areas, true)) {
        continue;
    }
    $a = CARE_AREAS[$c['area']];
    $url = 'care.php?area=' . $c['area'] . '#check-' . $c['id'];
    [$due, $note] = check_next_due($c, $user, $today);
    if ($due === null) {
        $undated[] = [$a['icon'], $c['label'], $note, $url];
        continue;
    }
    if ($due < $today) {
        $overdue[] = [$due, $a['icon'], $c['label'], check_due_text($c, $due, $today), $url];
        $due = null; // the repeats below count from when it's done, so only the overdue one is shown
    }
    // Repeating checks come round again within the year (as if each is done when it's due).
    $repeats = ($c['track'] ?? 'due') === 'due' && ($c['interval_days'] || in_array($c['rule'], ['autumn', 'screening'], true));
    for ($i = 0; $due !== null && $due <= $end && $i < 53; $i++) {
        $items[] = [$due, $a['icon'], $c['label'], ($c['track'] ?? 'due') === 'expiry' ? 'Expires or renews' : $a['short'], $url];
        if (!$repeats) {
            break;
        }
        [$next] = check_next_due(['last_done' => $due->format('Y-m-d'), 'due_date' => null] + $c, $user, $due);
        $due = $next !== null && $next > $due ? $next : null;
    }
}
if (share_can('appointments')) {
    foreach (appointments_between($uid, gmdate('Y-m-d H:i:s'), $end->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s')) as $ap) {
        $at = new DateTimeImmutable(local_time($ap['starts_at'], 'Y-m-d'), $today->getTimezone());
        $items[] = [$at, '&#x1F4C5;', appointment_title($ap), local_time($ap['starts_at'], 'H:i') . ($ap['location'] ? ', ' . $ap['location'] : ''), 'appointment.php?id=' . $ap['id']];
    }
}
if (share_can('doses')) {
    foreach (user_medications($uid) as $m) {
        if ($m['expiry_date'] && $m['expiry_date'] <= $end->format('Y-m-d')) {
            $d = new DateTimeImmutable($m['expiry_date'], $today->getTimezone());
            $row = [$d, '&#x1F48A;', $m['name'] . ' goes out of date', 'Current supply', 'medications.php#med-' . $m['id']];
            if ($d < $today) {
                $overdue[] = $row;
            } else {
                $items[] = $row;
            }
        }
    }
}
usort($items, fn ($x, $y) => $x[0] <=> $y[0]);
usort($overdue, fn ($x, $y) => $x[0] <=> $y[0]);
$months = [];
foreach ($items as $it) {
    $months[$it[0]->format('Y-m')][] = $it;
}

render_header('Year planner', 'care');
?>
<div class="filters no-print card">
    <button class="btn btn-primary" type="button" data-print>Print / save as PDF</button>
    <a class="btn" href="<?= h(url('care.php')) ?>">&larr; Care</a>
</div>
<article class="report planner">
    <header class="report-head">
        <?= logo_svg(56) ?>
        <div>
            <h1>The year ahead</h1>
            <p><strong><?= h($user['display_name']) ?></strong> · <?= h($today->format('j M Y')) ?> to <?= h($end->format('j M Y')) ?></p>
            <p class="muted">Checks, screening, vaccinations, renewals and reviews from Care<?= share_can('appointments') ? ', appointments' : '' ?><?= share_can('doses') ? ' and medicine expiry dates' : '' ?>. Repeating checks are shown each time they come round, counting from when they're due.</p>
        </div>
    </header>
    <?php if ($overdue): ?>
    <section>
        <h2>Overdue now</h2>
        <ul><?php foreach ($overdue as [$d, $icon, $title, $detail, $link]): ?>
            <li><?= $icon ?> <a href="<?= h(url($link)) ?>"><?= h($title) ?></a> <span class="muted small"><?= h($detail) ?></span></li>
        <?php endforeach; ?></ul>
    </section>
    <?php endif; ?>
    <?php for ($m = $today->modify('first day of this month'); $m <= $end; $m = $m->modify('+1 month')): $list = $months[$m->format('Y-m')] ?? []; ?>
    <section class="planner-month">
        <h2><?= h($m->format('F Y')) ?></h2>
        <?php if (!$list): ?><p class="muted small">Nothing planned.</p><?php else: ?>
        <ul><?php foreach ($list as [$d, $icon, $title, $detail, $link]): ?>
            <li><strong><?= h($d->format('D j')) ?></strong> <?= $icon ?> <a href="<?= h(url($link)) ?>"><?= h($title) ?></a> <span class="muted small"><?= h($detail) ?></span></li>
        <?php endforeach; ?></ul>
        <?php endif; ?>
    </section>
    <?php endfor; ?>
    <?php if ($undated): ?>
    <section>
        <h2>No date yet</h2>
        <ul class="small"><?php foreach ($undated as [$icon, $title, $note, $link]): ?>
            <li><?= $icon ?> <a href="<?= h(url($link)) ?>"><?= h($title) ?></a><?= $note !== '' ? ' <span class="muted">' . h($note) . '</span>' : '' ?></li>
        <?php endforeach; ?></ul>
    </section>
    <?php endif; ?>
</article>
<?php render_footer();
