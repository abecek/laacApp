<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('app')->create('house_rent_mail', function (Blueprint $table): void {
            $table->id();
            $table->string('event_key', 96);
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('recipient_email');
            $table->json('payload');
            $table->unsignedBigInteger('next_attempt_at')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('discarded_at')->nullable();
            $table->timestamps();
            $table->unique(['event_key', 'user_id']);
            $table->index(['sent_at', 'discarded_at', 'next_attempt_at'], 'house_rent_mail_pending');
        });
    }

    public function down(): void
    {
        Schema::connection('app')->dropIfExists('house_rent_mail');
    }
};
