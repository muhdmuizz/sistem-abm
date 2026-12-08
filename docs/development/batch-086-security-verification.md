# Batch 086 — Identity and access automated verification

Baseline `57d90a0d6f60d2128da9f64a84db14bc02700262`. This verification-only slice follows AD-011/AD-012 and the existing queue. It changes no application functionality, security policy, roles, credentials or UAT data; production work remains unauthorised.

On local PHP 8.4.25 / PostgreSQL 18.6 with the previously verified locked PHP dependency updates installed, `FirstInterfaceTest`, `PengurusanPenggunaTest`, `AksesPeruntukanTest`, `PengurusanAksesPeruntukanTest` and `BootstrapLocalSuperadminTest` passed **82 tests / 818 assertions** against `sistem_abm_testing`. Before the run, the database identity was checked and the same three named test-only immutable triggers and their `abm_reject_submission_mutation()` function were removed without cascade; migrations recreated them. Development and UAT databases were not modified. These tests cover selected authentication, session, administration, access matrix and guarded bootstrap cases; they do not verify actual Google provider integration, all deployment controls, independent security assessment, production privilege separation or owner acceptance. Merge metadata pending.

[PR #225](https://github.com/muhdmuizz/sistem-abm/pull/225) merged at `486d232203d86db9161e7caf390412d074e5566b`; development was synchronised. UAT was unchanged.
