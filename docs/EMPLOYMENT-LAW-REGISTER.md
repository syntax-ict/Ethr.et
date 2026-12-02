# Employment law register

The Ethiopian laws that shape ETHR's employee lifecycle features: what each instrument requires, where it applies, what it means for the product, and how sure we are.

**This is a software team's reading of primary texts. It is not legal advice and it does not make ETHR compliant.** Every row marked 3 needs a qualified Ethiopian lawyer or the competent authority, and rows marked 1 still need one before any feature is described to customers as compliant.

*Researched 2026-10-27 from the Federal Negarit Gazette PDFs published on [justice.gov.et](https://justice.gov.et/). The payroll rules (tax and pension rates) are in [`payroll/STATUTORY-RULES-RESEARCH.md`](payroll/STATUTORY-RULES-RESEARCH.md) and are not repeated here.*

## How to read it

| Class | Meaning |
|---|---|
| **1** | Read in the current primary text, and nothing found that amends it |
| **2** | Identified, but not fully verified: a secondary copy, an unclear status, a poor scan, or a directive not read |
| **3** | Needs qualified Ethiopian counsel or the competent authority before the product relies on it |

**Product status** says whether ETHR does something about the row today: *Built* (with the file), *Partial*, or *Not built*. Article text is paraphrased, never quoted at length.

## Who each law covers

The first decision for any lifecycle rule is which framework governs the employee. The product must not apply one framework's rule to another's employees.

| Framework | Instrument | Covers | Does not cover |
|---|---|---|---|
| Private-sector labour law | Labour Proclamation No. 1156/2019 (in force on publication, 5 Sep 2019; repeals 377/2003 and its amendments) | Contracts of employment with private employers, including recruitment (Art. 3) | Managerial employees, personal service, armed forces, police, state administration employees, judges, prosecutors, others under special laws (Art. 3) |
| Federal civil service | Federal Civil Servants Proclamation No. 1353/2025 (Federal Negarit Gazette 31st Year No. 13, 9 January 2025; repeals 1064/2017; see *Citation* below) | Federal government offices and their employees | Regional civil servants, which have their own regional laws |
| Regional civil service (Amhara, first region) | Amhara National Regional State Civil Servants Revised Proclamation No. 171/2010 *(class 2/3, see below)* | Amhara regional civil servants | Federal and private employees |
| Personal data, everyone | Personal Data Protection Proclamation No. 1321/2024 (in force on publication, 24 Jul 2024) | Private and public, federal and regional (Art. 3(3)) | |
| Public-sector pension | Public Servants' Pension Proclamation No. 1267/2022 (repeals 714/2011) | Public servants, federal **and regional** ("Government" includes the regions, Art. 2(7)) | |
| Private-sector pension | Private Organization Employees' Pension Proclamation No. 1268/2022 (repeals 715/2011 and 908/2015) | Ethiopian employees of private organisations | Domestic workers, international organisations, sole owners (Art. 3) |
| Electronic documents | Electronic Transaction Proclamation No. 1205/2020; Electronic Signature Proclamation No. 1072/2018 as amended by No. 1358/2024 | Legal effect of electronic records and signatures | Personal status, wills, court process, immovable property, powers of attorney (1205 Art. 3(2)) |

**Product consequence:** a framework is a property of the organisation, and occasionally of an employee (a public enterprise can employ under labour law; a managerial employee of a private company is outside the Labour Proclamation). ETHR records the industry and workforce profile at onboarding (`docs/INDUSTRY_TEMPLATES.md`), and until 2026-11-23 had no record of which employment framework governs an organisation, so no lifecycle rule could be framework-specific (the employee exception is recorded since 2026-11-24): the recruitment slice built on 2026-10-27 deliberately encodes none, and probation length, notice periods and selection rules are chosen by HR, not computed.

**Since 2026-11-23 the framework is a dated rule, not a field.** `employment.framework` is a row per organisation kind in `statutory_parameters`, in the `employment` domain, read through `App\Services\Payroll\StatutoryRules::framework()` ([`payroll/STATUTORY-PARAMETERS.md`](payroll/STATUTORY-PARAMETERS.md), *Domains*). The values are the cases of `App\Enums\EmploymentFramework`:

| Organisation kind (and the kinds that inherit it) | Framework | Basis | Class |
|---|---|---|---|
| `private` | `labour_proclamation` | 1156/2019 Art. 3 | 1 |
| `ngo` | `labour_proclamation` | 1156/2019 Art. 3. Art. 3(3) lets the Council of Ministers exclude religious or charitable organisations by regulation; whether one exists was not checked | 1 / 3 |
| `public_enterprise` | `labour_proclamation` | A reading: 1353 defines a government office as a budget-financed federal office, which a public enterprise is not. No express text found | 2 |
| `government` | `federal_civil_service` | 1353 Arts. 2 and 3 | 1 |
| `regional_government` | `regional_civil_service` | 1353 covers federal offices only. The one regional law seen, Amhara 171/2010, was read from a secondary copy of unknown status (see *Amhara National Regional State* below), so **the product relies on no rule for this framework** | 1 / 3 |
| `defence_police` | `unspecified` | 1156/2019 Art. 3(2)(e): special laws, not read | 3 |
| `international_organization` | `unspecified` | Nothing read | 3 |

Every row is `advisory` and unconfirmed, and an organisation's own row replaces it. A seeded row is ETHR's reading, not something the organisation recorded: a screen that shows the framework must show that it is unconfirmed. Each row starts on the date of the law it cites (the labour kinds on 5 September 2019, the two government kinds on 9 January 2025), so a kind with no row, and a date before its row begins, has **no framework**: the product then asks HR and computes nothing. Only `labour_proclamation` and `federal_civil_service` have rules this register treats as read; the Amhara rows come from a secondary copy and nothing may rely on them. The framework of an individual employee who differs from their organisation is not recorded yet; it is step 1a of the plan in [`EMPLOYEE-LIFECYCLE.md`](EMPLOYEE-LIFECYCLE.md).

## Labour Proclamation No. 1156/2019 (private employers)

| Article | Requirement (paraphrased) | Product implication | Class | Product status |
|---|---|---|---|---|
| 4(3), 6 | A contract states the type of work, place, wage rate and method, payment interval and duration; a written one also names both parties and is signed by both | Contract fields | 1 | Partial: `EmployeeContract` holds type, dates, salary and free-text terms; no generated document |
| 5, 8 | No special form is needed unless a law says so; failing Art. 6/7 does not remove the worker's rights | Warn, never block | 1 | — |
| 7(1)–(2) | Without a written contract, the employer gives a signed letter with the Art. 6 particulars within 15 days; the worker has 15 days to object | A 15-day task after hire | 1 | Not built. Next after the recruitment slice |
| 9, 10 | Default is indefinite. Fixed term only on listed grounds; two grounds are capped at 45 working days | Fixed-term contracts need a ground | 1 | Not built |
| 11(1)–(3) | Probation is optional, agreed in writing, at most 60 working days from the first day; none on re-employment for the same job | Probation counted in working days; no repeat probation | 1 | Partial: the hire asks HR whether and until when, and states no limit (`HireApplicationRequest`) |
| 11(5)–(7) | Either side may end during probation without notice or severance; working past the end concludes the contract from day one | Flag the probation end; never end employment automatically | 1 | Partial: overdue flag exists; no automatic action, by design |
| 12(7) | Keep a register of the Art. 6 particulars, rest days, holidays, leave, health (not HIV status) and injuries | Personnel register; never store HIV status | 1 | Partial |
| 12(8) | On termination, or whenever asked, give a free certificate of the type of work, length of service and wage | Certificate on exit and on request | 1 | Partial: employment letters exist (`EmploymentLetters`); not tied to exit |
| 23–25 | Termination only by law, collective agreement or agreement; agreed termination binds the worker only in writing | Written record of mutual termination | 1 | Not built |
| 26(2) | Union activity, nation, sex, religion, political view, marital status, pregnancy, disability and similar are never valid grounds | The reason list must not offer them | 1 | Not built (reasons are free text) |
| 27 | Exhaustive grounds for dismissal without notice; written reasons and date; the right lapses 30 working days after the employer knew. The absence and lateness grounds are set out in [*Absence from work*](#absence-from-work-and-returning-with-a-reason) below | Countdown from the date the employer knew | 1 | Not built |
| 31 | After probation, a worker resigns with 30 days' notice | Default resignation notice for this framework only | 1 | Not built |
| 34, 35 | Notice is written, with reasons and effective date. Employer notice is 1, 2 or 3 months by length of service | Notice calculator for this framework | 1 | Not built |
| 36–38 | Final pay within 7 working days; late payment can cost up to 3 months' wages | Final-pay deadline alert | 1 | Partial: payroll now includes a leaver up to the termination date (`PayrollEngine`, blueprint D3); no 7-working-day alert |
| 39–41, 43–45 | Severance and compensation formulas; a worker who quits without notice may owe up to 30 days' wages | Calculator, handed to payroll | 1 | Not built. Never deduct without the legal basis and an authorised decision |
| 163 | Limitation periods: 1 year general, 3 months reinstatement, 6 months wages and termination payments | A floor for keeping records, not a retention rule | 1 (as limitation) / 3 (as retention) | — |

## Federal Civil Servants Proclamation No. 1353/2025

**Citation.** Federal Civil Servants Proclamation No. 1353/2025 (Federal Negarit Gazette 31st Year No. 13, 9 January 2025; an earlier print is dated 10 July 2024 and the Ministry of Justice lists the law as 1353/2024). This register and the product said 1353/2024 until 2026-12-02, which is the Ministry's listing and not the number the later print gives.

**The prints and the date.** Two prints are known: Gazette No. 34 of 10 July 2024 (a moa.gov.et copy) and No. 13 of 9 January 2025 (an ethiolex.com copy, and the justice.gov.et file read on 2026-11-23). The two agree on every article read. When read on 2026-11-23 the cover of the earlier print read 10 December 2024 while its page footers and signature line read No. 34, 10 July 2024. The product's framework rows start on 9 January 2025, the date of the later print. What stays open (class 2) is which print is authoritative and from what date the law is in force. Art. 157(5) keeps regulations and directives made under 1064/2017 in force until replaced; those directives were not read.

**Which language is followed.** Where the Amharic and the English of 1353 disagree, the Amharic is followed. This is ruled by the owner through the development session on 2026-12-02; no counsel has signed. The ground is Federal Negarit Gazeta Establishment Proclamation No. 3/1995, Art. 2(4), as found on one unofficial copy (negarit-gazette.vercel.app); a second copy has a different article layout without the sentence, and the official text was not opened. The finding that explains the disagreement: the English of 1353's leave articles is word for word the English of the repealed Proclamation 1064/2017 (compared on 2026-12-02 against a copy of Negarit Gazette No. 12 of 15 December 2017), except working hours. So the English of those articles proves nothing about what the new law says.

| Article | Requirement (paraphrased) | Product implication | Class | Product status |
|---|---|---|---|---|
| 24 | Eligibility: age 18 to under 60, competency certificate, oath; a conviction bars for 5 years; medical certificate without an HIV test, and police clearance | Eligibility fields for civil-service tenants; never collect HIV results | 1 | Not built. The applicant form warns against recording health data |
| 27–28 | Every vacancy is reported to the Institute and advertised in public media; hiring needs a competency certificate | A civil-service recruitment step outside ETHR | 1 | Not built |
| 29 | Recruitment, promotion and transfer by competition and merit; the highest-scoring qualified candidate fills the post; Commission directives give the detail | Scored, auditable selection | 1 (directive: 3) | Partial: interview scores and every decision are recorded with the actor; no ranking rule, by design |
| 33(2) | The probation letter states position, level, salary, start date and job description, signed by the head or a delegate | Template fields | 1 | Not built |
| 33(3)–(9), 34 | Probation 6 months, extendable by 3 if below average; evaluation deadlines | Civil-service probation workflow | 1 | Not built. HR sets the date at hire |
| 49 | Promotion needs a renewed competency certificate and completed probation | Promotion eligibility check | 1 (directive: 3) | Not built |
| 51–55 | Transfer at equal salary; acting assignment at most 1 year; secondment; redeployment | Limits on personnel actions | 1 | Partial: `PersonnelAction` records acting and secondment; no limit |
| 88, 92 | The personal file's contents; the servant may see and copy it all; no third-party access without consent, a court order or a law; nothing filed without telling the servant | Self-service file view; notify on every upload | 1 | Partial |
| 97, 99, 101, 102 | Penalty scale; disciplinary committee; suspension at most 3 months in writing; limitation 6 months for simple penalties; records kept 2 or 5 years | Disciplinary workflow with timers | 1 | Partial: `DisciplinaryCase` workflow exists; no framework timers |
| 104–106, 130 | Grievance committee, written decision, Administrative Court appeal | Grievance module | 1 | Not built (the voice module's concerns are not a grievance procedure) |
| 135 | Resignation on 2 months' notice; release may be delayed up to 4 months | Different from the private 30 days | 1 | Not built |
| 141 | Retirement takes effect on the last day of the month of retirement age, with 3 months' written notice | Retirement notice at minus 3 months | 1 | Partial: `RetirementCase` exists |
| 143 | Certificate of service; may be withheld until clearance if a training bond or debt is outstanding | Certificate tied to exit clearance | 1 | Not built |

### Probation, working time and leave: read in Amharic on 2026-12-02

Read in Amharic from the text layer of two Gazette prints by the development session on 2026-12-02 (Federal Negarit Gazette 31st Year No. 13, 9 January 2025, and No. 34, 10 July 2024); not read by counsel. The two prints agree on every article below. The class is **2** throughout: the text is primary, but it was read by a language model from a text layer and no person who reads Amharic as a lawyer has checked it, and where the languages disagree the choice of the Amharic rests on one unofficial copy of Proclamation 3/1995. A row where the languages differ is marked 2 / 3. An organisation whose framework is `federal_civil_service` gets these values by the owner's ruling of 2026-12-02 (no counsel has signed); **nothing here is built**. The matching rules are LVR-FCS-01 to LVR-FCS-10 in [`LEAVE-RULES.md`](LEAVE-RULES.md).

| Article | Requirement (paraphrased) | Product implication | Class | Product status |
|---|---|---|---|---|
| 33(3) | Probation is six months on the post. It may be extended by three more months when performance is below what is required | Civil-service probation length and one extension; HR sets the date at hire today | 2 | Not built; the product computes these organisations on the Labour Proclamation's values (ruled 2026-12-02, build pending) |
| 56 | Regular hours are not fewer than 39 and not more than 48 a week, subject to a Council of Ministers regulation. This is the one leave-related article whose English changed from 1064/2017 (39 became 39 to 48) | The working-week limit for this framework | 2 | Not built; the product computes these organisations on the Labour Proclamation's values (ruled 2026-12-02, build pending) |
| 58(1), 58(2) | Overtime is paid, or compensatory rest is given, at the servant's choice. The Commission's directive sets the conditions, the rate and the compensatory rest | Overtime rules for this framework. The directive was not read | 2 (the directive: 3) | Not built; the product computes these organisations on the Labour Proclamation's values (ruled 2026-12-02, build pending) |
| 59(3) | Work on a weekly rest day is compensated with rest in the following week | Compensation by rest, not by pay | 2 | Not built; the product computes these organisations on the Labour Proclamation's values (ruled 2026-12-02, build pending) |
| 60(2), 60(3) | A newly employed servant has no right to annual leave before eleven months of service. Annual leave is not turned into money, except unused leave when service ends | Use is refused until eleven months (LVR-FCS-02); no payment in lieu except on leaving (LVR-FCS-04) | 2 | Not built; the product computes these organisations on the Labour Proclamation's values (ruled 2026-12-02, build pending) |
| 61(1), 61(2), 61(3) | One year of service gives twenty working days. One working day more for each additional year; a year's leave may not exceed thirty working days. Earlier service in federal, city administration and regional offices counts | Annual leave 20 plus one a year to a total of 30; prior public service counts (LVR-FCS-01) | 2 | Not built; the product computes these organisations on the Labour Proclamation's values (ruled 2026-12-02, build pending) |
| 62(1), 62(3) | Leave is given within the budget year by a programme. After eleven months, leave for the service given in that budget year is calculated in proportion | Proportional leave in the budget year of the first leave (LVR-FCS-02) | 2 | Not built; the product computes these organisations on the Labour Proclamation's values (ruled 2026-12-02, build pending) |
| 62(4) | One who took leave before the budget year ended and left by choice repays the pay for the time not served | A repayment on leaving by choice | 2 | Not built; the product computes these organisations on the Labour Proclamation's values (ruled 2026-12-02, build pending) |
| 63(1), 63(2), 63(3) | The head may postpone leave for not more than two budget years; it must be given in the third. On request, only the first year's leave of what was postponed is paid in money. When leave is turned into money, a day's pay is the gross monthly salary divided by thirty days | Postponement for two budget years; payment of the first postponed year; the day value gross monthly salary / 30, not basic / M (LVR-FCS-03) | 2 | Not built; the product computes these organisations on the Labour Proclamation's values (ruled 2026-12-02, build pending) |
| 64(1) | On the end of service, unused annual leave is paid, counting working days only | Payout on leaving in working days (LVR-FCS-04) | 2 | Not built; the product computes these organisations on the Labour Proclamation's values (ruled 2026-12-02, build pending) |
| 65(3), 65(4) | Thirty consecutive days before the expected date of birth and ninety consecutive days from the birth: one hundred and twenty consecutive days with pay. An early birth moves the unused prenatal days after it | Maternity 30 plus 90 (LVR-FCS-05) | 2 | Not built; the product computes these organisations on the Labour Proclamation's values (ruled 2026-12-02, build pending) |
| 65(5) | When the birth is later than the prenatal leave, the days until the birth are taken from her annual leave of that budget year, or of the next if none is left. The Labour Proclamation extends the leave instead | A late birth is covered from annual leave for a civil-service maternity type (LVR-FCS-05) | 2 | Not built; the product computes these organisations on the Labour Proclamation's values (ruled 2026-12-02, build pending) |
| 65(7), 65(8), 65(9) | A pregnancy of six months ended before prenatal leave: sixty days. Ended after prenatal leave began: the ninety days. Ended between three and six months: thirty consecutive days with pay. The English of 65(9) omits the number | Loss of a pregnancy by its stage; recorded, not built until asked | 2 / 3 | Not built; the product computes these organisations on the Labour Proclamation's values (ruled 2026-12-02, build pending) |
| 65(10) | Ten working days with pay when his spouse gives birth | Paternity 10 working days (LVR-FCS-06) | 2 | Not built; the product computes these organisations on the Labour Proclamation's values (ruled 2026-12-02, build pending) |
| 66(4) | A servant still in probation gets one month of sick leave with pay on medical evidence | The probationer's paid month (LVR-FCS-10) | 2 | Not built; the product computes these organisations on the Labour Proclamation's values (ruled 2026-12-02, build pending) |
| 66(5)(b) | A servant absent more than three consecutive days needs medical evidence; without it, not more than six days in a budget year | The evidence rule for sick leave (see the table of differences) | 2 / 3 | Not built; the product computes these organisations on the Labour Proclamation's values (ruled 2026-12-02, build pending) |
| 66(6), 66(7) | A servant past probation who proves sickness while on annual leave has the annual leave interrupted, and it resumes when the sick leave ends | Any certified sickness interrupts annual leave (LVR-FCS-09) | 2 | Not built; the product computes these organisations on the Labour Proclamation's values (ruled 2026-12-02, build pending) |
| 68 | For mourning, marriage and examinations, seven working days with pay in a budget year | One personal-leave pool of seven working days (LVR-FCS-07) | 2 / 3 | Not built; the product computes these organisations on the Labour Proclamation's values (ruled 2026-12-02, build pending) |
| 70(1) | Unpaid special leave for good cause, not more than one year, where it does not harm the office | Unpaid special leave with a one-year limit (LVR-FCS-08) | 2 | Not built; the product computes these organisations on the Labour Proclamation's values (ruled 2026-12-02, build pending) |

**Where the Amharic and the English of 1353 differ.** The Amharic is followed (ruled by the owner through the development session on 2026-12-02; no counsel has signed).

| Article | Amharic (followed) | English |
|---|---|---|
| 66(2) | Not more than six months within twelve months from the first day of the sickness, or twelve months within four years | Eight months in a year, or twelve months in four years |
| 66(3) | The first four months with full pay and the next two with half pay | Six months with full pay and two with half pay |
| 66(5)(b) | Absent more than three consecutive days: medical evidence; without it, not more than six days in a budget year | A certificate for three consecutive days, or for more than six days in a budget year |
| 68 | Seven working days with pay in a budget year, for mourning, marriage and examinations | Seven days; adds "and the like", which the Amharic does not have |
| 65(9) | Thirty consecutive days with pay for a pregnancy ended between three and six months | The same provision with the number omitted |

On every other figure the ruling uses (annual leave 20 plus one to thirty, eleven months, postponement, the day value of thirty, maternity 30 plus 90, paternity ten, unpaid leave one year, probation six months) the two languages agree.

## Absence from work, and returning with a reason

*Read 2026-11-23, for the long-absence follow-up plan. Nothing in ETHR applies any row here yet. Each is to become a dated, advisory, unconfirmed rule in the `employment` domain, never a number in code, and each stays marked unconfirmed on screen until counsel signs the row.*

**How these were read, which decides the class.** The Labour Proclamation rows come from a re-typeset copy of the Gazette on abyssinialaw.com, **English column only**: the Amharic was not readable, and the justice.gov.et and ILO copies could not be fetched. That is a secondary copy, so those rows are class 2 even where the wording is plain. The civil service rows come from the Gazette PDFs on justice.gov.et, **Amharic and English**, and are class 1 except where the two languages disagree.

**The reading of 2026-12-02 (1353).** Read in Amharic from the text layer of two Gazette prints by the development session on 2026-12-02 (Federal Negarit Gazette 31st Year No. 13, 9 January 2025, and No. 34, 10 July 2024); not read by counsel. The sources: an ethiolex.com copy of Gazette No. 13 (Arts. 33 and 56 to 70); a moa.gov.et copy of Gazette No. 34 (Arts. 65(8) to 70); and, for the comparison only, a lawethiopia.com copy of Negarit Gazette No. 12 of 15 December 2017 (Proclamation 1064/2017, repealed). The Amharic extracts with PyMuPDF; `pdftotext` does not extract it. The English of 1353's leave articles is word for word the English of 1064/2017, except working hours, so it proves nothing about the new text. **Its limits:** a language model read a text layer, and no one who reads Amharic as a lawyer has checked it; only Arts. 33 and 56 to 70 were read in Amharic on 2026-12-02, not the whole proclamation; the two prints agree on every article read but only the second was read for Arts. 33 and 56 to 65(7); the Commission's directives were not read; the choice of the Amharic where the languages differ rests on Proclamation 3/1995, Art. 2(4), as found on one unofficial copy (negarit-gazette.vercel.app; a second copy, metaappz, has a different article layout without the sentence) and the official text was not opened. Because of this the 1353 rows added on 2026-12-02 are class 2, and 2 / 3 where the languages differ. The other 1353 rows keep the class they have in their own tables.

**A correction worth keeping.** The absence ground usually quoted for private employers, *five consecutive working days, or ten in a month, or thirty in a year*, is **not in 1156/2019**. It appears to be the repealed 377/2003 wording (not verified). A feature built from memory would have encoded repealed law.

### Private employers: Labour Proclamation No. 1156/2019

| Article | What it says (paraphrased) | Product implication | Class |
|---|---|---|---|
| 27(1)(b) | Absence from duty for a total of five days in a six-month period, while being warned in writing, where the absence cannot be classified as any leave under the Proclamation | **The written warning is part of the ground.** Count absent days in a rolling six months; an absence settled as any leave does not count; record each warning | 2 |
| 27(1)(b), case law | The Cassation Bench (File No. 271726, seven judges, one dissent) is reported to hold that five or more consecutive working days outside recognised leave allow termination without a prior warning, overruling File 249795 (1 August 2024), which had required a warning for each day | A second, separate ground. **Neither judgment was read**; both are known only from law firm reports | 3 |
| 27(1)(a) | Lateness eight times in six months while warned in writing, unless justified by collective agreement, work rule or contract | Same shape as the absence ground; not planned yet | 2 |
| 27(1)(j) | Absence due to a court sentence of more than thirty days is itself a ground | Not a good cause; HR decides | 2 |
| 27(2), 27(3) | Written statement of the reasons and the date; the right lapses thirty working days after the employer knew | Show the countdown; never act on it | 1 (already in the table above) |
| 27 chapeau, 27(1)(k), 134(1), 135(2) | "Unless otherwise determined by a collective agreement"; further grounds by collective agreement only; a term less favourable to workers than the Proclamation is void, and the more favourable of the two applies | An organisation may record its own, more lenient rule and name its source. Never a stricter one | 2 |
| 2(6), 15 | Work rules cover disciplinary measures and their enforcement, subject to the Proclamation | The organisation's own warning steps are work rules | 2 |
| 17(2), 18, 22 | Suspension interrupts the duty to work and to pay; it is not termination. Grounds include unpaid leave granted at the worker's request, and detention of up to 30 days where the employer is told within 10 days or should know. The worker reports the working day after it ends | **An unauthorised absence must never be recorded as unpaid leave**: that is a suspension the employer granted, and it removes the day from 27(1)(b). Detention is a good cause | 2 |
| 34(2), 34(4) | A termination notice is handed to the worker; if the worker cannot be found or refuses it, it is posted on the workplace notice board for ten consecutive days. A notice issued while the contract is suspended is void | Record how a notice was delivered, with posting dates. Warn before issuing anything to someone whose contract may be suspended | 2 |
| 81, 83, 84 | Three working days paid for marriage or the death of a listed relative; up to five days unpaid for exceptional events, twice a budget year; paid time to appear before a labour body, to vote or to be a witness. The worker gives supporting evidence when the employer asks | Good causes, each with its evidence | 2 |
| 85, 86 | After probation only. Six months in any twelve from the first day of sickness: one month full pay, two months half, three months unpaid. The worker tells the employer the day after the absence unless that is impractical; a valid certificate from a recognised medical facility | Built (`SickLeaveTiers`), but applied to every organisation kind, which is wrong for civil servants. A month is the larger of the working days per month and ceil(13 x S / 12), S the days the person is scheduled in the 28 days from the first day, stored per period, from 2027-01-01 (`LVR-SICK-07`); sick days in probation are unpaid when the organisation switches the setting on (`LVR-SICK-11`); both ruled by the owner through the development session on 2026-12-01; no counsel or accountant has signed. The next-day notice is not applied. Rules: [`LVR-SICK-01` to `LVR-SICK-14`](LEAVE-RULES.md#9-sick-leave); the counting and the month are Decided or Implemented, the window and the civil-service tiers (`LVR-SICK-05`, `-12`) are Undecided | 2 |
| 59 | Deductions only by law, collective agreement, work rules, court order or written agreement; without written consent, at most one third at one time. **No article on recovering wages already overpaid was found** | Pay for a month already released cannot be taken back by the product. Counsel and the accountant decide | 2 / 3 |
| 3(2)(c) | Managerial employees are outside the Proclamation | An employee can be outside their organisation's framework | 2 |

**Arts. 77 and 79 have no row here.** Annual leave and its seniority step (Art. 77) and postponement of leave (Art. 79) were not read for this register. The product's rules for them are [`LVR-ENT-02`, `LVR-ENT-03`](LEAVE-RULES.md#2-entitlement) and [`LVR-CARRY-03`, `LVR-CARRY-04`](LEAVE-RULES.md#4-carry-over) in the leave rule register, all Undecided until counsel reads the articles.

### Federal civil servants: Proclamation No. 1353/2025

| Article | What it says (paraphrased) | Product implication | Class |
|---|---|---|---|
| 138(4) | A servant past probation who is absent seven consecutive working days for unknown reasons may be terminated after being called to report by two consecutive notices of seven days each. The Amharic says the servant *is dismissed*; the English says *may* | Two call notices, seven days apart, after the seventh working day. **Under 1064/2017 Art. 86(4) it was ten days and two ten-day notices.** | 1 (may or must: 3) |
| 138(4), medium | The article says only "by notice" | Notice board, newspaper or letter is the office's choice; record which | 2 |
| 138(5) | Reports within one month of the first day of absence: reinstated to the same position, subject to whatever measure the head takes after examining the reason | Show the one-month date on the case | 1 |
| 138(6) | Already dismissed, but reports within three months with sufficient evidence of force majeure: may be reinstated to a similar vacant post, on the head's authorisation | Show the three-month date; evidence required; discretionary | 1 |
| 138(7) | A probationer absent fifteen days for unknown reasons is terminated without further formality | A separate rule for probation | 1 |
| 138(1) to (3) | Force majeure: tell the institution within one month; once verified, the post is held for three months. Detention over three months with evidence of acquittal: reinstated to any vacant post at the previous salary | Good causes with their own deadlines | 1 |
| 98(1), 98(4) | Tardiness is named. Unjustified absence of three or more days, or not keeping office hours, is a rigorous offence where the servant has not reformed after simple penalties | The disciplinary route, separate from 138 | 1 |
| 97, 99, 101, 102 | Penalty scale, committee, suspension, limitation: already in the table above. Add: the head may reject the committee's recommendation (99(3)); 102(4) makes the official liable after one year in the English and six months in the Amharic | Record the committee's recommendation beside the head's decision | 1 (102(4): 3) |
| 66(2), 66(3) | **The two languages disagree, and the Amharic is followed** (ruled by the owner through the development session on 2026-12-02; no counsel has signed). Amharic: after probation, not more than six months within twelve months from the first day of the sickness, taken together or apart, or twelve months within four years; the first four months on full pay and the next two on half pay. English: eight months in a year or twelve months in four years; six months on full pay and two on half. The English is word for word 1064/2017 Art. 43. Neither has an unpaid tier | **Today these servants are computed on the Labour Proclamation tiers** (1 month full, 2 half, 3 unpaid in twelve months). The ruling is that they get four months full and two half; ruled, build pending. Rule: LVR-SICK-12 | 2 / 3 (the Amharic read by the session, not by counsel; which language prevails rests on one unofficial copy) |
| 66(5), 67 | Tell the office as soon as possible. For Art. 66(5)(b) see the table of differences below. Art. 67 was read on 2026-11-23 only | Evidence rule differs from the private one | 2 / 3 |
| 68, 69 | Art. 68: seven working days a year in total for mourning, marriage and examinations in the Amharic (the English says seven days and adds "and the like"); see the table below. Art. 69: paid leave for the time a court or other summons takes (read 2026-11-23) | Good causes | 2 |
| 11 | Salary is paid monthly to servants found on the job. Deductions only on written consent, a court order or a provision of law; under a court order or law, at most one third | The nearest text to "no work, no pay". No day-by-day deduction rule was found. A sick day in probation withheld under `LVR-SICK-11` is a deduction the organisation chooses by a setting, off by default; it is not the day-by-day rule this row looks for | 1 |

### What follows for the product

- **Two frameworks, two different shapes.** One has a cumulative ground with a warning and a consecutive ground from case law; the other has a consecutive ground, call notices and two return windows. A rule therefore has to be a list of entries with a shape, not a threshold.
- **A person decides.** Every row above gives the employer or the head a discretion. Nothing is to be issued, deducted or ended by a timer ([`EMPLOYEE-LIFECYCLE.md`](EMPLOYEE-LIFECYCLE.md), rule 3).
- **An unauthorised absence is not leave.** It needs its own outcome: unpaid, still counted toward a ground, never called leave.
- **Returning with evidence is settled by the cause**, and the cause decides the pay through the leave type: sick leave by its tiers, a summons or a family event paid, detention unpaid and suspended.

## Personal Data Protection Proclamation No. 1321/2024

The regulator is the Ethiopian Communications Authority (Art. 2(36)). The existing breach runbook, [`operations/DATA-BREACH-RESPONSE.md`](operations/DATA-BREACH-RESPONSE.md), already applies Arts. 43–44. What ETHR itself must register, sign and keep under this Proclamation (registration with the Authority, the DPO, the DPA with each customer, the record of processing, the impact assessment) is tracked in [`legal/LEGAL-REGISTRATION-REGISTER.md`](legal/LEGAL-REGISTRATION-REGISTER.md), not here: this register is about what the law asks of the product's features.

| Article | Requirement (paraphrased) | Applied in the recruitment slice | Class |
|---|---|---|---|
| 6 | Purpose limitation, minimisation, storage limitation, security | The applicant record holds name, contact, source and what they sent; the form tells HR not to record health, religion, ethnicity or political views | 1 |
| 7(2) | A lawful basis is needed; steps before a contract are one | Recording an applicant is a pre-contract step. **Which basis each tenant relies on is the tenant's call as controller** | 1 / 3 |
| 2(5), 9 | Sensitive data (health, biometrics, religion, ethnicity, political views, convictions) is prohibited without a listed exception | Not collected by the slice | 1 |
| 15, 50 | Keep only as long as the purpose needs, then destroy irreversibly | HR can erase a rejected or withdrawn applicant's personal details (`POST /job-applications/{id}/erase`). **No automatic period**: no statute found sets one, and choosing one is the owner's or each tenant's decision | 1 / 3 |
| 22 | Locally collected personal data is stored on a server in Ethiopia | ETHR is hosted by Ethio Telecom. Offshore backups or processors need review | 1 / 3 |
| 24 | An information notice at collection | **Not built for applicants.** A tenant collecting applications needs one; ETHR has no applicant-facing form yet | 1 |
| 25–32 | Access, rectification, erasure, objection, no solely-automated significant decisions | Erasure: built for closed applications. Automated decisions: none exist, nothing scores or rejects on its own | 1 |
| 40 | A DPO is mandatory for government bodies and large-scale sensitive processing | Civil-service tenants need one | 1 |
| 46 | Keep a record of processing, including who **read** personal data | Writes are audited; **reads of an application are not**. Gap recorded in the plan | 1 (period: 3) |

## Pension proclamations

| Instrument, article | Requirement | Product implication | Class |
|---|---|---|---|
| 1267/2022 Art. 4(2)(b); 1268/2022 Art. 4(2) | Register a new employee with the pension administration within 60 days of employment | An onboarding task after hire, per framework | 1 |
| 1267/2022 Art. 18(1)(c); 1268/2022 Art. 18 | Retirement age 60 from the birth date registered at first employment; later changes not accepted | Lock the date of birth used for retirement | 1 |

## Electronic documents and signatures

Electronic Transaction Proclamation No. 1205/2020 gives electronic records and signatures legal effect, with conditions: no one can be forced to use them (Art. 4); "writing" requirements are met electronically (Arts. 7–8); a reliability test for signatures (Art. 9); a seal needs a digital signature (Art. 10); retention electronically is allowed if the record is unaltered and its origin and time are known (Art. 14). Amendment No. 1358/2024 to the Electronic Signature Proclamation only adds regulation-making powers. The base text of 1072/2018 was **not read** (class 2).

**Product consequence:** ETHR must not describe any contract, letter or certificate it produces as legally signed. Whether a given HR document is valid electronically is class 3.

## Amhara National Regional State

Proclamation No. 171/2010 was read **only from a secondary copy** (chilot.wordpress.com): probation 6 months evaluated every 3 months (Art. 20), resignation on one month's notice (Art. 76). **Whether it is still in force, or has been replaced, is unknown.** No authoritative regional source was reachable. Nothing in ETHR relies on it, and nothing should until the regional Bureau or counsel confirms the current text.

## Federal discipline and grievance

Proclamation 1353/2025 Arts. 96–106 and 130 now set the core rules (class 1). Council of Ministers Regulation No. 77/2002 is listed "In Force" on justice.gov.et, but it was made under Proclamation 262/2002, which has been repealed, and 1353 Art. 157(5) preserves only instruments made under 1064/2017. Whether 77/2002 still applies, or a Commission directive replaced it, is **class 3**.

## Could not verify

- The base text of Electronic Signature Proclamation 1072/2018.
- Which Gazette print of 1353/2025 is authoritative (No. 13 of 9 January 2025 or No. 34 of 10 July 2024), and from what date the law is in force.
- The current Amhara civil service law.
- Whether Regulation 77/2002 still governs federal discipline; every Civil Service Commission directive on recruitment, promotion, discipline and transfer.
- **Any statutory retention period for employment or applicant records.** None found in 1156, 1353 or 1321; only limitation periods and 1205 Art. 14's "as long as the paper equivalent". Tax and pension record-keeping periods were not checked.
- PDPP registration rules, the read-log retention period, and whether ETHR itself must register as a processor (Authority directives not read).
- Any amendment to 1156/2019 after 2019: none listed on its justice.gov.et page; not independently confirmed.
- Eight directives counted but not shown on the Ministry of Justice labour listing (29 counted, 21 listed).
- **The Amharic text of 1156/2019**, anywhere. Every Labour Proclamation row in *Absence from work* rests on the English column of a re-typeset copy.
- **Cassation Files 271726 and 249795.** Known only from two law firm reports; the decision date of 271726 was not given.
- **Whether the Amharic of 1353 really prevails** is ruled, not verified: the owner ruled on 2026-12-02 that it is followed (Arts. 66, 102(4) and 138(4) included), no counsel has signed, and the ground is Proclamation 3/1995 Art. 2(4) as found on one unofficial copy. The official text of 3/1995 was not opened.
- **Regional civil servants.** The leave values of any regional civil service law, and whether a region follows 1353. No ruling; nothing relies on them.
- **The Civil Service Commission directives** that 1353 leaves the rates and conditions to (Art. 58(2) overtime and compensatory rest, and others). Not read.
- **Twelve months in four years** (Art. 66(2)): how a period of four years is counted. The ruling is a line for the approver, with no refusal and no change to pay.
- **A read of the Amharic by a person** who reads it as a lawyer, and counsel's signature on the 2026-12-02 ruling.
- The medium of the 1353 Art. 138(4) call notices, and the hearing procedure: Art. 94(3) leaves procedure to a regulation that was not read.
- Salary during a civil servant's detention, back pay on acquittal, and any day-by-day deduction for unauthorised absence.
- Whether "five days" in 1156/2019 Art. 27(1)(b) and "fifteen days" in 1353 Art. 138(7) are working days or calendar days.
- Whether a regulation under 1156/2019 Art. 3(3) excludes religious or charitable organisations.
- That public enterprise employees fall under the Labour Proclamation: inferred from the definitions, not read as an express rule.

## Sources read

| Instrument | Where |
|---|---|
| 1156/2019 | justice.gov.et/en/law/labour-proclamation/ and its Gazette PDF |
| 1353/2025 (listed as 1353/2024) | justice.gov.et/en/law/federal-civil-servants-proclamation-5/ and its Gazette PDF |
| 1321/2024 | justice.gov.et/en/law/personal-data-protection-proclamation/ and its Gazette PDF |
| 1267/2022 | justice.gov.et/en/law/public-servants-pension-proclamation/ and its Gazette PDF |
| 1268/2022 | justice.gov.et/en/law/private-organization-employees-pension-proclamation/ and its Gazette PDF |
| 1205/2020 | justice.gov.et/en/law/electronic-transaction-proclamation/ and its Gazette PDF |
| 1358/2024 | justice.gov.et/en/law/electronic-signature-proclamation/ (the amendment) and its Gazette PDF |
| Reg. 77/2002 | justice.gov.et listing and its PDF (poor scan) |
| Labour and employment listing | justice.gov.et/en/sector/labor-employment-sector-specific-regulations/ |
| Amhara 171/2010 | chilot.wordpress.com (secondary host) |
| 1156/2019, absence and leave articles (2026-11-23) | abyssinialaw.com/dds/new-labour-proclamation-proclamation-no-1156-2019/download (re-typeset Gazette copy, English column) |
| 1353/2025, Gazette No. 13 and No. 34, Amharic text layers (2026-12-02) | ethiolex.com copy of Gazette No. 13 (Arts. 33, 56 to 70); moa.gov.et copy of Gazette No. 34 (Arts. 65(8) to 70) |
| 1064/2017, Negarit Gazette No. 12 of 15 December 2017, for the comparison with the English of 1353 (2026-12-02) | lawethiopia.com copy |
| Proclamation 3/1995 Art. 2(4), which language prevails (2026-12-02), one unofficial copy | negarit-gazette.vercel.app |
| 1353, two prints (2026-11-23) | justice.gov.et/wp-content/uploads/2025/07/1353.pdf (English); justice.gov.et/wp-content/uploads/2025/01/አዋጅ-ቁጥር-1353-2017.pdf (Amharic and English, Gazette 31st Year No. 13) |
| 1064/2017, for comparison only: repealed | justice.gov.et/wp-content/uploads/2025/02/አዋጅ-ቁጥር-1064-2010.pdf |
| Cassation File 271726, as reported | dablolawfirm.com/ethiopian-cassation-court-clarifies-dismissal-rules-for-five-days-absence/ |
| Cassation File 249795, as reported | dmethiolawyers.com (article on written warnings for each day of absence under Art. 27(1)(b)) |
