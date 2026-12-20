# Rumusan Anggaran — approved rollout

[UAT-011-02 decisions, 20 December 2026](https://github.com/muhdmuizz/sistem-abm/issues/237). Existing MySTEP, Gaji & Emolumen and JIK Pakaian Seragam views are retained. POL and AMal remain reference-only.

The overview summary is read-only and uses the same scoped, complete source amounts as the underlying editor. Incomplete entries are reported separately and are not zeros. Keep record editing and Log Tindakan separate. No financial formula, role, Excel, audit, submission or database changes.

- Sewaan, Fotostat/Riso and Bacaan Meter follow the Batch 138 grouping. Each financial estimate retains independent subtotals and totals.
- Utilities show Jenis Bil with Pukal/Bukan Pukal where applicable. Bekalan/Kerja uses its existing category and distinguishes Pukal/Bukan Pukal when present. OS15000 groups by Jenis Faedah/Rawatan without names; TASKA uses Tempat Bertugas.
- Perjalanan Sara Hidup shows Kategori Tuntutan; Pertukaran groups by claim type, while OS22000 separates Pertukaran/Penempatan from Pengangkutan Barang. No combining unlike quantities.
- Umum uses Jenis Perkhidmatan with standalone entries separated, and Pakej uses Komponen Pakej. Totals reconcile to the actual component amounts without dividing parent totals.
- The 21 December UAT refinement removes generic Bil. Butiran columns. Show group labels, subtotals and the overall RM total; keep specific component counts and incomplete-record notices.
- OS14000 displays Bil. Pegawai, Bil. Jam and Jumlah Anggaran (RM) from the existing complete scoped amounts. Bil. Pegawai uses distinct saved names within each Tempat Bertugas, because the editor does not store a staff ID. Bil. Jam uses the same annual hours inputs as the existing calculation. No names shown.
- The single MySTEP card is listed with OS29000 in Bida Peruntukan (before OS42000 if no other OS29000 card is present). The card exposes the standard activation and deactivation controls for each mapped category, with Pintasan Superadmin only when a bypass reason is required. It keeps the same forms, authorization, workspace, and financial codes.

- JDS-16/17/19: Bida Peruntukan catalogue helper-to-action spacing uses the existing 16 px card gap without extra anchor spacing or bottom-pinning. Phase status and period use an 8 px inline gap and wrap the date pair together when space is limited. The Windows 80% zoom baseline showed more visible space on MySTEP than Pakej, and a forced phase-date line break. CI checks rendered geometry at 1440, 390, and 320 CSS px.

**Verification:** pending on the rollout head. Document actual CI and separate signed-in UAT results before any merge decision. Cloud, Windows and production remain separate.
