<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('app')->table('support_ticket_messages', function (Blueprint $table): void {
            $table->timestamp('edited_at')->nullable()->after('updated_at');
        });

        Schema::connection('app')->create(
            'support_ticket_guest_access_tokens',
            function (Blueprint $table): void {
                $table->id();
                $table->foreignId('support_ticket_id')
                    ->constrained('support_tickets')
                    ->cascadeOnDelete();
                $table->string('token_hash', 64);
                $table->text('token_ciphertext');
                $table->timestamp('expires_at');
                $table->timestamp('used_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();

                $table->unique('token_hash', 'support_ticket_guest_access_tokens_hash_unique');
                $table->index(
                    ['support_ticket_id', 'used_at', 'revoked_at', 'expires_at'],
                    'support_ticket_guest_access_tokens_active_idx',
                );
            }
        );
    }

    public function down(): void
    {
        Schema::connection('app')->dropIfExists('support_ticket_guest_access_tokens');

        Schema::connection('app')->table('support_ticket_messages', function (Blueprint $table): void {
            $table->dropColumn('edited_at');
        });
    }
};
