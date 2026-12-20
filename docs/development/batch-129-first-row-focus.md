# Batch 129 — First new Anggaran row focus

Baseline: GitHub `dev` at `c659ce870935cd1f338d4d6047bbe93ec7986a7a` includes Batch 128 via [PR #280](https://github.com/muhdmuizz/sistem-abm/pull/280). Port 8001 remains on Batch 128. The original focus change `0c25581` was replayed on the existing unpublished review branch.

Scope: UAT-G006 in [issue #237](https://github.com/muhdmuizz/sistem-abm/issues/237). **Tambah Baris** focuses the first editable field of the first new row in the shared Anggaran grid and scrolls it into view. Existing rows, values, order, and the normal **Simpan Draf** boundary are preserved. The change follows the pinned JDS and JES revisions in [AGENTS.md](../../AGENTS.md#pinned-jpnt-standards) and [AD-013](../architecture/AD-013-system-ui-ux-interaction-design.md). Financial rules and Bilangan Bulan are outside this batch.

Targeted verification on `faa48fb4e6d2f67e8b759e5e174f449bb868bcc6`: RentalSpreadsheetTest and FotostatLinkTest passed on PHP 8.4.25 and fresh isolated PostgreSQL 18.6 (18 tests, 407 assertions). Six Chrome checks passed at 1,440 and 390 CSS px using freshly rendered synthetic Sewaan fixtures. Enter on **Tambah Baris** focused the first editable field after adding one row to an empty draft, one row to a populated draft, and five rows to a populated draft. The two existing draft rows retained their keys, field values and order. Reload restored the same original draft, and the browser sent no write requests. JavaScript syntax and Git whitespace checks passed. The full suite was skipped locally for this bounded change.

Owner UAT, merge and release acceptance are pending.
