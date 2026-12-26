<?php

/*
 * This file is part of tryhackx/flarum-cover-studio.
 *
 * Copyright (c) TryHackX.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace TryHackX\CoverStudio\Api;

use Flarum\Api\Context;
use Flarum\Api\Schema;
use TryHackX\CoverStudio\Gallery;

class ForumFields
{
    public function __invoke(): array
    {
        return [
            Schema\Arr::make('tryhackx-cover-studio.gallery')
                ->visible(fn (mixed $forum, Context $context) => !$context->getActor()->isGuest())
                ->get(fn () => array_map(
                    fn (array $item): array => ['id' => $item['id'], 'thumb' => $item['thumb'] ?? $item['url']],
                    resolve(Gallery::class)->list()->all()
                )),

            Schema\Boolean::make('tryhackx-cover-studio.can_moderate')
                ->get(fn (mixed $forum, Context $context) => $context->getActor()->hasPermission('user.edit')),
        ];
    }
}
