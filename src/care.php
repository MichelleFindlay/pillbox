<?php
declare(strict_types=1);

/*
 * Care: routines (tasks at set local times, on chosen weekdays or every N days,
 * ticked off on the Today page) and checks (things due every few months or years,
 * see health_checks.php), grouped into areas the user switches on in their profile.
 * Routine logs are keyed by the user's local date and the index of the task's time ("slot").
 */

/*
 * Areas. 'presets' are routine tasks: label, times, tip, plus optional every (days),
 * days (weekday mask), amount and remind. 'checks' are due-date items: label, tip,
 * plus interval (days) or rule. 'default' = switched on for new users.
 * Tips follow NHS advice where there is some.
 */
const CARE_AREAS = [
    'dental' => [
        'title' => 'Dental care', 'short' => 'Dental', 'icon' => '&#x1F9B7;', 'default' => true, 'appointment' => 'dentist',
        'intro' => 'The NHS advises brushing twice a day for about 2 minutes with fluoride toothpaste, and cleaning between your teeth every day.',
        'help'  => 'Your dentist will tell you how often to have a check-up: anything from every 3 months to every 2 years.',
        'presets' => [
            'brush'      => ['label' => 'Brush teeth', 'times' => ['08:00', '21:00'], 'tip' => "Two minutes with fluoride toothpaste, last thing at night and one other time. Spit, don't rinse."],
            'between'    => ['label' => 'Clean between teeth', 'times' => ['21:00'], 'tip' => 'Floss or interdental brushes once a day, before you brush.'],
            'mouthwash'  => ['label' => 'Mouthwash', 'times' => ['13:00'], 'tip' => "Use it at a different time from brushing, so it doesn't wash away the fluoride."],
            'tongue'     => ['label' => 'Clean tongue', 'times' => ['08:00'], 'tip' => 'A tongue scraper or your toothbrush, from back to front.'],
            'retainer'   => ['label' => 'Clean retainer', 'times' => ['08:00'], 'tip' => 'Brush it gently with cool water. Toothpaste can scratch it.'],
            'dentures'   => ['label' => 'Clean dentures', 'times' => ['21:00'], 'tip' => 'Brush them, then soak overnight in water or denture cleaner.'],
            'toothbrush' => ['label' => 'Replace toothbrush or brush head', 'times' => ['08:00'], 'every' => 91, 'tip' => 'Every 3 months, or sooner if the bristles are splayed.'],
            'guard_clean' => ['label' => 'Clean night guard', 'times' => ['07:30'], 'tip' => 'Rinse and brush it gently with cool water, then let it dry in its case.'],
        ],
        'checks' => [
            'dental_checkup' => ['label' => 'Dental check-up', 'interval' => 365, 'tip' => 'Change how often to match what your dentist recommends.'],
            'night_guard'    => ['label' => 'Night guard check (at your dental visit)', 'interval' => 365,
                'tip' => 'Take your night guard or bite splint to your check-up so your dentist can check the fit and wear. Set it to match your check-ups.'],
            'hygienist'      => ['label' => 'Hygienist', 'interval' => 182, 'tip' => 'If your dentist recommends regular cleaning.'],
        ],
    ],
    'eyes' => [
        'title' => 'Eye care', 'short' => 'Eyes', 'icon' => '&#x1F441;&#xFE0F;', 'default' => true, 'appointment' => 'optician',
        'intro' => 'Small daily habits help with tired, dry or sore eyes, and with looking after contact lenses.',
        'help'  => 'Get urgent help from NHS 111 or A&E for sudden changes in your sight, a painful red eye, or new flashes of light or floaters.',
        'presets' => [
            'screen'         => ['label' => 'Screen break', 'times' => ['11:00', '15:00'], 'tip' => 'The 20-20-20 rule: every 20 minutes, look at something 20 feet away for 20 seconds.'],
            'lids'           => ['label' => 'Clean eyelids', 'times' => ['08:00', '21:00'], 'tip' => 'Warm compress for 5 to 10 minutes, gently massage the lids, then wipe along the lashes. Helps blepharitis and dry eyes.'],
            'lenses_out'     => ['label' => 'Take contact lenses out', 'times' => ['22:00'], 'tip' => 'Unless your optician says you can sleep in them. Store them in fresh solution, never water.'],
            'lens_case'      => ['label' => 'Clean contact lens case', 'times' => ['22:00'], 'tip' => 'Rinse it with solution, never tap water, and leave it upside down to air-dry.'],
            'replace_lenses' => ['label' => 'Replace contact lenses', 'times' => ['08:00'], 'every' => 30, 'tip' => 'Start a fresh pair. Change how often to match your lenses (e.g. every 14 days).'],
            'makeup'         => ['label' => 'Remove eye make-up', 'times' => ['22:00'], 'tip' => "Before bed, so it doesn't block the glands along your eyelids."],
        ],
        'checks' => [
            'eye_drops'         => ['label' => 'Eye drops (once opened)', 'track' => 'expiry', 'interval' => 28,
                'tip' => 'Most eye drops must be thrown away 28 days after opening. Some single-dose or preservative-free ones differ: check the leaflet.'],
            'eye_test'          => ['label' => 'Eye test', 'interval' => 730, 'tip' => 'The NHS recommends one at least every 2 years, or more often if your optician advises it.'],
            'diabetic_eye'      => ['label' => 'Diabetic eye screening', 'interval' => 365, 'tip' => 'Every 1 to 2 years if you have diabetes, as your screening service advises.'],
        ],
    ],
    'sleep' => [
        'title' => 'Sleep', 'short' => 'Sleep', 'icon' => '&#x1F319;', 'default' => true, 'appointment' => null,
        'intro' => 'Most adults need 7 to 9 hours a night. Going to bed and getting up at about the same time every day helps most.',
        'help'  => 'See a GP if poor sleep has lasted for months or is affecting your day, or if someone notices you stop breathing, '
                 . 'gasp or choke in your sleep (possible sleep apnoea). If you use CPAP, your sleep service can help with mask fit and supplies; '
                 . 'replacing CPAP parts is under Respiratory.',
        'presets' => [
            'wind_down'     => ['label' => 'Start winding down', 'times' => ['22:00'], 'remind' => true, 'tip' => 'Screens off and lights low. Something relaxing: a bath, reading, or gentle stretches.'],
            'bedtime'       => ['label' => 'Bedtime', 'times' => ['22:30'], 'remind' => true, 'tip' => 'About the same time every night, weekends too.'],
            'cpap_mask'     => ['label' => 'Clean CPAP mask', 'times' => ['08:00'], 'tip' => 'Wipe or wash the cushion with warm soapy water and let it air-dry.'],
            'cpap_water'    => ['label' => 'Empty CPAP humidifier', 'times' => ['08:00'], 'tip' => 'Empty it and let it dry, then refill with fresh water at night (distilled if your supplier says so).'],
            'cpap_tubing'   => ['label' => 'Wash CPAP tubing', 'times' => ['09:00'], 'every' => 7, 'tip' => 'Warm soapy water, rinse well, then hang it up to dry.'],
        ],
        'checks' => [
            'cpap_review' => ['label' => 'CPAP / sleep clinic review', 'interval' => 365, 'tip' => 'Change how often to match your sleep service.'],
        ],
    ],
    'activity' => [
        'title' => 'Physical activity & rehab', 'short' => 'Activity', 'icon' => '&#x1F3C3;', 'default' => true, 'appointment' => 'physio',
        'intro' => 'The NHS advises adults to do at least 150 minutes of moderate activity a week, and strengthening activities on at least 2 days a week. '
                 . 'Physio exercises work best done little and often, exactly as shown.',
        'help'  => 'Stop and check with your physio or GP if an exercise causes sharp pain, or pain that is worse the next day.',
        'presets' => [
            'physio'   => ['label' => 'Physio exercises', 'times' => ['09:00', '18:00'], 'amount' => '3 sets of 10', 'tip' => 'The exercises your physio gave you. Change the amount and days to match your plan.'],
            'stretch'  => ['label' => 'Stretching', 'times' => ['08:00'], 'amount' => '10 minutes', 'tip' => 'Hold each stretch for about 30 seconds without bouncing.'],
            'mobility' => ['label' => 'Mobility routine', 'times' => ['19:00'], 'amount' => '10 minutes', 'tip' => 'Gentle movement through a full range: neck, shoulders, back, hips, knees and ankles.'],
            'strength' => ['label' => 'Strength exercises', 'times' => ['18:00'], 'days' => 1 | 8, 'amount' => '20 minutes', 'tip' => 'At least 2 days a week: e.g. squats, wall press-ups, resistance bands or carrying shopping.'],
            'walk'     => ['label' => 'Walk', 'times' => ['12:30'], 'amount' => '30 minutes', 'tip' => 'Brisk enough to raise your heart rate: you can talk, but not sing.'],
            'balance'  => ['label' => 'Balance exercises', 'times' => ['10:00'], 'days' => 2 | 16, 'amount' => '10 minutes', 'tip' => 'e.g. standing on one leg near something to hold. Helps prevent falls.'],
        ],
        'checks' => [
            'physio_review' => ['label' => 'Physio review', 'interval' => 42, 'tip' => 'Set the date of your next physio appointment, or how often you go.'],
        ],
    ],
    'respiratory' => [
        'title' => 'Respiratory', 'short' => 'Breathing', 'icon' => '&#x1FAC1;', 'default' => false, 'appointment' => 'nurse',
        'intro' => 'Inhalers, spacers, peak flow meters, CPAP and nebuliser parts, each replaced on its own schedule.',
        'help'  => 'Call 999 if you are struggling to breathe, your reliever is not helping, or your lips or fingertips are turning blue or grey. '
                 . 'Have an asthma or COPD review at least once a year.',
        'presets' => [
            'peak_flow'  => ['label' => 'Peak flow', 'times' => ['08:00', '20:00'], 'tip' => 'Best of 3 blows, before your inhaler. Record it under Readings.'],
            'neb_clean'  => ['label' => 'Clean nebuliser', 'times' => ['21:00'], 'tip' => 'Wash the chamber and mouthpiece or mask after use, rinse and air-dry.'],
            'spacer_wash' => ['label' => 'Wash spacer', 'times' => ['09:00'], 'every' => 30, 'tip' => 'Warm soapy water, then let it drip-dry without rinsing or wiping (stops static).'],
        ],
        'checks' => [
            'review'       => ['label' => 'Asthma or COPD review', 'interval' => 365, 'tip' => 'At least yearly, with your GP or practice nurse. Take your inhalers and spacer.'],
            'spacer'       => ['label' => 'Spacer replacement', 'interval' => 365, 'tip' => 'Roughly yearly, or sooner if it is cracked or the valve sticks.'],
            'peak_meter'   => ['label' => 'Peak flow meter replacement', 'interval' => 365, 'tip' => 'Replace as the manufacturer advises, often every 1 to 2 years.'],
            'cpap_cushion' => ['label' => 'CPAP mask cushion', 'interval' => 30, 'tip' => 'Often monthly, or sooner if it stops sealing. Your sleep service can tell you how to order parts.'],
            'cpap_filter'  => ['label' => 'CPAP filter', 'interval' => 28, 'tip' => "Disposable filters are often changed every 2 to 4 weeks. Follow your machine's guidance."],
            'cpap_tubing'  => ['label' => 'CPAP tubing', 'interval' => 91, 'tip' => 'Often every 3 to 6 months, or sooner if it is damaged.'],
            'cpap_mask'    => ['label' => 'CPAP mask frame and headgear', 'interval' => 182, 'tip' => 'Often every 6 months, or when the straps lose their stretch.'],
            'cpap_water'   => ['label' => 'CPAP humidifier chamber', 'interval' => 182, 'tip' => 'Often every 6 months, or if it is cloudy or cracked.'],
            'neb_parts'    => ['label' => 'Nebuliser chamber and mask', 'interval' => 91, 'tip' => "Follow the manufacturer's guidance: often every 3 months."],
            'neb_filter'   => ['label' => 'Nebuliser compressor filter', 'interval' => 182, 'tip' => 'When it looks grey, or as the manual says.'],
        ],
    ],
    'allergies' => [
        'title' => 'Allergies', 'short' => 'Allergies', 'icon' => '&#x1F95C;', 'default' => false, 'appointment' => 'allergy',
        'intro' => 'Your allergies and reactions, checked against your medicines; what to do in anaphylaxis; adrenaline pens; eating out; and pollen counts for hay fever.',
        'help'  => 'Call 999 for swelling of the throat or tongue, difficulty breathing, feeling faint or collapse: use your adrenaline auto-injector or nasal spray first if you have one.',
        'presets' => [
            'antihistamine' => ['label' => 'Hay fever treatment', 'times' => ['08:00'], 'tip' => 'Steroid nasal sprays work best used every day, starting a couple of weeks before your pollen season.'],
        ],
        'checks' => [
            'aai1'           => ['label' => 'Adrenaline 1 expiry', 'track' => 'expiry', 'tip' => "Carry two (pens or nasal sprays). Sign up to the manufacturer's expiry alert service as well, if there is one."],
            'aai2'           => ['label' => 'Adrenaline 2 expiry', 'track' => 'expiry'],
            'aai_trainer'    => ['label' => 'Practise with a trainer', 'interval' => 91, 'tip' => 'Every few months, and show the people around you how to use it too.'],
            'antihistamines' => ['label' => 'Antihistamines in date', 'track' => 'expiry', 'tip' => 'Keep some with your adrenaline pens and at home.'],
            'allergy_review' => ['label' => 'Allergy clinic review', 'interval' => 365, 'tip' => 'If you are under an allergy clinic. Ask about testing or immunotherapy if you have not been referred.'],
            'allergy_plan'   => ['label' => 'Allergy action plan up to date', 'interval' => 365, 'tip' => 'A written plan from your doctor or allergy clinic. Share it with school, work or carers.'],
        ],
    ],
    'diabetes' => [
        'title' => 'Diabetes and monitoring', 'short' => 'Diabetes', 'icon' => '&#x1FA78;', 'default' => false, 'appointment' => 'nurse',
        'intro' => 'Glucose and time in range (with CGM via Nightscout), insulin and carbs, the hypo guide, sick-day rules, "five to drive", your annual care checks, and supplies.',
        'help'  => 'If your readings are very high or low and you feel unwell, follow your sick-day rules or hypo plan and contact your diabetes team or NHS 111.',
        'presets' => [
            'cgm'    => ['label' => 'Change CGM sensor', 'times' => ['09:00'], 'every' => 14, 'tip' => 'Set how often to match your sensor: often every 10 to 15 days.'],
            'lancet' => ['label' => 'New lancet', 'times' => ['08:00'], 'every' => 7, 'tip' => 'A fresh lancet hurts less. Use each one once if you can.'],
        ],
        'checks' => [
            'control'   => ['label' => 'Glucose meter control solution test', 'interval' => 30,
                'tip' => "Also when you open a new pot of strips, or if the meter has been dropped. Note the control solution's own expiry once opened."],
            'strips'    => ['label' => 'Test strips', 'track' => 'stock', 'unit' => 'strips', 'low' => 50, 'tip' => 'Order a repeat when you get down to about 2 weeks of strips.'],
            'strip_exp' => ['label' => 'Test strip expiry', 'track' => 'expiry', 'tip' => 'Check the pot: some strips also expire a few months after opening.'],
            'lancets'   => ['label' => 'Lancets', 'track' => 'stock', 'unit' => 'lancets', 'low' => 20],
            'sensors'   => ['label' => 'CGM sensors', 'track' => 'stock', 'unit' => 'sensors', 'low' => 2, 'tip' => 'Order more when you are down to your last two.'],
            'bp_monitor' => ['label' => 'Blood pressure monitor check and batteries', 'interval' => 365,
                'tip' => 'Use a validated monitor. Once a year, change the batteries and compare it with a reading at your GP surgery or pharmacy.'],
            'thermometer' => ['label' => 'Thermometer batteries', 'interval' => 365],
            'hba1c'     => ['label' => 'Diabetes review (HbA1c)', 'interval' => 365, 'results' => true, 'tip' => 'At least yearly; often more if your treatment is changing.'],
            'pens'      => ['label' => 'Insulin pens or cartridges', 'track' => 'stock', 'unit' => 'pens', 'low' => 3, 'tip' => 'Spares in the fridge (2 to 8°C, never frozen). Order more before you run low.'],
            'pen_open'  => ['label' => 'Insulin pen in use', 'track' => 'expiry', 'interval' => 28, 'tip' => 'At room temperature, usually for up to 4 weeks once opened: check your insulin\'s leaflet.'],
            'glucagon'  => ['label' => 'Glucagon kit expiry', 'track' => 'expiry', 'tip' => 'Injection kit, pen (Ogluo) or nasal powder (Baqsimi): check the date, and that the people around you know where it is and how to use it.'],
            'hypo_kit'  => ['label' => 'Hypo kit', 'track' => 'kit', 'items' => "Glucose tablets or gel\nA non-diet drink or juice\nA longer-acting snack", 'interval' => 30, 'tip' => 'Keep one in your bag and one in the car.'],
            'dm_hba1c'       => ['label' => 'HbA1c', 'interval' => 365, 'results' => true, 'tip' => 'Part of your annual care checks; often more often if treatment is changing.'],
            'dm_bp'          => ['label' => 'Blood pressure', 'interval' => 365, 'tip' => 'Annual care check.'],
            'dm_cholesterol' => ['label' => 'Cholesterol', 'interval' => 365, 'results' => true, 'tip' => 'Annual care check.'],
            'dm_kidney'      => ['label' => 'Kidney function (blood test)', 'interval' => 365, 'results' => true, 'tip' => 'Annual care check (eGFR).'],
            'dm_acr'         => ['label' => 'Urine albumin (ACR)', 'interval' => 365, 'results' => true, 'tip' => 'Annual care check: a urine sample for early kidney changes.'],
            'dm_feet'        => ['label' => 'Foot check', 'interval' => 365, 'tip' => 'Annual care check of feeling and circulation. Check your own feet every day too.'],
            'dm_weight'      => ['label' => 'Weight and BMI', 'interval' => 365, 'tip' => 'Annual care check.'],
            'dm_smoking'     => ['label' => 'Smoking status', 'interval' => 365, 'tip' => 'Annual care check: ask about support to stop, if you smoke.'],
            'dm_eyes'        => ['label' => 'Diabetic eye screening', 'interval' => 365, 'tip' => 'A separate invitation, every 1 or 2 years depending on your last results.'],
        ],
    ],
    'bloods' => [
        'title' => 'Blood tests', 'short' => 'Bloods', 'icon' => '&#x1F9EA;', 'default' => false, 'appointment' => 'blood_test',
        'intro' => 'Some medicines need regular blood tests to stay safe. Keep track of when they are due, and what the results were.',
        'help'  => 'Your prescriber decides how often you need each test. If you are unsure whether a test is still needed, ask before stopping it.',
        'presets' => [],
        // Grouped as on the Care page. One-off and hospital tests have no interval: they are for logging results.
        'checks' => [
            'fbc'          => ['group' => 'General', 'label' => 'Full blood count (FBC)', 'interval' => 365, 'results' => true,
                'tip' => 'Red and white cells, haemoglobin and platelets: checks for anaemia, infection and clotting problems.'],
            'kidney'       => ['group' => 'General', 'label' => 'Kidney function (U&Es)', 'interval' => 365, 'results' => true,
                'tip' => 'Urea and electrolytes: sodium, potassium, urea, creatinine and eGFR. Often yearly on ACE inhibitors, diuretics or metformin.'],
            'lfts'         => ['group' => 'General', 'label' => 'Liver function tests (LFTs)', 'interval' => 365, 'results' => true,
                'tip' => 'ALT, ALP, bilirubin and albumin. Monitored on some medicines, such as statins at first, methotrexate and sodium valproate.'],
            'crp'          => ['group' => 'General', 'label' => 'CRP (C-reactive protein)', 'hint' => 'when needed', 'results' => true,
                'tip' => 'A general marker of inflammation or infection. Also used to follow conditions like rheumatoid arthritis or IBD.'],
            'esr'          => ['group' => 'General', 'label' => 'ESR (sedimentation rate)', 'hint' => 'when needed', 'results' => true,
                'tip' => 'Another marker of inflammation, often done with CRP (e.g. for polymyalgia rheumatica).'],
            'hba1c'        => ['group' => 'Sugar, heart and bones', 'label' => 'HbA1c (average blood sugar)', 'interval' => 365, 'results' => true,
                'tip' => 'Your average blood sugar over about 3 months: used to diagnose and monitor diabetes. No need to fast.'],
            'glucose'      => ['group' => 'Sugar, heart and bones', 'label' => 'Blood glucose (fasting or random)', 'hint' => 'when needed', 'results' => true,
                'tip' => 'For a fasting test, have nothing but water for 8 to 10 hours before (usually overnight).'],
            'lipids'       => ['group' => 'Sugar, heart and bones', 'label' => 'Cholesterol (lipid profile)', 'interval' => 365, 'results' => true,
                'tip' => 'Total cholesterol, HDL, LDL and triglycerides. On statins, usually checked 3 months after starting and then yearly.'],
            'bone'         => ['group' => 'Sugar, heart and bones', 'label' => 'Bone profile', 'hint' => 'when needed', 'results' => true,
                'tip' => 'Calcium, phosphate and ALP: e.g. with high-dose vitamin D, or kidney or parathyroid problems.'],
            'thyroid'      => ['group' => 'Hormones', 'label' => 'Thyroid function (TFTs)', 'interval' => 365, 'results' => true,
                'tip' => 'TSH, plus free T4 and sometimes T3. Usually yearly on levothyroxine, and 6 to 8 weeks after a dose change.'],
            'sex_hormones' => ['group' => 'Hormones', 'label' => 'Sex hormones', 'hint' => 'when needed', 'results' => true,
                'tip' => 'FSH, LH, oestradiol, testosterone and prolactin. Timing matters: often days 2 to 5 of a cycle, and testosterone in the morning. Also for monitoring hormone treatment.'],
            'cortisol'     => ['group' => 'Hormones', 'label' => 'Cortisol', 'hint' => 'when needed', 'results' => true,
                'tip' => 'Usually taken at about 9am, when cortisol is highest. Ask whether to take steroid medicines beforehand.'],
            'iron'         => ['group' => 'Vitamins and iron', 'label' => 'Ferritin and iron studies', 'hint' => 'when needed', 'results' => true,
                'tip' => 'How much iron your body has stored. Often rechecked a few months into iron tablets.'],
            'b12'          => ['group' => 'Vitamins and iron', 'label' => 'B12 and folate', 'hint' => 'when needed', 'results' => true,
                'tip' => 'Checked for tiredness or anaemia, and sometimes on long-term metformin.'],
            'vitamin_d'    => ['group' => 'Vitamins and iron', 'label' => 'Vitamin D', 'hint' => 'when needed', 'results' => true,
                'tip' => 'Usually only tested when there is a clinical reason, such as bone problems or symptoms of deficiency.'],
            'clotting'     => ['group' => 'Clotting', 'label' => 'Clotting screen', 'hint' => 'when needed', 'results' => true,
                'tip' => 'PT, APTT and fibrinogen: e.g. before an operation, or for unexplained bruising or bleeding.'],
            'inr'          => ['group' => 'Clotting', 'label' => 'INR (warfarin)', 'interval' => 42, 'results' => true,
                'tip' => 'Your anticoagulation clinic sets how often: anything from weekly to every 12 weeks. Note your dose with each result.'],
            'lithium'      => ['group' => 'Medicine levels', 'label' => 'Lithium level', 'interval' => 91, 'results' => true,
                'tip' => 'Usually every 3 months once settled (more often at first), with kidney and thyroid tests every 6 months. Taken about 12 hours after your last dose.'],
            'digoxin'      => ['group' => 'Medicine levels', 'label' => 'Digoxin level', 'hint' => 'when needed', 'results' => true,
                'tip' => 'Taken at least 6 hours after a dose. Usually checked if side effects or kidney changes are suspected.'],
            'drug_level'   => ['group' => 'Medicine levels', 'label' => 'Medicine level (other)', 'hint' => 'when needed', 'results' => true,
                'tip' => 'e.g. phenytoin, carbamazepine, valproate, ciclosporin or tacrolimus. Rename it and choose the medicine; ask when to take your dose.'],
            'methotrexate' => ['group' => 'Medicine levels', 'label' => 'Methotrexate blood tests', 'interval' => 91, 'results' => true,
                'tip' => 'Full blood count, liver and kidney function: often every 2 to 3 months once stable.'],
            'psa'          => ['group' => 'Specific tests', 'label' => 'PSA (prostate)', 'hint' => 'when needed', 'results' => true,
                'tip' => 'Avoid ejaculation and vigorous exercise (such as cycling) for 48 hours before, as they can raise PSA. Often repeated regularly once being monitored.'],
            'troponin'     => ['group' => 'Specific tests', 'label' => 'Troponin', 'hint' => 'hospital test', 'results' => true,
                'tip' => 'Done in A&E for a suspected heart attack, to keep a note of results. For chest pain now, call 999.'],
            'd_dimer'      => ['group' => 'Specific tests', 'label' => 'D-dimer', 'hint' => 'hospital test', 'results' => true,
                'tip' => 'Checks for a suspected clot (DVT or pulmonary embolism). A raised result usually leads to a scan.'],
            'cultures'     => ['group' => 'Specific tests', 'label' => 'Blood cultures', 'hint' => 'hospital test', 'results' => true,
                'tip' => 'Taken for suspected sepsis, to find which infection it is. Results can take 2 to 5 days.'],
            'health_check' => ['group' => 'NHS Health Check', 'label' => 'NHS Health Check', 'interval' => 1826, 'results' => true,
                'tip' => 'Offered every 5 years from 40 to 74 (if you do not already have heart disease, diabetes or kidney disease). Includes cholesterol, blood pressure and sometimes HbA1c.'],
        ],
    ],
    'privatehealth' => [
        'title' => 'Private health care', 'short' => 'Private care', 'icon' => '&#x1F3E5;', 'default' => false, 'appointment' => null,
        'intro' => 'Your private medical insurance, health cash plan or dental plan: membership number, what it covers and costs, what is left this year, and claims.',
        'help'  => 'Call your insurer for pre-authorisation before private treatment. In an emergency, go to A&E or call 999: private hospitals do not usually have emergency departments.',
        'presets' => [],
        'checks' => [
            'ph_review' => ['label' => 'Review private health cover', 'interval' => 365, 'tip' => 'Is it still worth what it costs, and does it cover what you need? Compare before it renews.'],
        ],
    ],
    'prescriptions' => [
        'title' => 'Prescriptions and payments', 'short' => 'Payments', 'icon' => '&#x1F4B7;', 'default' => false, 'appointment' => null,
        'intro' => 'Prepayment and exemption certificates, and what you pay for prescriptions. (Prescriptions are free in Scotland, Wales and Northern Ireland.)',
        'help'  => 'In England prescriptions are free if you are 60 or over, under 16, 16 to 18 and in full-time education, or have a valid exemption certificate. '
                 . 'The eligibility checker on nhs.uk tells you if you qualify.',
        'presets' => [],
        'checks' => [
            'ppc'     => ['label' => 'Prescription Prepayment Certificate (PPC)', 'track' => 'expiry', 'lengths' => [3, 12],
                'tip' => 'Covers all your NHS prescriptions. Renew before it runs out (it can renew itself by Direct Debit).'],
            'hrt_ppc' => ['label' => 'HRT Prepayment Certificate', 'track' => 'expiry', 'lengths' => [12],
                'tip' => 'Covers HRT medicines on the HRT list only, for 12 months.'],
            'medex'   => ['label' => 'Medical exemption certificate (MedEx)', 'track' => 'expiry',
                'tip' => 'Usually lasts 5 years, or until you turn 60. You should be sent a renewal form; if not, ask your GP surgery.'],
            'matex'   => ['label' => 'Maternity exemption certificate (MatEx)', 'track' => 'expiry',
                'tip' => "Lasts until 12 months after your due date (or your baby's birth, if you applied after)."],
            'hc2'     => ['label' => 'HC2 certificate (NHS Low Income Scheme)', 'track' => 'expiry',
                'tip' => 'Valid for the dates printed on it. Reapply about 4 weeks before it ends.'],
        ],
    ],
    'feet' => [
        'title' => 'Foot health', 'short' => 'Feet', 'icon' => '&#x1F9B6;', 'default' => false, 'appointment' => 'podiatry',
        'intro' => 'Checking your feet every day is important if you have diabetes, poor circulation or numbness, because small problems can get serious quickly.',
        'help'  => 'If you have diabetes, get urgent advice from your GP, foot protection team or NHS 111 for a cut, blister or sore that is not healing, '
                 . 'or a foot that is red, hot or swollen.',
        'presets' => [
            'foot_check' => ['label' => 'Check your feet', 'times' => ['21:00'], 'tip' => 'Look for cuts, blisters, colour changes, swelling or hard skin, using a mirror for the soles.'],
            'moisturise' => ['label' => 'Moisturise feet', 'times' => ['21:00'], 'tip' => 'Not between the toes, where skin needs to stay dry.'],
            'wash_feet'  => ['label' => 'Wash and dry feet', 'times' => ['08:00'], 'tip' => 'Warm, not hot, water. Dry carefully between the toes.'],
            'nails'      => ['label' => 'Nail care', 'times' => ['10:00'], 'every' => 21, 'tip' => 'Cut straight across, not too short. If you have diabetes and find this hard, ask your podiatrist.'],
        ],
        'checks' => [
            'diabetic_foot' => ['label' => 'Diabetes foot check', 'interval' => 365, 'tip' => 'At least once a year if you have diabetes, usually at your diabetes review.'],
            'podiatry'      => ['label' => 'Podiatry appointment', 'interval' => 91, 'tip' => 'Change how often to match your podiatrist.'],
        ],
    ],
    'womens' => [
        'title' => 'Periods and contraception', 'short' => 'Periods', 'icon' => '&#x1F4C5;', 'default' => false, 'appointment' => null,
        'intro' => 'Track periods or any bleeding (including occasional bleeding on testosterone), and keep contraception renewals and reviews on time.',
        'help'  => 'See a GP about very heavy or painful periods, bleeding between periods or after sex, or any bleeding after the menopause.',
        'presets' => [],
        'checks' => [
            'pill_review' => ['label' => 'Pill review', 'interval' => 365, 'tip' => 'A check of your blood pressure and weight, usually yearly, to keep getting your pill.'],
            'implant'     => ['label' => 'Implant replacement', 'interval' => 1095, 'tip' => 'The implant lasts 3 years. Book the replacement before the date.'],
            'coil'        => ['label' => 'Coil replacement', 'interval' => 1826, 'tip' => 'Hormonal coils (IUS) last 3 to 8 years and copper coils 5 to 10, depending on type. Set it to what you were told.'],
            'injection'   => ['label' => 'Contraceptive injection', 'interval' => 91, 'tip' => 'Every 13 weeks. Get it in time to stay protected.'],
            'pms_referral' => ['label' => 'Referral to gynaecology or a PMS clinic', 'tip' => 'For premenstrual symptoms that treatment from your GP has not helped. Take your GP summary.'],
            'pms_review'   => ['label' => 'Premenstrual treatment review', 'interval' => 91, 'tip' => 'Usually 2 to 3 months after starting or changing treatment, with your daily ratings.'],
        ],
    ],
    'menopause' => [
        'title' => 'Menopause', 'short' => 'Menopause', 'icon' => '&#x1F338;', 'default' => false, 'appointment' => 'gp',
        'intro' => 'Track symptoms, periods and HRT, and take a one-page summary to your GP.',
        'help'  => 'See a GP about any bleeding 12 months or more after your last period, or unexpected bleeding after the first 3 to 6 months of HRT.',
        'presets' => [
            'weight_bearing' => ['label' => 'Weight-bearing exercise', 'times' => ['18:00'], 'days' => 21, 'amount' => '30 minutes',
                'tip' => 'Walking, dancing, stair climbing or strength training help keep your bones strong after menopause.'],
            'pelvic_floor'   => ['label' => 'Pelvic floor exercises', 'times' => ['08:00', '13:00', '21:00'],
                'tip' => 'Squeeze and hold for up to 10 seconds, then relax; repeat 10 times. Helps urinary symptoms.'],
        ],
        'checks' => [
            'hrt_review'  => ['label' => 'HRT review', 'interval' => 365, 'tip' => 'About 3 months after starting or changing HRT, then once a year.'],
            'bp'          => ['label' => 'Blood pressure check', 'interval' => 365, 'tip' => 'Usually at your HRT review, or at a pharmacy.'],
            'dexa'        => ['label' => 'Bone density (DEXA) scan', 'tip' => 'Only if your doctor recommends one, for example after early menopause.'],
            'mirena'      => ['label' => 'Mirena coil replacement', 'interval' => 1826, 'tip' => 'As the progestogen part of HRT, a Mirena is usually replaced every 5 years. Set it to what you were told.'],
        ],
    ],
    'pregnancy' => [
        'title' => 'Pregnancy', 'short' => 'Pregnancy', 'icon' => '&#x1F930;', 'default' => false, 'appointment' => 'antenatal',
        'page' => 'pregnancy.php', 'needs' => 'uterus', // has its own page; only offered if the body inventory has a uterus (or isn't filled in)
        'intro' => 'Your due date and how far along you are, the NHS antenatal appointments and scans, vaccines, forms, and what was checked each time.',
        'help'  => 'Call your maternity unit straight away if your baby is moving less than usual, you have any bleeding, a severe headache or vision problems, or your waters break.',
        'presets' => [],
        'checks' => [],
    ],
    'pathway' => [
        'title' => 'Pregnancy options and aftercare', 'short' => 'Private', 'tile' => 'Private', 'icon' => '&#x1F512;', 'default' => false, 'appointment' => null,
        'page' => 'pathway.php', 'private' => true, 'needs' => 'uterus', // its own page; never shared or shown anywhere else
        'intro' => 'Private and encrypted: your options, abortion care, or aftercare after a miscarriage or pregnancy loss.',
        'help'  => 'Call your provider or 999 if you have very heavy bleeding, a fever, severe pain or smelly discharge.',
        'presets' => [],
        'checks' => [],
    ],
    'bp' => [
        'title' => 'Blood pressure', 'short' => 'Blood pressure', 'icon' => '&#x1FAC0;', 'default' => false, 'appointment' => 'nurse',
        'intro' => 'Guided home monitoring the NICE way, readings with medicine changes marked, side effects, safety advice, and a summary for your GP.',
        'help'  => 'Call 999 if your blood pressure is 180/120 or more with chest pain, a severe headache, vision changes, confusion or weakness.',
        'presets' => [],
        'checks' => [
            'bp_review' => ['label' => 'Blood pressure review', 'interval' => 365, 'tip' => 'Yearly, usually with blood tests for kidney function and potassium, and a urine test (ACR).'],
            'bp_bloods' => ['label' => 'Kidney and potassium blood test', 'interval' => 365, 'results' => true, 'tip' => 'Yearly, and 1 to 2 weeks after starting or increasing an ACE inhibitor or ARB.'],
            'bp_monitor' => ['label' => 'Home monitor check', 'interval' => 730, 'tip' => 'Compare it with a reading at your GP surgery or pharmacy every couple of years, and change the batteries.'],
        ],
    ],
    'migraine' => [
        'title' => 'Migraine and headaches', 'short' => 'Migraine', 'icon' => '&#x1F915;', 'default' => false, 'appointment' => 'gp',
        'intro' => 'A headache diary with monthly counts, painkiller overuse warnings, triggers, preventive treatment reviews, and a summary for your GP.',
        'help'  => 'Call 999 for a sudden severe headache, one with a fever and stiff neck, after a head injury, or with new weakness or confusion.',
        'presets' => [],
        'checks' => [
            'migraine_review' => ['label' => 'Migraine review', 'interval' => 365, 'tip' => 'With your GP: take the clinician summary, especially if you have headaches on several days a month.'],
        ],
    ],
    'thyroid' => [
        'title' => 'Thyroid', 'short' => 'Thyroid', 'icon' => '&#x1F9EC;', 'default' => false, 'appointment' => 'blood_test',
        'intro' => 'Levothyroxine timing and spacing, TSH tests with dose changes marked, a weekly symptom check, and a summary for your GP.',
        'help'  => 'See your GP if you get symptoms of too much or too little thyroid hormone, especially palpitations, or if you become pregnant.',
        'presets' => [],
        'checks' => [
            'thyroid_review' => ['label' => 'Thyroid review', 'interval' => 365, 'tip' => 'Usually once a year with a TSH blood test, once your dose is steady.'],
        ],
    ],
    'epilepsy' => [
        'title' => 'Epilepsy and seizures', 'short' => 'Epilepsy', 'icon' => '&#x26A1;', 'default' => false, 'appointment' => 'gp',
        'intro' => 'A seizure diary with monthly counts, driving rules, rescue medicine and its care plan, valproate safety, missed doses, and a seizure card with first aid.',
        'help'  => 'Call 999 if a seizure lasts more than 5 minutes, one follows another without waking in between, it is a first seizure, or someone is injured or struggling to breathe.',
        'presets' => [],
        'checks' => [
            'ep_review'     => ['label' => 'Epilepsy review', 'interval' => 365, 'tip' => 'At least yearly with your GP, epilepsy nurse or neurologist. Take your seizure diary.'],
            'rescue_expiry' => ['label' => 'Rescue medicine expiry', 'track' => 'expiry', 'tip' => 'e.g. buccal midazolam: check the date on every pack you keep, at home, school, work or with carers.'],
            'rescue_plan'   => ['label' => 'Rescue medicine care plan', 'interval' => 365, 'tip' => 'Written by your epilepsy team: when and how to give it. Check it is up to date, and that the people who might give it have a copy.'],
            'valproate_raf' => ['label' => 'Valproate yearly risk review', 'interval' => 365, 'tip' => 'If you take valproate and could get pregnant: a yearly specialist review and signed risk acknowledgement form (the pregnancy prevention programme).'],
            'seizure_alarm' => ['label' => 'Seizure alarm or monitor check', 'interval' => 30, 'tip' => 'Test it, and check the batteries or charge.'],
        ],
    ],
    'glp1' => [
        'title' => 'Weight-loss injections (GLP-1)', 'short' => 'GLP-1', 'icon' => '&#x2696;&#xFE0F;', 'default' => false, 'appointment' => 'pharmacy',
        'intro' => 'Mounjaro, Wegovy and similar: weekly injections with site rotation, dose steps, side effects, weight, and safety with the pill, pregnancy and diabetes medicines.',
        'help'  => 'Go to A&E for severe tummy pain that won\'t go away, especially if it spreads to your back. Tell any team treating you that you use it, especially before an operation.',
        'presets' => [
            'injection' => ['label' => 'Weekly injection', 'times' => ['09:00'], 'days' => 1, 'remind' => true, 'tip' => 'Same day each week. Use a different spot each time: tummy, thigh or upper arm. Log it on the GLP-1 page.'],
        ],
        'checks' => [
            'pens'        => ['label' => 'Pens', 'track' => 'stock', 'unit' => 'pens', 'low' => 1, 'tip' => 'Order your next pen in good time: it can take a few days to arrive. Keep unused pens in the fridge.'],
            'needles'     => ['label' => 'Pen needles', 'track' => 'stock', 'unit' => 'needles', 'low' => 4, 'tip' => 'Some pens need a new needle for each injection.'],
            'glp_review'  => ['label' => 'Weight management review', 'interval' => 91, 'tip' => 'With your prescriber: weight, side effects, blood pressure, and whether to stay on the dose or step up.'],
        ],
    ],
    'adrenal' => [
        'title' => 'Adrenal insufficiency and steroids', 'short' => 'Steroids', 'icon' => '&#x1F198;', 'default' => false, 'appointment' => 'endocrinology',
        'intro' => "For Addison's, pituitary problems, CAH or long-term steroids: sick-day rules, the emergency injection, the NHS Steroid Emergency Card and a medical ID line.",
        'help'  => 'In an adrenal crisis (vomiting, very weak, faint or confused), give your emergency hydrocortisone injection, call 999 and say "adrenal crisis".',
        'presets' => [],
        'checks' => [
            'hc_injection' => ['label' => 'Emergency hydrocortisone injection kit', 'track' => 'expiry', 'tip' => 'Hydrocortisone 100 mg, with a syringe and needles. Keep it with you and check the date.'],
            'hc_training'  => ['label' => 'Injection training refresher', 'interval' => 365, 'tip' => 'For you and the people around you, from your endocrine nurse. Many teams have videos too.'],
            'steroid_card' => ['label' => 'NHS Steroid Emergency Card', 'interval' => 365, 'tip' => 'Carry it at all times, and check the details on it are still right.'],
            'spare_tabs'   => ['label' => 'Spare steroid tablets', 'track' => 'stock', 'unit' => 'tablets', 'low' => 30, 'tip' => 'Enough to double your dose for at least a week if you are ill.'],
            'endo_review'  => ['label' => 'Endocrine review', 'interval' => 365, 'tip' => 'Usually yearly. Take your sick-day log.'],
        ],
    ],
    'heart' => [
        'title' => 'Heart failure, AF and blood thinners', 'short' => 'Heart', 'icon' => '&#x2764;&#xFE0F;', 'default' => false, 'appointment' => 'nurse',
        'intro' => 'Daily weights with a warning for fluid build-up, symptoms, blood thinner missed doses and bleeding, cardiac rehab, and your blood pressure.',
        'help'  => 'Call 999 for chest pain, sudden severe breathlessness or signs of a stroke. On a blood thinner, go to A&E after any bang to the head.',
        'presets' => [
            'weigh' => ['label' => 'Weigh yourself', 'times' => ['07:30'], 'tip' => 'After the toilet, before breakfast and getting dressed, on the same scales. Save it on the Heart page.'],
        ],
        'checks' => [
            'hf_review'       => ['label' => 'Heart failure review', 'interval' => 182, 'tip' => 'At least every 6 months once stable, more often after changes. Take your weights.'],
            'anticoag_review' => ['label' => 'Blood thinner review', 'interval' => 365, 'tip' => 'Yearly, with kidney and liver blood tests and your weight (more often if your kidneys are not working well).'],
            'rehab'           => ['label' => 'Cardiac rehabilitation'],
            'echo'            => ['label' => 'Echocardiogram (heart scan)', 'tip' => 'If your heart team has asked for a repeat scan.'],
        ],
    ],
    'quit' => [
        'title' => 'Stopping smoking and alcohol', 'short' => 'Quitting', 'icon' => '&#x1F6AD;', 'default' => false, 'appointment' => null,
        'intro' => 'Smoke-free days, money saved and health milestones; what is helping; a drinks diary in units against the 14-unit guideline.',
        'help'  => "Your local stop smoking service is free. If you drink heavily every day, don't stop suddenly: alcohol withdrawal can be dangerous, so talk to your GP first.",
        'presets' => [],
        'checks' => [
            'quit_service' => ['label' => 'Stop smoking service appointment', 'tip' => 'Free on the NHS, with nicotine replacement or stop smoking medicines. Search "stop smoking service" on nhs.uk.'],
            'nrt'          => ['label' => 'Nicotine patches', 'track' => 'stock', 'unit' => 'patches', 'low' => 7],
        ],
    ],
    'kidney' => [
        'title' => 'Kidney health (CKD)', 'short' => 'Kidneys', 'icon' => '&#x1FAD8;', 'default' => false, 'appointment' => 'blood_test',
        'intro' => 'eGFR and urine ACR with your CKD stage, potassium, medicine sick-day rules, painkillers to avoid, and dialysis sessions.',
        'help'  => 'Contact your GP, kidney unit or 111 if you are peeing much less than usual, are very swollen or breathless, or are being sick and can\'t keep fluids down.',
        'presets' => [
            'fistula'  => ['label' => 'Check your fistula', 'times' => ['08:00', '20:00'], 'tip' => 'Feel for the buzz (thrill). If it stops, call your dialysis unit straight away.'],
            'dialysis' => ['label' => 'Dialysis', 'times' => ['07:00'], 'days' => 1 | 4 | 16, 'tip' => 'Set the days and time of your sessions.'],
        ],
        'checks' => [
            'ckd_bloods' => ['label' => 'Kidney blood test (eGFR)', 'interval' => 365, 'results' => true, 'tip' => 'At least yearly with CKD; more often at lower stages. Add results under Blood tests to see the trend.'],
            'ckd_acr'    => ['label' => 'Urine ACR test', 'interval' => 365, 'results' => true, 'tip' => 'A urine sample checking for protein, ideally first thing in the morning.'],
            'ckd_review' => ['label' => 'Kidney review', 'interval' => 365, 'tip' => 'Blood pressure, medicines and test results, with your GP or kidney team.'],
        ],
    ],
    'cancer' => [
        'title' => 'Cancer treatment', 'short' => 'Cancer care', 'icon' => '&#x1F397;&#xFE0F;', 'default' => false, 'appointment' => null,
        'intro' => 'Your cycle and day, the 24-hour line, temperatures with the sepsis warning, side effects, line care and follow-up.',
        'help'  => 'Call your 24-hour line straight away if your temperature is 37.5°C or above, or below 36°C, or you feel unwell, shivery or flu-like.',
        'presets' => [
            'temperature' => ['label' => 'Check your temperature', 'times' => ['08:00', '20:00'], 'tip' => 'During chemotherapy, and whenever you feel unwell. Save it on the Cancer care page.'],
        ],
        'checks' => [
            'picc'        => ['label' => 'PICC line flush and dressing', 'interval' => 7, 'tip' => 'Usually weekly, by a nurse. Set it to what your team does.'],
            'port'        => ['label' => 'Port flush', 'interval' => 28, 'tip' => 'When it is not in use, ports are flushed every 4 to 12 weeks: set it to your team\'s schedule.'],
            'follow_up'   => ['label' => 'Follow-up appointment or scan', 'interval' => 91, 'tip' => 'Set it to your follow-up plan.'],
            'thermometer' => ['label' => 'Thermometer batteries', 'interval' => 365],
        ],
    ],
    'bowel' => [
        'title' => 'Bowel conditions and stoma care', 'short' => 'Bowel', 'icon' => '&#x1FA7A;', 'default' => false, 'appointment' => 'gp',
        'intro' => "For Crohn's, colitis, coeliac disease, IBS or a stoma: a bowel diary with flare signs, stoma output and supplies, and reviews.",
        'help'  => 'Go to A&E for heavy bleeding from your bottom, severe tummy pain with a fever, or a stoma that turns dark or stops working with pain or vomiting.',
        'presets' => [],
        'checks' => [
            'ibd_review'   => ['label' => 'IBD review', 'interval' => 365, 'tip' => 'At least yearly with your IBD team, more often during a flare.'],
            'calprotectin' => ['label' => 'Calprotectin (stool test)', 'results' => true, 'tip' => 'Measures inflammation in the gut. Often used to check for a flare.'],
            'colonoscopy'  => ['label' => 'Surveillance colonoscopy', 'tip' => 'Offered regularly if colitis or Crohn\'s has affected your large bowel for 8 years or more. Set the date you were told.'],
            'coeliac_review' => ['label' => 'Coeliac disease review', 'interval' => 365, 'tip' => 'Yearly: weight, symptoms, diet and blood tests.'],
            'stoma_bags'   => ['label' => 'Stoma bags', 'track' => 'stock', 'unit' => 'bags', 'low' => 15, 'tip' => 'Order about 10 days before you run out.'],
            'stoma_extras' => ['label' => 'Stoma accessories', 'track' => 'stock', 'unit' => 'items', 'low' => 2, 'tip' => 'Adhesive remover, barrier wipes, seals, flange extenders.'],
        ],
    ],
    'bone' => [
        'title' => 'Bone health', 'short' => 'Bones', 'icon' => '&#x1F9B4;', 'default' => false, 'appointment' => 'gp',
        'intro' => 'Osteoporosis treatment: how to take it, the 5-year review, denosumab on time, symptoms to report, and fracture risk.',
        'help'  => 'See your doctor about new thigh, hip or groin pain, or jaw pain, loose teeth or a mouth sore that won\'t heal, on bone treatment.',
        'presets' => [
            'alendronate' => ['label' => 'Weekly bone tablet', 'times' => ['07:00'], 'days' => 1, 'remind' => true, 'tip' => 'Empty stomach, full glass of tap water, stay upright, and wait 30 minutes before food, drink or other medicines.'],
            'calcium'     => ['label' => 'Calcium and vitamin D', 'times' => ['13:00'], 'tip' => 'At a different time from your bone tablet, as prescribed.'],
        ],
        'checks' => [
            'bone_review' => ['label' => 'Osteoporosis treatment review', 'interval' => 1826, 'tip' => 'At about 5 years on tablets (3 years for zoledronic acid): continue, take a break, or stop.'],
            'denosumab'   => ['label' => 'Denosumab (Prolia) injection', 'interval' => 182, 'tip' => "Every 6 months. Don't let it go more than 4 weeks late, and don't stop without a plan from your doctor."],
            'zoledronic'  => ['label' => 'Zoledronic acid infusion', 'interval' => 365],
            'dexa'        => ['label' => 'Bone density (DEXA) scan', 'tip' => 'If your doctor has asked for a repeat scan.'],
        ],
    ],
    'sexual_health' => [
        'title' => 'Sexual health', 'short' => 'Sexual health', 'icon' => '&#x1F48C;', 'default' => false, 'appointment' => null,
        'intro' => 'STI and HIV testing reminders, PrEP with its 3-monthly reviews, PEP, and vaccines. You can keep it private when you share your Pillbox.',
        'help'  => 'After possible exposure to HIV, PEP must start within 72 hours: go to a sexual health clinic, or A&E out of hours.',
        'presets' => [
            'prep' => ['label' => 'PrEP', 'times' => ['09:00'], 'remind' => true, 'tip' => 'Daily PrEP: about the same time every day.'],
        ],
        'checks' => [
            'sti_test'   => ['label' => 'STI test', 'interval' => 365, 'tip' => 'At least yearly with new partners; every 3 months with several or new partners often, or on PrEP.'],
            'hiv_test'   => ['label' => 'HIV test', 'interval' => 365, 'tip' => 'At least yearly if you could be at risk. Free postal kits are available in many areas.'],
            'prep_review' => ['label' => 'PrEP review', 'interval' => 91, 'tip' => 'An HIV test every 3 months on PrEP, with STI tests and kidney tests as your clinic advises.'],
            'prep_stock' => ['label' => 'PrEP tablets', 'track' => 'stock', 'unit' => 'tablets', 'low' => 14],
            'vaccine'    => ['label' => 'Sexual health vaccine', 'tip' => 'e.g. hepatitis A or B, HPV, mpox or 4CMenB. Rename it and set when the next dose is due.'],
        ],
    ],
    'later_life' => [
        'title' => 'Later life and planning ahead', 'short' => 'Later life', 'icon' => '&#x1F9D3;', 'default' => false, 'appointment' => 'gp',
        'intro' => 'Falls and what to do after one, medicines that make falls more likely, medication reviews, memory, ReSPECT, lasting power of attorney and advance decisions.',
        'help'  => 'Call 999 if someone has fallen and is badly hurt, can\'t get up, or has hit their head and takes a blood thinner.',
        'presets' => [],
        'checks' => [
            'med_review'  => ['label' => 'Medication review', 'interval' => 365, 'tip' => 'Yearly with your GP or practice pharmacist, especially if you take several medicines. Take them, or a list, with you.'],
            'falls_check' => ['label' => 'Falls assessment', 'tip' => 'Ask your GP after 2 or more falls in a year, a fall with an injury, or if you are unsteady.'],
            'respect'     => ['label' => 'ReSPECT form reviewed', 'interval' => 365, 'tip' => 'Look at it with your GP if your health or wishes change.'],
            'lpa'         => ['label' => 'Lasting power of attorney registered', 'tip' => 'Health and welfare, and property and finance: register them with the Office of the Public Guardian.'],
            'home_safety' => ['label' => 'Home safety check', 'interval' => 365, 'tip' => 'Lighting, rugs, rails, stairs, smoke alarms. Your council or fire service may do one for free.'],
            'alarm_test'  => ['label' => 'Test personal alarm', 'interval' => 30],
        ],
    ],
    'parkinsons' => [
        'title' => "Parkinson's", 'short' => "Parkinson's", 'icon' => '&#x23F1;&#xFE0F;', 'default' => false, 'appointment' => 'specialist',
        'intro' => "Time-critical medicines with a reminder if a dose is 30 minutes late, an on/off and dyskinesia diary, medicines to avoid, and a hospital medicines list.",
        'help'  => "Parkinson's medicines must be taken on time, in hospital too. Never stop levodopa suddenly. Call 999 for a fall with a head injury or sudden confusion.",
        'presets' => [],
        'checks' => [
            'pd_review'  => ['label' => "Parkinson's review", 'interval' => 182, 'tip' => 'With your specialist or Parkinson\'s nurse, at least every 6 to 12 months. Take your on/off diary.'],
            'pd_card'    => ['label' => "Parkinson's medicines card", 'interval' => 365, 'tip' => "Carry a card listing your medicines and times (Parkinson's UK has one). Check it is up to date."],
            'pd_therapy' => ['label' => 'Physio, speech or OT review', 'interval' => 365],
        ],
    ],
    'transplant' => [
        'title' => 'Transplant and anti-rejection medicines', 'short' => 'Transplant', 'icon' => '&#x1F381;', 'default' => false, 'appointment' => 'specialist',
        'intro' => 'Tacrolimus and ciclosporin levels, same brand every time, rejection and infection signs, no live vaccines, skin checks and your 24-hour number.',
        'help'  => 'Call your transplant unit the same day for a temperature of 38°C or above, pain over the transplant, peeing less, or not keeping your tablets down.',
        'presets' => [],
        'checks' => [
            'tx_level'  => ['label' => 'Tacrolimus or ciclosporin level', 'interval' => 91, 'results' => true, 'tip' => 'A trough level: take your dose after the blood test. Often weekly at first, then every few months.'],
            'tx_clinic' => ['label' => 'Transplant clinic', 'interval' => 91, 'tip' => 'Set it to your clinic\'s plan.'],
            'tx_skin'   => ['label' => 'Skin check', 'interval' => 365, 'tip' => 'Yearly: anti-rejection medicines raise the risk of skin cancer.'],
        ],
    ],
    'arthritis' => [
        'title' => 'Rheumatoid and inflammatory arthritis', 'short' => 'Arthritis', 'icon' => '&#x1F9B5;', 'default' => false, 'appointment' => 'specialist',
        'intro' => 'Methotrexate once a week with folic acid on another day, DMARD blood monitoring, a joints diary with tender and swollen counts, and biologic timing.',
        'help'  => 'On methotrexate or other DMARDs, contact your GP or advice line the same day for a fever, sore throat, mouth ulcers or unexplained bruising.',
        'presets' => [
            'mtx' => ['label' => 'Methotrexate (once a week)', 'times' => ['09:00'], 'days' => 1, 'remind' => true, 'tip' => 'The same day every week. Folic acid usually on a different day.'],
        ],
        'checks' => [
            'dmard_bloods' => ['label' => 'DMARD monitoring bloods', 'interval' => 84, 'results' => true, 'tip' => 'Blood count, liver and kidney tests: every 2 weeks at first, monthly for 3 months, then every 3 months once stable.'],
            'ra_review'    => ['label' => 'Rheumatology review', 'interval' => 365],
            'hcq_eyes'     => ['label' => 'Hydroxychloroquine eye scan', 'interval' => 365, 'tip' => 'Yearly after 5 years on it (sooner with other risks).'],
            'biologic'     => ['label' => 'Biologic injections', 'track' => 'stock', 'unit' => 'injections', 'low' => 2, 'tip' => 'Homecare deliveries: order in good time, and keep them in the fridge.'],
        ],
    ],
    'hiv' => [
        'title' => 'HIV', 'short' => 'HIV', 'icon' => '&#x1F397;', 'default' => false, 'appointment' => 'specialist', 'hide_by_default' => true,
        'intro' => 'Treatment taken, viral load and CD4, interactions with other medicines, clinic and injection dates. Kept private when you share, unless you choose otherwise.',
        'help'  => 'If you miss doses, run out, or are being sick and can\'t keep tablets down, call your HIV clinic.',
        'presets' => [],
        'checks' => [
            'hiv_bloods'    => ['label' => 'Viral load blood test', 'interval' => 182, 'results' => true, 'tip' => 'Every 6 to 12 months once stable, as your clinic advises.'],
            'hiv_clinic'    => ['label' => 'HIV clinic review', 'interval' => 365],
            'hiv_injection' => ['label' => 'Long-acting injection', 'interval' => 56, 'tip' => 'Every 2 months: within 7 days either side of the due date.'],
            'art_stock'     => ['label' => 'HIV medicines', 'track' => 'stock', 'unit' => 'tablets', 'low' => 14],
        ],
    ],
    'sickle_cell' => [
        'title' => 'Sickle cell', 'short' => 'Sickle cell', 'icon' => '&#x1F534;', 'default' => false, 'appointment' => 'specialist',
        'intro' => 'A pain diary, keeping warm and drinking enough, fever and chest warnings, hydroxycarbamide monitoring and a crisis care plan for A&E.',
        'help'  => 'Go to A&E for chest pain or breathlessness, a temperature of 38°C or above, signs of a stroke, an erection lasting over 2 hours, or pain you can\'t control.',
        'presets' => [
            'fluids'    => ['label' => 'Drink a glass of water', 'times' => ['10:00', '13:00', '16:00', '19:00'], 'tip' => 'About 2 to 3 litres a day for adults, more in hot weather.'],
            'penicillin' => ['label' => 'Penicillin', 'times' => ['08:00', '20:00'], 'remind' => true, 'tip' => 'Daily, to prevent infection, if prescribed.'],
        ],
        'checks' => [
            'scd_review' => ['label' => 'Sickle cell annual review', 'interval' => 365],
            'scd_bloods' => ['label' => 'Hydroxycarbamide blood count', 'interval' => 84, 'results' => true, 'tip' => 'Every 2 to 3 months once stable.'],
            'scd_eyes'   => ['label' => 'Eye check (retinopathy)', 'interval' => 365],
            'tcd'        => ['label' => 'Transcranial doppler scan (children)', 'interval' => 365],
        ],
    ],
    'ms' => [
        'title' => 'Multiple sclerosis', 'short' => 'MS', 'icon' => '&#x1F9E0;', 'default' => false, 'appointment' => 'specialist',
        'intro' => 'A relapse diary, monitoring for your treatment (bloods, MRI, JCV), fatigue, bladder and mood.',
        'help'  => 'New or worse symptoms for over 24 hours, without an infection, may be a relapse: call your MS nurse. Call 999 for sudden weakness on one side.',
        'presets' => [],
        'checks' => [
            'ms_review' => ['label' => 'MS review', 'interval' => 365, 'tip' => 'At least yearly with your MS team.'],
            'ms_mri'    => ['label' => 'MRI scan', 'interval' => 365],
            'ms_bloods' => ['label' => 'Treatment monitoring bloods', 'interval' => 91, 'results' => true, 'tip' => 'Depends on your treatment: set it to what your team does.'],
            'jcv'       => ['label' => 'JCV antibody test', 'interval' => 182, 'tip' => 'On natalizumab (Tysabri).'],
        ],
    ],
    'stroke' => [
        'title' => 'Stroke recovery', 'short' => 'Stroke', 'icon' => '&#x1F9D7;', 'default' => false, 'appointment' => 'gp',
        'intro' => 'Preventing another stroke (blood pressure, statin, blood thinners), rehab goals and progress, FAST, and driving rules.',
        'help'  => 'Think FAST: face, arms, speech, time to call 999. Get help the same day even if symptoms go away.',
        'presets' => [
            'rehab' => ['label' => 'Rehab exercises', 'times' => ['10:00', '16:00'], 'tip' => 'The exercises your physio or therapist gave you.'],
        ],
        'checks' => [
            'stroke_review' => ['label' => 'Stroke review', 'interval' => 365, 'tip' => 'At 6 months and then yearly: blood pressure, medicines, mood and how you are managing.'],
            'stroke_bp'     => ['label' => 'Blood pressure check', 'interval' => 91],
            'stroke_lipids' => ['label' => 'Cholesterol test', 'interval' => 365, 'results' => true],
        ],
    ],
    'dementia' => [
        'title' => 'Dementia (for the person and their carers)', 'short' => 'Dementia', 'icon' => '&#x1FAF6;', 'default' => false, 'appointment' => 'gp',
        'intro' => 'Routines, an "about me" sheet, power of attorney and ReSPECT, a behaviour and sleep diary, delirium warning signs, and support for carers.',
        'help'  => 'Confusion that gets much worse over hours or days may be delirium: call the GP today or 111. If they go missing, call 999.',
        'presets' => [
            'meds'  => ['label' => 'Medicines', 'times' => ['08:00', '18:00'], 'remind' => true, 'tip' => 'At the same times every day.'],
            'drink' => ['label' => 'Offer a drink', 'times' => ['10:00', '14:00', '17:00'], 'tip' => 'Dehydration makes confusion worse.'],
        ],
        'checks' => [
            'dem_review'   => ['label' => 'Dementia review', 'interval' => 365, 'tip' => 'Yearly with the GP or memory service, with a medication review.'],
            'herbert'      => ['label' => 'Herbert Protocol form updated', 'interval' => 365, 'tip' => 'Update the photo and details yearly.'],
            'carer_assess' => ['label' => "Carer's assessment", 'tip' => 'From the council: free, and can lead to respite and support.'],
        ],
    ],
    'fatigue' => [
        'title' => 'ME/CFS and long COVID', 'short' => 'ME/CFS', 'icon' => '&#x1FAAB;', 'default' => false, 'appointment' => 'gp',
        'intro' => 'An energy envelope and daily diary, crashes (post-exertional malaise), heart rate against a pacing limit, and a yearly review.',
        'help'  => 'See your GP for new or worsening symptoms. Call 999 for chest pain or severe breathlessness.',
        'presets' => [
            'rest' => ['label' => 'Planned rest', 'times' => ['11:00', '15:00'], 'tip' => 'Rest before you need to, lying down with no screen if you can.'],
        ],
        'checks' => [
            'mecfs_review' => ['label' => 'ME/CFS or long COVID review', 'interval' => 365, 'tip' => 'At least yearly, sooner if things change.'],
        ],
    ],
    'pain' => [
        'title' => 'Chronic pain and fibromyalgia', 'short' => 'Pain', 'icon' => '&#x1F525;', 'default' => false, 'appointment' => 'gp',
        'intro' => 'A pain diary by site with triggers, your pain plan and flare plan, and reviews of opioids, gabapentin and pregabalin.',
        'help'  => 'Call 999 or go to A&E for back pain with numbness around your bottom or genitals, or new problems with your bladder or bowels.',
        'presets' => [
            'stretch' => ['label' => 'Gentle movement', 'times' => ['10:00', '15:00'], 'tip' => 'A little, often: paced, not pushed.'],
        ],
        'checks' => [
            'pain_review' => ['label' => 'Pain medicines review', 'interval' => 91, 'tip' => 'Every 3 months on opioids, gabapentin or pregabalin: are they still helping enough?'],
            'pain_clinic' => ['label' => 'Pain clinic or programme'],
        ],
    ],
    'gout' => [
        'title' => 'Gout', 'short' => 'Gout', 'icon' => '&#x1F9CA;', 'default' => false, 'appointment' => 'blood_test',
        'intro' => 'A flare diary, urate against your target, allopurinol steps, flare treatment and anti-inflammatory warnings.',
        'help'  => 'A hot, swollen joint with a fever, or in a joint that has never had gout, needs seeing the same day.',
        'presets' => [],
        'checks' => [
            'urate'       => ['label' => 'Urate blood test', 'interval' => 28, 'results' => true, 'tip' => 'Every 4 weeks or so while the dose is being increased, then yearly once at target.'],
            'gout_review' => ['label' => 'Gout review', 'interval' => 365],
            'flare_pack'  => ['label' => 'Flare medicine at home', 'track' => 'expiry', 'tip' => 'Keep your flare treatment at home, so you can start it straight away.'],
        ],
    ],
    'endo_pcos' => [
        'title' => 'Endometriosis and PCOS', 'short' => 'Endo and PCOS', 'icon' => '&#x1F33A;', 'default' => false, 'appointment' => 'gp', 'needs' => 'ovaries',
        'intro' => 'Symptoms by cycle day (from your period tracking), treatments, and notes for trying for a baby.',
        'help'  => 'Go to A&E for sudden severe pelvic pain, especially with a fever or fainting, or very heavy bleeding.',
        'presets' => [],
        'checks' => [
            'gyn_review' => ['label' => 'Gynaecology review', 'interval' => 365],
            'pcos_bp'    => ['label' => 'Blood pressure (PCOS)', 'interval' => 365],
            'pcos_hba1c' => ['label' => 'Diabetes test (PCOS)', 'interval' => 1095, 'results' => true, 'tip' => 'HbA1c or a glucose tolerance test every 1 to 3 years.'],
        ],
    ],
    'fertility' => [
        'title' => 'Fertility treatment (IVF and IUI)', 'short' => 'Fertility', 'icon' => '&#x1F95A;', 'default' => false, 'appointment' => 'specialist', 'hide_by_default' => true,
        'intro' => 'A cycle calendar, injections with site rotation, scans, egg collection and transfer, the two-week wait and OHSS warnings. Kept private when you share, unless you choose otherwise.',
        'help'  => 'Call your clinic for tummy swelling or pain, sickness, breathlessness or peeing less after egg collection (OHSS).',
        'presets' => [
            'injection' => ['label' => 'Fertility injection', 'times' => ['19:00'], 'remind' => true, 'tip' => 'At the time the clinic gives you. Trigger injections must be at the exact time.'],
            'folic'     => ['label' => 'Folic acid', 'times' => ['08:00'], 'tip' => '400 micrograms a day, or 5 mg if advised.'],
        ],
        'checks' => [
            'ivf_meds' => ['label' => 'Fertility medicines delivered', 'tip' => 'Check the delivery against your prescription, and the fridge ones go straight in the fridge.'],
            'sharps'   => ['label' => 'Sharps bin', 'interval' => 90],
        ],
    ],
    'prostate' => [
        'title' => "Prostate and men's health", 'short' => 'Prostate', 'icon' => '&#x1F6B9;', 'default' => false, 'appointment' => 'gp', 'needs' => 'prostate',
        'intro' => 'PSA over time, the IPSS symptom score, and warnings for prostate medicines (dizziness, PSA halved, cataract surgery).',
        'help'  => "Go to A&E if you can't pee at all. See your GP about blood in your pee.",
        'presets' => [],
        'checks' => [
            'psa'          => ['label' => 'PSA test', 'interval' => 182, 'results' => true, 'tip' => 'As often as your GP or urology team advises.'],
            'urology'      => ['label' => 'Urology review', 'interval' => 365],
            'bone_density' => ['label' => 'Bone density scan', 'tip' => 'On hormone therapy for prostate cancer.'],
        ],
    ],
    'liver' => [
        'title' => 'Liver disease and hepatitis', 'short' => 'Liver', 'icon' => '&#x1F7E4;', 'default' => false, 'appointment' => 'blood_test',
        'intro' => 'Liver tests, fibroscans, 6-monthly scans with cirrhosis, alcohol from your drinks diary, paracetamol limits, and the warning signs of bleeding and confusion.',
        'help'  => 'Call 999 for vomiting blood, black tarry poo, or confusion with drowsiness.',
        'presets' => [],
        'checks' => [
            'lfts'       => ['label' => 'Liver blood tests', 'interval' => 182, 'results' => true],
            'fibroscan'  => ['label' => 'Fibroscan', 'interval' => 1095, 'tip' => 'Often every 3 years with fatty liver, more often with scarring.'],
            'hcc_scan'   => ['label' => 'Liver ultrasound (cirrhosis)', 'interval' => 182, 'tip' => 'Every 6 months with cirrhosis, to find liver cancer early.'],
            'endoscopy'  => ['label' => 'Endoscopy for varices', 'tip' => 'As your liver team advises.'],
        ],
    ],
    'bladder' => [
        'title' => 'Bladder and continence', 'short' => 'Bladder', 'icon' => '&#x1F6BD;', 'default' => false, 'appointment' => 'nurse',
        'intro' => 'A 3-day bladder diary, pelvic floor exercises, catheter care and supplies, and water infection signs.',
        'help'  => 'Go to A&E if you can\'t pee at all. Call 111 for a fever with back pain or new confusion. With a catheter: call if it stops draining.',
        'presets' => [
            'pelvic_floor' => ['label' => 'Pelvic floor exercises', 'times' => ['08:00', '13:00', '20:00'], 'tip' => '8 long squeezes (up to 10 seconds) and 8 quick ones, 3 times a day, for at least 3 months.'],
        ],
        'checks' => [
            'catheter_change' => ['label' => 'Catheter change', 'interval' => 84, 'tip' => 'Set it to how often yours is changed.'],
            'catheters'       => ['label' => 'Catheters', 'track' => 'stock', 'unit' => 'catheters', 'low' => 10],
            'pads'            => ['label' => 'Pads or products', 'track' => 'stock', 'unit' => 'pads', 'low' => 20],
            'continence_review' => ['label' => 'Continence review', 'interval' => 365],
        ],
    ],
    'lymphoedema' => [
        'title' => 'Lymphoedema', 'short' => 'Lymphoedema', 'icon' => '&#x1F9E6;', 'default' => false, 'appointment' => 'specialist',
        'intro' => 'Limb measurements, compression garment replacement, daily skin care, and cellulitis with your emergency antibiotics.',
        'help'  => 'If the area becomes red, hot, painful or more swollen, or you feel feverish, it may be cellulitis: start your emergency antibiotics or see a GP today.',
        'presets' => [
            'skin' => ['label' => 'Moisturise and check skin', 'times' => ['21:00'], 'tip' => 'Look for cuts, cracks and signs of infection.'],
        ],
        'checks' => [
            'garment'      => ['label' => 'New compression garments', 'interval' => 182, 'tip' => 'Every 3 to 6 months, or sooner if they are loose or worn.'],
            'lymph_review' => ['label' => 'Lymphoedema clinic review', 'interval' => 365],
            'rescue_abx'   => ['label' => 'Emergency antibiotics at home', 'track' => 'expiry'],
        ],
    ],
    'surgery' => [
        'title' => 'Surgery and recovery', 'short' => 'Surgery', 'icon' => '&#x1FA7B;', 'default' => false, 'appointment' => 'hospital',
        'intro' => 'A pre-op checklist (fasting, medicines that may need stopping), wound checks, a recovery diary, your fit note end and follow-up.',
        'help'  => 'After an operation: contact your ward, GP or 111 for a red, hot or leaking wound, or a temperature of 38°C or above. Call 999 for chest pain or sudden breathlessness.',
        'presets' => [
            'walk' => ['label' => 'Short walk', 'times' => ['10:00', '14:00', '18:00'], 'tip' => 'A little more each day: it helps prevent clots and chest infections.'],
        ],
        'checks' => [
            'preop'     => ['label' => 'Pre-op assessment'],
            'fit_note'  => ['label' => 'Fit note ends', 'tip' => 'Set the end date, so you can ask for another in time.'],
            'stitches'  => ['label' => 'Stitches or clips out'],
            'follow_up' => ['label' => 'Follow-up appointment'],
        ],
    ],
    'travel_health' => [
        'title' => 'Travel health', 'short' => 'Travel health', 'icon' => '&#x2708;&#xFE0F;', 'default' => false, 'appointment' => 'pharmacy',
        'intro' => 'For each trip in travel mode: vaccines, malaria tablets with their dates, letters for controlled drugs, insurance and your GHIC.',
        'help'  => 'A fever during or after visiting a malaria area needs a malaria test the same day.',
        'presets' => [],
        'checks' => [
            'ghic'        => ['label' => 'GHIC or EHIC', 'track' => 'expiry', 'tip' => 'Free from nhs.uk. Beware websites that charge.'],
            'insurance'   => ['label' => 'Travel insurance renewal', 'interval' => 365],
            'travel_jabs' => ['label' => 'Travel clinic appointment', 'tip' => 'Ideally 6 to 8 weeks before you go.'],
        ],
    ],
    'child' => [
        'title' => 'Caring for a child', 'short' => 'Children', 'icon' => '&#x1F9F8;', 'default' => false, 'appointment' => 'gp',
        'intro' => 'Each child\'s immunisations from their date of birth, growth, a temperature and medicine diary with paracetamol and ibuprofen dose counts, and school health plans.',
        'help'  => 'Call 999 if a child is struggling to breathe, floppy, hard to wake, having a fit, or has a rash that doesn\'t fade under a glass.',
        'presets' => [],
        'checks' => [
            'school_plan' => ['label' => 'School health plan reviewed', 'interval' => 365, 'tip' => 'Each school year: asthma, allergy, epilepsy or diabetes plans.'],
            'school_meds' => ['label' => 'Medicines kept at school', 'track' => 'expiry', 'tip' => 'Inhalers, adrenaline pens and others: check the dates.'],
            'child_flu'   => ['label' => 'Children\'s flu vaccine', 'interval' => 365, 'tip' => 'A nasal spray each autumn, from age 2 to Year 11.'],
            'dental'      => ['label' => 'Child dental check-up', 'interval' => 182],
        ],
    ],
    'neuro' => [
        'title' => 'ADHD and autism', 'short' => 'ADHD and autism', 'icon' => '&#x1F9E9;', 'default' => false, 'appointment' => 'mental_health',
        'intro' => 'No diagnosis needed. Waiting lists, assessment prep, a communication passport, medication reviews, and energy and sensory notes if you want them.',
        'help'  => 'If you are struggling, your GP can help, and you can ask for reasonable adjustments to how services contact and see you.',
        'presets' => [],
        'checks' => [
            'stim_bp'     => ['label' => 'Blood pressure and pulse check', 'interval' => 182, 'tip' => 'NICE recommends checking these regularly on ADHD stimulants (about every 6 months, and after a dose change). Log them in Readings.'],
            'stim_weight' => ['label' => 'Weight check', 'interval' => 182, 'tip' => 'Stimulants can reduce appetite: weight is usually checked every 6 months.'],
            'adhd_review' => ['label' => 'ADHD medication review', 'interval' => 365, 'tip' => 'At least once a year, with your specialist or GP. Take your effects log.'],
            'shared_care' => ['label' => 'Shared care agreement renewal', 'track' => 'expiry', 'tip' => 'If your GP prescribes under shared care with a specialist service.'],
        ],
    ],
    'gender' => [
        'title' => 'Gender-affirming care', 'short' => 'Affirming care', 'icon' => '&#x1F98B;', 'default' => false, 'appointment' => null,
        'page' => 'gender.php', 'private' => true, // its own page: encrypted, with its own PIN, never shared
        'intro' => 'Your care pathway (GIC waiting list, shared care, prescriber), fertility, a changes journal and progress photos. Private and encrypted.',
        'help'  => 'Your gender identity clinic or GP can help with any worries about your treatment.',
        'presets' => [],
        'checks' => [],
    ],
    'hearing' => [
        'title' => 'Hearing', 'short' => 'Hearing', 'icon' => '&#x1F442;', 'default' => true, 'appointment' => 'hearing',
        'intro' => 'Have your hearing tested every few years, and more often if you are around loud noise.',
        'help'  => 'Get urgent help from NHS 111 for sudden hearing loss in one or both ears.',
        'presets' => [
            'aids_clean'  => ['label' => 'Clean hearing aids', 'times' => ['22:00'], 'tip' => 'Wipe them with a dry cloth and clear the openings with the brush or wax pick.'],
            'batteries'   => ['label' => 'Change hearing aid batteries', 'times' => ['08:00'], 'every' => 7, 'tip' => 'Change how often to match how long yours last.'],
            'charge'      => ['label' => 'Put hearing aids on charge', 'times' => ['22:00'], 'tip' => 'For rechargeable aids: in the charger overnight.'],
            'ear_protect' => ['label' => 'Ear protection', 'times' => ['08:00'], 'tip' => 'Earplugs or defenders for loud work, concerts or power tools.'],
        ],
        'checks' => [
            'hearing_test' => ['label' => 'Hearing test', 'interval' => 1095, 'tip' => 'Every few years; every year if you work around loud noise.'],
            'aid_service'  => ['label' => 'Hearing aid service', 'interval' => 365, 'tip' => 'New tubes, filters and a check of the settings.'],
            'domes'        => ['label' => 'Change domes', 'interval' => 61, 'tip' => 'The soft tips: usually every 1 to 3 months, or when they go stiff or discoloured.'],
            'wax_filters'  => ['label' => 'Change wax filters', 'interval' => 30, 'tip' => 'Monthly, or when the sound goes quiet or muffled.'],
            'audiology'    => ['label' => 'Audiology review', 'interval' => 1095, 'tip' => 'A reassessment of your hearing and aids, usually every few years. Ask sooner if your hearing changes.'],
        ],
    ],
    'skin' => [
        'title' => 'Skin and wound care', 'short' => 'Skin', 'icon' => '&#x1F9F4;', 'default' => true, 'appointment' => null,
        'intro' => 'Check your skin and moles once a month, and see a GP about any changes. A yearly check is a good idea if you are at higher risk: '
                 . 'lots of moles, fair skin that burns easily, past skin cancer or a family history of it.',
        'help'  => 'See a GP about a mole that changes size, shape or colour, has uneven edges, bleeds or itches, or a sore that does not heal.',
        'presets' => [
            'mole_check' => ['label' => 'Skin and mole check', 'times' => ['09:00'], 'every' => 30, 'remind' => true, 'tip' => 'ABCDE: Asymmetry, Border, Colour, Diameter (over 6mm), Evolving. Ask someone to check your back.'],
            'sunscreen'  => ['label' => 'Sunscreen', 'times' => ['08:00'], 'tip' => 'SPF 30 or more and 4 or 5 stars, on sunny days and in summer.'],
            'moisturise' => ['label' => 'Moisturise', 'times' => ['21:00'], 'tip' => 'For dry skin or eczema, use emollients as often as you need.'],
        ],
        'checks' => [
            'skin_check' => ['label' => 'Skin check (GP or dermatologist)', 'interval' => 365, 'tip' => 'Yearly if you are at higher risk, or as your doctor advises.'],
            'dressings'  => ['label' => 'Dressings', 'track' => 'stock', 'unit' => 'dressings', 'low' => 5, 'tip' => 'Restock before you run out: ask your GP surgery or nurse for a repeat if they are prescribed.'],
            'sunscreen'  => ['label' => 'Sunscreen (once opened)', 'track' => 'expiry', 'interval' => 365, 'tip' => 'Most last about 12 months once opened: look for the open-jar symbol, e.g. 12M.'],
            'emollient'  => ['label' => 'Emollient', 'track' => 'stock', 'unit' => 'tubs or tubes', 'low' => 1, 'tip' => 'Keep a spare. Check the use-by after opening on pump dispensers.'],
        ],
    ],
    'mobility' => [
        'title' => 'Mobility and supports', 'short' => 'Mobility', 'icon' => '&#x1F9AF;', 'default' => false, 'appointment' => 'physio',
        'intro' => 'Braces, supports, compression stockings, walking aids and insoles all wear out, often before you notice.',
        'help'  => 'Ask your GP, physio or orthotics service if a support stops fitting, rubs, or your needs change.',
        'presets' => [
            'stockings_on' => ['label' => 'Compression stockings on', 'times' => ['08:00'], 'tip' => 'Put them on first thing, before your legs swell.'],
            'stockings_wash' => ['label' => 'Wash compression stockings', 'times' => ['20:00'], 'every' => 2, 'tip' => 'Hand-warm wash and dry flat, away from direct heat.'],
        ],
        'checks' => [
            'stockings' => ['label' => 'Compression stockings replacement', 'interval' => 91, 'tip' => 'Usually every 3 to 6 months, as they lose their compression.'],
            'brace'     => ['label' => 'Brace or support replacement', 'interval' => 182, 'tip' => 'Roughly every 3 to 6 months with daily use, or when the straps or padding wear.'],
            'ferrules'  => ['label' => 'Walking aid ferrules and tips', 'interval' => 91, 'tip' => 'Check the rubber tips: replace when the tread is worn smooth or the metal shows through.'],
            'orthotics' => ['label' => 'Orthotics or insoles', 'interval' => 365, 'tip' => 'Often replaced yearly, or when they flatten, crack or start to hurt.'],
            'wheelchair' => ['label' => 'Wheelchair or scooter service', 'interval' => 365],
        ],
    ],
    'emergency' => [
        'title' => 'Emergency and first aid', 'short' => 'First aid', 'icon' => '&#x26D1;&#xFE0F;', 'default' => true, 'appointment' => null,
        'intro' => 'Emergency medicines that must be in date, a first aid kit that is actually stocked, and home safety checks.',
        'help'  => 'In an emergency call 999. After using adrenaline (an auto-injector or nasal spray), always call 999 and say "anaphylaxis", even if you feel better.',
        'presets' => [],
        'checks' => [
            'adrenaline' => ['label' => 'Adrenaline auto-injector expiry', 'track' => 'expiry',
                'tip' => "Carry two. Register them with the manufacturer's expiry alert service as well, if there is one."],
            'adrenaline2' => ['label' => 'Second adrenaline auto-injector expiry', 'track' => 'expiry'],
            'first_aid'  => ['label' => 'First aid kit', 'track' => 'kit', 'interval' => 182,
                'tip' => 'Check it every 6 months: restock what has been used and replace anything out of date.',
                'items' => "Plasters\nSterile dressings\nBandages\nMedical tape\nDisposable gloves\nScissors\nTweezers\nAlcohol-free cleansing wipes\nThermometer\nPainkillers | \nAntihistamine | \nAntiseptic cream | \nEyewash | "],
            'meds_bag'   => ['label' => 'Emergency meds bag', 'track' => 'kit', 'interval' => 91,
                'tip' => 'For travel or work. Check it before trips, and every few months.',
                'items' => "Reliever inhaler | \nAdrenaline auto-injectors (2) | \nAntihistamine | \nGlucose tablets | \nSpare doses of regular medicines | \nMedication list\nEmergency contact card"],
            'smoke'      => ['label' => 'Test smoke alarms', 'interval' => 30, 'tip' => 'Press the test button monthly. Replace the alarm itself about every 10 years.'],
            'co_alarm'   => ['label' => 'Test carbon monoxide alarm', 'interval' => 30],
            'extinguisher' => ['label' => 'Fire extinguisher check', 'interval' => 365, 'tip' => 'Check the gauge is in the green and it is not damaged. Fire blankets too.'],
        ],
    ],
    'sharps' => [
        'title' => 'Sharps and disposal', 'short' => 'Sharps', 'icon' => '&#x1F5D1;&#xFE0F;', 'default' => false, 'appointment' => null,
        'intro' => 'Keep track of your sharps bin, collections and medicines to take back to a pharmacy.',
        'help'  => 'Never put needles or sharps bins in household waste. Your council or pharmacy can tell you how collections work where you live.',
        'presets' => [],
        'checks' => [
            'sharps_bin' => ['label' => 'Sharps bin', 'track' => 'level', 'tip' => 'Close and lock it at the fill line, then arrange collection. Note how collection works in the notes.'],
            'collection' => ['label' => 'Sharps collection', 'interval' => 28, 'tip' => 'If you have a regular collection, set how often.'],
            'returns'    => ['label' => 'Take unused medicines to a pharmacy', 'interval' => 182,
                'tip' => "Out-of-date or unused medicines: any pharmacy will take them back. Don't put them in the bin or down the toilet."],
        ],
    ],
    'screening' => [
        'title' => 'Screening', 'short' => 'Screening', 'icon' => '&#x1F50E;', 'default' => true, 'appointment' => null,
        'intro' => 'NHS screening programmes, with the next due date worked out from your date of birth and when you were last screened.',
        'help'  => "Don't wait for screening if you have symptoms: see a GP. Intervals are for England; Scotland, Wales and Northern Ireland differ slightly.",
        'presets' => [
            'breast_self_check' => ['label' => 'Breast self-check (CoppaFeel)', 'times' => ['09:00'], 'every' => 30, 'remind' => true,
                'tip' => 'Touch, Look, Check, once a month: get to know what is normal for you. coppafeel.org has a how-to guide. '
                       . 'NHS breast screening is separate and starts at 50: see your screening check below.'],
            'testicular_check' => ['label' => 'Testicular self-check (Movember)', 'times' => ['09:00'], 'every' => 30, 'remind' => true,
                'tip' => "A monthly feel for lumps or changes, ideally after a warm shower. See Movember's \"It's in the Bag\" guide for how."],
        ],
        'checks' => [], // generated from the profile: see SCREENING_PROGRAMMES
    ],
    // Mind's habits and routines: run by the same code, but shown in the Mind tab, not Care.
    'mind' => [
        'title' => 'Habits & routines', 'short' => 'Habits', 'icon' => '&#x1F331;', 'default' => false, 'hidden' => true, 'appointment' => 'mental_health',
        'intro' => 'Small, regular routines can make the days feel steadier. Start with one or two.',
        'help'  => 'If you are struggling to keep up with the basics, that is worth mentioning to your GP or care team.',
        'presets' => [
            'morning'  => ['label' => 'Morning routine', 'times' => ['08:00'], 'tip' => 'e.g. get up, open the curtains, wash, get dressed, breakfast.'],
            'evening'  => ['label' => 'Evening wind-down', 'times' => ['21:30'], 'tip' => 'Lights down, something calm, same time each night.'],
            'screens'  => ['label' => 'Phone away', 'times' => ['22:00'], 'remind' => true, 'tip' => 'A screen-time limit: phone out of the bedroom, or on charge in another room.'],
            'outside'  => ['label' => 'Get outside', 'times' => ['12:00'], 'amount' => '15 minutes', 'tip' => 'Daylight helps mood and sleep.'],
            'meals'    => ['label' => 'Proper meal', 'times' => ['13:00', '18:30'], 'tip' => 'Even something small and simple counts.'],
            'journal'  => ['label' => 'Journal or check in', 'times' => ['20:30'], 'amount' => '5 minutes', 'tip' => 'Write a few lines, or do a quick check-in.'],
        ],
        'checks' => [
            'mh_review' => ['label' => 'Mental health medication review', 'interval' => 182, 'tip' => 'Change how often to match what your GP or psychiatrist says.'],
        ],
    ],
    'vaccinations' => [
        'title' => 'Vaccinations', 'short' => 'Vaccines', 'icon' => '&#x1F489;', 'default' => true, 'appointment' => 'vaccination',
        'intro' => 'Seasonal jabs, boosters and travel vaccinations, with when each is next due.',
        'help'  => 'Your GP surgery or pharmacy can tell you which vaccines you are eligible for. For travel, ask 8 weeks before you go.',
        'presets' => [],
        'checks' => [
            'flu'     => ['label' => 'Flu jab', 'rule' => 'autumn', 'tip' => 'Every autumn from 1 October, if you are eligible (e.g. 65 or over, or with some long-term conditions). From 1 September if you are pregnant.'],
            'covid'   => ['label' => 'COVID-19 booster', 'rule' => 'autumn',
                'tip' => 'Each autumn (from 1 October) and spring, if you are 75 or over, live in a care home for older adults, or have a weakened immune system.'],
            'shingles' => ['label' => 'Shingles vaccine',
                'tip' => 'Two doses, 6 to 12 months apart. Offered when you turn 65, to everyone aged 70 to 79, and from 18 if you have a severely weakened immune system '
                       . '(doses 8 weeks to 6 months apart). Set the date of your second dose.'],
            'pneumococcal' => ['label' => 'Pneumococcal vaccine',
                'tip' => 'A one-off jab at 65, or earlier with some long-term conditions. A few people need a booster every 5 years: your GP will tell you.'],
            'rsv'     => ['label' => 'RSV vaccine',
                'tip' => 'A one-off jab from 75 (no upper age limit), and in care homes for older adults. Also from 65 with a weakened immune system or serious '
                       . 'long-term lung disease. Pregnant? See your pregnancy timeline.'],
            'tetanus' => ['label' => 'Tetanus', 'interval' => 3652, 'tip' => 'In the UK, 5 doses give lasting protection. A booster may be advised after some wounds, or for travel if your last was over 10 years ago.'],
            'travel'  => ['label' => 'Travel vaccination', 'tip' => 'e.g. hepatitis A booster or typhoid. Set the date it is due, and rename it.'],
        ],
    ],
];
const CARE_MAX_TIMES = 4;

