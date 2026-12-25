# Batch 174 - Security Events filter alignment

Approved 26 Dec 2026 MYT after actual Batch 173 Windows UAT revealed the Set Semula label wrapping and the Paparan select occupying excessive width. Baseline merged dev 18bd404. Use the existing 16rem JDS filter width, keep desktop actions on one line and match control heights and spacing; use compact icon buttons on mobile. Preserve the native dropdown, live filter and submit fallback. No changes to security events, roles, financial data, schema, or alert delivery.

Regression: synthetic server-rendered empty/populated fixtures at seven CSS widths verify select action geometry, one-line desktop text, overflow, live filter and entry action. Full CI and actual Windows UAT visual acceptance required before closure. Cloud and production untouched.

Focused Windows review: 7 tests, 127 assertions passed; synthetic fixtures regenerated. Node syntax and diff checks passed. Browser geometry, complete regression and final visual acceptance pending CI.