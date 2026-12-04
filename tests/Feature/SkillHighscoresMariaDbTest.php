<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Application\GameCharacter\Highscores\ListPublicCharacterHighscores;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Owns a disposable database only; never migrate or seed the configured application/game databases. */
class SkillHighscoresMariaDbTest extends TestCase
{
    public function test_real_mariadb_keeps_exact_progress_and_caps_a_ten_thousand_character_ranking(): void
    {
        if (getenv('LAAC_TEST_MARIADB_HIGHSCORES') !== '1') {
            $this->markTestSkipped('Enable LAAC_TEST_MARIADB_HIGHSCORES=1 for the disposable MariaDB check.');
        }
        $name = 'laac_skills_test_'.bin2hex(random_bytes(6));
        $original = config('database.connections.app');
        $settings = [
            'driver' => 'mysql', 'host' => getenv('LAAC_ONLINE_MARIADB_HOST') ?: 'app-db', 'port' => 3306,
            'username' => getenv('LAAC_ONLINE_MARIADB_USER') ?: 'root',
            'password' => getenv('LAAC_ONLINE_MARIADB_PASSWORD') ?: 'root',
            'database' => 'mysql', 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '',
        ];
        config()->set('database.connections.skills_admin_test', $settings);
        $admin = DB::connection('skills_admin_test');
        $admin->statement('CREATE DATABASE `'.$name.'`');
        try {
            $settings['database'] = $name;
            config()->set('database.connections.app', $settings);
            DB::purge('app');
            $connection = DB::connection('app');
            $this->assertSame($name, $connection->getDatabaseName());
            $this->assertSame(0, Artisan::call('migrate', ['--database' => 'app', '--force' => true]));
            $this->seedRanking();
            config()->set('game-driver.driver', 'tfs');
            config()->set('game-driver.profile', 'nekiro-1.5-8.6');
            config()->set('game-worlds.default', 'primary');
            config()->set('game-worlds.worlds', [
                'primary' => ['name' => 'Primary', 'server_key' => 'primary', 'public' => true],
            ]);
            config()->set('database.connections.game', ['driver' => 'invalid']);
            $reader = app(ListPublicCharacterHighscores::class);
            $page = $reader->list('primary', null, 50, 1, 'sword');
            $this->assertSame(200, $page->total());
            $this->assertSame(['Player 00001', 'Player 00002'], $page->pluck('name')->take(2)->all());
            $this->assertSame('18446744073709551615', (string) $connection->table('game_character_skills')
                ->where('game_character_id', 1)->value('progress'));
            $this->assertCount(50, $reader->list('primary', null, 50, 4, 'sword')->items());
            $this->assertCount(0, $reader->list('primary', null, 50, 5, 'sword')->items());
            $this->assertSame(4, $page->lastPage());
        } finally {
            DB::purge('app');
            config()->set('database.connections.app', $original);
            $admin->statement('DROP DATABASE `'.$name.'`');
            DB::purge('skills_admin_test');
        }
    }

    /** Bulk fixture inserts keep the native-engine test representative without model-event overhead. */
    private function seedRanking(): void
    {
        foreach (array_chunk(range(1, 10000), 500) as $numbers) {
            $characters = $skills = [];
            foreach ($numbers as $number) {
                $name = sprintf('Player %05d', $number);
                $characters[] = [
                    'id' => $number, 'server_key' => 'primary', 'driver_key' => 'tfs',
                    'driver_profile' => 'nekiro-1.5-8.6', 'external_character_id' => (string) $number,
                    'external_account_id' => 'unlinked', 'name' => $name, 'name_normalized' => strtolower($name),
                    'level' => 10, 'experience' => '100', 'vocation_key' => '0', 'sex_key' => 'male',
                    'visible' => true, 'privileged' => false,
                ];
                $progress = match ($number) {
                    1 => '18446744073709551615', 2 => '18446744073709551614', default => '0',
                };
                $skills[] = [
                    'game_character_id' => $number, 'skill_key' => 'sword',
                    'value' => $number <= 2 ? 100 : 10, 'progress' => $progress,
                ];
            }
            DB::connection('app')->table('game_characters')->insert($characters);
            DB::connection('app')->table('game_character_skills')->insert($skills);
        }
    }
}
