<?php

declare(strict_types=1);

namespace App\Application\Consent\Data;

use App\Domain\Content\ContentBodyFormat;

/** @SuppressWarnings("PHPMD.ExcessiveParameterList") */
final readonly class AgreementPreferenceItemData
{
    public function __construct(
        public int $agreementId,
        public int $agreementVersionId,
        public string $key,
        public string $title,
        public string $version,
        public string $body,
        public string $requirement,
        public bool $isAccepted,
        public ContentBodyFormat $bodyFormat,
        public string $requestedLocale,
        public string $resolvedLocale,
        public bool $isFallback,
    ) {}
}
