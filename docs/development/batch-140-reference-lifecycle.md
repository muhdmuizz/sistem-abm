# Batch 140 — Organisational reference lifecycle actions

Baseline: dev at 14ea687, after PR #292. Decision: keep Pinda as a direct icon and place eligible lifecycle actions in a single Tindakan lain menu. Applies to PTJ, Aktiviti Kewangan and Tempat Bertugas, not OS rate publication.

- Existing or previously used reference records cannot be deleted through the catalogue. Entries present before adoption are conservatively protected because their pre-existing usage history cannot be exhaustively established. Newly created entries can only be deleted before any tracked use.
- Superadmin confirms a reason and an optimistic revision before any transition. The server re-evaluates the allowed action under a row lock, and records the action in the existing append-only audit transaction. No automatic removal, reassignments or access revocation.
- Existing records remain visible for historical access and selection retention. Deactivation blocks new tracked relationships, including new payroll workplace selections. The administrative list shows lifecycle state; key new-selection controls retain original inactive values for edits and exclude unrelated inactive choices. Do not use a global visibility scope.
- Existing workflow implementation checks: PTJ/bid and finance activity relations, programme/estimate workplaces, user and role grants, phase scoping, OS mappings, and payroll snapshot preparation. Migration and all mutations are tested only on isolated PostgreSQL fixtures.
- Verification gates: isolated permission, stale-form, audit, historical integrity, deactivation/reactivation and protected deletion tests; Chromium menu, keyboard, focus and responsive checks; fresh GitHub CI and owner Windows UAT. No UAT or production rollout in this batch without approval.
