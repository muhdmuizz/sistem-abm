# OS23000 — Perhubungan dan Utiliti: category and rate reference

**Owner-confirmed categories:** 12 November 2026. **Owner-approved column applicability and calculation:** 14 November 2026. **Scope:** Reference and Anggaran specification only; no application or database implementation.

## Category hierarchy

- **Kategori1:** Kategori — `Pukal` or `Bukan Pukal`.
- **Kategori2:** Utiliti — depends on selected Kategori1.
- **Kadar:** **Mandatory user-entered** for each of the seven permitted combinations. No prescribed rate or Gred-based lookup was provided.

| Kategori1 | Kategori2 |
| --- | --- |
| Pukal | Air |
| Pukal | Elektrik |
| Pukal | Telefon/ Faks |
| Pukal | Pembetungan |
| Bukan Pukal | Pos/ Mesin Franking |
| Bukan Pukal | Bil Telefon |
| Bukan Pukal | Lain-lain |

**Structured reference:** [OS23000-perhubungan-utiliti-kategori.csv](OS23000-perhubungan-utiliti-kategori.csv) — seven rows.

Source normalisation: the source's `Bukan   Pukal` (repeated space) is standardised to `Bukan Pukal`, consistent with the other supplied rows. All seven options, including their original slash wording, are retained.

## Identity and mapping boundary

The owner explicitly approved **one OS23000 — Perhubungan dan Utiliti** whose Kategori1 distinguishes **Pukal** from **Bukan Pukal**. The existing master source catalogue also contains an older `23000 — Utiliti Pukal` description; this must **not automatically create a third category or an additional independent wizard**. Existing Kod Aktiviti mappings are **source records**, and their values are not changed by this category-level decision.

The OS catalogue and legacy mapping CSVs are deliberately left unchanged pending a separate reconciliation of their source associations; this does not change or qualify the **two confirmed Kategori1 values**. No inferred Kod Aktiviti, category, eligibility or formula is introduced.

## Boundaries

- Jawatan and Gred are shared personnel attributes where relevant, **not categories**. They are not required for the OS23000 rate lookup specified here.
- The approved BILANGAN BULAN = 12 and ANGGARAN JUMLAH SETAHUN = KADAR × 12 rule is recorded below. No further quantity, date, eligibility, authorisation or rounding rule is approved.
- This commit does **not** change ADs, Laravel, PostgreSQL, or the existing master source data.

## Approved 27-column applicability and calculation — 14 November 2026

The following single set of applicability decisions applies to **all seven approved KATEGORI1/KATEGORI2 combinations** under the same OS23000 Anggaran. Preserve the canonical 27-column Excel headers and existing global rules.

| No. | Canonical column | Status | Approved behaviour |
| ---: | --- | --- | --- |
| 01 | OBJEK SEBAGAI | Active | Automatically from selected Anggaran (OS) |
| 02 | JPNT/ PPD | Active | Automatically from authorised Bidaan PTJ |
| 03 | SEKTOR/ SEKOLAH | Active | Controlled Tempat Bertugas selection under authorised PTJ |
| 04 | NAMA PROGRAM/ AKTIVITI/ TUJUAN | Inactive | — |
| 05 | TARIKH MULA | Inactive | — |
| 06 | TARIKH TAMAT | Inactive | — |
| 07 | TEMPOH | Inactive | — |
| 08 | NAMA | Inactive | — |
| 09 | JAWATAN | Inactive | — |
| 10 | GRED | Inactive | — |
| 11 | KATEGORI1 | Active | Pukal / Bukan Pukal |
| 12 | KATEGORI2 | Active | Exactly the seven dependent category values in the existing source CSV |
| 13 | KATEGORI3 | Inactive | — |
| 14 | UNIT | Inactive | — |
| 15 | GRED PENCERAMAH/ FASILITATOR | Inactive | — |
| 16 | BIL. UNIT | Inactive | — |
| 17 | LOKASI URUSAN RASMI | Inactive | — |
| 18 | KADAR | Active | Mandatory user-entered value; no lookup or fabricated default |
| 19 | JARAK | Inactive | — |
| 20 | KEKERAPAN | Inactive | — |
| 21 | JAM | Inactive | — |
| 22 | BILANGAN HARI | Inactive | — |
| 23 | BILANGAN BULAN | Active | **Fixed at 12**; not a frequency or adjustable quantity |
| 24 | ANGGARAN JUMLAH SETAHUN | Active | **KADAR × 12**, calculated automatically |
| 25 | KATEGORI SUMBER PERUNTUKAN | Active | Automatically from Bidaan Aktiviti Kewangan |
| 26 | KATEGORI PROGRAM | Deferred | Program/ Aktiviti pathway |
| 27 | KATEGORI PESERTA | Deferred | Program/ Aktiviti pathway |

**Reconciliation:** 9 Active + 16 Inactive + 2 Deferred = 27.

### Calculation contract

For every permitted **Pukal** and **Bukan Pukal** combination:

- **KADAR** (column 18): mandatory user entry.
- **BILANGAN BULAN** (column 23): fixed value **12**.
- **ANGGARAN JUMLAH SETAHUN** (column 24): automatically **KADAR × BILANGAN BULAN = KADAR × 12**.
- Do not infer additional quantities, frequency multipliers, rounding conventions, grade-based rates, or eligibility rules.
- Existing category reference CSV, catalogue and global rules are unchanged.

**Status:** Specification committed; Laravel application, PostgreSQL, master data, and Excel implementation are not changed by this documentation update.

## Batch 029 implementation checkpoint — 15 November 2026

