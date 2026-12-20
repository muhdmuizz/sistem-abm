# Batch 133: Programme-linked Sewaan Umum alignment

Baseline: GitHub dev `57b21df` (Batch 132). On Windows UAT port 8001 the owner’s programme-linked sample showed the inherited Tempat Bertugas and Nama Program/ Aktiviti/ Tujuan text above and left of equivalent control text. The Guna Tarikh Program action also needed clearer spacing below the date inputs.

Scope: OS24000 Sewaan Umum only. Retain read-only inherited fields, distinct manual Tujuan entry and programme selection, and explicit copying of both dates. Keep pricing, validation, saved data, and programme inheritance unchanged. Align the content in its column, not to the viewport (JDS-16/18); check both content origins and control tops in rendered desktop and narrow layouts (JDS-19). This includes placing the optional programme chooser below manual Tujuan instead of above it.

Verification: The browser scenario compares inherited text insets to editable peer controls, checks field top edges and action placement, and exercises both manual entry and selection. GitHub CI and owner UAT of this change are pending. Port 8001 remains on Batch 132 until promotion.

The initial [CI run](https://github.com/muhdmuizz/sistem-abm/actions/runs/50621408147) passed 636 PHP tests (8,622 assertions) but measured a 4 CSS px left offset from the compact read-only cell padding. Programme-linked value cells now use the same cell inset as editable peers; corrected browser verification is pending.

## Owner-approved business follow-up (20 December 2026)

Programme-linked Sewaan Umum now starts immediately as **Tidak Berkontrak** in both entry paths and cannot switch to **Berkontrak**. Valid programme dates default into blank date pairs and remain editable. The explicit Guna Tarikh Program button is no longer needed. Existing linked contracts are kept read-only for review, and existing amounts and associations are not changed. Only standalone rentals can be Berkontrak. This is a separate commit in the same open PR; no unrelated OS change, data migration or deployment. CI and revised Windows UAT are pending.
