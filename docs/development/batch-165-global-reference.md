# Batch 165 - Canonical global Rujukan
Owner-approved execution plan: issue #322 (24 December 2026).

## Policy
Rujukan Semasa (Global) is the single source of truth for all managed rates.
The amendment is a budgeting assumption, not a payroll entitlement. No rate
effective dates or year-specific manual amendments are introduced. All active
Kitaran and already-opened upcoming phases with valid scope receive the same
latest version. New and never-opened empty Kitaran inherit the latest values.
Closed Kitaran stay unchanged; reopening a populated cycle requires Semak
Impak and explicit confirmation of its catch-up. Original submitted snapshots
and historical source rows remain immutable.

## Transaction design
Append-only global rate versions reference the preceding version. The existing
cycle-specific tables retain immutability and become projections linked to the
global version. Publication uses the existing financial calculators, with one
transaction and shared financial advisory lock for global, phase and cycle
mutations. A preview binds the canonical version, affected cycles and bid
revisions; stale previews are refused. Changes to an actively open phase that
would bypass catch-up are refused. Reopening preview uses a rolled-back
savepoint; no financial record or audit event is committed during preview.
The original Rujukan remains visible read-only. Historic closed cycle views
show their own preserved projection. Existing permission boundaries remain.

## Migration and operational acceptance
Bootstrap the latest legacy published values, refusing conflicts rather than
selecting a winner. Preserve all existing legacy row values and original bid
sources. The already-approved raw fuel planning source for 2027/2028 is
represented as canonical provenance for future inheritance, not a new rate
decision. Blank/unmapped original references are not new entitlements.
Refuse a populated active cycle with conflicting values rather than silently
reprice during migration. The migration has a guarded down operation; after
publication, recover from a verified backup instead of discarding history.
Before Windows UAT promotion: verify an isolated backup restore, run migration
on that copy, compare legacy fingerprints, verify existing rates and
financial totals, then require explicit promotion approval. No production
migration or cloud deployment is authorized by this batch.

## Gate
Targeted and full PostgreSQL tests, financial calculations, immutable
snapshots, migration bootstrap/conflict, active/future/closed/reopen,
stale preview, atomic rollback and rendered browser review. CI and Windows
UAT acceptance are separate from merge approval.
