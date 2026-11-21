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
        Schema::create('house_outbid_mail_outbox', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('hold_id')->unique();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('link_id');
            $table->string('recipient_email');
            $table->string('house_name');
            $table->string('character_name');
            $table->unsignedBigInteger('bid_amount');
            $table->unsignedBigInteger('higher_amount');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('discarded_at')->nullable();
            $table->timestamps();
            $table->index(['sent_at', 'discarded_at', 'id'], 'house_outbid_mail_pending');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('house_outbid_mail_outbox');
    }
};
