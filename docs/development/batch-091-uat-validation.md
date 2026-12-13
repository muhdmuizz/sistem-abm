## Batch 091 — UAT validation and reference feedback

Baseline c1c649c. Implements UAT-006-01 and UAT-007-03 in the shared estimate editors with field labels, record numbers and structured diagnostics. Embedded references are evaluated locally, so there is no asynchronous lookup state. Rates and calculations are preserved.

PHP and JavaScript syntax and diff checks passed. CI and owner acceptance pending.

[PR 239](https://github.com/muhdmuizz/sistem-abm/pull/239) passed [PostgreSQL, build and Chromium](https://github.com/muhdmuizz/sistem-abm/actions/runs/49095760713) at 57edfef08f4760d79e3a83596b88826f424c7c8e. Owner acceptance pending. The isolated suite passed 608 tests and 7,945 assertions, including the exact missing-workplace wording. A registry 404 blocked Chromium on the first attempt. The rerun passed.

[PR 239](https://github.com/muhdmuizz/sistem-abm/pull/239) merged into dev at `9dd1cf983bf2156acfd5ac96eb12f10bce8f42a5` after [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/49096830623) passed on the final PR head. Local Development was fast-forwarded with all three fixes. UAT promotion and owner acceptance remain pending.
