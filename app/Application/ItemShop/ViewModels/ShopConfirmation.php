<?php

declare(strict_types=1);

namespace App\Application\ItemShop\ViewModels;

use App\Application\ItemShop\ShopDestination;
use App\Application\ItemShop\ShopRecipients;
use App\Models\GameDriver\GameCharacter;
use App\Models\ItemShop\ShopProduct;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

final readonly class ShopConfirmation
{
    public function __construct(private ShopRecipients $recipients, private ShopDestination $destination) {}

    /**
     * @return array{
     *     characters: Collection<int, GameCharacter>|list<never>, previewSex: ?string,
     *     townId: ?int, deliveryTown: ?string, useCharacterTown: bool, recipientIssue: ?string
     * }
     */
    public function get(?ShopProduct $product, ?User $user, ?int $characterId): array
    {
        $characters = $product?->type->requiresCharacter() && $user !== null
            ? $this->recipients->forUser($user)
            : null;
        $recipient = $characters?->find($characterId);
        $parcel = $product?->type->isParcel() ?? false;
        $town = null;
        $recipientIssue = null;
        try {
            $town = $parcel ? $this->destination->getTown($recipient) : null;
        } catch (ValidationException $exception) {
            $recipientIssue = $exception->getMessage();
        }

        return [
            'characters' => $characters ?? [],
            'previewSex' => $recipient?->sex_key,
            'townId' => $town['id'] ?? null,
            'deliveryTown' => $town === null ? null : ($town['name'] ?? $this->destination->getLabel($town['id'])),
            'recipientIssue' => $recipientIssue,
            'useCharacterTown' => $parcel && $this->destination->usesCharacterTown(),
        ];
    }
}
