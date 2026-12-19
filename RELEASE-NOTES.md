Support the existing live Shades price API without changing the live service.

- Accepts the existing live quote response, which omits a currency field; normalizes Shades prices to SAR while validating totals and explicit currencies.
- Retains fresh service-backed quotes with no demo fallback, no quote caching and no booking creation.
- Installed connector verified with anonymous category-only quote requests: staging SAR 0 and live SAR 250 for one adult male on 24 December 2026. The saved WordPress destination stays staging.
- No live service files, settings or reservations were changed. This verifies the tested quote selection; it does not establish all live guest categories or booking paths.

Validation: 82 connector checks, 14 updater checks, JavaScript transport/calendar checks, 11 service calculator checks and form pricing adapter checks. WordPress form review visibly shows service rates.
