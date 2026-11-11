<?php

declare(strict_types=1);

namespace Laac\TfsGameDriver\Profiles\Nekiro;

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
final readonly class NekiroTfsProfileFactory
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
    ): NekiroTfsGameDriver {
        $profiles = $this->configuration->get('game-vocations.profiles', []);
        $settings = is_array($profiles) ? ($profiles[$profile] ?? []) : [];
        $catalogPath = is_array($settings) ? ($settings['catalog_path'] ?? '') : '';
        $aliases = is_array($settings) ? ($settings['public_aliases'] ?? []) : ['invalid' => null];
        if (! is_array($aliases)) {
            $aliases = ['invalid_configuration' => null];
        }
        $vocations = new TfsVocationCatalog(is_string($catalogPath) ? $catalogPath : '');
        $schema ??= new NekiroTfsCharacterSchemaProfile;
        $publicVocations = new NekiroTfsPublicVocationPolicy($vocations, $aliases);
        $mapper = new TfsCharacterRowMapper($schema, $publicVocations);
        $skills ??= new NekiroTfsCharacterSkillProfile;
        $creationProfile = new NekiroTfsCharacterCreationProfile;
        $templates = new TfsCharacterTemplates($this->configuration->get('tfs-character-creation', []));
        $equipment = new TfsStarterEquipment;

        return new NekiroTfsGameDriver(
            $profile, $this->container, new TfsWriteFailureClassifier,
            new TfsAccountImportReader, new TfsAccountIdentityPolicy, $schema, $publicVocations,
            new TfsCharacterBulkReader($schema, $publicVocations, $mapper, $skills),
            new NekiroTfsOnlineSnapshotReader($schema, $publicVocations, $mapper, $this->online->maximumCharacters()),
            $skills,
            TfsAccountSchemaProfile::Nekiro1586,
            characterCreator: $creator ?? new TfsCharacterCreator($creationProfile, $templates, $equipment),
            creationValidator: $creationValidator ?? ($creator === null
                ? new TfsCharacterCreationValidator($creationProfile, $templates, $equipment) : null),
            characterDeletion: $deletion ?? new NekiroCharacterDeletion($schema, $this->configuration),
            recruitmentCheck: $recruitmentCheck ?? new NekiroGuildRecruitmentEligibility,
            lifecycleReader: $lifecycleReader ?? new NekiroGuildLifecycleReader,
        );
    }
}
