# Batch 102 — OS29000 Umum standalone services

[Issue #237](https://github.com/muhdmuizz/sistem-abm/issues/237), UAT-009-02. Baseline `dbde1cd509ba41ab219c14ee84f4c0266e38775f`. JDS 1.2.0, JES 1.2.0 and AD-013 apply.

The existing OS29000 Umum editor links to **Butiran Bebas** for Lain-lain, Percetakan, Percetakan (Banner), Percetakan (Sijil), Dobi and Bayaran Yuran. These use ordinary Anggaran rows, require Tujuan/ Perincian and do not expose programme date fields. Dobi is excluded from new programme selections and linked rows. The other five standalone services remain available to programmes. The remaining eight services require a programme for new entries. Historical flat and grouped sources retain their saved inputs, rate references and calculation path. No schema, rate or mapping changes.

Implementation is complete at `b9908e5976564b7ebca048233e5bdcd78a42f360` in [PR #257](https://github.com/muhdmuizz/sistem-abm/pull/257). The production asset build passed locally. PHP 8.4.25 and isolated PostgreSQL `sistem_abm_testing` passed the Umum and Program/ Aktiviti interface suites with 28 tests / 761 assertions. After verifying the test database identity, the previously recorded orphaned submission-trigger function was removed without cascade. Test migrations recreated it. Both local login endpoints returned HTTP 200. UAT stayed pinned to `60003c9`.

[Full regression and Chromium CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/49171646130) passed at the application commit with 611 tests / 8,042 assertions on PHP 8.4 and PostgreSQL 18, the Node 24 asset build and responsive Chromium checks. The automated browser checks exercised the standalone form and historical grouped editor. Merge, owner workflow and visual UAT, and release acceptance remain pending.
