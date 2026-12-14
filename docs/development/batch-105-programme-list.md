# Batch 105 — Programme list filters and budget columns

Baseline `8325976fd73e7688d58ef031add75b2f54c7322d`. The owner requested four dropdowns and the six listed columns on Program/ Aktiviti. AD-007, AD-013, JDS 1.2.0 and JES 1.2.0 apply.

PTJ switches between authorised Bidaan for the same cycle and activity. Sektor displays the existing Tempat Bertugas reference, and its options respect the programme workplace scope. The other filters use the existing Jenis and Kategori choices. Filters apply before pagination. The OS pills show the selected services visible to the actor. Anggaran Kos reuses the Section E total for complete, scoped budget details. No financial rule, role, storage, migration or seed changes.

Focused PHP 8.4.25/PostgreSQL verification passed 5 tests / 73 assertions against `sistem_abm_testing`. It covered scoped PTJ switching, Sektor restrictions, filter pagination, OS pills data and exact cost agreement with Section E. Full CI, merge, UAT promotion and owner acceptance are pending.
