<?php

/*
 * This file is part of tryhackx/flarum-cover-studio.
 *
 * Copyright (c) TryHackX.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use Flarum\Api\Resource\ForumResource;
use Flarum\Api\Resource\UserResource;
use Flarum\Extend;
use Flarum\Gdpr\Extend\UserData;
use Flarum\User\Event\AvatarChanged;
use Flarum\User\User;
use TryHackX\CoverStudio\Access\UserPolicy;
use TryHackX\CoverStudio\Api;
use TryHackX\CoverStudio\Console;
use TryHackX\CoverStudio\CoverStudioUserData;
use TryHackX\CoverStudio\Data\CoverStudio;
use TryHackX\CoverStudio\DefaultAvatarRenderer;
use TryHackX\CoverStudio\DefaultImageService;
use TryHackX\CoverStudio\Listener\ClearAvatarFocusOnExternalChange;
use TryHackX\CoverStudio\Provider\CoverStudioServiceProvider;
use TryHackX\CoverStudio\Support\UploadLimit;

$settings = (new Extend\Settings())
    ->default('tryhackx-cover-studio.max_size', 2048)
    ->default('tryhackx-cover-studio.uploads_per_day', 30)
    ->default('tryhackx-cover-studio.cover_height', 220)
    ->default('tryhackx-cover-studio.cover_height_mobile', 160)
    ->default('tryhackx-cover-studio.overlay', 'gradient')
    ->default('tryhackx-cover-studio.show_on_popover', true)
    ->default('tryhackx-cover-studio.show_on_directory', true)
    ->default('tryhackx-cover-studio.profile_button', true)
    ->default('tryhackx-cover-studio.media_picker', true)
    ->default('tryhackx-cover-studio.shrink_photos', true)
    ->default('tryhackx-cover-studio.phone_position', true)
    ->default('tryhackx-cover-studio.avatar_focus', false)
    ->default('tryhackx-cover-studio.default_covers', '[]')
    ->default('tryhackx-cover-studio.default_avatars', '[]')
    ->default('tryhackx-cover-studio.gallery', '[]');

foreach (['show_on_popover', 'show_on_directory', 'profile_button', 'media_picker', 'shrink_photos', 'phone_position', 'avatar_focus'] as $name) {
    $settings->serializeToForum("tryhackx-cover-studio.$name", "tryhackx-cover-studio.$name", 'boolval');
}

$settings
    ->serializeToForum('tryhackx-cover-studio.cover_height', 'tryhackx-cover-studio.cover_height', 'intval')
    ->serializeToForum('tryhackx-cover-studio.cover_height_mobile', 'tryhackx-cover-studio.cover_height_mobile', 'intval')
    ->serializeToForum('tryhackx-cover-studio.max_size', 'tryhackx-cover-studio.max_size', fn () => resolve(UploadLimit::class)->cover())
    ->serializeToForum('tryhackx-cover-studio.avatar_max_size', 'tryhackx-cover-studio.avatar_max_size', fn () => resolve(UploadLimit::class)->avatar())
    ->serializeToForum('tryhackx-cover-studio.overlay', 'tryhackx-cover-studio.overlay', fn ($value) => in_array($value, ['none', 'gradient', 'darken'], true) ? $value : 'gradient')
    ->serializeToForum('tryhackx-cover-studio.default_covers', 'tryhackx-cover-studio.default_covers', fn () => resolve(DefaultImageService::class)->list('cover')->all())
    ->serializeToForum('tryhackx-cover-studio.default_avatar', DefaultAvatarRenderer::KEY, fn () => resolve(DefaultImageService::class)->avatarForForum());

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        ->jsDirectory(__DIR__.'/js/dist/forum')
        ->css(__DIR__.'/less/forum.less')
        ->route('/cover-studio/recent', 'cover-studio.recent'),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js')
        ->css(__DIR__.'/less/admin.less'),

    new Extend\Locales(__DIR__.'/locale'),

    $settings,

    (new Extend\Model(User::class))
        ->hasOne('coverStudioData', CoverStudioUserData::class, 'user_id'),

    (new Extend\ApiResource(UserResource::class))
        ->fields(Api\UserCoverFields::class)
        ->endpoints(Api\UserCoverEndpoints::class),

    (new Extend\ApiResource(ForumResource::class))
        ->fields(Api\ForumFields::class),

    (new Extend\Policy())
        ->modelPolicy(User::class, UserPolicy::class),

    (new Extend\Event())
        ->listen(AvatarChanged::class, ClearAvatarFocusOnExternalChange::class),

    (new Extend\ServiceProvider())
        ->register(CoverStudioServiceProvider::class),

    (new Extend\Console())
        ->command(Console\MigrateSychoCommand::class)
        ->command(Console\RefreshUrlsCommand::class),

    (new Extend\Conditional())
        ->whenExtensionEnabled('flarum-gdpr', fn () => [
            (new UserData())->addType(CoverStudio::class),
        ]),

    (new Extend\Routes('api'))
        ->post('/cover-studio/default/{kind}', 'coverStudio.default.set', Api\DefaultImageController::class)
        ->patch('/cover-studio/default/{kind}', 'coverStudio.default.reposition', Api\DefaultImageController::class)
        ->delete('/cover-studio/default/{kind}', 'coverStudio.default.remove', Api\DefaultImageController::class)
        ->post('/cover-studio/gallery', 'coverStudio.gallery.add', Api\GalleryController::class)
        ->delete('/cover-studio/gallery/{id:[0-9]+}', 'coverStudio.gallery.remove', Api\GalleryController::class)
        ->get('/cover-studio/recent', 'coverStudio.recent', Api\RecentCoversController::class)
        ->get('/cover-studio/storage', 'coverStudio.storage', Api\StorageController::class)
        ->post('/cover-studio/storage', 'coverStudio.storage.delete', Api\StorageController::class),
];
