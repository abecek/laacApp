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
        $schema = Schema::connection('app');
        $schema->create('shop_products', function (Blueprint $table): void {
            $table->id();
            $table->string('sku', 80)->unique();
            $table->string('type', 20);
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('state', 16)->default('disabled');
            $table->unsignedInteger('price');
            $table->unsignedInteger('sort_order')->default(0);
            $table->unsignedInteger('promotion_price')->nullable();
            $table->timestamp('promotion_starts_at')->nullable();
            $table->timestamp('promotion_ends_at')->nullable();
            $table->text('promotion_description')->nullable();
            $table->json('definition');
            $table->timestamps();
            $table->index(['state', 'name']);
            $table->index(['sort_order', 'id']);
        });
        $schema->create('shop_wallets', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('balance')->default(0);
            $table->unsignedBigInteger('reserved')->default(0);
            $table->timestamps();
        });
        $schema->create('shop_orders', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->uuid('checkout_key');
            $table->string('server_key', 100);
            $table->string('driver_key', 100);
            $table->string('driver_profile', 100);
            $table->string('account_id', 100);
            $table->string('character_id', 100)->nullable();
            $table->string('character_name', 100)->nullable();
            $table->string('locale', 12);
            $table->unsignedInteger('town_id')->nullable();
            $table->string('town_name')->nullable();
            $table->unsignedBigInteger('points');
            $table->string('state', 20);
            $table->unsignedInteger('attempts')->default(0);
            $table->ulid('bridge_operation_id')->nullable()->unique();
            $table->foreignId('retry_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->string('result_code', 100)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'checkout_key']);
            $table->index(['state', 'created_at']);
        });
        $schema->create('shop_order_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('shop_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('shop_product_id')->constrained()->restrictOnDelete();
            $table->string('sku', 80);
            $table->string('name');
            $table->string('type', 20);
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('unit_price');
            $table->json('definition');
        });
        $schema->create('shop_delivery_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('shop_order_id')->constrained()->restrictOnDelete();
            $table->ulid('bridge_operation_id')->unique();
            $table->foreignId('admin_user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at');
        });
        $schema->create('shop_point_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('admin_user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('shop_order_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('kind', 15);
            $table->bigInteger('balance_change');
            $table->bigInteger('reserved_change');
            $table->string('reason', 500)->nullable();
            $table->timestamp('created_at');
            $table->unique(['shop_order_id', 'kind']);
        });
        $schema->create('shop_order_mail', function (Blueprint $table): void {
            $table->foreignUlid('shop_order_id')->primary()->constrained()->restrictOnDelete();
            $table->string('recipient');
            $table->string('locale', 12);
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('retry_at')->nullable();
            $table->string('error')->nullable();
            $table->index(['sent_at', 'retry_at']);
        });
    }

    public function down(): void
    {
        $schema = Schema::connection('app');
        foreach (['shop_order_mail', 'shop_point_entries', 'shop_delivery_attempts', 'shop_order_lines', 'shop_orders',
            'shop_wallets', 'shop_products'] as $table) {
            $schema->dropIfExists($table);
        }
    }
};
