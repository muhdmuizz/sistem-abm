# Batch 113 — Auxiliary Superadmin controls

Owner direction applies across the application. Follow AD-013, JDS and JES 1.2.0 for action hierarchy and interaction. The verified dev and HEAD baseline is d67368257d86bb8fa5fdf095b0c4eeabbf14c284. Includes the unmerged Batch 112 working tree (last targeted run 17 tests, 597 assertions, owner acceptance pending). Preserve financial rules, authorisation, transaction checks and audit reasons.

## Review and implementation

- Bid and OS catalogues use secondary disclosures for exceptional activation, reactivation and deactivation. This covers grouped payroll and the photocopier pair. The confirmation page retains the affected scope and audit warning in its reason disclosure.
- Programme editing omits the reason when no exception is possible. Where only some OS require an override, the control follows the current selection including travel derived from programme type. Removing the last restricted choice clears and disables its reason. Without JavaScript the conditional disclosure remains available and server validation still applies.
- Standard grids, packages, grouped travel save and row deletion, item proposals, photocopier linking and paired deactivation share the reason component. The panel opens on validation and restores a rejected reason in the appropriate form. Standard save actions remain available. Server-side authorisation remains authoritative.
- Reopening a finalised bid stays in the existing Superadmin-only disclosure with an explicit label. Ordinary review and discussion actions are unchanged. Role simulation moved from the account header to Alat ujian under its existing sandbox guard. The active simulation indicator and exit remain visible.
- User administration, phase management and central permissions remain regular administration functions. Their mandatory reasons are independent of overrides. No new payroll bypass, role, session mode, data migration or audit exemption was introduced.

## Checks

The initial suite caught a Blade parsing error. A second run isolated a package fixture missing a required component. Both were corrected. The Vite build and whitespace check passed. Focused Chromium checks passed at 320, 390 and 1440 pixels for closed phases, restricted OS selection, deselection, expansion and reason errors. Screenshots were inspected for mobile and desktop. Full device testing, every possible permission combination, loading states and authenticated owner UAT remain pending. No remote CI, PR, merge, local synchronisation or deployment.

Final Cloud run on the working tree based on d67368257d86bb8fa5fdf095b0c4eeabbf14c284 passed 616 tests and 8,211 assertions against isolated sistem_abm_testing on PostgreSQL 18.4 with PHP 8.4.27. The full Chromium smoke script passed using system Chromium, local Playwright and generated fixture URLs adjusted to the loopback fixture server. The private port 3000 preview served the updated programme script.
