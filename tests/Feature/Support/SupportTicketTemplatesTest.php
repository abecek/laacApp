<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Application\Support\Contracts\SupportTicketTemplateInterface;
use App\Application\Support\Data\SupportTicketTemplateData;
use App\Application\Support\ResolveSupportTicketTemplate;
use App\Domain\Support\SupportTicketCategoryKey;
use App\Livewire\Public\Support\SupportTicketForm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

class SupportTicketTemplatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_another_registered_template_prefills_the_same_form_without_component_changes(): void
    {
        $template = new class implements SupportTicketTemplateInterface
        {
            public function forUser(User $user, string $context): SupportTicketTemplateData
            {
                return new SupportTicketTemplateData('Help with '.$context, 'Please help me.',
                    SupportTicketCategoryKey::EmailVerification);
            }
        };
        config()->set('support-ticket-templates.example', $template::class);
        app()->instance($template::class, $template);

        Livewire::actingAs(User::factory()->create())
            ->withQueryParams(['template' => 'example', 'context' => 'verification'])
            ->test(SupportTicketForm::class, ['mode' => 'account'])
            ->assertSet('subject', 'Help with verification')->assertSet('messageBody', 'Please help me.')
            ->assertSet('category', SupportTicketCategoryKey::EmailVerification->value)
            ->set('subject', 'My edited subject')->assertSet('subject', 'My edited subject');
        $this->assertDatabaseCount('support_tickets', 0);
    }

    public function test_unknown_class_names_and_invalid_query_parameters_leave_the_form_blank(): void
    {
        Livewire::actingAs(User::factory()->create());
        foreach ([['template' => User::class, 'context' => '1'], ['template' => ['example'], 'context' => '1'],
            ['template' => 'character-deletion', 'context' => ['1']],
            ['template' => 'character-deletion', 'context' => str_repeat('1', 129)]] as $parameters) {
            Livewire::withQueryParams($parameters)->test(SupportTicketForm::class, ['mode' => 'account'])
                ->assertSet('subject', '')->assertSet('messageBody', '')->assertSet('category', 'general');
        }
    }

    public function test_invalid_registered_implementation_reports_a_configuration_error(): void
    {
        config()->set('support-ticket-templates.invalid', User::class);
        $user = User::factory()->create();
        $this->expectException(LogicException::class);
        app(ResolveSupportTicketTemplate::class)->forUser($user, 'invalid', '1');
    }
}
