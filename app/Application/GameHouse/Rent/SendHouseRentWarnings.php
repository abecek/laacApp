<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Rent;

use App\Models\GameHouse\HouseRentAttempt;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") Laravel cache and mail facades. */
final readonly class SendHouseRentWarnings
{
    public function __construct(
        private HouseRentConfiguration $configuration,
        private HouseNoticeRecipients $recipients,
    ) {}

    /**
     * Deliver outstanding warnings independently of the game acknowledgment.
     *
     * @throws QueryException If outstanding attempts cannot be read.
     * @throws Throwable If retrieving attempts invokes a failing model listener or reporting fails.
     */
    public function run(): void
    {
        if (! $this->configuration->isMailEnabled()) {
            return;
        }
        $attempts = HouseRentAttempt::query()->where('mail_eligible', true)->whereNull('mail_dispatched_at')
            ->with('bill.house')->take(100)->get();
        foreach ($attempts as $attempt) {
            try {
                Cache::lock('house-rent:warning:'.$attempt->id, 300)->get(fn () => $this->send($attempt));
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    /**
     * Recheck the leased attempt and record delivery only after the mail transport accepts it.
     *
     * @throws ModelNotFoundException If the attempt disappears before delivery.
     * @throws QueryException If the attempt or recipient cannot be read or updated.
     * @throws Throwable If mail transport, rendering, or a model listener fails.
     */
    private function send(HouseRentAttempt $attempt): void
    {
        if (! $attempt->refresh()->mail_eligible || $attempt->mail_dispatched_at !== null) {
            return;
        }
        $user = $this->recipients->getVerifiedOwner(
            $attempt->public_user_id,
            $attempt->bill->house->only(['server_key', 'driver_key', 'driver_profile']),
            $attempt->payer_account_id,
        );
        if ($user === null) {
            $attempt->update(['mail_eligible' => false]);

            return;
        }
        $message = $this->getMessage($attempt);
        Mail::html((string) $message->render(), function ($email) use ($user, $message): void {
            $email->to($user->email)->subject($message->subject);
        });
        $attempt->update(['mail_dispatched_at' => now()]);
    }

    /** Describe the failed debit using the current schedule if the bill is still outstanding. */
    private function getMessage(HouseRentAttempt $attempt): MailMessage
    {
        $bill = $attempt->bill;
        $house = $bill->house;
        $details = [
            'house' => $house->name.' ('.$attempt->payer_name.')',
            'amount' => number_format($bill->amount),
        ];
        $date = $bill->next_attempt_at ?? $bill->protected_until;
        $message = (new MailMessage)->action(__('My Account'), route('account.dashboard'));
        if ($date === null || ! in_array($bill->state, ['overdue', 'review', 'awaiting_repossession'], true)) {
            return $message->subject(__('House rent payment failed'))
                ->line(__('A rent payment of :amount gold for :house failed because the bank balance was too low.',
                    $details));
        }

        $message->subject(__('House rent is overdue'))->line(__(':house has overdue rent of :amount gold.', $details))
            ->line(__($bill->next_attempt_at === null ? 'Protection ends at :date (UTC).'
                : 'The next attempt is at :date (UTC).', ['date' => gmdate('Y-m-d H:i', $date)]));
        if ($bill->state === 'overdue' && $bill->protected_until > time()) {
            $message->line(__('Sign in to pay the overdue rent on the house page before payment protection ends.'))
                ->action(__('Pay overdue rent'), public_canonical_route('houses.show', ['houseId' => $house->id]).'#house-rent');
        }

        return $message;
    }
}
