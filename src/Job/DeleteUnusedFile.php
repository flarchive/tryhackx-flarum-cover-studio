<?php

/*
 * This file is part of tryhackx/flarum-cover-studio.
 *
 * Copyright (c) TryHackX.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace TryHackX\CoverStudio\Job;

use Flarum\Queue\AbstractJob;
use TryHackX\CoverStudio\Upload\UploadedFileCleaner;

class DeleteUnusedFile extends AbstractJob
{
    public function __construct(protected int $fileId, protected ?int $ownerId)
    {
        parent::__construct();
    }

    public function handle(UploadedFileCleaner $cleaner): void
    {
        $cleaner->delete($this->fileId, $this->ownerId);
    }
}
