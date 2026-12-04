<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Rent;

use App\Application\GameGuild\Activity\RecordGuildActivity;
use App\Application\GameHouse\ReadHouseOwnership;
use App\Models\GameHouse\GameHouse;
use App\Models\GameHouse\HouseRentBill;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\QueryException;
use Throwable;

final readonly class NotifyGuildHouseRentReview
{
    public function __construct(
        private HouseRentConfiguration $configuration,
        private ReadHouseOwnership $ownership,
        private RecordGuildActivity $activity,
        private HouseNoticeRecipients $recipients,
        private RecordHouseRentMail $mail,
    ) {}

    /**
     * Record the in-game review notice and queue mail for current officers with verified accounts.
     *
     * @throws QueryException If reading recipients or recording the outbox entry fails.
     * @throws JsonEncodingException If the outbox payload cannot be encoded.
     * @throws Throwable If an outbox model or notification lifecycle listener fails.
     */
    public function queue(GameHouse $house, HouseRentBill $bill): void
    {
        $guild = $this->ownership->getOwningGuild($house);
        if ($guild === null) {
            return;
        }
        $this->activity->houseRentReview($guild, $bill->id, $bill->protected_until ?? 0, $house->name);

        if (! $this->configuration->isMailEnabled()) {
            return;
        }
        $event = 'review:'.$bill->id.':'.$bill->protected_until;
        foreach ($this->recipients->guildOfficers($guild) as $user) {
            $this->mail->record($event, $user, [
                'kind' => 'review',
                'houseId' => $house->id,
                'houseName' => $house->name,
                'amount' => $bill->amount,
            ]);
        }
    }
}
