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
        $schema->create('shop_point_packs', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->json('translations')->nullable();
            $table->unsignedInteger('points');
            $table->unsignedInteger('amount');
            $table->char('currency', 3)->default('pln');
            $table->json('regional_prices')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        $schema->create('shop_point_payments', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('buyer_id');
            $table->foreignId('shop_point_pack_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('checkout_key');
            $table->string('pack_name', 120);
            $table->text('pack_description')->nullable();
            $table->string('gateway', 40)->default('stripe');
            $table->string('mode', 8);
            $table->boolean('uses_wallet');
            $table->unsignedInteger('points');
            $table->unsignedInteger('amount');
            $table->char('currency', 3);
            $table->boolean('fixed_currency')->default(false);
            $table->string('state', 16);
            $table->string('provider_session_id')->nullable();
            $table->string('provider_payment_id')->nullable();
            $table->string('provider_charge_id')->nullable();
            $table->text('return_url');
            $table->timestamp('checkout_expires_at');
            $table->timestamp('next_check_at')->nullable()->index();
            $table->timestamp('credited_at')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->boolean('purchase_hold')->default(false);
            $table->unsignedInteger('refunded_amount')->default(0);
            $table->unsignedInteger('reviewed_refund_amount')->default(0);
            $table->unsignedInteger('reversed_points')->default(0);
            $table->string('result_code', 64)->nullable();
            $table->unsignedInteger('check_failures')->default(0);
            $table->timestamps();
            $table->unique(['buyer_id', 'checkout_key']);
            $table->index(['user_id', 'purchase_hold']);
            $table->index(['mode', 'credited_at']);
            $table->index(['gateway', 'next_check_at']);
            $table->unique(['gateway', 'mode', 'provider_session_id'], 'shop_point_payments_provider_session_id_unique');
            $table->unique(['gateway', 'mode', 'provider_payment_id'], 'shop_point_payments_provider_payment_id_unique');
            $table->unique(['gateway', 'mode', 'provider_charge_id'], 'shop_point_payments_provider_charge_id_unique');
        });

        $schema->create('shop_point_payment_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('shop_point_payment_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('admin_user_id')->nullable();
            $table->string('gateway', 40)->default('stripe');
            $table->string('mode', 8);
            $table->string('provider_event_id')->nullable();
            $table->string('provider_request_id', 100)->nullable();
            $table->string('provider_code', 64)->nullable();
            $table->string('type', 96);
            $table->string('provider_session_id')->nullable();
            $table->string('provider_payment_id')->nullable();
            $table->string('provider_charge_id')->nullable();
            $table->string('result_code', 64)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('next_attempt_at')->nullable()->index();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamps();
            $table->unique(['gateway', 'mode', 'provider_event_id'], 'shop_point_payment_events_provider_unique');
        });

        $schema->table('shop_point_entries', function (Blueprint $table): void {
            $table->unsignedInteger('payment_revision')->default(0);
            $table->foreignUlid('shop_point_payment_id')->nullable()->constrained()->restrictOnDelete();
            $table->unique(
                ['shop_point_payment_id', 'kind', 'payment_revision'],
                'shop_point_entries_payment_kind_unique',
            );
        });
    }

    public function down(): void
    {
        $schema = Schema::connection('app');
        $schema->table('shop_point_entries', function (Blueprint $table): void {
            $table->dropForeign(['shop_point_payment_id']);
            $table->dropUnique('shop_point_entries_payment_kind_unique');
            $table->dropColumn('shop_point_payment_id');
            $table->dropColumn('payment_revision');
        });
        $schema->dropIfExists('shop_point_payment_events');
        $schema->dropIfExists('shop_point_payments');
        $schema->dropIfExists('shop_point_packs');
    }
};
