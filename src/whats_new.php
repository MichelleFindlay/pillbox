<?php
/*
 * "What's new": after an update, a lightbox pops up over Today with what's changed (once per person),
 * linking to whats_new.php. users.seen_version is the version they last saw it for.
 */

// Newest first. Each version: heading => [[title, one line, link], ...].
const WHATS_NEW = [
    '1.3.6' => [
        'Today' => [
            ['Running late', 'Doses more than an hour late move to the top, with Take now and Took it earlier.', 'index.php'],
            ['Finished parts of the day fold away', 'Once every morning dose is logged, Morning shrinks to one line.', 'index.php'],
            ['Say it', 'Type or dictate "weight 84.2" or "seizure 2 minutes asleep", check it, then save.', 'say.php'],
            ['Undo', 'Removing a dose, diary entry or check can be undone for 15 minutes.', 'docs.php?p=today#putting-things-back'],
            ['No signal', 'Doses and diary entries made offline are sent when you reconnect.', 'docs.php?p=today#no-signal'],
            ['Quick log and sick-day mode', 'Log the usual diary entry from Today, and one card with every sick-day rule that applies to you.', 'docs.php?p=today#quick-log'],
        ],
        'Medicines' => [
            ['Combinations checked before saving', 'Adding a medicine checks it against your other medicines, allergies and Care details first.', 'docs.php?p=medicines#before-you-save-combinations-to-check'],
            ['Dose change planner', 'Type "up 25 mg every 2 weeks to 200 mg" and Pillbox writes the schedule.', 'docs.php?p=medicines#planning-a-dose-change'],
            ['Repeat prescription calendar', 'When each repeat runs out, and how to line them up to order on one day.', 'repeats.php'],
            ['Restart a stopped medicine', 'Restart brings back the dose times it had.', 'medications.php'],
        ],
        'Care' => [
            ['11 new categories', 'Epilepsy, weight-loss injections, adrenal insufficiency, heart, stopping smoking and alcohol, kidneys, cancer treatment, bowel, bones, sexual health and later life.', 'docs.php?p=long-term-conditions'],
            ['20 more categories', "Parkinson's, transplants, arthritis, HIV, sickle cell, MS, stroke, dementia, ME/CFS, pain, gout, endometriosis and PCOS, fertility, prostate, liver, bladder, lymphoedema, surgery, travel health and caring for a child.", 'docs.php?p=more-conditions'],
            ['Time-critical medicines', "Parkinson's medicines, and any you mark, run late after 30 minutes and get a second reminder, even in quiet hours.", 'docs.php?p=more-conditions#parkinson-s'],
            ['Year planner', 'Every check, renewal and appointment for the next 12 months on one page.', 'planner.php'],
            ['Emergency contacts', 'Name them once; they appear on the seizure, steroid and allergy cards.', 'contacts.php'],
            ['Suggestions, snoozing and summaries', 'Categories suggested from your medicines, "remind me later" on checks, and clinician summaries.', 'care.php'],
        ],
        'Everything else' => [
            ['Search', 'One search across medicines, diaries, checks, results, appointments and notes.', 'search.php'],
            ['Weekly review', 'Your week on one page, with a Sunday evening notification.', 'weekly.php'],
            ['Quiet hours, and Taken or Skip from a reminder', 'No notifications overnight except urgent alerts; log a dose straight from its notification.', 'account.php#notifications'],
            ['Sharing for a set time, and handover notes', 'Share for a week with a respite carer; leave "today I…" notes for each other.', 'sharing.php'],
        ],
    ],
];

/** Versions with news this person hasn't seen: newer than the one they last saw (or just this one, the first time). */
function whats_new_unseen(array $user): array
{
    $current = pillbox_version();
    $seen = $user['seen_version'] ?? null;
    if ($seen !== null && version_compare($seen, $current, '>=')) {
        return [];
    }
    return array_filter(WHATS_NEW, fn ($v) => version_compare($v, $current, '<=') && ($seen === null ? $v === $current : version_compare($v, $seen, '>')), ARRAY_FILTER_USE_KEY);
}

function whats_new_seen(int $userId): void
{
    q('UPDATE users SET seen_version = ? WHERE id = ?', [mb_substr(pillbox_version(), 0, 20), $userId]);
}

/** On Today after an update: ask the footer to open What's new by itself. Not while looking at someone else's Pillbox. */
function whats_new_notice(array $user): void
{
    if (!isset($user['_acting']) && whats_new_unseen($user)) {
        $GLOBALS['whats_new_auto'] = true;
    }
}

/** The newest version's news (the one running, or the latest before it). */
function whats_new_current(): array
{
    $current = pillbox_version();
    foreach (WHATS_NEW as $version => $groups) {
        if (version_compare($version, $current, '<=')) {
            return [$version => $groups];
        }
    }
    return [];
}

/**
 * The What's new lightbox, from the footer on every page. It opens by itself on Today after an update (and is drawn
 * open, so it still shows without JavaScript); the footer link opens it otherwise. Closing it marks it seen.
 */
function whats_new_dialog(array $user): void
{
    $auto = !empty($GLOBALS['whats_new_auto']);
    $news = $auto ? whats_new_unseen($user) : whats_new_current();
    if (!$news) {
        return;
    }
    ?>
<dialog class="lightbox no-print" id="whats-new" aria-labelledby="whats-new-title"<?= $auto ? ' open data-auto-open' : '' ?>>
    <form method="post" action="<?= h(url('whats_new.php')) ?>" class="lightbox-close-form" data-whats-new-close><?= csrf_field() ?><input type="hidden" name="action" value="dismiss">
        <button class="lightbox-close" type="submit" aria-label="Close">&times;</button></form>
    <h2 id="whats-new-title">What's new in <?= h((string) array_key_first($news)) ?></h2>
    <?php foreach ($news as $version => $groups): ?>
    <?php if (count($news) > 1): ?><h3>Version <?= h($version) ?></h3><?php endif; ?>
    <?php foreach ($groups as $heading => $items): ?>
    <h3 class="lightbox-sub"><?= h($heading) ?></h3>
    <ul class="whats-new-list"><?php foreach ($items as [$title, $text, $link]): ?>
        <li><a href="<?= h(url($link)) ?>"><strong><?= h($title) ?></strong></a> <span class="muted"><?= h($text) ?></span></li>
    <?php endforeach; ?></ul>
    <?php endforeach; endforeach; ?>
    <p class="small"><a href="<?= h(url('whats_new.php')) ?>">Earlier versions</a></p>
</dialog>
    <?php
}
