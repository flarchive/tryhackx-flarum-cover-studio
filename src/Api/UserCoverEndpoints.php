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
use Flarum\Api\Endpoint;
use Flarum\User\User;
use Illuminate\Support\Arr;
use TryHackX\CoverStudio\AvatarFocusService;
use TryHackX\CoverStudio\CoverService;

class UserCoverEndpoints
{
    use ReadsUpload;

    public function __invoke(): array
    {
        return [
            Endpoint\Endpoint::make('coverStudio.cover.set')
                ->route('POST', '/{id}/cover-studio')
                ->action(function (Context $context): User {
                    [$actor, $user, $body, $position] = $this->read($context);
                    $file = $this->upload($context->request, 'cover', ['fileId', 'galleryId']);
                    $covers = resolve(CoverService::class);

                    if ($file !== null) {
                        return $covers->uploadAndSet($actor, $user, $file, ...$position);
                    }

                    return is_numeric($body['galleryId'] ?? null)
                        ? $covers->attachFromGallery($actor, $user, $body['galleryId'], ...$position)
                        : $covers->attachExisting($actor, $user, $body['fileId'] ?? null, ...$position);
                }),

            Endpoint\Endpoint::make('coverStudio.cover.focus')
                ->route('PATCH', '/{id}/cover-studio')
                ->action(function (Context $context): User {
                    [$actor, $user, $body] = $this->read($context);

                    return resolve(CoverService::class)->setFocus($actor, $user, $body);
                }),

            Endpoint\Endpoint::make('coverStudio.cover.remove')
                ->route('DELETE', '/{id}/cover-studio')
                ->action(function (Context $context): User {
                    [$actor, $user, $body] = $this->read($context);

                    return resolve(CoverService::class)->remove($actor, $user, $body['lockDays'] ?? null);
                }),

            Endpoint\Endpoint::make('coverStudio.cover.unlock')
                ->route('DELETE', '/{id}/cover-studio/lock')
                ->action(fn (Context $context): User => resolve(CoverService::class)->unlock($context->getActor(), $context->model)),

            Endpoint\Endpoint::make('coverStudio.avatar.set')
                ->route('POST', '/{id}/cover-studio/avatar')
                ->action(function (Context $context): User {
                    [$actor, $user, $body, $position] = $this->read($context);
                    $file = $this->upload($context->request, 'avatar', ['fileId']);
                    $avatars = resolve(AvatarFocusService::class);

                    return $file !== null
                        ? $avatars->uploadAndSet($actor, $user, $file, ...$position)
                        : $avatars->attachExisting($actor, $user, $body['fileId'] ?? null, ...$position);
                }),

            Endpoint\Endpoint::make('coverStudio.avatar.focus')
                ->route('PATCH', '/{id}/cover-studio/avatar')
                ->action(function (Context $context): User {
                    [$actor, $user, , $position] = $this->read($context);

                    return resolve(AvatarFocusService::class)->setFocus($actor, $user, ...$position);
                }),
        ];
    }

    /**
     * @return array{User, User, array<string, mixed>, array{mixed, mixed, mixed}}
     */
    protected function read(Context $context): array
    {
        $body = (array) $context->request->getParsedBody();

        return [$context->getActor(), $context->model, $body, [Arr::get($body, 'focusX'), Arr::get($body, 'focusY'), Arr::get($body, 'zoom')]];
    }
}
