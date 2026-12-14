# Batch 104 — Programme invitees and Anggaran draft feedback

Baseline `a942dde6a3caea02b59b0be00925a104ad2d9be4`. UAT report received 14 December 2026 on OS29000 Umum opened from Program/ Aktiviti. Applies JDS 1.2.0, JES 1.2.0 and AD-013. The owner reported a complete draft rejected with the generic validation notice and requested field highlighting and the Penceramah and Fasilitator categories in Jemputan/ Urus Setia.

The UAT log reported an array validation failure for the draft envelope. The editor previously merged `asal_anggaran` into the draft payload and rejected it as an unexpected field. Navigation parameters are now read separately from the form body and the scoped return context is preserved. Both editors associate field messages with the affected controls. The grouped editor opens the corresponding activity and focuses the first editable invalid field.

Section D supports Penceramah and Fasilitator as invitees with a positive grade and headcount, including a constraint migration. Section E displays the corresponding headcounts beside Bayaran Penceramah and Bayaran Fasilitator. Payment selection remains explicit. Existing names, job, grade and hours requirements and payment calculations are unchanged. Individual invitee-to-payment assignment is outside this slice. Existing rows need no conversion or seed.

Local focused PostgreSQL verification in `sistem_abm_testing` passed three tests and 102 assertions, including the exact return-navigation URL, both new categories, standalone eligibility, and Pakej meal resynchronisation. Synthetic headless Chrome verified the two role counts beside the matching payment choices.

[CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/49192262813) passed at `41ca5d4d91415f6fe8bf6b502f86c54a087095b2` with 612 tests / 8,058 assertions, the asset build and desktop/mobile Chromium checks. [PR #260](https://github.com/muhdmuizz/sistem-abm/pull/260) merged at `3b37db32312f6962b6f60cc83441b186a8f283c2`.

On 14 December 2026, Development and UAT were synchronised to the application merge. The owner-authorised constraint migration ran on both isolated databases. Development retained one programme and four headcount rows. UAT retained three programmes and seven headcount rows. Both login pages returned HTTP 200 and the served editor asset hashes matched Batch 104. Owner workflow and release acceptance remain pending.
