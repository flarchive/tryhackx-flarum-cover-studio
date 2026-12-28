# Cover Studio

![License](https://img.shields.io/badge/license-MIT-blue.svg) [![Latest Stable Version](https://img.shields.io/packagist/v/tryhackx/flarum-cover-studio.svg)](https://packagist.org/packages/tryhackx/flarum-cover-studio) [![Donate: XMR · BTC · ETH](https://img.shields.io/badge/donate-XMR%20%C2%B7%20BTC%20%C2%B7%20ETH-f26822.svg)](https://github.com/TryHackX/flarum-cover-studio#support-the-project)

A [Flarum](https://flarum.org) extension for **profile covers whose visible part everyone can choose**, kept in the [FoF Upload](https://github.com/FriendsOfFlarum/upload) media manager. The same can be turned on for **avatars**.

![A profile with a cover](https://raw.githubusercontent.com/TryHackX/flarum-cover-studio/HEAD/assets/profile.webp)

## Support the project

Cover Studio is free and open source under the MIT license, written and maintained in spare time. If it is useful to you, please consider a donation. Any amount helps. Thank you!

<table>
  <thead>
    <tr><th>Currency</th><th>Network</th></tr>
  </thead>
  <tbody>
    <tr><td><b>Monero</b> (XMR)</td><td>Monero</td></tr>
    <tr><td colspan="2"><code>45hvee4Jv7qeAm6SrBzXb9YVjb8DkHtFtFh7qkDMxS9zYX3NRi1dV27MtSdVC5X8T1YVoiG8XFiJkh4p9UncqWGxHi4tiwk</code></td></tr>
    <tr><td><b>Bitcoin</b> (BTC)</td><td>Bitcoin (on-chain)</td></tr>
    <tr><td colspan="2"><code>bc1qncavcek4kknpvykedxas8kxash9kdng990qed2</code></td></tr>
    <tr><td><b>Ethereum</b> (ETH)</td><td>Ethereum (mainnet)</td></tr>
    <tr><td colspan="2"><code>0xa3d38d5Cf202598dd782C611e9F43f342C967cF5</code></td></tr>
  </tbody>
</table>

Send each coin only over the network named beside it; a transfer made over a different network may
never arrive. The same addresses are on the home page of
[tracker.tryhackx.org](https://tracker.tryhackx.org/), so each one can be checked against a second
source before you send.

## What it does

**Covers**
- Upload an image, pick one from *My Media*, or take one of the ready-made covers chosen by the administrator.
- The window shows two true previews, a computer and a phone. Drag the image in either one: the profile looks the same. Zoom from 0.5× to 4× with the slider, the mouse wheel, two fingers or the keyboard. Below 1× more of the image shows, with a blurred copy around it.
- A phone can have its own position.
- A large photo from a phone is scaled down in the browser before it is sent.
- Closing the window with an unsaved position offers to save it.
- Covers show on profiles and, if you like, on the card over a post author and in the [FoF User Directory](https://github.com/FriendsOfFlarum/user-directory). Cards and phones load the thumbnail. People who ask their system for less motion see a still image instead of an animated GIF.

![The window with two previews and the ready-made covers](https://raw.githubusercontent.com/TryHackX/flarum-cover-studio/HEAD/assets/window.webp)

**Avatars (off by default)**
- The original stays in the user's media, and the avatar can be moved and zoomed again at any time. It is cut on the server, so it stays a normal Flarum avatar in posts, e-mails and notifications.

**For administrators**
- Up to six default covers for people without one (each person always gets the same), a default avatar, and up to 24 ready-made covers.
- The space taken by covers and avatar originals, and a search for images that nobody uses, which you look through before deleting.

![The administration panel](https://raw.githubusercontent.com/TryHackX/flarum-cover-studio/HEAD/assets/panel.webp)

**For moderators** (the *edit user* permission)
- *Covers of users* in the account menu lists the newest covers.
- Taking a cover down asks when the person may set a new one: right away, in 7 days or never.

## What happens to the files

- A cover or avatar original is a normal FoF Upload file that belongs to the owner of the profile.
- An image **uploaded in the cover or avatar window** is deleted when it is replaced or removed, and with the account, also through `flarum/gdpr`. An image picked from *My Media* stays when it is replaced.
- An image that a post, a private message, a draft or a page of [Advanced Pages](https://github.com/TryHackX/flarum-advanced-pages) shows is never deleted this way. One used on another site is not noticed.
- Deleting the file in the media manager removes the cover. Deleting or hiding a shared file takes it out of the default and ready-made images.
- `php flarum fof:upload --cleanup` leaves covers and avatar originals alone.
- Watermarks and resizing set in FoF Upload apply to covers and avatars too.

## Requirements

- Flarum `^2.1`, [fof/upload](https://github.com/FriendsOfFlarum/upload) `^2.0.2`, PHP `^8.3`

## Installation and updates

```sh
composer require tryhackx/flarum-cover-studio     # update: composer update tryhackx/flarum-cover-studio
php flarum migrate
php flarum cache:clear
```

After an update from 2.3 or older run `php flarum cover-studio:refresh-urls --thumbnails` once: it draws the default avatar in its three small sizes and makes thumbnails for old WebP covers.

## Settings

| Setting | Default | What it does |
|---|---|---|
| Cover height on profiles | 220 px | The smallest height of the profile header with a cover. |
| Smallest cover height on phones | 160 px | The avatar, name and details take about 215 px, so a smaller number changes nothing. |
| Readability overlay | Gradient | A dark layer that keeps the text readable. |
| Covers on the card over a post author | On | |
| Covers in the user directory | On | Needs FoF User Directory. |
| “Change cover” button on your own profile | On | Without it the window is only in the profile menu. |
| Choose a cover from My Media | On | |
| Shrink large photos before they are sent | On | To 2400 px. Small files and animations stay as they are. |
| Separate position for phones | On | |
| Position of the avatar | Off | |
| Default covers, default avatar, ready-made covers | none | Kept in shared media. |
| Largest file | 2048 KB | For covers and default images. The lowest of this, FoF Upload's limit and the server's applies, and the window says which. Avatars have Flarum's own limit of 2 MB. |
| Covers and avatars per person per day | 30 | 0 turns it off. |

## Permissions

- **Set own profile cover**: members have it by default, even without FoF Upload's upload permission.
- Someone else's cover: the core *edit user* permission.
- Avatars follow Flarum's own rules: *Edit own avatar* for your own, *edit user* for others.

## Commands

- `php flarum cover-studio:refresh-urls [--thumbnails] [--dry-run]` writes the addresses of all covers, avatar originals and default images again. Run it **after changing the forum's address or CDN**.
- `php flarum cover-studio:migrate-sycho [--dry-run] [--force]` imports the covers of sycho/flarum-profile-cover. The old files and the `users.cover` column stay as they were. Disable the old extension once you have checked the result.

## Limits and safety

- JPEG, PNG, WebP and GIF, recognised by content. SVG and BMP are refused.
- Images above 24 megapixels (all frames of an animation together) are refused before they are decoded.
- 6 uploads a minute per person besides the daily limit, and 20 changes of the avatar's position a minute. Administrators have no limits.
- Only the owner's own files can be picked. The answer for a wrong file number never says whether such a file exists.
- The uncropped avatar original is visible to its owner and to people who may edit that user.

## Notes for developers

- `TryHackX\CoverStudio\Event\CoverChanged` is sent after a cover is set or removed, with the user, the person who did it and the file (null when removed).
- Cover data is in `cover_studio_user_data`, one row per person who has a cover, an avatar original or a block. It is read only when a page shows covers, for all people on that page in one query.
- `Api\UserCoverEndpoints` takes its services from the container inside the actions: endpoints are built while the URL generator is being made, so a constructor would go round in a circle.
- Files are watched on `deleting`, not `deleted`: afterwards the foreign keys have already emptied the columns.
- Upload limits count in the cache, because `created_at` of a file is in the database's time zone.
- The avatar's window and the previews use the same rule: *p* percent of the image lies on *p* percent of the frame.
- `.darkenBackground` must not get a `z-index`, or the profile menu on phones hides behind the header.
- Tests: `composer install`, `composer test:setup`, `composer test`, and `npm run check-typings` in `js`. Run them before every update of FoF Upload too: the extension replaces one method of its `FileRepository`.

## License

[MIT](LICENSE) © TryHackX
