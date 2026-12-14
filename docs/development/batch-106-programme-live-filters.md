# Batch 106 — Immediate programme list filtering

Baseline `4c0dbd313dde95fb994559ba2260174a3ef551f7`. The owner requested that the Program/ Aktiviti list respond directly to dropdown changes. AD-013, JDS 1.2.0 and JES 1.2.0 apply.

Sektor, Jenis and Kategori update the result count, table and pagination through the existing server-side filters. The dropdown retains focus and the URL retains the filters. PTJ selection opens the corresponding authorised Bidaan immediately so its workplace options and links reflect that PTJ. Set Semula remains available. Tapis is available if JavaScript cannot run. No schema, permissions or financial changes.

Implementation is on the feature branch. Technical verification, merge, UAT promotion and owner acceptance are pending.
