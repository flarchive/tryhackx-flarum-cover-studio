<?php

/*
 * This file is part of tryhackx/flarum-cover-studio.
 *
 * Copyright (c) TryHackX.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace TryHackX\CoverStudio\Event;

use Flarum\User\User;
use FoF\Upload\File;

class CoverChanged
{
    public function __construct(public readonly User $user, public readonly User $actor, public readonly ?File $file)
    {
    }
}
