<?php

declare(strict_types=1);

use App\Application\Content\ContentOperationsLogger;
use App\Application\Content\Exceptions\PublicPostNotFoundException;
use App\Application\Security\HttpRequestTrustConfiguration;
use App\Console\Commands\Account\ActivatePendingPublicTwoFactorResetsCommand;
use App\Console\Commands\Account\ActivatePendingRecoveryKeyChangesCommand;
use App\Console\Commands\Account\GenerateRecoveryKeyLookupSecretCommand;
use App\Console\Commands\Admin\CreateAdminUserCommand;
use App\Console\Commands\Admin\DisableAdminTwoFactorCommand;
use App\Console\Commands\Content\CleanupContentMediaCommand;
use App\Console\Commands\Content\GenerateSitemapCommand;
use App\Console\Commands\Content\PublishDueContentCommand;
use App\Console\Commands\Database\ManageDatabaseSnapshotsCommand;
use App\Console\Commands\GameAccount\LinkExistingGameAccountCommand;
use App\Console\Commands\GameAccount\ReconcileGameAccountsCommand;
use App\Console\Commands\GameAccount\ShowGameAccountsStatusCommand;
use App\Console\Commands\GameDatabase\ShowGameDatabaseStatusCommand;
use App\Console\Commands\GameDatabase\TestGameDatabaseConnectionCommand;
use App\Console\Commands\GameDatabase\TestGameDatabaseSshTunnelCommand;
use App\Console\Commands\GameDriver\CheckGameServerStatusCommand;
use App\Console\Commands\GameDriver\InspectGameDriverSchemaCommand;
use App\Console\Commands\GameDriver\ShowGameDriverStatusCommand;
use App\Console\Commands\GameDriver\ShowGameSyncStatusCommand;
use App\Console\Commands\GameDriver\SynchronizeGameAccountBansCommand;
use App\Console\Commands\GameDriver\SynchronizeGameCharactersCommand;
use App\Console\Commands\GameDriver\SynchronizeGameDeathsCommand;
use App\Console\Commands\GameDriver\SynchronizeGameOnlineCommand;
use App\Console\Commands\Settings\GenerateSettingsKeyCommand;
use App\Console\Commands\Settings\ResetSettingCommand;
use App\Console\Commands\Settings\SyncSettingsDefaultsCommand;
use App\Console\Commands\Support\ApplySupportAttachmentRetentionCommand;
use App\Console\Commands\Support\AutoCloseResolvedSupportTicketsCommand;
use App\Http\Middleware\AddContentSecurityPolicy;
use App\Http\Middleware\AssignCorrelationId;
use App\Http\Middleware\SetPublicLocale;
use App\Http\Middleware\SetPublicThemePreview;
use App\Http\Middleware\TrustConfiguredProxies;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Livewire\Exceptions\MaxNestingDepthExceededException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        ActivatePendingRecoveryKeyChangesCommand::class,
        ActivatePendingPublicTwoFactorResetsCommand::class,
        GenerateRecoveryKeyLookupSecretCommand::class,
        GenerateSettingsKeyCommand::class,
        ResetSettingCommand::class,
        SyncSettingsDefaultsCommand::class,
        CreateAdminUserCommand::class,
        DisableAdminTwoFactorCommand::class,
        CleanupContentMediaCommand::class,
        GenerateSitemapCommand::class,
        PublishDueContentCommand::class,
        // TODO: Remove the database snapshot command before preparing the production release.
        ManageDatabaseSnapshotsCommand::class,
        ShowGameDatabaseStatusCommand::class,
        TestGameDatabaseConnectionCommand::class,
        TestGameDatabaseSshTunnelCommand::class,
        LinkExistingGameAccountCommand::class,
        ReconcileGameAccountsCommand::class,
        ShowGameAccountsStatusCommand::class,
        CheckGameServerStatusCommand::class,
        InspectGameDriverSchemaCommand::class,
        ShowGameDriverStatusCommand::class,
        ShowGameSyncStatusCommand::class,
        SynchronizeGameCharactersCommand::class,
        SynchronizeGameAccountBansCommand::class,
        SynchronizeGameOnlineCommand::class,
        SynchronizeGameDeathsCommand::class,
        AutoCloseResolvedSupportTicketsCommand::class,
        ApplySupportAttachmentRetentionCommand::class,
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustHosts(
            at: static fn (): array => app(HttpRequestTrustConfiguration::class)->trustedHostPatterns(),
            subdomains: false,
        );
        $middleware->replace(TrustProxies::class, TrustConfiguredProxies::class);

        $middleware->prependToPriorityList(AuthenticatesRequests::class, SetPublicLocale::class);
        $middleware->prependToPriorityList(SetPublicLocale::class, SetPublicThemePreview::class);

        $middleware->redirectUsersTo(fn (Request $request): string => public_route('home'));
        $middleware->redirectGuestsTo(
            fn (Request $request): string => $request->isMethod('GET')
                ? public_route('login.show', ['redirect' => $request->fullUrl()])
                : public_route('login.show'),
        );

        $middleware->api(append: [AssignCorrelationId::class]);
        $middleware->web(append: [
            AssignCorrelationId::class,
            AddContentSecurityPolicy::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->map(
            PublicPostNotFoundException::class,
            fn (PublicPostNotFoundException $exception): NotFoundHttpException => new NotFoundHttpException(
                'Content was not found.',
                $exception,
            ),
        );

        $exceptions->render(static function (NotFoundHttpException $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/v1/downloads', 'api/v1/downloads/*')) {
                return null;
            }

            return response()->json(['error' => 'not_found'], 404, [
                ...$exception->getHeaders(),
                'Cache-Control' => 'no-store',
            ]);
        });

        $exceptions->report(function (MaxNestingDepthExceededException $exception): bool {
            $routeName = request()->route()?->getName();
            app(ContentOperationsLogger::class)->richEditorPayloadNestingRejected(
                is_string($routeName) ? $routeName : 'livewire.update',
                (int) config('livewire.payload.max_nesting_depth'),
            );

            // The operational logger intentionally replaces the default report, which contains the full property path.
            return false;
        });

        $exceptions->render(function (
            MaxNestingDepthExceededException $exception,
            Request $request,
        ): ?Response {
            if (! $request->hasHeader('X-Livewire')) {
                return null;
            }

            return response()->view('errors.livewire-payload-too-deep', status: 422);
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*')
                || $request->routeIs(
                    'admin.downloads.start',
                    'admin.downloads.start-version',
                    'admin.downloads.append',
                    'admin.downloads.finish',
                ),
        );
    })->create();
