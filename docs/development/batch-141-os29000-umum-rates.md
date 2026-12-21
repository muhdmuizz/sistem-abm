# Batch 141 — OS29000 Umum reference pilot

In progress, based on dev `1f325fe` (PR #293). That batch's signed-in UAT was on equivalent application content `05a2939`. This batch does not change the lifecycle actions or styles.

Approved scope: the Superadmin publishes cycle-specific changes to the 18 automatic rates and can rename displayed references without changing source keys. Four manually entered prices remain per-bid. Follow the existing Pinda → Semak Impak → Terbit pattern with a recorded reason and stale-preview rejection. A cycle is eligible for publishing when it has a currently open, effective phase with a scope. Other cycles and stored submission snapshots are not written. Make current values visible separately from historical submitted amounts.

Authority: owner-approved pilot and snapshot rule, AD-003/006/009/011/013, and [Umum source reference](../references/OS29000-umum-reference.md). No new rate assumptions, recalculation of another OS, production changes, or extra local server. Tests and Windows UAT evidence pending.

## Verification

Windows isolated PostgreSQL / PHP 8.4.25: 2 pilot feature tests, 50 assertions passed, including RM18 to RM19, grouped and standalone rows, unchanged original ciphertext, current and original values in review, role and cycle enforcement, stale preview and manual rates. Blade compilation and JavaScript syntax checked. Focused regression: 16 tests, 767 assertions on the same functional head, including Umum, OS21000 and OS catalogue. On Windows 8001 at `a716c2a`, the additive migration ran after validating the private UAT backup archive. Signed-in Superadmin selected active Kitaran 2028, opened Makan Minum (Program) and previewed RM18.00 → RM19.00. The displayed draft impact was RM912.00 → RM956.00 on one detail in one bid. Cancelled back to the rate list without publishing. Catalogue follow-up only removes duplicate entry points and clarifies the link to the original source. Exact-head full GitHub CI and follow-up visual retest pending; no merge or production deployment.

### OS21000 JDS acceptance correction

Tuntutan values are repeated data, not unique row headings. Use the shared text-cell styling and keep the semantic column heading. Chromium with ABM CSS at 1440 and 390 CSS px on the Superadmin rate fixture at default zoom confirmed normal weight (400, versus 600 before) matching Lokasi. At 1440 the text and its heading have the same measured left edge (41 px in the fixture); at 390 the stacked text cells share their measured left edge (31 px), with no page overflow at either width. No rate, role, filter, action or data change. Signed-in UI check and exact-head CI tracked in PR #294.
