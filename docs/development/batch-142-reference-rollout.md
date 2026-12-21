# Batch 142 - Superadmin reference editing (release blocker)

In progress from dev `a3bfa5c` (PR #294); the pilot passed 657 tests/9,238 assertions in GitHub CI. Windows 8001 was on the equivalent tested `97a9b19` build. This batch does not deploy or publish actual rates.

## Acceptance and coverage

Owner direction: all system master references and shared rates are manageable by Superadmin before release. A rate publication updates the current amounts of every affected bid in the selected active Kitaran, including Dalam Semakan and Muktamad, while original submitted versions and other Kitaran remain unchanged. Use audited, revision-checked Pinda → Semak Impak → Terbit for effective shared rates. Use existing organisational lifecycle safeguards and preserve stable IDs and in-use mappings. Do not turn per-bid manual prices or an unmapped grade into an invented official rate. Source evidence itself remains retained; the effective reference it supplies is what is managed.

| Reference family | Current gap |
| --- | --- |
| OS21000 travel and transfer | First slice: active-Kitaran publication and current read totals. Effective list and label management is not yet complete. |
| OS29000 Umum | 18 shared rates and display labels covered by pilot; verify remaining category/reference and lifecycle cases. |
| OS15000, OS22000, OS26000, OS27000, OS28000, OS29000 MySTEP, OS42000 TASKA | Wire each existing calculation family to published references; distinguish manual and automatic entries. |
| OS11000–14000 payroll, overtime and statutory components | Trace shared scales, allowances and statutory rule inputs through payroll/OT separately. Do not alter the governing formulas. |
| OS23000, OS24000, OS25000, OS27000 other, OS29000 Pakej/Bacaan Meter, OS42000 SBK | Make effective selections editable and verify the existing manual/contract/derived amount rules. |
| PTJ, Aktiviti Kewangan and Tempat Bertugas | Existing labels and lifecycle are manageable; inventory locked fields and linked scope restrictions before editing them. |
| Other system master references | Verify activity codes/mappings, job/grade and RPM references in inventory before release; no presumption of coverage. |

Relevant decisions: AD-003/005/006/009/011/013, Batch 125 for the original OS21000 publication flow, Batch 141 for the pilot. The first slice does not retroactively apply historic draft-only publications to already submitted snapshots. New publications affect the current projection, and previous versions remain immutable. CI, Windows UAT and merge evidence pending.

## OS21000 verification
- Windows isolated PostgreSQL/PHP 8.4.25: the travel, Umum and overtime regression group passed (30 tests; 1,273 assertions). After the final review-discussion display change, the exact OS21000 publication scenario passed independently (1 test; 60 assertions). Blade compilation, syntax and diff checks passed.
- The regression exercises a stale preview on a bid status change, historical draft-only publication, a newly published rate updating current review totals from RM1,650.00 to RM1,815.00, unchanged submitted versions, other Kitaran isolation, and the inactive-cycle guard. Changes affecting current values in the latest submission are shown separately in the review list, detail and discussion. Official historical versions keep their pinned reference. No Windows UAT data or production changed.