<?php

/*
 * This file is part of tryhackx/flarum-cover-studio.
 *
 * Copyright (c) TryHackX.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace TryHackX\CoverStudio\Upload;

use Flarum\Foundation\ValidationException;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use FoF\Upload\Adapters\Flysystem;
use FoF\Upload\Contracts\Template;
use FoF\Upload\Events;
use FoF\Upload\File;
use FoF\Upload\Helpers\Util;
use FoF\Upload\Processors\ImageProcessor;
use FoF\Upload\Repositories\FileRepository;
use GuzzleHttp\Client;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Arr;
use Intervention\Image\ImageManager;
use League\Flysystem\FilesystemException;
use Psr\Http\Message\UploadedFileInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use TryHackX\CoverStudio\Support\RateCounter;

class UploadBridge
{
    public const ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif',
    ];

    protected const UPLOADS_PER_MINUTE = 6;

    public function __construct(
        protected Dispatcher $events,
        protected Util $util,
        protected FileRepository $files,
        protected TranslatorInterface $translator,
        protected Client $http,
        protected RateCounter $counter,
        protected SettingsRepositoryInterface $settings,
        protected ImageManager $imageManager,
        protected ImageProcessor $processor
    ) {
    }

    /**
     * @throws ValidationException
     */
    public function uploadImage(UploadedFileInterface $uploadedFile, User $actor, User $owner, bool $shared = false): File
    {
        $this->assertNotFlooding($owner, $actor);

        $upload = $this->files->moveUploadedFileToTemp($uploadedFile);

        if ($upload === null) {
            throw new ValidationException([
                'upload' => $this->translator->trans('tryhackx-cover-studio.api.upload_failed'),
            ]);
        }

        try {
            $mime = (string) $this->files->determineMime($upload);

            if (!in_array($mime, self::ALLOWED_MIMES, true)) {
                throw new ValidationException([
                    'upload' => $this->translator->trans('tryhackx-cover-studio.api.unsupported_type'),
                ]);
            }

            $mimeConfiguration = $this->util->getMimeConfiguration($mime);
            $adapter = $this->util->getAdapter(Arr::get($mimeConfiguration, 'adapter'));

            if (!$adapter || !$adapter->forMime($mime)) {
                throw new ValidationException([
                    'upload' => $this->translator->trans('tryhackx-cover-studio.api.no_adapter'),
                ]);
            }

            $file = $this->files->createFileFromUpload($upload, $owner, $mime, false, $shared);
            $file->actor_id = $shared ? null : $owner->id;
            $file->hidden = false;
            $file->shared = $shared;

            $this->events->dispatch(
                new Events\File\WillBeUploaded($actor, $file, $upload, $mime)
            );

            if ($mime === 'image/webp' && $file->thumbnailContent === null) {
                $this->drawThumbnail($file, (string) file_get_contents($upload->getRealPath()));
            }

            $response = $adapter->upload(
                $file,
                $upload,
                $this->files->readUpload($upload, $adapter)
            );

            if (!($response instanceof File)) {
                throw new ValidationException([
                    'upload' => $this->translator->trans('tryhackx-cover-studio.api.upload_failed'),
                ]);
            }

            $file = $response;
            $file->upload_method = $this->util->setMethod($adapter);

            $template = $this->util->getTemplate(Arr::get($mimeConfiguration, 'template', 'image-preview'));

            if ($template instanceof Template) {
                $file->tag = $template;
            }

            $this->events->dispatch(
                new Events\File\WillBeSaved($actor, $file, $upload, $mime)
            );

            if ($file->isDirty() || !$file->exists) {
                $file->save();
            }

            $this->events->dispatch(
                new Events\File\WasSaved($actor, $file, $upload, $mime)
            );

            return $file;
        } finally {
            $this->files->removeFromTemp($upload);
        }
    }

    public function resolveUserImage(mixed $fileId, User $owner): File
    {
        $file = is_numeric($fileId) ? File::query()->find((int) $fileId) : null;

        if (
            $file === null
            || $file->actor_id !== $owner->id
            || $file->shared
            || !in_array($file->type, self::ALLOWED_MIMES, true)
        ) {
            throw new ValidationException([
                'file' => $this->translator->trans('tryhackx-cover-studio.api.file_not_eligible'),
            ]);
        }

        return $file;
    }

    public function resolveSharedImage(mixed $fileId): File
    {
        $file = is_numeric($fileId) ? File::query()->find((int) $fileId) : null;

        if (
            $file === null
            || !$file->shared
            || $file->hidden
            || !in_array($file->type, self::ALLOWED_MIMES, true)
        ) {
            throw new ValidationException([
                'file' => $this->translator->trans('tryhackx-cover-studio.api.file_not_eligible'),
            ]);
        }

        return $file;
    }

    public function readFileContents(File $file): ?string
    {
        try {
            $adapter = $this->util->getStorageAdapterForFile($file);

            return $adapter instanceof Flysystem ? $adapter->read($file) : $this->fetchRemote((string) $file->url);
        } catch (FilesystemException|ValidationException) {
            return null;
        }
    }

    public function drawThumbnail(File $file, string $bytes): bool
    {
        if (!$this->settings->get('fof-upload.generateThumbnails')) {
            return false;
        }

        try {
            $image = $this->imageManager->read($bytes);
            $file->image_width ??= $image->width();
            $file->image_height ??= $image->height();
            $this->processor->generateThumbnail($file, $image, $file->type === 'image/webp' ? 'image/jpeg' : $file->type);
        } catch (\Throwable) {
            return false;
        }

        return $file->thumbnailContent !== null;
    }

    protected function fetchRemote(string $url): ?string
    {
        if (!in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
            return null;
        }

        try {
            $response = $this->http->get($url, [
                'timeout'         => 15,
                'allow_redirects' => ['max' => 3],
                'headers'         => ['Accept' => 'image/*'],
                'stream'          => true,
            ]);
        } catch (\Exception) {
            return null;
        }

        if ($response->getStatusCode() !== 200) {
            return null;
        }

        $body = $response->getBody();
        $contents = '';

        while (!$body->eof()) {
            $contents .= $body->read(1024 * 512);

            if (strlen($contents) > 32 * 1024 * 1024) {
                return null;
            }
        }

        return $contents !== '' ? $contents : null;
    }

    protected function assertNotFlooding(User $owner, User $actor): void
    {
        if ($actor->isAdmin()) {
            return;
        }

        if ($this->counter->hit('uploads', $owner->id, 60) > self::UPLOADS_PER_MINUTE) {
            $this->refuse('too_many_uploads');
        }

        $daily = (int) $this->settings->get('tryhackx-cover-studio.uploads_per_day');

        if ($daily > 0 && $this->counter->hit('uploads-today', $owner->id, 86400) > $daily) {
            $this->refuse('too_many_uploads_today');
        }
    }

    protected function refuse(string $reason): never
    {
        throw new ValidationException([
            'upload' => $this->translator->trans("tryhackx-cover-studio.api.$reason"),
        ]);
    }
}
