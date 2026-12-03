# Graph Report - laacApp  (2026-12-04)

## Corpus Check
- 2,398 supported files (2,243 code, 122 documents, 33 images), totaling 832,630 words.
- Large corpus. Code extraction reused the AST cache. Documentation and image extraction covered new and modified sources.

## Summary
- 16668 nodes · 49793 edges · 689 communities (333 shown, 356 thin omitted)
- Extraction: 92% EXTRACTED · 8% INFERRED · 0% AMBIGUOUS · INFERRED: 3881 edges (avg confidence: 0.85)
- Token usage for host-agent documentation and image extraction was not measured. AST extraction used no LLM.

## Graph Freshness
- Includes staged and unstaged implementation and documentation in the local working tree.
- The detector skipped `.npmrc` and `resources/css/public-tokens.css` under its sensitive-file rules.
- Graphify reported a partial AST parse in `PointPackCurrencies.php` at line 11. The class and its three methods are indexed, and PHP lint passes.

## Extraction checks
- 0 missing endpoints, 2 unresolved endpoint occurrences, 164 self-loops and 449 same-endpoint edge occurrences collapsed in the undirected extraction. All exported edges have nodes at both ends.

## Source revision
- Working tree based on commit: `8fe1086d`
- Run `git rev-parse HEAD` and compare to check if the graph is stale.
- Run `graphify update .` after code changes (no API cost).

## Community Hubs (Navigation)
- Throwable
- TestCase
- AdminUser
- GameGuild
- GameBridgeOperation
- UserGameAccountLink
- Illuminate\Database\Eloquent\Model
- HouseAuction
- GuildConfiguration
- GameBridgeOperation
- Public Routes Theme Rendering
- Illuminate\Notifications\Messages\MailMessage
- Filament\Tables\Table
- Illuminate\Database\Eloquent\Builder
- Livewire\Component
- Illuminate\Database\Schema\Blueprint
- User
- Typed Admin Activity Events
- GameAccountReconstruction
- GameSyncContextData
- PublicLocalizedUrlGenerator
- Filament\Tables\Columns\TextColumn
- GameDriverConfiguration
- Administration Permission Boundaries
- Content Editor Resource Actions
- Illuminate\Contracts\Config\Repository
- GameSyncContextData
- Public Authentication Rate Limits
- MediaAsset
- GuildWarAgreement
- UserEmailChangeRequest
- NavigationItemResource.php
- Deployment Notes
- Public theme
- GameDriverInterface
- Game Ban Target Configuration
- GameCharacter
- LAAC game integration bus — protocol 1
- PublicLocaleRegistry
- HouseAuctionResource.php
- GameSyncCursorData
- Illuminate\Database\Migrations\Migration
- Filament\Resources\Resource
- Game Account Ban Management
- Illuminate\Support\Facades\Schema
- Illuminate\Contracts\Queue\ShouldQueue
- .route
- Game Account Integration
- ApplicationSettingsTest.php
- Filament\Resources\Pages\ListRecords
- Recovery Key Security Reports
- Illuminate\Console\Command
- Repeated control styles
- Illuminate\Http\Request
- SettingDefinition
- GuildWarDiplomacyTest
- SupportTicket
- .count
- Symfony\Component\HttpFoundation\Response
- LAAC Account Maker — Features
- Illuminate\Database\Connection
- GameHouseResource.php
- Houses
- .unlink
- ShopPoints
- Spacing
- LoginForm
- .assert
- Guild leadership, succession and dissolution
- Public Two Factor Authentication
- GuildWarAgreementResource.php
- NavigationItemResource
- DatabaseSnapshotManager
- Application settings
- ResolveActiveGameDriver
- HTTP Request Trust Bootstrap
- SupportConfiguration
- ContentType
- PublicPhoneNumberNormalizer
- Human Challenge Request Validation
- PointPaymentsTest.php
- RecoveryKeyCredentialVerifier
- ViewPublicUser.php
- ContentCategory
- PublicCharacterEligibility
- Closure
- SettingsEditor
- ContentEntry
- SettingValue
- CharacterDeletionTest
- SupportTicketStatus
- Password Change Token Confirmation
- Content Entry Editing
- 010_guild_wars.sql
- Theme System
- .create
- Next milestones — agreed order
- PublicLocalizationViewData
- Admin User Resource Forms
- GuildCatalogTest.php
- ImportExistingGameAccounts
- NekiroTfsGameDriver
- CharacterDeletionTarget
- FakeGuildDriver
- EditContentImageAction.php
- run.py
- ContentOperationsLogger
- Carbon\CarbonImmutable
- HighscoreCategoryData
- SettingsSnapshot
- Account Reconstruction Completion Tests
- Engine.escapeString
- TfsGameDriver
- GameBanIdentity
- CharacterDeletionConfiguration
- SynchronizeGameDeathSnapshot
- SystemStatus.php
- PublicAccountFieldRules
- Localized Public Navigation
- ActivatePendingGameAccountCredentials
- SeoPage
- Recovery Key Rotation Forms
- Palette and gradients
- AgreementVersion
- RequiredAgreementResolver
- Character Templates And Equipment
- Atomic XML Sitemap Generation
- CharacterNameConfiguration
- StripeOperationsLogger
- Guild Lifecycle Test Connections
- Content/README.md
- MediaAssetUrlGenerator
- ShopOrder
- StripePaymentConfiguration
- ApplicationSettingsTest
- SupportTicketResource
- Reading the game bridge measurements — an operator's guide
- Localized Guild Route Helpers
- Ban Notification Delivery Tests
- GameBanResource.php
- Nekiro Source SQL Schema
- Support Administration Permission Tests
- MediaAlbum
- Game Account Reconstruction Classification
- GameAccountBatchData
- TFS Nekiro Profile Implementation
- GameAccountReconstructionStatus
- DownloadResource
- Guild Recruitment Listing Test Connections
- UserAgreementPreferenceReader
- DownloadConfiguration
- Public Character Search Configuration
- GameDatabaseFailureCategory
- GuildWarSqlMariaDbTest
- ContentMediaConfiguration
- Bridge Database Transport Contracts
- Support Attachment Preview
- Guild war agreements
- Guild Recruitment Lifecycle Test Connections
- ItemShopTest
- HouseSnapshotData
- ShopCatalog
- ShopPointPayment
- Content Security Policy Headers
- ShopCatalogActions.php
- engine.lua
- lua.cpp
- CreateEmailVerificationToken
- ContentBodyFormat
- AppServiceProvider.php
- Symfony\Component\HttpFoundation\StreamedResponse
- Nekiro Account Ban Adapter
- PHPUnit\Framework\TestCase
- Correlation Context And Logging
- ContentEntryTranslation
- UploadRelease.php
- SupportTicketMessage
- Admin Panel Access Tests
- Bridge MariaDB Regression Tests
- HouseAuctionsTest
- Account Security Regression Tests
- Recovery Key Lookup Secrets
- Content Usage And Provider Composition
- MediaAssetPickerCatalog
- PointPaymentResource
- CharacterCreationTest
- Admin Panel and ACL
- Functional Testing Scenarios — Game Account Integration
- Public User Permission Tests
- DownloadRelease
- Game Database Transport Tests
- DurationEnvironment
- Content Resource Permissions
- 2. Install the Lua files
- Public Login Route Tests
- AdminPanelAccessTest.php
- PointPaymentState
- 2026_07_03_000005_extend_users_for_account_auth_foundation.php
- Localized Content Schema
- Public Character Highscores
- GameAccountBanOperation
- StripePaymentGateway
- Cloudflare Turnstile Verification
- SettingsStore
- ReplyToSupportTicket
- NekiroTfsCharacterSchemaProfile
- Milestone 11 LAAC Extensions
- Guild Member Management Tests
- LoginPublicUser
- DispatchShopOrders
- ReadGameAccountDashboard.php
- ListPublicCharacterHighscores
- ShopDestination
- ShopProduct
- ShopCatalogArchive
- CreateSupportTicketData
- Navigation Audience Visibility
- Admin Login Safe Redirects
- Pre-Production Security Validation
- runtime.cpp
- 002_house_ownership.sql
- Tfs Character Creation Test Connections
- Content Editing Regression Tests
- Nekiro Character Integration Tests
- Guard Session Isolation Tests
- Media Image Processing
- Game Database Connection Tests
- SupersedeGuildRecruitment.php
- ShopProductType
- SupportRateLimiter
- ItemShopManagementTest
- handle
- GameAccountReconstructionResource
- GameCharacterResourceTest
- environment
- GameAccountReconstructionImportTest
- Guild Admission Bridge Test Connections
- PublicGuildWarListTest
- GameAccountLinkSelector
- GameCharacterTemplateData
- Browser CSP Report Parsing
- Administrative Resource Listings
- Frontend Build Dependencies
- Public Character Catalog Tests
- Guild Runtime Lua Tests
- ContentHtmlPolicy
- DownloadApiTokens
- GuildWarLabels
- Guild Invitation Mail Test Connections
- CmsPageResource
- MediaAssetResource
- Support
- Logging
- Content Administration Authorization Tests
- CharacterKickTest
- GuildActivityNotificationsTest
- GuildCreationTest
- Email Change Regression Tests
- Public Locale Configuration Tests
- Admin Invitation Activation
- .authorize
- Filament\Forms\Components\Toggle
- Admin Dashboard Panel Setup
- StripeCheckoutClient.php
- Item Shop
- Player
- Guild Lifecycle Maria Db Connections
- Guild Recruitment Actors Test Connections
- FakeHouseDriver
- Database
- RegistrationForm
- DownloadsContentPlacement
- SupportTicketForm
- AdminRoleResource
- Public Internationalization and Locale Routing
- GuildInvitationFormTest
- GameBridgeStatusSection.php
- GameOnlineConfiguration
- GuildRecruitmentClosureReason
- AccountSupportTicketThread.php
- SeoCatalog.php
- Media Album Administration
- x-background-service
- GameBridgeAdminTest
- .can
- GalleryCatalog.php
- GameServerStatus
- GameAccountBanNotification
- SettingCipher
- SizeEnvironment
- GameDatabaseFailureCategory
- transactions.cpp
- Project Quality Script Configuration
- Container Environment Configuration
- workload.lua
- Account Runtime Maria Db Connections
- Character Images Test Connections
- Game Ban Runtime Bridge Connections
- Human Challenge Regression Tests
- Required Agreement Regression Tests
- Registration Agreement Regression Tests
- Admin Login Safe Redirects
- Announcement Resource Permissions
- Bridge.query
- Example Driver Package Metadata
- Official TFS Package Metadata
- Ten local 64×64 male/female starter previews
- Admin Safe Redirect Tests
- Email Verification Regression Tests
- ReleaseStatus
- Correlated Operational Logging
- GameBridgeMetricsHistoryTest
- Agreement Resource Permissions
- Application Composer Metadata
- 2026_11_28_000001_add_navigation_sections.php
- services
- 10.2.7.4 — Ban Runtime and Administrative Kick Proof of Concept
- CSP Template Safety Tests
- Agreement Administration Tests
- GameHouseResourceTest
- Authentication Validation Tests
- Optional Consent Regression Tests
- Public TOTP Regression Tests
- CreateAdminUser
- ContentTextAlignStyleSanitizer
- GuildWarStakeContextData
- MediaAlbumResource
- TsqpGameServerStatusProbe
- Runtime Composer Requirements
- Media Library Regression Tests
- Game Account Dashboard Test Connections
- GameAccountReconstructionLinkDeliveryTest
- Game Character Deaths Test Connections
- NekiroHouseReaderTest
- Account Profile Regression Tests
- Admin Panel Path Configuration
- ContentHtmlSanitizer
- GameBanActions
- Development Composer Dependencies
- game-db-tunnel
- Demo Content Regression Tests
- CSP Header Regression Tests
- DemoOnlineCharactersCommandTest
- Game Bridge Maria Db Connections
- ResolveSameOriginRedirectUrl
- GuildRecruitmentRequirementsData
- GuildProjection
- .__construct
- Email Token Schema Constraints
- args
- PHP FPM Container Configuration
- Harbor
- Database
- Account Persistence Boundary Tests
- ThemeBrandingSettingsTest
- Character Creation Diagnostics Test Connections
- GameBridgeMetricsExportTest
- Public Online Characters Test Connections
- PublicSkillHighscoresTest
- Game Account Configuration Tests
- .boot
- PointPackCurrencies
- SupportTicketTemplateData
- Admin Identity Activity Security
- AdminLogin.php
- GameBanResource
- Searchable Country Selection
- 2026_11_07_000003_add_private_game_ban_details.php
- queue-worker
- scheduler
- PublicCharacterProfileRateLimitTest
- AdminPanelCustomPathTest.php
- character-image-dialog.test.js
- ContentSecurityPolicyConfigurationTest
- ReadAdminCharacterKickResult
- CspViolationOperationsLogger
- CreateAdminUserCommand
- AdminAccessDenied.php
- UploadDownloadPackage
- Admin Activation Token Schema
- 2026_07_21_000001_create_navigation_and_announcements_tables.php
- Add Character Public Visibility Schema
- 2026_11_22_000001_create_house_auctions.php
- 2026_11_27_000001_create_downloads.php
- 2026_11_27_000002_register_downloads_page.php
- 2026_12_03_000001_create_shop_point_payments.php
- nginx
- Node Development Container
- PHP Container Entrypoint
- TLS Certificate Generation
- Consent and Agreement Foundation
- 1. Mail failure during Recovery Key email change
- Admin TOTP Regression Tests
- ContentLocalizationFoundationTest
- Game Email Activation Tests
- GameAccountReconstructionGuardTest
- Link Existing Game Account Connections
- SupportTicketOperationsTest
- AdminActivityContextSanitizer
- CspSourceOriginValidator
- Composer Plugin Configuration
- 2026_07_03_000009_add_unique_nickname_indexes_to_auth_identities.php
- Content Lifecycle Schema
- Recovery Key Digest Schema
- 2026_08_05_000001_create_game_account_integration_tables.php
- Application Database Schema Migrations
- 2026_08_16_000003_add_vocation_name_to_game_character_read_model.php
- 2026_11_09_000001_create_game_character_deletions.php
- Create Guild Read Models Schema
- 2026_11_24_000001_add_house_ownership_revision.php
- healthcheck
- Portal Visual Design Reference
- handle
- Dashboard Workflow
- app.js
- Admin Role Guard Tests
- AdminUserResourceTest
- ContentFactoryTest.php
- SSH Runtime Security Tests
- PublicCharacterHighscoresTest
- house-auctions.test.lua
- EngineOperationArtifactsTest.php
- GameDatabaseConnectionConfigurationTest
- Account Layer Documentation
- TestItemShopBridge
- Public Two Factor Controls
- Recovery Key Generation Controls
- Guild Recruitment View Components
- PSR Autoload Configuration
- 0001_01_01_000000_create_users_table.php
- Support Ticket Schema
- 2026_07_24_000001_add_phone_e164_to_users_table.php
- Recovery Email Change Schema
- Create Game Character Death Schema
- Create Game Account Ban Schema
- Create Character Creation Operations Schema
- Add Ban Runtime And Schema
- 2026_11_29_000002_allow_multiple_gallery_sidebar_albums.php
- stripe-cli
- tls-init
- Historical Product Requirements
- notifications.lua
- Recovery Secret Generation Tests
- PublicThemePreviewTest
- guild-dragon.png, guild-wolf.png and guild-arcane.png are AI-generated static 128×128 PNG upload fixtures below 256 KB, manually assigned only
- Account Runtime.Test Connections
- PublicVocationGroupData
- Content Infrastructure Documentation
- duration.sh
- SupportTicketFactory
- 0001_01_01_000001_create_cache_table.php
- Attachment Retention Schema
- 2026_07_16_000001_add_report_token_to_user_recovery_key_change_requests_table.php
- 2026_07_16_000002_add_public_access_mode_to_support_tickets.php
- Media Assets Schema
- 2026_07_23_000001_create_media_albums_tables.php
- Public Session Version Schema
- Authentication Schema Migrations
- Reconstruction Records Schema
- 2026_08_15_000001_create_game_character_read_model_tables.php
- 2026_08_16_000001_add_public_search_index_to_game_characters.php
- 2026_08_26_000001_add_public_highscore_indexes_to_game_characters.php
- 2026_11_06_000001_create_game_online_snapshot_tables.php
- Add Credentials Managed To Schema
- 2026_11_10_000001_create_character_profile_images.php
- 2026_11_12_000001_add_guild_recruitment_character_actors.php
- Create Guild Member Operations Schema
- Add Short Description To Schema
- Add Guild Recruitment Obsolescence Schema
- 2026_11_19_000001_add_guild_activity_coalescing.php
- 2026_11_21_000001_create_guild_war_agreements.php
- 2026_11_24_000004_track_house_sale_listing_account.php
- 2026_11_25_000001_add_premium_to_game_account_links.php
- 2026_11_25_000002_add_guild_name_hold.php
- 2026_11_25_000003_create_character_access_holds.php
- 2026_11_25_000004_add_player_reason_to_character_access_holds.php
- 2026_11_26_000002_add_house_premium_reminders.php
- Fantasy Portal Layout Reference
- Game Portal Layout Reference
- upload.blade.php
- download-api-token.js
- download-upload.js
- bounded-item-list.test.js
- public-navigation.js
- AdminUserManagementGuardTest
- CreateAdminUserCommandTest
- NavigationItemResourceTest
- AdminTwoFactorConfigurationTest
- ContentMediaConfigurationTest.php
- ThemeViewResolverTest
- AdminDashboard.php
- Admin Conversation Editing View
- 2026_07_02_000003_create_content_categories_table.php
- 2026_07_03_000007_create_users_login_events_table.php
- 2026_07_03_000011_create_user_password_change_tokens_table.php
- Agreement Definitions Schema
- 2026_07_04_000001_create_admin_roles_table.php
- 2026_11_07_000007_create_game_account_ban_history.php
- 2026_11_17_000001_create_guild_invitation_mail_outbox.php
- 2026_11_18_000001_create_guild_activity_outbox.php
- 2026_11_20_000001_create_game_bridge_metric_samples.php
- Shared public views
- view.blade.php
- AdminRoleResourceTest
- PublicTwoFactorResetTest
- CorrelationIdTest
- DBTransaction
- Media Album Asset Manager
- Guild Admission Messages Connections
- Guild Lifecycle Messages Connections
- Autoload Dev
- Filament administrator dashboard
- media-asset-picker.blade.php
- settings-source-menu.blade.php
- scripts
- Admin Favicon
- Public Favicon
- release.blade.php
- Linked Duplicates
- Domain Activity Logger
- Content Application Documentation
- Theme Resolution Contracts
- confirmSettings
- Healthcheck Workflow
- Ssh Askpass
- export
- filament.navigation.preview
- filament.navigation.preview-links
- Development Only Driver Fixture
- public.item-shop.shop-index
- preview-dialog.blade.php
- media-asset-picker-grid.blade.php
- Game Bridge Test View Components
- Guild Runtime Refresh View Components
- shop-index.blade.php
- Changelog Application Placeholder
- Character Application Placeholder
- Configuration Application Placeholder
- Game Database Application
- Game Driver Application
- Guild Application Placeholder
- House Application Placeholder
- News Application Placeholder
- Application Layer
- Server Application Placeholder
- Changelog Domain Placeholder
- Character Domain Placeholder
- Configuration Domain Placeholder
- Game Database Domain
- Game Driver Domain
- Guild Domain Placeholder
- House Domain Placeholder
- Logging Domain Placeholder
- News Domain Placeholder
- Domain Layer
- Server Domain Placeholder
- Account Infrastructure Placeholder
- Changelog Infrastructure Placeholder
- Character Infrastructure Placeholder
- Configuration Infrastructure Placeholder
- Game Database Infrastructure
- Game Driver Infrastructure
- Guild Infrastructure Placeholder
- House Infrastructure Placeholder
- Logging Infrastructure Placeholder
- News Infrastructure Placeholder
- Infrastructure Layer
- Server Infrastructure Placeholder
- Support Layer

