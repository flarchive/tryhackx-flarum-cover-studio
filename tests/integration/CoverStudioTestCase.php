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
use Flarum\Group\Group;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use FoF\Upload\File;
use Laminas\Diactoros\UploadedFile;
use Psr\Http\Message\ResponseInterface;
use TryHackX\CoverStudio\CoverStudioUserData;

abstract class CoverStudioTestCase extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected const ADMIN = 1;
    protected const MEMBER = 2;
    protected const MODERATOR = 3;
    protected const OTHER = 4;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-gdpr', 'flarum-messages', 'fof-upload', 'tryhackx-cover-studio');
        $this->setting('tryhackx-cover-studio.avatar_focus', true);
        $this->prepareDatabase([
            User::class => [
                $this->normalUser(),
                ['id' => self::MODERATOR, 'username' => 'moderator', 'email' => 'moderator@machine.local', 'is_email_confirmed' => 1],
                ['id' => self::OTHER, 'username' => 'other', 'email' => 'other@machine.local', 'is_email_confirmed' => 1],
            ],
            'group_user' => [['group_id' => Group::MODERATOR_ID, 'user_id' => self::MODERATOR]],
            'group_permission' => [
                ['group_id' => Group::MODERATOR_ID, 'permission' => 'user.edit'],
                ['group_id' => Group::MEMBER_ID, 'permission' => 'user.editAvatar'],
                ['group_id' => Group::MEMBER_ID, 'permission' => 'searchUsers'],
                ['group_id' => Group::GUEST_ID, 'permission' => 'viewForum'],
            ],
        ]);
    }

    protected function picture(int $width = 640, int $height = 360, string $type = 'png'): string
    {
        $path = tempnam(sys_get_temp_dir(), 'cs');
        $image = imagecreatetruecolor($width, $height);

        foreach ([0xCC2222, 0x22CC22, 0x2222CC] as $i => $colour) {
            imagefilledrectangle($image, intdiv($width * $i, 3), 0, intdiv($width * ($i + 1), 3), $height, $colour);
        }

        ('image'.$type)($image, $path);

        return $path;
    }

    protected function upload(int $actor, string $path, string $field, ?string $file = null, array $body = [], string $type = 'png'): ResponseInterface
    {
        $file ??= $this->picture(type: $type);
        $upload = new UploadedFile($file, filesize($file), UPLOAD_ERR_OK, "picture.$type", "image/$type");

        return $this->send(
            $this->request('POST', "/api$path", ['authenticatedAs' => $actor])->withUploadedFiles([$field => $upload])->withParsedBody($body)
        );
    }

    protected function call(string $method, int $actor, string $path, array $body = []): ResponseInterface
    {
        return $this->send($this->request($method, "/api$path", ['authenticatedAs' => $actor, 'json' => $body]));
    }

    protected function cover(int $user = self::MEMBER, ?int $actor = null, ?string $file = null): File
    {
        $this->assertStatus(200, $this->upload($actor ?? $user, "/users/$user/cover-studio", 'cover', $file));

        return File::query()->findOrFail($this->row($user)->cover_file_id);
    }

    protected function row(int $user = self::MEMBER): ?CoverStudioUserData
    {
        return CoverStudioUserData::query()->find($user);
    }

    protected function assertStatus(int $status, ResponseInterface $response): array
    {
        $body = (string) $response->getBody();
        $this->assertSame($status, $response->getStatusCode(), $body);

        return json_decode($body, true) ?? [];
    }

    protected function onDisk(?string $path): bool
    {
        return $path !== null && is_file($this->app()->getContainer()->make('flarum.paths')->public.'/assets/files/'.$path);
    }

    protected function assertGone(File $file): void
    {
        $this->assertNull(File::query()->find($file->id));
        $this->assertFalse($this->onDisk($file->path));
        $this->assertFalse($this->onDisk($file->thumbnail_path));
    }

    protected function assertKept(File $file): void
    {
        $this->assertNotNull(File::query()->find($file->id));
        $this->assertTrue($this->onDisk($file->path));
    }

    protected function message(string $content): void
    {
        $this->database()->table('dialogs')->insert(['id' => 1, 'type' => 'direct', 'last_message_at' => Carbon::now(), 'created_at' => Carbon::now(), 'updated_at' => Carbon::now()]);
        $this->database()->table('dialog_messages')->insert(['dialog_id' => 1, 'number' => 1, 'user_id' => self::MEMBER, 'content' => $content, 'created_at' => Carbon::now(), 'updated_at' => Carbon::now()]);
    }

    protected function post(string $content): void
    {
        $this->database()->table('discussions')->insert(['id' => 1, 'title' => 'x', 'slug' => 'x', 'user_id' => self::MEMBER, 'created_at' => Carbon::now(), 'comment_count' => 1]);
        $this->database()->table('posts')->insert(['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => self::MEMBER, 'type' => 'comment', 'content' => $content, 'created_at' => Carbon::now()]);
    }
}
