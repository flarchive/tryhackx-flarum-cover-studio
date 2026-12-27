<?php

/*
 * This file is part of tryhackx/flarum-cover-studio.
 *
 * Copyright (c) TryHackX.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace TryHackX\CoverStudio\Tests\unit;

use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TryHackX\CoverStudio\Support\AvatarCropper;

class AvatarCropperTest extends TestCase
{
    private ImageManager $images;

    protected function setUp(): void
    {
        $this->images = new ImageManager(new Driver());
    }

    private function strips(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);

        foreach ([0xFF0000, 0x00FF00, 0x0000FF] as $i => $colour) {
            imagefilledrectangle($image, intdiv($width * $i, 3), 0, intdiv($width * ($i + 1), 3), $height, $colour);
        }

        ob_start();
        imagepng($image);

        return ob_get_clean();
    }

    public static function windows(): array
    {
        return [
            'left' => [0, 1, 700, [255, 0, 0]],
            'middle' => [50, 1, 700, [0, 255, 0]],
            'right' => [100, 1, 700, [0, 0, 255]],
            'closer' => [0, 2, 350, [255, 0, 0]],
            'pulled back' => [50, 0.5, 1400, [0, 255, 0]],
        ];
    }

    #[DataProvider('windows')]
    public function test_the_window_is_where_the_preview_shows_it(float $x, float $zoom, int $side, array $colour): void
    {
        $square = (new AvatarCropper($this->images))->square($this->images->read($this->strips(1500, 700)), $x, 50, $zoom);

        $this->assertSame([$side, $side], [$square->width(), $square->height()]);
        $this->assertEqualsWithDelta($colour, array_slice($square->pickColor(intdiv($side, 2), intdiv($side, 2))->toArray(), 0, 3), 6);
    }

    public function test_pulling_back_shows_all_strips(): void
    {
        $square = (new AvatarCropper($this->images))->square($this->images->read($this->strips(1500, 700)), 50, 50, 0.5);

        foreach ([[60, [255, 0, 0]], [700, [0, 255, 0]], [1340, [0, 0, 255]]] as [$at, $colour]) {
            $this->assertEqualsWithDelta($colour, array_slice($square->pickColor($at, 700)->toArray(), 0, 3), 6);
        }
    }

    public function test_an_animation_keeps_moving_when_pulled_back(): void
    {
        $animation = $this->images->animate(function ($frames) {
            foreach (['ff0000', '00ff00', '0000ff'] as $colour) {
                $frames->add($this->images->create(300, 150)->fill($colour), 0.2);
            }
        });

        $square = (new AvatarCropper($this->images))->square($animation, 50, 50, 0.5);
        $colours = [];

        foreach ($square as $frame) {
            $colours[] = $frame->toImage($this->images->driver())->pickColor(150, 150)->toHex();
        }

        $this->assertCount(3, array_unique($colours));
    }
}
