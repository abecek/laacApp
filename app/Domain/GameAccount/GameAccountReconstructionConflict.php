<?php

declare(strict_types=1);

namespace App\Domain\GameAccount;

enum GameAccountReconstructionConflict: string
{
    /** Several engine accounts share one normalized address, so ownership cannot be inferred. */
    case DuplicateEmail = 'duplicate_email';

    /** The address already belongs to a LAAC identity that is not linked to this engine account. */
    case EmailTaken = 'email_taken';

    case NicknameTaken = 'nickname_taken';
    case NicknameInvalid = 'nickname_invalid';

    /** A neutral link already exists for the engine account, so there is nothing to reconstruct. */
    case AlreadyLinked = 'already_linked';
}
