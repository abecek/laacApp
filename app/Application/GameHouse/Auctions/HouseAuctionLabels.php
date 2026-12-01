<?php

declare(strict_types=1);

namespace App\Application\GameHouse\Auctions;

use App\Models\GameHouse\HouseAuction;
use App\Models\GameHouse\HouseAuctionAction;

final readonly class HouseAuctionLabels
{
    public static function state(string $state): string
    {
        return match ($state) {
            'awaiting_bid' => 'Awaiting first bid', 'open' => 'Bidding open',
            'awaiting_approval' => 'Awaiting administrator approval', 'expired' => 'Expired without a sale',
            'settling' => 'Purchase awaiting game confirmation',
            'awaiting_listing_fee' => 'Listing fee awaiting game confirmation',
            'refunding' => 'Refunds in progress', 'settled' => 'House purchased', 'cancelled' => 'Auction cancelled',
            'attention' => 'Administrator verification required', default => 'Unknown',
        };
    }

    public static function hold(string $state): string
    {
        return match ($state) {
            'reserving' => 'Awaiting bank confirmation', 'leading' => 'Leading bid',
            'refund_pending' => 'Refund awaiting game confirmation', 'released' => 'Refund confirmed',
            'captured' => 'Purchase completed', 'rejected' => 'Bid declined',
            default => 'Administrator verification required',
        };
    }

    public static function failure(?string $code): string
    {
        return match ($code) {
            'insufficient_funds' => 'Your character has insufficient gold in the bank.',
            'premium_required' => 'Your character needs premium to bid on this house.',
            'minimum_level_required' => 'Your character does not meet the required level.',
            'house_limit_reached' => 'The house ownership or active-bid limit has been reached.',
            'house_unavailable' => 'This house is no longer available for bidding.',
            'source_changed' => 'This house sale no longer matches the current owner.',
            'seller_balance_overflow' => 'The seller’s bank cannot accept the payment.',
            'guild_leader_required' => 'Only a current guild leader can bid on a guild house.',
            'expired' => 'The bid was not processed before its deadline. Please try again if bidding is still open.',
            'account_banned' => 'Banned game accounts cannot bid on houses.',
            'protected_character' => 'Protected characters cannot bid on houses.',
            'protected_or_missing_character' => 'Privileged accounts and unavailable characters cannot bid.',
            default => 'Your bid was declined by the game. Check your bank balance and auction requirements.',
        };
    }

    public static function listingFeeFailure(?string $code): string
    {
        return match ($code) {
            'insufficient_funds' => 'Your character has insufficient gold in the bank.',
            'ownership_changed', 'source_changed' => 'This house sale no longer matches the current owner.',
            default => 'The house listing fee could not be completed. The house was not listed.',
        };
    }

    /** Present confirmed submissions against the current leader, not merely their historical acceptance. */
    public static function bidAttempt(HouseAuctionAction $attempt, HouseAuction $auction): string
    {
        if ($attempt->state === 'applied' && $attempt->hold !== null) {
            if ($attempt->hold->latestAcceptedBid?->id !== $attempt->id) {
                return 'Replaced by your higher bid';
            }

            if ($auction->leading_hold_id === $attempt->hold_id && $attempt->hold->state === 'leading') {
                return 'Leading bid';
            }

            if ($auction->leading_hold_id !== null && $auction->leading_hold_id !== $attempt->hold_id) {
                return 'Your bid was outbid.';
            }
        }

        return match ($attempt->state) {
            'applied' => 'Bid accepted',
            'rejected' => 'Bid declined',
            'pending' => 'Awaiting bank confirmation',
            default => 'Administrator verification required',
        };
    }
}
