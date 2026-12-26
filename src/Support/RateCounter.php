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

use Illuminate\Cache\RateLimiter;

class RateCounter
{
    public function __construct(protected RateLimiter $limiter)
    {
    }

    public function hit(string $name, int $id, int $seconds): int
    {
        try {
            return $this->limiter->hit("tryhackx-cover-studio.$name:$id", $seconds);
        } catch (\Throwable) {
            return 0;
        }
    }
}
