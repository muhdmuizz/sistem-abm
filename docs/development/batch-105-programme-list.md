# Batch 105 — Programme list filters and budget columns

Baseline `8325976fd73e7688d58ef031add75b2f54c7322d`. The owner requested four dropdowns and the six listed columns on Program/ Aktiviti. AD-007, AD-013, JDS 1.2.0 and JES 1.2.0 apply.

PTJ switches between authorised Bidaan for the same cycle and activity. Sektor displays the existing Tempat Bertugas reference, and its options respect the programme workplace scope. The other filters use the existing Jenis and Kategori choices. Filters apply before pagination. The OS pills show the selected services visible to the actor. Anggaran Kos reuses the Section E total for complete, scoped budget details. No financial rule, role, storage, migration or seed changes.

Focused PHP 8.4.25/PostgreSQL verification passed 5 tests / 73 assertions against `sistem_abm_testing`, covering PTJ switching, Sektor restrictions, pagination and cost agreement with Section E. After shortening the OS29000 pill labels, the targeted cost and pill regression passed 1 test / 33 assertions. Synthetic Chrome review of the populated and filtered-empty list passed at 1440 px and 390 px.

[CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/49196693483) passed 613 tests / 8,074 assertions, the production asset build and Chromium at `db36a7a2b548d9fd2815644dd64674d59e4aa723`. [PR #262](https://github.com/muhdmuizz/sistem-abm/pull/262) merged at `afad9ad48493b1ebccbf11512e355bb1f3a78e64`.

On 14 December 2026, Development and UAT were synchronised to the application merge after the owner authorised promotion. Both login pages returned HTTP 200, the served `programs.css` hashes matched Batch 105, and each environment still uses its separate database. No migration or seed ran. Owner workflow and release acceptance remain pending.
