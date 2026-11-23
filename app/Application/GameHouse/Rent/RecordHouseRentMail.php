<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Rent;

use App\Models\GameHouse\HouseRentMail;
use App\Models\User;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\QueryException;
use Throwable;

/** @phpstan-import-type RentMailPayload from HouseRentMail */
final class RecordHouseRentMail
{
    /**
     * Write the recipient snapshot in the caller's transaction, once per event and account.
     *
     * @param  RentMailPayload  $payload
     *
     * @throws JsonEncodingException If the mail payload cannot be encoded.
     * @throws QueryException If the outbox entry cannot be persisted.
     * @throws Throwable If an outbox model listener fails.
     */
    public function record(string $eventKey, User $recipient, array $payload): void
    {
        HouseRentMail::query()->firstOrCreate([
            'event_key' => $eventKey,
            'user_id' => $recipient->id,
        ], [
            'recipient_email' => $recipient->email,
            'payload' => $payload,
        ]);
    }
}
