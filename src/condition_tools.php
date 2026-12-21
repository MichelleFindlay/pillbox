<?php
declare(strict_types=1);

/*
 * Things that work across Care areas (loaded after conditions.php):
 * - Areas suggested from medicines (lamotrigine: Epilepsy), switched on with one tap (care.php 'area_on').
 * - The usual checks, added when an area's settings are saved or it is switched on (condition_auto_checks).
 * - Alerts from the diaries and readings (2 kg in 3 days, 37.5°C in chemotherapy, PrEP review overdue...):
 *   on Today and as push notifications (condition_alerts).
 * - Sick-day mode: one switch that gathers every relevant rule on Today until you are better.
 * - Today's quick log, and areas that are switched off but still have a diary (nothing is deleted).
 * - Small settings kept per person in care_profiles under the '_prefs' area.
 * Long guidance boxes (section.card.guidance with an id) can be folded away: app.js remembers it on the device.
 */

// The UK nations: prescription charges, screening, and some services differ (users.nation; null = not set, treated as England).
const UK_NATIONS = ['eng' => 'England', 'sco' => 'Scotland', 'wal' => 'Wales', 'ni' => 'Northern Ireland'];

function user_nation(array $user): string
{
    return isset(UK_NATIONS[$user['nation'] ?? '']) ? $user['nation'] : 'eng';
}

/** Free NHS prescriptions for everyone? (Scotland, Wales and Northern Ireland.) */
function prescriptions_free(array $user): bool
{
    return user_nation($user) !== 'eng';
}

// Area => medicines that suggest it (by name, brand or reason).
const CARE_AREA_MED_PATTERNS = [
    'epilepsy'      => AED_PATTERN,
    'glp1'          => '/\b(tirzepatide|mounjaro|wegovy|saxenda|semaglutide|liraglutide)\b/i',
    'adrenal'       => '/\b(hydrocortisone|plenadren|efmody|fludrocortisone)\b/i',
    'heart'         => '/\b(apixaban|eliquis|rivaroxaban|xarelto|edoxaban|lixiana|dabigatran|pradaxa|warfarin|entresto|sacubitril|digoxin|ivabradine|clopidogrel|ticagrelor|prasugrel|isosorbide|glyceryl trinitrate|gtn)\b/i',
    'quit'          => '/\b(nicotine|nicorette|niquitin|nicotinell|varenicline|champix|cytisine|cytisinicline|zyban|acamprosate|nalmefene|selincro|disulfiram|antabuse)\b/i',
    'kidney'        => '/\b(sevelamer|renvela|lanthanum|fosrenol|calcium acetate|phosex|cinacalcet|epoetin|darbepoetin|aranesp|patiromer|veltassa|lokelma|sodium zirconium)\b/i',
    'cancer'        => '/\b(capecitabine|xeloda|temozolomide|filgrastim|pegfilgrastim|imatinib|chemotherapy)\b/i',
    'bowel'         => '/\b(mesalazine|asacol|octasa|pentasa|salofalk|mezavant|sulfasalazine|balsalazide|olsalazine|vedolizumab|entyvio|ustekinumab|infliximab|adalimumab|ileostomy|colostomy)\b/i',
    'bone'          => '/\b(alendron\w*|fosamax|binosto|risedronate|actonel|ibandron\w*|bonviva|zoledronic|aclasta|denosumab|prolia|teriparatide|forsteo|romosozumab|evenity)\b/i',
    'sexual_health' => '/\b(emtricitabine|truvada|descovy|cabotegravir|apretude)\b/i',
    'diabetes'      => '/\b(insulin|novorapid|humalog|fiasp|lantus|levemir|toujeo|tresiba|abasaglar|metformin|glucophage|gliclazide|glimepiride|sitagliptin|linagliptin|alogliptin|ozempic|trulicity|rybelsus|dapagliflozin|empagliflozin|canagliflozin)\b/i',
    'thyroid'       => '/\b(levothyroxine|thyroxine|liothyronine|carbimazole|propylthiouracil)\b/i',
    'migraine'      => '/\b(\w+triptan|rimegepant|vydura|atogepant|aquipta|erenumab|aimovig|fremanezumab|ajovy|galcanezumab|emgality|eptinezumab)\b/i',
    'parkinsons'    => '/\b(levodopa|co-?careldopa|sinemet|madopar|co-?beneldopa|stalevo|rasagiline|azilect|safinamide|xadago|opicapone|ongentys|entacapone|apomorphine|duodopa|produodopa)\b/i',
    'transplant'    => '/\b(prograf|advagraf|adoport|envarsus|modigraf|dailiport|neoral|capimune|deximune|sirolimus|rapamune|everolimus|certican|belatacept|nulojix)\b/i',
    'arthritis'     => '/\b(methotrexate|metoject|zlatal|nordimet|leflunomide|arava|hydroxychloroquine|plaquenil|tocilizumab|sarilumab|abatacept|baricitinib|olumiant|tofacitinib|xeljanz|upadacitinib|rinvoq|etanercept|enbrel|benepali|certolizumab|golimumab)\b/i',
    'hiv'           => '/\b(biktarvy|bictegravir|dolutegravir|tivicay|triumeq|dovato|juluca|genvoya|stribild|odefsey|eviplera|atripla|symtuza|darunavir|prezista|rezolsta|raltegravir|isentress|rilpivirine|edurant|doravirine|delstrigo|efavirenz|vocabria|rekambys|atazanavir|lenacapavir|sunlenca)\b/i',
    'sickle_cell'   => '/\b(hydroxycarbamide|siklos|xromi|crizanlizumab|adakveo)\b/i',
    'ms'            => MS_DMT_PATTERN,
    'dementia'      => DEMENTIA_MED_PATTERN,
    'gout'          => '/\b(allopurinol|zyloric|febuxostat|adenuric|colchicine)\b/i',
    'endo_pcos'     => '/\b(ryeqo|dienogest|visanne|zalkya)\b/i',
    'fertility'     => '/\b(gonal-?f|menopur|ovaleap|bemfola|rekovelle|fostimon|meriofert|pergoveris|elonva|cetrotide|cetrorelix|ganirelix|orgalutran|fyremadel|ovitrelle|pregnyl|cyclogest|lubion|crinone|prolutex|clomifene|clomid)\b/i',
    'prostate'      => '/\b(tamsulosin|flomaxtra|alfuzosin|xatral|silodosin|dutasteride|avodart|combodart|proscar|bicalutamide|enzalutamide|abiraterone|apalutamide|darolutamide|degarelix|orgovyx)\b/i',
    'liver'         => '/\b(rifaximin|targaxan|ursodeoxycholic|ursofalk|obeticholic|ocaliva|entecavir|baraclude|vemlidy|sofosbuvir|epclusa|maviret|zepatier)\b/i',
    'bladder'       => BLADDER_MED_PATTERN,
    'travel_health' => '/\b(malarone|atovaquone|mefloquine|lariam|chloroquine)\b/i',
    'respiratory'   => '/\b(salbutamol|ventolin|beclometasone|clenil|fostair|symbicort|seretide|fluticasone propionate|tiotropium|spiriva|trelegy|trimbow|montelukast|umeclidinium|anoro|relvar)\b/i',
];
// Forms that don't count for a suggestion (hydrocortisone cream isn't adrenal insufficiency).
const CARE_SUGGEST_SKIP_FORMS = ['cream', 'gel', 'drops'];

