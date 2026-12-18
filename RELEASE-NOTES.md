Correct the staging API base preset to `https://service.shades.orionstaging.dev/api/`, matching the service-only deployment gateway. Previously the root-domain preset returned 404 for booking endpoints.

Existing saved URLs are preserved: administrators should select Staging again or enter the full `/api/` URL and save. Live and Local defaults remain unchanged.

The WordPress form reached the staging availability endpoint successfully. The service returned `Unavailable` for the dates checked, so no staging reservation was created.
