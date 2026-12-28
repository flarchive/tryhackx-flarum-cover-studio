<?php

namespace TryHackX\CoverStudio\Upload;

use FoF\Upload\File;
use FoF\Upload\Helpers\Util;
use FoF\Upload\Repositories\FileRepository;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Collection;
use Psr\Log\LoggerInterface;
use TryHackX\CoverStudio\CoverStudioUserData;
use TryHackX\CoverStudio\Job\DeleteUnusedFile;

class UploadedFileCleaner
{
    private const WRITTEN_IN = [
        'posts' => 'content',
        'dialog_messages' => 'content',
        'advanced_pages' => 'content',
        'drafts' => 'content',
    ];

    private const ROWS_AT_ONCE = 500;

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

        if ($file === null || $file->shared || ($ownerId !== null && $file->actor_id !== $ownerId)) {
            return false;
        }

        return $this->deleteUnused(new Collection([$file])) !== [];
    }

    /**
     * @param Collection<int, File> $files
     * @return list<int>
     */
    public function deleteUnused(Collection $files): array
    {
        return $this->unused($files)->filter(function (File $file): bool {
            $adapter = $this->util->getStorageAdapterForFile($file);

            if ($adapter === null || !$this->files->deleteFromStorage($file, $adapter)) {
                $this->log->warning("[Cover Studio] File $file->id is not used any more, but its storage did not delete it.");

                return false;
            }

            return (bool) $file->delete();
        })->modelKeys();
    }

    /**
     * @param Collection<int, File> $files
     * @return Collection<int, File>
     */
    public function unused(Collection $files): Collection
    {
        $shown = CoverStudioUserData::filesInUse($files->modelKeys());
        $files = $files->loadExists('posts')->reject(fn (File $file): bool => $file->posts_exists || in_array($file->id, $shown, true));

        foreach (self::WRITTEN_IN as $table => $column) {
            if ($files->isNotEmpty() && $this->db->getSchemaBuilder()->hasColumn($table, $column)) {
                $files = $this->notWrittenIn($table, $column, $files);
            }
        }

        return $files;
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

    /**
     * The texts are read in parts and searched here on purpose. With LIKE, 50 files and 20,000 posts
     * took 38 seconds on MariaDB 11.8 (utf8mb4), also as a single query. This takes half a second.
     *
     * @param Collection<int, File> $files
     * @return Collection<int, File>
     */
    protected function notWrittenIn(string $table, string $column, Collection $files): Collection
    {
        $wanted = [];

        foreach ($files as $file) {
            $wanted[$file->id] = [strtolower((string) $file->uuid), strtolower((string) $file->url)];
        }

        foreach ($this->db->table($table)->select(['id', $column])->lazyById(self::ROWS_AT_ONCE) as $row) {
            $text = strtolower((string) $row->$column);

            foreach ($wanted as $id => [$uuid, $url]) {
                if (str_contains($text, $uuid) || str_contains($text, $url)) {
                    unset($wanted[$id]);
                }
            }

            if (!$wanted) {
                break;
            }
        }

        return $files->only(array_keys($wanted));
    }
}
