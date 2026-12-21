<?php
declare(strict_types=1);

/*
 * Adrenal insufficiency and steroid dependence (a Care category, care.php?area=adrenal; see conditions.php).
 * - Adrenal crisis: what it looks like, the emergency hydrocortisone injection, calling 999.
 * - Sick-day rules (Society for Endocrinology, NICE NG243): rule 1, double the usual daily dose for a
 *   fever over 37.5°C, an illness needing bed rest, or antibiotics; rule 2, the injection when vomiting
 *   or too unwell to take tablets. Extra cover for procedures.
 * - Sick days logged, the NHS Steroid Emergency Card (emergency_card.php?kind=steroid) and a line for
 *   a phone's medical ID; a reminder to carry the card for anyone on steroids for 4 weeks or more.
 */

const AI_REASONS = ['fever' => 'Fever over 37.5°C', 'antibiotics' => 'Infection needing antibiotics', 'bed' => 'Illness needing bed rest', 'vomiting' => 'Vomiting or diarrhoea',
    'procedure' => 'Dental work, a procedure or an operation', 'injury' => 'Injury', 'other' => 'Something else'];

const AI_PROFILE = [
    'condition'   => ['Why I need steroids', 'select', ['primary' => "Addison's disease (primary adrenal insufficiency)", 'secondary' => 'Pituitary problem (secondary)',
        'cah' => 'Congenital adrenal hyperplasia (CAH)', 'steroids' => 'Long-term steroid treatment', 'other' => 'Something else']],
    'usual_dose'  => ['My usual steroid dose', 'text', 150],
    'sick_dose'   => ['My sick-day dose (from my team)', 'text', 200],
    'injection'   => ['Emergency injection kept', 'text', 150],
    'trained'     => ['People who can give my injection', 'text', 150],
    'team_phone'  => ['Endocrine team phone', 'tel'],
    'card'        => ['I carry an NHS Steroid Emergency Card', 'bool'],
    'medical_id'  => ['I have a medical ID on my phone, or a bracelet', 'bool'],
];
const AI_EVENTS = [
    'sick_day' => ['label' => 'Log a sick day', 'saved' => 'Saved. Keep taking the extra steroid until you are better, and get help if you can\'t keep tablets down.', 'fields' => [
        'reason' => ['Why', 'select', AI_REASONS],
        'temp'   => ['Temperature', 'number', [34, 43, 0.1, '°C']],
        'extra'  => ['Extra steroid taken', 'text', 100],
        'advice' => ['Spoke to a doctor, nurse or 111', 'bool'],
    ]],
    'injection' => ['label' => 'Log an emergency injection', 'saved' => 'Saved. Remember to replace the kit.', 'fields' => [
        'who'       => ['Given by', 'select', ['me' => 'Me', 'family' => 'Family or a friend', 'paramedic' => 'Paramedic', 'hospital' => 'Hospital']],
        'ambulance' => ['Ambulance called', 'bool'],
        'admitted'  => ['Admitted to hospital', 'bool'],
    ]],
];

/** One line for a phone's medical ID. */
function ai_medical_id(array $profile): string
{
    $why = match ($profile['condition'] ?? null) {
        'primary' => "Addison's disease", 'secondary' => 'Adrenal insufficiency (pituitary)', 'cah' => 'Congenital adrenal hyperplasia', default => 'Steroid dependent',
    };
    return "$why. STEROID DEPENDENT: at risk of adrenal crisis. If I am very unwell, vomiting or injured, give hydrocortisone 100 mg IM/IV and call 999."
        . (!empty($profile['injection']) ? ' Emergency injection: ' . $profile['injection'] . '.' : '');
}

