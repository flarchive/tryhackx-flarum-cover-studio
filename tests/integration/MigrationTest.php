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

use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

class MigrationTest extends CoverStudioTestCase
{
    private Builder $schema;

    protected function setUp(): void
    {
        parent::setUp();

        $config = $this->database()->getConfig();
        $this->schema = (new ConnectionFactory($this->app()->getContainer()))->make(['prefix' => 'mig_'] + $config, 'migrations')->getSchemaBuilder();
        $this->clean();
        $this->schema->create('users', fn (Blueprint $table) => $table->increments('id'));
        $this->schema->create('fof_upload_files', function (Blueprint $table) {
            $table->increments('id');
            $table->string('url');
            $table->string('thumbnail_url')->nullable();
            $table->boolean('shared')->default(false);
            $table->dateTime('created_at')->nullable();
        });
        $this->schema->create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
        });
    }

    protected function tearDown(): void
    {
        $this->clean();
        parent::tearDown();
    }

    private function clean(): void
    {
        foreach (['cover_studio_user_data', 'users', 'fof_upload_files', 'settings'] as $table) {
            $this->schema->dropIfExists($table);
        }
    }

    private function migrate(string $way): void
    {
        $files = glob(dirname(__DIR__, 2).'/migrations/*.php');

        foreach ($way === 'up' ? $files : array_reverse($files) as $file) {
            if (!str_contains($file, 'default_permissions')) {
                (require $file)[$way]($this->schema);
            }
        }
    }

    public function test_a_fresh_install_leaves_the_users_table_alone(): void
    {
        $this->migrate('up');

        $this->assertSame(['id'], $this->schema->getColumnListing('users'));
        $this->assertTrue($this->schema->hasColumns('cover_studio_user_data', ['cover_own', 'cover_phone_x', 'cover_locked_until']));

        $this->migrate('down');
        $this->assertFalse($this->schema->hasTable('cover_studio_user_data'));
        $this->assertSame(['id'], $this->schema->getColumnListing('users'));
    }

    public function test_data_of_2_1_0_moves_along(): void
    {
        $this->schema->table('users', function (Blueprint $table) {
            foreach (['cover', 'avatar'] as $kind) {
                $table->unsignedInteger("{$kind}_file_id")->nullable();
                $table->foreign("{$kind}_file_id")->references('id')->on('fof_upload_files')->nullOnDelete();
                $table->decimal("{$kind}_focus_x", 5, 2)->default(50);
                $table->decimal("{$kind}_focus_y", 5, 2)->default(50);
                $table->decimal("{$kind}_zoom", 4, 2)->default(1);
            }

            $table->string('cover_url', 500)->nullable();
            $table->string('cover_thumb_url', 500)->nullable();
            $table->string('avatar_original_url', 500)->nullable();
        });

        $db = $this->schema->getConnection();
        $db->table('fof_upload_files')->insert([
            ['id' => 7, 'url' => 'https://a/7.png', 'thumbnail_url' => null, 'shared' => false, 'created_at' => '2026-07-01 10:00:00'],
            ['id' => 8, 'url' => 'https://a/8.png', 'thumbnail_url' => 'https://a/8t.png', 'shared' => true, 'created_at' => '2026-07-01 10:00:00'],
        ]);
        $db->table('users')->insert([['id' => 1, 'cover_file_id' => 7, 'cover_url' => 'https://a/7.png', 'cover_focus_x' => 12], ['id' => 2, 'cover_file_id' => null, 'cover_url' => null, 'cover_focus_x' => 50]]);
        $db->table('settings')->insert([
            ['key' => 'tryhackx-cover-studio.default_cover_url', 'value' => 'https://a/8.png'],
            ['key' => 'tryhackx-cover-studio.default_cover_focus_x', 'value' => '30'],
            ['key' => 'tryhackx-cover-studio.default_avatar_url', 'value' => ''],
        ]);

        $this->migrate('up');

        $row = $db->table('cover_studio_user_data')->get();
        $this->assertCount(1, $row);
        $this->assertSame([7, '12.00', '2026-07-01 10:00:00'], [$row[0]->cover_file_id, $row[0]->cover_focus_x, $row[0]->cover_changed_at]);
        $this->assertSame(['id'], $this->schema->getColumnListing('users'));
        $this->assertSame(
            ['tryhackx-cover-studio.default_covers' => '[{"id":8,"url":"https://a/8.png","thumb":"https://a/8t.png","x":30,"y":50,"zoom":1}]'],
            $db->table('settings')->pluck('value', 'key')->map(fn ($value) => str_replace('.0', '', $value))->all()
        );
    }
}
