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

use FoF\Upload\File;

class PositionTest extends CoverStudioTestCase
{
    public function test_the_position_and_the_phones_own_one(): void
    {
        $this->cover();
        $phone = ['focusX' => 10, 'focusY' => 20, 'zoom' => 2];
        $user = $this->assertStatus(200, $this->call('PATCH', self::MEMBER, '/users/2/cover-studio', ['focusY' => 0, 'zoom' => 9, 'phone' => $phone]));

        $this->assertEquals([50, 0, 4], array_values(array_intersect_key($user['data']['attributes'], array_flip(['coverFocusX', 'coverFocusY', 'coverZoom']))));
        $this->assertEquals([10, 20, 2], array_values(array_intersect_key($user['data']['attributes'], array_flip(['coverPhoneX', 'coverPhoneY', 'coverPhoneZoom']))));

        $user = $this->assertStatus(200, $this->call('PATCH', self::MEMBER, '/users/2/cover-studio', ['focusX' => 30]));
        $this->assertEquals(10, $user['data']['attributes']['coverPhoneX']);

        $user = $this->assertStatus(200, $this->call('PATCH', self::MEMBER, '/users/2/cover-studio', ['phone' => null]));
        $this->assertNull($user['data']['attributes']['coverPhoneX']);
        $this->assertEquals(30, $user['data']['attributes']['coverFocusX']);
    }

    public function test_wrong_values_are_refused(): void
    {
        $this->cover();
        $this->assertStatus(422, $this->call('PATCH', self::MEMBER, '/users/2/cover-studio', ['focusX' => 'left']));
        $this->assertStatus(422, $this->call('PATCH', self::MEMBER, '/users/2/cover-studio', ['phone' => ['zoom' => 'big']]));
        $this->assertStatus(422, $this->call('PATCH', self::OTHER, '/users/4/cover-studio', ['focusX' => 1]));
    }

    public function test_no_file_a_list_of_files_and_a_wrong_number(): void
    {
        $this->assertStringContainsString('No file arrived', $this->assertStatus(422, $this->call('POST', self::MEMBER, '/users/2/cover-studio'))['errors'][0]['detail']);

        $request = $this->request('POST', '/api/users/2/cover-studio', ['authenticatedAs' => self::MEMBER])->withUploadedFiles(['cover' => []]);
        $this->assertStatus(422, $this->send($request));
        $this->assertStatus(422, $this->call('POST', self::MEMBER, '/users/2/cover-studio', ['fileId' => 999]));
    }

    public function test_only_own_images_can_be_picked(): void
    {
        $foreign = $this->cover(self::OTHER);
        $this->assertStatus(422, $this->call('POST', self::MEMBER, '/users/2/cover-studio', ['fileId' => $foreign->id]));

        $foreign->update(['actor_id' => self::MEMBER, 'type' => 'image/svg+xml']);
        $this->assertStatus(422, $this->call('POST', self::MEMBER, '/users/2/cover-studio', ['fileId' => $foreign->id]));

        $foreign->update(['type' => 'image/png']);
        $this->assertStatus(200, $this->call('POST', self::MEMBER, '/users/2/cover-studio', ['fileId' => $foreign->id]));
        $this->assertFalse($this->row()->cover_own);
    }

    public function test_the_lowest_limit_applies_before_anything_is_stored(): void
    {
        $this->setting('fof-upload.maxFileSize', '64');
        $noise = tempnam(sys_get_temp_dir(), 'cs');
        $image = imagecreatetruecolor(300, 300);

        for ($i = 0; $i < 90000; $i++) {
            imagesetpixel($image, $i % 300, intdiv($i, 300), random_int(0, 0xFFFFFF));
        }

        imagepng($image, $noise);
        $this->assertGreaterThan(65 * 1024, filesize($noise));

        $forum = $this->assertStatus(200, $this->call('GET', self::MEMBER, ''))['data']['attributes'];
        $this->assertSame(64, $forum['tryhackx-cover-studio.max_size']);
        $this->assertSame(64, $forum['tryhackx-cover-studio.avatar_max_size']);
        $this->assertStatus(422, $this->upload(self::MEMBER, '/users/2/cover-studio', 'cover', $noise));
        $this->assertStatus(422, $this->upload(self::MEMBER, '/users/2/cover-studio/avatar', 'avatar', $noise));
        $this->assertSame(0, File::query()->count());
    }

    public function test_the_avatar_stays_the_same_when_the_same_position_is_saved_again(): void
    {
        $disk = fn () => $this->app()->getContainer()->make('filesystem')->disk('flarum-avatars');
        $name = fn () => $this->database()->table('users')->where('id', 2)->value('avatar_url');

        $this->assertStatus(200, $this->upload(self::MEMBER, '/users/2/cover-studio/avatar', 'avatar'));
        $before = $disk()->get($name());
        $this->assertStatus(200, $this->call('PATCH', self::MEMBER, '/users/2/cover-studio/avatar'));

        $this->assertSame($before, $disk()->get($name()));
    }
}
