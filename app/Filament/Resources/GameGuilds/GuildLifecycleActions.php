<?php

declare(strict_types=1);

namespace App\Filament\Resources\GameGuilds;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Lifecycle\InspectGuildLifecycle;
use App\Application\GameGuild\Lifecycle\ManageGuildLifecycle;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\GameBridge\GameBridgeException;
use App\Domain\GameGuild\GuildActionRejectedException;
use App\Models\AdminUser;
use App\Models\GameGuild\GameGuild;
use App\Models\GameGuild\GuildLifecycleOperation;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;
use PDOException;
use RuntimeException;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class GuildLifecycleActions
{
    /**
     * Admin forms never provide an unrestricted replay/reset; every write delegates to a reauthorizing use case.
     *
     * @return list<Action>
     */
    public static function make(): array
    {
        return [Action::make('transferLeadership')->label('Transfer leadership')->requiresConfirmation()
            ->visible(fn (GameGuild $record): bool => self::allowed($record,
                AdminPermissionKey::GameGuildsLeadershipManage))
            ->schema([Select::make('target')->label('New leader')->required()->searchable()
                ->options(function (GameGuild $record): array {
                    $source = app(InspectGuildLifecycle::class)->read($record);
                    $options = [];
                    foreach ($source->members ?? [] as $member) {
                        if ($member['eligible'] && $member['id'] !== $source?->owner) {
                            $options[$member['id']] = $member['name'];
                        }
                    }

                    return $options;
                }), Textarea::make('reason')->required()->maxLength(1000)])
            ->action(fn (GameGuild $record, array $data) => self::request($record, 'transfer', $data)),
            Action::make('dissolveGuild')->label('Dissolve guild')->requiresConfirmation()
                ->visible(fn (GameGuild $record): bool => self::allowed($record, AdminPermissionKey::GameGuildsDelete))
                ->schema([Textarea::make('reason')->required()->maxLength(1000)])
                ->action(fn (GameGuild $record, array $data) => self::request($record, 'dissolve', $data)),
            Action::make('cancelDissolution')->label('Cancel dissolution')->requiresConfirmation()
                ->visible(fn (GameGuild $record): bool => app(AdminPermissionChecker::class)
                    ->currentCan(AdminPermissionKey::GameGuildsDelete) && GuildLifecycleOperation::query()
                    ->where('active_guild_id', $record->id)->where('action', 'dissolve')->where('state', 'waiting')
                    ->whereNull('bridge_operation_id')->exists())
                ->schema([Textarea::make('reason')->required()->maxLength(1000)])
                ->action(function (GameGuild $record, array $data): void {
                    $actor = Filament::auth()->user();
                    assert($actor instanceof AdminUser);
                    try {
                        app(ManageGuildLifecycle::class)->cancel($actor, $record->id, $data['reason']);
                    } catch (GuildActionRejectedException $exception) {
                        throw ValidationException::withMessages(['reason' => __($exception->getMessage())]);
                    }
                }),
        ];
    }

    /** Match current source lifecycle and dedicated administrator permission before displaying a write action. */
    private static function allowed(GameGuild $guild, AdminPermissionKey $permission): bool
    {
        return $guild->deleted_at === null && $guild->source_missing_at === null
            && app(AdminPermissionChecker::class)->currentCan($permission);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException If safe business/bridge validation rejects the operation.
     * @throws Throwable If delegated authorization/source/transaction extensions fail.
     * @throws AuthorizationException If current actor authority is absent or revoked.
     * @throws GameDriverOperationException If the active game profile cannot initialize.
     * @throws ModelNotFoundException If a required local identity or intent disappears.
     * @throws JsonEncodingException If lifecycle evidence or audit data cannot be serialized.
     * @throws JsonException If immutable command evidence cannot be encoded.
     * @throws PDOException If source/local transaction setup, commit or rollback fails.
     * @throws InvalidArgumentException If source or lifecycle configuration is invalid.
     * @throws RuntimeException If the complete source read exceeds its bound or source configuration is inconsistent.
     */
    private static function request(GameGuild $guild, string $action, array $data): void
    {
        $actor = Filament::auth()->user();
        assert($actor instanceof AdminUser);
        try {
            app(ManageGuildLifecycle::class)->requestAsAdmin($actor, $guild, $action,
                isset($data['target']) ? (string) $data['target'] : null, (string) $data['reason']);
        } catch (GuildActionRejectedException|GameBridgeException $exception) {
            throw ValidationException::withMessages(['reason' => __($exception->getMessage())]);
        }
    }
}
