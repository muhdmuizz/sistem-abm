# Batch 201 — registration status filter

Issue #365. Pengguna & Peranan > Permohonan Pendaftaran uses the existing shared automatic native GET enhancement. Status changes apply immediately; Set Semula remains available; Tapis is a progressive fallback without JavaScript. Explicit empty status preserves Semua Status, default remains Menunggu. No new JS logic, migration, or permission changes. Regression verifies server filtering, seven widths, automatic GET navigation and no-JS fallback.
