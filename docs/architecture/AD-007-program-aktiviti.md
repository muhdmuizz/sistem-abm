# AD-007 — Program/ Aktiviti

**Status:** Finalised — approved architectural contract; OS-specific specialisation deferred to AD-008  
**Date:** 10 November 2026  
**Related:** AD-002 — Canonical Financial Data Hierarchy; AD-004 — Anggaran Wizard Architecture; AD-008 — OS Catalogue & Calculation Framework

## 1. Foundational principle

**Program/ Aktiviti is a guided workflow façade (a lobby) into the existing Anggaran (OS) wizards.** It is not an alternative financial hierarchy, separate calculation engine, duplicate financial store or independent wizard.

**Anggaran = OS** is the main financial entity and stores **Butiran Anggaran**. Butiran may be entered directly from the Anggaran (OS) list or through a Program/ Aktiviti, which guides the Penyedia Anggaran through its selected OS.

**Owner UAT notes, 8 December 2026:** Direct navigation between Program/ Aktiviti and related Anggaran (OS) is desired in both directions; contextual hyperlinks may be sufficient. Preserve authorised scopes, stable programme identities and the existing financial hierarchy. For programme-entry Nama Pegawai, the owner requested editable default names by category, such as `Jemputan #1`, `Jemputan #2`. Confirm the exact category labels, numbering scope and behaviour on edits/removals before implementing; users may retain generated names through submission or enter real names during drafting. Real-name entry is optional. This note does not define new eligibility, calculation or persistence rules.

The canonical hierarchy remains:

**PTJ → Aktiviti Kewangan → Bidaan → Anggaran (OS) → Butiran Anggaran**

Each programme has a unique **Program/ Aktiviti ID**. Programme-related Butiran Anggaran reference this ID and their parent Anggaran (OS), regardless of entry route; free-text programme names are never linking keys.

## 2. OS selection and shared wizard

1. The programme displays applicable OS as a checkbox checklist, including progress/status for each selected OS.
2. Checking an OS enables the consistent action **Lengkapkan Butiran Anggaran**. Unchecked OS have no such action.
3. Clicking the action opens the **existing AD-004 Anggaran wizard**, scoped to the current Program/ Aktiviti ID and selected OS. No separate wizard or financial records are created.
4. When entering through Program/ Aktiviti, the wizard's OS dropdown and **Sebelumnya/Seterusnya** navigation show only OS selected for that programme. **Kembali ke Program/ Aktiviti** returns to the same programme checklist, subject to safe autosave/navigation.
5. Direct entry from the main Anggaran list continues to offer all applicable OS in the Bidaan; programme associations must still be preserved where relevant.
6. Some OS may be selected and locked automatically by programme characteristics.

### Safeguards for changing OS selection

- Checking an OS adds it to the programme's required OS list.
- Unchecking an OS with **no saved programme-associated Butiran Anggaran** is allowed immediately.
- Unchecking an OS **with saved programme-associated Butiran Anggaran is blocked** until those records are explicitly removed through the authorised deletion workflow.
- Never silently delete, detach, orphan or reassign financial records. Apply AD-004 audit/deletion rules and preserve historical submission snapshots.
- Automatically required OS remain locked while their triggering programme characteristics apply.

## 3. Completion and validation

Programme completion is calculated from **its own** required fields and programme-associated Butiran Anggaran, separately from the overall OS completion in the Bidaan:

- **Belum Mula:** no OS selected.
- **Belum Lengkap:** OS selected but no associated Butiran, any selected OS lacking valid Butiran, any associated Butiran incomplete/invalid, or required programme fields invalid.
- **Lengkap:** all required programme fields valid, every selected OS has at least one valid programme-associated Butiran, and all associated Butiran are complete/valid.
- Revalidate automatically when programme or associated financial data change. No manual **Tandakan Lengkap**.
- Overall Anggaran (OS) completion evaluates all its relevant Butiran in the Bidaan; programme completion evaluates only Butiran linked to the given programme. One programme may be Lengkap while another using the same OS is Belum Lengkap.

## 4. Maklumat Program/ Aktiviti — approved four-section arrangement

### A. Objektif

