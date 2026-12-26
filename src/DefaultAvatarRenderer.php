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

use Flarum\Settings\SettingsRepositoryInterface;
use FoF\Upload\File;
use Illuminate\Contracts\Filesystem\Cloud;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;
use Psr\Log\LoggerInterface;
use TryHackX\CoverStudio\Support\AvatarCropper;
use TryHackX\CoverStudio\Upload\UploadBridge;

class DefaultAvatarRenderer
{
    public const KEY = 'tryhackx-cover-studio.default_avatar_render';

    private const SIZES = ['' => 100, '@2x' => 200, '@3x' => 300];

    public function __construct(
        protected SettingsRepositoryInterface $settings,
        protected Factory $disks,
        protected ImageManager $images,
        protected AvatarCropper $cropper,
        protected UploadBridge $bridge,
        protected LoggerInterface $log
    ) {
    }

    /**
     * @param array{id: int|null, url: string, x: float, y: float, zoom: float}|null $item
     */
    public function render(?array $item): bool
    {
        $old = (string) $this->settings->get(self::KEY);
        $name = $item === null ? '' : $this->draw($item);

        $this->settings->set(self::KEY, $name);
        $this->forget($old);

        return $name !== '';
    }

    /**
     * @return array{url: string, srcset: string}|null
     */
    public function attribute(): ?array
    {
        [$name, $count] = $this->parts((string) $this->settings->get(self::KEY));

        if ($name === '') {
            return null;
        }

        $sources = [];

        foreach (array_slice(array_keys(self::SIZES), 0, $count) as $i => $suffix) {
            $sources[] = $this->disk()->url($this->variant($name, $suffix)).' '.($i + 1).'x';
        }

        return ['url' => $this->disk()->url($name), 'srcset' => implode(', ', $sources)];
    }

    /**
     * @param array{id: int|null, url: string, x: float, y: float, zoom: float} $item
     */
    protected function draw(array $item): string
    {
        $file = $item['id'] === null ? null : File::query()->find($item['id']);
        $bytes = $file === null ? null : $this->bridge->readFileContents($file);

        if ($bytes === null) {
            return '';
        }

        try {
            $square = $this->cropper->square($this->images->read($bytes), $item['x'], $item['y'], $item['zoom']);
            $animated = $square->isAnimated();
            $name = 'default-'.Str::random(16).($animated ? '.gif' : '.webp');
            $count = 0;

            foreach (self::SIZES as $suffix => $size) {
                if ($suffix !== '' && $square->width() < $size) {
                    break;
                }

                $variant = (clone $square)->cover($size, $size);
                $this->disk()->put($this->variant($name, $suffix), (string) ($animated ? $variant->toGif() : $variant->toWebp()));
                $count++;
            }
        } catch (\Throwable $e) {
            $this->log->warning("[Cover Studio] The default avatar could not be cropped: {$e->getMessage()}");

            return '';
        }

        return "$name|$count";
    }

    protected function forget(string $stored): void
    {
        [$name, $count] = $this->parts($stored);

        if ($name !== '') {
            $this->disk()->delete(array_map(fn (string $suffix): string => $this->variant($name, $suffix), array_slice(array_keys(self::SIZES), 0, $count)));
        }
    }

    /**
     * @return array{string, int}
     */
    protected function parts(string $stored): array
    {
        return preg_match('/^(default-[A-Za-z0-9]+\.(?:webp|gif))\|([1-3])$/', $stored, $m) ? [$m[1], (int) $m[2]] : ['', 0];
    }

    protected function variant(string $name, string $suffix): string
    {
        return str_replace('.', "$suffix.", $name);
    }

    protected function disk(): Cloud
    {
        return $this->disks->disk('flarum-avatars');
    }
}
