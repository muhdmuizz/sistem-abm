# Batch 112 — Update pinned JPNT standards

- Baseline: `dev` at `d67368257d86bb8fa5fdf095b0c4eeabbf14c284`.
- Scope: update the JDS/JES references used by ABM development and remove the superseded instruction from the progress register. [AGENTS.md](../../AGENTS.md#pinned-jpnt-standards) is the active pin location. Batch 062 remains historical.
- Sources: JDS `cd2a6ab9cde03c7c0b12e8f10faa5979990fef08` and JES `d11d8c936ec0943aae1397900ab4a417552a70a5`, verified as the canonical repository heads on 19 December 2026. Pin those revisions, not moving branch names. AD-013 remains applicable.
- Verification: inspect the resulting GitHub diff and resolve both pinned references. No application source, schema, financial rules, permissions, runtime settings or deployment changes. This batch does not constitute UI, local or release acceptance. Runtime tests are not required for the pin-only change.
- Merge checkpoint: see the pull request for the actual merge commit. Local synchronisation has not been verified.