Three cascading, database-backed selections, in this order:

1. **Teras Strategik**
2. **Strategi**
3. **Prakarsa**

Each is required; available choices depend on the preceding selection.

### B. Maklumat Program/ Aktiviti

- **Nama Program/ Aktiviti** — required.
- **Jenis Program/ Aktiviti** — required dropdown, **Umum; Sukan; Kokurikulum**.
- **Kategori Program/ Aktiviti** — required dropdown, **Kursus/ Bengkel; Taklimat; Mesyuarat; Perjumpaan; Pemantauan**.

Do not mix the Jenis and Kategori choices. **Pegawai** and **Guru** are also separate participant classifications, not a combined category.

### C. Pelaksanaan

- **Peringkat** — Kebangsaan; Negeri; Daerah.
- **Kaedah Pelaksanaan** — Pakej; Bukan Pakej.
- **Tarikh Mula** and **Tarikh Tamat** — valid chronological dates within the selected Kitaran ABM year.

**Pakej** reveals **Komponen Pakej** with **Penginapan, Makan Minum, Sewaan Dewan, Sewaan Peralatan** (the owner-approved four-component list, superseding the earlier three); at least one applicable component must be selected. See [OS29000 Pakej reference](../references/OS29000-pakej-reference.md). The system automatically selects and locks the relevant OS, such as OS29000 Pakej or applicable OS42000, according to rules to be specified in AD-008. Switching to **Bukan Pakej** removes the package requirement only subject to the saved-Butiran safeguards above; never silently remove financial records.

### D. Bilangan Jemputan/ Urus Setia dan Peserta

These are **separate, required, positive headcounts**, captured once at programme level through category/classification breakdown rows. The totals are **derived from the rows**, not separately entered. Every row quantity must be a positive integer (minimum 1); **each group must have at least one valid row and a positive total**. Zero, negative and fractional headcounts are invalid.

#### D1. Jemputan/ Urus Setia

Only the following categories are available:

| Kategori | Required classification |
| --- | --- |
| **Pegawai** | **Gred 9 dan ke atas** |
| **AKP** | **Gred 1–8** |

Each row records category, applicable grade and positive **Bilangan**. **Guru, Murid and Lain-lain are not options** for Jemputan/ Urus Setia.

#### D2. Peserta

| Kategori | Required classification |
| --- | --- |
| **Pegawai** | **Gred 9 dan ke atas** |
| **Guru** | **Gred 9 dan ke atas** |
| **AKP** | **Gred 1–8** |
| **Murid Rendah** | **Tahun 1–6** |
| **Murid Menengah** | **Tingkatan 1–6** |
| **Lain-lain** | **Catatan wajib**; no grade |

Each row records category, its required grade/Tahun/Tingkatan or Catatan, and positive **Bilangan**. **Pegawai and Guru must remain distinct categories**, even though their grade ranges are the same. **Lain-lain remains available for Peserta only**, with mandatory Catatan.

#### Financial calculation principle

Headcounts are **financial estimation inputs**, not merely descriptive metadata. Applicable OS estimates use eligible quantities and relevant rates (**Bilangan Layak × Kadar Berkaitan**), with exact eligibility, mappings, rates and formulas defined under **AD-008**. Relevant OS wizards reuse programme breakdown data without redundant re-entry; changes to breakdowns trigger recalculation or revalidation of affected estimates.

## 5. Data context and draft handling

**Aktiviti Kewangan, PTJ and Tempat Bertugas** come from the user's authorised, database-backed context rather than being redundantly re-entered. Users may progressively **Simpan Draf** with incomplete programme fields; however, the programme cannot be **Lengkap** until all required programme fields, both positive headcount groups and selected OS/Butiran validations pass.

## 6. Complete programme inheritance and change management

