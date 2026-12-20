# Batch 118 — Delete a draft programme from the list

Local baseline `eba4e453f718053808042dfd166e781e1e8fa8f6`. Owner requested a Padam action in the programme list. AD-004 and AD-007 govern confirmation, audit and linked financial records.

Editable rows offer Padam beside the existing action. Confirmation shows the exact programme and uses existing programme scope, draft-state, revision and Superadmin reason rules. Programmes with linked Butiran Anggaran remain blocked. Successful deletion removes the programme metadata and its local components and headcounts in one transaction with the audit event and Bidaan revision. Submitted snapshots remain intact.

The isolated PostgreSQL programme suite passed 21 tests and 219 assertions. It covered successful audited deletion, stale and protected-state rejection, and preservation of linked financial rows. Chromium confirmed the list action, confirmation and cancellation at 390 and 1440 px. The Vite build passed.

Owner-approved local promotion pinned port 8001 to `e8ef513f5d5767a44b60f304916cf63927538350`. The login returned HTTP 200, the anonymous Padam request redirected to login, and the served stylesheet matched the checkout. Record counts across ten `sistem_abm_uat` tables matched before and after promotion. The existing UAT server and Development checkout were retained. Owner UAT remains pending.
