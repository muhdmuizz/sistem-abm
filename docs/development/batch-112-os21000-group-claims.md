# Batch 112 — OS21000 programme group claims

Baseline `d67368257d86bb8fa5fdf095b0c4eeabbf14c284` includes Batch 111 verification. The approved application checkpoint shared by local Development and UAT was Batch 110. Batch 111 did not establish owner acceptance.

Implement the locked row identity and existing-component group calculations in [UAT issue #237](https://github.com/muhdmuizz/sistem-abm/issues/237), UAT-016-01. AD-007, AD-011 and AD-013 apply. Preserve the existing rates, OS mappings, individual Pertukaran entry and submitted snapshots. The shared terminology in UAT-018-01 does not establish the proposed leaf mappings, entitlement changes or the quantity basis for Belanja Pelbagai. Those items remain open.

Use Section D group, category and grade together to identify a participant group. Sum Section D lines with the same identity. Copying a claim retains its group and programme context. Legacy named claims remain readable using their original formulas. Do not combine them or generate a second set of claims for the same programme and OS pending compatibility approval.

The implementation is in the cloud working tree. Merge, local promotion and owner UAT are pending.

## Cloud verification

The working tree on `feature/batch-112-os21000-group-claims` passed 614 Laravel tests and 8,188 assertions on PHP 8.4.27 and isolated PostgreSQL 18.4. The tests exercise all seven existing claim paths, cross-month dates, partial eligible counts, preservation of overrides, duplicate and stale submissions, the PostgreSQL unique index, the legacy read-only path and the existing eight Pertukaran paths. The Vite build and full Chromium smoke suite passed, including the group editor checks at 390 and 1440 pixels. Cloud fixtures were served from the smoke-test origin and the runner used the installed system Chromium. The Chromium checks used synthetic fixtures. Signed-in manual UAT on a physical phone remains pending.

The current programme headcount is displayed separately from the eligible count. The editor leaves the eligible count blank on a new claim and checks it against the selected Section D group on save. Programme changes refresh inherited dates and headcounts. If a change would remove a group with a saved claim or reduce its count below the eligible count, the operation fails without clamping or discarding the existing claim. The unique key uses the existing programme/estimate/slot database constraint. No schema migration or historical recoding is included.

## Mobile Program/ Aktiviti follow-up

The owner reported a UI problem on the programme form. On the 390 px Pakej fixture, the existing Section E responsive table reserved a blank label column for every cell. The corrected OS cards place the code, description, status, amount and action in one compact group while keeping the desktop table. The fixture's Section E height fell from 1,246 px to 795 px. The mobile save control stays within reach and retains room for keyboard focus and the device safe area.

This correction follows the pinned [JDS 1.2.0 component and UX standards](https://github.com/muhdmuizz/jpnt-design-system/tree/4ad2a2fe6406a4c49aeed7f81c18bfe8797e9245), [JES 1.2.0 FE-01/02/08/09/12/14](https://github.com/muhdmuizz/jpnt-engineering-standard/blob/e9a86f6c6f0285390916fcc032aabe31fdca0946/FRONTEND_ENGINEERING.md) and AD-013. The finance rules and save workflow were unchanged.

The Vite build and 27 targeted Laravel tests with 670 assertions passed in the cloud. Focused Chromium tests passed at 320, 390 and 1440 px on the saved OS21000 programme fixture, covering width, retained desktop table, mobile action height, focus clearance and save reachability from earlier sections. Actual phone touch, zoom and assistive-technology acceptance remain pending.

## Programme mileage follow-up

The owner agreed to use the participant count for mileage and remove the independent vehicle-count field. The claim uses its eligible participant count and retains the existing Section D limit. An older group mileage draft keeps its previous vehicle count until an explicit save but needs an eligible count to calculate under the updated rule. Submitted snapshots, legacy named rows and individual Pertukaran are outside this change.

The targeted Laravel run passed 17 tests with 597 assertions. The Vite build and Chromium mileage checks at 390 and 1440 px passed. The private preview served the updated script.
