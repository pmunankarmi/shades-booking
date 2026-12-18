Connect visit calendars to the selected booking service's date availability.

- Adds `ShadesVisitCalendar`, an inline calendar widget, and the `visit/calendar` WordPress REST route.
- Checks actual service results for each displayed date and current guest count, including special openings/closures rather than assuming a weekday schedule.
- Refreshes after guest-count or month changes; ignores older responses and clears selections that no longer fit the group.
- Shows Available, Sold out, Closed, checking and retry states. Unverified dates cannot be selected.
- Checks up to seven dates per batch, limits browser concurrency to two, and caches results for 30 seconds by service/date/guest count.
- Clears visit capacity caches after successful submissions. Review and creation retain fresh service checks.

Verified in the local WordPress form against the configured staging service, including changing one guest to two guests and navigating months. Staging currently returns Sold out/Closed for the displayed dates. No reservation was created during this availability test.
