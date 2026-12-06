# Batch 061 — AD-009 Semakan Bidaan

Baseline `591f92348605f8d159afd9e9d4df98449aaf9a57`. One review workspace with Anggaran & Butiran and Semakan, anchored threads, a responsive thread panel, scoped preparer replies, shared decision and submission history, whole-Bidaan return, Ketua-only individual and bulk finalisation, and audited Superadmin reopening. Returned work appears in the preparer workspace and Utama. Existing Fasa controls govern preparation and formal review. Return and reopening release working results while prior encrypted snapshots remain immutable. The same Bidaan advances to a new submission version when resubmitted. Unchanged resubmission requires recorded justification.

One additive review-record migration. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47503410557) passed 604 tests and 7,810 assertions in the isolated PostgreSQL test database, the production build, and desktop/mobile Chromium checks at `6755c3147a6383bf7fb56a59a96b79857079269c`. The lifecycle test exercised role and phase gates, thread operations, preparer notice, return and resubmission, mixed-eligibility bulk finalisation, and reopening with retained snapshots. Local workflow acceptance and manual visual review remain pending. Version comparison shows Butiran change counts, the changed records and submitted fields and official amounts on either side. Earlier payroll snapshots retain OS aggregates and available personnel context.

[PR #150](https://github.com/muhdmuizz/sistem-abm/pull/150) merged into `dev` at `423173fa775e390ce6ebc01a17867cd875c4727f`. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47503410557) passed 604 PostgreSQL tests (7,810 assertions), production build and Chromium. Apply additive migration `2026_12_05_000003_create_review_records.php` in the Windows checkout. The owner confirmed completion of the Windows sync command at `a304e1c`, including the targeted review-record migration and compiled-view cache clear. Local reviewer workflow and visual acceptance are pending.

The financial review toolbar uses the shared control height and aligns Tapis with the search and sort inputs. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47520178424) passed PostgreSQL, build and desktop/mobile Chromium at `39e26392b43024cc9f46c544de2e99745e4163d6`.

[PR #153](https://github.com/muhdmuizz/sistem-abm/pull/153) merged the aligned review filter controls at `d425b58ee23c4768f5356d1576cf76a7d718c077`. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47520178424) passed PostgreSQL, build and desktop/mobile Chromium.

## Open-Fasa thread correction

Allow authorised discussion once a Bidaan has been submitted, including while Fasa is open. Formal return and finalisation continue to require closure. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47522090205) verified that Penyelia can create a thread while a formal return is rejected in the same open Fasa at `bd0eb1c4d25bce189f949a4fb3e9b33d1f3c08f5`. No migration.

[PR #155](https://github.com/muhdmuizz/sistem-abm/pull/155) merged into `dev` at `9b35c27e6e82611e5530f5401a737d8f34fda290`. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47522090205) passed PostgreSQL, build, and Chromium. Authorised reviewers can start a thread on a submitted Bidaan while Fasa is open. No migration.

Windows sync and compiled-view cache clearing for both fixes were owner-confirmed at `ae6c209`. Local visual and workflow acceptance remain pending.

The Semakan workspace presents discussion actions as **Ulasan/ Kuiri**. The composer appears before the discussion list, identifies its anchor, and labels the message field. The discussion panel adds a visible close control and separates replies from status actions. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47535926863) passed PostgreSQL, build and desktop/mobile Chromium at `15292c99cc2f218bf6f102e242cec510be0eee7a`. Windows sync was owner-confirmed at `1b54e05`.

[PR #158](https://github.com/muhdmuizz/sistem-abm/pull/158) merged the **Ulasan/ Kuiri** presentation at `8a85a8e732917552a183fb84d32ef1f9f5db327d`. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47535926863) passed PostgreSQL, build and desktop/mobile Chromium. Windows sync and compiled-view cache clearing were owner-confirmed at `1b54e05`. Local visual acceptance remains pending. No migration.

The close/reopen form now supplies its action independently of the disabled submit button. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47596012912) passed PostgreSQL, build and Chromium at `85a6945a37ec6f5e7778239eb21c147af5dbdfe5`, including browser verification of the actual close POST at both widths. Windows sync and compiled-view cache clearing for the status action repair were owner-confirmed at `73869ce`. No migration.

