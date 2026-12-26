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
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use TryHackX\CoverStudio\Console\MigrateSychoCommand;
use TryHackX\CoverStudio\CoverStudioUserData;

class SychoImportTest extends CoverStudioTestCase
{
    private const PEOPLE = 8;

    private static function sql(string $statement): void
    {
        $env = fn (string $name, string $default): string => getenv($name) ?: $default;
        $pdo = new \PDO(
            "mysql:host={$env('DB_HOST', '127.0.0.1')};port={$env('DB_PORT', '3306')};dbname={$env('DB_DATABASE', 'flarum_test')}",
            $env('DB_USERNAME', 'root'),
            (string) getenv('DB_PASSWORD')
        );
        $pdo->exec(str_replace('{users}', $env('DB_PREFIX', '').'users', $statement));
    }

    public static function setUpBeforeClass(): void
    {
        self::sql('alter table {users} add column if not exists cover varchar(150) null');
    }

    public static function tearDownAfterClass(): void
    {
        self::sql('alter table {users} drop column if exists cover');
    }

    public function test_nobody_is_left_out(): void
    {
        $people = [];

        for ($i = 0; $i < self::PEOPLE; $i++) {
            $people[] = ['id' => 100 + $i, 'username' => "person$i", 'email' => "person$i@machine.local", 'is_email_confirmed' => 1];
        }

        $this->prepareDatabase([User::class => $people]);
        $container = $this->app()->getContainer();
        $folder = $container->make('flarum.paths')->public.'/assets/covers';
        is_dir($folder) || mkdir($folder, 0777, true);
        copy($this->picture(), "$folder/old.png");
        $this->database()->table('users')->where('id', '>=', 100)->update(['cover' => 'old.png']);
        $this->database()->table('users')->where('id', 107)->update(['cover' => 'missing.png']);

        $command = new class() extends MigrateSychoCommand {
            protected const PAGE = 3;
        };
        $command->setLaravel($container);
        $code = $command->run(new ArrayInput([]), $output = new BufferedOutput());

        $this->assertStringContainsString('Migrated: 7, skipped: 1', $output->fetch());
        $this->assertSame(0, $code);
        $this->assertSame(7, CoverStudioUserData::query()->whereNotNull('cover_file_id')->where('cover_own', true)->count());
    }
}