/** Small settings kept per person: sick-day mode, suggestions put away. */
function care_prefs(int $userId): array
{
    return care_profile($userId, '_prefs');
}

function care_prefs_set(int $userId, array $changes): void
{
    care_profile_save($userId, '_prefs', array_filter($changes + care_prefs($userId), fn ($v) => $v !== null && $v !== []));
}

/**
 * Care areas this person hasn't switched on but might want, from their medicines: [area => medicine names].
 * Only for the person themselves (switching areas on and off is theirs to do).
 */
function care_area_suggestions(array $user): array
{
    if (isset($user['_acting'])) {
        return [];
    }
    $on = user_care_areas($user);
    $hidden = (array) (care_prefs((int) $user['id'])['suggest_hidden'] ?? []);
    $meds = array_filter(user_medications((int) $user['id']), fn ($m) => !in_array($m['form'], CARE_SUGGEST_SKIP_FORMS, true));
    $fits = care_categories_for($user);
    $out = [];
    foreach (CARE_AREA_MED_PATTERNS as $area => $pattern) {
        if (in_array($area, $on, true) || in_array($area, $hidden, true) || !isset($fits[$area])) {
            continue;
        }
        if ($matched = meds_matching($meds, $pattern)) {
            $out[$area] = med_names($matched);
        }
    }
    return $out;
}

/** Switch a Care category on for the person (and add its usual checks). False if it can't be. */
function care_area_switch_on(array $user, string $area): bool
{
    if (isset($user['_acting']) || !isset(care_categories_for($user)[$area]) || isset(CARE_AREAS[$area]['page'])) {
        return false;
    }
    $chosen = $user['care_areas'] === null ? array_keys(array_filter(CARE_AREAS, fn ($a) => $a['default'])) : explode(',', (string) $user['care_areas']);
    $chosen = array_values(array_unique(array_filter([...$chosen, $area])));
    q('UPDATE users SET care_areas = ? WHERE id = ?', [implode(',', $chosen), $user['id']]);
    if (isset(CONDITION_MODULES[$area])) {
        $user['care_areas'] = implode(',', $chosen);
        condition_auto_checks($user, $area, care_profile((int) $user['id'], $area));
    }
    return true;
}

/*
 * The usual checks for an area, added once when they apply (from the settings or medicines):
 * area => [check kind => fn (profile, medicines, user): bool]. Each is only ever added once, so one the
 * person removes doesn't come back (remembered in '_prefs' auto_checks).
 */
