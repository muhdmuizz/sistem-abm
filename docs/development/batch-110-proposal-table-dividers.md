# Batch 110 — Align proposal table dividers

Baseline `37ccb57ee5bfbc232154373ebddc660bf512fdf7`. Align the divider above the Nama Item body cell with the adjacent cells in Semakan Cadangan Item and Cadangan Saya. Preserve semantic row headers and the existing mobile card layout under AD-013. No migration or workflow changes.

Local Chromium checked both rendered tables at 1440 px and 390 px at `d211893ebc9993fefed6700d2314d5ffcd216ffd`. At desktop width the item and adjacent cells have matching top borders, and at mobile width the semantic row header remains in the borderless card layout. [PR #273](https://github.com/muhdmuizz/sistem-abm/pull/273) and [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/49267024946) track the correction. Merge, local promotion, owner UAT and release acceptance are pending.