function care_area(string $area): array
{
    return CARE_AREAS[$area] ?? CARE_AREAS['dental'];
}

/** @return string[] the Care areas this user has switched on, in display order */
function user_care_areas(array $user): array
{
    if ($user['care_areas'] === null) {
        return array_values(array_filter(array_keys(array_filter(CARE_AREAS, fn ($a) => $a['default'])), fn ($k) => share_area_allowed($k, $user)));
    }
    $chosen = explode(',', (string) $user['care_areas']);
    return array_values(array_filter(array_keys(CARE_AREAS), fn ($k) => empty(CARE_AREAS[$k]['hidden']) && in_array($k, $chosen, true) && share_area_allowed($k, $user)
        && care_area_fits($user, $k)));
}

/** Areas that depend on anatomy (Pregnancy needs a uterus) only fit if the body inventory allows them (or isn't filled in). */
function care_area_fits(array $user, string $key): bool
{
    $needs = CARE_AREAS[$key]['needs'] ?? null;
    return $needs === null || body_has($user, $needs) !== false;
}

/** The Care categories this person can switch on. */
function care_categories_for(array $user): array
{
    return array_filter(care_categories(), fn ($k) => care_area_fits($user, $k), ARRAY_FILTER_USE_KEY);
}

// The Care categories in groups, for choosing them (Account, first-time setup), each with the question first-time
// setup asks. Any not listed go under "Other".
const CARE_GROUPS = [
    'Everyday health' => ['Which everyday things would you like help keeping on top of?',
        ['dental', 'eyes', 'hearing', 'sleep', 'activity', 'feet', 'skin', 'mobility']],
    'Check-ups and practical things' => ['Would reminders for check-ups, prescriptions or emergencies help?',
        ['screening', 'vaccinations', 'bloods', 'prescriptions', 'privatehealth', 'emergency', 'sharps', 'travel_health']],
    'Sexual and reproductive health' => ['Anything to do with periods, pregnancy, fertility, sexual health or hormones?',
        ['womens', 'menopause', 'pregnancy', 'pathway', 'endo_pcos', 'fertility', 'sexual_health', 'prostate', 'gender']],
    'Heart, blood and hormones' => ['Do you have a heart, blood pressure, diabetes, thyroid or other hormone condition?',
        ['bp', 'heart', 'diabetes', 'thyroid', 'adrenal', 'glp1', 'sickle_cell']],
    'Brain, nerves and energy' => ['Do you live with a condition affecting the brain, nerves or energy?',
        ['neuro', 'migraine', 'epilepsy', 'parkinsons', 'ms', 'stroke', 'dementia', 'fatigue']],
    'Lungs, bones, joints and pain' => ['Do you have a breathing, allergy, bone, joint or pain condition?',
        ['respiratory', 'allergies', 'bone', 'arthritis', 'gout', 'pain']],
    'Kidneys, liver, gut and bladder' => ['Do you have a kidney, liver, bowel or bladder condition?',
        ['kidney', 'liver', 'bowel', 'bladder']],
    'Treatment and recovery' => ['Are you having treatment or recovering from something, or trying to stop smoking or drinking?',
        ['cancer', 'transplant', 'hiv', 'lymphoedema', 'surgery', 'quit']],
    'Life stages and caring' => ['Do you look after a child, or want to plan for later life?',
        ['child', 'later_life']],
];

