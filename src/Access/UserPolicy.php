<?php

/*
 * This file is part of tryhackx/flarum-cover-studio.
 *
 * Copyright (c) TryHackX.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace TryHackX\CoverStudio\Access;

use Flarum\User\Access\AbstractPolicy;
use Flarum\User\User;

class UserPolicy extends AbstractPolicy
{
    public function setCover(User $actor, User $user): string
    {
        $allowed = $actor->id === $user->id
            ? $actor->hasPermission('tryhackx-cover-studio.setCover') && !$user->coverStudioData?->coverLocked()
            : $actor->can('edit', $user);

        return $allowed ? $this->allow() : $this->deny();
    }

    public function setAvatarFocus(User $actor, User $user): string
    {
        return !$actor->isGuest() && $actor->can('editAvatar', $user) ? $this->allow() : $this->deny();
    }
}
