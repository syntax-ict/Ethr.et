# Amharic and Afaan Oromoo wording review, 2026-12-06

**No native speaker has read these strings.** On 2026-12-06 the owner decided that Claude's review stands
in the native reader's place for everything on [`AMHARIC-REVIEW.md`](AMHARIC-REVIEW.md), in both languages,
and asked for it to be done to the standard of a professional website localisation, with anything that reads
as machine translation corrected. This file is the record of that review: how it was done, what it changed,
what it decided to leave, and what a native reader should look at first if one ever reads the product.

It follows the two earlier reads of the announcement and news strings (the last section of the review list),
which were done the same way on the same day.

## How it was done

Every string on the review list was read against its English, in both languages:

| What | Where | Read |
|---|---|---|
| Interface strings | `src/src/lib/i18n/locales/{am,om}.json` | 1,243 keys in each language |
| Backend messages | `api/lang/{am,om}/` (`validation`, `onboarding`, `auth`, `attendance`, `approval`, `device`, `employee`, `organization`, `payroll`) | 457 keys in each language |
| Setup wizard catalogues | `api/app/Services/Onboarding/` | 425 names and descriptions in each language |

Seven Claude sessions read it: one lead and six readers, each reader with one slice. A reader could only
propose a change, with a reason; the lead read every proposal and accepted it, reworded it or refused it. The
rules every reader worked to:

- **Change only a real defect:** a meaning that differs from the English, wrong grammar (agreement, case, verb
  form, word order), a word-for-word rendering nobody would say, polite and familiar address mixed in one
  sentence, a term or spelling the rest of the product writes differently, English left in where the product
  translates that word, a lost placeholder, punctuation against the conventions below. Never a synonym, never
  a preference.
- **The product's own majority decides a term.** Before a word was called wrong, the reader looked up how the
  rest of the product says it. A word put into a replacement had to be attested in the product already, or be
  plainly standard.
- **Nothing is invented.** Where no reader was sure, the string was left and listed under *Open points* below.

## What changed

| | Amharic | Afaan Oromoo |
|---|---|---|
| Interface strings reworded | 126 | 217 |
| Interface strings where only a spelling, an abbreviation or a quotation mark was made consistent | 497 | 283 |
| Backend messages and catalogue names reworded | 45 | 71 |

The catalogues change only what the wizard proposes to a new organisation. Names an organisation already
has are its own data and are not touched. Organisation-type names live in the database and are not part of
this change.

### Errors of meaning

These are the ones where the reader was told something the English does not say.

- **Afaan Oromoo, `devices_page.every_minutes`** said the opposite: "never waits longer than :count minutes"
  for "At most every :count min".
- **Afaan Oromoo, `employees.archive.desc`** said a person "added once" for "added twice".
- **Afaan Oromoo, `employees.bulk.supervisor_rules`** said a person cannot report to someone who supervises
  them, which is the reverse of the rule.
- **Afaan Oromoo, `migration_terminals.failed`** counted terminals where the English counts people.
- **Both languages, `next_steps.hint`** said "what you need first" for "what needs you first".
- **Amharic, three calendar hints in the setup wizard** told the reader to mark a Gregorian column `(እ.ኤ.አ)`,
  which the importer does not read. They now say `(G.C.)`, which it does.
- **Afaan Oromoo, three import hints** told the reader to type translated values for gender and marital
  status and translated column headings. The importer reads the English ones, so the hints now show those.
- **Afaan Oromoo, two backend messages** printed `\x27` to the reader in place of an apostrophe.
- **Amharic, `attendance.php`** had a word that does not exist (አልተንቃ) for "is not enabled".
- **Amharic, `validation.php`** said "encrypted" for "encoded", and "data flow" for "data leak".
- **Both languages, `onboarding.php`** said "deleted from ETHR" in eight messages whose English says "archived".
- **Amharic, approvals** were called ፈቃዶች, the word for leave and permissions, in four strings.
  The dashboard card that counts them says ማጽደቅ የሚጠብቁ (awaiting approval), the wording the devices page
  already had: the longer በመጠባበቅ ላይ ያሉ ማጽደቂያዎች was cut off at a 1280px window, and the layout test said so.
