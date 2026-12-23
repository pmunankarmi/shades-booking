# Shades Booking Connector 1.6.0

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

## Stay form: availability, quotes and booking requests

Add `<div data-shades-stay></div>` to custom markup. The stay form supports glamping, chalet and villa selections,1–2 guests and1–14 nights. It checks the complete stay range in a live calendar, disables closed/sold-out/unverified dates, calculates checkout and requests service prices. Availability refreshes after type/guests/nights changes and invalidated selections/old quotes are cleared. No demo prices or unverified deposits are added. VAT, municipality fee and gross total come from the selected service.

`ShadesBooking.stayCalendar(dates, guests, type, nights)` calls `POST stay/calendar`. Batches contain1–7 check-in dates. The30-second availability cache is isolated by service/type/nights/guests/date and browser concurrency is limited to2 stay batches. `ShadesStayCalendar` checks dates up to3 months ahead, ignores stale/mismatched responses and keeps errors disabled. Final submission rechecks availability without this calendar cache.

`ShadesBooking.stayQuote(selection)` calls `POST stay/quote` and the selected service's `Bookings/Requests/GetDynamicStayPrice.php`. The plugin validates dates/type/guests, limits quotes to14 nights and forwards anonymous empty guest objects matching the guest count. No names/contact details/IDs are sent for price checks. Quotes are uncached, create no submission locks, and fail on missing fees/inconsistent totals rather than falling back to demo prices.

### Submit a stay request

After a valid quote, Continue to guest details opens the required guest fields. Review booking request creates a local review of the selection, guest names and live total. Consent starts unchecked. Only a deliberate click on Submit booking request calls the submission controller; loading, changing inputs, checking prices and reviewing never create a booking. No payment is collected by this form.

Before creation, the controller checks fresh availability and the service price. A price change updates the review and requires consent and another explicit click; an unavailable stay clears the quote and refreshes the calendar. Each payload uses a stable submission key. Concurrent clicks and repeat submissions after success are blocked. Network failures,5xx responses and uncertain/duplicate results after creation freeze further submission and tell the guest to contact Shades; there is no automatic retry.

The creation path is `ShadesBooking.create('stay', payload, key)` → `POST /wp-json/shades-booking/v1/stay/create` → the configured service base + `Bookings/Requests/CreateStay.php`. The WordPress route validates consent, future dates, accommodation and guest fields, derives searchDays from dates, forwards only allowed fields and retains existing atomic duplicate/uncertainty locks. A confirmed positive Created reference is displayed as a request awaiting Shades review. A new request does not mean approval or payment confirmation. The live URL is https://service.shadesbeach.com/Bookings/Requests/CreateStay.php.

### Verification and limits

Availability and prices have been checked in the live WordPress form. The guest/detail/review UI was verified with fictional preview data, consent left unchecked, Submit never clicked, and all preview guest fields cleared by reload. Submission success, errors, price changes, stable keys, double clicks and uncertainty were tested with mocked API responses only. **No live stay booking was submitted; end-to-end live creation/approval/email behavior remains unverified.** The live backend was not modified.

The local macOS HTTPS helper permits the exact live CreateStay endpoint for this explicitly enabled flow, while live CreateVisit remains excluded. This local helper is not distributed with the public plugin.

Admin navigation: **Shades Booking → Connector Settings**. When the staging reports plugin is active, **Shades Booking → Staging Reports** appears in the same menu. Old Settings bookmarks redirect to the dedicated admin page.

Version 1.7.0 includes the staging-only reports page. Open **Shades Booking → Staging Reports** and sign in with an existing staging employee account. Reports use a separate temporary staff session and always target staging, regardless of the booking form destination. Membership expiry is calculated in WordPress; unavailable source fields are explicitly identified. If the standalone reports plugin is already active, it supplies the page without a duplicate.

### 1.7.1 — ZIP booking form compatibility

The connector exposes `ShadesBookingConfig.visitSlots` so custom forms can exclude periods unsupported by the connector. Quote and create validation share the same supported-slot list. Zero-total quotes return `pricing_unavailable`; a missing quote endpoint returns `quote_endpoint_unavailable` with HTTP 503 instead of a guest-validation rejection. No alternative endpoint, service destination or demo rate is substituted.

The V6.6 theme bridge also needs its ZIP guest-plan adapter: the original guest plan supplies partial gender/age fields, and the original ZIP `priceGuests` supplies their defaults before requesting prices. See `wordpress-theme/BOOKING-STATUS.md` in the project workspace for the staging-only verification and remaining service requirements.

## WordPress booking records (1.8.0)

Shades Booking → Booking Records stores local receipts in the dedicated `{table_prefix}shades_booking_records` table. The schema installs automatically on plugin update. Successful visit and stay create responses save the service reference, destination/base, dates, selection, guest count and primary guest name/contact. Full guest payloads, identity numbers, IP addresses and credentials are not retained. Only administrators can read records or add an existing reference.

