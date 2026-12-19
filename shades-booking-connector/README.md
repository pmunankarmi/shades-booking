# Shades Booking Connector 1.5.0

Connects an existing custom WordPress form to the Shades reservation service. Supports visit/stay availability and creation. The service saves requests in its existing dashboard and handles its receipt email. A reference means request received, not approved or paid.

## Install

1. Upload `shades-booking-connector.zip` using Plugins → Add New → Upload Plugin, then activate.
2. Open Settings → Shades Booking. Confirm the HTTPS service URL, enable requests, and save. Enabling the connection sends actual reservations to that service.
3. Add the attributes and fields shown in `example-visit-form.html` to your custom form. The plugin supplies no theme styling and changes no editors, widgets, ACF settings or translations.
4. Configure your cache/CDN to bypass `/wp-json/shades-booking/v1/*`. Use HTTPS and the same WordPress origin for the form and plugin routes. Content Security Policy must allow same-origin scripts and fetch requests.
5. Test against a Shades-approved staging service before enabling production submissions. This package has been tested through WordPress in the Local app to the local Shades service. The live service has not been tested.

## Booking destination and service URL

Open **Settings → Shades Booking**. Choose a destination, edit **Service base URL** if needed, enable requests, then save. The page shows the complete visit POST endpoint. Enter only the base URL, not the endpoint path.

| Destination | Default base URL |
| --- | --- |
| Local | `http://127.0.0.1:8088/ShadesBeach_Private/` |
| Staging | `https://service.shades.orionstaging.dev/api/` |
| Live | `https://service.shadesbeach.com/` |

The connector appends `Bookings/Requests/CreateVisit.php` or the corresponding availability/stay endpoint. Staging and Live require HTTPS. Changing destinations keeps duplicate-protection results separate, so a local/staging reference cannot be returned for a live submission. Confirm that each service uses the archived endpoint contract before accepting reservations.

Local is offered only when `WP_ENVIRONMENT_TYPE` is `local` and `SHADES_BOOKING_LOCAL_TEST` is defined as `true` before WordPress loads. This permits the exact loopback destination through WordPress HTTP validation. An administrator may explicitly select Staging or Live even on this development site. Hosts with outbound request restrictions must allow the selected service.

## Updates from WordPress Admin

Published stable releases come from https://github.com/pmunankarmi/shades-booking. Use **Plugins → Installed Plugins → Update now**, or **Settings → Shades Booking → Check for plugin updates** to refresh the update check. The repository is public; no GitHub token is stored in WordPress.

The updater accepts only a stable semantic version, a ZIP named `shades-booking-connector.zip` from this repository's release assets, and a matching SHA-256 digest supplied by GitHub. Drafts, prereleases, GitHub source archives, missing digests, and foreign download URLs are ignored. Network errors do not interrupt bookings. Updates preserve the plugin option and WordPress page content.

Your server must allow `api.github.com`, `github.com`, and GitHub's release asset CDN. Normal booking submissions still go through the chosen Shades service. Publishing a new release makes it available to installed sites; it does not force an immediate installation.

## Existing custom form

Add `data-shades-booking="visit"` and `method="post"` to the `<form>` element. Include `data-shades-result` on a message container; one is created if absent. Use the field names below. Ensure no other submit handler independently sends the same booking. The form requires JavaScript; retain POST as its native method so personal details never fall back to URL query parameters.

Visit fields: `SearchDate`, `TimeSlot`, optional `Type` (`false` ordinary, `true` invited), optional `Referer` (an existing Shades referral code), and `agreement` (`1` when checked). `website` is an optional empty honeypot. Do not invent a referral value for analytics: recognized values affect pricing.

Guests may be submitted as a JSON string in `GuestData`, or as bracketed inputs such as `guests[0][forename]`. Supply 1–20 guests, exactly one primary adult. Every guest needs:

| Field | Value |
| --- | --- |
| `isPrimary` | Boolean in JSON; `1` or `0` in HTML inputs |
| `forename`, `surname` | First and last name |
| `gender` | `Male` or `Female` |
| `age` | `19-30`, `30+`; additional guests can use `11-18` or `Under10` |
| `phone` | Digits and optional leading `+`; spaces, brackets and hyphens are normalized |
| `email` | Valid email, required for each guest by the archived service |
| `ID` | Exactly 10 characters, as required by the archived service |

