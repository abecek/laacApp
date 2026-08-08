<?php

declare(strict_types=1);

namespace App\Domain\GameAccount;

enum GameAccountFailureCategory: string
{
    case ConfigurationInvalid = 'configuration_invalid';
    case DriverDisabled = 'driver_disabled';
    case CapabilityNotSupported = 'capability_not_supported';
    case DriverApiIncompatible = 'driver_api_incompatible';
    case SchemaIncompatible = 'schema_incompatible';
    case AccountNameTaken = 'account_name_taken';
    case EmailConflict = 'email_conflict';
    case ExternalAccountAlreadyLinked = 'external_account_already_linked';
    case AccountLinkMissing = 'account_link_missing';
    case LinkedAccountUnavailable = 'linked_account_unavailable';
    case OperationInProgress = 'operation_in_progress';
    case SourceUnavailable = 'source_unavailable';
    case RuntimeWriteDenied = 'runtime_write_denied';
    case PartialCommit = 'partial_commit';
    case Unexpected = 'unexpected';
}