/** The categories someone can switch on, grouped: [group => [question, [key => area]]], in CARE_GROUPS order. */
function care_categories_grouped(array $user): array
{
    $left = care_categories_for($user);
    $out = [];
    foreach (CARE_GROUPS as $group => [$question, $keys]) {
        foreach ($keys as $k) {
            if (isset($left[$k])) {
                $out[$group] ??= [$question, []];
                $out[$group][1][$k] = $left[$k];
                unset($left[$k]);
            }
        }
    }
    if ($left) {
        $out['Other'] = ['Anything else?', $left];
    }
    return $out;
}

/**
 * The tick boxes for choosing Care categories, in sections that fold. A section is open when something in it is on.
 * $ask: first-time setup, where each section is headed with its question instead of its name.
 */
function care_category_picker(array $user, array $chosen, bool $ask = false): void
{
    foreach (care_categories_grouped($user) as $group => [$question, $areas]):
        $on = count(array_intersect(array_keys($areas), $chosen)); ?>
    <details class="care-group"<?= $on ? ' open' : '' ?>>
        <summary class="care-group-head"><span><?= h($ask ? $question : $group) ?></span>
            <span class="muted small" data-group-count><?= $on ? $on . ' on' : ($ask ? 'Tap to choose' : count($areas) . ' categories') ?></span></summary>
        <div class="checks">
            <?php foreach ($areas as $key => $area): ?>
            <label class="check"><input type="checkbox" name="care_areas[]" value="<?= h($key) ?>"<?= checked(in_array($key, $chosen, true)) ?>> <?= $area['icon'] ?> <?= h($area['title']) ?></label>
            <?php endforeach; ?>
        </div>
    </details>
    <?php endforeach;
}

