<?php

declare(strict_types=1);

namespace App\Application\Settings;

final readonly class SettingDefinition
{
    /**
     * @param  list<int|string>  $choices
     * @param  array<string, bool|string>  $requires
     * @param  list<string>  $bridgeOperations
     * @param  array<string, string>  $choiceLabels
     * @param  array<string, string>  $requiresDeployment
     *
     * @SuppressWarnings("PHPMD.ExcessiveParameterList")
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function __construct(
        public string $key,
        public string $path,
        public string $section,
        public string $group,
        public string $label,
        public string $description,
        public mixed $default,
        public string $type = 'text',
        public ?int $minimum = null,
        public ?int $maximum = null,
        public ?string $unit = null,
        public array $choices = [],
        public ?string $dependsOn = null,
        public bool $confirm = false,
        public array $requires = [],
        public array $bridgeOperations = [],
        public bool|string|null $requirementsWhen = null,
        public array $choiceLabels = [],
        public ?string $permission = null,
        public array $requiresDeployment = [],
        public ?string $environmentKey = null,
        public bool $deploymentOnly = false,
        public bool $readOnly = false,
        public ?string $impact = null,
        public bool $requiresSecrets = false,
        public ?string $optionsSource = null,
        public ?string $optionsFrom = null,
        public bool $multiSelect = false,
        public bool $allowCustomOption = false,
        public ?string $secretPattern = null,
        public ?string $secretFormatMessage = null,
        public ?string $subgroup = null,
        public bool $allowEmptySelection = false,
    ) {}

    public function envKey(): string
    {
        return $this->environmentKey ?? $this->key;
    }

    /**
     * Confirm changes that affect deployment, encrypted values or critical settings.
     *
     * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
     */
    public function requiresConfirmation(bool $overridesEnv): bool
    {
        return $this->isSecret() || $this->confirm || $this->impact !== null
            || $this->deploymentOnly || $overridesEnv;
    }

    public function isSecret(): bool
    {
        return $this->type === 'secret';
    }

    public function isSelect(): bool
    {
        return $this->type === 'choice' || $this->multiSelect
            || ($this->optionsSource !== null && ! $this->allowCustomOption);
    }

    public function isSize(): bool
    {
        return $this->type === 'size';
    }

    public function isDuration(): bool
    {
        return in_array($this->type, ['duration', 'duration_list', 'rent_duration'], true);
    }
}
