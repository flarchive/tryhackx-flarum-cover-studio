<?php

namespace TryHackX\CoverStudio\Support;

use Flarum\User\User;
use Illuminate\Database\Eloquent\Collection;
use TryHackX\CoverStudio\CoverStudioUserData;

class UserDataLoader
{
    /** @var \WeakMap<User, true> */
    protected \WeakMap $waiting;

    public function __construct()
    {
        $this->waiting = new \WeakMap();
    }

    public function seen(User $user): void
    {
        $this->waiting[$user] = true;
    }

    public function of(User $user): ?CoverStudioUserData
    {
        if ($user->exists && !$user->relationLoaded('coverStudioData')) {
            $users = [$user->id => $user];

            foreach ($this->waiting as $other => $waits) {
                if ($other->exists && $other !== $user && !$other->relationLoaded('coverStudioData')) {
                    $users[] = $other;
                }
            }

            $this->waiting = new \WeakMap();
            (new Collection(array_values($users)))->load('coverStudioData');
        }

        return $user->coverStudioData;
    }
}
