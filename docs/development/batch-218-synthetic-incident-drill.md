# Batch 218 — Synthetic incident detection and alert-delivery drill

**Owner direction:** 2 January 2027 (MYT), proceed with isolated operational-support tests following [Batch 217](batch-217-operational-support-pilot.md). Baseline is dev `a9d5a87e1fca28ec425c1de368852b6baa910f45` (Batch 217 evidence-only follow-up [PR #390](https://github.com/muhdmuizz/sistem-abm/pull/390), [CI 53234902537](https://github.com/muhdmuizz/sistem-abm/actions/runs/53234902537) passed PG16/18). Training runtime remains separate; this batch is test/docs only.

## Scope and safeguards

- AD-012/AD-011 and existing approved [security alert](batch-176-security-alert-delivery.md), [recovery](batch-178-recovery-runbook.md) and [backup](batch-179-unattended-backup-job.md) controls remain authoritative; no new architecture, permission, policy, app pins, recipients or paid services.
- Verify the actual request-to-event-to-delivery-worker path, not a simulated success message. Requests and accounts use synthetic data in the guarded testing database only, with HTTP/notifications faked and a dedicated in-memory mail transport. The configured provider and mailbox are fictional. No Windows training DB or live system touched, no actual email, no actual backup, no financial changes, no production activation.
- Read-only CLI inspection must neither plan nor deliver events. Uncertain delivery is escalated for operator reconciliation; it cannot be automatically requeued. Never treat an acknowledged in-memory or SMTP handoff as proof of user inbox receipt.
- Backup status is a separate read-only local receipt check. Missing, overdue or invalid receipt is not proof of a lost backup or successful remote retention; escalate for verification. Raw archive metadata and source details do not belong in unrestricted external alerts.

## Cases and acceptance

| Drill | Required evidence |
|---|---|
| Four rejected OAuth callbacks | Rejected/guest, no attention marker or delivery even after the processing CLI runs. |
| Fifth/repeated callback | One grouped attention marker; status/outstanding inspection does not plan or send. Existing processing CLI reaches the dedicated in-memory mailer only, sends one scoped Superadmin notice with stable opaque ID; repeat callback and worker runs never duplicate. No secrets, source IP or identity in stored signal or message body, no privileged/audit mutation. |
| Uncertain transport handoff | Fake exception yields an uncertain durable receipt, redacted status/outstanding metadata, no retry even after time advances; explicit blocked-only retry refuses uncertain. No real mail or provider requests. |
| Backup CLI | Temporary synthetic config/receipt, no database/transfer invocation. Missing, healthy, warning, breached and malformed receipt output/exit code verified, no mutation, no private config paths or credentials in output. |
| Existing regression coverage | Existing request authorization, role/phase/OS constraints, concurrent save, submission/version/audit and reporting tests remain in full PG16/18 CI; existing security alert tests cover pre-handoff backoff, interruption, revocation, no recipient and role-specific notice. Existing recovery tests remain; not a new restore drill. |

## Verification status

Candidate source and targeted regression tests prepared. Exact-head CI on isolated PostgreSQL 16/18 and temporary backup fixture pending; merge and evidence pending. No runtime edits, staging host outage simulation, external alert routing, live alert latency measurement, service-side automated recovery, physical training acceptance or release acceptance in this batch. Phase C remains gated by a separately verified staging transport and host signals; Phase D remains gated by explicit owner-approved production operations and routing. Support model must not be represented as 24/7 active merely because these synthetic drills pass.
