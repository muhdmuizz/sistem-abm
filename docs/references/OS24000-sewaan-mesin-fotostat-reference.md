# OS24000 — Sewaan (Mesin Fotostat): approved reference

**Confirmed:** 12 November 2026. **Scope:** Reference categories and Kadar mode, not implementation.

## Kategori1 — Jenis Cetakan

| Kategori1 | Kadar mode |
| --- | --- |
| Berwarna | Mandatory user-entered Kadar |
| Hitam dan Putih | Mandatory user-entered Kadar |

**Hitam dan Putih** is the final approved wording, replacing the earlier proposed `Tidak Berwarna` label. **No Kategori2 or subsequent categories** are established for this reference.

**Machine-readable data:** [OS24000-sewaan-mesin-fotostat-kategori.csv](OS24000-sewaan-mesin-fotostat-kategori.csv) — two records.

**Kadar is mandatory**, under the [shared mandatory-Kadar rule](shared-mandatory-kadar-rule.md). The owner has not provided prescribed rates or a separate calculation formula for this reference.

## Distinction and boundaries

This is the reference for **OS24000 — Sewaan (Mesin Fotostat)**. It is distinct in reference content from [OS24000 — Sewaan (Umum)](OS24000-sewaan-umum-reference.md), which uses a three-level category hierarchy. **No decision has been made here to combine or split these references as separate selectable OS identities**.

Do not infer additional categories, quantities, rate formulas, eligibility, or mappings. The original master catalogue, Kod Aktiviti mapping, ADs, Laravel and PostgreSQL are unchanged.

## Approved OS-specific applicability and calculation — 14 November 2026

**Owner-approved for OS24000 — Sewaan (Mesin Fotostat) only.** This Anggaran is distinct from Sewaan (Umum) because its Kod Aktiviti differs. Preserve the existing `Berwarna` / `Hitam dan Putih` KATEGORI1 choices and mandatory manually entered KADAR. KATEGORI2 and KATEGORI3 are inactive.

This specification uses the **30-column Perbelanjaan contract** defined in [AD-008](../architecture/AD-008-os-catalogue-calculation-framework.md), not the superseded 27-column positions.

| Status | New column numbers | Count |
| --- | --- | ---: |
| Active | 01, 02, 03, 05, 06, 07, 08, 09, 10, 14, 19, 20, 21, 26, 27, 28 | 16 |
| Inactive | 04, 11, 12, 13, 15, 16, 17, 18, 22, 23, 24, 25 | 12 |
| Deferred | 29, 30 | 2 |

**16 + 12 + 2 = 30.** The original column meanings are retained when renumbered.

### Contract and financial fields

| Column | Canonical header | OS24000 Mesin Fotostat behaviour |
| ---: | --- | --- |
| 05 | TARIKH MULA | Tarikh Mula Kontrak Semasa; input |
| 06 | TARIKH TAMAT | Tarikh Tamat Kontrak Semasa; input |
| 07 | TEMPOH | Tempoh Kontrak Semasa; whole calendar years and months with inclusive end date |
| 08 | TARIKH MULA KONTRAK KESELURUHAN | Input |
| 09 | TARIKH TAMAT KONTRAK KESELURUHAN | Input |
| 10 | TEMPOH KONTRAK KESELURUHAN | Calculated calendar years, months, days, inclusive end date |
| 14 | KATEGORI1 | Berwarna / Hitam dan Putih |
| 19 | BIL. UNIT | Active financial input |
| 20 | LOKASI URUSAN RASMI | Active; system display label **LOKASI MESIN FOTOSTAT**, canonical export header unchanged |
| 21 | KADAR | Mandatory manual input |
| 26 | BILANGAN BULAN | Derived whole months from Kontrak Semasa. Existing field and export column retained |
| 27 | ANGGARAN JUMLAH SETAHUN | Automatically calculated **BIL. UNIT × KADAR × BILANGAN BULAN** |