## God Nodes (most connected - your core abstractions)
1. `User` - 852 edges
2. `AdminUser` - 476 edges
3. `TestCase` - 384 edges
4. `AdminPermissionKey` - 344 edges
5. `GameCharacter` - 269 edges
6. `AdminPermissionChecker` - 253 edges
7. `GameGuild` - 230 edges
8. `GameBridgeOperation` - 219 edges
9. `GameHouse` - 193 edges
10. `AdminUserActivityType` - 169 edges

## Surprising Connections (you probably didn't know these)
- `Account Activity File Log` --references--> `AccountActivityLogger`  [EXTRACTED]
  docs/auth-model.md → app/Application/Account/AccountActivityLogger.php
- `Deferred Database Secret Protection` --references--> `RecoveryKeyLookupDigester`  [EXTRACTED]
  docs/auth-model.md → app/Application/Account/RecoveryKeyLookupDigester.php
- `Admin Panel and ACL — ACL Foundation` --references--> `AdminPermissionChecker`  [EXTRACTED]
  docs/admin.md → app/Application/Admin/AdminPermissionChecker.php
- `First Filament super admin bootstrap through bin/admin-user-create` --references--> `CreateAdminUser`  [EXTRACTED]
  graphify-out/memory/query_20261124_221046_d6f0a42e_jak_utworzyc_w_laac_konto_super_admina__filament.md → app/Application/Admin/CreateAdminUser.php
- `Admin Activity Events And Logs` --references--> `RecordAdminUserActivity`  [EXTRACTED]
  docs/admin.md → app/Application/Admin/RecordAdminUserActivity.php

## Import Cycles
- None detected.

## Communities (689 total, 356 thin omitted)

