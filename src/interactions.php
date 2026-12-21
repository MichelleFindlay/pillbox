<?php
/*
 * Medicine combinations Pillbox knows about, gathered in one place so they can be checked when adding
 * or changing a medicine, before it is saved (medication_edit.php), not just afterwards on Meds and Care.
 *
 * medicine_interactions() lists every warning for a set of medicines; interactions_added() runs it with
 * and without the medicine being added or changed, and keeps only what that medicine brings. The texts
 * match the ones on the Care pages. They are prompts to ask a pharmacist, not a full interaction checker.
 */

/** Every warning for these medicines. @return array<int, array{0: string, 1: string}> [level (bad | warn | info), text] */
function medicine_interactions(array $user, array $meds): array
{
    $uid = (int) $user['id'];
    $out = [];
    // Epilepsy: valproate and pregnancy, enzyme-inducing medicines with the pill, lamotrigine with the combined pill.
    foreach (ep_warnings($user, $meds) as $w) {
        $out[] = $w;
    }
    // Topiramate and pregnancy; combined contraception with migraine with aura, or with raised blood pressure.
    foreach (migraine_safety_warnings($user, $meds) as $text) {
        $out[] = ['bad', $text];
    }
    if ($bp = bp_contraception_warning($user, $meds)) {
        $out[] = ['warn', $bp];
    }
    // Blood thinners, heart failure and kidneys with anti-inflammatory painkillers.
    $thinners = meds_matching($meds, ANTICOAGULANT_PATTERN);
    $nsaids = array_values(array_filter(meds_matching($meds, NSAID_PATTERN), fn ($m) => !preg_match('/aspirin/i', $m['name']) || $thinners));
    $nsaids = array_values(array_filter($nsaids, fn ($m) => !in_array($m, $thinners, true)));
    if ($nsaids && $thinners) {
        $out[] = ['bad', med_names($nsaids) . ' with ' . med_names($thinners) . ' makes bleeding, especially stomach bleeding, more likely. Ask your GP or pharmacist about it, and use paracetamol for pain unless you have been told otherwise.'];
    }
    $areas = user_care_areas($user);
    $plainNsaids = array_values(array_filter($nsaids, fn ($m) => !preg_match('/aspirin/i', $m['name'])));
    if ($plainNsaids && in_array('heart', $areas, true) && in_array('hf', (array) (care_profile($uid, 'heart')['conditions'] ?? []), true)) {
        $out[] = ['bad', med_names($plainNsaids) . ' can make heart failure worse by holding on to fluid. Ask your GP or pharmacist about it, and use paracetamol for pain unless you have been told otherwise.'];
    }
    if ($plainNsaids && in_array('kidney', $areas, true)) {
        $out[] = ['bad', med_names($plainNsaids) . ': anti-inflammatory painkillers can harm the kidneys. Ask your GP or pharmacist whether you should take them; paracetamol is usually safer.'];
    }
    // Weight-loss injections: Mounjaro and the pill, and hypos with insulin or sulfonylureas.
    $glp = meds_matching($meds, GLP1_PATTERN);
    if (($tirz = meds_matching($meds, TIRZEPATIDE_PATTERN)) && ($pill = meds_matching($meds, PILL_PATTERN))) {
        $out[] = ['warn', med_names($tirz) . ' can make ' . med_names($pill) . ' less effective. For 4 weeks after starting and for 4 weeks after each dose increase, use a non-oral method (such as a coil or implant) or condoms as well.'];
    }
    if ($glp && ($risk = array_merge(meds_matching($meds, INSULIN_PATTERN), meds_matching($meds, SULFONYLUREA_PATTERN)))) {
        $out[] = ['warn', 'With ' . med_names($risk) . ', ' . med_names($glp) . ' makes hypos (low blood sugar) more likely. Check your blood sugar more often, and ask whether the dose of ' . med_names($risk) . ' should be lowered.'];
    }
    // Thyroid medicine and things that stop it being absorbed.
    $thyroid = meds_matching($meds, THYROID_PATTERN);
    $binders = array_values(array_filter($meds, fn ($m) => preg_match(SPACING_PATTERN, $m['name'] . ' ' . ($m['reason'] ?? '') . ' ' . ($m['instructions'] ?? '')) && !preg_match(THYROID_PATTERN, $m['name'])));
    if ($thyroid && $binders) {
        $out[] = ['warn', med_names($binders) . ' can stop ' . med_names($thyroid) . ' being absorbed properly. Take them about 4 hours apart.'];
    }
    // Bisphosphonates and calcium on the same morning.
    if (($bis = meds_matching($meds, BISPHOSPHONATE_PATTERN)) && ($calcium = meds_matching($meds, '/\b(calcium|adcal|calcichew|accrete|theical|calceos|antacid|gaviscon|rennie|iron|ferrous)\b/i'))) {
        $out[] = ['warn', 'Take ' . med_names($bis) . ' on an empty stomach with plain water, at least 30 minutes before food, drinks or other medicines. Take ' . med_names($calcium) . ' at a different time of day.'];
    }
    // Methotrexate with trimethoprim or co-trimoxazole: dangerous bone marrow suppression.
    if (($mtx = meds_matching($meds, METHOTREXATE_PATTERN)) && ($tmp = meds_matching($meds, '/\b(trimethoprim|co-?trimoxazole|septrin)\b/i'))) {
        $out[] = ['bad', med_names($tmp) . ' must not be taken with ' . med_names($mtx) . ': together they can seriously lower your blood count. Ask the prescriber for a different antibiotic.'];
    }
    // Anti-rejection medicines whose levels others change.
    if (($cni = meds_matching($meds, '/\b(tacrolimus|prograf|advagraf|adoport|envarsus|modigraf|ciclosporin|neoral|capimune|deximune|sirolimus|everolimus)\b/i')) && ($changers = meds_matching($meds, TX_INTERACT_PATTERN))) {
        $out[] = ['bad', med_names($changers) . ' can change ' . med_names($cni) . ' levels a lot. Check with your transplant team first: you may need an extra level check.'];
    }
    if (($col = meds_matching($meds, COLCHICINE_PATTERN)) && ($c = meds_matching($meds, COLCHICINE_INTERACT_PATTERN))) {
        $out[] = ['bad', 'Colchicine with ' . med_names($c) . ' can build up to dangerous levels. Check with your pharmacist before taking them together.'];
    }
    // HIV medicines.
    if (($boosted = meds_matching($meds, ART_BOOSTED_PATTERN)) && ($steroids = meds_matching($meds, INHALED_STEROID_PATTERN))) {
        $out[] = ['bad', med_names($boosted) . ' with ' . med_names($steroids) . ' can cause steroid side effects (Cushing\'s). Ask your HIV clinic or pharmacist about another inhaler or spray.'];
    }
    if (meds_matching($meds, '/\b(rilpivirine|edurant|odefsey|eviplera|juluca)\b/i') && ($ppi = meds_matching($meds, PPI_PATTERN))) {
        $out[] = ['bad', 'Rilpivirine must not be taken with ' . med_names($ppi) . ': it stops it being absorbed. Talk to your HIV clinic.'];
    }
    // Opioids with gabapentinoids or benzodiazepines: slowed breathing (MHRA).
    if (($op = meds_matching($meds, OPIOID_ANY_PATTERN)) && ($sed = array_merge(meds_matching($meds, GABAPENTINOID_PATTERN), meds_matching($meds, BENZO_PATTERN)))) {
        $out[] = ['warn', med_names($op) . ' with ' . med_names($sed) . ' can slow your breathing and make you very drowsy. Make sure your prescriber knows you take both, and avoid alcohol.'];
    }
    // Dopamine blockers with Parkinson's medicines.
    if (($pd = meds_matching($meds, '/\b(levodopa|co-?careldopa|sinemet|madopar|co-?beneldopa|stalevo|rasagiline|safinamide|opicapone|apomorphine)\b/i')) && ($block = meds_matching($meds, PD_AVOID_PATTERN))) {
        $out[] = ['bad', med_names($block) . " can make Parkinson's much worse. Ask your Parkinson's nurse or pharmacist: domperidone is usually used for sickness instead."];
    }
    return $out;
}

