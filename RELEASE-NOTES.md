Connect the WordPress stay form to the live booking-creation endpoint, without creating a live booking during implementation.

- Adds guest details, local review, unchecked consent and an explicit Submit booking request button after a valid service quote.
- Rechecks live availability/price before creation. Changed prices require renewed review; closed stays refresh the calendar.
- Uses stable submission keys, blocks simultaneous/repeated submissions and freezes retries after uncertain creation outcomes.
- Sends validated stay data through the existing WordPress stay/create route to the configured CreateStay.php endpoint; derives searchDays from dates. Shows the returned request reference without implying approval/payment.
- No payment collection, automatic creation or automatic retry. Preview guest data is not persisted in browser storage.

Validation: guest/detail/review UI checked with fictional preview data then cleared; Submit was never clicked. Creation was exercised only with mocked API responses. No live booking created or live service files/settings changed. End-to-end live creation remains unverified by design.
