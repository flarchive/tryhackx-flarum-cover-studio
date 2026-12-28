<?php

namespace TryHackX\CoverStudio\Event;

use Flarum\User\User;
use FoF\Upload\File;

class CoverChanged
{
    public function __construct(public readonly User $user, public readonly User $actor, public readonly ?File $file)
    {
    }
}