/**
 * The warnings a new or changed medicine adds, and allergy conflicts, worked out before saving it.
 * $form is the medicine as entered (name, brand, reason, instructions...); $existing the saved version when changing one.
 * @return array<int, array{0: string, 1: string}>
 */
function interactions_added(array $user, array $form, ?array $existing): array
{
    $uid = (int) $user['id'];
    $current = user_medications($uid);
    if (($form['end_date'] ?? '') !== '' && $form['end_date'] < local_today()->format('Y-m-d')) {
        return []; // already finished
    }
    $candidate = ['id' => (int) ($existing['id'] ?? 0), 'name' => (string) $form['name'], 'brand' => (string) ($form['brand'] ?? ''), 'reason' => (string) ($form['reason'] ?? ''),
        'instructions' => (string) ($form['instructions'] ?? ''), 'strength' => (string) ($form['strength'] ?? ''), 'is_active' => 1, 'is_private' => (int) ($form['is_private'] ?? 0)];
    $with = array_values(array_filter($current, fn ($m) => !$existing || (int) $m['id'] !== (int) $existing['id']));
    $with[] = $candidate;
    $before = array_column(medicine_interactions($user, $current), 1);
    $out = array_values(array_filter(medicine_interactions($user, $with), fn ($w) => !in_array($w[1], $before, true)));
    if (share_area_allowed('allergies')) {
        $changedName = !$existing || $existing['name'] !== $candidate['name'] || (string) $existing['brand'] !== $candidate['brand'];
        foreach ($changedName ? (allergy_conflicts(user_allergies($uid, true), [$candidate])[$candidate['id']] ?? []) : [] as $a) {
            array_unshift($out, ['bad', allergy_conflict_text($candidate, $a)]);
        }
    }
    return $out;
}

/** A short fingerprint of a list of warnings, so "Save anyway" only covers the ones that were shown. */
function interactions_signature(array $warnings): string
{
    return substr(hash('sha256', implode("\n", array_column($warnings, 1))), 0, 16);
}
