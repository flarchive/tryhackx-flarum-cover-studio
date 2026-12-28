<?php

namespace TryHackX\CoverStudio\Access;

use Flarum\User\Access\AbstractPolicy;
use Flarum\User\User;

class UserPolicy extends AbstractPolicy
{
    public function changeCover(User $actor, User $user): string
    {
        $allowed = $actor->id === $user->id
            ? $actor->hasPermission('tryhackx-cover-studio.setCover')
            : $actor->can('edit', $user);

        return $allowed ? $this->allow() : $this->deny();
    }

    public function setCover(User $actor, User $user): string
    {
        $blocked = $actor->id === $user->id && $user->coverStudioData?->coverLocked();

        return !$blocked && $actor->can('changeCover', $user) ? $this->allow() : $this->deny();
    }

    public function setAvatarFocus(User $actor, User $user): string
    {
        return !$actor->isGuest() && $actor->can('editAvatar', $user) ? $this->allow() : $this->deny();
    }
}
