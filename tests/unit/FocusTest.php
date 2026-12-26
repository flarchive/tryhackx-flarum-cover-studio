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

use Flarum\Foundation\ValidationException;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use TryHackX\CoverStudio\Support\Focus;

class FocusTest extends TestCase
{
    private Focus $focus;

    protected function setUp(): void
    {
        $this->focus = new Focus($this->createStub(TranslatorInterface::class));
    }

    public function test_values_are_kept_in_range(): void
    {
        $this->assertSame([50.0, 0.0, 100.0, 12.35], [$this->focus->parse(null), $this->focus->parse(-4), $this->focus->parse('140'), $this->focus->parse('12.345')]);
        $this->assertSame([1.0, 0.5, 4.0], [$this->focus->parseZoom(''), $this->focus->parseZoom(0), $this->focus->parseZoom(17)]);
    }

    public function test_the_phone_follows_the_main_position_unless_it_has_its_own(): void
    {
        $this->assertNull($this->focus->parsePhone(null));
        $this->assertNull($this->focus->parsePhone('50'));
        $this->assertSame([1.0, 50.0, 1.0], $this->focus->parsePhone(['focusX' => 1]));
    }

    public function test_words_are_refused(): void
    {
        $this->expectException(ValidationException::class);
        $this->focus->parse('left');
    }
}
