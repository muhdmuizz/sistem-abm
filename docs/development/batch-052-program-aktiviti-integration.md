# Batch 052 — Program/ Aktiviti integration

Status: scope discovery and programme form refinement in [PR #119](https://github.com/muhdmuizz/sistem-abm/pull/119). Programme-to-Butiran Anggaran linkage is pending.

## Programme OS choices — owner decision, 26 November 2026

The owner specified the following seven groups for the programme OS checklist.

| Kod Objek | Catalogue scope |
| --- | --- |
| OS14000 | Bayaran Lebih Masa |
| OS21000 | Perjalanan Sara Hidup (Umum), (Sukan), (Kokurikulum) |
| OS24000 | Sewaan (Umum) only; canonical catalogue label Sewaan |
| OS25000 | Bahan-bahan Makanan dan Minuman |
| OS27000 | Bekalan Alat Pejabat only |
| OS29000 | Perkhidmatan Iktisas dan Perkhidmatan Lain Yang Dibeli dan Hospitaliti (Umum) |
| OS29000 | Pakej (Mesyuarat/ Bengkel/ Kursus) |

Use the canonical OS identities and existing PTJ, Aktiviti Kewangan, Fasa and role rules. OS21000 Tuntutan Perbelanjaan Pertukaran and other unlisted OS are outside the programme checklist. OS24000 Sewaan Mesin Fotostat dan Riso, OS29000 Bacaan Meter, OS27000 Pakaian Seragam and OS27000 Bekalan dan Bahan-bahan Lain are excluded from the programme checklist. The standalone Fotostat rental/meter dependency and financial input rules stay in effect. The Nama Syarikat correction is tracked separately in PR #120.

AD-007 remains the approved shared-wizard and programme-inheritance contract. Inheritance and calculation mappings must be resolved per OS. Pakej-only direct-entry restriction is pending the owner's decision, as is the precise automatic selection/locking behaviour.

## Owner direction — 27 November 2026

Use one consistent checklist workflow; checking an OS should generate actual programme-linked Butiran Anggaran using reliable existing programme data, then expose only remaining OS-specific inputs through the existing editor. OS14000 generation is restricted to Urus Setia (AKP), one row per eligible person. For OS21000, the owner illustrated one row per participant (45 participants produce 45 rows); exact eligible Urus Setia/participant categories per variant remain to be confirmed. For other OS, initial blank/inherited rows and category-dependent quantity prepopulation are proposed, not approved mappings. Do not invent rates or infer rental, printing, hall or other requirements from headcounts. Preserve saved input, stable identities, permission/phase checks and explicit deletion safeguards. Financial integration is not implemented. UI placement and precise mappings remain pending.

## Owner-authorised implementation slice — 28 November 2026

Steps 1–2 only: persistent programme OS checklist, scoped links into existing editors, and stable nullable programme identity on manually saved Butiran. Direct editor entry remains available; no programme registration prerequisite or automatic name matching. Existing rows remain unlinked. Existing OS activation workflow remains separate; selected inactive OS must be activated before opening. No row generation, inheritance mapping, new rates, totals or programme completeness automation. Programme workplace changes and removing a selected OS are blocked when linked drafts would be affected. Additive migration; CI and local acceptance pending. Backup: owner confirmed PostgreSQL dump/list and Git bundle verification on 27 November; encryption verification and isolated restore remain pending under AD-012.

## Section E consolidation — 28 November 2026

Owner approved one selection point: move package components out of C, derive Kaedah Pelaksanaan from OS29000 Pakej selection, and reveal Pakej or Iktisas detail options beneath selected OS29000 rows using existing references. Persist programme service choices and existing package components; no financial row generation or recalculation. New additive migration adds service selections. Existing package drafts are offered their prior selection when eligible. Verification and local acceptance pending.

## Owner-approved OS14000 inheritance — 28 November 2026

For programme-linked OS14000 only, generate exactly one row per Urus Setia (AKP) person from Section D, excluding Pegawai and all Peserta. Each row retains the originating numeric Gred level. Restrict Jawatan to REF-07 positions having a matching numeric Gred, and restrict the dependent Gred code to that same level (e.g. Gred 5 permits only valid codes at level 5). Amend Section D to change the inherited grade. Inherit workplace, programme name/purpose and start/end dates; Nama and Jawatan are manual, with Gred chosen from the restricted options. Kadar and Anggaran follow existing OS14000 calculations. Jam Sehari, Hari Setiap Kejadian, Kekerapan Sebulan and Bilangan Bulan remain manual. No automatic inference of chargeable duration. Direct OS entry unchanged. Approved design only; implementation deferred until remaining mappings are discussed. Owner reported Section E and editor linkage working locally; full automated verification remains separate.

## Owner-approved OS21000 inheritance — 28 November 2026

Applies to Perjalanan Sara Hidup (Umum), (Sukan) and (Kokurikulum). Generate one row per eligible person from both Section D Jemputan/ Urus Setia and Peserta breakdowns. Include Pegawai, Guru and AKP only, respecting the existing categories available in each group; exclude Murid Rendah, Murid Menengah and Lain-lain. Each generated row inherits its originating numeric Gred level, restricting Jawatan and dependent SSPA Gred codes to matching REF-07 entries exactly as for OS14000. Change the grade through Section D, not the linked editor. Existing travel components, rates and calculation rules remain unchanged; component-level additional row requirements are not amended by this decision. Design approved, implementation pending.

## OS29000 Iktisas (Umum) — owner decision, 28 November 2026

For selected Makan Minum services (Mesyuarat, Program, Majlis Persaraan), inherit Bil. Orang from the combined Jemputan/ Urus Setia and Peserta headcounts in Section D. Keep the respective approved reference rates and Bil. Unit × Kadar formula; no additional duration multiplier. Other Iktisas service generation rules remain under discussion. OS24000 and OS25000 inheritance discussion deferred by owner. Design only; not implemented.

## Owner-approved remaining OS generation rule — 28 November 2026

For selected OS without established headcount-based generation, create one mandatory initial Butiran Anggaran row per selected OS, linked by Program/ Aktiviti ID. Make the programme available as a Tujuan choice in the respective editor wherever applicable. Additional rows may be added by Penyedia Anggaran by selecting that programme in Tujuan; these share the same stable programme identity, not a name-based match. Keep the programme Belum Lengkap until associated required rows pass validation. Existing OS-specific inputs, rates and formulas remain authoritative. This is a minimum of one row, not a maximum. For grouped Iktisas/Pakej, retain selected service/component metadata; the exact component expansion is not separately approved. OS14000, OS21000 and Iktisas Makan Minum retain their approved headcount rules. No new meal rates for now. Design recorded; generation/inheritance implementation pending.

## Steps 3–4 implementation — 28 November 2026

Draft implementation uses the existing audited activation and source-save services on programme save. Stable generated slot identity and numeric grade are stored outside OS-specific source payloads (additive migration). OS14000 and the three travel variants generate one row per approved headcount; other OS receive one initial source, with existing grouped Pakej/Iktisas selections represented as group components. Iktisas meals inherit combined headcount without changing rates. Programme fields are server-normalised on linked editor saves; direct new rows can explicitly choose the programme ID. Repeated saves reconcile slots; empty surplus personnel slots may be removed through audited reconciliation, populated surplus rows require review. Existing manual linked initial rows are reused where possible. Source-only deletion remains explicit; a subsequent programme save regenerates missing required slots while OS remains selected. Section E shows a conservative Belum Lengkap for selected OS until Step 5 implements authoritative completeness. Generation is transactionally bounded to 10,000 person rows per OS per save (reject, never truncate); large-volume performance, integration CI and local acceptance pending. No new financial formula, rate, export format or architecture.

## Jemputan / Urus Setia distinction — 28 November 2026

The existing combined Section D group now offers Jemputan — Pegawai, Jemputan — AKP, Urus Setia — Pegawai and Urus Setia — AKP. Pegawai retain grades 9 and above; AKP retain grades 1–8. OS14000 generates only Urus Setia — AKP; OS21000 includes all four and eligible Peserta. Meals continue to count all participants. Existing ambiguous historical Pegawai/AKP categories are retained in storage, not guessed; choose the specific role on editing before relying on overtime generation. Additive constraint migration; local and automated verification pending.

## OS21000 selection refinement — 28 November 2026

Automatically select the eligible matching OS21000 Umum/Sukan/Kokurikulum according to Section B Jenis Program/ Aktiviti; freeze all travel checkboxes and derive selection server-side on checklist save. No forced activation of unavailable mappings. Existing linked-row removal protections apply when Jenis changes. No migration; verification pending.

## Owner-approved headcount row restriction — 28 November 2026

OS14000 and all three programme travel variants restrict manual add/copy/delete and paste expansion of programme-linked rows. Section D is the only row-count authority; audited reconciliation can remove unused surplus generated rows subject to existing safeguards. Standalone unrelated rows and requirement-driven programme rows retain existing add/copy/delete. Iktisas meal quantity remains inherited. No migration. Automated and local acceptance pending.

## Pakej entry action — 28 November 2026

Owner directed OS29000 Pakej's Tambah Aktiviti action to open the existing Tambah Program/ Aktiviti wizard. Preselect eligible Pakej in Section E when arriving through this action; existing programme and component editing and Iktisas Umum entry are unchanged. This is the navigation action only, not an additional restriction on existing direct records or a new financial rule. Browser regression adjusted; automated and local verification pending. No migration.

## Programme-only travel entry — 28 November 2026

New OS21000 Perjalanan Sara Hidup Umum, Sukan and Kokurikulum rows must be generated through Program/ Aktiviti. The direct editor replaces row creation with Tambah Aktiviti opening the existing programme form with matching Jenis preselected. Block direct new travel source creation and copying, including paste expansion. Preserve existing records and authorised edits; Tuntutan Perbelanjaan Pertukaran and other OS are unchanged. This supersedes earlier standalone-entry allowance for the three named travel variants only. No migration. Updated legacy travel fixture and browser regression; verification pending.

## OS25000 exclusion — owner decision, 28 November 2026

Remove OS25000 Bahan-bahan Makanan dan Minuman from Program/ Aktiviti selection, new association and generation. Eight existing eligible variants remain. Standalone OS25000 retains its approved inactive Tujuan field, catalogue, rates and formulas. Historical programme-linked OS25000 records are preserved for authorised direct editing, not regenerated or copied into new associations. No migration or deletion; verification pending.

## Tujuan refinement — owner decision, 28 November 2026

OS27000 Bekalan Alat Pejabat displays Tujuan with Operasi Pejabat (standalone, default) or an existing authorised programme selecting this OS. Resolve programme name by stable Program/ Aktiviti ID; retain the canonical source payload and existing financial rules. This supersedes the direct-entry inactive column 04 rule for Operasi Pejabat. Existing standalone drafts display Operasi Pejabat; existing programme-linked drafts display their programme. New rows can select a programme; existing linked identities remain protected. Canonical dates/duration mapping remains as approved and is deferred to output integration. No schema migration; automated and local verification pending.

## Batch 052 Step 5 — programme totals and completeness (28 November 2026)

Draft implementation extends Batch 051's saved-source completeness to eligible programme OS using existing adapter validation and exact preview calculations. Programme summary evaluates scoped linked records, current inherited fields/grades, required headcount slots, selected grouped components and metadata completeness. Incomplete sources do not contribute amounts; grouped sources retain their all-components-complete subtotal rule. Section E displays per-OS status and saved complete amounts, and a final Jumlah. OS25000 historical associations are excluded from programme totals as owner directed. No duplicate financial storage, new rate/rounding policy, migration or submission transition. Verification and local acceptance pending; Step 6 end-to-end validation remains outstanding.

## Local Step 5 acceptance — 28 November 2026

Owner reported successful local verification of Section E saved totals and completeness. This confirms the requested local check only; full PostgreSQL/browser and end-to-end coverage remains pending. Reconciliation with dev preserves the merged Fotostat correction and existing MDs.


## Step 6 regression correction — 29 November 2026

[CI 46147154802](https://github.com/muhdmuizz/sistem-abm/actions/runs/46147154802) at `682e720503bddcab253974d20d288d954284e275`: isolated PostgreSQL suite 589 passed / 2 failed (7,563 assertions); build and Chromium skipped. Two legacy expectations conflicted with approved Batch 052 rules: OS27000 now displays Tujuan, and OS14000 must reject manually added programme-linked headcount rows. Correct regression expectations while retaining standalone entry, scope checks and atomic rejection assertions. No application code, database schema, financial rule or reference change. Rerun pending.


## Step 6 browser correction — 2 December 2026

[CI 46169536705](https://github.com/muhdmuizz/sistem-abm/actions/runs/46169536705) at `14ee580`: 591 PostgreSQL tests passed (7,572 assertions) and the production build passed. Chromium found that the shared Jawatan filter hid all Uniform options because Uniform has no Gred column. Apply that filter only to rows with an inherited programme grade. Update the office-supplies browser assertion to expect the approved Operasi Pejabat purpose in the request. Full rerun pending.


[CI 46840034946](https://github.com/muhdmuizz/sistem-abm/actions/runs/46840034946) at `63e857b` passed 591 PostgreSQL tests (7,572 assertions), the build and the Uniform browser check. Chromium then reached a second legacy OS27000 assertion that prohibited the approved Tujuan field. Replace that requirement with a positive Operasi Pejabat default check and retain the assertions for the other inactive fields. Full rerun pending.


## Step 6 verification — 2 December 2026

[CI 46841139817](https://github.com/muhdmuizz/sistem-abm/actions/runs/46841139817) passed at application head `011306d07672fe6213e6c8c3c0d390ae0d55f398`: 591 tests / 7,572 assertions on PHP 8.4.28 and isolated PostgreSQL 18.7, production build and Chromium browser checks. Owner confirmed local Step 5 earlier. Merge checkpoint and final Windows synchronisation pending.


## Batch 052 merge checkpoint — 2 December 2026

[PR #119](https://github.com/muhdmuizz/sistem-abm/pull/119) merged into `dev` at `74f1c82b4a2b1bb9b0de9751eeb45f233219406d`, with verified application head `011306d`. Local Step 5 was user-confirmed. Final Windows sync and confirmation of the four additive Batch 052 migrations remain pending. No seed or reset is required for Batch 052.


## Batch 052 Windows synchronisation — 2 December 2026

The owner reported `[DONE] Batch 052 (74f1c82) synced and migrations checked.` This confirms Windows synchronisation and the four targeted migration checks. The final browser recheck of Section E after synchronisation remains unconfirmed. The earlier local Step 5 acceptance still stands.
