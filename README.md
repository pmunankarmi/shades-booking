# Shades Booking Connector

WordPress plugin for submitting custom visit/stay forms to the selected Shades booking service. Plugin updates are delivered through GitHub releases and the native WordPress Plugins screen.

## Install and configure

Download `shades-booking-connector.zip` from [Releases](https://github.com/pmunankarmi/shades-booking/releases), upload it in WordPress, and activate it. Open **Settings → Shades Booking** to enable bookings, choose Local/Staging/Live and edit the service base URL.

- Staging: `https://service.shades.orionstaging.dev/api/`
- Live: `https://service.shadesbeach.com/`

The plugin appends the request endpoint path. Example: `Bookings/Requests/CreateVisit.php`. See [form integration and settings](shades-booking-connector/README.md) and the [example HTML form](shades-booking-connector/example-visit-form.html).

## Calendar availability

The plugin provides `ShadesVisitCalendar` and a batched `visit/calendar` route. The calendar reads the selected service for each displayed date and current guest count, refreshes on count/month changes, and never enables dates before verification. See the [calendar integration](shades-booking-connector/README.md#service-backed-visit-calendar).

## Update from WordPress Admin

When a newer stable release is published, use **Plugins → Update now**. Use **Settings → Shades Booking → Check for plugin updates** for a manual refresh. No GitHub token is needed for this public repository.

## Development

```sh
php tests/connector-test.php
php tests/updater-test.php
node tests/connector-js-test.cjs
node tests/calendar-test.cjs
node tests/stay-form-test.cjs
node tests/stay-calendar-test.cjs
node tests/stay-booking-test.cjs
python3 scripts/build-release.py
```

Tests use mocked remote services. They do not create external reservations. The ZIP contains only the plugin folder; development tests and tooling remain outside the installation package.

## Publish a release

1. Update the plugin header version and `Shades_Booking_Connector::VERSION` together.
2. Update `RELEASE-NOTES.md`, run the checks and commit.
3. Push the commit to `main`, create tag `vX.Y.Z` matching the plugin version and push that tag.
4. GitHub Actions validates the plugin, builds an installable ZIP and publishes the release and SHA256SUMS file. Installed WordPress sites can then update normally.

Do not replace a published ZIP with different bytes. Publish a new version instead.

## Scope

This repository contains the connector, example markup, tests and release tooling. Backend PHP/database code, customer data, WordPress credentials and local site configuration are not included. The local form-to-dashboard flow has been verified; staging availability, visit quotes and a test booking have been verified. A live adult visit quote was verified through the existing public quote API, without changing the live service.

License: GPL-2.0-or-later.

## Visit prices

`ShadesBooking.quote()` requests prices from the selected service with only gender/age categories. See [service visit quotes](shades-booking-connector/README.md#service-visit-quotes). The existing live service quote API has been verified for an adult visit selection; the connector supports its legacy response format without live backend changes. The configured WordPress destination remains staging.

## Stay booking form

Add `<div data-shades-stay></div>` to custom markup for glamping/chalet/villa availability, live quotes, guest details, review and explicit booking submission. No booking is sent on page load, availability/price checks or review. The final button rechecks live availability/price and uses the existing WordPress stay/create route, with duplicate/uncertainty protection.

See [stay integration](shades-booking-connector/README.md#stay-form-availability-quotes-and-booking-requests). The live creation endpoint is connected but was not called during implementation; submission behavior was tested with mocks only. No live stay booking was created.

## WordPress-only hotel requests (1.11.0)

Use theme 1.3.5 or newer. The hotel form saves a local Pending confirmation request in `wp_shades_hotel_requests` (using the site's actual prefix) and displays a separate H- reference. Find it under Shades Booking → Hotel Requests. The route is POST /wp-json/shades-booking/v1/stay/hotel-request, protected by the existing visitor cookie/token, request limits and a stable Idempotency-Key. Only guest names, primary email/phone, room, dates, terms timestamp and pending status are saved. No ID/passport data, live booking, hotel price quote, email or WhatsApp message is generated. Staff must contact the guest to confirm the room and price. Update this connector before the theme. No existing service receipts or destination settings are changed.
