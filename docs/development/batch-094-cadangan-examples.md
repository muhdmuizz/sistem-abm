# Batch 094 — Contextual item proposal examples

Baseline `cf41e8f823ae9184a93202512307c17d8650d8e8`. Issue #237 findings UAT-007A-01 and UAT-007A-02 apply to the shared Cadangan Item Baharu form. Examples come from the selected category's base catalogue. The form shows up to two item names and the distinct reference units when the OS exposes a Unit field. Changing the category updates field descriptions and preserves user input.

AD-013 and pinned JDS/JES 1.2.0 apply. No migration. Tests cover OS26000 category examples and preservation of empty and edited fields in Chromium. CI and owner acceptance pending.
