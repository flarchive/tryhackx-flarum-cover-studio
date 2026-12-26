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
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use TryHackX\CoverStudio\Support\Focus;

class UserCoverFields
{
    public function __construct(
        protected SettingsRepositoryInterface $settings
    ) {
    }

    public function __invoke(): array
    {
        $cover = fn (string $column): \Closure => fn (User $user) => $user->coverStudioData?->cover_file_id !== null ? $user->coverStudioData->$column : null;

        $phone = function (string $column) use ($cover): \Closure {
            return function (User $user) use ($cover, $column): ?float {
                $value = $cover($column)($user);

                return $value === null ? null : (float) $value;
            };
        };

        $selfOrEditor = function (User $user, Context $context): bool {
            $actor = $context->getActor();

            return $actor->id === $user->id || $actor->can('edit', $user);
        };

        return [
            Schema\Str::make('coverUrl')->get($cover('cover_url')),

            Schema\Str::make('coverThumbUrl')
                ->get(fn (User $user) => $cover('cover_thumb_url')($user) ?: $cover('cover_url')($user)),

            Schema\Number::make('coverFocusX')
                ->get(fn (User $user): float => (float) ($cover('cover_focus_x')($user) ?? Focus::DEFAULT)),

            Schema\Number::make('coverFocusY')
                ->get(fn (User $user): float => (float) ($cover('cover_focus_y')($user) ?? Focus::DEFAULT)),

            Schema\Number::make('coverZoom')
                ->get(fn (User $user): float => Focus::clampZoom((float) ($cover('cover_zoom')($user) ?? Focus::ZOOM_DEFAULT))),

            Schema\Number::make('coverPhoneX')->nullable()->get($phone('cover_phone_x')),
            Schema\Number::make('coverPhoneY')->nullable()->get($phone('cover_phone_y')),
            Schema\Number::make('coverPhoneZoom')->nullable()->get($phone('cover_phone_zoom')),

            Schema\Boolean::make('canSetCover')
                ->get(fn (User $user, Context $context) => $context->getActor()->can('setCover', $user)),

            Schema\Str::make('coverLockedUntil')
                ->nullable()
                ->visible($selfOrEditor)
                ->get(fn (User $user) => $user->coverStudioData?->coverLocked() ? $user->coverStudioData->cover_locked_until->toRfc3339String() : null),

            Schema\Str::make('avatarOriginalUrl')
                ->visible($selfOrEditor)
                ->get(fn (User $user) => $user->coverStudioData?->avatar_file_id !== null ? $user->coverStudioData->avatar_original_url : null),

            Schema\Number::make('avatarFocusX')
                ->visible($selfOrEditor)
                ->get(fn (User $user) => (float) ($user->coverStudioData?->avatar_focus_x ?? Focus::DEFAULT)),

            Schema\Number::make('avatarFocusY')
                ->visible($selfOrEditor)
                ->get(fn (User $user) => (float) ($user->coverStudioData?->avatar_focus_y ?? Focus::DEFAULT)),

            Schema\Number::make('avatarZoom')
                ->visible($selfOrEditor)
                ->get(fn (User $user) => Focus::clampZoom((float) ($user->coverStudioData?->avatar_zoom ?? Focus::ZOOM_DEFAULT))),

            Schema\Boolean::make('canSetAvatarFocus')
                ->get(function (User $user, Context $context) {
                    return (bool) $this->settings->get('tryhackx-cover-studio.avatar_focus')
                        && $context->getActor()->can('setAvatarFocus', $user);
                }),
        ];
    }
}
