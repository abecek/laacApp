# Character Avatars and Backgrounds

Character images belong to LAAC, not TFS. They are independent of engine outfits and starter-template previews.
My Account → character actions → **Set Avatar** / **Set Background** opens a modal with private current-image
preview, file constraints, new-image preview, Save, and Remove current image. Uploading does not save automatically.
The native dialog traps focus, supports Escape/backdrop dismissal, scrolls within the viewport, and uses touch-sized
controls. Closing or switching characters clears the selected upload and errors.
After a successful Save, the success message stays visible for four seconds and the modal closes automatically.
Failed saves never start that timer. A new file selection, another upload/action, closing or reopening the modal
cancels any pending close, so a previous save cannot interrupt the next edit.

The avatar replaces the shield on the public profile, retaining the rounded border and responsive 48/64-pixel frame.
Removing it restores the shield. The background is layered only beneath avatar/name/identity badges, at 80% opacity
without an additional brightness filter. Its radial mask keeps the central 50% opaque and fades toward 100%.
Avatar and identity content use explicit foreground layers. The image does not cover Outfit, the statistics grid,
or the rest of the page.

## Setup and configuration

```bash
bin/artisan migrate
bin/artisan db:seed --class=AdminPermissionSeeder
```

Use these optional `.env` values, also listed in `.env.example`:

```dotenv
GAME_ACCOUNTS_CHARACTERS_PROFILE_IMAGES_ENABLED=true
GAME_ACCOUNTS_CHARACTERS_PROFILE_IMAGES_AVATAR_EDGE_PX=64
GAME_ACCOUNTS_CHARACTERS_PROFILE_IMAGES_AVATAR_MAX_SIZE=256KiB
GAME_ACCOUNTS_CHARACTERS_PROFILE_IMAGES_BACKGROUND_MAX_WIDTH_PX=326
GAME_ACCOUNTS_CHARACTERS_PROFILE_IMAGES_BACKGROUND_MAX_HEIGHT_PX=150
GAME_ACCOUNTS_CHARACTERS_PROFILE_IMAGES_BACKGROUND_MAX_SIZE=1MiB
GAME_ACCOUNTS_CHARACTERS_PROFILE_IMAGES_ALLOWED_FORMATS=png,jpeg,webp
GAME_ACCOUNTS_CHARACTERS_ADVANCED_PROFILE_IMAGE_UPLOADS_PER_MINUTE=10
```

An avatar must have exactly the configured square dimensions. Background dimensions are maxima, not an exact-size
requirement; smaller positive dimensions are accepted. No automatic crop or resize is applied to owner uploads.
Limits apply to both input bytes and sanitized output bytes. The maximum avatar side is 1024; background sides are
bounded to 4096, and each slot's byte setting to 10240 KB. Format configuration is a non-empty, comma-separated
subset of `png,jpeg,webp`. Invalid configuration fails closed. Rendering remains responsive; upload dimensions are
not a fixed-width page layout. Changing these limits does not resize or invalidate images already stored.

Refresh cached configuration and long-running processes after changes. Disabling the feature disables owner actions,
hides images on public profiles, and rejects their public URLs; admin moderation and orphan cleanup remain available.
Private file storage must survive releases and be backed up alongside the application database. Never expose the
`character-images` directory through a public disk or symlink.

## Validation and authorization

- Verified Active owners need an active, source-compatible game-account link. Ownership, source identity, missing
  source state, and deletion locks are checked again under database locks before publication. Credential management
  is not required because this feature never writes to TFS. Hidden/protected characters can still have private previews.
- Pending deletion, missing source, banned/unverified owners, unrelated users, and source/account mismatches cannot
  change images. Removing an image uses the same owner access checks and shared mutation rate limit.
- Both actual MIME and image headers are checked. Byte, dimension and pixel-allocation limits are enforced before
  GD decoding. Only JPEG, PNG and WebP raster pixels are re-encoded, stripping metadata and trailing payloads.
  SVG, GIF, malformed files, and animated PNG/WebP are rejected. Animation-marker detection is conservative: a marker
  anywhere in the uploaded container is rejected. Original names and file contents are never used as storage paths.
