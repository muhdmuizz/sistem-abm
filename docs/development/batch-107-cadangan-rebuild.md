# Batch 107 — Cadangan Item Baharu module rebuild

Baseline `d57ed6b0cc80a15e30c7fe490f7c15f841e834e1`. Scope follows the owner’s 14 December 2026 rebuild brief and [Issue #237](https://github.com/muhdmuizz/sistem-abm/issues/237) UAT-007A-01–12, including the confirmed review columns and shared catalogue. AD-013, JDS 1.2.0 and JES 1.2.0 apply.

Cadangan Item Baharu has read-only Anggaran context, a dedicated item form, inline validation and a separate Superadmin override section when required. Cadangan Saya is a separately navigable, paginated view of the current user’s proposals for the originating Anggaran, with proposed and approved rates and decision remarks. The existing confirmation after submission still returns to the originating editor so the user can use the provisional item. Semakan Cadangan Item retains its search, status filter and pending-first ordering. The detail page presents the original proposal and authored justification beside the decision controls or completed decision.

Approval continues to publish one shared reference identity across authorised PTJs. Draft calculations continue to resolve that identity to the approved rate, while rejection blocks submission without deleting the draft or rejecting the Bidaan. The posted decision is read only from the request body so the list status filter cannot supply or override it. Existing rates, permissions, transactions, audit and snapshot rules remain in place. No database restructuring, migration, seed, reset or notification changes.

Unit remains the existing default `Unit`. Alternate or editable units require a decision on category references, validation and calculations. No new unit semantics are implied by contextual examples.

Implementation is in an isolated development checkout. Full verification, merge and owner acceptance are pending. The active UAT checkpoint remains unchanged.
