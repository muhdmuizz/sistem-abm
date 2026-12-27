# AD-011 — Data Integrity, Audit & Security

**Status:** Finalised — technical architecture (delegated implementation design)  
**Date:** 11 November 2026  
**Related:** AD-001–AD-010, especially AD-002, AD-003, AD-004, AD-005, AD-006, AD-009 and AD-010

## Purpose and boundaries

Specify enforceable technical safeguards for the existing approved financial hierarchy, roles, submissions, immutable snapshots, historical imports, and audit requirements. This AD **does not create new roles, workflow statuses, financial calculations, UI filters, export rules, or approval stages**. In any apparent conflict, the later finalised AD-009 governs collaborative review and Ketua-only finalisation; earlier AD-005 role scopes remain authoritative.

## 01 — Canonical relational integrity

- Preserve **PTJ → Aktiviti Kewangan → Bidaan → Anggaran (OS) → Butiran Anggaran**. Anggaran (OS) is one entity, not two.
- Use PostgreSQL foreign keys, non-null constraints where domain-required, and indexed unique constraints to protect parentage and identity.
- Enforce one Bidaan per **PTJ + Aktiviti Kewangan + Kitaran**; Fasa/Pindaan does not create another Bidaan.
- Enforce at most one applicable OS/Anggaran within a Bidaan. Butiran Anggaran belong to exactly one Anggaran and have stable unique IDs for amendment comparison.
- Respect configured scope, reference integrity, active/inactive OS and completeness; do not introduce arbitrary numeric caps.
- Protect referenced financial records from destructive cascade deletion. Use controlled archival/retention consistent with AD-004 and AD-006.
- Money: PostgreSQL exact numeric/decimal types; never binary floating point for stored financial amounts. Calculation-specific rounding and rates remain AD-008. Validate negative/zero amounts only according to the relevant approved OS rules, not a blanket new prohibition.
- Reconcile Anggaran totals from eligible Butiran Anggaran and Bidaan totals from eligible active Anggaran. Derived totals/caches, if used for performance, are non-authoritative and must be verifiable against granular records.

## 02 — Transactional integrity and financial versioning

- Group each business-critical operation (activation, submission, return, finalisation, reopening, bulk item decision, relevant corrections) in database transactions that atomically update domain state, version references, and audit entries.
- Recheck permissions, Fasa state, eligibility, completeness and current version **inside** the transaction. Lock the relevant Bidaan row (or use an equivalent safe concurrency mechanism) to serialize conflicting transitions. Use optimistic version checks for stale editor writes; return a conflict instead of silently overwriting. The 27 December owner-approved scoped draft protocol allows unrelated changes to proceed only under locked, revalidated lifecycle and reference context plus exact target source versions. Parent aggregate revisions remain strict for formal transitions and legacy clients. Lifecycle epochs distinguish reopened/reactivated contexts, Programme dependencies are versioned, and draft mutation receipts store only actor, operation identity, scope, keyed digest and minimal result atomically with the write.
- A saved draft does **not** advance a submission version. Only formal submission/resubmission creates V1, V2, etc., with a new immutable financial snapshot. A Fasa/Pindaan continues the same Bidaan.
- Snapshots retain the submitted financial values and granular calculation inputs necessary for traceability. Prior snapshots, comments and finalisation history cannot be rewritten by ordinary edits or Superadmin reopening.
- Finalisation references the **latest eligible submitted snapshot**, not a mutable draft; a finalised record remains locked until authorised reopening starts a new editable revision with a mandatory reason.
- Returned Bidaan permits correction of all active OS only under existing Fasa/permission controls; it does not erase the returned submission snapshot.
- Bulk finalisation validates each Bidaan independently; eligible items commit independently and invalid items remain unchanged, with individual audit entries. Avoid a single transaction that rolls back successful items because another selection fails.
- Avoid duplicate submission/finalisation from repeated requests using version/state checks and idempotent transition handling; do not create duplicate snapshots.

## 03 — Audit trail and attribution

