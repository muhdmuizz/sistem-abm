# Batch 178 — D08 recovery objectives and operational runbook

**Decision:** 26 December 2026 (MYT), approved by the system owner.  
**Status:** recovery objectives approved; isolated recovery evidence passed; live backup service and production readiness not yet accepted.  
**Scope:** documentation only. No application, migration, financial rules, user permissions, infrastructure or live data changes.

References: [D08 owner decision](https://github.com/muhdmuizz/sistem-abm/issues/297#issuecomment-8082419406), [synthetic drill evidence](https://github.com/muhdmuizz/sistem-abm/issues/297#issuecomment-8082400618), [Batch 177](batch-177-postgresql-compatibility.md).

## 1. Approved policy

| Objective | During active bidding | Outside active bidding |
| --- | --- | --- |
| Recovery point objective (RPO): maximum acceptable loss of recent work | 1 hour | 24 hours |
| Recovery time objective (RTO): restore usable, verified service after incident | 4 hours | 4 hours |

Encrypted off-server backups, controlled access and verified restoration before launch are mandatory. The RPO is measured from the latest independently verified recoverable point, not from the last scheduled or started backup. RTO includes incident identification, recovery, validation and safe cutover. These are targets, not proven live-service guarantees.

A recovery incident must never silently reopen, resubmit, finalise or recalculate a bidding record; the recovered point and any missing interval must be reported and reconciled. The approved policy does not authorise a production deployment, external transfer of operational data or deletion of records.

## 2. Proposed implementation (pending operational approval)

- Schedule at least every 30 minutes during bidding and every 12 hours otherwise so the time available for verification, transfer and retry does not consume the entire RPO. Use the stricter schedule whenever the cycle state is unknown or the service is preparing/opening a bidding phase. Assess actual duration and competing VPS workload; use an equivalent verified method if logical dumps cannot meet the target.
- Store the backup in separately authorised infrastructure, not only on the application server. Prefer organisation-managed or specifically approved storage with immutable/versioned recovery points and independent access control. Do not write to a public repository, shared drive without authorisation, web root or unapproved service.
- Provisional rolling recovery retention: 48 hours of high-frequency points, 30 daily points; institutional records/retention requirements and incident holds take precedence. This is not the records archive. No automated deletion until retention and destination are approved.
- Dedicated backup identity with only required read/backup permissions; distinct destination writer (unable to delete historic copies where supported) and restricted restore operator. Keys and credentials are never logged or committed. Maintain encrypted, separately recoverable custody for application encryption key(s), OAuth and other indispensable configuration, and independent archive encryption keys. Test access by designated authorised custodians; ensure rotation retains the ability to decrypt older snapshots/backups.
- Monitor completed off-server recovery point age, job duration, backup/transfer/integrity errors, storage quota and missed runs. Alert authorised operational owners before RPO breach, and on failure; bounded retries, no alert storm or real mail while isolated. A failed/incomplete archive cannot count as a new recovery point. Log only outcome, correlation, age and safe metrics.
- Keep database, application build/commit, required storage assets and configuration recovery metadata consistent; retain a versioned manifest, timestamp of database snapshot, compatible PostgreSQL release, schema/migration version, encrypted archive digest and verification result. No secrets or actual business data in public evidence. Protect temporary plaintext, use authenticated encryption and verify before off-server completion; remove temporary material only following successful verification and approved retention. Back up critical non-database assets and key material independently with appropriate consistency and permissions.
- For any shared production host, separate system identity, runtime pool, application directory, PostgreSQL role/database, storage and scheduling from other applications. Measure resource impact; don't change the existing service's configuration or data.

## 3. Recovery and validation sequence

1. Open incident record, identify affected system/environment, owner, start time, last known safe point and recovery objective. Identify whether a security incident requires retaining forensic evidence rather than changing the source.
2. Select a verified backup whose timestamp, manifest, encrypted archive integrity and compatible application version are known. Retrieve original application key/configuration from approved custody; do not generate a replacement key for data encrypted under the original.
3. Provision an isolated, initially empty recovery database and independent application workspace using an authorised restore identity. Confirm actual database identity and permissions before any write. Disable real notification delivery/schedulers, ensure no active callbacks or integrations can send, and keep the source untouched. Restore with failure-on-error and transaction where compatible. Reject missing, incomplete, corrupt or undecryptable backup before any production action.
4. Match table row counts and deterministic content fingerprints, sequences, migration inventory, reference data and critical business invariants at the selected point. Reconcile selected current/final bid and historical totals, decrypt existing immutable submissions, verify roles/PTJ and denied access, report generation, health and session/security controls. Restore required assets; confirm code, database and configuration match. Never substitute freshly recalculated figures for sealed records.
5. Demonstrate representative operation in isolation, record full elapsed recovery time, data-loss interval, verification results and failures. Decide whether both targets were met. Approve cutover separately, including communications, session invalidation where applicable, data reconciliation and rollback strategy; only then permit authorised live traffic and controlled scheduler/notification activation.

## 4. Technical evidence and limitations

- Batch 177 exact tree; PostgreSQL 16.16, PHP 8.4.29; locked platform requirements passed. Disposable loopback source and separate empty destination; synthetic data only; dedicated non-superuser application role, no email.
- 59 migrations, 52 public tables and 43 sequences preserved exactly. Custom-format archive encrypted/authenticated (AES-256-GCM, bounded synthetic fixture); wrong key and truncated archive rejected before restore; decrypted archive digest matched; transactional restore stopped on errors.
- Actual Analisis Bidaan projected synthetic current 1,200 and final 800 before and after. Superadmin saw synthetic historical 101,500 across two PTJs; scoped preparer saw 600 for one PTJ. Original encrypted submission decrypted; incorrect application key rejected. Source-only post-backup marker remained in original source and was correctly absent in restored copy.
- Backup and isolated restore completed within seconds on small fixtures. This is **not** a production-scale recovery-time or backup-age measurement, off-server storage verification, scheduler durability test or operational acceptance. The synthetic encryption harness is not a production streaming backup implementation. No actual systems or data changed.

## 5. Release gates

Before declaring D08 operationally complete: (a) owner/organisation-approved destination, access and key custodians, retention, and incident owner; (b) tested backup schedule and monitoring including missed jobs, retries, retention protection, and independently verified off-server copies; (c) representative-scale restore against actual deployment-compatible runtime with measured RPO/RTO and verification; (d) approved cutover/rollback and alert procedures. If the host or available storage cannot meet the policy, escalate the limitation rather than weakening the target. D09 representative pilot and final production release authorisation remain separate.

