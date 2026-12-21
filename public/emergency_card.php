<?php
/*
 * A card to show on screen or print: ?kind=seizure (Epilepsy: what my seizures look like, first aid, rescue
 * medicine, who to call) or ?kind=steroid (Adrenal insufficiency: steroid dependent, emergency treatment).
 * Not a replacement for the official NHS Steroid Emergency Card, which the page says.
 */
require __DIR__ . '/../src/bootstrap.php';

$user = require_login();
$uid = (int) $user['id'];
$kind = get('kind') === 'steroid' ? 'steroid' : 'seizure';
$area = $kind === 'steroid' ? 'adrenal' : 'epilepsy';
if (!share_area_allowed($area)) {
    redirect('care.php');
}
$profile = care_profile($uid, $area);
$meds = user_medications($uid);
$back = 'care.php?area=' . $area;
$ice = emergency_contacts($uid, 'ice'); // from Emergency contacts (contacts.php)

render_header($kind === 'steroid' ? 'Steroid card' : 'Seizure card', 'care');
?>
<div class="filters no-print card">
    <button class="btn btn-primary" type="button" data-print>Print / save as PDF</button>
    <a class="btn" href="<?= h(url($back)) ?>">&larr; Back</a>
    <?php if (share_can('care', 'edit')): ?><a class="btn" href="<?= h(url($back . '#' . $area . '-profile')) ?>">Change what it says</a><?php endif; ?>
    <a class="btn" href="<?= h(url('contacts.php')) ?>">Emergency contacts</a>
</div>
<?php
// What the card would be better with, before it's printed (only on screen).
$wanted = $kind === 'steroid' ? ['condition', 'usual_dose', 'sick_dose', 'injection', 'team_phone'] : ['seizure_kind', 'looks_like', 'after', 'contact_name', 'contact_phone', 'team_phone'];
if ($kind === 'seizure' && (!empty($profile['rescue_med']) || meds_matching($meds, RESCUE_PATTERN))) {
    array_push($wanted, 'rescue_when', 'rescue_where');
}
if ($ice) { // emergency contacts count as the contact
    $wanted = array_values(array_diff($wanted, ['contact_name', 'contact_phone']));
}
$missing = array_diff($wanted, array_keys(array_filter($profile, fn ($v) => $v !== '' && $v !== null)));
if ($missing): ?>
<p class="flash flash-info no-print"><?= count($wanted) - count($missing) ?> of <?= count($wanted) ?> filled in. Not on the card yet:
    <?= h(implode(', ', array_map(fn ($k) => mb_strtolower(CONDITION_PROFILES[$area][$k][0]), $missing))) ?>.</p>
<?php endif; ?>
<?php if ($kind === 'seizure'):
    $aeds = meds_matching($meds, AED_PATTERN);
    $rescue = meds_matching($meds, RESCUE_PATTERN); ?>
