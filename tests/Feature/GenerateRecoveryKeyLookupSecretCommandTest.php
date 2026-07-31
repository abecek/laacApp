<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class GenerateRecoveryKeyLookupSecretCommandTest extends TestCase
{
    public function test_command_writes_a_valid_secret_without_printing_it(): void
    {
        $environment = $this->temporaryEnvironment(<<<'ENV'
            APP_NAME=LAAC
            ACCOUNTS_RECOVERY_KEY_LOOKUP_CURRENT_KEY_ID=
            ACCOUNTS_RECOVERY_KEY_LOOKUP_KEYS=
            ENV);

        try {
            $exitCode = Artisan::call('accounts:recovery-key-secret:generate', [
                '--key-id' => 'test-v1',
            ]);
            $output = Artisan::output();
            $contents = file_get_contents($environment);

            $this->assertSame(0, $exitCode);
            $this->assertIsString($contents);
            $this->assertStringContainsString(
                'ACCOUNTS_RECOVERY_KEY_LOOKUP_CURRENT_KEY_ID=test-v1',
                $contents,
            );
            $this->assertMatchesRegularExpression(
                '/ACCOUNTS_RECOVERY_KEY_LOOKUP_KEYS="test-v1:base64:([A-Za-z0-9+\\/]{43}=)"/',
                $contents,
            );
            $this->assertStringNotContainsString('test-v1:base64:', $output);
        } finally {
            $this->removeTemporaryEnvironment($environment);
        }
    }

    public function test_command_requires_force_to_replace_existing_secret(): void
    {
        $existingSecret = base64_encode(str_repeat('a', 32));
        $environment = $this->temporaryEnvironment(
            "ACCOUNTS_RECOVERY_KEY_LOOKUP_CURRENT_KEY_ID=existing-v1\n"
            ."ACCOUNTS_RECOVERY_KEY_LOOKUP_KEYS=\"existing-v1:base64:{$existingSecret}\"\n",
        );

        try {
            $this->assertSame(1, Artisan::call('accounts:recovery-key-secret:generate'));
            $this->assertStringContainsString($existingSecret, (string) file_get_contents($environment));

            $this->assertSame(0, Artisan::call('accounts:recovery-key-secret:generate', [
                '--key-id' => 'replacement-v1',
                '--force' => true,
            ]));

            $contents = file_get_contents($environment);
            $this->assertIsString($contents);
            $this->assertStringNotContainsString($existingSecret, $contents);
            $this->assertStringContainsString(
                'ACCOUNTS_RECOVERY_KEY_LOOKUP_CURRENT_KEY_ID=replacement-v1',
                $contents,
            );
        } finally {
            $this->removeTemporaryEnvironment($environment);
        }
    }

    public function test_show_generated_outputs_new_entries_without_modifying_the_environment_file(): void
    {
        $environment = $this->temporaryEnvironment("APP_NAME=LAAC\n");
        $before = file_get_contents($environment);

        try {
            $this->assertSame(0, Artisan::call('accounts:recovery-key-secret:generate', [
                '--key-id' => 'external-v1',
                '--show-generated' => true,
            ]));

            $output = Artisan::output();

            $this->assertSame($before, file_get_contents($environment));
            $this->assertStringContainsString(
                'ACCOUNTS_RECOVERY_KEY_LOOKUP_CURRENT_KEY_ID=external-v1',
                $output,
            );
            $this->assertStringContainsString(
                'ACCOUNTS_RECOVERY_KEY_LOOKUP_KEYS="external-v1:base64:',
                $output,
            );
        } finally {
            $this->removeTemporaryEnvironment($environment);
        }
    }

    private function temporaryEnvironment(string $contents): string
    {
        $directory = sys_get_temp_dir().'/laac-recovery-secret-'.bin2hex(random_bytes(8));
        mkdir($directory, 0700, true);
        file_put_contents($directory.'/.env', $contents);
        $this->app->useEnvironmentPath($directory);

        return $directory.'/.env';
    }

    private function removeTemporaryEnvironment(string $environment): void
    {
        unlink($environment);
        rmdir(dirname($environment));
    }
}
