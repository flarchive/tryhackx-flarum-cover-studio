<?php

/*
 * This file is part of tryhackx/flarum-cover-studio.
 *
 * Copyright (c) TryHackX.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace TryHackX\CoverStudio\Tests\integration;

use Flarum\Gdpr\Data\Type;
use Flarum\User\User;
use FoF\Upload\File;
use Illuminate\Contracts\Filesystem\Factory;
use TryHackX\CoverStudio\Data\CoverStudio;

class AccountTest extends CoverStudioTestCase
{
    /**
     * @return array{File, File}
     */
    private function coverAndAvatar(int $user): array
    {
        $cover = $this->cover($user);
        $this->assertStatus(200, $this->upload($user, "/users/$user/cover-studio/avatar", 'avatar'));

        return [$cover, File::query()->findOrFail($this->row($user)->avatar_file_id)];
    }

    public function test_deleting_an_account_deletes_its_images(): void
    {
        [$cover, $avatar] = $this->coverAndAvatar(self::MEMBER);

        User::query()->findOrFail(self::MEMBER)->delete();

        $this->assertGone($cover);
        $this->assertGone($avatar);
    }

    public function test_a_refused_deletion_keeps_everything(): void
    {
        [$cover, $avatar] = $this->coverAndAvatar(self::ADMIN);

        try {
            User::query()->findOrFail(self::ADMIN)->delete();
            $this->fail('The main account must not be deletable.');
        } catch (\DomainException) {
        }

        $this->assertKept($cover);
        $this->assertKept($avatar);
        $this->assertNotNull($this->row(self::ADMIN));
    }

    public function test_gdpr_exports_and_forgets(): void
    {
        [$cover, $avatar] = $this->coverAndAvatar(self::MEMBER);
        $container = $this->app()->getContainer();
        $type = (new \ReflectionClass(CoverStudio::class))->newInstanceWithoutConstructor();
        $this->assertInstanceOf(Type::class, $type);
        (new \ReflectionProperty(Type::class, 'user'))->setValue($type, User::query()->findOrFail(self::MEMBER));

        $this->assertStringContainsString(basename($cover->url), implode('', $type->export()));

        $type->anonymize();
        $this->assertNull($this->row());
        $this->assertGone($cover);
        $this->assertGone($avatar);
        $this->assertNotNull($container->make(Factory::class));
    }
}
