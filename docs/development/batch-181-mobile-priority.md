# Batch 181 — ABM-MOB-AUDIT-01 mobile priority corrections

Approved 26 December 2026 MYT. Baseline merged dev Batch 180 `8b3cba7d1a6e418cc8cd2a74bbe1ea1779817a2d` ([PR #342](https://github.com/muhdmuizz/sistem-abm/pull/342)); Windows UAT is pending (last Batch 179), Cloud preview Batch 180 verified. [System-wide audit](https://github.com/muhdmuizz/sistem-abm/issues/297#issuecomment-8088143973): 412 synthetic fixture states × five mobile widths, 2,060 observed renders; actual owner screenshots confirm mobile filter and navigation placement issues.

## Approved scope and constraints
- MOB-01: explicit filter reset grouping with last related field, including searchable selectors, fallback and Analisis. Retain reset semantics.
- MOB-02: dedicated navigation slot for page header Kembali preceding the heading on mobile; content actions stay associated with heading; preserve return URLs and safeguards.
- MOB-03: expose the existing single server-determined cycle context in mobile shell; full account identity available in the drawer. No selector or role change.
- MOB-04: preserve native Markdown source table headers, order and values with contained mobile scrolling.
- MOB-05: 44 CSS px touch targets for payroll reorder/remove and mobile drawer links.
- **Desktop must remain as it is** (owner confirmed 26 Dec). No financial/role/data/migration/production changes, extra explanatory notes, new services or other visual redesigns. MOB-06–08 deferred to a separate review.

## Evidence
JDS pin `4d2535a7ef07cba6bcd7bb09767133b39f2ef3ff`, JDS-16–19, AD-013 sections 02–06 and 12, JES FE-08/09/14. Before/after rendered fixture checks and CI on PostgreSQL 16/18 required. Current in progress; Windows and Cloud synchronisation require separate acceptance. Physical device and complete accessibility acceptance remain open.

## Isolated verification (26 December MYT)
- PostgreSQL 16 isolated synthetic tests: **783 tests / 13,389 assertions**; Vite build passed. No actual UAT/Cloud database or application configuration touched.
- Fresh full-suite captures: 358 current rendered fixture states. Headless Chromium 158 at 320, 390, 430, 600 and 740 CSS px: **1,790 geometry observations**, zero document overflow, detached ordinary reset controls, misplaced Kembali, hidden cycle context or undersized sampled action buttons. Focused CI-compatible script: **448** fixture/viewport checks, all six role drawers, 44px payroll/drawer targets, native no-JavaScript fallback, source header/scroll checks, mobile/desktop guard passed.
- Desktop comparison against baseline: 358 matching fixture states at 768, 1024 and 1440 CSS px (**1,074 comparisons**), no measured changes in equivalent heading, page action, reset and source-table geometry after restoring the original 4px desktop Kembali inset. Different synthetic welcome names are not treated as layout changes; equal-content geometry, heading anchors and control placement compared.
- Read-only source Markdown tables retain their original values and headings in contained mobile scroll regions. Mobile cycle context is the existing label; account's full name remains available in the drawer. The owner-approved buttons retain styling and destination. No new visible descriptions.
- CI exact review tree and actual Cloud/Windows acceptance pending. Fixture results are not physical-device or production certification.


## Final checkpoint
[PR #343](https://github.com/muhdmuizz/sistem-abm/pull/343) merged dev `7cba7e207e78687af3f7d34349874df5d9bcaf55` (tree `9c85a1b430e359ee6a5383f50111c6acc23a9ad4`). [CI 51920205950](https://github.com/muhdmuizz/sistem-abm/actions/runs/51920205950) both PG16/18 passed 783/13,389, 13 operation tests and 448 browser checks each. [Existing Cloud sync verified](https://github.com/muhdmuizz/sistem-abm/pull/343#issuecomment-8088927666), 59 migrations unchanged, 51-table and access/identity/config fingerprints unchanged, /up and /login HTTP 200, 23 tests/773 assertions and 194 isolated rendered checks. Windows remains Batch 179 pending. Owner actual mobile acceptance revealed header context and spacing; Batch 182 mobile-only correction follows. No production change. Earlier pending statements are historical.
