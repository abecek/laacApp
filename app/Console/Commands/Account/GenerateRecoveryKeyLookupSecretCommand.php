<?php

declare(strict_types=1);

namespace App\Console\Commands\Account;

use App\Application\Account\RecoveryKeyLookupConfiguration;
use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use Random\RandomException;

class GenerateRecoveryKeyLookupSecretCommand extends Command
{
    private const string CURRENT_KEY_ID_VARIABLE = 'ACCOUNTS_RECOVERY_KEY_LOOKUP_CURRENT_KEY_ID';

    private const string KEYS_VARIABLE = 'ACCOUNTS_RECOVERY_KEY_LOOKUP_KEYS';

    protected $signature = 'accounts:recovery-key-secret:generate
        {--key-id=installation-v1 : Non-secret identifier for the generated lookup key}
        {--show-generated : Display newly generated .env entries instead of modifying the environment file}
        {--force : Replace an existing or malformed lookup-key configuration}';

    protected $description = 'Generate and configure the installation-specific recovery-key lookup secret.';

    /**
     * Generate an initial lookup secret without exposing it unless --show-generated was explicitly requested.
     */
    public function handle(
        Filesystem $files,
        Repository $config,
        RecoveryKeyLookupConfiguration $lookupConfig,
    ): int {
        $keyId = $this->keyId();

        if ($keyId === null) {
            return self::FAILURE;
        }

        $entries = $this->generatedEntries($keyId);

        if ((bool) $this->option('show-generated')) {
            $this->line($entries['current']);
            $this->line($entries['keys']);

            return self::SUCCESS;
        }

        $environmentPath = $this->laravel->environmentFilePath();

        if (! $files->isFile($environmentPath)) {
            $this->components->error(
                'Unable to configure the lookup secret because the .env file does not exist.'
            );

            return self::FAILURE;
        }

        $contents = $files->get($environmentPath);

        if (! $this->mayReplaceExistingConfiguration($contents, $config, $lookupConfig)) {
            return self::FAILURE;
        }

        $updated = $this->replaceEnvironmentValue(
            $contents,
            self::CURRENT_KEY_ID_VARIABLE,
            $entries['current'],
        );
        $updated = $this->replaceEnvironmentValue($updated, self::KEYS_VARIABLE, $entries['keys']);

        if ($files->put($environmentPath, $updated, true) === false) {
            $this->components->error('Unable to write the recovery-key lookup secret to the .env file.');

            return self::FAILURE;
        }

        $this->components->info('Recovery-key lookup secret generated and written to .env.');
        $this->line('Rebuild the configuration cache and restart long-running application processes before use.');

        return self::SUCCESS;
    }

    /**
     * Validate the operator-controlled key ID before generating secret material.
     */
    private function keyId(): ?string
    {
        $keyId = $this->option('key-id');

        if (! is_string($keyId) || preg_match('/^[A-Za-z0-9_-]{1,32}$/', $keyId) !== 1) {
            $this->components->error('The key ID must contain 1-32 letters, digits, underscores, or dashes.');

            return null;
        }

        return $keyId;
    }

    /**
     * Build complete .env assignments around 32 bytes from the operating system CSPRNG.
     *
     * @return array{current: string, keys: string}
     *
     * @throws RandomException
     */
    private function generatedEntries(string $keyId): array
    {
        $encodedSecret = base64_encode(random_bytes(32));

        return [
            'current' => self::CURRENT_KEY_ID_VARIABLE.'='.$keyId,
            'keys' => self::KEYS_VARIABLE.'="'.$keyId.':base64:'.$encodedSecret.'"',
        ];
    }

    /**
     * Keep reruns idempotent and require explicit authorization before replacing valuable key material.
     */
    private function mayReplaceExistingConfiguration(
        string $contents,
        Repository $config,
        RecoveryKeyLookupConfiguration $lookupConfig,
    ): bool {
        $currentKeyId = $this->environmentValue($contents, self::CURRENT_KEY_ID_VARIABLE);
        $keys = $this->environmentValue($contents, self::KEYS_VARIABLE);

        if ($currentKeyId === '' && $keys === '') {
            return true;
        }

        $config->set('accounts.recovery_key.lookup.current_key_id', $currentKeyId);
        $config->set('accounts.recovery_key.lookup.keys', $keys);

        try {
            $lookupConfig->ensureIsValid();
            $configurationState = 'already configured';
        } catch (InvalidArgumentException) {
            $configurationState = 'present but invalid';
        }

        if (! (bool) $this->option('force')) {
            $this->components->error(
                "Recovery-key lookup secret is {$configurationState}; refusing to replace it without --force.",
            );

            return false;
        }

        $this->components->warn(
            'Replacing this secret can invalidate existing recovery-key lookups. Use the documented key-ring rotation '
            .'procedure when recovery keys already exist.',
        );

        return true;
    }

    /**
     * Read one simple scalar assignment from the target file without trusting a possibly cached runtime config.
     */
    private function environmentValue(string $contents, string $variable): string
    {
        if (preg_match('/^'.preg_quote($variable, '/').'=(.*)$/m', $contents, $matches) !== 1) {
            return '';
        }

        return trim(trim($matches[1]), "\"'");
    }

    /**
     * Replace an existing assignment or append it when a custom .env omitted the documented placeholder.
     */
    private function replaceEnvironmentValue(string $contents, string $variable, string $assignment): string
    {
        $pattern = '/^'.preg_quote($variable, '/').'=.*$/m';

        if (preg_match($pattern, $contents) === 1) {
            return (string) preg_replace($pattern, $assignment, $contents, 1);
        }

        return rtrim($contents).PHP_EOL.$assignment.PHP_EOL;
    }
}
