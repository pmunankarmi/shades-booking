Visit prices can now come from the selected booking service.

- Adds `ShadesBooking.quote()` and `POST visit/quote`, using the service's GetDynamicVisitPrice.php endpoint.
- Sends guest categories only; no guest identity or contact information is needed for quotes.
- Accepts configured zero prices and validates currency, totals and numeric fields.
- Fetches fresh prices without demo fallback, price caching or booking creation.
- Requires a compatible read-only service endpoint. Verified on the user's staging copy; live service compatibility is not established and the live service was not changed.

Validation: 81 connector checks, 14 updater checks, transport/calendar checks, and staging quote verification. The local custom form displays service prices and rechecks after guest details and before submission.
