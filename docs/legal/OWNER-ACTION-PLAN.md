# ETHR — what the owner does next, in order, and what to sign

> **DRAFT — NOT LEGAL ADVICE.** Written on 2026-12-01 from
> [`LEGAL-REGISTRATION-REGISTER.md`](LEGAL-REGISTRATION-REGISTER.md), which still decides
> what is done. Confidence classes as in the register: **1** read in the Proclamation's own
> text, **2** from a secondary source, **3** needs counsel.

The register lists every obligation by topic. This page answers two questions it leaves open:
**what to do first**, and **what to sign for the decisions that have nothing to sign yet**.
The owner asked on 2026-12-01 for the decisions to be made for them. They are made below as
recommendations. Each takes effect only when the owner signs its record in §3. Nothing here
moves a register row: a row moves when its evidence is held.

**What the product already does, verified live on 2026-12-01**, so none of it is on this list:
backups refused outside Ethiopia in production (L16, code), erasure of an organisation that has
left (L20a), and recorded acceptance of the terms at sign-up (L26). All three are in the release
running on the live site.

---

## 1. The decisions

| Row | Decision | Why |
|---|---|---|
| L1 | **Convert Syntax Technology to a private limited company before the first paid customer signs a DPA** | A sole proprietor answers for a breach of payroll, identity or biometric data with personal assets (3). L6, L11, L17 and L28 must be in the name of whoever will own ETHR for the long term. Converting first means doing them once, not twice |
| L18 | **The owner is the Data Protection Officer** until a member of staff can take the role, reached at a role mailbox `[confirm address]` | Art. 40 does not appear to make a DPO mandatory for ETHR (2), but every customer's DPA and the Authority need a named contact. A role and a mailbox cost nothing, and a mailbox survives a change of person |
| L20 | **Adopt [`../operations/DATA-BREACH-RESPONSE.md`](../operations/DATA-BREACH-RESPONSE.md) as written**, with the owner as incident lead | It is drafted and unadopted, which means there is no procedure at the moment one is needed. It already holds the 72-hour notice to the Authority and the 24-hour notice to customers (2) |
| L16 | **State that backup storage is in Ethiopia only for storage that physically is.** If none is, leave off-host copies off: local backups continue | Art. 22(1) (2). The statement is audited, with who made it and when. A wrong tick is a false statement on a record, and turns the code's protection off |
| L17 | **Write to the Ethiopian Communications Authority now**, asking how to register as processor and as controller | Registration is required before processing (2). The Authority's directive setting the procedure was reported as expected, and no published text was found on 2026-12-01 (sources in §4). A dated letter is the next step that exists, and keeping it shows good faith |
| L34 | **Ask the first government buyer in writing** whether it requires an INSA security assessment before buying | Unconfirmed either way (3), and the answer decides whether months of preparation are needed |

## 2. The order

Each step names its register row. "Evidence" is what to file, outside the repository, when it is done.

### This week: no office, no counsel

| # | Do | Row | Evidence |
|---|---|---|---|
| 1 | Sign the four decision records in §3: L1, L18, L20, L16 | L1, L18, L20, L16 | The signed records |
| 2 | Create the DPO role mailbox, and put its address in the Privacy Policy's `OWNER_SUPPLIED_FACTS` and the Record of Processing | L18, L21, L12 | The address, live |
| 3 | In the Operations Centre → Backups: if the S3 storage is in Ethiopia, state it there. If it is not, leave off-host copies off | L16 | The audit row `platform.backup_storage_updated` |
| 4 | Send the letter to the Authority (§3.5) | L17 | The sent letter and any reply |
| 5 | Get an NDA signed by everyone who has seen the code, and remove access for anyone who has left | L8 | Signed NDAs |
| 6 | Ask EIPA for a search on **ETHR**, before spending more on the brand | L10 | The search result |
| 7 | List every contractor or member of staff who contributed code, design or content ([`IP-OWNERSHIP-AND-ASSIGNMENT.md`](IP-OWNERSHIP-AND-ASSIGNMENT.md) §C) | L7 | The list |

### Phase 1: the entity

The new company exists before anything is registered in its name.

| # | Do | Row | Where |
|---|---|---|---|
| 8 | Register the PLC: memorandum and articles, name reservation | L1 | Ministry of Trade and Regional Integration, or the regional trade bureau |
| 9 | TIN for the PLC. It comes before the licence | L2 | Ministry of Revenues |
| 10 | Trade licence listing software development, SaaS, and IT consultancy | L3 | As step 8 |
| 11 | Move `ethr.et` to the PLC as registrant | L4 | Ethio Telecom (`.et` registry) |
| 12 | Open a bank account in the PLC's name, then change the account in `platform_settings` so invoices name it | L5 | A bank |
| 13 | VAT or turnover-tax registration, whichever the accountant says applies (3) | L29 | Ministry of Revenues |

### Phase 2: the PLC owns ETHR

| # | Do | Row |
|---|---|---|
| 14 | The founder assigns ETHR's code, design and documentation to the PLC | L6 |
| 15 | Each contributor on the list from step 7 signs an assignment | L7 |
| 16 | File the trademark (word mark and logo, Class 42) in the PLC's name, if step 6 came back clear | L11 |
| 17 | Deposit the computer program for copyright, now that the PLC demonstrably owns it | L28 |

### Phase 3: before the first customer puts real employee data in

These come before a customer's real data, not after it. Processing before registration and
without a DPA is the exposure the Proclamation creates (2).

