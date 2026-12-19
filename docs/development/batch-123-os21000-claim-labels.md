# Batch 123 — OS21000 claim terminology

Apply the owner's [OS21000 display terminology](../references/OS21000-perjalanan-sara-hidup-variants-and-kategori.md#os21000-display-terminology) to the Umum, Sukan, Kokurikulum and Pertukaran editors, saved claims and source review display. Each approved transport mode keeps its selection key and rate lookup. Grouped programmes retain individual modes in the claim selector and in saved claim headings so users can distinguish the applicable fare.

The local baseline is `71439e19cbb6090238898436ae813aade12491c8`, which records Batch 122 UAT. This presentation change follows [AD-008](../architecture/AD-008-os-catalogue-calculation-framework.md), [AD-013](../architecture/AD-013-system-ui-ux-interaction-design.md) and the [pinned JDS and JES](../../AGENTS.md#pinned-jpnt-standards). The existing category paths, stored identifiers, reference CSV, formulae, draft and snapshot records require no migration or reference import.

The tested implementation is `5ece71748a34a8869848c4ed2f342740425b7999`. On PHP 8.4 and isolated PostgreSQL 18, the travel, Pertukaran, overtime review and financial activation suites passed 70 tests and 1,508 assertions. Chromium at 390 and 1440 pixels verified the revised selectors across all four variants, the selected key of an existing Pertukaran claim and its read-only display. JavaScript syntax and Git diff checks passed.

The owner approved promotion to port 8001 at `5c9241c3c51056ef0f3a9f8254d92fb3f1b1e138`. Login returned HTTP 200, anonymous access to the OS21000 editor redirected to login, and both grid and travel scripts matched the checkout. The `sistem_abm_uat` identity and ten business table counts matched before and after. The UAT environment file, existing listener and Development checkpoint were retained. No migration or seed ran.

CI, merge, signed-in owner acceptance and release acceptance are pending. Manual checks cover the new labels, the inherited **Padam** action and **Semua Kumpulan**.
