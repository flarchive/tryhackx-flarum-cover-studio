<?php

namespace TryHackX\CoverStudio\Api;

use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;
use Illuminate\Support\Arr;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;

trait ReadsUpload
{
    /**
     * @param list<string> $numbers
     * @throws ValidationException
     */
    protected function upload(ServerRequestInterface $request, string $field, array $numbers): ?UploadedFileInterface
    {
        $file = Arr::get($request->getUploadedFiles(), $field);

        if ($file instanceof UploadedFileInterface) {
            return $file;
        }

        if ($file === null && Arr::first($numbers, fn (string $name): bool => is_numeric(Arr::get((array) $request->getParsedBody(), $name)))) {
            return null;
        }

        throw new ValidationException([$field => resolve(TranslatorInterface::class)->trans('tryhackx-cover-studio.api.no_file')]);
    }
}
