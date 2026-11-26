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
        $schema->create('download_resources', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 80)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestamps();
        });
        $schema->create('download_releases', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('download_resource_id')->constrained();
            $table->string('version', 64);
            $table->string('version_key', 64);
            $table->string('status', 16)->default('draft');
            $table->dateTime('published_at')->nullable();
            $table->boolean('always_available')->default(false);
            $table->text('notes')->nullable();
            $table->string('file_key', 36)->nullable()->unique();
            $table->string('file_name')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->char('sha256', 64)->nullable();
            $table->timestamps();
            $table->unique(['download_resource_id', 'version_key']);
            $table->index(['download_resource_id', 'status', 'published_at']);
        });
        $schema->table('download_resources', function (Blueprint $table): void {
            $table->foreignUlid('pinned_release_id')->nullable()->constrained('download_releases');
        });
        $schema->create('download_uploads', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUlid('release_id')->nullable()->constrained('download_releases')->nullOnDelete();
            $table->foreignId('admin_user_id')->constrained();
            $table->string('file_name');
            $table->unsignedBigInteger('size_bytes');
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        $schema = Schema::connection('app');
        $schema->dropIfExists('download_uploads');
        $schema->table('download_resources', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('pinned_release_id');
        });
        $schema->dropIfExists('download_releases');
        $schema->dropIfExists('download_resources');
    }
};
