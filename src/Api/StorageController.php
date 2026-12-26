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

use Carbon\Carbon;
use Flarum\Http\RequestUtil;
use FoF\Upload\File;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\CoverStudio\CoverStudioUserData;
use TryHackX\CoverStudio\Upload\UploadBridge;
use TryHackX\CoverStudio\Upload\UploadedFileCleaner;

class StorageController implements RequestHandlerInterface
{
    private const PAGE = 50;

    public function __construct(protected UploadedFileCleaner $cleaner)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        RequestUtil::getActor($request)->assertAdmin();

        if (strtoupper($request->getMethod()) === 'POST') {
            return new JsonResponse(['deleted' => $this->delete((array) Arr::get((array) $request->getParsedBody(), 'ids'))]);
        }

        $after = Arr::get($request->getQueryParams(), 'after');

        return new JsonResponse($after === null ? $this->summary() : $this->unused(max(0, (int) $after)));
    }

    /**
     * @return array{covers: int, avatars: int, bytes: int}
     */
    protected function summary(): array
    {
        $used = fn (string $column) => CoverStudioUserData::query()->whereNotNull($column)->select($column);

        return [
            'covers' => $used('cover_file_id')->count(),
            'avatars' => $used('avatar_file_id')->count(),
            'bytes' => (int) File::query()
                ->where(fn (Builder $query) => $query->whereIn('id', $used('cover_file_id'))->orWhereIn('id', $used('avatar_file_id')))
                ->sum('size'),
        ];
    }

    /**
     * @return array{files: array<int, array<string, mixed>>, next: int|null}
     */
    protected function unused(int $after): array
    {
        $candidates = File::query()
            ->with('actor')
            ->whereIn('type', UploadBridge::ALLOWED_MIMES)
            ->where('shared', false)
            ->where('id', '>', $after)
            ->where('created_at', '<', Carbon::now()->subDay())
            ->whereDoesntHave('posts')
            ->orderBy('id')
            ->limit(self::PAGE)
            ->get();

        return [
            'files' => $candidates->reject(fn (File $file): bool => $this->cleaner->isUsed($file))->map(fn (File $file): array => [
                'id' => $file->id,
                'name' => $file->base_name,
                'thumb' => $file->thumbnail_url ?: $file->url,
                'size' => $file->size,
                'owner' => $file->actor?->display_name,
                'createdAt' => Carbon::parse($file->created_at)->toRfc3339String(),
            ])->values()->all(),
            'next' => $candidates->count() === self::PAGE ? $candidates->last()->id : null,
        ];
    }

    /**
     * @param array<int, mixed> $ids
     *
     * @return list<int>
     */
    protected function delete(array $ids): array
    {
        $ids = array_slice(array_unique(array_map('intval', array_filter($ids, 'is_numeric'))), 0, self::PAGE);

        return array_values(array_filter($ids, fn (int $id): bool => $this->cleaner->delete($id, null)));
    }
}
