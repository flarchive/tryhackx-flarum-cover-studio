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

use Flarum\Foundation\DispatchEventsTrait;
use Flarum\Foundation\ValidationException;
use Flarum\Image\ImageResolution;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\AvatarUploader;
use Flarum\User\AvatarValidator;
use Flarum\User\Event\AvatarSaving;
use Flarum\User\User;
use FoF\Upload\File;
use Illuminate\Contracts\Events\Dispatcher;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use Psr\Http\Message\UploadedFileInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use TryHackX\CoverStudio\Support\AvatarApplyGuard;
use TryHackX\CoverStudio\Support\AvatarCropper;
use TryHackX\CoverStudio\Support\Focus;
use TryHackX\CoverStudio\Support\RateCounter;
use TryHackX\CoverStudio\Support\UploadLimit;
use TryHackX\CoverStudio\Upload\UploadBridge;
use TryHackX\CoverStudio\Upload\UploadedFileCleaner;

class AvatarFocusService
{
    use DispatchEventsTrait;

    protected const RECROPS_PER_MINUTE = 20;

    public function __construct(
        protected Dispatcher $events,
        protected SettingsRepositoryInterface $settings,
        protected AvatarValidator $validator,
        protected AvatarUploader $avatarUploader,
        protected ImageManager $imageManager,
        protected UploadBridge $bridge,
        protected TranslatorInterface $translator,
        protected Focus $focus,
        protected AvatarApplyGuard $applyGuard,
        protected RateCounter $counter,
        protected UploadedFileCleaner $cleaner,
        protected AvatarCropper $cropper,
        protected UploadLimit $limit
    ) {
    }

    public function uploadAndSet(User $actor, User $user, UploadedFileInterface $file, mixed $focusX, mixed $focusY, mixed $zoom = null): User
    {
        $this->assertAllowed($actor, $user);

        if ($file->getError() === UPLOAD_ERR_OK && (int) $file->getSize() > $this->limit->avatar() * 1024) {
            throw new ValidationException([
                'avatar' => $this->translator->trans('tryhackx-cover-studio.api.too_large', ['{max}' => $this->limit->avatar()]),
            ]);
        }

        $this->validator->assertImageValid('avatar', $file);

        $stream = $file->getStream();
        $uploaded = (string) $stream;

        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        $x = $this->focus->parse($focusX);
        $y = $this->focus->parse($focusY);
        $z = $this->focus->parseZoom($zoom);
        $fofFile = $this->bridge->uploadImage($file, $actor, $user);

        try {
            return $this->applyCrop($actor, $user, $fofFile, $x, $y, $z, $uploaded);
        } catch (\Throwable $e) {
            $this->cleaner->later($fofFile->id, $user->id);

            throw $e;
        }
    }

    public function attachExisting(User $actor, User $user, mixed $fileId, mixed $focusX, mixed $focusY, mixed $zoom = null): User
    {
        $this->assertAllowed($actor, $user);
        $this->assertNotRecroppingTooFast($actor);

        return $this->applyCrop(
            $actor,
            $user,
            $this->bridge->resolveUserImage($fileId, $user),
            $this->focus->parse($focusX),
            $this->focus->parse($focusY),
            $this->focus->parseZoom($zoom)
        );
    }

    public function setFocus(User $actor, User $user, mixed $focusX, mixed $focusY, mixed $zoom = null): User
    {
        $this->assertAllowed($actor, $user);
        $this->assertNotRecroppingTooFast($actor);

        $data = $user->coverStudioData;
        $file = $data?->avatar_file_id ? File::query()->find($data->avatar_file_id) : null;

        return $this->applyCrop(
            $actor,
            $user,
            $file ?? throw $this->failure('no_original'),
            $this->focus->parse($focusX, $data->avatar_focus_x ?? Focus::DEFAULT),
            $this->focus->parse($focusY, $data->avatar_focus_y ?? Focus::DEFAULT),
            $this->focus->parseZoom($zoom, $data->avatar_zoom ?? Focus::ZOOM_DEFAULT)
        );
    }

    protected function applyCrop(User $actor, User $user, File $file, float $x, float $y, float $z, ?string $uploaded = null): User
    {
        $image = $this->readImage($this->bridge->readFileContents($file) ?? $uploaded ?? throw $this->failure('original_unreadable'));

        $this->applyGuard->begin();

        try {
            $this->events->dispatch(new AvatarSaving($user, $actor, $image));
            $this->store($user, $this->cropper->square($image, $x, $y, $z));

            $data = CoverStudioUserData::forUser($user);
            $same = $data->avatar_file_id === $file->id;
            $old = $data->avatar_own && !$same ? $data->avatar_file_id : null;

            $data->avatar_own = $uploaded !== null || ($data->avatar_own && $same);
            $data->avatar_file_id = $file->id;
            $data->avatar_original_url = $file->url;
            $data->avatar_focus_x = $x;
            $data->avatar_focus_y = $y;
            $data->avatar_zoom = $z;
            $data->saveOrPurge();

            $user->save();
            $this->cleaner->later($old, $user->id);
            $this->dispatchEventsFor($user, $actor);
        } finally {
            $this->applyGuard->end();
        }

        return $user;
    }

    protected function store(User $user, ImageInterface $square): void
    {
        $variant = fn (int $size): ?ImageInterface => $size === 100 || $square->width() >= $size ? (clone $square)->cover($size, $size) : null;

        $this->avatarUploader->uploadPresized($user, $variant(100), $variant(200), $variant(300));
    }

    protected function readImage(string $bytes): ImageInterface
    {
        $pixels = class_exists(ImageResolution::class)
            ? ImageResolution::of($bytes)?->pixels
            : (($info = @getimagesizefromstring($bytes)) ? $info[0] * $info[1] : null);

        if ($pixels === null || $pixels > $this->validator->getMaxResolution()) {
            throw $this->failure('original_unreadable');
        }

        try {
            return $this->imageManager->read($bytes);
        } catch (\Throwable) {
            throw $this->failure('original_unreadable');
        }
    }

    protected function assertAllowed(User $actor, User $user): void
    {
        if (!$this->settings->get('tryhackx-cover-studio.avatar_focus')) {
            throw $this->failure('avatar_focus_disabled');
        }

        $actor->assertRegistered();
        $actor->assertCan('setAvatarFocus', $user);
    }

    protected function assertNotRecroppingTooFast(User $actor): void
    {
        if (!$actor->isAdmin() && $this->counter->hit('recrops', $actor->id, 60) > self::RECROPS_PER_MINUTE) {
            throw $this->failure('too_many_changes');
        }
    }

    protected function failure(string $reason): ValidationException
    {
        return new ValidationException(['avatar' => $this->translator->trans("tryhackx-cover-studio.api.$reason")]);
    }
}
