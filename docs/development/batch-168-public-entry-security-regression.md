# Batch 168 — Public entry security regression

## Scope

D04: retain existing MyGovUC sign-in and the approved security baseline; add focused regression tests for public entry, OAuth callback validation, no anonymous data access, input handling, abuse limits and cross-site request forgery (SEC-01–08, SEC-09, SEC-15–16, SEC-25). Governed by AD-005/011/012, JES and [security baseline](../security/security-baseline.md). No change to application runtime, login appearance, identity provider, financial rules, configuration, migrations or dependencies. No staging or production operation.

Baseline [Batch 167 promotion](https://github.com/muhdmuizz/sistem-abm/pull/326#issuecomment-8064475887), merged dev `a088d4e22fc3e7cfc8a2e401eb8f08db5a9e96c4`, tree `331e99aef10e01df8f8dadd15faac5c95040e00c`. Normal Windows UAT synchronized, data and configuration unchanged. Full baseline CI 742/11,558; isolated Windows financial regression 85/2,439.

## Verification

On the identical baseline tree, 25 December MYT, isolated Windows PHP 8.4.25 / PostgreSQL `sistem_abm_testing`: nine existing security/reporting suites passed **110 tests / 1,854 assertions**. A separate synthetic test harness corresponding to the five additional regression tests passed **5 tests / 127 assertions**. Tests use mocked Google endpoints only, including no provider request on rejected callbacks; direct anonymous entry-point and mutation denials; actual configured rate limits; harmless input marker not reflected; CSRF with test-container bypass disabled. No production or external service attack tests. Exact committed candidate CI and Windows retest pending.

An initial rollback-only RLS proof on synthetic temporary data passed eight checks, demonstrating scope isolation and cleanup under the isolated connection. It is not a migration or a complete policy design. Full application-wide feasibility, independently reviewed scope semantics, runtime privilege separation and integration tests are required before any architectural change.

Target-specific HTTPS, secure cookies, browser headers, deployment configuration, real provider integration, operational alerting, dependency checks and restore/recovery remain open. Do not declare production security acceptance based on these tests. No owner decision is required for the routine test implementation, but merge and Windows synchronization require separately reviewed promotion.
