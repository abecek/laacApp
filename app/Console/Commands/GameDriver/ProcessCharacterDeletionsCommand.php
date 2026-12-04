<?php

declare(strict_types=1);

namespace App\Console\Commands\GameDriver;

use App\Application\GameCharacter\Deletion\CharacterDeletionConfiguration;
use App\Application\GameCharacter\Deletion\ProcessCharacterDeletion;
use App\Jobs\GameCharacter\SendCharacterDeletionNotification;
use App\Models\GameDriver\GameCharacterDeletion;
use Illuminate\Console\Command;
use Illuminate\Database\DatabaseManager;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class ProcessCharacterDeletionsCommand extends Command
{
    protected $signature = 'game:characters:process-deletions';

    protected $description = 'Confirm deletion intents, purge due characters and dispatch durable notices';

    /** Bound work and back off blocked requests; no account credentials or source writes are queued as mail jobs. */
    public function handle(ProcessCharacterDeletion $processor, CharacterDeletionConfiguration $configuration,
        DatabaseManager $database): int
    {
        $requests = GameCharacterDeletion::query()->whereIn('state', ['marking', 'pending', 'cancelling', 'purging'])
            ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now('UTC')))
            ->where(fn ($query) => $query->where('state', '<>', 'pending')->orWhere('due_at', '<=', now('UTC')))
            ->orderBy('id')->limit($configuration->batchSize())->get();
        $blocked = 0;
        foreach ($requests as $request) {
            $processor->process($request->id);
            if ($request->refresh()->last_error !== null) {
                $blocked++;
            }
        }
        foreach ($database->connection('app')->table('game_character_deletion_notifications')
            ->whereNull('sent_at')->whereNull('discarded_at')->orderBy('id')->limit(100)->get() as $event) {
            SendCharacterDeletionNotification::dispatch($event->id);
        }
        $this->components->info('Character deletion processing completed. Pending failures remain retryable.');
        if ($blocked > 0) {
            $this->components->warn($blocked.' request(s) require attention; inspect the admin character grid.');
        }

        return $blocked === 0 ? self::SUCCESS : self::FAILURE;
    }
}
