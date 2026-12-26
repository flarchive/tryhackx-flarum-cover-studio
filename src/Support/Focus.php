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

use Flarum\Foundation\ValidationException;
use Illuminate\Support\Arr;
use Symfony\Contracts\Translation\TranslatorInterface;

class Focus
{
    public const DEFAULT = 50.0;

    public const ZOOM_DEFAULT = 1.0;
    public const ZOOM_MIN = 0.5;
    public const ZOOM_MAX = 4.0;

    public function __construct(
        protected TranslatorInterface $translator
    ) {
    }

    public static function clamp(float $value): float
    {
        return round(max(0.0, min(100.0, $value)), 2);
    }

    public static function clampZoom(float $value): float
    {
        return round(max(self::ZOOM_MIN, min(self::ZOOM_MAX, $value)), 2);
    }

    /**
     * @param mixed $value
     *
     * @throws ValidationException
     */
    public function parse(mixed $value, float $default = self::DEFAULT): float
    {
        return $this->number($value, 'focus', $default) ?? self::clamp((float) $value);
    }

    /**
     * @param mixed $value
     *
     * @throws ValidationException
     */
    public function parseZoom(mixed $value, float $default = self::ZOOM_DEFAULT): float
    {
        return $this->number($value, 'zoom', $default) ?? self::clampZoom((float) $value);
    }

    /**
     * The phone's own position from a request: null when it follows the main one.
     *
     * @param mixed $value
     *
     * @return array{float, float, float}|null
     *
     * @throws ValidationException
     */
    public function parsePhone(mixed $value): ?array
    {
        if (!is_array($value)) {
            return null;
        }

        return [
            $this->parse(Arr::get($value, 'focusX')),
            $this->parse(Arr::get($value, 'focusY')),
            $this->parseZoom(Arr::get($value, 'zoom')),
        ];
    }

    private function number(mixed $value, string $kind, float $default): ?float
    {
        if ($value === null || $value === '') {
            return $default;
        }

        if (!is_numeric($value)) {
            throw new ValidationException([$kind => $this->translator->trans("tryhackx-cover-studio.api.invalid_$kind")]);
        }

        return null;
    }
}