/** Areas whose routines and checks go on Today and in the calendar feed: Care categories, plus Mind's habits. */
function routine_areas(array $user): array
{
    return [...user_care_areas($user), ...(mind_enabled($user) ? ['mind'] : [])];
}

/** Care categories a user can switch on (not Mind's habits). */
function care_categories(): array
{
    return array_filter(CARE_AREAS, fn ($a) => empty($a['hidden']));
}

/** A routine preset with every field filled in. */
function care_preset(string $area, string $kind): ?array
{
    $p = CARE_AREAS[$area]['presets'][$kind] ?? null;
    return $p === null ? null : $p + ['every' => null, 'days' => EVERY_DAY, 'amount' => null, 'remind' => false];
}

/** A user's tasks, for one area or (null) all of them. */
function care_tasks(int $userId, ?string $area = null): array
{
    return $area === null
        ? q('SELECT * FROM care_tasks WHERE user_id = ? ORDER BY SUBSTRING(times, 1, 5), label', [$userId])->fetchAll()
        : q('SELECT * FROM care_tasks WHERE user_id = ? AND area = ? ORDER BY SUBSTRING(times, 1, 5), label', [$userId, $area])->fetchAll();
}

function find_care_task(int $id, int $userId): ?array
{
    return q('SELECT * FROM care_tasks WHERE id = ? AND user_id = ?', [$id, $userId])->fetch() ?: null;
}