- Use a structured append-only audit/event record with actual authenticated actor ID, effective role and scope, action, entity type/ID, timestamp (UTC storage), relevant Kitaran/Fasa/submission version, and reason when mandatory.
- Record material financial before/after changes, activation/deactivation, add/edit/remove, recalculation outcomes, submissions, returns, resubmissions, finalisations, exceptional reopening, role/assignment changes, historical imports/corrections and administrative configuration changes.
- Associate audit events and their business mutation in the same database transaction. Do not claim success if the mandatory audit write fails.
- For high-volume granular edits, use meaningful per-operation change sets with stable row IDs and changed values rather than a full database copy on every keystroke. Autosave may batch related edits while preserving accountability.
- Review comments are attributable append-only entries linked to Bidaan, optionally Anggaran, and submission version; corrections are subsequent entries, never silent overwrites.
- Separate routine access/security logs from material financial change events; sensitive administrative access and denied actions can be recorded in security logs as appropriate.
- Restrict modification/deletion of audit and snapshot tables at application and database privilege levels. No normal user, including Superadmin through application functions, can silently rewrite historical audit evidence.
- Define operational retention, backup and recovery procedures under AD-012; do not invent a fixed retention duration here.

## 04 — Authentication, authorisation and data isolation

- Use the approved **seven functional roles** and their exact AD-005 organisational scopes. Multiple assignments are additive only within explicitly granted permissions; organisational job titles do not grant functional authority.
- Authenticate the real user through the **AD-005 approved Google sign-in flow**: the public login page is reachable without pre-login MyGovUC account restrictions, while the Google callback and every protected operation require server-side validation of authenticated identity, active registered user and organisational eligibility. The account chooser, optional domain hints and the user's email text must not independently grant access. Password/MFA handling belongs to Google. Do not impersonate or replace actor identity when Superadmin acts across scopes.
- Centralise Laravel policies/gates and scoped queries; enforce both record visibility and action authorisation **server-side** for UI, APIs, imports, exports, background jobs and bulk actions. Never trust client-supplied PTJ/Aktiviti Kewangan/role IDs.
- Re-evaluate effective authorisation at the time of mutation, not solely when the page loaded. Default-deny on missing or ambiguous assignment.
- Preserve AD-003 separation between Penyedia Bidaan (activation/submission) and Penyedia Anggaran (OS preparation).
- Preserve AD-009 parallel shared review: Penyelia and Ketua may review/return; **only Ketua** may finalise or bulk-finalise. No Penyelia prerequisite sign-off.
- Pemantau Bidaan remains strictly read-only. Superadmin overrides are attributable, reasoned where required and audited.
- Scope historical analysis and Excel extracts to authorised financial records. Historical PTJ-level data cannot imply Tempat Bertugas-level permissions or fabricated allocation.
- Apply framework-standard CSRF/session protection, input validation, output escaping, secret management, least-privilege database credentials and rate limiting to sensitive endpoints. Avoid secrets or unnecessary personal data in logs.

### Confirmed workplace-level authorisation and attribution — 12 November 2026

- Apply the AD-005 **PTJ-level versus Tempat Bertugas-level Penyedia Anggaran** scope when authorising lists, individual Butiran Anggaran, writes, bulk operations and exports. PTJ-level preparers may act across permitted workplaces under their assigned PTJ/Aktiviti Kewangan; workplace-level preparers are restricted to their own registered workplace and the assigned PTJ/Aktiviti Kewangan.
- Validate that each saved **Butiran Anggaran** refers to a permitted specific **Tempat Bertugas** belonging to the relevant PTJ context; reject generic **JPNT/PPD** as a selected Tempat Bertugas. A Sektor has no independent Kod PTJ; it references its parent organisational context without creating separate financial ownership.
- Keep the **actual authenticated actor**, their registered organisational identity and the **chosen Butiran Tempat Bertugas** distinguishable in authorisation/audit processes. No selection or filter expands the user's authority; preserve the stable Butiran ID and immutable submitted history.
- This implements the approved organisational scope clarification without changing existing six-role architecture, workflow statuses, financial calculation policy or AD-004 filter order.

### Approved session policy — 13 November 2026

