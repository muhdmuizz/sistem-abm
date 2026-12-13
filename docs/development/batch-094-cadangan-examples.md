# Batch 094 — Contextual item proposal examples

Baseline `cf41e8f823ae9184a93202512307c17d8650d8e8`. Issue #237 findings UAT-007A-01 and UAT-007A-02 apply to the shared Cadangan Item Baharu form. Examples come from the selected category's base catalogue. The form shows up to two item names and the distinct reference units when the OS exposes a Unit field. Changing the category updates field descriptions and preserves user input.

AD-013 and pinned JDS/JES 1.2.0 apply. No migration. Tests cover OS26000 category examples and preservation of empty and edited fields in Chromium. CI and owner acceptance pending.

[CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/49114421698) passed 609 PostgreSQL tests and 7,950 assertions, the build, and desktop and narrow Chromium checks at 2d0f72f6dc99b2ec2ec239b4d24ae579378d44cf. Browser checks switched categories with blank and populated fields. Owner acceptance and physical-device checks are pending.

[PR 244](https://github.com/muhdmuizz/sistem-abm/pull/244) merged at 57ce3165a2f88a1289943050bf2f7411c5840369. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/49114421698) passed on the application commit. Local Development was synchronised. UAT promotion and acceptance are pending.
