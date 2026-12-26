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

return [
    'up' => fn () => null,

    'down' => function (Builder $schema) {
        $schema->table('users', function (Blueprint $table) use ($schema) {
            if ($schema->hasColumn('users', 'cover_file_id')) {
                $table->dropForeign(['cover_file_id']);
                $table->dropColumn([
                    'cover_file_id',
                    'cover_url',
                    'cover_thumb_url',
                    'cover_focus_x',
                    'cover_focus_y',
                ]);
            }

            if ($schema->hasColumn('users', 'avatar_file_id')) {
                $table->dropForeign(['avatar_file_id']);
                $table->dropColumn([
                    'avatar_file_id',
                    'avatar_original_url',
                    'avatar_focus_x',
                    'avatar_focus_y',
                ]);
            }
        });
    },
];
