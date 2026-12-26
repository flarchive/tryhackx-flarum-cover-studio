<?php

/*
 * This file is part of tryhackx/flarum-cover-studio.
 *
 * Copyright (c) TryHackX.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace TryHackX\CoverStudio\Upload;

use FoF\Upload\File;
use FoF\Upload\Helpers\Util;
use FoF\Upload\Repositories\FileRepository;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Psr\Log\LoggerInterface;
use TryHackX\CoverStudio\CoverStudioUserData;
use TryHackX\CoverStudio\Job\DeleteUnusedFile;

class UploadedFileCleaner
{
    private const WRITTEN_IN = [
        ['dialog_messages', 'content'],
        ['advanced_pages', 'content'],
        ['drafts', 'content'],
    ];

    public function __construct(
        protected FileRepository $files,
        protected Util $util,
        protected Queue $queue,
        protected ConnectionInterface $db,
        protected LoggerInterface $log
    ) {
    }

    public function later(?int $fileId, ?int $ownerId): void
    {
        if ($fileId === null) {
            return;
        }

        try {
            $this->queue->push(new DeleteUnusedFile($fileId, $ownerId));
        } catch (\Throwable $e) {
            $this->log->error("[Cover Studio] Could not delete file $fileId: {$e->getMessage()}", ['exception' => $e]);
        }
    }

    public function delete(int $fileId, ?int $ownerId): bool
    {
        $file = File::query()->find($fileId);

        if ($file === null || $file->shared || ($ownerId !== null && $file->actor_id !== $ownerId) || $this->isUsed($file)) {
            return false;
        }

        $adapter = $this->util->getStorageAdapterForFile($file);

        if ($adapter === null || !$this->files->deleteFromStorage($file, $adapter)) {
            $this->log->warning("[Cover Studio] File $file->id is not used any more, but its storage did not delete it.");

            return false;
        }

        return (bool) $file->delete();
    }

    public function isUsed(File $file): bool
    {
        return CoverStudioUserData::usesFile($file->id)
            || $file->posts()->exists()
            || $this->files->postsUsing($file)
            || $this->isWrittenElsewhere($file);
    }

    public function deleteThumbnail(File $file): void
    {
        if (!$file->thumbnail_path || $file->shared) {
            return;
        }

        $thumbnail = clone $file;
        $thumbnail->path = $file->thumbnail_path;

        try {
            $this->util->getStorageAdapterForFile($file)?->delete($thumbnail);
        } catch (\Throwable $e) {
            $this->log->error("[Cover Studio] Could not delete the thumbnail of file $file->id: {$e->getMessage()}", ['exception' => $e]);
        }
    }

    protected function isWrittenElsewhere(File $file): bool
    {
        foreach (self::WRITTEN_IN as [$table, $column]) {
            if (!$this->db->getSchemaBuilder()->hasColumn($table, $column)) {
                continue;
            }

            $found = $this->db->table($table)
                ->where(fn (Builder $query) => $query
                    ->where($column, 'like', "%$file->uuid%")
                    ->orWhere($column, 'like', "%$file->url%"))
                ->exists();

            if ($found) {
                return true;
            }
        }

        return false;
    }
}
