<?php

declare(strict_types=1);

namespace App\Models\Downloads;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 */
final class DownloadApiToken extends Model
{
    protected $connection = 'app';

    protected $fillable = ['name', 'token_hash'];

    protected $hidden = ['token_hash'];
}
