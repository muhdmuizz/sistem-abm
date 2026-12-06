# Batch 066 — Review version selector alignment

Baseline `4c660a50ba3dfba7e837ea8f6dfe89d0e4043b0b`. The version picker used a generic action row that stretched Lihat to match the combined label and select height. Reuse the shared review toolbar under AD-013, JDS and JES. Its action aligns with the input and uses the shared 40 px desktop and 44 px mobile heights. The version selection workflow is unchanged.

[CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47665992405) passed PostgreSQL, build and Chromium at `ac58921b0cb75e52b37b3bafaaac81f3899551d5`. The browser check measured matching top edges and shared control heights at 1440 and 390 px. Windows sync and visual check pending. No migration.

[PR #181](https://github.com/muhdmuizz/sistem-abm/pull/181) merged into `dev` at `538a85cc84bae1ea541724483447cdce42ea0547`. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47665992405) passed. Windows sync and visual confirmation pending. No migration.
