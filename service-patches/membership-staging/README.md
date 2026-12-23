# Staging membership connection

Prepared for **https://service.shades.orionstaging.dev/** only. This patch has not been installed remotely. No real account or membership application was created while preparing it.

## WordPress admin updates do not install this server patch

The WordPress connector/theme and the booking service are separate installations. Updating from WordPress admin cannot write these files to the service server. A hosting administrator must install this patch once on staging. No live installation is permitted.

## Install the service patch first

1. Back up the staging service. Extract this patch outside its public web directory.
2. In the staging server terminal, run:

   ```sh
   php /path/to/membership-staging/install.php /absolute/path/to/shadesbeach-service
   ```

   The second path is the existing service directory containing `config/production.php`, `private/` and `storage/`. The installer refuses any configured URL other than the exact HTTPS staging service. It backs up affected files under private `storage/membership-backup-*` and preserves all existing route entries. It changes no database, business prices, booking/payment switches, configuration, uploads or staff permissions. Registration and pricing have their own staging host checks.

3. Verify **GET** `/api/Membership/Requests/GetMembershipPrices.php`. It returns `currency: SAR` and positive configured prices for supported customer package IDs 1–6, with duration and member limits. Empty `packages` means the service has no usable rates configured; WordPress must display unavailable. Do not insert demo prices to bypass this.
4. Install prepared connector **1.9.0** and theme **1.3.1** on staging through the normal WordPress ZIP replacement screens. Keep Shades Booking → Connector Settings on **Staging**, with `https://service.shades.orionstaging.dev/api/`, and retain the enabled theme connector setting. Do not re-import pages or run content migrations.
5. Visit English and Arabic membership pages. Verify fetched prices and supported plans without proceeding through account creation or submitting an application. Mocked tests already cover mutation contracts; actual guest login/registration and application persistence remain unverified until separately authorized.

## Contracts

| Operation | Existing/new service path under `/api/` | Fields |
|---|---|---|
| Customer login | `Authentication/Requests/RequestLogin.php` (existing) | POST `Username`, `Password`, `Customer=on`, `Remember=` |
| Registration | `Authentication/Requests/RequestRegister.php` (restored from ZIP) | POST `Username`, `Password`, `PasswordConfirm`, `Marketing=` |
| Prices | `Membership/Requests/GetMembershipPrices.php` (new narrow read-only endpoint) | GET, no employee session |
| Application | `Membership/Requests/CreateMembership.php` (existing, unchanged) | POST multipart `Package`, `Guests` JSON, `HearAbout`, `Referrer`, `PrimaryPicture`, `Guest1Picture`… |

The original employee login restriction stays in place for ordinary staff login requests. A customer login flag allows the staging guest account flow; employee pages and report endpoints retain their own permission checks. New accounts use the ZIP's zero staff-permission default. Customer auth attempts are limited per IP. WordPress keeps guest service cookies encrypted on the server for 20 minutes, isolated by visitor; it never uses the staff reports session or saves passwords.

WordPress public REST routes are POST `/wp-json/shades-booking/v1/membership/{prices,login,register,logout,create}`. They require the connector visitor cookie and `X-Shades-Token`; `create` additionally requires a stable `Idempotency-Key`, terms agreement, reviewed service price and bounded JPEG/PNG photos. These membership routes refuse every destination except the fixed staging base, including a live selection. No automatic registration/application requests occur when opening a page. An ambiguous application response blocks another submission rather than retrying it.

Package 11 (Gentlemen Solo) is not supported by the supplied backend and remains unavailable. The ZIP's Group flow gathers four members; the supplied backend allows up to five. This integration retains the form's four-member content. Membership prices use the same `Memberships::CalculatePrice` result as application creation and add no invented discounts/taxes. The original ZIP's Friends & Family escape/validation mismatch is handled by sending `Other`, without retrying a create.

## Service rebuilds and rollback

Default service builds remain staff-only. To deliberately include these guarded staging routes in a future service-only build:

```sh
python3 cpanel/build.py --service-only --staging-memberships
```

For an existing staging service, use the small installer above instead of replacing the entire service. Preserve these changes during future service deployments or explicitly use the opt-in build flag. For rollback restore the backed-up login and endpoint manifest, restore any previously existing registration/pricing/helper files from the same backup, and remove newly added files that had no prior copy. Leave configuration, database and uploads intact. Reinstall the prior WordPress ZIPs if reverting the frontend. There are no new database schema changes in this membership update.

## Validation performed

Local isolated installer/price fixtures verify wrong-host refusal, repeat safety, backups, unchanged staff restriction, preserved route entries and positive-only price filtering. Mocked PHP/JS tests cover login, registration, encrypted visitor sessions, no live requests, consent, photo validation, reviewed prices and unsupported packages. An actual local HTTP multipart upload exercises PHP upload parsing against a stubbed service, including successful reference normalization, repeat replay and uncertain-result locks. Existing visit/stay, reports, updater, confirmation and bilingual layout suites are also retained. These checks do not prove deployed staging authentication or application persistence.
