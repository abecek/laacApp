<?php

declare(strict_types=1);

use App\Application\GameDriver\Data\CharacterDeletionTarget;
use App\Domain\GameCharacter\CharacterDeletionAction;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Laac\TfsGameDriver\Profiles\Legacy\LegacyCharacterCreationStorage;
use Laac\TfsGameDriver\Profiles\Legacy\LegacyCharacterDeletion;
use Laac\TfsGameDriver\Profiles\Legacy\LegacyCharacterSchema;
use Laac\TfsGameDriver\Profiles\Legacy\LegacyCharacterTemplates;
use Laac\TfsGameDriver\Profiles\Legacy\LegacyGuildReader;
use Laac\TfsGameDriver\Profiles\Legacy\LegacyHouseReader;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsCharacterCreationProfile;
use Laac\TfsGameDriver\TfsCharacterCreator;
use Laac\TfsGameDriver\TfsStarterEquipment;

require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
restore_exception_handler();
[$database, $username, $password] = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
if (! preg_match('/^laac_parity_[a-f0-9]{32}$/D', $database)) {
    throw new InvalidArgumentException('This fixture requires a disposable Compose schema.');
}
config(['database.connections.legacy_fixture' => [
    'driver' => 'mysql', 'host' => 'app-db', 'database' => $database, 'username' => $username, 'password' => $password,
]]);
$connection = DB::connection('legacy_fixture');
$warHistory = (new LegacyGuildReader(0))->read($connection, 'guild_wars', 10)->datasets['wars'];
assert(count($warHistory) === 2);
assert(array_column($warHistory, 'name2') === ['Opponent', 'Opponent']);
assert((new LegacyGuildReader(1))->read($connection, 'guild_wars', 10)->datasets['wars'] === []);
$houses = new LegacyHouseReader(0, true);
$marketHouse = collect($houses->read($connection, 100)->houses)->firstWhere('external_id', '95');
assert($marketHouse['owner_id'] === null && $marketHouse['acquisition_operation_id'] === null);
assert($marketHouse['first_purchase_price'] === 100 && $marketHouse['market_held'] === 0);
$transfer = $connection->table('laac_legacy_house_ownership_events')->where('representative', true)->value('command_ref');
assert(is_string($transfer));
$observations = $houses->read($connection, 1, $transfer)->houses;
assert(array_column($observations, 'external_id') === ['91']);
assert($observations[0]['name'] === 'Guildhall');
$history = array_values(array_filter($houses->history($connection, '91'), fn (array $row): bool => $row['representative']));
assert(count($history) === 1 && $history[0]['previous'] === '20' && $history[0]['owner'] === '30');
$templates = new LegacyCharacterTemplates([
    'mode' => 'json', 'json_path' => base_path('packages/laac/tfs-game-driver/resources/character-templates.example.json'),
], 0);
$creator = new TfsCharacterCreator(new NekiroTfsCharacterCreationProfile, $templates, new TfsStarterEquipment,
    new LegacyCharacterCreationStorage(0));
$id = $creator->create($connection, '20', 'owner', '', 'Test Rookie', 1, 'rook', 10);
assert($connection->table('player_skills')->where('player_id', $id)->where('value', 10)->count() === 7);
assert((int) $connection->table('players')->where('id', $id)->value('stamina') === 151200000);
assert($connection->table('player_items')->where('player_id', $id)->count() === 2);
$deletion = new LegacyCharacterDeletion(new LegacyCharacterSchema, config(), 0);
$target = new CharacterDeletionTarget('20', 'owner', '', $id, 'Test Rookie', time());
$target = new CharacterDeletionTarget('20', 'owner', '', $id, 'Test Rookie', $target->marker,
    $deletion->fingerprint($connection, $target));
foreach ([CharacterDeletionAction::Mark, CharacterDeletionAction::Cancel, CharacterDeletionAction::Mark,
    CharacterDeletionAction::Purge] as $action) {
    $deletion->change($connection, $target, $action);
}
assert($connection->table('players')->where('id', $id)->doesntExist());
assert($connection->table('player_skills')->where('player_id', $id)->doesntExist());
