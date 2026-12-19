# Batch 119 — Delete a programme with its linked draft rows

Local baseline `8515a79` records the live Batch 118 UAT promotion. The owner confirmed that the programme deletion should include its associated records.

Padam lists the affected OSs and row counts on confirmation. The existing audited financial deletion service removes each linked draft row, including legacy OS21000 sources. The programme, its participant counts and components are removed in the same transaction. Preserve common Anggaran containers, other programmes, unrelated rows and earlier submitted snapshots. A row blocked by existing permissions or financial safeguards causes the entire deletion to roll back. Existing Fotostat pair confirmation still applies to a linked pair.

The isolated PostgreSQL Programme and OS21000 suites passed 34 tests and 813 assertions. The checks confirmed deletion of a legacy named claim with its programme, preservation of another programme in the same OS, and rollback of the first financial deletion when a later linked row was protected. Chromium inspected the linked OS confirmation at 390 and 1440 px. Promotion and owner UAT are pending.
