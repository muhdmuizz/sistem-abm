# Batch 121 — Semua Kumpulan for OS21000

The owner approved **Semua Kumpulan** for **Kumpulan Peserta** in the OS21000 Program/ Aktiviti claim editor. The option prepares one draft claim for each eligible Section D group that has yet to save the selected claim category and component. The review shows the group, eligible count, reference or editable fare rate, and estimated amount before **Simpan Draf**. The existing individual edit flow remains available after saving.

The operation uses the existing OS21000 group eligibility, grade rates, calculations and scope rules. It saves all new claims in one transaction and leaves existing claims in place. Existing revision checks, Superadmin reason requirements and the legacy-record guard continue to apply. The change requires no migration or reference data import.

The local baseline is `136c01d`, which records the Batch 120 UAT checkpoint. The local review branch includes the known `origin/dev` checkpoint `661a6bcbcba73c21dd372af346cf9726f07a3268`. The applicable standards are the [JDS and JES pins in AGENTS.md](../../AGENTS.md#pinned-jpnt-standards) and [AD-013](../architecture/AD-013-system-ui-ux-interaction-design.md).

## Verification and acceptance

- The tested implementation is recorded at `636cc3c49c6296194b29b94865cbc74efca2fd13` on the local review branch. The OS21000 travel and Pertukaran regression suites passed 21 tests and 717 assertions on PHP 8.4 with isolated PostgreSQL 18. Checks covered separate counts and rates, duplicate prevention, stale revisions and atomic rejection of invalid rates.
- Vite build passed using a temporary output directory. Chromium at 320, 390 and 1440 pixels passed the synthetic review fixture checks for visibility, saved-claim exclusion, rates and totals, separate fare inputs, and horizontal overflow. Live signed-in UAT remains pending.
- The owner approved promotion. UAT on port 8001 now runs `d8f86ddd164ce9ca9ff5faac346dc412c63a8fe7`. Login returned HTTP 200, a protected OS21000 route redirected anonymous access to login, and the served Batch 121 script matched the checkout. The `sistem_abm_uat` identity and ten business table counts matched before and after, and the environment file and listener were retained. No migration or seed ran. Development on port 8000 stayed at `26bb66ffbc27cfb258b8d9318fe848101fbfb712`.
- CI, merge, signed-in owner UAT and release acceptance are pending.
