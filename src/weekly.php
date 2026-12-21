<?php
/*
 * Quiet hours, and the weekly review.
 *
 * Quiet hours (Account > Notifications): no notifications between two times, except urgent alerts
 * (a temperature during chemotherapy, a 2 kg weight gain in 3 days: condition_alerts() level 'bad').
 * Reminders tied to a moment (doses, Care routines, the Mind check-in) are dropped; things that are
 * still true in the morning (appointments, coming up, other alerts, private reminders) wait until then.
 *
 * The weekly review (weekly.php): the last 7 days' doses, diary patterns, checks coming up and anything
 * snoozed, with a notification on Sunday evening and, if chosen, an email.
 */

const WEEKLY_PUSH_HOUR = 18; // Sunday, local time

/** Is it quiet hours for this user at $now? */
function quiet_hours_now(array $user, DateTimeImmutable $now): bool
{
    if (empty($user['quiet_from']) || empty($user['quiet_to'])) {
        return false;
    }
    $t = $now->setTimezone(user_tz($user))->format('H:i');
    [$from, $to] = [substr($user['quiet_from'], 0, 5), substr($user['quiet_to'], 0, 5)];
    if ($from === $to) {
        return false;
    }
    return $from < $to ? ($t >= $from && $t < $to) : ($t >= $from || $t < $to); // 22:00 to 07:00 wraps midnight
}

/** "22:00 to 07:00", or null with no quiet hours. */
function quiet_hours_text(array $user): ?string
{
    if (empty($user['quiet_from']) || empty($user['quiet_to']) || substr($user['quiet_from'], 0, 5) === substr($user['quiet_to'], 0, 5)) {
        return null;
    }
    return substr($user['quiet_from'], 0, 5) . ' to ' . substr($user['quiet_to'], 0, 5);
}

/** Dose times (H:i) that fall in quiet hours, so the settings can say they won't buzz. @return string[] "08:00 Name" */
function quiet_hours_doses(array $user): array
{
    if (quiet_hours_text($user) === null || !empty($user['quiet_doses'])) {
        return [];
    }
    $tz = user_tz($user);
    $today = new DateTimeImmutable('today', $tz);
    $out = [];
    foreach (dose_slots($user, $today, $today, true) as $slot) {
        if (quiet_hours_now($user, $slot['local'])) {
            $out[$slot['local']->format('H:i') . ' ' . public_med_name($slot['schedule'])] = true;
        }
    }
    return array_keys($out);
}

/** A diary kind's name: "Log a seizure" => "Seizure". */
function weekly_kind_name(array $spec): string
{
    return ucfirst(preg_replace('/^(Log|Note|Add) (a |an |your )?/i', '', $spec['label']));
}

/**
 * The weekly review for the 7 days ending on $today (in the user's time zone), as far as the viewer
 * may see it (sharing permissions, private medicines and Care categories, never Mind).
 * @return array{from: DateTimeImmutable, to: DateTimeImmutable, doses: array, prn: array, diary: array, alerts: array, coming: array, snoozed: array, appointments: array}
 */