/** @return string[] the task's times as 'HH:MM', in order */
function care_times(array $task): array
{
    return array_values(array_filter(explode(',', (string) $task['times'])));
}

function care_time_label(string $time): string
{
    $hour = (int) substr($time, 0, 2);
    return match (true) {
        $hour < 12 => 'Morning',
        $hour < 17 => 'Afternoon',
        default    => 'Evening',
    };
}

function care_repeat_label(array $task): string
{
    return $task['every_days'] ? ucfirst(care_every_label((int) $task['every_days'])) : days_label((int) $task['days_mask']);
}

/** "every 2 weeks", "every 3 months", "every 30 days" */
function care_every_label(int $n): string
{
    return match (true) {
        $n === 1 => 'every day',
        $n === 7 => 'every week',
        $n % 7 === 0 && $n <= 56 => 'every ' . ($n / 7) . ' weeks',
        $n === 91  => 'every 3 months',
        $n === 182 => 'every 6 months',
        $n === 365 => 'every year',
        default => "every $n days",
    };
}

/** Is the task due on this local date? */
function care_due(array $task, DateTimeImmutable $day): bool
{
    $ymd = $day->format('Y-m-d');
    if ($ymd < $task['starts_on']) {
        return false;
    }
    if ($task['every_days']) {
        return (new DateTimeImmutable($task['starts_on']))->diff(new DateTimeImmutable($ymd))->days % (int) $task['every_days'] === 0;
    }
    return ((int) $task['days_mask'] & weekday_bit($day)) !== 0;
}

