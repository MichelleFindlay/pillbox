<?php
/*
 * Repeat prescription calendar: when each repeat runs out and when to ask for it, and a plan to line
 * them up so they can all be ordered on one day (see src/repeats.php). "Mark as ordered" for several at once.
 */
require __DIR__ . '/../src/bootstrap.php';

$user = require_login();
$uid = (int) $user['id'];
$today = local_today();

if (is_post()) {
    require_post();
    if (post('action') === 'order_all' && share_can('doses', 'log')) {
        $ids = array_map('intval', (array) ($_POST['med'] ?? []));
        $names = [];
        foreach (repeat_medicines($uid) as $m) {
            if (in_array((int) $m['id'], $ids, true) && !$m['ordered_on']) {
                q('UPDATE medications SET ordered_on = ? WHERE id = ? AND user_id = ?', [$today->format('Y-m-d'), $m['id'], $uid]);
                $names[] = $m['name'];
            }
        }
        flash($names ? 'success' : 'warning', $names ? 'Marked as ordered: ' . implode(', ', $names) . '. Press Collected on Meds when you pick them up.' : 'Tick the medicines you ordered.');
    }
    redirect('repeats.php' . (get('cycle') !== '' ? '?cycle=' . (int) get('cycle') : ''));
}

$plan = repeat_plan($uid, $today, get('cycle') !== '' ? (int) get('cycle') : null);
$fmt = fn (?DateTimeImmutable $d) => $d ? $d->format('D j M') : '';
$canLog = share_can('doses', 'log');
render_header('Repeat prescriptions', 'meds');
?>
<div class="page-head">
    <h1>Repeat prescriptions <?= help_link('medicines', 'repeat-prescription-calendar', 'repeat prescriptions') ?></h1>
    <span class="inline-actions no-print"><a class="btn" href="<?= h(url('medications.php')) ?>">&larr; Meds</a>
        <button class="btn" type="button" data-print>Print</button></span>
</div>

<?php if (!$plan['items'] && !$plan['ordered'] && !$plan['untracked']): ?>
<section class="card empty"><p>No repeat prescriptions yet. Medicines you take regularly on a prescription appear here once you add them.</p></section>
<?php endif; ?>

<?php if ($plan['items']): ?>
<section class="card" id="calendar">
    <h2>When each one runs out</h2>
    <div class="table-wrap"><table>
        <thead><tr><th>Medicine</th><th class="num">Left</th><th>Ask for it by</th><th>Runs out</th></tr></thead>
        <tbody><?php foreach ($plan['items'] as $i): $m = $i['med']; ?>
            <tr><td><a href="<?= h(url('medications.php#med-' . $m['id'])) ?>"><?= h(trim($m['name'] . ' ' . $m['strength'])) ?></a><?= $m['as_needed'] ? ' <span class="muted small">(as needed: a guess)</span>' : '' ?></td>
                <td class="num"><?= h(repeat_qty($m, (float) $m['stock_count'])) ?><br><span class="muted small"><?= (int) floor($i['days']) ?> days</span></td>
                <td<?= $i['late'] || $i['request'] == $today ? ' class="warn"' : '' ?>><?= $i['late'] ? 'Now (late)' : ($i['request'] == $today ? 'Today' : h($fmt($i['request']))) ?></td>
                <td><?= h($fmt($i['runs_out'])) ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <p class="muted small">Worked out from the stock you've recorded and your dose schedule. Asking <?= REPEAT_READY_DAYS ?> days or more before you run out leaves time for the GP and the pharmacy.</p>
</section>