function condition_auto_check_rules(): array
{
    $has = fn (array $p, string $key, string $value) => in_array($value, (array) ($p[$key] ?? []), true);
    $prep = fn (array $p) => in_array($p['prep'] ?? 'none', ['daily', 'event', 'injection'], true);
    return [
        'epilepsy' => [
            'ep_review'     => fn () => true,
            'rescue_expiry' => fn ($p, $m) => !empty($p['rescue_med']) || meds_matching($m, RESCUE_PATTERN),
            'rescue_plan'   => fn ($p, $m) => !empty($p['rescue_med']) || meds_matching($m, RESCUE_PATTERN),
            'valproate_raf' => fn ($p, $m, $u) => meds_matching($m, VALPROATE_PATTERN) && could_be_pregnant($u),
        ],
        'glp1' => ['glp_review' => fn () => true, 'pens' => fn () => true],
        'adrenal' => [
            'steroid_card' => fn () => true,
            'endo_review'  => fn ($p) => in_array($p['condition'] ?? '', ['primary', 'secondary', 'cah'], true),
            'hc_injection' => fn ($p) => !empty($p['injection']),
            'hc_training'  => fn ($p) => !empty($p['injection']),
        ],
        'heart' => [
            'hf_review'       => fn ($p) => $has($p, 'conditions', 'hf'),
            'anticoag_review' => fn ($p, $m) => (bool) meds_matching($m, ANTICOAGULANT_PATTERN),
        ],
        'kidney' => ['ckd_bloods' => fn () => true, 'ckd_review' => fn () => true],
        'cancer' => [
            'picc'        => fn ($p) => ($p['line'] ?? '') === 'picc',
            'port'        => fn ($p) => ($p['line'] ?? '') === 'port',
            'thermometer' => fn ($p) => $has($p, 'treatment', 'chemo'),
        ],
        'bowel' => [
            'ibd_review'     => fn ($p) => $has($p, 'conditions', 'crohns') || $has($p, 'conditions', 'uc'),
            'coeliac_review' => fn ($p) => $has($p, 'conditions', 'coeliac'),
            'stoma_bags'     => fn ($p) => !in_array($p['stoma'] ?? 'none', ['none', ''], true),
        ],
        'bone' => [
            'bone_review' => fn ($p, $m) => (bool) meds_matching($m, BISPHOSPHONATE_PATTERN),
            'denosumab'   => fn ($p, $m) => (bool) meds_matching($m, DENOSUMAB_PATTERN),
        ],
        'sexual_health' => [
            'prep_review' => $prep,
            'prep_stock'  => fn ($p) => in_array($p['prep'] ?? 'none', ['daily', 'event'], true),
        ],
        'later_life' => [
            'med_review' => fn ($p, $m) => count($m) >= 5,
            'respect'    => fn ($p) => ($p['respect'] ?? '') === 'have',
        ],
        'parkinsons'  => ['pd_review' => fn () => true, 'pd_card' => fn ($p, $m) => (bool) meds_matching($m, PD_MED_PATTERN)],
        'transplant'  => ['tx_clinic' => fn () => true, 'tx_skin' => fn () => true, 'tx_level' => fn ($p, $m) => (bool) meds_matching($m, '/tacrolimus|prograf|advagraf|adoport|envarsus|ciclosporin|neoral/i')],
        'arthritis'   => [
            'ra_review'    => fn () => true,
            'dmard_bloods' => fn ($p, $m) => (bool) meds_matching($m, '/methotrexate|metoject|leflunomide|arava|sulfasalazine|azathioprine|mycophenolate/i'),
            'hcq_eyes'     => fn ($p, $m) => (bool) meds_matching($m, '/hydroxychloroquine|plaquenil/i'),
            'biologic'     => fn ($p, $m) => (bool) meds_matching($m, BIOLOGIC_PATTERN),
        ],
        'hiv'         => ['hiv_bloods' => fn () => true, 'hiv_clinic' => fn () => true, 'hiv_injection' => fn ($p) => !empty($p['injections'])],
        'sickle_cell' => ['scd_review' => fn () => true, 'scd_bloods' => fn ($p, $m) => (bool) meds_matching($m, HYDROXYCARBAMIDE_PATTERN),
            'tcd' => fn ($p, $m, $u) => user_age($u) !== null && user_age($u) < 16],
        'ms'          => ['ms_review' => fn () => true, 'ms_mri' => fn () => true, 'jcv' => fn ($p, $m) => (bool) meds_matching($m, '/natalizumab|tysabri|tyruko/i')],
        'stroke'      => ['stroke_review' => fn () => true, 'stroke_bp' => fn () => true],
        'dementia'    => ['dem_review' => fn () => true],
        'fatigue'     => ['mecfs_review' => fn () => true],
        'pain'        => ['pain_review' => fn ($p, $m) => (bool) (meds_matching($m, OPIOID_ANY_PATTERN) || meds_matching($m, GABAPENTINOID_PATTERN))],
        'gout'        => ['urate' => fn ($p, $m) => (bool) meds_matching($m, ALLOPURINOL_PATTERN), 'gout_review' => fn () => true],
        'endo_pcos'   => ['pcos_bp' => fn ($p) => $has($p, 'conditions', 'pcos'), 'pcos_hba1c' => fn ($p) => $has($p, 'conditions', 'pcos')],
        'prostate'    => ['psa' => fn ($p) => !empty($p['conditions']), 'bone_density' => fn ($p, $m) => (bool) meds_matching($m, PROSTATE_CANCER_MED_PATTERN)],
        'liver'       => ['lfts' => fn () => true, 'hcc_scan' => fn ($p) => $has($p, 'conditions', 'cirrhosis')],
        'bladder'     => ['catheter_change' => fn ($p) => in_array($p['catheter'] ?? 'none', ['urethral', 'suprapubic'], true), 'catheters' => fn ($p) => ($p['catheter'] ?? 'none') !== 'none'],
        'lymphoedema' => ['garment' => fn () => true, 'lymph_review' => fn () => true, 'rescue_abx' => fn ($p) => !empty($p['rescue_pack'])],
        'surgery'     => ['follow_up' => fn ($p) => !empty($p['date'])],
        'travel_health' => ['ghic' => fn () => true],
        'child'       => ['child_flu' => fn () => true],
    ];
}