- **Idle timeout:** terminate the protected Sistem ABM session after **30 minutes of genuine user inactivity**, enforced by the server. Typing, editing or navigating as an authenticated user may count as activity; automated autosave, polling and background refresh must not indefinitely refresh idle expiry.
- **Warning:** show **Sesi Hampir Tamat** approximately **5 minutes before** the idle deadline, with an explicit **Teruskan Sesi** action to renew the current authorised session.
- **Expiry:** block further protected requests and financial mutations after expiry. Require Google reauthentication and recheck the registered active user and current permissions.
- **Autosave preservation:** retain the existing Gaji & Emolumen autosave after a short editing pause and explicit **Simpan Draf** for non-payroll OS (owner refinement, 27 December 2026); display saving, saved, unsaved and failure states. Upon reauthentication, users can resume their **last successfully persisted** draft. Never describe failed or unfinished saves as successful; do not silently discard changes or assume an expired session can save data.
- **Multiple devices:** concurrent authenticated ABM sessions are permitted. Each device maintains its own application session; concurrent edits must obey AD-011 stale-write protection. Ordinary sign-out ends **the current ABM session only**, not the global Google session or other devices.
- **Deactivation and authorisation changes:** deactivate/revoke application access for disabled accounts, including previously active sessions. Re-evaluate changed roles/scopes on subsequent protected requests and at sensitive mutations; previously cached privileges may not continue to authorise actions.
- **Absolute session lifetime (owner-approved 13 November 2026):** a protected ABM session must expire **8 hours after its initial authentication**, even if the user remains active and explicitly extends its idle timeout. Renewal of the 30-minute idle timeout must **not** reset the eight-hour absolute deadline. After that deadline, require Google reauthentication and repeat active-user and scope checks; do not silently extend the session. AD-004 autosave and truthful save-state safeguards remain applicable.
### Approved account and session revocation — 13 November 2026

- **Nyahaktif Akaun:** Deactivating an ABM account must promptly deny further access and invalidate **all of that account's active ABM sessions**, including sessions on other devices.
- **Superadmin — Tamatkan Semua Sesi:** Within the existing Superadmin role, allow revocation of **all active ABM sessions belonging to a selected user**, without necessarily deactivating the user's account. Enforce server-side authority and record actor, target, action, timestamp and reason where applicable.
- **User — Log Keluar Semua Peranti:** Permit each authenticated user to invalidate **all of their own ABM sessions** across devices, with appropriate session/CSRF protection.
- **Ordinary Log Keluar:** Ends **only the current ABM session**, not other devices or the user's global Google session.
- **Role or scope changes:** Revalidate effective permissions on subsequent protected requests and sensitive mutations; cached authorisation cannot grant access after a scope is withdrawn.
- **Identity distinction:** Revoking ABM sessions does **not** sign the user out of Google globally. An active, still-authorised user may be authenticated again through Google; a deactivated ABM account must remain denied after any successful Google authentication.
- **Individual-device session termination:** Deferred; do not imply it is approved.

These are security controls within the approved six-role architecture, not new roles or changes to financial workflows.

This is a security/session policy update only: it does not introduce additional authentication methods, change the existing six roles, alter AD-004 autosave semantics or authorise new financial workflows.

### Approved MyGovUC-managed MFA policy — 13 November 2026

- **MFA authority:** Sistem ABM relies on the existing **MyGovUC / Google Workspace Two-Step Verification (2SV)** arrangements for users signing in with Google, including Superadmin. Password and 2SV challenges, configuration and account recovery belong to the identity provider, **not** to ABM.
- **No duplicate factor:** Do **not** develop an additional ABM OTP or authenticator-app enrolment requirement solely for this authentication flow.
- **Access control remains independent:** Google authentication is necessary but does not automatically authorise access; check active registered ABM identity and current role/organisational assignments on the server according to AD-005.
- **Deployment verification required:** Verify the actual MyGovUC tenant's 2SV enforcement and application-integration permissions before declaring the control operational. A normal Google sign-in result does not by itself prove which MFA factor was used; do not claim a particular MFA assurance level without verifiable provider evidence.
- This policy does not weaken the approved session-expiry, revocation, Superadmin or financial audit controls.

### Approved security alerts and incident notifications — 13 November 2026

