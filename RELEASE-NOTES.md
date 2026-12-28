# Booking Connector 1.11.1 — visitor session cache fix

Booking REST responses now explicitly prevent WordPress/LiteSpeed page caching. Visitor-session preparation uses a unique URL so an existing cached response without its visitor cookie cannot break availability and pricing.

A rejected/expired session refreshes once for availability, price and calendar reads, including membership price preview. Concurrent reads share a refreshed session. Booking, hotel request, account and membership actions are never automatically repeated. Signed visitor validation and existing service configuration remain unchanged.

Regression checks cover cache headers, route scoping, unique session URLs, parallel refresh, bounded retries and no mutation retries. All transport is stubbed; neither service was changed and no booking/application was submitted.

# Hotel requests saved in WordPress

Hotel requests now have their own WordPress table and **Shades Booking → Hotel Requests** admin page. The signed visitor route `POST /wp-json/shades-booking/v1/stay/hotel-request` stores a **Pending confirmation** request and returns a local `H-` reference. It never contacts the live or staging service.

Includes server-side room capacity, dates, guest names, primary contact and terms validation, request size/rate limits, and stable duplicate-request keys. No passport/ID numbers, service booking reference or price is saved. Admin access requires manage_options. No automatic email or external message is sent.

Update the connector to **1.11.0 first**, then the Shades Beach theme to **1.3.5**. The theme replaces hotel WhatsApp handoff with the local request receipt. Existing visit, chalet, villa, glamping, membership and service booking records continue to use their current configuration.

Validation includes 28 standalone validation checks, local WordPress database/REST/admin tests with rollback and an outbound-network guard, and mocked bilingual flow/client checks. No remote booking, account or membership application was submitted.
