<?php

declare(strict_types=1);

namespace App\Application\ItemShop;

use App\Models\ItemShop\ShopOrder;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Database\DatabaseManager;
use Illuminate\Mail\Message;
use Throwable;

final readonly class SendShopOrderMail
{
    public function __construct(
        private DatabaseManager $database,
        private Mailer $mail,
    ) {}

    /** Deliver timed outbox work with a lease that survives crashes and parallel workers. */
    public function run(): void
    {
        $table = $this->database->connection('app')->table('shop_order_mail');
        $ids = (clone $table)->whereNull('sent_at')
            ->where(fn ($query) => $query->whereNull('retry_at')->orWhere('retry_at', '<=', now()))
            ->orderBy('retry_at')->limit(30)->pluck('shop_order_id');

        foreach ($ids as $id) {
            $this->send((string) $id);
        }
    }

    private function send(string $id): void
    {
        $table = $this->database->connection('app')->table('shop_order_mail')->where('shop_order_id', $id);
        $claimed = (clone $table)->whereNull('sent_at')
            ->where(fn ($query) => $query->whereNull('retry_at')->orWhere('retry_at', '<=', now()))
            ->increment('attempts', 1, ['retry_at' => now()->addMinutes(10)]);
        if ($claimed !== 1) {
            return;
        }
        try {
            $mail = (clone $table)->first();
            $order = ShopOrder::query()->with('lines')->findOrFail($id);
            $locale = is_string($mail?->locale) && in_array($mail->locale, ['en', 'pl', 'br'], true)
                ? $mail->locale
                : 'en';
            $lines = $order->lines->flatMap(function ($line): array {
                if ($line->type->isParcel()) {
                    return array_map(fn (array $item): string => ($item['count'] * $line->quantity).' × '.$item['name'],
                        $line->definition['items']);
                }

                return [$line->quantity.' × '.$line->name];
            })->implode("\n");
            $body = $order->character_name === null
                ? trans('Your Premium Time was added to your game account.', [], $locale)
                : trans('Your shop order was delivered to :character.', [
                    'character' => $order->character_name,
                ], $locale);
            $body .= "\n\n".$lines;
            if ($order->town_id !== null) {
                $destination = $order->town_name ?? '#'.$order->town_id;
                $body .= "\n\n".trans('Delivery depot: :town', ['town' => $destination], $locale);
            }
            $subject = trans('Your shop order was delivered', [], $locale);
            $this->mail->raw($body, fn (Message $message) => $message->to($mail->recipient)->subject($subject));
            $table->update(['sent_at' => now(), 'error' => null, 'retry_at' => null]);
        } catch (Throwable $exception) {
            report($exception);
            $table->update(['error' => 'mail_delivery_failed', 'retry_at' => now()->addHour()]);
        }
    }
}
