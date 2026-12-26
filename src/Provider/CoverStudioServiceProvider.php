<?php

/*
 * This file is part of tryhackx/flarum-cover-studio.
 *
 * Copyright (c) TryHackX.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace TryHackX\CoverStudio\Provider;

use Flarum\Foundation\AbstractServiceProvider;
use Flarum\User\User;
use FoF\Upload\File;
use FoF\Upload\Repositories\FileRepository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Builder;
use TryHackX\CoverStudio\CoverStudioUserData;
use TryHackX\CoverStudio\DefaultImageService;
use TryHackX\CoverStudio\Support\AvatarApplyGuard;
use TryHackX\CoverStudio\Upload\CoverAwareFileRepository;
use TryHackX\CoverStudio\Upload\UploadedFileCleaner;

class CoverStudioServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(AvatarApplyGuard::class);
        $this->container->bind(FileRepository::class, CoverAwareFileRepository::class);
    }

    public function boot(Dispatcher $events): void
    {
        User::addGlobalScope('tryhackx-cover-studio', function (Builder $query): void {
            if (PHP_SAPI !== 'cli' || CoverStudioUserData::tableAvailable()) {
                $query->with('coverStudioData');
            }
        });

        $events->listen('eloquent.deleting: '.File::class, static function (File $file): void {
            if ($file->shared) {
                resolve(DefaultImageService::class)->fileChanged($file, true);
            }

            $covers = CoverStudioUserData::query()->where('cover_file_id', $file->id)->update(CoverStudioUserData::NO_COVER);
            $avatars = CoverStudioUserData::query()->where('avatar_file_id', $file->id)->update(CoverStudioUserData::NO_AVATAR);

            if ($covers + $avatars > 0) {
                CoverStudioUserData::purgeEmpty();
                resolve(UploadedFileCleaner::class)->deleteThumbnail($file);
            }
        });

        $events->listen('eloquent.updated: '.File::class, static function (File $file): void {
            if ($file->wasChanged(['url', 'thumbnail_url', 'hidden', 'shared'])) {
                self::fileUpdated($file);
            }
        });

        $events->listen('eloquent.deleting: '.User::class, static function (User $user): void {
            $user->loadMissing('coverStudioData');
        });

        $events->listen('eloquent.deleted: '.User::class, static function (User $user): void {
            $data = $user->coverStudioData;

            if ($data === null) {
                return;
            }

            $cleaner = resolve(UploadedFileCleaner::class);
            $cleaner->later($data->cover_file_id, $user->id);
            $cleaner->later($data->avatar_file_id, $user->id);
        });
    }

    private static function fileUpdated(File $file): void
    {
        $noLongerShared = $file->hidden || !$file->shared;

        if ($file->shared || $file->wasChanged('shared')) {
            resolve(DefaultImageService::class)->fileChanged($file, $noLongerShared);
        }

        if ($file->wasChanged(['url', 'thumbnail_url'])) {
            CoverStudioUserData::query()->where('cover_file_id', $file->id)->update(['cover_url' => $file->url, 'cover_thumb_url' => $file->thumbnail_url]);
            CoverStudioUserData::query()->where('avatar_file_id', $file->id)->update(['avatar_original_url' => $file->url]);
        }

        if ($file->wasChanged('hidden') && $file->hidden && $file->shared) {
            CoverStudioUserData::query()->where('cover_file_id', $file->id)->update(CoverStudioUserData::NO_COVER);
            CoverStudioUserData::purgeEmpty();
        }
    }
}
