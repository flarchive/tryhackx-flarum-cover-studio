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
use Illuminate\Database\Events\QueryExecuted;
use TryHackX\CoverStudio\Console\RefreshUrlsCommand;
use TryHackX\CoverStudio\DefaultImageService;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

class ForumImagesTest extends CoverStudioTestCase
{
    private function forum(int $actor = self::MEMBER): array
    {
        return $this->assertStatus(200, $this->call('GET', $actor, ''))['data']['attributes'];
    }

    private function images(): DefaultImageService
    {
        return $this->app()->getContainer()->make(DefaultImageService::class);
    }

    private function addDefault(string $kind): array
    {
        return $this->assertStatus(200, $this->upload(self::ADMIN, "/cover-studio/default/$kind", 'image'))['items'];
    }

    public function test_only_administrators_change_forum_images(): void
    {
        foreach (['/cover-studio/default/cover', '/cover-studio/default/avatar', '/cover-studio/gallery'] as $path) {
            $this->assertStatus(403, $this->upload(self::MODERATOR, $path, 'image'));
        }

        $this->assertStatus(403, $this->call('GET', self::MODERATOR, '/cover-studio/storage'));
        $this->assertStatus(403, $this->call('POST', self::MODERATOR, '/cover-studio/storage', ['ids' => [1]]));
        $this->assertStatus(422, $this->upload(self::ADMIN, '/cover-studio/default/banner', 'image'));
        $this->assertSame(0, File::query()->count());
    }

    public function test_up_to_six_default_covers(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $items = $this->addDefault('cover');
        }

        $this->assertCount(6, $items);
        $this->assertStatus(422, $this->upload(self::ADMIN, '/cover-studio/default/cover', 'image'));

        $moved = $this->assertStatus(200, $this->call('PATCH', self::ADMIN, '/cover-studio/default/cover', ['item' => 2, 'focusY' => 5]))['items'];
        $this->assertEquals([50, 5, 1], [$moved[2]['x'], $moved[2]['y'], $moved[2]['zoom']]);
        $moved = $this->assertStatus(200, $this->call('PATCH', self::ADMIN, '/cover-studio/default/cover', ['item' => 2, 'zoom' => 2]))['items'];
        $this->assertEquals([50, 5, 2], [$moved[2]['x'], $moved[2]['y'], $moved[2]['zoom']]);

