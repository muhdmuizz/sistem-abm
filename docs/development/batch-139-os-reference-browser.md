# Batch 139 — Browse existing OS reference sources

Baseline: GitHub `dev` at `6d2a409bf201fa27df328c1c682920c628da802c` ([PR #291](https://github.com/muhdmuizz/sistem-abm/pull/291)). On 21 December Muizz requested functional OS reference management first, then editable organisational reference pages.

This first OS slice gives Superadmin access to the committed sources for canonical OS that did not have a row action. Exact identity pairs prevent mixing different OS variants. The catalogue opens existing versioned OS21000 rate management unchanged, and otherwise opens the approved source table or reference note. The app does not invent rate values for manual modes, treat empty as zero, activate POL/AMal, or interpret an unrecognised custom OS as one of the seeded types. Source paths are an allowlist, not supplied by URL or user.

The new source viewer does not itself publish a price. Extending effective rate edits beyond OS21000 requires cycle-specific versioning and impact checks for each calculation consumer, including submitted/history protection. Separate this from ordinary OS metadata changes and organisational CRUD. No change to rates, financial calculations, permissions, exports, database contents or runtime deployments. Proposed organisational work keeps stable IDs and dependencies; do not cascade-delete referenced records or silently reassign a workplace.

Verification: PR/CI pending; Windows remains on the accepted Batch 138 review build.

## Organisational review and first editing slice

- **PTJ:** Superadmin can correct the displayed name. Kod PTJ, Kategori and Daerah remain protected because they feed access, scope or payroll selection.
- **Aktiviti Kewangan:** Superadmin can edit the abbreviation without remapping codes, with the PPN safeguard enforced. Only custom, unused names can be changed; canonical names are currently referenced by calculation and activity-routing code.
- **Tempat Bertugas:** Superadmin can update the display name. Changing the parent PTJ or workplace type requires an explicit reassignment workflow; existing access and financial records stay linked to the original ID.
- All three use an audited reason, server-side role checks, and stale-form protection. No deletion or new rate publication path is introduced in this slice. A stable activity key and impact-checked organisational reassignment are prerequisites for full structural editing.
