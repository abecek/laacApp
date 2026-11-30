<?php

declare(strict_types=1);

use App\Application\Settings\SettingsDefinitions;
use App\Application\Settings\SettingValue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'app';

    public function up(): void
    {
        $schema = Schema::connection('app');
        $schema->create('application_setting_defaults', function (Blueprint $table): void {
            $table->string('key', 128)->primary();
            $table->text('value');
        });
        $schema->create('application_setting_overrides', function (Blueprint $table): void {
            $table->string('key', 128)->primary();
            $table->text('value');
            $table->boolean('is_encrypted')->default(false);
            $table->timestamps();
        });

        $defaults = [['key' => '__revision', 'value' => '1']];
        $values = new SettingValue;
        foreach (SettingsDefinitions::all() as $definition) {
            $default = $values->forStorage($definition, $definition->default);
            $defaults[] = ['key' => $definition->key, 'value' => json_encode($default, JSON_THROW_ON_ERROR)];
        }
        DB::connection('app')->table('application_setting_defaults')->insert($defaults);
    }

    public function down(): void
    {
        $schema = Schema::connection('app');
        $schema->dropIfExists('application_setting_overrides');
        $schema->dropIfExists('application_setting_defaults');
    }
};
