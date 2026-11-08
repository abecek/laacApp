<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\GameCharacter\CharacterLimitReachedException;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsCharacterCreationProfile;
use Laac\TfsGameDriver\TfsCharacterCreationValidator;
use Laac\TfsGameDriver\TfsCharacterCreator;
use Laac\TfsGameDriver\TfsCharacterTemplates;
use Laac\TfsGameDriver\TfsStarterEquipment;
use RuntimeException;
use Tests\TestCase;

class TfsCharacterCreationTest extends TestCase
{
    private Connection $source;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.connections.character_creation_test', ['driver' => 'sqlite', 'database' => ':memory:']);
        DB::purge('character_creation_test');
        $this->source = DB::connection('character_creation_test');
        $schema = $this->source->getSchemaBuilder();
        $schema->create('accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email');
        });
        $schema->create('towns', function (Blueprint $table): void {
            $table->id();
        });
        $schema->create('players', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->integer('account_id');
            $table->integer('group_id');
            $table->integer('sex');
            foreach (array_keys((new NekiroTfsCharacterCreationProfile)->defaults()) as $column) {
                $table->bigInteger($column)->default(0);
            }
            foreach (['town_id', 'posx', 'posy', 'posz', 'looktype'] as $column) {
                $table->integer($column)->default(0);
            }
        });
        $schema->create('player_items', function (Blueprint $table): void {
            foreach (['player_id', 'sid', 'pid', 'itemtype', 'count'] as $column) {
                $table->integer($column);
            }
            $table->binary('attributes');
        });
        $schema->create('player_storage', function (Blueprint $table): void {
            $table->integer('player_id');
            $table->integer('key');
            $table->integer('value');
        });
        $schema->create('player_spells', function (Blueprint $table): void {
            $table->integer('player_id');
            $table->string('name');
        });
        $schema->create('account_bans', function (Blueprint $table): void {
            $table->integer('account_id');
            $table->bigInteger('expires_at');
        });
        $this->source->table('accounts')->insert(['id' => 42, 'name' => 'TESTER', 'email' => 'test@example.com']);
        $this->source->table('towns')->insert(['id' => 1]);
    }

    protected function tearDown(): void
    {
        DB::purge('character_creation_test');
        parent::tearDown();
    }

    public function test_publish_tag_includes_config_and_private_json_without_executing_publication(): void
    {
        $paths = ServiceProvider::pathsToPublish(null, 'tfs-character-creation');
        $this->assertContains(config_path('tfs-character-creation.php'), array_values($paths));
        $this->assertContains(storage_path('app/private/game-drivers/tfs/nekiro-1.5-8.6/character-templates.json'),
            array_values($paths));
        $this->assertContains(storage_path(
            'app/private/game-drivers/tfs/nekiro-1.5-8.6/character-templates.four-vocations.json'),
            array_values($paths));
    }

    public function test_json_creates_player_and_nested_starter_equipment_with_spawn_and_town(): void
    {
        $creator = $this->creator(['mode' => 'json', 'json_path' => base_path(
            'packages/laac/tfs-game-driver/resources/character-templates.example.json')]);
        $this->assertSame(['rook'], array_keys($creator->choices()));
        $this->assertSame('Rook', $creator->choices()['rook']->label);
        $id = $creator->create($this->source, '42', 'Tester', 'test@example.com', 'Rook Player', 1, 'rook', 10);
        $player = $this->source->table('players')->where('id', $id)->sole();
        $this->assertSame(1, $player->group_id);
        $this->assertSame(0, $player->vocation);
        $this->assertSame(1, $player->town_id);
        $this->assertSame(100, $player->posx);
        $this->assertSame(7, $player->posz);
        $items = $this->source->table('player_items')->where('player_id', $id)->orderBy('sid')->get();
        $this->assertCount(2, $items);
        $this->assertSame(3, $items[0]->pid);
        $this->assertSame($items[0]->sid, $items[1]->pid);
        $this->assertSame(10, $items[1]->count);
    }

    public function test_database_sample_copies_equipment_and_only_approved_storage_without_staff_identity(): void
    {
        $sample = $this->sample();
        $this->source->table('player_items')->insert(['player_id' => $sample, 'pid' => 3, 'sid' => 101,
            'itemtype' => 1988, 'count' => 1, 'attributes' => "\x01\x00"]);
        $this->source->table('player_storage')->insert([
            ['player_id' => $sample, 'key' => 100, 'value' => 5],
            ['player_id' => $sample, 'key' => 200, 'value' => 9],
        ]);
        $creator = $this->creator(['mode' => 'database', 'database_templates' => [
            'sample' => ['label' => 'Custom Rook', 'player_id' => $sample],
        ], 'copy_storage_keys' => [100]]);
        $id = $creator->create($this->source, '42', 'Tester', 'test@example.com', 'New Player', 0, 'sample', 10);
        $player = $this->source->table('players')->where('id', $id)->sole();
        $this->assertSame(1, $player->group_id);
        $this->assertSame(42, $player->account_id);
        $this->assertSame(100, $player->posx);
        $attributes = $this->source->table('player_items')->where('player_id', $id)->sole()->attributes;
        $this->assertSame("\x01\x00", $attributes);
        $this->assertSame(1, $this->source->table('player_storage')->where('player_id', $id)->count());
        $this->assertSame(0, $this->source->table('player_spells')->where('player_id', $id)->count());
    }

    public function test_example_previews_reference_bundled_64_pixel_png_assets(): void
    {
        foreach (['character-templates.example.json', 'character-templates.four-vocations.example.json'] as $example) {
            $creator = $this->creator(['mode' => 'json',
                'json_path' => base_path('packages/laac/tfs-game-driver/resources/'.$example)]);
            foreach ($creator->choices() as $key => $choice) {
                $this->assertSame('/images/starters/'.$key.'.png', $choice->imgSrc);
                $path = public_path(ltrim($choice->imgSrc, '/'));
                $this->assertFileExists($path);
                $metadata = getimagesize($path);
                $this->assertNotFalse($metadata);
                $this->assertSame([64, 64, IMAGETYPE_PNG], array_slice($metadata, 0, 3));
                foreach ([0 => '-female', 1 => ''] as $sex => $suffix) {
                    $this->assertSame('/images/starters/'.$key.$suffix.'.png', $choice->imageForSex($sex));
                    $path = public_path(ltrim($choice->imageForSex($sex), '/'));
                    $metadata = getimagesize($path);
                    $this->assertNotFalse($metadata);
                    $this->assertSame([64, 64, IMAGETYPE_PNG], array_slice($metadata, 0, 3));
                }
            }
        }
    }

    public function test_four_vocation_example_creates_level_eight_mainland_characters_with_rook_stats(): void
    {
        $settings = ['mode' => 'json', 'json_path' => base_path(
            'packages/laac/tfs-game-driver/resources/character-templates.four-vocations.example.json')];
        $creator = $this->creator($settings);
        $this->assertSame(['knight', 'paladin', 'druid', 'sorcerer'], array_keys($creator->choices()));
        $this->assertSame([], $this->validator($settings)->inspect($this->source)->issues);
        foreach (['knight' => 4, 'paladin' => 3, 'druid' => 2, 'sorcerer' => 1] as $key => $vocation) {
            $this->assertNotEmpty($creator->choices()[$key]->description);
            $id = $creator->create($this->source, '42', 'Tester', 'test@example.com',
                'First '.ucfirst($key), 1, $key, 10);
            $player = $this->source->table('players')->where('id', $id)->sole();
            $this->assertSame($vocation, $player->vocation);
            $this->assertSame(8, $player->level);
            $this->assertSame('4200', (string) $player->experience);
            $this->assertSame(185, $player->health);
            $this->assertSame(185, $player->healthmax);
            $this->assertSame(35, $player->mana);
            $this->assertSame(35, $player->manamax);
            $this->assertSame(0, $player->maglevel);
            foreach (['fist', 'club', 'sword', 'axe', 'dist', 'shielding', 'fishing'] as $skill) {
                $this->assertSame(10, $player->{'skill_'.$skill});
            }
        }
        $this->assertSame(0, $this->source->table('player_items')->count());
    }

    public function test_database_starter_choices_include_optional_metadata_without_reading_source_samples(): void
    {
        $creator = $this->creator(['mode' => 'database', 'database_templates' => [
            'knight' => ['label' => 'Knight', 'player_id' => 9999, 'description' => 'Close combat.',
                'img_src' => '/images/starters/knight.gif',
                'img_src_by_sex' => ['female' => '/images/starters/knight-female.png']],
            'druid' => ['label' => 'Druid', 'player_id' => 9998],
        ]]);
        $this->source->enableQueryLog();
        $choices = $creator->choices();
        $this->assertSame(['knight', 'druid'], array_keys($choices));
        $this->assertSame('Close combat.', $choices['knight']->description);
        $this->assertSame('/images/starters/knight.gif', $choices['knight']->imgSrc);
        $this->assertSame('/images/starters/knight-female.png', $choices['knight']->imageForSex(0));
        $this->assertSame('/images/starters/knight.gif', $choices['knight']->imageForSex(1));
        $this->assertNull($choices['druid']->description);
        $this->assertNull($choices['druid']->imgSrc);
        $this->assertSame([], $this->source->getQueryLog());
        $this->assertSame(['label', 'description', 'imgSrc', 'imgSrcBySex'],
            array_keys(get_object_vars($choices['knight'])));
    }

    public function test_invalid_equipment_rolls_back_the_already_inserted_player(): void
    {
        $sample = $this->sample();
        for ($index = 0; $index < 201; $index++) {
            $this->source->table('player_items')->insert(['player_id' => $sample, 'pid' => 3, 'sid' => 100 + $index,
                'itemtype' => 1988, 'count' => 1, 'attributes' => '']);
        }
        try {
            $this->creator(['mode' => 'database', 'database_templates' => [
                'sample' => ['label' => 'Sample', 'player_id' => $sample],
            ]])->create($this->source, '42', 'Tester', 'test@example.com', 'New Player', 0, 'sample', 10);
            $this->fail('Expected invalid equipment rejection.');
        } catch (RuntimeException) {
            $this->assertSame(1, $this->source->table('players')->count());
            $this->assertSame(0, $this->source->table('players')->where('name', 'New Player')->count());
        }
    }

    public function test_source_ban_and_limit_block_creation_before_writes(): void
    {
        $creator = $this->creator(['mode' => 'json', 'json_path' => base_path(
            'packages/laac/tfs-game-driver/resources/character-templates.example.json')]);
        $this->source->table('account_bans')->insert(['account_id' => 42, 'expires_at' => 0]);
        try {
            $creator->create($this->source, '42', 'Tester', 'test@example.com', 'New Player', 0, 'rook', 10);
            $this->fail('Expected authoritative ban rejection.');
        } catch (RuntimeException) {
            $this->assertSame(0, $this->source->table('players')->count());
        }
        $this->source->table('account_bans')->delete();
        $this->sample();
        try {
            $creator->create($this->source, '42', 'Tester', 'test@example.com', 'New Player', 0, 'rook', 1);
            $this->fail('Expected authoritative character limit rejection.');
        } catch (CharacterLimitReachedException $exception) {
            $this->assertSame(1, $exception->maximum);
            $this->assertSame(1, $this->source->table('players')->count());
        }
    }

    public function test_json_configuration_checks_are_local_and_source_probe_uses_selects_only(): void
    {
        $validator = $this->validator(['mode' => 'json', 'json_path' => base_path(
            'packages/laac/tfs-game-driver/resources/character-templates.example.json')]);
        $this->source->enableQueryLog();
        $local = $validator->inspect();
        $this->assertSame([], $local->issues);
        $this->assertFalse($local->databaseChecked);
        $this->assertSame(1, $local->templateCount);
        $this->assertSame([], $this->source->getQueryLog());
        $remote = $validator->inspect($this->source);
        $this->assertSame([], $remote->issues);
        $this->assertTrue($remote->databaseChecked);
        $this->assertSelectOnlyDiagnostic();
        $this->assertSame(0, $this->source->table('players')->count());
        $this->source->table('towns')->delete();
        $this->assertNotEmpty($validator->inspect($this->source)->issues);
    }

    public function test_database_configuration_checks_samples_and_equipment_without_locks_or_writes(): void
    {
        $sample = $this->sample();
        $validator = $this->validator(['mode' => 'database', 'database_templates' => [
            'sample' => ['label' => 'Sample', 'player_id' => $sample],
        ]]);
        $this->source->enableQueryLog();
        $this->assertSame([], $validator->inspect()->issues);
        $this->assertSame([], $this->source->getQueryLog());
        $this->assertSame([], $validator->inspect($this->source)->issues);
        $this->assertSelectOnlyDiagnostic();
        $this->source->table('player_items')->insert(['player_id' => $sample, 'pid' => 102, 'sid' => 101,
            'itemtype' => 1988, 'count' => 1, 'attributes' => '']);
        $this->assertNotEmpty($validator->inspect($this->source)->issues);
        $this->source->table('players')->delete();
        $this->assertNotEmpty($validator->inspect($this->source)->issues);
    }

    public function test_configuration_validator_reports_missing_files_empty_catalogs_and_invalid_sample_ids(): void
    {
        foreach ([['mode' => 'invalid'], ['mode' => 'json', 'json_path' => '/nonexistent/private-template.json'],
            ['mode' => 'database', 'database_templates' => []],
            ['mode' => 'database', 'database_templates' => ['bad' => ['label' => 'Bad', 'player_id' => 0]]],
        ] as $settings) {
            $this->assertNotEmpty($this->validator($settings)->inspect()->issues);
        }
    }

    public function test_configuration_validator_reports_missing_required_source_columns(): void
    {
        $this->source->getSchemaBuilder()->drop('player_items');
        $status = $this->validator(['mode' => 'json', 'json_path' => base_path(
            'packages/laac/tfs-game-driver/resources/character-templates.example.json')])->inspect($this->source);
        $this->assertStringContainsString('player_items', implode(' ', $status->issues));
    }

    public function test_configuration_validator_rejects_malformed_json_player_fields_equipment_and_extras(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'laac-starter-diagnostic-');
        $this->assertIsString($path);
        $player = ['town_id' => 1, 'posx' => 100, 'posy' => 100, 'posz' => 7];
        $invalidDefinitions = [
            ['player' => []],
            ['player' => $player, 'items' => [['slot' => 3, 'itemtype' => 1988, 'count' => 0]]],
            ['player' => $player, 'storage' => [100 => 'not-an-integer']],
            ['player' => $player, 'spells' => [123]],
            ['player' => $player, 'spells' => 'not-an-array'],
            ['player' => $player, 'description' => ['not-a-string']],
            ['player' => $player, 'description' => str_repeat('x', 2001)],
            ['player' => $player, 'img_src' => 'https://untrusted.example/outfit.png'],
            ['player' => $player, 'img_src_by_sex' => 'not-a-map'],
            ['player' => $player, 'img_src_by_sex' => ['female' => 'https://untrusted.example/outfit.png']],
            ['player' => $player, 'img_src_by_sex' => ['other' => '/images/outfit.png']],
        ];
        try {
            $validator = $this->validator(['mode' => 'json', 'json_path' => $path]);
            file_put_contents($path, '{broken-json');
            $this->assertNotEmpty($validator->inspect()->issues);
            foreach ($invalidDefinitions as $definition) {
                file_put_contents($path, json_encode(['version' => 1, 'templates' => [
                    'rook' => ['label' => 'Rook', ...$definition],
                ]], JSON_THROW_ON_ERROR));
                $this->assertNotEmpty($validator->inspect()->issues);
            }
        } finally {
            unlink($path);
        }
    }

    /** Prove diagnostics do not acquire write locks, transact, insert, update or delete source data. */
    private function assertSelectOnlyDiagnostic(): void
    {
        $queries = $this->source->getQueryLog();
        $this->assertNotEmpty($queries);
        foreach ($queries as $query) {
            $this->assertMatchesRegularExpression('/^\s*(select|pragma)\b/i', $query['query']);
            $this->assertStringNotContainsString('for update', strtolower($query['query']));
        }
        $this->assertSame(0, $this->source->transactionLevel());
    }

    private function validator(array $settings): TfsCharacterCreationValidator
    {
        return new TfsCharacterCreationValidator(new NekiroTfsCharacterCreationProfile,
            new TfsCharacterTemplates($settings), new TfsStarterEquipment);
    }

    private function creator(array $settings): TfsCharacterCreator
    {
        return new TfsCharacterCreator(new NekiroTfsCharacterCreationProfile,
            new TfsCharacterTemplates($settings), new TfsStarterEquipment);
    }

    private function sample(): int
    {
        return $this->source->table('players')->insertGetId(['name' => 'Sample', 'account_id' => 42, 'group_id' => 6,
            'sex' => 1, 'town_id' => 1, 'posx' => 100, 'posy' => 100, 'posz' => 7]
            + (new NekiroTfsCharacterCreationProfile)->defaults());
    }
}
