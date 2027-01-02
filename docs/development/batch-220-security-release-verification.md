# Batch 220 — Pre-release security verification (JES v1.7.0 reference audit)

**Owner scope:** 2 January 2027 (MYT), test, not deploy. Application dev `dc3ddc1aa561552ab36bb68cb21951f739aa8555`; exact tested tree `1f4ad5ccad5dda5aff8e3945e5cb6cf9acdf0cba` (Batch 219 merge-evidence PR #394, [CI 53269922948](https://github.com/muhdmuizz/sistem-abm/actions/runs/53269922948) passed on PG16/18). Existing application AGENTS pins remain JDS v1.4.0/JES v1.3.0. User authorised this **assessment** against [canonical JES v1.7.0](https://github.com/muhdmuizz/jpnt-engineering-standard/tree/82bdfa9e4c8468a72dfe268f2c57c85b4b96269c), including SECURITY_REFERENCE_CROSSWALK, PR-01–09, DoD, testing and compliance audit. No runtime, role, financial, standards-pin, schema, Windows, actual VPS or production changes.

**Assurance target:** risk-based ASVS 5.0.0 L2 for official financial and personal data, selected L3 (v5.0.0-1.2.10, -2.3.5, -7.5.3, -8.3.2/-8.3.3/-8.4.2, -11.2.5, -14.2.6, -15.4.2); final NIST SSDF 1.1 process review. No formal ASVS level, external certificate, accreditation or whole-JES conformance claim. Financial role policy remains governed by AD-005/009, exact target edge/hosting and release acceptance require separate authority. Owner-reported VPS recovery is not verified target transport, hardening or recovery evidence; no production login or probe in this work.

## Existing evidence and priority new probes

- Prior exact implementation CI Batch 219 [53265946668](https://github.com/muhdmuizz/sistem-abm/actions/runs/53265946668) each 860 PHP tests / 16,293 assertions, dedicated actual loopback SMTPS 3/164, 14 backup regressions, concurrency, PDF isolation, browser/build checks. Prior exact final evidence CI 53269922948 both jobs successful; same merged source tree checked. Scope remains synthetic.
- [Security baseline](../security/security-baseline.md), AD-005/009/011/012; `FirstInterfaceTest`/ `PublicEntrySecurityTest`/ `SessionLifecycleTest`/ `PengurusanPenggunaTest`/ `PeristiwaKeselamatanTest` provide framework-level mocked OAuth validation, PKCE, session expiry/revocation, role/registration and denied route evidence. Actual MyGovUC consent/MFA, TLS and provider failure remain target gates.
- `SkopPerananTest`, `BidaPeruntukanWorkspaceTest`, `PengaktifanKewanganTest`, `ConcurrentDraftSavingTest`, `CanonicalFinancialStorageTest`, `JejakAuditTest` and `EkstrakExcelTest`, `PayrollIdentityTest` cover scoped server routes and transactions, approved preparation/finalisation sequence, audit, concurrency, cross-PTJ/workplace denial and minimised payroll identity. Existing role separation tests do not by themselves establish separate human approval for multi-role accounts; selected L3 normative probe is separately tracked, not a business policy change.
- `HistoricalWorkbookReaderTest` / `HistoricalExpenditureImportTest`: known shape, physical row limits, annual sheet scope, streaming representative 20,000 rows, rejected invalid/duplicate rows, non-admin denial. `BacaPerbelanjaanSejarah` ZIP preflight checks entry count, aggregate uncompressed size, archive path/name, external links and macros; upload controller bytes/type checks; `PenjanaPdf` private temporary workspace, offline renderer, bounded process/size; existing actual report tests. Target file scan policy and complete parser adversarial assurance unverified.
- Additional test-only candidate: (1) raw four-sheet OOXML formula-like text inertness, string preservation, no formula/hyperlink or external link/relationship; (2) real export POST mixed permitted+foreign PTJ/year, duplicate/oversized selection, zero generated audit/file on denial and permitted result control; (3) tampered synthetic authenticated payroll ciphertext rejected before read/write, no payload leakage or financial/audit mutation, authorised original fixture recovery; (4) small unsafe archive member/entry-limit preflight tests. Tests in current suites; no unapproved production fixtures.
- Additional CI evidence job checks exact candidate Composer lock and npm lock (including dev/build) with official advisory tools; bounded high-confidence textual token/private-key/current tracked source + compiled public/build scan prints only scope/category counts, never secrets. It does **not** scan Git history, binary/obfuscated/unknown secret formats or deployed untracked config. A vulnerability finding requires review, not silent remediation/waiver. Existing action tags/versions and lockfile provenance surveyed; immutable release artifact and human high-risk review remain gate.
- Initial candidate [CI 53278022767](https://github.com/muhdmuizz/sistem-abm/actions/runs/53278022767) reached independent advisory/secret job; PHP test runner stopped at a syntax error in two new fixture tests (overescaped PHP namespace). Corrected only those test namespaces; all substantive assertions retained. Current lock advisory gate separately failed; do not weaken or waive it. Corrected candidate CI pending. Record actual test proof and unresolved findings; do not merge a failing gate. Failed normative diagnostic preserved independently; no assertion weakening or auto business-logic change.

## ASVS scoped ledger

[Official pinned release](https://github.com/OWASP/ASVS/releases/tag/v5.0.0_release), flat inventory 345 unique IDs: L1 70, L2 additional 183, L3 92; cumulative L2 = 253 rows. These IDs are **scope labels, not requirement text**. Evidence-linked **partial** means bounded source, tests or documented expectation relevant to the requirement, not a full verified pass; **conditional/provider** means feature absent/not established or externally controlled; confirm applicability and provider evidence before declaring N/A; **not assessed** means no adequate reviewed control. All residual IDs explicitly listed. No independent Level 2 compliance claim.

| Chapter (L2 cumulative) | Evidence-linked partial | Conditional/provider-managed (not a pass) | Not assessed / target evidence needed |
|---|---|---|---|
| V1 (27) | V1.1.2, V1.2.1, V1.2.2, V1.2.3, V1.2.4, V1.2.5, V1.3.6, V1.3.7, V1.3.11, V1.4.2, V1.4.3, V1.5.1, V1.5.2 | V1.2.6, V1.2.7, V1.2.8, V1.3.1, V1.3.4, V1.3.5, V1.3.8, V1.3.9 | V1.1.1, V1.2.9, V1.3.2, V1.3.3, V1.3.10, V1.4.1 |
| V2 (11) | V2.1.1, V2.1.2, V2.1.3, V2.2.1, V2.2.2, V2.2.3, V2.3.1, V2.3.2, V2.3.3, V2.3.4, V2.4.1 | — | — |
| V3 (19) | V3.2.1, V3.2.2, V3.3.2, V3.3.4, V3.4.2, V3.4.4, V3.5.1, V3.5.3, V3.7.2 | V3.5.5 | V3.3.1, V3.3.3, V3.4.1, V3.4.3, V3.4.5, V3.4.6, V3.5.2, V3.5.4, V3.7.1 |
| V4 (10) | V4.1.1 | V4.3.1, V4.3.2, V4.4.1, V4.4.2, V4.4.3, V4.4.4 | V4.1.2, V4.1.3, V4.2.1 |
| V5 (9) | V5.1.1, V5.2.1, V5.2.2, V5.2.3, V5.3.1, V5.3.2, V5.4.1, V5.4.2 | — | V5.4.3 |
| V6 (35) | V6.1.1, V6.3.1, V6.3.4 | V6.1.2, V6.2.1, V6.2.2, V6.2.3, V6.2.4, V6.2.5, V6.2.6, V6.2.7, V6.2.8, V6.2.9, V6.2.10, V6.2.11, V6.2.12, V6.4.1, V6.4.3, V6.4.4, V6.5.1, V6.5.2, V6.5.3, V6.5.4, V6.5.5, V6.6.1, V6.6.2, V6.6.3, V6.8.1, V6.8.2, V6.8.3, V6.8.4 | V6.1.3, V6.3.2, V6.3.3, V6.4.2 |
| V7 (18) | V7.1.1, V7.1.2, V7.2.1, V7.2.2, V7.2.3, V7.2.4, V7.3.1, V7.3.2, V7.4.1, V7.4.2, V7.4.4, V7.4.5, V7.6.1, V7.6.2 | — | V7.1.3, V7.4.3, V7.5.1, V7.5.2 |
| V8 (7) | V8.1.1, V8.1.2, V8.2.1, V8.2.2, V8.2.3, V8.3.1, V8.4.1 | — | — |
| V9 (7) | V9.1.1, V9.1.2, V9.1.3, V9.2.2 | V9.2.1, V9.2.3, V9.2.4 | — |
| V10 (29) | V10.1.1, V10.1.2, V10.2.1 | V10.2.2, V10.3.1, V10.3.2, V10.3.3, V10.3.4, V10.4.1, V10.4.2, V10.4.3, V10.4.4, V10.4.5, V10.4.6, V10.4.7, V10.4.8, V10.4.9, V10.4.10, V10.4.11, V10.5.1, V10.5.2, V10.5.3, V10.5.4, V10.5.5, V10.6.1, V10.6.2, V10.7.1, V10.7.2, V10.7.3 | — |
| V11 (14) | V11.2.1, V11.2.3, V11.3.1, V11.3.2, V11.3.3, V11.4.1, V11.4.3, V11.5.1 | V11.4.2, V11.4.4 | V11.1.1, V11.1.2, V11.2.2, V11.6.1 |
| V12 (9) | V12.1.1, V12.3.1, V12.3.2 | V12.1.3 | V12.1.2, V12.2.1, V12.2.2, V12.3.3, V12.3.4 |
| V13 (13) | V13.1.1, V13.2.2, V13.2.3, V13.2.4, V13.4.1, V13.4.2, V13.4.3, V13.4.5 | — | V13.2.1, V13.2.5, V13.3.1, V13.3.2, V13.4.4 |
| V14 (9) | V14.1.1, V14.1.2, V14.2.1, V14.2.2, V14.2.3, V14.2.4, V14.3.2, V14.3.3 | — | V14.3.1 |
| V15 (13) | V15.1.2, V15.1.3, V15.2.2, V15.3.1, V15.3.2, V15.3.3, V15.3.5 | — | V15.1.1, V15.2.1, V15.2.3, V15.3.4, V15.3.6, V15.3.7 |
| V16 (16) | V16.2.1, V16.2.2, V16.2.5, V16.3.1, V16.3.2, V16.3.3, V16.3.4, V16.4.2, V16.5.1, V16.5.2, V16.5.3 | — | V16.1.1, V16.2.3, V16.2.4, V16.4.1, V16.4.3 |
| V17 (7) | — | V17.1.1, V17.2.1, V17.2.2, V17.2.3, V17.2.4, V17.3.1, V17.3.2 | — |

Count of scoped rows: 118 evidence-linked partial, 82 conditional/provider review, 53 not assessed. Selected L3: V1.2.10 formula-safe export (new test pending), V2.3.5 distinct multi-user financial approval (separate normative probe pending); V7.5.3 additional sensitive-action reauthentication, V8.3.2/3 & V8.4.2 privilege-change and privileged access, V11.2.5 cryptographic secure failure, V14.2.6 payroll minimisation, V15.4.2 atomic authorisation/state checks (existing scoped tests/source; no blanket pass). Other 83 L3 requirements outside this initial risk-selected scope, not declared N/A or passed.

## Chapter-specific evidence interpretation

| Area | Evidence and limitation |
|---|---|
| V1 / V2 | Blade output escaping/login-feedback tests; bound Eloquent/SQL, explicit Form Request-style route validation, scoped checks/lock transactions; targeted OOXML, mixed selection and archive probes pending. Other sinks, parsers, full injection inventory and business limits not exhaustively tested. |
| V3 / V4 | Local HTTP observations Batch 219: session HttpOnly/SameSite Lax, no production Secure-cookie/host-prefix or CSP/HSTS/nosniff/referrer/framing assurance; export responses specifically no-store/nosniff. CSRF actual middleware test; local protected GET anonymous redirects. Actual proxy trust, direct origins, alternate host, HTTP framing and CORS require target checks. No GraphQL/WebSocket integration found in route/config review. |
| V5 | Source import byte/type and archive limits, private export/PDF paths, scoped downloads; no complete malware scanner/upload supply-chain/production filesystem proof. |
| V6 / V7 / V9 / V10 | Google auth code flow, fixed provider endpoints, PKCE/state/expiry, verified provider UserInfo subject + eligibility, no app password/reset/OTP or arbitrary browser identity claims, framework encrypted/MAC-protected cookies and server session revision. App does not consume a browser-supplied JWT or ID token. Test code mocks provider; provider-managed identity strength, consent/claims/issuer and actual cookie properties are not assured. |
| V8 | Role/PTJ/year/workplace guards, revalidation after changes, immutable financial snapshots, scope-specific exports. No entire endpoint-object-field coverage certification; selected distinct-person approval probe and privileged policy outstanding. |
| V11 / V12 / V14 | Laravel encryption on payroll and immutable snapshots, app-key-based MAC/fingerprint, random bytes; existing tests verify protected payroll identity omission; synthetic MAC tamper test pending. Batch219 real loopback SMTPS TLS 1.2+ and untrusted certificate failure evidence; Batch179 encrypted dump/isolated restore. Actual key custody/rotation/full service encrypted recovery, DB/remote TLS/storage and classified retention unverified. |
| V13 / V15 | Env-based config, locked Composer/npm dependencies, existing build/provenance logs, generated private output, protected roles. Source-only supported runtime/patch/proxy/secret inventory; advisory/current-tree scan pending and Git-history/deployed secret review outstanding. |
| V16 | Restricted security-event register, redacted event aggregation and durable uncertain alert handling, prior SMTP fixture; actual external log system, named operator retention/source/freshness/receipt and escalation unverified. Errors tested in isolated scopes. |
| V17 | No WebRTC media/signalling/TURN in current route/dependency review; conditional feature-specific scope, no claim of passing irrelevant protocol controls. |

## JES PR-01–09 release assessment

| Rule | Status | Evidence / release gate / proposed responsible owner |
|---|---|---|
| PR-01 | Partial | Existing Google/role/session tests and local response; verify actual MyGovUC tenant MFA/consent, privileged identities/access, production session config and revoke on target. Application owner + institutional identity administrator. |
| PR-02 | Partial; release-blocking target gap | OAuth and sensitive per-actor throttle tests, server-side auth; no verified actual ingress/direct-origin, proxy trust, shared NAT and host isolation. Target route inventory, firewall/edge and trusted proxy evidence before launch. VPS operator + application owner. |
| PR-03 | Partial | Versioned PostgreSQL migrations and PG matrix constraints tested; verified target schema/roll-forward and migration acceptance remain. DB operator. |
| PR-04 | Partial; release-blocking | Batch178/179 isolated restore, actual native encrypted synthetic path, 14 backup regressions; no current independently protected production copy, key custody/retention or complete service restore with approved operator. Backup/DB custodians. |
| PR-05 | Partial | Durable security-alert worker, exact dedupe, uncertain handoff and synthetic real TLS verified; no actual worker/gateway operation. App/host operator. |
| PR-06 | Partial; release-blocking target gap | CSRF, scoped download headers and local HTTP observed; actual HTTPS origin, redirects, Secure session cookies, CSP/HSTS/frame/nosniff/referrer/CORS need controlled verification. VPS operator. |
| PR-07 | Partial; release-blocking | Batch217 runbooks, Batch218/219 synthetic incidents and loopback delivery; no actual authorised monitor/receiver, staffed coverage, fallback/receipt or target trial. Accountable support owner/backup to be designated by application owner. |
| PR-08 | Partial | Locked manifests, reviewed prior dependency audit and exact CI source/build; current Composer advisory gate failed; targeted secret/npm scans passed with scope limitations; no complete asset/version/support/renewal/KEV, Git history, signed-off high-risk source review, target patch/privilege/deployment artifact evidence. Application/VPS owner. |
| PR-09 | Partial; release-blocking | Framework encrypted payroll/snapshots, redacted logs, isolated encryption/restore and real loopback TLS; actual key inventory/custody/rotation, target transit/storage configuration and independent operator recovery unverified. Institutional key/data custodians. |

## SSDF 1.1 (final SP 800-218) practice scope

| Group | Status / evidence | Remaining |
|---|---|---|
| PO.1–5 | Partial: versioned architecture and security requirements; scoped JES risk target; AGENTS, role policy and isolated database guard | Reviewed threat model, named security/release owners, approved tools/permissions and training/security sign-off for all release participants. |
| PS.1–3 | Partial: GitHub reviewed candidate/merge identities and exact-tested trees, lockfiles, protected synthetic backup/restore | Restricted repository/release identities, immutable build artifact/source provenance, independently protected release/backup retention, operator custody. |
| PW.1/2/4/5/6/7/8/9 | Partial: ADs, transactional scopes, maintained primitives, locked dependencies, CI build and extensive negative tests, proposed new targeted checks | Full requirement review, current advisory triage, independent high-risk review, target hardening/least privilege and production-equivalent verification; selected L3 actual separation decision. |
| RV.1–3 | Partial: previous vulnerability maintenance, security events, incident runbooks/delivery and documented correction/retest | Continuous actual advisory/exposure/patch monitoring, accountable triage/deadlines, real escalation, demonstrated mitigation/recovery and recurrence review. |

## Current exact-lockfile advisory evidence (2 January, 17:24 MYT)

Independent [CI job 164993998269](https://github.com/muhdmuizz/sistem-abm/actions/runs/53278022767/job/164993998269) used baseline unchanged Composer lock Git blob `27aad1165c0823e49ae99127fb543893859b04e1` and npm lock `ebc1de84a1697a250308cd121fc77aa7ec4cb07e`. `composer audit --locked --no-interaction --format=json` returned 13 current advisories, four high, seven medium, two low, six locked PHP packages, zero abandoned. Known advisory presence is not proven reachable exploitation in ABM; owner triage/patch review required before production. No lockfile change, waiver or suppression.

| Package / exact locked version | Current advisory IDs (GitHub advisory identifiers) | Severity count |
|---|---|---|
| egulias/email-validator 4.0.4 | GHSA-gqww-hx7q-rvqm, GHSA-8fc8-4g95-gg3h, GHSA-9h5m-6mj8-8r36 | 3 high |
| league/commonmark 2.11.5 | GHSA-5gh6-chcf-gvwv | 1 medium |
| masterminds/html5 2.13.0 | GHSA-c8mh-53w2-xfxq, GHSA-87m3-7x6p-7883, GHSA-qx53-78cf-2vg2 | 1 high, 2 medium |
| nesbot/carbon 3.16.1 | GHSA-5cvh-686p-h46c, GHSA-3hfg-7jjg-93f8 | 1 medium, 1 low |
| nette/utils 4.1.6 | GHSA-hccp-p4jh-xqp3 | 1 low |
| openspout/openspout 5.16.2 | GHSA-2fvc-2hc6-3v92, GHSA-7g7f-p94m-g5hm, GHSA-pq3h-25qj-3r5g | 3 medium |

Prioritise reachability review of framework identity/email validation paths, actual PDF rendering dependency and spreadsheet import parser; the admin-only import and existing bounded preflight do not prove parser resilience. Review Markdown/date/transitive pathways and actual exploitability before prioritising fixes. Do not execute exploit/DoS tests against target or publish a reproduction. **PR-08 noncompliant for this candidate's current advisory gate**, unresolved until owner-authorised remediation/controlled exception with verified evidence. `npm audit --package-lock-only --audit-level=low --json` reported zero vulnerabilities on this snapshot. Dependency audit freshness 2 Jan 2027, not a permanent guarantee.

The bounded current-tree/build scan examined 873 tracked paths and three compiled public asset paths; 854 text paths scanned, 22 non-text excluded, zero high-confidence finding categories. History, non-text, unknown/obfuscated formats and untracked deployed config are not covered. Current scan scope only; no full secret-free assertion. Corrected exact-candidate scan/negative test logs remain pending.

## Decision

**NO-GO for production-release acceptance yet.** Strong isolated implementation evidence is not whole ASVS L2, JES v1.7.0 release gate or SSDF certification. Complete the test-only candidate and separate selected L3 probe; report failures, not bypass them. Resolve material target identity/edge/privilege, backup/key/recovery, support and vulnerability lifecycle gaps with designated owners. No sensitive evidence, raw key, customer records, real account or test email disclosed; deployment remains separately authorised.