Stay forms use `data-shades-booking="stay"`. Replace visit date/slot fields with `SearchDateStart`, `SearchDateEnd` and `SearchType` (`glamp-1`, `glamp-2`, `glamp-3`, `chalet-1`, `villa-1`). Agreement and guest details remain required.

Use `shades:success` and `shades:error` DOM events on the form for your own UI. Render messages as text, not HTML. The successful result is `{Created: 12345}`.

## JavaScript integration for a multi-step form

The script exposes `window.ShadesBooking` on WordPress pages. Call it after scripts have loaded. If using this interface directly, do not also enable the automatic form submit handler.

```js
const availability = await ShadesBooking.availability('visit', {
  SearchDate: '2027-01-07', SearchGuests: 1
});
// Continue only when availability.Result === 'Available'.

// Generate ONCE for this submission, keep it for repeat attempts.
const submissionKey = ShadesBooking.newKey();
// payload includes SearchDate, TimeSlot, agreement: true, and guests array.
const result = await ShadesBooking.create('visit', payload, submissionKey);
// result.Created is the real request reference.
```

Availability alone does not reserve capacity. Creation rechecks through the backend. Errors reject the promise with a readable `message`, and API errors also provide `status` and `code`.

## Service-backed visit calendar

The plugin supplies `window.ShadesVisitCalendar`, its CSS and the `ShadesBooking.calendar(dates, guests)` API. Mount the calendar after the plugin scripts load:

```js
const calendar = new ShadesVisitCalendar(document.querySelector('#visit-calendar'), {
  guests: 2,
  selected: null,
  onSelect(date) { /* Save the chosen date in your form. */ },
  onInvalidSelection(date, status) { /* Clear a saved date that no longer fits. */ },
  onUpdate(calendar) { /* Continue only when calendar.isAvailable(selectedDate). */ }
});
// When the guest picker changes:
calendar.setGuests(newGuestCount);
// Before removing or replacing the containing form:
calendar.destroy();
```

The visible month is checked against the selected service for the current guest count. The calendar does not infer open dates from a local weekday rule. Dates are disabled until confirmed Available; Sold out, Closed and failed checks are distinct. No guests means no calendar requests. Guest changes immediately disable unverified selections, debounce for 350 ms, and ignore responses for an older guest count/month. A selected date is cleared if the service rejects it for the new count. Failed checks offer a retry.

The WordPress `POST visit/calendar` route accepts `Dates` (1–7 ISO dates) and `SearchGuests` (1–20), then calls the service's single-date availability endpoint. Results are cached for 30 seconds per service/date/guest count. The browser queues at most two batches concurrently and deduplicates identical requests. A service failure leaves dates unverified instead of available. A successful visit request clears the chosen date's server capacity cache and the browser cache. Review and final creation still perform their own fresh checks; a calendar result does not reserve capacity.

The staging prototype's `SHADES_API` also includes pricing, login and referral functions. This plugin does not silently replace that adapter: remove its mock submission/availability calls and wire the two supported operations to `ShadesBooking`. A complete switch away from mock mode requires real pricing and referral support from the deployed service.

## Routes

Same-origin routes under `/wp-json/shades-booking/v1/`:

| Route | Method | Required data |
| --- | --- | --- |
| `session` | GET | Returns CSRF token; sets signed HttpOnly browser cookie |
| `visit/availability` | POST | `SearchDate`, `SearchGuests` |
| `visit/calendar` | POST | `Dates` array (maximum 7), `SearchGuests` |
| `stay/availability` | POST | `SearchDateStart`, `SearchDateEnd`, `SearchType`, `SearchGuests` |
| `visit/create` | POST | Visit fields, guests, agreement |
| `stay/create` | POST | Stay fields, guests, agreement |

POST routes require the session cookie and `X-Shades-Token` header; creation also requires a stable `Idempotency-Key`. The included JS manages these. Routes accept JSON or form fields. WordPress forwards an allowlisted form-encoded payload to the corresponding `Bookings/Requests/*.php` endpoint. No administrator credentials or database access are needed for the guest-booking code in the archive.

## Behavior and limitations

