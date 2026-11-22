<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    public function up(): void
    {
        Schema::connection('app')->table('game_houses', function (Blueprint $table): void {
            $table->string('acquisition_operation_id', 64)->nullable();
            $table->boolean('market_held')->default(false);
        });
        Schema::connection('app')->table('house_auctions', function (Blueprint $table): void {
            $table->string('market', 16)->default('primary');
            $table->unsignedBigInteger('seller_user_id')->nullable();
            $table->unsignedBigInteger('seller_character_id')->nullable();
            $table->string('seller_guid', 20)->nullable();
            $table->string('seller_account_id', 20)->nullable();
            $table->string('seller_guild_id', 20)->nullable();
            $table->unsignedBigInteger('seller_guild_birth')->nullable();
            $table->string('seller_ownership_revision', 20)->nullable();
            $table->string('seller_acquisition_operation_id', 64)->nullable();
            $table->unsignedBigInteger('buy_now_price')->nullable();
            $table->unsignedInteger('listing_revision')->default(1);
            $table->dateTime('published_at')->nullable();
            $table->index(['seller_account_id', 'published_at'], 'house_sale_account_publications');
            $table->index(['seller_guild_id', 'published_at'], 'house_sale_guild_publications');
        });
        Schema::connection('app')->create('house_sale_publication_locks', function (Blueprint $table): void {
            $table->string('subject', 64)->primary();
        });
        Schema::connection('app')->create('house_sale_mail', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('auction_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('link_id');
            $table->string('event', 32);
            $table->string('recipient_email');
            $table->string('house_name');
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('discarded_at')->nullable();
            $table->unique(['auction_id', 'user_id', 'event']);
            $table->index(['sent_at', 'discarded_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::connection('app')->dropIfExists('house_sale_publication_locks');
        Schema::connection('app')->dropIfExists('house_sale_mail');
        Schema::connection('app')->table('house_auctions', function (Blueprint $table): void {
            $table->dropIndex('house_sale_account_publications');
            $table->dropIndex('house_sale_guild_publications');
            $table->dropColumn([
                'market', 'seller_user_id', 'seller_character_id', 'seller_guid', 'seller_account_id',
                'seller_guild_id', 'seller_guild_birth', 'seller_ownership_revision', 'seller_acquisition_operation_id',
                'buy_now_price', 'listing_revision', 'published_at',
            ]);
        });
        Schema::connection('app')->table('game_houses', function (Blueprint $table): void {
            $table->dropColumn('acquisition_operation_id');
            $table->dropColumn('market_held');
        });
    }
};