- **Every field and value available in Program/ Aktiviti is inherited by its associated Anggaran (OS) wizard**, including identity, objectives, classifications, implementation dates, Pakej components, both detailed headcount breakdowns and authorised organisational context.
- Program/ Aktiviti is the **single authoritative source** for programme-owned values. The wizard must not require duplicate entry or permit independent editing of inherited programme fields; changes occur in Program/ Aktiviti.
- All inherited information is available to the wizard, but only contextually relevant fields need to be displayed; inheritance does not imply every field participates in every OS calculation.
- For **draft** Anggaran, programme changes synchronise automatically, triggering recalculation or revalidation of affected estimates while preserving unrelated OS-specific inputs where valid. Financial amount changes must be clearly indicated to users.
- **Submitted financial snapshots are immutable**. Later changes belong to the authorised Pindaan workflow and cannot rewrite historical submissions.
- The **exact inheritance-to-OS mappings, calculation dependencies, eligibility rules, rates, formulas, and specialised OS requirements must be specified for every applicable OS in AD-008 before implementing the complete inheritance/recalculation engine**. This is an explicit implementation dependency, not an unresolved AD-007 decision.

## 7. Design boundary and closure

- **AD-004 is finalised**; this document reuses its shared wizard, autosave, row validation, safe navigation, deletion and audit rules.
- **AD-008** will determine precise OS mapping, package eligibility, automatic prepopulation, rates, calculation formulas and specialised OS wizard behaviour.
- **AD-007 is finalised.** Its programme workflow, data contract, validations and change-management principles are approved. Detailed OS pages and their calculation mappings are the next design task under AD-008.

## OS29000 Pakej entry-route follow-up — 15 November 2026

