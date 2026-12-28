<?php

namespace TryHackX\CoverStudio\Api;

use Flarum\Api\Context;
use Flarum\Api\Schema;
use Flarum\Settings\SettingsRepositoryInterface;
use TryHackX\CoverStudio\Gallery;
use TryHackX\CoverStudio\Support\ImageList;

class ForumFields
{
    public function __construct(protected SettingsRepositoryInterface $settings)
    {
    }

    public function __invoke(): array
    {
        return [
            Schema\Arr::make(Gallery::KEY)
                ->visible(fn (mixed $forum, Context $context) => !$context->getActor()->isGuest())
                ->get(fn () => array_map(
                    fn (array $item): array => ['id' => $item['id'], 'thumb' => $item['thumb'] ?? $item['url']],
                    (new ImageList($this->settings, Gallery::KEY))->all()
                )),

            Schema\Boolean::make('tryhackx-cover-studio.can_moderate')
                ->get(fn (mixed $forum, Context $context) => $context->getActor()->hasPermission('user.edit')),
        ];
    }
}
