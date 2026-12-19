Connect custom WordPress stay forms to live availability and prices.

- Adds POST stay/quote and ShadesBooking.stayQuote(), calling the existing live GetDynamicStayPrice.php API with anonymous guest placeholders only.
- Adds a read-only stay widget via <div data-shades-stay></div>: glamping, chalet, villa, dates and guest count. No booking submission button or identity fields.
- Refreshes after selection changes, clears outdated quotes and ignores stale responses. Displays service price, VAT, municipality fee and total, with no demo fallback.
- Validates stay quote durations up to14 nights, guest counts, fee fields and rounded totals. No quote caching or submission locks.

Verified in Local WordPress against live for 24–25 December 2026, two guests: glamping SAR1350, chalet SAR2300, villa SAR5150, all Available. Guest/date refresh also verified. No booking submitted; live service unchanged.

Validation: 113 connector checks, updater and JavaScript transport/calendar tests, new stay controller refresh/stale/failure/no-submission checks, PHP/JS syntax and package build.
