# AD-004 — Anggaran Wizard Architecture

**Status:** Finalised — OS-specific specialisation deferred  
**Scope:** Senarai Anggaran (OS), shared wizard framework, Butiran Anggaran editing and navigation  
**References:** AD-001, AD-002, AD-003, AD-005, AD-006, AD-007  
**Updated:** 10 November 2026

## 1. Purpose and canonical structure

Provide one consistent Anggaran (OS) experience while allowing different OS fields, eligibility checks and financial calculations to be specialised later.

The canonical hierarchy remains **PTJ → Aktiviti Kewangan → Bidaan → Anggaran (OS) → Butiran Anggaran** (AD-002). **Anggaran is the OS financial entity**, not a separate cart or additional financial layer. An Anggaran owns independently identifiable, persistently saved Butiran Anggaran. Its total is derived from its saved, valid granular financial records according to the applicable calculation rules.

There are two routes into the **same** OS wizard and underlying records:
- Directly from **Senarai Anggaran (OS)** under the applicable Bidaan.
- Through **Program/ Aktiviti**, acting as a guided workflow façade into related OS (AD-007), not a parallel financial hierarchy.

A Butiran Anggaran associated with a programme references its **unique Program/ Aktiviti ID**, not merely a matching name. This association must survive copying, editing, saving and wizard navigation; direct OS entry must not silently lose programme context.

## 2. Roles, activation and submission boundary

1. User opens **Bida Peruntukan** and sees only authorised PTJ/Aktiviti Kewangan scope; inactive Bidaan are visually dimmed.
2. **Penyedia Bidaan** activates the Bidaan. **Penyedia Anggaran** activates required OS, creating Anggaran records. OS not activated remain visible as applicable but dimmed.
3. Penyedia Anggaran opens the OS wizard, creates/edits Butiran Anggaran and saves drafts independently.
4. Anggaran completeness is evaluated automatically from its retained Butiran Anggaran (Section 5).
5. **Penyedia Bidaan** formally submits the Bidaan only when at least one active OS is complete and **all active OS are complete** (AD-003). Activation and completeness are distinct.
6. After formal submission, the submitted records are read-only until the governing review/return/Fasa rules permit editing. Formal resubmission creates a new immutable financial snapshot (AD-003, AD-006).

Deactivating an OS before submission does not delete its data; it is excluded from active Bidaan totals/readiness and revalidated when reactivated.

## 3. Senarai Anggaran (OS) — primary hub

The main page lists OS/Anggaran within the user's authorised scope and provides the action to open each OS wizard. Proposed row information:
- OS code and description;
- **Aktiviti Kewangan identifier/capsule** (with an intelligible label, not code alone);
- PTJ and Tempat Bertugas context;
- Anggaran completeness status;
- automatically calculated total amount;
- number of Butiran Anggaran;
- last edited time;
- compact **Buka** action.

The same OS code may appear in different Aktiviti Kewangan or PTJ/Bidaan contexts: **OS code alone is not an Anggaran identifier**. Opening an OS must carry its actual Anggaran/Bidaan identity and authorised context.

### 3.1 Approved filter hierarchy

Filters appear and constrain results in this exact order:

1. **Aktiviti Kewangan** — primary constraint.
2. **PTJ** — constrained by selected Aktiviti Kewangan and permissions.
3. **Tempat Bertugas** — constrained by upstream selections and permissions.
4. **Status Anggaran** — Belum Mula, Belum Lengkap, Lengkap (and applicable activation state where shown).

Also provide a text search for OS code/name and **Set Semula**. Dropdowns derive from existing database records and the user's actual permissions, not hardcoded sample values. Upstream changes refresh dependent options and reset downstream selections that cease to be valid. Filters narrow visibility; **they never confer access**. PTJ and Tempat Bertugas are separate attributes even if their displayed names happen to match.

The Aktiviti Kewangan capsule remains visible on each OS row even when a single activity is filtered, to avoid ambiguity for multi-activity users.

### Confirmed Tempat Bertugas selection and filter behaviour — 12 November 2026

