# Batch 069 — Identiti & Akses UI

Baseline `99b4d8b37fbcaa575cacf7a231bc8cdf5e28d48b`. AD-005 governs public Google MyGovUC sign-in and access rules; AD-013 and the pinned JDS/JES 1.2.0 standards govern the interface. This is the first implementation module in the system-wide redesign.

The public login has a shared ABM identity band, a focused sign-in heading, an explicitly labelled Google action and distinct feedback for unavailable configuration, access errors and expired sessions. The signed-in warning explains continuation and the fixed eight-hour limit with a standard action and appropriate dialog focus. The existing browser redirect to Google uses its normal navigation feedback. No client-side loading placeholder is needed for the server-rendered login. Authentication, session limits, role checks and routes are unchanged. No migration.

Verification pending. Real Google round trip and Windows visual acceptance pending.
