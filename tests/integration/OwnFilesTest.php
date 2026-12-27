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

use Carbon\Carbon;
use FoF\Upload\File;
use FoF\Upload\Repositories\FileRepository;

class OwnFilesTest extends CoverStudioTestCase
{
    public function test_a_replaced_cover_leaves_the_disk(): void
    {
        $covers = [$this->cover(), $this->cover(), $this->cover()];

        $this->assertGone($covers[0]);
        $this->assertGone($covers[1]);
        $this->assertKept($covers[2]);
        $this->assertSame(1, File::query()->count());
    }

    public function test_a_removed_cover_leaves_the_disk_and_the_row_goes_too(): void
    {
        $cover = $this->cover();

        $this->assertStatus(200, $this->call('DELETE', self::MEMBER, '/users/2/cover-studio'));
        $this->assertGone($cover);
        $this->assertNull($this->row());
    }

    public function test_an_image_picked_from_the_media_stays(): void
    {
        $picked = $this->cover();
        $this->row()->update(['cover_own' => false]);

        $this->cover();
        $this->assertKept($picked);
    }

    public function test_an_image_shown_in_a_post_stays(): void
    {
        $cover = $this->cover();
        $this->post("<r><p>[upl-image-preview uuid=$cover->uuid]</p></r>");

        $this->cover();
        $this->assertKept($cover);
    }

    public function test_an_image_shown_in_a_private_message_stays(): void
    {
        $cover = $this->cover();
        $db = $this->database();
        $db->getSchemaBuilder()->disableForeignKeyConstraints();
        $db->table('dialog_messages')->insert(['dialog_id' => 1, 'user_id' => 2, 'content' => $cover->url, 'created_at' => Carbon::now(), 'updated_at' => Carbon::now()]);
        $db->getSchemaBuilder()->enableForeignKeyConstraints();

        $this->cover();
        $this->assertKept($cover);
    }

    public function test_a_file_used_as_cover_and_avatar_stays_when_one_goes(): void
    {
        $file = $this->cover();
        $this->assertStatus(200, $this->call('POST', self::MEMBER, '/users/2/cover-studio/avatar', ['fileId' => $file->id]));
        $this->assertStatus(200, $this->call('DELETE', self::MEMBER, '/users/2/cover-studio'));

        $this->assertKept($file);
    }

    public function test_a_new_avatar_deletes_the_previous_original(): void
    {
        $this->assertStatus(200, $this->upload(self::MEMBER, '/users/2/cover-studio/avatar', 'avatar'));
        $first = File::query()->findOrFail($this->row()->avatar_file_id);
        $this->assertStatus(200, $this->call('PATCH', self::MEMBER, '/users/2/cover-studio/avatar', ['focusX' => 0]));
        $this->assertKept($first);

        $this->assertStatus(200, $this->upload(self::MEMBER, '/users/2/cover-studio/avatar', 'avatar'));
        $this->assertGone($first);
    }

    public function test_removing_the_avatar_in_flarum_deletes_the_original(): void
    {
        $this->assertStatus(200, $this->upload(self::MEMBER, '/users/2/cover-studio/avatar', 'avatar'));
        $original = File::query()->findOrFail($this->row()->avatar_file_id);

        $this->call('DELETE', self::MEMBER, '/users/2/avatar');
        $this->assertGone($original);
        $this->assertNull($this->row());
    }

    public function test_the_daily_limit(): void
    {
        $this->setting('tryhackx-cover-studio.uploads_per_day', '2');
        $this->cover();
        $this->cover();

        $body = $this->assertStatus(422, $this->upload(self::MEMBER, '/users/2/cover-studio', 'cover'));
        $this->assertStringContainsString('daily limit', $body['errors'][0]['detail']);
        $this->assertStatus(200, $this->upload(self::ADMIN, '/users/2/cover-studio', 'cover'));
    }

    public function test_the_cleanup_of_fof_upload_leaves_covers_alone(): void
    {
        $cover = $this->cover();
        $this->assertStatus(200, $this->upload(self::MEMBER, '/users/2/cover-studio/avatar', 'avatar'));
        $avatar = File::query()->findOrFail($this->row()->avatar_file_id);
        $unused = $this->cover(self::OTHER);
        $this->row(self::OTHER)->update(['cover_file_id' => null]);

        $deleted = $this->app()->getContainer()->make(FileRepository::class)->cleanUp(Carbon::now()->addDays(2));

        $this->assertSame(1, $deleted);
        $this->assertKept($cover);
        $this->assertKept($avatar);
        $this->assertGone($unused);
    }

    public function test_webp_covers_get_a_thumbnail(): void
    {
        $this->assertStatus(200, $this->upload(self::MEMBER, '/users/2/cover-studio', 'cover', $this->picture(2000, 700, 'webp'), [], 'webp'));
        $cover = File::query()->findOrFail($this->row()->cover_file_id);

        $this->assertTrue($this->onDisk($cover->thumbnail_path));
        $this->assertSame($cover->thumbnail_url, $this->row()->cover_thumb_url);
        $this->assertLessThan(2000, $cover->thumbnail_width);
    }

    public function test_a_moved_file_gives_the_cover_its_new_address(): void
    {
        $cover = $this->cover();
        $cover->url = 'https://cdn.machine.local/a.png';
        $cover->thumbnail_url = 'https://cdn.machine.local/a-thumb.webp';
        $cover->save();

        $this->assertSame('https://cdn.machine.local/a.png', $this->row()->cover_url);
        $this->assertSame('https://cdn.machine.local/a-thumb.webp', $this->row()->cover_thumb_url);
    }

    public function test_a_second_first_save_does_not_lose_the_other_one(): void
    {
        $this->app();
        $user = \Flarum\User\User::query()->findOrFail(self::MEMBER);
        $late = new \TryHackX\CoverStudio\CoverStudioUserData(['user_id' => $user->id]);
        $cover = $this->cover();

        $late->avatar_file_id = $cover->id;
        $late->avatar_original_url = $cover->url;
        $late->saveOrPurge();

        $this->assertSame($cover->id, $this->row()->cover_file_id);
        $this->assertSame($cover->id, $this->row()->avatar_file_id);
        $this->assertSame($cover->id, $late->cover_file_id);
    }
}
