<?php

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
    public function __construct(protected Gallery $gallery, protected UploadReader $uploads)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $actor = RequestUtil::getActor($request);
        $actor->assertAdmin();

        $items = strtoupper($request->getMethod()) === 'DELETE'
            ? $this->gallery->remove($actor, (int) Arr::get($request->getAttribute('routeParameters', []), 'id'))
            : $this->gallery->add($actor, $this->uploads->read($request, 'image', ['fileId']), Arr::get((array) $request->getParsedBody(), 'fileId'));

        return new JsonResponse(['items' => $items]);
    }
}