- Livewire provides immediate file feedback; application-service validation remains authoritative. Forms use themed
  errors, not browser-required-field popups. Temporary previews use Livewire's signed preview mechanism.
- Owner mutations share a per-user minute allowance across both slots and upload/remove operations.
- Stored images are private. Public URLs use opaque ULIDs and recheck current public character eligibility and
  owner/source association on every request. Owner and admin previews use authenticated routes. Responses specify
  MIME, `nosniff`, `no-store`, same-origin resource policy and a sandbox CSP. Retired references return 404.

There is no automated content moderation. Operators remove inappropriate images through admin actions.

## Admin preview and removal

**Users → Game Characters** and **Public Users → View → Game Characters** share Avatar and Background thumbnails.
Clicking a thumbnail opens its authenticated full-size preview. Viewing requires `public.users.view`.
The Actions menu offers separate **Remove avatar** and **Remove background** confirmation actions, requiring
`game.characters.images.manage` in addition to user-view access. Moderation remains possible during bans and
pending deletion, even with the feature disabled or upload dimension/format settings invalid.
Removal does not change source data, public visibility, or deletion state. It is not an admin upload feature.

## Persistence, failures and cleanup

`character_profile_images` stores a generated private path, MIME, size, dimensions and the original scoped owner/source
identity. A staged row exists before the file is written. After successful encoding/storage, a local transaction
locks current state, retires the previous reference, attaches the new one, and inserts `character_image_audit`.
The audit records character, kind, action (`upload`, `remove`, `admin_remove`), actor IDs and UTC timestamp.
Publication/audit failure rolls back the reference switch, preserving the previous image. Operational failures caught
by the modal are reported through Laravel's exception handler while the form displays a sanitized error.

Replaced, removed and failed/staged files remain private and are cleaned later. Laravel Scheduler runs this hourly:

```bash
bin/artisan game:characters:cleanup-images
```

Each run handles at most 100 old records, with a minimum one-hour grace period and attachment recheck under lock.
An ordinary filesystem deletion failure retains metadata for retry and makes the command return failure. A throwing
storage/database adapter also fails the command. Hard deletion of a character detaches the image FK, preserving cleanup
metadata. No broad directory scan is used and active files are never intentionally deleted.

Character sync does not write image records. Rename preserves images; source/account mismatches suppress them rather
than transferring them to a new owner. Such mismatched attached records remain private for operator moderation.
An out-of-band source restore that reuses the same TFS character ID/account ID without changing LAAC's projection row
cannot be distinguished from the original character: source incarnation tracking is not implemented.

## Functional checks and fixtures

Six generated PNGs and their prompts are in [the fixture directory](../tests/Fixtures/character-images/README.md).
They are test assets only, never automatically assigned to characters or published as static site assets.

1. On an eligible account, upload each avatar/background through the respective modal. Confirm explicit Save,
   current/new previews, themed success, correct profile placement, readable text, shield border, and faded edges.
2. Replace each image and remove each independently. Other characters and the other slot must remain unchanged.
   After removal the old URL must return 404 immediately; the physical file may await cleanup.
3. Reject 63×64/65×64 avatars, backgrounds beyond the configured maxima, oversize bytes, SVG/GIF, renamed non-images,
   and animated images. A rejected upload must not replace the saved image. Empty Save must not open browser errors.
4. Change avatar size/background maxima and format subset, refresh configuration, and verify modal hints and backend
   limits agree. Disable the feature: no broken public images; admin previews/removals still work.
5. Verify an unrelated account, banned/unverified owner, pending-deletion character, and missing-source row cannot
   upload/remove/preview as owner. Hide a character and verify public image URLs return 404 while its owner preview works.
6. In both admin grids, inspect previews and separately remove images. An admin without the manage permission must
   not see removal actions and must also fail a direct action call. Check the image audit, not TFS, for changes.
7. At 360/390-pixel widths and desktop, test the modal with the keyboard open, long character names, file errors,
   upload in progress, Escape, backdrop, scrolling and focus. Confirm header/background never overflow into Outfit.
8. Allow the one-hour grace period and run cleanup after replace/remove/hard deletion. Active images must remain.
   Repeat normal character sync and verify images are preserved; no fixture contains an automatic DB assignment.
