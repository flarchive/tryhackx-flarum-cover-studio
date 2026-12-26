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
use Illuminate\Support\Arr;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\CoverStudio\DefaultImageService;

class DefaultImageController implements RequestHandlerInterface
{
    use ReadsUpload;

    public function __construct(protected DefaultImageService $service)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $actor = RequestUtil::getActor($request);
        $actor->assertAdmin();

        $kind = (string) Arr::get($request->getAttribute('routeParameters', []), 'kind', '');
        $body = (array) $request->getParsedBody();

        $items = match (strtoupper($request->getMethod())) {
            'DELETE' => $this->service->remove($actor, $kind, $body['item'] ?? null),
            'PATCH' => $this->service->reposition($actor, $kind, $body),
            default => $this->service->set($actor, $kind, $this->upload($request, 'image', ['fileId']), $body),
        };

        return new JsonResponse(['items' => $items]);
    }
}
