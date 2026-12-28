<?php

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
    public function __construct(protected DefaultImageService $service, protected UploadReader $uploads)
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
            default => $this->service->set($actor, $kind, $this->uploads->read($request, 'image', ['fileId']), $body),
        };

        return new JsonResponse(['items' => $items]);
    }
}