<section class="card" id="line-up">
    <h2>Order them all on one day</h2>
    <?php if (count($plan['items']) < 2): ?>
    <p>With one repeat to order, there's nothing to line up. Ask for it by <strong><?= h($fmt($plan['order_day'])) ?></strong>.</p>
    <?php else: ?>
    <form method="get" class="inline-form no-print"><label>Order every
        <select name="cycle" data-autosubmit><?php foreach (REPEAT_CYCLES as $d => $label): ?><option value="<?= $d ?>"<?= selected($plan['cycle'] === $d) ?>><?= h($label) ?></option><?php endforeach; ?></select></label>
        <noscript><button class="btn btn-small" type="submit">Show</button></noscript></form>
    <p>Order day: <strong><?= h($plan['order_day']->format('l j F')) ?></strong>. Collect around <?= h($fmt($plan['ready_day'])) ?>.
        Then every <?= h(REPEAT_CYCLES[$plan['cycle']]) ?>: <?= h(implode(', ', array_map($fmt, $plan['next_days']))) ?>.</p>
    <p class="small">To get there, ask your GP practice or pharmacy to <strong>synchronise</strong> your repeats, with a one-off amount of each so they all run out on the same day:</p>
    <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="order_all">
        <ul class="plain repeat-plan"><?php foreach ($plan['items'] as $i): $m = $i['med']; ?>
            <li class="logline">
                <?php if ($canLog && !$i['join_on']): ?><label class="check"><input type="checkbox" name="med[]" value="<?= (int) $m['id'] ?>" checked><?php else: ?><span><?php endif; ?>
                <span><strong><?= h(trim($m['name'] . ' ' . $m['strength'])) ?></strong>:
                <?php if ($i['join_on']): ?>
                    not needed yet. Order it with the others on <?= h($fmt($i['join_on'])) ?>, asking for <?= h(repeat_qty($m, $i['need_qty'])) ?> (<?= (int) $i['need_days'] ?> days) that time.
                <?php else: ?>
                    ask for <?= h(repeat_qty($m, $i['need_qty'])) ?> (<?= (int) $i['need_days'] ?> days) this time<?= $i['usual_qty'] !== null && abs($i['usual_qty'] - $i['need_qty']) >= 1 ? ', instead of the usual ' . h(repeat_qty($m, $i['usual_qty'])) : '' ?>.
                <?php endif; ?>
                <?php if ($i['short']): ?><span class="warn"> It runs out on <?= h($fmt($i['runs_out'])) ?>, before the others are ready: order it now, or ask the pharmacy about an emergency supply.</span><?php endif; ?>
                <?php if ($i['too_long']): ?><span class="warn"> It's a controlled drug, so prescriptions are usually for <?= REPEAT_CONTROLLED_MAX_DAYS ?> days at most: ask if it can be lined up over two orders.</span><?php endif; ?>
                </span>
                <?php if ($canLog && !$i['join_on']): ?></label><?php else: ?></span><?php endif; ?>
            </li>
        <?php endforeach; ?></ul>
        <?php if ($canLog): ?><span class="inline-actions no-print"><button class="btn btn-primary" type="submit">Mark the ticked ones as ordered</button></span><?php endif; ?>
    </form>
    <p class="muted small">Not every practice can do this for every medicine, and some only issue a set amount. Once they're lined up, keep logging your doses and collections here so the dates stay right.</p>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($plan['ordered']): ?>
<section class="card">
    <h2>Ordered, waiting to collect</h2>
    <ul class="plain"><?php foreach ($plan['ordered'] as $i): $m = $i['med']; ?>
        <li><a href="<?= h(url('medications.php#med-' . $m['id'])) ?>"><?= h(trim($m['name'] . ' ' . $m['strength'])) ?></a>
            <span class="muted small"><?= $m['ordered_on'] ? 'ordered ' . h(date('j M', strtotime($m['ordered_on']))) : 'prescription dated ' . h(date('j M', strtotime($m['rx_written']))) ?>; runs out <?= h($fmt($i['runs_out'])) ?></span></li>
    <?php endforeach; ?></ul>
</section>
<?php endif; ?>

<?php if ($plan['untracked']): ?>
<section class="card">
    <h2>Not included</h2>
    <p class="small">Record how many you have left (Meds &rsaquo; <strong>Update stock</strong>) to include these:</p>
    <ul class="plain small"><?php foreach ($plan['untracked'] as $m): ?>
        <li><a href="<?= h(url('medications.php#med-' . $m['id'])) ?>"><?= h(trim($m['name'] . ' ' . $m['strength'])) ?></a></li>
    <?php endforeach; ?></ul>
</section>
<?php endif; ?>
<?php render_footer();
