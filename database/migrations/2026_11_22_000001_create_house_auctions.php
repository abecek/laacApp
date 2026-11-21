<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('app')->create('house_auctions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('house_id')->index();
            $table->unsignedBigInteger('active_house_id')->nullable()->unique();
            $table->string('state', 24)->default('awaiting_bid')->index();
            $table->json('terms');
            $table->unsignedBigInteger('leading_hold_id')->nullable();
            $table->string('pending_command_id', 26)->nullable()->unique();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ends_at')->nullable()->index();
            $table->timestamp('maximum_ends_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->string('result_code', 64)->nullable();
            $table->timestamps();
        });
        Schema::connection('app')->create('house_auction_holds', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('auction_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('character_id')->index();
            $table->string('external_account_id', 128);
            $table->string('external_character_id', 128);
            $table->string('reservation_id', 26)->unique();
            $table->string('guild_external_id', 128)->nullable();
            $table->unsignedBigInteger('amount')->default(0);
            $table->string('state', 24)->default('reserving')->index();
            $table->timestamps();
        });
        Schema::connection('app')->create('house_auction_actions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('auction_id')->index();
            $table->unsignedBigInteger('hold_id')->nullable()->index();
            $table->string('bridge_operation_id', 26)->nullable()->unique();
            $table->string('kind', 16);
            $table->unsignedBigInteger('amount')->default(0);
            $table->string('state', 24)->default('pending')->index();
            $table->string('result_code', 64)->nullable();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->text('reason')->nullable();
            $table->timestamps();
        });
        Schema::connection('app')->table('game_houses', function (Blueprint $table): void {
            $table->unsignedBigInteger('first_purchase_price')->nullable();
            $table->unsignedBigInteger('acquisition_price')->nullable();
            $table->string('guild_external_id', 128)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::connection('app')->table('game_houses', function (Blueprint $table): void {
            $table->dropColumn(['first_purchase_price', 'acquisition_price', 'guild_external_id']);
        });
        Schema::connection('app')->dropIfExists('house_auction_actions');
        Schema::connection('app')->dropIfExists('house_auction_holds');
        Schema::connection('app')->dropIfExists('house_auctions');
    }
};
