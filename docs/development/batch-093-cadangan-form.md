# Batch 093 — Cadangan Item Baharu form

Baseline `3849ca2fb86e6d71f9fbd6b9f1ca75ed86704b98`. Issue #237 findings UAT-007A-03 through UAT-007A-07 cover the shared submission form. The OS and PTJ context uses the available page width. The notice precedes the form. Item and pricing fields are grouped above the justification, with unsaved input tracked through the shared mechanism. The proposal review workflow and contextual examples remain separate findings.

Apply AD-013 and pinned JDS/JES 1.2.0. No migration. The proposal lifecycle test checks the labels and notice. Chromium coverage includes desktop and narrow layouts. CI and owner acceptance pending.

[CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/49110171675) passed PostgreSQL, build and Chromium at application commit c195a1c. Chromium rendered the shared form at 1440 px and 390 px. Live owner acceptance and physical-device checks remain pending.
