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

**The owner's facts, given on 2026-12-01:** Syntax Technology is a sole proprietorship, trading
since 2012 E.C. with capital of ETB 600,000, in computer training, printing and advertising, and
software development. It holds a TIN and is VAT-registered, and its licence includes software
development, design and implementation. ETHR is its product. The TIN and VAT numbers are kept
outside the repository.

**What the product already does, verified live on 2026-12-01**, so none of it is on this list:
backups refused outside Ethiopia in production (L16, code), erasure of an organisation that has
left (L20a), and recorded acceptance of the terms at sign-up (L26). All three are in the release
running on the live site.

---

## 1. The decisions

| Row | Decision | Why |
|---|---|---|
| L1 | **Decided by the owner on 2026-12-01: Syntax Technology, the sole proprietorship, stays the business that owns and sells ETHR, and ETHR is its product. No separate company.** Recommended instead: a separate one-person private limited company for the software business (Commercial Code, Proclamation 1243/2021, class 2) | **The risk the owner accepts:** as a sole proprietor, the owner answers for a breach of payroll, identity or biometric data with personal assets (3). Fines are reported at up to 4% of turnover (2), and the training and printing businesses stand behind ETHR too. **Mitigations, in this order:** a DPA with every customer before its real data goes in (L14); a liability cap in the Terms and the MSA, written by counsel (L22, L23); keep ETHR's data in Ethiopia and erase it at the end of a contract, both already in the code (L16, L20a); ask an insurer whether cyber or professional liability cover is available in Ethiopia (3). **Revisit this decision** before signing a contract whose liability terms counsel cannot cap, before taking an investor, or when ETHR's revenue outgrows the other two businesses |
| L18 | **The owner is the Data Protection Officer** until a member of staff can take the role, reached at a role mailbox `[confirm address]` | Art. 40 does not appear to make a DPO mandatory for ETHR (2), but every customer's DPA and the Authority need a named contact. A role and a mailbox cost nothing, and a mailbox survives a change of person |
| L20 | **Adopt [`../operations/DATA-BREACH-RESPONSE.md`](../operations/DATA-BREACH-RESPONSE.md) as written**, with the owner as incident lead | It is drafted and unadopted, which means there is no procedure at the moment one is needed. It already holds the 72-hour notice to the Authority and the 24-hour notice to customers (2) |
| L16 | **Decided 2026-12-02: off-host backup copies stay off.** No storage is stated to be in Ethiopia, so production keeps refusing them and backups stay on the host. State a location only for storage physically in Ethiopia, once contracted | Art. 22(1) (2). The statement is audited, with who made it and when; a wrong one is a false statement on a record. The cost of "off" is that backups sit on the same host as the data, so contracting storage in Ethiopia is the next step |
| L17 | **Write to the Ethiopian Communications Authority now**, asking how to register as processor and as controller | Registration is required before processing (2). The Authority's directive setting the procedure was reported as expected, and no published text was found on 2026-12-01 (sources in §4). A dated letter is the next step that exists, and keeping it shows good faith |
| L34 | **Ask the first government buyer in writing** whether it requires an INSA security assessment before buying | Unconfirmed either way (3), and the answer decides whether months of preparation are needed |

## 2. The order

Each step names its register row. "Evidence" is what to file, outside the repository, when it is done.

### This week: no office, no counsel

| # | Do | Row | Evidence |
|---|---|---|---|
| 1 | Sign the four decision records in §3: L1, L18, L20, L16 | L1, L18, L20, L16 | The signed records |
| 2 | Create the DPO role mailbox, and put its address in the Privacy Policy's `OWNER_SUPPLIED_FACTS` and the Record of Processing | L18, L21, L12 | The address, live |
| 3 | Off-host backup copies stay off (decided 2026-12-02); nothing to do in the console. Ask Ethiopian hosting providers for object storage located in Ethiopia, and state it in the Operations Centre only once contracted | L16 | The contract, then the audit row `platform.backup_storage_updated` |
| 4 | Send the letter to the Authority (§3.5) | L17 | The sent letter and any reply |
| 5 | Get an NDA signed by everyone who has seen the code, and remove access for anyone who has left | L8 | Signed NDAs |
| 6 | Ask EIPA for a search on **ETHR**, before spending more on the brand | L10 | The search result |
| 7 | List every contractor or member of staff who contributed code, design or content ([`IP-OWNERSHIP-AND-ASSIGNMENT.md`](IP-OWNERSHIP-AND-ASSIGNMENT.md) §C) | L7 | The list |

### Phase 1: Syntax Technology's registrations

Syntax Technology already has its TIN (L2) and VAT registration (L29), and a trade licence that
includes software development, design and implementation (owner, 2026-12-01). What is left:

