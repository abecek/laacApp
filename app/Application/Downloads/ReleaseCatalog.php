<?php

declare(strict_types=1);

namespace App\Application\Downloads;

use App\Domain\Downloads\ReleaseStatus;
use App\Models\Downloads\DownloadRelease;
use App\Models\Downloads\DownloadResource;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final readonly class ReleaseCatalog
{
    public function __construct(private DownloadConfiguration $configuration) {}

    /** Compare persisted UTC timestamps at the exact publication second. */
    public function isPublic(DownloadRelease $release, CarbonImmutable $now): bool
    {
        return in_array($release->status, [ReleaseStatus::Published, ReleaseStatus::Scheduled], true)
            && $release->published_at !== null
            && $release->getRawOriginal('published_at') <= $now->toDateTimeString();
    }

    /** @return Collection<int, DownloadRelease> */
    public function getPublished(DownloadResource $resource, CarbonImmutable $now): Collection
    {
        return $resource->releases()
            ->publishedAt($now)
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Select the current version, latest publication and next scheduled publication for each resource.
     *
     * @param  Builder<DownloadResource>  $query
     * @return Builder<DownloadResource>
     */
    public function withReleaseSummary(Builder $query): Builder
    {
        $now = now('UTC')->toImmutable();
        $releases = DownloadRelease::query()
            ->whereColumn('download_releases.download_resource_id', 'download_resources.id')
            ->limit(1);
        $published = (clone $releases)->publishedAt($now);
        $latest = (clone $published)->orderByDesc('published_at')->orderByDesc('id');
        $pinnedVersion = (clone $published)
            ->whereColumn('download_releases.id', 'download_resources.pinned_release_id')
            ->select('version');
        $latestVersion = (clone $latest)->select('version');
        $nextScheduled = (clone $releases)
            ->where('status', ReleaseStatus::Scheduled->value)
            ->where('published_at', '>', $now->toDateTimeString())
            ->orderBy('published_at')
            ->select('published_at');

        return $query->addSelect('download_resources.*')
            ->addSelect(['latest_published_at' => $latest->select('published_at'), 'next_scheduled_at' => $nextScheduled])
            ->withExists(['releases as has_releases_blocking_deletion' => fn (Builder $releases): Builder => $releases
                ->whereNotIn('status', ReleaseStatus::RESOURCE_DELETABLE_STATUSES)])
            ->selectRaw(
                'COALESCE(('.$pinnedVersion->toSql().'), ('.$latestVersion->toSql().')) AS current_version',
                [...$pinnedVersion->getBindings(), ...$latestVersion->getBindings()],
            )
            ->withCasts(['latest_published_at' => 'immutable_datetime', 'next_scheduled_at' => 'immutable_datetime']);
    }

    /** @param Collection<int, DownloadRelease> $published */
    public function getCurrent(DownloadResource $resource, Collection $published): ?DownloadRelease
    {
        return $published->firstWhere('id', $resource->pinned_release_id) ?? $published->first();
    }

    /** @param Collection<int, DownloadRelease> $published */
    public function getVersion(DownloadResource $resource, Collection $published, string $version): ?DownloadRelease
    {
        $release = $published->first(static fn (DownloadRelease $release): bool => $release->version === $version);

        if ($release === null || $release->always_available || $this->configuration->isKeepingOlderReleases()) {
            return $release;
        }

        return in_array($release->id, [$published->first()?->id, $resource->pinned_release_id], true) ? $release : null;
    }
}
