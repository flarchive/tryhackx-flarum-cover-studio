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

use Flarum\Http\RequestUtil;
use Flarum\Http\SlugManager;
use Flarum\User\User;
use Illuminate\Support\Arr;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\CoverStudio\CoverStudioUserData;

class RecentCoversController implements RequestHandlerInterface
{
    private const PAGE = 24;

    public function __construct(protected SlugManager $slugs)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $actor = RequestUtil::getActor($request);
        $actor->assertRegistered();
        $actor->assertPermission($actor->hasPermission('user.edit'));

        $offset = max(0, (int) Arr::get($request->getQueryParams(), 'offset', 0));

        $rows = CoverStudioUserData::query()
            ->whereNotNull('cover_file_id')
            ->orderByRaw('cover_changed_at is null')
            ->orderByDesc('cover_changed_at')
            ->orderByDesc('cover_file_id')
            ->offset($offset)
            ->limit(self::PAGE + 1)
            ->get();

        $users = User::query()->whereVisibleTo($actor)->findMany($rows->pluck('user_id'))->keyBy('id');
        $covers = [];

        foreach ($rows->take(self::PAGE) as $row) {
            $user = $users->get($row->user_id);

            if ($user === null) {
                continue;
            }

            $covers[] = [
                'id' => (string) $user->id,
                'slug' => $this->slugs->forResource(User::class)->toSlug($user),
                'name' => $user->display_name,
                'avatar' => $user->avatar_url,
                'url' => $row->cover_thumb_url ?: $row->cover_url,
                'x' => $row->cover_phone_x ?? $row->cover_focus_x,
                'y' => $row->cover_phone_y ?? $row->cover_focus_y,
                'zoom' => $row->cover_phone_zoom ?? $row->cover_zoom,
                'changedAt' => $row->cover_changed_at?->toRfc3339String(),
                'canRemove' => $actor->can('setCover', $user),
            ];
        }

        return new JsonResponse(['covers' => $covers, 'next' => $rows->count() > self::PAGE ? $offset + self::PAGE : null]);
    }
}