- Connection is disabled until configured. Only administrators can change its base URL. The WordPress safe HTTP client validates remote destinations, disallows redirects, and caps response size.
- Guest bookings do not sign users into Shades or link their WordPress accounts to Shades accounts.
- Server validates dates, slot/type identifiers, consent and guest fields before forwarding. The service owns business availability, prices and approvals. Do not display a fixed quote as a verified service price.
- The allowed slot list is based on identifiers referenced in the archive; verify actual offered periods. Narrow it with `add_filter('shades_booking_allowed_slots', function () { return array('Before6PM'); });` in your site integration.
- The archive's business-day rules, age categories, 20-person limit and ID requirements differ from the staging prototype. Update the form to match, or have Shades update its service first. High tables require multiples of four.
- A signed per-browser session token, honeypot support, 60 requests/minute per server-observed IP, and atomic duplicate locks reduce unwanted submissions. Rate limiting is best effort; use host-level controls for high traffic. Public forms remain publicly usable.
- Results are saved for 24 hours using salted hashes, the request reference, and a timestamp. Guest details are not saved to WordPress or logged by the plugin. They are transmitted to Shades. Existing hosting/security logging policies still apply.
- Identical payloads in one browser session are blocked for 24 hours after a submission unless the service definitively rejects them. A successful retry with the same key returns the saved reference. Network errors/malformed responses keep the lock because creation may already have happened. Contact Shades before re-submitting an uncertain request. This cannot guarantee deduplication across browsers or after expiry because the legacy service has no idempotency support.
- Definitive `Error` responses and `Closed` release the lock. The service's archived HTTP 501 validation responses are mapped to readable HTTP 422 errors.
- Payment, management endpoints, membership and referral validation are outside this plugin. No live service authentication requirement can be inferred beyond the supplied source.
- Disabling/deactivating stops forwarding. Deactivation does not delete stored settings; temporary result data expires. Duplicate-lock options are removed by scheduled events (WordPress cron must run).

## Package checks

From the parent `wordpress-plugin` directory:

```sh
php -l shades-booking-connector/shades-booking-connector.php
node --check shades-booking-connector/assets/connector.js
php tests/connector-test.php
php tests/updater-test.php
node tests/connector-js-test.cjs
node tests/calendar-test.cjs
```

The PHP harness tests validation and mocked service behavior without WordPress or outgoing requests. A real WordPress staging acceptance check is still needed for admin settings, cookies, your form/theme and delivery into the Shades dashboard.

## Service visit quotes

Use `ShadesBooking.quote({SearchDate: '2026-12-24', TimeSlot: 'Before6PM', guests: [{gender: 'Male', age: '30+'}]})`.

The WordPress `POST /wp-json/shades-booking/v1/visit/quote` route forwards only the date, period, gender and age categories to `Bookings/Requests/GetDynamicVisitPrice.php` under the configured service base. Names, emails, phone numbers and IDs are excluded. It uses the same signed session and rate limit as availability. Quotes create no bookings or submission locks, are not cached, and require no staff credentials.

The response contains `price` (before tax), `vatAmount`, `totalWithTaxes`, `currency: SAR`, and a normalized `lines` summary. Zero is a valid configured rate. Missing, invalid or unreachable quotes fail; there is no demo-price fallback. The service still calculates the final booking price; a quote does not lock a rate.

**Service compatibility:** The original supplied backend ZIP has no quote endpoint. A matching read-only endpoint was added to the user's staging copy. A subsequent read-only check confirmed that the live service already provides `https://service.shadesbeach.com/Bookings/Requests/GetDynamicVisitPrice.php`. Its existing response omits `currency`; the connector normalizes that legacy Shades format to SAR. The installed WordPress connector successfully retrieved SAR 250 (217.39 + 32.61 VAT) for one adult male on 24 December 2026, without changing any live files, settings or bookings. The same staging selection returned SAR 0 from staging's current configured rates. This verifies that quote selection, not every live guest category or booking path. No staff credentials or employee configuration endpoints are used.

The form's saved destination remains staging. Switching to live in plugin settings changes both booking and quote destinations; do this only when ready for real submissions. Services other than the verified hosts must provide the same compatible quote API.

### Child categories

Send `Kids 2-10` for the form's Kids (3–10) selection. Live expects this paid-child identifier. The connector maps it to `Under10` only for the known supplied local and staging base URLs, whose older service uses that category. The mapping is consistent in quote and creation payload validation; live child creation has not been tested or submitted. Explicit `Under10` input is preserved.

Read-only form checks for 24 December 2026 Day Access: lady SAR 150, couple SAR 300, lady + child SAR 210, couple + child SAR 360, all available and including VAT. Child increment SAR 60. No booking was submitted; live creation remains excluded from the Local app HTTP helper.

