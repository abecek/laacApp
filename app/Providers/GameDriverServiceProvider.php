<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\GameBan\FinalizeGameBanCommand;
use App\Application\GameBridge\FinalizeGameBridgePing;
use App\Application\GameBridge\GameBridgeConsumers;
use App\Application\GameCharacter\Moderation\CharacterAccessHolds;
use App\Application\GameCharacter\Moderation\FinalizeCharacterAccessHold;
use App\Application\GameCharacter\Moderation\FinalizeCharacterTeleport;
use App\Application\GameCharacter\Moderation\FinalizeGameCharacterKick;
use App\Application\GameCharacter\Moderation\RequestCharacterTeleport;
use App\Application\GameDriver\Contracts\GameCharacterProjectionWriterInterface;
use App\Application\GameDriver\Contracts\GameOnlineProjectionWriterInterface;
use App\Application\GameDriver\GameDriverRegistry;
use App\Application\GameDriver\GameHighscoreRegistry;
use App\Application\GameGuild\Activity\FinalizeGuildActivity;
use App\Application\GameGuild\Creation\FinalizeRuntimeGuildCreation;
use App\Application\GameGuild\Creation\RequestRuntimeGuildCreation;
use App\Application\GameGuild\Lifecycle\FinalizeGuildLifecycle;
use App\Application\GameGuild\Membership\FinalizeGuildMemberChange;
use App\Application\GameGuild\Naming\FinalizeGuildRename;
use App\Application\GameGuild\Naming\RequestGuildRename;
use App\Application\GameGuild\Recruitment\FinalizeGuildAdmission;
use App\Application\GameGuild\Synchronization\FinalizeGuildRuntimeRefresh;
use App\Application\GameGuild\War\Contracts\GuildWarStakeHandlerInterface;
use App\Application\GameGuild\War\FinalizeGuildWarCommand;
use App\Application\GameGuild\War\NoGuildWarStakes;
use App\Application\GameHouse\Auctions\FinalizeHouseAuctionCommand;
use App\Application\GameHouse\Auctions\FinalizeHouseListingFee;
use App\Application\GameHouse\Auctions\HouseListingFee;
use App\Application\GameHouse\Auctions\RecordHouseSaleNotice;
use App\Application\GameHouse\FinalizeHouseGameNotice;
use App\Application\GameHouse\Rent\AdvanceHouseRent;
use App\Application\GameHouse\Rent\FinalizeHouseDisposition;
use App\Application\GameHouse\Rent\FinalizeHouseRent;
use App\Application\GameHouse\Rent\HouseDisposition;
use App\Application\GameHouse\Rent\NotifyHousePremiumExpiry;
use App\Application\GameHouse\Rent\QueueHouseDisposition;
use App\Application\ItemShop\FinalizeShopDelivery;
use App\Domain\ItemShop\ShopProductType;
use App\Infrastructure\GameDriver\DatabaseGameCharacterProjectionWriter;
use App\Infrastructure\GameDriver\DatabaseGameOnlineProjectionWriter;
use Illuminate\Support\ServiceProvider;
use LogicException;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") The composition root explicitly wires business consumers. */
class GameDriverServiceProvider extends ServiceProvider
{
    /** Register the stable core extension points before discovered driver packages boot. */
    public function register(): void
    {
        $this->app->bind(HouseDisposition::class, QueueHouseDisposition::class);
        $this->app->bind(GuildWarStakeHandlerInterface::class, NoGuildWarStakes::class);
        $this->app->singleton(GameDriverRegistry::class);
        $this->app->singleton(GameHighscoreRegistry::class);
        $this->app->singleton(GameBridgeConsumers::class);
        $this->app->bind(
            GameCharacterProjectionWriterInterface::class,
            DatabaseGameCharacterProjectionWriter::class,
        );
        $this->app->bind(
            GameOnlineProjectionWriterInterface::class,
            DatabaseGameOnlineProjectionWriter::class,
        );
    }

