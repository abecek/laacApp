<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Modern;

use App\Application\GameDriver\GameOnlineConfiguration;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Laac\TfsGameDriver\Contracts\TfsCharacterCreationValidatorInterface;
use Laac\TfsGameDriver\Contracts\TfsCharacterCreatorInterface;
use Laac\TfsGameDriver\Contracts\TfsCharacterDeletionInterface;
use Laac\TfsGameDriver\Contracts\TfsCharacterSchemaProfileInterface;
use Laac\TfsGameDriver\Contracts\TfsCharacterSkillProfileInterface;
use Laac\TfsGameDriver\Contracts\TfsGuildLifecycleReaderInterface;
use Laac\TfsGameDriver\Contracts\TfsGuildRecruitmentEligibilityInterface;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroCharacterDeletion;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroGuildLifecycleReader;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroGuildRecruitmentEligibility;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsCharacterCreationProfile;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsCharacterSchemaProfile;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsCharacterSkillProfile;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsGameDriver;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsOnlineSnapshotReader;
use Laac\TfsGameDriver\Profiles\Nekiro\NekiroTfsPublicVocationPolicy;
use Laac\TfsGameDriver\TfsAccountIdentityPolicy;
use Laac\TfsGameDriver\TfsAccountImportReader;
use Laac\TfsGameDriver\TfsAccountSchemaProfile;
use Laac\TfsGameDriver\TfsCharacterBulkReader;
use Laac\TfsGameDriver\TfsCharacterCreationValidator;
use Laac\TfsGameDriver\TfsCharacterCreator;
use Laac\TfsGameDriver\TfsCharacterRowMapper;
use Laac\TfsGameDriver\TfsCharacterTemplates;
use Laac\TfsGameDriver\TfsStarterEquipment;
use Laac\TfsGameDriver\TfsVocationCatalog;
use Laac\TfsGameDriver\TfsWriteFailureClassifier;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
readonly class ModernTfsProfileFactory
{
    public function __construct(
        private Container $container,
        private Repository $configuration,
        private GameOnlineConfiguration $online,
    ) {}

    /** Build a fresh, isolated profile graph on every resolution without opening a source connection. */
    public function create(
        string $profile = NekiroTfsCharacterSchemaProfile::KEY,
        ?TfsCharacterSkillProfileInterface $skills = null,
        ?TfsCharacterSchemaProfileInterface $schema = null,
        ?TfsCharacterCreatorInterface $creator = null,
        ?TfsCharacterCreationValidatorInterface $creationValidator = null,
        ?TfsCharacterDeletionInterface $deletion = null,
        ?TfsGuildRecruitmentEligibilityInterface $recruitmentCheck = null,
        ?TfsGuildLifecycleReaderInterface $lifecycleReader = null,
    ): ModernTfsGameDriver {
        $accountSchema = $this->accountSchema($profile);
        $stock = in_array($accountSchema, [TfsAccountSchemaProfile::Tfs142, TfsAccountSchemaProfile::Tfs16], true);
        $schema ??= $stock ? new StockCharacterSchema : new NekiroTfsCharacterSchemaProfile;
        $publicVocations = $this->vocations($profile);
        $mapper = new TfsCharacterRowMapper($schema, $publicVocations);
        $skills ??= new NekiroTfsCharacterSkillProfile;
        $creationProfile = new NekiroTfsCharacterCreationProfile;
        $templates = new TfsCharacterTemplates($this->configuration->get('tfs-character-creation', []));
        $equipment = new TfsStarterEquipment;

        $driver = $stock ? ModernTfsGameDriver::class : NekiroTfsGameDriver::class;

        return new $driver(
            $profile, $this->container, new TfsWriteFailureClassifier,
            new TfsAccountImportReader, new TfsAccountIdentityPolicy, $schema, $publicVocations,
            new TfsCharacterBulkReader($schema, $publicVocations, $mapper, $skills),
            new NekiroTfsOnlineSnapshotReader($schema, $publicVocations, $mapper, $this->online->maximumCharacters()),
            $skills,
            $accountSchema,
            characterCreator: $creator ?? new TfsCharacterCreator($creationProfile, $templates, $equipment),
            creationValidator: $creationValidator ?? ($creator === null
                ? new TfsCharacterCreationValidator($creationProfile, $templates, $equipment) : null),
            characterDeletion: $deletion ?? new NekiroCharacterDeletion($schema, $this->configuration),
            recruitmentCheck: $recruitmentCheck ?? new NekiroGuildRecruitmentEligibility,
            lifecycleReader: $lifecycleReader ?? new NekiroGuildLifecycleReader,
        );
    }

    /** Custom 8.60 derivatives use the reference account schema unless registered as stock. */
    private function accountSchema(string $profile): TfsAccountSchemaProfile
    {
        return match ($profile) {
            TfsAccountSchemaProfile::Tfs142->value => TfsAccountSchemaProfile::Tfs142,
            TfsAccountSchemaProfile::Tfs16->value => TfsAccountSchemaProfile::Tfs16,
            default => TfsAccountSchemaProfile::Nekiro1586,
        };
    }

    private function vocations(string $profile): NekiroTfsPublicVocationPolicy
    {
        $profiles = $this->configuration->get('game-vocations.profiles', []);
        $settings = is_array($profiles) ? ($profiles[$profile] ?? []) : [];
        $catalogPath = is_array($settings) ? ($settings['catalog_path'] ?? '') : '';
        $aliases = is_array($settings) ? ($settings['public_aliases'] ?? []) : ['invalid' => null];
        if (! is_array($aliases)) {
            $aliases = ['invalid_configuration' => null];
        }
        $catalog = new TfsVocationCatalog(is_string($catalogPath) ? $catalogPath : '');

        return new NekiroTfsPublicVocationPolicy($catalog, $aliases);
    }
}
