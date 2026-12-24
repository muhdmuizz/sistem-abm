# AD-015 — IPG payroll PTJ

**Approved:** 24 December 2026. IPG Kampus Dato' Razali Ismail (41220319) is an independent participating PTJ, not merely a historical reference. Category IPG and a single self-workplace are distinct from the existing JPNT, PPD and SMK PTJ classifications. The institutional reference matches the supplied accounting code; it is not the separate non-PTJ school of similar name.

- Existing hierarchy: Pendidikan Awal, Kod Aktiviti 030101, OS11000, OS12000 and OS13000 only. These are the existing canonical payroll mappings. Other activities, OS and Program/Aktiviti are outside the approved scope, including for Superadmin shortcuts.
- IPG category defaults permit Pendidikan Awal and its payroll trio. Existing category defaults, financial formulas, roles, snapshots and bids are unchanged. Superadmin may disable approved settings; extension beyond the approved scope requires a separate decision. No user accounts or role assignments or bids are created by migration/seed.
- Historical imports use the same registered PTJ; missing observations are not treated as zero. Older verified imports are superseded only through the audited versioned importer, never edited in place. The ongoing financial year remains a draft until its year-end completeness can be confirmed.
- Existing installations receive additive reference/permission rows and constraints through a versioned migration, with fail-closed rollback. Fresh seeders use the approved inventory (70 PTJs: 1 JPNT, 8 PPD, 60 SMK PTJ, 1 IPG; 580 workplaces). No source financial data is committed.

**Presentation order confirmed 24 December 2026:** PTJ lists and selectors follow JPNT → PPD → SMK PTJ → IPG, then name and stable identifiers within each category. This is presentation only, not a new financial or permission hierarchy. Chronological work queues retain their workflow sort.