/** For an every-N-days task: the next local date it's due, from $from on. */
function care_next_due(array $task, DateTimeImmutable $from): ?DateTimeImmutable
{
    for ($i = 0, $day = $from; $i < 400; $i++, $day = $day->modify('+1 day')) {
        if (care_due($task, $day)) {
            return $day;
        }
    }
    return null;
}

/**
 * Ticks between two local dates (inclusive).
 * @return array<string, array> keyed "task_id|Y-m-d|slot"
 */
function care_logs(int $userId, string $from, string $to): array
{
    $logs = [];
    foreach (q('SELECT * FROM care_logs WHERE user_id = ? AND log_date BETWEEN ? AND ?', [$userId, $from, $to]) as $log) {
        $logs[$log['task_id'] . '|' . $log['log_date'] . '|' . $log['slot']] = $log;
    }
    return $logs;
}

function care_done(array $logs, array $task, DateTimeImmutable $day, int $slot): bool
{
    return isset($logs[$task['id'] . '|' . $day->format('Y-m-d') . '|' . $slot]);
}

/** @return array{0: int, 1: int} [done, due] for one day */
function care_day_progress(array $tasks, array $logs, DateTimeImmutable $day): array
{
    $done = $due = 0;
    foreach ($tasks as $t) {
        if (!care_due($t, $day)) {
            continue;
        }
        foreach (array_keys(care_times($t)) as $slot) {
            $due++;
            $done += care_done($logs, $t, $day, $slot) ? 1 : 0;
        }
    }
    return [$done, $due];
}

