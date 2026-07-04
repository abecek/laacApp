<?php

declare(strict_types=1);

namespace App\Application\Admin;

use App\Application\Auth\Validation\AdminUserCreationValidator;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\AdminUserStatus;
use App\Models\AdminUser;
use App\Models\Auth\AdminRole;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Validation\ValidationException;

class CreateAdminUser
{
    /**
     * Create admin identities through one application path shared by CLI and future admin UI.
     */
    public function __construct(
        private readonly AdminUserCreationValidator $validator,
        private readonly Hasher $hasher,
    ) {}

    /**
     * Validate and persist a separate admin identity without touching public users or the game database.
     *
     * @param  array<string, mixed>  $input
     */
    public function create(array $input): AdminUser
    {
        return $this->createValidatedAdminUser($input);
    }

    /**
     * Create an admin identity and attach the bootstrap super-admin role.
     *
     * @param  array<string, mixed>  $input
     */
    public function createSuperAdmin(array $input): AdminUser
    {
        return $this->createWithRole($input, AdminRoleKey::SuperAdmin->value);
    }

    /**
     * Create an admin identity and attach one existing technical role.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function createWithRole(array $input, string $roleKey): AdminUser
    {
        $adminRole = $this->resolveRole($roleKey);
        $adminUser = $this->createValidatedAdminUser($input);

        $adminUser->roles()->syncWithoutDetaching([$adminRole->getKey()]);

        return $adminUser;
    }

    /**
     * Validate and persist core admin identity fields before optional role assignment.
     *
     * @param  array<string, mixed>  $input
     */
    private function createValidatedAdminUser(array $input): AdminUser
    {
        $validatedInput = $this->validator->validate($input);

        return AdminUser::query()->create([
            'nickname' => $validatedInput['nickname'],
            'email' => $validatedInput['email'],
            'email_verified_at' => now(),
            'password' => $this->hasher->make((string) $validatedInput['password']),
            'status' => $validatedInput['status'] ?? AdminUserStatus::Active->value,
        ]);
    }

    /**
     * Resolve an existing admin role before user creation so invalid roles cannot leave orphaned admins.
     *
     * @throws ValidationException
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function resolveRole(string $roleKey): AdminRole
    {
        $adminRole = AdminRole::query()
            ->where('key', $roleKey)
            ->first();

        if ($adminRole === null) {
            throw ValidationException::withMessages([
                'role' => sprintf('Admin role [%s] does not exist.', $roleKey),
            ]);
        }

        return $adminRole;
    }
}
