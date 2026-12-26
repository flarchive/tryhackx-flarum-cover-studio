<?php

/*
 * This file is part of tryhackx/flarum-cover-studio.
 *
 * Copyright (c) TryHackX.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

$columns = [
    'cover_file_id', 'cover_url', 'cover_thumb_url', 'cover_focus_x', 'cover_focus_y', 'cover_zoom',
    'avatar_file_id', 'avatar_original_url', 'avatar_focus_x', 'avatar_focus_y', 'avatar_zoom',
];

return [
    'up' => function (Builder $schema) use ($columns) {
        if (!$schema->hasTable('cover_studio_user_data')) {
            $schema->create('cover_studio_user_data', function (Blueprint $table) {
                $table->unsignedInteger('user_id')->primary();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();

                $table->unsignedInteger('cover_file_id')->nullable();
                $table->foreign('cover_file_id')->references('id')->on('fof_upload_files')->nullOnDelete();
                $table->string('cover_url', 500)->nullable();
                $table->string('cover_thumb_url', 500)->nullable();
                $table->decimal('cover_focus_x', 5, 2)->default(50);
                $table->decimal('cover_focus_y', 5, 2)->default(50);
                $table->decimal('cover_zoom', 4, 2)->default(1);

                $table->unsignedInteger('avatar_file_id')->nullable();
                $table->foreign('avatar_file_id')->references('id')->on('fof_upload_files')->nullOnDelete();
                $table->string('avatar_original_url', 500)->nullable();
                $table->decimal('avatar_focus_x', 5, 2)->default(50);
                $table->decimal('avatar_focus_y', 5, 2)->default(50);
                $table->decimal('avatar_zoom', 4, 2)->default(1);
            });
        }

        if ($schema->hasColumn('users', 'cover_file_id')) {
            $db = $schema->getConnection();

            $db->table('cover_studio_user_data')->insertUsing(
                array_merge(['user_id'], $columns),
                $db->table('users')
                    ->select(array_merge(['id'], $columns))
                    ->where(function ($query) {
                        $query->whereNotNull('cover_file_id')->orWhereNotNull('avatar_file_id');
                    })
            );

            $schema->table('users', function (Blueprint $table) use ($columns) {
                $table->dropForeign(['cover_file_id']);
                $table->dropForeign(['avatar_file_id']);
                $table->dropColumn($columns);
            });
        }
    },

    'down' => fn (Builder $schema) => $schema->dropIfExists('cover_studio_user_data'),
];