Service/kind/reference uniqueness prevents duplicate rows on idempotent replays; staging and live references remain separate. Totals come from a matching server-validated quote in the same browser session within ten minutes; otherwise the record says See service. Quotes always fetch current service rates; the receipt metadata is never a pricing fallback. A local storage failure does not turn an accepted booking into a failed response or trigger another service submission; it is flagged on the records page.

Historical bookings are not imported automatically. The Add an existing service booking section records a reference already verified in the service dashboard, for the current connector destination. This local-only action never calls a booking endpoint. The source column distinguishes manual records from connector receipts. Neither approval/payment status nor later changes synchronize from the service. Records and their contact details remain in WordPress across plugin deactivation/removal; include them in the site's privacy/retention process.

Validation includes contract/security tests plus `wp eval-file tests/records-wordpress-test.php` on local WordPress: real InnoDB schema/insert, replay uniqueness, destination separation, matching quote totals, omitted identity data and rollback. No external booking is made by these tests.

## Staging membership connector (1.9.0)

Adds staging-only `/membership/prices`, `/membership/login`, `/membership/register`, `/membership/logout` and `/membership/create` routes under the existing REST namespace. Requires the separately prepared membership staging service patch and theme 1.3.0. The routes reject live/custom destinations. Prices come from a narrow public service endpoint, never management configuration or demo rates. Guest service cookies are encrypted, expire after 20 minutes, and are isolated by visitor; passwords/identity payloads/photos are not retained in proxy storage. Applications require consent, a reviewed current price, bounded JPEG/PNG uploads and a stable key; accepted references replay locally and ambiguous results remain locked. No accounts/applications are automatically submitted. These prepared changes have only been verified with local isolated fixtures and mocked service responses, not real staging registration or application submission.

## Original live membership integration (1.10.0)

In Shades Booking → Connector Settings, set **Membership service → Original live website and service** and keep **Membership preview → Read-only live preview** checked. Save Changes. This is independent of the visit/stay destination; no service configuration is changed.

Membership prices are read from the original public page at https://shadesbeach.com/index.php?view=membership, with a five-minute cache. These are published prices, not an authenticated service quote. The parser matches visible plan cards and their tier/duration links, deduplicates matching mobile cards and refuses missing/conflicting/invalid prices without fallback. It currently supplies all seven six-/twelve-month plans shown in the supplied WordPress design, including Gentlemen Solo. Package 11 is available for live display; the older staging API still does not support it.

The exact existing live account endpoints are https://service.shadesbeach.com/Authentication/Requests/RequestLogin.php and Authentication/Requests/RequestRegister.php. No /api/ prefix or staging-only Customer flag is used for live. Archive cookie names SABSession/SABUID are supported and encrypted sessions are isolated from staging. Authentication/registration are blocked while read-only preview is enabled. Disabling preview permits actual account actions and should only be done deliberately; no real account action has been tested for this release.

The original public script sends multipart Package, Guests, HearAbout, Referrer and PrimaryPicture/GuestNPicture to Membership/Requests/CreateMembership.php. However the original application page requires login and its public script does not expose duration transmission. Live application submission remains blocked server-side even with preview disabled until the deployed membership handler/controller/form can be reviewed. We do not guess that WordPress display IDs 4–6 are live service package IDs. Staging submission behaviour is retained. No staging patch is required for original live published prices or the existing live account endpoints.

## Missing staging price route in read-only preview (1.10.1)

If the selected staging service returns 404 for its membership-price route and Membership preview is enabled, the connector displays the validated original published price catalogue as a read-only preview. The response identifies the original source and why preview was used. It does not switch any service setting or account/application destination. A visitor-scoped server flag blocks login, registration and application actions for that preview; private create handling also rechecks the pause after fetching prices. A later successful staging price response clears the preview flag. Disabling Membership preview disables this fallback. No demo prices or failed cached responses are substituted.

The existing theme 1.3.2 already reads these flags and labels the published-price preview. Connection, upstream HTTP and missing DOM/XML errors now have distinct error codes to make a failed read diagnosable.

## Native update refresh fix (1.10.2)

Authorized admin visits refresh this plugin's native update entry with a 15-minute throttle, preserving other plugins and core check timestamps. Dashboard → Updates → Check again bypasses both our GitHub release cache and the throttle. The existing connector refresh action now clears WordPress's plugin-update cache as well, so a recent core check cannot hide a newly published release. Successful metadata is cached for 15 minutes; own plugin updates clear both caches. No new updater button, menu or notice is added.

An older installed version may need a one-time Plugins → Add New → Upload Plugin → Replace current upload of the official ZIP to receive this updater fix. Keep connector settings intact; do not delete/uninstall the plugin. The package also includes the 1.10.1 read-only membership-price fix. No booking or service settings are changed by the updater.

## Hotel requests

With theme 1.3.5+, the hotel form saves Pending confirmation requests in WordPress only. Review them under Shades Booking → Hotel Requests. The local H- reference is not a booking-service confirmation. No live/staging API, email or WhatsApp submission occurs. Staff must confirm the room and price. Guest names, dates, room and primary contact are stored; ID/passport numbers are not. Update this plugin to 1.11.0 before updating the theme.
