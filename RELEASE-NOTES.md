Adds a dedicated Shades Booking admin menu and includes staging reports in the connector update.

- Moves connector settings out of Settings; adds Staging Reports under the same menu. Old admin bookmarks redirect to the new pages.
- Includes the supplied reports layout connected to existing staging employee endpoints, with administrator-only access and temporary encrypted staff sessions. No password is saved.
- Calculates membership expiry in WordPress using the existing service card rules. Labels unavailable payment methods, sale timestamps, renewal history and approval data.
- Preserves the reports session when an individual endpoint denies access; verifies invoice access during sign-in and displays persistent connection errors.
- Avoids duplicate reports when the standalone staging reports plugin is active. Reports always use staging, independently of the booking destination.

Validation: connector and updater tests, JavaScript booking/calendar tests, and reports mapping/expiry/session/privacy/rendering tests. Local WordPress menu, redirects, connection refresh, test invoices and calculated membership expiry were verified. No live booking or live service changes were made.
