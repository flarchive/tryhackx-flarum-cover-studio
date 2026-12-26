<?php

/*
 * This file is part of tryhackx/flarum-cover-studio.
 *
 * Copyright (c) TryHackX.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace TryHackX\CoverStudio;

use Carbon\Carbon;
use Flarum\Foundation\ValidationException;
use Flarum\User\User;
use FoF\Upload\File;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Http\Message\UploadedFileInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use TryHackX\CoverStudio\Event\CoverChanged;
use TryHackX\CoverStudio\Support\Focus;
use TryHackX\CoverStudio\Upload\UploadBridge;
use TryHackX\CoverStudio\Upload\UploadedFileCleaner;

class CoverService
{
    public const LOCK_FOREVER = '9999-12-31 00:00:00';

    public function __construct(
        protected Dispatcher $events,
        protected CoverValidator $validator,
        protected UploadBridge $bridge,
        protected TranslatorInterface $translator,
        protected Focus $focus,
        protected UploadedFileCleaner $cleaner,
        protected Gallery $gallery
    ) {
    }

    public function uploadAndSet(User $actor, User $user, UploadedFileInterface $file, mixed $focusX, mixed $focusY, mixed $zoom = null): User
    {
        $this->assertCan($actor, $user);
        $this->validator->assertImageValid('cover', $file);

        $position = $this->position($focusX, $focusY, $zoom);
        $fofFile = $this->bridge->uploadImage($file, $actor, $user);

        try {
            $this->apply($actor, $user, $fofFile, $position, true);
        } catch (\Throwable $e) {
            $this->cleaner->later($fofFile->id, $user->id);

            throw $e;
        }

        return $user;
    }

    public function attachExisting(User $actor, User $user, mixed $fileId, mixed $focusX, mixed $focusY, mixed $zoom = null): User
    {
        $this->assertCan($actor, $user);
        $this->apply($actor, $user, $this->bridge->resolveUserImage($fileId, $user), $this->position($focusX, $focusY, $zoom), false);

        return $user;
    }

    public function attachFromGallery(User $actor, User $user, mixed $fileId, mixed $focusX, mixed $focusY, mixed $zoom = null): User
    {
        $this->assertCan($actor, $user);
        $this->apply($actor, $user, $this->gallery->file($fileId), $this->position($focusX, $focusY, $zoom), false);

        return $user;
    }

    /**
     * @param array<string, mixed> $body
     */
    public function setFocus(User $actor, User $user, array $body): User
    {
        $this->assertCan($actor, $user);

        $data = $user->coverStudioData;

        if ($data === null || !$data->cover_file_id) {
            throw new ValidationException([
                'cover' => $this->translator->trans('tryhackx-cover-studio.api.no_cover'),
            ]);
        }

        $data->cover_focus_x = $this->focus->parse($body['focusX'] ?? null, $data->cover_focus_x ?? Focus::DEFAULT);
        $data->cover_focus_y = $this->focus->parse($body['focusY'] ?? null, $data->cover_focus_y ?? Focus::DEFAULT);
        $data->cover_zoom = $this->focus->parseZoom($body['zoom'] ?? null, $data->cover_zoom ?? Focus::ZOOM_DEFAULT);

        if (array_key_exists('phone', $body)) {
            [$data->cover_phone_x, $data->cover_phone_y, $data->cover_phone_zoom] = $this->focus->parsePhone($body['phone']) ?? [null, null, null];
        }

        $data->saveOrPurge();

        return $user;
    }

    public function remove(User $actor, User $user, mixed $lockDays = null): User
    {
        $this->assertCan($actor, $user);

        $until = $this->lockUntil($actor, $user, $lockDays);
        $data = $user->coverStudioData;
        $had = $data?->cover_file_id;

        if ($data === null && $until === null) {
            return $user;
        }

        $data ??= CoverStudioUserData::forUser($user);
        $old = $data->cover_own ? $had : null;

        $data->fill(CoverStudioUserData::NO_COVER);
        $data->cover_changed_at = Carbon::now();
        $data->cover_locked_until = $until ?? $data->cover_locked_until;
        $data->saveOrPurge();
        $this->cleaner->later($old, $user->id);

        if ($had !== null) {
            $this->events->dispatch(new CoverChanged($user, $actor, null));
        }

        return $user;
    }

    public function unlock(User $actor, User $user): User
    {
        $actor->assertRegistered();
        $actor->assertCan('edit', $user);

        if ($user->coverStudioData !== null) {
            $user->coverStudioData->cover_locked_until = null;
            $user->coverStudioData->saveOrPurge();
        }

        return $user;
    }

    /**
     * @param array{float, float, float} $position
     */
    protected function apply(User $actor, User $user, File $file, array $position, bool $own): void
    {
        $data = CoverStudioUserData::forUser($user);
        $same = $data->cover_file_id === $file->id;
        $old = $data->cover_own && !$same ? $data->cover_file_id : null;

        $data->cover_own = $own || ($data->cover_own && $same);
        $data->cover_file_id = $file->id;
        $data->cover_url = $file->url;
        $data->cover_thumb_url = $file->thumbnail_url;
        [$data->cover_focus_x, $data->cover_focus_y, $data->cover_zoom] = $position;
        $data->cover_phone_x = $data->cover_phone_y = $data->cover_phone_zoom = null;
        $data->cover_changed_at = Carbon::now();
        $data->saveOrPurge();

        $this->cleaner->later($old, $user->id);
        $this->events->dispatch(new CoverChanged($user, $actor, $file));
    }

    /**
     * @return array{float, float, float}
     */
    protected function position(mixed $x, mixed $y, mixed $zoom): array
    {
        return [$this->focus->parse($x), $this->focus->parse($y), $this->focus->parseZoom($zoom)];
    }

    protected function assertCan(User $actor, User $user): void
    {
        $actor->assertRegistered();

        if ($actor->id === $user->id && $user->coverStudioData?->coverLocked()) {
            throw new ValidationException([
                'cover' => $this->translator->trans('tryhackx-cover-studio.api.cover_locked'),
            ]);
        }

        $actor->assertCan('setCover', $user);
    }

    protected function lockUntil(User $actor, User $user, mixed $days): ?Carbon
    {
        if ($actor->id === $user->id || !is_numeric($days) || (int) $days === 0) {
            return null;
        }

        return (int) $days < 0 ? Carbon::parse(self::LOCK_FOREVER) : Carbon::now()->addDays(min((int) $days, 3650));
    }
}
