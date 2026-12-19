# Batch 124 — OS21000 public transport labels

The owner asked for consistent punctuation during Batch 123 UAT. Put the mode in parentheses after **Tambang Pengangkutan Awam** for Kereta Api, Bas/ Teksi, Kapal/ Bot and Kapal Terbang. The shared display map supplies the four OS21000 variants and review screens. See the [approved terms](../references/OS21000-perjalanan-sara-hidup-variants-and-kategori.md#os21000-display-terminology).

The local baseline is `80d0da3b78cc487e159fdfbb62641aeef5c52dae`. This change requires no data migration or asset rebuild.

The tested implementation is `d8871f3ead0fbe7529f7bc78b16949cc328330c8`. Isolated PostgreSQL verification passed four focused tests and 83 assertions across the OS21000 variants. Chromium at 390 and 1440 pixels passed label and selection-key checks across all four variants, including Pertukaran read-only display. PHP syntax and Git diff checks passed.

CI, merge, UAT promotion and signed-in owner acceptance are pending.
