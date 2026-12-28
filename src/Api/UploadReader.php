<?php

namespace TryHackX\CoverStudio\Api;

use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;
use Illuminate\Support\Arr;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;

class UploadReader
{
    public function __construct(protected TranslatorInterface $translator)
    {
    }

    /**
     * @param list<string> $numbers fields that may name a file already on the forum
     * @throws ValidationException
     */
    public function read(ServerRequestInterface $request, string $field, array $numbers): ?UploadedFileInterface
    {
        $file = Arr::get($request->getUploadedFiles(), $field);

        if ($file instanceof UploadedFileInterface) {
            return $file;
        }

        if ($file === null && Arr::first($numbers, fn (string $name): bool => is_numeric(Arr::get((array) $request->getParsedBody(), $name)))) {
            return null;
        }

        throw new ValidationException([$field => $this->translator->trans('tryhackx-cover-studio.api.no_file')]);
    }
}
