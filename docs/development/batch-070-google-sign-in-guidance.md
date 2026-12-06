# Batch 070 — Google sign-in mark and first-time access

Baseline `ec0ac32fe1597871aabca0e17ffdb8e86f37dee1`. AD-005 remains authoritative for first-time access. A local Google mark from the official Android + Web light asset sits on a white action with the approved Malay label. Typography prefers local Google Sans and falls back to the existing ABM font stack. The page explains that users whose MyGovUC account is not registered should contact the system administrator. Existing Google redirect, registered account checks, identity linking, roles and session rules are unchanged. No migration.

[CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47673339094) passed PostgreSQL, build and Chromium at `9a99be6b90a04e94a6242ce41e84b0dfd6a87df3`. Browser checks covered the mark and guidance across all sign-in states and supported viewport fixtures. Real Google sign-in and Windows visual verification pending.

[PR #191](https://github.com/muhdmuizz/sistem-abm/pull/191) merged into `dev` at `4d297fc04136e4358caa8b793301f978f9bc74c8`. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47673339094) passed. Windows sync, visual acceptance and live Google verification pending. No migration.