function weekly_review(array $user, DateTimeImmutable $today): array
{
    $uid = (int) $user['id'];
    $tz = $today->getTimezone();
    $utc = new DateTimeZone('UTC');
    $from = $today->modify('-6 days');
    $end = $today->modify('+1 day'); // midnight after today
    $review = ['from' => $from, 'to' => $today, 'doses' => [], 'missed' => [], 'prn' => [], 'diary' => [], 'alerts' => [], 'coming' => [], 'snoozed' => [], 'appointments' => []];

    if (share_can('doses', 'view')) {
        $slots = dose_slots($user, $from, $today, false);
        foreach (adherence($slots) as $id => $row) {
            $private = false;
            foreach ($slots as $s) {
                if ((int) $s['schedule']['medication_id'] === (int) $id) {
                    $private = !empty($s['schedule']['is_private']);
                    break;
                }
            }
            $row['name'] = $private ? 'Private medicine' : trim($row['name'] . ' ' . $row['strength']);
            $review['doses'][] = $row;
        }
        foreach ($slots as $s) {
            if ($s['status'] === 'missed') {
                $review['missed'][] = $s['local']->format('D H:i') . '  ' . public_med_name($s['schedule']);
            }
        }
        $prn = [];
        foreach (prn_logs($uid, $from->setTimezone($utc)->format('Y-m-d H:i:s'), $end->setTimezone($utc)->format('Y-m-d H:i:s')) as $l) {
            $name = public_med_name($l);
            $prn[$name] = ($prn[$name] ?? 0) + 1;
        }
        ksort($prn);
        $review['prn'] = $prn;
    }

    if (share_can('care', 'view')) {
        $areas = user_care_areas($user);
        $lastFrom = $from->modify('-7 days')->setTimezone($utc)->format('Y-m-d H:i:s');
        $fromUtc = $from->setTimezone($utc)->format('Y-m-d H:i:s');
        $endUtc = $end->setTimezone($utc)->format('Y-m-d H:i:s');
        foreach (CONDITION_EVENTS as $area => $kinds) {
            if (!in_array($area, $areas, true) || !share_area_allowed($area)) {
                continue;
            }
            $rows = q('SELECT kind, happened_at, amount FROM care_events WHERE user_id = ? AND area = ? AND happened_at >= ? AND happened_at < ?', [$uid, $area, $lastFrom, $endUtc])->fetchAll();
            foreach ($kinds as $kind => $spec) {
                $week = array_filter($rows, fn ($r) => $r['kind'] === $kind && $r['happened_at'] >= $fromUtc);
                $last = array_filter($rows, fn ($r) => $r['kind'] === $kind && $r['happened_at'] < $fromUtc);
                if (!$week && !$last) {
                    continue;
                }
                $line = ['area' => $area, 'name' => weekly_kind_name($spec), 'count' => count($week), 'before' => count($last), 'pattern' => null];
                if (($spec['amount'] ?? null) === 'units') {
                    $line['units'] = array_sum(array_map(fn ($r) => (float) $r['amount'], $week));
                }
                if (count($week) >= 3) { // when in the day, if most of them fall in one part of it
                    $parts = [];
                    foreach ($week as $r) {
                        $h = (int) (new DateTimeImmutable($r['happened_at'], $utc))->setTimezone($tz)->format('G');
                        $part = $h < 6 ? 'at night' : ($h < 12 ? 'in the morning' : ($h < 18 ? 'in the afternoon' : 'in the evening'));
                        $parts[$part] = ($parts[$part] ?? 0) + 1;
                    }
                    arsort($parts);
                    if (reset($parts) * 3 >= count($week) * 2) {
                        $line['pattern'] = 'mostly ' . key($parts);
                    }
                }
                $review['diary'][] = $line;
            }
        }
        $review['alerts'] = array_values(array_filter(condition_alerts($user, $today), fn ($a) => !$a['private'] || !isset($user['_acting'])));
        $routine = array_values(array_filter(routine_areas($user), fn ($a) => $a !== 'mind' && share_area_allowed($a)));
        $review['coming'] = checks_coming_up($user, $routine, $today);
        foreach (health_checks($uid) as $c) {
            if (in_array($c['area'], $routine, true) && ($c['snoozed_until'] ?? null) !== null && $c['snoozed_until'] > $today->format('Y-m-d')) {
                $review['snoozed'][] = $c;
            }
        }
    }

    if (share_can('appointments', 'view')) {
        $review['appointments'] = appointments_between($uid, $end->setTimezone($utc)->format('Y-m-d H:i:s'), $end->modify('+7 days')->setTimezone($utc)->format('Y-m-d H:i:s'));
    }
    return $review;
}

/** The review as short lines by heading, for a notification or an email. @return array<string, string[]> */
function weekly_review_lines(array $review, DateTimeImmutable $today): array
{
    $sections = [];
    $doses = [];
    foreach ($review['doses'] as $d) {
        $doses[] = $d['name'] . ': ' . $d['taken'] . ' of ' . $d['expected'] . ' taken' . ($d['missed'] ? ', ' . $d['missed'] . ' not logged' : '') . ($d['skipped'] ? ', ' . $d['skipped'] . ' skipped' : '');
    }
    foreach ($review['prn'] as $name => $n) {
        $doses[] = "$name (as needed): $n time" . ($n === 1 ? '' : 's');
    }
    if ($doses) {
        $sections['Doses'] = $doses;
    }
    if ($review['diary']) {
        $sections['Diaries'] = array_map(fn ($l) => weekly_diary_text($l), $review['diary']);
    }
    if ($review['alerts']) {
        $sections['Needs attention'] = array_map(fn ($a) => $a['private'] ? 'Something in Care needs your attention.' : $a['title'] . ': ' . $a['text'], $review['alerts']);
    }
    if ($review['coming']) {
        $sections['Coming up'] = array_map(fn ($c) => $c['check']['label'] . ': ' . lcfirst(check_due_text($c['check'], $c['due'], $today)), $review['coming']);
    }
    if ($review['snoozed']) {
        $sections['Snoozed'] = array_map(fn ($c) => $c['label'] . ': reminders paused until ' . date('D j M', strtotime($c['snoozed_until'])), $review['snoozed']);
    }
    if ($review['appointments']) {
        $tz = $today->getTimezone();
        $sections['Next 7 days'] = array_map(fn ($a) => (new DateTimeImmutable($a['starts_at'], new DateTimeZone('UTC')))->setTimezone($tz)->format('D j M H:i') . '  ' . appointment_title($a), $review['appointments']);
    }
    return $sections;
}

