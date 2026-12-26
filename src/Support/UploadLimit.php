<?php

/*
 * This file is part of tryhackx/flarum-cover-studio.
 *
 * Copyright (c) TryHackX.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace TryHackX\CoverStudio\Support;

use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\AvatarValidator;

class UploadLimit
{
    private const REST_OF_FORM = 64;

    public function __construct(protected SettingsRepositoryInterface $settings, protected AvatarValidator $avatars)
    {
    }

    public function cover(): int
    {
        return $this->lowest(max(64, min((int) $this->settings->get('tryhackx-cover-studio.max_size', 2048), 20480)));
    }

    public function avatar(): int
    {
        return $this->lowest($this->avatars->getMaxSize());
    }

    protected function lowest(int $kilobytes): int
    {
        $form = $this->php('post_max_size');

        return min(array_filter([
            $kilobytes,
            (int) $this->settings->get('fof-upload.maxFileSize'),
            $this->php('upload_max_filesize'),
            $form > 0 ? max(1, $form - self::REST_OF_FORM) : 0,
        ], fn (int $limit): bool => $limit > 0));
    }

    protected function php(string $name): int
    {
        return intdiv(ini_parse_quantity((string) ini_get($name)), 1024);
    }
}