- **Amharic, leave** was called እረፍት (rest) in the leave steps of Next Steps.

### Terms settled

**Amharic.** rotation የፈረቃ ዙር (not ሽክርክሪት or ማሽከርከሪያ); device and terminal መሣሪያ; match ተዛመደ (ተመሳሰለ is
synchronise); dismiss a badge አስወግድ; approvals ማጽደቂያዎች; leave ፈቃድ; pension scheme የጡረታ ዕቅድ; pension rule
የጡረታ ደንብ; custom domain የራስ ጎራ; link አገናኝ; spreadsheet የተመን ሉህ; workbook የሥራ ደብተር; system ሥርዓት; TIN
የግብር ከፋይ መለያ ቁጥር; guided setup የተመራው ዝግጅት; HR የሰው ሀብት (የሰው ኃይል is the workforce). A button takes the
plain imperative (አክል, ላክ, ቀይር); a hint, an error and a step title take the polite form.

**Afaan Oromoo.** column kolomii (the product also wrote tarjaa, utubaa and kutaa); row sarara (not toora);
save olkaa'- (kuus- is archive); download buusi; activate hojii irra oolch-; filter calaltuu; conflict
walitti bu'iinsa; badge baajii; terminal teerminaala; rotation jijjiirraa; pension soorama, scheme sirna
sooramaa; fiscal year bara baajataa; Pagume Qaammee; employer, for pension and TIN, dhaabbata; HR Qabeenya
Namaa; Gregorian Gorgooriyaa; guided setup qophii qajeelfamaa; website marsariitii; documents sanadoota;
private and public sector damee dhuunfaa, damee mootummaa. The subject of a sentence takes the nominative
(Namni 1, not Nama 1). A button takes the singular imperative; a hint, an error and a step title take the
polite plural.

### Spellings made one

**Amharic,** in the two locale files and every `api/lang/am` file: ሠራተኛ and every form of ሠራ; ሥራ; አሠሪ;
መሥሪያ; ሀብት; ኃይል; ዓይነት; ጸደቀ and its forms (not ፀ); ጽሑፍ; ሕግ; መንግሥት; ኢሜይል; ዕቅድ; ፈቃድ; አሃዝ; አምድ; ሥርዓት;
ሂሳብ; ሰርተፊኬት; መርሐግብር; ድረ ገጽ without a hyphen. `፦` replaces an ASCII colon after Ethiopic text, and `« »`
replace straight double quotes.

**Afaan Oromoo:** the apostrophe is the plain `'` everywhere (it was also written `ʼ` and `’`); yookaan is
written out (ykn stood in about 250 interface strings and 80 backend ones, beside yookaan in 66);
Piroofaayilii; interneetii; Itoophiyaa; qacarrii; dhaabbanni; affeer- with two f; `“ ”` replace straight
double quotes and the Amharic `« »` that had been copied into a few strings.

## Decided and left

- **Annual leave stays ዓመታዊ ፈቃድ.** The Labour Proclamation says የዓመት ፈቃድ. Both are correct; the first is
  what the product says everywhere and what organisations already have as a leave type.
- **Search keywords (`intent.*.phrases`) are not respelled.** They list what people type, so the common
  spelling ሰራተኛ stays there beside the standard one in the interface. The employee importer already reads
  either spelling of a column heading as the same column.
- **Three dots stay three dots** where the English has them.
- **A dated record is not rewritten.** The sections of the review list and the QA logs quote strings as they
  were on their day.
- **Amharic text that is an organisation's own content** (taglines, FAQ answers in tests and in the site
  content snapshot) is not respelled.

## Read on the live site, signed in

After the change went live, the same day, the signed-in pages of the sample organisation were read on
production in both languages, as an HR administrator: the dashboard, approvals, leave, shifts, employees, the
employee import page, attendance, devices and reports. Payroll and settings were not read; that role may not
open them. A page shows what a list of strings cannot: which word sits beside which, and what does not fit.

**Found and corrected.**

