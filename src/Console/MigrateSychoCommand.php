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

use Carbon\Carbon;
use Flarum\Foundation\Paths;
use Flarum\User\User;
use FoF\Upload\Adapters\Flysystem;
use FoF\Upload\Contracts\Template;
use FoF\Upload\File;
use FoF\Upload\Helpers\Util;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\ConnectionInterface;
use Ramsey\Uuid\Uuid;
use TryHackX\CoverStudio\CoverStudioUserData;
use TryHackX\CoverStudio\Upload\UploadBridge;
use TryHackX\CoverStudio\Upload\UploadedFileCleaner;

class MigrateSychoCommand extends Command
{
    protected const PAGE = 1000;

    protected $signature = 'cover-studio:migrate-sycho
        {--dry-run : List what would be migrated without changing anything}
        {--force : Re-import even for users who already have a Cover Studio cover}
    ';

    protected $description = 'Import existing sycho/flarum-profile-cover covers into Cover Studio (via fof/upload)';

    public function handle(Paths $paths, Util $util, UploadBridge $bridge, UploadedFileCleaner $cleaner, ConnectionInterface $db): int
    {
        if (!$db->getSchemaBuilder()->hasColumn('users', 'cover')) {
            $this->error('The users.cover column does not exist: sycho/flarum-profile-cover is not installed, or its data was removed. Nothing to migrate.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $prefix = $dryRun ? '[DRY RUN] ' : '';
        $folder = $paths->public.DIRECTORY_SEPARATOR.'assets'.DIRECTORY_SEPARATOR.'covers';
        $query = $this->pendingUsers((bool) $this->option('force'));
        $total = $query->count();

        if ($total === 0) {
            $this->info('No legacy covers to migrate.');

            return self::SUCCESS;
        }

        $this->info("{$prefix}Found $total user(s) with a legacy cover.");

        $migrated = $skipped = 0;

        $query->eachById(function (User $user) use ($folder, $util, $bridge, $cleaner, $dryRun, &$migrated, &$skipped): void {
            $this->migrateUser($user, $folder, $util, $bridge, $cleaner, $dryRun) ? $migrated++ : $skipped++;
        }, static::PAGE);

        $this->newLine();
        $this->info("{$prefix}Done. Migrated: $migrated, skipped: $skipped.");

        if ($migrated + $skipped < $total) {
            $this->warn('Not looked at: '.($total - $migrated - $skipped).'. Run the command again.');

            return self::FAILURE;
        }

        if (!$dryRun && $migrated > 0) {
            $this->comment('Legacy files in assets/covers and the users.cover column were left untouched.');
            $this->comment('Once you have verified the result, disable sycho/flarum-profile-cover in the admin panel.');
        }

        return self::SUCCESS;
    }

    protected function pendingUsers(bool $force): Builder
    {
        $query = User::query()
            ->whereNotNull('cover')
            ->where('cover', '!=', '');

        if (!$force) {
            $query->whereDoesntHave('coverStudioData', function ($q) {
                $q->whereNotNull('cover_file_id');
            });
        }

        return $query;
    }

    protected function migrateUser(User $user, string $folder, Util $util, UploadBridge $bridge, UploadedFileCleaner $cleaner, bool $dryRun): bool
    {
        $name = basename((string) $user->cover);
        $source = $folder.DIRECTORY_SEPARATOR.$name;

        if ($name === '' || !is_file($source)) {
            $this->warn("- {$user->username} (#{$user->id}): file '{$name}' not found, skipped.");

            return false;
        }

        $bytes = file_get_contents($source);
        $info = $bytes !== false ? @getimagesizefromstring($bytes) : false;

        if ($info === false || !in_array($info['mime'], UploadBridge::ALLOWED_MIMES, true)) {
            $this->warn("- {$user->username} (#{$user->id}): '{$name}' is not a supported image, skipped.");

            return false;
        }

        $mime = $info['mime'];

        if ($dryRun) {
            $this->line("- {$user->username} (#{$user->id}): would import '{$name}' ({$info[0]}x{$info[1]}, {$mime}).");

            return true;
        }

        try {
            $adapter = $util->getAdapterForMime($mime);

            if (!$adapter instanceof Flysystem) {
                $this->warn("- {$user->username} (#{$user->id}): no usable storage adapter for {$mime}, skipped.");

                return false;
            }

            $file = $this->newFile($name, $bytes, $info, $user);
            $bridge->drawThumbnail($file, $bytes);

            $uploaded = $adapter->upload($file, null, $bytes);

            if (!($uploaded instanceof File)) {
                $this->warn("- {$user->username} (#{$user->id}): storage upload failed, skipped.");

                return false;
            }

            $file = $uploaded;
            $file->upload_method = $util->setMethod($adapter);

            $template = $util->getTemplate('image-preview');

            if ($template instanceof Template) {
                $file->tag = $template;
            }

            $file->save();

            $data = CoverStudioUserData::forUser($user);
            $old = $data->cover_own ? $data->cover_file_id : null;

            $data->fill(CoverStudioUserData::NO_COVER);
            $data->cover_own = true;
            $data->cover_changed_at = Carbon::now();
            $data->cover_file_id = $file->id;
            $data->cover_url = $file->url;
            $data->cover_thumb_url = $file->thumbnail_url;
            $data->save();

            $cleaner->later($old, $user->id);

            $this->line("- {$user->username} (#{$user->id}): imported '{$name}'.");

            return true;
        } catch (\Throwable $e) {
            $this->warn("- {$user->username} (#{$user->id}): {$e->getMessage()}");

            return false;
        }
    }

    /**
     * @param array<mixed> $info
     */
    protected function newFile(string $name, string $bytes, array $info, User $user): File
    {
        do {
            $uuid = Uuid::uuid4()->toString();
        } while (File::byUuid($uuid)->exists());

        return (new File())->forceFill([
            'uuid'         => $uuid,
            'base_name'    => $name,
            'size'         => strlen($bytes),
            'type'         => $info['mime'],
            'actor_id'     => $user->id,
            'hidden'       => false,
            'shared'       => false,
            'image_width'  => $info[0],
            'image_height' => $info[1],
        ]);
    }
}
