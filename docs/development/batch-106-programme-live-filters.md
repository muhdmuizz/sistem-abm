# Batch 106 — Immediate filtering across Sistem ABM

Baseline `4c0dbd313dde95fb994559ba2260174a3ef551f7`. The owner requested immediate filtering and extended that requirement to all filters. AD-013, JDS 1.2.0 and JES 1.2.0 apply.

The shared filter behaviour applies dropdown changes immediately and search text after a brief pause. Programme, proposal, reference, user, access, cycle and review-detail results refresh in place through existing scoped GET endpoints. Switching PTJ, the Bidaan context, submission version or payroll workplace loads the matching context and retains normal navigation safeguards. Existing client-side filters already update immediately. Set Semula and the no-JavaScript submit fallback remain available. Destination links and confirmation actions retain explicit user action. No schema, permissions or financial changes.

Local isolated PostgreSQL checks passed 3 tests / 54 assertions for programme and reference queries and 1 test / 13 assertions for workplace scope. Synthetic Chrome verified in-place dropdown updates and a single request after consecutive search edits. Earlier CI runs identified browser checks that still expected a manual Bidaan or submission-version action. Those checks now exercise automatic navigation.

[CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/49203797009) passed 613 tests / 8,074 assertions, the asset build and Chromium at `4158b1a54fd4dc8134392624fa71dff4ecb8d7fa`. [PR #264](https://github.com/muhdmuizz/sistem-abm/pull/264) merged at `3495bdc3cae30b8a8c49433f8661c0b2a0ade1b6`.

On 14 December 2026, Development and UAT were synchronised to the application merge. The two login endpoints returned HTTP 200, the assets matched Batch 106 and the application database identities were checked separately. No migration or seed ran. Owner workflow and release acceptance remain pending.