- **Amharic.** A device that is offline read መስመር ውጭ, without the ከ every other page has. "Never" on a
  device read በፍጹም where the rest say በጭራሽ. Scheduled reports were የተያዘ (held), on the reports page and in
  the report emails; they are now በመርሐግብር የተያዙ. The Rotations button and page name read ዙር ፈረቃዎች beside a
  page titled የፈረቃ ዙሮች. "0 used of 4" had lost its ውስጥ. The devices page described time clocks as time
  displays. The attendance tab Intelligence was ብልህነት (cleverness) on the tab and ኢንተለጀንስ in the page name;
  both are ግንዛቤዎች, the word its own description uses. እረፍት and ዕረፍት were both in use for a break; ዕረፍት it
  is, in eight strings and three wizard names. Friday was አርብ in the short form and ዓርብ in the long one, and
  the dashboard calendar carried its own spellings of Sunday and Friday.
- **Afaan Oromoo.** Two dashboard cards cut their labels off: Raggaasisa Eegamaa Jiru is now Raggaasisa
  Eegan, and Kaffaltii mindaa (waliigalaa) is Mindaa (waliigalaa). The dashboard link to ask for leave said
  Hojiirra oolchi (put into effect); it says Iyyadhu. Rotations had three names (Marsaalee, Naanna'iinsa,
  Jijjiirraa); all are Jijjiirraa now, and Marsaa is kept for a cycle. Columns were Utubaalee on the reports
  page and in every table menu, and filters Calallii on the reports page; they are Kolomiiwwan and Calaltuu
  as elsewhere. A shift was Dabaree in three strings beside Shiftii in 120. The attendance page Hubannoo was
  Sammuu (Intelligence) in the page name. One line spoke to the reader in the singular (si) on a page that
  uses isin.
- **Weekday names in Afaan Oromoo were English** on the shifts page, the roster, the kiosk and the phone
  punch screen. Chrome carries no Oromo weekday names, and the date formatter asked it for them. It now uses
  the names the interface already has (Dilbata to Sanbata).

**Seen and left.**

- Worked time on a shift card reads `8h` and `5h 50m` in every language, from one formatter.
- A device card joins a label and its value with a plain colon in code, so the Amharic `፦` does not appear
  there.
- A shift's Amharic name shows in the coverage chart and its English name on the card below it.
- Walqunnamtii (a connection) is written with a short u and quunnamtii (contact) with a long one, each
  consistently.
- The Amharic layout test covers fifteen pages; there is no such test for Afaan Oromoo, which is how the two
  cut-off dashboard labels went unseen.

## Open points

Nothing below is known to be wrong. Each is a place where a reader was not sure, or where the product has
two or three words for one thing and no majority to settle it. A native reader should start here.

### Setup wizard (second part) and Next Steps

| Language | Where | What a native reader should look at |
|---|---|---|
| am | `setup2.complete_commit / completing / complete_done` | 'እነዚህን ሰዎች ሙላ', 'ሰዎችን በመሙላት ላይ', 'ሰዎች ተሞልተዋል' say people are filled, where mode_complete says the people's መረጃ is completed. English says it the same way and a button would grow, so left. |
| om | `setup2.mode_complete / complete_title / completing / complete_done` | 'Namoota guutuu' is the same calque (filling people). Left for the same reason; mode_complete also drops 'already' (duraan) that same_name_all has. |
| am | `next_steps.step.leave_below_law.reason` | Says የአሠሪና ሠራተኛ አዋጁ; the app says የሠራተኛ አዋጅ in three other keys. The longer name is nearer the official title, so left. |
| am | `next_steps.step.setup_attendance_source.title` | 'ሰዎች እንዴት እንደሚመዘገቡ' can be read as how people are registered, not how they punch in. No settled verb for punch in, so left. |
| am | `next_steps.step.payroll_approve.title` | 'ማጽደቅ እየጠበቀ ነው' (awaits approving) would be more exact as መጽደቅን; understandable, left. |
| am | `setup2.changes_accept` | Value is ዋጋ here and in setup2.review_confirm, but እሴቶች in setup2.template_not_in_list. No clear majority, left. |
| am | `setup2.calendar_hint_ec / calendar_hint_every_column` | Kept (ዓ.ም) because EmployeeImportRow::CALENDAR_MARKS reads ዓም. It has no Amharic mark for Gregorian, which is why the three እ.ኤ.አ strings were changed to (G.C.). |
| om | `setup2.calendar_hint_use_ec / use_gc` | '(E.C.) tti' leaves the case ending standing alone after the bracket. The family writes it this way throughout ('CSV tti'), so left. |
| om | `next_steps.profile_item.emergency_contact, records_missing_emergency_contact.*, setup2.change_emergency_contact` | Emergency contact is quunnamtii yeroo balaa here, nama yeroo balaa waamamu in setup2 and the import page, quunnamtii ariifachiisaa on the employee page. No majority, left. |
| om | `next_steps.step.attendance_blockers.title` | Plural subject 'Rakkoolee' is not nominative although the singular title says 'Rakkoon'; Rakkooleen is not attested in the file, so left. |
| om | `next_steps.step.nationality_review.title_one` | 'Hojjetaa 1' is not nominative although the plural says 'Hojjettoonni'. Small, left. |
| om | `next_steps.step.setup_holidays.title` | Public holidays are ayyaanota uummataa on the holidays page and biyyaalessaa in payroll and marketing. Mixed in the app, so only the register was changed. |
| om | `next_steps.step.setup_attendance_source.reason` | Turn on is dandeessisaa here; the app mostly says banaa. Meaning is right, left. |
| om | `setup2.same_name_most_hint, same_name_all_desc` | Held is eegama / eegame here and qabame on the Devices page. Left, since pending is eegamaa jira by the settled terms. |

