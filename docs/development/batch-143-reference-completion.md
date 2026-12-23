# Batch 143 — ABM-REF-01: completion of Superadmin reference administration

Approved by owner 23 December 2026, 07:29 MYT. Baseline: `dev` at `fa87f251b1849ba94d8216c29cb2cae8061a9471`, [merged PR #295](https://github.com/muhdmuizz/sistem-abm/pull/295). Windows 8001 tested implementation `7f3a58c`, full CI 51082229952 (674 tests, 9,937 assertions) and documentation-only head `b12bcec` CI 51086994044. No production deployment. One review branch from dev; no additional UAT port.

## Scope and audit (source inspection, not a rendered or runtime pass)

Inventory against the seeded `anggaran-os-catalogue.csv`, `SumberRujukanOs`, `RujukanKadarBerkongsi`, `Definisi*`, routing and organisational services: 30 OS entries, 28 eligible; POL and AMal remain expressly excluded. 19 managed rate routes. A visible source/rate page is not proof of editable option coverage. Reuse stable canonical values, audited lifecycle, immutable source evidence, active-cycle rate publication and original submission snapshots. Do not change formulas or ABM-BTN-01 styling.

| OS / effective reference | Existing management | Gap / boundary |
| --- | --- | --- |
| 11000 Gaji dan Upahan | 131 median, 130 fixed KGT; shared job/grade lifecycle | Salary bounds/VU7 rule inputs; approved mapping and vacancy policy required |
| 12000 Elaun/ Imbuhan Tetap | 137 matched REF-08 rates | Remaining source rows, eligibility and mapping need authoritative determination |
| 13000 Sumbangan Berkanun | Manual monthly contribution, annualisation | No sourced shared rate; shared personnel controls already apply |
| 14000 Bayaran Lebih Masa | shared personnel rates and derived hourly amount | Two standard purposes; preserve programme context and formula |
| 15000 Faedah-faedah Kewangan Yang Lain | 104 direct rates, shared BIPs KGT | 17 category paths; manual and derived options, not invented amounts |
| 15000 Bayaran Perubatan | Source-only, nine categories | Editable category labels/lifecycle and same-rule manual additions; preserve kidney contract semantics |
| 21000 Perjalanan Umum, Sukan, Kokurikulum (3 OS) | shared active-cycle rate publication | Claim/component and location selections, grouped eligibility and grade mapping protected |
| 21000 Tuntutan Perbelanjaan Pertukaran | shared active-cycle rate publication | Move/family/claim/component paths and mapping; retain existing logic |
| 22000 Pertukaran/ Penempatan | 104 mapped rates | manual transport, status and location/claim options; unmapped source grades protected |
| 23000 Perhubungan dan Utiliti | seven source bill paths | Shared bill options, preserve Pukal/Bukan Pukal semantics and 12-month/manual rules |
| 24000 Sewaan | 64 source branches | editable equipment options; existing contract/partial-month rules unchanged |
| 24000 Sewaan Mesin Fotostat dan Riso | two print types, contract/manual | one shared print-type reference incl. Bacaan Meter; linked records preserved |
| 25000 Bahan Makanan & Minuman | four fixed rates | category display/lifecycle and units (unit changes affecting meaning require explicit approval) |
| 26000 Bekalan Bahan Mentah | 42/37 effective fixed rates depending planning year | category/item/unit registry; preserve proposal approval and Pukal rules |
| 27000 Bekalan Alat Pejabat | 194 fixed references | catalogue selection lifecycle; preserve proposals and approved values |
| 27000 Pakaian Seragam | four fixed rates | labels/lifecycle, job eligibility/JIK formulas remain intact |
| 27000 Bekalan dan Bahan-bahan Lain | Touch 'n Go, free purpose and manual monthly rate | no fixed reference amount or category selector to invent |
| 28000 Penyelenggaraan | two fixed, eight manual rate rows | effective category/type lifecycle |
| 29000 Umum | 18 fixed/4 manual rates, pilot display labels | shared category/service selection lifecycle; protect grouped and standalone semantics |
| 29000 Bacaan Meter | linked print types/manual price/months | share print reference with Fotostat; no duplicate registry |
| 29000 Pakej | four manual components | effective component labels/lifecycle; new calculation basis requires approval |
| 29000 MySTEP, Guru Ganti, PPM Ganti (3 OS) | four academic fixed amounts shared | shared category and purpose option lifecycle, academic option eligibility |
| 42000 Utiliti SBK | four Pukal types, manual rate | shared OS23000 Pukal options; 12 months retained |
| 42000 TASKA | one shared monthly amount | no separate category chooser; preserve approved calculation |
| 29000 POL / 42000 AMal | excluded, reference only | do not activate excluded OS without policy authorisation |

Other administrative references: PTJ, Aktiviti Kewangan and Tempat Bertugas support audited labels/Tambah/lifecycle/protected Padam; never-used PTJ/Tempat Bertugas structural correction is implemented. Linked identity changes cannot be retrospective or silently widen access. 38 source Kod Aktiviti and 105 source activity–OS mapping rows remain seed-only (access settings are not master mapping edits). RPM Teras Strategik/Strategi/Prakarsa is seeded and only used by programme form; lifecycle and historical labels need coverage. OS catalogue supports unused identities only; seeded linked OS codes and titles select typed calculation handlers and cannot be renamed in place. Use display names separate from those canonical identifiers; prospective replacements need an explicit mapping/authority check.

## Implementation boundaries

Maintain one typed effective reference registry with existing source provenance. Labels do not change calculation keys. Lifecycle disallows new selections of inactive options while retaining earlier rows; only genuinely never-used custom records may be deleted. New options require known existing type/approved source, not arbitrary pricing or entitlement rules. Follow AD-005/006/007/008 (approved specific rules), AD-011/013 and exact pinned JDS/JES. Existing active Kitaran rate publication remains authoritative; no real rates are published during UAT. Do not revalue manual bid prices.

Acceptance checklist: every effective reference has an evidenced management path (or explicitly documented policy decision required); no false coverage from source-only pages. Tests cover role, stale revision, lifecycle, old rows, duplicate/retry, calculation, cross-cycle and sealed-version isolation. Exact GitHub CI and Windows 8001 UAT before merge. No implementation or verification claimed at audit start.

### Initial typed selection slice (implementation in progress)

One shared registry preserves original canonical values and source files, with optional source-backed manual additions and audited label/lifecycle operations. Start with medical, shared print, shared Pukal/non-Pukal utility, MySTEP category and purpose. MySTEP category addition is prohibited without a valid variant mapping; labels and lifecycle are supported. Custom never-used items can be removed, with usage marked transactionally on first source save. The source editor and server-side source transaction use the same active-selection guard. This first slice does not complete all OS or organisational/RPM mappings; continue the audit matrix on the same branch. No rates, formulas, historical data, application deployment or Windows UAT state changed.

### Hierarchical option lifecycle extension (not yet verified)

Exact-parent typed adapters for OS15000 benefits, OS24000 rental, OS25000 food, OS26000 materials, OS27000 office supplies/uniform, OS28000 maintenance, OS29000 Umum and Pakej. Existing values can be relabelled/deactivated/reactivated without rewriting source or rate keys. Rental equipment types can be added under an existing contract/noncontract and equipment branch (same approved manual calculation). Other new fixed-rate types, changed units or Pakej calculation bases require their existing proposal/approval/mapping workflows. Proposal item IDs retain their existing authorization/validation. Grouped components are checked by their stable component identity, preventing an inactive option being copied into a new component. JIK amounts remain governed by their existing automatic reference formulas; disabling a manual uniform selection does not remove an existing JIK calculation. Pending: travel/overtime and remaining effective selections, organisation/RPM, specific fixed-rate creation and policy gaps. Tests added for same-parent and cross-parent isolation, shared selection lifecycle and retained/duplicated grouped components. No Windows or production update.
- Extend typed adapters to OS21000 travel/transfer derived claim paths and locations and OS22000 transfer/transport choices; preserve original labels and fixed/manual rate lookup, and hide inactive choices for new grouped claims. OS14000 standard purposes and MySTEP academic selectors now share the audited management screen; dynamic programme identities and governed rate/grade mappings remain protected. Programme Pakej and Umum checklist selections use the same prospective lifecycle guard.
- Add audited Teras Strategik, Strategi and Prakarsa administration: the 7/25/44 source hierarchy retains original numbered identities; display labels and new approved identities, prospective lifecycle, and never-used-only custom deletion. Programmes retain prior inactive selection triples; a new selection requires an active hierarchy. No rewrite of submitted records or official source file. Verification still pending.

### Payroll reference completion (implementation, verification pending)

- Source-backed REF-08 inventory has 477 numeric rows / 21 allowance families. 137 currently grade-mapped amounts retain the existing active-cycle repricing path. Remaining source rows are editable as effective reference values within the active cycle **without** creating an unapproved entitlement or mapping; no bids change for a currently unmapped row. Mark these rows explicitly on the reference and impact screens and retain the four-column source identity for conditional allowances. Manual Elaun Lain and OS13000 remain unchanged. No rule or eligibility inferred from description similarity.
- Expose reference salary minimum/maximum for each of 131 source job–grade identities, validating minimum ≤ median ≤ maximum; preserve 131 median and 130 fixed KGT rows. VU7 retains the existing 9%/RM22,040/RM437.63 formula and intentional blank fixed KGT. Typed percentage and KGM references and VU7 maximum use the same cycle publication and impact workflow; browser preview uses the same parameters. Parameter changes require the existing reason/approval; no default rate or governing formula change. Numeric feature tests verify active-cycle VU7 draft/submitted/Muktamad repricing and immutable snapshots, plus JS exact arithmetic and zero-effect unmapped REF-08 publication.
- [CI 51202794804](https://github.com/muhdmuizz/sistem-abm/actions/runs/51202794804) passed at `04dc921` (676 tests / 9,972 assertions, asset build and browser checks). This verifies the first typed slice only. Expanded head `8da8d52` CI 51204081913 is pending; payroll extension not yet verified. Windows 8001 remains on previous approved implementation; no data changes.
- OS catalogue linked identities receive an audited separate display name. Codes and canonical descriptions continue to select the existing typed calculation, activity mapping and official snapshots; unused identities keep the existing edit/delete protection. Ordinary screen headings use the display name, not the financial key. The OS action row stays within the three-action limit (additional actions in one overflow where needed).
- Source-backed numeric travel/transfer and direct benefit/transport rows are also manageable without creating mappings: 128 OS15000 fixed values (including HPA), 120 OS22000 numeric rows and OS21000 numeric C rows may be amended in an active cycle. Existing canonical grade resolution still excludes unmatched grade C and other unrepresented grades; a zero-impact amendment cannot create eligibility. Empty/manual/contract rates remain per-bid. Fuel planning rates are not invented for a cycle without approved source.
