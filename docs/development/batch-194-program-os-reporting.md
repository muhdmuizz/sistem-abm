# Batch 194 - Programme navigation/calendar, OS input and reporting refinement

Owner UAT feedback, 27 December 2026. Baseline dev `5e25055f7d94798e2d5420f4405470c381925883` (PR #355, Batch 192); both Windows local environments synchronized and training baseline separately restore-tested in Batch 193. This batch is owner-requested. The outstanding anti-conflict work remains separate.

## Scope and acceptance
- Restore bid-scoped Program/ Aktiviti access directly from every OS page that supports programme entry, retaining the existing shared wizard and permissions (AD-007).
- Compact the programme list controllers with shared ABM components and intentional JDS alignment; add a Takwim tab starting Sunday, within the same authorised programme scope, preserving the list entry point.
- OS29000 Umum Penceramah: Jawatan and Jam are the relevant inputs; use the existing authoritative job/grade mapping, display numeric grade choices after Jawatan selection and never guess a rate band. Avoid changing other categories, rates or completed snapshots.
- OS29000 Bacaan Meter: derive Bilangan Bulan from the linked current contract dates (Tempoh Kontrak Semasa), using established whole-month rules; maintain linkage and financial integrity, not the overall contract period. No retrospective rewrite of sealed submissions.
- Ekstrak Excel: add Program/ Aktiviti sahaja as a scope, remove generated notes, inherit actual Kategori Sumber Peruntukan (Aktiviti Kewangan) and Kategori Program (Umum/Sukan/Kokurikulum); retain permission, snapshot, reconciliation and remaining scope safeguards.
- PDF report scope was verified in saved Batch 172 rendered evidence; owner confirmed the existing PDF works at 17:46 MYT and withdrew the requested correction. PDF and scope logic are intentionally unchanged.
- Pinned JDS/JES from AGENTS.md reviewed; AD-007, AD-008, AD-010, AD-013 and approved references apply. Preserve existing components, no new design tokens, whole-page horizontal overflow or unauthorized exposure; verify affected desktop/mobile rendered states.
- Integration: one review branch, isolated PostgreSQL tests and full exact-head CI on PostgreSQL 16/18, pre/post data and configuration verification, then both Windows ports. No production, Cloud or VPS deployment. No real data reset.

JDS baseline (synthetic programme-list fixture, headless Chrome 100%): at 1920px four 224px-wide controls were separated by 136–137px gaps, Reset was similarly dispersed; at 1440px gaps were 18–19px. At 390px controls occupied uneven rows and Reset appeared alone. Target: compact 8–16px control grouping, deliberate wrap at narrower widths, aligned reset; calendar uses a month grid on desktop and date-labelled agenda on mobile. Captured before-state at 1440px/390px in local QA. After-state verification pending.

## Local verification before PR
- Isolated PostgreSQL identity verified; 34 OS-focused tests / 951 assertions passed; subsequent legacy overwrite safeguard exercised in the programme run. The existing programme suite progressed through 25 passing cases before correcting collection indexes in the new calendar case.
- Final focused run: 14 tests / 307 assertions passed, covering new scoped calendar/navigation, Excel export formats, no generated notes, current/final categories and authorization. PHP 8.4.25 on Windows. Test-only fixes verified legitimate empty OpenSpout note containers and actual rate limiting.
- Headless Chromium on synthetic fixtures: existing/new Umum and Meter browser checks passed, including numeric grade, no mandatory name, exact chargeable-month preview, overall-date independence, validation recovery and responsive containment. Programme filter alignment, Sunday-first grid, overlapping days, mobile agenda and reset grouping passed at 1920/1440/1024/768/600/390/320 CSS px; visual inspection at 1440 and 390. At 1920, 224px controls now use 12px gaps, aligned reset.
- Static shared layout audit: 69 authenticated templates passed; modified JS/PHP syntax checks passed. Excel responsive and full dual-major CI pending; no runtime local promotion yet.
