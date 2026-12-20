# Batch 130 — Anggaran summary divider

Baseline: `dev` at `328a564c91451aea4cf3f077d7712c403973ea3d` ([PR #281](https://github.com/muhdmuizz/sistem-abm/pull/281)). Batch 129 is on port 8001 with owner acceptance pending.

On the shared Anggaran summary, remove the top border from the Kitaran ABM/PTJ details block. Keep the existing title divider and the bottom border of the details block. The CSS class is scoped to this Blade view. The implementation follows the pinned [JDS and JES](../../AGENTS.md#pinned-jpnt-standards) and [AD-013](../architecture/AD-013-system-ui-ux-interaction-design.md).

Chrome 159 verification of `485d50ce112a505271f3943084069f55b9471d4d` used synthetic empty and populated Anggaran fixtures with the updated template class and stylesheet at 1,440 and 390 CSS px. The title and lower borders remained 1 px; the upper details border changed from 1 px to 0 px. The gap under the title and page width were unchanged. A Bidaan fixture confirmed the shared facts style still draws both borders on other pages. Git whitespace checks passed.

Merge, UAT and release acceptance are pending.