### Employees, the employee form, the import page, Accept differences

| Language | Where | What a native reader should look at |
|---|---|---|
| am | `employees.bulk.supervisor_rules` | 'report to' is rendered መታዘዝ (to obey); employee.section_job_desc says ሪፖርት ያደርጋሉ. Meaning survives, so left. |
| am | `employees.bulk.position_rules` | Adds በእጅ ('by hand'), which the English no longer has; om adds harkaan the same way. Harmless, left in both. |
| am | `employees.bulk.clear_all_matching` | 'Keep this page only' is ያዝ ('hold'); conflicts.keep_a uses አቆይ. om has qabi where conflicts use tursiisi. Understandable, left. |
| am | `employees.bulk.select_value` | 'value' is ዋጋ (also 'price'); the app mixes ዋጋ and እሴት. om Gatii has the same double sense. Also am is polite plural, om singular. |
| am | `accept_differences.result` | ተቀብሏል is active ('has accepted'); the passive would be ተቀባይነት አግኝቷል as in accept_differences.failed. Same in result_pay. Left. |
| am | `employees.add_menu.device` | Attendance terminal is መገኘት መቆጣጠሪያ መሣሪያ here, መገኘት መመዝገቢያ መሣሪያ on the import page and የመገኘት መሣሪያ in most keys. No single app term yet. |
| am | `employees.missing.emergency_contact` | Emergency contact is የአደጋ ጊዜ ተጠሪ here and on the import page, የአደጋ ጊዜ አድራሻ on the employee tabs; ተጠሪ also means 'direct report' on the dashboard. |
| am | `employee.badge_replayed` | Held punches are የተያዙ መዝገቦች in the employee.* keys and የተያዙ መገኘቶች on the Devices page and in badge_replayed_part. Noun left as found. |
| am | `employees.complete_failed` | Says ፋይሉን where the English says workbook (የሥራ ደብተር); om says Faayilii where setup2 says Kitaaba hojii. Not wrong, left. |
| om | `employees.bulk.partial_unsent` | 'a request failed' is Gaaffiin kufeef (kufe = fell); the app's word for failed is hin milkoofne. Changed in am, left in om because kufe is used for failing in 6 keys. |
| om | `accept_differences.sensitive` | 'shifted by a line' is jijjiirame ('changed'); no attested word for 'shifted' found in the files, so left. |
| om | `employees_import_page.col_badge_number` | fayyadamu is active third person ('he uses'); the passive itti fayyadamamu would match 'used on'. Left. |
| om | `employees_import_page.col_nationality` | Biyyi is nominative on a bare label (Biyya expected), and the example is the country, where the form placeholder says Itoophiyaawaa. |
| om | `employees.bulk.sign_in.result` | 'Invitations queued' is tarreeffaman ('listed'); other keys say tooratti gale or tartiibaan kaa'ame. Same in migration_logins.result. |
| om | `employees_import_page.showing_first_100_suffix` | Prefix and suffix read badly joined (Jalqaba 100 kan N tarreewwanii) and use tarree for rows, but no code reads these two keys any more, so left. |

