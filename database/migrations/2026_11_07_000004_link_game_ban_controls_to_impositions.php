<?php

declare(strict_types=1);

use App\Application\GameBan\FindGameBanImposition;
use App\Models\GameBan\GameAccountBanControl;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    /** Retain the original actor even after another moderator shortens the ban. */
    public function up(): void
    {
        if (! Schema::hasColumn('game_account_ban_controls', 'imposition_operation_id')) {
            Schema::table('game_account_ban_controls', function (Blueprint $table): void {
                $table->unsignedBigInteger('imposition_operation_id')->nullable()->index();
            });
        }
        $finder = app(FindGameBanImposition::class);
        foreach (GameAccountBanControl::query()->where('origin', 'laac')
            ->whereNull('imposition_operation_id')->cursor() as $control) {
            $operation = $finder->find($control);
            if ($operation !== null) {
                $operation->loadMissing('admin');
                $control->update([
                    'imposition_operation_id' => $operation->id,
                    'moderator_name' => $operation->admin_display_name
                        ?? $operation->admin?->nickname ?? $control->moderator_name,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('game_account_ban_controls', function (Blueprint $table): void {
            $table->dropIndex(['imposition_operation_id']);
            $table->dropColumn('imposition_operation_id');
        });
    }
};
