<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('app')->create('guild_war_agreements', function (Blueprint $table): void {
            $table->id();
            $table->string('server_key', 64);
            $table->string('driver_key', 64);
            $table->string('driver_profile', 64);
            $table->unsignedBigInteger('guild_one_id');
            $table->unsignedBigInteger('guild_two_id');
            $table->string('active_pair', 64)->nullable()->unique();
            $table->json('identities');
            $table->json('terms');
            $table->string('mode', 16);
            $table->string('state', 24)->default('proposed');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('accepted_by')->nullable();
            $table->dateTime('expires_at');
            $table->dateTime('scheduled_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->string('external_war_id', 128)->nullable();
            $table->string('bridge_operation_id', 26)->nullable()->unique();
            $table->string('pending_action', 16)->nullable();
            $table->json('pending_result')->nullable();
            $table->string('outcome', 8)->nullable();
            $table->string('end_reason', 32)->nullable();
            $table->json('final_score')->nullable();
            $table->unsignedBigInteger('peace_by')->nullable();
            $table->dateTime('peace_expires_at')->nullable();
            $table->timestamps();
            $table->index(['state', 'scheduled_at']);
            $table->index('guild_one_id');
            $table->index('guild_two_id');
        });
        Schema::connection('app')->create('guild_war_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agreement_id')->constrained('guild_war_agreements');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->string('action', 32);
            $table->json('data');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('app')->dropIfExists('guild_war_events');
        Schema::connection('app')->dropIfExists('guild_war_agreements');
    }
};
