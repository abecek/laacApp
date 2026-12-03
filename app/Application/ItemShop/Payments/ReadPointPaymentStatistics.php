<?php

declare(strict_types=1);

namespace App\Application\ItemShop\Payments;

use App\Models\ItemShop\ShopPointPayment;
use Illuminate\Support\Carbon;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class ReadPointPaymentStatistics
{
    /**
     * Aggregate gross credits in UTC so refunds remain visible separately and zero days are represented.
     *
     * @return array{labels:list<string>,points:list<int>,payments:int}
     */
    public function getDailyCredits(string $mode, int $days): array
    {
        $today = Carbon::today('UTC');
        $start = $today->copy()->subDays($days - 1);
        $credits = ShopPointPayment::query()->where('mode', $mode)
            ->where('credited_at', '>=', $start)->where('credited_at', '<', $today->copy()->addDay())
            ->selectRaw('DATE(credited_at) AS credit_date, SUM(points) AS points_total, COUNT(*) AS payment_count')
            ->groupByRaw('DATE(credited_at)')->toBase()->get()->keyBy('credit_date');

        $labels = [];
        $points = [];
        $payments = 0;
        for ($date = $start; $date <= $today; $date->addDay()) {
            $day = $date->toDateString();
            $labels[] = $day;
            $points[] = (int) ($credits->get($day)->points_total ?? 0);
            $payments += (int) ($credits->get($day)->payment_count ?? 0);
        }

        return ['labels' => $labels, 'points' => $points, 'payments' => $payments];
    }
}
