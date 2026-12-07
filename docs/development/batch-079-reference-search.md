# Batch 079 — Superadmin reference search

Baseline `98235be0a06f21186e1252128f9132f200d30e77`. The owner requested review of Superadmin pages and filters. Existing users, PTJ permission management and Kitaran lists already provide searches; the four read-only reference lists lacked search despite paginating up to hundreds of records. This slice adds search and reset to those lists using existing displayed reference fields and the linked PTJ for workplaces. It retains Superadmin authorisation, read-only behaviour and query-preserving pagination. AD-013 §§03, 06, 11–12 and the pinned JDS/JES 1.2.0 apply; no financial, role, reference or schema rules change.

Implementation and verification are in progress. Further Superadmin pages and filter needs require task-specific review; do not add speculative controls. Visual and owner UAT acceptance remain pending.
