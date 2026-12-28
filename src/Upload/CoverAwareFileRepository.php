<?php

namespace TryHackX\CoverStudio\Upload;

use Carbon\Carbon;
use FoF\Upload\Contracts\UploadAdapter;
use FoF\Upload\File;
use FoF\Upload\Repositories\FileRepository;
use TryHackX\CoverStudio\CoverStudioUserData;

class CoverAwareFileRepository extends FileRepository
{
    public function cleanUp(Carbon $before, ?callable $confirm = null): int
    {
        return parent::cleanUp($before, function (File $file, UploadAdapter $adapter) use ($confirm): bool {
            if (CoverStudioUserData::usesFile($file->id)) {
                return false;
            }

            return $confirm === null || $confirm($file, $adapter) === true;
        });
    }
}
