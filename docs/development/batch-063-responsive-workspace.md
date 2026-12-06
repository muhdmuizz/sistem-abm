# Batch 063 — Application shell and mobile review queue

Baseline `43d47cc0516f859737cf34ba9b8d6550f22b0b92`. The owner reported that Batch 062 did not deliver the visual change expected. This pass changes the shared authenticated shell across modules and the Semakan Bidaan queue. AD-010 remains paused. See [AD-013](../architecture/AD-013-system-ui-ux-interaction-design.md) for the responsive management-list pattern and [Batch 062](batch-062-shared-ui-refresh.md) for the JDS/JES 1.2.0 pins and screenshots documenting the baseline.

The desktop navigation now has a dedicated identity band, a clearer selected module and shared workspace gutters. The top bar gives the cycle prominence. Desktop retains the five agreed review columns. At mobile widths, each record displays the amount, discussion status, bid status and review action without a horizontal gesture. Table semantics and the selection controls are preserved across both layouts. Routes, eligibility and financial logic are unchanged.

Verification pending: PostgreSQL, build, Chromium desktop/mobile, and visual review. Local Windows acceptance, assistive-technology and zoom checks are pending. Batch 062 local visual acceptance remains pending; the owner reported that the visual change was insufficient.
