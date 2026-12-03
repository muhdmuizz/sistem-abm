# Batch 054 — Server-side Gaji & Emolumen calculation

Baseline `25d5c3df7c88b34b9897e7ee5f681f9f28cee92e`. Gate 1 for the 15 December release.

The OS11000 calculation uses the server-side Jawatan reference, the established TPG month splits, three months at Gaji Median for Kosong, and the existing VU7 KGT formula. Invalid or incomplete inputs return no total. A calculation test uses actual Jawatan references.

This first change establishes the calculation boundary. Saved draft integration, OS12000–OS13000, official persistence and acceptance remain pending. AD-008 records the official payroll export schema as pending. No migration.

## OS12000 and OS13000

OS11000 passed [CI 47066478566](https://github.com/muhdmuizz/sistem-abm/actions/runs/47066478566) at `5890db3`. Added a server-side calculator for allowances and contributions using actual REF-08 data, fixed Kosong ITP/BISH, and exact three- or twelve-month annualisation. A selected but unresolved allowance produces no total. Saved draft integration and official persistence remain pending. New-head CI pending.

## Saved draft integration

Permanent draft saves calculate and persist exact server-side OS totals within the encrypted revision snapshot. Scoped reopen returns only authorised totals. A removed workplace is excluded from Rumusan totals; its own saved draft remains. Existing snapshots without totals are calculated on read. Incomplete results return null and a staffing discrepancy prevents partial totals from being treated as complete. Finalised submission, the canonical official-output workflow and the payroll export schema remain separate. No migration. Integration CI pending.

## Batch 054 verification

[CI 47070382709](https://github.com/muhdmuizz/sistem-abm/actions/runs/47070382709) passed at `10a39a9b1683d0af032a9fcd4528933c117a3b83`: 598 passed (7614 assertions), production build and Chromium. The server-calculated totals are tied to the saved payroll draft revision. Official finalisation, canonical financial output integration and Excel remain pending.

[PR #127](https://github.com/muhdmuizz/sistem-abm/pull/127) merged into `dev` at `823264aec1a97892edfe63f1637d639d675b1ceb`. No migration. The owner confirmed Windows sync at `823264a`. Local save and reopen verification remains pending.
