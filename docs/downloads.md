# Downloads and versioned releases

The Downloads page is a permanent CMS Page. Open **Content → CMS Pages** to edit its text, images, translations, SEO,
and publishing state. Set its status to Draft to hide it. Change **Show downloads library** to control the library
independently. Open **Insert downloads** in the body editor and choose the layout. **Full width** inserts a movable
`{{ downloads_component }}` paragraph. **Table on the left** and **Table on the right** insert
`{{ downloads_component_left }}` and `{{ downloads_component_right }}` respectively. Put either marker immediately
before the paragraph or list it should sit beside. Both blocks stack on narrow screens. Preview the saved translation
before publishing.
Every Downloads translation uses the fixed CMS slug `downloads`. The public addresses are /downloads, /pl/downloads
and /br/downloads with the default locale configuration.

Players can choose a package from the Downloads table and see its version, filename, file size, UTC publication date,
and release notes. The versioned download API provides the SHA-256 checksum for automated verification.
A browser can retry a transfer from the version's URL.
The public theme shows a Downloads link in the Server sidebar when the page is published. A configured custom menu
can link to the Downloads CMS Page or to the downloads.index system route. Both link types follow page visibility.

## Managing packages

Open **Content → Downloads** to search and sort the resource table. **Published at** shows the latest active
publication, independently of the pinned version. **Scheduled at** shows the next upcoming publication.
Use **Upload package** at the top to create
a resource and upload its first draft together. Use **View** to open a resource's drafts, private previews, and
publishing actions. Choose **Upload new version** there to add a version. The **Upload package** or **Replace
package** link on a draft opens the same upload screen for that draft. Use **New
resource** to create the metadata separately. A resource key is permanent. Executable packages and ZIP, RAR, and
TAR archives are supported. The accepted filename extensions are exe, msi, bin, appimage, dmg, pkg, zip, rar,
tar, tgz, gz, bz2 and xz. Names must be safe for an HTTP attachment. The portal stores packages as opaque bytes.

A resource key uses lowercase ASCII letters and digits, with single hyphens between groups, for example
game-client-windows. Limit keys to 80 characters. A version uses up to 64 characters, starts with an ASCII letter
or digit, and can also contain dots, hyphens and underscores. Versions such as 1.4.2, v2 and 2026.11-beta are valid.
Use a unique version within the resource, ignoring case. The name latest is reserved for the API.

Use **Delete** on the list or **Delete resource** in the resource details to permanently remove a resource
containing only drafts or withdrawn releases. Both actions require confirmation. Withdraw published releases
and cancel schedules for upcoming releases first. Deletion frees the key for reuse and removes release
history, API tokens, and uploaded files. The `download_resource.deleted` audit event records the resource key
and number of deleted releases.
The panel reports missing files and removal failures. Scheduled cleanup retries files that remain in private storage.
Use **Delete draft** on an individual draft to remove that version and queue its files for private storage cleanup.

Drop one file onto **Package** or click the field to browse files, then select **Upload package**.
The panel uploads in 4 MiB chunks, retries transient failures, and verifies the complete file before attaching it
to the draft. An interrupted upload leaves the previous draft file in place. Select the package again if the
browser session ends. A private preview is available as soon as the upload finishes. Upload, edit, publish, and
view permissions are downloads.upload, downloads.edit, downloads.publish, and downloads.view, respectively.
The panel requires view access. Private previews require an authenticated admin and view access.

Publish immediately or enter a future UTC publication time. The release becomes available at that time.
Published bytes, version, resource key, ID and publication time are permanent. Use a new version for different
bytes. Release notes can be edited. An upcoming schedule can be cancelled. Withdrawal preserves the private
file and release history while removing all public access to that version. Use **Restore release** to return a
withdrawn version to Published when its original package is available. Its original publication time and availability
override apply. To make a previously pinned version current again, pin it after restoring it.
The admin audit targets the resource and records the release ULID alongside the changed values for release operations.

The current release is the newest by UTC publication time, then by descending release ID. Pin an accessible older
release to present it as current. Withdrawing it requires confirmation and resumes automatic selection. The newest
release remains available by version. By default older releases remain accessible. When disabled globally,
the current pin and versions with **Keep this version available** remain accessible. Hiding the CMS Page or its
library affects the portal presentation and leaves each release governed by its own availability.

