# Changelog

All notable changes to `tryhackx/flarum-cover-studio` are documented here.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/).

## 2.4.6 - 2026-12-28

### Changed
- The list of unused images in the admin panel, and deleting them, reads the texts of the forum once for up to 50 images, not once for every image. With 50 images and 20,000 posts it takes about half a second, it was about 40.
- The file of a replaced cover or avatar is looked for in posts, private messages, pages and drafts in the same faster way before it is deleted.

## 2.4.5 - 2026-12-28

### Changed
- The part that stores pictures is made once and used again, not made anew each time it is needed. Covers and avatars work as before.

## 2.4.4 - 2026-12-27

### Changed
- Every address of the API that changes a cover or an avatar says itself who may use it, with `authenticated()` and `can()` of Flarum. The rules are the same as before, and somebody whose cover is blocked still reads why.
- The new ability `changeCover` tells who may change a cover, no matter whether it is blocked. `setCover` stays as it was.
- The covers to choose from no longer load the code for uploading files on every page of the forum.
- README: when the covers are read from the database.

## 2.4.3 - 2026-12-27

### Changed
- Covers and avatar positions are read from the database only when a page shows them, and then for all people on it in one query. Until now every reading of users asked for them, also where nobody saw them.
- An avatar made from a picture kept on another server (S3, a CDN) waits for it 8 seconds at most, it was 15.
- When the cache of the forum does not work, the log says that the limits of uploads are off.
- The package from Packagist contains the sources of the scripts (`js/src`), not only the built files.
- The tools that build the scripts are up to date, `npm audit` reports nothing.
- `composer.json` names `flarum/gdpr` as an extension that this one works with when it is there.

## 2.4.2 - 2026-12-26

### Changed
- README: a button at the top leads to *Support the project*.
- Nothing in the code has changed.

## 2.4.1 - 2026-12-26

- The README has pictures.
- The icons on the tabs of the panel are in line with their names.

## 2.4.0 - 2026-12-26

### New
- The cover window shows two true previews, a computer and a phone, and both can be dragged. Two fingers zoom, a touchpad no longer jumps, and an unsaved position can be saved after the window is closed.
- Phones can have their own position.
- Large photos are scaled down in the browser before they are sent.
- A “Change cover” button on your own profile.
- Ready-made covers chosen by the administrator, and up to six default covers instead of one.
- Moderators have a list of the newest covers and can block new ones for 7 days or for good.
- The panel shows how much space covers take and finds images that nobody uses.
- Command `cover-studio:refresh-urls` for a new forum address or CDN, and event `CoverChanged` for other extensions.
- `flarum/gdpr` exports and deletes covers and avatar originals.

### Fixed
- **FoF Upload's cleanup command no longer deletes covers and avatar originals.**
- An image uploaded in the cover or avatar window leaves the disk when it is replaced or removed, and with the account. An image shown in a post or a message stays.
- Zooming out really shows more of the image, and the saved avatar looks like the preview. Animated avatars keep moving when zoomed out and are saved many times faster.
- Deleting or hiding a shared file takes it out of the default images, instead of leaving a broken picture on every profile.
- Phones load the thumbnail of a cover, WebP covers get thumbnails, and the default avatar is drawn once in three small sizes.
- The window names the limit that really applies and stops a too large file before it is sent.
- A moderator can take a cover down without having the permission to set an own one.
- The import from sycho/flarum-profile-cover no longer skips people on forums with more than a thousand covers.
- “Remove” is readable in the light theme, the panel shows texts instead of their keys, and an image that cannot be loaded says so.

### Changed
- Requires Flarum `^2.1` and fof/upload `^2.0.2`.
- Texts shared by the forum and the panel moved to `tryhackx-cover-studio.lib.editor`. Language packs have to move them too.
- The donation window is now a link to the README. The classes `CoverStudio-SupportModal*`, `CoverStudio-defaultSetting*` and `CoverStudio-defaultCover` are gone.

**After updating:** `php flarum migrate`, then once `php flarum cover-studio:refresh-urls --thumbnails`.

## 2.3.1 - 2026-10-20

### Fixed
- The upload limit (6 per minute per profile owner) no longer blocks covers and
  avatars for hours. It used to count the owner's files from fof/upload's
  `created_at`, which the database fills in its own (server-local) time while
  Flarum runs in UTC — on a server two hours ahead of UTC every upload of the
  last two hours counted, post attachments included. The limit is now kept in
  the cache and counts only uploads made through Cover Studio.
- `php flarum cover-studio:migrate-sycho` crashed on Flarum 2 ("Call to a
  member function compileColumns() on null"): the schema builder is now taken
  from the database connection. Imported files get their `created_at` from the
  database, like every other fof/upload file.
- The admin "Choose from shared media" picker for the default cover / avatar
  lists only the image types that can actually be used (JPEG, PNG, WebP, GIF);
  picking an SVG or BMP used to end with "This file cannot be used".

No migration required.

## 2.3.0 - 2026-10-20

### Security
- Avatar changes made through Cover Studio (upload, "choose from My Media",
  focal point / zoom) now follow core's `editAvatar` ability, introduced in
  Flarum 2.0: the *Edit own avatar* permission (`user.editAvatar`) for your
  own avatar, the *edit user* ability for someone else's. Previously any
  registered user could change their own avatar through these endpoints even
  after the forum revoked *Edit own avatar*.
- Avatar re-crops that do not upload a file (focal point / zoom changes,
  picking an existing media file) are limited to 20 per minute per user
  (admins exempt). Each re-crop decodes the stored original, so they were the
  one heavy operation without a ceiling.

### Fixed
- A failed move of the upload into fof/upload's temp directory (full disk,
  permissions) now returns a validation error instead of a server error.

