<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameBan\GameBanConfiguration;
use App\Application\GameBan\GameBanTargets;
use App\Application\GameBan\ManageGameAccountBan;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\PublicUserStatus;
use App\Domain\GameBan\GameBanAction;
use App\Domain\GameBan\GameBanConflictException;
use App\Domain\GameBan\GameBanPendingException;
use App\Filament\Resources\PublicUsers\PublicUserResource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Livewire\Component;
use Throwable;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final class GameBanActions
{
    /** @return array<Action|ActionGroup> */
    public static function forUser(User $user): array
    {
        return [
            self::action($user, GameBanAction::Impose, 'Ban User')->color('danger'),
            ActionGroup::make([
                self::action($user, GameBanAction::Shorten, 'Shorten Ban'),
                self::action($user, GameBanAction::Lift, 'Lift Ban'),
            ])->label('Manage Ban')->button()->color('danger')
                ->visible(fn (): bool => self::canManage($user)),
        ];
    }

    private static function action(User $user, GameBanAction $type, string $label): Action
    {
        return Action::make('gameBan_'.$type->value)->label($label)->requiresConfirmation()
            ->modalDescription(fn (): string => app(GameBanConfiguration::class)->bridgeWrites()
                ? 'TFS confirms this change through the game bridge. A new ban teleports online characters '
                    .'to their town temple and disconnects them. Shortening or lifting does not disconnect them.'
                : 'This affects the linked TFS account and the LAAC portal. Direct mode does not kick game sessions.')
            ->visible(fn (): bool => $type === GameBanAction::Impose ? self::canImpose($user) : self::canManage($user))
            ->schema([
                Hidden::make('expected_fingerprint')->default(fn (): ?string => self::fingerprint($user)),
                Textarea::make('reason')->label($type === GameBanAction::Impose ? 'Ban reason' : 'Change reason')
                    ->required()->maxLength(255)->rows(3),
                Toggle::make('permanent')->label('Permanent')->default(false)->live()
                    ->visible($type === GameBanAction::Impose),
                DateTimePicker::make('expires_at')->label('Ban ends at (UTC)')->timezone('UTC')->seconds(false)
                    ->hintActions($type === GameBanAction::Impose ? self::durationPresets() : [])
                    ->visible(fn (Get $get): bool => $type !== GameBanAction::Lift && ! $get('permanent'))
                    ->required(fn (Get $get): bool => $type !== GameBanAction::Lift && ! $get('permanent')),
            ])
            ->action(fn (array $data, Component $livewire) => self::run($user, $type, $data, $livewire));
    }

    /**
     * Fill an editable UTC expiry from the current time without submitting the ban form.
     *
     * @return list<Action>
     */
    private static function durationPresets(): array
    {
        return array_map(
            fn (int $days): Action => Action::make('banFor'.$days.'Days')->label($days.' days')->button()
                ->size('sm')->color('gray')
                ->action(function (Set $set) use ($days): void {
                    $set('expires_at', CarbonImmutable::now('UTC')->addDays($days)->startOfMinute()
                        ->format('Y-m-d H:i:s'));
                }),
            [3, 7, 14, 30],
        );
    }

    /**
     * Present safe application outcomes without ever rendering raw SQL or connection errors.
     *
     * @param  array<string, mixed>  $data
     */
    private static function run(User $user, GameBanAction $type, array $data, Component $livewire): void
    {
        $actor = app(AdminPermissionChecker::class)->currentAdminUser();
        if ($actor === null) {
            return;
        }
        try {
            $expires = $type === GameBanAction::Lift ? null : (
                ($data['permanent'] ?? false) ? 0 : CarbonImmutable::parse($data['expires_at'], 'UTC')->timestamp
            );
            app(ManageGameAccountBan::class)->execute(
                $actor, $user, $type, (string) $data['reason'], $expires,
                isset($data['expected_fingerprint']) ? (string) $data['expected_fingerprint'] : null,
            );
            Notification::make()->success()->title('Game and portal ban updated.')->send();
            $livewire->redirect(PublicUserResource::getUrl('view', ['record' => $user]));
        } catch (GameBanPendingException $exception) {
            Notification::make()->warning()->title($exception->getMessage())->send();
        } catch (GameBanConflictException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
        } catch (Throwable) {
            Notification::make()->danger()->title('Could not confirm the operation. Check the ban journal.')->send();
        }
    }

    private static function canImpose(User $user): bool
    {
        return app(GameBanConfiguration::class)->writesEnabled()
            && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::GameBansImpose)
            && ! in_array($user->status, [PublicUserStatus::Banned, PublicUserStatus::Deleted], true)
            && app(GameBanTargets::class)->link($user) !== null;
    }

    private static function canManage(User $user): bool
    {
        $link = app(GameBanTargets::class)->link($user);

        return app(GameBanConfiguration::class)->writesEnabled() && $user->status === PublicUserStatus::Banned
            && app(AdminPermissionChecker::class)->currentCan(AdminPermissionKey::GameBansManage)
            && $link?->external_account_id !== null
            && app(GameBanTargets::class)->control($link->external_account_id)?->origin === 'laac';
    }

    private static function fingerprint(User $user): ?string
    {
        $link = app(GameBanTargets::class)->link($user);

        return $link?->external_account_id === null ? null
            : app(GameBanTargets::class)->control($link->external_account_id)?->source_fingerprint;
    }
}
