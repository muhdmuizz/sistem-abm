# Official result readiness by OS

OS11000, OS12000 and OS13000 use the revision-linked payroll outputs. Every eligible non-payroll editor definition supplies exact amounts through the same server-side completeness and calculation services used by the editor. In the locked submission transaction, the system writes results against the source revision and verifies that they reconcile to the checked amount before the submission snapshot is taken.

- OS14000, OS15000, OS21000, OS22000, OS23000, OS24000, OS25000, OS26000, OS27000, OS28000 and OS42000 produce one result per complete source. OS26000 uses the selected Pukal or Bukan Pukal reference factors, retaining the existing rate and proposal restrictions.
- OS29000 uses one result per source for ordinary rows and one result per component for grouped Umum and Pakej. Grouped results carry the original component ID and preserve component order. Older single-component sources still produce one result.
- Excluded or unmapped variants, unavailable rates, unsupported grade references and incomplete source data remain subject to the existing catalogue and validation rules.

This covers submission totals and reviewer snapshots. The final Excel column mapping and unresolved reference decisions remain tracked in AD-008 and AD-010.