/** Add the checks that now apply and aren't there yet. @return string[] the labels of those added */
function condition_auto_checks(array $user, string $area, array $profile): array
{
    $rules = condition_auto_check_rules()[$area] ?? [];
    if (!$rules) {
        return [];
    }
    $uid = (int) $user['id'];
    $have = q('SELECT kind FROM health_checks WHERE user_id = ? AND area = ?', [$uid, $area])->fetchAll(PDO::FETCH_COLUMN);
    $done = (array) (care_prefs($uid)['auto_checks'] ?? []); // added before: if one was removed since, it stays removed
    $meds = user_medications($uid);
    $added = [];
    foreach ($rules as $kind => $applies) {
        if (!in_array($kind, $have, true) && !in_array("$area|$kind", $done, true) && isset(CARE_AREAS[$area]['checks'][$kind]) && $applies($profile, $meds, $user)) {
            $added[] = add_preset_check($uid, $area, $kind)['label'];
            $done[] = "$area|$kind";
        }
    }
    if ($added) {
        care_prefs_set($uid, ['auto_checks' => $done]);
    }
    return $added;
}

/**
 * Warnings worked out from diaries and readings, for Today and push notifications.
 * @return list<array{ref: string, level: string, title: string, text: string, url: string, private: bool}>
 *   ref: stays the same for the same warning, so a push is sent once.
 */
function condition_alerts(array $user, DateTimeImmutable $today): array
{
    $uid = (int) $user['id'];
    $areas = user_care_areas($user);
    $on = fn (string $a) => in_array($a, $areas, true);
    $out = [];
    if ($on('heart') && ($w = recent_readings($uid, 'weight', 14)) && ($warning = hf_weight_warning($w))) {
        $out[] = ['ref' => 'hf_weight|' . $w[0]['id'], 'level' => $warning[0], 'title' => 'Weight going up', 'text' => $warning[1], 'url' => 'care.php?area=heart#heart-weight', 'private' => false];
    }
    if ($on('cancer') && ($t = recent_readings($uid, 'temperature', 1)) && strtotime($t[0]['recorded_at'] . ' UTC') > time() - 12 * 3600
        && ((float) $t[0]['value1'] >= 37.5 || (float) $t[0]['value1'] < 36)) {
        $line = care_profile($uid, 'cancer')['line_phone'] ?? null;
        $out[] = ['ref' => 'onc_temp|' . $t[0]['id'], 'level' => 'bad', 'title' => 'Call your 24-hour line',
            'text' => 'Your temperature was ' . num($t[0]['value1']) . '°C. During treatment, call your 24-hour line' . ($line ? " ($line)" : '') . ' now, even if you feel well.', 'url' => 'care.php?area=cancer#cancer-temp', 'private' => false];
    }
    if ($on('sexual_health') && in_array(care_profile($uid, 'sexual_health')['prep'] ?? 'none', ['daily', 'event', 'injection'], true)) {
        $review = q("SELECT MAX(last_done) FROM health_checks WHERE user_id = ? AND area = 'sexual_health' AND kind = 'prep_review'", [$uid])->fetchColumn();
        if ($review && days_since((string) $review, $today) > 98) {
            $out[] = ['ref' => 'prep|' . $review . '|' . $today->format('o-W'), 'level' => 'warn', 'title' => 'PrEP review overdue',
                'text' => 'Your last PrEP review was ' . days_since((string) $review, $today) . ' days ago. PrEP needs an HIV test every 3 months: book one soon.', 'url' => 'care.php?area=sexual_health', 'private' => true];
        }
    }
    if ($on('glp1')) {
        $inj = glp_injections($uid, user_medications($uid));
        $days = $inj ? days_since(local_time($inj[0]['happened_at'], 'Y-m-d'), $today) : null;
        if ($days !== null && $days >= 8 && $days <= 21) {
            $out[] = ['ref' => 'glp|' . $inj[0]['happened_at'], 'level' => 'warn', 'title' => 'Weekly injection',
                'text' => "Your last injection was $days days ago. If you've had it, log it; if you missed it, check the GLP-1 page for what to do.", 'url' => 'care.php?area=glp1#glp1-injection', 'private' => false];
        }
    }
    if ($on('bowel')) {
        $p = care_profile($uid, 'bowel');
        $week = care_events($uid, 'bowel', 'day', gmdate('Y-m-d H:i:s', $today->modify('-7 days')->getTimestamp()));
        $flag = fn (string $f) => count(array_filter($week, fn ($e) => in_array($f, (array) ($e['details']['flags'] ?? []), true)));
        if (array_intersect((array) ($p['conditions'] ?? []), ['crohns', 'uc']) && $flag('blood') >= 2) {
            $out[] = ['ref' => 'flare|' . $today->format('o-W'), 'level' => $flag('fever') ? 'bad' : 'warn', 'title' => 'Possible flare',
                'text' => 'Blood on ' . $flag('blood') . ' days this week. Call your IBD helpline' . (!empty($p['helpline']) ? ' (' . $p['helpline'] . ')' : '') . ' rather than waiting for your next appointment.',
                'url' => 'care.php?area=bowel', 'private' => false];
        }
    }
    if ($on('later_life')) {
        $falls = care_events($uid, 'later_life', 'fall', gmdate('Y-m-d H:i:s', $today->modify('-365 days')->getTimestamp()));
        if (count($falls) >= 2 && $falls[0]['happened_at'] >= gmdate('Y-m-d H:i:s', time() - 7 * 86400)) {
            $out[] = ['ref' => 'falls|' . $falls[0]['id'], 'level' => 'warn', 'title' => 'More than one fall',
                'text' => count($falls) . ' falls in the last year. Tell your GP: they can refer you to a falls service and review your medicines.', 'url' => 'care.php?area=later_life', 'private' => false];
        }
    }
    $since = fn (int $hours) => gmdate('Y-m-d H:i:s', time() - $hours * 3600);
    if ($on('sickle_cell')) {
        foreach (care_events($uid, 'sickle_cell', 'crisis', $since(24), 5) as $e) {
            if (!empty($e['details']['fever']) || !empty($e['details']['breathless'])) {
                $out[] = ['ref' => 'scd|' . $e['id'], 'level' => 'bad', 'title' => 'Sickle cell: get seen today',
                    'text' => !empty($e['details']['breathless']) ? 'You logged chest pain or breathlessness: call 999 or go to A&E.' : 'You logged a temperature of 38°C or above: contact your sickle cell team or go to A&E today.',
                    'url' => 'care.php?area=sickle_cell', 'private' => false];
                break;
            }
        }
    }
    if ($on('transplant')) {
        $t = recent_readings($uid, 'temperature', 1);
        $fever = $t && strtotime($t[0]['recorded_at'] . ' UTC') > time() - 12 * 3600 && (float) $t[0]['value1'] >= 38;
        $signs = array_filter(care_events($uid, 'transplant', 'symptom', $since(24), 5), fn ($e) => array_intersect((array) ($e['details']['signs'] ?? []), ['fever', 'less_urine', 'tender']) || (float) ($e['details']['temp'] ?? 0) >= 38);
        if ($fever || $signs) {
            $phone = care_profile($uid, 'transplant')['unit_phone'] ?? null;
            $out[] = ['ref' => 'tx|' . ($fever ? 't' . $t[0]['id'] : 'e' . reset($signs)['id']), 'level' => 'bad', 'title' => 'Call your transplant unit',
                'text' => 'A fever or signs of rejection with a transplant need checking today. Call your transplant unit' . ($phone ? " ($phone)" : '') . '.', 'url' => 'care.php?area=transplant', 'private' => false];
        }
    }
    if ($on('surgery')) {
        foreach (care_events($uid, 'surgery', 'wound', $since(48), 3) as $e) {
            if (array_intersect((array) ($e['details']['signs'] ?? []), ['red', 'hot', 'pus', 'open']) || (float) ($e['details']['temp'] ?? 0) >= 38) {
                $out[] = ['ref' => 'surg|' . $e['id'], 'level' => 'warn', 'title' => 'Wound check', 'text' => 'Your last wound check had signs of infection. If you haven\'t yet, contact your ward, GP or 111 today.',
                    'url' => 'care.php?area=surgery#surgery-wound', 'private' => false];
                break;
            }
        }
    }
    if ($on('lymphoedema') && ($c = care_events($uid, 'lymphoedema', 'cellulitis', $since(72), 1))) {
        $out[] = ['ref' => 'lymph|' . $c[0]['id'], 'level' => 'warn', 'title' => 'Cellulitis', 'text' => 'You logged cellulitis. If it is spreading or you feel feverish, see a doctor today; keep the limb raised and rest.',
            'url' => 'care.php?area=lymphoedema#lymphoedema-cellulitis', 'private' => false];
    }
    if ($on('liver')) {
        foreach (care_events($uid, 'liver', 'day', $since(24), 2) as $e) {
            if (!empty($e['details']['black']) || ($e['details']['confusion'] ?? '') === 'marked') {
                $out[] = ['ref' => 'liver|' . $e['id'], 'level' => 'bad', 'title' => 'Liver: get help now', 'text' => !empty($e['details']['black']) ? 'Black, tarry poo or vomiting blood: call 999.' : 'New confusion with liver disease: call your liver team or 111 now.',
                    'url' => 'care.php?area=liver', 'private' => false];
                break;
            }
        }
    }
    return $out;
}

