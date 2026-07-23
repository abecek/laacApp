<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Application\Consent\AgreementVersionEditor;
use App\Domain\Auth\AdminPermissionKey;
use App\Domain\Auth\AdminRoleKey;
use App\Domain\Auth\AdminUserActivityType;
use App\Domain\Consent\AgreementKey;
use App\Domain\Consent\AgreementStatus;
use App\Filament\Forms\Components\RichEditor\Actions\EditContentImageAction;
use App\Filament\Forms\Components\RichEditor\Actions\EditHtmlSourceAction;
use App\Filament\Forms\Components\RichEditor\RichTextEditorFactory;
use App\Filament\Resources\Agreements\Pages\CreateAgreementVersion;
use App\Filament\Resources\Agreements\Pages\EditAgreementVersion;
use App\Filament\Resources\Agreements\Pages\ListAgreementVersions;
use App\Models\AdminUser;
use App\Models\Auth\AdminPermission;
use App\Models\Auth\AdminRole;
use App\Models\Auth\AdminUserActivityEvent;
use App\Models\Consent\Agreement;
use Database\Seeders\AdminRoleSeeder;
use Database\Seeders\AgreementSeeder;
use Filament\Facades\Filament;
use Filament\Forms\Components\RichEditor;
use Filament\Schemas\Components\Component;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AgreementManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([AdminRoleSeeder::class, AgreementSeeder::class]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_agreement_permissions_are_seeded_and_protect_the_resource(): void
    {
        foreach ([
            AdminPermissionKey::AgreementsView,
            AdminPermissionKey::AgreementsCreate,
            AdminPermissionKey::AgreementsUpdate,
            AdminPermissionKey::AgreementsPublishedUpdate,
            AdminPermissionKey::AgreementsPublish,
        ] as $permission) {
            $this->assertDatabaseHas('admin_permissions', ['key' => $permission->value], 'app');
        }

        $this->actingAs($this->superAdmin(), 'admin');
        Livewire::test(ListAgreementVersions::class)->assertOk();

        $this->actingAs(AdminUser::factory()->create(), 'admin');
        $this->get('/admin/agreements')->assertForbidden();
    }

    public function test_filament_creates_sanitized_localized_draft_and_safe_audit(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin, 'admin');

        Livewire::test(CreateAgreementVersion::class)
            ->fillForm($this->versionData())
            ->call('create')
            ->assertHasNoFormErrors();

        $agreement = Agreement::query()->where('key', AgreementKey::SERVER_RULES)->firstOrFail();
        $version = $agreement->versions()->with('translations')->where('version', '2.0')->firstOrFail();
        $english = $version->translations->firstWhere('locale', 'en');

        $this->assertSame(AgreementStatus::Inactive, $version->status);
        $this->assertStringContainsString('<h2>Updated rules</h2>', (string) $english?->body);
        $this->assertStringNotContainsString('<script', (string) $english?->body);
        $this->assertDatabaseHas('admin_user_activity_events', [
            'activity_type' => AdminUserActivityType::AgreementVersionCreated->value,
            'target_type' => 'agreement_version',
            'target_id' => $version->getKey(),
        ], 'app');
        $audit = AdminUserActivityEvent::query()->latest('id')->firstOrFail();
        $this->assertStringNotContainsString('Updated rules', (string) json_encode($audit->context));
    }

    public function test_publishing_makes_a_version_current_and_allows_audited_elevated_edits(): void
    {
        $admin = $this->superAdmin();
        $editor = app(AgreementVersionEditor::class);
        $version = $editor->save($admin, null, $this->versionData());

        $editor->publish($admin, $version);

        $this->assertSame(AgreementStatus::Active, $version->refresh()->status);
        $this->assertNotNull($version->published_at);
        $this->get('/server-rules')->assertOk()->assertSee('Updated rules');

        $publishedAt = $version->published_at;
        $data = $this->versionData();
        $data['translations']['en']['body'] = '<p>Corrected published rules</p>';
        $editor->save($admin, $version, $data);

        $this->assertSame(AgreementStatus::Active, $version->refresh()->status);
        $this->assertTrue($publishedAt->equalTo($version->published_at));
        $this->get('/server-rules')->assertOk()->assertSee('Corrected published rules');
        $this->assertDatabaseHas('admin_user_activity_events', [
            'activity_type' => AdminUserActivityType::AgreementVersionUpdated->value,
            'target_id' => $version->getKey(),
        ], 'app');
    }

    public function test_editing_version_content_touches_version_and_parent_agreement(): void
    {
        Carbon::setTestNow('2026-07-23 10:00:00');

        try {
            $admin = $this->superAdmin();
            $editor = app(AgreementVersionEditor::class);
            $version = $editor->save($admin, null, $this->versionData());
            $agreement = $version->agreement;
            $originalVersionTimestamp = $version->updated_at;
            $originalAgreementTimestamp = $agreement->updated_at;
            Carbon::setTestNow('2026-07-23 10:05:00');
            $data = $this->versionData();
            $data['translations']['en']['body'] = '<p>Timestamp regression fix</p>';

            $saved = $editor->save($admin, $version, $data);

            $this->assertTrue($saved->updated_at->greaterThan($originalVersionTimestamp));
            $this->assertTrue($agreement->refresh()->updated_at->greaterThan($originalAgreementTimestamp));
            $this->assertSame('2026-07-23 10:05:00', $saved->updated_at->format('Y-m-d H:i:s'));
            $this->assertSame(
                '2026-07-23 10:05:00',
                $agreement->updated_at->format('Y-m-d H:i:s'),
            );
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_published_agreement_edit_requires_its_dedicated_permission(): void
    {
        $editor = app(AgreementVersionEditor::class);
        $version = Agreement::query()
            ->where('key', AgreementKey::SERVER_RULES)
            ->firstOrFail()
            ->versions()
            ->firstOrFail();
        $data = $this->versionData();
        $data['version'] = $version->version;

        try {
            $editor->save(
                $this->adminWithPermissions([AdminPermissionKey::AgreementsUpdate]),
                $version,
                $data,
            );
            $this->fail('Draft update permission must not allow edits to a published agreement.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $saved = $editor->save(
            $this->adminWithPermissions([AdminPermissionKey::AgreementsPublishedUpdate]),
            $version,
            $data,
        );

        $this->assertSame(AgreementStatus::Active, $saved->status);
    }

    public function test_published_rich_editor_is_enabled_only_with_elevated_permission(): void
    {
        $version = Agreement::query()
            ->where('key', AgreementKey::SERVER_RULES)
            ->firstOrFail()
            ->versions()
            ->firstOrFail();

        $this->actingAs($this->adminWithPermissions([AdminPermissionKey::AgreementsView]), 'admin');
        $viewerPage = Livewire::test(EditAgreementVersion::class, ['record' => $version->getKey()])->instance();
        assert($viewerPage instanceof EditAgreementVersion);
        $viewerEditor = $viewerPage->getSchema('form')
            ?->getComponent(
                fn (Component $component): bool => $component instanceof RichEditor
                    && $component->getStatePath() === 'data.translations.en.body',
                withHidden: true,
            );
        $this->assertInstanceOf(RichEditor::class, $viewerEditor);
        $this->assertTrue($viewerEditor->isDisabled());

        $this->actingAs($this->adminWithPermissions([
            AdminPermissionKey::AgreementsView,
            AdminPermissionKey::AgreementsPublishedUpdate,
        ]), 'admin');
        $editorPage = Livewire::test(EditAgreementVersion::class, ['record' => $version->getKey()])->instance();
        assert($editorPage instanceof EditAgreementVersion);
        $publishedEditor = $editorPage->getSchema('form')
            ?->getComponent(
                fn (Component $component): bool => $component instanceof RichEditor
                    && $component->getStatePath() === 'data.translations.en.body',
                withHidden: true,
            );
        $this->assertInstanceOf(RichEditor::class, $publishedEditor);
        $this->assertFalse($publishedEditor->isDisabled());
    }

    public function test_preview_is_signed_permission_protected_and_never_indexable(): void
    {
        $admin = $this->superAdmin();
        $version = app(AgreementVersionEditor::class)->save($admin, null, $this->versionData());
        $this->actingAs($admin, 'admin');
        $url = URL::temporarySignedRoute(
            'admin.agreements.preview',
            now()->addMinutes(10),
            ['version' => $version->getKey(), 'locale' => 'pl'],
        );

        $this->get($url)
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Zaktualizowany regulamin');

        $this->get(route('admin.agreements.preview', ['version' => $version, 'locale' => 'pl']))
            ->assertForbidden();
    }

    public function test_shared_editor_requires_an_explicit_image_upload_choice(): void
    {
        $this->assertSame(
            [EditContentImageAction::NAME, EditHtmlSourceAction::NAME],
            RichTextEditorFactory::toolNames(true),
        );
        $this->assertSame(
            [EditHtmlSourceAction::NAME],
            RichTextEditorFactory::toolNames(false),
        );
    }

    public function test_agreement_draft_rejects_html_outside_the_shared_policy(): void
    {
        $data = $this->versionData();
        $data['translations']['en']['body'] .= '<script>alert(2)</script>';

        $this->expectException(ValidationException::class);
        app(AgreementVersionEditor::class)->save($this->superAdmin(), null, $data);
    }

    /** @return array<string, mixed> */
    private function versionData(): array
    {
        return [
            'agreement_id' => Agreement::query()->where('key', AgreementKey::SERVER_RULES)->valueOrFail('id'),
            'version' => '2.0',
            'translations' => [
                'en' => [
                    'title' => 'Server Rules v2',
                    'body' => '<h2 onclick="alert(1)">Updated rules</h2>',
                ],
                'pl' => [
                    'title' => 'Regulamin serwera v2',
                    'body' => '<p>Zaktualizowany regulamin</p>',
                ],
                'br' => ['title' => null, 'body' => null],
            ],
        ];
    }

    private function superAdmin(): AdminUser
    {
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach(
            AdminRole::query()->where('key', AdminRoleKey::SuperAdmin->value)->valueOrFail('id'),
        );

        return $admin;
    }

    /** @param list<AdminPermissionKey> $permissions */
    private function adminWithPermissions(array $permissions): AdminUser
    {
        $role = AdminRole::query()->create([
            'key' => 'agreement-test-'.str()->random(8),
            'name' => 'Agreement test role',
            'description' => null,
        ]);
        $role->permissions()->attach(
            AdminPermission::query()
                ->whereIn('key', array_map(
                    fn (AdminPermissionKey $permission): string => $permission->value,
                    $permissions,
                ))
                ->pluck('id')
                ->all(),
        );
        $admin = AdminUser::factory()->create();
        $admin->roles()->attach($role);

        return $admin;
    }
}