### Attendance outcomes and conflicts, unrecognised badges, terminals, undoing a list

| Language | Where | What a native reader should look at |
|---|---|---|
| am | `attendance.conflicts.status_keep_a / status_keep_b` | ተቆይቷል as the passive of 'keep' reads oddly (it also means 'was postponed'); no certain better short form, left. |
| am | `devices_page.unmatched.warn_moves_from / warn_moves_from_other` | 'matched to' is ተገናኝቷል (connected) here while the card says ተዛምዷል elsewhere; close enough in meaning, left. |
| am | `devices_page.unmatched.* / migration_terminals.*` | A punch is መገኘት in these families but ምዝገባ on the rest of the Devices page; an app-wide choice for the lead, not changed. |
| am | `migration_undo.reason_* vs devices_page.unmatched.warn_*` | Reasons about a person use the plain masculine (አለው) in one family and the polite plural (አላቸው) in the other; left. |
| om | `devices_page.unmatched.changed_since_check, migration_terminals.held_check / held_check_one` | 'check' is ilaalcha, which first means view or opinion; the app uses it this way elsewhere, so left. |
| om | `attendance.outcome.checked_in_late / checked_out_early` | Impersonal passive (Seenameera, Ba'ameera) followed by a third person active form (barfateera, dafee); understandable, left. |
| om | `attendance.outcome.one_record_hint` | 'whichever way you punch' is only 'by whichever way'; the verb is dropped but the sense holds. |
| om | `devices_page.unmatched.confirm_title` | ':name'tti' puts an apostrophe between the name and the suffix; unusual spelling, but safe for any name, left. |
| om | `migration_terminals.*` | A terminal is meeshaa in this family and teerminaala on the Devices card; both are used across the app, left. |
| om | `devices_page.unmatched.not_a_badge_number` | Hyphen is plain sarara (also 'line'); the app has four different wordings for hyphen and no standard. |
| om | `migration_undo.reason_assigned` | Hojii kennameeraaf has the subject in the object form (Hojiin kennameeraaf would be nominative); short label, left. |
| om | `attendance.conflicts.choose_decision` | Placeholder in the singular (filadhu) where the Amharic is polite; the app's placeholders are mixed, left. |
| om | `migration_undo.inexact / loading` | 'whom it added' is eenyu, not eenyuun; the app uses eenyu akka throughout, left. |

### Lists in progress, sign-ins, webhooks, holidays, statutory rules, payroll, organisation kind

| Language | Where | What a native reader should look at |
|---|---|---|
| om | `migration_lists.mode_complete` | Namoota as jiran guutaa jira is a progressive with no subject, and already is lost; a form parallel to mode_add would be Odeeffannoo namoota duraan as jiranii guutuu. Left because setup2.complete_title (another slice) carries the identical text. |
| om | `migration_lists.badge_undone` | Dabalamni (also migration_logins.none_undone and migration_undo.*) looks like a coined noun; the usual word for an addition is dabalata. Used consistently, so left. |
| om | `migration_logins.hire_date_desc` | kaffaltiin gadhiisaa for severance pay occurs nowhere else in the app and I could not confirm it as the labour-law term. |
| om | `holidays_page.estimated_help` | ji'a hordofu can read as follow the month as well as follow the moon. addeessa would be unambiguous but is not attested in the app. |
| om | `statutory_rules.leave_sick_half_pay` | Kaffaltii guyyaa dhukkubaa walakkaa kaffalamuun hafu is hard to parse; the app says kaffaltii walakkaan for half pay. I could not write a short label I was sure of. |
| om | `statutory.payout_choose` | Tokko filadhu is singular where Amharic is polite (also settings.org_kind_choose, auth.org_kind_choose, activation_code.document_choose). Consistent across the app, so left. |
| am | `webhooks_page.last_triggered` | መጨረሻ የተነሳበት (om Yeroo dhumaa kan ka'e) renders triggered as rose; ለመጨረሻ ጊዜ የተላከበት may be closer. Left as a wording choice. |
| am | `payroll.preview_rule_unknown` | Tax and pension rates are ምጣኔዎች on the statutory rules card but ተመኖች here; ተመን is otherwise the overtime and hourly rate. |
| am | `statutory.failed` | Schedule is ዝርዝር in the export names and card text but ሪፖርት in failed, no_employer_tin and menu_label, apparently to avoid clashing with ዝርዝሮች for details. |
| am | `statutory.card_desc` | Payroll run is የደመወዝ ክፍያ here and የደመወዝ ሂደት in most of the app (24 keys). |
| am | `migration_logins.none` | የገቡት ሁሉ አስቀድመው መግባት ይችላሉ uses ገባ both for brought in and for sign in. It matches the app's wording for brought in, so left. |

### Backend messages (`api/lang`)

| Language | Where | What a native reader should look at |
|---|---|---|
| am | `am/validation.php password.mixed / lowercase / uppercase` | Upper and lower case are ትልቅ/ትንሽ ፊደል here but አቢይ/ንዑስ ሆሄ in auth.php and settings; both read correctly, so not changed. |
| am | `am/validation.php marketing_claim` | Claim is rendered ማረጋገጫ (confirmation); a closer word was not found in the app, so left. |
| am | `am/validation.php timezone` | የሰዓት ክልል here, የሰዓት ሰቅ in two frontend strings and የሰዓት ክልል in one; the app has no majority. |
| am | `am/validation.php leave_seniority_below_statutory_floor` | ትልቅ ወይም ተደጋጋሚ loses the comparative of larger or more frequent; readable, so left. |
| am | `am/validation.php uncompromised` | The proposed አፈትልኮ በወጣ መረጃ is standard Amharic for leaked data but is not attested in the app. |
| am | `am/attendance.php auto_checkout / punch_rejected, approval.php` | Correction is ማስተካከያ in one block and እርማት in the other and in approval.php; the frontend also uses both (37 against 10). |
| am | `am/employee.php import_archived, exists_archived` | These say deleted from ETHR, and so does the English of these two keys, so they were left; the onboarding keys whose English says archived are proposed. |
| am | `am/employee.php import_excel_rounded` | :attribute ቁጥሩን puts a bare field name before ቁጥሩን; readable with every field name tried, so only the word for spreadsheet is proposed. |
| om | `om/validation.php timezone` | godina yeroo is used nowhere in the app (Naannoo yeroo twice); left because the app has no settled term. |
| om | `om/validation.php extensions` | The proposed dhuma maqaa faayilii describes an extension in plain words; the app has no term for it. |
| om | `om/validation.php announcement_files_max` | A story is Oduun here and Seenaan in the announcements screens of the frontend. |
| om | `om/onboarding.php number_held_archived_named` | kan :name kuufamee keeps the old sentence shape; a reader may want kan :name isa kuufamee. |
| om | `om/onboarding.php restore_refused_no_seat` | Seat is teessoo, which is also address in 52 strings; the frontend uses teessoo for seat too (employees.restore.desc). |
| om | `om/employee.php import_excel_rounded` | naannesseera for rounded: naannessuu is rotation in the app; no attested word for rounding a number was found. |
| om | `om/auth.php otp_message` | Koodiin ... :code. has no copula (dha) after the code; left because it is an SMS text and short. |
| om | `om/validation.php subdomain_reserved` | ETHR\'n qabameera glues an instrumental -n to the product name with an apostrophe; unusual but readable. |
| am | `am/device.php serial_in_use` | Serial number is የመለያ ቁጥር here; the frontend has both መለያ ቁጥር and የተከታታይ ቁጥር. In om it is Lakkoofsi seeriyaalaa here, Lakkoofsa tartiibaa and lakkoofsa serialii in the frontend. |

### Setup wizard catalogues (`api/app/Services/Onboarding`)

| Language | Where | What a native reader should look at |
|---|---|---|
| am | `LeaveTypeCatalog.php` | sabbatical: የምርምር እረፍት is the only leave name that does not end in ፈቃድ (universities also say የሳባቲካል ፈቃድ). Not sure enough of the settled term to change it. እረፍት and ዕረፍት are both in the app (12 and 16 keys) and neither is in the normalisation list. |
| am | `IndustryCatalog.php` | Labels that drop half of the English: ሚኒስቴር (Federal Ministry), መንግሥታዊ ያልሆነ ድርጅት (no 'International Organization'), ሆቴል (no Hospitality), ጅምላ ንግድ (no Distribution). They read naturally, so left; an international organisation looking for its card will not see itself named. |
| am | `IndustryCatalog.php` | Hazard allowance የጤና ጠንቅ አበል: the health sector's own name is, I believe, የተጋላጭነት አበል; and የሌሊት ተረኛ አበል would more usually be የሌሊት ተረኝነት አበል. Neither word is in the app, so left. |
| am | `WorkforceProfileCatalog.php` | Rotation name ቀጣይ 2-2-2-2: ቀጣይ is 'Next' in 16 app keys, so it can read 'Next 2-2-2-2'; it is also a real word for continuous (ቀጣይ ምዘና). Left; ያልተቋረጠ 2-2-2-2 would remove the ambiguity. |
| am | `ProposalNameGlossary.php` | Department Head is የመምሪያ ኃላፊ / Hoogganaa Qajeelchaa, right for a zone administration; the same entry also serves TVET colleges and schools, where the app's own የክፍል ኃላፊ / Hoogganaa muummee (org.field.department_head, approval_chains.kind_department_head) would be the title. One entry cannot serve both. |
| am | `ProposalNameGlossary.php` | Billing የክፍያ መጠየቂያ names the document (an invoice) more than the department; Conductor የተሳፋሪ ረዳት is not what a bus conductor is usually called (ረዳት, ትኬት ቆራጭ). Left as debatable. |
| om | `IndustryCatalog.php` | Retail is Daldala Xixiqqaa and Small or Medium Business is Daldala Xixiqqaa fi Giddugaleessaa, so retail reads as 'small businesses' (landing.sector_retail has Daldala xiqqaa). The trade term is, I believe, daldala qinxaabaa, but it is not attested in the app and I am not sure of its spelling. Likewise Jumlaa (wholesale) is often written Jimlaa. |
| om | `IndustryCatalog.php` | Waajjira Sektara Mootummaa: 'Sektara' is usually spelled Seektara, and the app says Damee for sector. Security label uses Bulchiinsa Qabeenya Dhaabbataa for facilities management while the glossary says Faasilitii. Both left: no app usage to decide by. |
| om | `IndustryProfileResolver.php` | Head-office branch Waajjira Guddaa: the usual name is Waajjira Muummee, but Muummee is the app's word for department, so the change would mislead here. |
| om | `ProposalNameGlossary.php` | Spellings of one root that differ inside the glossary, each with only one or two app attestations so I did not pick a side: Gaggeessaa (Hojii Gaggeessaa Magaalaa) and Geggeessaa (Geggeessaa Shiftii, Geggeessaa Garee; app has geggeessa once); Hoogganaa and Hoggansa (app has both); Too'ataa and To'annoo (app has both Too'ataa and To'ataa). |
| om | `ProposalNameGlossary.php` | Ministir Deetaa (State Minister) beside Ministira; Siivil Sarviisii (Qajeelcha, Waajjira) beside the app's and PolicyProfileCatalog's Tajaajila Siivilii; Kominikeeshinii beside the app's Telekoomunikeeshinii. The first two are how the offices are named in Oromia, so left. |
| om | `WorkforceProfileCatalog.php` | standard_office description: 'nyaata saafaaf' for lunch (laaqana is the common word; neither is in the app). extended_hours description: 'walitti makamu' (mix together) for overlap, where wal irra bu'u is usual. Understandable, so left. |
| om | `PolicyProfileCatalog.php` | ethiopia_public description ends '... alatti argaman kanaaf', which can be read as 'therefore'; '... ala jiraniif' would be cleaner. Left as a style point. |
