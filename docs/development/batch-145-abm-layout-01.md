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
