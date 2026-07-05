<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Support tickets belong to the Laravel application database only.
     */
    protected $connection = 'app';

    /**
     * Create the first support ticket persistence tables without touching the game database.
     */
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('public_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('category', 64);
            $table->string('status', 32);
            $table->string('priority', 32)->default('normal');
            $table->string('subject');
            $table->string('contact_email')->nullable();
            $table->string('contact_email_hash', 64)->nullable();
            $table->integer('game_position_x')->nullable();
            $table->integer('game_position_y')->nullable();
            $table->integer('game_position_z')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['category', 'created_at']);
            $table->index('public_user_id');
            $table->index('contact_email_hash');
        });

        Schema::create('support_ticket_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->string('author_type', 32);
            $table->foreignId('author_public_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('author_admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index(['support_ticket_id', 'created_at']);
            $table->index('author_public_user_id');
            $table->index('author_admin_user_id');
        });

        Schema::create('support_ticket_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->foreignId('support_ticket_message_id')->constrained('support_ticket_messages')->cascadeOnDelete();
            $table->foreignId('uploaded_by_public_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('path', 1024);
            $table->string('original_name');
            $table->string('mime_type', 255);
            $table->unsignedBigInteger('size_bytes');
            $table->timestamps();

            $table->index('support_ticket_id');
            $table->index('support_ticket_message_id');
        });
    }

    /**
     * Drop support tables without affecting any public-account or game tables.
     */
    public function down(): void
    {
        Schema::dropIfExists('support_ticket_attachments');
        Schema::dropIfExists('support_ticket_messages');
        Schema::dropIfExists('support_tickets');
    }
};
