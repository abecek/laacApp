<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Application\GameDriver\Exceptions\GameDriverOperationException;
use App\Application\GameGuild\Admin\TestGuildRuntimeRefresh;
use App\Domain\GameBridge\GameBridgeException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use JsonException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use PDOException;
use Throwable;

class GuildRuntimeRefresh extends Component
{
    #[Locked]
    public int $guildId;

    #[Locked]
    public ?string $operationId = null;

    #[Locked]
    public string $state = 'idle';

    #[Locked]
    public string $description = '';

    /**
     * Send only after an explicit privileged click; opening the modal never probes the source.
     *
     * @throws AuthorizationException If diagnostic access is absent/revoked.
     * @throws ModelNotFoundException If the scoped guild/command disappeared.
     * @throws QueryException If diagnostic persistence fails.
     * @throws JsonException If command evidence cannot be encoded/decoded.
     * @throws PDOException If starting/committing/rolling back the intent transaction fails.
     * @throws Throwable If cache/transaction/model-event extensions fail.
     */
    public function start(TestGuildRuntimeRefresh $test): void
    {
        try {
            $this->operationId = $test->start($this->guildId);
            $this->refreshResult($test);
        } catch (GameBridgeException|GameDriverOperationException $exception) {
            report($exception);
            $this->state = 'error';
            $this->description = 'Cannot start the guild refresh. Check the bridge heartbeat, guild.refresh.v1 '
                .'capability and application logs. Requests are limited to five per minute.';
        }
    }

    /**
     * Recheck authorization and ownership of the exact command on every poll; stop at terminal/timeout results.
     *
     * @throws AuthorizationException If diagnostic access is revoked.
     * @throws ModelNotFoundException If the guild or selected command is unavailable/foreign.
     * @throws QueryException If reconciliation persistence fails.
     * @throws JsonException If the immutable payload is malformed.
     * @throws Throwable If reconciliation diagnostic or model-event extensions fail.
     */
    public function refreshResult(TestGuildRuntimeRefresh $test): void
    {
        if ($this->operationId === null) {
            return;
        }
        $result = $test->result($this->guildId, $this->operationId);
        $this->state = $result['state'];
        $this->description = $result['description'];
    }

    /** Render only local feedback; no source connection is opened during modal rendering. */
    public function render(): View
    {
        return view('livewire.admin.guild-runtime-refresh');
    }
}
