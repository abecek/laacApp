<?php

declare(strict_types=1);

namespace App\Models\Downloads;

use App\Domain\Downloads\ReleaseStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property int $download_resource_id
 * @property string $version
 * @property ReleaseStatus $status
 * @property CarbonImmutable|null $published_at
 * @property bool $always_available
 * @property string|null $notes
 * @property string|null $file_key
 * @property string|null $file_name
 * @property int|null $size_bytes
 * @property string|null $sha256
 */
final class DownloadRelease extends Model
{
    use HasUlids;

    protected $connection = 'app';

    protected $attributes = ['status' => 'draft', 'always_available' => false];

    /**
     * Limit the query to releases whose UTC publication time has arrived.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePublishedAt(Builder $query, CarbonImmutable $now): Builder
    {
        return $query->whereIn('status', [ReleaseStatus::Published->value, ReleaseStatus::Scheduled->value])
            ->where('published_at', '<=', $now->toDateTimeString());
    }

    protected function casts(): array
    {
        return [
            'status' => ReleaseStatus::class,
            'published_at' => 'immutable_datetime',
            'always_available' => 'boolean',
            'size_bytes' => 'integer',
        ];
    }
}
