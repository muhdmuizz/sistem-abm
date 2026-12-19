# Batch 117 — Programme date order and OS navigation

Local baseline `5afa7111721d62ecc818a558ce01a3874e571ae8` includes the tested Batch 116 application and the UAT promotion record. Owner feedback requests Tarikh ordering and clickable OS capsules.

Sort the filtered programme list by Tarikh Mula from earliest to latest, with undated drafts last and stable ordering for matching dates. Link each active capsule to the corresponding Anggaran editor in its programme context. For an OS awaiting activation, open the programme’s Butiran Anggaran section, which has the existing Aktifkan OS action.

The isolated PostgreSQL ProgramAktivitiInterfaceTest suite passed 19 tests and 194 assertions. Checks covered order across pagination, undated drafts, existing filters, active OS destinations and the inactive OS fallback. Chromium verified pointer and keyboard navigation to the programme-specific Anggaran with rendered fixtures at 390 and 1440 px. The Vite build passed. Promotion and owner UAT are pending.
