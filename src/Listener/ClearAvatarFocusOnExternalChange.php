<?php

/*
 * This file is part of tryhackx/flarum-cover-studio.
 *
 * Copyright (c) TryHackX.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace TryHackX\CoverStudio\Listener;

use Flarum\User\Event\AvatarChanged;
use TryHackX\CoverStudio\CoverStudioUserData;
use TryHackX\CoverStudio\Support\AvatarApplyGuard;
use TryHackX\CoverStudio\Upload\UploadedFileCleaner;

class ClearAvatarFocusOnExternalChange
{
    public function __construct(
        protected AvatarApplyGuard $applyGuard,
        protected UploadedFileCleaner $cleaner
    ) {
    }

    public function handle(AvatarChanged $event): void
    {
        $data = $event->user->coverStudioData;

        if ($this->applyGuard->applying() || $data?->avatar_file_id === null) {
            return;
        }

        $old = $data->avatar_own ? $data->avatar_file_id : null;

        $data->fill(CoverStudioUserData::NO_AVATAR);
        $data->saveOrPurge();
        $this->cleaner->later($old, $event->user->id);
    }
}