[PR #68](https://github.com/muhdmuizz/sistem-abm/pull/68) merged at `4c5a112ff31892df04156c62d69aeb13cb27a360`. Owner-corrected Pakaian Seragam Jawatan now offers only **Pembantu Khidmat Am / Pembantu Makmal**, using the existing rate subset of shared Reference 07. Server and paste guards reject other posts; older valid unrelated-job drafts remain preserved/repairable, with a reselection notice and explicit audited v3 replacement. Bil. Pasang remains fixed at 2.

OS23000 **Perhubungan dan Utiliti** source entry is implemented for its existing canonical mappings: seven dependent choices, manual monthly Kadar, fixed 12 months and exact Kadar × 12 previews. No legacy Utiliti Pukal identity/mapping merge is claimed; that entry remains unconfigured pending reconciliation. Shared SBK Pukal-only behaviour and other definitions remain intact.

Tested application head `f7cdd2553615c4620804fa21359348338c7b1887`; [CI 43670963928](https://github.com/muhdmuizz/sistem-abm/actions/runs/43670963928): **464 tests / 3802 assertions**, PHP 8.4.27 / PostgreSQL 18.7 isolated testing DB, production build and formatter/Chromium passed. Representative final-head desktop/mobile visual review completed; [Batch 029](../development/batch-029-uniform-jobs-utilities.md) records limits. No migration/seed or role/mapping/CSV edits. Batches 028/029 local acceptance remains unconfirmed. Official outputs/totals/completeness, programme inheritance, remaining OS definitions and submission remain pending; Steps 02/03 remain in progress, AD-008 remains Draft.

## Batch 030 checkpoint — 15 November 2026

[PR #70](https://github.com/muhdmuizz/sistem-abm/pull/70) merged at `4458d0ec490de4492e9b6f008dd11615d8322257`. Bida Peruntukan now has one scoped searchable PTJ combobox with explicit selection, keyboard/no-result handling and native-select fallback. OS23000 shows one **Perhubungan dan Utiliti** preparation card using Batch 029's existing seven-path Pukal/Bukan Pukal editor. The older Utiliti Pukal standalone preparation card is removed; authorised old records remain under **Rekod sedia ada** within that card. Active older records retain read access; inactive ones are explicitly preserved without an unusable open link. New old-identity activation is blocked; old-only permissions do not grant canonical permissions. Other OS variants remain separate.

Tested application head `24e40b2cc29b5b0a309ca0d9d0ea91f258808578`; [CI 43674654094](https://github.com/muhdmuizz/sistem-abm/actions/runs/43674654094): **468 tests / 3842 assertions**, PHP 8.4.27 / PostgreSQL 18.7 isolated testing DB; build/formatter/Chromium passed and 15 new final-head desktop/mobile/fallback captures reviewed. [Batch 030](../development/batch-030-ptj-selector-utility-card.md) records limits. No migration/seed, financial record/permission merge, CSV edit, new OS editor or formula change. Local execution remains unconfirmed. Underlying legacy data reconciliation, official financial integration and programme/submission work remain pending; this is not a claim of physical-device/accessibility or production readiness.

## Batch 031 checkpoint — 15 November 2026

[PR #72](https://github.com/muhdmuizz/sistem-abm/pull/72) merged at `8ac02d13c0304a115783fa49190634e0b27812f9`. Owner explicitly confirmed there is **no real business data** in the current development system and authorised discarding obsolete OS23000 **Utiliti Pukal** test budgets. Batch 030's preservation panel/compatibility handling is removed. A targeted migration deletes obsolete outputs/Butiran/Anggaran and old OS permissions, repoints four existing Kod Aktiviti mappings to **Perhubungan dan Utiliti**, removes the obsolete reference and bumps affected Bidaan revisions. Current canonical budgets and unrelated records remain; no full reset or reference reseed. Catalogue: **32 identities / 30 eligible / 2 excluded**; mappings: **105 / 103 eligible**, including eight actual OS23000 source mappings. Historical 33/31 counts are superseded by this inventory.

The approved shared **OS29000 MySTEP** source grid is now implemented for all three existing variants/seven mappings, using the unchanged four JUMLAH monthly rates, independent categories/purposes, Kitaran-year dates and manual budgeted months. Exact preview = Bil. Unit × Kadar × Bilangan Bulan; date duration does not determine months. Title-case headers and accounting-style money retained.

Tested application head `005776cec1c85ebd3cdbabcb889b04925e31f228`; [CI 43679552938](https://github.com/muhdmuizz/sistem-abm/actions/runs/43679552938): **474 tests / 3925 assertions**, PHP 8.4.27 / PostgreSQL 18.7 isolated test DB, production build/formatter/Chromium passed. Twelve representative final-head desktop/mobile captures reviewed; [Batch 031](../development/batch-031-utility-cleanup-mystep.md) records limits. Local targeted migration/update remains pending. Official outputs/totals/completeness, programme inheritance and submission remain pending; AD-008 remains Draft.

## 13 December 2026 owner decision — UAT-019-01

For Perhubungan dan Utiliti with Kategori Bukan Pukal, Bilangan Bulan is entered as a whole number from 1 to 12. Anggaran Setahun multiplies monthly Kadar by the entered months. New incomplete drafts carry no month default and cannot generate a total before month entry. Older saved rows retain the previously implicit 12-month amount. Pukal stays fixed at 12 months. The distinct SBK variant retains its existing rule. This section supersedes the historical fixed-month treatment above for Bukan Pukal only. The existing Excel column identity remains Bilangan Bulan.
