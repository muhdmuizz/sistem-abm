# Sistem ABM — System-wide UI/UX blueprint

**Proposed design for review, 7 December 2026.** AD-013 remains the approved design decision. The relevant functional AD governs each workflow. This document translates those decisions into layouts, shared components and verification criteria. [AD index](README.md) · [AD-013](AD-013-system-ui-ux-interaction-design.md)

Use the ABM visual direction in AD-013 with [JDS 1.2.0](https://github.com/muhdmuizz/jpnt-design-system/tree/4ad2a2fe6406a4c49aeed7f81c18bfe8797e9245) and [JES 1.2.0](https://github.com/muhdmuizz/jpnt-engineering-standard/tree/e9a86f6c6f0285390916fcc032aabe31fdca0946), including the Laravel/PostgreSQL profile. Keep ABM's Inter typography, restrained blue, neutral surfaces and 4 px spacing scale. Use 8–16 px for related controls, 16–24 px inside panels and shared 40 px desktop and 44 px mobile controls. Use the approved component and accessible interaction standards. Document any ABM-specific variation before rollout.

## Shared shell

| Area | Desktop layout | Mobile layout |
| --- | --- | --- |
| Navigation | Group existing authorised modules by task, indicate the active module, retain the collapsible sidebar | Open the same navigation in a keyboard-accessible drawer |
| Top bar | Cycle context where known, account actions and role-test context when applicable | Compact identity and menu with page-specific cycle/phase facts in content |
| Page header | One title, contextual navigation and a standard-height action when relevant | Same reading order, wrapping actions below title |
| Work area | Context first, operational controls next, records and contextual actions below | Stack context and forms. Convert suitable management lists to records; contain horizontal scroll within financial grids |
| Feedback | Inline error and blocker at the affected control. Status text and authored notes use distinct components | Preserve the same labels, visible focus, and accessible reading order |

## Screen and task map

| Area | Screen composition | Governing decisions |
| --- | --- | --- |
| Sign-in and Utama | Institutional identity and the existing sign-in action. After sign-in, show scoped actions and returned work supported by existing data | AD-005, AD-011–013 |
| Bida Peruntukan | Cycle and PTJ selection, activity list, then scoped Bidaan context with status, applicable Fasa and dates. Keep readiness, return reason, Ulasan/ Kuiri and submission actions close to the work they affect | AD-001–006, AD-009, AD-013 §9 |
| Program/ Aktiviti | Scoped list, selected programme context and grouped details. Show OS associations and the next relevant action inside the selected record | AD-007 and related programme/OS decisions |
| Senarai Anggaran and OS editor | Approved cascade and search before a compact list. In the editor keep OS identity, editable grid, official amount and save state visible. Preserve each OS's approved fields and calculation layout | AD-004, individual OS decisions, AD-013 §9 |
| Gaji & Emolumen | Rumusan, JIK and Terperinci under one activity context. Keep financial columns aligned and retain the grid where column relationships matter | Applicable payroll decisions and AD-013 §§6, 9 |
| Semakan Bidaan | Approved five-column selection queue with mobile records. Review workspace contains version context, Butiran Anggaran, Ulasan/ Kuiri and Keputusan Bidaan. Bulk confirmation names the PTJ, activity and cycle and lists blockers | AD-009, AD-013 §10 |
| Analisis, Pelaporan & Excel | Provide authorised report context, reconciled totals, granular detail and the documented Excel action. Design in this blueprint while implementation stays paused | AD-010, AD-013 §11 |
| Pentadbiran | Reuse management tables and responsive records for Kitaran/Fasa, Pengguna & Peranan, access, references and Cadangan Item. Keep record edit and lifecycle actions contextual | AD-005–006, AD-011, AD-013 §11 |

For compositions with existing dense screens, reserve the first viewport for context, controls and records. Use the authored-note component for human text and compact, unconnected entries for system events.

## Contextual skeleton loading

AD-013 explicitly approves contextual skeletons for meaningful asynchronous initial loads, module transitions, filtered retrieval and wizard initialisation. Apply them to the content region that is actually waiting. For an existing server-rendered navigation, keep its native loading behaviour until there is a real asynchronous region to represent. Do not introduce artificial delays or change navigation architecture merely to display a skeleton.

| State | Treatment |
| --- | --- |
| Initial async load, no usable data | Stable navigation and heading. Use matching table header and row placeholders, form fields, summary content or editor grid structure |
| Filter or background refresh with existing data | Keep records available, mark the affected region busy, show compact contextual progress and apply only the latest valid response |
| Save or submit | Use action-level feedback. Preserve unsaved inputs and avoid duplicate actions. Show saved, validation, conflict or failure distinctly |
| Empty, filtered empty, denied or failed | Replace loading placeholders with the corresponding state and an authorised next action, where applicable |

Use static placeholders under reduced motion, hide placeholder geometry from assistive technology and announce meaningful busy/error outcomes. Avoid flashes on fast responses. Check layout shift and initial usable state on representative desktop and mobile fixtures. JDS's contextual progress treatment applies to actions and background loads. The ABM-specific content skeleton follows AD-013.

## Design deliverables and review order

1. Establish the whole-system screen inventory and a shared component reference. Capture representative populated, empty, filtered, loading, error, disabled, read-only and confirmation states for each relevant role.
2. Produce linked desktop/mobile designs for preparation, review and administration, including a realistic multi-OS editor and a reply/return/resubmit sequence. Include reporting as design-only while AD-010 implementation is paused.
3. Use the first approved layouts to implement the shared shell, content states and controls through the normal app entry points. Roll out in workflow order, with Semakan Bidaan as regression coverage.
4. Before accepting each implementation batch, review real rendered screens, keyboard and focus, zoom/reflow, reduced motion, touch targets, financial alignment, and errors or stale responses. Record JES FE-08, FE-09, FE-13 and FE-14 evidence and unresolved limits with the tested build.

This blueprint is a design deliverable. Visual prototypes and application implementation are subsequent deliverables.