/* ------------------------------------------------------------------ Sick-day mode */

/** When sick-day mode was switched on (UTC), or null. Diabetes's own "I'm unwell" counts too. */
function sick_mode_since(array $user): ?string
{
    $since = care_prefs((int) $user['id'])['sick_since'] ?? null;
    if ($since === null && in_array('diabetes', user_care_areas($user), true)) {
        $since = diabetes_profile((int) $user['id'])['sick_since'] ?? null;
    }
    return $since ?: null;
}

function sick_mode_set(array $user, bool $on): void
{
    $uid = (int) $user['id'];
    care_prefs_set($uid, ['sick_since' => $on ? utc_now() : null]);
    if ($on && in_array('diabetes', user_care_areas($user), true)) {
        q('INSERT INTO diabetes_profiles (user_id, sick_since) VALUES (?, ?) ON DUPLICATE KEY UPDATE sick_since = COALESCE(sick_since, VALUES(sick_since))', [$uid, utc_now()]);
    } elseif (!$on) {
        q('UPDATE diabetes_profiles SET sick_since = NULL WHERE user_id = ?', [$uid]);
    }
}

/**
 * The sick-day rules that apply to this person, from their Care areas and medicines: [title, text, link].
 * General rules, worded to send people to their own plan; nothing here is a reason to stop a medicine without advice.
 */
