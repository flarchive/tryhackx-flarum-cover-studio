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

use Flarum\Foundation\ValidationException;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use FoF\Upload\File;
use Psr\Http\Message\UploadedFileInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use TryHackX\CoverStudio\Support\ImageList;
use TryHackX\CoverStudio\Upload\UploadBridge;

class Gallery
{
    public const LIMIT = 24;

    public function __construct(
        protected SettingsRepositoryInterface $settings,
        protected CoverValidator $validator,
        protected UploadBridge $bridge,
        protected TranslatorInterface $translator
    ) {
    }

    public function list(): ImageList
    {
        return new ImageList($this->settings, 'tryhackx-cover-studio.gallery');
    }

    public function file(mixed $fileId): File
    {
        $listed = is_numeric($fileId) && in_array((int) $fileId, array_column($this->list()->all(), 'id'), true);

        return $listed ? $this->bridge->resolveSharedImage($fileId) : throw $this->failure('file_not_eligible');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function add(User $actor, ?UploadedFileInterface $upload, mixed $fileId): array
    {
        $actor->assertAdmin();

        $items = $this->list()->all();

        if (count($items) >= self::LIMIT) {
            throw $this->failure('gallery_full');
        }

        if ($upload !== null) {
            $this->validator->assertImageValid('image', $upload);
        }

        $file = $upload !== null ? $this->bridge->uploadImage($upload, $actor, $actor, true) : $this->bridge->resolveSharedImage($fileId);

        if (!in_array($file->id, array_column($items, 'id'), true)) {
            $items[] = ImageList::item($file);
            $this->list()->save($items);
        }

        return $this->list()->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function remove(User $actor, int $fileId): array
    {
        $actor->assertAdmin();
        $this->list()->save(array_filter($this->list()->all(), fn (array $item): bool => $item['id'] !== $fileId));

        return $this->list()->all();
    }

    protected function failure(string $reason): ValidationException
    {
        return new ValidationException(['file' => $this->translator->trans("tryhackx-cover-studio.api.$reason", ['{max}' => self::LIMIT])]);
    }
}