/**
 * Days in a row with every task in $tasks done, counting today only once it's complete
 * (so the streak doesn't drop to zero first thing in the morning). Days with nothing
 * due are passed over.
 */
function care_streak(int $userId, array $tasks, DateTimeImmutable $today): int
{
    if (!$tasks) {
        return 0;
    }
    $firstDay = min(array_column($tasks, 'starts_on'));
    $from = max($today->modify('-365 days'), new DateTimeImmutable($firstDay, $today->getTimezone()));
    $logs = care_logs($userId, $from->format('Y-m-d'), $today->format('Y-m-d'));
    [$done, $due] = care_day_progress($tasks, $logs, $today);
    $streak = $due > 0 && $done === $due ? 1 : 0;
    for ($day = $today->modify('-1 day'); $day >= $from; $day = $day->modify('-1 day')) {
        [$done, $due] = care_day_progress($tasks, $logs, $day);
        if ($due === 0) {
            continue;
        }
        if ($done < $due) {
            break;
        }
        $streak++;
    }
    return $streak;
}

/**
 * Check a task form. @return array{0: array, 1: string[]} [values to store, errors]
 */
function care_task_from_post(string $area): array
{
    $errors = [];
    $label = trim(mb_substr(post('label'), 0, 100));
    if ($label === '') {
        $errors[] = 'Give the task a name.';
    }
    $times = [];
    $badTime = false;
    foreach ((array) ($_POST['times'] ?? []) as $t) {
        $t = trim((string) $t);
        if ($t === '') {
            continue;
        }
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d/', $t)) {
            $errors[] = 'Enter times like 08:00 or 21:30.';
            $badTime = true;
            break;
        }
        $times[] = substr($t, 0, 5);
    }
    $times = array_values(array_unique($times));
    sort($times);
    if (!$times && !$badTime) {
        $errors[] = 'Add at least one time of day.';
    }
    if (count($times) > CARE_MAX_TIMES) {
        $errors[] = 'Up to ' . CARE_MAX_TIMES . ' times a day.';
    }

    $mask = 0;
    $everyDays = null;
    $startsOn = local_today()->format('Y-m-d');
    if (post('repeat') === 'interval') {
        $everyDays = (int) post('every_days');
        if ($everyDays < 2 || $everyDays > 366) {
            $errors[] = 'Repeat every 2 to 366 days.';
        }
        $start = parse_date(post('starts_on'));
        if (!$start) {
            $errors[] = 'Enter the date to count from.';
        } else {
            $startsOn = $start->format('Y-m-d');
        }
        $mask = EVERY_DAY;
    } else {
        foreach ((array) ($_POST['days'] ?? []) as $bit) {
            $mask |= (int) $bit & EVERY_DAY;
        }
        if ($mask === 0) {
            $errors[] = 'Choose at least one day.';
        }
    }
    $kind = post('kind');
    return [[
        'area'       => $area,
        'kind'       => care_preset($area, $kind) ? $kind : 'other',
        'label'      => $label,
        'times'      => implode(',', $times),
        'days_mask'  => $mask,
        'every_days' => $everyDays,
        'starts_on'  => $startsOn,
        'amount'     => trim(mb_substr(post('amount'), 0, 60)) ?: null,
        'tip'        => trim(mb_substr(post('tip'), 0, 255)) ?: null,
        'remind'     => post('remind') === '1' ? 1 : 0,
    ], $errors];
}