[PR #161](https://github.com/muhdmuizz/sistem-abm/pull/161) merged the Ulasan/ Kuiri status action repair into `dev` at `8bbe2ac992afb8cc476fe62232666cc9826207e1`. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47596012912) passed PostgreSQL, build and desktop/mobile Chromium. Windows sync and compiled-view cache clearing for the status action repair were owner-confirmed at `73869ce`. No migration.

Finalisation now requires all Ulasan/ Kuiri for the Bidaan to be closed, including discussions from earlier submissions. The check applies to individual decisions, bulk preview, and bulk confirmation. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47597177593) passed PostgreSQL, build and Chromium at `4f65fd7b5fb3c5bce27d438f1380fcefbb6350bb`. Windows sync is pending. No migration.

[PR #163](https://github.com/muhdmuizz/sistem-abm/pull/163) merged the open Ulasan/ Kuiri finalisation guard at `912f3275bbe755a6e93b98fd5f8be3e40d51c2ca`. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47597177593) passed PostgreSQL, build and Chromium. Windows sync and compiled-view cache clearing for the finalisation guard were owner-confirmed at `bc73d5a`. No migration.

Butiran Anggaran now lists the OS summary as #, OS, Bidaan (RM), and Tindakan. Ulasan/ Kuiri uses the AD-013 §10.2 conversation layout with distinct message entries and chronological status events. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47598399034) passed PostgreSQL, build and Chromium at `bb6d6cdec9d1c66be9ee55ad88893fb10885f11a`. Windows sync is pending.

[PR #165](https://github.com/muhdmuizz/sistem-abm/pull/165) merged the Butiran Anggaran summary and Ulasan/ Kuiri timeline at `abac9b2caef39d8e089dec55bc39ea2e0f51b582`. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47598399034) passed PostgreSQL, build and Chromium. Windows sync and local visual acceptance are pending. No migration.

The review entry page presents an authorised Senarai Bidaan with the approved five columns and totals from the latest submitted snapshot. Status Ulasan/ Kuiri distinguishes no discussion, open and all closed. The bulk action shows the selection count and is disabled with an empty selection. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47606860200) passed PostgreSQL, build and desktop/mobile Chromium at `3b51b5b553343cbc0d352a0eeb555322251d4aa4`. Windows sync and local visual acceptance are pending.

[PR #167](https://github.com/muhdmuizz/sistem-abm/pull/167) merged the approved Senarai Bidaan layout at `cedb816708a33af9f1b145574f79775390c71b3f`. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47606860200) passed PostgreSQL, build and desktop/mobile Chromium. Windows sync and local visual acceptance are pending. No migration.

The approved review workspace preview is implemented with a shared Bidaan header, Butiran Anggaran and Ulasan/ Kuiri tabs, highlighted inline OS detail, a discussion list beside the conversation, and reasoned finalisation controls below the workspace. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47609108667) passed PostgreSQL, build, and desktop/mobile Chromium at `045494bedcf44f91215174a7b6c4984df4274bf6`. Browser coverage verifies the conversation layout and return to the selected OS. Windows sync and local visual acceptance are pending. No migration.

[PR #169](https://github.com/muhdmuizz/sistem-abm/pull/169) merged the approved Semakan Bidaan workspace at `c25fe234b8289b33f631d364fa1d6e727dd57321`. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47609108667) passed PostgreSQL, build and desktop/mobile Chromium. Windows sync and local visual acceptance are pending. No migration.

Ulasan/ Kuiri connects consecutive messages, displays close/reopen events off the connector, and separates author and role from timestamp and version in the message header. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47610404852) passed PostgreSQL, build, and desktop/mobile Chromium at `9d2487a99a9896e77501cd66e7de1a636fc58a7b`. Windows sync and local visual acceptance are pending. No migration.

[PR #171](https://github.com/muhdmuizz/sistem-abm/pull/171) merged the Ulasan/ Kuiri conversation connector and message header refinement at `021e75c4fa6f8918a66a50f8592ebeab67ca3feb`. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47610404852) passed PostgreSQL, build, and desktop/mobile Chromium. Windows sync and local visual acceptance are pending. No migration.