- **Initial security notification audience:** **Superadmin only** for administrator-directed security alerts. Do not create a new role or assign additional incident recipients without a separate decision.
- **Initial delivery:** email alerts to eligible Superadmin recipient(s), with an internal **Security Events** view preserving event history for investigation. The authoritative event record is the protected server-side security log; a failed email must not erase or conceal the underlying event.
- **Immediate security alerts:** repeated suspicious sign-in attempts; a Superadmin role being granted or removed; forced revocation of all user sessions; and credible indications of database intrusion, credential compromise or other critical incidents.
- **Access-scope violations:** record attempted unauthorised PTJ/organisational access; issue an alert for repeated or serious attempts rather than emailing every isolated denial.
- **User account deactivation:** audit the event and notify the affected user, subject to a safe verified notification channel; do not include sensitive credentials or financial details in alerts.
- **Routine events:** retain unsuccessful individual sign-ins and ordinary login/logout events in appropriately protected logs without routine security emails.
- **Audit content:** capture event type, timestamp, authenticated actor where known, affected account/resource, outcome and investigation context as appropriate; minimise unnecessary personal information and never log secrets.
- **Implementation detail deferred:** concrete alert thresholds, email routing configuration, delivery escalation on failure, retention and monitoring infrastructure must be validated when the deployment environment is known. This decision is a **policy**, not a claim of deployed alerts or an operational Security Events page.

## 05 — Import, reporting and failure safeguards

- Historical expenditure imports remain Superadmin-managed, read-only to other roles and separate from transactional Anggaran/Bidaan.
- Validate file structure, verified financial year, December snapshot completeness, identifier matching, duplicate source identities, and numeric fields before publishing an imported year as verified. Preserve source metadata, corrections and import provenance.
- Annual expenditure derives from **Belanja Bersih** in the verified month-12 snapshot. Never add Belanja Bulanan or sum cumulative months. Exclude Permohonan from analytics.
- Reject or quarantine unmatched/inconsistent rows for resolution; never fabricate PTJ, Aktiviti Kewangan, OS or Tempat Bertugas mappings. Publishing verified imports must be atomic and auditable.
- Reporting/Excel read from authorised canonical financial versions and valid granular records; historical imports must not modify estimates or submitted/finalised snapshots.
- Use database indexes and bounded/batched processing for large Butiran Anggaran datasets. Background processing, where used, must preserve requesting actor/scope, snapshot consistency, error reporting and retry safety.
- Handle failures with rollback, safe user-facing errors, structured diagnostic logs and no partially applied critical financial transition.

## Implementation verification criteria

1. Unique keys and foreign keys prevent duplicate Bidaan/OS and orphan Butiran Anggaran.
2. Concurrent submissions/returns/finalisations and stale edits cannot silently overwrite current state.
3. Draft edits do not advance V-number; each formal submission produces a separately retained snapshot.
4. Previous financial snapshots and review comments survive return, amendment and Superadmin reopening.
5. Role/scope and Fasa enforcement work on direct HTTP/API requests, not merely hidden buttons.
6. All material mutations produce attributable audit records; transaction failure leaves neither half-committed domain state nor missing required audit.
7. Bulk finalisation commits eligible items individually and reports ineligible items without changing them.
8. Imported historical totals use verified cumulative December Belanja Bersih, without double-counting.
9. Aggregated financial reports reconcile with eligible canonical granular data and correct version.
10. Large data operations remain bounded and recoverable; failure paths preserve financial integrity.

## Security baseline and evidence — 13 November 2026

The adopted [Sistem ABM Security Baseline](../security/security-baseline.md) enumerates the implementation and pre-launch verification controls (SEC-01–SEC-26) for Google sign-in, sessions, scoped access, financial protection, infrastructure, scanning and incident readiness. It **operationalises** this AD without replacing its approved financial and role rules. Every security requirement remains **unverified until supported by actual tests or operational evidence**. The approved **30-minute idle timeout, five-minute warning and eight-hour absolute session lifetime** are recorded above; implementation and verification remain outstanding.

## Deferred inputs and compatibility

- AD-008 alone determines OS-specific field eligibility, calculations, rates, rounding and completeness mappings.
- AD-010 export scopes, exactly agreed worksheet formats and Analisis filters are unchanged. Official Gaji & Emolumen column template remains pending.
- AD-012 defines concrete deployment, environment configuration, operational backups, monitoring and disaster recovery.
- This document is an **architecture specification**, not a claim of completed migrations, code changes, testing or deployment.
