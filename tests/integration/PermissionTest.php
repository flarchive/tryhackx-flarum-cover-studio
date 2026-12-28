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

use Flarum\Api\Context;
use Flarum\Group\Group;
use TryHackX\CoverStudio\Api\UserCoverEndpoints;
use TryHackX\CoverStudio\Event\CoverChanged;

class PermissionTest extends CoverStudioTestCase
{
    public function test_a_moderator_removes_a_cover_without_the_right_to_an_own_one(): void
    {
        $this->cover();
        $this->database()->table('group_permission')->where('permission', 'tryhackx-cover-studio.setCover')->delete();

        $this->assertStatus(403, $this->upload(self::MODERATOR, '/users/3/cover-studio', 'cover'));
        $this->assertStatus(403, $this->call('DELETE', self::OTHER, '/users/2/cover-studio'));
        $this->assertStatus(200, $this->call('DELETE', self::MODERATOR, '/users/2/cover-studio'));
        $this->assertNull($this->row());
    }

    public function test_guests_and_members_cannot_touch_someone_else(): void
    {
        $this->assertStatus(403, $this->upload(self::OTHER, '/users/2/cover-studio', 'cover'));
        $this->assertStatus(403, $this->upload(self::OTHER, '/users/2/cover-studio/avatar', 'avatar'));
        $this->assertContains($this->send($this->request('DELETE', '/api/users/2/cover-studio'))->getStatusCode(), [400, 401]);
    }

    public function test_every_address_says_who_may_use_it(): void
    {
        $rules = [];

        foreach ($this->app()->getContainer()->make(UserCoverEndpoints::class)() as $endpoint) {
            $context = (new \ReflectionClass(Context::class))->newInstanceWithoutConstructor();
            $this->assertTrue($endpoint->getAuthenticated($context), $endpoint->name);
            $rules[$endpoint->method.' '.$endpoint->path] = $endpoint->getAuthorized($context);
        }

        $this->assertSame([
            'POST /{id}/cover-studio' => 'changeCover',
            'PATCH /{id}/cover-studio' => 'changeCover',
            'DELETE /{id}/cover-studio' => 'changeCover',
            'DELETE /{id}/cover-studio/lock' => 'edit',
            'POST /{id}/cover-studio/avatar' => 'setAvatarFocus',
            'PATCH /{id}/cover-studio/avatar' => 'setAvatarFocus',
        ], $rules);
    }

    public function test_no_address_answers_a_guest_or_another_member(): void
    {
        $this->cover();
        $before = $this->row()->getAttributes();

        foreach (['POST' => ['', '/avatar'], 'PATCH' => ['', '/avatar'], 'DELETE' => ['', '/lock']] as $method => $paths) {
            foreach ($paths as $path) {
                $guest = $this->request($method, '/api/users/2/cover-studio'.$path, ['json' => ['focusX' => 1]])->withAttribute('bypassCsrfToken', true);
                $this->assertStatus(401, $this->send($guest));
                $this->assertStatus(403, $this->call($method, self::OTHER, '/users/2/cover-studio'.$path, ['focusX' => 1]));
            }
        }

        $this->assertSame($before, $this->row()->getAttributes());
    }

    public function test_the_avatar_follows_flarums_own_permission(): void
    {
        $this->app();
        $this->database()->table('group_permission')->where('permission', 'user.editAvatar')->delete();

        $this->assertStatus(403, $this->upload(self::MEMBER, '/users/2/cover-studio/avatar', 'avatar'));
    }

    public function test_a_block_holds_until_it_is_lifted(): void
    {
        $this->cover();
        $body = $this->assertStatus(200, $this->call('DELETE', self::MODERATOR, '/users/2/cover-studio', ['lockDays' => 7]));

        $this->assertNotNull($body['data']['attributes']['coverLockedUntil']);
        $this->assertTrue($this->row()->coverLocked());

        $refused = $this->assertStatus(422, $this->upload(self::MEMBER, '/users/2/cover-studio', 'cover'));
        $this->assertStringContainsString('blocked', $refused['errors'][0]['detail']);
        $this->assertStatus(422, $this->call('DELETE', self::MEMBER, '/users/2/cover-studio'));
        $this->assertFalse($this->assertStatus(200, $this->call('GET', self::MEMBER, '/users/2'))['data']['attributes']['canSetCover']);

        $this->assertStatus(403, $this->call('DELETE', self::MEMBER, '/users/2/cover-studio/lock'));
        $this->assertStatus(200, $this->call('DELETE', self::MODERATOR, '/users/2/cover-studio/lock'));
        $this->assertNull($this->row());
        $this->cover();
    }

    public function test_nobody_blocks_oneself_and_others_do_not_see_the_block(): void
    {
        $this->cover(self::MODERATOR);
        $this->assertStatus(200, $this->call('DELETE', self::MODERATOR, '/users/3/cover-studio', ['lockDays' => -1]));
        $this->assertNull($this->row(self::MODERATOR));

        $this->assertStatus(200, $this->call('DELETE', self::MODERATOR, '/users/2/cover-studio', ['lockDays' => -1]));
        $this->assertStringStartsWith('9999-12-31', $this->assertStatus(200, $this->call('GET', self::MEMBER, '/users/2'))['data']['attributes']['coverLockedUntil']);
        $this->assertArrayNotHasKey('coverLockedUntil', $this->assertStatus(200, $this->call('GET', self::OTHER, '/users/2'))['data']['attributes']);
    }

    public function test_the_list_of_changed_covers_is_for_moderators(): void
    {
        $this->cover();
        $this->row()->update(['cover_changed_at' => '2026-01-01 00:00:00']);
        $this->cover(self::OTHER);

        $this->assertStatus(403, $this->call('GET', self::MEMBER, '/cover-studio/recent'));
        $list = $this->assertStatus(200, $this->call('GET', self::MODERATOR, '/cover-studio/recent'));
        $this->assertSame(['4', '2'], array_column($list['covers'], 'id'));
        $this->assertNull($list['next']);
    }

    public function test_the_change_is_announced(): void
    {
        $heard = [];
        $this->app()->getContainer()->make('events')->listen(CoverChanged::class, function (CoverChanged $event) use (&$heard): void {
            $heard[] = [$event->user->id, $event->actor->id, $event->file?->id];
        });

        $cover = $this->cover();
        $this->call('DELETE', self::MODERATOR, '/users/2/cover-studio');
        $this->call('DELETE', self::MODERATOR, '/users/2/cover-studio');

        $this->assertSame([[2, 2, $cover->id], [2, 3, null]], $heard);
    }

    public function test_members_may_set_a_cover_by_default(): void
    {
        $this->app();
        $this->assertTrue($this->database()->table('group_permission')->where(['group_id' => Group::MEMBER_ID, 'permission' => 'tryhackx-cover-studio.setCover'])->exists());
    }
}
