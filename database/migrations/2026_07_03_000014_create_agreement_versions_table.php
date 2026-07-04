<?php

declare(strict_types=1);

use App\Domain\Consent\AgreementStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agreement versions are application consent data and belong to the Laravel app database.
     */
    protected $connection = 'app';

    /**
     * Create immutable-ish agreement content versions accepted by users.
     */
    public function up(): void
    {
        Schema::create('agreement_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agreement_id')->constrained('agreements')->cascadeOnDelete();
            $table->string('version', 64);
            $table->string('title');
            $table->longText('body');
            $table->string('status', 32)->default(AgreementStatus::Active->value)->index();
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamps();

            $table->unique(['agreement_id', 'version']);
        });
    }

    /**
     * Drop agreement content versions.
     */
    public function down(): void
    {
        Schema::dropIfExists('agreement_versions');
    }
};
