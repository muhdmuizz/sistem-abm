# Batch 064 — Review spacing and submission version

Baseline `cf79939bf25c3e5d27528e30499ad81f8c459437`. Batch 064 fixes the reported Windows spacing defects on Uji sebagai Peranan and Ulasan/ Kuiri, and adds the selected submission date to the Semakan Bidaan header. Uses the existing AD-013 spacing scale with the missing 4 px token restored. Profile cards have a 24 px section gap; message metadata has 8 px column gaps; status logs and contextual actions have 12 px column gaps. The date uses the selected submission's recorded timestamp in Asia/Kuala_Lumpur. Test profile naming and the existing review workflow are preserved.

[CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47629901968) passed PostgreSQL, production build, and Chromium at `178c52d985277dfb1a70824e2da591d8ca138830`. At 1440 and 390 px, Chromium verified the role card gap, discussion metadata spacing, status/event separation, contextual control spacing, and the date format. Windows sync and visual acceptance pending. No migration.

[PR #177](https://github.com/muhdmuizz/sistem-abm/pull/177) merged into `dev` at `156743331f2127a32e461c0b6da7c1b122928317`. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47629901968) passed PostgreSQL, production build and desktop/mobile Chromium. Windows sync and visual acceptance pending. No migration.
