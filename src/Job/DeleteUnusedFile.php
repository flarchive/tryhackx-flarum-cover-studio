<?php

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
