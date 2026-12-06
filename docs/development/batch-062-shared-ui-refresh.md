# Batch 062 — Shared UI refresh

Baseline `c971425ddc212525ca5bce5ba5c4f0a194cf16ec`. AD-010 implementation is paused at the owner's direction. [AD-013](../architecture/AD-013-system-ui-ux-interaction-design.md) governs the shared shell and the first reference screen, Semakan Bidaan. Financial rules, permissions, routes, statuses, and decisions retain their existing contracts.

The first pass covers navigation, page hierarchy, action styling, and the review queue on desktop and mobile. Broader rollout depends on reviewing this first pass. Batch 061 local visual acceptance remains pending.

Verification: PostgreSQL, build and desktop/mobile Chromium passed. Manual and local acceptance remain pending.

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

## Rendered comparison

Compared the populated review queue in Chromium at 1440 × 900 and 390 × 900 using `review-bid-list-1440.png` and `review-bid-list-390.png` from both runs.

- [Baseline CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47610404852), head `9d2487a99a9896e77501cd66e7de1a636fc58a7b`.
- [Refinement CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47621376439), head `658c1aea9a52b50a5be5774ad2feac8f79601d6a`. PostgreSQL, production build and browser smoke passed.
- The desktop table uses the width previously occupied by the surrounding panel; the status and row-action columns remain visible. At 390 px, the controls wrap, the PTJ context wraps more naturally, and the wide table retains its own horizontal scroll area. Status and row-action columns still require scrolling on that fixture.
- [Targeted browser run](https://github.com/muhdmuizz/sistem-abm/actions/runs/47621539996), head `42c0491cde18e9cf68d6986e44f23d7c1ed2c54b`, adds checks for the scroll region focus indicator, Tab navigation to the selection checkbox, accessible row-action context and mobile action height.
- Manual zoom, assistive-technology checks and local Windows acceptance remain open. This comparison covers the populated queue fixture with no selection.

The initial targeted browser check matched both the labelled section and its scroll region. After scoping the locator to the table, [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47622197393) passed at `28ddae6c453de52ce2bfaaf12bb250389f25b315`, including the targeted assertions at 1440 px and 390 px where applicable.

[PR #173](https://github.com/muhdmuizz/sistem-abm/pull/173) merged into `dev` at `909bce28108504e107181f1aef3f3456fb150e92`. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47622630784) passed at `390201070a5e7f4dccfe72aebc76b6ed935b4120`. Windows `dev` sync, local visual acceptance, manual zoom and assistive-technology checks remain pending. No migration.
