<?php

declare(strict_types=1);

namespace App\Console\Commands\Settings;

use App\Application\Settings\PrepareDeploymentEnvironment;
use ErrorException;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use SensitiveParameter;

final class PrepareDeploymentSettingsCommand extends Command
{
    protected $signature = 'settings:deployment:prepare {destination : Path to a new candidate environment file}';

    protected $description = 'Build a private environment file for applying saved deployment drafts';

    public function handle(PrepareDeploymentEnvironment $environment): int
    {
        try {
            $source = file_get_contents($this->laravel->environmentFilePath());
            if ($source === false) {
                throw new RuntimeException('Unable to read the active environment file.');
            }
            $candidate = $environment->render($source);
            $this->writeCandidate((string) $this->argument('destination'), $candidate);
        } catch (ErrorException) {
            $this->error('Unable to read the active environment or write the private candidate file.');

            return self::FAILURE;
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $key => $messages) {
                $this->error($key.' '.implode(' ', $messages));
            }

            return self::FAILURE;
        } catch (InvalidArgumentException|RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Prepared a private candidate file. Apply it through your deployment process.');

        return self::SUCCESS;
    }

    /** Create a private file exclusively without replacing the active environment. */
    private function writeCandidate(string $destination, #[SensitiveParameter] string $contents): void
    {
        $previousMask = umask(0077);
        try {
            $stream = fopen($destination, 'xb');
        } catch (ErrorException $exception) {
            throw new RuntimeException('The destination already exists or cannot be created.', previous: $exception);
        } finally {
            umask($previousMask);
        }

        if ($stream === false) {
            throw new RuntimeException('The destination already exists or cannot be created.');
        }

        $written = false;
        try {
            $written = fwrite($stream, $contents);
        } finally {
            $closed = fclose($stream);
            if ($written !== strlen($contents) || ! $closed) {
                unlink($destination);
            }
        }
        if ($written !== strlen($contents) || ! $closed) {
            throw new RuntimeException('Unable to write the complete candidate environment file.');
        }
    }
}