<article class="passport">
    <h1><?= !empty($profile['first_seizure']) ? 'I have had a seizure' : 'I have epilepsy' ?> <span><?= h($user['display_name']) ?></span></h1>
    <?php if (!empty($profile['seizure_kind']) || !empty($profile['looks_like'])): ?>
    <section><h2>My seizures</h2>
        <?php if (!empty($profile['seizure_kind'])): ?><p><strong><?= h($profile['seizure_kind']) ?></strong></p><?php endif; ?>
        <?php if (!empty($profile['looks_like'])): ?><p><?= nl2br(h($profile['looks_like'])) ?></p><?php endif; ?></section>
    <?php endif; ?>
    <section><h2>If I have a seizure</h2>
        <ol>
            <li>Stay calm and stay with me. Note the time it starts.</li>
            <li>Only move me if I am in danger (a road, water, stairs, something hot). Cushion my head and loosen anything tight round my neck.</li>
            <li>Don't hold me down, and don't put anything in my mouth.</li>
            <li>When the jerking stops, roll me onto my side (the recovery position) and stay with me until I am fully awake. Talk to me calmly.</li>
            <li>If I seem confused or wander, gently guide me away from danger.</li>
        </ol></section>
    <?php if (!empty($profile['rescue_med']) || $rescue): ?>
    <section><h2>Rescue medicine</h2>
        <p><?= h($profile['rescue_med'] ?? med_names($rescue)) ?><?= !empty($profile['rescue_when']) ? ': ' . h($profile['rescue_when']) : '' ?>.<?= !empty($profile['rescue_where']) ? ' Kept: ' . h($profile['rescue_where']) . '.' : '' ?>
            Only to be given by someone trained, following my care plan.</p></section>
    <?php endif; ?>
    <section><h2>Call 999 if</h2>
        <p>The seizure lasts more than 5 minutes<?= !empty($profile['rescue_med']) ? ', or rescue medicine has not worked' : '' ?>; another seizure starts before I wake up; I am badly hurt, struggling to breathe, or had the seizure in water.</p></section>
    <?php if (!empty($profile['after'])): ?><section><h2>Afterwards</h2><p><?= nl2br(h($profile['after'])) ?></p></section><?php endif; ?>
    <?php if ($aeds): ?><section><h2>My epilepsy medicines</h2><p><?= h(med_names($aeds)) ?></p></section><?php endif; ?>
    <?php if (!empty($profile['contact_name']) || !empty($profile['contact_phone']) || !empty($profile['team_phone']) || $ice): ?>
    <section><h2>Contacts</h2>
        <?php foreach ($ice as $c): ?><p><?= h(contact_line($c)) ?></p><?php endforeach; ?>
        <?php if ((!empty($profile['contact_name']) || !empty($profile['contact_phone'])) && !in_array(trim((string) ($profile['contact_name'] ?? '')), array_column($ice, 'name'), true)): ?><p><?= h(trim(($profile['contact_name'] ?? '') . ' ' . ($profile['contact_phone'] ?? ''))) ?></p><?php endif; ?>
        <?php if (!empty($profile['team_phone'])): ?><p>Epilepsy team: <?= h($profile['team_phone']) ?></p><?php endif; ?></section>
    <?php endif; ?>
</article>
<?php else:
    $steroids = meds_matching($meds, STEROID_PATTERN);
    $why = AI_PROFILE['condition'][2][$profile['condition'] ?? ''] ?? null; ?>
<article class="passport">
    <h1>Steroid dependent <span><?= h($user['display_name']) ?></span></h1>
    <p class="passport-lead">I am at risk of a life-threatening adrenal crisis if I am very unwell, injured, being sick, or can't take my steroids.</p>
    <?php if ($why): ?><section><h2>Why</h2><p><?= h($why) ?></p></section><?php endif; ?>
    <?php if ($steroids || !empty($profile['usual_dose'])): ?>
    <section><h2>My steroids</h2><p><?= h($profile['usual_dose'] ?? med_names($steroids)) ?></p>
        <?php if (!empty($profile['sick_dose'])): ?><p>When ill: <?= h($profile['sick_dose']) ?></p><?php endif; ?></section>
    <?php endif; ?>
    <section><h2>In an emergency</h2>
        <ol>
            <li>Give hydrocortisone 100 mg by injection into a muscle (or into a vein) straight away.<?= !empty($profile['injection']) ? ' My injection kit: ' . h($profile['injection']) . '.' : '' ?></li>
            <li>Call 999 and say "adrenal crisis". Don't wait.</li>
        </ol>
        <p>For clinicians, as on the NHS Steroid Emergency Card: hydrocortisone 100 mg IV or IM straight away, followed by 200 mg over 24 hours by continuous IV infusion in glucose 5%
            (or 50 mg IV or IM every 6 hours), and rapid rehydration with 1 litre of sodium chloride 0.9%.</p></section>
    <?php if (!empty($profile['team_phone'])): ?><section><h2>Endocrine team</h2><p><?= h($profile['team_phone']) ?></p></section><?php endif; ?>
    <?php contacts_card_section($uid); ?>
    <p class="muted small">Made with Pillbox. Carry the official NHS Steroid Emergency Card as well: your GP, pharmacist or endocrine team can give you one.</p>
</article>
<?php endif; ?>
<?php render_footer();