function sick_day_rules(array $user): array
{
    $uid = (int) $user['id'];
    $areas = user_care_areas($user);
    $on = fn (string $a) => in_array($a, $areas, true);
    $meds = user_medications($uid);
    $rules = [];
    $diabetesMeds = meds_matching($meds, '/\b(insulin|metformin|glucophage|gliclazide|glimepiride|\w+gliflozin|novorapid|humalog|fiasp|lantus|levemir|toujeo|tresiba|abasaglar)\b/i');
    if ($on('diabetes') || $diabetesMeds) {
        $type1 = in_array('diabetes', $areas, true) && (diabetes_profile($uid)['type'] ?? null) === '1';
        $rules[] = ['Diabetes', 'Check your blood sugar every 2 to 4 hours, including through the night if you use insulin' . ($type1 ? ', and ketones too if it is over 13' : ', and ketones if you have been told to')
            . '. Keep taking insulin even if you aren\'t eating, and keep sipping sugar-free fluids. Follow the sick-day plan from your diabetes team.', 'care.php?area=diabetes#dm-sick'];
    }
    $steroids = array_filter(meds_matching($meds, STEROID_PATTERN), fn ($m) => !in_array($m['form'], ['cream', 'gel', 'drops', 'spray', 'inhaler'], true));
    if ($on('adrenal') || $steroids) {
        $dose = care_profile($uid, 'adrenal')['sick_dose'] ?? null;
        $rules[] = ['Steroids', ($dose ? "Your sick-day dose: $dose. " : 'With a fever of 37.5°C or more, or if you need to stay in bed, take your sick-day dose (usually double your usual dose) until you are better. ')
            . 'If you are being sick and can\'t keep your tablets down, use your emergency injection if you have one and call 999. Don\'t stop steroids suddenly.', 'care.php?area=adrenal'];
    }
    if ($sad = meds_matching($meds, SADMANS_PATTERN)) {
        $rules[] = ['Kidneys and fluids', 'If you are being sick, have diarrhoea, or a fever with sweats and shaking, some medicines can harm your kidneys: ' . med_names($sad)
            . '. If your GP, pharmacist or kidney team has given you sick-day rules, pause the ones they named and restart 24 to 48 hours after you are eating and drinking normally. If not, ask a pharmacist today.', $on('kidney') ? 'care.php?area=kidney' : null];
    }
    if ($glp = meds_matching($meds, GLP1_PATTERN)) {
        $rules[] = ['Weight-loss or diabetes injection', med_names($glp) . ' can make sickness and diarrhoea worse and lead to dehydration. Sip fluids often, and call 111 if you can\'t keep fluids down or are peeing much less than usual.', $on('glp1') ? 'care.php?area=glp1' : null];
    }
    if ($pill = meds_matching($meds, PILL_PATTERN)) {
        $rules[] = ['Contraceptive pill', 'Being sick within 3 hours of taking ' . med_names($pill) . ', or very bad diarrhoea, can stop it working. Check the leaflet for what to do, and use condoms until you know you are protected.', null];
    }
    if ($on('epilepsy') || meds_matching($meds, AED_PATTERN)) {
        $rules[] = ['Epilepsy', 'Illness, a high temperature, being sick and lost sleep can make seizures more likely. If you are sick soon after a dose, ask a pharmacist whether to take it again. Rest, and keep taking your medicines.', 'care.php?area=epilepsy'];
    }
    if ($thin = meds_matching($meds, ANTICOAGULANT_PATTERN)) {
        $rules[] = ['Blood thinner', 'If you are being sick and can\'t keep ' . med_names($thin) . ' down, ask a pharmacist or 111 what to do: don\'t take a double dose.', $on('heart') ? 'care.php?area=heart' : null];
    }
    if ($on('cancer')) {
        $rules[] = ['Cancer treatment', 'Check your temperature: at 37.5°C or above, or if you feel shivery or unwell, call your 24-hour line straight away.', 'care.php?area=cancer#cancer-temp'];
    }
    return $rules;
}

/** Should the sick-day switch be offered at all? (Only when there is a rule to show.) */
function sick_mode_relevant(array $user): bool
{
    return sick_mode_since($user) !== null || sick_day_rules($user) !== [];
}

/* ------------------------------------------------------------------ Today */

// Area => what Today's quick log offers: diary kinds, plus 'weight' (heart) and 'temp' (cancer) readings.
const CONDITION_QUICK_LOG = [
    'epilepsy' => ['seizure'], 'glp1' => ['injection'], 'heart' => ['weight'], 'cancer' => ['temp'], 'adrenal' => ['sick_day'],
    'quit' => ['drink', 'slip'], 'bowel' => ['day'], 'later_life' => ['fall'],
    'parkinsons' => ['state'], 'sickle_cell' => ['crisis'], 'arthritis' => ['flare'], 'ms' => ['day'], 'dementia' => ['behaviour'], 'fatigue' => ['day'], 'pain' => ['pain'],
    'gout' => ['flare'], 'endo_pcos' => ['day'], 'bladder' => ['wee', 'drink'], 'surgery' => ['day'], 'child' => ['fever'],
];

