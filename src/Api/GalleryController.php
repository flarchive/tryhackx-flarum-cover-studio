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
use TryHackX\CoverStudio\Gallery;

class GalleryController implements RequestHandlerInterface
{
    use ReadsUpload;

    public function __construct(protected Gallery $gallery)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $actor = RequestUtil::getActor($request);
        $actor->assertAdmin();

        $items = strtoupper($request->getMethod()) === 'DELETE'
            ? $this->gallery->remove($actor, (int) Arr::get($request->getAttribute('routeParameters', []), 'id'))
            : $this->gallery->add($actor, $this->upload($request, 'image', ['fileId']), Arr::get((array) $request->getParsedBody(), 'fileId'));

        return new JsonResponse(['items' => $items]);
    }
}
