<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Application\Admin\CreateAdminUser;
use App\Domain\Auth\AdminUserStatus;
use Database\Seeders\AdminRoleSeeder;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class CreateAdminUserCommand extends Command
{
    protected $signature = 'admin:user:create
        {--nickname= : Admin nickname}
        {--email= : Admin email address}
        {--password= : Plain password; omit it to use a hidden prompt}
        {--status=active : Admin status: active or disabled}
        {--role=super_admin : Admin role key to attach}';

    protected $description = 'Create an admin identity on the app database.';

    /**
     * Create an immediately usable or disabled admin identity for bootstrap and local maintenance.
     */
    public function handle(CreateAdminUser $createAdminUser): int
    {
        if ($this->callSilent('db:seed', ['--class' => AdminRoleSeeder::class, '--force' => true]) !== self::SUCCESS) {
            $this->components->error('Admin roles could not be initialized.');

            return self::FAILURE;
        }

        try {
            $adminUser = $createAdminUser->createWithRole($this->inputData(), $this->roleKey());
        } catch (ValidationException $exception) {
            $this->components->error('Admin user could not be created.');

            foreach ($exception->errors() as $fieldErrors) {
                foreach ($fieldErrors as $fieldError) {
                    $this->line('- '.$fieldError);
                }
            }

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Admin user [%s] created with role [%s].',
            $adminUser->email,
            $this->roleKey(),
        ));

        return self::SUCCESS;
    }

    /**
     * Collect CLI options and prompt only for values that were not provided.
     *
     * @return array<string, mixed>
     */
    private function inputData(): array
    {
        $password = $this->stringOption('password') ?? $this->secret('Password');

        return [
            'nickname' => $this->stringOption('nickname') ?? $this->ask('Nickname'),
            'email' => $this->stringOption('email') ?? $this->ask('Email'),
            'password' => $password,
            'password_confirmation' => $password,
            'status' => $this->statusOption(),
        ];
    }

    /**
     * Normalize optional string command options without treating empty strings as useful input.
     */
    private function stringOption(string $optionName): ?string
    {
        $optionValue = $this->option($optionName);

        if (! is_string($optionValue)) {
            return null;
        }

        $optionValue = trim($optionValue);

        return $optionValue === '' ? null : $optionValue;
    }

    /**
     * Resolve the requested creation status while keeping prompts limited to safe creation states.
     *
     * @SuppressWarnings("PHPMD.StaticAccess")
     */
    private function statusOption(): string
    {
        $status = $this->stringOption('status');

        if ($status !== null) {
            if (! in_array($status, $this->directCreationStatuses(), true)) {
                throw ValidationException::withMessages([
                    'status' => 'The CLI admin status must be active or disabled.',
                ]);
            }

            return $status;
        }

        return (string) $this->choice('Status', $this->directCreationStatuses(), AdminUserStatus::Active->value);
    }

    /**
     * Return statuses that make sense for direct CLI-created admin identities.
     *
     * @return list<string>
     */
    private function directCreationStatuses(): array
    {
        return [
            AdminUserStatus::Active->value,
            AdminUserStatus::Disabled->value,
        ];
    }

    /**
     * Return the target role key, defaulting to super_admin for first-admin ergonomics.
     */
    private function roleKey(): string
    {
        return $this->stringOption('role') ?? 'super_admin';
    }
}
