<?php

/*
 * This file is part of tryhackx/flarum-cover-studio.
 *
 * Copyright (c) TryHackX.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace TryHackX\CoverStudio\Console;

use FoF\Upload\Adapters\Flysystem;
use FoF\Upload\File;
use FoF\Upload\Helpers\Util;
use FoF\Upload\Repositories\FileRepository;
use Illuminate\Console\Command;
use TryHackX\CoverStudio\CoverStudioUserData;
use TryHackX\CoverStudio\DefaultImageService;
use TryHackX\CoverStudio\Gallery;
use TryHackX\CoverStudio\Support\ImageList;
use TryHackX\CoverStudio\Upload\UploadBridge;

class RefreshUrlsCommand extends Command
{
    protected $signature = 'cover-studio:refresh-urls
        {--dry-run : Show what would change without changing anything}
        {--thumbnails : Also make the thumbnails that covers are missing}
    ';

    protected $description = 'Write the current addresses of cover, avatar and default image files again';

    public function handle(FileRepository $files, Util $util, UploadBridge $bridge, DefaultImageService $defaults, Gallery $gallery): int
    {
        $dry = (bool) $this->option('dry-run');
        $changed = 0;

        CoverStudioUserData::query()->eachById(function (CoverStudioUserData $row) use ($files, $util, $bridge, $dry, &$changed): void {
            $cover = $row->cover_file_id === null ? null : File::query()->find($row->cover_file_id);
            $avatar = $row->avatar_file_id === null ? null : File::query()->find($row->avatar_file_id);

            if ($cover !== null && $this->option('thumbnails') && !$cover->thumbnail_url && !$dry) {
                $this->addThumbnail($cover, $util, $bridge);
            }

            if ($cover !== null) {
                $row->cover_url = $files->getUrlForFile($cover) ?? $cover->url;
                $row->cover_thumb_url = $files->getThumbnailUrlForFile($cover) ?? $cover->thumbnail_url;
            }

            if ($avatar !== null) {
                $row->avatar_original_url = $files->getUrlForFile($avatar) ?? $avatar->url;
            }

            if ($row->isDirty()) {
                $changed++;
                $dry || $row->save();
            }
        }, 200, 'user_id');

        foreach ([$defaults->list('cover'), $defaults->list('avatar'), $gallery->list()] as $list) {
            $changed += $this->refresh($list, $files, $dry);
        }

        if (!$dry) {
            $defaults->renderAvatar();
        }

        $this->info(($dry ? '[DRY RUN] ' : '')."Addresses changed: $changed.");

        return self::SUCCESS;
    }

    protected function refresh(ImageList $list, FileRepository $files, bool $dry): int
    {
        $old = $list->all();
        $new = [];

        foreach ($old as $item) {
            $file = $item['id'] === null
                ? File::query()->where('url', $item['url'])->where('shared', true)->first()
                : File::query()->find($item['id']);

            if ($file === null) {
                $this->warn("No file in the media manager for {$item['url']}, left as it is.");
                $new[] = $item;

                continue;
            }

            $new[] = [
                'id' => $file->id,
                'url' => $files->getUrlForFile($file) ?? $file->url,
                'thumb' => $files->getThumbnailUrlForFile($file) ?? $file->thumbnail_url,
            ] + $item;
        }

        $changes = count(array_filter($old, fn (array $item, int $i): bool => $item != $new[$i], ARRAY_FILTER_USE_BOTH));

        if ($changes > 0 && !$dry) {
            $list->save($new);
        }

        return $changes;
    }

    protected function addThumbnail(File $file, Util $util, UploadBridge $bridge): void
    {
        $adapter = $util->getStorageAdapterForFile($file);
        $bytes = $adapter instanceof Flysystem ? $bridge->readFileContents($file) : null;

        if ($bytes === null || !$bridge->drawThumbnail($file, $bytes)) {
            return;
        }

        $content = $file->thumbnailContent;
        $file->thumbnailContent = null;

        if ($adapter->storeThumbnail($file, $content, $file->thumbnailExtension)) {
            $file->save();
        }
    }
}
