<?php

declare(strict_types=1);

namespace App\Application\GameDriver\Contracts;

/** Profiles supporting both provisioning and guarded delayed removal of owned characters. */
interface GameCharacterLifecycleInterface extends GameCharacterCreatorInterface, GameCharacterDeletionInterface {}
