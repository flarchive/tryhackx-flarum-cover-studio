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
use FoF\Upload\File;

/**
 * A setting that keeps a few shared images, each with its file number, address and position.
 */
class ImageList
{
    public function __construct(protected SettingsRepositoryInterface $settings, protected string $key)
    {
    }

    /**
     * @return list<array{id: int|null, url: string, thumb: string|null, x: float, y: float, zoom: float}>
     */
    public function all(): array
    {
        $items = [];

        foreach ((array) json_decode((string) $this->settings->get($this->key), true) as $item) {
            $url = is_array($item) ? self::safeUrl($item['url'] ?? null) : null;

            if ($url === null) {
                continue;
            }

            $items[] = [
                'id' => isset($item['id']) ? (int) $item['id'] : null,
                'url' => $url,
                'thumb' => self::safeUrl($item['thumb'] ?? null),
                'x' => Focus::clamp((float) ($item['x'] ?? Focus::DEFAULT)),
                'y' => Focus::clamp((float) ($item['y'] ?? Focus::DEFAULT)),
                'zoom' => Focus::clampZoom((float) ($item['zoom'] ?? Focus::ZOOM_DEFAULT)),
            ];
        }

        return $items;
    }

    /**
     * @param array<int, array<string, mixed>> $items
     */
    public function save(array $items): void
    {
        $this->settings->set($this->key, json_encode(array_values($items), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /**
     * @return array{id: int, url: string, thumb: string|null, x: float, y: float, zoom: float}
     */
    public static function item(File $file, float $x = Focus::DEFAULT, float $y = Focus::DEFAULT, float $zoom = Focus::ZOOM_DEFAULT): array
    {
        return ['id' => $file->id, 'url' => (string) $file->url, 'thumb' => $file->thumbnail_url, 'x' => $x, 'y' => $y, 'zoom' => $zoom];
    }

    public function fileChanged(File $file, bool $gone): bool
    {
        $changed = false;
        $items = $this->all();

        foreach ($items as $i => $item) {
            if ($item['id'] !== $file->id && !($item['id'] === null && in_array($item['url'], [$file->url, $file->getOriginal('url')], true))) {
                continue;
            }

            $changed = true;
            $items[$i] = $gone ? null : self::item($file, $item['x'], $item['y'], $item['zoom']);
        }

        if ($changed) {
            $this->save(array_filter($items));
        }

        return $changed;
    }

    private static function safeUrl(mixed $url): ?string
    {
        return is_string($url) && in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true) ? $url : null;
    }
}
