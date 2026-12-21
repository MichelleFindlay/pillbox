# Pillbox

<img src="public/assets/logo.svg" alt="Pillbox logo" width="96" align="right">

A medication and health tracker built with PHP and MySQL. It works in mobile and desktop browsers, and installs on
phones as an app.

**How to use it:** see the [documentation](docs/README.md), also in the app under **Docs** in the footer (and the
**?** next to headings).

*Pillbox is a record-keeping aid. It is not medical advice; always follow your prescriber's instructions.*

## Contents

| Using Pillbox | Setting it up | Running it |
|---|---|---|
| [At a glance](#at-a-glance) | [Requirements](#requirements) | [Version and updates](#version-and-updates) |
| [Medicines](#medicines) | [Installing on an Apache server](#installing-on-an-apache-server) | [Updating](#updating) |
| [Today](#today) | [Installing as an app](#installing-as-an-app-on-iphone-and-android) | [Email and scheduled tasks](#email-and-scheduled-tasks) |
| [Readings, history and reports](#readings-history-and-reports) | [Microsoft Entra ID](#microsoft-entra-id-single-sign-on) | [Push notifications](#push-notifications) |
| [Care categories](#care-categories) | [Other single sign-on (OIDC)](#other-single-sign-on-providers-openid-connect) | [Tests](#tests) |
| [What every Care category can have](#what-every-care-category-can-have) | [Signing in safely](#signing-in-safely) | [Releasing](#releasing) |
| [Mind](#mind) | [Letting people sign up](#letting-people-sign-up) | [Security notes](#security-notes) |
| [Appointments](#appointments-and-the-calendar-link) and [Travel mode](#travel-mode) | [NHS medicines dictionary (dm+d)](#nhs-medicines-dictionary-dmd-lookup) | [Project layout](#project-layout) |
| [Sharing with a carer](#sharing-with-a-carer-or-partner) | [Demo mode](#demo-mode) | [License](#license) |
| [Inclusive care and privacy](#inclusive-care-and-privacy) | [Tidy addresses](#tidy-addresses) | |
| [Accessibility](#accessibility) | [Terms and privacy](#terms-and-privacy) | |
| [Apple Health](#apple-health) and [other apps](#connecting-apps-and-devices) | | |
| [Moving your data](#moving-your-data) | | |

## At a glance

| Area | What it's for |
|---|---|
| **Today** | Every dose due today to tick off, what's running late, routines, checks coming up, appointments, and quick logging. |
| **Meds** | Your medicines, their dose times and amounts, supplies, repeats, dose changes and travel. |
| **Care** | 56 categories, from dental care to dementia, each switched on only if you want it (see [Care categories](#care-categories)). |
| **Mind** | Mood check-ins, the safety plan and crisis lines, questionnaires, journal and therapy notes. |
| **Readings** | Blood pressure, glucose, weight and more, typed in or brought in from Apple Health and other apps. |
| **History** | Each day's doses and routines, adherence by medicine, and a weekly review. |
| **Report** | A printable doctor's report, plus CSV downloads. |
| **Appointments** | Appointments with questions to ask, and a private calendar link for your phone. |
| **Sharing** | Let a carer or partner see, or help with, chosen parts of your Pillbox. |
| **Account** | Health profile, Care categories, notifications, quiet hours, display, sign-in and your data. |

## Medicines

| Feature | What it does |
|---|---|
| **Adding medicines** | Search the NHS medicines dictionary (dm+d) or type them in; add, edit, stop (history is kept), restart, or permanently delete. |
| **Dose times** | Several dose times a day with **different amounts**, on **chosen weekdays**, between set dates, every few days or weeks, on some days of a repeating cycle (e.g. sequential HRT) or of each calendar month. |
| **As needed** | A daily maximum, and a **minimum time between doses** that refuses a dose logged too soon (with "log anyway" if it really was taken). |
| **Dose changes** | Apply from now on: past days keep their dose, and if today's doses are already logged the change starts tomorrow (or a later "takes effect from" date). |
| **Dose change history** | Changes to strength, amount or timing recorded automatically ("Increased from 10mg to 20mg a day"), with the date and reason, as a timeline; earlier changes can be added by hand. |
| **Dose change planner** | Type a titration or taper ("up 25 mg every 2 weeks to 200 mg", "down 5 mg every week to 0"), check the dated steps and whole or half tablets per dose time, and save it as the schedule. A taper to 0 stops the medicine. |
| **Combinations checked before saving** | As you type, a medicine is checked against your other medicines, allergies and Care details (e.g. anti-inflammatories with blood thinners, lamotrigine with the combined pill, valproate in pregnancy, methotrexate with trimethoprim, opioids with gabapentinoids), and you **Save anyway** once you've seen them. A prompt to ask a pharmacist, not a full checker. |
| **Time-critical medicines** | Tick it on any medicine (Parkinson's medicines are treated this way automatically): late after 30 minutes, and a second reminder even in quiet hours. |
| **Supplies and expiry** | Low-stock warnings, an optional **expiry date** flagged within 30 days, and the brand recorded with each collection. |
| **Repeat prescription calendar** | When each repeat runs out and when to ask for it, a plan to line them all up on one order day (4, 8 or 12 weeks) with the one-off amounts to ask for, several marked as ordered at once, and one notification for every repeat due. |
| **Controlled drugs** | Prescriptions are often 30 days and expire 28 days after writing, so Meds shows when to ask for the next one and a "collect by" date, with a pharmacy and shortage log. |
| **How it's working** | When each dose was taken, kicked in and wore off (and any crash), a rating and side effects, compared across doses and through the cycle. |
| **Travel mode** | Plan trips across time zones: switch to local time, stay on home time, or shift by 1–4 hours a day, with a day-by-day preview (see [Travel mode](#travel-mode)). |
| **Private medicines** | Reminders and emails just say "Reminder", and they're hidden from anyone you share with. |

## Today

| Feature | What it does |
|---|---|
| **Doses** | Take, Skip or Undo each dose (with the time taken, "At…"), log as-needed doses, see missed or "not logged" doses. |
| **Running late** | Doses over an hour late (30 minutes if time-critical) move to the top, with **Take now** and **Took it earlier**. |
| **Finished parts of the day** | Morning, afternoon or evening with every dose logged folds into one line. |
| **Now / Next** | A view of what's due now and next, with a timeline of the day. |
| **Say it** | Short typed or dictated phrases ("weight 84.2", "bp 132 over 84", "took lamotrigine", "paracetamol 2 at 9"), showing what it worked out before saving. |
| **Quick log and sick-day mode** | Log the usual diary entry in one tap, and one card with every sick-day rule that applies to you. |
| **Coming up** | Checks, renewals, screening and supplies overdue, expiring, low or due within 30 days. |
| **Change log** | After an update, a popup over Today lists the new features, once; close it with the × in the top right. |
| **Undo** | Deleting a dose log, diary entry or check offers Undo for 15 minutes instead of an "are you sure?" box. |
| **Offline** | With no signal, doses and diary entries on an open page are kept on the phone (with the time pressed) and sent when it reconnects; anything not sent in 3 days is dropped. |
| **Handover** | While a share is active, short "today I…" notes between you and your carers (optional: Account → Health profile). |

## Readings, history and reports

| Feature | What it does |
|---|---|
| **Health readings** | Blood pressure, heart rate, glucose, ketones, weight, temperature, SpO₂, breathing rate, peak flow, INR, cholesterol, pain, mood, sleep, fluid intake, steps, symptoms or side effects, and **your own** measurements, each with trend charts and averages. Each person picks the ones their doctor wants. |
| **Apple Health and other apps** | Import the Health export, sync every day from an iPhone, or connect Health Connect, WHOOP, Fitbit, Withings and Oura (see [Connecting apps and devices](#connecting-apps-and-devices)). |
| **History and adherence** | Each day's doses, the percentage taken per medicine, and each day's Care routines, Mind habits and self-care checklist, which can be ticked off afterwards (up to a year back). |
| **Weekly review** | The last 7 days' doses, diary entries against the week before and when they happened, alerts, checks coming up and anything snoozed: a card on Today on Sundays and Mondays, a Sunday evening notification and an optional email. Nothing from Mind. |
| **Search** | One search across medicines, dose notes, Care diaries and settings, checks, blood tests, allergies, emergency contacts, appointments, readings and handover notes (only what the viewer may see). |
| **Doctor's report** | The **Report** tab: a printable summary (or PDF) of allergies, current medicines, changes, adherence, as-needed use, appointments and readings, plus doses and readings as CSV. |
| **Care summary** | Care → **Summary**: any period and one or all categories, with routines, checks, screening and vaccinations, sleep and cycle figures. |
| **Year planner** | Every check, screening date, certificate renewal, review, appointment and medicine expiry for the next 12 months, month by month, on one printable page. |
| **Emergency contacts** | Named once (emergency contact, attorney, carer, in calling order) and reused on the seizure, steroid and allergy cards and in later life planning. |

## Care categories

Choose which appear under **Account → Health profile**, in folding sections that each ask one question (first-time
setup asks them too). The sections below match the app. Detailed guides are in [docs/long-term-conditions.md](docs/long-term-conditions.md)
and [docs/more-conditions.md](docs/more-conditions.md).

### Everyday health

| Category | Highlights |
|---|---|
| Dental care | Brushing and flossing routines, night guard checks, dentist appointments. |
| Eye care | Eye tests, screen breaks, eye drops with an opened-on date (28 days). |
| Hearing | Hearing tests, hearing aid batteries and checks. |
| Sleep | A sleep log (bedtime, wake time, time awake, how you slept) as a Sleep reading, the last 14 nights as a chart, and CPAP cleaning and parts. |
| Physical activity & rehab | Physio exercises with reps, stretching and activity routines. |
| Foot health | Daily foot checks and podiatry. |
| Skin and wound care | Monthly mole checks, sunscreen (12 months after opening), dressings in stock. |
| Mobility and supports | Equipment checks and services. |

### Check-ups and practical things

| Category | Highlights |
|---|---|
| Screening | Cervical, breast, bowel and AAA on NHS England intervals from your date of birth and body, plus breast and testicular self-check routines. |
| Vaccinations | Flu every autumn, tetanus and others, with due dates. |
| Blood tests | Tests that medicines need (lithium, methotrexate, INR, thyroid, kidney...), linked to the medicine, with results in UK units, trend charts, lab and target ranges, and timing (e.g. trough). |
| Prescriptions and payments | PPC and HRT PPC, MedEx, MatEx and HC2 with renewal reminders, a cost log, and whether a PPC would save money; private and bought medicines kept out of the sums. |
| Private health care | Insurance, cash and dental plans or self-pay, cover and yearly limits, claims and costs; **Fill in from a policy document** reads a PDF, Word file or pasted text (not kept). |
| Emergency and first aid | First aid kit and emergency bag contents with expiry dates. |
| Sharps and disposal | The sharps bin flagged at three-quarters full, and stopped or expired medicines to take back to a pharmacy. |
| Travel health | A checklist for each trip in Travel mode, with malaria tablet dates. |

### Sexual and reproductive health

| Category | Highlights |
|---|---|
| Periods and contraception | Cycle tracking, average cycle and next expected; **premenstrual symptoms** (PMS, PMDD, PME) with the DRSP or a quick check-in, charts by cycle day, and medicines only in the 2 weeks before a period. |
| Menopause | Stage, symptom diary with patterns, Greene Climacteric Scale, one-tap HRT set-ups, reviews and a GP summary. |
| Pregnancy | Due date and weeks counter, the NHS antenatal timeline, check-up log and a "Something not right?" panel. Never interprets results. |
| Pregnancy options and aftercare | A private, encrypted page with an optional PIN, never shared or shown elsewhere (see [Inclusive care and privacy](#inclusive-care-and-privacy)). |
| Endometriosis and PCOS | Symptoms by cycle day. |
| Fertility treatment (IVF and IUI) | Cycle calendar, injection sites, scans and the two-week wait. Private by default when sharing. |
| Sexual health | Testing, PrEP reviews and PEP. |
| Prostate and men's health | PSA trend and the IPSS symptom score. |
| Gender-affirming care | A private, encrypted page: GIC waiting list, prescriber, shared care, fertility preservation, changes journal and photos. |

### Heart, blood and hormones

| Category | Highlights |
|---|---|
| Blood pressure | Guided NICE home monitoring with a timer, targets by age, a 90-day chart with medicine changes marked, medicine types with side effects, monitor CSV import (e.g. Omron) and a clinician summary. |
| Heart failure, AF and blood thinners | Daily weights with a fluid warning (2 kg in 3 days), blood thinner missed doses and bleeding. |
| Diabetes and monitoring | Time in range, CGM data from **Nightscout**, HbA1c, ketone guidance, insulin and carbs log, a **hypo guide** with a 15-minute timer, sick-day mode, "five to drive" and the annual care checks. |
| Thyroid | Levothyroxine and liothyronine set-ups, the 4-hour gap from calcium and iron, TSH due dates, symptom checks against dose changes. |
| Adrenal insufficiency and steroids | Sick-day rules, emergency injection, a **steroid card** and medical ID line. |
| Weight-loss injections (GLP-1) | Site rotation, dose steps, side effects, weight, and the MHRA advice on the pill, pregnancy and hypos. |
| Sickle cell | Pain diary and crisis plan. |

### Brain, nerves and energy

| Category | Highlights |
|---|---|
| ADHD and autism | No diagnosis needed: waiting lists, assessment prep, a **communication passport**, energy and sensory load, burnout signs. |
| Migraine and headaches | A diary, monthly headache and medicine days with overuse warnings, menstrual migraine, **weather** (Open-Meteo), preventive treatment reviews and red flags. |
| Epilepsy and seizures | A **seizure diary** with DVLA driving dates, valproate and contraception warnings, rescue medicine and a **seizure card**. |
| Parkinson's | Time-critical medicines, an on/off and dyskinesia diary, and dopamine-blocker warnings. |
| Multiple sclerosis | Relapses and treatment monitoring. |
| Stroke recovery | Prevention targets and rehab goals. |
| Dementia (for the person and their carers) | An "about me" sheet, behaviour and sleep diary, and delirium signs. |
| ME/CFS and long COVID | Energy diary, crashes and heart rate limits. |

### Lungs, bones, joints and pain

| Category | Highlights |
|---|---|
| Respiratory | Inhalers' doses left and expiry from Meds, spacer replacements, peak flow. |
| Allergies | Allergies and intolerances with severity, medicines checked by name and group, anaphylaxis steps with **Call 999**, adrenaline pens, an **allergy card** and pollen counts. |
| Bone health | Bisphosphonate timing, the 5-year review, denosumab on time. |
| Rheumatoid and inflammatory arthritis | Once-weekly methotrexate checks, DMARD bloods and a 28-joint diary. |
| Gout | Urate against target and allopurinol steps. |
| Chronic pain and fibromyalgia | A diary by site, pain plans, and opioid and gabapentinoid reviews. |

### Kidneys, liver, gut and bladder

| Category | Highlights |
|---|---|
| Kidney health (CKD) | eGFR, ACR and the CKD stage, and medicine sick-day rules. |
| Liver disease and hepatitis | Liver tests, fibroscan, alcohol and paracetamol limits. |
| Bowel conditions and stoma care | A bowel diary with flare and stoma output warnings. |
| Bladder and continence | A bladder diary. |

### Treatment and recovery

| Category | Highlights |
|---|---|
| Cancer treatment | Cycle and day, the 24-hour line, and a temperature warning at 37.5°C. |
| Transplant and anti-rejection medicines | Drug levels, staying on the same brand, rejection and infection signs. |
| HIV | Adherence, viral load and CD4, U=U and interactions. Private by default when sharing. |
| Lymphoedema | Limb measurements, garments and cellulitis. |
| Surgery and recovery | Pre-op medicine advice, wound checks and recovery. |
| Stopping smoking and alcohol | Smoke-free days, money saved, health milestones and an alcohol diary in units. |

### Life stages and caring

| Category | Highlights |
|---|---|
| Caring for a child | Each child's NHS immunisations, growth, and paracetamol and ibuprofen doses counted. |
| Later life and planning ahead | Falls, medicines that make falls more likely, memory, ReSPECT and lasting power of attorney. |

## What every Care category can have

| Part | What it does |
|---|---|
| **Routines** | One-tap presets or your own, ticked off on Today, at set times on chosen days or every few days or weeks, with a streak and a 7-day view for catching up. |
| **Checks and renewals** | *Due every so often* (eye tests, pill reviews, smoke alarms); *expiry dates* (adrenaline pens, test strips, or a time after opening); *stock* with a "restock by" date; *fill level* (the sharps bin); *kits* with an expiry date per item. |
| **Diary and settings** | For conditions: a diary, your settings, urgent-help advice, and warnings worked out from your medicines and diary. |
| **Clinician summary** | A printable one-page summary for appointments, where it helps. |
| **Calendar reminders** | Tasks marked **Remind me**, and checks on their due dates, go into your private calendar feed with an alert. |

## Mind

Its own tab; switch it off under Account → Health profile.

| Feature | What it does |
|---|---|
| **Check-ins** | Mood (1 to 5), energy, motivation, anxiety (0 to 10), words, triggers and a note, with 30 and 90-day charts and patterns. No streaks. |
| **Help now** | The lifebuoy on every page: UK crisis lines (999, NHS 111 option 2, Samaritans, Shout), your own people, and your **safety plan**. Thoughts of self-harm in a check-in, or PHQ-9 question 9, go straight here. |
| **Coping toolkit** | What helps you, shown after a low check-in, plus box breathing and 5-4-3-2-1 grounding timers. |
| **Questionnaires and writing** | PHQ-9 and GAD-7 over time, a journal with prompts, and CBT thought records. |
| **Therapy and care** | Appointments with suggested topics, actions agreed and care team contacts. |
| **Mental health medication** | Side effects and "how I've felt since the change" notes. |
| **Today on Mind** | A self-care checklist, planned activities, reminders to get in touch with people, and early-warning steps after a few low days. |
| **More tools** | Your own symptoms, activity scheduling, habits and routines, a wins and gratitude log. |
| **Plans** | A staying well plan and a printable advance statement. |
| **Summary** | A printable 4, 8 or 12-week report (notes and journal only if ticked). |
| **Privacy** | An optional PIN or passkey (crisis contacts are never locked), and a check-in reminder worded just "Pillbox check-in". |

## Appointments and the calendar link

The calendar icon in the top bar opens **Appointments**. Add the date, time, length, type (GP, specialist,
hospital, dentist, optician, blood test, scan, physio, mental health, vaccination, ...), who it's with,
where, notes and an optional reminder. The next two weeks also show on the Today page, and the doctor's
report lists appointments.

**Add to your calendar** creates a private calendar link (`calendar.php?token=…`) unique to each person.
Subscribe to it in Apple Calendar, Google Calendar or Outlook, and new or changed appointments appear there
automatically. Calendar apps check every few hours.

- Anyone with the link can see that person's appointments. Notes are left out unless the person switches
  them on. **Make a new link** stops the old one working immediately, and **Turn off link** disables it.
- The link uses the site address from **Admin → Site settings** (or `'public_url'` in the `app` section of
  `config/config.php`). Until one is set, Pillbox uses the address an administrator last opened it at, never just
  the address a request claims (which anyone can fake). If links show the wrong address, set it.

### Preparing for an appointment

Tap an appointment to open its page. It has:

- **Questions to ask**, ticked off on the day, with space for each answer.
- **Suggested topics** from what you've recorded since your last appointment: side effects, missed doses,
  heavy use of as-needed medicines, recent dose changes, prescriptions running low, and blood pressure.
- **After the appointment** notes for what was decided.

**Print / save as PDF** gives a one-page sheet with tick boxes and space to write answers.

## Travel mode

**Meds → ✈ Travel** lets you plan a trip: where you're going (its time zone), when you leave and when you get
back, and how dose times should change:

| Option | What happens (e.g. 08:00 dose, London → Tokyo) |
|---|---|
| Switch to local time | 08:00 Tokyo time. Home time resumes the day after you get back. |
| Stay on home time | 16:00 Tokyo time, the same moment as 08:00 in London. |
| Shift gradually | Moves 1–4 hours a day until it's 08:00 Tokyo time, then moves back the same way after you return. |

While you're away, all times in Pillbox are shown in local time, and each dose also shows its home time.
If any medicines are time-critical (insulin, contraceptive pills, epilepsy, Parkinson's or HIV medicines),
check with a doctor or pharmacist before travelling.

## Sharing with a carer or partner

Under **Sharing** (the people icon), you can give someone with an account on the same Pillbox access to parts of yours.

| Part | Choices |
|---|---|
| Medicines and doses | No access, see, **log doses** (take, skip, collected prescriptions) or **change medicines** |
| Readings, appointments, reports | No access, see, or change |
| Care | No access, see, or change; chosen categories can be kept private (e.g. Periods and contraception). HIV and fertility treatment are private unless you untick them. |
| Mind | No access or see, with the journal included or left out |
| How long | No end, an end date, or a length (a day, 3 days, a week, 2 weeks, a month), after which access ends by itself; **Extend a week** adds more |

Quick choices: "See everything except Mind", "Help with medicines", "Full help (not Mind)". While a share is active,
Today has a **Handover** card for short "today I…" notes between the person and their carers, unless the person switches
it off under Account → Health profile.

| Rule | |
|---|---|
| Permissions apply everywhere | Someone without Readings doesn't see readings in Care, on Today or in the report; someone without Medicines doesn't see medicines anywhere (including the headache diary). |
| Never shared | Private medicines, the private pages, account settings, sign-in details, sync and calendar links, data export and the Mind PIN. |
| Never allowed | Permanently deleting medicines, or sharing your Pillbox further. |
| Visible to you | Every change they make is listed under their name (**Recent activity**), and you can stop sharing at any time. |

They open it from their own Sharing page, with a banner showing whose Pillbox it is and **Back to mine**; only the
tabs and parts they've been given appear. Pages are checked centrally, and anything not shared is refused.

## Inclusive care and privacy

Everything clinical follows a person's body and medicines, never a gender field.

| Feature | What it does |
|---|---|
| **Profile** | Pronouns (shown on reports) and an optional gender identity in your own words. |
| **Body inventory** | Account → Health profile, optional: cervix, uterus, ovaries, breasts or chest tissue, prostate and testes, each "have", "removed (surgery)" with a date, or "don't have". Screening follows it (cervical: a cervix; breast: breast or chest tissue; AAA: a prostate or testes, now or before surgery; bowel: everyone), and Pregnancy pages only appear with a uterus. NHS invitations follow the sex on the GP record, so the Screening page points out any that may not arrive automatically. |
| **Hormones** | Ordinary medicines with one-tap set-ups (Menopause and Gender-affirming care): testosterone gel and injections, oestradiol patches, gel, spray, tablets and injections, progesterone, blockers and anti-androgens, at any dose (including micro-dosing), repeating **every N days or weeks**, with injection **site rotation**. |
| **Blood test ranges** | Results in UK units with the lab's range and a target range set by you or your clinic (lab ranges follow the sex on your record, which often doesn't fit on hormones), with timing such as "trough" and the time since your last dose. |
| **Gender-affirming care** | A private page: GIC waiting-list tracker, prescriber, shared care agreement with a renewal reminder, fertility preservation, a changes journal with your own fields, and progress photos, all encrypted (photos as encrypted files in `storage/private/`), with its own PIN, never shared, and deleted in one go. |
| **Pregnancy options and aftercare** | A private page for deciding about a pregnancy, abortion care, or aftercare after a miscarriage or loss. It sets out continuing the pregnancy, adoption and abortion without recommending any, and tracks steps, medicine times, bleeding and symptoms with red-flag advice. One encrypted record (key in `storage/app.key`) with an optional PIN; never shared, and never on Today, in the calendar, emails, reports, backups or downloads. Reminders only say "You have a reminder", and **Delete everything** removes it completely. |
| **Privacy** | **Private** medicines (reminders just say "Reminder", hidden from anyone you share with); **hide the screen** when switching apps; a **disguised name and icon** ("Planner" or "Notes") for the home screen and browser tab. |

## Accessibility

Under Account → Display and reminders, for everyone:

| Setting | What it does |
|---|---|
| **Reading** | Larger text, more spacing and an easy-read font. |
| **Calmer screens** | No animations, and streaks hidden. |
| **Follow-ups** | An optional "did you take it?" notification. |
| **Timing help** | Log doses with the time they were taken ("At…"), the **Now / Next** view with a timeline, and a visual **timer**. |
| **Kinder wording** | Running-low notices show the steps (order, collect, log stock), and unlogged doses say "Not logged" rather than "Missed". |

ADHD and autism support (a Care category, no diagnosis needed) and controlled-drug prescriptions are described under
[Care categories](#care-categories) and [Medicines](#medicines).

## Apple Health

Apple doesn't let websites read Apple Health directly, so **Readings → Import from Apple Health** offers two ways:

1. **Import the Health export.** In the Health app, tap your picture → **Export All Health Data**, then upload
   `export.zip` (from the phone itself or a computer). Large exports are uploaded in pieces, so your web host's
   upload limit doesn't matter. Re-importing never creates duplicates.
2. **Sync automatically.** Create a private sync link, then use the **Health Auto Export** app (REST API
   automation, JSON) or an Apple **Shortcuts** automation to post new readings to it every day.

| Imported | Measurements |
|---|---|
| Each reading | Blood pressure, weight, blood glucose, body temperature, peak flow |
| One value per day | Resting heart rate, oxygen saturation, breathing rate, steps, and sleep (time asleep) |

Units are converted to Pillbox's (kg, mmol/L, °C, %). Steps and sleep recorded by both an iPhone and a Watch
are only counted once. Measurements that receive data are switched on automatically. Imported readings are
labelled "Apple Health", and **Remove all imported readings** takes them out again without touching readings
you typed in yourself.

The server needs PHP's `xmlreader` extension (standard) and, to read `export.zip` directly, `zip`. Without
`zip`, unzip the export and upload `export.xml` instead.

## Connecting apps and devices

**Readings → Connect apps and devices** brings readings in from other places, labelled with where they came from
and never duplicated.

| Source | How it connects | What comes in |
|---|---|---|
| **Apple Health** | Export file, or automatic sync from an iPhone app (see [Apple Health](#apple-health)) | Blood pressure, weight, glucose, temperature, peak flow, resting heart rate, SpO₂, breathing rate, steps, sleep |
| **Android Health Connect** (Samsung Health, Google Fit, Fitbit and most Android apps) | Health Connect only works on the phone, so an Android app that can send its data to a web address posts it to your private sync link, in the same format as the iPhone sync | Whatever the app sends |
| **WHOOP, Fitbit, Withings, Oura** | Direct connections: an admin registers a free app with each (developer.whoop.com, dev.fitbit.com, developer.withings.com, cloud.ouraring.com) using the return address on the Admin page (`.../connect.php`), and enters its client ID and secret under **Admin → Site settings → Connected services**. Each person presses **Connect**; readings sync about hourly, and tokens are stored encrypted. | Resting heart rate, HRV, oxygen, sleep, breathing rate, steps, weight, and (Withings) blood pressure and temperature |
| **Nightscout** | Diabetes settings in Care | CGM readings, insulin and carbs |
| **MyFitnessPal** | No public API: import its **Export data** file, or let it write to Apple Health or Health Connect | Weight, calories eaten per day |
| **Google Fit** | Being retired: import **Daily activity metrics.csv** (or the whole zip) from Google Takeout | Daily activity |
| **Garmin** | Only shares data with approved businesses, so connect it through Apple Health or Health Connect | |
| **Blood pressure monitors** | CSV import (such as Omron) in Care → Blood pressure | Blood pressure and pulse |

## Moving your data

**Account → Your data → Download all my data** gives one file with everything (readable sections, plus a
complete backup). **Import data** restores that backup into an account, replacing what's there: useful for
moving to another Pillbox. Sign-in details, sharing, passkeys and sync links aren't included.

## Requirements

| Needs | Version and notes |
|---|---|
| Web server | Apache 2.4 with `mod_rewrite` (normally enabled) and ideally `mod_headers` |
| PHP | 8.1 or later with `pdo_mysql`, `curl`, `openssl`, `mbstring`; `zip`, `xmlreader` and `zlib` for imports, policy documents and self-updates (all standard); `sodium` for updates |
| Database | MySQL 8.0+ or MariaDB 10.5+ |
| HTTPS | Required for single sign-on, installing as an app, push notifications and passkeys; strongly recommended anyway |

## Installing on an Apache server

1. **Upload** the whole folder, for example to `/var/www/pillbox` or into your web space.

2. **Create a database and user**, either in phpMyAdmin or with:
   ```sql
   CREATE DATABASE pillbox CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'pillbox'@'localhost' IDENTIFIED BY 'a-strong-password';
   GRANT ALL PRIVILEGES ON pillbox.* TO 'pillbox'@'localhost';
   ```
   You don't need to import any tables, because Pillbox creates them the first time it is opened.
   You can import `database/schema.sql` yourself if you prefer.

3. **Configure**: copy `config/config.example.php` to `config/config.php` and fill in the
   database details. `config/config.php` is the only settings file; it is git-ignored, so your passwords stay off GitHub. If the site is in a sub-folder (e.g. `https://example.com/pillbox/`), set
   `'base_path' => '/pillbox'`. If `config/config.php` is empty or damaged (for example overwritten by an upload),
   Pillbox shows a page saying so rather than an error.

4. **Make `storage/` writable** by the web server: `chown www-data storage` (or set it to 775 in your file
   manager). It holds sessions, the encryption key for private pages and sign-in tokens (`app.key`), the
   notification keys, the setup code, update backups, encrypted photos and caches. Back it up, especially
   `app.key`: without it, private pages can't be read.

5. **Open the site**. On a new install you'll be asked to create the first administrator account, with a one-time
   **setup code** so nobody else who finds the site first can take it over. The code is in `storage/setup_code.txt`
   on the server, and in PHP's error log (`docker logs`, or your host's error log); or set your own as `'setup_code'`
   under `'app'` in config.php. It's deleted once the administrator exists. After 10 wrong codes an address is
   paused for 15 minutes, and after 40 wrong codes from all addresses together everyone is (it just keeps being
   told the code isn't right; the error log says so). If you're
   stuck, clear it with `DELETE FROM login_attempts WHERE username = 'setup';`. Behind a reverse proxy or load
   balancer, set `'trust_proxy' => true` so each visitor's own address is used. Everyone's
   first sign-in then goes through a short setup (about you, what to use, reminders), and administrators get a
   **Site settings** step too: site name and address, default time zone, email, scheduled tasks, demo mode.
   Those are saved in `config/settings.php` (git-ignored), which overrides `config/config.php`, so config.php
   itself, with its comments and database details, is never rewritten; they can be changed later on the Admin
   page. If the `config/` folder isn't writable, Pillbox shows what to paste into config.php instead.

6. **Set up the scheduled tasks** (optional, but needed for emails, notifications and connected apps): run them
   every 5 minutes (notifications are sent on time only then; up to 15 is fine without them), either
   with cron, `*/5 * * * * php /var/www/pillbox/bin/cron.php`, or, if your host has no cron, set a long
   random `token` under `'cron'` in `config/config.php` and have a web cron service call
   `https://your-site/cron.php?token=...`. The Admin page shows when they last ran and what they did.

### Where the web root should point

- **Best:** point the virtual host's `DocumentRoot` at the `public/` folder:
  ```apache
  <VirtualHost *:443>
      ServerName pillbox.example.com
      DocumentRoot /var/www/pillbox/public
      <Directory /var/www/pillbox/public>
          AllowOverride All
          Require all granted
      </Directory>
      # ... SSL settings ...
  </VirtualHost>
  ```
- **Shared hosting / can't change it:** upload the whole folder into the web root (or a sub-folder).
  The top-level `.htaccess` sends requests into `public/` and blocks `src/`, `config/`, `database/` and
  `storage/`. Each of those folders also has its own deny-all `.htaccess` as a fallback. This needs
  `AllowOverride All` (or at least `FileInfo` and `AuthConfig`).

  **Check it:** browsing to `https://your-site/config/config.php` should return *403 Forbidden*.

## Installing as an app on iPhone and Android

Pillbox is a Progressive Web App (PWA). Once it's on your HTTPS site, people can add it to their home
screen. It then opens full screen with its own icon, like a normal app; no App Store or Google Play
listing is needed. **Account → Install Pillbox on your phone** explains how:

| Device | How |
|---|---|
| iPhone / iPad | Open the site in Safari → Share → **Add to Home Screen** |
| Android | Open the site in Chrome → ⋮ menu → **Install app** (or tap **Install the app** on the Account page) |

Notes:

- HTTPS is required; browsers won't install the app over plain HTTP.
- The app needs a connection. Health data is never stored on the phone, only on your server; if the
  phone is offline it shows a "You're offline" page.
- Sign-ins last for `session_idle_minutes` (8 hours by default) since last use, even if the app is
  closed. Raise it in `config/config.php` if people find they're signed out too often, e.g. `10080`
  for a week.
- Sessions are stored in `storage/sessions`, so `storage/` must be writable.

## Microsoft Entra ID single sign-on

1. In the Entra admin centre go to **App registrations → New registration**.
   - Supported account types: *This organisational directory only* (single tenant) is usual.
   - Redirect URI: platform **Web**, `https://your-site/auth_callback.php` (or `.../pillbox/auth_callback.php`).
2. Under **Certificates & secrets**, create a client secret and copy its *value*.
3. Under **Token configuration**, optionally add the `email` claim.
4. *(Optional, for admins)* Under **App roles**, create a role with value `Pillbox.Admin`. Then in
   **Enterprise applications → Pillbox → Users and groups**, assign it to people who should manage users.
   Admin rights are then synced from Entra at each sign-in. Set `'admin_role' => ''` to manage admins
   only inside Pillbox.
5. *(Optional)* To limit who can sign in, set **Assignment required = Yes** on the enterprise
   application and assign users or groups.
6. In `config/config.php`, set the `entra` section:
   ```php
   'entra' => [
       'enabled'       => true,
       'tenant_id'     => '<Directory (tenant) ID>',
       'client_id'     => '<Application (client) ID>',
       'client_secret' => '<secret value>',
       'redirect_uri'  => 'https://your-site/auth_callback.php',
   ],
   ```

How accounts are created:

- With `auto_provision` on (the default), anyone from your tenant gets a Pillbox account on first sign-in.
- With it off, an admin adds them first under **Admin → Add a user → Microsoft**, using their sign-in email.
- Accounts are matched by Entra object ID and tenant ID, so a name or email change won't create a second account.
- On a new install, the administrator can be a Microsoft account: open the site, enter the setup code, then sign in with Microsoft.

**Multi-tenant:** set `tenant_id` to `organizations` and list the permitted tenant GUIDs in `allowed_tenants`. Only list tenants you control or trust. Pre-registered accounts are only linked by email for people from your `tenant_id` or a tenant listed by GUID; never through `'*'` (any tenant), since another tenant could claim someone else's email address.
Sign-ins from any other tenant are rejected.

You can run local and Microsoft accounts side by side. To allow Microsoft accounts only, set
`'allow_local_login' => false`.

## Other single sign-on providers (OpenID Connect)

Besides Microsoft, Pillbox can sign people in with any OpenID Connect provider, such as Google, Okta,
Auth0, Keycloak, Authentik, Authelia or Zitadel. Add as many as you like under `'oidc' => ['providers' => [...]]`
in `config/config.php`; each gets its own button on the login page. The template has a Google example plus
commented examples for Okta, Keycloak and Authentik.

For each provider:

1. Create an OAuth/OIDC **web application** client in the provider's admin console.
2. Set its redirect (callback) URI to `https://your-site/oidc_callback.php` (the same URL for every provider).
3. Copy the client ID and secret into `config/config.php`, set `issuer` to the provider's issuer URL and
   `'enabled' => true`.

| Provider  | `issuer` |
|-----------|----------|
| Google    | `https://accounts.google.com` |
| Okta      | `https://YOUR-ORG.okta.com` (or `https://YOUR-ORG.okta.com/oauth2/default`) |
| Auth0     | `https://YOUR-TENANT.auth0.com/` |
| Keycloak  | `https://HOST/realms/REALM` |
| Authentik | `https://HOST/application/o/SLUG/` |

| Option per provider | What it does |
|---|---|
| `auto_provision` | Create an account on first sign-in. **With Google, always combine this with `allowed_email_domains`**, or anyone with a Google account can sign up. |
| `allowed_email_domains` | Only accept verified email addresses at these domains, e.g. `['example.com']`. |
| `admin_claim` / `admin_values` | Make people admins from a claim in the ID token, e.g. `'groups'` / `['pillbox-admins']`. Only for accounts that sign in only with that provider. |
| `single_logout` | Also sign out of the provider when signing out of Pillbox. |

How accounts work:

- **Pre-registering people:** with `auto_provision` off, an admin adds them under **Admin → Add a user**
  and picks the provider. They're matched by their verified email the first time they sign in.
- **Linking:** anyone signed in can link a provider account under **Account → Sign-in options**, and then
  sign in either way. Pillbox never lets you unlink your last way of signing in.

Pillbox uses the authorisation-code flow with PKCE. It checks every ID token's RS256/384/512 signature
against the provider's published keys, plus the issuer, audience, expiry and nonce.

`'disable_local_login_when_sso' => true` (in the `app` section) turns off password sign-in whenever
Microsoft or any OIDC provider is enabled.

## Signing in safely

| Feature | How it works |
|---|---|
| **Two-factor sign-in** | Account → Password & security: authenticator apps (TOTP, with a QR code and backup codes) and security keys (WebAuthn, e.g. a YubiKey), as many of each as people like. Asked for after every kind of sign-in, single sign-on included. Adding one needs the password again, or a fresh single sign-on. Authenticator secrets are stored encrypted (`storage/app.key`). |
| **Remember this device** | Keeps a device signed in for `remember_days` (90 by default; `0` turns it off) after it was last used. Only a hash of its token is stored. Signing out, changing the password and **Sign out everywhere else** forget remembered devices. |
| **Forgotten your password?** | Emails a single-use link that works for an hour, without saying whether an account exists, at most 3 an hour. Needs email and a known site address; otherwise people are told to ask an admin, who can reset it from **Admin → Manage**. |
| **Active sessions** | Every device signed in now, with its IP address, and signs out any of them at once. With `'geoip_lookup' => true` (in the `app` section; off by default) it also shows an approximate city and country, by sending the IP address to ipapi.co at sign-in; the privacy policy then says so. |
| **Rate limits** | Wrong passwords are limited to 8 per username and 24 per address in 15 minutes; two-factor codes, PINs and setup codes have their own limits. |

## Letting people sign up

By default only admins add people. To let people create their own accounts, turn on **Admin → Site settings →
Sign-ups** (or set it in `config/config.php`):

```php
'signup' => [
    'enabled'          => true,   // "Create an account" on the sign-in page
    'require_approval' => true,   // new accounts wait for an admin to approve them
    'notify_admins'    => true,   // email admins about each new sign-up
],
```

| | |
|---|---|
| **How people sign up** | The sign-in page gets a **Create an account** link. The sign-up page has a button for Microsoft and each OpenID Connect provider that's switched on ("Sign up with Google", ...), plus a username and password form if password sign-in is allowed. Signing in with a provider for the first time while sign-ups are open also creates an account. |
| **Approval** | With `require_approval`, a new account can't be used until an admin presses **Approve** under **Waiting for approval** on the Admin page (admins also see a notice on Today). **Decline** removes the account. People who gave an email address are emailed when they're approved. |
| **Admin emails** | With `notify_admins` and the `mail` settings filled in, every active admin with an email address is told about each sign-up, with a link to the Admin page. |
| **Limits** | New accounts go through the first-login setup. Sign-ups from one address are limited to 5 an hour. |
| **Trusted providers** | Providers with `'auto_provision' => true` (a trusted Microsoft tenant or company directory) still create accounts on first sign-in whatever these settings say, without approval. With open sign-ups and a public provider such as Google, anyone with an account there can sign up, so keep `require_approval` on or set `allowed_email_domains`. |

## NHS medicines dictionary (dm+d) lookup

When adding a medication, you can search the NHS Dictionary of Medicines and Devices (dm+d) and pick the
exact product, e.g. "Metformin 500mg modified-release tablets". Pillbox fills in the name, strength, form
and dose unit, and stores the product's dm+d code, which is shown on the doctor's report. Typing details in by
hand still works.

The search uses the NHS England Terminology Server. dm+d is licensed content, so you need a free
system-to-system account:

1. Go to [NHS England Terminology Server: how to access](https://digital.nhs.uk/services/terminology-server/how-to-access-the-terminology-server)
   and request a **system-to-system account**. You'll be given a client ID and client secret.
2. Add them to `config/config.php`:
   ```php
   'nhs_terminology' => [
       'enabled'       => true,
       'client_id'     => '<client id>',
       'client_secret' => '<client secret>',
   ],
   ```

Only the search words are sent to the NHS server, never anything about the patient.

### Why there's no "import my medications from the NHS"

As of October 2026, NHS England doesn't let new apps read a patient's medication record:

- **GP Connect (Patient Facing) Prescriptions**, the API behind the NHS App's medicines list, states that
  NHS England is *"not onboarding any additional consumer suppliers"*.
- **IM1 pairing** with GP clinical systems (EMIS, TPP) is open only to suppliers, after an application and
  clinical-safety and information-governance assurance.

If that changes, the stored dm+d codes are the same codes GP records use, so imported medicines could be
matched to ones already in Pillbox.

## Demo mode

Set `'demo' => ['enabled' => true]` in `config/config.php` to add **Try the demo** to the sign-in page.
Each visitor gets their own copy of a sample account for Nell Whitcombe, a made-up person (the same one as
the ICE demo), with a few weeks of doses, readings, appointments, Care and Mind data. Everything they change
is deleted when they end the demo or sign out, or after `'hours'` if they just leave. Sign-in details,
email, sharing, Apple Health sync, calendar links and passkeys are switched off in the demo, and
demo accounts don't appear in the admin's user list.

## Tidy addresses

With Apache's `mod_rewrite`, pages have addresses without ".php" (e.g. `/medications`); `public/.htaccess`
turns this on and tells Pillbox, which then makes its links that way and redirects old ".php" addresses.
Calendar feed and Apple Health sync addresses keep working as they are. Without `mod_rewrite` (or with
`'pretty_urls' => false`), everything uses ".php" as before.

## Terms and privacy

**Terms** and **Privacy** pages are linked in every page's footer, and people agree to them when they sign up (the
date is saved with the account). The text is generated from what Pillbox actually does: what it stores, encryption,
sharing, the optional services you've switched on (email, push, connected apps, dm+d, single sign-on, weather,
IP location), its cookies, and people's rights under UK GDPR. Fill in who runs it, a contact and the governing law under **Admin → Site
settings → Terms and privacy** (or `'legal'` in `config/config.php`), or replace either text with your own. It's a
starting point, not legal advice.

## Version and updates

The installed version is in the `VERSION` file and is shown in the footer, with a link to the GitHub
repository (`github_repo` in `config/config.php`; set it to `''` to hide both). For admins, Pillbox compares
its `VERSION` with the newest published release on GitHub, at most twice a day, and shows
**Update available** in the footer when that release is newer (or **Development version** when this copy is
ahead of it). Drafts and pre-releases are ignored. The Admin page's **Version** section has **Check now**, the
**Changelog** (every release's notes) and the **Licenses** of Pillbox and the code it includes.

- **To release a new version:** see [Releasing](#releasing). Every release is signed, and installs only update
  themselves from a signed one.
- **Private repository:** create a fine-grained GitHub token with read-only **Contents** access to the
  repository and put it in `github_token`. Without it, GitHub hides the repository and the check reports
  that it couldn't look.

## Updating

Admins can update from the Admin page: **Install version X now** downloads the release from GitHub, checks
its signature (see [Releasing](#releasing)), saves a backup of the current files in `storage/backups/`, then replaces them. `config/config.php` and
`storage/` are never touched, and the database updates itself on the next page load. Any backup can be put
back with **Restore**. It needs PHP's zip, curl and sodium extensions and write access to the Pillbox folder; copies
that are git checkouts should use `git pull`. Uploading the files by hand works too.

## Email and scheduled tasks

Fill in the `'mail'` settings in `config/config.php`: `'transport' => 'mail'` uses PHP's `mail()` (most shared
hosting), or `'smtp'` with a host, port, `'secure' => 'tls'` (587) or `'ssl'` (465), username and password.
**Send me a test email** on the Account page checks the settings.

| Email | Who and when |
|---|---|
| **Daily summary** | Each person who chooses it (Account → Email), at a chosen hour: today's doses, anything not logged yesterday, medicines running low or expiring, Care items coming up, and appointments today and tomorrow. Nothing from Mind. |
| **Appointment reminders** | At each appointment's reminder time (or the day before), with the questions you want to ask. |
| **Weekly review** | Optional, on Sunday evening. |
| **New version** | Admins, once per release. |
| **Sign-ups** | Admins, when `notify_admins` is on. |

The scheduled tasks (see [installing](#installing-on-an-apache-server), step 6) also send notifications, sync
connected apps, refresh the update check and tidy up (old sign-in attempts, leftover upload files, stale sessions,
finished demo accounts). They check for updates but never install them.

## Push notifications

Each person turns them on in each browser or device they use (**Account → Notifications**). They use the standard
Web Push protocol (VAPID keys are created automatically in `storage/`; messages are encrypted for the device), so no
third-party service or account is needed. They're sent by the scheduled tasks, so run those every 5 minutes.

| Notification | Notes |
|---|---|
| **Dose reminders** | At dose time if not logged, with **Taken** and **Skip** buttons (where the browser supports them; not iPhone) that log the dose using a token signed for that one dose. Time-critical medicines get a second reminder at 30 minutes. |
| **Care reminders** and a daily **coming up** | Routines, checks and renewals. |
| **Appointment reminders** | At the reminder time. |
| **Repeat prescriptions** | One notification for every repeat due that day. |
| **Mind check-in** | Worded just "Pillbox check-in". |
| **Weekly review** | Sunday evening. |

| Setting | What it does |
|---|---|
| **Hide details on the lock screen** | Shows just "Pillbox: you have a reminder". |
| **Quiet hours** (e.g. 22:00 to 07:00) | Only urgent alerts (a temperature during cancer treatment, a 2 kg weight gain in 3 days with heart failure, time-critical second reminders) come through. Appointments, coming up and other notices wait until morning; routine, check-in and (unless allowed) dose reminders are skipped. |

On iPhone and iPad, notifications work once Pillbox has been added to the Home Screen (iOS 16.4 or later).
Notifications are only sent to the browsers' own push services (Google, Mozilla, Apple, Microsoft); to allow
another, such as a self-hosted UnifiedPush server, list its host in
`'push' => ['allowed_hosts' => ['push.example.com']]` (a leading dot allows its subdomains too).

## Tests

GitHub Actions runs these on every push and pull request (`.github/workflows/tests.yml`), on the oldest and newest
PHP and MySQL/MariaDB that Pillbox supports.

| Test | What it checks |
|---|---|
| **Smoke test** (`tests/smoke.php`) | Installs a fresh Pillbox in a temporary folder with its own settings, storage and database, runs PHP's built-in web server, does first-time setup, loads the demo data with every Care category on, opens every page and follows every link, posts each Care area's forms, signs out and back in, checks no signed-in page opens when signed out, and runs the scheduled tasks. Any server error, broken link, error page, or PHP error, warning, notice or deprecation fails it. |
| **Release signing** (`tests/release_signing_test.php`, no database) | The updater accepts good signatures and refuses everything else, and a signature made by `bin/release.sh` verifies in PHP. |
| **Sharing** (`tests/sharing_medicines_test.php`) | The Migraine page for three viewers: the owner, someone with Medicines shared, and someone without. Only the first two see medicine names, and private medicines are only shown to the owner. Run it against a **test** database (it rolls back, but don't point it at live data). |
| **Syntax** | Every PHP file with `php -l`, and `bin/release.sh` with ShellCheck. |

The smoke test never uses your own `config/config.php`, `storage/` or database. It needs a MySQL or MariaDB account
that can create and drop databases (it only drops the one it made):

```
PILLBOX_TEST_DB_USER=root PILLBOX_TEST_DB_PASSWORD=secret php tests/smoke.php
```

`PILLBOX_TEST_DB_HOST` and `PILLBOX_TEST_DB_PORT` default to `127.0.0.1` and `3306`. Add `--keep` to leave the
folder and database afterwards for a look.

## Releasing

Releases are signed with an Ed25519 key that only the maintainer holds. `bin/release.sh` builds
`pillbox-<version>.zip` from the release's git tag, signs it, and attaches the zip and its `.sig` to the GitHub
release. The built-in updater installs only that zip, and only if its signature matches the public key in
`src/updater.php` (`RELEASE_PUBLIC_KEY`), so a changed release or download is refused. It needs bash, git and
OpenSSL 3; publishing also needs curl and python3.

1. Once: `bin/release.sh keygen` makes the private key at `~/.config/pillbox/release-signing-key.pem` (or
   `$PILLBOX_RELEASE_KEY`), protected by a passphrase, and prints the public key for `RELEASE_PUBLIC_KEY`. **Back
   the private key up** (e.g. in a password manager) and never commit it: without it, installs can't take
   updates from the updater until they're updated by hand to a version with a new public key.
2. Raise the number in `VERSION`, merge into `main`, then tag and push: `git tag v1.3.5 && git push origin v1.3.5`.
3. `bin/release.sh build 1.3.5` builds and signs `dist/pillbox-1.3.5.zip` (and `.zip.sig`), and checks the
   signature against the key in the code at that tag.
4. `GITHUB_TOKEN=... bin/release.sh publish 1.3.5 notes.md` creates the release with those notes and attaches
   both files. The token needs **Contents: read and write** on the repository. Or create the release on GitHub
   and attach both files by hand.

`bin/release.sh verify pillbox-1.3.5.zip` checks a download against the key in the code. A fork with its own
releases sets `github_repo` and its own public key in `app.release_public_key` in `config/config.php`.

## Security notes

| Area | What Pillbox does |
|---|---|
| Passwords | Hashed with PHP's `password_hash`; local logins rate-limited per username and per IP; optional two-factor sign-in covers every way of signing in (see [Signing in safely](#signing-in-safely)). |
| Forms and sessions | CSRF protection on every form; HttpOnly and SameSite cookies, Secure over HTTPS. |
| Headers | A strict Content-Security-Policy (no inline scripts or styles, no third-party assets), plus Strict-Transport-Security (over HTTPS), X-Frame-Options, X-Content-Type-Options, Referrer-Policy, Permissions-Policy, Cross-Origin-Embedder-Policy, Cross-Origin-Opener-Policy and Cross-Origin-Resource-Policy. Files Apache serves directly (CSS, JavaScript, icons) don't get them unless you add them in the server config. |
| Single sign-on | Authorisation-code flow plus PKCE; the ID token's signature, audience, issuer, expiry, nonce and tenant are all checked. |
| Data access | Every query is scoped to the signed-in user, so people only see their own data, or data shared with them. |
| Mind lock | Its own PIN, plus a passkey (WebAuthn, platform authenticators only; needs HTTPS). The origin, site, user verification and signature are all checked, and the PIN still works. Crisis contacts are never locked. |
| Encryption at rest | Private pages, authenticator secrets, connected-app tokens and photos are encrypted with `storage/app.key`. |
| Updates | Only signed releases are installed (see [Releasing](#releasing)). |

Health data is sensitive. Use HTTPS, keep the server patched, back up the database, and check what your local
data-protection rules require.

## Project layout

```
public/      web root: pages, assets (CSS, JS, logo, icons), service worker
src/         application code (auth, single sign-on, two-factor, scheduling, metrics, charts, layout, Care
             categories, Mind, sharing, mail, push, tasks, updater, demo)
bin/         cron.php: the scheduled tasks, for the command line; release.sh: build and sign releases
config/      config.example.php (template) -> copy to config.php (your settings); settings.php (Site settings)
database/    schema.sql
docs/        the user documentation, also shown in the app (Docs in the footer)
tests/       smoke test, release signing and regression tests (see Tests)
vendor/      bundled third-party code (qrcode-generator, MIT)
storage/     keys, sessions, backups, encrypted photos and caches (must be writable; back it up)
```

## License

Pillbox is free software, released under the [GNU General Public License v3.0](LICENSE). You can use, study,
change and share it. If you share it (changed or not), you must share the source code under the same licence.

Copyright (C) 2026 Michelle Findlay
