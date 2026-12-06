# Batch 069 — Identiti & Akses UI

Baseline `99b4d8b37fbcaa575cacf7a231bc8cdf5e28d48b`. AD-005 governs public Google MyGovUC sign-in and access rules; AD-013 and the pinned JDS/JES 1.2.0 standards govern the interface. This is the first implementation module in the system-wide redesign.

The public login has a shared ABM identity band, a focused sign-in heading, an explicitly labelled Google action and distinct feedback for unavailable configuration, access errors and expired sessions. The signed-in warning explains continuation and the fixed eight-hour limit with a standard action and appropriate dialog focus. The existing browser redirect to Google uses its normal navigation feedback. No client-side loading placeholder is needed for the server-rendered login. Authentication, session limits, role checks and routes are unchanged. No migration.

[Final CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47672140310) passed PostgreSQL, build and Chromium at `ffd6d1a4e9cbbb45dc8d9eaeca05e63cae95b18c`. Desktop and mobile sign-in states and session dialog focus passed. Initial rendered review found an extra mobile top inset from an older rule; the final revision removes it. Real Google round trip and Windows visual acceptance pending.

[PR #189](https://github.com/muhdmuizz/sistem-abm/pull/189) merged into `dev` at `d4888430aaf5bb4680ee3cc1e4f7495abbd789eb`. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47672140310) passed. Google live sign-in and Windows acceptance pending. No migration.
