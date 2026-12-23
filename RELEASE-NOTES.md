# 1.10.2

- Fix native WordPress update visibility: authorized admin refresh populates only this plugin's standard update entry, and Dashboard → Updates → Check again bypasses cached GitHub metadata and refresh throttling.
- Fix the existing refresh action to clear WordPress's plugin-update cache, shorten successful GitHub caching to 15 minutes, use a fresh cache namespace and clear metadata after our own updates.
- Preserve unrelated plugin updates and timestamps. No new updater menu, button or notice.
- Include all 1.10.1 read-only membership-price safeguards. No booking destination or service configuration is changed.

Bootstrap: if the installed older updater cannot detect this release, upload the official plugin ZIP through Plugins → Add New → Upload Plugin → Replace current. Do not uninstall/delete the plugin. Future releases use the normal Updates screen. Keep membership read-only preview enabled while checking prices.

Validated with30 isolated updater checks and6 real local WordPress listing checks (HTTP mocked, update metadata rolled back), plus connector/membership/report suites. No accounts/applications or service changes.

# 1.10.1

- Handle a missing staging membership-price route in read-only preview by reading the validated original public membership page.
- Label the original published price source and enforce read-only status for the anonymous visitor before any account/application request. Recheck the pause inside create handling as well.
- Preserve all service destinations and refuse the fallback when Membership preview is disabled. Do not substitute demo or stale failed prices.
- Add distinct connection, HTTP and DOM/XML error codes and expose the saved source/preview flags for diagnosis.

Compatible with theme 1.3.2. Keep Membership preview checked. No site settings, live service files, accounts or applications are changed by this update. Source selection persistence has not been reproduced as a code fault; this fixes the observed missing-stage-route pricing failure safely.

# 1.10.0

- Add an independent Original live membership source using the existing public membership page and account endpoints, without any booking-service changes.
- Read and validate seven published live plan prices, including Gentlemen Solo. No demo fallback or management credentials; cache successful reads for five minutes.
- Default live integration to read-only preview. Preview blocks login, registration and application actions. Live applications remain paused regardless of preview until deployed duration handling is verified.
- Preserve visit/stay destinations and staging integration. No WordPress setting is automatically switched, and no account/application is submitted by an update.

After updating connector and theme1.3.2, select **Membership service → Original live website and service**, retain **Read-only live preview**, and Save Changes. This requires no service patch for live published prices. Account endpoint mappings are tested with mocks; actual live authentication and application persistence were not tested.

# 1.9.0

The corrected staging-only service patch is available separately as `shades-membership-staging-service-patch.zip` on this release and in `service-patches/membership-staging/`. WordPress admin updates do not install it on the separate booking-service server; a hosting administrator must run its guarded installer once. The companion checksum file verifies the service patch download.

- Add staging-only membership login, registration, pricing and photo/application transport, requiring the separate service patch.
- Isolate encrypted visitor sessions and preserve staff reports sessions. Require current prices, consent, bounded photos and duplicate/uncertain-result protection.
- Refuse live/custom destinations for every membership action. Preserve visit/stay and native updater behaviour.

Requires the separate staging membership service patch before registration and prices can work; updating WordPress alone does not install that patch. Install the service patch first, then connector 1.9.0 and theme 1.3.0. Package 11 remains unavailable because the backend does not support it.

Tested with isolated/mocked service responses and real local multipart upload parsing. No real account/application was submitted. This release publishes update packages only; it does not deploy to WordPress or change staging/live services. Actual staging authentication remains unverified.

# 1.8.0

- Add a dedicated WordPress booking-records database table and administrator page under Shades Booking.
- Store accepted connector receipts without full guest identity payloads. Keep service references separate by destination and prevent duplicates on replays.
- Retain matching validated quote totals as receipt metadata; never substitute cached/demo prices.
- Add local-only recording of verified historical references. Approval/payment status remains in the service dashboard.
- Preserve the 1.7.1 staging price validation and supported period fixes.

Validated with 135 connector checks, existing JS/updater/report checks, and 13 real local database checks with test rows rolled back. No live service requests or new test bookings were submitted for this release.