/** "Seizure: 3 this week (1 the week before), mostly in the morning". */
function weekly_diary_text(array $l): string
{
    $text = $l['name'] . ': ' . $l['count'] . ' this week';
    if (isset($l['units']) && $l['units'] > 0) {
        $text .= ' (' . num(round($l['units'], 1)) . ' units)';
    }
    $text .= $l['before'] !== $l['count'] ? ', ' . $l['before'] . ' the week before' : ', the same as the week before';
    return $text . ($l['pattern'] ? ', ' . $l['pattern'] : '');
}

/** One line for the notification and the Today card: "2 doses not logged, 3 diary entries, 1 check coming up". */
function weekly_summary_line(array $review): string
{
    $parts = [];
    $missed = array_sum(array_column($review['doses'], 'missed'));
    $expected = array_sum(array_column($review['doses'], 'expected'));
    if ($expected) {
        $parts[] = $missed ? "$missed dose" . ($missed === 1 ? '' : 's') . ' not logged' : 'every dose logged';
    }
    $entries = array_sum(array_column($review['diary'], 'count'));
    if ($entries) {
        $parts[] = "$entries diary entr" . ($entries === 1 ? 'y' : 'ies');
    }
    if ($n = count($review['coming'])) {
        $parts[] = "$n check" . ($n === 1 ? '' : 's') . ' coming up';
    }
    if ($n = count($review['snoozed'])) {
        $parts[] = "$n snoozed";
    }
    return $parts ? ucfirst(implode(', ', $parts)) . '.' : 'A quiet week: nothing to report.';
}

/** Sunday evening: the weekly review as a notification (and an email, if chosen). Runs from the scheduled tasks. */
function send_weekly_reviews(DateTimeImmutable $now): array
{
    $log = [];
    foreach (q('SELECT * FROM users WHERE is_active = 1 AND is_demo = 0 AND pending_approval = 0 AND (weekly_push = 1 OR weekly_email = 1)') as $user) {
        $local = $now->setTimezone(user_tz($user));
        if ($local->format('N') !== '7' || (int) $local->format('G') < WEEKLY_PUSH_HOUR || $user['last_weekly_on'] === $local->format('Y-m-d') || quiet_hours_now($user, $now)) {
            continue;
        }
        set_current_user($user);
        q('UPDATE users SET last_weekly_on = ? WHERE id = ?', [$local->format('Y-m-d'), $user['id']]);
        $today = new DateTimeImmutable($local->format('Y-m-d'), $local->getTimezone());
        $review = weekly_review($user, $today);
        $summary = weekly_summary_line($review);
        if ($user['weekly_push'] && push_supported() && push_once((int) $user['id'], 'weekly|' . $today->format('Y-m-d'))) {
            if (push_user($user, ['title' => 'Your week', 'body' => $summary, 'url' => url('weekly.php'), 'tag' => 'weekly'])) {
                $log[] = "Weekly review sent to user {$user['id']}.";
            }
        }
        if ($user['weekly_email'] && mail_enabled() && $user['email']) {
            $title = $review['from']->format('j M') . ' to ' . $today->format('j M');
            $sections = weekly_review_lines($review, $today);
            $text = "Hello {$user['display_name']},\n\nYour week in Pillbox, $title. $summary\n";
            $html = '<p>Hello ' . h($user['display_name']) . ',</p><p>' . h($summary) . '</p>';
            foreach ($sections as $heading => $lines) {
                $text .= "\n$heading\n" . implode("\n", array_map(fn ($l) => "  - $l", $lines)) . "\n";
                $html .= '<h2 style="font-size:16px;margin:20px 0 8px">' . h($heading) . '</h2><ul style="padding-left:20px;margin:0">'
                    . implode('', array_map(fn ($l) => '<li style="margin:4px 0">' . h($l) . '</li>', $lines)) . '</ul>';
            }
            $link = absolute_url('weekly.php');
            $text .= "\nThe full review: $link\n";
            $html .= '<p style="margin-top:20px"><a href="' . h($link) . '" style="background:#4b5d3a;color:#fff;padding:10px 16px;border-radius:8px;text-decoration:none">Open the weekly review</a></p>';
            $error = send_mail($user['email'], "Pillbox: your week, $title", $text, mail_html("Your week: $title", $html));
            $log[] = $error ? "Weekly email to user {$user['id']} failed: $error" : "Weekly email sent to user {$user['id']}.";
        }
    }
    set_current_user(null);
    return $log;
}

/** On Today, on Sundays and Mondays: the week in one line, with a link to the review. */
function weekly_review_card(array $user, DateTimeImmutable $today): void
{
    $day = $today->format('N');
    if ($day !== '7' && $day !== '1') {
        return;
    }
    $end = $day === '7' ? $today : $today->modify('-1 day');
    $review = weekly_review($user, $end);
    ?>
<section class="card" id="weekly">
    <div class="notice-row">
        <span><strong><?= $day === '7' ? 'Your week' : 'Last week' ?>:</strong> <?= h(weekly_summary_line($review)) ?></span>
        <a class="btn btn-small" href="<?= h(url('weekly.php?to=' . $end->format('Y-m-d'))) ?>">See the week</a>
    </div>
</section>
    <?php
}
