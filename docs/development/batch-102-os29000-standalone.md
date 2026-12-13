# Batch 102 — OS29000 Umum standalone services

[Issue #237](https://github.com/muhdmuizz/sistem-abm/issues/237), UAT-009-02. Baseline `dbde1cd509ba41ab219c14ee84f4c0266e38775f`. JDS 1.2.0, JES 1.2.0 and AD-013 apply.

The existing OS29000 Umum editor links to **Butiran Bebas** for Lain-lain, Percetakan, Percetakan (Banner), Percetakan (Sijil), Dobi and Bayaran Yuran. These use ordinary Anggaran rows, require Tujuan/ Perincian and do not expose programme date fields. Dobi is excluded from new programme selections and linked rows. The other five standalone services remain available to programmes. The remaining eight services require a programme for new entries. Historical flat and grouped sources retain their saved inputs, rate references and calculation path. No schema, rate or mapping changes.

Implementation is complete on the feature branch. Technical verification and merge are pending. Local owner UAT and release acceptance are pending. The existing UAT checkpoint is `60003c9`.