        $this->assertCount(5, $this->assertStatus(200, $this->call('DELETE', self::ADMIN, '/cover-studio/default/cover', ['item' => 0]))['items']);
        $this->assertCount(5, $this->forum()['tryhackx-cover-studio.default_covers']);
    }

    public function test_a_shared_file_belongs_to_nobody_and_its_end_ends_the_default(): void
    {
        [$first] = $this->addDefault('cover');
        [, $second] = $this->addDefault('cover');
        $file = File::query()->findOrFail($first['id']);

        $this->assertNull($file->actor_id);
        $this->assertTrue((bool) $file->shared);

        $file->delete();
        $this->assertSame([$second['url']], array_column($this->images()->list('cover')->all(), 'url'));

        File::query()->findOrFail($second['id'])->forceFill(['hidden' => true])->save();
        $this->assertSame([], $this->images()->list('cover')->all());
    }

    public function test_the_default_avatar_is_drawn_once_in_three_sizes(): void
    {
        $disk = $this->app()->getContainer()->make('filesystem')->disk('flarum-avatars');
        [$item] = $this->addDefault('avatar');
        $first = $this->images()->avatarForForum();

        $this->assertStringContainsString('@3x.webp 3x', $first['srcset']);
        $this->assertTrue($disk->exists(basename($first['url'])));

        $this->assertStatus(200, $this->call('PATCH', self::ADMIN, '/cover-studio/default/avatar', ['focusX' => 0, 'zoom' => 2]));
        $second = $this->images()->avatarForForum();
        $this->assertNotSame($first['url'], $second['url']);
        $this->assertFalse($disk->exists(basename($first['url'])));

        $middle = imagecolorat(imagecreatefromstring($disk->get(basename($second['url']))), 50, 50);
        $this->assertGreaterThan(150, ($middle >> 16) & 255);

        File::query()->findOrFail($item['id'])->delete();
        $this->assertNull($this->images()->avatarForForum());
        $this->assertFalse($disk->exists(basename($second['url'])));
    }

    public function test_a_ready_made_cover_can_be_set_and_never_disappears_with_one_profile(): void
    {
        [$item] = $this->assertStatus(200, $this->upload(self::ADMIN, '/cover-studio/gallery', 'image'))['items'];
        $file = File::query()->findOrFail($item['id']);

        $this->assertSame([['id' => $item['id'], 'thumb' => $item['thumb'] ?? $item['url']]], $this->forum()['tryhackx-cover-studio.gallery']);
        $guest = json_decode((string) $this->send($this->request('GET', '/api'))->getBody(), true)['data']['attributes'];
        $this->assertArrayNotHasKey('tryhackx-cover-studio.gallery', $guest);

        $this->assertStatus(200, $this->call('POST', self::MEMBER, '/users/2/cover-studio', ['galleryId' => $item['id']]));
        $this->assertSame($file->id, $this->row()->cover_file_id);
        $this->cover();
        $this->assertKept($file);

        $this->assertStatus(200, $this->call('DELETE', self::ADMIN, "/cover-studio/gallery/{$item['id']}"));
        $this->assertStatus(422, $this->call('POST', self::MEMBER, '/users/2/cover-studio', ['galleryId' => $item['id']]));
    }

    public function test_the_storage_report_finds_and_deletes_only_unused_images(): void
    {
        $used = $this->cover();
        $unused = $this->cover(self::OTHER);
        $this->row(self::OTHER)->update(['cover_file_id' => null]);
        File::query()->update(['created_at' => '2026-01-01 00:00:00']);

        $this->assertSame(['covers' => 1, 'avatars' => 0, 'bytes' => $used->size], $this->assertStatus(200, $this->call('GET', self::ADMIN, '/cover-studio/storage')));

        $page = $this->assertStatus(200, $this->send($this->request('GET', '/api/cover-studio/storage', ['authenticatedAs' => self::ADMIN])->withQueryParams(['after' => 0])));
        $this->assertSame([$unused->id], array_column($page['files'], 'id'));

        $this->assertSame([$unused->id], $this->assertStatus(200, $this->call('POST', self::ADMIN, '/cover-studio/storage', ['ids' => [$used->id, $unused->id]]))['deleted']);
        $this->assertKept($used);
        $this->assertGone($unused);
    }

    /**
     * @return list<File>
     */
    private function oldFiles(int $count): array
    {
        $files = [];

        for ($i = 0; $i < $count; $i++) {
            $files[] = $this->cover(self::OTHER);
            $this->row(self::OTHER)->update(['cover_file_id' => null, 'cover_own' => false]);
        }

        File::query()->update(['created_at' => '2026-01-01 00:00:00']);

        return $files;
    }

    private function unused(): array
    {
        $request = $this->request('GET', '/api/cover-studio/storage', ['authenticatedAs' => self::ADMIN])->withQueryParams(['after' => 0]);

        return array_column($this->assertStatus(200, $this->send($request))['files'], 'id');
    }

    public function test_the_storage_report_leaves_images_that_are_written_anywhere(): void
    {
        [$byUuid, $byAddress, $inMessage, $shown, $unused] = $this->oldFiles(5);
        $this->post("<r><p>[upl-image-preview uuid=$byUuid->uuid]</p></r>");
        $this->database()->table('posts')->insert(['discussion_id' => 1, 'number' => 2, 'user_id' => self::MEMBER, 'type' => 'comment', 'content' => '<t>'.strtoupper($byAddress->url).'</t>', 'created_at' => Carbon::now()]);
        $this->message($inMessage->url);
        $this->cover();
        $this->row()->update(['avatar_file_id' => $shown->id]);

        $this->assertSame([$unused->id], $this->unused());

        $ids = array_map(fn (File $file): int => $file->id, [$byUuid, $byAddress, $inMessage, $shown, $unused]);
        $this->assertSame([$unused->id], $this->assertStatus(200, $this->call('POST', self::ADMIN, '/cover-studio/storage', ['ids' => $ids]))['deleted']);
        $this->assertKept($byUuid);
        $this->assertKept($byAddress);
        $this->assertKept($inMessage);
        $this->assertKept($shown);
        $this->assertGone($unused);
    }

    public function test_the_storage_report_asks_the_database_as_often_for_one_image_as_for_many(): void
    {
        $asked = 0;
        $this->database()->listen(function (QueryExecuted $query) use (&$asked): void {
            $asked++;
        });
        $count = function () use (&$asked): array {
            $asked = 0;

            return [count($this->unused()), $asked];
        };

        [$file] = $this->oldFiles(1);
        $this->unused();
        [$one, $few] = $count();

        for ($i = 1; $i < 9; $i++) {
            $file->replicate()->forceFill(['uuid' => "$file->uuid-$i", 'url' => "$file->url-$i"])->save();
        }

        File::query()->update(['created_at' => '2026-01-01 00:00:00']);
        [$nine, $many] = $count();

        $this->assertSame([1, 9], [$one, $nine]);
        $this->assertSame($few, $many);
    }

    public function test_the_addresses_can_be_written_again(): void
    {
        $cover = $this->cover();
        [$item] = $this->addDefault('cover');
        $right = $this->row()->cover_url;
        $this->row()->update(['cover_url' => 'https://old.machine.local/x.png']);
        $settings = $this->app()->getContainer()->make('flarum.settings');
        $settings->set('tryhackx-cover-studio.default_covers', json_encode([['url' => $item['url'], 'x' => 1, 'y' => 2, 'zoom' => 1]]));

        $run = function (array $options) use (&$output): int {
            $command = $this->app()->getContainer()->make(RefreshUrlsCommand::class);
            $command->setLaravel($this->app()->getContainer());

            return $command->run(new ArrayInput($options), $output = new BufferedOutput());
        };

        $this->assertSame(0, $run(['--dry-run' => true]));
        $this->assertSame('https://old.machine.local/x.png', $this->row()->cover_url);

        $this->assertSame(0, $run(['--thumbnails' => true]));
        $this->assertStringContainsString('Addresses changed: 2', $output->fetch());
        $this->assertSame(str_replace('\\', '/', $this->app()->getContainer()->make(FileRepository::class)->getUrlForFile($cover)), str_replace('\\', '/', $this->row()->cover_url));
        $this->assertStringContainsString(basename($right), $this->row()->cover_url);
        $this->assertSame($item['id'], json_decode($settings->get('tryhackx-cover-studio.default_covers'), true)[0]['id']);
    }
}
