# `LEGALLY READY TO TRADE = NO`

**As of 2026-11-25.** The one register that decides whether ETHR is registered, protected and contracted to sell to Ethiopian organisations. It sits beside [`../deployment/CUTOVER-CHECKLIST.md`](../deployment/CUTOVER-CHECKLIST.md) and works like it, but decides something else: that register says whether the site can go live, this one whether the business may take money and personal data. Passing one does not pass the other.

> **DRAFT — NOT LEGAL ADVICE.** The legal points below come from reading the Proclamations, mostly in their English text, for this product. Counsel has not confirmed them. Each carries a confidence class:
> - **1**: read in the Proclamation's own text.
> - **2**: from a secondary source, or a text not fully read.
> - **3**: needs counsel.
>
> Fees, forms and processing times change, and none are quoted. Ask the authority on the day.

## The owner's starting position (2026-11-25, updated 2026-12-01)

| Fact | Value | What follows |
|---|---|---|
| Who owns ETHR | **Syntax Technology; ETHR is its product and brand. No separate company** | Owner decision, confirmed on 2026-12-01 against a recommendation for a separate company. See L1 |
| Legal form of Syntax Technology | **Sole proprietorship, trading since 2012 E.C. (2019/20 G.C.)**, capital ETB 600,000 (owner, 2026-12-01) | The owner is **personally** liable for everything ETHR does, including a breach of payroll, identity or biometric data. See L1 |
| Syntax Technology's lines of business (owner, 2026-12-01) | **Computer training; printing and advertising; software development**, of which ETHR is part | One owner's assets stand behind all three. The trade licence includes software development, design and implementation. See L3 |
| Tax registration (owner, 2026-12-01) | TIN held; **VAT-registered**, effective "September 1/2018" | ETHR's sales are Syntax Technology's VAT-able sales, so its invoices must become tax invoices. See L29 and L30. The numbers are kept outside the repository |
| Who wrote the code | The owner, **plus contractors or staff** | Each contributor's work must be assigned in writing. Until it is, that part is not demonstrably the business's. See L4 |
| First customers | Government bodies and private employers, equally | Two lawful-basis routes for biometrics, and two contract instruments. See L9 and L13 |

## States

| State | Means |
|---|---|
| **PASS** | Done, with the document, certificate or receipt held. The evidence column says where (outside the repository: certificates are not committed) |
| **OWNER ACTION** | Only the owner can do it, at an authority or with a signature |
| **OWNER DECISION** | Needs a choice, not a filing |
| **COUNSEL REVIEW** | A draft exists in this folder; a lawyer must read it before it is used |
| **BLOCKED** | Waiting on another row, named |
| **FAIL** | Checked, and the answer was no |

**No row moves to PASS on the strength of a draft, a merged pull request or a green CI run.** PASS needs the signed or issued document.

## The register, in the order to do it

**What to do this week, and the record to sign for each decision, is in [`OWNER-ACTION-PLAN.md`](OWNER-ACTION-PLAN.md)** (2026-12-01). This register still decides what is done.

