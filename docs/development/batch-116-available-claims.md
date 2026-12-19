# Batch 116 — Available grouped claims

Owner request and issue #237 UAT-016-01 apply to the three grouped programme travel variants. Follow AD-013 and pinned JDS and JES 1.2.0. Verified HEAD and origin/dev at d67368257d86bb8fa5fdf095b0c4eeabbf14c284. This Cloud working tree includes unmerged Batches 112–115. Batch 115 passed 617 Laravel tests plus an expanded targeted run of 20 tests. Owner UAT and local synchronisation are pending.

The editor looks up occupied programme slots across all pages of the scoped estimate. It offers unused claims per group, retains the current slot during editing and removes copy actions for groups with no remaining combinations. When all groups are exhausted the editor shows a status message and retains edit and delete actions. Server validation and the database constraint still protect concurrent or forged requests.

Targeted Cloud checks on the working tree above passed 20 Laravel tests with 671 assertions on isolated sistem_abm_testing, PHP 8.4.27 and PostgreSQL 18.4. The build and git diff --check passed. Chromium checks at 320, 390 and 1440 pixels covered adding, copying, editing, clearing stale selections, disabled groups and totals. The private preview served the updated script. Full regression, physical-device acceptance, CI, merge and local sync remain pending.

## Desktop handover verification — 19 December 2026

The supplied patch checksum matched the handover and all 48 files applied cleanly to the attached review worktree on `review/cloud-112-116`. Its baseline matched `origin/dev` at `d67368257d86bb8fa5fdf095b0c4eeabbf14c284`. Both live local checkouts were verified at Batch 110, `26bb66ffbc27cfb258b8d9318fe848101fbfb712`.

The full local Laravel suite exited successfully with 8,286 assertions on PHP 8.4.25 and PostgreSQL 18.6. PHPUnit reported 466 passes and 153 tests with warnings, primarily missing environment-file reads during initial bootstrap. After supplying synthetic environment files, the focused travel and Pertukaran rerun passed 20 tests and 671 assertions. It covered server-side duplicate protection, reinstating a deleted slot, mileage headcounts in all three variants and the separate individual-entry path. Both runs used a disposable PostgreSQL instance on loopback with a dedicated `sistem_abm_testing` database. Vite and the existing JavaScript money and payroll checks passed.

The complete Chromium smoke suite passed with synthetic fixtures on a temporary loopback server. The grouped-claim checks passed at 320, 390 and 1440 px. They verified copy filtering, retaining the original claim during edit, switching groups, exhausted-group controls, and RM 6,000 and RM 450 mileage previews. The smoke script now checks the compact login inset at widths below 360 px and reads the native disabled property of a group option. These changes are confined to the browser test.

## Local UAT promotion — 19 December 2026

With owner approval, pinned port 8001 to local commit `67a7fb2f81b6f74286a4dd2dd7e0c67e289653b8`. The checkout uses `sistem_abm_uat`. Counts in eight tables matched before and after promotion, and this code-only update required no migration. The UAT login returned HTTP 200, an unauthenticated request redirected to login, and the served grouped-claim JavaScript and stylesheet matched the checkout. Port 8000 was left at `26bb66ffbc27cfb258b8d9318fe848101fbfb712`.

Signed-in owner UAT is pending. Start with a fresh programme and verify Add, Copy, Edit, exhausting a group and deleting a test claim to restore its availability. Keep UAT-018-01 mappings open.
