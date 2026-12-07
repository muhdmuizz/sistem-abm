# Batch 081 — Login footer alignment

Baseline `70bf9f8f0c285c0e181b2c16e3e8be616fd992e2`. The owner requested repair of the login footer after identifying its alignment as awkward. Centre the existing three-line credit and tighten its line spacing, retaining its 11 px text for readability and the exact approved wording. This bounded presentation change follows AD-013 and the JDS/JES 1.2.0 pins; no workflow, access, data or workspace-footer change.

At `6a4f84e982391b55276bc3a092da9f70e1f4fc5f`, [CI 47786453789](https://github.com/muhdmuizz/sistem-abm/actions/runs/47786453789) passed PostgreSQL tests, production build and Chromium, including centred footer and overflow checks. Development login was visually inspected at desktop and 390 × 844; no clipping was observed. Local `git diff --check` and JavaScript syntax check passed. Merge and owner UAT acceptance remain pending. The separate requested reset remains blocked on environment and data-scope clarification.
