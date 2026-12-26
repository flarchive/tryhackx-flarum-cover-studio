<?php

/*
 * This file is part of tryhackx/flarum-cover-studio.
 *
 * Copyright (c) TryHackX.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace TryHackX\CoverStudio\Data;

use Flarum\Gdpr\Data\Type;
use TryHackX\CoverStudio\CoverStudioUserData;
use TryHackX\CoverStudio\Upload\UploadedFileCleaner;

class CoverStudio extends Type
{
    public static function exportDescription(): string
    {
        return self::staticTranslator()->trans('tryhackx-cover-studio.lib.gdpr.export_description');
    }

    public static function anonymizeDescription(): string
    {
        return self::staticTranslator()->trans('tryhackx-cover-studio.lib.gdpr.delete_description');
    }

    public static function deleteDescription(): string
    {
        return self::staticTranslator()->trans('tryhackx-cover-studio.lib.gdpr.delete_description');
    }

    public function export(): ?array
    {
        $data = CoverStudioUserData::query()->find($this->user->id);

        return $data === null ? null : ['cover-studio.json' => $this->encodeForExport($data->attributesToArray())];
    }

    public function anonymize(): void
    {
        $data = CoverStudioUserData::query()->find($this->user->id);

        if ($data === null) {
            return;
        }

        $data->delete();
        $this->user->unsetRelation('coverStudioData');

        $cleaner = resolve(UploadedFileCleaner::class);
        $cleaner->later($data->cover_file_id, null);
        $cleaner->later($data->avatar_file_id, null);
    }

    public function delete(): void
    {
        $this->anonymize();
    }
}