### Changed
- Requires Flarum `^2.0.2` and fof/upload `^2.0` (stable releases).

No migration required.

## 2.2.1 - 2026-07-04

### Fixed
- The avatar-focus guard is now a request-scoped, container-managed instance
  instead of a `static` property. Under persistent-process servers (Octane /
  RoadRunner / Swoole) a worker terminated mid-re-crop could previously leave
  the flag set, silently disabling the "clear the stored avatar original on an
  external avatar change" listener for the rest of that worker's life. No effect
  under standard PHP-FPM, where the flag was already reset per request.

### Internal
- `Focus` is now an injectable service (translator injected via the constructor)
  instead of reaching into the container with `resolve()` on its error path,
  making focal-point parsing unit-testable in isolation.
- `MigrateSychoCommand` injects `Illuminate\Database\Schema\Builder` for its
  schema-introspection check instead of `Illuminate\Database\ConnectionInterface`,
  per Flarum convention.

No migration required.

## 2.2.0 - 2026-07-04

### Performance
- Cover and avatar focal-point data has moved off the `users` table into a
  dedicated, sparse **`cover_studio_user_data`** companion table (keyed by
  `user_id`). The eleven columns previously added to `users` widened every row
  on a table that is read — and whose authors are serialized — on nearly every
  page; on large forums (hundreds of thousands to millions of users) that hurt
  buffer-pool efficiency and cold reads. A row now exists only for users who
  actually set a cover or avatar original, and it is eager-loaded on every user
  query in a single batched `WHERE user_id IN (…)`, so serialization stays free
  of N+1 queries. **Run `php flarum migrate` when updating** — existing data is
  copied across automatically and the old columns are dropped; the migration is
  reversible.

### Fixed
- `cover-studio:migrate-sycho` never generated cover thumbnails during a real
  (non-dry-run) import: the per-user closure used `$makeThumbs` /
  `$thumbMaxWidth` without capturing them, so the `fof-upload.generateThumbnails`
  setting was silently ignored. Imported covers now get thumbnails as intended.

### Changed
- Pinned the `fof/upload` dependency to `^2.0.0-beta.5` (was `*`), so a future
  major release can no longer silently break the upload bridge.
- Removed the MySQL-only `->unsigned()` modifier from the decimal focal-point /
  zoom columns for correct schema portability on PostgreSQL and SQLite (the
  valid ranges are already enforced in application code).

### Internal
- The Guzzle HTTP client used to fetch remote-adapter files is now injected
  instead of constructed inline (mockable, container-configurable), and the
  fof/upload local-storage path is centralized in one method.
- `MigrateSychoCommand::handle()` (162 lines) was split into focused private
  methods. No behavior change beyond the thumbnail fix above.

## 2.1.0 - 2026-07-04

### Added
- **Default cover** and **default avatar** are now managed through the same
  focal-point editor modal used on profiles, instead of a plain URL field.
  Admins can upload an image or pick one from the FoF Upload **shared media**
  library, reposition it (drag + zoom 0.5×–4×) and remove it. Uploads are stored
  as shared files. The default avatar is shown (client-side) for users who have
  not set their own, with core's letter avatar kept as the ultimate fallback.

### Changed
- The `Default cover URL` admin text field was replaced by the new default-cover
  editor. Any previously configured URL keeps working and is shown in the editor.

### Backend
- New admin-only endpoints `POST|PATCH|DELETE /api/cover-studio/default/{kind}`
  (`kind` = `cover` | `avatar`) and settings
  `default_{cover,avatar}_{url,focus_x,focus_y,zoom}`. No migration required.

## 2.0.2 - 2026-07-03

### Fixed
- The user-controls dropdown (the `⋮` badge, `.UserCard-controls`) was hidden
  behind the top navigation bar on phones when a cover was present. CoverStudio
  gave `.darkenBackground` a `z-index`, which turned it into a stacking context
  and trapped the dropdown below the fixed `.App-navigation` bar. The `z-index`
  is now dropped (DOM order already keeps `.darkenBackground` above the cover
  layers), so core's phone promotion of the dropdown to `z-index: var(--zindex-
  header) + 1` works again and the badge floats above the nav bar. LESS-only fix
  — no JS rebuild and no migration.

## 2.0.1 - 2026-07-03

### Added
- **Support Development** button with a donation modal (XMR / BTC / ETH),
  shown at the top of the admin settings page. Addresses can be copied with one
  click.

## 2.0.0 - 2026-07-03

### Added
- Initial public release: profile covers with a repositionable focal point
  ("pos-crop") and zoom (0.5×–4×), integrated with FoF Upload's "My Media"
  manager. Optional focal-point editing for avatars, a readability overlay
  (gradient / darken / none), a default cover URL, and an optional migration
  from `sycho/flarum-profile-cover`.
