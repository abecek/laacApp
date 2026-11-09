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
        foreach (['game_guilds', 'game_guild_ranks', 'game_guild_memberships', 'game_guild_invites',
            'game_guild_wars', 'game_guild_war_kills'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name): void {
                $table->id();
                foreach (['server_key', 'driver_key', 'driver_profile'] as $key) {
                    $table->string($key, 64);
                }
                $table->string('external_id', 128);
                $table->json('data');
                $table->unsignedBigInteger('last_sync_run_id');
                $table->timestamp('source_missing_at')->nullable();
                // Required UTC observation supplied by the publisher, without MariaDB's implicit TIMESTAMP defaults.
                $table->dateTime('observed_at');
                $table->timestamps();
                $identity = ['server_key', 'driver_key', 'driver_profile', 'external_id'];
                if ($name === 'game_guilds') {
                    $table->unsignedBigInteger('source_created_at')->default(0);
                    $identity[] = 'source_created_at';
                }
                $table->unique($identity, $name.'_source');
                $table->index(['server_key', 'source_missing_at']);
                if ($name === 'game_guilds') {
                    $table->string('name');
                    $table->string('name_normalized')->index();
                    $table->string('leader_id', 128);
                    $table->text('description')->nullable();
                    $table->string('recruitment_mode', 24)->default('invitation_only');
                    $table->string('inviter_role', 16)->default('vice_leader');
                    $table->unsignedInteger('minimum_level')->default(1);
                    $table->boolean('premium_required')->default(false);
                    $table->string('avatar_path')->nullable();
                } elseif ($name === 'game_guild_wars') {
                    $table->string('scoring_policy', 64)->default('bilateral-frags-v1');
                    $table->string('guild_one_id', 128)->index();
                    $table->string('guild_two_id', 128)->index();
                    $table->string('state', 24)->index();
                } else {
                    $table->string('guild_id', 128)->index();
                    if (in_array($name, ['game_guild_memberships', 'game_guild_invites'], true)) {
                        $table->string('character_id', 128)->index();
                    }
                    if ($name === 'game_guild_war_kills') {
                        $table->string('war_id', 128)->index();
                        $table->string('target_guild_id', 128)->index();
                        $table->unsignedBigInteger('occurred_at')->index();
                    }
                }
            });
        }
        Schema::create('guild_image_files', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('guild_id')->nullable()->unique()->constrained('game_guilds')->nullOnDelete();
            $table->string('path');
            $table->unsignedInteger('size_bytes');
            $table->timestamps();
        });
        Schema::create('guild_recruitment_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('guild_id')->constrained('game_guilds');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('character_id', 128);
            $table->string('kind', 16);
            $table->string('state', 24)->default('pending');
            $table->string('active_key', 255)->nullable()->unique();
            $table->text('message')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
        Schema::create('guild_operations', function (Blueprint $table): void {
            $table->id();
            $table->string('operation_key', 64)->unique();
            $table->string('server_key', 64);
            $table->string('driver_key', 64);
            $table->string('driver_profile', 64);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->unsignedBigInteger('guild_id')->nullable();
            $table->string('action', 32);
            $table->string('state', 32);
            $table->json('payload');
            $table->text('reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guild_operations');
        Schema::dropIfExists('guild_recruitment_requests');
        Schema::dropIfExists('guild_image_files');
        foreach (['game_guild_war_kills', 'game_guild_wars', 'game_guild_invites',
            'game_guild_memberships', 'game_guild_ranks', 'game_guilds'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
