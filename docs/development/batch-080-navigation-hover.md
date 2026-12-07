# Batch 080 — Navigation hover feedback

Baseline `eee0e8c99a1efc3850be45d69fc0f9a445e1f12c`. The owner requested a subtle colour response when hovering navigation tabs. This bounded shared CSS change covers desktop sidebar links and mobile drawer links, while retaining the distinct selected indicator, keyboard focus and navigation behaviour. AD-013 and JDS/JES 1.2.0 remain applicable; there is no workflow, permission or data change.

[CI 47784231656](https://github.com/muhdmuizz/sistem-abm/actions/runs/47784231656) passed PostgreSQL tests, production build and Chromium at `a3d00ccc93e7932e71e222276653bab8cc540758`, including the navigation hover check. Local `git diff --check` and JavaScript syntax check passed. Merge, visual-state review and owner UAT acceptance remain pending. The separately requested reset remains blocked on environment and data-scope clarification.
