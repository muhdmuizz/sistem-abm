# Batch 062 — Shared UI refresh

Baseline `c971425ddc212525ca5bce5ba5c4f0a194cf16ec`. AD-010 implementation is paused at the owner's direction. [AD-013](../architecture/AD-013-system-ui-ux-interaction-design.md) governs the shared shell and the first reference screen, Semakan Bidaan. Financial rules, permissions, routes, statuses, and decisions retain their existing contracts.

The first pass covers navigation, page hierarchy, action styling, and the review queue on desktop and mobile. Broader rollout depends on reviewing this first pass. Batch 061 local visual acceptance remains pending.

Verification: pending CI and local visual acceptance.

## JDS and JES review

- [JDS 1.2.0](https://github.com/muhdmuizz/jpnt-design-system/tree/4ad2a2fe6406a4c49aeed7f81c18bfe8797e9245), JDS-01, 06, 09, 10 and 13–15.
- [JES 1.2.0](https://github.com/muhdmuizz/jpnt-engineering-standard/tree/e9a86f6c6f0285390916fcc032aabe31fdca0946), FE-01, 02, 08, 09, 12 and 14 with the Laravel/PostgreSQL profile.
- AD-013 supplies the application-specific Inter, muted blue and compact financial layout. Reuse the current ABM spacing and colour tokens. JDS's GAS shell dimensions and styling are a reference for this Laravel application. The authorised five-column queue and existing bulk actions follow the workflow approved for ABM.

| Baseline finding | Effect | Correction |
| --- | --- | --- |
| Queue nested in a padded readiness panel | Less width for five data-heavy columns | Give the existing table the available content width and preserve contained scrolling. |
| Scroll region lacked explicit focus styling | Keyboard users could lose track of which area scrolls | Show an accent outline when the table region receives keyboard focus. |
| Repeated Buka Semakan links shared the same spoken context outside the cell | Selecting among links could require backtracking | Associate each link with its PTJ, activity and cycle. |
| First draft introduced standalone palette values | Weaker consistency with shared components | Remove the new palette and reuse approved ABM tokens. |

Source review confirms semantic table headings and native controls. Verify populated, empty and selection states for eligible Ketua Bidaan and Penyelia Bidaan fixtures. Capture before/after desktop and mobile states, check keyboard focus and table overflow at narrow widths and zoom, and record automated and manual evidence separately. Initial draft findings above are from source inspection. Visual acceptance and WCAG conformance remain unverified.
