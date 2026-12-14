# Batch 107 — Cadangan Item Baharu module rebuild

Baseline `d57ed6b0cc80a15e30c7fe490f7c15f841e834e1`. Scope follows the owner’s 14 December 2026 rebuild brief and [Issue #237](https://github.com/muhdmuizz/sistem-abm/issues/237) UAT-007A-01–12, including the confirmed review columns and shared catalogue. AD-013, JDS 1.2.0 and JES 1.2.0 apply.

Cadangan Item Baharu has read-only Anggaran context, a dedicated item form, inline validation and a separate Superadmin override section when required. Cadangan Saya is a separately navigable, paginated view of the current user’s proposals for the originating Anggaran, with proposed and approved rates and decision remarks. The existing confirmation after submission still returns to the originating editor so the user can use the provisional item. Semakan Cadangan Item retains its search, status filter and pending-first ordering. The detail page presents the original proposal and authored justification beside the decision controls or completed decision.

Approval continues to publish one shared reference identity across authorised PTJs. Draft calculations continue to resolve that identity to the approved rate, while rejection blocks submission without deleting the draft or rejecting the Bidaan. The posted decision is read only from the request body so the list status filter cannot supply or override it. Existing rates, permissions, transactions, audit and snapshot rules remain in place. No database restructuring, migration, seed, reset or notification changes.

Unit remains the existing default `Unit`. Alternate or editable units require a decision on category references, validation and calculations. No new unit semantics are implied by contextual examples.

Implementation and technical verification are complete in an isolated development checkout. The focused PostgreSQL lifecycle tests passed (2 tests, 122 assertions), as did the asset build, PHP lint and targeted Pint. Playwright inspected creation, tracking, review list and proposal details with synthetic data at 1440 px and 390 px. It also verified the separate Luluskan and Tolak POST actions when the list status filter was present.

[PR #266](https://github.com/muhdmuizz/sistem-abm/pull/266) was verified at application commit `4e200d03dc1bb9753eae2c0fbb8cbb70e806b916`. [GitHub Actions](https://github.com/muhdmuizz/sistem-abm/actions/runs/49210471984) passed 613 tests and 8,130 assertions, the asset build and Chromium. [Desktop and mobile screenshots](https://github.com/muhdmuizz/sistem-abm/actions/runs/49210471984/artifacts/16716612923) are attached to the run.

Merged into `dev` at `36f0ed75c32c2065e32ba32da792ce07325fee2a`. On 14 December 2026 (Asia/Kuala_Lumpur), both live local checkouts were promoted to application-equivalent `abd42ac128f436a3f4a5e39399316e8597365116`. Development remained on `sistem_abm` and UAT on `sistem_abm_uat`. Read-only checks found the proposal count unchanged before and after on both environments. No migrations, seeds, resets or restarts were performed.

Both local login pages returned HTTP 200, the unauthenticated review route redirected to login, each served stylesheet matched its checkout and the new Cadangan Saya route was registered. Authenticated owner UAT and release acceptance are pending.
