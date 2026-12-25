# OS15000 — Bayaran Perubatan reference

**Status:** Confirmed by user on 12 November 2026.  
**Aktiviti Kewangan:** Pengurusan Pentadbiran Negeri (PPN)  
**Kod Aktiviti:** `010804`  
**Kod Objek:** `15000`  
**Butiran Perbelanjaan:** Bayaran Perubatan

## Jenis Kemudahan Perubatan — Kategori1

**User-confirmed classification:** Each of the following nine Jenis Kemudahan Perubatan is a selectable **Kategori1** under the distinct Anggaran (OS) **OS15000 — Bayaran Perubatan**. The nine labels remain exactly as supplied, in the original order; no Kategori2 or Kategori3 values have been supplied.

**Machine-readable reference:** [OS15000-bayaran-perubatan-kategori.csv](OS15000-bayaran-perubatan-kategori.csv). Kadar mode: `USER_INPUT_KADAR` for all nine Kategori1 values.



| No. | Kategori1 — Jenis Kemudahan Perubatan |
| ---: | --- |
| 1 | Pembekalan Ubat |
| 2 | Pembekalan Alat |
| 3 | Perkhidmatan Perubatan |
| 4 | Rawatan Penyakit Buah Pinggang |
| 5 | Rawatan Kemandulan |
| 6 | Rawatan Kepakaran |
| 7 | Rawatan di Institut Jantung Negara (IJN) Sdn. Bhd. |
| 8 | Rawatan Kecemasan |
| 9 | Rawatan di Luar Negeri |

## Kadar

- **Kadar is entered by the user** for every Jenis Bayaran Perubatan category.
- No predetermined rate or rate lookup is provided for these categories.
- Historical source collection supplied no further calculation requirements. The later [applicability and 18 November formula/duration approval](OS15000-bayaran-perubatan-27-column-applicability.md) supersedes the earlier formula gap. No additional eligibility, cap, quantity-unit or rounding policy is inferred.
- This record captures a user-approved reference and input rule. It does **not** independently add an extra free-text description requirement for these nine categories. The earlier OS15000 rule requiring a description and Kadar for **Kemudahan without a prescribed Kadar** is documented separately in `OS15000-jawatan-gred-and-unspecified-kadar-rules.md`; do not silently conflate the two reference components.

## Status and boundaries

This completes collection of the **Bayaran Perubatan** reference currently supplied. The other OS15000 reference component (**Faedah-faedah Kewangan Yang Lain**) is separately committed.

**Documentation only:** No changes to Architecture Decisions, Laravel application, database, financial calculations or deployed features are implied by this document.


## Subsequent owner approval — 18 November 2026

All nine categories use **Bil. Unit × manual Kadar × Kekerapan × manually entered Bilangan Bulan**. Kidney-treatment contract duration uses the existing inclusive years/months/days convention and never determines months or amount. Existing Kitaran-year date limits and inactive dates for the other eight categories remain. No category/rate CSV changes. See [approved calculation/duration checkpoint](OS15000-bayaran-perubatan-27-column-applicability.md) and [Batch 045](../development/batch-045-medical-spreadsheet.md).


## Batch 045 implementation checkpoint — 18 November 2026

Bayaran Perubatan source editor merged in [PR #99](https://github.com/muhdmuizz/sistem-abm/pull/99) at `21fe6d34cdbbd7e95d491979530398b258c6df34`: nine categories, exact quantity × manual rate × frequency × manual months, shared personnel selectors, and kidney-only Kitaran-year contract dates/inclusive calendar years/months/days. Dates never determine months or amount; PPN/010804 and separate Faedah identity retained. Verified `e203d8fe8fab2092608823ce62c6ff70ef4acbe2`: 562 tests / 6,297 assertions plus build/exact-money/full Chromium. No migration/seed or reference/rate CSV changes; local sync/financial/device acceptance pending. Programme inheritance and official financial outputs/totals/completeness/submission remain separate; AD-008 stays Draft and Steps 02/03 in progress. Evidence and limits: [Batch 045](../development/batch-045-medical-spreadsheet.md).

## Owner-approved grid refinement — 20 December 2026

Bayaran Perubatan’s main grid does not ask for or show contract dates or duration. Saved kidney-treatment dates remain visible in the separate, read-only Butiran Kontrak (Rujukan) section and are preserved on same-category edits. Bilangan Bulan remains manual. Formula, categories, rates, source validation and existing category-change rules are unchanged. The separate Faedah-faedah Kewangan Yang Lain editor is unaffected.

## Subsequent owner decision — 25 December 2026 (D01 / UAT-G003)

The separate Butiran Kontrak (Rujukan) section also serves no annual budgeting calculation purpose and is removed from the budgeting interface. The earlier visible-reference requirement is superseded only for OS15000 Bayaran Perubatan. Retain the four-factor formula with manually planned Bilangan Bulan, exact calculations, all approved categories and rates, and previously saved valid dates on same-category edits, including legacy source and sealed snapshots. No migration or historical data rewrite. Existing date-dependent calculations for other OS and the separate Faedah-faedah Kewangan Yang Lain editor are unchanged.
