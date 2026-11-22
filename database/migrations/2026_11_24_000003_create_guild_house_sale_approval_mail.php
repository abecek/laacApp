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
        Schema::connection('app')->create('guild_house_sale_approval_mail', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('auction_id');
            $table->unsignedInteger('listing_revision');
            $table->unsignedBigInteger('admin_user_id');
            $table->string('house_name');
            $table->string('guild_name');
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('discarded_at')->nullable();
            $table->unique(['auction_id', 'listing_revision', 'admin_user_id'], 'guild_sale_approval_recipient');
            $table->index(['sent_at', 'discarded_at', 'id'], 'guild_sale_approval_pending');
        });
    }

    public function down(): void
    {
        Schema::connection('app')->dropIfExists('guild_house_sale_approval_mail');
    }
};
