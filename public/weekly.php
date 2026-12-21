<?php
/*
 * The weekly review: the 7 days to today (or to ?to=YYYY-MM-DD): doses taken, skipped and not logged,
 * as-needed doses, diary patterns against the week before, alerts, checks coming up, anything
 * snoozed, and the week's appointments ahead. Nothing from Mind. A notification links here on Sunday evening.
 */
require __DIR__ . '/../src/bootstrap.php';

$user = require_login();
$now = local_today();
$to = parse_date(get('to'));
$today = $to !== null && $to < $now ? $to : $now;
$review = weekly_review($user, $today);
$sections = weekly_review_lines($review, $today);
$prev = $today->modify('-7 days')->format('Y-m-d');
$next = $today->modify('+7 days');
render_header('Weekly review', 'history');
?>
<div class="filters no-print card">
    <a class="btn btn-small" href="<?= h(url('weekly.php?to=' . $prev)) ?>">&larr; Week before</a>
    <?php if ($today < $now): ?><a class="btn btn-small" href="<?= h(url('weekly.php' . ($next < $now ? '?to=' . $next->format('Y-m-d') : ''))) ?>">Week after &rarr;</a><?php endif; ?>
    <button class="btn btn-small" type="button" data-print>Print</button>
</div>
<article class="report weekly">
    <header class="report-head">
        <div>
            <h1>Your week</h1>
            <p><strong><?= h($user['display_name']) ?></strong> · <?= h($review['from']->format('D j M')) ?> to <?= h($today->format('D j M Y')) ?></p>
            <p><?= h(weekly_summary_line($review)) ?></p>
        </div>
    </header>

    <?php if ($review['doses'] || $review['prn']): ?>
    <section id="doses">
        <h2>Doses</h2>
        <?php if ($review['doses']): ?>
        <div class="table-wrap"><table>
            <thead><tr><th>Medicine</th><th class="num">Taken</th><th class="num">Skipped</th><th class="num">Not logged</th></tr></thead>
            <tbody><?php foreach ($review['doses'] as $d): ?>
                <tr><td><?= h($d['name']) ?></td><td class="num"><?= (int) $d['taken'] ?> of <?= (int) $d['expected'] ?><?= $d['pct'] !== null ? ' <span class="muted small">(' . (int) $d['pct'] . '%)</span>' : '' ?></td>
                    <td class="num"><?= (int) $d['skipped'] ?></td><td class="num<?= $d['missed'] ? ' warn' : '' ?>"><?= (int) $d['missed'] ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
        <?php if ($review['missed']): ?>
        <details class="small"><summary>Not logged (<?= count($review['missed']) ?>)</summary>
            <ul><?php foreach ($review['missed'] as $line): ?><li><?= h($line) ?></li><?php endforeach; ?></ul>
            <p class="muted">If you took them, log them with the time from <a href="<?= h(url('history.php?from=' . $review['from']->format('Y-m-d') . '&to=' . $today->format('Y-m-d'))) ?>">History</a>.</p>
        </details>
        <?php endif; ?>
        <?php if ($review['prn']): ?>
        <p class="small"><strong>As needed:</strong> <?= h(implode(', ', array_map(fn ($n, $c) => "$n, $c time" . ($c === 1 ? '' : 's'), array_keys($review['prn']), $review['prn']))) ?></p>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($review['diary']): ?>
    <section id="diaries">
        <h2>Diaries</h2>
        <ul><?php foreach ($review['diary'] as $l): ?>
            <li><?= CARE_AREAS[$l['area']]['icon'] ?? '' ?> <a href="<?= h(url('care.php?area=' . $l['area'])) ?>"><?= h(weekly_diary_text($l)) ?></a></li>
        <?php endforeach; ?></ul>
    </section>
    <?php endif; ?>

    <?php foreach (['Needs attention' => 'alerts', 'Coming up' => 'coming', 'Snoozed' => 'snoozed', 'Next 7 days' => 'appointments'] as $heading => $id): if (empty($sections[$heading])) { continue; } ?>
    <section id="<?= $id ?>">
        <h2><?= h($heading) ?></h2>
        <ul><?php foreach ($sections[$heading] as $line): ?><li><?= h($line) ?></li><?php endforeach; ?></ul>
        <?php if ($id === 'coming' || $id === 'snoozed'): ?><p class="small no-print"><a href="<?= h(url('index.php#coming-up')) ?>">Coming up on Today</a> · <a href="<?= h(url('planner.php')) ?>">Year planner</a></p><?php endif; ?>
    </section>
    <?php endforeach; ?>

    <?php if (!$sections): ?><p class="muted">Nothing logged this week, and nothing coming up.</p><?php endif; ?>
    <p class="muted small no-print">Mind is never included. <?= isset($user['_acting']) ? '' : '<a href="' . h(url('account.php#quiet-hours')) . '">Notification settings</a>' ?></p>
</article>
<?php render_footer();