### Community 0 - "Throwable"
Cohesion: 0.02
Nodes (34): AdminPermissionChecker, MediaAssetEditor, SystemSeoPageEditor, GameBridgeProgressConsumerInterface, {closure#1}(), ExportGameBridgeMetrics, CancelCharacterDeletion, ChangeCharacterPublicVisibility (+26 more)

### Community 1 - "TestCase"
Cohesion: 0.01
Nodes (65): RecoveryKeyLookupDigester, AuthSessionVersion, PublicEmailChangedNewNotification, GameDriverRegistry, EmailChangeMethod, AccountAction, RecoveryKey, EmailChangeRequestStatus (+57 more)

### Community 2 - "AdminUser"
Cohesion: 0.02
Nodes (57): ActivateAdminUser, {closure#1}(), AdminActivationConfiguration, AdminActivityLogger, AdminRoleManagementGuard, AdminUserManagementGuard, {closure#1}(), CreateAdminActivationToken (+49 more)

### Community 3 - "GameGuild"
Cohesion: 0.02
Nodes (59): {closure#1}(), GuildLifecycleIntentData, GuildLifecycleSnapshotData, GuildCreationAvailability, {closure#1}(), GuildLifecycleIntents, ListGuildRecruitmentRequests, {closure#1}() (+51 more)

### Community 4 - "GameBridgeOperation"
Cohesion: 0.02
Nodes (49): {closure#1}(), ListAccountHouseBids, HouseConfiguration, HousePrice, {closure#1}(), ReadHouseOwnership, ReadHouseOwnershipHistory, AdvanceGuildHousePremium (+41 more)

### Community 5 - "UserGameAccountLink"
Cohesion: 0.02
Nodes (72): {closure#1}(), RegisterPublicUser, {closure#1}(), {closure#2}(), {closure#6}(), GameAccountImportResult, PendingGameAccountRegistration, GameAccountOperationException (+64 more)

### Community 6 - "Illuminate\Database\Eloquent\Model"
Cohesion: 0.02
Nodes (32): PersistedRecoveryEmailChangeData, {closure#8}(), {closure#1}(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#4}(), {closure#1}() (+24 more)

### Community 7 - "HouseAuction"
Cohesion: 0.03
Nodes (40): ConfirmPublicUserCredentials, AdvanceHouseAuctions, {closure#2}(), AuthorizeHouseAuctionBuyer, AuthorizeHouseSaleListing, {closure#1}(), FinalizeHouseAuctionCommand, {closure#1}() (+32 more)

### Community 8 - "GuildConfiguration"
Cohesion: 0.03
Nodes (56): QueueGameBanCommand, GameBridgeConnection, GameBridgeConsumers, ReconcileGameBridgeOperation, TestGameBridge, CreateAccountCharacter, RequestCharacterTeleport, ValidateCharacterName (+48 more)

### Community 9 - "GameBridgeOperation"
Cohesion: 0.03
Nodes (45): {closure#1}(), FinalizeGameBanCommand, GameBridgeDiscardableConsumerInterface, GameBridgeExpiryConsumerInterface, GameBridgeResultConsumerInterface, FinalizeGameBridgePing, {closure#1}(), {closure#2}() (+37 more)

### Community 10 - "Public Routes Theme Rendering"
Cohesion: 0.03
Nodes (49): EmailChangeTokenExpiredException, Theme Application, ResolveThemeView, ResolveThemeView, ThemeViewResolverInterface, Theme Domain, PublicThemeController, PublicAccountAgreementController (+41 more)

### Community 11 - "Illuminate\Notifications\Messages\MailMessage"
Cohesion: 0.02
Nodes (40): PublicRecoveryKeyGeneratedNotification, CreatedEmailVerificationToken, CreatedPasswordChangeToken, PublicEmailChangedOldNotification, PublicPasswordChangeConfirmNotification, PublicPasswordChangedNotification, PublicPasswordResetCompletedNotification, PublicTwoFactorChangedNotification (+32 more)

### Community 12 - "Filament\Tables\Table"
Cohesion: 0.02
Nodes (52): GameCharacterOperationResource, CharacterImageActions, CharacterKickActions, CharacterNameStrikeAction, CharacterTeleportAction, GameCharacterFilters, GameCharactersTable, {closure#1}() (+44 more)

### Community 13 - "Illuminate\Database\Eloquent\Builder"
Cohesion: 0.02
Nodes (77): {closure#1}(), {closure#2}(), {closure#3}(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}() (+69 more)

### Community 14 - "Livewire\Component"
Cohesion: 0.03
Nodes (27): GuildInvitationOptionData, GuildApplicationCharacters, GuildQueries, GuildReadRateLimiter, ManageGuildAvatar, ReadCharacterGuild, ReadGuildInvitationOptions, GuildLeadershipTicketTemplate (+19 more)

### Community 15 - "Illuminate\Database\Schema\Blueprint"
Cohesion: 0.02
Nodes (89): {closure#1}(), {closure#2}(), {closure#3}(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#1}() (+81 more)

### Community 16 - "User"
Cohesion: 0.04
Nodes (23): AccountActivityLogger, PublicUserRegistered, ActivatePendingPublicTwoFactorResets, {closure#1}(), {closure#1}(), CreatePasswordResetToken, CreatedPasswordResetToken, PublicLoginAgreementRequiredException (+15 more)

### Community 17 - "Typed Admin Activity Events"
Cohesion: 0.02
Nodes (98): CancelPendingPublicUserRecoveryKeyChange, AddSupportTicketInternalNote, AssignSupportTicket, AddSupportTicketInternalNoteData, AssignSupportTicketData, LinkSupportTicketDuplicate, RecoveryKeyChangeStatus, Activated (+90 more)

### Community 18 - "GameAccountReconstruction"
Cohesion: 0.04
Nodes (27): {closure#3}(), {closure#4}(), {closure#5}(), CompleteGameAccountReconstruction, {closure#1}(), CreateGameAccountReconstructionToken, CreatedGameAccountReconstructionToken, GameAccountLinkDeliveryResult (+19 more)

### Community 19 - "GameSyncContextData"
Cohesion: 0.04
Nodes (49): GameCharacterBulkReaderInterface, GameCharacterDeltaReaderInterface, GameSyncResultData, GameCharacterSynchronizationSource, PreviewGameCharacters, SynchronizeGameCharacters, {closure#2}(), {closure#3}() (+41 more)

### Community 20 - "PublicLocalizedUrlGenerator"
Cohesion: 0.04
Nodes (21): ContentMetaDescription, ContentPublicConfiguration, SeoPageData, ListPublicPosts, SeoPageProviderInterface, GuildLocalizedQuery, PublicLocalizedUrlGenerator, PublicThemePreview (+13 more)

### Community 21 - "Filament\Tables\Columns\TextColumn"
Cohesion: 0.03
Nodes (44): GuildRecruitmentClosureMessages, {closure#1}(), {closure#3}(), {closure#4}(), {closure#6}(), {closure#7}(), {closure#1}(), {closure#2}() (+36 more)

### Community 22 - "GameDriverConfiguration"
Cohesion: 0.04
Nodes (16): CollectGameBridgeMetrics, GameBridgeMetricSample, GameBridgeMetricsHistoryConfiguration, PruneGameBridgeMetrics, ReadGameBridgeMetrics, ReadGameBridgeMetricsHistory, PublicCharacterSkillData, PublicOnlineHistory (+8 more)

### Community 23 - "Administration Permission Boundaries"
Cohesion: 0.02
Nodes (107): AdminPermissionKey, AdminAccess, AdminDashboardView, AdminPermissionsView, AdminRolesCreate, AdminRolesDelete, AdminRolesPermissionsUpdate, AdminRolesUpdate (+99 more)

### Community 24 - "Content Editor Resource Actions"
Cohesion: 0.03
Nodes (25): EditContentImageAction, EditHtmlSourceAction, EditAdminUser, CreateAgreementVersion, {closure#1}(), {closure#2}(), EditAgreementVersion, CreateCmsPage (+17 more)

### Community 25 - "Illuminate\Contracts\Config\Repository"
Cohesion: 0.03
Nodes (14): AdminAuthConfiguration, PruneAdminUserLoginEvents, ReadCacheRuntimeStatus, PublicLocaleCookie, HumanChallengePurposeConfiguration, SecurityOperationsLogConfiguration, TurnstileWidgetLanguage, ResolveSupportTicketTemplate (+6 more)

### Community 26 - "GameSyncContextData"
Cohesion: 0.05
Nodes (22): {closure#1}(), GameCharacterProjectionWriterInterface, GameOnlineProjectionWriterInterface, GameCharacterDeathData, GameOnlineCharacterData, GameProjectionBatchResultData, GameSyncContextData, GameOnlineSnapshotConsumer (+14 more)

### Community 27 - "Public Authentication Rate Limits"
Cohesion: 0.04
Nodes (9): CompletePublicUserLogin, PrunePublicUserLoginEvents, PublicAuthConfiguration, PublicAuthRateLimiter, RecordPublicUserLoginEvent, GameAccountActivationRateLimiter, PrunePublicUserLoginEventsCommand, PublicAccountSecurityController (+1 more)

### Community 28 - "MediaAsset"
Cohesion: 0.03
Nodes (39): MediaAlbumAssetTileData, {closure#1}(), {closure#6}(), {closure#1}(), AdminPermissionResource, ListAdminPermissions, {closure#5}(), {closure#6}() (+31 more)

### Community 29 - "GuildWarAgreement"
Cohesion: 0.04
Nodes (20): PublicGuildWarCardData, GuildWarQueries, {closure#1}(), ReadPublicGuildWarCards, {closure#1}(), {closure#2}(), GuildWarStakeHandlerInterface, {closure#1}() (+12 more)

### Community 30 - "UserEmailChangeRequest"
Cohesion: 0.04
Nodes (17): {closure#1}(), ReportEmailChangeNotRequested, {closure#1}(), RequestEmailChangeWithRecoveryKey, {closure#1}(), ConfirmPublicUserEmailChange, CreatedEmailChangeRequestData, PublicEmailChangeConfirmationNotification (+9 more)

### Community 31 - "NavigationItemResource.php"
Cohesion: 0.03
Nodes (60): {closure#1}(), {closure#11}(), {closure#13}(), {closure#3}(), {closure#6}(), {closure#1}(), {closure#10}(), {closure#11}() (+52 more)

### Community 32 - "Deployment Notes"
Cohesion: 0.03
Nodes (90): Project Command Wrappers — Application Container, Project Command Wrappers — Background Services, Project Command Wrappers — Copying Files, Database Snapshots, Project Command Wrappers — Docker Compose, Project Command Wrappers — Frontend, Project Command Wrappers — Game Database Diagnostics, Local HTTPS (+82 more)

### Community 33 - "Public theme"
Cohesion: 0.02
Nodes (39): Layout, navigation and reading, Public theme, public.account.agreement-acceptance-form, public.account.agreement-preference-form, public.account.create-character-form, public.account.delete-character-form, public.account.email-change-form, public.account.profile-form (+31 more)

### Community 34 - "GameDriverInterface"
Cohesion: 0.03
Nodes (38): GameBridgeProviderInterface, GameDriverSchemaInspectorInterface, GameSchemaValidationResultData, GameAccountDriverContractValidator, {closure#1}(), GameDriverContractValidator, InspectActiveGameDriverSchema, NullGameDriver (+30 more)

### Community 35 - "Game Ban Target Configuration"
Cohesion: 0.05
Nodes (22): {closure#1}(), {closure#2}(), FinalizeGameBan, GameBanConfiguration, {closure#1}(), GameBanProjection, GameBanTargets, ImportGameBanHistory (+14 more)

### Community 36 - "GameCharacter"
Cohesion: 0.03
Nodes (35): {closure#1}(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#1}(), GuildMemberChangeData, GuildRecruitmentActorData, PublicGuildMemberData (+27 more)

### Community 37 - "LAAC game integration bus — protocol 1"
Cohesion: 0.04
Nodes (83): Admin Panel and ACL — Guild administration, Game Account Bans — External active bans, Game Account Bans — Manual administrative kick, Runtime enforcement and administrative kick, Extension points and source entry points, Command lifetime: how long an unexecuted instruction remains valid, How LAAC communicates with the running game server — Configuration and timing, How LAAC communicates with the running game server (+75 more)

### Community 38 - "PublicLocaleRegistry"
Cohesion: 0.04
Nodes (24): {closure#2}(), ContentEntryPreviewFactory, InvalidateNavigationCache, NavigationCache, NavigationSectionEditor, PublicAnnouncementReader, {closure#1}(), {closure#5}() (+16 more)

### Community 39 - "HouseAuctionResource.php"
Cohesion: 0.03
Nodes (35): ListAdminGuildMembers, HouseAuctionLabels, {closure#1}(), {closure#10}(), {closure#11}(), {closure#2}(), {closure#3}(), {closure#4}() (+27 more)

### Community 40 - "GameSyncCursorData"
Cohesion: 0.06
Nodes (14): GameOnlineSnapshotReaderInterface, GameCharacterBatchData, GameOnlineBatchData, GameSyncCursorData, {closure#1}(), {closure#1}(), GameCharacterDryRunCommandTest, {closure#1}() (+6 more)

### Community 41 - "Illuminate\Database\Migrations\Migration"
Cohesion: 0.02
Nodes (23): {closure#1}(), {closure#1}(), {closure#1}(), {closure#1}(), {closure#1}(), {closure#1}(), {closure#1}(), {closure#2}() (+15 more)

### Community 42 - "Filament\Resources\Resource"
Cohesion: 0.04
Nodes (21): PointPaymentPrice, {closure#1}(), {closure#2}(), {closure#3}(), PointPackResource, {closure#3}(), {closure#6}(), {closure#7}() (+13 more)

### Community 43 - "Game Account Ban Management"
Cohesion: 0.06
Nodes (4): GameBanHistoryRecord, GameBanRecord, {closure#1}(), GameAccountBansTest

### Community 44 - "Illuminate\Support\Facades\Schema"
Cohesion: 0.03
Nodes (25): {closure#1}(), {closure#1}(), {closure#1}(), {closure#1}(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#3}() (+17 more)

### Community 45 - "Illuminate\Contracts\Queue\ShouldQueue"
Cohesion: 0.05
Nodes (18): {closure#1}(), DeliverGuildInvitationMail, {closure#1}(), DeliverHouseOutbidMail, {closure#1}(), NotifyGuildHouseSaleApprovers, HouseOutbidNotification, SendCharacterDeletionNotification (+10 more)

### Community 46 - ".route"
Cohesion: 0.05
Nodes (5): DownloadsTest, PublicBackUrlTest, PublicPasswordManagementTest, PublicStaticPageTest, AccountSupportTicketTest

### Community 47 - "Game Account Integration"
Cohesion: 0.03
Nodes (66): Admin Panel and ACL — Account Reconstructions, Admin Session Isolation TODO, Account Activity File Log, Account/Auth Model Foundation — Authenticated Email Change, Deferred Database Secret Protection, Account/Auth Model Foundation — Email Verification, Account/Auth Model Foundation, Account/Auth Model Foundation — Game-Account Boundary (+58 more)

### Community 48 - "ApplicationSettingsTest.php"
Cohesion: 0.04
Nodes (17): SeoPageCatalog, SeoPageSource, Manual, System, {closure#4}(), AdminUserSeeder, AgreementVersionDemoSeeder, DatabaseSeeder (+9 more)

### Community 49 - "Filament\Resources\Pages\ListRecords"
Cohesion: 0.04
Nodes (24): ListAdminRoles, ListAdminUsers, ListAgreementVersions, ListAnnouncements, ListCmsPages, ListDownloads, ListGameAccountReconstructions, GameBanOperationResource (+16 more)

### Community 50 - "Recovery Key Security Reports"
Cohesion: 0.05
Nodes (18): ActivatePendingPublicUserRecoveryKeyChanges, {closure#1}(), {closure#1}(), GeneratedRecoveryKeyData, RecoveryKeyLookupCandidateData, PublicRecoveryKeyChangeActivatedNotification, PublicRecoveryKeyChangeCancelledNotification, PublicRecoveryKeyChangeRequestedNotification (+10 more)

### Community 51 - "Illuminate\Console\Command"
Cohesion: 0.04
Nodes (26): CleanupCharacterImages, ReadHouseAuctionPricing, CleanupContentMediaCommand, GenerateSitemapCommand, PublishDueContentCommand, ImportGameAccountsCommand, LinkExistingGameAccountCommand, SendGameAccountReconstructionLinksCommand (+18 more)

### Community 52 - "Repeated control styles"
Cohesion: 0.04
Nodes (27): cancelDissolution, cancelPending, clearOpponent, closeSaleAction, Repeated control styles, Public Livewire, livewire.public.game-house.house-auction-panel, open (+19 more)

### Community 53 - "Illuminate\Http\Request"
Cohesion: 0.07
Nodes (19): ShopCurrencyLabel, Controller, AdminActivationController, PublicAccountAgreementAcceptController, PublicCharacterRenameController, PublicRecoveryKeyChangeReportController, PublicLogoutController, PublicPasswordForgotSubmitController (+11 more)

### Community 54 - "SettingDefinition"
Cohesion: 0.08
Nodes (10): PrepareDeploymentEnvironment, SettingDefinition, SettingsOverrideValues, PrepareDeploymentSettingsCommand, ApplicationSettingsForm, {closure#3}(), {closure#4}(), PublicThemeSettingsField (+2 more)

### Community 56 - "SupportTicket"
Cohesion: 0.06
Nodes (17): SendPublicUserSuspendedNotice, CancelPublicUserEmailChange, EmailChangeTokenInvalidException, ChangeSupportTicketStatus, SupportGuestThreadAccessLinkData, InvalidSupportGuestThreadAccessException, {closure#1}(), SupportGuestThreadAccessManager (+9 more)

### Community 57 - ".count"
Cohesion: 0.05
Nodes (15): GameCharacterData, GameCharacterSkillData, GameCharacterSkillValidator, GameSyncBatchValidator, {closure#1}(), {closure#2}(), {closure#1}(), GameDriverContractTestCase (+7 more)

### Community 58 - "Symfony\Component\HttpFoundation\Response"
Cohesion: 0.07
Nodes (16): CharacterImageAccess, CharacterImageConfiguration, CharacterImageResponses, ReadCharacterImages, GuildAvatarResponses, AdminCharacterImageController, AdminGuildAvatarController, PublicAccountCharacterImageController (+8 more)

### Community 59 - "LAAC Account Maker — Features"
Cohesion: 0.04
Nodes (63): AdminPermissionSeeder, Admin Role And Permission Management, Admin Panel and ACL — System Status Page, Game Account Bans — Setup, Character Creation and Public Visibility — Configuration diagnostics, Character Creation and Public Visibility, Character Creation and Public Visibility — Runtime and recovery, Character Creation and Public Visibility — Setup (+55 more)

### Community 60 - "Illuminate\Database\Connection"
Cohesion: 0.06
Nodes (13): GuildCreationData, TfsGuildAuthorityInterface, TfsGuildCreatorInterface, NekiroGuildAuthority, {closure#1}(), NekiroGuildCreator, {closure#1}(), NekiroGuildLifecycleReader (+5 more)

### Community 61 - "GameHouseResource.php"
Cohesion: 0.04
Nodes (28): HouseRentLabels, {closure#1}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#15}(), {closure#16}(), {closure#17}() (+20 more)

### Community 62 - "Houses"
Cohesion: 0.04
Nodes (63): Deployment Notes — Houses deployment, Database disconnects and transaction safeguards, Example: bidding on a house, Durable engine operations and bank escrow, Durable engine operations and bank escrow — Live acceptance checklist, Durable engine operations and bank escrow — Lua API, Durable engine operations and bank escrow — Persistence and recovery, Scope and trust boundary (+55 more)

### Community 63 - ".unlink"
Cohesion: 0.06
Nodes (9): GameVocationCatalogInterface, GameVocationData, {closure#2}(), {closure#1}(), NekiroTfsPublicVocationPolicy, TfsVocationCatalog, TfsVocationDefinition, AccountActivityLoggingTest (+1 more)

### Community 64 - "ShopPoints"
Cohesion: 0.05
Nodes (16): PointCheckoutQuote, PointPackOffer, {closure#2}(), PointPaymentGateway, {closure#1}(), PointPaymentGateways, {closure#1}(), PointPaymentJournal (+8 more)

### Community 65 - "Spacing"
Cohesion: 0.11
Nodes (24): accept, cancel, cancelEditing, Accessibility, Borders, radii, focus and elevation, Component classes and runtime hooks, Control and container sizing, Blade class inventory (+16 more)

### Community 66 - "LoginForm"
Cohesion: 0.07
Nodes (10): EndGuardSession, GuardSessionKeys, LogoutCurrentPublicUserSession, RetainCurrentGuardSession, RotateSessionIdentity, AccountGameBanData, ReadAccountGameBan, AdminLogoutController (+2 more)

### Community 67 - ".assert"
Cohesion: 0.05
Nodes (17): AssertHouseAuctionReceipt, EditAnnouncement, EditContentCategory, {closure#1}(), EditNavigationItem, EditSeoPage, {closure#10}(), {closure#13}() (+9 more)

### Community 68 - "Guild leadership, succession and dissolution"
Cohesion: 0.05
Nodes (56): Deployment Notes — Guild deployment, Functional Testing Scenarios — Ban notification delivery, Character creation configuration diagnostics, Functional Testing Scenarios — Email delivery, Functional Testing Scenarios, Functional Testing Scenarios — Game Account Bans, Functional Testing Scenarios — Guild activity notifications, Functional Testing Scenarios — Guild invitation emails (+48 more)

### Community 69 - "Public Two Factor Authentication"
Cohesion: 0.08
Nodes (8): {closure#1}(), PendingPublicTwoFactorChallenge, PendingPublicTwoFactorEnrollment, {closure#1}(), PublicTwoFactorAuthenticator, PublicTwoFactorConfiguration, {closure#1}(), PublicTwoFactorManager

### Community 70 - "GuildWarAgreementResource.php"
Cohesion: 0.04
Nodes (16): {closure#1}(), {closure#2}(), {closure#3}(), {closure#6}(), GameGuildWarResource, ViewGameGuildWar, {closure#10}(), {closure#11}() (+8 more)

### Community 71 - "NavigationItemResource"
Cohesion: 0.05
Nodes (11): {closure#19}(), NavigationItemResource, {closure#1}(), PreviewNavigation, {closure#3}(), {closure#4}(), NavigationSectionResource, {closure#1}() (+3 more)

### Community 72 - "DatabaseSnapshotManager"
Cohesion: 0.06
Nodes (9): DatabaseSnapshotConnection, DatabaseSnapshotManager, DatabaseSnapshotProcessRunnerInterface, ManageDatabaseSnapshotsCommand, {closure#2}(), MariaDbSnapshotProcessRunner, DatabaseSnapshotCommandTest, FakeDatabaseSnapshotProcessRunner (+1 more)

### Community 73 - "Application settings"
Cohesion: 0.04
Nodes (54): Project instructions — Application runtime, Project instructions — Application settings, Project instructions — Architecture rules, Project instructions — Code quality, Admin tab, section and field naming convention, Project instructions — Documentation structure, Project instructions, Local TFS reference sources (+46 more)

### Community 74 - "ResolveActiveGameDriver"
Cohesion: 0.07
Nodes (18): {closure#1}(), SynchronizeAccountCharacters, GameSyncCheckpointRepository, GameSyncLock, GameSyncOperationsLogger, GameSyncRunRecorder, ResolveActiveGameDriver, {closure#1}() (+10 more)

### Community 75 - "HTTP Request Trust Bootstrap"
Cohesion: 0.05
Nodes (14): PublicPostNotFoundException, {closure#1}(), HttpRequestTrustConfiguration, ShowGameAccountsStatusCommand, ShowGameSyncStatusCommand, TrustConfiguredProxies, {closure#1}(), {closure#10}() (+6 more)

### Community 76 - "SupportConfiguration"
Cohesion: 0.07
Nodes (6): ApplySupportAttachmentRetention, {closure#2}(), AutoCloseResolvedSupportTickets, SupportConfiguration, SupportOperationsLogger, ApplySupportAttachmentRetentionCommand

### Community 77 - "ContentType"
Cohesion: 0.08
Nodes (11): ContentType, Changelog, News, Page, {closure#1}(), {closure#2}(), {closure#6}(), ContentEntryFactory (+3 more)

### Community 78 - "PublicPhoneNumberNormalizer"
Cohesion: 0.06
Nodes (9): RegisterPublicUserData, NormalizedPublicPhoneNumberData, PublicPhoneValidationPolicyData, PublicPhoneCatalog, PublicPhoneConfiguration, PublicPhoneNumberNormalizer, PossiblePublicPhoneNumber, UniquePointPackCountries (+1 more)

### Community 79 - "Human Challenge Request Validation"
Cohesion: 0.06
Nodes (25): PublicAuthRateLimitExceededException, GameAccountReconstructionRateLimiter, HumanChallengeVerificationData, VerifyHumanChallenge, HumanChallengeProvider, Captcha, Disabled, Turnstile (+17 more)

### Community 80 - "PointPaymentsTest.php"
Cohesion: 0.06
Nodes (15): PointPaymentReversal, PointPaymentSnapshot, {closure#3}(), GatewayDisputeStatus, Lost, Open, Won, GatewayPaymentStatus (+7 more)

### Community 81 - "RecoveryKeyCredentialVerifier"
Cohesion: 0.07
Nodes (12): RecoveryKeyCandidateLocator, RecoveryKeyCredentialVerifier, RecoveryKeyFormat, RecoveryKeyLookupOperationsLogger, CancelPublicTwoFactorReset, {closure#1}(), RequestPublicTwoFactorReset, PublicTwoFactorResetStatus (+4 more)

### Community 82 - "ViewPublicUser.php"
Cohesion: 0.06
Nodes (18): {closure#1}(), ModeratePublicUserStatus, PublicUserModerationGuard, PublicUserGameAccessSynchronizer, ViewAdminPermission, ViewAdminRole, {closure#2}(), ViewAdminUser (+10 more)

### Community 83 - "ContentCategory"
Cohesion: 0.07
Nodes (8): {closure#1}(), ContentCategoryEditor, {closure#14}(), {closure#15}(), {closure#1}(), ContentCategory, ContentCategoryFactory, ContentDemoSeeder

### Community 84 - "PublicCharacterEligibility"
Cohesion: 0.09
Nodes (13): PublicCharacterData, PublicGameWorldData, PublicCharacterEligibility, PublicCharacterNameNormalizer, PublicDeathKillerNames, PublicGameWorldRegistry, PublicOnlineCharacterQuery, ReadPublicCharacterDeaths (+5 more)

### Community 85 - "Closure"
Cohesion: 0.08
Nodes (6): SettingsConstraints, SettingsOptionConstraints, SettingsOptions, AuthenticateAdminSession, AuthenticatePublicSession, EndsOnlyTheCurrentGuardSession

### Community 86 - "SettingsEditor"
Cohesion: 0.10
Nodes (7): SettingsChangeSet, SettingsCsv, SettingsEditor, ApplicationSettings, {closure#2}(), {closure#3}(), {closure#5}()

### Community 87 - "ContentEntry"
Cohesion: 0.07
Nodes (13): CmsPageEditor, {closure#10}(), {closure#14}(), {closure#15}(), {closure#16}(), {closure#5}(), {closure#6}(), {closure#7}() (+5 more)

### Community 88 - "SettingValue"
Cohesion: 0.07
Nodes (13): MaxUploadSize, {closure#1}(), {closure#2}(), SettingDuration, SettingNetworkValue, {closure#1}(), {closure#2}(), {closure#3}() (+5 more)

### Community 89 - "CharacterDeletionTest"
Cohesion: 0.08
Nodes (6): {closure#1}(), DeliverCharacterDeletionNotification, CharacterDeletionNotification, GameCharacterDeletion, CharacterDeletionTest, {closure#3}()

### Community 90 - "SupportTicketStatus"
Cohesion: 0.05
Nodes (22): {closure#1}(), {closure#2}(), SupportTicketLabels, SupportTicketCategoryKey, AccountAccess, EmailChangeSecurity, EmailVerification, General (+14 more)

### Community 91 - "Password Change Token Confirmation"
Cohesion: 0.08
Nodes (11): {closure#1}(), ConfirmPublicUserPasswordChange, {closure#1}(), CreatePasswordChangeToken, CurrentPasswordInvalidException, PasswordTokenExpiredException, PasswordTokenInvalidException, RequestPublicUserPasswordChange (+3 more)

### Community 92 - "Content Entry Editing"
Cohesion: 0.09
Nodes (13): {closure#1}(), ContentEntryEditor, ContentEditorScope, Pages, Posts, ContentPublicationPolicy, ContentStatus, Draft (+5 more)

### Community 93 - "010_guild_wars.sql"
Cohesion: 0.06
Nodes (20): 1. Prepare and install the SQL, laac_bridge_account_executions, laac_bridge_guild_executions, laac_bridge_guild_notifications, laac_bridge_ban_guild_refresh, laac_bridge_war_ack_v1(), laac_bridge_war_commands, laac_bridge_war_death_v1() (+12 more)

### Community 94 - "Theme System"
Cohesion: 0.05
Nodes (33): Blue maritime header and horizontal navigation, Harbor portal homepage, News and right-hand account panel, Dark shield masthead, Main portal homepage, News feed between navigation and account sidebars, 10.7 — Theme Design Tokens & Reusable UI (implemented), Actions and links (+25 more)

### Community 95 - ".create"
Cohesion: 0.11
Nodes (16): Custom OTS extensions, TfsCharacterCreationValidatorInterface, TfsCharacterCreatorInterface, TfsCharacterSchemaProfileInterface, TfsCharacterSkillProfileInterface, TfsGuildLifecycleReaderInterface, TfsGuildRecruitmentEligibilityInterface, TfsPublicVocationPolicyInterface (+8 more)

### Community 96 - "Next milestones — agreed order"
Cohesion: 0.05
Nodes (45): Content System — Admin Editor, Public Changelog visibility and SEO, Content System — CMS Pages, Content System — Data Model, Content System — Demo Content, Content System, Sidebar album selection and automatic image rotation, Content System — Locale Resolution (+37 more)

### Community 97 - "PublicLocalizationViewData"
Cohesion: 0.10
Nodes (8): PublicPostDetailData, PublicPostReaderInterface, ShowPublicPost, DownloadsPage, PublicCharacterPresentation, PublicLocalizationViewData, PublicCmsPageController, PublicNewsShowController

### Community 98 - "Admin User Resource Forms"
Cohesion: 0.07
Nodes (12): AdminUserResource, {closure#1}(), {closure#1}(), {closure#3}(), {closure#3}(), {closure#1}(), {closure#2}(), GuildOperationColumns (+4 more)

### Community 99 - "GuildCatalogTest.php"
Cohesion: 0.06
Nodes (6): EditGameGuild, ViewGameGuild, GameBridgeMetricsHistoryTest, GuildRuntimeRefreshTest, __construct(), FakeGameBridgeTransport

### Community 100 - "ImportExistingGameAccounts"
Cohesion: 0.09
Nodes (15): GameAccountImportLock, {closure#2}(), {closure#3}(), ImportExistingGameAccounts, GameAccountBulkReaderInterface, GameAccountImportRecordData, GameAccountBulkReaderInterface and GameAccountMigrationLookupInterface, Contract Tests (+7 more)

### Community 101 - "NekiroTfsGameDriver"
Cohesion: 0.06
Nodes (6): GameCharacterCreationDiagnosticsInterface, GameCharacterLifecycleInterface, CharacterCreationDiagnosticData, NekiroTfsDeathSnapshotReader, NekiroTfsGameDriver, NekiroDeathsMariaDbTest

### Community 102 - "CharacterDeletionTarget"
Cohesion: 0.10
Nodes (15): GameCharacterDeletionInterface, CharacterDeletionTarget, CharacterDeletionAction, Cancel, Mark, Purge, CharacterDeletionBlockedException, CharacterDeletionRejectedException (+7 more)

### Community 103 - "FakeGuildDriver"
Cohesion: 0.07
Nodes (6): GameGuildSnapshotData, GuildSnapshotValidator, GuildAvatarsTest, GuildSynchronizationTest, {closure#3}(), FakeGuildDriver

### Community 104 - "EditContentImageAction.php"
Cohesion: 0.07
Nodes (11): {closure#5}(), {closure#2}(), {closure#1}(), {closure#2}(), DownloadsPlacementTools, MediaRichEditor, {closure#1}(), RichEditorResolver (+3 more)

### Community 105 - "run.py"
Cohesion: 0.11
Nodes (24): analyze(), capture(), capture_literals(), line(), class_inventory(), code(), expression_end(), family() (+16 more)

### Community 106 - "ContentOperationsLogger"
Cohesion: 0.08
Nodes (6): ContentOperationsLogger, ContentPublicationConfiguration, DeleteOrphanedContentMedia, ManagedMediaReferenceCatalog, PublishDueContent, PurgeDeletedMediaAssets

### Community 107 - "Carbon\CarbonImmutable"
Cohesion: 0.08
Nodes (15): ContentEntryPublished, {closure#1}(), OwnedGameCharacterData, PublicCharacterHighscoreEntryData, PublicOnlineCharacterData, PublicOnlineSnapshotData, {closure#2}(), {closure#3}() (+7 more)

### Community 108 - "HighscoreCategoryData"
Cohesion: 0.07
Nodes (11): HighscoreCategoryData, NekiroTfsCharacterSkillProfile, TfsColumnSkillProfile, TfsCompositeSkillProfile, TfsGameDriverServiceProvider, {closure#1}(), TfsHighscoreCatalog, TfsProfileRegistry (+3 more)

### Community 109 - "SettingsSnapshot"
Cohesion: 0.08
Nodes (10): SettingsSnapshot, SettingsConfigRepository, AppServiceProvider, GameDriverServiceProvider, {closure#1}(), {closure#2}(), {closure#4}(), SettingsServiceProvider (+2 more)

### Community 110 - "Account Reconstruction Completion Tests"
Cohesion: 0.10
Nodes (11): GameAccountOperationStatus, Completed, Failed, GameCommitted, Prepared, ReconciliationRequired, RequiresUserAction, {closure#1}() (+3 more)

### Community 111 - "Engine.escapeString"
Cohesion: 0.18
Nodes (37): Bridge.logError(), Bridge.logInfo(), Bridge.query(), Bridge.run(), Bridge.tick(), logMessage(), readPendingCommands(), Bridge.selectCommands() (+29 more)

### Community 112 - "TfsGameDriver"
Cohesion: 0.08
Nodes (9): {closure#3}(), TfsAccountSchemaProfile, Nekiro1586, Tfs04, Tfs142, Tfs16, {closure#2}(), TfsGameDriver (+1 more)

### Community 113 - "GameBanIdentity"
Cohesion: 0.08
Nodes (7): {closure#1}(), GameBanIdentity, {closure#4}(), {closure#1}(), {closure#1}(), FakeGameBanDriver, GameBanRecordTest

### Community 114 - "CharacterDeletionConfiguration"
Cohesion: 0.09
Nodes (8): CharacterDeletionAccess, CharacterDeletionConfiguration, {closure#2}(), ProcessCharacterDeletion, {closure#1}(), RequestCharacterDeletion, ProcessCharacterDeletionsCommand, DeleteCharacterForm

### Community 115 - "SynchronizeGameDeathSnapshot"
Cohesion: 0.10
Nodes (8): {closure#1}(), {closure#3}(), GameDeathSnapshotReaderInterface, GameDeathsConfiguration, GameDeathSnapshotConsumer, SynchronizeGameDeathSnapshot, SynchronizeGameDeathsCommand, DatabaseGameDeathProjectionWriter

### Community 116 - "SystemStatus.php"
Cohesion: 0.09
Nodes (10): ReadCharacterCreationConfiguration, CharacterCreationStatusSection, {closure#1}(), {closure#2}(), ItemShopStatusSection, {closure#1}(), {closure#2}(), {closure#3}() (+2 more)

### Community 117 - "PublicAccountFieldRules"
Cohesion: 0.10
Nodes (8): PublicUserProfileUpdateData, UpdatePublicUserProfile, PublicUserProfileUpdateValidator, PublicNicknameNormalizer, PublicAccountFieldRules, {closure#1}(), PublicUserRegistrationValidator, ProfileForm

### Community 118 - "Localized Public Navigation"
Cohesion: 0.10
Nodes (13): {closure#2}(), {closure#1}(), {closure#3}(), {closure#4}(), NavigationItemEditor, {closure#3}(), {closure#4}(), {closure#6}() (+5 more)

### Community 119 - "ActivatePendingGameAccountCredentials"
Cohesion: 0.09
Nodes (7): PublicEmailVerificationResult, PendingLoginAgreementSession, VerifyEmailAndActivateGameAccount, ActivatePendingGameAccountCredentials, PendingGameAccountActivationForm, LoginForm, public_route_path()

### Community 120 - "SeoPage"
Cohesion: 0.08
Nodes (15): {closure#1}(), {closure#2}(), ManualSeoPageEditor, {closure#1}(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#3}() (+7 more)

### Community 121 - "Recovery Key Rotation Forms"
Cohesion: 0.09
Nodes (5): GenerateInitialPublicUserRecoveryKey, RecoveryKeyGenerator, RequestPublicUserRecoveryKeyChange, SecurityRecoveryKeyForm, RecoveryKeyFormatTest

### Community 122 - "Palette and gradients"
Cohesion: 0.08
Nodes (15): cancelTwoFactor, Media and native controls, Palette and gradients, Data, feedback and overlays, Public component, Styling contract, gotoPage, livewire.public.game-guild.war-action-dialog (+7 more)

### Community 123 - "AgreementVersion"
Cohesion: 0.09
Nodes (19): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), AgreementVersionEditor, {closure#1}(), {closure#1}() (+11 more)

### Community 124 - "RequiredAgreementResolver"
Cohesion: 0.12
Nodes (3): AcceptRequiredAgreements, RequiredAgreementResolver, AgreementAcceptanceForm

### Community 125 - "Character Templates And Equipment"
Cohesion: 0.11
Nodes (6): TfsCharacterCreationProfileInterface, TfsCharacterCreationValidator, {closure#1}(), TfsCharacterCreator, TfsCharacterTemplates, TfsStarterEquipment

### Community 127 - "Atomic XML Sitemap Generation"
Cohesion: 0.10
Nodes (6): SitemapGenerationResultData, {closure#1}(), GenerateSitemap, SitemapConfiguration, SitemapXmlRenderer, PublicRobotsController

### Community 128 - "CharacterNameConfiguration"
Cohesion: 0.10
Nodes (7): CharacterCreationAccess, CharacterNameConfiguration, {closure#1}(), GameCharacterCreatorInterface, CreateCharacterForm, Character Creation and Public Visibility — Extension and tests, CharacterNameConfigurationTest

### Community 129 - "StripeOperationsLogger"
Cohesion: 0.11
Nodes (6): {closure#1}(), ProcessStripePaymentEvent, ReceiveStripePaymentEvent, {closure#1}(), StripeOperationsLogger, ShopPointPaymentEvent

### Community 131 - "Content/README.md"
Cohesion: 0.09
Nodes (15): MediaAssetUsageData, MediaAssetUsageCatalog, MediaAssetUsageSource, GenerateSitemap and SitemapXmlRenderer atomic publication, MediaAlbumEditor storage-neutral album membership writes, MediaAssetPickerCatalog bounded thumbnail-only asset selection, MediaAssetUsageCatalog extensible deletion-protection boundary, PublishDueContent bounded idempotent normalization (+7 more)

### Community 132 - "MediaAssetUrlGenerator"
Cohesion: 0.11
Nodes (6): {closure#1}(), {closure#3}(), {closure#6}(), MediaAlbumEditor, MediaAssetUrlGenerator, MediaAlbumAssetManager

### Community 133 - "ShopOrder"
Cohesion: 0.09
Nodes (13): {closure#1}(), {closure#2}(), FinalizeShopDelivery, ShopOrderStatus, ShopOrderState, Delivered, Failed, Pending (+5 more)

### Community 134 - "StripePaymentConfiguration"
Cohesion: 0.10
Nodes (11): StripeCheckoutReadProbe, StripePaymentConfiguration, TestStripeConnection, StripeConnectionStatus, ApiUnavailable, InvalidApiKey, Ready, WebhookSecretMissing (+3 more)

### Community 136 - "SupportTicketResource"
Cohesion: 0.09
Nodes (6): {closure#1}(), {closure#12}(), {closure#16}(), {closure#3}(), {closure#9}(), SupportTicketResource

### Community 137 - "Reading the game bridge measurements — an operator's guide"
Cohesion: 0.07
Nodes (35): Bridge metrics history and charts, Functional Testing Scenarios — Game bridge, TFS bridge round-trip diagnostic, Workload protection and measurements, Acceptance, Defaults and limits, Diagnostics, Game bridge workload protection (+27 more)

### Community 139 - "Ban Notification Delivery Tests"
Cohesion: 0.16
Nodes (7): GameBanAction, Impose, Lift, Shorten, SendGameBanNotification, {closure#2}(), GameBanNotificationsTest

### Community 140 - "GameBanResource.php"
Cohesion: 0.08
Nodes (12): {closure#1}(), {closure#2}(), {closure#3}(), {closure#1}(), {closure#4}(), {closure#2}(), {closure#5}(), {closure#6}() (+4 more)

### Community 141 - "Nekiro Source SQL Schema"
Cohesion: 0.11
Nodes (33): `account_ban_history`, `account_bans`, `account_storage`, `account_viplist`, `accounts`, `coinbase_payments`, `guild_invites`, `guild_membership` (+25 more)

### Community 143 - "MediaAlbum"
Cohesion: 0.12
Nodes (6): {closure#2}(), GalleryPublication, GalleryAlbumActions, EditMediaAlbum, MediaAlbum, PublicGalleryTest

### Community 144 - "Game Account Reconstruction Classification"
Cohesion: 0.10
Nodes (13): ClassifyGameAccountReconstructions, {closure#1}(), GameAccountClassificationResult, ReconstructionEligibility, PublicNicknameFormatPolicy, GameAccountReconstructionConflict, AlreadyLinked, DuplicateEmail (+5 more)

### Community 145 - "GameAccountBatchData"
Cohesion: 0.15
Nodes (6): GameAccountBatchValidator, GameAccountBatchData, GameAccountCursorData, GameAccountBatchValidatorTest, GameAccountCursorDataTest, readGameAccountBulkBatch()

### Community 146 - "TFS Nekiro Profile Implementation"
Cohesion: 0.10
Nodes (21): PublicCharacterDeathData, PublicDeathCause, Environment, Monster, Player, Unknown, {closure#1}(), {closure#2}() (+13 more)

### Community 147 - "GameAccountReconstructionStatus"
Cohesion: 0.11
Nodes (13): {closure#1}(), GameAccountReconstructionStatus, Completed, Completing, Conflict, Excluded, Expired, Imported (+5 more)

### Community 148 - "DownloadResource"
Cohesion: 0.11
Nodes (15): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), DeleteDownloadResourceAction, DownloadResourceResource, {closure#1}() (+7 more)

### Community 150 - "UserAgreementPreferenceReader"
Cohesion: 0.11
Nodes (6): AgreementPreferenceItemData, {closure#1}(), UpdateOptionalAgreementPreference, {closure#1}(), UserAgreementPreferenceReader, AgreementPreferenceForm

### Community 151 - "DownloadConfiguration"
Cohesion: 0.12
Nodes (4): DownloadConfiguration, ReleaseCatalog, ReleaseTransfer, DownloadReleaseController

### Community 152 - "Public Character Search Configuration"
Cohesion: 0.14
Nodes (4): CharacterSearchThrottledException, PublicCharacterConfiguration, PublicCharacterSearchRateLimiter, CharacterSearch

### Community 153 - "GameDatabaseFailureCategory"
Cohesion: 0.10
Nodes (9): TestGameDatabaseConnection, TestGameDatabaseConnectionCommand, GameDatabaseConnectionProbeInterface, GameDatabaseTunnelProbeInterface, GameDatabaseProbeResult, SshForwardedDatabaseProbe, FixedGameDatabaseConnectionProbe, FixedGameDatabaseTunnelProbe (+1 more)

### Community 155 - "ContentMediaConfiguration"
Cohesion: 0.14
Nodes (4): ContentMediaConfiguration, MediaImageProcessor, StoreMediaAsset, MediaLibraryReferenceSource

### Community 156 - "Bridge Database Transport Contracts"
Cohesion: 0.11
Nodes (5): GameBridgeMetricsInterface, GameBridgeTransportInterface, GameBridgeCommandData, DatabaseBridgeTransport, bridgeTransport()

### Community 157 - "Support Attachment Preview"
Cohesion: 0.11
Nodes (7): SupportAttachmentPreviewResponseFactory, {closure#13}(), AdminSupportTicketAttachmentPreviewController, PublicAccountSupportAttachmentPreviewController, SupportTicketAttachment, SupportTicketAttachmentFactory, {closure#1}()

### Community 158 - "Guild war agreements"
Cohesion: 0.09
Nodes (31): Guild war agreements and runtime, Functional Testing Scenarios — Recorded war listing, Guild war death hook installation and capability registration, Death hook execution and failure boundaries, Execution and failure boundaries, Guild war death hook, Functional verification, Requirements and installation (+23 more)

### Community 162 - "ShopCatalog"
Cohesion: 0.15
Nodes (5): CheckoutShopOrder, ShopAvailability, ShopCatalog, ShopPurchaseAccess, ShopIndex

### Community 163 - "ShopPointPayment"
Cohesion: 0.11
Nodes (15): {closure#1}(), {closure#2}(), {closure#1}(), {closure#1}(), {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}() (+7 more)

### Community 164 - "Content Security Policy Headers"
Cohesion: 0.16
Nodes (3): ContentSecurityPolicyBuilder, ContentSecurityPolicyConfiguration, AddContentSecurityPolicy

### Community 165 - "ShopCatalogActions.php"
Cohesion: 0.09
Nodes (10): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), GuildAvatarActions, {closure#1}(), {closure#2}(), {closure#3}() (+2 more)

### Community 166 - "engine.lua"
Cohesion: 0.10
Nodes (26): Bridge.register(), Engine.bindWarDeathHandler(), Engine.executeOperation(), Engine.getOperationResult(), Engine.getPlayerName(), Engine.getTownTemplePosition(), Engine.isDurableOperationAvailable(), Engine.isGuildHousePremiumRepossessionAvailable() (+18 more)

### Community 167 - "lua.cpp"
Cohesion: 0.13
Nodes (21): execute(), getResult(), lua_gettop(), lua_newtable(), lua_next(), lua_pop(), lua_pushlstring(), lua_pushnil() (+13 more)

### Community 168 - "CreateEmailVerificationToken"
Cohesion: 0.11
Nodes (7): {closure#1}(), CreateEmailVerificationToken, EmailAlreadyVerifiedException, EmailVerificationTokenExpiredException, EmailVerificationTokenInvalidException, {closure#1}(), VerifyPublicUserEmail

### Community 169 - "ContentBodyFormat"
Cohesion: 0.12
Nodes (9): RequiredAgreementData, ContentBodyPreviewRenderer, ContentBodyRenderer, ContentBodyPreviewData, ContentBodyFormat, Html, PlainText, {closure#1}() (+1 more)

### Community 170 - "AppServiceProvider.php"
Cohesion: 0.10
Nodes (9): PublicSeoMetadataData, SystemSeoMetadataReaderInterface, InstalledPublicThemes, SetPublicThemePreview, EloquentSystemSeoMetadataReader, {closure#2}(), {closure#5}(), {closure#7}() (+1 more)

### Community 171 - "Symfony\Component\HttpFoundation\StreamedResponse"
Cohesion: 0.15
Nodes (5): GalleryCatalog, GalleryImageResponse, {closure#1}(), GalleryPreviewController, PublicGalleryController

### Community 172 - "Nekiro Account Ban Adapter"
Cohesion: 0.13
Nodes (7): {closure#5}(), NekiroAccountBans, {closure#1}(), {closure#2}(), {closure#3}(), {closure#5}(), NekiroAccountBansTest

### Community 173 - "PHPUnit\Framework\TestCase"
Cohesion: 0.09
Nodes (6): ExampleTest, GuildMemberPolicyTest, GuildRefreshArtifactsTest, GuildWarScoringTest, HouseOperationArtifactsTest, SupportTicketDomainRulesTest

### Community 174 - "Correlation Context And Logging"
Cohesion: 0.13
Nodes (6): HumanChallengeOperationsLogger, AssignCorrelationId, CorrelationContext, GET /correlation-header-test(), GET /correlation-invalid-header-test(), GET /correlation-test()

### Community 175 - "ContentEntryTranslation"
Cohesion: 0.11
Nodes (12): {closure#1}(), {closure#2}(), PublicPostCategoryData, PublicPostData, PublicPostLocalizationData, PublicPostSeoData, {closure#4}(), {closure#1}() (+4 more)

### Community 176 - "UploadRelease.php"
Cohesion: 0.14
Nodes (7): DeleteResourceFiles, ReleaseFiles, {closure#2}(), {closure#3}(), {closure#4}(), {closure#6}(), UploadRelease

### Community 177 - "SupportTicketMessage"
Cohesion: 0.12
Nodes (10): EditSupportTicketMessage, {closure#2}(), SupportMessageAuthorType, AdminUser, ExternalSecurityReporter, Guest, PublicUser, System (+2 more)

### Community 182 - "Recovery Key Lookup Secrets"
Cohesion: 0.13
Nodes (4): RecoveryKeyLookupDigestData, RecoveryKeyLookupConfiguration, {closure#1}(), GenerateRecoveryKeyLookupSecretCommand

### Community 183 - "Content Usage And Provider Composition"
Cohesion: 0.12
Nodes (8): ContentMediaReferenceExtractor, ManagedMediaReferenceSource, AgreementMediaReferenceSource, {closure#1}(), AgreementMediaUsageSource, {closure#1}(), ContentEntryMediaReferenceSource, ContentEntryMediaUsageSource

### Community 184 - "MediaAssetPickerCatalog"
Cohesion: 0.13
Nodes (4): MediaAssetPickerCatalog, SettingMediaValue, PublicThemeBranding, PublicThemeMediaUsageSource

### Community 185 - "PointPaymentResource"
Cohesion: 0.12
Nodes (4): ReadPointPaymentStatistics, PointPaymentActions, PointPaymentResource, PointPaymentsChart

### Community 187 - "Admin Panel and ACL"
Cohesion: 0.07
Nodes (27): Admin Panel and ACL — ACL Foundation, Admin Activity Events And Logs, Admin Panel and ACL — Admin Two-Factor Authentication, Admin Panel and ACL — Agreement Administration, Admin Panel and ACL — Authentication Boundary, Game Bridge Operations durable read-only command journal, Admin Panel and ACL — Character operation journal, Admin Panel and ACL — Character teleport (+19 more)

### Community 188 - "Functional Testing Scenarios — Game Account Integration"
Cohesion: 0.07
Nodes (27): Additional regressions discovered during the run, Functional Testing Scenarios — Frontend exception containment, GA-01. Configuration and diagnostics, Functional Testing Scenarios — GA-02. Synchronous registration, GA-03. Existing external account name, GA-04. Existing external email, GA-05. Unavailable SSH tunnel during registration, GA-06. Authenticated password change (+19 more)

### Community 189 - "Public User Permission Tests"
Cohesion: 0.14
Nodes (3): PublicUserSuspendedNotice, {closure#1}(), PublicUserResourceTest

### Community 190 - "DownloadRelease"
Cohesion: 0.18
Nodes (8): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), ManageReleases, DownloadRelease

### Community 191 - "Game Database Transport Tests"
Cohesion: 0.14
Nodes (11): GameDatabaseTestResult, {closure#1}(), {closure#2}(), RunAdminGameDatabaseDiagnostic, GameDatabaseTestStatus, Failed, NotApplicable, Successful (+3 more)

### Community 193 - "Content Resource Permissions"
Cohesion: 0.14
Nodes (3): ContentEntryResource, {closure#1}(), ListContentEntries

### Community 194 - "2. Install the Lua files"
Cohesion: 0.13
Nodes (8): Bridge.captureBannedGuilds(), 2. Install the Lua files, Five-minute diagnostic console cadence, Independent sixty-second metric publication, Register the TFS GlobalEvent, Two-second LaacBridge GlobalEvent, Workload settings, Lua installation for TFS 1.5 downgrade by Nekiro (8.60)

### Community 196 - "AdminPanelAccessTest.php"
Cohesion: 0.11
Nodes (9): RunAdminSmtpDiagnostic, {closure#1}(), {closure#2}(), {closure#3}(), TestPostfixEmailSendingAction, {closure#1}(), {closure#3}(), {closure#1}() (+1 more)

### Community 197 - "PointPaymentState"
Cohesion: 0.16
Nodes (11): {closure#1}(), {closure#2}(), SettlePointPayment, PointPaymentPresentation, PointPaymentState, Credited, Disputed, Expired (+3 more)

### Community 198 - "2026_07_03_000005_extend_users_for_account_auth_foundation.php"
Cohesion: 0.09
Nodes (22): addMissingUserColumn(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#14}(), {closure#15}() (+14 more)

### Community 199 - "Localized Content Schema"
Cohesion: 0.10
Nodes (20): backfillCategoryTranslations(), backfillContentTranslations(), {closure#1}(), {closure#10}(), {closure#11}(), {closure#12}(), {closure#13}(), {closure#2}() (+12 more)

### Community 200 - "Public Character Highscores"
Cohesion: 0.09
Nodes (24): GA-18. Public character highscores, Categories and operator configuration, Public Character Highscores, Native database regression, SkillHighscoresMariaDbTest exact-order and cap regression, Synchronization and publication, Values, visibility, sorting, and pagination, 10.2.4.1 — Skill Highscores (+16 more)

### Community 201 - "GameAccountBanOperation"
Cohesion: 0.12
Nodes (6): FindGameBanImposition, {closure#1}(), ManageGameAccountBan, GameBanPendingException, GameBanTransitionPolicy, GameAccountBanOperation

### Community 202 - "StripePaymentGateway"
Cohesion: 0.12
Nodes (4): PaymentGatewayException, StripeCheckoutApi, StripePaymentGateway, StripePaymentJournal

### Community 203 - "Cloudflare Turnstile Verification"
Cohesion: 0.16
Nodes (4): HumanChallengeRejectedException, HumanChallengeUnavailableException, HumanChallengeConfiguration, CloudflareTurnstileVerifier

### Community 204 - "SettingsStore"
Cohesion: 0.17
Nodes (9): SettingsDefinitions, {closure#1}(), {closure#2}(), {closure#3}(), {closure#1}(), SyncSettingsDefaultsCommand, {closure#1}(), {closure#2}() (+1 more)

### Community 205 - "ReplyToSupportTicket"
Cohesion: 0.14
Nodes (6): ReplyToSupportTicketData, ReplyToSupportTicket, SupportValidationMessages, SupportReplyNotificationMode, SendEmail, SkipEmail

### Community 206 - "NekiroTfsCharacterSchemaProfile"
Cohesion: 0.11
Nodes (9): Functional Testing Scenarios — GA-19. Online snapshots, MariaDB snapshot capture regression, Temporary local online fixtures, TfsAccountVisibilityProfileInterface, NekiroTfsCharacterSchemaProfile, {closure#1}(), {closure#2}(), NekiroOnlineMariaDbTest (+1 more)

### Community 207 - "Milestone 11 LAAC Extensions"
Cohesion: 0.08
Nodes (21): Acceptance checks, Blade, CSS, JavaScript and other assets, Blade views and slots, Bootstrap and publication, CSS and static assets, Data and pending operations, Milestone 11 LAAC Extensions, Documentation and wiki examples (+13 more)

### Community 209 - "LoginPublicUser"
Cohesion: 0.13
Nodes (5): PublicLoginResult, PublicLoginFailedException, PublicLoginPendingVerificationException, PublicLoginSuspendedException, LoginPublicUser

### Community 210 - "DispatchShopOrders"
Cohesion: 0.13
Nodes (6): {closure#1}(), QueueGameDelivery, DispatchShopOrders, {closure#5}(), SendShopOrderMail, ProcessShopOrdersCommand

### Community 211 - "ReadGameAccountDashboard.php"
Cohesion: 0.13
Nodes (6): GameAccountDashboardData, {closure#1}(), {closure#5}(), {closure#6}(), ReadGameAccountDashboard, CharacterDeletionGuard

### Community 212 - "ListPublicCharacterHighscores"
Cohesion: 0.20
Nodes (4): ListPublicCharacterHighscores, ListPublicVocationGroups, PublicHighscoreConfiguration, CharacterHighscores

### Community 213 - "ShopDestination"
Cohesion: 0.17
Nodes (4): ShopDestination, {closure#1}(), ShopRecipients, ShopConfirmation

### Community 214 - "ShopProduct"
Cohesion: 0.14
Nodes (5): {closure#3}(), {closure#3}(), ShopImages, ShopProductMediaUsageSource, ShopProduct

### Community 215 - "ShopCatalogArchive"
Cohesion: 0.17
Nodes (5): ShopArchiveImages, {closure#1}(), {closure#2}(), {closure#4}(), ShopCatalogArchive

### Community 216 - "CreateSupportTicketData"
Cohesion: 0.15
Nodes (6): {closure#1}(), CreateSupportTicket, CreateSupportTicketData, StoredSupportAttachmentData, StoreSupportAttachments, SupportTicketCreationValidator

### Community 217 - "Navigation Audience Visibility"
Cohesion: 0.17
Nodes (5): NavigationAudience, Authenticated, Everyone, Guest, PublicNavigationTest

### Community 219 - "Pre-Production Security Validation"
Cohesion: 0.09
Nodes (21): 9.7.1 CSP Gates, 9.7 Request and Edge Trust Gates, 9.8.1 Public-User TOTP Gates, 9.8 Admin TOTP Gates, 9.9 Game Database Transport Gates, APP_KEY and authenticator recovery, APP_KEY backup and restore drill, Cloudflare/CDN/load-balancer topology (+13 more)

### Community 220 - "runtime.cpp"
Cohesion: 0.10
Nodes (12): DBResult, values, Game, players, State, players, receipts, reservations (+4 more)

### Community 221 - "002_house_ownership.sql"
Cohesion: 0.13
Nodes (20): `house_lists`, `houses`, `tile_store`, Optional financial schema for house auctions and player sales, engine_bank_reservations, engine_house_claims, engine_house_guild_owner, engine_house_owners (+12 more)

### Community 226 - "Media Image Processing"
Cohesion: 0.18
Nodes (3): ProcessedMediaImageData, ImageUploadPolicy, RasterImageCodec

### Community 227 - "Game Database Connection Tests"
Cohesion: 0.22
Nodes (3): GameDatabaseConnectionConfiguration, TestGameDatabaseSshTunnel, TestGameDatabaseSshTunnelCommand

### Community 228 - "SupersedeGuildRecruitment.php"
Cohesion: 0.15
Nodes (5): GuildRecruitmentClosureData, ExpireGuildRecruitment, {closure#2}(), SupersedeGuildRecruitment, ExpireGuildRecruitmentCommand

### Community 229 - "ShopProductType"
Cohesion: 0.15
Nodes (9): ManageShopProducts, ShopProductType, Addon, Bundle, Item, Mount, Outfit, Premium (+1 more)

### Community 232 - "handle"
Cohesion: 0.21
Nodes (20): Bridge.enforceAccountBans(), capture(), captureGuilds(), disconnect(), finish(), getExecution(), handle(), isSourceStateCurrent() (+12 more)

### Community 236 - "environment"
Cohesion: 0.11
Nodes (19): GAME_DB_HOST, GAME_DB_PORT, GAME_DB_SSH_CONNECT_TIMEOUT_TIME, GAME_DB_SSH_HOST, GAME_DB_SSH_KNOWN_HOSTS_FILE, GAME_DB_SSH_LOCAL_PORT, GAME_DB_SSH_PORT, GAME_DB_SSH_PRIVATE_KEY_FILE (+11 more)

### Community 240 - "GameAccountLinkSelector"
Cohesion: 0.14
Nodes (7): {closure#1}(), LinkExistingGameAccount, GameAccountMigrationLookupInterface, GameAccountLinkSelector, Email, Id, Nickname

### Community 241 - "GameCharacterTemplateData"
Cohesion: 0.14
Nodes (5): GameCharacterTemplateData, Character Creation and Public Visibility — Database, Character Creation and Public Visibility — JSON, Character Creation and Public Visibility — Template sources, GameCharacterTemplateDataTest

### Community 242 - "Browser CSP Report Parsing"
Cohesion: 0.18
Nodes (3): CspReportedOriginSanitizer, CspViolationReportParser, CspViolationReportParserTest

### Community 243 - "Administrative Resource Listings"
Cohesion: 0.16
Nodes (3): ContentCategoryResource, {closure#1}(), ListContentCategories

### Community 244 - "Frontend Build Dependencies"
Cohesion: 0.14
Nodes (17): Theme loading and runtime dependencies, devDependencies, concurrently@^9.0.1, @fontsource-variable/source-sans-3@^5.3.1, laravel-vite-plugin@^3.1, tailwindcss@^4.0.0, @tailwindcss/vite@^4.0.0, vite@^8.0.0 (+9 more)

### Community 246 - "Guild Runtime Lua Tests"
Cohesion: 0.12
Nodes (4): acknowledged(), load(), reset(), transfer()

### Community 247 - "ContentHtmlPolicy"
Cohesion: 0.16
Nodes (4): ContentHtmlPolicy, AllowedContentHtml, Content System — Body Formats, Content System — HTML Source Policy

### Community 248 - "DownloadApiTokens"
Cohesion: 0.16
Nodes (4): DownloadApiTokens, DownloadApiTokenController, StripePointPaymentWebhookController, AuthenticateDownloadApi

### Community 249 - "GuildWarLabels"
Cohesion: 0.14
Nodes (4): GuildRecruitmentLabels, GuildSettingsLabels, GuildWarLabels, GuildPresentationLabelsTest

### Community 250 - "Guild Invitation Mail Test Connections"
Cohesion: 0.17
Nodes (4): GuildInvitationNotification, {closure#2}(), {closure#3}(), GuildInvitationMailTest

### Community 253 - "Support"
Cohesion: 0.12
Nodes (17): Public Informational Pages, Routes and Languages, Server Rules, Support, Admin Foundation, Compromised Account Reports, Data Model, Domain Rules (+9 more)

### Community 254 - "Logging"
Cohesion: 0.15
Nodes (19): game-db:ssh-test / connection-test / status diagnostics, Adding a Logger, RecordAdminUserActivity / AdminActivityContextSanitizer, Channels, DomainActivityLogger and context-specific operational channels, Correlation, Database-Backed Admin Audit, Entry Format (+11 more)

### Community 261 - "Admin Invitation Activation"
Cohesion: 0.24
Nodes (3): AdminUserActivationNotification, AdminInvitationActivationTest, {closure#1}()

### Community 264 - "Admin Dashboard Panel Setup"
Cohesion: 0.12
Nodes (3): LaacInfoWidget, AdminPanelProvider, Admin Panel and ACL — Admin Panel Theme

### Community 266 - "Item Shop"
Cohesion: 0.11
Nodes (12): Delivering shop orders to the game, Source-confirmed game delivery for Item Shop orders, Features that use the bridge, Stripe point purchases and TFS-backed game rewards, Catalog and purchases, Catalog archives, Delivery and recovery, Item Shop (+4 more)

### Community 267 - "Player"
Cohesion: 0.16
Nodes (9): engine_operations, IOLoginData, main(), Player, account, balance, id, pendingEngineOperation (+1 more)

### Community 271 - "Database"
Cohesion: 0.16
Nodes (11): string, Database, failRead, failWrite, saveFailure, snapshot, sql, state (+3 more)

### Community 273 - "DownloadsContentPlacement"
Cohesion: 0.24
Nodes (3): {closure#1}(), {closure#1}(), DownloadsContentPlacement

### Community 274 - "SupportTicketForm"
Cohesion: 0.19
Nodes (3): {closure#1}(), {closure#1}(), SupportTicketForm

### Community 275 - "AdminRoleResource"
Cohesion: 0.18
Nodes (4): AdminRoleResource, {closure#2}(), {closure#1}(), {closure#1}()

### Community 276 - "Public Internationalization and Locale Routing"
Cohesion: 0.15
Nodes (16): Admin Boundary, Configuration, Content and media boundaries, Context-local English presentation labels as JSON translation keys, Cookie and Redirect Rules, URL-authoritative locale cookie and validated CSRF-protected switcher, Enabled Locales, Public Internationalization and Locale Routing (+8 more)

### Community 278 - "GameBridgeStatusSection.php"
Cohesion: 0.20
Nodes (7): ReadGameBridgeStatus, {closure#1}(), GameBridgeStatusSection, GameBridgeTest, Heartbeat: a recent sign of life, not an instant availability check, Heartbeat source-code entry points, Bridge transport health and gameplay capabilities

### Community 280 - "GuildRecruitmentClosureReason"
Cohesion: 0.16
Nodes (8): GuildRecruitmentClosurePolicy, GuildRecruitmentClosureReason, AlreadyMember, CharacterDeletion, GuildUnavailable, JoinedGuild, OwnershipChanged, GuildRecruitmentClosurePolicyTest

### Community 282 - "SeoCatalog.php"
Cohesion: 0.18
Nodes (3): {closure#1}(), {closure#3}(), SeoCatalog

### Community 285 - "x-background-service"
Cohesion: 0.12
Nodes (15): volumes, app-db-data, game-db-data, redis-data, x-background-service, image, network_mode, profiles (+7 more)

### Community 287 - ".can"
Cohesion: 0.24
Nodes (3): AnnouncementEditor, {closure#2}(), Announcement

### Community 288 - "GalleryCatalog.php"
Cohesion: 0.19
Nodes (7): {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}(), {closure#4}(), GalleryPhoto

### Community 290 - "GameAccountBanNotification"
Cohesion: 0.22
Nodes (4): {closure#1}(), DeliverGameBanNotification, GameAccountBanNotification, GameBanNotification

### Community 291 - "SettingCipher"
Cohesion: 0.20
Nodes (3): SettingCipher, GenerateSettingsKeyCommand, {closure#3}()

### Community 293 - "GameDatabaseFailureCategory"
Cohesion: 0.16
Nodes (9): GameDatabaseFailureCategory, ConfigurationInvalid, DatabaseAuthenticationFailed, DatabaseQueryFailed, DatabaseUnavailable, RateLimited, TunnelTargetUnavailable, TunnelUnavailable (+1 more)

### Community 294 - "transactions.cpp"
Cohesion: 0.18
Nodes (6): connectToDatabase(), MYSQL, mysql_commit(), mysql_options(), mysql_ping(), mysql_rollback()

### Community 295 - "Project Quality Script Configuration"
Cohesion: 0.13
Nodes (15): scripts, analyse, dev, format, laac:version, lint, mess, post-autoload-dump (+7 more)

### Community 296 - "Container Environment Configuration"
Cohesion: 0.16
Nodes (15): environment, image, ports, volumes, MARIADB_DATABASE, MARIADB_PASSWORD, MARIADB_ROOT_PASSWORD, MARIADB_USER (+7 more)

### Community 297 - "workload.lua"
Cohesion: 0.24
Nodes (14): Bridge.finishWork(), Bridge.isCommandWorkAvailable(), Bridge.isWorkAvailable(), Bridge.measureCommand(), Bridge.startWork(), classify(), clock(), limit() (+6 more)

### Community 307 - "Bridge.query"
Cohesion: 0.43
Nodes (13): Bridge.maintainGuildWars(), Bridge.refreshWarsForGuild(), getDeathContext(), handle(), onDeath(), read(), readCommandResult(), recordDeath() (+5 more)

### Community 308 - "Example Driver Package Metadata"
Cohesion: 0.14
Nodes (13): autoload, psr-4, description, extra, laravel, providers, license, name (+5 more)

### Community 309 - "Official TFS Package Metadata"
Cohesion: 0.14
Nodes (13): autoload, psr-4, description, extra, laravel, providers, license, name (+5 more)

### Community 310 - "Ten local 64×64 male/female starter previews"
Cohesion: 0.16
Nodes (12): Female druid starter preview with green garments and pale hair, Male druid starter preview with green garments and brown hair, Female knight starter preview with red armor and sword, Male knight starter preview with red armor and sword, Female paladin starter preview with a horned golden helmet and bow, Male paladin starter preview with blue headgear and bow, Ten local 64×64 male/female starter previews, Sleqqus Tibia LookType Generator reproduction references (+4 more)

### Community 315 - "ReleaseStatus"
Cohesion: 0.15
Nodes (8): {closure#1}(), {closure#2}(), ReleaseStatus, Draft, Published, Scheduled, Withdrawn, {closure#12}()

### Community 319 - "Application Composer Metadata"
Cohesion: 0.15
Nodes (12): description, extra, laravel, keywords, dont-discover, license, minimum-stability, name (+4 more)

### Community 320 - "2026_11_28_000001_add_navigation_sections.php"
Cohesion: 0.21
Nodes (7): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), initializeNavigation(), insertDefault(), labels()

### Community 321 - "services"
Cohesion: 0.15
Nodes (13): image, ports, depends_on, extra_hosts, image, volumes, image, ports (+5 more)

### Community 322 - "10.2.7.4 — Ban Runtime and Administrative Kick Proof of Concept"
Cohesion: 0.17
Nodes (12): 10. Tests and delivery order, 1. Inventory and contracts, 2. Durable LAAC orchestration, 3. Source SQL handlers and execution evidence, 4. Shared profile Lua helpers, 5. Ban execution with teleport, 6. Recovery and external changes, 7. Admin manual kick UI (+4 more)

### Community 335 - "Runtime Composer Requirements"
Cohesion: 0.17
Nodes (12): require, ext-gd, ext-libxml, ext-zip, filament/filament, giggsey/libphonenumber-for-php-lite, laac/tfs-game-driver, laravel/framework (+4 more)

### Community 340 - "NekiroHouseReaderTest"
Cohesion: 0.17
Nodes (5): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), NekiroHouseReaderTest

### Community 343 - "Admin Panel Path Configuration"
Cohesion: 0.35
Nodes (3): AdminPanelPath, Admin Panel and ACL — Panel Path, AdminPanelPathTest

### Community 344 - "ContentHtmlSanitizer"
Cohesion: 0.24
Nodes (3): ContentHtmlSanitizer, {closure#1}(), ContentMediaHtmlNormalizer

### Community 346 - "Development Composer Dependencies"
Cohesion: 0.18
Nodes (11): require-dev, fakerphp/faker, laac/example-game-driver, larastan/larastan, laravel/pail, laravel/pao, laravel/pint, mockery/mockery (+3 more)

### Community 347 - "game-db-tunnel"
Cohesion: 0.18
Nodes (11): cap_drop, depends_on, init, network_mode, profiles, read_only, restart, security_opt (+3 more)

### Community 354 - "GuildProjection"
Cohesion: 0.29
Nodes (3): GuildLifecycleProjection, GuildProjection, PublishCreatedGuildDescriptions

### Community 356 - "Email Token Schema Constraints"
Cohesion: 0.27
Nodes (8): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), createTokenTable(), ensureTokenTableConstraints(), hasUserForeignKey(), up()

### Community 357 - "args"
Cohesion: 0.27
Nodes (10): GID, TUNNEL_GID, TUNNEL_UID, UID, args, context, dockerfile, build (+2 more)

### Community 358 - "PHP FPM Container Configuration"
Cohesion: 0.29
Nodes (10): CURL_CA_BUNDLE, PHP_IDE_CONFIG, SSL_CERT_FILE, XDEBUG_CONFIG, XDEBUG_MODE, environment, environment, environment (+2 more)

### Community 359 - "Harbor"
Cohesion: 0.24
Nodes (5): Harbor, Harbor background artwork, Twilight waterfront with illuminated stone buildings, initializeBackScroll(), fixture()

### Community 360 - "Database"
Cohesion: 0.20
Nodes (5): Database, beginFails, databaseLock, retryQueries, transactionActive

### Community 370 - "PointPackCurrencies"
Cohesion: 0.28
Nodes (3): PointPackCurrencies, {closure#3}(), {closure#1}()

### Community 371 - "SupportTicketTemplateData"
Cohesion: 0.33
Nodes (3): SupportTicketTemplateInterface, SupportTicketTemplateData, CharacterDeletionTicketTemplate

### Community 376 - "2026_11_07_000003_add_private_game_ban_details.php"
Cohesion: 0.22
Nodes (6): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}(), {closure#6}()

### Community 377 - "queue-worker"
Cohesion: 0.22
Nodes (9): command, image, network_mode, profiles, restart, stop_grace_period, stop_signal, volumes (+1 more)

### Community 378 - "scheduler"
Cohesion: 0.22
Nodes (9): command, image, network_mode, profiles, restart, stop_grace_period, stop_signal, volumes (+1 more)

### Community 381 - "character-image-dialog.test.js"
Cohesion: 0.33
Nodes (3): characterImageDialog(), highscoreLocaleTarget(), dialog()

### Community 389 - "Admin Activation Token Schema"
Cohesion: 0.36
Nodes (6): {closure#1}(), {closure#2}(), createTable(), ensureIndexes(), hasIndex(), up()

### Community 390 - "2026_07_21_000001_create_navigation_and_announcements_tables.php"
Cohesion: 0.25
Nodes (5): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}()

### Community 391 - "Add Character Public Visibility Schema"
Cohesion: 0.25
Nodes (5): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}()

### Community 392 - "2026_11_22_000001_create_house_auctions.php"
Cohesion: 0.25
Nodes (5): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}()

### Community 393 - "2026_11_27_000001_create_downloads.php"
Cohesion: 0.25
Nodes (5): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}()

### Community 394 - "2026_11_27_000002_register_downloads_page.php"
Cohesion: 0.25
Nodes (4): {closure#1}(), {closure#2}(), {closure#4}(), {closure#5}()

### Community 395 - "2026_12_03_000001_create_shop_point_payments.php"
Cohesion: 0.25
Nodes (5): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}(), {closure#5}()

### Community 396 - "nginx"
Cohesion: 0.25
Nodes (8): aliases, default, depends_on, image, networks, ports, volumes, nginx

### Community 397 - "Node Development Container"
Cohesion: 0.25
Nodes (8): NODE_EXTRA_CA_CERTS, environment, image, ports, user, volumes, working_dir, node

### Community 398 - "PHP Container Entrypoint"
Cohesion: 0.43
Nodes (6): AUTOSSH_GATETIME, require_file(), require_port(), require_private_file_permissions(), require_value(), entrypoint.sh script

### Community 399 - "TLS Certificate Generation"
Cohesion: 0.46
Nodes (7): certificate_is_current(), generate_certificates(), remove_empty_directory_collisions(), generate.sh script, show_status(), verify_https(), write_ca_bundle()

### Community 400 - "Consent and Agreement Foundation"
Cohesion: 0.25
Nodes (8): Consent and Agreement Foundation — Account Agreement Preferences, Consent and Agreement Foundation — Agreement Administration, Consent and Agreement Foundation — Data Model, Consent and Agreement Foundation, Consent and Agreement Foundation — Login Gate, Consent and Agreement Foundation — Registration, Consent and Agreement Foundation — Source of Truth, Versioned consent with server-selected acceptance

### Community 401 - "1. Mail failure during Recovery Key email change"
Cohesion: 0.43
Nodes (8): 1. Mail failure during Recovery Key email change, 2. Completion-notification failure after email confirmation, Functional Testing Scenarios — Cleanup, Functional Testing Scenarios — Expected result, Functional Testing Scenarios — Preparation, Functional Testing Scenarios — Purpose, Functional Testing Scenarios — Steps, Email Change Delivery Failures

### Community 411 - "Composer Plugin Configuration"
Cohesion: 0.29
Nodes (7): pestphp/pest-plugin, php-http/discovery, config, allow-plugins, optimize-autoloader, preferred-install, sort-packages

### Community 412 - "2026_07_03_000009_add_unique_nickname_indexes_to_auth_identities.php"
Cohesion: 0.29
Nodes (4): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}()

### Community 413 - "Content Lifecycle Schema"
Cohesion: 0.29
Nodes (4): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}()

### Community 414 - "Recovery Key Digest Schema"
Cohesion: 0.29
Nodes (4): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}()

### Community 415 - "2026_08_05_000001_create_game_account_integration_tables.php"
Cohesion: 0.29
Nodes (4): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}()

### Community 416 - "Application Database Schema Migrations"
Cohesion: 0.29
Nodes (4): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}()

### Community 417 - "2026_08_16_000003_add_vocation_name_to_game_character_read_model.php"
Cohesion: 0.29
Nodes (4): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}()

### Community 418 - "2026_11_09_000001_create_game_character_deletions.php"
Cohesion: 0.29
Nodes (4): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}()

### Community 419 - "Create Guild Read Models Schema"
Cohesion: 0.29
Nodes (4): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}()

### Community 420 - "2026_11_24_000001_add_house_ownership_revision.php"
Cohesion: 0.29
Nodes (4): {closure#1}(), {closure#2}(), {closure#3}(), {closure#4}()

### Community 421 - "healthcheck"
Cohesion: 0.48
Nodes (7): healthcheck, interval, retries, start_period, test, timeout, healthcheck

### Community 422 - "Portal Visual Design Reference"
Cohesion: 0.29
Nodes (7): Portal Reference, Fantasy Branding Header, Grouped Left Navigation, Parchment News Content, Registration Download Calls To Action, Server Status Panel, Three Column Portal Layout

### Community 423 - "handle"
Cohesion: 0.48
Nodes (6): Engine.getUninvitedHouseExit(), handle(), isOnlineIdentitySetUnique(), read(), refreshCommittedGuild(), relocateFormerLeader()

### Community 424 - "Dashboard Workflow"
Cohesion: 0.29
Nodes (6): public.account.character-image-form, public.game-guild.account-guilds, public.game-house.account-house-bids, public.game-house.account-house-warnings, public.game-house.account-houses, public.game-guild.guild-member-change-form

### Community 425 - "app.js"
Cohesion: 0.43
Nodes (4): init(), loadTurnstile(), resetFor(), writeToken()

### Community 431 - "house-auctions.test.lua"
Cohesion: 0.43
Nodes (4): listingNotice(), rentFailure(), repossess(), setup()

### Community 434 - "Account Layer Documentation"
Cohesion: 0.33
Nodes (6): Account Application, GameAccountProvisionerInterface, Public Session Version Revocation, Shared Email Change Pipeline, Account Domain, RecoveryKeyChangeStatus

### Community 436 - "Public Two Factor Controls"
Cohesion: 0.33
Nodes (5): beginSetup, cancelSetup, confirmSetup, disable, regenerateRecoveryCodes

### Community 437 - "Recovery Key Generation Controls"
Cohesion: 0.33
Nodes (5): cancelInitialGeneration, confirmInitialGeneration, generateInitial, hideGeneratedKey, requestChange

### Community 438 - "Guild Recruitment View Components"
Cohesion: 0.33
Nodes (5): closeCancellation, decide, public.game-guild.guild-admission-form, public.game-guild.guild-invitation-form, resetFilters

### Community 439 - "PSR Autoload Configuration"
Cohesion: 0.33
Nodes (6): autoload, files, psr-4, App\\, Database\\Factories\\, Database\\Seeders\\

### Community 440 - "0001_01_01_000000_create_users_table.php"
Cohesion: 0.33
Nodes (3): {closure#1}(), {closure#2}(), {closure#3}()

### Community 441 - "Support Ticket Schema"
Cohesion: 0.33
Nodes (3): {closure#1}(), {closure#2}(), {closure#3}()

### Community 443 - "Recovery Email Change Schema"
Cohesion: 0.40
Nodes (4): {closure#1}(), {closure#2}(), createHistoryView(), up()

### Community 444 - "Create Game Character Death Schema"
Cohesion: 0.47
Nodes (3): {closure#1}(), {closure#2}(), deathColumns()

### Community 445 - "Create Game Account Ban Schema"
Cohesion: 0.33
Nodes (3): {closure#1}(), {closure#2}(), {closure#3}()

### Community 446 - "Create Character Creation Operations Schema"
Cohesion: 0.33
Nodes (3): {closure#1}(), {closure#2}(), {closure#3}()

### Community 447 - "Add Ban Runtime And Schema"
Cohesion: 0.33
Nodes (3): {closure#1}(), {closure#2}(), {closure#3}()

### Community 448 - "2026_11_29_000002_allow_multiple_gallery_sidebar_albums.php"
Cohesion: 0.33
Nodes (3): {closure#1}(), {closure#2}(), {closure#3}()

### Community 449 - "stripe-cli"
Cohesion: 0.33
Nodes (6): STRIPE_NO_AUTO_UPDATE, stripe-cli, environment, image, profiles, volumes

### Community 450 - "tls-init"
Cohesion: 0.33
Nodes (6): TLS_DOMAIN, tls-init, environment, profiles, user, volumes

### Community 451 - "Historical Product Requirements"
Cohesion: 0.33
Nodes (6): Historical Administration Scope, Historical Commerce Deferral, Historical Master Requirements, Historical Modular Monolith Target, Historical Public MVP Scope, MyAAC Functional Reference Only

### Community 452 - "notifications.lua"
Cohesion: 0.53
Nodes (5): Bridge.notifyGuildChannel(), Bridge.notifyPlayer(), renderMessage(), Engine.sendSystemMessage(), notify()

### Community 455 - "guild-dragon.png, guild-wolf.png and guild-arcane.png are AI-generated static 128×128 PNG upload fixtures below 256 KB, manually assigned only"
Cohesion: 0.40
Nodes (5): Guild avatar fixture with a violet crystal and gilded wings on a blue shield, Guild avatar fixture with a coiled red dragon and gold shield, Guild avatar fixture with a silver wolf and a forest-green shield, Fantasy avatar generation uses opaque centered complete emblems, safe margins, readable silhouettes and no typography, watermark, mockup or UI, guild-dragon.png, guild-wolf.png and guild-arcane.png are AI-generated static 128×128 PNG upload fixtures below 256 KB, manually assigned only

### Community 456 - "Account Runtime.Test Connections"
Cohesion: 0.47
Nodes (3): event(), load(), player()

### Community 458 - "Content Infrastructure Documentation"
Cohesion: 0.40
Nodes (5): Content Infrastructure, ContentSeoPageProvider, EloquentPublicPostReader, EloquentSystemSeoMetadataReader, SystemSeoPageProvider

### Community 459 - "duration.sh"
Cohesion: 0.50
Nodes (3): open-game-db-tunnel.sh script, duration.sh script, tunnel_duration_seconds()

### Community 489 - "Fantasy Portal Layout Reference"
Cohesion: 0.40
Nodes (5): Fantasy Brand Header, Eternal Kingdom Fantasy Portal Reference, Illustrated Online Status Panel, Parchment News Feed, Three Column Portal Layout

### Community 490 - "Game Portal Layout Reference"
Cohesion: 0.40
Nodes (5): Brand And Server Status Header, Central Parchment Content, Portal Layout Reference, Grouped Sidebar Navigation, Registration Download Actions

### Community 491 - "upload.blade.php"
Cohesion: 0.40
Nodes (4): filament.resources.downloads.package-field, filament.resources.downloads.upload-feedback, filament.resources.downloads.upload-script, filament.resources.downloads.version-field

### Community 492 - "download-api-token.js"
Cohesion: 0.40
Nodes (4): copyTokenButton, copyTokenStatus, tokenCopy, tokenInput

### Community 493 - "download-upload.js"
Cohesion: 0.60
Nodes (3): packageError(), showErrors(), updatePackageSelection()

### Community 495 - "public-navigation.js"
Cohesion: 0.50
Nodes (3): closeHarborDropdowns(), openedByHover, openHarborDropdowns()

### Community 505 - "Admin Conversation Editing View"
Cohesion: 0.50
Nodes (3): cancelEditingAdminReply, mountAction, startEditingAdminReply

### Community 515 - "Shared public views"
Cohesion: 0.50
Nodes (4): Main, Shared public views, Dark valley and sunset behind bare branches, Main background artwork

### Community 516 - "view.blade.php"
Cohesion: 0.50
Nodes (3): filament.resources.downloads.api-tokens, filament.resources.downloads.release, filament.resources.downloads.version-field

### Community 526 - "Autoload Dev"
Cohesion: 0.67
Nodes (3): autoload-dev, psr-4, Tests\\

### Community 527 - "Filament administrator dashboard"
Cohesion: 0.67
Nodes (3): Dark dashboard with administration sidebar, Filament administrator dashboard, LAAC version widget

### Community 530 - "scripts"
Cohesion: 0.67
Nodes (3): scripts, build, dev

### Community 531 - "Admin Favicon"
Cohesion: 0.67
Nodes (3): Admin Blue Background, Admin Cyan Mark, Admin Favicon

### Community 532 - "Public Favicon"
Cohesion: 0.67
Nodes (3): Public Stone Background, Public Amber Mark, Public Favicon

## Knowledge Gaps
- **1030 isolated node(s):** `Player`, `Monster`, `Environment`, `Unknown`, `AccountAction` (+1025 more)
  These have ≤1 connection - possible missing edges or undocumented components. (Counts symbols only; 3706 node(s) total have ≤1 connection when file, concept and rationale nodes are included.)
- **356 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `TestCase` connect `TestCase` to `Throwable`, `AdminUser`, `GameGuild`, `GameBridgeOperation`, `AdminRoleResourceTest`, `PublicTwoFactorResetTest`, `CorrelationIdTest`, `UserGameAccountLink`, `GuildConfiguration`, `HouseAuction`, `GameBridgeOperation`, `Public Routes Theme Rendering`, `Livewire\Component`, `Illuminate\Database\Schema\Blueprint`, `GameAccountReconstruction`, `GameSyncContextData`, `PublicLocalizedUrlGenerator`, `Content Editor Resource Actions`, `Illuminate\Contracts\Config\Repository`, `UserEmailChangeRequest`, `Deployment Notes`, `GameDriverInterface`, `GameSyncCursorData`, `Game Account Ban Management`, `.route`, `ApplicationSettingsTest.php`, `Illuminate\Console\Command`, `GuildWarDiplomacyTest`, `.count`, `Symfony\Component\HttpFoundation\Response`, `Illuminate\Database\Connection`, `.unlink`, `Guild leadership, succession and dissolution`, `DatabaseSnapshotManager`, `HTTP Request Trust Bootstrap`, `ContentType`, `PointPaymentsTest.php`, `ContentCategory`, `CharacterDeletionTest`, `GuildCatalogTest.php`, `NekiroTfsGameDriver`, `FakeGuildDriver`, `Carbon\CarbonImmutable`, `HighscoreCategoryData`, `Account Reconstruction Completion Tests`, `Recovery Key Rotation Forms`, `Guild Lifecycle Test Connections`, `ApplicationSettingsTest`, `Localized Guild Route Helpers`, `Ban Notification Delivery Tests`, `GameBanResource.php`, `Support Administration Permission Tests`, `MediaAlbum`, `GameAccountBatchData`, `GameAccountReconstructionStatus`, `Guild Recruitment Listing Test Connections`, `GameDatabaseFailureCategory`, `GuildWarSqlMariaDbTest`, `Guild Recruitment Lifecycle Test Connections`, `ItemShopTest`, `HouseSnapshotData`, `ContentBodyFormat`, `Nekiro Account Ban Adapter`, `Correlation Context And Logging`, `Admin Panel Access Tests`, `Bridge MariaDB Regression Tests`, `HouseAuctionsTest`, `Account Security Regression Tests`, `CharacterCreationTest`, `Public User Permission Tests`, `Public Login Route Tests`, `AdminPanelAccessTest.php`, `NekiroTfsCharacterSchemaProfile`, `Guild Member Management Tests`, `Navigation Audience Visibility`, `Tfs Character Creation Test Connections`, `Content Editing Regression Tests`, `Nekiro Character Integration Tests`, `Guard Session Isolation Tests`, `ItemShopManagementTest`, `GameCharacterResourceTest`, `GameAccountReconstructionImportTest`, `Guild Admission Bridge Test Connections`, `PublicGuildWarListTest`, `Public Character Catalog Tests`, `GuildWarLabels`, `Guild Invitation Mail Test Connections`, `Content Administration Authorization Tests`, `CharacterKickTest`, `GuildActivityNotificationsTest`, `GuildCreationTest`, `Email Change Regression Tests`, `Public Locale Configuration Tests`, `Admin Invitation Activation`, `Guild Lifecycle Maria Db Connections`, `Guild Recruitment Actors Test Connections`, `FakeHouseDriver`, `GuildInvitationFormTest`, `Media Album Administration`, `GameBridgeAdminTest`, `Account Runtime Maria Db Connections`, `Character Images Test Connections`, `Game Ban Runtime Bridge Connections`, `Human Challenge Regression Tests`, `Required Agreement Regression Tests`, `Registration Agreement Regression Tests`, `Admin Safe Redirect Tests`, `Email Verification Regression Tests`, `CSP Template Safety Tests`, `Agreement Administration Tests`, `GameHouseResourceTest`, `Authentication Validation Tests`, `Optional Consent Regression Tests`, `Public TOTP Regression Tests`, `Media Library Regression Tests`, `Game Account Dashboard Test Connections`, `GameAccountReconstructionLinkDeliveryTest`, `Game Character Deaths Test Connections`, `NekiroHouseReaderTest`, `Account Profile Regression Tests`, `Demo Content Regression Tests`, `CSP Header Regression Tests`, `DemoOnlineCharactersCommandTest`, `Game Bridge Maria Db Connections`, `Account Persistence Boundary Tests`, `ThemeBrandingSettingsTest`, `Character Creation Diagnostics Test Connections`, `GameBridgeMetricsExportTest`, `Public Online Characters Test Connections`, `PublicSkillHighscoresTest`, `PublicCharacterProfileRateLimitTest`, `AdminPanelCustomPathTest.php`, `ContentSecurityPolicyConfigurationTest`, `Admin TOTP Regression Tests`, `ContentLocalizationFoundationTest`, `Game Email Activation Tests`, `GameAccountReconstructionGuardTest`, `Link Existing Game Account Connections`, `SupportTicketOperationsTest`, `Admin Role Guard Tests`, `AdminUserResourceTest`, `ContentFactoryTest.php`, `SSH Runtime Security Tests`, `PublicCharacterHighscoresTest`, `Recovery Secret Generation Tests`, `PublicThemePreviewTest`, `AdminUserManagementGuardTest`, `CreateAdminUserCommandTest`, `NavigationItemResourceTest`, `AdminTwoFactorConfigurationTest`, `ContentMediaConfigurationTest.php`, `ThemeViewResolverTest`?**
  _High betweenness centrality (0.129) - this node is a cross-community bridge._
- **What connects `Player`, `Monster`, `Environment` to the rest of the system?**
  _1030 weakly-connected nodes found - possible documentation gaps or missing edges._
- **Should `Throwable` be split into smaller, more focused modules?**
  _Cohesion score 0.02458168017940314 - nodes in this community are weakly interconnected._
- **Why does `User` connect `User` to `Throwable`, `TestCase`, `AdminUser`, `GameGuild`, `GameBridgeOperation`, `UserGameAccountLink`, `Illuminate\Database\Eloquent\Model`, `HouseAuction`, `GuildConfiguration`, `GameBridgeOperation`, `Public Routes Theme Rendering`, `Illuminate\Notifications\Messages\MailMessage`, `Filament\Tables\Table`, `Illuminate\Database\Eloquent\Builder`, `Livewire\Component`, `Typed Admin Activity Events`, `GameAccountReconstruction`, `PublicLocalizedUrlGenerator`, `Filament\Tables\Columns\TextColumn`, `GameDriverConfiguration`, `Illuminate\Contracts\Config\Repository`, `Public Authentication Rate Limits`, `MediaAsset`, `GuildWarAgreement`, `UserEmailChangeRequest`, `NavigationItemResource.php`, `Game Ban Target Configuration`, `GameCharacter`, `HouseAuctionResource.php`, `Filament\Resources\Resource`, `Game Account Ban Management`, `Illuminate\Contracts\Queue\ShouldQueue`, `.route`, `ApplicationSettingsTest.php`, `Filament\Resources\Pages\ListRecords`, `Recovery Key Security Reports`, `Illuminate\Http\Request`, `SupportTicket`, `.count`, `Symfony\Component\HttpFoundation\Response`, `GameHouseResource.php`, `.unlink`, `ShopPoints`, `LoginForm`, `Public Two Factor Authentication`, `PointPaymentsTest.php`, `RecoveryKeyCredentialVerifier`, `ViewPublicUser.php`, `CharacterDeletionTest`, `SupportTicketStatus`, `Password Change Token Confirmation`, `Admin User Resource Forms`, `GuildCatalogTest.php`, `FakeGuildDriver`, `Account Reconstruction Completion Tests`, `GameBanIdentity`, `CharacterDeletionConfiguration`, `SystemStatus.php`, `PublicAccountFieldRules`, `ActivatePendingGameAccountCredentials`, `Recovery Key Rotation Forms`, `AgreementVersion`, `RequiredAgreementResolver`, `HouseAuctionsTest`, `CharacterNameConfiguration`, `Guild Lifecycle Test Connections`, `ShopOrder`, `Localized Guild Route Helpers`, `Ban Notification Delivery Tests`, `GameBanResource.php`, `Game Account Reconstruction Classification`, `TFS Nekiro Profile Implementation`, `Guild Recruitment Listing Test Connections`, `UserAgreementPreferenceReader`, `Support Attachment Preview`, `Guild Recruitment Lifecycle Test Connections`, `ItemShopTest`, `ShopCatalog`, `ShopPointPayment`, `CreateEmailVerificationToken`, `SupportTicketMessage`, `Account Security Regression Tests`, `CharacterCreationTest`, `Public User Permission Tests`, `DurationEnvironment`, `Public Login Route Tests`, `AdminPanelAccessTest.php`, `PointPaymentState`, `GameAccountBanOperation`, `ReplyToSupportTicket`, `Guild Member Management Tests`, `LoginPublicUser`, `ReadGameAccountDashboard.php`, `ShopDestination`, `CreateSupportTicketData`, `Guard Session Isolation Tests`, `Media Image Processing`, `SupportRateLimiter`, `ItemShopManagementTest`, `Guild Admission Bridge Test Connections`, `GameAccountLinkSelector`, `Guild Invitation Mail Test Connections`, `CharacterKickTest`, `GuildActivityNotificationsTest`, `GuildCreationTest`, `Email Change Regression Tests`, `Guild Recruitment Actors Test Connections`, `GuildInvitationFormTest`, `AccountSupportTicketThread.php`, `GameAccountBanNotification`, `Character Images Test Connections`, `Game Ban Runtime Bridge Connections`, `Required Agreement Regression Tests`, `Optional Consent Regression Tests`, `Game Account Dashboard Test Connections`, `Account Profile Regression Tests`, `GameBanActions`, `SupportTicketTemplateData`, `PublicCharacterProfileRateLimitTest`, `Game Email Activation Tests`, `Link Existing Game Account Connections`?**
  _High betweenness centrality (0.123) - this node is a cross-community bridge._
- **Should `TestCase` be split into smaller, more focused modules?**
  _Cohesion score 0.012809349664286682 - nodes in this community are weakly interconnected._
- **Why does `AdminUser` connect `AdminUser` to `Throwable`, `TestCase`, `GameGuild`, `GameBridgeOperation`, `UserGameAccountLink`, `Illuminate\Database\Eloquent\Model`, `AdminRoleResourceTest`, `GuildConfiguration`, `GameBridgeOperation`, `PublicTwoFactorResetTest`, `HouseAuction`, `Illuminate\Database\Eloquent\Builder`, `User`, `Typed Admin Activity Events`, `GameAccountReconstruction`, `Filament\Tables\Columns\TextColumn`, `Content Editor Resource Actions`, `MediaAsset`, `GuildWarAgreement`, `UserEmailChangeRequest`, `NavigationItemResource.php`, `GameCharacter`, `PublicLocaleRegistry`, `HouseAuctionResource.php`, `Game Account Ban Management`, `Illuminate\Contracts\Queue\ShouldQueue`, `ApplicationSettingsTest.php`, `Illuminate\Http\Request`, `SettingDefinition`, `GuildWarDiplomacyTest`, `SupportTicket`, `.unlink`, `LoginForm`, `GuildWarAgreementResource.php`, `NavigationItemResource`, `ViewPublicUser.php`, `ContentCategory`, `SettingsEditor`, `ContentEntry`, `CharacterDeletionTest`, `SupportTicketStatus`, `Content Entry Editing`, `Admin User Resource Forms`, `GuildCatalogTest.php`, `EditContentImageAction.php`, `GameBanIdentity`, `SystemStatus.php`, `Localized Public Navigation`, `SeoPage`, `AgreementVersion`, `HouseAuctionsTest`, `MediaAssetUrlGenerator`, `ApplicationSettingsTest`, `Ban Notification Delivery Tests`, `Support Administration Permission Tests`, `MediaAlbum`, `GameAccountReconstructionStatus`, `DownloadResource`, `DownloadConfiguration`, `GameDatabaseFailureCategory`, `ContentMediaConfiguration`, `Support Attachment Preview`, `ShopCatalogActions.php`, `UploadRelease.php`, `SupportTicketMessage`, `Admin Panel Access Tests`, `HouseAuctionsTest`, `Admin Panel and ACL`, `Public User Permission Tests`, `DownloadRelease`, `Game Database Transport Tests`, `DurationEnvironment`, `Content Resource Permissions`, `AdminPanelAccessTest.php`, `GameAccountBanOperation`, `SettingsStore`, `ReplyToSupportTicket`, `ShopProduct`, `ShopCatalogArchive`, `Content Editing Regression Tests`, `Guard Session Isolation Tests`, `ItemShopManagementTest`, `GameCharacterResourceTest`, `Administrative Resource Listings`, `CmsPageResource`, `MediaAssetResource`, `Content Administration Authorization Tests`, `CharacterKickTest`, `Admin Invitation Activation`, `.authorize`, `DownloadsContentPlacement`, `Media Album Administration`, `GameBridgeAdminTest`, `.can`, `Game Ban Runtime Bridge Connections`, `Announcement Resource Permissions`, `Agreement Administration Tests`, `CreateAdminUser`, `MediaAlbumResource`, `Media Library Regression Tests`, `ThemeBrandingSettingsTest`, `Character Creation Diagnostics Test Connections`, `Admin Identity Activity Security`, `AdminLogin.php`, `AdminUserResourceTest`, `AdminUserManagementGuardTest`, `AdminDashboard.php`?**
  _High betweenness centrality (0.052) - this node is a cross-community bridge._
- **Should `AdminUser` be split into smaller, more focused modules?**
  _Cohesion score 0.018737360200774836 - nodes in this community are weakly interconnected._