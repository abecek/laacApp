<?php

declare(strict_types=1);

namespace App\Domain\GameAccount;

enum GameAccountOperationStatus: string
{
    case Prepared = 'prepared';
    case GameCommitted = 'game_committed';
    case Completed = 'completed';
    case Failed = 'failed';
    case ReconciliationRequired = 'reconciliation_required';
    case RequiresUserAction = 'requires_user_action';
}
