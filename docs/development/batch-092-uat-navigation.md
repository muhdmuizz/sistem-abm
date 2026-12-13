## Batch 092 — UAT workflow navigation

Baseline c1c649c. Issue #237 authorises UAT-008-02, UAT-009-01 and UAT-G002. Readiness lists link to visible Anggaran records. Programme entry uses the existing wizard with a same-Bidaan, visible Anggaran identifier for return navigation. Ordinary standalone OS29000 entries retain their existing editor. Existing unsaved-form protection covers the links. Financial and programme association rules are outside this batch.

PHP and JavaScript syntax and diff checks passed. CI and owner acceptance pending.

[PR 240](https://github.com/muhdmuizz/sistem-abm/pull/240) passed [PostgreSQL, build and Chromium](https://github.com/muhdmuizz/sistem-abm/actions/runs/49096081696) at d4ef28a1b84a46b039564b3a686790b3f6dc50d7. Owner acceptance pending. The lifecycle regression checks the completed-OS link. Chromium verified OS21000 and Pakej wizard entry links retain the originating estimate.

[PR 240](https://github.com/muhdmuizz/sistem-abm/pull/240) merged into dev at `3849ca2fb86e6d71f9fbd6b9f1ca75ed86704b98` after [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/49096623538) passed on the final PR head. Local Development was fast-forwarded with all three fixes. UAT promotion and owner acceptance remain pending.
