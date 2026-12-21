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

## 21 December Windows UAT and JDS refinement

Signed-in Windows UAT at port 8001 on the earlier PR #292 head 58d3dcb opened 24 OS references, ten alternative source views and four managed OS21000 entry points. The PTJ, Aktiviti Kewangan and Tempat Bertugas edit forms opened. No reference or rate was written through the browser. Previous targeted check on that head: 91 tests and 1,432 assertions on isolated PostgreSQL; this is not the revised head's result.

The follow-up applies JDS-16–19 and the JDS search/table-action guidance. It anchors paired editable/locked labels and values, aligns numbers, gives the reason a single section width, and adds a magnifier and accessible edit icons. Canonical source values and financial rules remain unchanged; human-readable mode names and exact RM display are presentation only. The browser regression now checks the aligned edges and 8 CSS px gaps at 1440 and 390 CSS px. Fresh GitHub CI and Windows browser acceptance remain separate gates.

Muizz reported that Superadmin could not modify the rates. Windows UAT confirmed that the original OS21000 reference view is read-only and selecting a Kitaran reveals the existing authorised editor for mapped rows. Gred C without an approved mapping and non-OS21000 source views remain read-only. The UI now distinguishes these cases; no role or rate-publication privilege was widened. Editable effective rates outside OS21000 require the separately documented consumer/snapshot work; do not use catalogue edits to overwrite historical rates.

- Revised browser fixture measurements: at 1440 and 390 CSS px, PTJ, Aktiviti Kewangan and Tempat Bertugas had zero left-edge offset between comparable labels and controls/values, an 8 CSS px label gap, full-width reason and zero page overflow. The source search and end-aligned money column rendered without overflow at both widths. The PTJ edit action measured 40 by 40 CSS px desktop and 44 by 44 mobile; its tooltip appeared on keyboard focus.

### Reference-table column alignment follow-up

Tindakan now uses a common leading edge for headings and controls on the reference lists, including the OS21000 rates list. The OS action grid retains its existing slots so missing actions do not move another action. Text and codes keep their leading edge and exact identities; counts and amounts use their trailing edge. Mobile action labels sit above their controls. This is presentation only; no rates, schema, permissions or data changed. Rendered Chromium checks on OS, PTJ and Tempat Bertugas passed at 1440 and 390 CSS px, and the isolated fixture test passed (1 test, 18 assertions).

### Reference-list filters and icon actions

PTJ filters by Kategori and Daerah; Tempat Bertugas filters by Jenis and PTJ. Choices come from the existing references and can be combined with search. Filters are allowlisted server-side, are kept across pagination and edit-return navigation, and recover from an out-of-range page. Reference row actions use the eye for viewing, pencil for editing, and an accessible overflow button for secondary actions; the destructive menu item retains a text label. Current authority and rate workflows are unchanged. Isolated reference tests passed (10 tests, 218 assertions). Chromium confirmed filters, icon controls, keyboard tooltips and aligned columns on the reference fixtures at 1440 and 390 CSS px.
