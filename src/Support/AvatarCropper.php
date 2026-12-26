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

use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;

final class AvatarCropper
{
    private const WORK = 1600;
    private const WORK_ANIMATED = 300;

    public function __construct(private ImageManager $images)
    {
    }

    public function square(ImageInterface $image, float $x, float $y, float $zoom): ImageInterface
    {
        $side = (int) round(min($image->width(), $image->height()) / $zoom);
        $side = max(min(100, $image->width(), $image->height()), $side);
        $work = $image->isAnimated() ? self::WORK_ANIMATED : self::WORK;

        if ($side > $work) {
            $image = $image->scale(
                max(1, (int) round($image->width() * $work / $side)),
                max(1, (int) round($image->height() * $work / $side))
            );
            $side = $work;
        }

        $left = (int) round($x / 100 * ($image->width() - $side));
        $top = (int) round($y / 100 * ($image->height() - $side));

        if ($side <= $image->width() && $side <= $image->height()) {
            return $image->crop($side, $side, $left, $top);
        }

        if (!$image->isAnimated()) {
            return $this->pullBack($image, $this->backdrop($image, $side), $side, $left, $top);
        }

        $driver = $this->images->driver();
        $backdrop = $this->backdrop($image->core()->first()->toImage($driver), $side);

        return $this->images->animate(function ($animation) use ($image, $backdrop, $side, $left, $top, $driver) {
            foreach ($image as $frame) {
                $animation->add($this->pullBack($frame->toImage($driver), clone $backdrop, $side, $left, $top), $frame->delay());
            }
        })->setLoops($image->loops());
    }

    private function backdrop(ImageInterface $image, int $side): ImageInterface
    {
        $small = min($side, 400);

        return (clone $image)->cover($small, $small)->blur(30)->brightness(-12)->resize($side, $side);
    }

    private function pullBack(ImageInterface $image, ImageInterface $canvas, int $side, int $left, int $top): ImageInterface
    {
        $fromX = max(0, $left);
        $fromY = max(0, $top);
        $visible = (clone $image)->crop(
            min($image->width(), $left + $side) - $fromX,
            min($image->height(), $top + $side) - $fromY,
            $fromX,
            $fromY
        );

        return $canvas->place($visible, 'top-left', $fromX - $left, $fromY - $top);
    }
}
