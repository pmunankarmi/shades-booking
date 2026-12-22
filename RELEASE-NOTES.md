# 1.8.0

- Add a dedicated WordPress booking-records database table and administrator page under Shades Booking.
- Store accepted connector receipts without full guest identity payloads. Keep service references separate by destination and prevent duplicates on replays.
- Retain matching validated quote totals as receipt metadata; never substitute cached/demo prices.
- Add local-only recording of verified historical references. Approval/payment status remains in the service dashboard.
- Preserve the 1.7.1 staging price validation and supported period fixes.

Validated with 135 connector checks, existing JS/updater/report checks, and 13 real local database checks with test rows rolled back. No live service requests or new test bookings were submitted for this release.