| # | Do | Row | Where |
|---|---|---|---|
| 8 | Ask whether the licence's "software development, design and implementation" covers selling ETHR as a hosted subscription service, on-site installation of attendance terminals, and processing customers' employee data. If not, add the activity | L3 | Trade bureau |
| 9 | Make Syntax Technology the registrant of `ethr.et`, if it is in a person's name | L4 | Ethio Telecom (`.et` registry) |
| 10 | Put Syntax Technology's business bank account in the platform console's payment settings, so ETHR's invoices name it | L5 | A bank, then the platform console |
| 11 | **Decided 2026-12-02:** issue the VAT invoice for every ETHR payment from Syntax Technology's registered sales system (Directive 1142/2026, class 2). ETHR's PDF is a statement of account and says so. The seller details are already entered under Platform settings → Seller on invoices | L30 | The registered sales system |
| 12 | The accountant declares output VAT on ETHR sales from 11 September 2025 (1 Meskerem 2018 E.C.), the VAT effective date, including invoices issued before 2026-12-01 that charged none | L29, L30 | The VAT returns |

### Phase 2: Syntax Technology owns ETHR, on paper

The owner's own work already belongs to Syntax Technology, because a sole proprietor and the
business are one person (L6: nothing to sign). Contributors are the gap.

| # | Do | Row |
|---|---|---|
| 13 | Each contributor on the list from step 7 signs an assignment to Syntax Technology | L7 |
| 14 | File the trademark (word mark and logo, Class 42) in Syntax Technology's name, if step 6 came back clear | L11 |
| 15 | Deposit the computer program for copyright, once the assignments are signed | L28 |

### Phase 3: before the first customer puts real employee data in

These come before a customer's real data, not after it. Processing before registration and
without a DPA is the exposure the Proclamation creates (2).

| # | Do | Row |
|---|---|---|
| 16 | Counsel reviews the Record of Processing, the DPIA, the DPA, the sub-processor list, the Privacy Policy, the Terms, the MSA, the SLA and the biometric policy | L12–L15, L21–L25 |
| 17 | Register with the Authority as processor and as controller, by the procedure its reply gives | L17 |
| 18 | Set a reminder two months before the certificate expires (two years, renewable) (2) | L19 |
| 19 | Human Amharic translation of L21–L25, checked by counsel | L27 |

### Phase 4: selling to government

| # | Do | Row |
|---|---|---|
| 20 | Ask the Ministry of Revenues for a current tax clearance for Syntax Technology, which public procurement expects (2) | L33 |
| 21 | Confirm the withholding rate government bodies deduct, and price for it (3) | L31 |
| 22 | Register as a supplier on the government e-procurement system | L33 |
| 23 | Send the INSA question (§3.6) to the first government buyer | L34 |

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

> I, the owner of Syntax Technology, a sole proprietorship of [address], TIN [ ], decide on
> [date] that Syntax Technology owns and sells ETHR as one of its products, and that no
> separate company is formed for it now. I understand that as a sole proprietor I am personally
> liable for ETHR, including for a breach of the personal data it processes, and that the
> assets of Syntax Technology's other businesses stand behind it. I will revisit this decision
> before signing a contract whose liability counsel cannot cap, before taking an investor, or
> when ETHR's revenue exceeds that of Syntax Technology's other businesses.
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
- **Checked on 2026-12-01 (2): the one-person PLC, the form recommended for L1 and not chosen.** The Commercial Code, Proclamation No.
  1243/2021, recognises a one-person private limited company, formed by one person's
  declaration, and a sole proprietor may convert into one. Its member can still be liable with
  the company for specified acts. Registration was at one point reported to wait for a Ministry
  of Trade directive. Sources:
  [Chambers, Corporate Governance 2025: Ethiopia](https://practiceguides.chambers.com/practice-guides/corporate-governance-2025/ethiopia),
  [DM Ethio Lawyers on the one-member PLC](https://dmethiolawyers.com/few-highlights-on-one-member-private-limited-company/),
  [KPMG on the revised Commercial Code](https://assets.kpmg.com/content/dam/kpmg/ke/pdf/tax/Tax%20Alert%20-%20Revised%20Commercial%20Code%20of%20Ethiopia_final.pdf),
  [The Reporter on licensing one-person companies](https://www.thereporterethiopia.com/25864/).
- **Checked on 2026-12-02 (2): invoicing.** The Electronic Invoicing System Administration Directive No. 1142/2026 makes an approved, accredited sales registration system mandatory for taxpayers that keep books; each invoice is cleared with a registration number, a reference number and a QR code; rollout dates are in a separate schedule. Sources: [lookuptax](https://lookuptax.com/tax-changes/ethiopia/electronic-invoicing-directive-1142-2026), [Eagle Advocates](https://eagleadvocates.com/ethiopia-electronic-invoicing-system-directive-1142/), [VATupdate](https://www.vatupdate.com/2026/10/02/ethiopia-e-invoicing-and-e-reporting-framework/). Read the Ministry of Revenues' own text before relying on it.
- **Not checked (3).** Fees, forms and processing times at every office, VAT and turnover-tax
  thresholds, the withholding rate on government payments, whether the licence's software
  activity covers a hosted subscription service, what a VAT invoice for ETHR must state, and
  whether cyber or professional liability insurance is sold in Ethiopia. Ask the office, the
  accountant, an insurer or counsel.
