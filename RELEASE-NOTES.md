Improve the service settings and custom forms on Local app domains.

- Preview the complete POST endpoint immediately when editing the service URL or choosing Local, Staging or Live. Save Changes applies the destination.
- Allow native custom HTML form submissions on HTTP Local app domains where the browser does not expose crypto.subtle. Stable retry keys remain in memory without persisting guest data.
- Verify that the plugin header, runtime version and release tag agree before building a release.

This release uses the GitHub updater introduced in v1.1.0. Open Settings → Shades Booking → Check for plugin updates, then use Update now on the Plugins screen.

The local WordPress form-to-dashboard flow has been verified. The staging and live booking services have not yet been tested by this release. Displayed prices must come from your confirmed service rules; this connector has no standalone quote endpoint in the archived API.
