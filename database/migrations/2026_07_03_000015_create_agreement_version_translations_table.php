<?php

declare(strict_types=1);

use App\Domain\Content\ContentBodyFormat;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /** Store localized, safely renderable content for each agreement version. */
    public function up(): void
    {
        Schema::create('agreement_version_translations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agreement_version_id')->constrained('agreement_versions')->cascadeOnDelete();
            $table->string('locale', 16);
            $table->string('title');
            $table->longText('body');
            $table->string('body_format', 32)->default(ContentBodyFormat::Html->value);
            $table->timestamps();

            $table->unique(['agreement_version_id', 'locale'], 'agreement_version_locale_unique');
            $table->index('locale');
        });
    }

    /** Drop localized agreement version content. */
    public function down(): void
    {
        Schema::dropIfExists('agreement_version_translations');
    }
};
