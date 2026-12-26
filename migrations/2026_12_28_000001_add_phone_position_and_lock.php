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

$columns = ['cover_phone_x', 'cover_phone_y', 'cover_phone_zoom', 'cover_changed_at', 'cover_locked_until'];

return [
    'up' => function (Builder $schema) {
        $schema->table('cover_studio_user_data', function (Blueprint $table) {
            $table->decimal('cover_phone_x', 5, 2)->nullable();
            $table->decimal('cover_phone_y', 5, 2)->nullable();
            $table->decimal('cover_phone_zoom', 4, 2)->nullable();
            $table->dateTime('cover_changed_at')->nullable();
            $table->dateTime('cover_locked_until')->nullable();
        });

        $db = $schema->getConnection();
        $files = $db->getQueryGrammar()->wrapTable('fof_upload_files');
        $cover = $db->getQueryGrammar()->wrap('cover_studio_user_data.cover_file_id');

        $db->table('cover_studio_user_data')
            ->whereNotNull('cover_file_id')
            ->update(['cover_changed_at' => $db->raw("(select created_at from $files where id = $cover)")]);
    },
    'down' => function (Builder $schema) use ($columns) {
        $schema->table('cover_studio_user_data', fn (Blueprint $table) => $table->dropColumn($columns));
    },
];