The owner reaffirmed Program/ Aktiviti as Pakej's intended future entry point and is considering making it the **only** entry route by restricting direct Pakej entry. This is a recorded proposal pending a final decision/implementation, scoped to OS29000 Pakej. The general direct-entry contract above and Batch 033's current editor are unchanged. Revisit the proposal during programme-to-Pakej integration, reusing the existing grouped editor and actual programme ID. See the [Pakej entry-point direction](../references/OS29000-pakej-reference.md#pakej-entry-point-direction--owner-note-15-november-2026). No new approval status, financial rule or application behaviour is introduced by this note.

## Owner-approved Fotostat dependency and entry pathway — 16 November 2026

OS24000 can also use Program/ Aktiviti as an entry pathway; direct entry is not restricted by that note. Programme linkage/inheritance implementation remains separate.

OS24000 Sewaan Mesin Fotostat dan Riso activates its paired OS29000 Bacaan Meter atomically in the same Bidaan, respecting both permissions/catalogue mappings/Fasa/role guards. Direct meter activation is blocked. Paired deactivation retains drafts and links; explicit reactivation retains source-only drafts. Each saved rental item creates/updates one linked meter item, sharing workplace/category/location/current and overall contract dates. Meter copies and per-copy rate remain independent/initially blank. Under the owner-approved 27 December 2026 correction, meter months derive from the same inclusive whole-calendar-month Kontrak Semasa dates; legacy stored factors are not rewritten on read. Rental is authoritative for shared details; no automatic financial copying or duplicate creation on repeated saves.

Existing unlinked meter drafts remain separate until explicit user selection/review. Linking preserves chosen meter financial inputs; only a financially blank generated meter may be explicitly replaced and deleted. Deletion of a rental requires confirmation displaying linked meter values and current revisions, then atomically audits/removes both sources/link. Direct copy/removal of linked meters uses rental instead; rental copy creates an independent pair. No name-based matching. Submitted/finalised and generated-output safeguards remain. These approved dependency rules supersede earlier standalone activation/source-ownership boundaries only for this pair; the financial identities/formulas and reference CSVs remain separate.

Implementation/verification is recorded in the Batch 038 checkpoint below; local acceptance remains pending.

## Batch 038 implementation checkpoint — 16 November 2026

[PR #87](https://github.com/muhdmuizz/sistem-abm/pull/87) merged at `9f294dc9a33c6b6dbb544e0505fa7b0bfe83a42d`. The approved rental editor and dependency/linkage rules above are implemented and cloud-verified at `75809c99be402bf0d0805837286557e2519d247a`: [CI 43817060723](https://github.com/muhdmuizz/sistem-abm/actions/runs/43817060723), 521 tests / 5,233 assertions, build/exact-money/Chromium passed. See [Batch 038](../development/batch-038-fotostat-meter-linkage.md) for guard coverage and reviewed/uninspected states. One additive linkage migration and local acceptance remain pending. Programme association/inheritance and official financial outputs/totals/completeness/submission remain deferred; direct entry remains available. No reference/rate/catalogue/mapping/export-schema changes. AD-008 remains Draft; this does not mark the broader AD implemented.

## Owner-approved Section E consolidation — 28 November 2026

Section C retains Peringkat and Tarikh Mula/Tamat only. Section E is the single expenditure selection point: selecting OS29000 Pakej derives Kaedah Pelaksanaan = Pakej; otherwise Bukan Pakej. Retain the derived attribute for programme reporting. Select the four existing Pakej components here (at least one when Pakej is selected), not in Section C. Selecting OS29000 Iktisas (Umum) reveals the existing service categories and options from its reference. Both may be selected; no new exclusivity, rates, formulas or direct-entry restriction. These are programme-level selection metadata; automatic generation/inheritance remain later Batch 052 scope.

## Jemputan / Urus Setia distinction — 28 November 2026

The existing combined Section D group now offers Jemputan — Pegawai, Jemputan — AKP, Urus Setia — Pegawai and Urus Setia — AKP. Pegawai retain grades 9 and above; AKP retain grades 1–8. OS14000 generates only Urus Setia — AKP; OS21000 includes all four and eligible Peserta. Meals continue to count all participants. Existing ambiguous historical Pegawai/AKP categories are retained in storage, not guessed; choose the specific role on editing before relying on overtime generation. Additive constraint migration; local and automated verification pending.

## Pakej entry action — 28 November 2026

Owner directed OS29000 Pakej's Tambah Aktiviti action to open the existing Tambah Program/ Aktiviti wizard. Preselect eligible Pakej in Section E when arriving through this action; existing programme and component editing and Iktisas Umum entry are unchanged. This is the navigation action only, not an additional restriction on existing direct records or a new financial rule. Browser regression adjusted; automated and local verification pending. No migration.

## Programme-only travel entry — 28 November 2026

New OS21000 Perjalanan Sara Hidup Umum, Sukan and Kokurikulum rows must be generated through Program/ Aktiviti. The direct editor replaces row creation with Tambah Aktiviti opening the existing programme form with matching Jenis preselected. Block direct new travel source creation and copying, including paste expansion. Preserve existing records and authorised edits; Tuntutan Perbelanjaan Pertukaran and other OS are unchanged. This supersedes earlier standalone-entry allowance for the three named travel variants only. No migration. Updated legacy travel fixture and browser regression; verification pending.

## OS25000 exclusion — owner decision, 28 November 2026

Remove OS25000 Bahan-bahan Makanan dan Minuman from Program/ Aktiviti selection, new association and generation. Eight existing eligible variants remain. Standalone OS25000 retains its approved inactive Tujuan field, catalogue, rates and formulas. Historical programme-linked OS25000 records are preserved for authorised direct editing, not regenerated or copied into new associations. No migration or deletion; verification pending.

## Owner-approved Programme/OS navigation and Takwim — 27 December 2026

Every active OS that supports Program/ Aktiviti (the programme-enabled catalogue in `PilihanOsProgram`) exposes **Buka Program/ Aktiviti** from both the summary and the relevant editor. Keep **Tambah Program/ Aktiviti** distinct from opening the existing list. Return navigation carries only an estimate identity authorised within the same Bidaan; invalid, unavailable or out-of-scope identities fall back to the Bidaan list. Existing programme-specific OS links and safe draft navigation remain.

The Program/ Aktiviti page offers **Senarai** and **Takwim**. Both read the same authorised, filtered programme metadata and respect the current Kitaran/ PTJ/ Aktiviti Kewangan/ Tempat Bertugas scope. Takwim shows the selected month in the Kitaran year, Sunday through Saturday, includes each programme on all dates in its saved range (inclusive), and shows a start-only draft on its known start date. Programmes without a start date remain accessible in Senarai and are counted separately. The mobile equivalent presents a dated agenda without page overflow. Takwim is read-only presentation, not a new planning or financial store; edits use the existing authorised programme form. No new persistence, eligibility, calculation or financial hierarchy.
