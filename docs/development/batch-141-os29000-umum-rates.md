# Batch 141 — OS29000 Umum reference pilot

In progress, based on dev `1f325fe` (PR #293). That batch's signed-in UAT was on equivalent application content `05a2939`. This batch does not change the lifecycle actions or styles.

Approved scope: the Superadmin publishes cycle-specific changes to the 18 automatic rates and can rename displayed references without changing source keys. Four manually entered prices remain per-bid. Follow the existing Pinda → Semak Impak → Terbit pattern with a recorded reason and stale-preview rejection. A cycle is eligible for publishing when it has a currently open, effective phase with a scope. Other cycles and stored submission snapshots are not written. Make current values visible separately from historical submitted amounts.

Authority: owner-approved pilot and snapshot rule, AD-003/006/009/011/013, and [Umum source reference](../references/OS29000-umum-reference.md). No new rate assumptions, recalculation of another OS, production changes, or extra local server. Tests and Windows UAT evidence pending.

## Verification

Windows isolated PostgreSQL / PHP 8.4.25: 2 pilot feature tests, 50 assertions passed, including RM18 to RM19, grouped and standalone rows, unchanged original ciphertext, current and original values in review, role and cycle enforcement, stale preview and manual rates. Blade compilation and JavaScript syntax checked. Full GitHub CI and signed-in Windows UAT pending. No UAT migration or live publication performed.
