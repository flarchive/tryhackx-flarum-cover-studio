<?php

/*
 * This file is part of tryhackx/flarum-cover-studio.
 *
 * Copyright (c) TryHackX.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace TryHackX\CoverStudio;

use Flarum\Foundation\ValidationException;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use FoF\Upload\File;
use Psr\Http\Message\UploadedFileInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use TryHackX\CoverStudio\Support\Focus;
use TryHackX\CoverStudio\Support\ImageList;
use TryHackX\CoverStudio\Upload\UploadBridge;

class DefaultImageService
{
    public const LIMITS = ['cover' => 6, 'avatar' => 1];

    public function __construct(
        protected SettingsRepositoryInterface $settings,
        protected CoverValidator $validator,
        protected UploadBridge $bridge,
        protected TranslatorInterface $translator,
        protected Focus $focus,
        protected DefaultAvatarRenderer $renderer,
        protected Gallery $gallery
    ) {
    }

    public function list(string $kind): ImageList
    {
        return new ImageList($this->settings, "tryhackx-cover-studio.default_{$kind}s");
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<int, array<string, mixed>>
     */
    public function set(User $actor, string $kind, ?UploadedFileInterface $upload, array $body): array
    {
        $this->assert($actor, $kind);

        $items = $this->list($kind)->all();
        $at = $this->position($items, $kind, $body['item'] ?? null);

        if ($upload !== null) {
            $this->validator->assertImageValid('image', $upload);
            $file = $this->bridge->uploadImage($upload, $actor, $actor, true);
        } else {
            $file = $this->bridge->resolveSharedImage($body['fileId'] ?? throw $this->failure('no_file'));
        }

        $items[$at] = ImageList::item(
            $file,
            $this->focus->parse($body['focusX'] ?? null),
            $this->focus->parse($body['focusY'] ?? null),
            $this->focus->parseZoom($body['zoom'] ?? null)
        );

        return $this->save($kind, $items);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<int, array<string, mixed>>
     */
    public function reposition(User $actor, string $kind, array $body): array
    {
        $this->assert($actor, $kind);

        $items = $this->list($kind)->all();
        $at = $this->existing($items, $body['item'] ?? null) ?? throw $this->failure('no_default_image');

        $items[$at]['x'] = $this->focus->parse($body['focusX'] ?? null, $items[$at]['x']);
        $items[$at]['y'] = $this->focus->parse($body['focusY'] ?? null, $items[$at]['y']);
        $items[$at]['zoom'] = $this->focus->parseZoom($body['zoom'] ?? null, $items[$at]['zoom']);

        return $this->save($kind, $items);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function remove(User $actor, string $kind, mixed $item): array
    {
        $this->assert($actor, $kind);

        $items = $this->list($kind)->all();
        $at = $this->existing($items, $item);

        if ($at !== null) {
            unset($items[$at]);
        }

        return $this->save($kind, $items);
    }

    public function fileChanged(File $file, bool $gone): void
    {
        $this->list('cover')->fileChanged($file, $gone);
        $this->gallery->list()->fileChanged($file, $gone);

        if ($this->list('avatar')->fileChanged($file, $gone) && $gone) {
            $this->renderer->render(null);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function avatarForForum(): ?array
    {
        return $this->renderer->attribute() ?? $this->list('avatar')->all()[0] ?? null;
    }

    public function renderAvatar(): bool
    {
        return $this->renderer->render($this->list('avatar')->all()[0] ?? null);
    }

    /**
     * @param array<int, array<string, mixed>> $items
     *
     * @return array<int, array<string, mixed>>
     */
    protected function save(string $kind, array $items): array
    {
        $this->list($kind)->save($items);

        if ($kind === 'avatar') {
            $this->renderAvatar();
        }

        return $this->list($kind)->all();
    }

    /**
     * @param array<int, array<string, mixed>> $items
     */
    protected function existing(array $items, mixed $item): ?int
    {
        if ($item === null || $item === '') {
            return $items === [] ? null : 0;
        }

        return is_numeric($item) && isset($items[(int) $item]) ? (int) $item : null;
    }

    /**
     * @param array<int, array<string, mixed>> $items
     */
    protected function position(array $items, string $kind, mixed $item): int
    {
        if (self::LIMITS[$kind] === 1) {
            return 0;
        }

        if ($item !== null && $item !== '') {
            return $this->existing($items, $item) ?? throw $this->failure('no_default_image');
        }

        return count($items) < self::LIMITS[$kind] ? count($items) : throw $this->failure('too_many_defaults', ['{max}' => self::LIMITS[$kind]]);
    }

    protected function assert(User $actor, string $kind): void
    {
        $actor->assertAdmin();

        if (!isset(self::LIMITS[$kind])) {
            throw $this->failure('unknown_default_kind');
        }
    }

    /**
     * @param array<string, mixed> $parameters
     */
    protected function failure(string $reason, array $parameters = []): ValidationException
    {
        return new ValidationException(['image' => $this->translator->trans("tryhackx-cover-studio.api.$reason", $parameters)]);
    }
}
