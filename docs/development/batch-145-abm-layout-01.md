# Batch 145 — ABM-LAYOUT-01

Baseline: merged ABM-REV-01 `ffb59e7b8d01b61f13da3845e361006b0181c446`. Scope [#299](https://github.com/muhdmuizz/sistem-abm/issues/299), approved by owner. This batch standardizes presentation and prevents a recurrence of the Batch 110 table divider defect without changing financial or permission behaviour.

## Source audit

- 60 authenticated Blade page templates extend the common ABM shell. Prior source had 55 direct page headings, some via partials, only 41 direct eyebrow markers and 19 direct introduction markers. Reference and permission pages sometimes bypassed the heading wrapper. Semakan Bidaan used a bare title.
- 31 ABM Blade templates contain tables; proposal-list selectors applied the Batch 110 fix only locally to semantic row headers, leaving other body tables with inconsistent borders. Dense grids and expandable rows require deliberate variants.
- 30 templates contain native selects; the custom long-list pattern already progressively enhances the PTJ/Tempat Bertugas select. Shared forms and filter widths exist but are implemented with overlapping selectors. Do not rewrite specialized financial pickers or filtering behaviour.

## Implementation and verification plan

- Shared page header and explicit index/workspace/form variant in the shell; migrated page templates while preserving routes, heading text/IDs, forms, actions, context and role restrictions. Consistent page rhythm and focused panel cap. Exact agreed sidebar order/labels in shared navigation, including mobile.
- Move divider equality into shared body-cell rule; mobile list row headers share existing card-cell treatment; ordinary desktop lists keep 16px outer edges, 12px interior spacing. Maintain distinct spreadsheet and expandable geometry.
- Shared existing filter width as a named token across standard toolbars and search fields; retain native/simple or existing enhanced-long-list interaction. Deliberate flexible context and grouped filters remain. No data changes.
- Source contract prevents new authenticated templates bypassing the layout; representative rendered fixtures verify page edges, role layout, mobile/desktop nav order, semantic row dividers and no page-level overflow. Existing CI covers workflow, states, controls and responsive grids. Windows 8001 signed-in visual audit is still required; record exact tested commit, roles/viewports and remaining unexercised states before requesting merge.


## Signed-in Windows 8001 UAT (23 Dec 2026, head b132355)

Verified same 8001 port, isolated `sistem_abm_uji_peranan` session, MOE sign-in, Superadmin and Ketua Bidaan. Utama; Bida Peruntukan empty; Kitaran ABM expanded 2029 and Tambah form; Pengurusan Aktiviti Kewangan populated; Item Baharu empty with five filters; Pengguna & Peranan populated; Objektif RPM, Aktiviti, OS (search 29000 returned seven variants), OS29000 Umum original rates (continuous line and 16px edges), PTJ list/edit (no save), Tempat Bertugas list, Uji Peranan, Semakan queue, snapshot detail version 1 and 2 and Kuiri link inspected at Windows 1920px. No publishing, saving, activation, or business mutations. Existing populated proposal, editable Anggaran, mobile, error/validation and role flow fixtures passed CI; not all were exercised manually in this session.

Findings: old Utama shortcut menu differed from the new sidebar; reference/admin action columns were start-aligned rather than agreed centered placement; Aktiviti and Tempat Bertugas placeholder clipped within shared filter width; focused form notice was wider than form; permission page duplicated adjacent divider; Uji Peranan single activity select stretched unnecessarily; generic row-header rule overrode specialized review vertical alignment. Corrected using shared menu config, desktop action alignment (mobile leading retained), concise scope-specific hints, focused notice cap and section separator, role activity width, low specificity common top divider and explicit review link treatment. Added CI checks. The final changes require rendered re-verification.

Historical URL reported as 404: read-only database probe confirmed bid 2 has 0 records/submissions in normal `sistem_abm_uat`, and exists in isolated `sistem_abm_uji_peranan` with two submissions, version 1 present. Exact URL and link from closed Kuiri worked in Ketua Bidaan role, version 1 RM444.25 (2 h/day), version 2 RM666.37. Correct isolation, not route error. No changes to permissions or routes to accommodate absent record. Original normal Windows 8001 d01b00d restored, HTTP 200/session cookie and same .env hash verified; Chrome returned to ordinary Utama.
