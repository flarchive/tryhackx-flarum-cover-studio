<?php

namespace TryHackX\CoverStudio;

use Flarum\Foundation\AbstractImageValidator;
use Flarum\Locale\TranslatorInterface;
use Illuminate\Validation\Factory;
use Intervention\Image\ImageManager;
use TryHackX\CoverStudio\Support\UploadLimit;

class CoverValidator extends AbstractImageValidator
{
    public function __construct(
        Factory $validator,
        TranslatorInterface $translator,
        ImageManager $imageManager,
        protected UploadLimit $limit
    ) {
        parent::__construct($validator, $translator, $imageManager);
    }

    public function getMaxSize(): int
    {
        return $this->limit->cover();
    }

    protected function getAllowedTypes(): array
    {
        return ['jpeg', 'jpg', 'png', 'webp', 'gif'];
    }
}
