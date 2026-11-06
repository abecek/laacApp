<?php

declare(strict_types=1);

namespace Tests\Support\GameDriver;

use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;

final class NekiroDeathSchemaFixture
{
    /** Match the source shape and indexes without inventing a death ID or an index on time. */
    public static function create(Connection $connection): void
    {
        $connection->getSchemaBuilder()->create('player_deaths', function (Blueprint $table): void {
            $table->integer('player_id')->index();
            $table->unsignedBigInteger('time')->default(0);
            $table->integer('level')->default(1);
            $table->string('killed_by', 255)->index();
            $table->tinyInteger('is_player')->default(1);
            $table->string('mostdamage_by', 100)->default('')->index();
            $table->tinyInteger('mostdamage_is_player')->default(0);
            $table->tinyInteger('unjustified')->default(0);
            $table->tinyInteger('mostdamage_unjustified')->default(0);
        });
    }
}