## HTTP API

Open a resource's **Launcher API** section to copy the URL for its current release. Expand a release in
**Versions** to open its **Version JSON** link.

The JSON API is public by default. Set `MEDIA_GALLERY_DOWNLOADS_DOWNLOADS_API_TOKEN_REQUIRED=true` to require resource-scoped Bearer tokens on
all metadata endpoints. An admin with `downloads.view` and `downloads.publish` can generate named tokens
in **Launcher API**, copy the token at creation, and revoke it independently. Generate a replacement before
revoking the old token to rotate an integration without interruption. The database stores token hashes.
Send the token in the Authorization header as Bearer credentials over HTTPS. Missing, invalid and revoked
tokens return HTTP 401. A token for another resource returns HTTP 403. Protected responses are private and
use no-store. The public Downloads page and package URLs follow the normal release availability rules.

- GET /api/v1/downloads/{resourceKey}/versions/latest returns the current release shown in the library.
- GET /api/v1/downloads/{resourceKey}/versions/{version} returns a publicly accessible version.
- GET or HEAD /downloads/files/{resourceKey}/{version} transfers or inspects that version's file.

Both metadata endpoints return JSON. Version and resource key are strings and version lookups use the spelling
returned by the API. The release_id is a ULID string. published_at uses UTC YYYY-MM-DDTHH:MM:SSZ. download_url
is an absolute URL. size_bytes is an integer, sha256 is a lowercase hexadecimal string, file_name is a string and
release_notes is a string or null. Treat versions as opaque identifiers.

Send If-None-Match with the metadata ETag to revalidate a cached response. An unchanged, currently accessible
representation returns 304. A missing, unpublished, hidden or withdrawn version returns 404 with error set to
not_found. Incomplete or unknown Downloads API paths also return this error. A missing package for an otherwise
accessible release returns 503 with error set to file_unavailable.
Retry after throttling with HTTP 429. HEAD includes the attachment headers, and a valid Range request returns
206 with the requested bytes. Private previews use Cache-Control private, no-store.

## Storage and operations

The private storage root defaults to storage/app/private/downloads. Set DOWNLOADS_STORAGE_ROOT to a persistent
absolute path outside the web root if required. Keep incoming and objects on the same filesystem because upload
finalization commits the verified object with a hard link. Include the objects and app database in backups.
**Maximum package size** under **System Settings → Media, Gallery & Downloads → Downloads** has a settings catalog
default of `512MiB`. The PHP configuration uses `1GiB` as its fallback while the setting has no synced default
or explicit value. The environment key is `MEDIA_GALLERY_DOWNLOADS_DOWNLOADS_MAX_PACKAGE_SIZE`. Set a positive
whole number of bytes or use a suffix such as `100MB`, `1GB`, `100MiB` or `1GiB`. Suffixes are case-insensitive.
**Keep older releases available** defaults to on. Its environment key is
`MEDIA_GALLERY_DOWNLOADS_DOWNLOADS_KEEP_OLDER_RELEASES`. PHP and Nginx need to accept 4 MiB requests plus
multipart overhead. Keep the storage root writable by PHP-FPM and ensure it can hold active and incomplete packages.

With DOWNLOADS_NGINX_ACCELERATION=false, Laravel handles transfer and byte ranges. To offload public files, install
the internal location below in the portal server block. Replace the alias with the objects directory under the
configured root. Provision read and traverse access for the Nginx worker on that path and newly created objects,
while keeping its access to unrelated private storage restricted. The local Compose Nginx configuration includes
this location. Enable DOWNLOADS_NGINX_ACCELERATION after testing GET, HEAD, Range, and direct location access.

```nginx
location ^~ /__laac/download-objects/ {
    internal;
    alias /var/www/laac/app/storage/app/private/downloads/objects/;
    default_type application/octet-stream;
    gzip off;
    expires -1;
}
```

The scheduler runs downloads:purge-expired daily. It removes stale partial uploads and superseded draft objects
after 24 hours and checks database references before deleting an object. An unavailable release file is logged
with its resource key and release ID. Restore that release's original bytes from backup and compare its SHA-256.