The order is a dependency chain, not a ranking of importance. Why it differs from the first proposal is set out under [*Why this order*](#why-this-order).

### Stage 1: the entity

| # | Item | State | Evidence held | What closes it | Authority | Who |
|---|---|---|---|---|---|---|
| L1 | **The legal form that owns ETHR** | OWNER ACTION: decided 2026-12-01, record to sign | To sign: decision record, [`OWNER-ACTION-PLAN.md`](OWNER-ACTION-PLAN.md) §3.1 | **Owner decision, 2026-12-01: Syntax Technology, the sole proprietorship, stays the business that owns and sells ETHR; ETHR is its product. No separate company.** What was recommended instead, and why, is recorded in the plan §1: a separate one-person PLC (Commercial Code, Proclamation 1243/2021, class 2) to ring-fence ETHR's data-protection exposure, which 1321/2024 sets at administrative fines reported at up to 4% of turnover (Art. 60, class 2) and imprisonment (Art. 64, class 2). With a sole proprietorship that exposure falls on the owner personally and on the training and printing businesses. The owner accepts it. The mitigations are in the plan §1. Revisit if a trigger in the plan §1 occurs | Ministry of Trade and Regional Integration, or the regional trade bureau | Owner |
| L2 | TIN for Syntax Technology | PASS, owner 2026-12-01 | TIN held. The number and certificate are kept outside the repository (README rule 4: a sole proprietor's TIN identifies a person) | TIN certificate | Ministry of Revenues | Owner |
| L3 | Trade licence covering the activities ETHR actually performs | OWNER ACTION | Syntax Technology's licence includes **software development, design and implementation** (owner, 2026-12-01) | Confirm with the trade bureau that this covers selling ETHR as a hosted subscription service (software as a service), installing attendance terminals on site, and processing customers' employee data. If it does not, add the activity. Check the activity codes with the trade bureau rather than this list | Trade bureau | Owner |
| L4 | Domain `ethr.et` registered to the entity, not to a person | OWNER ACTION | — | Registrant record naming Syntax Technology (and, after L1, the PLC). A domain held by an individual is the most common way a business loses its own name | Ethio Telecom (`.et` registry) | Owner |
| L5 | Bank account in the entity's name, the one printed on invoices | OWNER ACTION | — | Account confirmation. ETHR is paid by manual bank transfer only (`BillingService`; the account details come from `platform_settings`), so the account on every invoice must be the entity's | Bank | Owner |

### Stage 2: owning what is sold

| # | Item | State | Evidence held | What closes it | Authority | Who |
|---|---|---|---|---|---|---|
| L6 | Founder's assignment of ETHR's code, design and documentation to the entity | PASS: nothing to sign while L1 holds | Template, for later: [`IP-OWNERSHIP-AND-ASSIGNMENT.md`](IP-OWNERSHIP-AND-ASSIGNMENT.md) §A | **While Syntax Technology is a sole proprietorship, the business and the owner are the same person**, so the owner's own work is already the business's. The deed becomes due only if ETHR is ever moved into a company | — | Owner |
| L7 | Assignment from **each** contractor or member of staff who contributed code, design or content | OWNER ACTION | Template: [`IP-OWNERSHIP-AND-ASSIGNMENT.md`](IP-OWNERSHIP-AND-ASSIGNMENT.md) §B; contributor checklist §C | One signed assignment per contributor, covering past work and future work, held outside the repository. The checklist in §C lists them by role. **A contributor who will not sign is a finding**: record what they wrote, so it can be rewritten | — | Owner |
| L8 | Trade-secret measures | OWNER ACTION | Private repository | Signed NDAs with everyone who has seen the code; access removed when someone leaves ([`../operations/CUSTODY.md`](../operations/CUSTODY.md) already reviews credential holders quarterly; extend it to repository access) | — | Owner |
| L9 | Third-party licence obligations | COUNSEL REVIEW | [`THIRD-PARTY-LICENSES.md`](THIRD-PARTY-LICENSES.md) | Counsel reads the three unusual licences (LGPL `dompdf`, Hippocratic-2.1 `react-leaflet`, FSL `@sentry/cli`) and confirms the notice is sufficient | — | Owner, counsel |

### Stage 3: the brand

| # | Item | State | Evidence held | What closes it | Authority | Who |
|---|---|---|---|---|---|---|
| L10 | Trademark search for **ETHR** | OWNER ACTION | Brief: [`TRADEMARK-FILING-BRIEF.md`](TRADEMARK-FILING-BRIEF.md) | Search result from EIPA. Do this **before** spending more on the brand: "ETHR" may be read as short for "Ethiopia HR", which is descriptive, and an objection is a real risk | Ethiopian Intellectual Property Authority (EIPA) | Owner or agent |
| L11 | Trademark application: ETHR word mark, and the logo, Class 42 | BLOCKED on L10 | Brief, as above | Filing receipt, then registration certificate. File in Syntax Technology's name, the business that owns ETHR (L1) | EIPA | Owner or agent |

### Stage 4: personal data

| # | Item | State | Evidence held | What closes it | Authority | Who |
|---|---|---|---|---|---|---|
| L12 | Record of processing | COUNSEL REVIEW | [`RECORD-OF-PROCESSING.md`](RECORD-OF-PROCESSING.md) | Counsel confirms. Art. 46 requires a record (class 1); it is also what registration asks you to describe | — | Owner, counsel |
| L13 | Data protection impact assessment for attendance monitoring | COUNSEL REVIEW | [`DPIA-ATTENDANCE-MONITORING.md`](DPIA-ATTENDANCE-MONITORING.md) | Counsel confirms; the owner signs off the residual risk. Art. 47 requires one before high-risk processing, including large-scale sensitive data (class 2) | — | Owner, counsel |
| L14 | Data Processing Agreement template, both versions | COUNSEL REVIEW | [`DATA-PROCESSING-AGREEMENT.md`](DATA-PROCESSING-AGREEMENT.md) | Counsel approves. **Needed before the first customer processes real employee data, not at the end**: Art. 16(3) requires the processor to act under a written contract (class 1) | — | Owner, counsel |
| L15 | Sub-processor list | COUNSEL REVIEW | [`SUB-PROCESSORS.md`](SUB-PROCESSORS.md) | Counsel approves. The SMTP provider and the backup storage provider are `[confirm]` | — | Owner |
| L16 | **Keep backups in Ethiopia** | PASS (code), 2026-11-25. **Owner decision 2026-12-02: off-host copies stay off** | Decided 2026-11-25: production refuses uploads to Google Drive and keeps it restorable. Built in `App\Support\BackupResidency`; pinned by `api/tests/Feature/BackupResidencyTest.php`; [`../deployment/BACKUP-RESTORE.md`](../deployment/BACKUP-RESTORE.md) → *Storage in Ethiopia*. To sign: location statement, [`OWNER-ACTION-PLAN.md`](OWNER-ACTION-PLAN.md) §3.4. **2026-12-02:** no storage is stated to be in Ethiopia, so production keeps refusing off-host copies and backups stay on the host only. Next: contract storage physically in Ethiopia, then state it in the console | Art. 22(1) requires personal data collected in Ethiopia to be stored on a server or data centre in Ethiopia (class 1). In production a backup now goes only to storage someone has **stated** to be in Ethiopia, and never to Drive. **What remains is the statement itself:** the owner confirms, with the provider's contract, that the configured storage is in Ethiopia before ticking the box. A false tick defeats the rule | ECA | Owner |
| L17 | Registration with the Ethiopian Communications Authority, **as processor** (customers' employee data) and **as controller** (ETHR's own customers, billing and enquiries) | BLOCKED on L12 | To sign: letter to the Authority, [`OWNER-ACTION-PLAN.md`](OWNER-ACTION-PLAN.md) §3.5 | Registration certificate. Registration is required before processing (Art. 33, class 2); certificates last two years and must be renewed (Art. 35, class 2). The registration directive's requirements and fees were not found online: ask the Authority. **Register Syntax Technology**, the business that holds the contracts (L1) | Ethiopian Communications Authority (ECA), the Authority under Art. 2(36) (class 1) | Owner |
| L18 | Designate a Data Protection Officer and give the Authority the contact | OWNER DECISION | To sign: designation record, [`OWNER-ACTION-PLAN.md`](OWNER-ACTION-PLAN.md) §3.2 | A named role and a contact published in the Privacy Policy. Art. 40 makes a DPO mandatory for government bodies and for large-scale processing of sensitive data ([`../EMPLOYMENT-LAW-REGISTER.md`](../EMPLOYMENT-LAW-REGISTER.md) class 1). ETHR processes biometric selfies and identity numbers for many organisations, so assume it applies. The owner can hold the role at first; record the conflict, since the DPO reviews the owner's own decisions | ECA | Owner |
| L19 | Renewal of L17 | BLOCKED on L17 | — | A calendar entry two months before the certificate expires | ECA | Owner |
| L20a | Erasure at the end of a contract | PASS (code), 2026-11-25 | `App\Services\Tenancy\OrganisationErasure`, `ethr:erase-organisation` and the `erase-organisation` maintenance task; pinned by `api/tests/Feature/Tenancy/OrganisationErasureTest.php`; [`../operations/TENANT-DELETION.md`](../operations/TENANT-DELETION.md) | DPA §10 can now be kept as written (Art. 50, class 2). Run `./scripts/gates.sh mysql` before the first real erasure; the suite proves it on SQLite | — | Owner |
| L20 | Breach response adopted | OWNER ACTION | [`../operations/DATA-BREACH-RESPONSE.md`](../operations/DATA-BREACH-RESPONSE.md), drafted 2026-10-17. To sign: adoption record, [`OWNER-ACTION-PLAN.md`](OWNER-ACTION-PLAN.md) §3.3 | The owner adopts it in writing and names who acts | — | Owner |

### Stage 5: customer contracts and public text

| # | Item | State | Evidence held | What closes it | Authority | Who |
|---|---|---|---|---|---|---|
| L21 | Privacy Policy (public site) | COUNSEL REVIEW | `src/src/lib/legal/documents.ts` (`privacyEn`), banner on | Counsel approves; `OWNER_SUPPLIED_FACTS` filled in; `LEGAL_REVIEW_REQUIRED` set to `false` | — | Owner, counsel |
| L22 | Terms of Service (self-serve trial) | COUNSEL REVIEW | `documents.ts` (`termsEn`) | As L21. The liability section is deliberately unfinished and must be written by counsel | — | Owner, counsel |
| L23 | Master Subscription Agreement and order form (government and business buyers) | COUNSEL REVIEW | [`MASTER-SUBSCRIPTION-AGREEMENT.md`](MASTER-SUBSCRIPTION-AGREEMENT.md) | Counsel approves. Government buyers contract on their own procurement forms, so the MSA is written to sit inside one as an annex as well as to stand alone | — | Owner, counsel |
| L24 | Service Level Agreement | COUNSEL REVIEW | [`SERVICE-LEVEL-AGREEMENT.md`](SERVICE-LEVEL-AGREEMENT.md) | Counsel approves. Commits to support and restore times, not uptime, until `CUTOVER READY = YES` and the restore rehearsal on the real host has passed | — | Owner, counsel |
| L25 | Biometric data policy and consent form | COUNSEL REVIEW | [`BIOMETRIC-DATA-POLICY.md`](BIOMETRIC-DATA-POLICY.md) | Counsel approves; Amharic translation by a human (L27) | — | Owner, counsel |
| L26 | Acceptance of the terms recorded at sign-up | PASS, 2026-11-25 | Sign-up requires `accept_terms` (`RegisterTenantRequest`). `tenants.terms_accepted_version`, `_at` and `_by` record what was accepted, and a `tenant.terms_accepted` audit row records the IP and browser. Pinned by `api/tests/Feature/Auth/RegisterTest.php`; the version is shared with the pages by `src/src/test/legal-version.test.ts` | Done for new sign-ups. **Open:** organisations that registered earlier show *not recorded*, and a new owner after an ownership transfer accepts nothing. Asking either to accept is an owner decision. Bump `LegalDocuments::VERSION` and `LEGAL_VERSION` together when the documents change | — | Owner |
| L27 | Amharic versions of L21–L25 | OWNER ACTION | The page frame is translated; the text is English only, by design (`documents.ts` header) | Human translation, checked by counsel. Government buyers work in Amharic, and an employee's notice they cannot read informs no one | — | Owner, translator |

### Stage 6: copyright, tax, procurement

| # | Item | State | Evidence held | What closes it | Authority | Who |
|---|---|---|---|---|---|---|
| L28 | Copyright deposit of the ETHR computer program | BLOCKED on L7 | — | EIPA certificate. Copyright exists without registration; the certificate is evidence of ownership. **Register only what the entity demonstrably owns**, so after the assignments. Whether the certificate expires (a five-year figure was suggested) is unverified (class 3). See [`IP-OWNERSHIP-AND-ASSIGNMENT.md`](IP-OWNERSHIP-AND-ASSIGNMENT.md) §D on AI-assisted code | EIPA | Owner |
| L29 | VAT registration | PASS, owner 2026-12-01 | Syntax Technology is registered for VAT, effective **1 Meskerem 2018 E.C. (11 September 2025 G.C.)**: the owner gave "September 1/2018" and confirmed on 2026-12-02 that it is the Ethiopian calendar. The registration number and certificate are kept outside the repository | VAT certificate | Ministry of Revenues | Owner, accountant |
| L30 | Invoicing that meets the tax rules | OWNER ACTION: issue the VAT invoice from the registered sales system; the accountant declares past sales | **Decided 2026-12-02.** The Ministry of Revenues' Electronic Invoicing System Administration Directive No. 1142/2026 makes an approved sales registration system mandatory for taxpayers that keep books. Each invoice is cleared through the central Electronic Invoice Registration System and carries an Invoice Registration Number, a Receipt Reference Number and a QR code, and the software must be accredited; rollout dates are set by a separate schedule (class 2: [lookuptax](https://lookuptax.com/tax-changes/ethiopia/electronic-invoicing-directive-1142-2026), [Eagle Advocates](https://eagleadvocates.com/ethiopia-electronic-invoicing-system-directive-1142/), [VATupdate](https://www.vatupdate.com/2026/10/02/ethiopia-e-invoicing-and-e-reporting-framework/)). ETHR is not an accredited sales registration system, so **the VAT invoice for an ETHR sale is issued from Syntax Technology's registered sales system**. ETHR's PDF names the seller with its TIN and VAT number, shows VAT at 15% (`BillingService::taxed()`, entered under Platform settings → Seller on invoices, code done 2026-12-01) and says it is a statement of account, not a tax invoice (`InvoiceVatTest`). Accrediting ETHR itself would let it issue the tax invoice; that is a separate project, not started | Issue a VAT invoice from the registered sales system for every ETHR payment. **Output VAT is due on ETHR sales from 11 September 2025**, the VAT effective date, including invoices issued before 2026-12-01 that charged none: the accountant includes them in the VAT returns (class 2) | Ministry of Revenues | Owner, accountant |
| L31 | Withholding on payments from government buyers | OWNER ACTION | — | Confirm the withholding rate government bodies deduct from service payments, and price for it. The rate was not checked (class 3) | Ministry of Revenues | Owner, accountant |
| L32 | Employer obligations for Syntax Technology's own staff (pension, employment income tax) | OWNER ACTION | — | Registration with the private pension agency and monthly filings, if Syntax Technology employs anyone. ETHR itself computes these for customers; that is not Syntax Technology's own compliance | POESSA; Ministry of Revenues | Owner |
| L33 | Supplier registration for public procurement | BLOCKED on L3 | — | Registration on the government e-procurement system. Expect to be asked for the trade licence, TIN, VAT certificate and tax clearance | Public Procurement and Property Authority | Owner |
| L34 | INSA security assessment | OWNER DECISION | INSA publishes web-application testing requirements. To sign: letter to the buyer, [`OWNER-ACTION-PLAN.md`](OWNER-ACTION-PLAN.md) §3.6 | **Unconfirmed whether a government buyer must have one before buying.** Ask the first government buyer in writing. If yes, prepare for INSA's web-application test; [`INFORMATION-SECURITY-POLICY.md`](INFORMATION-SECURITY-POLICY.md) is the starting pack | Information Network Security Administration | Owner |

### Not pursued, on purpose

| Item | Why not |
|---|---|
| A separate company for ETHR | Adds filings and costs; a brand of the owning entity is enough until ETHR has its own investors or a sale is in view |
| A patent | HR software, its features and its interface are not a patentable invention under the usual tests. Copyright, trademark, trade secrets and contracts protect it |
| Trademark "ETHR.et" | A domain ending adds no distinctiveness. File the word ETHR and the logo; the domain is protected by holding it (L4) |
| Class 9 trademark | Class 9 covers downloadable software. ETHR is a hosted service and a PWA. Add Class 9 if a downloadable app is distributed |

## Why this order

The first proposal put tax fifth, the legal documents last, and the trademark before the IP assignments. Four corrections:

1. **A TIN is a precondition of the trade licence**, not a later compliance step.
2. **The documents cannot come last.** Registration with the Authority asks what is processed, why and how it is protected, which is the record of processing. A customer cannot lawfully put employee data in ETHR without a written processor contract (Art. 16(3), class 1). So the record, the DPIA and the DPA come before registration and before the first real customer.
3. **Ownership comes before its registration.** A copyright certificate in the business's name over code a contractor still owns is evidence of the wrong thing. Assign first, register second.
4. **The entity's form comes before everything signed in its name.** Converting after signing customers means re-papering every contract, the Authority registration and the trademark.

Three claims in the first proposal were also wrong, and correcting them changes what is filed:

- **ETHR does not hold fingerprint or face templates.** The terminals keep them. ETHR's ADMS code counts the template lines a device sends and stores only the counts (`api/app/Services/Device/AdmsProtocol.php`; `device_enrollment_snapshots` holds `fingerprint_count` and `face_registered`). Declaring fingerprint processing to the Authority would over-declare. **ETHR does hold attendance selfies**, which are biometric data (Art. 2(6), class 1), and GPS, IP and device details on punches. The record of processing says exactly that.
- **One lawful basis does not fit every customer.** Sensitive data, biometrics included, may be processed with the person's prior written consent specific to the purpose (Art. 9(2)(a), class 1), or by a public body for a lawful non-commercial objective (Art. 9(2)(c), class 1). Art. 9 has no ground for "the employer needs it". A government office can rely on 9(2)(c); a private employer has only consent. Consent must be free (Art. 8(2), class 1), and an employee's consent is free only if refusing costs them nothing, so **private customers must offer a non-biometric way to clock in**. ETHR already supports badge and PIN punching, and selfie consent can be withdrawn (`PhotoConsent`).
- **An uptime SLA cannot be offered yet.** The current Terms already say there is no uptime guarantee, cutover is not complete, and the restore rehearsal on the real host has not been done. Promising 99.9% would be a promise the evidence does not support.