/** The quick log card on Today: one-tap diary entries for the areas switched on. */
function condition_quick_log_card(array $user, array $areas): void
{
    if (!share_can('care', 'edit')) {
        return;
    }
    $uid = (int) $user['id'];
    $return = 'index.php#quick-log';
    $items = [];
    foreach (CONDITION_QUICK_LOG as $area => $kinds) {
        if (in_array($area, $areas, true) && share_area_allowed($area)) {
            foreach ($kinds as $kind) {
                if (in_array($kind, ['weight', 'temp'], true) && !readings_writable()) {
                    continue;
                }
                $items[] = [$area, $kind];
            }
        }
    }
    if (!$items) {
        return;
    }
    ?>
<section class="card" id="quick-log">
    <h2>Quick log</h2>
    <?php foreach ($items as [$area, $kind]): $icon = CARE_AREAS[$area]['icon']; $action = h(url('care.php?area=' . $area)); ?>
    <div class="quick-log-item">
        <?php if ($kind === 'weight'): ?>
        <form method="post" action="<?= $action ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="hf_weight"><input type="hidden" name="return" value="<?= h($return) ?>">
            <label><?= $icon ?> Morning weight <input type="number" name="kg" min="20" max="400" step="0.1" inputmode="decimal" required> kg</label>
            <button class="btn btn-small btn-primary" type="submit">Save</button></form>
        <?php elseif ($kind === 'temp'): ?>
        <form method="post" action="<?= $action ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="onc_temp"><input type="hidden" name="return" value="<?= h($return) ?>">
            <label><?= $icon ?> Temperature <input type="number" name="temp" min="33" max="43" step="0.1" inputmode="decimal" required> °C</label>
            <button class="btn btn-small btn-primary" type="submit">Save</button></form>
        <?php else: $events = $area === 'glp1' ? glp_injections($uid, user_medications($uid)) : care_events($uid, $area, $kind, null, 5); ?>
        <details class="q-edit"><summary><?= $icon ?> <?= h(CONDITION_EVENTS[$area][$kind]['label']) ?></summary>
            <?php condition_event_form($area, $kind, null, $return); ?>
        </details>
        <?php condition_repeat_button($area, $events, $return); ?>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</section>
    <?php
}

/**
 * Today's risks at a glance: alerts, overdue checks and sick-day mode. For someone a Pillbox is shared with,
 * it is the first thing they see; for the owner, alerts only (overdue checks are already under Coming up).
 */
function todays_risks_card(array $user, DateTimeImmutable $today): void
{
    if (!share_can('care', 'view')) {
        return;
    }
    $acting = isset($user['_acting']);
    $alerts = condition_alerts($user, $today);
    $overdue = $acting ? array_filter(checks_coming_up($user, routine_areas($user), $today), fn ($c) => $c['status'] === 'overdue') : [];
    $sick = sick_mode_since($user);
    if (!$alerts && !$overdue && !($acting && $sick)) {
        return;
    }
    ?>
<section class="card" id="risks">
    <h2><?= $acting ? h($user['display_name']) . ' today, at a glance' : 'Needs attention' ?></h2>
    <?php if ($acting && $sick): ?><p class="flash flash-warning">Unwell since <?= h(local_time($sick, 'D j M')) ?>: sick-day rules are on.</p><?php endif; ?>
    <?php foreach ($alerts as $a): ?>
    <p class="flash flash-<?= $a['level'] === 'bad' ? 'error' : ($a['level'] === 'warn' ? 'warning' : 'info') ?>"><strong><?= h($a['title']) ?>.</strong> <?= h($a['text']) ?> <a href="<?= h(url($a['url'])) ?>">Open</a></p>
    <?php endforeach; ?>
    <?php if ($overdue): ?>
    <p class="small"><strong>Overdue checks:</strong> <?= h(implode(', ', array_map(fn ($c) => $c['check']['label'] . ' (' . CARE_AREAS[$c['check']['area']]['short'] . ')', $overdue))) ?>.</p>
    <?php endif; ?>
    <?php if ($acting && !$alerts && !$overdue): ?><p class="muted small">Nothing else needs attention today.</p><?php endif; ?>
</section>
    <?php
}

/** The sick-day card on Today: the switch, and the rules while it is on. */
function sick_mode_card(array $user): void
{
    $since = sick_mode_since($user);
    $canEdit = share_can('care', 'edit');
    if ($since === null) {
        return; // the switch itself is in the footer of Today (sick_mode_switch)
    }
    ?>
<section class="card preg-call" id="sick-day">
    <h2>Sick-day rules</h2>
    <p class="small">Unwell since <?= h(local_time($since, 'D j M, H:i')) ?>. These apply to you; follow any plan your own team has given you first.
        Call 111 if you can't keep fluids down, or 999 if you are very unwell.</p>
    <ul class="small"><?php foreach (sick_day_rules($user) as [$title, $text, $link]): ?>
        <li><strong><?= h($title) ?>.</strong> <?= h($text) ?><?php if ($link): ?> <a href="<?= h(url($link)) ?>">More</a><?php endif; ?></li>
    <?php endforeach; ?></ul>
    <?php if ($canEdit): ?>
    <form method="post" action="<?= h(url('care.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="sick_off"><input type="hidden" name="return" value="index.php">
        <button class="btn btn-small" type="submit">I'm better: turn off sick-day rules</button></form>
    <?php endif; ?>
</section>
    <?php
}

/** "I'm unwell" button, for Today when sick-day mode is off and there are rules to show. */
function sick_mode_switch(array $user): void
{
    if (sick_mode_since($user) !== null || !share_can('care', 'edit') || !sick_day_rules($user)) {
        return;
    }
    ?>
<form method="post" action="<?= h(url('care.php')) ?>" class="inline-form" id="sick-switch"><?= csrf_field() ?><input type="hidden" name="action" value="sick_on"><input type="hidden" name="return" value="index.php#sick-day">
    <button class="btn btn-small" type="submit">I'm unwell: show my sick-day rules</button></form>
    <?php
}

