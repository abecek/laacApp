<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    public function up(): void
    {
        Schema::table('game_guilds', function (Blueprint $table): void {
            $table->timestamp('deleted_at')->nullable();
            $table->boolean('leadership_attention')->default(false);
            $table->timestamp('lifecycle_checked_at')->nullable()->index();
        });
        Schema::table('game_guild_memberships', function (Blueprint $table): void {
            $table->unsignedBigInteger('joined_at')->nullable();
            $table->string('joined_provenance', 24)->nullable();
            $table->unsignedBigInteger('joined_guild_birth')->nullable();
        });
        Schema::create('guild_lifecycle_operations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('guild_id')->constrained('game_guilds');
            $table->foreignId('active_guild_id')->nullable()->unique()->constrained('game_guilds');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('action', 24);
            $table->string('mode', 16);
            $table->string('state', 24)->default('waiting');
            $table->string('expected_owner', 128);
            $table->string('target_id', 128)->nullable();
            $table->char('event_key', 64)->nullable()->unique();
            $table->json('evidence');
            $table->text('reason')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->char('bridge_operation_id', 26)->nullable()->unique();
            $table->foreign('bridge_operation_id')->references('id')->on('game_bridge_operations');
            $table->string('result_code', 64)->nullable();
            $table->timestamps();
            $table->index(['state', 'due_at']);
        });
        // Guild lifecycle commands reserve several characters under the same immutable command.
        Schema::table('guild_character_reservations', function (Blueprint $table): void {
            $table->index('bridge_operation_id', 'guild_reservation_command');
            $table->dropUnique(['bridge_operation_id']);
        });
    }

    public function down(): void
    {
        if (DB::connection('app')->table('guild_character_reservations')->select('bridge_operation_id')
            ->groupBy('bridge_operation_id')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Reconcile multi-character guild reservations before rolling back lifecycle.');
        }
        Schema::table('guild_character_reservations', function (Blueprint $table): void {
            $table->unique('bridge_operation_id');
            $table->dropIndex('guild_reservation_command');
        });
        Schema::dropIfExists('guild_lifecycle_operations');
        Schema::table('game_guild_memberships', function (Blueprint $table): void {
            $table->dropColumn(['joined_at', 'joined_provenance', 'joined_guild_birth']);
        });
        Schema::table('game_guilds', function (Blueprint $table): void {
            $table->dropIndex(['lifecycle_checked_at']);
            $table->dropColumn(['deleted_at', 'leadership_attention', 'lifecycle_checked_at']);
        });
    }
};
