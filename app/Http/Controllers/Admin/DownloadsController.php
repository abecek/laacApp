<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Application\Admin\AdminPermissionChecker;
use App\Application\Downloads\DownloadConfiguration;
use App\Application\Downloads\ManageReleases;
use App\Application\Downloads\ReleaseTransfer;
use App\Application\Downloads\UploadRelease;
use App\Domain\Auth\AdminPermissionKey;
use App\Filament\Resources\DownloadResources\DownloadResourceResource;
use App\Models\AdminUser;
use App\Models\Downloads\DownloadRelease;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/** @SuppressWarnings("PHPMD.CouplingBetweenObjects") */
final readonly class DownloadsController
{
    public function __construct(
        private AdminPermissionChecker $permissions,
        private ManageReleases $releases,
        private UploadRelease $uploads,
        private ReleaseTransfer $transfer,
    ) {}

    public function resource(Request $request, ?int $id = null): RedirectResponse
    {
        $this->releases->saveResource($this->actor(), $id, $request->all());

        return back();
    }

    public function release(Request $request, int $id, ?string $releaseId = null): RedirectResponse
    {
        $bag = $releaseId === null ? 'download-draft' : 'download-release-'.$releaseId;
        try {
            $this->releases->saveRelease($this->actor(), $id, $releaseId, $request->all());
        } catch (ValidationException $exception) {
            throw $exception->errorBag($bag);
        } catch (QueryException $exception) {
            report($exception);

            return back()->withErrors(['action' => 'Could not save the release. Try again.'], $bag)->withInput();
        }

        return back();
    }

    public function publication(Request $request, string $releaseId): RedirectResponse
    {
        try {
            $data = $request->validate(['action' => ['required', 'string'], 'date' => ['nullable', 'string']]);
            $this->releases->changePublication(
                $this->actor(),
                $releaseId,
                $data['action'],
                $data['date'] ?? null,
                $request->boolean('confirm_auto'),
            );
        } catch (ValidationException $exception) {
            throw $exception->errorBag('download-publication-'.$releaseId);
        } catch (QueryException $exception) {
            report($exception);

            return back()
                ->withErrors(['action' => 'Could not update publication. Try again.'], 'download-publication-'.$releaseId)
                ->withInput();
        }

        return back();
    }

    public function start(Request $request, string $releaseId): JsonResponse
    {
        $actor = $this->actor();
        $this->releases->authorize($actor, AdminPermissionKey::DownloadsUpload);
        $data = $request->validate(['name' => ['required', 'string', 'max:240'], 'size' => ['required', 'integer']]);

        return response()->json([
            'id' => $this->uploads->start($actor, $releaseId, $data['name'], (int) $data['size']),
            'chunk_bytes' => DownloadConfiguration::CHUNK_BYTES,
        ], 201);
    }

    /**
     * Start an upload and its draft from a single submission in the admin panel.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function startForNewVersion(Request $request, ?int $id = null): JsonResponse
    {
        $actor = $this->actor();
        $this->releases->authorize($actor, AdminPermissionKey::DownloadsView);
        $this->releases->authorize($actor, AdminPermissionKey::DownloadsEdit);
        $this->releases->authorize($actor, AdminPermissionKey::DownloadsUpload);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:240'],
            'size' => ['required', 'integer'],
            'version' => ['required', 'string', 'max:64'],
            'key' => [$id === null ? 'required' : 'nullable', 'string', 'max:80'],
            'resource_name' => [$id === null ? 'required' : 'nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'notes' => ['nullable', 'string', 'max:4000'],
        ]);
        $upload = $this->uploads->startForNewVersion($actor, $id, $data);

        return response()->json([
            'id' => $upload['id'],
            'chunk_bytes' => DownloadConfiguration::CHUNK_BYTES,
            'redirect_url' => DownloadResourceResource::getUrl('view', ['record' => $upload['resource_id']]),
        ], 201);
    }

    public function append(Request $request, string $uploadId): JsonResponse
    {
        $actor = $this->actor();
        $this->releases->authorize($actor, AdminPermissionKey::DownloadsUpload);
        $data = $request->validate([
            'offset' => ['required', 'integer', 'min:0'],
            'chunk' => ['required', 'file', 'max:4096'],
        ]);
        $chunk = $request->file('chunk');
        abort_unless($chunk instanceof UploadedFile, 422);

        return response()->json(['offset' => $this->uploads->append($actor, $uploadId, (int) $data['offset'], $chunk)]);
    }

    public function finish(string $uploadId): Response
    {
        $this->uploads->finish($this->actor(), $uploadId);

        return response()->noContent();
    }

    public function preview(string $releaseId): Response
    {
        $this->releases->authorize($this->actor(), AdminPermissionKey::DownloadsView);

        return $this->transfer->send(DownloadRelease::query()->findOrFail($releaseId), private: true);
    }

    private function actor(): AdminUser
    {
        $actor = $this->permissions->currentAdminUser();
        abort_unless($actor instanceof AdminUser, 403);

        return $actor;
    }
}
