# Batch 209 — Stable Senarai Pengguna columns

Owner reported column movement when expanding Peranan & Skop in Pengguna & Peranan. Baseline merged Batch 208 dev `5d42987b83cc4ebe30d0d619a57bdb0a5d266812`. Scope is the user directory, with the native disclosure initially collapsed and a reserved desktop column from first render. Keep the existing mobile cards, natural wrapping and contained scrolling. Follow pinned JDS-16–19, JES FE-08/09/14 and AD-013 §06. No schema, role or data changes.

On isolated PostgreSQL 18 and Chromium, the cloned Batch 208 layout widened the scope column from 201.58px to 775.17px when a synthetic user with long assignments expanded at 1440px. The regression uses the Superadmin list route with three synthetic accounts, multiple assignments and a long unbroken scope value. It compares the horizontal position and width of all five headers and every body cell before and after four keyboard/pointer disclosure transitions at 320, 390, 430, 740, 768, 1024 and 1440 CSS px. It also verifies wrapping, contained scrolling and absence of document overflow.

Isolated route checks passed 34 tests and 365 assertions. All 28 disclosure transitions passed the geometry check. The Vite build passed. The PR records the exact review head and full CI. Signed-in Windows localhost:8000 installation and acceptance are pending.