/**
 * Calendar feed events for tasks with reminders on: one repeating event per time of
 * day, with an alarm when it starts. Times are "floating" (no time zone), so they
 * follow the phone's clock, which is what you want for bedtime when travelling.
 */
function care_ics_events(array $tasks, string $host): string
{
    $ics = '';
    $byday = [1 => 'MO', 2 => 'TU', 4 => 'WE', 8 => 'TH', 16 => 'FR', 32 => 'SA', 64 => 'SU'];
    foreach ($tasks as $t) {
        if (!$t['remind']) {
            continue;
        }
        $mask = (int) $t['days_mask'];
        $rule = match (true) {
            (bool) $t['every_days'] => 'FREQ=DAILY;INTERVAL=' . (int) $t['every_days'],
            $mask === EVERY_DAY     => 'FREQ=DAILY',
            default                 => 'FREQ=WEEKLY;BYDAY=' . implode(',', array_values(array_filter($byday, fn ($bit) => ($mask & $bit) !== 0, ARRAY_FILTER_USE_KEY))),
        };
        $area = care_area($t['area']);
        // Start on the first day it's actually due: calendars count DTSTART as an occurrence even if the rule doesn't match it.
        $first = care_next_due($t, new DateTimeImmutable($t['starts_on']));
        if (!$first) {
            continue;
        }
        foreach (care_times($t) as $slot => $time) {
            $ics .= ics_line('BEGIN:VEVENT')
                . ics_line('UID:care-' . $t['id'] . '-' . $slot . '@' . $host)
                . ics_line('DTSTAMP:' . ics_utc($t['created_at']))
                . ics_line('DTSTART:' . $first->format('Ymd') . 'T' . str_replace(':', '', $time) . '00')
                . ics_line('DURATION:PT5M')
                . ics_line('RRULE:' . $rule)
                . ics_line('SUMMARY:' . ics_text($t['label'] . ($t['amount'] ? ' (' . $t['amount'] . ')' : '')))
                . ($t['tip'] ? ics_line('DESCRIPTION:' . ics_text($t['tip'])) : '')
                . ics_line('CATEGORIES:' . ics_text($area['title']))
                . ics_line('TRANSP:TRANSPARENT')
                . ics_line('BEGIN:VALARM')
                . ics_line('ACTION:DISPLAY')
                . ics_line('DESCRIPTION:' . ics_text($t['label']))
                . ics_line('TRIGGER:PT0M')
                . ics_line('END:VALARM')
                . ics_line('END:VEVENT');
        }
    }
    return $ics;
}

/* ---------- Sleep log (stored as 'sleep' health readings, alongside Apple Health nights) ---------- */

const SLEEP_QUALITY = ['Slept well', 'OK', 'Restless', 'Woke often', 'Poor'];

/** 7.5 -> "7h 30m" */
function format_hours(float $hours): string
{
    $minutes = (int) round($hours * 60);
    return intdiv($minutes, 60) . 'h' . ($minutes % 60 ? ' ' . str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT) . 'm' : '');
}

/**
 * Check the sleep log form: the night's date, bed and wake times, and how it went.
 * @return array{0: ?array, 1: string[]} [reading to store, errors]
 */
function sleep_log_from_post(DateTimeImmutable $today): array
{
    $errors = [];
    $night = parse_date(post('night'));
    $bed = post('bed_time');
    $wake = post('wake_time');
    if (!$night || $night > $today) {
        $errors[] = 'Choose the night you are logging.';
    }
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d/', $bed) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d/', $wake)) {
        $errors[] = 'Enter when you went to bed and when you got up.';
    }
    if ($errors) {
        return [null, $errors];
    }
    // A bedtime before about 3pm is the early hours of the next day.
    $bedAt = new DateTimeImmutable($night->format('Y-m-d') . ' ' . substr($bed, 0, 5), $today->getTimezone());
    if ((int) substr($bed, 0, 2) < 15) {
        $bedAt = $bedAt->modify('+1 day');
    }
    $wakeAt = new DateTimeImmutable($bedAt->format('Y-m-d') . ' ' . substr($wake, 0, 5), $today->getTimezone());
    if ($wakeAt <= $bedAt) {
        $wakeAt = $wakeAt->modify('+1 day');
    }
    $hours = ($wakeAt->getTimestamp() - $bedAt->getTimestamp()) / 3600;
    $awake = post('awake_minutes') === '' ? 0 : (int) post('awake_minutes');
    if ($awake < 0 || $awake >= $hours * 60) {
        $errors[] = 'The time awake in the night must be less than the time in bed.';
    }
    if ($hours > 16) {
        $errors[] = 'That is more than 16 hours in bed. Check the times.';
    }
    if ($wakeAt->getTimestamp() > time() + 300) {
        $errors[] = 'The time you got up is in the future.';
    }
    $quality = in_array(post('quality'), SLEEP_QUALITY, true) ? post('quality') : null;
    $notes = trim('In bed ' . $bedAt->format('H:i') . ' to ' . $wakeAt->format('H:i')
        . ($awake ? ", about $awake min awake" : '') . '. ' . mb_substr(post('notes'), 0, 400));
    return [$errors ? null : [
        'hours'       => round($hours - $awake / 60, 2),
        'context'     => $quality,
        'notes'       => $notes,
        'recorded_at' => $wakeAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
    ], $errors];
}

/** Sleep readings (Pillbox and Apple Health) for nights ending on or after a local date, newest first. */
function sleep_nights(int $userId, DateTimeImmutable $fromDay): array
{
    return readings_q("SELECT * FROM health_readings WHERE user_id = ? AND metric = 'sleep' AND recorded_at >= ? ORDER BY recorded_at DESC",
        [$userId, $fromDay->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s')])->fetchAll();
}