Columns 01–03 and 28 retain approved global organisational and sumber peruntukan rules; 29–30 remain deferred to Program/ Aktiviti.

**Contract durations:** Use inclusive end dates for both independent date pairs. For OS24000 Sewaan Mesin Fotostat dan Riso, the approved UAT-005-01 rule derives column 26 only from the whole calendar months of Kontrak Semasa. Reject ranges with leftover days. Kontrak Keseluruhan remains informational; the owner-approved 27 December 2026 correction also derives OS29000 Bacaan Meter months from the linked Kontrak Semasa (see its [reference](OS29000-bacaan-meter-mesin-fotostat-reference.md#owner-approved-revision--27-december-2026)). Existing draft and submitted values are preserved on read.

**Boundaries:** No change to the existing two-row category reference, Sewaan (Umum) references, catalogue, application, database, or Excel workbook is made by this documentation commit. The exact 30-column schema, compatibility measures and change-control gates are recorded in AD-008.

## Owner-approved Fotostat dependency and entry pathway — 16 November 2026

OS24000 can also use Program/ Aktiviti as an entry pathway; direct entry is not restricted by that note. Programme linkage/inheritance implementation remains separate.

OS24000 Sewaan Mesin Fotostat dan Riso activates its paired OS29000 Bacaan Meter atomically in the same Bidaan, respecting both permissions/catalogue mappings/Fasa/role guards. Direct meter activation is blocked. Paired deactivation retains drafts and links; explicit reactivation retains source-only drafts. Each saved rental item creates/updates one linked meter item, sharing workplace/category/location/current and overall contract dates. Meter copies and per-copy rate remain independent/initially blank. Meter months now derive from the same Kontrak Semasa dates under the 27 December 2026 correction. Rental is authoritative for shared details; no automatic financial copying or duplicate creation on repeated saves.

Existing unlinked meter drafts remain separate until explicit user selection/review. Linking preserves chosen meter financial inputs; only a financially blank generated meter may be explicitly replaced and deleted. Deletion of a rental requires confirmation displaying linked meter values and current revisions, then atomically audits/removes both sources/link. Direct copy/removal of linked meters uses rental instead; rental copy creates an independent pair. No name-based matching. Submitted/finalised and generated-output safeguards remain. These approved dependency rules supersede earlier standalone activation/source-ownership boundaries only for this pair; the financial identities/formulas and reference CSVs remain separate.

Implementation/verification is recorded in the Batch 038 checkpoint below; local acceptance remains pending.

## Batch 038 implementation checkpoint — 16 November 2026

[PR #87](https://github.com/muhdmuizz/sistem-abm/pull/87) merged at `9f294dc9a33c6b6dbb544e0505fa7b0bfe83a42d`. The approved rental editor and dependency/linkage rules above are implemented and cloud-verified at `75809c99be402bf0d0805837286557e2519d247a`: [CI 43817060723](https://github.com/muhdmuizz/sistem-abm/actions/runs/43817060723), 521 tests / 5,233 assertions, build/exact-money/Chromium passed. See [Batch 038](../development/batch-038-fotostat-meter-linkage.md) for guard coverage and reviewed/uninspected states. One additive linkage migration and local acceptance remain pending. Programme association/inheritance and official financial outputs/totals/completeness/submission remain deferred; direct entry remains available. No reference/rate/catalogue/mapping/export-schema changes. AD-008 remains Draft; this does not mark the broader AD implemented.

## Nama Syarikat — owner-approved correction, 26 November 2026

Activate the existing canonical **NAMA** field (original 27-column position 08; current 30-column position 11) for Nama Syarikat. OS24000 accepts a manual supplier name: Catat “Kontrak Baharu” jika kontrak baharu dan belum ada syarikat pembekal. Linked OS29000 inherits the name from its rental row as a read-only shared field. Existing drafts with no name remain readable. All financial factors and canonical Excel headers remain as documented above. The former applicability counts are historical; the updated count is 17 Active, 11 Inactive and 2 Deferred.
