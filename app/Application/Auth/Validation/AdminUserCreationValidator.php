<?php

declare(strict_types=1);

namespace App\Application\Auth\Validation;

use App\Domain\Auth\AdminUserStatus;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AdminUserCreationValidator
{
    /**
     * Keep admin identity validation available before the Filament admin panel exists.
     */
    public function __construct(
        private readonly ValidationFactory $validationFactory,
    ) {}

    /**
     * Validate fields needed to create an admin identity without enabling an auth flow yet.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $input): array
    {
        $validatedInput = $this->validationFactory->make($input, [
            'nickname' => [
                'required',
                'string',
                'min:3',
                'max:32',
                'regex:/^[A-Za-z0-9_-]+$/',
                'unique:admin_users,nickname',
            ],
            'email' => ['required', 'string', 'email:rfc', 'max:255', 'unique:admin_users,email'],
            'password' => ['required', 'confirmed', new Password(8)],
            'status' => ['sometimes', 'string', $this->allowedStatusRule()],
        ])->validate();

        unset($validatedInput['password_confirmation']);

        return $validatedInput;
    }

    /**
     * Accept only statuses that can safely be assigned during admin creation.
     *
     * @return list<string>
     */
    private function allowedStatusValues(): array
    {
        return [
            AdminUserStatus::PendingActivation->value,
            AdminUserStatus::Active->value,
            AdminUserStatus::Disabled->value,
        ];
    }

    /**
     * Build a Laravel in-rule that excludes lifecycle-only admin states at creation time.
     */
    private function allowedStatusRule(): string
    {
        return 'in:'.implode(',', $this->allowedStatusValues());
    }
}
