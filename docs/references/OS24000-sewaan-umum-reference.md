# OS24000 — Sewaan (Umum): category and Kadar reference

**Owner-confirmed reference:** 12 November 2026. **Owner-approved column applicability and calculation:** 14 November 2026. **Scope:** Approved reference/specification; source-editor implementation is recorded in the Batch 037 checkpoint below.

## Identity

This is the reference for **OS24000 — Sewaan (Umum)**. **Sewaan (Mesin Fotostat)** has a [separate approved reference](OS24000-sewaan-mesin-fotostat-reference.md); this document does not merge its categories or rates.

## Approved category mapping

| Level | Field |
| --- | --- |
| **Kategori1** | **Kategori Sewaan** (`Berkontrak`, `Tidak Berkontrak`) |
| **Kategori2** | **Kategori Peralatan** |
| **Kategori3** | **Jenis Peralatan** |
| **Kadar** | **Mandatory user-entered** |

The [machine-readable category CSV](OS24000-sewaan-umum-kategori.csv) contains **64 combinations**: the same 32 equipment selections for each rental arrangement. `Kategori3` for **Tanah** is left blank in both source combinations; **do not invent a Jenis Peralatan** or force a fabricated category value.

Normalise only repeated interior whitespace from the supplied table (e.g. `Tidak   Berkontrak`, `Alat   Kelengkapan`). The two supplied category-wording variants for broadcasting equipment are retained as distinct source labels when applicable:

- **Berkontrak:** Kategori2 `Sewa Alat Kelengkapan Penyiaran`; Kategori3 `Alat Kelengkapan Penyiaran`.
- **Tidak Berkontrak:** Kategori2 `Alat Kelengkapan Penyiaran`; Kategori3 `Alat Kelengkapan Penyiaran`.

## Mandatory Kadar

**Kadar for Sewaan (Umum) is provided by the user** for every applicable record, and must be present for the item to be complete. No fixed rate or Gred-based lookup is supplied in the original category source. The subsequently approved calculation is recorded below.

The owner's **universal decision** is recorded separately in [the shared Kadar rule](shared-mandatory-kadar-rule.md): every applicable Kadar is mandatory, whether derived automatically from approved references/calculations or entered by the user. This does **not** introduce new rate rules for other OS or override their documented input modes.

## Boundaries

This file documents the 64 supplied category paths, with no change to the source's actual options. Sewaan (Umum) and Sewaan (Mesin Fotostat) are handled as **separate Anggaran entries because their Kod Aktiviti differ**, notwithstanding their shared Kod Objek; do not merge them or their category references. Master OS catalogue, Kod Aktiviti mapping, ADs, Laravel and PostgreSQL are unchanged.

## Current owner-approved rule — UAT-020-01

