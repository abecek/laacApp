<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Application\GameCharacter\Admin\ReadAdminCharacterKickResult;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Throwable;

/** @SuppressWarnings("PHPMD.StaticAccess") */
class CharacterKickFeedback extends Component
{
    /** @var list<string> Only explicitly requested operations are polled; table rendering never probes TFS. */
    #[Locked]
    public array $pending = [];

    /**
     * Begin bounded feedback polling for this administrator's actual kick intent, never for arbitrary commands.
     *
     * @throws AuthorizationException If the administrator no longer has kick/view permission.
     * @throws ModelNotFoundException If the command is not this administrator's scoped kick.
     * @throws QueryException If the durable result cannot be read or updated.
     * @throws Throwable If reconciliation diagnostic/model extensions fail.
     */
    #[On('character-kick-requested')]
    public function track(string $commandId, ReadAdminCharacterKickResult $results): void
    {
        $result = $results->read($commandId);
        if ($result['state'] !== 'pending') {
            $this->notify($result);

            return;
        }
        if (in_array($commandId, $this->pending, true)) {
            return;
        }
        if (count($this->pending) >= 10) {
            Notification::make()->title('Kick queued. Check the bridge journal for its result.')->warning()->send();

            return;
        }
        $this->pending[] = $commandId;
    }

    /**
     * Present terminal results once; timeouts stop browser polling without clearing the durable reservation.
     *
     * @throws AuthorizationException If kick/view permission was revoked.
     * @throws ModelNotFoundException If a tracked command disappeared or belongs to a different actor/scope.
     * @throws QueryException If a result cannot be read or updated.
     * @throws Throwable If reconciliation diagnostic/model extensions fail.
     */
    public function refreshResults(ReadAdminCharacterKickResult $results): void
    {
        $waiting = [];
        foreach ($this->pending as $commandId) {
            $result = $results->read($commandId);
            if ($result['state'] === 'pending') {
                $waiting[] = $commandId;

                continue;
            }
            $this->notify($result);
        }
        $this->pending = $waiting;
    }

    /** Render local tracking state only; no permanent kick-status columns are added to character tables. */
    public function render(): View
    {
        return view('livewire.admin.character-kick-feedback');
    }

    /** @param array{state: string, message: string} $result A safe outcome prepared by the application service. */
    private function notify(array $result): void
    {
        Notification::make()->title($result['message'])->color($result['state'])->send();
    }
}