/** The adrenal sections at the top of care.php?area=adrenal. */
function ai_sections(array $user, DateTimeImmutable $today): void
{
    $uid = (int) $user['id'];
    $canEdit = share_can('care', 'edit');
    $profile = care_profile($uid, 'adrenal');
    $meds = user_medications($uid);
    $steroids = meds_matching($meds, STEROID_PATTERN);
    $sick = care_events($uid, 'adrenal', 'sick_day');
    $injections = care_events($uid, 'adrenal', 'injection');
    $recent = $sick && $sick[0]['happened_at'] >= gmdate('Y-m-d H:i:s', time() - 3 * 86400) ? $sick[0] : null;
    $yearAgo = gmdate('Y-m-d H:i:s', time() - 365 * 86400);
    $sickYear = count(array_filter($sick, fn ($e) => $e['happened_at'] >= $yearAgo));
    $injYear = count(array_filter($injections, fn ($e) => $e['happened_at'] >= $yearAgo));
    condition_help_box('Adrenal crisis: call 999', 'Signs include being sick or having diarrhoea, feeling very weak, dizzy or faint, confusion or drowsiness, and severe pain in the tummy, back or legs. '
        . 'Give the emergency hydrocortisone injection (100 mg into the thigh muscle) straight away, call 999, say "adrenal crisis" and show the Steroid Emergency Card. Don\'t wait to see if it gets better.');
    $warnings = [];
    if ($steroids && empty($profile['card'])) {
        $warnings[] = ['warn', 'You take ' . med_names($steroids) . '. If you have taken prednisolone 5 mg a day or more (or the same strength of another steroid) for 4 weeks or longer, or use some high-dose steroid inhalers, '
            . 'you should carry an NHS Steroid Emergency Card. Ask your GP or pharmacist, and don\'t stop steroids suddenly.'];
    }
    if ($sickYear >= 3 || $injYear) {
        $warnings[] = ['info', "In the last year you logged $sickYear sick day" . ($sickYear === 1 ? '' : 's') . ($injYear ? " and $injYear emergency injection" . ($injYear === 1 ? '' : 's') : '') . '. Mention this at your next endocrine review: your doses may need looking at.'];
    }
    condition_warnings($warnings);
    ?>
<section class="card" id="adrenal-sick_day">
    <div class="card-head"><h2>Sick-day rules</h2><a class="btn btn-small" href="<?= h(url('emergency_card.php?kind=steroid')) ?>">Steroid card</a></div>
    <?php if ($recent): ?><p class="flash flash-warning">Sick day logged <?= h(local_time($recent['happened_at'], 'D j M H:i')) ?>: keep taking the extra steroid until you are better, then go back to your usual dose.
        If you have needed extra for more than 2 or 3 days, or are getting worse, contact your GP, endocrine team or 111.</p><?php endif; ?>
    <ol class="small">
        <li><strong>Rule 1: double your daily steroid dose</strong> if you have a fever over 37.5°C, an illness that keeps you in bed, or an infection needing antibiotics,
            <?= !empty($profile['sick_dose']) ? 'as your team told you: <strong>' . h($profile['sick_dose']) . '</strong>' : 'or take the sick-day dose your team gave you' ?>. Keep it up until you're better. A cold without a fever doesn't usually need extra.</li>
        <li><strong>Rule 2: use your injection and call 999</strong> if you are being sick or have severe diarrhoea and can't keep tablets down, after a serious injury, or if you are very unwell.
            If you are sick within 30 minutes of taking a dose, take it again; if you are sick again, inject.</li>
        <li>Before dental work, a procedure or an operation, tell the team you are steroid dependent: you will need extra steroid, sometimes as an injection.</li>
        <li>Never stop your steroid suddenly, and keep spare tablets: enough to double your dose for at least a week.</li>
    </ol>
    <?php condition_diary('adrenal', 'sick_day', $sick, $canEdit, 8); ?>
</section>

<section class="card" id="adrenal-injection">
    <h2>Emergency injection</h2>
    <p class="small">Hydrocortisone 100 mg, injected into the outer thigh muscle (through clothes if needed). Keep the kit with you and in date, and make sure the people around you know where it is and how to use it.
        Add its expiry date under Checks below.<?= !empty($profile['trained']) ? ' Trained: ' . h($profile['trained']) . '.' : '' ?></p>
    <?php condition_diary('adrenal', 'injection', $injections, $canEdit, 5); ?>
</section>

<section class="card">
    <h2>Medical ID</h2>
    <p class="small">For the medical ID on your phone (shown on the lock screen in an emergency), or a bracelet:</p>
    <textarea rows="3" readonly data-select-on-focus aria-label="Medical ID text"><?= h(ai_medical_id($profile)) ?></textarea>
    <p class="small">Cortisol blood tests go under <a href="<?= h(url('care.php?area=bloods')) ?>">Blood tests</a>: they are usually taken at about 9am, and you may be asked to miss your morning steroid dose first.</p>
</section>
    <?php
    condition_profile_card('adrenal', 'Your steroids', $profile, $canEdit, 'Filled in, this goes on your steroid card.');
}