- **Each Butiran Anggaran independently records a selected Tempat Bertugas** from permitted, database-backed workplace references. It is not merely inferred from the author of the entry. Editing an existing Butiran preserves its stable Butiran ID and the selected workplace unless an authorised change is saved.
- **JPNT and all PPD are not selectable as generic Tempat Bertugas**. For their Bidaan, the selection is a specific permitted Sektor or school/workplace reference under the parent PTJ. Sektor is a non-PTJ organisational subdivision of JPNT/PPD.
- A **PTJ-level Penyedia Anggaran** may select and work across the permitted Tempat Bertugas under the explicitly assigned PTJ + Aktiviti Kewangan. A **Tempat Bertugas-level Penyedia Anggaran** is restricted to the assigned own Tempat Bertugas for preparing/managing Butiran. All restrictions apply server-side (AD-005, AD-011).
- Preserve the existing approved filter order **Aktiviti Kewangan → PTJ → Tempat Bertugas → Status Anggaran**. A Sektor selectable as Tempat Bertugas is found through the existing Tempat Bertugas filter; **do not add a separate Sektor filter** or infer editing permission from filter visibility.
- These rules concern financial attribution and permitted workplace selection; they do not create separate Anggaran per Sektor, change the common wizard, or approve OS-specific calculations.

## 4. Shared Anggaran wizard framework

Every OS uses **one common wizard framework**, not dozens of independent implementations. Shared capabilities:
- OS/context header and summary, including total and completeness;
- Senarai Butiran Anggaran;
- Butiran editor, validation and calculated results;
- Semakan and Log Tindakan;
- persistent draft saving, autosave and failure handling;
- bulk row creation, row duplication, editing and deletion;
- navigation across applicable OS;
- auditing, permissions and concurrency safeguards.

These are functional areas, **not a mandatory four-tab or four-step UI**. Layout can adapt to desktop/mobile. OS-specific input fields, rates, formulas, eligibility and specialised calculations are governed by the applicable approved references and AD-008 as they are finalised. **End-to-end validation covers all applicable OS**, not OS14000 alone. Individual OS may be used as representative early test cases without granting that OS special architectural status or treating illustrative inputs/formulas as approved financial policy.

A single wizard session may create or edit **multiple Butiran Anggaran**; one source input may produce one or more granular calculated output rows. Users edit source inputs, not arbitrary derived amounts.

### Approved shared source-to-output principle (11 November 2026)

- **Each logical source entry is independently saved as a Butiran Anggaran with its own stable identity** within the applicable Anggaran (OS), irrespective of entry through Senarai Anggaran or Program/ Aktiviti.
- The shared wizard supports **one-to-many generation of granular financial calculation/output rows** from a validated source entry, according to the relevant OS-specific rules. Each generated row remains traceably associated with its originating Butiran Anggaran.
- Source entries can be independently edited, duplicated (with a new identity), deleted when authorised, and recalculated. Recalculation updates the affected editable outputs and dependent totals without silently changing unrelated source entries.
- This is a **shared wizard data and interaction contract**, not an assertion that every OS must generate multiple output rows. An OS may generate one row or more as its verified specification requires.
- Submitted snapshots retain the source inputs and generated outputs as immutable evidence. OS-specific source field types, rates, formulas and row-expansion mappings remain under AD-008.

### Row-level identity — approved clarification (11 November 2026)

**Every saved Butiran Anggaran row has its own unique, stable Butiran ID, even when the same officer, person, programme, purpose or other source value appears in multiple rows.** Source values (including officer identity) are not the financial record's primary key and do not cause rows to be merged or overwritten.

- Each newly added, pasted or duplicated row receives a distinct Butiran ID. Editing a saved row preserves that row's ID.
- Generated granular calculation/output rows are individually distinguishable and traceable to the exact originating Butiran ID. The OS-specific mapping may produce one or more outputs per Butiran; it does not merge independent source rows.
- Separate rows for the same officer remain separately editable, validatable, recalculable and auditable. Their amounts contribute independently where valid and eligible.
- Submitted snapshots preserve row identities and their associated calculated outputs; later amendments compare the corresponding stable Butiran IDs.

## 5. Butiran Anggaran editing and completeness

### 5.1 Entry and productivity
- **Tambah Butiran** creates an editable row/record.
- **Tambah XX Baris** supports batch additions, for example +5, +10, +20, +50, so users need not click fifty times. No universal 50-row total cap; large batches should be processed efficiently.
- **Salin Baris** copies applicable source inputs into a **new Butiran Anggaran identity**; the duplicate remains editable, recalculates derived values and does not automatically become complete. Preserve the applicable Program/ Aktiviti association.
- **Spreadsheet-like inline editing is now the initial default for every OS** (revised 13 November 2026; see AD-013 §09.3–09.4), with Tab navigation, multi-cell paste, per-row validation and recalculation as applicable. Review each OS individually before approving any alternative presentation such as a structured form or component-based editor. Such a later presentation choice must not alter the shared wizard, canonical Butiran data, validation, Kadar rules or existing Excel output contract.
- Blank newly inserted rows do not count as completed Butiran and do not contribute to financial totals. They must be handled clearly before formal submission.

