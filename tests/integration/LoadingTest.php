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

use Flarum\User\User;

class LoadingTest extends CoverStudioTestCase
{
    /**
     * @return array{int, array<string, mixed>}
     */
    protected function asked(string $address, ?int $asUser): array
    {
        $asked = 0;
        $this->database()->listen(function ($query) use (&$asked): void {
            $asked += str_contains($query->sql, 'cover_studio_user_data') ? 1 : 0;
        });
        $response = $this->send($this->request('GET', $address, $asUser ? ['authenticatedAs' => $asUser] : []));
        $this->assertStatus(200, $response);

        return [$asked, json_decode((string) $response->getBody(), true)];
    }

    public function test_covers_of_everybody_on_a_page_come_in_one_query(): void
    {
        $this->cover();

        [$asked, $json] = $this->asked('/api/users', self::ADMIN);
        $covers = array_column(array_column($json['data'], 'attributes'), 'coverUrl', 'username');

        $this->assertGreaterThan(3, count($covers));
        $this->assertNotEmpty($covers['normal']);
        $this->assertNull($covers['other']);
        $this->assertSame(1, $asked);
    }

    public function test_a_page_without_people_asks_for_no_covers(): void
    {
        $this->cover();

        $this->assertSame(0, $this->asked('/api', null)[0]);
    }

    public function test_reading_users_alone_asks_for_nothing(): void
    {
        $this->cover();
        $asked = 0;
        $this->database()->listen(function ($query) use (&$asked): void {
            $asked += str_contains($query->sql, 'cover_studio_user_data') ? 1 : 0;
        });

        $users = User::query()->get();
        $this->assertSame(0, $asked);
        $this->assertNotNull($users->firstWhere('id', self::MEMBER)->coverStudioData);
        $this->assertSame(1, $asked);
    }
}
