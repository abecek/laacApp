<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\GameHouse\HouseConfiguration;
use App\Application\GameHouse\Notifications\GuildHouseSaleApprovalNotification;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminUserStatus;
use App\Models\AdminUser;
use App\Models\GameHouse\GuildHouseSaleApprovalMail;
use App\Models\GameHouse\HouseAuction;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\QueryException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class NotifyGuildHouseSaleApprovers
{
    public function __construct(
        private DatabaseManager $database,
        private AdminPermissionChecker $permissions,
        private HouseConfiguration $configuration,
    ) {}

    /**
     * Record one alert per eligible approver and submitted revision inside the listing transaction.
     *
     * @throws QueryException If recipients or mail intents cannot be persisted.
     */
    public function record(HouseAuction $auction, string $houseName, string $guildName): void
    {
        if (! $this->configuration->isGuildSaleApprovalMailEnabled()) {
            return;
        }
        $admins = AdminUser::query()->where('status', AdminUserStatus::Active)->get();
        foreach ($admins as $admin) {
            if ($this->isEligible($admin)) {
                GuildHouseSaleApprovalMail::query()->firstOrCreate([
                    'auction_id' => $auction->id,
                    'listing_revision' => $auction->listing_revision,
                    'admin_user_id' => $admin->id,
                ], [
                    'house_name' => $houseName,
                    'guild_name' => $guildName,
                ]);
            }
        }
    }

    /**
     * Recheck delivery settings and the approver's access before sending to their current admin email.
     *
     * @throws QueryException|TransportExceptionInterface If the intent cannot be processed or delivered.
     * @throws Throwable If the transaction or notification hooks fail.
     */
    public function deliver(int $mailId): void
    {
        $this->database->connection('app')->transaction(function () use ($mailId): void {
            $mail = GuildHouseSaleApprovalMail::query()->lockForUpdate()->find($mailId);
            if ($mail === null || $mail->sent_at !== null || $mail->discarded_at !== null) {
                return;
            }
            $admin = $this->configuration->isGuildSaleApprovalMailEnabled()
                ? AdminUser::query()->find($mail->admin_user_id)
                : null;
            if ($admin === null || ! $this->isEligible($admin)) {
                $mail->update(['discarded_at' => now()]);

                return;
            }
            $admin->notify(new GuildHouseSaleApprovalNotification($mail));
            $mail->update(['sent_at' => now()]);
        });
    }

    /**
     * Match both the approval action and the ability to open the linked auction page.
     *
     * @throws QueryException If the admin's assigned permissions cannot be read.
     */
    private function isEligible(AdminUser $admin): bool
    {
        return $this->permissions->can($admin, AdminPermissionKey::GameHouseSalesApprove)
            && $this->permissions->can($admin, AdminPermissionKey::GameHousesView)
            && $this->permissions->can($admin, AdminPermissionKey::AdminAccess);
    }
}
