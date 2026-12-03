<?php

declare(strict_types=1);

namespace App\Application\Settings;

use App\Application\GameHouse\Rent\HouseRentConfiguration;
use App\Support\Duration;
use App\Support\FileSize;
use Cron\CronExpression;
use InvalidArgumentException;
use SensitiveParameter;

/** @SuppressWarnings("PHPMD.StaticAccess") */
final class SettingValue
{
    public function normalize(SettingDefinition $definition, #[SensitiveParameter] mixed $input): mixed
    {
        if ($input === null && $definition->default === null && ! $definition->isSecret()) {
            return null;
        }

        return match ($definition->type) {
            'boolean' => $this->boolean($input),
            'integer' => $this->integer($input, $definition),
            'nullable_integer' => $this->nullableInteger($input, $definition),
            'duration' => Duration::inUnit($input, $definition->unit ?? 's', $definition->minimum ?? 1,
                $definition->maximum ?? 315360000),
            'duration_list' => SettingDuration::listInUnit($input, $definition->unit ?? 's',
                $definition->minimum ?? 1, $definition->maximum ?? 315360000),
            'rent_duration' => HouseRentConfiguration::normalizeDuration($input),
            'size' => FileSize::parse($input, $definition->minimum ?? 1, $definition->maximum ?? PHP_INT_MAX),
            'choice' => $this->choice($input, $definition->choices),
            'list' => array_map(fn ($value) => $definition->choices === [] ? $this->text($value) : $this->choice($value,
                $definition->choices), $this->list($input, $definition->maximum ?? 100)),
            'integer_list' => implode(',', array_map(fn ($value): int => $this->integer($value, $definition), $this->list($input))),
            'csv' => implode(',', array_map(fn ($value) => $definition->choices === [] ? $this->text($value)
                : $this->choice($value, $definition->choices), $this->list($input))),
            'hosts' => array_map(fn (mixed $host): string => SettingNetworkValue::host($this->text($host)), $this->list($input)),
            'host' => SettingNetworkValue::host($this->text($input)),
            'http_url' => SettingNetworkValue::httpUrl($this->text($input)),
            'email' => filter_var($this->text($input), FILTER_VALIDATE_EMAIL)
                ?: throw new InvalidArgumentException('Enter a valid email address.'),
            'cron' => $this->cron($input),
            'theme' => $this->theme($input),
            'media_asset' => app(SettingMediaValue::class)->normalize($this->text($input)),
            'secret' => $this->secret($input, $definition),
            'required_text' => $this->text($input) ?: throw new InvalidArgumentException('Enter a non-empty value.'),
            default => $this->text($input),
        };
    }

    /**
     * Validate quantities read from the database before passing them to a consumer.
     *
     * @throws InvalidArgumentException If a stored quantity is invalid for its setting.
     */
    public function readStored(SettingDefinition $definition, #[SensitiveParameter] mixed $value): mixed
    {
        return $definition->isDuration() || $definition->isSize() ? $this->normalize($definition, $value) : $value;
    }

    /**
     * Store exact higher units as strings and keep the existing representation for base-unit values.
     *
     * @throws InvalidArgumentException If a quantity is invalid for its setting.
     */
    public function forStorage(SettingDefinition $definition, #[SensitiveParameter] mixed $value): mixed
    {
        $normalized = $this->readStored($definition, $value);
        $unit = $definition->unit ?? 's';

        return match ($definition->type) {
            'duration' => is_int($normalized) ? SettingDuration::compactStored($normalized, $unit) : $normalized,
            'duration_list' => SettingDuration::compactStoredList((string) $normalized, $unit),
            'rent_duration' => Duration::compact(HouseRentConfiguration::durationSeconds($normalized), 's'),
            'size' => is_int($normalized) ? FileSize::compact($normalized) : $normalized,
            default => $normalized,
        };
    }

    private function boolean(mixed $input): bool
    {
        if (! in_array($input, [true, false, 0, 1, '0', '1', 'true', 'false'], true)) {
            throw new InvalidArgumentException('Choose enabled or disabled.');
        }

        return in_array($input, [true, 1, '1', 'true'], true);
    }

    private function integer(mixed $input, SettingDefinition $definition): int
    {
        $number = (is_int($input) || is_string($input)) ? filter_var($input, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => $definition->minimum ?? 0, 'max_range' => $definition->maximum ?? PHP_INT_MAX],
        ]) : false;

        return $number !== false ? $number : throw new InvalidArgumentException(
            "Enter a whole number between {$definition->minimum} and {$definition->maximum}.",
        );
    }

    private function nullableInteger(mixed $input, SettingDefinition $definition): ?int
    {
        return $input === null || $input === '' ? null : $this->integer($input, $definition);
    }

    private function text(mixed $input): string
    {
        if (! is_string($input) || mb_strlen($input) > 2048 || preg_match('/[\x00-\x1F\x7F]/', $input)) {
            throw new InvalidArgumentException('Enter text on a single line, up to 2048 characters.');
        }

        return trim($input);
    }

    private function secret(#[SensitiveParameter] mixed $input, SettingDefinition $definition): string
    {
        if (! is_string($input) || trim($input) === '' || mb_strlen($input) > 2048
            || preg_match('/[\x00-\x1F\x7F]/', $input)) {
            throw new InvalidArgumentException('Enter a non-empty secret on a single line, up to 2048 characters.');
        }

        if ($definition->secretPattern === null) {
            return $input;
        }

        $secret = trim($input);
        if (preg_match($definition->secretPattern, $secret) !== 1) {
            throw new InvalidArgumentException($definition->secretFormatMessage ?? 'Enter the expected secret format.');
        }

        return $secret;
    }

    /** @param list<int|string> $choices */
    private function choice(mixed $input, array $choices): int|string
    {
        foreach ($choices as $choice) {
            if ($input === $choice || $input === (string) $choice) {
                return $choice;
            }
        }

        throw new InvalidArgumentException('Choose one of the supported values.');
    }

    /** @return list<mixed> */
    private function list(mixed $input, int $maximum = 100): array
    {
        if (is_string($input)) {
            $input = trim($input) === '' ? [] : array_map(trim(...), explode(',', $input));
        }
        if (! is_array($input) || ! array_is_list($input) || count($input) > $maximum) {
            throw new InvalidArgumentException("Enter up to {$maximum} comma-separated values.");
        }

        return $input;
    }

    private function cron(mixed $input): string
    {
        $expression = $this->text($input);
        if (! CronExpression::isValidExpression($expression)) {
            throw new InvalidArgumentException('Enter a valid cron expression.');
        }

        return $expression;
    }

    private function theme(mixed $input): string
    {
        $name = $this->text($input);
        if (preg_match('/^[a-zA-Z0-9_-]+$/D', $name) !== 1
            || ! is_dir(resource_path('views/themes/'.$name))) {
            throw new InvalidArgumentException('Choose an installed theme.');
        }

        return $name;
    }
}