    /**
     * Register business result handlers at the composition root; the queue knows no guild-specific rules.
     *
     * @throws LogicException If another provider already registered either versioned operation.
     */
    public function boot(GameBridgeConsumers $consumers): void
    {
        foreach (['reserve', 'release', 'purchase'] as $action) {
            $consumers->register('house.'.$action.'.v1', FinalizeHouseAuctionCommand::class);
        }
        $this->registerShopDelivery($consumers);
        $consumers->register('house.sale.reserve.v1', FinalizeHouseAuctionCommand::class);
        $consumers->register('house.sale.settle.v1', FinalizeHouseAuctionCommand::class);
        foreach (HouseListingFee::OPERATIONS as $operation) {
            $consumers->register($operation, FinalizeHouseListingFee::class);
        }
        $consumers->register(AdvanceHouseRent::OPERATION, FinalizeHouseRent::class);
        $consumers->register(NotifyHousePremiumExpiry::OPERATION, FinalizeHouseGameNotice::class);
        $consumers->register(RecordHouseSaleNotice::PERSONAL_PUBLICATION_OPERATION, FinalizeHouseGameNotice::class);
        $consumers->register(QueueHouseDisposition::OPERATION, FinalizeHouseDisposition::class);
        $consumers->register(QueueHouseDisposition::GUILD_OPERATION, FinalizeHouseDisposition::class);
        $consumers->register(QueueHouseDisposition::GUILD_PREMIUM_OPERATION, FinalizeHouseDisposition::class);
        $consumers->register('guild.war.start.v1', FinalizeGuildWarCommand::class);
        $consumers->register('guild.war.end.v1', FinalizeGuildWarCommand::class);
        $consumers->register('bridge.ping.v1', FinalizeGameBridgePing::class);
        $consumers->register(RequestGuildRename::OPERATION, FinalizeGuildRename::class);
        $consumers->register(RequestRuntimeGuildCreation::OPERATION, FinalizeRuntimeGuildCreation::class);
        $consumers->register('guild.refresh.v1', FinalizeGuildRuntimeRefresh::class);
        $consumers->register('guild.activity.v1', FinalizeGuildActivity::class);
        $consumers->register('character.kick.v1', FinalizeGameCharacterKick::class);
        $consumers->register(RequestCharacterTeleport::OPERATION, FinalizeCharacterTeleport::class);
        foreach ([CharacterAccessHolds::RESTRICT, CharacterAccessHolds::RELEASE, CharacterAccessHolds::RENAME] as $op) {
            $consumers->register($op, FinalizeCharacterAccessHold::class);
        }
        foreach (['impose', 'shorten', 'lift'] as $action) {
            $consumers->register('account.ban.'.$action.'.v1', FinalizeGameBanCommand::class);
        }
        foreach (['v1', 'v2'] as $version) {
            $consumers->register('guild.join.'.$version, FinalizeGuildAdmission::class);
        }
        foreach (['guild.leadership.v1', 'guild.dissolve.v1', 'guild.lifecycle.admin.v1',
            'guild.leadership.v2', 'guild.dissolve.v2', 'guild.lifecycle.admin.v2'] as $operation) {
            $consumers->register($operation, FinalizeGuildLifecycle::class);
        }
        foreach (['guild.leave.v1', 'guild.kick.v1', 'guild.rank.change.v1',
            'guild.leave.v2', 'guild.kick.v2', 'guild.rank.change.v2'] as $operation) {
            $consumers->register($operation, FinalizeGuildMemberChange::class);
        }
    }

    /**
     * Register each versioned delivery once, including the shared item and bundle transport.
     *
     * @throws LogicException If an operation is already registered.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function registerShopDelivery(GameBridgeConsumers $consumers): void
    {
        $deliveryOperations = [
            'delivery.outfit.v1',
            'delivery.addon.v1',
            ...array_map(fn (ShopProductType $type): string => $type->getOperation(), ShopProductType::cases()),
        ];
        foreach (array_unique($deliveryOperations) as $deliveryOperation) {
            $consumers->register($deliveryOperation, FinalizeShopDelivery::class);
        }
    }
}