/* ------------------------------------------------------------------ Switched-off areas */

/** Care categories with something in them: diary entries, settings, checks or routines. */
function care_areas_with_data(int $userId): array
{
    return q('SELECT area FROM care_events WHERE user_id = ? UNION SELECT area FROM care_profiles WHERE user_id = ? UNION SELECT area FROM health_checks WHERE user_id = ? AND hidden = 0
        UNION SELECT area FROM care_tasks WHERE user_id = ?', [$userId, $userId, $userId, $userId])->fetchAll(PDO::FETCH_COLUMN);
}

/** Care categories that are switched off but still have something in them (diary, settings, checks, routines). */
function care_areas_archived(array $user): array
{
    $with = care_areas_with_data((int) $user['id']);
    $on = user_care_areas($user);
    $fits = care_categories_for($user);
    return array_values(array_filter(array_keys(CARE_AREAS), fn ($k) => in_array($k, $with, true) && !in_array($k, $on, true) && isset($fits[$k])
        && !isset(CARE_AREAS[$k]['page']) && empty(CARE_AREAS[$k]['private']) && share_area_allowed($k)));
}

/* ------------------------------------------------------------------ Handover notes */

/** Whether the person (the owner, when someone is helping) has Handover notes switched on (Account → Health profile). */
function handover_enabled(array $user): bool
{
    return (bool) ($user['handover_enabled'] ?? 1);
}

/** The handover card on Today: notes from the last 3 days, and "Add a note". Only when someone else is involved. */
function handover_card(array $user): void
{
    if (!handover_enabled($user)) {
        return;
    }
    $uid = (int) $user['id'];
    $acting = isset($user['_acting']);
    $notes = q('SELECT * FROM handover_notes WHERE user_id = ? AND created_at >= ? ORDER BY created_at DESC LIMIT 10', [$uid, gmdate('Y-m-d H:i:s', time() - 3 * 86400)])->fetchAll();
    $shared = $acting || (bool) q('SELECT 1 FROM data_shares WHERE owner_id = ? AND (expires_on IS NULL OR expires_on >= ?) LIMIT 1', [$uid, local_today()->format('Y-m-d')])->fetchColumn();
    if (!$notes && !$shared) {
        return;
    }
    $meId = (int) real_user()['id'];
    ?>
<section class="card" id="handover">
    <h2>Handover notes</h2>
    <?php if (!$notes): ?><p class="muted small">Nothing yet. Leave a note for whoever is helping next, such as what you have done, what's left, or anything to keep an eye on.</p><?php endif; ?>
    <ul class="plain"><?php foreach ($notes as $n): ?>
        <li class="logline"><span><strong><?= h($n['author_name']) ?></strong> <span class="muted small"><?= h(local_time($n['created_at'], 'D H:i')) ?></span><br><?= nl2br(h($n['body'])) ?></span>
            <?php if (!$acting || (int) $n['author_id'] === $meId): ?>
            <form method="post" action="<?= h(url('handover.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
                <button class="btn-link danger small" type="submit">Delete</button></form>
            <?php endif; ?></li>
    <?php endforeach; ?></ul>
    <form method="post" action="<?= h(url('handover.php')) ?>" class="stack"><?= csrf_field() ?><input type="hidden" name="action" value="add">
        <label class="sr" for="handover-body">Note</label>
        <textarea id="handover-body" name="body" rows="2" maxlength="1000" required placeholder="Today I… (e.g. gave the 2pm tablets, changed the dressing, she slept badly)"></textarea>
        <span class="inline-actions"><button class="btn btn-small btn-primary" type="submit">Add note</button></span>
    </form>
    <p class="muted small">Everyone who can open <?= $acting ? h($user['display_name']) . "'s" : 'your' ?> Pillbox sees these. They show here for 3 days.</p>
</section>
    <?php
}

/* ------------------------------------------------------------------ Emergency contacts */

const CONTACT_ROLES = ['ice' => 'Contact in an emergency', 'attorney' => 'Has power of attorney', 'carer' => 'Carer'];

/** A person's emergency contacts, in their order; with $role, only those with it. */
function emergency_contacts(int $userId, ?string $role = null): array
{
    $all = share_can('care', 'view') ? q('SELECT * FROM emergency_contacts WHERE user_id = ? ORDER BY sort, id', [$userId])->fetchAll() : [];
    return $role === null ? $all : array_values(array_filter($all, fn ($c) => in_array($role, explode(',', (string) $c['roles']), true)));
}

/** "Name (daughter) 07700 900000" for cards. */
function contact_line(array $c): string
{
    return trim($c['name'] . ($c['relationship'] ? ' (' . $c['relationship'] . ')' : '') . ' ' . implode(' / ', array_filter([$c['phone'], $c['phone2']])));
}

/** The "In an emergency, call" section on a printable card (nothing if there are no contacts). */
function contacts_card_section(int $userId, string $heading = 'In an emergency, call'): void
{
    $ice = emergency_contacts($userId, 'ice');
    if (!$ice) {
        return;
    }
    echo '<section><h2>' . h($heading) . '</h2>';
    foreach ($ice as $c) {
        echo '<p>' . h(contact_line($c)) . '</p>';
    }
    echo '</section>';
}
