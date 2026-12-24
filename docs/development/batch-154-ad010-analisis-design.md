# Batch 154 — AD-010 Analisis Bidaan design reconciliation

Owner instruction 24 December 2026: proceed using the 14 December approved Analisis Bidaan Design Record and earlier notes (reduce filter rows; remove unsolicited descriptions). Baseline merged dev `65a1a4c6d4dc4ed2192d9cd1dd537a1db7d2bef8`. See [reporting JDS audit](https://github.com/muhdmuizz/sistem-abm/issues/297#issuecomment-8019633899) and [owner correction](https://github.com/muhdmuizz/sistem-abm/issues/297#issuecomment-8019844471). One review branch; no production or historical import changes.

## In this batch

- Keep institutional ABM shell; faint grid confined to the title/context header, Kitaran and Fasa/Pusingan compact context controls.
- One desktop cascade row Aktiviti Kewangan → PTJ → OS; no new selection. Existing reset remains global within the selected cycle, explicitly labelled; native select widths, control boundaries and aligned targets.
- Two white cards, blue Anggaran Semasa and teal Jumlah Muktamad, always separate. No chart, sample badge, supplemental card or unrequested prose.
- Comparison panel: amount perspective and comparison-year controls beside heading, eligible data-driven columns with clearly identified denominator, Objek Sebagai group display labels plus full OS codes, right-aligned RM and signed display percentages. Display formatting only; existing exact computation, null/zero semantics and permission filtering unchanged.
- Expanded OS directly shows the selected verified year's source descriptions and amounts (no invented one-to-one ABM matching or extra drilldown); other eligible year's details available by choosing that year. Mobile scroll stays in the matrix with sticky OS identity and detail panel constrained to visible matrix width.
- Keep essential empty/incomplete/unavailable states and concise blank/zero legend only. No unsolicited descriptive notes.

## Acceptance

- Exact-head feature regression for verified years, snapshot/draft distinction, permission scopes, missed/zero coverage, signed display and negative data; IPG and Pusat Kokurikulum boundaries; no database writes.
- Real Chromium rendering in 1920, 1440, 768, 600, 390 and 320 viewport widths: compact filters, aligned targets, both cards, selected-year visible highlight, direct detail, contained scrolling, negative/empty state, no horizontal page overflow.
- Signed-in normal Windows UAT subsequently requires owner-approved merge/sync; existing current confirmed years and provisional draft, references, bids, roles and snapshots must be preserved. No production deployment.
- Ekstrak Excel JDS refinement remains a separate follow-on batch.
