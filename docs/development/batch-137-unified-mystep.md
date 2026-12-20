# Batch 137 — One OS29000 MySTEP workspace per Aktiviti

**Baseline:** `9c0e16e12dc830ba82a4873da2a7a3c1bd60bc22` on GitHub dev (Batch 136 / PR #289). Windows UAT remains on tested Batch 136; Cloud remains on Batch 135.

**Approved on 20 December 2026:** Single MySTEP card, summary and editing grid for each existing mapped Aktiviti. Original financial identities, activation policies, historical/submitted records and Excel mappings remain unchanged. Switch no external preview until verification and a separate direction.

| Aktiviti | Pengurusan | Guru Ganti | Pembantu Pengurusan Murid |
| --- | --- | --- | --- |
| PPN | 010812 | — | — |
| Pendidikan Awal | — | 030106 | 030105 |
| Pendidikan Rendah | — | 030223 | 030226 |
| Pendidikan Menengah | — | 030305 | 030309 |

New rows in the unified grid use an active authorised category and are routed server-side to its existing pre-validated Anggaran. Saved rows keep their original underlying estimate and category; no silent relabelling, reassignment, reviewer or snapshot changes. Activation and deactivation remain explicit per mapped identity from one status section. The existing detail endpoints remain available for older links; the normal workspace and picker lead to the unified screen. Existing row and bid revision checks are retained; a mixed-category save runs atomically. Combined summaries include only authorised active financial records and separate incomplete rows.

**Verified:** [PostgreSQL/build/Chromium](https://github.com/muhdmuizz/sistem-abm/actions/runs/50643561090) passed on `b652ea6`. Windows port 8001 signed-in UAT confirmed the single workspace, activation log and the matching RM5,276.70 saved amount without edits. [PR #290](https://github.com/muhdmuizz/sistem-abm/pull/290) merged to dev at `b1d1cc5`; Cloud and production were not changed.
