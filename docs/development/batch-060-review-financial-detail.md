# Batch 060 — Anggaran & Butiran

Baseline `cfe835f15174333c83565691cf2539d113e04b0f`. Implements the first tab of AD-013 §10.3 using the scoped read path from Batch 059 and the immutable submission snapshot required by AD-009. Reviewers open an OS from its total, then expand a canonical Butiran to inspect submitted fields and official results. Component outputs retain their source association, and payroll displays captured workplace/personnel context alongside the submitted aggregate. Earlier snapshots contain workplace IDs and aggregate payroll amounts, so this view uses those captured values without recalculating payroll.

No migration. PostgreSQL, browser and Windows verification are pending. Threads, return/resubmission and finalisation remain separate workflow stages.
