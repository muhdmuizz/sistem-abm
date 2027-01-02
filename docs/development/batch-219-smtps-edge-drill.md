# Batch 219 — Actual loopback SMTPS acceptance and local edge evidence

**Owner direction:** 2 January 2027 (MYT), continue the operational-support pilot to actual transport and safe escalation checks. Baseline dev `83edab52bd1697a261c7cacaaba5c56aa8e88aaa`, Batch 218 [PR #391](https://github.com/muhdmuizz/sistem-abm/pull/391) merged and [CI 53241207175](https://github.com/muhdmuizz/sistem-abm/actions/runs/53241207175) passed. This batch follows AD-011/012, the existing [security delivery foundation](batch-176-security-alert-delivery.md), Batch 217, and pinned JES v1.3.0 PR-05, PR-06, EH-04, EH-07, EH-11 and Laravel/PostgreSQL profile. No architecture or app pin change.

## Environment evidence and boundaries

AD-012's initial shared VPS decision is not a claim that ABM has a deployed domain or staging host. Repository deployment/recovery evidence and the separate eNM review identify no current verified ABM staging origin, approved server-side read-only credentials, approved official SMTP gateway or recipient test route. No guessing hostnames, production login, shared VPS modification or outbound provider e-mail. Test only from CI's disposable isolated PostgreSQL testing service; fictional addresses and credentials; genuine TCP/SMTPS on a dynamically allocated **loopback-only** listener, no external network route, no changes to the shipped app, SMTP production config or financial logic.

On 2 January 2027, 15:04 MYT, four read-only HTTP GET probes against the **existing Windows training server 127.0.0.1:8000** observed:

| Endpoint | Result | Single sample elapsed |
|---|---|---:|
| /up | 200 | 2,124 ms |
| /login | 200 | 1,848 ms |
| /utama | 302 to /login | 550 ms |
| /pentadbiran/peristiwa-keselamatan | 302 to /login | 331 ms |

These direct local HTTP responses are not production edge tests, performance p95s or database/financial health proof. /login returned private/no-cache; session cookie HttpOnly + SameSite=Lax, anti-CSRF cookie SameSite=Lax. Secure attribute absent in local HTTP training. CSP (including Report-Only), HSTS, X-Frame-Options, X-Content-Type-Options and Referrer-Policy absent from the checked /up and /login responses. CORS allow-origin/credentials absent on ordinary GET; origin-policy negative probes at the deployed origin remain unverified. No cookie values, real identity, records or credentials retained. No changes or reload/restart of Windows training. Deployment edge verification still needs exact authorised HTTPS origin and proxy/container checks: certificate/TLS/HSTS, trusted host/proxy, framing/CSP staged review, nosniff, referrer policy, Secure HttpOnly SameSite cookie, unauthenticated unauthorised protected routes, public-web-root restrictions and intended CORS/CSRF behaviour. Do not infer SEC-14/17/20 passed.

## Test design and evidence

- Existing production `SecurityAlertTransport` and `SecurityAlertDelivery` are unchanged. Fixture enforces authenticated TLS 1.2+, one synthetic sender and one synthetic recipient; no relay. The actual app worker receives a synthetic threshold event from the OAuth rejection path, connects to the fixture via its existing dedicated SMTPS transport, and records durable handoff. A freshly generated local trust anchor is passed to the **test PHP process only**. Normal production trust is untouched; untrusted certificate must not deliver. Temporary fixture certificates, private test key and synthetic receipt are deleted with the disposable runner directory, never committed.
- New explicit integration test checks the actual DB identity before RefreshDatabase, default alerts disabled, safe default mail transport, test-only trust store, fictional Google config, and guarded synthetic records. It verifies acknowledged acceptance/deduplication, actual connection close **after SMTP DATA was durably recorded but before acknowledgement**, no automatic resend or blocked-only retry for uncertain handoff, and rejection of the untrusted peer. No real provider or mailbox receives anything. Source test stores only fictional message in the private temp receipt.
- Fixture self-check on Dot Cloud used the same Python fixture and separate stdlib SMTPS client with a temporary trusted/untrusted certificate pair. Initially caught a readiness-file publication race; corrected atomically. All three actual socket scenarios subsequently passed (authenticated acceptance, loss after DATA, certificate rejection). This is fixture evidence only, not a Laravel integration pass. Full exact-head PostgreSQL 16/18 CI with the new explicit PHP integration step is pending.
- Operational escalation is still assisted, not automatic: uncertain handoff means reconcile with the authorised gateway, no resending or changes to access/financial records. Repeat safe status inspection. An untrusted certificate is a configuration/security issue, not a reason to disable peer verification. A real gateway acknowledgement is not inbox delivery. No automated financial remediation, external integration, scheduler installation, real incident or destination activation.

## Next gate

After both CI matrix jobs pass, merge only test/docs/CI files into dev; no local runtime promotion required. Final CI/merge evidence pending. Phase C's real staging gateway/host remains gated by a verified staging host, approved test sender and recipient, actual restricted monitoring identity, isolated configuration, test acceptance and receipt evidence. Host availability, outage/heartbeat and actual mailbox delivery latency are not verified by this batch. Production edge and alert enablement remain separately authorised, including MyGovUC SMTP access, recipient identity, retention and operator coverage. Existing D08/D09/recovery gates unchanged.
