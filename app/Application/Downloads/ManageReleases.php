<?php

declare(strict_types=1);

namespace App\Application\Downloads;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Admin\RecordAdminUserActivity;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Downloads\ReleaseStatus;
use App\Models\AdminUser;
use App\Models\Downloads\DownloadRelease;
use App\Models\Downloads\DownloadResource;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 * @SuppressWarnings("PHPMD.StaticAccess")
 */
final readonly class ManageReleases
{
    public function __construct(
        private AdminPermissionChecker $permissions,
        private RecordAdminUserActivity $audit,
        private ReleaseCatalog $catalog,
    ) {}

    /** A resource key is fixed at creation to keep every version URL stable. */
    public function saveResource(AdminUser $actor, ?int $id, array $input): DownloadResource
    {
        $this->authorize($actor, AdminPermissionKey::DownloadsEdit);
        $data = Validator::make($input, [
            'key' => $id === null ? ['required', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', 'max:80'] : [],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
        ], [
            'key.regex' => 'Use lowercase letters and digits, separated by single hyphens, e.g. game-client-windows.',
        ])->validate();

        try {
            return DB::connection('app')->transaction(function () use ($actor, $id, $data): DownloadResource {
                $resource = $id === null ? new DownloadResource : $this->lockResource($id);
                $before = $resource->only(['key', 'name', 'description']);
                $resource->fill([
                    'key' => $id === null ? $data['key'] : $resource->key,
                    'name' => $data['name'],
                    'description' => $data['description'] ?? null,
                ])->save();
                $after = $resource->only(array_keys($before));
                $this->record($actor, $resource, $before, $after);

                return $resource;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['key' => 'This resource key already exists.']);
        }
    }

    /** Save release metadata. Concurrent version collisions are resolved by the unique index. */
    public function saveRelease(AdminUser $actor, int $id, ?string $releaseId, array $input): DownloadRelease
    {
        $this->authorize($actor, AdminPermissionKey::DownloadsEdit);
        $data = Validator::make($input, [
            'version' => ['required', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/D'],
            'notes' => ['nullable', 'string', 'max:4000'],
        ], [
            'version.regex' => 'Start with a letter or digit and use letters, digits, dots, hyphens or underscores.',
        ])->validate();

        try {
            return DB::connection('app')->transaction(function () use ($actor, $id, $releaseId, $data): DownloadRelease {
                $resource = $this->lockResource($id);
                $release = $releaseId === null
                    ? new DownloadRelease
                    : $resource->releases()->lockForUpdate()->findOrFail($releaseId);
                $before = $release->only(['version', 'notes']);
                $canRename = ! $release->exists || $release->status === ReleaseStatus::Draft;
                if (! $canRename && $release->version !== $data['version']) {
                    throw ValidationException::withMessages(['version' => 'Only a draft version can be renamed.']);
                }
                $versionKey = strtolower($data['version']);
                if ($versionKey === 'latest' && $release->version !== $data['version']) {
                    throw ValidationException::withMessages(['version' => 'The name latest is reserved for the API.']);
                }
                $release->forceFill([
                    'download_resource_id' => $resource->id,
                    'version' => $data['version'],
                    'version_key' => $versionKey,
                    'notes' => $data['notes'] ?? null,
                ])->save();
                $this->record($actor, $resource, $before, $release->only(array_keys($before)), $release);

                return $release;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['version' => 'This resource already has that version.']);
        }
    }

    /** Allow permanent deletion when the resource has no live or upcoming releases. */
    public function isResourceDeletable(DownloadResource $resource): bool
    {
        return ! ($resource->getRawOriginal('has_releases_blocking_deletion')
            ?? $resource->releases()->whereNotIn('status', ReleaseStatus::RESOURCE_DELETABLE_STATUSES)->exists());
    }

    /**
     * Permanently remove a resource and its releases, then delete their files.
     *
     * @return list<string> Storage warnings for the administrator.
     */
    public function deleteResource(AdminUser $actor, int $id): array
    {
        $this->authorize($actor, AdminPermissionKey::DownloadsEdit);

        [$uploads, $fileKeys] = DB::connection('app')->transaction(function () use ($actor, $id): array {
            $resource = $this->lockResource($id);
            if (! $this->isResourceDeletable($resource)) {
                throw ValidationException::withMessages([
                    'resource' => 'Withdraw published releases and cancel any upcoming schedules before deleting.',
                ]);
            }

            $this->audit->record($actor, AdminUserActivityType::DownloadResourceDeleted, 'download_resource', $id, [
                'download_resource_key' => $resource->key,
                'download_release_count' => $resource->releases()->count(),
            ]);
            /** @var list<string> $fileKeys */
            $fileKeys = $resource->releases()->whereNotNull('file_key')->pluck('file_key')->all();
            $uploadQuery = DB::connection('app')->table('download_uploads')
                ->whereIn('release_id', $resource->releases()->select('id')->getQuery());
            /** @var array<string, string|null> $uploads */
            $uploads = (clone $uploadQuery)->lockForUpdate()->pluck('completed_at', 'id')->all();
            $uploadQuery->update(['release_id' => null, 'updated_at' => CarbonImmutable::now('UTC')]);
            $resource->releases()->delete();
            $resource->apiTokens()->delete();
            $resource->delete();

            return [$uploads, $fileKeys];
        });

        return app(DeleteResourceFiles::class)->remove($uploads, $fileKeys);
    }

    /** Remove an unpublished draft and leave its uploads available for storage cleanup. */
    public function deleteDraft(AdminUser $actor, int $resourceId, string $releaseId): void
    {
        $this->authorize($actor, AdminPermissionKey::DownloadsEdit);

        DB::connection('app')->transaction(function () use ($actor, $resourceId, $releaseId): void {
            $resource = $this->lockResource($resourceId);
            $release = $resource->releases()->lockForUpdate()->find($releaseId);
            if ($release === null || $release->status !== ReleaseStatus::Draft) {
                throw ValidationException::withMessages(['release' => 'Only a draft of this resource can be deleted.']);
            }

            $deleted = ['version' => null, 'notes' => null];
            $this->record($actor, $resource, $release->only(array_keys($deleted)), $deleted, $release);
            DB::connection('app')->table('download_uploads')->where('release_id', $release->id)
                ->update(['release_id' => null, 'updated_at' => CarbonImmutable::now('UTC')]);
            $release->delete();
        });
    }

    /**
     * Publish, schedule, cancel, withdraw, restore, pin, unpin or change per-release availability.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function changePublication(
        AdminUser $actor,
        string $id,
        string $action,
        ?string $date,
        bool $confirmAuto = false,
    ): void {
        $this->authorize($actor, AdminPermissionKey::DownloadsPublish);
        $this->withLockedRelease($id, function (DownloadResource $resource, DownloadRelease $release) use (
            $actor, $action, $date, $confirmAuto,
        ): void {
            $now = CarbonImmutable::now('UTC');
            $isPublic = $this->catalog->isPublic($release, $now);
            $fields = ['status', 'published_at', 'always_available'];
            $before = [...$release->getRawOriginal(), 'pinned_release_id' => $resource->pinned_release_id];
            match ($action) {
                'publish', 'schedule' => $this->publish($release, $now, $action === 'schedule' ? $date : null, $action),
                'cancel' => $this->cancel($release, $isPublic),
                'withdraw' => $this->withdraw($resource, $release, $isPublic, $confirmAuto),
                'restore' => $this->restore($release),
                'pin' => $this->pin($resource, $release, $isPublic),
                'unpin' => $resource->setAttribute('pinned_release_id', null),
                'always', 'inherit' => $this->setAvailability($release, $isPublic, $action === 'always'),
                default => throw ValidationException::withMessages(['action' => 'Choose a valid publication action.']),
            };
            $release->save();
            $resource->save();
            $before = array_intersect_key($before, array_flip([...$fields, 'pinned_release_id']));
            $after = array_intersect_key($release->getRawOriginal(), array_flip($fields));
            $after['pinned_release_id'] = $resource->pinned_release_id;
            $this->record($actor, $resource, $before, $after, $release);
        });
    }

    /**
     * Lock the resource first so every release mutation sees the same publication and pin state.
     *
     * @template TResult
     *
     * @param  Closure(DownloadResource, DownloadRelease): TResult  $callback
     * @return TResult
     */
    public function withLockedRelease(string $id, Closure $callback): mixed
    {
        $release = DownloadRelease::query()->findOrFail($id);

        return DB::connection('app')->transaction(function () use ($release, $callback): mixed {
            $resource = $this->lockResource($release->download_resource_id);

            return $callback($resource, $resource->releases()->lockForUpdate()->findOrFail($release->id));
        });
    }

    public function authorize(AdminUser $actor, AdminPermissionKey $permission): void
    {
        abort_unless($this->permissions->can($actor, $permission), 403);
    }

    /** Link the audit target to the numeric resource ID and keep the release ULID in the context. */
    public function record(
        AdminUser $actor,
        DownloadResource $resource,
        array $before,
        array $after,
        ?DownloadRelease $release = null,
    ): void {
        $changes = array_filter(
            $after,
            static fn ($value, $key): bool => ($before[$key] ?? null) !== $value,
            ARRAY_FILTER_USE_BOTH,
        );
        if ($changes === []) {
            return;
        }

        $keys = array_keys($changes);
        $previous = array_map(static fn ($key) => $before[$key] ?? null, $keys);
        $this->audit->record($actor, AdminUserActivityType::DownloadChanged, 'download_resource', $resource->id, [
            'changed_fields' => $keys,
            'download_release_id' => $release?->id,
            'download_previous_values' => $previous,
            'download_new_values' => array_values($changes),
        ]);
    }

    private function lockResource(int $id): DownloadResource
    {
        return DownloadResource::query()->lockForUpdate()->findOrFail($id);
    }

    private function publish(DownloadRelease $release, CarbonImmutable $now, ?string $date, string $action): void
    {
        $file = app(ReleaseFiles::class);
        if ($release->status !== ReleaseStatus::Draft || $file->getAvailablePath($release) === null) {
            throw ValidationException::withMessages(['action' => 'A draft with a completed file is required.']);
        }

        $publishedAt = $now;
        if ($action === 'schedule') {
            Validator::make(['date' => $date], [
                'date' => ['required', 'date_format:Y-m-d\TH:i'],
            ], [
                'date.required' => 'Enter a publication date and time in UTC.',
                'date.date_format' => 'Enter a valid publication date and time in UTC.',
            ])->validate();
            $publishedAt = CarbonImmutable::parse($date, 'UTC');
            if ($publishedAt->lessThanOrEqualTo($now)) {
                throw ValidationException::withMessages(['date' => 'Select a future time in UTC.']);
            }
        }

        $release->status = $action === 'schedule' ? ReleaseStatus::Scheduled : ReleaseStatus::Published;
        $release->published_at = $publishedAt;
    }

    private function cancel(DownloadRelease $release, bool $isPublic): void
    {
        if ($release->status !== ReleaseStatus::Scheduled || $isPublic) {
            throw ValidationException::withMessages(['action' => 'Only an upcoming publication can be cancelled.']);
        }
        $release->status = ReleaseStatus::Draft;
        $release->published_at = null;
    }

    private function withdraw(
        DownloadResource $resource,
        DownloadRelease $release,
        bool $isPublic,
        bool $confirmAuto,
    ): void {
        if (! $isPublic) {
            throw ValidationException::withMessages(['action' => 'Only a public release can be withdrawn.']);
        }
        if ($resource->pinned_release_id === $release->id && ! $confirmAuto) {
            throw ValidationException::withMessages(['action' => 'Confirm the return to automatic current selection.']);
        }
        $release->status = ReleaseStatus::Withdrawn;
        if ($resource->pinned_release_id === $release->id) {
            $resource->pinned_release_id = null;
        }
    }

    private function pin(DownloadResource $resource, DownloadRelease $release, bool $isPublic): void
    {
        if (! $isPublic) {
            throw ValidationException::withMessages(['action' => 'Only a public release can be pinned.']);
        }
        $resource->pinned_release_id = $release->id;
    }

    private function restore(DownloadRelease $release): void
    {
        if ($release->status !== ReleaseStatus::Withdrawn || $release->published_at === null) {
            throw ValidationException::withMessages(['action' => 'Only withdrawn releases can be restored.']);
        }
        if (app(ReleaseFiles::class)->getAvailablePath($release) === null) {
            throw ValidationException::withMessages([
                'action' => 'The original package is unavailable. Recover the file before restoring this release.',
            ]);
        }

        $release->status = ReleaseStatus::Published;
    }

    private function setAvailability(DownloadRelease $release, bool $isPublic, bool $always): void
    {
        if (! $isPublic) {
            throw ValidationException::withMessages(['action' => 'Only public releases can have availability overrides.']);
        }
        $release->always_available = $always;
    }
}