This decision supersedes the historical shared Bilangan Bulan multiplier and category-specific date applicability recorded below and in [issue #237](https://github.com/muhdmuizz/sistem-abm/issues/237). It applies only to OS24000 Sewaan Umum.

| Kategori Sewaan | Tarikh dan Tempoh | Kadar dan Anggaran |
| --- | --- | --- |
| Berkontrak | **Tarikh Mula Kontrak** and **Tarikh Tamat Kontrak** are required. Read-only Tempoh follows the inclusive start-date-based, month-end-clamped convention used by Batch 131. Reject leftover days without rounding or proration. | Kadar Bulanan is RM per unit per month. Anggaran = Bil. Unit × Kadar Bulanan × derived whole months. |
| Tidak Berkontrak | **Tarikh Mula** and **Tarikh Tamat** are required. Partial ranges are valid. Read-only Tempoh is informational. | Kadar is the quoted rental price per unit. Anggaran = Bil. Unit × Kadar. |

Dates stay in the Kitaran year. The direct and Program/ Aktiviti entry pathways remain available. Owner decision, 20 December 2026: programme-linked Sewaan Umum is always Tidak Berkontrak. On generation or selection, use both programme dates as editable defaults if both rental dates are blank and fall in the Kitaran year. Never overwrite a date that the user has entered. A later programme edit does not synchronise rental dates. Berkontrak is standalone and uses the actual contract dates. Older linked Berkontrak records remain readable for review; do not unlink, convert, or reprice them automatically. Neither category has an editable Bilangan Bulan, Kekerapan or daily/weekly rate selector. Equipment mappings, mandatory Kadar and canonical export columns remain in place. The existing Bilangan Bulan export field carries the derived factor for Berkontrak and is blank for new Tidak Berkontrak entries. Existing draft values and submitted snapshots are preserved on read and through unrelated changes.

## Historical approved 27-column applicability — 14 November 2026

Applies to OS24000 **Sewaan (Umum)** only, for the 64 approved combinations. The 27 canonical Excel headers and global rules remain unchanged.

| No. | Canonical column | Status | Behaviour |
| ---: | --- | --- | --- |
| 01 | OBJEK SEBAGAI | Active | Auto from selected Anggaran |
| 02 | JPNT/ PPD | Active | Auto from authorised Bidaan PTJ |
| 03 | SEKTOR/ SEKOLAH | Active | Controlled Tempat Bertugas choice under PTJ |
| 04 | NAMA PROGRAM/ AKTIVITI/ TUJUAN | Active | User input |
| 05 | TARIKH MULA | Conditional | Applicable only for KATEGORI1 = Berkontrak |
| 06 | TARIKH TAMAT | Conditional | Applicable only for KATEGORI1 = Berkontrak |
| 07 | TEMPOH | Conditional | Calculated from dates only when KATEGORI1 = Berkontrak |
| 08 | NAMA | Inactive | — |
| 09 | JAWATAN | Inactive | — |
| 10 | GRED | Inactive | — |
| 11 | KATEGORI1 | Active | Berkontrak / Tidak Berkontrak |
| 12 | KATEGORI2 | Active | Approved dependent Kategori Peralatan |
| 13 | KATEGORI3 | Active | Approved dependent Jenis Peralatan; preserve intentionally blank Tanah records |
| 14 | UNIT | Inactive | — |
| 15 | GRED PENCERAMAH/ FASILITATOR | Inactive | — |
| 16 | BIL. UNIT | Active | User input |
| 17 | LOKASI URUSAN RASMI | Inactive | — |
| 18 | KADAR | Active | Mandatory manual input |
| 19 | JARAK | Inactive | — |
| 20 | KEKERAPAN | Inactive | — |
| 21 | JAM | Inactive | — |
| 22 | BILANGAN HARI | Inactive | — |
| 23 | BILANGAN BULAN | Active | Manually entered |
| 24 | ANGGARAN JUMLAH SETAHUN | Active | Calculated automatically |
| 25 | KATEGORI SUMBER PERUNTUKAN | Active | Auto from Bidaan Aktiviti Kewangan |
| 26 | KATEGORI PROGRAM | Deferred | Program/ Aktiviti pathway |
| 27 | KATEGORI PESERTA | Deferred | Program/ Aktiviti pathway |

**Reconciliation: 12 Active + 10 Inactive + 3 Conditional + 2 Deferred = 27.**

### Approved conditional date treatment

- **Berkontrak:** columns 05 TARIKH MULA and 06 TARIKH TAMAT apply; column 07 TEMPOH is calculated from those dates.
- **Tidak Berkontrak:** columns 05–07 are inactive.
- No additional date-to-month conversion or formula is approved. **BILANGAN BULAN remains manually entered in both cases**, independent of the computed TEMPOH.

### Approved annual calculation

For both Berkontrak and Tidak Berkontrak:

**ANGGARAN JUMLAH SETAHUN (column 24) = BIL. UNIT (column 16) × KADAR (column 18) × BILANGAN BULAN (column 23).**

KADAR is mandatory manual input, and BILANGAN BULAN is manual rather than fixed at 12. No further multiplier, rate, rounding, or eligibility rule is introduced.

**Historical specification checkpoint (14 November 2026):** Approved specification committed; that documentation commit did not modify Laravel code, database, master reference CSV or Excel export. Later implementation is recorded below.

## Batch 037 checkpoint — 16 November 2026

[PR #85](https://github.com/muhdmuizz/sistem-abm/pull/85) merged at `d95b86029a72a77da72e7e0932b6dadeb3f4be3f`. OS24000 Sewaan Umum source editor implements five existing mappings and all 64 approved paths, three-level dependent categories with cascading resets, blank Tanah leaves, distinct broadcasting labels and Berkontrak-only Kitaran-year dates/inclusive day duration. Exact draft preview = Bil. Unit × manual Kadar × manual Bilangan Bulan; dates never set months. No migration/seed/reset, reference/rate/catalogue/mapping/permission/export-schema changes. Photocopier rental remains separate and unimplemented.

Checkout access recovered without changing workflow/credentials/permissions after browser inspection confirmed existing settings were correct; precise transient upstream cause unconfirmed. [CI 43799773291 attempt 2](https://github.com/muhdmuizz/sistem-abm/actions/runs/43799773291) at `29932d87de94f89a018d01c15595a403b3337520`: **510 tests / 5,119 assertions**, PHP 8.4.27/PostgreSQL 18.7 isolated testing DB; build/formatter/Chromium passed. Later commits changed documentation only. Reviewed 14 rental and three existing-editor captures from 382 PNGs / 22 rental captures; [Batch 037](../development/batch-037-sewaan-umum-spreadsheet.md) records coverage, earlier failures and review limits.

Local sync/financial acceptance remains pending; prior unconfirmed local statuses are unchanged. Official outputs/totals/completeness, programme inheritance and submission remain pending; AD-008 remains Draft and Steps 02/03 in progress. Complete remaining OS editors before consolidated editor UI refinement; usability defects fixed as encountered. No routine server restart required.

## OS24000 Program/ Aktiviti entry pathway — 16 November 2026

Owner confirmed OS24000 can also use Program/ Aktiviti as an entry pathway. Direct entry remains available; programme association/inheritance is a separate implementation scope. This applies to Sewaan Umum as well as the separate Fotostat/Riso identity; only Fotostat/Riso has the paired Bacaan Meter dependency implemented in [Batch 038](../development/batch-038-fotostat-meter-linkage.md). Sewaan Umum's approved categories, dates and formula remain unchanged.
