# Batch 140 — Organisational reference lifecycle actions

Baseline: dev at 14ea687, after PR #292. Decision: keep Pinda as a direct icon and place eligible lifecycle actions in a single Tindakan lain menu. Applies to PTJ, Aktiviti Kewangan and Tempat Bertugas, not OS rate publication.

- Existing or previously used reference records cannot be deleted through the catalogue. Entries present before adoption are conservatively protected because their pre-existing usage history cannot be exhaustively established. Newly created entries can only be deleted before any tracked use.
- Superadmin confirms a reason and an optimistic revision before any transition. The server re-evaluates the allowed action under a row lock, and records the action in the existing append-only audit transaction. No automatic removal, reassignments or access revocation.
- Existing records remain visible for historical access and selection retention. Deactivation blocks new tracked relationships, including new payroll workplace selections. The administrative list shows lifecycle state; key new-selection controls retain original inactive values for edits and exclude unrelated inactive choices. Do not use a global visibility scope.
- Existing workflow implementation checks: PTJ/bid and finance activity relations, programme/estimate workplaces, user and role grants, phase scoping, OS mappings, and payroll snapshot preparation. Migration and all mutations are tested only on isolated PostgreSQL fixtures.
- Verification gates: isolated permission, stale-form, audit, historical integrity, deactivation/reactivation and protected deletion tests; Chromium menu, keyboard, focus and responsive checks; fresh GitHub CI and owner Windows UAT. No UAT or production rollout in this batch without approval.

### Tambah follow-up (same PR)

Owner approved on 21 December after a Windows 8001 read-only pass: the three existing-reference menus showed Nyahaktifkan and its reason/confirmation screen, but no front-end path could create disposable records. Add Superadmin-only Tambah to PTJ, Aktiviti Kewangan and Tempat Bertugas. This creates audited catalogue identities only: no automatic access, mappings, assignment changes or rate changes. Enforce existing PTJ code shape, canonical identity uniqueness and workplace parent categories, and reject inactive parents. Existing reference identities remain unchanged. First-use protection remains in force.

Local targeted PostgreSQL: 5 tests / 168 assertions passed, including all three Tambah forms, audited creation and deletion, rejection of duplicate/invalid input, and blocked selection of an inactive parent. Full GitHub checks and Windows live submission verification remain pending.

### Site-wide button hierarchy follow-up (same PR)

The owner approved the JDS/AD-013 Section 04 mapping across Sistem ABM on 21 December, after confirming that hierarchy and consequence are separate. A standard primary is muted blue, a secondary is outlined on white, a tertiary rests on a transparent background, and destructive actions are red. Existing green and amber variants indicate positive confirmation and reversible caution respectively, not additional hierarchy classes. Menu items signal intent without committing a change. A link opening deactivation is neutral; the final submit uses amber. Restoring a reference uses green on final confirmation. An irreversible Padam entry uses red text/icon, and the final button uses the existing red tint. The shared confirmation dialog inherits the confirmed submitter's semantic treatment and uses amber independently for the unsaved-changes prompt. No rate publication policy, permissions, business logic, icon sizes or global JDS tokens change.

Windows UAT before the visual follow-up (89ce138): the three forms saved audited test records; the linked test PTJ was protected from deletion, deactivated, reactivated and parked inactive; its two unused sibling test records were deleted using Padam after approval. Pre-existing reference and bid fingerprints matched. The Windows PostgreSQL timeout predates Tambah and remains a separate environment issue. Full CI and representative visual checks apply again to the styling head.

Styling head pre-push: Blade compilation, Chromium at 1440 and 390 CSS px (contrast, keyboard focus, target size, hover, disabled/processing, and consecutive confirmation intent), and 5 isolated PostgreSQL feature tests / 181 assertions passed. Windows port 8001 remains on the previously tested functional head until a visual UAT update.
