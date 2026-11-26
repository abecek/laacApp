<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Application\Downloads\DownloadApiTokens;
use App\Filament\Resources\DownloadResources\DownloadResourceResource;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final readonly class DownloadApiTokenController
{
    public function __construct(private DownloadApiTokens $tokens) {}

    public function store(Request $request, int $id): Response|RedirectResponse
    {
        abort_unless($this->tokens->canManage(), 403);
        $data = $request->validateWithBag('download-api-token', ['name' => ['required', 'string', 'max:80']]);
        $returnUrl = DownloadResourceResource::getUrl('view', ['record' => $id]);

        try {
            $token = $this->tokens->issue($id, $data['name']);
        } catch (QueryException $exception) {
            report($exception);

            return redirect($returnUrl)
                ->withErrors(['name' => 'Could not generate the API token. Try again.'], 'download-api-token')
                ->withInput();
        }

        return response()->view('filament.resources.downloads.api-token-created', [
            'token' => $token,
            'returnUrl' => $returnUrl,
        ], 201, ['Cache-Control' => 'private, no-store']);
    }

    public function destroy(int $id, int $tokenId): RedirectResponse
    {
        try {
            $this->tokens->revoke($id, $tokenId);
        } catch (QueryException $exception) {
            report($exception);

            return back()->withErrors(['action' => 'Could not revoke the API token. Try again.'], 'download-api-token');
        }

        return redirect(DownloadResourceResource::getUrl('view', ['record' => $id]));
    }
}
