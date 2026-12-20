# Batch 139 ΓÇö Browse existing OS reference sources

Baseline: GitHub `dev` at `6d2a409bf201fa27df328c1c682920c628da802c` ([PR #291](https://github.com/muhdmuizz/sistem-abm/pull/291)). On 21 December Muizz requested functional OS reference management first, then editable organisational reference pages.

This first OS slice gives Superadmin access to the committed sources for canonical OS that did not have a row action. Exact identity pairs prevent mixing different OS variants. The catalogue opens existing versioned OS21000 rate management unchanged, and otherwise opens the approved source table or reference note. The app does not invent rate values for manual modes, treat empty as zero, activate POL/AMal, or interpret an unrecognised custom OS as one of the seeded types. Source paths are an allowlist, not supplied by URL or user.

The new source viewer does not itself publish a price. Extending effective rate edits beyond OS21000 requires cycle-specific versioning and impact checks for each calculation consumer, including submitted/history protection. Separate this from ordinary OS metadata changes and organisational CRUD. No change to rates, financial calculations, permissions, exports, database contents or runtime deployments. Proposed organisational work keeps stable IDs and dependencies; do not cascade-delete referenced records or silently reassign a workplace.

Verification: PR/CI pending; Windows remains on the accepted Batch 138 review build.

## Organisational review and first editing slice

- **PTJ:** Superadmin can correct the displayed name. Kod PTJ, Kategori and Daerah remain protected because they feed access, scope or payroll selection.
- **Aktiviti Kewangan:** Superadmin can edit the display name and abbreviation. An additive migration preserves the original canonical name and abbreviation separately. Calculation, Fotostat pairing, payroll routing and seeders use the canonical identity; a display rename does not remap codes or bids. On fresh test fixtures without canonical values, existing names still work until the first admin label edit establishes their canonical identity.
- **Tempat Bertugas:** Superadmin can update the display name. Changing the parent PTJ or workplace type requires an explicit reassignment workflow; existing access and financial records stay linked to the original ID.
- All three use an audited reason, server-side role checks, and stale-form protection. Separate canonical PTJ/workplace names keep approved seed reimports from undoing a display correction or creating a duplicate workplace. Structural scope and IDs stay unchanged. No deletion or new rate publication path is introduced in this slice. A stable activity key and impact-checked organisational reassignment are prerequisites for full structural editing.

### Rate publication dependency review

Only OS21000 has an audited preview/publish workflow by Kitaran. Its selected publication is stored on each submission; the catalogue resolves the submitted revision separately from live draft rates. The same control is not yet present for other prescribed rates.

| Consumer group | Current source and constraint |
| --- | --- |
| OS11000, OS12000, OS14000 and parts of OS15000 | Shared grade/median or REF-08 sources. One edit can affect several calculations; publish with a shared source revision and reconcile payroll separately. OS13000 uses entered monthly contributions. |
| OS22000, OS25000, OS26000, OS27000, OS28000, OS29000 Umum/MySTEP, OS42000 TASKA | Static category/price sources with different calculation keys; some include manual modes or dated fuel planning. Do not turn category labels or no-rate values into publishable money. |
| OS15000 Medical, OS23000, OS24000, Meter, Pakej, Touch ΓÇÖn Go, SBK | Existing sources include category and input rules without a general centrally published price. Preserve the existing manual/conditional behavior. |

For a narrow next publication pilot, MySTEP uses a four-row qualification reference shared across its three mapped variants. **Blocker:** both the unified `MystepController` and generic `KatalogDefinisiAnggaran` currently construct `DefinisiMystep` without a rate revision, and `HantarBidaan` pins only OS21000. Publishing new MySTEP rates now would make the unified summary and other reads liable to recompute from a new rate after submission. Before adding publish, use one version resolver for editor, completeness, summary, submission and relevant output; bind the submitted revision or legacy fallback, preview old/new draft totals and test concurrent submission/publication, historical snapshots, rates and audit.

**Verification gate:** run both additive migrations on isolated PostgreSQL before any UAT promotion. Test label corrections, permissions, approved source reimports, and the desktop/mobile fixture flow. The existing Windows UAT checkout and database are not part of this operation.
