<?php

declare(strict_types=1);

namespace App\Application\Downloads;

use App\Application\Admin\AdminPermissionChecker;
use App\Domain\Auth\AdminPermissionKey;
use App\Models\Downloads\DownloadApiToken;
use App\Models\Downloads\DownloadResource;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class DownloadApiTokens
{
    public function __construct(private AdminPermissionChecker $permissions) {}

    public function canManage(): bool
    {
        return $this->permissions->currentCan(AdminPermissionKey::DownloadsView)
            && $this->permissions->currentCan(AdminPermissionKey::DownloadsPublish);
    }

    /** Return the token once and persist only its digest. */
    public function issue(int $resourceId, string $name): string
    {
        abort_unless($this->canManage(), 403);
        $resource = DownloadResource::query()->findOrFail($resourceId);
        $token = 'laac_dl_'.bin2hex(random_bytes(32));
        $resource->apiTokens()->create(['name' => $name, 'token_hash' => hash('sha256', $token)]);

        return $token;
    }

    public function revoke(int $resourceId, int $tokenId): void
    {
        abort_unless($this->canManage(), 403);
        DownloadResource::query()->findOrFail($resourceId)->apiTokens()->findOrFail($tokenId)->delete();
    }

    /** Look up the resource authorized by a well-formed bearer token. */
    public function getResourceKey(string $token): ?string
    {
        $key = DownloadApiToken::query()
            ->join('download_resources', 'download_resources.id', '=', 'download_api_tokens.download_resource_id')
            ->where('download_api_tokens.token_hash', hash('sha256', $token))
            ->value('download_resources.key');

        return is_string($key) ? $key : null;
    }
}
