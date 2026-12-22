# Batch 142 - Superadmin reference editing (release blocker)

In progress from dev `a3bfa5c` (PR #294); the pilot passed 657 tests/9,238 assertions in GitHub CI. Windows 8001 was on the equivalent tested `97a9b19` build. This batch does not deploy or publish actual rates.

## Acceptance and coverage

Owner direction: all system master references and shared rates are manageable by Superadmin before release. A rate publication updates the current amounts of every affected bid in the selected active Kitaran, including Dalam Semakan and Muktamad, while original submitted versions and other Kitaran remain unchanged. Use audited, revision-checked Pinda → Semak Impak → Terbit for effective shared rates. Use existing organisational lifecycle safeguards and preserve stable IDs and in-use mappings. Do not turn per-bid manual prices or an unmapped grade into an invented official rate. Source evidence itself remains retained; the effective reference it supplies is what is managed.

| Reference family | Current gap |
| --- | --- |
| OS21000 travel and transfer | First slice: active-Kitaran publication and current read totals. Effective list and label management is not yet complete. |
| OS29000 Umum | 18 shared rates and display labels covered by pilot; verify remaining category/reference and lifecycle cases. |
| OS15000 | 100 mapped direct benefit rates and four HPA amounts now managed. BIPs KGT must share the personnel/payroll editor; medical rates remain manual. Effective category lists remain open. |
| OS22000 | 104 mapped fixed rates now use active-cycle publication. Effective category and manual-reference lifecycle management remains open. |
| OS26000, OS27000 office supplies, OS28000 | Approved catalogue fixed rates have an active-Kitaran editor. Effective option/unit management and separately approved new items remain open. |
| OS29000 MySTEP and OS42000 TASKA | Shared monthly rate publication added for all three MySTEP variants and TASKA. MySTEP category and purpose list management remains open. |
| OS11000–14000 payroll, overtime and statutory components | Trace shared scales, allowances and statutory rule inputs through payroll/OT separately. Do not alter the governing formulas. |
| OS23000, OS24000, OS25000, OS27000 other, OS29000 Pakej/Bacaan Meter, OS42000 SBK | Make effective selections editable and verify the existing manual/contract/derived amount rules. |
| PTJ, Aktiviti Kewangan and Tempat Bertugas | Active, never-used PTJ and Tempat Bertugas can correct structural fields. Linked or seeded identities need a prospective reassignment or replacement flow. Related Kod Aktiviti and OS mappings remain separate. |
| Other system master references | Verify activity codes/mappings, job/grade and RPM references in inventory before release; no presumption of coverage. |

Relevant decisions: AD-003/005/006/009/011/013, Batch 125 for the original OS21000 publication flow, Batch 141 for the pilot. The first slice does not retroactively apply historic draft-only publications to already submitted snapshots. New publications affect the current projection, and previous versions remain immutable. CI, Windows UAT and merge evidence pending.

## OS21000 verification
- Windows isolated PostgreSQL/PHP 8.4.25: the travel, Umum and overtime regression group passed (30 tests; 1,273 assertions). After the final review-discussion display change, the exact OS21000 publication scenario passed independently (1 test; 60 assertions). Blade compilation, syntax and diff checks passed.
- The regression exercises a stale preview on a bid status change, historical draft-only publication, a newly published rate updating current review totals from RM1,650.00 to RM1,815.00, unchanged submitted versions, other Kitaran isolation, and the inactive-cycle guard. Changes affecting current values in the latest submission are shown separately in the review list, detail and discussion. Official historical versions keep their pinned reference. No Windows UAT data or production changed.
## Monthly-rate and organisation verification
- Shared monthly rates: MySTEP Taraf Akademik and TASKA are managed by Superadmin through the same active-cycle preview and publication flow. Cross-variant MySTEP, separate cycles and immutable submission versions are verified. Only the reference total used by ABM is editable here; underlying separate contribution rates and the source evidence are not rewritten.
- Active, never-used PTJ may correct Kod PTJ, Kategori and Daerah. Unused Tempat Bertugas may correct Jenis and PTJ. The existing audit and canonical-identity protections remain. Linked scope changes need a separately verified reassignment path; this is not full coverage. No changes to actual references or rates were published.
- Isolated PHP 8.4.25/PostgreSQL regression: 26 passed, 496 assertions (monthly publication, MySTEP/Taska calculation regressions, OS29000 Umum, organisation structure/labels/permissions and OS source browser). Blade templates cached, PHP lint and diff checks passed. Latest-head GitHub CI and Windows browser UAT pending.

## Fixed supplies and maintenance
- Reuse the versioned shared-rate registry for the source-backed OS26000 catalogue (42 rates for 2028, or 37 when planning fuel is not approved), 194 OS27000 office-supply references, and the two fixed OS28000 entries. Eight manual maintenance entries remain per bid. Unapproved fuel is not made editable. Item proposals are excluded from this shared source editor and remain in their own workflow.
- Paginate and search larger catalogues; preserve selected Kitaran and working filters on return. Existing mappings, calculation formulas, immutable submission versions and other Kitaran are unchanged.
- GitHub CI on the earlier monthly head found one fixture mismatch: the OS21000 paging test had no active Fasa and correctly received 409. The fixture now uses an active cycle and retains the existing paging and filter assertions.
- Windows isolated PostgreSQL/PHP 8.4.25: 35 fixed-rate, previous monthly, preparation and OS21000 paging tests passed (1,206 assertions). The final office search/pagination and unchanged per-bid maintenance price additions passed a separate 2-test check (60 assertions). Blade compilation, PHP lint and diff checks passed; full CI and Windows UAT pending.

- Full CI run 50779016202 passed 662 tests and failed two. Unsaved bidding contexts now use the baseline without fetching any other Kitaran, and OS27000 office supplies tests verify Kadar Rujukan and its read-only source link. Both regressions and the OS21000 paging case passed on isolated PostgreSQL (3 tests, 72 assertions). Corrected full CI pending.

## OS rate table insets
- JDS-16–19 and AD-013 §01.1 govern this correction. Windows Superadmin reported that the OS29000 Umum reference table's outside cells were too close to the border. Shared desktop rate tables now use 16 CSS px at the outside edges and 12 CSS px between columns, keeping monetary alignment, the existing focus indicator and mobile card layout. Other proposal tables retain their original density. No change to rates or data.
- Prior corrected full CI run 50781059868 passed on c8ec1d6; that run predates this layout correction. Signed-in Windows browser UAT remains pending.
- Headless Chrome rendered four representative rate-table states at 1440, 800 and 390 CSS px. Desktop OS29000 outer cell padding changed from 8 to 16 px (17 px from the outside of the 1 px border), headers and values remained aligned, and 390 px mobile geometry was unchanged. This used representative markup, not a signed-in UAT session.

- Expanded the spacing audit to the full seeded OS catalogue: 28 eligible entries and two excluded entries, with 35 original-source views and 12 Kadar Rujukan routes identified. Between 768 and 1000 CSS px the general table rule also reduced the OS listing and original-source tables to 8 px. All three OS table variants now use 16 px outer and 12 px interior desktop padding; document-style sources keep their panel padding and mobile styling is unchanged. Expanded route regression included; latest CI and signed-in Windows 8001 layout verification pending.


## OS22000 mapped shared rates
- Reuse the existing Superadmin rate management and active-cycle impact/publication protocol. 104 effective fixed source rows are identified by location, family status, numeric source grade and claim, with the existing mapping reused across job grades; 16 unmapped C/15 and six blank/manual source rows remain excluded. Original source file and Kadar times one calculation are retained.
- The separate Pengangkutan Barang price and the manual claims remain bid-entered. No invented grade mappings, manual rate publication, or actual reference publication.
- Isolated Windows PostgreSQL regression: 16 tests, 427 assertions passed, including all 35 original-source routes, 13 rate routes, shared publication, and existing OS22000 workflows. A stale orphaned function in the isolated test database was removed without cascade after verifying its identity and zero concurrent sessions; tests then passed. PHP lint and diff checks passed.
- Test publication of RM350 to RM375 repriced draft, Dalam Semakan and Muktamad in the active cycle while submitted snapshots and other Kitaran remained unchanged; same numeric source grade across DG9/N9, other status and manual rates were checked. Full CI and signed-in Windows 8001 acceptance remain pending.

## OS15000 direct fixed benefits
- Extend the same publication flow to 100 mapped source-grade fixed benefit rates plus four HPA amounts. The shared numeric source-grade resolver matches OS22000 and OS15000 exactly. Retain unmapped/blank source grades and manual rates unchanged. BIPs derives from the same KGT used by payroll; manage that master reference once across both consumers rather than publishing conflicting per-OS values. No new rate on medical, fee or territory-manual paths.
- Isolated Windows PostgreSQL: 26 tests / 857 assertions passed across OS15000, OS22000, prior shared rates and the full catalogue route audit (35 original-source views, 14 managed rate routes). PHP lint and diff check passed. Test publications RM500 to RM525 and RM1,000 to RM1,025 repriced active-cycle draft, submitted and Muktamad; other cycles, original snapshots, BIPs and manual amounts remain unchanged. Full CI and Windows 8001 UAT pending.
- Next shared reference priorities: personnel/grade, salary median and KGT; allowances, statutory and overtime rules; uniform JIK; then effective category/option lifecycle and linked organisational mappings. Preserve approved formulas and source evidence. Do not count source browsing as editable coverage.