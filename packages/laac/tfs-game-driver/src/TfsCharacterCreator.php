<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver;

use App\Application\GameDriver\Data\GameCharacterTemplateData;
use App\Domain\GameCharacter\CharacterCreationRejectedException;
use App\Domain\GameCharacter\CharacterLimitReachedException;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use JsonException;
use Laac\TfsGameDriver\Contracts\TfsCharacterCreationProfileInterface;
use Laac\TfsGameDriver\Contracts\TfsCharacterCreatorInterface;
use RuntimeException;

final readonly class TfsCharacterCreator implements TfsCharacterCreatorInterface
{
    public function __construct(
        private TfsCharacterCreationProfileInterface $profile,
        private TfsCharacterTemplates $templates,
        private TfsStarterEquipment $equipment,
    ) {}

    /**
     * @return array<string, GameCharacterTemplateData> Local, operator-approved starter presentation only.
     *
     * @throws JsonException If the private template document is malformed.
     * @throws RuntimeException If configured starter definitions/presentation are invalid.
     */
    public function choices(): array
    {
        return $this->templates->choices();
    }

    /**
     * Lock the account to serialize limits and bans, then create the player and all approved starter data atomically.
     *
     * @throws RuntimeException If source ownership, ban state, name, template, or character limit rejects creation.
     * @throws JsonException If the configured private JSON document is malformed.
     * @throws CharacterCreationRejectedException If source account identity, bans, limits, or name reject creation.
     * @throws CharacterLimitReachedException If the locked source account already occupies every allowed slot.
     * @throws QueryException If a statement or the commit cannot be confirmed; do not replay the insert.
     * @throws ValidationException If configured starting values fail profile validation.
     *
     * @SuppressWarnings("PHPMD.ExcessiveParameterList")
     */
    public function create(Connection $connection, string $accountId, string $accountName, string $email,
        string $name, int $sex, string $template, int $maximum): string
    {
        return $connection->transaction(function () use ($connection, $accountId, $accountName, $email,
            $name, $sex, $template, $maximum): string {
            $this->assertAccount($connection, $accountId, $accountName, $email);
            $this->assertCreation($connection, $accountId, $name, $sex, $maximum);
            $definition = $this->templates->load($connection, $template);
            $values = $this->profile->playerValues($definition['player'] ?? [], $sex);
            if ($connection->getSchemaBuilder()->hasColumn('players', 'create_date')) {
                $values['create_date'] = now()->timestamp;
            }
            if (! $connection->table('towns')->where('id', $values['town_id'])->exists()) {
                throw new RuntimeException('Configured starting town does not exist.');
            }
            $id = $connection->table('players')->insertGetId(array_merge($values, [
                'name' => $name, 'account_id' => $accountId, 'group_id' => 1,
            ]));
            $this->writeEquipment($connection, $id, $definition);
            $this->writeExtras($connection, $id, $definition);

            return (string) $id;
        });
    }

    /** Reject mismatched local/source identities before template reads or inserts. */
    private function assertAccount(Connection $connection, string $accountId, string $name, string $email): void
    {
        $account = $connection->table('accounts')->where('id', $accountId)->lockForUpdate()->first();
        if ($account === null || mb_strtolower(trim($account->name)) !== mb_strtolower(trim($name))
            || mb_strtolower(trim($account->email)) !== mb_strtolower(trim($email))) {
            throw new CharacterCreationRejectedException('Game account identity changed.');
        }
    }

    /**
     * Source enforcement also catches bans not yet observed by the LAAC scheduler.
     *
     * @throws CharacterCreationRejectedException If an active ban, duplicate name or unsupported sex rejects creation.
     * @throws CharacterLimitReachedException If source characters, including pending deletions, fill the account limit.
     * @throws QueryException If authoritative source guards cannot be read.
     */
    private function assertCreation(
        Connection $connection,
        string $accountId,
        string $name,
        int $sex,
        int $maximum,
    ): void {
        $banned = $connection->table('account_bans')->where('account_id', $accountId)
            ->where(fn ($query) => $query->where('expires_at', 0)->orWhere('expires_at', '>=', now()->timestamp))
            ->exists();
        if ($banned) {
            throw new CharacterCreationRejectedException('Game character creation rejected.');
        }
        if ($connection->table('players')->where('account_id', $accountId)->count() >= $maximum) {
            throw new CharacterLimitReachedException($maximum);
        }
        if ($connection->table('players')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()
            || ! in_array($sex, [0, 1], true)) {
            throw new CharacterCreationRejectedException('Game character creation rejected.');
        }
    }

    /** Preserve complete sample equipment, including binary attributes and container references. */
    private function writeEquipment(Connection $connection, int $id, array $definition): void
    {
        $items = $definition['database_items'] ?? $this->equipment->rows($definition['items'] ?? []);
        if (count($items) > 200) {
            throw new RuntimeException('Starter equipment exceeds its configured safety bound.');
        }
        $this->equipment->validateGraph($items);
        foreach ($items as $item) {
            $connection->table('player_items')->insert([
                'player_id' => $id, ...array_intersect_key($item,
                    array_flip(['pid', 'sid', 'itemtype', 'count', 'attributes'])),
            ]);
        }
    }

    /** Only operator-selected storages/spells are eligible; social history and depots are never copied. */
    private function writeExtras(Connection $connection, int $id, array $definition): void
    {
        foreach ($definition['storage'] ?? [] as $key => $value) {
            if (! ctype_digit((string) $key) || ! is_int($value)) {
                throw new RuntimeException('Invalid initial storage.');
            }
            $connection->table('player_storage')->insert(['player_id' => $id, 'key' => $key, 'value' => $value]);
        }
        foreach ($definition['spells'] ?? [] as $spell) {
            if (! is_string($spell) || mb_strlen($spell) > 255) {
                throw new RuntimeException('Invalid initial spell.');
            }
            $connection->table('player_spells')->insert(['player_id' => $id, 'name' => $spell]);
        }

    }
}
