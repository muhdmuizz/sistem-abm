# Batch 119 — Delete a programme with its linked draft rows

Local baseline `8515a79` records the live Batch 118 UAT promotion. The owner confirmed that the programme deletion should include its associated records.

Padam lists the affected OSs and row counts on confirmation. The existing audited financial deletion service removes each linked draft row, including legacy OS21000 sources. The programme, its participant counts and components are removed in the same transaction. Preserve common Anggaran containers, other programmes, unrelated rows and earlier submitted snapshots. A row blocked by existing permissions or financial safeguards causes the entire deletion to roll back. Existing Fotostat pair confirmation still applies to a linked pair.

The isolated PostgreSQL Programme and OS21000 suites passed 34 tests and 813 assertions. The checks confirmed deletion of a legacy named claim with its programme, preservation of another programme in the same OS, and rollback of the first financial deletion when a later linked row was protected. Chromium inspected the linked OS confirmation at 390 and 1440 px.

Owner-approved local promotion pinned port 8001 to `a44f33fa74279f0537561b22dfbbf15caf05ca2a`. Both programme deletion routes were registered, the login and protected-route smoke checks passed, and counts in ten UAT database tables matched before and after. The existing UAT server process and local Development checkpoint were retained. Signed-in owner UAT remains pending.

The owner confirmed successful deletion of PROGRAM UJIAN (Kursus/ Bengkel, 01–03 January 2028) after reviewing the affected 44 rows. Read-only checks confirmed the programme and its linked rows were removed, the separate Taklimat programme was preserved, and the deletion audit event was present. Grouped OS21000 UAT continues separately.
