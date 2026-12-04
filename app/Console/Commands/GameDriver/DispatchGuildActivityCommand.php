<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Activity\PublishGuildActivity;
use App\Domain\GameBridge\GameBridgeException;
use App\Models\GameGuild\GuildActivity;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Throwable;

final class DispatchGuildActivityCommand extends Command
{
    protected $signature = 'game:guilds:dispatch-activity';

    protected $description = 'Deliver pending guild activity notices through the game bridge';

    /**
     * Bounded independent delivery; a bridge outage leaves intents for recovery without blocking guild actions.
     *
     * @throws QueryException If the outbox cannot be read.
     * @throws Throwable If reporting an individual delivery failure fails.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function handle(PublishGuildActivity $publisher): int
    {
        foreach (GuildActivity::query()->whereNull('finished_at')->orderBy('id')->limit(100)->get() as $notice) {
            try {
                $publisher->publish($notice->id);
            } catch (GameBridgeException|GameDriverOperationException|QueryException $exception) {
                report($exception);

                // One unavailable transport must not cause a hundred connection timeouts in this scheduler pass.
                break;
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return self::SUCCESS;
    }
}
