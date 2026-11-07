<?php

declare(strict_types=1);

namespace App\Console\Commands\GameAccount;

use App\Application\GameAccount\Exceptions\GameAccountOperationException;
use App\Application\GameAccount\LinkExistingGameAccount;
use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Domain\GameAccount\GameAccountLinkSelector;
use Illuminate\Console\Command;
use InvalidArgumentException;
use PDOException;

final class LinkExistingGameAccountCommand extends Command
{
    protected $signature = 'game:accounts:link-existing
        {mode : id, nickname or email}
        {identity : LAAC user ID, shared nickname or shared email}
        {tfs-account-id? : TFS account ID, required only in id mode}
        {--dry-run : Verify the pair without changing any data}';

    protected $description = 'Attach an existing game account to an existing LAAC user for read-only access.';

    /**
     * Run the operator-only migration and print the verified pair without exposing credential data.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    public function handle(LinkExistingGameAccount $linker): int
    {
        $selector = GameAccountLinkSelector::tryFrom((string) $this->argument('mode'));
        if ($selector === null) {
            $this->error('Mode must be id, nickname or email.');

            return self::INVALID;
        }

        $tfsAccountId = $this->argument('tfs-account-id');
        $dryRun = (bool) $this->option('dry-run');
        try {
            $pair = $linker->link(
                $selector,
                (string) $this->argument('identity'),
                is_string($tfsAccountId) ? $tfsAccountId : null,
                $dryRun,
            );
        } catch (InvalidArgumentException|GameAccountOperationException|GameDriverOperationException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } catch (PDOException) {
            $this->error('The local link could not be inspected or written. No partial link was published.');

            return self::FAILURE;
        }

        $this->line(sprintf('LAAC user #%d → TFS account #%s.', $pair['userId'], $pair['accountId']));
        $this->info($dryRun ? 'Dry run: verified; no data was written.' : 'Read-only game account link created.');

        return self::SUCCESS;
    }
}
