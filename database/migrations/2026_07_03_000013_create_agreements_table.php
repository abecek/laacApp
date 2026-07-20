<?php

declare(strict_types=1);

use App\Domain\Consent\AgreementRequirement;
use App\Domain\Consent\AgreementStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agreements are application consent data and belong to the Laravel app database.
     */
    protected $connection = 'app';

    /**
     * Create agreement definitions shared by versioned consent flows.
     */
    public function up(): void
    {
        Schema::create('agreements', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 128)->unique();
            $table->string('requirement', 32)->default(AgreementRequirement::Required->value)->index();
            $table->string('status', 32)->default(AgreementStatus::Active->value)->index();
            $table->string('base_locale', 16)->default('en');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Drop agreement definitions.
     */
    public function down(): void
    {
        Schema::dropIfExists('agreements');
    }
};