### Young adults and household assistants

Use age `11-18` for young adults and `Household Assistant` for household assistants. The live service accepts both quote categories. The connector permits assistants as additional guests and forwards their explicit category, while retaining an adult primary guest requirement. The known old local/staging service does not support assistants, so those requests are rejected before upstream access, with no invented rate.

Read-only live form checks for 24 December 2026 Day Access: lady + young adult SAR350, lady + assistant SAR210, lady + both SAR410, all available including VAT. The live breakdown identifies young adult unit173.91 before VAT (SAR200 gross) and assistant unit52.17 (SAR60 gross). These were availability and price checks only, with no guest details or booking submissions.

## Service stay quotes and read-only stay form

Add `<div data-shades-stay></div>` to custom markup to show the read-only stay widget. It includes Glamping (glamp-1), Chalet (chalet-1) and Villa (villa-1), check-in/out and 1–2 guests. The widget checks fresh availability and pricing after input changes, debounces requests, removes old results immediately, and ignores outdated responses. It has no booking creation action, form submission or guest identity fields. It shows the service's room price, VAT, municipality fee and total with two decimal places. No demo rates, cached stay prices, unverified deposits or inferred nightly rate breakdowns are used.

Programmatic integration:
```js
const selection = { SearchType:'glamp-1', SearchDateStart:'2026-12-24', SearchDateEnd:'2026-12-25', SearchGuests:2 };
const [availability, quote] = await Promise.all([
  ShadesBooking.availability('stay', selection),
  ShadesBooking.stayQuote(selection)
]);
```

`POST /wp-json/shades-booking/v1/stay/quote` calls `Bookings/Requests/GetDynamicStayPrice.php` on the saved service base. It validates the dates, type and 1–20 guest count, caps quote duration at14 nights, and uses the existing signed session/rate limit. It forwards one empty anonymous guest object per requested guest (`GuestData=[{},{}]` for two guests), as required by the live API. Caller-provided identities, referral codes and personal data are excluded. It creates no records or submission locks. `price`, `vatAmount`, `municipalityFeeAmount` and `totalWithTaxes` are validated and totals reconciled using service rounding. Missing fees, inconsistent totals or failures block the quote; there is no fallback price. Existing booking routes are unchanged.

Verified in the local WordPress stay preview against live for 24–25 December 2026, two guests: glamping SAR1350, chalet SAR2300, villa SAR5150, all Available with tax/fee breakdowns. Also verified guest count refresh and a two-night villa quote SAR10300. No booking was submitted and no live service files/settings were modified. The local helper permits read-only live endpoints and still blocks live creation. The older supplied staging service has no stay quote API; this feature requires the existing live API or another compatible service.

## Live stay calendar

The read-only stay widget now uses an availability calendar for check-in, plus a nights selector; checkout is calculated and both date fields are read-only. Each check-in is enabled only after the service confirms the **whole selected stay range**. Closed, sold-out, past, checking and error dates are disabled. Changing accommodation, guest count or duration immediately disables unverified dates and clears old quotes; invalidated selections are cleared. No booking action is added.

`ShadesBooking.stayCalendar(dates, guests, type, nights)` calls `POST stay/calendar`. Send 1–7 check-in dates, a supported SearchType, 1–20 SearchGuests and 1–14 Nights. The route checks GetStayAvailabilityForDate.php for each complete check-in→checkout range. The response includes Dates, SearchType, Nights, SearchGuests and CacheSeconds30. The 30-second availability cache is isolated by service URL, type, duration, guests and date. Errors are not cached.

`ShadesStayCalendar` reuses the visit calendar renderer with an independent stay availability store. Requests are limited to two concurrent batches across stay contexts, up to seven dates each. The visible calendar checks up to three months ahead. Unknown/context-mismatched/older responses cannot enable dates or overwrite a newer selection. Final quote review rechecks availability freshly. Stay price quotes remain uncached.

Live verification on20 December2026: glamping, chalet and villa calendars show26–27 December as Closed and disabled. A two-night glamping stay also disables25 December; switching a selected25 December chalet check-in from one night to two clears the date fields and hides the previous quote. Available24 December selections still quote glamping1350/chalet2300/villa5150 for one night and two guests. Guest-count changes also rechecked the calendar. No booking submitted or live backend modified.
