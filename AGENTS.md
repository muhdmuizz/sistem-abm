# Sistem ABM — Repository Working Instructions

## Read before work

1. Read `docs/development/README.md` for the latest implemented checkpoint, pending local synchronisation and proposed work.
2. Read `docs/architecture/README.md` and the relevant approved AD/reference documents before defining or implementing a batch.
3. Read the relevant batch MD and verify the live `dev` head. Do not recreate completed work or use the abandoned legacy application.

The architecture README is the single master AD tracker. The development README tracks implementation and execution evidence; it is not another architecture tracker or a new development plan. Approved decisions outrank implementation notes. Do not change architecture, roles, financial rules, reference assignments or an agreed batch's scope without user authorisation. Routine technical choices within already-authorised scope do not require another approval.

## Required progress records for every batch or material correction

- Create/update `docs/development/batch-NNN-*.md` with the bounded scope, authoritative specifications, baseline and implementation boundaries.
- Update `docs/development/README.md` when work starts, verification completes, the PR merges or local synchronisation is confirmed. Label proposals, in-progress work, merged code and locally applied changes separately.
- Record the actual tested head SHA, CI/log link, runtime/database, result and test/assertion counts only when execution evidence supports them. Distinguish static review, cloud CI and user-reported local execution.
- Before merging, record verification and any unresolved limitation in the batch MD. If the merge SHA or later local confirmation is not yet known, mark it pending.
- After merging, record the verified merge checkpoint and PR link. Use a documentation-only follow-up when final metadata was not available before merge; do not invent a self-referential commit SHA.
- After local confirmation, record exactly what the user confirmed, without claiming direct access to Windows or independent database inspection. A brief “Clean” or “Completed without errors” confirms the supplied synchronisation commands; it does not certify unexecuted UI, security or financial behaviour.
- Reconcile stale status-only statements in relevant reference/index documents without silently changing approved requirements. Mark historical counts as historical when later corrections change the inventory.
- Record the previous batch's known checkpoint, test and local status before starting dependent work. Pending local acceptance does not block independent approved work; retain the acceptance item and do not represent it as passed. A dependency, failed verification or unresolved decision still blocks the affected work.
- Keep pending work and uncertainties explicit. Existing approved requirements authorise bounded implementation batches without separate approval for each batch. A proposal or an unresolved requirement is not itself approval.

## Continuous development and escalation

Use the dependency-aware queue in the development register to select the next ready slice of already approved work. Define its scope and evidence in the existing batch record, preserve prior decisions, and proceed through implementation and proportionate verification without asking for batch-by-batch approval. Update the queue and status as evidence changes. The queue sequences the existing plan; it does not approve new requirements or change AD status.

Escalate unresolved or conflicting business decisions, financial rules, reference assignments, security policy, architectural changes and production operations or deployment decisions. Do not invent missing rates, formulas, mappings or release approval. Continue independent authorised work while awaiting a decision. Record implementation completion, technical verification, local acceptance and release acceptance separately; none implies another.

## Pinned JPNT standards

- Design: [JDS v1.3.0 baseline plus merged refinements (including keyboard-first search)](https://github.com/muhdmuizz/jpnt-design-system/tree/4d2535a7ef07cba6bcd7bb09767133b39f2ef3ff) (`4d2535a7ef07cba6bcd7bb09767133b39f2ef3ff`).
- Engineering: [JES v1.3.0](https://github.com/muhdmuizz/jpnt-engineering-standard/tree/d11d8c936ec0943aae1397900ab4a417552a70a5) (`d11d8c936ec0943aae1397900ab4a417552a70a5`).

Use these exact revisions for applicable work, together with [AD-013](docs/architecture/AD-013-system-ui-ux-interaction-design.md) and the JES Laravel/PostgreSQL profile. Treat newer commits and unmerged PRs as outside the pinned baseline unless the owner approves a pin update. If a standards repository cannot be read, report which pin is inaccessible; do not silently fall back to Batch 062 or claim standards compliance without reviewing the source. Continue only independent work that does not depend on the unavailable guidance. Do not copy private standards into this repository.

## Execution and scope safeguards

Use a dedicated feature branch and PR targeting `dev`. Do not merge untested database implementation. Keep credentials and environment files out of Git. Run database tests only against isolated `sistem_abm_testing`; never use destructive fresh/reset migrations on development data.

Do not assume cloud access to `C:\Projects\sistem-abm`. When local execution is necessary, provide consolidated PowerShell commands with appropriate branch and database checks. Do not require full successful console output when the user has opted to report only errors.

For routine local updates, keep the existing development server running. Provide pull/cache commands for another terminal and ask the user to refresh the browser (Ctrl+F5 for changed assets). Request a restart only when the specific change requires it, and explain that reason. Do not include stop/start server commands as routine boilerplate.

A passing foundation test suite is not proof of Google integration, administration UI, complete financial workflow, production privilege separation or release readiness. Preserve the distinction in every progress report.

## UI design quality

Apply AD-013's Clean Enterprise direction and mandatory anti-AI-slop rules to every UI change, including Section 01.1 breathing room/padding. Compact layouts must retain comfortable internal insets and group separation. Reuse shared spacing tokens/components; do not substitute decorative cards, icons or oversized whitespace for careful composition. Inspect applicable empty, filtered-empty, loading, error/validation, populated and expanded states on desktop/mobile. Record uninspected states and unresolved visual defects; functional tests or populated screenshots alone do not justify UI-complete claims.
