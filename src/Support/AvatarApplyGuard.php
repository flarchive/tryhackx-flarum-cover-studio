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

class AvatarApplyGuard
{
    private bool $applying = false;

    public function applying(): bool
    {
        return $this->applying;
    }

    public function begin(): void
    {
        $this->applying = true;
    }

    public function end(): void
    {
        $this->applying = false;
    }
}
