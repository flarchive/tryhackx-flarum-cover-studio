<?php

/*
 * This file is part of tryhackx/flarum-cover-studio.
 *
 * Copyright (c) TryHackX.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

use Illuminate\Database\Schema\Builder;

$key = fn (string $name): string => "tryhackx-cover-studio.default_$name";
$old = ['url' => '', 'focus_x' => 50, 'focus_y' => 50, 'zoom' => 1];

return [
    'up' => function (Builder $schema) use ($key, $old) {
        $db = $schema->getConnection();

        foreach (['cover', 'avatar'] as $kind) {
            $keys = array_map(fn (string $name): string => $key("{$kind}_$name"), array_keys($old));
            $stored = $db->table('settings')->whereIn('key', $keys)->pluck('value', 'key');
            $url = (string) ($stored[$key("{$kind}_url")] ?? '');

            if ($url !== '') {
                $file = $db->table('fof_upload_files')->where('url', $url)->where('shared', true)->first();
                $item = [
                    'id' => $file?->id,
                    'url' => $url,
                    'thumb' => $file?->thumbnail_url,
                    'x' => (float) ($stored[$key("{$kind}_focus_x")] ?? 50),
                    'y' => (float) ($stored[$key("{$kind}_focus_y")] ?? 50),
                    'zoom' => (float) ($stored[$key("{$kind}_zoom")] ?? 1),
                ];

                $db->table('settings')->updateOrInsert(['key' => $key("{$kind}s")], ['value' => json_encode([$item], JSON_UNESCAPED_SLASHES)]);
            }

            $db->table('settings')->whereIn('key', $keys)->delete();
        }
    },
    'down' => function (Builder $schema) use ($key) {
        $db = $schema->getConnection();

        foreach (['cover', 'avatar'] as $kind) {
            $items = json_decode((string) $db->table('settings')->where('key', $key("{$kind}s"))->value('value'), true);

            if (isset($items[0]['url'])) {
                foreach (['url' => 'url', 'focus_x' => 'x', 'focus_y' => 'y', 'zoom' => 'zoom'] as $name => $field) {
                    $db->table('settings')->updateOrInsert(['key' => $key("{$kind}_$name")], ['value' => (string) $items[0][$field]]);
                }
            }

            $db->table('settings')->where('key', $key("{$kind}s"))->delete();
        }
    },
];