### 5.2 Drafts, validation and completion
- **Incomplete Butiran Anggaran can be saved as Draf**, including during a multi-row editing session. Saving a draft never implies completeness.
- Butiran can be considered **Lengkap** only when its applicable inputs and validations pass.
- **Anggaran status is automatic**; there is no separate *Tandakan Lengkap* button:
  - **Belum Mula:** no retained Butiran Anggaran;
  - **Belum Lengkap:** one or more retained Butiran are incomplete/invalid (or there are no qualifying complete records);
  - **Lengkap:** at least one retained Butiran exists and **all retained Butiran are complete and valid**.
- Revalidate after edits, deletion, duplication, activation changes or applicable data/rule changes. A previously complete Anggaran returns to **Belum Lengkap** if an edit makes any retained Butiran invalid.
- Totals derive from applicable saved valid granular records; incomplete/blank drafts must not inflate totals.

### 5.3 Saving and safety
- **Owner-approved launch safeguard (27 December 2026):** retain the existing Gaji & Emolumen autosave after a short pause. Non-payroll OS remain on manual **Simpan Draf** rather than introducing new autosave. All editors must distinguish unsaved, saving, failed and persisted data.
- Do not navigate away while there are unresolved unsaved changes. OS switching must await a successful save or explicitly block and explain failure.
- Saving and dependent recalculation should be transactional/atomic.
- Protect against concurrent edits overwriting another user's changes without notice. Independent Butiran (including different records in one OS) may save concurrently. An ordinary Butiran is one stable row; a grouped Pakej/Umum Butiran is one atomic source with its component identities. Submit only explicit changed/new/deleted records; omission must never delete data.
- For the same changed/deleted source, or changed Program/ Aktiviti dependencies, preserve the user's pending values and display authorised saved values when available. No automatic overwrite, silent merging or financial deduplication. A deliberate resolution is another version-checked mutation.
- A successful retry of the same operation must not create another row or audit event; keep a minimal transactionally committed receipt. Different identical-looking intentional entries remain distinct. Preserve strict parent versions for activation, deactivation, submission and other lifecycle changes; validate scopes, current references, and lifecycle inside the transaction. Older editor versions retain strict revision checks.
- Audit attribution includes user, timestamp, operation and relevant changes.

### 5.4 Deletion
- A blank, never-saved row can be removed immediately.
- Deleting a saved draft that has never been formally submitted requires confirmation and audit.
- A previously submitted Butiran may be removed from the **current editable version** only when authorised, but remains in earlier immutable submission snapshots; the subsequent Pindaan comparison records **Dipadam**.
- Recalculate totals and completeness after deletion. Deletion does not rewrite historical snapshots.

## 6. Navigating between OS wizards

Within the **same Bidaan**, users can navigate without repeatedly returning to the Senarai Anggaran page:

1. An **OS selector** at the top allows direct jumps to **all applicable OS**, including those with no Butiran yet (subject to activation/access rules).
2. **Sebelumnya** and **Seterusnya** move sequentially through the applicable OS order.
3. **Kembali ke Senarai Anggaran** returns to the main OS list.

Each switch retains the correct Anggaran ID, Bidaan, Aktiviti Kewangan, PTJ and—where entry was programme-led—the **Program/ Aktiviti association**. For programme-led entry, the navigation scope is the OS associated with that programme, not unrelated OS. A failed save blocks unacknowledged switching; navigation must not silently discard unsaved inputs.

## 7. Audit, history and compatibility

- Keep immutable submitted snapshots and granular Butiran IDs for version comparisons under AD-006 (Ditambah, Dipinda, Dipadam, Tiada Perubahan).
- Apply role and scope checks on both listing and opening/editing a record; UI filters alone are not security controls.
- Maintain Log Tindakan for editing, copying, deletion, activation and relevant status changes.
- Follow Fasa Dibuka/Ditutup and returned-submission editability rules from AD-003/AD-006.
- No **Bakul Bidaan** or duplicate Program/ Aktiviti financial store.

## 8. Deferred implementation details

The following are **not** approved OS-specific specifications in AD-004:
- individual OS fields, rates, formulas, eligibility or source data;
- exact responsive layout of editor cells/panels and optional keyboard shortcuts;
- OS-specific Excel imports and specialised calculations;
- detailed Program/ Aktiviti guided workflow (AD-007);
- review/approval mechanics (AD-009).

**Decision status:** AD-004 is formally finalised and closed. OS-specific specialisation belongs to AD-008, and the detailed Program/ Aktiviti workflow belongs to AD-007. This records architecture decisions, **not implementation or deployment**.