| # | Do | Row |
|---|---|---|
| 18 | Counsel reviews the Record of Processing, the DPIA, the DPA, the sub-processor list, the Privacy Policy, the Terms, the MSA, the SLA and the biometric policy | L12–L15, L21–L25 |
| 19 | Register with the Authority as processor and as controller, by the procedure its reply gives | L17 |
| 20 | Set a reminder two months before the certificate expires (two years, renewable) (2) | L19 |
| 21 | Human Amharic translation of L21–L25, checked by counsel | L27 |

### Phase 4: selling to government

| # | Do | Row |
|---|---|---|
| 22 | Ask the accountant whether invoices must come from an approved system or sales register machine | L30 |
| 23 | Confirm the withholding rate government bodies deduct, and price for it (3) | L31 |
| 24 | Register as a supplier on the government e-procurement system | L33 |
| 25 | Send the INSA question (§3.6) to the first government buyer | L34 |

If Syntax Technology employs anyone, L32 (pension and employment income tax for its own staff)
applies from the first salary, in any phase.

---

## 3. Records to sign

By role, never by name (rule 4 of [`README.md`](README.md)). Fill the `[…]` blanks, print, sign,
and keep the signed original outside the repository.

**Why these can be signed now, without counsel.** The README holds every document in this folder
to counsel before signing. §3.1–3.4 are the owner's own internal decisions: they bind no one else,
and they can be revisited. §3.5 and §3.6 are enquiries, not filings or contracts. Everything that
binds a customer or is filed with an authority still waits for counsel.

### 3.1 L1: the legal form

> Syntax Technology, [address], decides on [date] to convert from a sole proprietorship to a
> private limited company before the first paid customer of ETHR signs a Data Processing
> Agreement, so that liability for ETHR rests with the company, and so that ETHR's intellectual
> property, trademark and data-protection registration are held by it from the start.
>
> Signed: [signature] — Owner, Syntax Technology — [date]

### 3.2 L18: Data Protection Officer

> Syntax Technology designates its Owner as Data Protection Officer for ETHR from [date], until
> the role is given to a member of staff by a further signed record. The Data Protection Officer
> is reached at [role mailbox], which is published in ETHR's Privacy Policy and given to the
> Ethiopian Communications Authority at registration.
>
> Signed: [signature] — Owner, Syntax Technology — [date]

### 3.3 L20: breach response

> Syntax Technology adopts `docs/operations/DATA-BREACH-RESPONSE.md`, as it reads at commit
> [commit], as ETHR's procedure for a personal data breach, from [date]. The incident lead is the
> Owner, and in the Owner's absence [role]. Any change to the procedure is adopted the same way.
>
> Signed: [signature] — Owner, Syntax Technology — [date]

### 3.4 L16: where backups are stored

Sign **one** of the two.

> **A.** The off-host backup storage at [provider], bucket [name], is physically located in
> Ethiopia, at [city], as confirmed by [the provider's written statement, dated]. I have stated
> this in the ETHR Operations Centre on [date].

> **B.** ETHR has no off-host backup storage located in Ethiopia. Off-host copies stay off, and
> backups are kept on the host only, until storage in Ethiopia is contracted.

> Signed: [signature] — Owner, Syntax Technology — [date]

### 3.5 L17: letter to the Ethiopian Communications Authority

> To: Ethiopian Communications Authority, [address]
> Date: [date]
> Subject: Registration under the Personal Data Protection Proclamation No. 1321/2024
>
> Syntax Technology, [legal form, TIN, address], operates ETHR, a hosted human-resources and
> payroll service for Ethiopian employers. ETHR processes the personal data of its customers'
> employees on their behalf, as a processor, and its own customers' account and billing data,
> as a controller. The data is stored in Ethiopia.
>
> We wish to register in both capacities before we process personal data for any customer. We
> respectfully ask the Authority for the registration procedure, the forms, the documents to
> submit and the fee, or, if the directive on registration is not yet issued, how we should
> proceed meanwhile.
>
> Our record of processing is ready to submit.
>
> Contact: [role mailbox], [telephone]
> Signed: [signature] — Owner, Syntax Technology

### 3.6 L34: question to a government buyer

> To: [procurement officer], [public body]
> Date: [date]
> Subject: Security assessment requirements for ETHR
>
> Before we submit our offer for ETHR, a hosted human-resources and payroll service, could you
> tell us in writing whether [public body] requires a security assessment of the software by the
> Information Network Security Administration (INSA), or any other certification, before it buys
> or uses a hosted service, and at what stage it must be completed?
>
> Signed: [signature] — Owner, Syntax Technology

---

## 4. What was checked, and what was not

- **Checked on 2026-12-01 (2).** Proclamation No. 1321/2024 took effect on 24 July 2024.
  Controllers and processors register with the Ethiopian Communications Authority before
  processing, and a certificate lasts two years, renewable. The Authority's directive on the
  registration procedure was reported as expected, and no published text was found. Sources:
  [Digital Policy Alert](https://digitalpolicyalert.org/change/12101-registration-requirements-in-personal-data-protection-proclamation-proclamation-no-13212024),
  [Haymanot & Advocates Q&A](https://www.haymanotbelay.com/ethiopia-personal-data-protection-qa-guide/),
  [Kiya Law update](https://www.kiyalaw.com/insights/data-protection-proclamation-1321-2024-legal-update/).
  Read the Authority's own site, or the Federal Negarit Gazette, before relying on it.
- **Not checked (3).** Fees, forms and processing times at every office, VAT and turnover-tax
  thresholds, the withholding rate on government payments, and whether a PLC conversion carries
  over a sole proprietor's licence or needs a new one. Ask the office, the accountant or counsel.
